<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/Security.php';
require_once __DIR__ . '/../repositories/CasilleroRepository.php';
require_once __DIR__ . '/../repositories/EstudianteRepository.php';

// CU-02: Solo ADMIN puede registrar casilleros y crear alquileres
Security::requerirRol(Usuario::ROL_ADMIN);

$casilleroRepo  = new CasilleroRepository();
$estudianteRepo = new EstudianteRepository();

$exito = null;
$error = null;

$formCas = [
    'codigo'         => '',
    'ubicacion'      => '',
    'tarifa_mensual' => '',
    'estado'         => Casillero::ESTADO_DISPONIBLE,
];

$formAlq = [
    'id_estudiante' => '',
    'id_casillero'  => '',
    'fecha_inicio'  => date('Y-m-d'),
    'meses'         => '3',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token  = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;
    $accion = (string) ($_POST['accion'] ?? '');

    if (!Security::validarCsrfToken($token)) {
        $error = 'Token de seguridad inválido. Recargue la página e intente nuevamente.';
    } elseif ($accion === 'registrar_casillero') {
        foreach ($formCas as $k => $_) {
            $formCas[$k] = trim((string) ($_POST[$k] ?? ''));
        }
        try {
            $casillero = new Casillero(
                null,
                $formCas['codigo'],
                $formCas['ubicacion'],
                $formCas['tarifa_mensual'],
                $formCas['estado']
            );
            $casilleroRepo->registrar($casillero);

            $exito = sprintf(
                'Casillero "%s" registrado (tarifa: %s / mes).',
                $casillero->getCodigo(),
                $casillero->getTarifaMensual()
            );
            $formCas = [
                'codigo'         => '',
                'ubicacion'      => '',
                'tarifa_mensual' => '',
                'estado'         => Casillero::ESTADO_DISPONIBLE,
            ];
        } catch (InvalidArgumentException | DomainException $ex) {
            $error = $ex->getMessage();
        } catch (Throwable $ex) {
            error_log('[casilleros:registrar] ' . $ex->getMessage());
            $error = 'Error inesperado al registrar el casillero.';
        }
    } elseif ($accion === 'crear_alquiler') {
        foreach ($formAlq as $k => $_) {
            $formAlq[$k] = trim((string) ($_POST[$k] ?? ''));
        }
        try {
            $idEstudiante = (int) $formAlq['id_estudiante'];
            $idCasillero  = (int) $formAlq['id_casillero'];
            $meses        = (int) $formAlq['meses'];

            if ($idEstudiante <= 0 || $idCasillero <= 0) {
                throw new InvalidArgumentException('Seleccione un estudiante y un casillero disponible.');
            }

            $alquiler = $casilleroRepo->crearAlquiler(
                $idEstudiante,
                $idCasillero,
                $formAlq['fecha_inicio'],
                $meses
            );

            $exito = sprintf(
                'Alquiler #%d creado: casillero %s asignado a %s (%d mes(es), hasta %s). Monto total: %s.',
                (int) $alquiler->getIdAlquiler(),
                $alquiler->getCasillero()->getCodigo(),
                $alquiler->getEstudiante()->getNombreCompleto(),
                $alquiler->getMesesContratados(),
                $alquiler->getFechaFin(),
                $alquiler->getMontoTotal()
            );
            $formAlq = [
                'id_estudiante' => '',
                'id_casillero'  => '',
                'fecha_inicio'  => date('Y-m-d'),
                'meses'         => '3',
            ];
        } catch (InvalidArgumentException | DomainException $ex) {
            $error = $ex->getMessage();
        } catch (Throwable $ex) {
            error_log('[casilleros:alquiler] ' . $ex->getMessage());
            $error = 'Error inesperado al crear el alquiler.';
        }
    } else {
        $error = 'Acción no reconocida.';
    }
}

$casilleros  = [];
$disponibles = [];
$estudiantes = [];

try {
    $casilleros  = $casilleroRepo->listarTodos();
    $disponibles = $casilleroRepo->listarDisponibles();
    $estudiantes = $estudianteRepo->listarTodos();
} catch (Throwable $ex) {
    error_log('[casilleros:listar] ' . $ex->getMessage());
    $error = $error ?? 'No se pudieron cargar los datos de casilleros.';
}

$tituloPagina = 'Casilleros y Alquileres';
$csrfToken    = Security::generarCsrfToken();

require __DIR__ . '/includes/header.php';
?>

<h1 class="h4 mb-3">Casilleros y Asignación de Alquileres (CU-02)</h1>

<?php if ($exito !== null): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?= Security::e($exito) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
<?php endif; ?>

<?php if ($error !== null): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?= Security::e($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <!-- Formulario 1: Registrar casillero -->
    <div class="col-12 col-lg-5">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white fw-semibold">Registrar Nuevo Casillero</div>
            <div class="card-body">
                <form method="post" action="casilleros.php">
                    <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                    <input type="hidden" name="accion" value="registrar_casillero">

                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label for="codigo" class="form-label">Código *</label>
                            <input type="text" class="form-control" id="codigo" name="codigo"
                                   placeholder="Ej. A-101" maxlength="20" required
                                   value="<?= Security::e($formCas['codigo']) ?>">
                        </div>
                        <div class="col-sm-6">
                            <label for="tarifa_mensual" class="form-label">Tarifa Mensual *</label>
                            <input type="number" step="0.01" min="0.01" class="form-control" id="tarifa_mensual"
                                   name="tarifa_mensual" placeholder="25.00" required
                                   value="<?= Security::e($formCas['tarifa_mensual']) ?>">
                        </div>
                        <div class="col-12">
                            <label for="ubicacion" class="form-label">Ubicación *</label>
                            <input type="text" class="form-control" id="ubicacion" name="ubicacion"
                                   placeholder="Ej. Bloque A, Planta Baja" maxlength="120" required
                                   value="<?= Security::e($formCas['ubicacion']) ?>">
                        </div>
                        <div class="col-12">
                            <label for="estado" class="form-label">Estado inicial</label>
                            <select class="form-select" id="estado" name="estado">
                                <?php foreach (Casillero::ESTADOS as $est): ?>
                                    <option value="<?= Security::e($est) ?>"
                                        <?= $formCas['estado'] === $est ? 'selected' : '' ?>>
                                        <?= Security::e($est) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 mt-3">Guardar Casillero</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Formulario 2: Asignar casillero disponible (crear alquiler) -->
    <div class="col-12 col-lg-7">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white fw-semibold">Asignar Casillero a Estudiante (Crear Alquiler)</div>
            <div class="card-body">
                <?php if ($disponibles === [] || $estudiantes === []): ?>
                    <div class="alert alert-info mb-0 small">
                        Para crear un alquiler necesita al menos un estudiante registrado y un casillero con estado
                        <strong>Disponible</strong>.
                    </div>
                <?php else: ?>
                    <form method="post" action="casilleros.php">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="accion" value="crear_alquiler">

                        <div class="row g-3">
                            <div class="col-12">
                                <label for="id_estudiante" class="form-label">Estudiante *</label>
                                <select class="form-select" id="id_estudiante" name="id_estudiante" required>
                                    <option value="">-- Seleccione un estudiante --</option>
                                    <?php foreach ($estudiantes as $est): ?>
                                        <option value="<?= (int) $est->getIdEstudiante() ?>"
                                            <?= $formAlq['id_estudiante'] === (string) $est->getIdEstudiante() ? 'selected' : '' ?>>
                                            <?= Security::e($est->getMatricula() . ' - ' . $est->getNombreCompleto()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-12">
                                <label for="id_casillero" class="form-label">Casillero Disponible *</label>
                                <select class="form-select" id="id_casillero" name="id_casillero" required>
                                    <option value="">-- Seleccione un casillero --</option>
                                    <?php foreach ($disponibles as $cas): ?>
                                        <option value="<?= (int) $cas->getIdCasillero() ?>"
                                            <?= $formAlq['id_casillero'] === (string) $cas->getIdCasillero() ? 'selected' : '' ?>>
                                            <?= Security::e(sprintf(
                                                '%s (%s) - Tarifa: %s / mes',
                                                $cas->getCodigo(),
                                                $cas->getUbicacion(),
                                                $cas->getTarifaMensual()
                                            )) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-sm-6">
                                <label for="fecha_inicio" class="form-label">Fecha de Inicio *</label>
                                <input type="date" class="form-control" id="fecha_inicio" name="fecha_inicio" required
                                       value="<?= Security::e($formAlq['fecha_inicio']) ?>">
                            </div>

                            <div class="col-sm-6">
                                <label for="meses" class="form-label">Meses Contratados *</label>
                                <input type="number" class="form-control" id="meses" name="meses"
                                       min="<?= Alquiler::MESES_MIN ?>" max="<?= Alquiler::MESES_MAX ?>" required
                                       value="<?= Security::e($formAlq['meses']) ?>">
                            </div>
                        </div>

                        <button type="submit" class="btn btn-success w-100 mt-3">Asignar y Crear Alquiler</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Tabla de casilleros -->
<div class="card shadow-sm border-0">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Listado de Casilleros</span>
        <span class="badge bg-secondary"><?= count($casilleros) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover table-striped align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Código</th>
                    <th>Ubicación</th>
                    <th class="text-end">Tarifa Mensual</th>
                    <th class="text-center">Estado</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($casilleros === []): ?>
                <tr>
                    <td colspan="4" class="text-center text-muted py-4">No hay casilleros registrados todavía.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($casilleros as $cas): ?>
                    <?php
                    $badge = match ($cas->getEstado()) {
                        Casillero::ESTADO_DISPONIBLE    => 'bg-success',
                        Casillero::ESTADO_OCUPADO       => 'bg-danger',
                        Casillero::ESTADO_MANTENIMIENTO => 'bg-warning text-dark',
                        default                         => 'bg-secondary',
                    };
                    ?>
                    <tr>
                        <td class="fw-semibold"><?= Security::e($cas->getCodigo()) ?></td>
                        <td><?= Security::e($cas->getUbicacion()) ?></td>
                        <td class="text-end font-monospace"><?= Security::e($cas->getTarifaMensual()) ?></td>
                        <td class="text-center">
                            <span class="badge <?= $badge ?>"><?= Security::e($cas->getEstado()) ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
