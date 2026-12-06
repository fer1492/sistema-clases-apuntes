<?php

declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';

if (auth_usuario($pdo) !== null) {
    header('Location: index.php');
    exit;
}

$error = '';

$stmtConteo = $pdo->query('SELECT COUNT(*) AS total FROM usuarios');
$hayUsuarios = (int) ($stmtConteo->fetch()['total'] ?? 0) > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        $error = 'Sesión expirada o solicitud inválida. Recarga la página e inténtalo de nuevo.';
    } else {
        $usuario = trim((string) ($_POST['usuario'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $bloqueo = auth_bloqueo_restante();

        if ($bloqueo > 0) {
            $error = 'Demasiados intentos fallidos. Espera ' . $bloqueo . ' segundo(s) e inténtalo de nuevo.';
        } elseif ($usuario === '' || $password === '') {
            $error = 'Ingresa tu usuario y contraseña.';
        } elseif (auth_login($pdo, $usuario, $password)) {
            header('Location: index.php');
            exit;
        } else {
            $error = auth_bloqueo_restante() > 0
                ? 'Demasiados intentos fallidos. Espera unos segundos e inténtalo de nuevo.'
                : 'Usuario o contraseña incorrectos.';
        }
    }
}

$tituloPagina = 'Iniciar sesión — Sistema de Clases';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($tituloPagina, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body class="auth-body">
    <main class="auth-card">
        <h1>Sistema de Clases</h1>
        <p class="sub">Inicia sesión para administrar tus materias, apuntes y tareas.</p>

        <?php if (!$hayUsuarios): ?>
            <div class="alerta-err">
                No hay ninguna cuenta creada todavía.
                <a href="registro.php">Crea la primera aquí</a>.
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alerta-err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php" class="auth-form">
            <?= csrf_field() ?>
            <div>
                <label for="usuario">Usuario</label>
                <input type="text" id="usuario" name="usuario" autocomplete="username" required autofocus>
            </div>
            <div>
                <label for="password">Contraseña</label>
                <input type="password" id="password" name="password" autocomplete="current-password" required>
            </div>
            <button type="submit">Entrar</button>
        </form>

        <p class="auth-alt">¿No tienes cuenta? <a href="registro.php">Crea una</a></p>
    </main>
</body>
</html>
