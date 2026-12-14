<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/Security.php';
require_once __DIR__ . '/../repositories/UsuarioRepository.php';

Security::iniciarSesionSegura();

if (Security::usuarioActual() !== null) {
    header('Location: index.php');
    exit;
}

$error    = null;
$aviso    = null;
$username = '';

if (!empty($_SESSION['sesion_expirada'])) {
    $aviso = 'Su sesión expiró por inactividad. Inicie sesión nuevamente.';
    unset($_SESSION['sesion_expirada']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $token    = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;

    if (!Security::validarCsrfToken($token)) {
        $error = 'Token de seguridad inválido. Recargue la página e intente de nuevo.';
    } elseif ($username === '' || $password === '') {
        $error = 'Ingrese usuario y contraseña.';
    } else {
        try {
            $repo    = new UsuarioRepository();
            $usuario = $repo->buscarPorUsername($username);

            if ($usuario !== null && $usuario->autenticar($password)) {
                Security::autenticarSesion($usuario);
                header('Location: index.php');
                exit;
            }

            $error = 'Usuario o contraseña incorrectos.';
        } catch (Throwable $ex) {
            error_log('[login] ' . $ex->getMessage());
            $error = 'Error al conectar con el sistema. Verifique la base de datos.';
        }
    }
}

$tituloPagina = 'Iniciar Sesión';
$csrfToken    = Security::generarCsrfToken();

require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center mt-5">
    <div class="col-12 col-sm-8 col-md-5 col-lg-4">
        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h1 class="h4 text-center mb-1">Sistema de Casilleros</h1>
                <p class="text-muted text-center small mb-4">Control de Pagos de Alquiler</p>

                <?php if ($aviso !== null): ?>
                    <div class="alert alert-warning py-2 small"><?= Security::e($aviso) ?></div>
                <?php endif; ?>

                <?php if ($error !== null): ?>
                    <div class="alert alert-danger py-2 small"><?= Security::e($error) ?></div>
                <?php endif; ?>

                <form method="post" action="login.php" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">

                    <div class="mb-3">
                        <label for="username" class="form-label">Usuario</label>
                        <input type="text" class="form-control" id="username" name="username"
                               value="<?= Security::e($username) ?>" required autofocus autocomplete="username">
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">Contraseña</label>
                        <input type="password" class="form-control" id="password" name="password"
                               required autocomplete="current-password">
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Ingresar</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
