<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/Security.php';
require_once __DIR__ . '/../repositories/PagoRepository.php';

// CU-04: Accesible para ADMIN y ESTUDIANTE autenticados
Security::requerirLogin();

$criterio  = trim((string) ($_GET['criterio'] ?? ''));
$resultado = null;
$error     = null;
$buscado   = $criterio !== '';

if ($buscado) {
    try {
        $pagoRepo  = new PagoRepository();
        $resultado = $pagoRepo->consultarDeuda($criterio);
    } catch (Throwable $ex) {
        error_log('[consultar_deuda] ' . $ex->getMessage());
        $error = 'Error al consultar la deuda. Intente nuevamente.';
    }
}

$tituloPagina = 'Consultar Deuda';

require __DIR__ . '/includes/header.php';
?>

<h1 class="h4 mb-3">Consulta de Deuda Pendiente (CU-04)</h1>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <form method="get" action="consultar_deuda.php" class="row g-2 align-items-end">
            <div class="col-12 col-md-8">
                <label for="criterio" class="form-label">Matrícula del Estudiante o Código de Casillero</label>
                <input type="text" class="form-control" id="criterio" name="criterio"
                       placeholder="Ej. MAT-2026-001 o A-101" required
                       value="<?= Security::e($criterio) ?>">
            </div>
            <div class="col-12 col-md-4 d-grid">
                <button type="submit" class="btn btn-primary">Buscar</button>
            </div>
        </form>
    </div>
</div>

<?php if ($error !== null): ?>
    <div class="alert alert-danger"><?= Security::e($error) ?></div>
<?php elseif ($buscado && $resultado === null): ?>
    <div class="alert alert-warning">
        No se encontró ningún alquiler registrado para <strong><?= Security::e($criterio) ?></strong>.
    </div>
<?php elseif ($resultado !== null): ?>
    <?php
    $sinDeuda    = bccomp($resultado['deuda_pendiente'], '0.00', 2) === 0;
    $esCancelado = $resultado['estado_alquiler'] === Alquiler::ESTADO_CANCELADO;

    if ($esCancelado) {
        $claseEstado = 'bg-secondary text-white';
        $textoEstado = 'Cancelado';
    } elseif ($sinDeuda) {
        $claseEstado = 'bg-success text-white';
        $textoEstado = 'Al día';
    } else {
        $claseEstado = 'bg-danger text-white';
        $textoEstado = 'Con deuda';
    }
    ?>

    <!-- Tarjeta de estado -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header <?= $claseEstado ?> d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Estado de Cuenta: <?= Security::e($textoEstado) ?></span>
            <span class="badge bg-light text-dark">Alquiler #<?= (int) $resultado['id_alquiler'] ?></span>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-3 small">
                <div class="col-12 col-md-6">
                    <div class="text-muted">Estudiante</div>
                    <div class="fw-semibold">
                        <?= Security::e($resultado['estudiante']['nombre_completo']) ?>
                        (<?= Security::e($resultado['estudiante']['matricula']) ?>)
                    </div>
                    <div class="text-muted">
                        CI: <?= Security::e($resultado['estudiante']['ci']) ?> &middot;
                        <?= Security::e($resultado['estudiante']['correo']) ?>
                    </div>
                </div>
                <div class="col-12 col-md-6">
                    <div class="text-muted">Casillero y Vigencia</div>
                    <div class="fw-semibold">
                        Casillero <?= Security::e($resultado['casillero']['codigo']) ?> &mdash;
                        <?= Security::e($resultado['casillero']['ubicacion']) ?>
                    </div>
                    <div class="text-muted">
                        <?= Security::e($resultado['fecha_inicio']) ?> al <?= Security::e($resultado['fecha_fin']) ?>
                        (<?= (int) $resultado['meses_contratados'] ?> mes(es) &times;
                        <?= Security::e($resultado['casillero']['tarifa_mensual']) ?>)
                    </div>
                </div>
            </div>

            <div class="row g-3 text-center">
                <div class="col-12 col-md-4">
                    <div class="p-3 bg-light rounded border">
                        <div class="small text-muted">Monto Total</div>
                        <div class="fs-4 fw-bold font-monospace"><?= Security::e($resultado['monto_total']) ?></div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="p-3 bg-light rounded border">
                        <div class="small text-muted">Total Abonado</div>
                        <div class="fs-4 fw-bold font-monospace text-success"><?= Security::e($resultado['total_pagado']) ?></div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="p-3 bg-light rounded border">
                        <div class="small text-muted">Deuda Pendiente</div>
                        <div class="fs-4 fw-bold font-monospace <?= $sinDeuda ? 'text-success' : 'text-danger' ?>">
                            <?= Security::e($resultado['deuda_pendiente']) ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Historial de pagos -->
    <div class="card shadow-sm border-0">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Historial de Pagos Válidos</span>
            <span class="badge bg-secondary"><?= count($resultado['pagos']) ?></span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-striped align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Fecha</th>
                        <th>Comprobante</th>
                        <th>Método</th>
                        <th>Registrado por</th>
                        <th class="text-end">Monto</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($resultado['pagos'] === []): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">
                            Aún no se han registrado pagos para este alquiler.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($resultado['pagos'] as $p): ?>
                        <tr>
                            <td><?= Security::e($p['fecha_pago']) ?></td>
                            <td class="font-monospace fw-semibold"><?= Security::e($p['comprobante']) ?></td>
                            <td><?= Security::e($p['metodo_pago']) ?></td>
                            <td><?= Security::e($p['registrado_por']) ?></td>
                            <td class="text-end font-monospace fw-semibold"><?= Security::e($p['monto']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
