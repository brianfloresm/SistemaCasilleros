<?php

declare(strict_types=1);

/**
 * Plantilla de cabecera compartida con Bootstrap 5 y barra de navegación filtrada por rol.
 * Variables esperadas antes del require:
 *   - string $tituloPagina (opcional)
 */

require_once __DIR__ . '/../../config/Security.php';

$tituloPagina  = isset($tituloPagina) && is_string($tituloPagina) ? $tituloPagina : 'Control de Casilleros';
$usuarioSesion = Security::usuarioActual();
$paginaActual  = basename($_SERVER['PHP_SELF'] ?? '');
$esAdmin       = $usuarioSesion !== null && $usuarioSesion['rol'] === Usuario::ROL_ADMIN;

header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= Security::e($tituloPagina) ?> - Sistema de Casilleros</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
</head>
<body class="bg-light d-flex flex-column min-vh-100">

<?php if ($usuarioSesion !== null): ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-semibold" href="index.php">Casilleros Estudiantiles</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navPrincipal"
                aria-controls="navPrincipal" aria-expanded="false" aria-label="Menú">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navPrincipal">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <?php if ($esAdmin): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $paginaActual === 'estudiantes.php' ? 'active fw-semibold' : '' ?>"
                           href="estudiantes.php">Estudiantes</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $paginaActual === 'casilleros.php' ? 'active fw-semibold' : '' ?>"
                           href="casilleros.php">Casilleros y Alquileres</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $paginaActual === 'pagos.php' ? 'active fw-semibold' : '' ?>"
                           href="pagos.php">Registrar Pagos</a>
                    </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="nav-link <?= $paginaActual === 'consultar_deuda.php' ? 'active fw-semibold' : '' ?>"
                       href="consultar_deuda.php">Consultar Deuda</a>
                </li>
            </ul>

            <div class="d-flex align-items-center gap-3 text-white">
                <span class="small">
                    <?= Security::e($usuarioSesion['username']) ?>
                    <span class="badge bg-light text-primary ms-1"><?= Security::e($usuarioSesion['rol']) ?></span>
                </span>
                <a class="btn btn-outline-light btn-sm" href="logout.php">Cerrar Sesión</a>
            </div>
        </div>
    </div>
</nav>
<?php endif; ?>

<main class="container my-4 flex-grow-1">
