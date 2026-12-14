<?php

declare(strict_types=1);

/**
 * Conexión PDO centralizada (MySQL/MariaDB de XAMPP).
 *
 * - ERRMODE_EXCEPTION: todo error SQL lanza PDOException.
 * - EMULATE_PREPARES = false: sentencias preparadas reales en el servidor.
 * - Todas las propiedades declaradas explícitamente (PHP 8.2, sin propiedades dinámicas).
 */
final class Database
{
    private const CHARSET   = 'utf8mb4';
    private const COLLATION = 'utf8mb4_unicode_ci';

    private static ?Database $instance = null;

    private ?PDO $connection = null;

    public function __construct(
        private readonly string $host = 'localhost',
        private readonly int $port = 3306,
        private readonly string $dbName = 'casilleros_db',
        private readonly string $username = 'root',
        private readonly string $password = ''
    ) {
    }

    /** Instancia compartida con la configuración por defecto de XAMPP. */
    public static function getInstance(): self
    {
        return self::$instance ??= new self();
    }

    public function getConnection(): PDO
    {
        if ($this->connection instanceof PDO) {
            return $this->connection;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $this->host,
            $this->port,
            $this->dbName,
            self::CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => sprintf("SET NAMES %s COLLATE %s", self::CHARSET, self::COLLATION),
        ];

        try {
            $this->connection = new PDO($dsn, $this->username, $this->password, $options);
        } catch (PDOException $e) {
            // Se registra el detalle técnico, pero nunca se expone al usuario (credenciales, host...).
            error_log('[Database] Error de conexión: ' . $e->getMessage());
            throw new RuntimeException(
                'No se pudo conectar a la base de datos. Verifique que MySQL esté iniciado en XAMPP '
                . 'y que "casilleros_db" haya sido importada.',
                (int) $e->getCode()
            );
        }

        return $this->connection;
    }

    /** Evita clonar la instancia compartida. */
    private function __clone(): void
    {
    }
}
