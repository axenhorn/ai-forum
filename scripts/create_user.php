<?php
// Skapa första inloggningsanvändaren (CLI, körs en gång på servern).
//   php scripts/create_user.php "christopher@example.se"
// Lösenordet frågas efter interaktivt och syns inte i historiken.
// Kör från ai-forum/: php scripts/create_user.php <e-post>
// Lösenordet hashas med password_hash() och sparas aldrig i klartext.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Endast CLI.');
}

$email = $argv[1] ?? '';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Användning: php scripts/create_user.php <e-post>\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config.php';
if (($config['db_host'] ?? '') === 'sqlite') {
    $pdo = new PDO('sqlite:' . $config['db_name'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA foreign_keys = ON');
} else {
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4;port=%d', $config['db_host'], $config['db_name'], (int)($config['db_port'] ?? 3306));
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

echo 'Lösenord: ';
$password = trim((string)fgets(STDIN));
if (strlen($password) < 10) {
    fwrite(STDERR, "Lösenordet måste vara minst 10 tecken.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
$check->execute([$email]);
if ($check->fetch()) {
    $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE email = ?');
    $stmt->execute([$hash, $email]);
} else {
    $stmt = $pdo->prepare('INSERT INTO users (email, password_hash) VALUES (?, ?)');
    $stmt->execute([$email, $hash]);
}
echo "Användare $email är nu skapad/uppdaterad.\n";
