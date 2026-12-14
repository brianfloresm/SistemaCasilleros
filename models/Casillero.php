<?php

declare(strict_types=1);

/**
 * Entidad Casillero (REQ-DOM-02 / CU-02).
 * La tarifa es string con 2 decimales exactos (nunca float), compatible con DECIMAL(10,2).
 */
final class Casillero
{
    public const ESTADO_DISPONIBLE    = 'Disponible';
    public const ESTADO_OCUPADO       = 'Ocupado';
    public const ESTADO_MANTENIMIENTO = 'Mantenimiento';
    public const ESTADOS = [self::ESTADO_DISPONIBLE, self::ESTADO_OCUPADO, self::ESTADO_MANTENIMIENTO];

    /** Hasta 8 enteros y 2 decimales => cabe en DECIMAL(10,2). Sin signo. */
    private const REGEX_MONTO = '/^\d{1,8}(\.\d{1,2})?$/';

    public function __construct(
        private ?int $idCasillero,
        private string $codigo,
        private string $ubicacion,
        private string $tarifaMensual,
        private string $estado = self::ESTADO_DISPONIBLE
    ) {
        if ($idCasillero !== null && $idCasillero <= 0) {
            throw new InvalidArgumentException('El id del casillero debe ser un entero positivo.');
        }

        $codigo = strtoupper(trim($codigo));
        if (!preg_match('/^[A-Z0-9-]{1,20}$/', $codigo)) {
            throw new InvalidArgumentException('Código de casillero inválido (1-20 caracteres: letras, números o guiones).');
        }
        $this->codigo = $codigo;

        $ubicacion = trim($ubicacion);
        if ($ubicacion === '' || mb_strlen($ubicacion) > 120) {
            throw new InvalidArgumentException('La ubicación es obligatoria (máximo 120 caracteres).');
        }
        $this->ubicacion = $ubicacion;

        $tarifaMensual = trim($tarifaMensual);
        if (!preg_match(self::REGEX_MONTO, $tarifaMensual) || bccomp($tarifaMensual, '0.00', 2) !== 1) {
            throw new InvalidArgumentException('La tarifa mensual debe ser un monto mayor a 0.00 con hasta 2 decimales.');
        }
        $this->tarifaMensual = bcadd($tarifaMensual, '0', 2); // normaliza: "25.5" -> "25.50"

        $this->estado = self::validarEstado($estado);
    }

    public function cambiarEstado(string $nuevoEstado): void
    {
        $this->estado = self::validarEstado($nuevoEstado);
    }

    public function estaDisponible(): bool
    {
        return $this->estado === self::ESTADO_DISPONIBLE;
    }

    /** Asigna el id generado por la BD tras un INSERT (solo una vez). */
    public function asignarId(int $id): void
    {
        if ($this->idCasillero !== null) {
            throw new LogicException('El casillero ya tiene un id asignado.');
        }
        if ($id <= 0) {
            throw new InvalidArgumentException('El id debe ser un entero positivo.');
        }
        $this->idCasillero = $id;
    }

    public function getIdCasillero(): ?int
    {
        return $this->idCasillero;
    }

    public function getCodigo(): string
    {
        return $this->codigo;
    }

    public function getUbicacion(): string
    {
        return $this->ubicacion;
    }

    public function getTarifaMensual(): string
    {
        return $this->tarifaMensual;
    }

    public function getEstado(): string
    {
        return $this->estado;
    }

    private static function validarEstado(string $estado): string
    {
        if (!in_array($estado, self::ESTADOS, true)) {
            throw new InvalidArgumentException(
                'Estado de casillero inválido. Valores permitidos: ' . implode(', ', self::ESTADOS) . '.'
            );
        }
        return $estado;
    }
}
