<?php

declare(strict_types=1);

$tituloPagina = $tituloPagina ?? 'Sistema de Clases';
$colorAcento = $colorAcento ?? '#4B7FA8';
if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $colorAcento)) {
    $colorAcento = '#4B7FA8';
}

$paginaActual = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$enlacesExtraNav = is_array($enlacesExtraNav ?? null) ? $enlacesExtraNav : [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($tituloPagina, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body style="--acento: <?= htmlspecialchars($colorAcento, ENT_QUOTES, 'UTF-8') ?>;">

<nav class="top-nav">
    <a href="index.php" class="<?= $paginaActual === 'index.php' ? 'nav-activo' : '' ?>">Materias Activas</a>
    <a href="index.php?archivadas=1">Materias Archivadas</a>
    <a href="buscar.php" class="<?= $paginaActual === 'buscar.php' ? 'nav-activo' : '' ?>">Buscador</a>
    <a href="tareas.php" class="<?= $paginaActual === 'tareas.php' ? 'nav-activo' : '' ?>">Tareas y Entregas</a>

    <?php if (count($enlacesExtraNav) > 0): ?>
        <span class="nav-sep">|</span>
        <?php foreach ($enlacesExtraNav as $enlace): ?>
            <?php if (!empty($enlace['href']) && !empty($enlace['label'])): ?>
                <a href="<?= htmlspecialchars((string) $enlace['href'], ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars((string) $enlace['label'], ENT_QUOTES, 'UTF-8') ?>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if (!empty($usuarioActual['usuario'])): ?>
        <span class="nav-usuario">
            <span class="nav-usuario-nombre"><?= htmlspecialchars((string) $usuarioActual['usuario'], ENT_QUOTES, 'UTF-8') ?></span>
            <a href="logout.php" class="nav-salir">Cerrar sesión</a>
        </span>
    <?php endif; ?>
</nav>
