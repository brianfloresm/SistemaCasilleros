<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/Security.php';

Security::cerrarSesion();
header('Location: login.php');
exit;
