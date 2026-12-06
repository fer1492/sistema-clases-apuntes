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

$tiposValidos = MATERIAL_TIPOS;
$etiquetasTipo = MATERIAL_TIPOS_ETIQUETAS;

$mensajeError = '';
$mensajeExito = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? 'crear';

    if ($accion === 'eliminar') {
        $materialId = filter_input(INPUT_POST, 'material_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (!$materialId) {
            $mensajeError = 'Material no válido para eliminar.';
        } else {
            $stmtBuscar = $pdo->prepare(
                'SELECT nombre_archivo_fisico
                 FROM materiales
                 WHERE id = :id AND clase_id = :clase_id'
            );
            $stmtBuscar->execute([
                ':id' => $materialId,
                ':clase_id' => $claseId,
            ]);
            $material = $stmtBuscar->fetch();

            if ($material) {
                $stmtDelete = $pdo->prepare(
                    'DELETE FROM materiales
                     WHERE id = :id AND clase_id = :clase_id'
                );
                $stmtDelete->execute([
                    ':id' => $materialId,
                    ':clase_id' => $claseId,
                ]);

                if (!empty($material['nombre_archivo_fisico'])) {
                    $archivoBase = basename((string) $material['nombre_archivo_fisico']);
                    $rutaArchivo = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $archivoBase;
                    if (is_file($rutaArchivo)) {
                        @unlink($rutaArchivo);
                    }
                }
            }

            header('Location: materiales.php?clase_id=' . $claseId . '&eliminado=1');
            exit;
        }
    } else {
        $nombreVisible = trim($_POST['nombre_visible'] ?? '');
        $tipoRecurso = $_POST['tipo_recurso'] ?? 'otro';
        $urlExterna = trim($_POST['url_externa'] ?? '');

        if (!in_array($tipoRecurso, $tiposValidos, true)) {
            $tipoRecurso = 'otro';
        }

        $tieneArchivo = isset($_FILES['archivo'])
            && is_array($_FILES['archivo'])
            && ($_FILES['archivo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        if ($tieneArchivo) {
            $errorSubida = $_FILES['archivo']['error'];
            if ($errorSubida !== UPLOAD_ERR_OK) {
                $mensajeError = 'Ocurrió un error al subir el archivo (código ' . (int) $errorSubida . ').';
            } else {
                $tamanoBytes = (int) ($_FILES['archivo']['size'] ?? 0);
                $maxBytes = 20 * 1024 * 1024; // 20 MB

                if ($tamanoBytes <= 0 || $tamanoBytes > $maxBytes) {
                    $mensajeError = 'El archivo debe pesar entre 1 byte y 20 MB.';
                } else {
                    $nombreOriginal = basename((string) ($_FILES['archivo']['name'] ?? 'archivo'));
                    $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
                    $extPermitidas = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'md', 'zip', 'pkt', 'c', 'cpp'];

                    if ($ext === '' || !in_array($ext, $extPermitidas, true)) {
                        $mensajeError = 'Extensión de archivo no permitida por seguridad.';
                    } else {
                        $uploadsDir = __DIR__ . '/uploads';
                        if (!is_dir($uploadsDir) && !mkdir($uploadsDir, 0775, true) && !is_dir($uploadsDir)) {
                            $mensajeError = 'No se pudo preparar la carpeta uploads.';
                        } else {
                            $nombreFisico = 'clase_' . $claseId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                            $rutaFisica = $uploadsDir . DIRECTORY_SEPARATOR . $nombreFisico;

                            if (!move_uploaded_file((string) $_FILES['archivo']['tmp_name'], $rutaFisica)) {
                                $mensajeError = 'No se pudo guardar el archivo en el servidor.';
                            } else {
                                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                                $mimeType = $finfo ? (finfo_file($finfo, $rutaFisica) ?: null) : null;
                                if ($finfo) {
                                    finfo_close($finfo);
                                }

                                $nombreFinal = $nombreVisible !== '' ? $nombreVisible : $nombreOriginal;
                                $rutaRelativa = 'uploads/' . $nombreFisico;

                                $stmtInsert = $pdo->prepare(
                                    'INSERT INTO materiales (clase_id, nombre_visible, tipo_recurso, ruta_o_url, nombre_archivo_fisico, mime_type, tamano_bytes)
                                     VALUES (:clase_id, :nombre_visible, :tipo_recurso, :ruta_o_url, :nombre_archivo_fisico, :mime_type, :tamano_bytes)'
                                );
                                $stmtInsert->execute([
                                    ':clase_id' => $claseId,
                                    ':nombre_visible' => $nombreFinal,
                                    ':tipo_recurso' => $tipoRecurso,
                                    ':ruta_o_url' => $rutaRelativa,
                                    ':nombre_archivo_fisico' => $nombreFisico,
                                    ':mime_type' => $mimeType,
                                    ':tamano_bytes' => $tamanoBytes,
                                ]);

                                header('Location: materiales.php?clase_id=' . $claseId . '&creado=1');
                                exit;
                            }
                        }
                    }
                }
            }
        } else {
            if ($urlExterna === '' || !filter_var($urlExterna, FILTER_VALIDATE_URL)) {
                $mensajeError = 'Debes seleccionar un archivo o ingresar una URL válida (con http:// o https://).';
            } else {
                $esquema = strtolower((string) parse_url($urlExterna, PHP_URL_SCHEME));
                if (!in_array($esquema, ['http', 'https'], true)) {
                    $mensajeError = 'Solo se permiten enlaces con http:// o https://.';
                } else {
                    $nombreFinal = $nombreVisible !== '' ? $nombreVisible : $urlExterna;
                    $tipoFinal = $tipoRecurso === 'otro' ? 'enlace' : $tipoRecurso;

                    $stmtInsert = $pdo->prepare(
                        'INSERT INTO materiales (clase_id, nombre_visible, tipo_recurso, ruta_o_url, nombre_archivo_fisico, mime_type, tamano_bytes)
                         VALUES (:clase_id, :nombre_visible, :tipo_recurso, :ruta_o_url, NULL, NULL, NULL)'
                    );
                    $stmtInsert->execute([
                        ':clase_id' => $claseId,
                        ':nombre_visible' => $nombreFinal,
                        ':tipo_recurso' => $tipoFinal,
                        ':ruta_o_url' => $urlExterna,
                    ]);

                    header('Location: materiales.php?clase_id=' . $claseId . '&creado=1');
                    exit;
                }
            }
        }
    }
}

if (isset($_GET['creado']) && $_GET['creado'] === '1') {
    $mensajeExito = 'Material guardado correctamente.';
} elseif (isset($_GET['eliminado']) && $_GET['eliminado'] === '1') {
    $mensajeExito = 'Material eliminado.';
}

$stmtMateriales = $pdo->prepare(
    'SELECT id, nombre_visible, tipo_recurso, ruta_o_url, nombre_archivo_fisico, tamano_bytes, creado_en
     FROM materiales
     WHERE clase_id = :clase_id
     ORDER BY id DESC'
);
$stmtMateriales->execute([':clase_id' => $claseId]);
$materiales = $stmtMateriales->fetchAll();

$tituloPagina = 'Materiales — ' . $clase['titulo'];
$colorAcento = $clase['color_hex'];
$enlacesExtraNav = [
    ['href' => 'clases.php?materia_id=' . (int) $clase['materia_id'], 'label' => '← Clases de ' . $clase['materia_nombre']],
    ['href' => 'apuntes.php?clase_id=' . (int) $claseId, 'label' => 'Apuntes de esta clase'],
];
require_once __DIR__ . '/includes/header.php';
?>



<header class="banner">
    <div class="meta">
        <?= htmlspecialchars($clase['materia_nombre'], ENT_QUOTES, 'UTF-8') ?> · Fecha: <?= htmlspecialchars(fecha_legible((string) $clase['fecha_clase']), ENT_QUOTES, 'UTF-8') ?>
    </div>
    <h1>
        Materiales —
        <?php if (!empty($clase['numero_sesion'])): ?>
            Clase #<?= (int) $clase['numero_sesion'] ?>:
        <?php endif; ?>
        <?= htmlspecialchars($clase['titulo'], ENT_QUOTES, 'UTF-8') ?>
    </h1>
</header>

<?php if ($mensajeExito !== ''): ?>
    <div class="alerta-ok"><?= htmlspecialchars($mensajeExito, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if ($mensajeError !== ''): ?>
    <div class="alerta-err"><?= htmlspecialchars($mensajeError, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<section class="card">
    <h2>Agregar material (archivo o enlace)</h2>
    <form method="POST" action="materiales.php?clase_id=<?= (int) $claseId ?>" enctype="multipart/form-data" class="grid-form">
        <?= csrf_field() ?><input type="hidden" name="accion" value="crear">
        <input type="hidden" name="clase_id" value="<?= (int) $claseId ?>">

        <div>
            <label for="nombre_visible">Nombre visible</label>
            <input type="text" id="nombre_visible" name="nombre_visible" placeholder="Ej: Guía práctica o Packet Tracer">
        </div>

        <div>
            <label for="tipo_recurso">Tipo</label>
            <select id="tipo_recurso" name="tipo_recurso">
                <?php foreach ($etiquetasTipo as $valor => $etiqueta): ?>
                    <option value="<?= htmlspecialchars($valor, ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="archivo">Subir archivo (máx. 20 MB)</label>
            <input type="file" id="archivo" name="archivo">
        </div>

        <div>
            <label for="url_externa">O enlace externo (https://...)</label>
            <input type="url" id="url_externa" name="url_externa" placeholder="https://...">
        </div>

        <div>
            <button type="submit">Guardar material</button>
        </div>
    </form>
</section>

<section>
    <h2>Materiales de esta clase (<?= count($materiales) ?>)</h2>
    <?php if (count($materiales) === 0): ?>
        <div class="card">Aún no hay materiales adjuntos en esta clase.</div>
    <?php else: ?>
        <?php foreach ($materiales as $mat): ?>
            <?php $tipo = in_array($mat['tipo_recurso'], $tiposValidos, true) ? $mat['tipo_recurso'] : 'otro'; ?>
            <article class="material-item">
                <div>
                    <span class="badge"><?= htmlspecialchars($etiquetasTipo[$tipo], ENT_QUOTES, 'UTF-8') ?></span>
                    <strong><?= htmlspecialchars((string) $mat['nombre_visible'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <div class="meta">
                        <?php if (!empty($mat['nombre_archivo_fisico'])): ?>
                            Archivo local · <?= number_format(((int) $mat['tamano_bytes']) / 1024, 1) ?> KB
                        <?php else: ?>
                            Enlace externo
                        <?php endif; ?>
                    </div>
                </div>
                <div class="clase-acciones">
                    <a class="btn-abrir" href="<?= htmlspecialchars((string) $mat['ruta_o_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">
                        Abrir
                    </a>
                    <form method="POST" action="materiales.php?clase_id=<?= (int) $claseId ?>" onsubmit="return confirm('¿Eliminar este material?');" style="margin: 0;">
                        <?= csrf_field() ?><input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="clase_id" value="<?= (int) $claseId ?>">
                        <input type="hidden" name="material_id" value="<?= (int) $mat['id'] ?>">
                        <button type="submit" class="btn-sm" style="background: #dc2626;">Eliminar</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>