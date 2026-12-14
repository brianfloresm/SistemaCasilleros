<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/Security.php';

$usuario = Security::usuarioActual();

if ($usuario === null) {
    header('Location: login.php');
    exit;
}

if ($usuario['rol'] === Usuario::ROL_ADMIN) {
    header('Location: estudiantes.php');
    exit;
}

header('Location: consultar_deuda.php');
exit;
