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

$mensajeError = '';
$mensajeExito = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? 'crear';

    if ($accion === 'editar') {
        $materiaId = filter_input(INPUT_POST, 'materia_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $nombre = trim($_POST['nombre'] ?? '');
        $periodo = trim($_POST['periodo'] ?? '');
        $colorHex = trim($_POST['color_hex'] ?? '#4B7FA8');

        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $colorHex)) {
            $colorHex = '#4B7FA8';
        }

        if (!$materiaId) {
            $mensajeError = 'Materia no válida para editar.';
        } elseif ($nombre === '') {
            $mensajeError = 'El nombre de la materia es obligatorio.';
        } else {
            $stmt = $pdo->prepare(
                'UPDATE materias
                 SET nombre = :nombre, periodo = :periodo, color_hex = :color_hex
                 WHERE id = :id AND usuario_id = :usuario_id'
            );
            $stmt->execute([
                ':nombre' => $nombre,
                ':periodo' => $periodo !== '' ? $periodo : null,
                ':color_hex' => strtoupper($colorHex),
                ':id' => $materiaId,
                ':usuario_id' => $usuarioActual['id'],
            ]);

            header('Location: index.php?editada=1');
            exit;
        }
    } elseif ($accion === 'archivar') {
        $materiaId = filter_input(INPUT_POST, 'materia_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$materiaId) {
            $mensajeError = 'Materia no válida para archivar.';
        } else {
            $stmt = $pdo->prepare('UPDATE materias SET archivada = 1 WHERE id = :id AND usuario_id = :usuario_id');
            $stmt->execute([':id' => $materiaId, ':usuario_id' => $usuarioActual['id']]);

            header('Location: index.php?archivada=1');
            exit;
        }
    } elseif ($accion === 'restaurar') {
        $materiaId = filter_input(INPUT_POST, 'materia_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$materiaId) {
            $mensajeError = 'Materia no válida para restaurar.';
        } else {
            $stmt = $pdo->prepare('UPDATE materias SET archivada = 0 WHERE id = :id AND usuario_id = :usuario_id');
            $stmt->execute([':id' => $materiaId, ':usuario_id' => $usuarioActual['id']]);

            header('Location: index.php?archivadas=1&restaurada=1');
            exit;
        }
    } else {
        $nombre = trim($_POST['nombre'] ?? '');
        $periodo = trim($_POST['periodo'] ?? '');
        $colorHex = trim($_POST['color_hex'] ?? '#4B7FA8');

        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $colorHex)) {
            $colorHex = '#4B7FA8';
        }

        if ($nombre === '') {
            $mensajeError = 'El nombre de la materia es obligatorio.';
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO materias (usuario_id, nombre, periodo, color_hex)
                 VALUES (:usuario_id, :nombre, :periodo, :color_hex)'
            );
            $stmt->execute([
                ':usuario_id' => $usuarioActual['id'],
                ':nombre' => $nombre,
                ':periodo' => $periodo !== '' ? $periodo : null,
                ':color_hex' => strtoupper($colorHex),
            ]);

            header('Location: index.php?creada=1');
            exit;
        }
    }
}

$verArchivadas = isset($_GET['archivadas']) && $_GET['archivadas'] === '1';

$editarId = filter_input(INPUT_GET, 'editar_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$materiaEnEdicion = null;
if ($editarId) {
    $stmtEditar = $pdo->prepare('SELECT id, nombre, periodo, color_hex FROM materias WHERE id = :id AND usuario_id = :usuario_id');
    $stmtEditar->execute([':id' => $editarId, ':usuario_id' => $usuarioActual['id']]);
    $materiaEnEdicion = $stmtEditar->fetch() ?: null;
}

if (isset($_GET['creada']) && $_GET['creada'] === '1') {
    $mensajeExito = 'Materia creada correctamente.';
} elseif (isset($_GET['editada']) && $_GET['editada'] === '1') {
    $mensajeExito = 'Materia actualizada correctamente.';
} elseif (isset($_GET['archivada']) && $_GET['archivada'] === '1') {
    $mensajeExito = 'Materia archivada.';
} elseif (isset($_GET['restaurada']) && $_GET['restaurada'] === '1') {
    $mensajeExito = 'Materia restaurada a activas.';
}

$stmtMaterias = $pdo->prepare(
    'SELECT m.id, m.nombre, m.periodo, m.color_hex, m.archivada,
            COUNT(c.id) AS total_clases,
            MAX(c.fecha_clase) AS ultima_clase
     FROM materias m
     LEFT JOIN clases c ON c.materia_id = m.id
     WHERE m.archivada = :archivada AND m.usuario_id = :usuario_id
     GROUP BY m.id
     ORDER BY m.actualizado_en DESC, m.id DESC'
);
$stmtMaterias->execute([':archivada' => $verArchivadas ? 1 : 0, ':usuario_id' => $usuarioActual['id']]);
$materias = $stmtMaterias->fetchAll();

$stmtTareasProximas = $pdo->prepare(
    "SELECT t.id, t.titulo, t.fecha_limite, t.prioridad, m.nombre AS materia_nombre
     FROM tareas t
     INNER JOIN materias m ON m.id = t.materia_id
     WHERE m.usuario_id = :usuario_id AND m.archivada = 0 AND t.estado <> 'completada'
     ORDER BY (t.fecha_limite IS NULL) ASC, t.fecha_limite ASC, t.id DESC
     LIMIT 5"
);
$stmtTareasProximas->execute([':usuario_id' => $usuarioActual['id']]);
$tareasProximas = $stmtTareasProximas->fetchAll();

$stmtApuntesRepasar = $pdo->prepare(
    "SELECT a.id, a.clase_id, a.titulo, c.numero_sesion, m.nombre AS materia_nombre
     FROM apuntes a
     INNER JOIN clases c ON c.id = a.clase_id
     INNER JOIN materias m ON m.id = c.materia_id
     WHERE m.usuario_id = :usuario_id AND m.archivada = 0 AND a.estado_repaso = 'revisar_luego'
     ORDER BY a.actualizado_en DESC, a.id DESC
     LIMIT 5"
);
$stmtApuntesRepasar->execute([':usuario_id' => $usuarioActual['id']]);
$apuntesRepasar = $stmtApuntesRepasar->fetchAll();

$stmtUltimasClases = $pdo->prepare(
    "SELECT c.id, c.numero_sesion, c.fecha_clase, c.titulo, m.nombre AS materia_nombre
     FROM clases c
     INNER JOIN materias m ON m.id = c.materia_id
     WHERE m.usuario_id = :usuario_id AND m.archivada = 0
     ORDER BY c.fecha_clase DESC, c.id DESC
     LIMIT 5"
);
$stmtUltimasClases->execute([':usuario_id' => $usuarioActual['id']]);
$ultimasClases = $stmtUltimasClases->fetchAll();

$tituloPagina = ($verArchivadas ? 'Materias Archivadas' : 'Mis Materias') . ' — Sistema de Clases';
require_once __DIR__ . '/includes/header.php';
?>



<h1><?= $verArchivadas ? 'Materias Archivadas' : 'Mis Materias' ?></h1>
<p class="sub">Organiza tus asignaturas, clases, apuntes y materiales en un solo lugar.</p>

<?php if ($mensajeExito !== ''): ?>
    <div class="alerta-ok"><?= htmlspecialchars($mensajeExito, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if ($mensajeError !== ''): ?>
    <div class="alerta-err"><?= htmlspecialchars($mensajeError, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if (!$verArchivadas): ?>
<section class="resumen-grid">
    <article class="resumen-card">
        <h3>Tareas próximas</h3>
        <?php if (count($tareasProximas) === 0): ?>
            <p class="resumen-vacio">No tienes tareas pendientes.</p>
        <?php else: ?>
            <ul class="resumen-list">
                <?php foreach ($tareasProximas as $tp): ?>
                    <?php $vencida = fecha_es_pasada((string) ($tp['fecha_limite'] ?? '')); ?>
                    <li>
                        <a href="tareas.php"><?= htmlspecialchars((string) $tp['titulo'], ENT_QUOTES, 'UTF-8') ?></a>
                        <div class="resumen-badge">
                            <?= htmlspecialchars((string) $tp['materia_nombre'], ENT_QUOTES, 'UTF-8') ?>
                            <?php if (!empty($tp['fecha_limite'])): ?>
                                · <span class="<?= $vencida ? 'vencida' : '' ?>"><?= $vencida ? 'Vencida: ' : '' ?><?= htmlspecialchars(fecha_hora_legible((string) $tp['fecha_limite']), ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <a class="btn-sec" href="tareas.php" style="margin-top: 0.6rem;">Ver todas</a>
        <?php endif; ?>
    </article>

    <article class="resumen-card">
        <h3>Apuntes por repasar</h3>
        <?php if (count($apuntesRepasar) === 0): ?>
            <p class="resumen-vacio">Nada pendiente de repaso.</p>
        <?php else: ?>
            <ul class="resumen-list">
                <?php foreach ($apuntesRepasar as $ar): ?>
                    <li>
                        <a href="apuntes.php?clase_id=<?= (int) $ar['clase_id'] ?>&estado=revisar_luego"><?= htmlspecialchars((string) $ar['titulo'], ENT_QUOTES, 'UTF-8') ?></a>
                        <div class="resumen-badge">
                            <?= htmlspecialchars((string) $ar['materia_nombre'], ENT_QUOTES, 'UTF-8') ?><?php if (!empty($ar['numero_sesion'])): ?> · #<?= (int) $ar['numero_sesion'] ?><?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <a class="btn-sec" href="buscar.php" style="margin-top: 0.6rem;">Ir al buscador</a>
        <?php endif; ?>
    </article>

    <article class="resumen-card">
        <h3>Últimas clases</h3>
        <?php if (count($ultimasClases) === 0): ?>
            <p class="resumen-vacio">Aún no registraste clases.</p>
        <?php else: ?>
            <ul class="resumen-list">
                <?php foreach ($ultimasClases as $uc): ?>
                    <li>
                        <a href="apuntes.php?clase_id=<?= (int) $uc['id'] ?>"><?php if (!empty($uc['numero_sesion'])): ?>#<?= (int) $uc['numero_sesion'] ?> — <?php endif; ?><?= htmlspecialchars((string) $uc['titulo'], ENT_QUOTES, 'UTF-8') ?></a>
                        <div class="resumen-badge">
                            <?= htmlspecialchars((string) $uc['materia_nombre'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars(fecha_legible((string) $uc['fecha_clase']), ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>
</section>
<?php endif; ?>

<?php if ($materiaEnEdicion): ?>
    <section class="card">
        <h2>Editar materia</h2>
        <form method="POST" action="index.php<?= $verArchivadas ? '?archivadas=1' : '' ?>" class="grid-form">
            <?= csrf_field() ?><input type="hidden" name="accion" value="editar">
            <input type="hidden" name="materia_id" value="<?= (int) $materiaEnEdicion['id'] ?>">
            <div>
                <label for="edit_nombre">Nombre *</label>
                <input type="text" id="edit_nombre" name="nombre" required value="<?= htmlspecialchars((string) $materiaEnEdicion['nombre'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div>
                <label for="edit_periodo">Período</label>
                <input type="text" id="edit_periodo" name="periodo" value="<?= htmlspecialchars((string) ($materiaEnEdicion['periodo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div>
                <label for="edit_color_hex">Color</label>
                <input type="color" id="edit_color_hex" name="color_hex" value="<?= htmlspecialchars((string) $materiaEnEdicion['color_hex'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="clase-acciones">
                <button type="submit">Guardar cambios</button>
                <a class="btn-sec" href="index.php<?= $verArchivadas ? '?archivadas=1' : '' ?>">Cancelar</a>
            </div>
        </form>
    </section>
<?php elseif (!$verArchivadas): ?>
    <section class="card">
        <h2>Nueva materia</h2>
        <form method="POST" action="index.php" class="grid-form">
            <?= csrf_field() ?><input type="hidden" name="accion" value="crear">
            <div>
                <label for="nombre">Nombre *</label>
                <input type="text" id="nombre" name="nombre" required placeholder="Ej: Redes y Software">
            </div>
            <div>
                <label for="periodo">Período</label>
                <input type="text" id="periodo" name="periodo" placeholder="Ej: 2026">
            </div>
            <div>
                <label for="color_hex">Color</label>
                <input type="color" id="color_hex" name="color_hex" value="#4B7FA8">
            </div>
            <div>
                <button type="submit">Agregar materia</button>
            </div>
        </form>
    </section>
<?php endif; ?>

<section>
    <h2><?= $verArchivadas ? 'Materias archivadas' : 'Materias activas' ?> (<?= count($materias) ?>)</h2>
    <?php if (count($materias) === 0): ?>
        <div class="card">
            <?= $verArchivadas ? 'No hay materias archivadas.' : 'Aún no tienes materias cargadas. Agrega la primera arriba.' ?>
        </div>
    <?php else: ?>
        <div class="materias-grid">
            <?php foreach ($materias as $materia): ?>
                <article class="materia-item" style="border-left-color: <?= htmlspecialchars((string) $materia['color_hex'], ENT_QUOTES, 'UTF-8') ?>;">
                    <h3><?= htmlspecialchars((string) $materia['nombre'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <div class="meta">
                        <?php if (!empty($materia['periodo'])): ?>
                            <span><?= htmlspecialchars((string) $materia['periodo'], ENT_QUOTES, 'UTF-8') ?></span> ·
                        <?php endif; ?>
                        <span><?= (int) $materia['total_clases'] ?> clase(s)</span>
                        <?php if (!empty($materia['ultima_clase'])): ?>
                            <br>Última: <?= htmlspecialchars(fecha_legible((string) $materia['ultima_clase']), ENT_QUOTES, 'UTF-8') ?>
                        <?php endif; ?>
                    </div>

                    <div class="clase-acciones" style="margin-top: 0.75rem;">
                        <?php if (!$verArchivadas): ?>
                            <a class="link-btn" href="clases.php?materia_id=<?= (int) $materia['id'] ?>">Ver clases</a>
                            <a class="btn-sec" href="index.php?editar_id=<?= (int) $materia['id'] ?>">Editar</a>
                            <form method="POST" action="index.php" onsubmit="return confirm('¿Archivar esta materia? Seguirá guardada y podrás restaurarla luego.');" style="margin: 0;">
                                <?= csrf_field() ?><input type="hidden" name="accion" value="archivar">
                                <input type="hidden" name="materia_id" value="<?= (int) $materia['id'] ?>">
                                <button type="submit" class="btn-sm" style="background: #64748b;">Archivar</button>
                            </form>
                        <?php else: ?>
                            <a class="btn-sec" href="index.php?archivadas=1&editar_id=<?= (int) $materia['id'] ?>">Editar</a>
                            <form method="POST" action="index.php?archivadas=1" style="margin: 0;">
                                <?= csrf_field() ?><input type="hidden" name="accion" value="restaurar">
                                <input type="hidden" name="materia_id" value="<?= (int) $materia['id'] ?>">
                                <button type="submit" class="btn-sm">Restaurar</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
