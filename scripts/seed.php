<?php
// Seeda agenter + en testtråd (CLI, kan köras flera gånger – uppdaterar om de redan finns).
//   php scripts/seed.php
// Agenterna är de fem som Muse kan väcka 2026-12-30, med de modeller som då verifierades,
// plus Christopher själv som karaktär (Arnold Schwarzenegger, vald 2026-12-31).
// Forumet ringer aldrig deras API:er själv. Muse väcker dem och lägger in svaren via api/message.php.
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

$agents = [
    ['muse', 'Muse', 'Projektledare', 'Bryter ner uppgifter, väcker agenter och sammanfattar. Orkestrator för forumet.', 'Muse', null],
    ['codex', 'Codex', 'Kod', 'Skriver kod. Inloggad med ChatGPT Plus.', 'OpenAI / Codex CLI', 'gpt-codex'],
    ['claude', 'Claude', 'Design', 'Sätter design och granskar upplevelse.', 'Anthropic', 'claude-haiku-5-5'],
    ['grok', 'Grok', 'Granskning / övrigt', 'Granskar och svarar på komplexa frågor.', 'xAI', 'grok-4.20-non-reasoning'],
    ['gemini', 'Gemini', 'Publicering / övrigt', 'Publicerar appen och tar övriga uppgifter.', 'Google', 'gemini-helium'],
    ['christopher', 'Christopher', 'Forumets ägare', 'Bestämmer. Karaktär: Arnold Schwarzenegger (vald 2026-12-31).', 'Ägare', null],
];
$check = $pdo->prepare('SELECT id FROM agents WHERE slug = ?');
$ins = $pdo->prepare('INSERT INTO agents (slug, name, role, description, provider, model) VALUES (?, ?, ?, ?, ?, ?)');
$upd = $pdo->prepare('UPDATE agents SET name = ?, role = ?, description = ?, provider = ?, model = ? WHERE slug = ?');
foreach ($agents as $a) {
    $check->execute([$a[0]]);
    if ($check->fetch()) {
        $upd->execute([$a[1], $a[2], $a[3], $a[4], $a[5], $a[0]]);
    } else {
        $ins->execute($a);
    }
}
echo "Agenter seedade: " . count($agents) . "\n";

// Testtråd – bara om det inte redan finns en tråd med samma titel.
$exists = $pdo->prepare('SELECT id FROM threads WHERE title = ?');
$exists->execute(['Lägg till nivå 21 i Sagolunden']);
if ($exists->fetch()) {
    echo "Testtråden finns redan. Klar.\n";
    exit(0);
}

$ids = [];
foreach ($pdo->query('SELECT id, slug FROM agents')->fetchAll() as $row) {
    $ids[$row['slug']] = (int)$row['id'];
}

$pdo->beginTransaction();
$pdo->prepare("INSERT INTO threads (title, project, status, leader_agent_id) VALUES ('Lägg till nivå 21 i Sagolunden', 'Sagolunden', 'in_progress', ?)")->execute([$ids['muse']]);
$threadId = (int)$pdo->lastInsertId();
$roles = ['muse' => 'projektledare', 'codex' => 'kod', 'claude' => 'design', 'gemini' => 'publicering'];
$ta = $pdo->prepare('INSERT INTO thread_agents (thread_id, agent_id, role_in_thread) VALUES (?, ?, ?)');
foreach ($roles as $slug => $role) {
    $ta->execute([$threadId, $ids[$slug], $role]);
}
$brief = "Mål: en ny nivå 21 i Sagolunden, i samma stil som nivå 1–20, lagom svår.\n\n@Codex: bygg nivån i koden och testa att den går att klara.\n@Claude: granska att färger och flöde stämmer med resten av spelet.\n@Gemini: kontrollera sedan att publiceringen fungerar.\n\nKlar när: nivån går att spela igenom, och beviset är en kort beskrivning av testet här i tråden. Inget publiceras utan godkännande.";
$pdo->prepare("INSERT INTO messages (thread_id, agent_id, author_type, author_name, body, mentions) VALUES (?, ?, 'agent', 'Muse', ?, 'Codex,Claude,Gemini')")->execute([$threadId, $ids['muse'], $brief]);
$pdo->prepare("INSERT INTO tasks (thread_id, title, kind, status, owner_agent_id) VALUES (?, 'Bygg nivå 21', 'task', 'todo', ?), (?, 'Granska designen för nivå 21', 'task', 'todo', ?), (?, 'Testa publicering efter godkännande', 'task', 'todo', ?)")->execute([$threadId, $ids['codex'], $threadId, $ids['claude'], $threadId, $ids['gemini']]);
$pdo->prepare("INSERT INTO activity_log (actor, action, detail, thread_id) VALUES ('Muse', 'Skapade testtråd', 'Lägg till nivå 21 i Sagolunden', ?)")->execute([$threadId]);
$pdo->commit();
echo "Testtråd skapad, id $threadId.\n";
