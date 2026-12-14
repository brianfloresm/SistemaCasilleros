<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/Security.php';
require_once __DIR__ . '/../repositories/PagoRepository.php';

// CU-03: Solo ADMIN puede registrar pagos
$usuario = Security::requerirRol(Usuario::ROL_ADMIN);

$pagoRepo = new PagoRepository();
$exito    = null;
$error    = null;

$form = [
    'id_alquiler' => '',
    'fecha_pago'  => date('Y-m-d'),
    'monto'       => '',
    'metodo_pago' => Pago::METODO_EFECTIVO,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;

    foreach ($form as $k => $_) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }

    if (!Security::validarCsrfToken($token)) {
        $error = 'Token de seguridad inválido. Recargue la página e intente nuevamente.';
    } else {
        try {
            $idAlquiler = (int) $form['id_alquiler'];
            if ($idAlquiler <= 0) {
                throw new InvalidArgumentException('Seleccione un alquiler activo.');
            }

            $pago = new Pago(
                null,
                $form['fecha_pago'],
                $form['monto'],
                $form['metodo_pago']
            );

            $comprobante = $pagoRepo->registrarPagoAtomico(
                $idAlquiler,
                $pago,
                (int) $usuario['id_usuario']
            );

            $exito = sprintf(
                'Pago registrado por %s (%s). Comprobante generado: %s',
                $pago->getMonto(),
                $pago->getMetodoPago(),
                $comprobante
            );

            $form = [
                'id_alquiler' => '',
                'fecha_pago'  => date('Y-m-d'),
                'monto'       => '',
                'metodo_pago' => Pago::METODO_EFECTIVO,
            ];
        } catch (InvalidArgumentException | DomainException $ex) {
            $error = $ex->getMessage();
        } catch (Throwable $ex) {
            error_log('[pagos:registrar] ' . $ex->getMessage());
            $error = 'Error inesperado al registrar el pago.';
        }
    }
}

$alquileresActivos = [];
try {
    $alquileresActivos = $pagoRepo->listarAlquileresActivos();
} catch (Throwable $ex) {
    error_log('[pagos:listar] ' . $ex->getMessage());
    $error = $error ?? 'No se pudieron cargar los alquileres activos.';
}

$tituloPagina = 'Registrar Pagos';
$csrfToken    = Security::generarCsrfToken();

require __DIR__ . '/includes/header.php';
?>

<h1 class="h4 mb-3">Registro de Pagos de Alquiler (CU-03)</h1>

<?php if ($exito !== null): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <strong>¡Éxito!</strong> <?= Security::e($exito) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
<?php endif; ?>

<?php if ($error !== null): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?= Security::e($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-12 col-lg-5">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white fw-semibold">Nuevo Pago</div>
            <div class="card-body">
                <?php if ($alquileresActivos === []): ?>
                    <div class="alert alert-info mb-0 small">
                        No existen alquileres activos con deuda pendiente.
                    </div>
                <?php else: ?>
                    <form method="post" action="pagos.php">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">

                        <div class="mb-3">
                            <label for="id_alquiler" class="form-label">Alquiler Activo *</label>
                            <select class="form-select" id="id_alquiler" name="id_alquiler" required>
                                <option value="">-- Seleccione un alquiler --</option>
                                <?php foreach ($alquileresActivos as $alq): ?>
                                    <option value="<?= $alq['id_alquiler'] ?>"
                                        <?= $form['id_alquiler'] === (string) $alq['id_alquiler'] ? 'selected' : '' ?>>
                                        <?= Security::e(sprintf(
                                            '#%d | %s - %s (Casillero %s) | Deuda: %s',
                                            $alq['id_alquiler'],
                                            $alq['matricula'],
                                            $alq['nombre_completo'],
                                            $alq['codigo_casillero'],
                                            $alq['deuda_pendiente']
                                        )) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <label for="monto" class="form-label">Monto a Pagar *</label>
                                <input type="number" step="0.01" min="0.01" class="form-control" id="monto"
                                       name="monto" placeholder="0.00" required
                                       value="<?= Security::e($form['monto']) ?>">
                            </div>
                            <div class="col-sm-6">
                                <label for="fecha_pago" class="form-label">Fecha de Pago *</label>
                                <input type="date" class="form-control" id="fecha_pago" name="fecha_pago" required
                                       value="<?= Security::e($form['fecha_pago']) ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="metodo_pago" class="form-label">Método de Pago *</label>
                            <select class="form-select" id="metodo_pago" name="metodo_pago" required>
                                <?php foreach (Pago::METODOS as $metodo): ?>
                                    <option value="<?= Security::e($metodo) ?>"
                                        <?= $form['metodo_pago'] === $metodo ? 'selected' : '' ?>>
                                        <?= Security::e($metodo) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-success w-100">Registrar Pago</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Alquileres Activos y Saldos</span>
                <span class="badge bg-primary"><?= count($alquileresActivos) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Estudiante</th>
                            <th>Casillero</th>
                            <th class="text-end">Total</th>
                            <th class="text-end">Pagado</th>
                            <th class="text-end">Deuda</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($alquileresActivos === []): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">Sin alquileres activos.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($alquileresActivos as $alq): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= Security::e($alq['matricula']) ?></div>
                                    <div class="text-muted"><?= Security::e($alq['nombre_completo']) ?></div>
                                </td>
                                <td>
                                    <span class="badge bg-secondary"><?= Security::e($alq['codigo_casillero']) ?></span>
                                </td>
                                <td class="text-end font-monospace"><?= Security::e($alq['monto_total']) ?></td>
                                <td class="text-end font-monospace text-success"><?= Security::e($alq['total_pagado']) ?></td>
                                <td class="text-end font-monospace fw-bold text-danger"><?= Security::e($alq['deuda_pendiente']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
