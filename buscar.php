<?php

declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$usuarioActual = auth_requerir($pdo);

$consulta = trim((string) ($_GET['q'] ?? ''));
$tipoFiltro = $_GET['tipo'] ?? 'todos';
$tiposValidos = ['todos', 'apuntes', 'clases'];

if (!in_array($tipoFiltro, $tiposValidos, true)) {
    $tipoFiltro = 'todos';
}

$resultadosApuntes = [];
$resultadosClases = [];
$errorBusqueda = '';

if ($consulta !== '') {
    if (mb_strlen($consulta) < 2) {
        $errorBusqueda = 'Escribe al menos 2 caracteres para buscar.';
    } else {
        $like = '%' . $consulta . '%';

        if ($tipoFiltro === 'todos' || $tipoFiltro === 'apuntes') {
            $sqlApuntes =
                'SELECT a.id, a.clase_id, a.titulo, a.contenido, a.estado_repaso, a.actualizado_en,
                        c.titulo AS clase_titulo, c.numero_sesion, c.fecha_clase,
                        m.id AS materia_id, m.nombre AS materia_nombre, m.color_hex,
                        (
                            CASE WHEN MATCH(a.titulo, a.contenido) AGAINST (:q_ft_a IN NATURAL LANGUAGE MODE)
                                 THEN MATCH(a.titulo, a.contenido) AGAINST (:q_ft_a2 IN NATURAL LANGUAGE MODE)
                                 ELSE 0
                            END
                            + CASE WHEN a.titulo LIKE :q_like_a_titulo THEN 2 ELSE 0 END
                            + CASE WHEN a.contenido LIKE :q_like_a_cont THEN 1 ELSE 0 END
                        ) AS relevancia
                 FROM apuntes a
                 INNER JOIN clases c ON c.id = a.clase_id
                 INNER JOIN materias m ON m.id = c.materia_id
                 WHERE m.archivada = 0
                   AND m.usuario_id = :usuario_id
                   AND (
                       MATCH(a.titulo, a.contenido) AGAINST (:q_where_a IN NATURAL LANGUAGE MODE)
                       OR a.titulo LIKE :q_where_a_t
                       OR a.contenido LIKE :q_where_a_c
                   )
                 ORDER BY relevancia DESC, a.actualizado_en DESC, a.id DESC';

            $stmtApuntes = $pdo->prepare($sqlApuntes);
            $stmtApuntes->execute([
                ':q_ft_a' => $consulta,
                ':q_ft_a2' => $consulta,
                ':q_like_a_titulo' => $like,
                ':q_like_a_cont' => $like,
                ':q_where_a' => $consulta,
                ':q_where_a_t' => $like,
                ':q_where_a_c' => $like,
                ':usuario_id' => $usuarioActual['id'],
            ]);
            $resultadosApuntes = $stmtApuntes->fetchAll();
        }

        if ($tipoFiltro === 'todos' || $tipoFiltro === 'clases') {
            $sqlClases =
                'SELECT c.id, c.materia_id, c.numero_sesion, c.fecha_clase, c.titulo, c.resumen_corto,
                        m.nombre AS materia_nombre, m.color_hex,
                        (
                            CASE WHEN MATCH(c.titulo, c.resumen_corto) AGAINST (:q_ft_c IN NATURAL LANGUAGE MODE)
                                 THEN MATCH(c.titulo, c.resumen_corto) AGAINST (:q_ft_c2 IN NATURAL LANGUAGE MODE)
                                 ELSE 0
                            END
                            + CASE WHEN c.titulo LIKE :q_like_c_titulo THEN 2 ELSE 0 END
                            + CASE WHEN c.resumen_corto LIKE :q_like_c_res THEN 1 ELSE 0 END
                        ) AS relevancia
                 FROM clases c
                 INNER JOIN materias m ON m.id = c.materia_id
                 WHERE m.archivada = 0
                   AND m.usuario_id = :usuario_id
                   AND (
                       MATCH(c.titulo, c.resumen_corto) AGAINST (:q_where_c IN NATURAL LANGUAGE MODE)
                       OR c.titulo LIKE :q_where_c_t
                       OR c.resumen_corto LIKE :q_where_c_r
                   )
                 ORDER BY relevancia DESC, c.fecha_clase DESC, c.id DESC';

            $stmtClases = $pdo->prepare($sqlClases);
            $stmtClases->execute([
                ':q_ft_c' => $consulta,
                ':q_ft_c2' => $consulta,
                ':q_like_c_titulo' => $like,
                ':q_like_c_res' => $like,
                ':q_where_c' => $consulta,
                ':q_where_c_t' => $like,
                ':q_where_c_r' => $like,
                ':usuario_id' => $usuarioActual['id'],
            ]);
            $resultadosClases = $stmtClases->fetchAll();
        }
    }
}

$totalResultados = count($resultadosApuntes) + count($resultadosClases);

$tituloPagina = 'Buscar — Sistema de Clases';
require_once __DIR__ . '/includes/header.php';
?>



<h1>Buscador</h1>
<p class="sub">Busca palabras clave o temas en tus apuntes y clases de materias activas.</p>

<?php if ($errorBusqueda !== ''): ?>
    <div class="alerta-err"><?= htmlspecialchars($errorBusqueda, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<section class="card">
    <form method="GET" action="buscar.php" class="grid-form">
        <div class="span-2">
            <label for="q">Palabra clave o frase</label>
            <input type="text" id="q" name="q" value="<?= htmlspecialchars($consulta, ENT_QUOTES, 'UTF-8') ?>" placeholder="Ej: VLSM, VLAN, routing, parcial...">
        </div>
        <div>
            <label for="tipo">Buscar en</label>
            <select id="tipo" name="tipo">
                <option value="todos" <?= $tipoFiltro === 'todos' ? 'selected' : '' ?>>Apuntes y clases</option>
                <option value="apuntes" <?= $tipoFiltro === 'apuntes' ? 'selected' : '' ?>>Solo apuntes</option>
                <option value="clases" <?= $tipoFiltro === 'clases' ? 'selected' : '' ?>>Solo clases</option>
            </select>
        </div>
        <div>
            <button type="submit">Buscar</button>
        </div>
    </form>
</section>

<?php if ($consulta !== '' && $errorBusqueda === ''): ?>
    <section>
        <h2>Resultados para "<?= htmlspecialchars($consulta, ENT_QUOTES, 'UTF-8') ?>" (<?= $totalResultados ?>)</h2>

        <?php if ($totalResultados === 0): ?>
            <div class="card">No se encontraron coincidencias para tu búsqueda.</div>
        <?php else: ?>
            <?php if (count($resultadosApuntes) > 0): ?>
                <h3>Apuntes (<?= count($resultadosApuntes) ?>)</h3>
                <?php foreach ($resultadosApuntes as $ap): ?>
                    <?php
                    $textoPlano = trim((string) $ap['contenido']);
                    $extracto = mb_strlen($textoPlano) > 220
                        ? mb_substr($textoPlano, 0, 220) . '…'
                        : $textoPlano;
                    ?>
                    <article class="apunte-card" style="border-left: 6px solid <?= htmlspecialchars((string) $ap['color_hex'], ENT_QUOTES, 'UTF-8') ?>;">
                        <div class="apunte-top">
                            <h3><?= htmlspecialchars((string) $ap['titulo'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <span class="badge estado-<?= htmlspecialchars((string) $ap['estado_repaso'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars((string) $ap['estado_repaso'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                        <div class="meta">
                            <strong><?= htmlspecialchars((string) $ap['materia_nombre'], ENT_QUOTES, 'UTF-8') ?></strong>
                            · Clase: <?= !empty($ap['numero_sesion']) ? '#' . (int) $ap['numero_sesion'] . ' ' : '' ?><?= htmlspecialchars((string) $ap['clase_titulo'], ENT_QUOTES, 'UTF-8') ?>
                            (<?= htmlspecialchars(fecha_legible((string) $ap['fecha_clase']), ENT_QUOTES, 'UTF-8') ?>)
                        </div>
                        <p class="desc"><?= htmlspecialchars($extracto, ENT_QUOTES, 'UTF-8') ?></p>
                        <a class="btn-sec" href="apuntes.php?clase_id=<?= (int) $ap['clase_id'] ?>">Ir al apunte en la clase →</a>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (count($resultadosClases) > 0): ?>
                <h3>Clases (<?= count($resultadosClases) ?>)</h3>
                <?php foreach ($resultadosClases as $cl): ?>
                    <article class="clase-item" style="border-left: 6px solid <?= htmlspecialchars((string) $cl['color_hex'], ENT_QUOTES, 'UTF-8') ?>;">
                        <div class="clase-header">
                            <h3 class="clase-titulo">
                                <?php if (!empty($cl['numero_sesion'])): ?>
                                    #<?= (int) $cl['numero_sesion'] ?> —
                                <?php endif; ?>
                                <?= htmlspecialchars((string) $cl['titulo'], ENT_QUOTES, 'UTF-8') ?>
                            </h3>
                            <span class="clase-fecha"><?= htmlspecialchars(fecha_legible((string) $cl['fecha_clase']), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="meta">
                            <strong><?= htmlspecialchars((string) $cl['materia_nombre'], ENT_QUOTES, 'UTF-8') ?></strong>
                        </div>
                        <?php if (!empty($cl['resumen_corto'])): ?>
                            <p class="clase-resumen"><?= htmlspecialchars((string) $cl['resumen_corto'], ENT_QUOTES, 'UTF-8') ?></p>
                        <?php endif; ?>
                        <div class="clase-acciones">
                            <a class="btn-sec" href="apuntes.php?clase_id=<?= (int) $cl['id'] ?>">Ver apuntes</a>
                            <a class="btn-sec" href="materiales.php?clase_id=<?= (int) $cl['id'] ?>">Ver materiales</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>