<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo puede ejecutarse desde la línea de comandos (CLI).');
}

require_once __DIR__ . '/config/db.php';

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS usuarios (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        usuario VARCHAR(60) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_usuarios_usuario (usuario)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

$usuario = $argv[1] ?? null;
$password = $argv[2] ?? null;

if ($usuario === null) {
    fwrite(STDOUT, 'Usuario: ');
    $usuario = trim((string) fgets(STDIN));
}

if ($password === null) {
    fwrite(STDOUT, 'Contraseña (se mostrará al escribir): ');
    $password = rtrim((string) fgets(STDIN), "\r\n");
}

$usuario = trim((string) $usuario);

if ($usuario === '') {
    fwrite(STDERR, "Error: el usuario no puede estar vacío.\n");
    exit(1);
}

if (mb_strlen($usuario) > 60) {
    fwrite(STDERR, "Error: el usuario admite como máximo 60 caracteres.\n");
    exit(1);
}

if (strlen((string) $password) < 8) {
    fwrite(STDERR, "Error: la contraseña debe tener al menos 8 caracteres.\n");
    exit(1);
}

$hash = password_hash((string) $password, PASSWORD_DEFAULT);

$stmtBuscar = $pdo->prepare('SELECT id FROM usuarios WHERE usuario = :usuario');
$stmtBuscar->execute([':usuario' => $usuario]);

if ($stmtBuscar->fetch()) {
    $stmt = $pdo->prepare('UPDATE usuarios SET password_hash = :hash WHERE usuario = :usuario');
    $stmt->execute([':hash' => $hash, ':usuario' => $usuario]);
    fwrite(STDOUT, "Contraseña actualizada para el usuario '{$usuario}'.\n");
} else {
    $stmt = $pdo->prepare('INSERT INTO usuarios (usuario, password_hash) VALUES (:usuario, :hash)');
    $stmt->execute([':usuario' => $usuario, ':hash' => $hash]);
    fwrite(STDOUT, "Usuario '{$usuario}' creado correctamente.\n");
}
