<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/Security.php';
require_once __DIR__ . '/../repositories/EstudianteRepository.php';

// CU-01: Solo ADMIN puede registrar y gestionar estudiantes
Security::requerirRol(Usuario::ROL_ADMIN);

$repo  = new EstudianteRepository();
$exito = null;
$error = null;

$form = [
    'matricula'       => '',
    'nombre_completo' => '',
    'ci'              => '',
    'correo'          => '',
    'telefono'        => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;

    foreach ($form as $campo => $_) {
        $form[$campo] = trim((string) ($_POST[$campo] ?? ''));
    }

    if (!Security::validarCsrfToken($token)) {
        $error = 'Token de seguridad inválido. Recargue la página e intente nuevamente.';
    } else {
        try {
            $estudiante = new Estudiante(
                null,
                $form['matricula'],
                $form['nombre_completo'],
                $form['ci'],
                $form['correo'],
                $form['telefono']
            );
            $repo->registrar($estudiante);

            $exito = sprintf(
                'Estudiante "%s" (matrícula %s) registrado correctamente.',
                $estudiante->getNombreCompleto(),
                $estudiante->getMatricula()
            );
            $form = array_fill_keys(array_keys($form), '');
        } catch (InvalidArgumentException | DomainException $ex) {
            $error = $ex->getMessage();
        } catch (Throwable $ex) {
            error_log('[estudiantes] ' . $ex->getMessage());
            $error = 'Error inesperado al registrar el estudiante.';
        }
    }
}

$estudiantes = [];
try {
    $estudiantes = $repo->listarTodos();
} catch (Throwable $ex) {
    error_log('[estudiantes:listar] ' . $ex->getMessage());
    $error = $error ?? 'No se pudo cargar el listado de estudiantes.';
}

$tituloPagina = 'Estudiantes';
$csrfToken    = Security::generarCsrfToken();

require __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0">Gestión de Estudiantes (CU-01)</h1>
</div>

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

<div class="row g-4">
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white fw-semibold">Registrar Estudiante</div>
            <div class="card-body">
                <form method="post" action="estudiantes.php">
                    <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">

                    <div class="mb-3">
                        <label for="matricula" class="form-label">Matrícula *</label>
                        <input type="text" class="form-control" id="matricula" name="matricula"
                               placeholder="Ej. MAT-2026-001" maxlength="20" required
                               value="<?= Security::e($form['matricula']) ?>">
                    </div>

                    <div class="mb-3">
                        <label for="nombre_completo" class="form-label">Nombre Completo *</label>
                        <input type="text" class="form-control" id="nombre_completo" name="nombre_completo"
                               placeholder="Ej. Ana María López" maxlength="150" required
                               value="<?= Security::e($form['nombre_completo']) ?>">
                    </div>

                    <div class="mb-3">
                        <label for="ci" class="form-label">CI *</label>
                        <input type="text" class="form-control" id="ci" name="ci"
                               placeholder="Ej. 8452109 LP" maxlength="20" required
                               value="<?= Security::e($form['ci']) ?>">
                    </div>

                    <div class="mb-3">
                        <label for="correo" class="form-label">Correo Electrónico *</label>
                        <input type="email" class="form-control" id="correo" name="correo"
                               placeholder="ana.lopez@ejemplo.edu" maxlength="120" required
                               value="<?= Security::e($form['correo']) ?>">
                    </div>

                    <div class="mb-3">
                        <label for="telefono" class="form-label">Teléfono *</label>
                        <input type="text" class="form-control" id="telefono" name="telefono"
                               placeholder="Ej. 71234567" maxlength="20" required
                               value="<?= Security::e($form['telefono']) ?>">
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Guardar Estudiante</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-8">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Estudiantes Registrados</span>
                <span class="badge bg-secondary"><?= count($estudiantes) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Matrícula</th>
                            <th>Nombre Completo</th>
                            <th>CI</th>
                            <th>Correo</th>
                            <th>Teléfono</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($estudiantes === []): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                No hay estudiantes registrados todavía.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($estudiantes as $est): ?>
                            <tr>
                                <td class="fw-semibold"><?= Security::e($est->getMatricula()) ?></td>
                                <td><?= Security::e($est->getNombreCompleto()) ?></td>
                                <td><?= Security::e($est->getCi()) ?></td>
                                <td><?= Security::e($est->getCorreo()) ?></td>
                                <td><?= Security::e($est->getTelefono()) ?></td>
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
