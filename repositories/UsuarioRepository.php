<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Usuario.php';

/**
 * Repositorio PDO para la entidad Usuario.
 */
final class UsuarioRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
    }

    public function buscarPorUsername(string $username): ?Usuario
    {
        $username = trim($username);
        if ($username === '') {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT id_usuario, username, password_hash, rol
             FROM usuarios
             WHERE username = :username
             LIMIT 1'
        );
        $stmt->execute([':username' => $username]);
        $fila = $stmt->fetch();

        if ($fila === false) {
            return null;
        }

        return new Usuario(
            (int) $fila['id_usuario'],
            (string) $fila['username'],
            (string) $fila['password_hash'],
            (string) $fila['rol']
        );
    }
}
