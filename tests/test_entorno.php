<?php

declare(strict_types=1);

/**
 * Verificación rápida del entorno (ejecutar por consola):
 *   C:\xampp\php\php.exe tests\test_entorno.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo CLI.');
}

require_once __DIR__ . '/../config/Database.php';

$fallos = 0;

function check(string $descripcion, bool $ok, int &$fallos): void
{
    echo ($ok ? '[OK]   ' : '[FAIL] ') . $descripcion . PHP_EOL;
    if (!$ok) {
        $fallos++;
    }
}

check('PHP >= 8.2 (actual ' . PHP_VERSION . ')', version_compare(PHP_VERSION, '8.2.0', '>='), $fallos);
check('Extensión pdo_mysql', extension_loaded('pdo_mysql'), $fallos);
check('Extensión bcmath', extension_loaded('bcmath'), $fallos);

if (extension_loaded('bcmath')) {
    // 0.1 + 0.2 con float da 0.30000000000000004; con BCMath es exacto.
    check('BCMath exacto: 0.10 + 0.20 = 0.30', bcadd('0.10', '0.20', 2) === '0.30', $fallos);
    check('BCMath: 3 * 25.50 - 50.00 = 26.50', bcsub(bcmul('3', '25.50', 2), '50.00', 2) === '26.50', $fallos);
}

try {
    $pdo = Database::getInstance()->getConnection();
    check('Conexión a casilleros_db', true, $fallos);

    $stmt = $pdo->prepare(
        'SELECT TABLE_NAME, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = :db'
    );
    $stmt->execute([':db' => 'casilleros_db']);
    $tablas = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    foreach (['usuarios', 'estudiantes', 'casilleros', 'alquileres', 'pagos', 'bitacora_pagos'] as $t) {
        check("Tabla {$t} existe con utf8mb4_unicode_ci", ($tablas[$t] ?? '') === 'utf8mb4_unicode_ci', $fallos);
    }

    $n = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE username IN ('admin','estudiante')")->fetchColumn();
    check('Usuarios iniciales creados (ejecute setup_usuarios.php)', $n === 2, $fallos);
} catch (Throwable $e) {
    check('Conexión a casilleros_db: ' . $e->getMessage(), false, $fallos);
}

echo PHP_EOL . ($fallos === 0 ? 'Entorno listo.' : "{$fallos} verificación(es) fallida(s).") . PHP_EOL;
exit($fallos === 0 ? 0 : 1);
