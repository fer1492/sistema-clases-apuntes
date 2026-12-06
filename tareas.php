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

$materiaIdFiltro = filter_input(INPUT_GET, 'materia_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if (!$materiaIdFiltro && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $materiaIdFiltro = filter_input(INPUT_POST, 'materia_id_filtro', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
}

$stmtMaterias = $pdo->prepare(
    'SELECT id, nombre, color_hex
     FROM materias
     WHERE archivada = 0 AND usuario_id = :usuario_id
     ORDER BY nombre ASC'
);
$stmtMaterias->execute([':usuario_id' => $usuarioActual['id']]);
$materias = $stmtMaterias->fetchAll();

if (count($materias) === 0) {
    exit('Primero crea al menos una materia en <a href="index.php">Mis Materias</a>.');
}

$idsMateriasValidas = array_column($materias, 'id');
if ($materiaIdFiltro && !in_array($materiaIdFiltro, $idsMateriasValidas, true)) {
    $materiaIdFiltro = null;
}

$prioridadesValidas = TAREA_PRIORIDADES;
$etiquetasPrioridad = TAREA_PRIORIDADES_ETIQUETAS;

$estadosValidos = TAREA_ESTADOS;
$etiquetasEstado = TAREA_ESTADOS_ETIQUETAS;

$mensajeError = '';
$mensajeExito = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? 'crear';

    if ($accion === 'cambiar_estado') {
        $tareaId = filter_input(INPUT_POST, 'tarea_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $nuevoEstado = $_POST['estado'] ?? '';

        if (!$tareaId || !in_array($nuevoEstado, $estadosValidos, true)) {
            $mensajeError = 'No se pudo actualizar el estado de la tarea.';
        } else {
            $stmtEstado = $pdo->prepare(
                'UPDATE tareas
                 SET estado = :estado
                 WHERE id = :id
                   AND materia_id IN (SELECT id FROM materias WHERE usuario_id = :usuario_id)'
            );
            $stmtEstado->execute([
                ':estado' => $nuevoEstado,
                ':id' => $tareaId,
                ':usuario_id' => $usuarioActual['id'],
            ]);

            $redirect = 'tareas.php' . ($materiaIdFiltro ? '?materia_id=' . $materiaIdFiltro . '&' : '?') . 'estado_actualizado=1';
            header('Location: ' . $redirect);
            exit;
        }
    } elseif ($accion === 'editar') {
        $tareaId = filter_input(INPUT_POST, 'tarea_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $materiaId = filter_input(INPUT_POST, 'materia_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $claseIdRaw = trim($_POST['clase_id'] ?? '');
        $titulo = trim($_POST['titulo'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');
        $fechaLimiteRaw = trim($_POST['fecha_limite'] ?? '');
        $prioridad = $_POST['prioridad'] ?? 'media';
        $estado = $_POST['estado'] ?? 'pendiente';

        if (!in_array($prioridad, $prioridadesValidas, true)) {
            $prioridad = 'media';
        }
        if (!in_array($estado, $estadosValidos, true)) {
            $estado = 'pendiente';
        }

        $claseId = null;
        if ($claseIdRaw !== '') {
            $claseValida = filter_var($claseIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($claseValida !== false) {
                $claseId = $claseValida;
            }
        }

        $fechaLimite = null;
        if ($fechaLimiteRaw !== '') {
            $dt = DateTime::createFromFormat('Y-m-d\TH:i', $fechaLimiteRaw);
            if ($dt) {
                $fechaLimite = $dt->format('Y-m-d H:i:00');
            }
        }

        if (!$tareaId) {
            $mensajeError = 'Tarea no válida para editar.';
        } elseif (!$materiaId || !in_array($materiaId, $idsMateriasValidas, true)) {
            $mensajeError = 'Selecciona una materia válida.';
        } elseif ($titulo === '') {
            $mensajeError = 'El título de la tarea es obligatorio.';
        } else {
            if ($claseId !== null) {
                $stmtCheckClase = $pdo->prepare('SELECT id FROM clases WHERE id = :id AND materia_id = :materia_id');
                $stmtCheckClase->execute([':id' => $claseId, ':materia_id' => $materiaId]);
                if (!$stmtCheckClase->fetch()) {
                    $claseId = null;
                }
            }

            $stmtUpdate = $pdo->prepare(
                'UPDATE tareas
                 SET materia_id = :materia_id,
                     clase_id = :clase_id,
                     titulo = :titulo,
                     descripcion = :descripcion,
                     fecha_limite = :fecha_limite,
                     prioridad = :prioridad,
                     estado = :estado
                 WHERE id = :id
                   AND materia_id IN (SELECT id FROM materias WHERE usuario_id = :usuario_id)'
            );
            $stmtUpdate->execute([
                ':materia_id' => $materiaId,
                ':clase_id' => $claseId,
                ':titulo' => $titulo,
                ':descripcion' => $descripcion !== '' ? $descripcion : null,
                ':fecha_limite' => $fechaLimite,
                ':prioridad' => $prioridad,
                ':estado' => $estado,
                ':id' => $tareaId,
                ':usuario_id' => $usuarioActual['id'],
            ]);

            $redirect = 'tareas.php' . ($materiaIdFiltro ? '?materia_id=' . $materiaIdFiltro . '&' : '?') . 'editada=1';
            header('Location: ' . $redirect);
            exit;
        }
    } elseif ($accion === 'eliminar') {
        $tareaId = filter_input(INPUT_POST, 'tarea_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (!$tareaId) {
            $mensajeError = 'Tarea no válida para eliminar.';
        } else {
            $stmtDelete = $pdo->prepare(
                'DELETE FROM tareas
                 WHERE id = :id
                   AND materia_id IN (SELECT id FROM materias WHERE usuario_id = :usuario_id)'
            );
            $stmtDelete->execute([':id' => $tareaId, ':usuario_id' => $usuarioActual['id']]);

            $redirect = 'tareas.php' . ($materiaIdFiltro ? '?materia_id=' . $materiaIdFiltro . '&' : '?') . 'eliminada=1';
            header('Location: ' . $redirect);
            exit;
        }
    } else {
        $materiaId = filter_input(INPUT_POST, 'materia_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $claseIdRaw = trim($_POST['clase_id'] ?? '');
        $titulo = trim($_POST['titulo'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');
        $fechaLimiteRaw = trim($_POST['fecha_limite'] ?? '');
        $prioridad = $_POST['prioridad'] ?? 'media';
        $estado = $_POST['estado'] ?? 'pendiente';

        if (!in_array($prioridad, $prioridadesValidas, true)) {
            $prioridad = 'media';
        }
        if (!in_array($estado, $estadosValidos, true)) {
            $estado = 'pendiente';
        }

        $claseId = null;
        if ($claseIdRaw !== '') {
            $claseValida = filter_var($claseIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($claseValida !== false) {
                $claseId = $claseValida;
            }
        }

        $fechaLimite = null;
        if ($fechaLimiteRaw !== '') {
            $dt = DateTime::createFromFormat('Y-m-d\TH:i', $fechaLimiteRaw);
            if ($dt) {
                $fechaLimite = $dt->format('Y-m-d H:i:00');
            }
        }

        if (!$materiaId || !in_array($materiaId, $idsMateriasValidas, true)) {
            $mensajeError = 'Selecciona una materia válida.';
        } elseif ($titulo === '') {
            $mensajeError = 'El título de la tarea es obligatorio.';
        } else {
            if ($claseId !== null) {
                $stmtCheckClase = $pdo->prepare('SELECT id FROM clases WHERE id = :id AND materia_id = :materia_id');
                $stmtCheckClase->execute([':id' => $claseId, ':materia_id' => $materiaId]);
                if (!$stmtCheckClase->fetch()) {
                    $claseId = null;
                }
            }

            $stmtInsert = $pdo->prepare(
                'INSERT INTO tareas (materia_id, clase_id, titulo, descripcion, fecha_limite, prioridad, estado)
                 VALUES (:materia_id, :clase_id, :titulo, :descripcion, :fecha_limite, :prioridad, :estado)'
            );
            $stmtInsert->execute([
                ':materia_id' => $materiaId,
                ':clase_id' => $claseId,
                ':titulo' => $titulo,
                ':descripcion' => $descripcion !== '' ? $descripcion : null,
                ':fecha_limite' => $fechaLimite,
                ':prioridad' => $prioridad,
                ':estado' => $estado,
            ]);

            $redirect = 'tareas.php' . ($materiaIdFiltro ? '?materia_id=' . $materiaIdFiltro . '&' : '?') . 'creada=1';
            header('Location: ' . $redirect);
            exit;
        }
    }
}

$editarId = filter_input(INPUT_GET, 'editar_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$tareaEnEdicion = null;

if ($editarId) {
    $stmtEditar = $pdo->prepare(
        'SELECT id, materia_id, clase_id, titulo, descripcion, fecha_limite, prioridad, estado
         FROM tareas
         WHERE id = :id
           AND materia_id IN (SELECT id FROM materias WHERE usuario_id = :usuario_id)'
    );
    $stmtEditar->execute([':id' => $editarId, ':usuario_id' => $usuarioActual['id']]);
    $tareaEnEdicion = $stmtEditar->fetch() ?: null;
}

if (isset($_GET['creada']) && $_GET['creada'] === '1') {
    $mensajeExito = 'Tarea guardada correctamente.';
} elseif (isset($_GET['estado_actualizado']) && $_GET['estado_actualizado'] === '1') {
    $mensajeExito = 'Estado de tarea actualizado.';
} elseif (isset($_GET['editada']) && $_GET['editada'] === '1') {
    $mensajeExito = 'Tarea actualizada correctamente.';
} elseif (isset($_GET['eliminada']) && $_GET['eliminada'] === '1') {
    $mensajeExito = 'Tarea eliminada.';
}

$sqlTareas =
    'SELECT t.id, t.materia_id, t.clase_id, t.titulo, t.descripcion, t.fecha_limite, t.prioridad, t.estado,
            m.nombre AS materia_nombre, m.color_hex,
            c.titulo AS clase_titulo, c.numero_sesion
     FROM tareas t
     INNER JOIN materias m ON m.id = t.materia_id
     LEFT JOIN clases c ON c.id = t.clase_id
     WHERE m.archivada = 0 AND m.usuario_id = :usuario_id';

$paramsTareas = [':usuario_id' => $usuarioActual['id']];
if ($materiaIdFiltro) {
    $sqlTareas .= ' AND t.materia_id = :materia_id';
    $paramsTareas[':materia_id'] = $materiaIdFiltro;
}

$sqlTareas .= " ORDER BY (t.estado = 'completada') ASC, t.fecha_limite IS NULL ASC, t.fecha_limite ASC, t.id DESC";

$stmtTareas = $pdo->prepare($sqlTareas);
$stmtTareas->execute($paramsTareas);
$tareas = $stmtTareas->fetchAll();

$stmtClasesAll = $pdo->prepare(
    'SELECT c.id, c.materia_id, c.numero_sesion, c.titulo
     FROM clases c
     INNER JOIN materias m ON m.id = c.materia_id
     WHERE m.usuario_id = :usuario_id AND m.archivada = 0
     ORDER BY c.fecha_clase DESC, c.id DESC'
);
$stmtClasesAll->execute([':usuario_id' => $usuarioActual['id']]);
$clasesAll = $stmtClasesAll->fetchAll();

$tituloPagina = 'Tareas y Entregas — Sistema de Clases';
require_once __DIR__ . '/includes/header.php';
?>



<h1>Tareas y Entregas</h1>
<p class="sub">Controla fechas límite, prioridades y estado de avance por materia.</p>

<?php if ($mensajeExito !== ''): ?>
    <div class="alerta-ok"><?= htmlspecialchars($mensajeExito, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if ($mensajeError !== ''): ?>
    <div class="alerta-err"><?= htmlspecialchars($mensajeError, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if ($tareaEnEdicion): ?>
    <?php
    $prioEdit = in_array($tareaEnEdicion['prioridad'], $prioridadesValidas, true) ? $tareaEnEdicion['prioridad'] : 'media';
    $estEdit = in_array($tareaEnEdicion['estado'], $estadosValidos, true) ? $tareaEnEdicion['estado'] : 'pendiente';
    $fechaInputEdit = '';
    if (!empty($tareaEnEdicion['fecha_limite'])) {
        $dtEdit = DateTime::createFromFormat('Y-m-d H:i:s', (string) $tareaEnEdicion['fecha_limite']);
        if ($dtEdit) {
            $fechaInputEdit = $dtEdit->format('Y-m-d\TH:i');
        }
    }
    ?>
    <section class="card">
        <h2>Editar tarea</h2>
        <form method="POST" action="tareas.php<?= $materiaIdFiltro ? '?materia_id=' . (int) $materiaIdFiltro : '' ?>" class="grid-form">
            <?= csrf_field() ?><input type="hidden" name="accion" value="editar">
            <input type="hidden" name="tarea_id" value="<?= (int) $tareaEnEdicion['id'] ?>">
            <?php if ($materiaIdFiltro): ?>
                <input type="hidden" name="materia_id_filtro" value="<?= (int) $materiaIdFiltro ?>">
            <?php endif; ?>

            <div>
                <label for="edit_materia_id">Materia *</label>
                <select id="edit_materia_id" name="materia_id" required>
                    <?php foreach ($materias as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" <?= ((int) $tareaEnEdicion['materia_id'] === (int) $m['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($m['nombre'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="edit_clase_id">Clase asociada (opcional)</label>
                <select id="edit_clase_id" name="clase_id">
                    <option value="">— Sin clase específica —</option>
                    <?php foreach ($clasesAll as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" data-materia="<?= (int) $c['materia_id'] ?>" <?= ((int) ($tareaEnEdicion['clase_id'] ?? 0) === (int) $c['id']) ? 'selected' : '' ?>>
                            <?= !empty($c['numero_sesion']) ? '#' . (int) $c['numero_sesion'] . ' ' : '' ?><?= htmlspecialchars($c['titulo'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="edit_fecha_limite">Fecha límite</label>
                <input type="datetime-local" id="edit_fecha_limite" name="fecha_limite" value="<?= htmlspecialchars($fechaInputEdit, ENT_QUOTES, 'UTF-8') ?>">
            </div>

            <div>
                <label for="edit_prioridad">Prioridad</label>
                <select id="edit_prioridad" name="prioridad">
                    <?php foreach ($etiquetasPrioridad as $val => $etiq): ?>
                        <option value="<?= htmlspecialchars($val, ENT_QUOTES, 'UTF-8') ?>" <?= $prioEdit === $val ? 'selected' : '' ?>>
                            <?= htmlspecialchars($etiq, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="edit_estado">Estado</label>
                <select id="edit_estado" name="estado">
                    <?php foreach ($etiquetasEstado as $val => $etiq): ?>
                        <option value="<?= htmlspecialchars($val, ENT_QUOTES, 'UTF-8') ?>" <?= $estEdit === $val ? 'selected' : '' ?>>
                            <?= htmlspecialchars($etiq, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="span-2">
                <label for="edit_titulo">Título de la tarea *</label>
                <input type="text" id="edit_titulo" name="titulo" required value="<?= htmlspecialchars($tareaEnEdicion['titulo'], ENT_QUOTES, 'UTF-8') ?>">
            </div>

            <div class="span-2">
                <label for="edit_descripcion">Descripción / detalles</label>
                <textarea id="edit_descripcion" name="descripcion"><?= htmlspecialchars((string) ($tareaEnEdicion['descripcion'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <div class="clase-acciones">
                <button type="submit">Guardar cambios</button>
                <a class="btn-sec" href="tareas.php<?= $materiaIdFiltro ? '?materia_id=' . (int) $materiaIdFiltro : '' ?>">Cancelar</a>
            </div>
        </form>
    </section>
<?php else: ?>
    <section class="card">
        <h2>Nueva tarea</h2>
        <form method="POST" action="tareas.php<?= $materiaIdFiltro ? '?materia_id=' . (int) $materiaIdFiltro : '' ?>" class="grid-form">
            <?= csrf_field() ?><input type="hidden" name="accion" value="crear">
            <?php if ($materiaIdFiltro): ?>
                <input type="hidden" name="materia_id_filtro" value="<?= (int) $materiaIdFiltro ?>">
            <?php endif; ?>

            <div>
                <label for="materia_id">Materia *</label>
                <select id="materia_id" name="materia_id" required>
                    <?php foreach ($materias as $m): ?>
                        <?php $sel = ($materiaIdFiltro ? (int) $m['id'] === $materiaIdFiltro : false); ?>
                        <option value="<?= (int) $m['id'] ?>" <?= $sel ? 'selected' : '' ?>>
                            <?= htmlspecialchars($m['nombre'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="clase_id">Clase asociada (opcional)</label>
                <select id="clase_id" name="clase_id">
                    <option value="">— Sin clase específica —</option>
                    <?php foreach ($clasesAll as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" data-materia="<?= (int) $c['materia_id'] ?>">
                            <?= !empty($c['numero_sesion']) ? '#' . (int) $c['numero_sesion'] . ' ' : '' ?><?= htmlspecialchars($c['titulo'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="fecha_limite">Fecha límite</label>
                <input type="datetime-local" id="fecha_limite" name="fecha_limite">
            </div>

            <div>
                <label for="prioridad">Prioridad</label>
                <select id="prioridad" name="prioridad">
                    <?php foreach ($etiquetasPrioridad as $val => $etiq): ?>
                        <option value="<?= htmlspecialchars($val, ENT_QUOTES, 'UTF-8') ?>" <?= $val === 'media' ? 'selected' : '' ?>>
                            <?= htmlspecialchars($etiq, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="estado">Estado inicial</label>
                <select id="estado" name="estado">
                    <?php foreach ($etiquetasEstado as $val => $etiq): ?>
                        <option value="<?= htmlspecialchars($val, ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($etiq, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="span-2">
                <label for="titulo">Título de la tarea *</label>
                <input type="text" id="titulo" name="titulo" required placeholder="Ej: Configurar topología VLAN en Packet Tracer">
            </div>

            <div class="span-2">
                <label for="descripcion">Descripción / detalles</label>
                <textarea id="descripcion" name="descripcion" placeholder="Criterios de entrega, consignas o notas..."></textarea>
            </div>

            <div>
                <button type="submit">Guardar tarea</button>
            </div>
        </form>
    </section>
<?php endif; ?>

<section>
    <h2>Listado de tareas (<?= count($tareas) ?>)</h2>

    <div class="filtro-bar">
        <a class="filtro-link <?= !$materiaIdFiltro ? 'activo' : '' ?>" href="tareas.php">Todas</a>
        <?php foreach ($materias as $m): ?>
            <a class="filtro-link <?= ($materiaIdFiltro === (int) $m['id']) ? 'activo' : '' ?>" href="tareas.php?materia_id=<?= (int) $m['id'] ?>">
                <?= htmlspecialchars($m['nombre'], ENT_QUOTES, 'UTF-8') ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if (count($tareas) === 0): ?>
        <div class="card">No hay tareas registradas con este filtro.</div>
    <?php else: ?>
        <?php foreach ($tareas as $t): ?>
            <?php
            $prio = in_array($t['prioridad'], $prioridadesValidas, true) ? $t['prioridad'] : 'media';
            $est = in_array($t['estado'], $estadosValidos, true) ? $t['estado'] : 'pendiente';
            ?>
            <article class="tarea-item" style="border-left-color: <?= htmlspecialchars($t['color_hex'], ENT_QUOTES, 'UTF-8') ?>;">
                <div class="tarea-top">
                    <h3><?= htmlspecialchars($t['titulo'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <div class="badges">
                        <span class="badge prio-<?= htmlspecialchars($prio, ENT_QUOTES, 'UTF-8') ?>">
                            Prioridad: <?= htmlspecialchars($etiquetasPrioridad[$prio], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                        <span class="badge est-<?= htmlspecialchars($est, ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($etiquetasEstado[$est], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </div>
                </div>

                <div class="meta">
                    <strong><?= htmlspecialchars($t['materia_nombre'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <?php if (!empty($t['clase_titulo'])): ?>
                        · Clase: <?= !empty($t['numero_sesion']) ? '#' . (int) $t['numero_sesion'] . ' ' : '' ?><?= htmlspecialchars($t['clase_titulo'], ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                    <?php if (!empty($t['fecha_limite'])): ?>
                        · Límite: <?= htmlspecialchars(fecha_hora_legible((string) $t['fecha_limite']), ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                </div>

                <?php if (!empty($t['descripcion'])): ?>
                    <p class="desc"><?= htmlspecialchars($t['descripcion'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>

                <div class="clase-acciones" style="justify-content: space-between;">
                    <form method="POST" action="tareas.php<?= $materiaIdFiltro ? '?materia_id=' . (int) $materiaIdFiltro : '' ?>" class="estado-form">
                        <?= csrf_field() ?><input type="hidden" name="accion" value="cambiar_estado">
                        <input type="hidden" name="tarea_id" value="<?= (int) $t['id'] ?>">
                        <?php if ($materiaIdFiltro): ?>
                            <input type="hidden" name="materia_id_filtro" value="<?= (int) $materiaIdFiltro ?>">
                        <?php endif; ?>
                        <label for="est_<?= (int) $t['id'] ?>" style="margin: 0;">Estado:</label>
                        <select id="est_<?= (int) $t['id'] ?>" name="estado">
                            <?php foreach ($etiquetasEstado as $val => $etiq): ?>
                                <option value="<?= htmlspecialchars($val, ENT_QUOTES, 'UTF-8') ?>" <?= $est === $val ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($etiq, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn-sm">Actualizar</button>
                    </form>

                    <div class="clase-acciones">
                        <a class="btn-sec" href="tareas.php?<?= $materiaIdFiltro ? 'materia_id=' . (int) $materiaIdFiltro . '&' : '' ?>editar_id=<?= (int) $t['id'] ?>">Editar</a>
                        <form method="POST" action="tareas.php<?= $materiaIdFiltro ? '?materia_id=' . (int) $materiaIdFiltro : '' ?>" onsubmit="return confirm('¿Eliminar esta tarea? Esta acción no se puede deshacer.');" style="margin: 0;">
                            <?= csrf_field() ?><input type="hidden" name="accion" value="eliminar">
                            <input type="hidden" name="tarea_id" value="<?= (int) $t['id'] ?>">
                            <?php if ($materiaIdFiltro): ?>
                                <input type="hidden" name="materia_id_filtro" value="<?= (int) $materiaIdFiltro ?>">
                            <?php endif; ?>
                            <button type="submit" class="btn-sm" style="background: #dc2626;">Eliminar</button>
                        </form>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<script>
(function () {
    function filtrarClases(materiaSelect, claseSelect) {
        var materia = materiaSelect.value;
        var seleccion = claseSelect.value;
        var seleccionValida = seleccion === '';
        var opciones = claseSelect.querySelectorAll('option[data-materia]');

        opciones.forEach(function (opcion) {
            var coincide = materia === '' || opcion.getAttribute('data-materia') === materia;
            opcion.hidden = !coincide;
            opcion.disabled = !coincide;

            if (coincide && opcion.value === seleccion) {
                seleccionValida = true;
            }
        });

        if (!seleccionValida) {
            claseSelect.value = '';
        }
    }

    [['materia_id', 'clase_id'], ['edit_materia_id', 'edit_clase_id']].forEach(function (par) {
        var materiaSelect = document.getElementById(par[0]);
        var claseSelect = document.getElementById(par[1]);

        if (!materiaSelect || !claseSelect) {
            return;
        }

        filtrarClases(materiaSelect, claseSelect);
        materiaSelect.addEventListener('change', function () {
            filtrarClases(materiaSelect, claseSelect);
        });
    });
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>