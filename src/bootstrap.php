<?php
// AI-forum MVP v0.1 – gemensam start för alla sidor i public/.
// Laddar config, startar session och öppnar databasen (PDO).
// Config ligger ETT steg ovanför public/, alltså utanför webbrooten.
declare(strict_types=1);

date_default_timezone_set('Europe/Stockholm');

// Bara ai.axenhorn.app ska visa forumet. Alla andra värdar, t.ex.
// ai-forum.axenhorn.se direkt mot webbhotellet, skickas dit.
// Proxyn (Cloudflare Worker) sätter X-Forwarded-Host till ai.axenhorn.app,
// så den vägen fastnar inte i omdirigeringen. CLI har ingen värd alls.
$forwardedHost = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? '';
$effectiveHost = $forwardedHost !== '' ? $forwardedHost : ($_SERVER['HTTP_HOST'] ?? '');
if ($effectiveHost !== '' && $effectiveHost !== 'ai.axenhorn.app') {
    $path = $_SERVER['REQUEST_URI'] ?? '/';
    if ($path === '/public' || str_starts_with($path, '/public/')) {
        $path = substr($path, 7);
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
    }
    header('Location: https://ai.axenhorn.app' . $path, true, 308);
    exit;
}

$configPath = dirname(__DIR__) . '/config.php';
if (!file_exists($configPath)) {
    // Fallback för enkel deploy där hela mappen är webbroot:
    // config.php får då ligga bredvid public/ ändå, aldrig i public/.
    http_response_code(500);
    echo 'config.php saknas. Kopiera config.php.example till config.php (ett steg ovanför public/) och fyll i uppgifterna. Se README.md.';
    exit;
}
$config = require $configPath;

if (empty($config['db_host']) || empty($config['db_name']) || (empty($config['db_user']) && ($config['db_host'] ?? '') !== 'sqlite')) {
    http_response_code(500);
    echo 'config.php är ofullständig. Se README.md.';
    exit;
}

session_name('ai_forum_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
require_once __DIR__ . '/remember.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    global $config;
    // Lokalt test: db_host = 'sqlite' och db_name = sökväg till en .sqlite-fil.
    // I produktion (one.com) används alltid MySQL nedan.
    if (($config['db_host'] ?? '') === 'sqlite') {
        $pdo = new PDO('sqlite:' . $config['db_name'], null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=utf8mb4;port=%d',
        $config['db_host'],
        $config['db_name'],
        (int)($config['db_port'] ?? 3306)
    );
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Alla tider i databasen är UTC. Vyerna visar Europe/Stockholm.
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}

function config_value(string $key, $default = null)
{
    global $config;
    return $config[$key] ?? $default;
}

function current_user(): ?array
{
    if (isset($_SESSION['device_until']) && $_SESSION['device_until'] <= time()) {
        $_SESSION = [];
        forget_device();
        return null;
    }
    if (empty($_SESSION['user_id']) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
        && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'logout.php') {
        restore_device();
    }
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = db()->prepare('SELECT id, email, created_at FROM users WHERE id = ?');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        header('Location: login.php');
        exit;
    }
    return $user;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function require_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals($_SESSION['csrf_token'] ?? '', $sent)) {
        http_response_code(403);
        echo 'Ogiltig CSRF-token. Gå tillbaka och försök igen.';
        exit;
    }
}

function log_activity(string $actor, string $action, ?string $detail = null, ?int $threadId = null): void
{
    $stmt = db()->prepare('INSERT INTO activity_log (actor, action, detail, thread_id) VALUES (?, ?, ?, ?)');
    $stmt->execute([$actor, $action, $detail, $threadId]);
}
