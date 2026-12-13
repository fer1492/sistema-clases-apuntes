# AGENTS.md

## Project
- Plain PHP 8 + MariaDB/MySQL app for class notes ("apuntes de clases"). No framework, no Composer, no build step, no test suite.
- Each root `*.php` is a standalone page. Authenticated pages (`index`, `clases`, `tareas`, `apuntes`, `materiales`, `buscar`) require, in this order:
  `config/db.php` → `includes/security.php` → `includes/auth.php` → `includes/helpers.php`, then `$usuarioActual = auth_requerir($pdo);`.
- Layout via `includes/header.php` (uses optional `$tituloPagina`, `$colorAcento`, `$enlacesExtraNav`, `$usuarioActual`) and `includes/footer.php`.
- Local runs at a subfolder (`http://localhost/apuntes-clases/`); production runs at web root. Keep asset/link paths **relative** (`assets/css/estilos.css`, `login.php`); use `__DIR__` only for filesystem paths.

## Data model & multi-user scoping (critical)
- Private multi-user. `materias.usuario_id` → `usuarios`. All other tables reach the user through `materias`: `clases.materia_id`, `apuntes/materiales.clase_id`, `tareas.materia_id`.
- Every SELECT/UPDATE/DELETE must be scoped to the current user (usually JOIN to `materias` + `AND m.usuario_id = :usuario_id`); child-record ownership checks use the same chain. Skipping this leaks data across users (IDOR).
- `registro.php` is open registration; each user only sees their own data.

## Security conventions (enforced per page, not globally)
- Start every PHP file with `declare(strict_types=1);`.
- Any POST handler: form includes `csrf_field()`, and the page rejects with HTTP 400 when `!csrf_valido()` **before** processing.
- Escape all echoed values with `htmlspecialchars($v, ENT_QUOTES, 'UTF-8')`.
- Use PDO prepared statements (`$pdo` from config; `ATTR_EMULATE_PREPARES = false`).
- Uploads (`materiales.php`): max 20 MB, extension whitelist, stored as `uploads/clase_<id>_<hex>.<ext>`. `uploads/.htaccess` blocks script execution; `config/.htaccess` and `includes/.htaccess` block direct web access.
- Auth: `password_hash`/`password_verify`; login lockout after 5 failed attempts for 30 s (session-based).

## Local environment (Windows/XAMPP gotchas)
- PHP: `C:\xampp\php\php.exe`; MySQL: `C:\xampp\mysql\bin\mysql.exe` (root, no password), DB `sistema_clases_mvp`.
- XAMPP MariaDB is **not** the Windows `MySQL80` service. If port 3306 is closed, start XAMPP's own:
  `Start-Process C:\xampp\mysql\bin\mysqld.exe -ArgumentList '--defaults-file=C:\xampp\mysql\bin\my.ini'`.
- `config/db.php` is gitignored and machine/deploy-specific (template: `config/db.example.php`). Never overwrite the server's `db.php` with the local one.
- Files must be **UTF-8 without BOM**. Do not use `Set-Content -Encoding UTF8` (adds BOM); use the edit/write tools. For `mysqldump` output use `cmd /c "mysqldump ... > file.sql"`, not PowerShell `>` (writes UTF-16).

## Verify changes
- No test/lint suite. Syntax-check changed files: `& C:\xampp\php\php.exe -l path\to\file.php`.
- Smoke test in browser at `http://localhost/apuntes-clases/`; hard-refresh (Ctrl+F5) after CSS changes.

## Database & migrations
- `database/schema.sql` = current structure only (no data). Each change goes in `database/migrations/AAAAMMDD_descripcion.sql` (see `database/migrations/README.md`).
- Apply schema changes **manually**: locally in XAMPP and in production via InfinityFree phpMyAdmin → SQL tab. Never reimport a full dump into production (wipes real data).
- `crear_usuario.php` is CLI-only (403 over web) to create/reset users; the host has no CLI, so use `registro.php` there.

## Deploy (GitHub → InfinityFree)
- `.github/workflows/deploy.yml` deploys on push to `main` (and manual dispatch) over FTP; needs repo secrets `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`.
- Uploads to `/htdocs/` but **excludes** `config/db.php`, `uploads/*`, `database/**`, `*.sql`, `*.zip`, `.git*`, `.github/**`; changing those does not deploy.
- Only committed+pushed files deploy. CI never touches the database.
- Local `apuntes-clases.zip` and `backup.sql` are gitignored artifacts; don't commit them.
