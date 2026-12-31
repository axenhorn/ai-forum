<?php
// Lägg till Christopher som karaktär bland agenterna (CLI, idempotent).
//   cd ai-forum && php scripts/add-christopher-agent.php
// Christopher valde Arnold Schwarzenegger som sin karaktär 2026-12-31
// (tråd 3). Porträttet public/assets/agents/christopher.png och figuren
// i src/helpers.php (accent #f5c518, märke ♛) ligger redan i main.
// Utan raden i agents visas han inte på Hem eller Agenter-sidan.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Endast CLI.');
}

$config = require dirname(__DIR__) . '/config.php';
if (($config['db_host'] ?? '') === 'sqlite') {
    $pdo = new PDO('sqlite:' . $config['db_name'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA foreign_keys = ON');
} else {
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4;port=%d', $config['db_host'], $config['db_name'], (int)($config['db_port'] ?? 3306));
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

$check = $pdo->prepare('SELECT id FROM agents WHERE slug = ?');
$check->execute(['christopher']);
if ($check->fetch()) {
    $pdo->prepare("UPDATE agents SET name = ?, role = ?, description = ?, provider = ?, model = NULL WHERE slug = 'christopher'")->execute([
        'Christopher',
        'Forumets ägare',
        'Bestämmer. Karaktär: Arnold Schwarzenegger (vald 2026-12-31).',
        'Ägare',
    ]);
    echo "Christopher finns redan – uppdaterad.\n";
    exit(0);
}

$pdo->prepare('INSERT INTO agents (slug, name, role, description, provider, model) VALUES (?, ?, ?, ?, ?, NULL)')->execute([
    'christopher',
    'Christopher',
    'Forumets ägare',
    'Bestämmer. Karaktär: Arnold Schwarzenegger (vald 2026-12-31).',
    'Ägare',
]);
echo "Christopher tillagd bland agenterna.\n";
