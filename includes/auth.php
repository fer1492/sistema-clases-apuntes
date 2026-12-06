<?php

declare(strict_types=1);

require_once __DIR__ . '/security.php';

const AUTH_MAX_INTENTOS = 5;
const AUTH_BLOQUEO_SEGUNDOS = 30;

function auth_usuario(PDO $pdo): ?array
{
    if (empty($_SESSION['usuario_id'])) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT id, usuario, creado_en FROM usuarios WHERE id = :id');
    $stmt->execute([':id' => $_SESSION['usuario_id']]);
    $usuario = $stmt->fetch();

    if (!$usuario) {
        unset($_SESSION['usuario_id']);

        return null;
    }

    return $usuario;
}

function auth_requerir(PDO $pdo): array
{
    $usuario = auth_usuario($pdo);

    if ($usuario === null) {
        header('Location: login.php');
        exit;
    }

    return $usuario;
}

function auth_bloqueo_restante(): int
{
    $hasta = (int) ($_SESSION['auth_bloqueo_hasta'] ?? 0);
    $restante = $hasta - time();

    return $restante > 0 ? $restante : 0;
}

function auth_login(PDO $pdo, string $usuario, string $password): bool
{
    if (auth_bloqueo_restante() > 0) {
        return false;
    }

    $stmt = $pdo->prepare('SELECT id, password_hash FROM usuarios WHERE usuario = :usuario');
    $stmt->execute([':usuario' => $usuario]);
    $fila = $stmt->fetch();

    $valido = $fila !== false && password_verify($password, (string) $fila['password_hash']);

    if (!$valido) {
        $_SESSION['auth_intentos'] = (int) ($_SESSION['auth_intentos'] ?? 0) + 1;

        if ($_SESSION['auth_intentos'] >= AUTH_MAX_INTENTOS) {
            $_SESSION['auth_bloqueo_hasta'] = time() + AUTH_BLOQUEO_SEGUNDOS;
            $_SESSION['auth_intentos'] = 0;
        }

        return false;
    }

    session_regenerate_id(true);
    $_SESSION['usuario_id'] = (int) $fila['id'];
    unset($_SESSION['auth_intentos'], $_SESSION['auth_bloqueo_hasta']);

    return true;
}

function auth_logout(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}
