<?php

declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$usuarioActual = auth_requerir($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_valido()) {
    http_response_code(400);
    exit('Solicitud inválida o sesión expirada. Recarga la página e inténtalo de nuevo.');
}

$materiaId = filter_input(INPUT_GET, 'materia_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if (!$materiaId && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $materiaId = filter_input(INPUT_POST, 'materia_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
}

if (!$materiaId) {
    header('Location: index.php');
    exit;
}

$stmtMateria = $pdo->prepare(
    'SELECT id, nombre, periodo, color_hex
     FROM materias
     WHERE id = :id AND archivada = 0 AND usuario_id = :usuario_id'
);
$stmtMateria->execute([':id' => $materiaId, ':usuario_id' => $usuarioActual['id']]);
$materia = $stmtMateria->fetch();

if (!$materia) {
    http_response_code(404);
    exit('La materia solicitada no existe o está archivada. <a href="index.php">Volver a materias</a>');
}

$mensajeError = '';
$mensajeExito = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? 'crear';

    if ($accion === 'editar') {
        $claseId = filter_input(INPUT_POST, 'clase_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $numeroSesionRaw = trim($_POST['numero_sesion'] ?? '');
        $fechaClase = trim($_POST['fecha_clase'] ?? date('Y-m-d'));
        $titulo = trim($_POST['titulo'] ?? '');
        $resumenCorto = trim($_POST['resumen_corto'] ?? '');

        $numeroSesion = null;
        if ($numeroSesionRaw !== '') {
            $sesionValida = filter_var($numeroSesionRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
            if ($sesionValida === false) {
                $mensajeError = 'El número de sesión debe ser un entero positivo.';
            } else {
                $numeroSesion = $sesionValida;
            }
        }

        $fechaValida = DateTime::createFromFormat('Y-m-d', $fechaClase);
        if ($mensajeError === '' && (!$fechaValida || $fechaValida->format('Y-m-d') !== $fechaClase)) {
            $mensajeError = 'Ingresa una fecha válida para la clase.';
        }

        if ($mensajeError === '' && !$claseId) {
            $mensajeError = 'Clase no válida para editar.';
        } elseif ($mensajeError === '' && $titulo === '') {
            $mensajeError = 'El título de la clase es obligatorio.';
        }

        if ($mensajeError === '') {
            $stmtUpdate = $pdo->prepare(
                'UPDATE clases
                 SET numero_sesion = :numero_sesion,
                     fecha_clase = :fecha_clase,
                     titulo = :titulo,
                     resumen_corto = :resumen_corto
                 WHERE id = :id AND materia_id = :materia_id'
            );
            $stmtUpdate->execute([
                ':numero_sesion' => $numeroSesion,
                ':fecha_clase' => $fechaClase,
                ':titulo' => $titulo,
                ':resumen_corto' => $resumenCorto !== '' ? $resumenCorto : null,
                ':id' => $claseId,
                ':materia_id' => $materiaId,
            ]);

            header('Location: clases.php?materia_id=' . $materiaId . '&editada=1');
            exit;
        }
    } elseif ($accion === 'eliminar') {
        $claseId = filter_input(INPUT_POST, 'clase_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (!$claseId) {
            $mensajeError = 'Clase no válida para eliminar.';
        } else {
            $stmtDelete = $pdo->prepare(
                'DELETE FROM clases
                 WHERE id = :id AND materia_id = :materia_id'
            );
            $stmtDelete->execute([
                ':id' => $claseId,
                ':materia_id' => $materiaId,
            ]);

            header('Location: clases.php?materia_id=' . $materiaId . '&eliminada=1');
            exit;
        }
    } else {
        $numeroSesionRaw = trim($_POST['numero_sesion'] ?? '');
        $fechaClase = trim($_POST['fecha_clase'] ?? date('Y-m-d'));
        $titulo = trim($_POST['titulo'] ?? '');
        $resumenCorto = trim($_POST['resumen_corto'] ?? '');

        $numeroSesion = null;
        if ($numeroSesionRaw !== '') {
            $sesionValida = filter_var($numeroSesionRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
            if ($sesionValida === false) {
                $mensajeError = 'El número de sesión debe ser un entero positivo.';
            } else {
                $numeroSesion = $sesionValida;
            }
        }

        $fechaValida = DateTime::createFromFormat('Y-m-d', $fechaClase);
        if ($mensajeError === '' && (!$fechaValida || $fechaValida->format('Y-m-d') !== $fechaClase)) {
            $mensajeError = 'Ingresa una fecha válida para la clase.';
        }

        if ($mensajeError === '' && $titulo === '') {
            $mensajeError = 'El título de la clase es obligatorio.';
        }

        if ($mensajeError === '') {
            $stmtInsert = $pdo->prepare(
                'INSERT INTO clases (materia_id, numero_sesion, fecha_clase, titulo, resumen_corto)
                 VALUES (:materia_id, :numero_sesion, :fecha_clase, :titulo, :resumen_corto)'
            );
            $stmtInsert->execute([
                ':materia_id' => $materiaId,
                ':numero_sesion' => $numeroSesion,
                ':fecha_clase' => $fechaClase,
                ':titulo' => $titulo,
                ':resumen_corto' => $resumenCorto !== '' ? $resumenCorto : null,
            ]);

            header('Location: clases.php?materia_id=' . $materiaId . '&creada=1');
            exit;
        }
    }
}

$editarId = filter_input(INPUT_GET, 'editar_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$claseEnEdicion = null;

if ($editarId) {
    $stmtEditar = $pdo->prepare(
        'SELECT id, numero_sesion, fecha_clase, titulo, resumen_corto
         FROM clases
         WHERE id = :id AND materia_id = :materia_id'
    );
    $stmtEditar->execute([
        ':id' => $editarId,
        ':materia_id' => $materiaId,
    ]);
    $claseEnEdicion = $stmtEditar->fetch() ?: null;
}

if (isset($_GET['creada']) && $_GET['creada'] === '1') {
    $mensajeExito = 'Clase registrada correctamente.';
} elseif (isset($_GET['editada']) && $_GET['editada'] === '1') {
    $mensajeExito = 'Clase actualizada correctamente.';
} elseif (isset($_GET['eliminada']) && $_GET['eliminada'] === '1') {
    $mensajeExito = 'Clase eliminada.';
}

$stmtClases = $pdo->prepare(
    'SELECT c.id, c.numero_sesion, c.fecha_clase, c.titulo, c.resumen_corto,
            COUNT(DISTINCT a.id) AS total_apuntes,
            COUNT(DISTINCT m.id) AS total_materiales
     FROM clases c
     LEFT JOIN apuntes a ON a.clase_id = c.id
     LEFT JOIN materiales m ON m.clase_id = c.id
     WHERE c.materia_id = :materia_id
     GROUP BY c.id
     ORDER BY c.fecha_clase DESC, c.id DESC'
);
$stmtClases->execute([':materia_id' => $materiaId]);
$clases = $stmtClases->fetchAll();

$tituloPagina = $materia['nombre'] . ' — Clases';
$colorAcento = $materia['color_hex'];
$enlacesExtraNav = [
    ['href' => 'tareas.php?materia_id=' . (int) $materiaId, 'label' => 'Tareas de esta materia'],
];
require_once __DIR__ . '/includes/header.php';
?>



<header class="banner">
    <h1><?= htmlspecialchars($materia['nombre'], ENT_QUOTES, 'UTF-8') ?></h1>
    <div class="meta">
        <?php if (!empty($materia['periodo'])): ?>
            <span>Período: <?= htmlspecialchars($materia['periodo'], ENT_QUOTES, 'UTF-8') ?></span> ·
        <?php endif; ?>
        <span><?= count($clases) ?> clase(s) registrada(s)</span>
    </div>
</header>

<?php if ($mensajeExito !== ''): ?>
    <div class="alerta-ok"><?= htmlspecialchars($mensajeExito, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if ($mensajeError !== ''): ?>
    <div class="alerta-err"><?= htmlspecialchars($mensajeError, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if ($claseEnEdicion): ?>
    <section class="card">
        <h2>Editar clase</h2>
        <form method="POST" action="clases.php?materia_id=<?= (int) $materiaId ?>" class="grid-form">
            <?= csrf_field() ?><input type="hidden" name="accion" value="editar">
            <input type="hidden" name="materia_id" value="<?= (int) $materiaId ?>">
            <input type="hidden" name="clase_id" value="<?= (int) $claseEnEdicion['id'] ?>">

            <div>
                <label for="edit_numero_sesion">N.º de sesión</label>
                <input type="number" id="edit_numero_sesion" name="numero_sesion" min="1" value="<?= htmlspecialchars((string) ($claseEnEdicion['numero_sesion'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div>
                <label for="edit_fecha_clase">Fecha *</label>
                <input type="date" id="edit_fecha_clase" name="fecha_clase" value="<?= htmlspecialchars((string) $claseEnEdicion['fecha_clase'], ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div class="span-2">
                <label for="edit_titulo">Título de la clase *</label>
                <input type="text" id="edit_titulo" name="titulo" required value="<?= htmlspecialchars((string) $claseEnEdicion['titulo'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="span-2">
                <label for="edit_resumen_corto">Resumen corto</label>
                <input type="text" id="edit_resumen_corto" name="resumen_corto" value="<?= htmlspecialchars((string) ($claseEnEdicion['resumen_corto'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="clase-acciones">
                <button type="submit">Guardar cambios</button>
                <a class="btn-sec" href="clases.php?materia_id=<?= (int) $materiaId ?>">Cancelar</a>
            </div>
        </form>
    </section>
<?php else: ?>
    <section class="card">
        <h2>Nueva clase</h2>
        <form method="POST" action="clases.php?materia_id=<?= (int) $materiaId ?>" class="grid-form">
            <?= csrf_field() ?>
            <input type="hidden" name="materia_id" value="<?= (int) $materiaId ?>">
            <div>
                <label for="numero_sesion">N.º de sesión</label>
                <input type="number" id="numero_sesion" name="numero_sesion" min="1" placeholder="Ej: 1">
            </div>
            <div>
                <label for="fecha_clase">Fecha *</label>
                <input type="date" id="fecha_clase" name="fecha_clase" value="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div class="span-2">
                <label for="titulo">Título de la clase *</label>
                <input type="text" id="titulo" name="titulo" required placeholder="Ej: Subnetting IPv4 y máscaras VLSM">
            </div>
            <div class="span-2">
                <label for="resumen_corto">Resumen corto</label>
                <input type="text" id="resumen_corto" name="resumen_corto" placeholder="Ej: Repaso de cálculo de subredes y práctica de laboratorio">
            </div>
            <div>
                <button type="submit">Guardar clase</button>
            </div>
        </form>
    </section>
<?php endif; ?>

<section>
    <h2>Clases registradas</h2>
    <?php if (count($clases) === 0): ?>
        <div class="card">Todavía no hay clases cargadas en esta materia. Agrega la primera arriba.</div>
    <?php else: ?>
        <?php foreach ($clases as $clase): ?>
            <article class="clase-item">
                <div class="clase-header">
                    <h3 class="clase-titulo">
                        <?php if (!empty($clase['numero_sesion'])): ?>
                            #<?= (int) $clase['numero_sesion'] ?> —
                        <?php endif; ?>
                        <?= htmlspecialchars($clase['titulo'], ENT_QUOTES, 'UTF-8') ?>
                    </h3>
                    <span class="clase-fecha"><?= htmlspecialchars(fecha_legible((string) $clase['fecha_clase']), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <?php if (!empty($clase['resumen_corto'])): ?>
                    <p class="clase-resumen"><?= htmlspecialchars($clase['resumen_corto'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <div class="clase-acciones" style="justify-content: space-between;">
                    <div class="clase-acciones">
                        <a class="btn-sec" href="apuntes.php?clase_id=<?= (int) $clase['id'] ?>">
                            Apuntes (<?= (int) $clase['total_apuntes'] ?>)
                        </a>
                        <a class="btn-sec" href="materiales.php?clase_id=<?= (int) $clase['id'] ?>">
                            Materiales (<?= (int) $clase['total_materiales'] ?>)
                        </a>
                    </div>

                    <div class="clase-acciones">
                        <a class="btn-sec" href="clases.php?materia_id=<?= (int) $materiaId ?>&editar_id=<?= (int) $clase['id'] ?>">Editar</a>
                        <form method="POST" action="clases.php?materia_id=<?= (int) $materiaId ?>" onsubmit="return confirm('¿Eliminar esta clase? Se eliminarán también sus apuntes y materiales asociados.');" style="margin: 0;">
                            <?= csrf_field() ?><input type="hidden" name="accion" value="eliminar">
                            <input type="hidden" name="materia_id" value="<?= (int) $materiaId ?>">
                            <input type="hidden" name="clase_id" value="<?= (int) $clase['id'] ?>">
                            <button type="submit" class="btn-sm" style="background: #dc2626;">Eliminar</button>
                        </form>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>