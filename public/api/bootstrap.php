<?php
// API för Muse som orkestrator. Autentiseras med api_secret, INTE med användarinloggning.
// Skicka hemligheten som header X-Api-Secret, eller som fältet api_secret i POST.
// Config ligger ett steg ovanför public/, alltså utanför webbrooten.
declare(strict_types=1);

date_default_timezone_set('Europe/Stockholm');
header('Content-Type: application/json; charset=utf-8');

$configPath = dirname(__DIR__, 2) . '/config.php';
if (!file_exists($configPath)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'config.php saknas']);
    exit;
}
$config = require $configPath;

function api_db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    global $config;
    if (($config['db_host'] ?? '') === 'sqlite') {
        $pdo = new PDO('sqlite:' . $config['db_name'], null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4;port=%d', $config['db_host'], $config['db_name'], (int)($config['db_port'] ?? 3306));
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Alla tider i databasen är UTC.
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}

function api_auth(): void
{
    global $config;
    $secret = $config['api_secret'] ?? '';
    if ($secret === '' || $secret === 'BYT-UT-DETTA-TILL-EN-LAANG-SLUMPSTRAENG') {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'api_secret är inte satt i config.php']);
        exit;
    }
    $given = $_SERVER['HTTP_X_API_SECRET'] ?? $_POST['api_secret'] ?? '';
    if (!is_string($given) || !hash_equals($secret, $given)) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'ogiltig api_secret']);
        exit;
    }
}

function api_input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw !== '' && $raw !== false) {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            return $json;
        }
    }
    return $_POST;
}

function api_log(string $actor, string $action, ?string $detail = null, ?int $threadId = null): void
{
    $stmt = api_db()->prepare('INSERT INTO activity_log (actor, action, detail, thread_id) VALUES (?, ?, ?, ?)');
    $stmt->execute([$actor, $action, $detail, $threadId]);
}

function api_touch_agent(int $agentId): void
{
    $stmt = api_db()->prepare('UPDATE agents SET last_seen_at = ? WHERE id = ?');
    $stmt->execute([gmdate('Y-m-d H:i:s'), $agentId]);
}
