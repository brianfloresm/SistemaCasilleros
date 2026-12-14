<?php

declare(strict_types=1);

require_once __DIR__ . '/../models/Usuario.php';

/**
 * Utilidades de seguridad web (REQ-SEG-01):
 * - Sesiones seguras con expiración por inactividad y regeneración de ID.
 * - Protección CSRF (random_bytes + hash_equals).
 * - Escape contra XSS (htmlspecialchars UTF-8).
 * - Control de acceso por autenticación y rol (HTTP 403).
 */
final class Security
{
    /** Tiempo máximo de inactividad de sesión en segundos (30 minutos). */
    public const TIEMPO_INACTIVIDAD = 1800;

    private const KEY_USUARIO       = 'auth_usuario';
    private const KEY_ULTIMO_ACCESO = 'auth_ultimo_acceso';
    private const KEY_CSRF          = 'csrf_token';

    /**
     * Inicia la sesión con parámetros seguros y controla la expiración por inactividad.
     */
    public static function iniciarSesionSegura(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            ini_set('session.use_only_cookies', '1');
            ini_set('session.use_strict_mode', '1');

            $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? null) == 443);

            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'secure'   => $esHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            session_start();
        }

        // Control de expiración por inactividad
        if (isset($_SESSION[self::KEY_ULTIMO_ACCESO])) {
            $inactivo = time() - (int) $_SESSION[self::KEY_ULTIMO_ACCESO];
            if ($inactivo > self::TIEMPO_INACTIVIDAD) {
                self::cerrarSesion();
                session_start();
                $_SESSION['sesion_expirada'] = true;
            }
        }

        $_SESSION[self::KEY_ULTIMO_ACCESO] = time();
    }

    /**
     * Registra al usuario autenticado en sesión regenerando el ID (previene session fixation).
     */
    public static function autenticarSesion(Usuario $usuario): void
    {
        self::iniciarSesionSegura();
        session_regenerate_id(true);

        $_SESSION[self::KEY_USUARIO] = [
            'id_usuario' => $usuario->getIdUsuario(),
            'username'   => $usuario->getUsername(),
            'rol'        => $usuario->getRol(),
        ];
        $_SESSION[self::KEY_ULTIMO_ACCESO] = time();
        unset($_SESSION[self::KEY_CSRF], $_SESSION['sesion_expirada']);
    }

    /**
     * Destruye la sesión actual y elimina su cookie.
     */
    public static function cerrarSesion(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'],
                    'domain'   => $params['domain'],
                    'secure'   => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?: 'Lax',
                ]
            );
        }

        session_destroy();
    }

    /**
     * Devuelve los datos del usuario autenticado o null si no hay sesión.
     *
     * @return array{id_usuario: int|null, username: string, rol: string}|null
     */
    public static function usuarioActual(): ?array
    {
        self::iniciarSesionSegura();
        $usuario = $_SESSION[self::KEY_USUARIO] ?? null;

        return is_array($usuario) ? $usuario : null;
    }

    /**
     * Genera (o devuelve el existente) un token CSRF criptográficamente seguro.
     */
    public static function generarCsrfToken(): string
    {
        self::iniciarSesionSegura();

        if (empty($_SESSION[self::KEY_CSRF]) || !is_string($_SESSION[self::KEY_CSRF])) {
            $_SESSION[self::KEY_CSRF] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::KEY_CSRF];
    }

    /**
     * Valida el token CSRF en tiempo constante (hash_equals).
     */
    public static function validarCsrfToken(?string $token): bool
    {
        self::iniciarSesionSegura();

        $esperado = $_SESSION[self::KEY_CSRF] ?? null;
        if (!is_string($esperado) || !is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($esperado, $token);
    }

    /**
     * Escapa texto para salida HTML segura (prevención XSS).
     */
    public static function e(?string $valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Exige que el usuario esté autenticado; si no lo está, redirige al login.
     *
     * @return array{id_usuario: int|null, username: string, rol: string}
     */
    public static function requerirLogin(string $loginUrl = 'login.php'): array
    {
        $usuario = self::usuarioActual();
        if ($usuario === null) {
            header('Location: ' . $loginUrl);
            exit;
        }

        return $usuario;
    }

    /**
     * Exige un rol específico; si el usuario no lo posee, responde HTTP 403.
     *
     * @return array{id_usuario: int|null, username: string, rol: string}
     */
    public static function requerirRol(string $rol): array
    {
        $usuario = self::requerirLogin();

        if ($usuario['rol'] !== $rol) {
            http_response_code(403);
            header('Content-Type: text/html; charset=UTF-8');
            header('X-Content-Type-Options: nosniff');
            echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">'
                . '<title>403 - Acceso denegado</title></head><body>'
                . '<h1>403 - Acceso denegado</h1>'
                . '<p>No tiene permisos suficientes para acceder a este recurso '
                . '(se requiere rol <strong>' . self::e($rol) . '</strong>).</p>'
                . '<p><a href="index.php">Volver al inicio</a></p>'
                . '</body></html>';
            exit;
        }

        return $usuario;
    }
}
