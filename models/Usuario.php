<?php

declare(strict_types=1);

/**
 * Entidad Usuario: autenticación y autorización por rol (REQ-SEG-01).
 */
final class Usuario
{
    public const ROL_ADMIN      = 'ADMIN';
    public const ROL_ESTUDIANTE = 'ESTUDIANTE';
    public const ROLES = [self::ROL_ADMIN, self::ROL_ESTUDIANTE];

    public const ACCION_REGISTRAR_ESTUDIANTE = 'REGISTRAR_ESTUDIANTE';
    public const ACCION_REGISTRAR_CASILLERO  = 'REGISTRAR_CASILLERO';
    public const ACCION_REGISTRAR_PAGO       = 'REGISTRAR_PAGO';
    public const ACCION_CONSULTAR_DEUDA      = 'CONSULTAR_DEUDA';

    /** Matriz de permisos (lista blanca: lo que no está aquí, está prohibido). */
    private const PERMISOS = [
        self::ROL_ADMIN => [
            self::ACCION_REGISTRAR_ESTUDIANTE,
            self::ACCION_REGISTRAR_CASILLERO,
            self::ACCION_REGISTRAR_PAGO,
            self::ACCION_CONSULTAR_DEUDA,
        ],
        self::ROL_ESTUDIANTE => [
            self::ACCION_CONSULTAR_DEUDA,
        ],
    ];

    public const PASSWORD_MIN = 6;

    public function __construct(
        private ?int $idUsuario,
        private string $username,
        private string $passwordHash,
        private string $rol
    ) {
        if ($idUsuario !== null && $idUsuario <= 0) {
            throw new InvalidArgumentException('El id del usuario debe ser un entero positivo.');
        }

        $username = trim($username);
        if (preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username) !== 1) {
            throw new InvalidArgumentException('Usuario inválido (3-50 caracteres: letras, números, _ . -).');
        }
        $this->username = $username;

        // Impide guardar por error una contraseña en texto plano: debe ser un hash reconocido por PHP.
        if (password_get_info($passwordHash)['algo'] === null) {
            throw new InvalidArgumentException('El password_hash no es un hash válido generado con password_hash().');
        }

        if (!in_array($rol, self::ROLES, true)) {
            throw new InvalidArgumentException('Rol inválido. Permitidos: ' . implode(', ', self::ROLES) . '.');
        }
    }

    /** Fábrica: crea un usuario nuevo hasheando la contraseña en plano. */
    public static function crear(string $username, string $passwordPlano, string $rol): self
    {
        if (mb_strlen($passwordPlano) < self::PASSWORD_MIN) {
            throw new InvalidArgumentException(sprintf('La contraseña debe tener al menos %d caracteres.', self::PASSWORD_MIN));
        }
        return new self(null, $username, password_hash($passwordPlano, PASSWORD_DEFAULT), $rol);
    }

    public function autenticar(string $passwordPlano): bool
    {
        return $passwordPlano !== '' && password_verify($passwordPlano, $this->passwordHash);
    }

    public function tienePermiso(string $accion): bool
    {
        return in_array($accion, self::PERMISOS[$this->rol] ?? [], true);
    }

    /** true si el hash usa un algoritmo/costo desactualizado (re-hashear tras un login exitoso). */
    public function necesitaRehash(): bool
    {
        return password_needs_rehash($this->passwordHash, PASSWORD_DEFAULT);
    }

    public function esAdmin(): bool
    {
        return $this->rol === self::ROL_ADMIN;
    }

    /** Asigna el id generado por la BD tras un INSERT (solo una vez). */
    public function asignarId(int $id): void
    {
        if ($this->idUsuario !== null) {
            throw new LogicException('El usuario ya tiene un id asignado.');
        }
        if ($id <= 0) {
            throw new InvalidArgumentException('El id debe ser un entero positivo.');
        }
        $this->idUsuario = $id;
    }

    public function getIdUsuario(): ?int
    {
        return $this->idUsuario;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    /** Solo para persistencia en el repositorio; nunca mostrar en vistas. */
    public function getPasswordHash(): string
    {
        return $this->passwordHash;
    }

    public function getRol(): string
    {
        return $this->rol;
    }

    /** Oculta el hash en var_dump()/print_r() para no filtrarlo en depuración. */
    public function __debugInfo(): array
    {
        return [
            'idUsuario'    => $this->idUsuario,
            'username'     => $this->username,
            'passwordHash' => '***',
            'rol'          => $this->rol,
        ];
    }
}
