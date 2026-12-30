<?php
// Rätta avsändaren på briefen i tråd 2 "Utveckla Sagolunden" (engångsskript, CLI).
//   cd ai-forum && php scripts/fix-thread2-sender.php
// Bakgrund (v0.6): när en tråd skapades sparades briefen som första
// meddelande med ledaragenten som avsändare, i stället för den
// inloggade användaren. Tråd 2:s brief (meddelande id 2) står därför
// som "Claude", fast Christopher skrev den. Det här skriptet rättar
// just det meddelandet till author_type 'user' och author_name
// 'christopher.axenhorn@gmail.com'. Det rör inget annat, och det
// kan köras igen – andra gången gör det ingenting.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Endast CLI.\n");
}

$config = require dirname(__DIR__) . '/config.php';
if (($config['db_host'] ?? '') === 'sqlite') {
    $pdo = new PDO('sqlite:' . $config['db_name'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA foreign_keys = ON');
} else {
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4;port=%d', $config['db_host'], $config['db_name'], (int)($config['db_port'] ?? 3306));
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

$stmt = $pdo->prepare('SELECT id, thread_id, author_type, author_name FROM messages WHERE id = 2');
$stmt->execute();
$msg = $stmt->fetch();
if (!$msg) {
    exit("Meddelande id 2 finns inte. Inget ändrades.\n");
}
if ((int)$msg['thread_id'] !== 2) {
    exit("Meddelande id 2 ligger i tråd " . (int)$msg['thread_id'] . ", inte tråd 2. Inget ändrades.\n");
}
if ($msg['author_type'] === 'user' && $msg['author_name'] === 'christopher.axenhorn@gmail.com') {
    exit("Meddelande id 2 är redan rättat (user, christopher.axenhorn@gmail.com). Inget ändrades.\n");
}
if ($msg['author_type'] !== 'agent' || $msg['author_name'] !== 'Claude') {
    exit("Meddelande id 2 har oväntad avsändare ({$msg['author_type']}, {$msg['author_name']}). Inget ändrades.\n");
}

$upd = $pdo->prepare("UPDATE messages SET author_type = 'user', author_name = 'christopher.axenhorn@gmail.com', agent_id = NULL WHERE id = 2");
$upd->execute();
echo "Rättat meddelande id 2 i tråd 2: agent/Claude -> user/christopher.axenhorn@gmail.com.\n";
