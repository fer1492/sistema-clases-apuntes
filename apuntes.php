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

$claseId = filter_input(INPUT_GET, 'clase_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if (!$claseId && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $claseId = filter_input(INPUT_POST, 'clase_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
}

if (!$claseId) {
    header('Location: index.php');
    exit;
}

$stmtClase = $pdo->prepare(
    'SELECT c.id, c.materia_id, c.numero_sesion, c.fecha_clase, c.titulo, c.resumen_corto,
            m.nombre AS materia_nombre, m.color_hex
     FROM clases c
     INNER JOIN materias m ON m.id = c.materia_id
     WHERE c.id = :clase_id AND m.usuario_id = :usuario_id'
);
$stmtClase->execute([':clase_id' => $claseId, ':usuario_id' => $usuarioActual['id']]);
$clase = $stmtClase->fetch();

if (!$clase) {
    http_response_code(404);
    exit('La clase solicitada no existe. <a href="index.php">Volver a materias</a>');
}

$estadosValidos = APUNTE_ESTADOS;
$etiquetasEstado = APUNTE_ESTADOS_ETIQUETAS;

$filtroEstadoRaw = (string) ($_GET['estado'] ?? $_POST['estado_filtro'] ?? 'todos');
$filtroEstado = in_array($filtroEstadoRaw, $estadosValidos, true) ? $filtroEstadoRaw : 'todos';

$queryFiltro = $filtroEstado !== 'todos' ? '&estado=' . urlencode($filtroEstado) : '';

$mensajeError = '';
$mensajeExito = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? 'crear';

    if ($accion === 'cambiar_estado') {
        $apunteId = filter_input(INPUT_POST, 'apunte_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $nuevoEstado = $_POST['estado_repaso'] ?? '';

        if (!$apunteId || !in_array($nuevoEstado, $estadosValidos, true)) {
            $mensajeError = 'No se pudo actualizar el estado del apunte.';
        } else {
            $stmtEstado = $pdo->prepare(
                'UPDATE apuntes
                 SET estado_repaso = :estado_repaso
                 WHERE id = :id AND clase_id = :clase_id'
            );
            $stmtEstado->execute([
                ':estado_repaso' => $nuevoEstado,
                ':id' => $apunteId,
                ':clase_id' => $claseId,
            ]);

            header('Location: apuntes.php?clase_id=' . $claseId . $queryFiltro . '&estado_actualizado=1');
            exit;
        }
    } elseif ($accion === 'editar') {
        $apunteId = filter_input(INPUT_POST, 'apunte_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $titulo = trim($_POST['titulo'] ?? '');
        $contenido = trim($_POST['contenido'] ?? '');
        $estadoRepaso = $_POST['estado_repaso'] ?? 'borrador';

        if (!in_array($estadoRepaso, $estadosValidos, true)) {
            $estadoRepaso = 'borrador';
        }

        if (!$apunteId) {
            $mensajeError = 'Apunte no válido para editar.';
        } elseif ($titulo === '' || $contenido === '') {
            $mensajeError = 'El título y el contenido del apunte son obligatorios.';
        } else {
            $stmtUpdate = $pdo->prepare(
                'UPDATE apuntes
                 SET titulo = :titulo, contenido = :contenido, estado_repaso = :estado_repaso
                 WHERE id = :id AND clase_id = :clase_id'
            );
            $stmtUpdate->execute([
                ':titulo' => $titulo,
                ':contenido' => $contenido,
                ':estado_repaso' => $estadoRepaso,
                ':id' => $apunteId,
                ':clase_id' => $claseId,
            ]);

            header('Location: apuntes.php?clase_id=' . $claseId . $queryFiltro . '&editado=1');
            exit;
        }
    } elseif ($accion === 'eliminar') {
        $apunteId = filter_input(INPUT_POST, 'apunte_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (!$apunteId) {
            $mensajeError = 'Apunte no válido para eliminar.';
        } else {
            $stmtDelete = $pdo->prepare(
                'DELETE FROM apuntes
                 WHERE id = :id AND clase_id = :clase_id'
            );
            $stmtDelete->execute([
                ':id' => $apunteId,
                ':clase_id' => $claseId,
            ]);

            header('Location: apuntes.php?clase_id=' . $claseId . $queryFiltro . '&eliminado=1');
            exit;
        }
    } else {
        $titulo = trim($_POST['titulo'] ?? '');
        $contenido = trim($_POST['contenido'] ?? '');
        $estadoRepaso = $_POST['estado_repaso'] ?? 'borrador';

        if (!in_array($estadoRepaso, $estadosValidos, true)) {
            $estadoRepaso = 'borrador';
        }

        if ($titulo === '' || $contenido === '') {
            $mensajeError = 'El título y el contenido del apunte son obligatorios.';
        } else {
            $stmtInsert = $pdo->prepare(
                'INSERT INTO apuntes (clase_id, titulo, contenido, estado_repaso)
                 VALUES (:clase_id, :titulo, :contenido, :estado_repaso)'
            );
            $stmtInsert->execute([
                ':clase_id' => $claseId,
                ':titulo' => $titulo,
                ':contenido' => $contenido,
                ':estado_repaso' => $estadoRepaso,
            ]);

            header('Location: apuntes.php?clase_id=' . $claseId . $queryFiltro . '&creado=1');
            exit;
        }
    }
}

$editarId = filter_input(INPUT_GET, 'editar_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$apunteEnEdicion = null;

if ($editarId) {
    $stmtEditar = $pdo->prepare(
        'SELECT id, titulo, contenido, estado_repaso
         FROM apuntes
         WHERE id = :id AND clase_id = :clase_id'
    );
    $stmtEditar->execute([
        ':id' => $editarId,
        ':clase_id' => $claseId,
    ]);
    $apunteEnEdicion = $stmtEditar->fetch() ?: null;
}

if (isset($_GET['creado']) && $_GET['creado'] === '1') {
    $mensajeExito = 'Apunte guardado correctamente.';
} elseif (isset($_GET['estado_actualizado']) && $_GET['estado_actualizado'] === '1') {
    $mensajeExito = 'Estado de repaso actualizado.';
} elseif (isset($_GET['editado']) && $_GET['editado'] === '1') {
    $mensajeExito = 'Apunte actualizado correctamente.';
} elseif (isset($_GET['eliminado']) && $_GET['eliminado'] === '1') {
    $mensajeExito = 'Apunte eliminado.';
}

$sqlApuntes =
    'SELECT id, titulo, contenido, estado_repaso, creado_en, actualizado_en
     FROM apuntes
     WHERE clase_id = :clase_id';
$paramsApuntes = [':clase_id' => $claseId];

if ($filtroEstado !== 'todos') {
    $sqlApuntes .= ' AND estado_repaso = :estado_repaso';
    $paramsApuntes[':estado_repaso'] = $filtroEstado;
}

$sqlApuntes .= ' ORDER BY actualizado_en DESC, id DESC';

$stmtApuntes = $pdo->prepare($sqlApuntes);
$stmtApuntes->execute($paramsApuntes);
$apuntes = $stmtApuntes->fetchAll();

$tituloPagina = 'Apuntes — ' . $clase['titulo'];
$colorAcento = $clase['color_hex'];
$enlacesExtraNav = [
    ['href' => 'clases.php?materia_id=' . (int) $clase['materia_id'], 'label' => '← Clases de ' . $clase['materia_nombre']],
    ['href' => 'materiales.php?clase_id=' . (int) $claseId, 'label' => 'Materiales de esta clase'],
];
require_once __DIR__ . '/includes/header.php';
?>



<header class="banner">
    <div class="meta">
        <?= htmlspecialchars($clase['materia_nombre'], ENT_QUOTES, 'UTF-8') ?>
        · Fecha: <?= htmlspecialchars(fecha_legible((string) $clase['fecha_clase']), ENT_QUOTES, 'UTF-8') ?>
    </div>
    <h1>
        Apuntes —
        <?php if (!empty($clase['numero_sesion'])): ?>
            Clase #<?= (int) $clase['numero_sesion'] ?>:
        <?php endif; ?>
        <?= htmlspecialchars($clase['titulo'], ENT_QUOTES, 'UTF-8') ?>
    </h1>
    <?php if (!empty($clase['resumen_corto'])): ?>
        <div class="meta"><?= htmlspecialchars($clase['resumen_corto'], ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
</header>

<?php if ($mensajeExito !== ''): ?>
    <div class="alerta-ok"><?= htmlspecialchars($mensajeExito, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if ($mensajeError !== ''): ?>
    <div class="alerta-err"><?= htmlspecialchars($mensajeError, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if ($apunteEnEdicion): ?>
    <?php $estadoEdit = in_array($apunteEnEdicion['estado_repaso'], $estadosValidos, true) ? $apunteEnEdicion['estado_repaso'] : 'borrador'; ?>
    <section class="card">
        <h2>Editar apunte</h2>
        <form method="POST" action="apuntes.php?clase_id=<?= (int) $claseId ?><?= htmlspecialchars($queryFiltro, ENT_QUOTES, 'UTF-8') ?>">
            <?= csrf_field() ?><input type="hidden" name="accion" value="editar">
            <input type="hidden" name="clase_id" value="<?= (int) $claseId ?>">
            <input type="hidden" name="apunte_id" value="<?= (int) $apunteEnEdicion['id'] ?>">
            <input type="hidden" name="estado_filtro" value="<?= htmlspecialchars($filtroEstado, ENT_QUOTES, 'UTF-8') ?>">

            <div class="form-row">
                <div>
                    <label for="edit_titulo">Título del apunte *</label>
                    <input type="text" id="edit_titulo" name="titulo" required value="<?= htmlspecialchars($apunteEnEdicion['titulo'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div>
                    <label for="edit_estado">Estado de repaso</label>
                    <select id="edit_estado" name="estado_repaso">
                        <?php foreach ($etiquetasEstado as $valor => $etiqueta): ?>
                            <option value="<?= htmlspecialchars($valor, ENT_QUOTES, 'UTF-8') ?>" <?= $estadoEdit === $valor ? 'selected' : '' ?>>
                                <?= htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="margin-bottom: 0.85rem;">
                <label for="edit_contenido">Contenido *</label>
                <textarea id="edit_contenido" name="contenido" required><?= htmlspecialchars($apunteEnEdicion['contenido'], ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <div class="clase-acciones">
                <button type="submit">Guardar cambios</button>
                <a class="btn-sec" href="apuntes.php?clase_id=<?= (int) $claseId ?><?= htmlspecialchars($queryFiltro, ENT_QUOTES, 'UTF-8') ?>">Cancelar</a>
            </div>
        </form>
    </section>
<?php else: ?>
    <section class="card">
        <h2>Nuevo apunte</h2>
        <form method="POST" action="apuntes.php?clase_id=<?= (int) $claseId ?><?= htmlspecialchars($queryFiltro, ENT_QUOTES, 'UTF-8') ?>">
            <?= csrf_field() ?><input type="hidden" name="accion" value="crear">
            <input type="hidden" name="clase_id" value="<?= (int) $claseId ?>">
            <input type="hidden" name="estado_filtro" value="<?= htmlspecialchars($filtroEstado, ENT_QUOTES, 'UTF-8') ?>">

            <div class="form-row">
                <div>
                    <label for="titulo">Título del apunte *</label>
                    <input type="text" id="titulo" name="titulo" required placeholder="Ej: Resumen de VLSM y máscara variable">
                </div>
                <div>
                    <label for="estado_repaso">Estado de repaso</label>
                    <select id="estado_repaso" name="estado_repaso">
                        <option value="borrador">Borrador</option>
                        <option value="revisar_luego">Revisar luego</option>
                        <option value="repasado">Repasado</option>
                    </select>
                </div>
            </div>

            <div style="margin-bottom: 0.85rem;">
                <label for="contenido">Contenido *</label>
                <textarea id="contenido" name="contenido" required placeholder="Escribe aquí las notas, comandos, definiciones o ejemplos de la clase..."></textarea>
            </div>

            <button type="submit">Guardar apunte</button>
        </form>
    </section>
<?php endif; ?>

<section>
    <h2>Apuntes de esta clase (<?= count($apuntes) ?>)</h2>

    <div class="filtro-bar" style="margin-bottom: 1rem;">
        <a class="filtro-link <?= $filtroEstado === 'todos' ? 'activo' : '' ?>" href="apuntes.php?clase_id=<?= (int) $claseId ?>">Todos</a>
        <?php foreach ($etiquetasEstado as $valor => $etiqueta): ?>
            <a class="filtro-link <?= $filtroEstado === $valor ? 'activo' : '' ?>" href="apuntes.php?clase_id=<?= (int) $claseId ?>&estado=<?= urlencode($valor) ?>">
                <?= htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if (count($apuntes) === 0): ?>
        <div class="card">
            <?= $filtroEstado === 'todos'
                ? 'Todavía no hay apuntes en esta clase. Crea el primero arriba.'
                : 'No hay apuntes con este estado de repaso en esta clase.' ?>
        </div>
    <?php else: ?>
        <?php foreach ($apuntes as $apunte): ?>
            <?php $estado = in_array($apunte['estado_repaso'], $estadosValidos, true) ? $apunte['estado_repaso'] : 'borrador'; ?>
            <article class="apunte-card">
                <div class="apunte-top">
                    <h3><?= htmlspecialchars($apunte['titulo'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <span class="badge estado-<?= htmlspecialchars($estado, ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($etiquetasEstado[$estado], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </div>
                <div class="meta">Actualizado: <?= htmlspecialchars(fecha_hora_legible((string) $apunte['actualizado_en']), ENT_QUOTES, 'UTF-8') ?></div>
                <div class="contenido-apunte"><?= htmlspecialchars($apunte['contenido'], ENT_QUOTES, 'UTF-8') ?></div>

                <div class="clase-acciones" style="justify-content: space-between;">
                    <form method="POST" action="apuntes.php?clase_id=<?= (int) $claseId ?><?= htmlspecialchars($queryFiltro, ENT_QUOTES, 'UTF-8') ?>" class="estado-form">
                        <?= csrf_field() ?><input type="hidden" name="accion" value="cambiar_estado">
                        <input type="hidden" name="clase_id" value="<?= (int) $claseId ?>">
                        <input type="hidden" name="apunte_id" value="<?= (int) $apunte['id'] ?>">
                        <input type="hidden" name="estado_filtro" value="<?= htmlspecialchars($filtroEstado, ENT_QUOTES, 'UTF-8') ?>">
                        <label for="estado_<?= (int) $apunte['id'] ?>" style="margin: 0;">Marcar como:</label>
                        <select id="estado_<?= (int) $apunte['id'] ?>" name="estado_repaso">
                            <?php foreach ($etiquetasEstado as $valor => $etiqueta): ?>
                                <option value="<?= htmlspecialchars($valor, ENT_QUOTES, 'UTF-8') ?>" <?= $estado === $valor ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn-sm">Actualizar estado</button>
                    </form>

                    <div class="clase-acciones">
                        <a class="btn-sec" href="apuntes.php?clase_id=<?= (int) $claseId ?>&editar_id=<?= (int) $apunte['id'] ?><?= htmlspecialchars($queryFiltro, ENT_QUOTES, 'UTF-8') ?>">Editar</a>
                        <form method="POST" action="apuntes.php?clase_id=<?= (int) $claseId ?><?= htmlspecialchars($queryFiltro, ENT_QUOTES, 'UTF-8') ?>" onsubmit="return confirm('¿Eliminar este apunte? Esta acción no se puede deshacer.');" style="margin: 0;">
                            <?= csrf_field() ?><input type="hidden" name="accion" value="eliminar">
                            <input type="hidden" name="clase_id" value="<?= (int) $claseId ?>">
                            <input type="hidden" name="apunte_id" value="<?= (int) $apunte['id'] ?>">
                            <input type="hidden" name="estado_filtro" value="<?= htmlspecialchars($filtroEstado, ENT_QUOTES, 'UTF-8') ?>">
                            <button type="submit" class="btn-sm" style="background: #dc2626;">Eliminar</button>
                        </form>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>