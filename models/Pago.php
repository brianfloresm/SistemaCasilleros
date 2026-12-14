<?php

declare(strict_types=1);

/**
 * Entidad Pago (REQ-DOM-03 / CU-03).
 * Un objeto Pago dentro de un Alquiler representa siempre un pago VÁLIDO:
 * los pagos anulados (pagos.estado = 'Anulado') no se cargan en el dominio.
 */
final class Pago
{
    public const METODO_EFECTIVO      = 'Efectivo';
    public const METODO_TRANSFERENCIA = 'Transferencia';
    public const METODO_TARJETA       = 'Tarjeta';
    public const METODO_QR            = 'QR';
    public const METODOS = [self::METODO_EFECTIVO, self::METODO_TRANSFERENCIA, self::METODO_TARJETA, self::METODO_QR];

    /** Hasta 8 enteros y 2 decimales => cabe en DECIMAL(10,2). Sin signo. */
    private const REGEX_MONTO       = '/^\d{1,8}(\.\d{1,2})?$/';
    private const REGEX_COMPROBANTE = '/^[A-Z0-9-]{4,50}$/';

    /**
     * @param string $comprobante Si se deja vacío se genera automáticamente (COMP-YYYYMMDD-XXXX).
     */
    public function __construct(
        private ?int $idPago,
        private string $fechaPago,
        private string $monto,
        private string $metodoPago,
        private string $comprobante = ''
    ) {
        if ($idPago !== null && $idPago <= 0) {
            throw new InvalidArgumentException('El id del pago debe ser un entero positivo.');
        }

        $this->fechaPago = self::validarFecha($fechaPago);

        $monto = trim($monto);
        if (!self::esMontoValido($monto)) {
            throw new InvalidArgumentException('El monto debe ser numérico, no negativo y con hasta 2 decimales (ej. 25.50).');
        }
        $this->monto = bcadd($monto, '0', 2);

        if (!in_array($metodoPago, self::METODOS, true)) {
            throw new InvalidArgumentException('Método de pago inválido. Permitidos: ' . implode(', ', self::METODOS) . '.');
        }

        $comprobante = strtoupper(trim($comprobante));
        if ($comprobante === '') {
            $this->generarComprobante();
        } elseif (!preg_match(self::REGEX_COMPROBANTE, $comprobante)) {
            throw new InvalidArgumentException('Comprobante inválido (4-50 caracteres: letras, números o guiones).');
        } else {
            $this->comprobante = $comprobante;
        }
    }

    /**
     * REQ-SIS-01: el monto debe ser numérico válido, mayor a 0.00 y no superar la deuda pendiente.
     */
    public function validarMonto(string $deudaPendiente): bool
    {
        if (!self::esMontoValido($this->monto) || !self::esMontoValido($deudaPendiente)) {
            return false; // evita ValueError de BCMath ante cadenas no numéricas o deudas negativas
        }

        return bccomp($this->monto, '0.00', 2) === 1
            && bccomp($this->monto, $deudaPendiente, 2) <= 0;
    }

    /**
     * Genera un código tipo COMP-20261213-A3F9 con aleatoriedad criptográfica.
     * La unicidad definitiva la garantiza el índice UNIQUE de la BD (el repositorio reintenta si colisiona).
     */
    public function generarComprobante(): string
    {
        if ($this->idPago !== null) {
            throw new LogicException('No se puede regenerar el comprobante de un pago ya registrado.');
        }

        $this->comprobante = sprintf(
            'COMP-%s-%s',
            str_replace('-', '', $this->fechaPago),
            strtoupper(bin2hex(random_bytes(2)))
        );

        return $this->comprobante;
    }

    /** Asigna el id generado por la BD tras un INSERT (solo una vez). */
    public function asignarId(int $id): void
    {
        if ($this->idPago !== null) {
            throw new LogicException('El pago ya tiene un id asignado.');
        }
        if ($id <= 0) {
            throw new InvalidArgumentException('El id debe ser un entero positivo.');
        }
        $this->idPago = $id;
    }

    public function getIdPago(): ?int
    {
        return $this->idPago;
    }

    public function getFechaPago(): string
    {
        return $this->fechaPago;
    }

    public function getMonto(): string
    {
        return $this->monto;
    }

    public function getMetodoPago(): string
    {
        return $this->metodoPago;
    }

    public function getComprobante(): string
    {
        return $this->comprobante;
    }

    private static function esMontoValido(string $valor): bool
    {
        return preg_match(self::REGEX_MONTO, $valor) === 1;
    }

    private static function validarFecha(string $fecha): string
    {
        $fecha = trim($fecha);
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if ($dt === false || $dt->format('Y-m-d') !== $fecha) {
            throw new InvalidArgumentException('Fecha de pago inválida (formato AAAA-MM-DD).');
        }
        return $fecha;
    }
}
