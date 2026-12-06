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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        $error = 'Sesión expirada o solicitud inválida. Recarga la página e inténtalo de nuevo.';
    } else {
        $usuario = trim((string) ($_POST['usuario'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $password2 = (string) ($_POST['password2'] ?? '');

        if ($usuario === '' || $password === '' || $password2 === '') {
            $error = 'Completa todos los campos.';
        } elseif (mb_strlen($usuario) > 60) {
            $error = 'El usuario admite como máximo 60 caracteres.';
        } elseif (!preg_match('/^[A-Za-z0-9._-]+$/', $usuario)) {
            $error = 'El usuario solo puede tener letras, números, punto, guion y guion bajo.';
        } elseif (strlen($password) < 8) {
            $error = 'La contraseña debe tener al menos 8 caracteres.';
        } elseif ($password !== $password2) {
            $error = 'Las contraseñas no coinciden.';
        } else {
            $stmtExiste = $pdo->prepare('SELECT id FROM usuarios WHERE usuario = :usuario');
            $stmtExiste->execute([':usuario' => $usuario]);

            if ($stmtExiste->fetch()) {
                $error = 'Ese nombre de usuario ya está en uso. Elige otro.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmtInsert = $pdo->prepare('INSERT INTO usuarios (usuario, password_hash) VALUES (:usuario, :hash)');
                $stmtInsert->execute([':usuario' => $usuario, ':hash' => $hash]);

                auth_login($pdo, $usuario, $password);

                header('Location: index.php');
                exit;
            }
        }
    }
}

$tituloPagina = 'Crear cuenta — Sistema de Clases';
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
        <h1>Crear cuenta</h1>
        <p class="sub">Tu cuenta tendrá sus propias materias, apuntes y tareas, separadas de las de los demás.</p>

        <?php if ($error !== ''): ?>
            <div class="alerta-err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST" action="registro.php" class="auth-form">
            <?= csrf_field() ?>
            <div>
                <label for="usuario">Usuario</label>
                <input type="text" id="usuario" name="usuario" autocomplete="username" required autofocus
                       value="<?= htmlspecialchars((string) ($_POST['usuario'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div>
                <label for="password">Contraseña (mínimo 8 caracteres)</label>
                <input type="password" id="password" name="password" autocomplete="new-password" required>
            </div>
            <div>
                <label for="password2">Repetir contraseña</label>
                <input type="password" id="password2" name="password2" autocomplete="new-password" required>
            </div>
            <button type="submit">Crear cuenta</button>
        </form>

        <p class="auth-alt">¿Ya tienes cuenta? <a href="login.php">Inicia sesión</a></p>
    </main>
</body>
</html>
