<?php

declare(strict_types=1);

require_once __DIR__ . '/Estudiante.php';
require_once __DIR__ . '/Casillero.php';
require_once __DIR__ . '/Pago.php';

/**
 * Entidad Alquiler: asignación de un Casillero a un Estudiante.
 * Encapsula toda la lógica financiera (REQ-MAN-01, REQ-SIS-02):
 *   Deuda = (meses_contratados * tarifa_mensual) - suma(pagos válidos)
 */
final class Alquiler
{
    public const ESTADO_ACTIVO    = 'Activo';
    public const ESTADO_PAGADO    = 'Pagado';
    public const ESTADO_CANCELADO = 'Cancelado';
    public const ESTADOS = [self::ESTADO_ACTIVO, self::ESTADO_PAGADO, self::ESTADO_CANCELADO];

    public const MESES_MIN = 1;
    public const MESES_MAX = 60;

    private const REGEX_MONTO = '/^\d{1,8}(\.\d{1,2})?$/';

    private string $montoTotal;
    private string $estado;
    /** @var list<Pago> Solo pagos válidos */
    private array $pagos = [];

    /**
     * @param string|null $montoTotal Monto pactado (desde BD). Si es null se calcula con la tarifa actual.
     * @param list<Pago>  $pagos      Pagos válidos ya registrados.
     */
    public function __construct(
        private ?int $idAlquiler,
        private Estudiante $estudiante,
        private Casillero $casillero,
        private string $fechaInicio,
        private string $fechaFin,
        private int $mesesContratados,
        ?string $montoTotal = null,
        string $estado = self::ESTADO_ACTIVO,
        array $pagos = []
    ) {
        if ($idAlquiler !== null && $idAlquiler <= 0) {
            throw new InvalidArgumentException('El id del alquiler debe ser un entero positivo.');
        }

        $this->fechaInicio = self::validarFecha($fechaInicio, 'inicio');
        $this->fechaFin    = self::validarFecha($fechaFin, 'fin');
        if ($this->fechaFin <= $this->fechaInicio) { // comparación segura en formato Y-m-d
            throw new InvalidArgumentException('La fecha de fin debe ser posterior a la fecha de inicio.');
        }

        self::validarMeses($mesesContratados);

        if ($montoTotal === null) {
            $this->montoTotal = $this->calcularMontoTotal();
        } else {
            $montoTotal = trim($montoTotal);
            if (preg_match(self::REGEX_MONTO, $montoTotal) !== 1) {
                throw new InvalidArgumentException('Monto total inválido (no negativo, hasta 2 decimales).');
            }
            $this->montoTotal = bcadd($montoTotal, '0', 2);
        }

        if (!in_array($estado, self::ESTADOS, true)) {
            throw new InvalidArgumentException('Estado de alquiler inválido. Permitidos: ' . implode(', ', self::ESTADOS) . '.');
        }
        $this->estado = $estado;

        foreach ($pagos as $pago) {
            if (!$pago instanceof Pago) {
                throw new InvalidArgumentException('La lista de pagos solo admite objetos Pago.');
            }
            $this->asegurarComprobanteNoRepetido($pago);
            $this->pagos[] = $pago; // históricos: ya fueron validados al registrarse
        }
    }

    /**
     * Fábrica para CU-02: crea un alquiler nuevo, calcula fecha fin y monto,
     * marca el casillero como Ocupado y lo vincula al estudiante.
     */
    public static function nuevo(Estudiante $estudiante, Casillero $casillero, string $fechaInicio, int $mesesContratados): self
    {
        if (!$casillero->estaDisponible()) {
            throw new DomainException(sprintf(
                'El casillero %s no está disponible (estado: %s).',
                $casillero->getCodigo(),
                $casillero->getEstado()
            ));
        }
        self::validarMeses($mesesContratados);
        $fechaInicio = self::validarFecha($fechaInicio, 'inicio');

        $alquiler = new self(
            null,
            $estudiante,
            $casillero,
            $fechaInicio,
            self::sumarMeses($fechaInicio, $mesesContratados),
            $mesesContratados
        );

        $casillero->cambiarEstado(Casillero::ESTADO_OCUPADO);
        $estudiante->agregarAlquiler($alquiler);

        return $alquiler;
    }

    public function calcularMontoTotal(): string
    {
        return bcmul((string) $this->mesesContratados, $this->casillero->getTarifaMensual(), 2);
    }

    public function calcularTotalPagado(): string
    {
        $total = '0.00';
        foreach ($this->pagos as $pago) {
            $total = bcadd($total, $pago->getMonto(), 2);
        }
        return $total;
    }

    public function calcularDeudaPendiente(): string
    {
        return bcsub($this->montoTotal, $this->calcularTotalPagado(), 2);
    }

    /**
     * Registra un pago validando el monto contra la deuda pendiente.
     *
     * @throws InvalidArgumentException si el monto no es válido o el comprobante está repetido.
     * @throws DomainException          si el alquiler está cancelado.
     */
    public function registrarPago(Pago $pago): void
    {
        if ($this->estado === self::ESTADO_CANCELADO) {
            throw new DomainException('No se pueden registrar pagos en un alquiler cancelado.');
        }

        $this->asegurarComprobanteNoRepetido($pago);

        $deudaPendiente = $this->calcularDeudaPendiente();
        if (!$pago->validarMonto($deudaPendiente)) {
            throw new InvalidArgumentException(sprintf(
                'Monto inválido (%s). Debe ser mayor a 0.00 y no superar la deuda pendiente de %s.',
                $pago->getMonto(),
                $deudaPendiente
            ));
        }

        $this->pagos[] = $pago;

        if (bccomp($this->calcularDeudaPendiente(), '0.00', 2) === 0) {
            $this->estado = self::ESTADO_PAGADO;
        }
    }

    /** Cancela el alquiler y libera el casillero. */
    public function cancelar(): void
    {
        if ($this->estado === self::ESTADO_CANCELADO) {
            throw new DomainException('El alquiler ya está cancelado.');
        }
        $this->estado = self::ESTADO_CANCELADO;
        $this->casillero->cambiarEstado(Casillero::ESTADO_DISPONIBLE);
    }

    /** Asigna el id generado por la BD tras un INSERT (solo una vez). */
    public function asignarId(int $id): void
    {
        if ($this->idAlquiler !== null) {
            throw new LogicException('El alquiler ya tiene un id asignado.');
        }
        if ($id <= 0) {
            throw new InvalidArgumentException('El id debe ser un entero positivo.');
        }
        $this->idAlquiler = $id;
    }

    /** @return list<Pago> */
    public function listarPagos(): array
    {
        return $this->pagos;
    }

    public function getIdAlquiler(): ?int
    {
        return $this->idAlquiler;
    }

    public function getEstudiante(): Estudiante
    {
        return $this->estudiante;
    }

    public function getCasillero(): Casillero
    {
        return $this->casillero;
    }

    public function getFechaInicio(): string
    {
        return $this->fechaInicio;
    }

    public function getFechaFin(): string
    {
        return $this->fechaFin;
    }

    public function getMesesContratados(): int
    {
        return $this->mesesContratados;
    }

    public function getMontoTotal(): string
    {
        return $this->montoTotal;
    }

    public function getEstado(): string
    {
        return $this->estado;
    }

    private function asegurarComprobanteNoRepetido(Pago $pago): void
    {
        foreach ($this->pagos as $existente) {
            if ($existente === $pago || $existente->getComprobante() === $pago->getComprobante()) {
                throw new InvalidArgumentException('El comprobante ' . $pago->getComprobante() . ' ya está registrado.');
            }
        }
    }

    private static function validarMeses(int $meses): void
    {
        if ($meses < self::MESES_MIN || $meses > self::MESES_MAX) {
            throw new InvalidArgumentException(sprintf(
                'Los meses contratados deben estar entre %d y %d.',
                self::MESES_MIN,
                self::MESES_MAX
            ));
        }
    }

    private static function validarFecha(string $fecha, string $campo): string
    {
        $fecha = trim($fecha);
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if ($dt === false || $dt->format('Y-m-d') !== $fecha) {
            throw new InvalidArgumentException("Fecha de {$campo} inválida (formato AAAA-MM-DD).");
        }
        return $fecha;
    }

    /** Suma meses sin desbordes de calendario (31-ene + 1 mes = 28/29-feb, no 3-mar). */
    private static function sumarMeses(string $fecha, int $meses): string
    {
        [$anio, $mes, $dia] = array_map('intval', explode('-', $fecha));

        $indice     = ($mes - 1) + $meses;
        $anioDest   = $anio + intdiv($indice, 12);
        $mesDest    = ($indice % 12) + 1;
        $ultimoDia  = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $anioDest, $mesDest)))->format('t');

        return sprintf('%04d-%02d-%02d', $anioDest, $mesDest, min($dia, $ultimoDia));
    }
}
