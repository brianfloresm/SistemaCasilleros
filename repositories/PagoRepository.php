<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Estudiante.php';
require_once __DIR__ . '/../models/Casillero.php';
require_once __DIR__ . '/../models/Alquiler.php';
require_once __DIR__ . '/../models/Pago.php';

/**
 * Repositorio PDO para pagos atómicos con bitácora (CU-03) y consulta de deuda (CU-04).
 */
final class PagoRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
    }

    /**
     * Registra un pago de forma atómica con bloqueo de fila (SELECT ... FOR UPDATE):
     * recalcula la deuda real en servidor con BCMath, valida con Pago::validarMonto(),
     * inserta el pago, actualiza el alquiler a 'Pagado' si la deuda llega a '0.00'
     * y registra la auditoría en bitacora_pagos.
     *
     * @return string Comprobante del pago registrado.
     * @throws DomainException          si el alquiler no existe o está cancelado.
     * @throws InvalidArgumentException si el monto no es válido o el comprobante está duplicado.
     */
    public function registrarPagoAtomico(int $idAlquiler, Pago $pago, int $idUsuario): string
    {
        $this->pdo->beginTransaction();

        try {
            // 1. Bloquear el alquiler para evitar pagos concurrentes sobre el mismo saldo
            $stmtAlq = $this->pdo->prepare(
                'SELECT a.id_alquiler, a.fecha_inicio, a.fecha_fin, a.meses_contratados, a.monto_total, a.estado,
                        e.id_estudiante, e.matricula, e.nombre_completo, e.ci, e.correo, e.telefono,
                        c.id_casillero, c.codigo, c.ubicacion, c.tarifa_mensual, c.estado AS casillero_estado
                 FROM alquileres a
                 INNER JOIN estudiantes e ON e.id_estudiante = a.id_estudiante
                 INNER JOIN casilleros  c ON c.id_casillero  = a.id_casillero
                 WHERE a.id_alquiler = :id_alquiler
                 FOR UPDATE'
            );
            $stmtAlq->execute([':id_alquiler' => $idAlquiler]);
            $fila = $stmtAlq->fetch();

            if ($fila === false) {
                throw new DomainException('El alquiler especificado no existe.');
            }

            // 2. Cargar pagos válidos existentes y reconstruir el dominio Alquiler
            $pagosExistentes = $this->obtenerPagosValidos($idAlquiler);
            $alquiler        = $this->reconstruirAlquiler($fila, $pagosExistentes);

            // 3. Validar monto contra deuda real (BCMath) y actualizar estado en memoria
            $alquiler->registrarPago($pago);

            // 4. Insertar pago (reintenta si un comprobante autogenerado colisiona en UNIQUE)
            $stmtInsPago = $this->pdo->prepare(
                'INSERT INTO pagos (id_alquiler, id_usuario, fecha_pago, monto, metodo_pago, comprobante, estado)
                 VALUES (:id_alquiler, :id_usuario, :fecha_pago, :monto, :metodo_pago, :comprobante, :estado)'
            );

            $intentos = 0;
            while (true) {
                try {
                    $stmtInsPago->execute([
                        ':id_alquiler' => $idAlquiler,
                        ':id_usuario'  => $idUsuario,
                        ':fecha_pago'  => $pago->getFechaPago(),
                        ':monto'       => $pago->getMonto(),
                        ':metodo_pago' => $pago->getMetodoPago(),
                        ':comprobante' => $pago->getComprobante(),
                        ':estado'      => 'Valido',
                    ]);
                    break;
                } catch (PDOException $ex) {
                    $esDuplicado = $ex->getCode() === '23000';
                    $esAuto      = preg_match('/^COMP-\d{8}-[0-9A-F]{4}$/', $pago->getComprobante()) === 1;
                    if ($esDuplicado && $esAuto && $intentos < 3) {
                        $intentos++;
                        $pago->generarComprobante();
                        continue;
                    }
                    if ($esDuplicado) {
                        throw new InvalidArgumentException(
                            sprintf('El comprobante "%s" ya está registrado.', $pago->getComprobante()),
                            0,
                            $ex
                        );
                    }
                    throw $ex;
                }
            }

            $idPago = (int) $this->pdo->lastInsertId();
            $pago->asignarId($idPago);

            // 5. Si la deuda llegó a 0.00, actualizar el estado del alquiler a 'Pagado'
            if ($alquiler->getEstado() === Alquiler::ESTADO_PAGADO) {
                $stmtUpd = $this->pdo->prepare(
                    'UPDATE alquileres SET estado = :estado WHERE id_alquiler = :id_alquiler'
                );
                $stmtUpd->execute([
                    ':estado'      => Alquiler::ESTADO_PAGADO,
                    ':id_alquiler' => $idAlquiler,
                ]);
            }

            // 6. Registrar auditoría en bitacora_pagos (REQ-SEG-01)
            $stmtBit = $this->pdo->prepare(
                'INSERT INTO bitacora_pagos (id_usuario, id_pago, accion, detalle, ip_origen)
                 VALUES (:id_usuario, :id_pago, :accion, :detalle, :ip_origen)'
            );
            $stmtBit->execute([
                ':id_usuario' => $idUsuario,
                ':id_pago'    => $idPago,
                ':accion'     => 'REGISTRO_PAGO',
                ':detalle'    => sprintf(
                    'Alquiler #%d | Monto: %s | Método: %s | Comprobante: %s | Saldo: %s',
                    $idAlquiler,
                    $pago->getMonto(),
                    $pago->getMetodoPago(),
                    $pago->getComprobante(),
                    $alquiler->calcularDeudaPendiente()
                ),
                ':ip_origen'  => $_SERVER['REMOTE_ADDR'] ?? null,
            ]);

            $this->pdo->commit();

            return $pago->getComprobante();
        } catch (Throwable $ex) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $ex;
        }
    }

    /**
     * Consulta la deuda pendiente por matrícula de estudiante o código de casillero (REQ-USU-01 / CU-04).
     * Prioriza el alquiler Activo más reciente; si no hay activo, muestra el último Pagado/Cancelado.
     *
     * @return array{
     *     id_alquiler: int,
     *     estado_alquiler: string,
     *     fecha_inicio: string,
     *     fecha_fin: string,
     *     meses_contratados: int,
     *     estudiante: array{id_estudiante: int, matricula: string, nombre_completo: string, ci: string, correo: string, telefono: string},
     *     casillero: array{id_casillero: int, codigo: string, ubicacion: string, tarifa_mensual: string, estado: string},
     *     monto_total: string,
     *     total_pagado: string,
     *     deuda_pendiente: string,
     *     pagos: list<array{id_pago: int, fecha_pago: string, monto: string, metodo_pago: string, comprobante: string, registrado_por: string}>
     * }|null
     */
    public function consultarDeuda(string $criterio): ?array
    {
        $criterio = strtoupper(trim($criterio));
        if ($criterio === '') {
            return null;
        }

        // Con EMULATE_PREPARES = false no se puede repetir el mismo marcador nombrado
        $stmt = $this->pdo->prepare(
            "SELECT a.id_alquiler, a.fecha_inicio, a.fecha_fin, a.meses_contratados, a.monto_total, a.estado,
                    e.id_estudiante, e.matricula, e.nombre_completo, e.ci, e.correo, e.telefono,
                    c.id_casillero, c.codigo, c.ubicacion, c.tarifa_mensual, c.estado AS casillero_estado
             FROM alquileres a
             INNER JOIN estudiantes e ON e.id_estudiante = a.id_estudiante
             INNER JOIN casilleros  c ON c.id_casillero  = a.id_casillero
             WHERE e.matricula = :matricula OR c.codigo = :codigo
             ORDER BY FIELD(a.estado, 'Activo', 'Pagado', 'Cancelado'), a.id_alquiler DESC
             LIMIT 1"
        );
        $stmt->execute([
            ':matricula' => $criterio,
            ':codigo'    => $criterio,
        ]);
        $fila = $stmt->fetch();

        if ($fila === false) {
            return null;
        }

        $idAlquiler = (int) $fila['id_alquiler'];

        // Historial de pagos válidos con el usuario que los registró
        $stmtPagos = $this->pdo->prepare(
            'SELECT p.id_pago, p.fecha_pago, p.monto, p.metodo_pago, p.comprobante, u.username AS registrado_por
             FROM pagos p
             INNER JOIN usuarios u ON u.id_usuario = p.id_usuario
             WHERE p.id_alquiler = :id_alquiler AND p.estado = :estado
             ORDER BY p.fecha_pago ASC, p.id_pago ASC'
        );
        $stmtPagos->execute([
            ':id_alquiler' => $idAlquiler,
            ':estado'      => 'Valido',
        ]);
        $filasPagos = $stmtPagos->fetchAll();

        $pagosDominio   = [];
        $historialPagos = [];
        foreach ($filasPagos as $fp) {
            $pagosDominio[] = new Pago(
                (int) $fp['id_pago'],
                (string) $fp['fecha_pago'],
                (string) $fp['monto'],
                (string) $fp['metodo_pago'],
                (string) $fp['comprobante']
            );
            $historialPagos[] = [
                'id_pago'        => (int) $fp['id_pago'],
                'fecha_pago'     => (string) $fp['fecha_pago'],
                'monto'          => bcadd((string) $fp['monto'], '0', 2),
                'metodo_pago'    => (string) $fp['metodo_pago'],
                'comprobante'    => (string) $fp['comprobante'],
                'registrado_por' => (string) $fp['registrado_por'],
            ];
        }

        $alquiler   = $this->reconstruirAlquiler($fila, $pagosDominio);
        $estudiante = $alquiler->getEstudiante();
        $casillero  = $alquiler->getCasillero();

        return [
            'id_alquiler'       => $idAlquiler,
            'estado_alquiler'   => $alquiler->getEstado(),
            'fecha_inicio'      => $alquiler->getFechaInicio(),
            'fecha_fin'         => $alquiler->getFechaFin(),
            'meses_contratados' => $alquiler->getMesesContratados(),
            'estudiante'        => [
                'id_estudiante'   => (int) $estudiante->getIdEstudiante(),
                'matricula'       => $estudiante->getMatricula(),
                'nombre_completo' => $estudiante->getNombreCompleto(),
                'ci'              => $estudiante->getCi(),
                'correo'          => $estudiante->getCorreo(),
                'telefono'        => $estudiante->getTelefono(),
            ],
            'casillero'         => [
                'id_casillero'   => (int) $casillero->getIdCasillero(),
                'codigo'         => $casillero->getCodigo(),
                'ubicacion'      => $casillero->getUbicacion(),
                'tarifa_mensual' => $casillero->getTarifaMensual(),
                'estado'         => $casillero->getEstado(),
            ],
            'monto_total'       => $alquiler->getMontoTotal(),
            'total_pagado'      => $alquiler->calcularTotalPagado(),
            'deuda_pendiente'   => $alquiler->calcularDeudaPendiente(),
            'pagos'             => $historialPagos,
        ];
    }

    /**
     * Lista los alquileres con estado 'Activo' junto con su deuda exacta calculada en BCMath.
     *
     * @return list<array{
     *     id_alquiler: int,
     *     matricula: string,
     *     nombre_completo: string,
     *     codigo_casillero: string,
     *     ubicacion: string,
     *     fecha_inicio: string,
     *     fecha_fin: string,
     *     meses_contratados: int,
     *     monto_total: string,
     *     total_pagado: string,
     *     deuda_pendiente: string
     * }>
     */
    public function listarAlquileresActivos(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id_alquiler, a.fecha_inicio, a.fecha_fin, a.meses_contratados, a.monto_total, a.estado,
                    e.id_estudiante, e.matricula, e.nombre_completo, e.ci, e.correo, e.telefono,
                    c.id_casillero, c.codigo, c.ubicacion, c.tarifa_mensual, c.estado AS casillero_estado
             FROM alquileres a
             INNER JOIN estudiantes e ON e.id_estudiante = a.id_estudiante
             INNER JOIN casilleros  c ON c.id_casillero  = a.id_casillero
             WHERE a.estado = :estado
             ORDER BY a.id_alquiler DESC'
        );
        $stmt->execute([':estado' => Alquiler::ESTADO_ACTIVO]);

        $resultado = [];
        foreach ($stmt->fetchAll() as $fila) {
            $idAlquiler = (int) $fila['id_alquiler'];
            $pagos      = $this->obtenerPagosValidos($idAlquiler);
            $alquiler   = $this->reconstruirAlquiler($fila, $pagos);

            $resultado[] = [
                'id_alquiler'       => $idAlquiler,
                'matricula'         => $alquiler->getEstudiante()->getMatricula(),
                'nombre_completo'   => $alquiler->getEstudiante()->getNombreCompleto(),
                'codigo_casillero'  => $alquiler->getCasillero()->getCodigo(),
                'ubicacion'         => $alquiler->getCasillero()->getUbicacion(),
                'fecha_inicio'      => $alquiler->getFechaInicio(),
                'fecha_fin'         => $alquiler->getFechaFin(),
                'meses_contratados' => $alquiler->getMesesContratados(),
                'monto_total'       => $alquiler->getMontoTotal(),
                'total_pagado'      => $alquiler->calcularTotalPagado(),
                'deuda_pendiente'   => $alquiler->calcularDeudaPendiente(),
            ];
        }

        return $resultado;
    }

    /**
     * @return list<Pago>
     */
    private function obtenerPagosValidos(int $idAlquiler): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id_pago, fecha_pago, monto, metodo_pago, comprobante
             FROM pagos
             WHERE id_alquiler = :id_alquiler AND estado = :estado
             ORDER BY fecha_pago ASC, id_pago ASC'
        );
        $stmt->execute([
            ':id_alquiler' => $idAlquiler,
            ':estado'      => 'Valido',
        ]);

        $pagos = [];
        foreach ($stmt->fetchAll() as $fp) {
            $pagos[] = new Pago(
                (int) $fp['id_pago'],
                (string) $fp['fecha_pago'],
                (string) $fp['monto'],
                (string) $fp['metodo_pago'],
                (string) $fp['comprobante']
            );
        }

        return $pagos;
    }

    /**
     * @param array<string, mixed> $fila
     * @param list<Pago>           $pagos
     */
    private function reconstruirAlquiler(array $fila, array $pagos): Alquiler
    {
        $estudiante = new Estudiante(
            (int) $fila['id_estudiante'],
            (string) $fila['matricula'],
            (string) $fila['nombre_completo'],
            (string) $fila['ci'],
            (string) $fila['correo'],
            (string) $fila['telefono']
        );

        $casillero = new Casillero(
            (int) $fila['id_casillero'],
            (string) $fila['codigo'],
            (string) $fila['ubicacion'],
            (string) $fila['tarifa_mensual'],
            (string) $fila['casillero_estado']
        );

        return new Alquiler(
            (int) $fila['id_alquiler'],
            $estudiante,
            $casillero,
            (string) $fila['fecha_inicio'],
            (string) $fila['fecha_fin'],
            (int) $fila['meses_contratados'],
            (string) $fila['monto_total'],
            (string) $fila['estado'],
            $pagos
        );
    }
}
