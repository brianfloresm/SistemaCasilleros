<?php

declare(strict_types=1);

/**
 * Pruebas unitarias de caja blanca (sin dependencias externas).
 * Ejecución:
 *   C:\xampp\php\php.exe tests\pruebas_caja_blanca.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo puede ejecutarse por consola (CLI).');
}

error_reporting(E_ALL);
set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
    throw new ErrorException($msg, 0, $no, $file, $line);
});

require_once __DIR__ . '/../models/Estudiante.php';
require_once __DIR__ . '/../models/Casillero.php';
require_once __DIR__ . '/../models/Pago.php';
require_once __DIR__ . '/../models/Alquiler.php';
require_once __DIR__ . '/../models/Usuario.php';

$pasadas  = 0;
$fallidas = 0;

function verificar(string $codigo, string $descripcion, bool $condicion): void
{
    global $pasadas, $fallidas;
    $etiqueta = $condicion ? 'OK   ' : 'FALLO';
    echo sprintf("[%s] %-10s %s%s", $etiqueta, $codigo, $descripcion, PHP_EOL);
    if ($condicion) {
        $pasadas++;
    } else {
        $fallidas++;
    }
}

echo "=== PRUEBAS UNITARIAS DE CAJA BLANCA (PHP " . PHP_VERSION . ") ===" . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------------
// CP-CB-01: Pago::validarMonto()
//   Casos: -20.00, 0.00, monto válido y monto mayor a la deuda
// ---------------------------------------------------------------------
$deudaRef = '100.00';

// 1) Monto negativo (-20.00): rechazado en constructor y también devuelve false en validarMonto()
$negativoRechazadoConstructor = false;
try {
    new Pago(null, '2026-02-01', '-20.00', Pago::METODO_EFECTIVO);
} catch (InvalidArgumentException) {
    $negativoRechazadoConstructor = true;
}

$pagoNegativo = new Pago(null, '2026-02-01', '1.00', Pago::METODO_EFECTIVO);
$propMonto    = new ReflectionProperty(Pago::class, 'monto');
$propMonto->setValue($pagoNegativo, '-20.00');
verificar(
    'CP-CB-01a',
    'Pago::validarMonto() rechaza monto negativo (-20.00)',
    $negativoRechazadoConstructor && $pagoNegativo->validarMonto($deudaRef) === false
);

// 2) Monto cero (0.00)
$pagoCero = new Pago(null, '2026-02-01', '0.00', Pago::METODO_EFECTIVO);
verificar(
    'CP-CB-01b',
    'Pago::validarMonto() rechaza monto cero (0.00)',
    $pagoCero->validarMonto($deudaRef) === false
);

// 3) Monto válido (45.50 <= 100.00)
$pagoValido = new Pago(null, '2026-02-01', '45.50', Pago::METODO_QR);
verificar(
    'CP-CB-01c',
    'Pago::validarMonto() acepta monto válido (45.50 <= 100.00)',
    $pagoValido->validarMonto($deudaRef) === true
);

// 4) Monto mayor a la deuda (100.01 > 100.00)
$pagoExcedido = new Pago(null, '2026-02-01', '100.01', Pago::METODO_TRANSFERENCIA);
verificar(
    'CP-CB-01d',
    'Pago::validarMonto() rechaza monto mayor a la deuda (100.01 > 100.00)',
    $pagoExcedido->validarMonto($deudaRef) === false
);

// ---------------------------------------------------------------------
// CP-CB-02 y CP-CB-03: Alquiler::calcularDeudaPendiente()
//   0 pagos, pago parcial, pago total y prueba decimal exacta:
//   33.33 * 3 - 49.99 = 50.00
// ---------------------------------------------------------------------
$estudiante = new Estudiante(1, 'MAT-2026-001', 'Ana María López', '8452109 LP', 'ana@ejemplo.edu', '71234567');
$casillero  = new Casillero(1, 'A-101', 'Bloque A, Piso 1', '33.33');
$alquiler   = Alquiler::nuevo($estudiante, $casillero, '2026-01-01', 3); // 33.33 * 3 = 99.99

// 0 pagos
verificar(
    'CP-CB-02a',
    'Alquiler sin pagos: montoTotal = 99.99 y deuda = 99.99',
    $alquiler->getMontoTotal() === '99.99' && $alquiler->calcularDeudaPendiente() === '99.99'
);

// Pago parcial + precisión decimal exacta: 33.33 * 3 - 49.99 = 50.00
$alquiler->registrarPago(new Pago(null, '2026-01-10', '49.99', Pago::METODO_EFECTIVO));
verificar(
    'CP-CB-02b',
    'Pago parcial exacto BCMath: 33.33 * 3 - 49.99 = 50.00 (sigue Activo)',
    $alquiler->calcularDeudaPendiente() === '50.00' && $alquiler->getEstado() === Alquiler::ESTADO_ACTIVO
);

// Pago total restante (50.00) -> deuda 0.00 y estado Pagado
$alquiler->registrarPago(new Pago(null, '2026-01-20', '50.00', Pago::METODO_QR));
verificar(
    'CP-CB-03',
    'Pago total liquida deuda a 0.00 y cambia estado a Pagado',
    $alquiler->calcularDeudaPendiente() === '0.00' && $alquiler->getEstado() === Alquiler::ESTADO_PAGADO
);

// ---------------------------------------------------------------------
// CP-CB-04: Usuario::tienePermiso()
//   ADMIN vs ESTUDIANTE para REGISTRAR_PAGO
// ---------------------------------------------------------------------
$admin      = Usuario::crear('admin', 'admin123', Usuario::ROL_ADMIN);
$estUsuario = Usuario::crear('estudiante', 'est123', Usuario::ROL_ESTUDIANTE);

verificar(
    'CP-CB-04a',
    'Usuario ADMIN tiene permiso REGISTRAR_PAGO',
    $admin->tienePermiso(Usuario::ACCION_REGISTRAR_PAGO) === true
);

verificar(
    'CP-CB-04b',
    'Usuario ESTUDIANTE NO tiene permiso REGISTRAR_PAGO (sí CONSULTAR_DEUDA)',
    $estUsuario->tienePermiso(Usuario::ACCION_REGISTRAR_PAGO) === false
        && $estUsuario->tienePermiso(Usuario::ACCION_CONSULTAR_DEUDA) === true
);

echo PHP_EOL . sprintf("Resumen: %d OK, %d FALLO%s", $pasadas, $fallidas, PHP_EOL);
exit($fallidas === 0 ? 0 : 1);
