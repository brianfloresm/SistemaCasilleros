<?php

declare(strict_types=1);

/**
 * Entidad Estudiante (REQ-DOM-01 / CU-01).
 */
final class Estudiante
{
    /** @var list<Alquiler> */
    private array $alquileres = [];

    /**
     * @param list<Alquiler> $alquileres
     */
    public function __construct(
        private ?int $idEstudiante,
        private string $matricula,
        private string $nombreCompleto,
        private string $ci,
        private string $correo,
        private string $telefono,
        array $alquileres = []
    ) {
        if ($idEstudiante !== null && $idEstudiante <= 0) {
            throw new InvalidArgumentException('El id del estudiante debe ser un entero positivo.');
        }

        $this->matricula = self::validar(
            strtoupper($matricula), '/^[A-Z0-9-]{3,20}$/', 'Matrícula inválida (3-20 caracteres: letras, números o guiones).'
        );
        $this->nombreCompleto = self::validar(
            preg_replace('/\s+/u', ' ', $nombreCompleto) ?? '',
            "/^[\p{L}][\p{L} .'-]{2,149}$/u",
            'Nombre completo inválido (3-150 caracteres, solo letras y espacios).'
        );
        $this->ci = self::validar(
            strtoupper($ci), '/^[A-Z0-9 -]{4,20}$/', 'CI inválido (4-20 caracteres: números, letras, espacios o guiones).'
        );

        $correo = trim($correo);
        if (mb_strlen($correo) > 120 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Correo electrónico inválido.');
        }
        $this->correo = strtolower($correo);

        $this->telefono = self::validar(
            $telefono, '/^\+?[0-9][0-9 -]{6,19}$/', 'Teléfono inválido (7-20 dígitos, puede iniciar con +).'
        );

        foreach ($alquileres as $alquiler) {
            $this->agregarAlquiler($alquiler);
        }
    }

    /**
     * Suma exacta (BCMath, escala 2) de la deuda pendiente de sus alquileres.
     * Los alquileres 'Cancelado' no generan deuda.
     */
    public function obtenerDeudaTotal(): string
    {
        $total = '0.00';
        foreach ($this->alquileres as $alquiler) {
            if ($alquiler->getEstado() === Alquiler::ESTADO_CANCELADO) {
                continue;
            }
            $total = bcadd($total, $alquiler->calcularDeudaPendiente(), 2);
        }
        return $total;
    }

    /** @return list<Alquiler> */
    public function listarAlquileres(): array
    {
        return $this->alquileres;
    }

    public function agregarAlquiler(mixed $alquiler): void
    {
        if (!$alquiler instanceof Alquiler) {
            throw new InvalidArgumentException('Solo se pueden agregar objetos Alquiler.');
        }
        if ($alquiler->getEstudiante()->getMatricula() !== $this->matricula) {
            throw new InvalidArgumentException('El alquiler pertenece a otro estudiante.');
        }
        if (in_array($alquiler, $this->alquileres, true)) {
            return; // ya agregado (misma instancia)
        }
        $this->alquileres[] = $alquiler;
    }

    /** Asigna el id generado por la BD tras un INSERT (solo una vez). */
    public function asignarId(int $id): void
    {
        if ($this->idEstudiante !== null) {
            throw new LogicException('El estudiante ya tiene un id asignado.');
        }
        if ($id <= 0) {
            throw new InvalidArgumentException('El id debe ser un entero positivo.');
        }
        $this->idEstudiante = $id;
    }

    public function getIdEstudiante(): ?int
    {
        return $this->idEstudiante;
    }

    public function getMatricula(): string
    {
        return $this->matricula;
    }

    public function getNombreCompleto(): string
    {
        return $this->nombreCompleto;
    }

    public function getCi(): string
    {
        return $this->ci;
    }

    public function getCorreo(): string
    {
        return $this->correo;
    }

    public function getTelefono(): string
    {
        return $this->telefono;
    }

    private static function validar(string $valor, string $regex, string $mensaje): string
    {
        $valor = trim($valor);
        if (preg_match($regex, $valor) !== 1) {
            throw new InvalidArgumentException($mensaje);
        }
        return $valor;
    }
}
