<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Casillero.php';
require_once __DIR__ . '/../models/Estudiante.php';
require_once __DIR__ . '/../models/Alquiler.php';

/**
 * Repositorio PDO para Casillero y creación atómica de Alquiler (REQ-DOM-02 / CU-02).
 */
final class CasilleroRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
    }

    /**
     * Registra un nuevo casillero validando que el código sea único.
     *
     * @throws DomainException si el código ya existe.
     */
    public function registrar(Casillero $c): Casillero
    {
        $check = $this->pdo->prepare(
            'SELECT 1 FROM casilleros WHERE codigo = :codigo LIMIT 1'
        );
        $check->execute([':codigo' => $c->getCodigo()]);
        if ($check->fetchColumn() !== false) {
            throw new DomainException(
                sprintf('Ya existe un casillero registrado con el código "%s".', $c->getCodigo())
            );
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO casilleros (codigo, ubicacion, tarifa_mensual, estado)
             VALUES (:codigo, :ubicacion, :tarifa_mensual, :estado)'
        );

        try {
            $stmt->execute([
                ':codigo'         => $c->getCodigo(),
                ':ubicacion'      => $c->getUbicacion(),
                ':tarifa_mensual' => $c->getTarifaMensual(),
                ':estado'         => $c->getEstado(),
            ]);
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                throw new DomainException(
                    sprintf('Ya existe un casillero registrado con el código "%s".', $c->getCodigo()),
                    0,
                    $ex
                );
            }
            throw $ex;
        }

        $c->asignarId((int) $this->pdo->lastInsertId());

        return $c;
    }

    /**
     * @return list<Casillero>
     */
    public function listarTodos(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id_casillero, codigo, ubicacion, tarifa_mensual, estado
             FROM casilleros
             ORDER BY codigo ASC'
        );
        $stmt->execute();

        $lista = [];
        foreach ($stmt->fetchAll() as $fila) {
            $lista[] = $this->mapear($fila);
        }

        return $lista;
    }

    /**
     * @return list<Casillero>
     */
    public function listarDisponibles(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id_casillero, codigo, ubicacion, tarifa_mensual, estado
             FROM casilleros
             WHERE estado = :estado
             ORDER BY codigo ASC'
        );
        $stmt->execute([':estado' => Casillero::ESTADO_DISPONIBLE]);

        $lista = [];
        foreach ($stmt->fetchAll() as $fila) {
            $lista[] = $this->mapear($fila);
        }

        return $lista;
    }

    /**
     * Crea un alquiler en una transacción PDO:
     * bloquea el casillero, valida disponibilidad, calcula monto_total con Alquiler::calcularMontoTotal()
     * (BCMath), inserta el alquiler y marca el casillero como 'Ocupado'.
     *
     * @throws DomainException          si el estudiante/casillero no existe o no está disponible.
     * @throws InvalidArgumentException si la fecha o los meses son inválidos.
     */
    public function crearAlquiler(int $idEstudiante, int $idCasillero, string $fechaInicio, int $meses): Alquiler
    {
        $this->pdo->beginTransaction();

        try {
            // Bloquea la fila del casillero para evitar doble asignación concurrente
            $stmtCas = $this->pdo->prepare(
                'SELECT id_casillero, codigo, ubicacion, tarifa_mensual, estado
                 FROM casilleros
                 WHERE id_casillero = :id
                 FOR UPDATE'
            );
            $stmtCas->execute([':id' => $idCasillero]);
            $filaCas = $stmtCas->fetch();

            if ($filaCas === false) {
                throw new DomainException('El casillero seleccionado no existe.');
            }
            $casillero = $this->mapear($filaCas);

            $stmtEst = $this->pdo->prepare(
                'SELECT id_estudiante, matricula, nombre_completo, ci, correo, telefono
                 FROM estudiantes
                 WHERE id_estudiante = :id
                 LIMIT 1'
            );
            $stmtEst->execute([':id' => $idEstudiante]);
            $filaEst = $stmtEst->fetch();

            if ($filaEst === false) {
                throw new DomainException('El estudiante seleccionado no existe.');
            }

            $estudiante = new Estudiante(
                (int) $filaEst['id_estudiante'],
                (string) $filaEst['matricula'],
                (string) $filaEst['nombre_completo'],
                (string) $filaEst['ci'],
                (string) $filaEst['correo'],
                (string) $filaEst['telefono']
            );

            // Valida disponibilidad, calcula fecha_fin y monto_total con BCMath, y cambia estado a 'Ocupado'
            $alquiler   = Alquiler::nuevo($estudiante, $casillero, $fechaInicio, $meses);
            $montoTotal = $alquiler->calcularMontoTotal();

            $stmtIns = $this->pdo->prepare(
                'INSERT INTO alquileres
                    (id_estudiante, id_casillero, fecha_inicio, fecha_fin, meses_contratados, monto_total, estado)
                 VALUES
                    (:id_estudiante, :id_casillero, :fecha_inicio, :fecha_fin, :meses_contratados, :monto_total, :estado)'
            );
            $stmtIns->execute([
                ':id_estudiante'     => $idEstudiante,
                ':id_casillero'      => $idCasillero,
                ':fecha_inicio'      => $alquiler->getFechaInicio(),
                ':fecha_fin'         => $alquiler->getFechaFin(),
                ':meses_contratados' => $alquiler->getMesesContratados(),
                ':monto_total'       => $montoTotal,
                ':estado'            => $alquiler->getEstado(),
            ]);

            $alquiler->asignarId((int) $this->pdo->lastInsertId());

            $stmtUpd = $this->pdo->prepare(
                'UPDATE casilleros SET estado = :estado WHERE id_casillero = :id'
            );
            $stmtUpd->execute([
                ':estado' => Casillero::ESTADO_OCUPADO,
                ':id'     => $idCasillero,
            ]);

            $this->pdo->commit();

            return $alquiler;
        } catch (Throwable $ex) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $ex;
        }
    }

    /**
     * @param array<string, mixed> $fila
     */
    private function mapear(array $fila): Casillero
    {
        return new Casillero(
            (int) $fila['id_casillero'],
            (string) $fila['codigo'],
            (string) $fila['ubicacion'],
            (string) $fila['tarifa_mensual'],
            (string) $fila['estado']
        );
    }
}
