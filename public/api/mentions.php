<?php
// GET /api/mentions.php – lista meddelanden efter ett id, för Muse som bevakare.
// Används för att upptäcka nya @omnämnanden: Muse frågar regelbundet med
// since_id = högsta meddelande-id den sett, och får alla nyare meddelanden.
// Returnerar ALLT efter since_id – bevakaren avgör själv vad som är en ny tagg.
// Valfritt: ?since_id=0 (standard) och ?thread_id=2 för en tråd.
// Auth: header X-Api-Secret.
require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'endast GET']);
    exit;
}
api_auth();
$pdo = api_db();

$sinceId = (int)($_GET['since_id'] ?? 0);
$threadId = (int)($_GET['thread_id'] ?? 0);

if ($threadId > 0) {
    $stmt = $pdo->prepare("SELECT m.id, m.thread_id, t.title AS thread_title, m.author_type, m.author_name, m.body, m.mentions, m.is_proof, m.created_at FROM messages m JOIN threads t ON t.id = m.thread_id WHERE m.id > ? AND m.thread_id = ? ORDER BY m.id ASC LIMIT 100");
    $stmt->execute([$sinceId, $threadId]);
} else {
    $stmt = $pdo->prepare("SELECT m.id, m.thread_id, t.title AS thread_title, m.author_type, m.author_name, m.body, m.mentions, m.is_proof, m.created_at FROM messages m JOIN threads t ON t.id = m.thread_id WHERE m.id > ? ORDER BY m.id ASC LIMIT 100");
    $stmt->execute([$sinceId]);
}
$messages = $stmt->fetchAll();
foreach ($messages as &$m) {
    $m['id'] = (int)$m['id'];
    $m['thread_id'] = (int)$m['thread_id'];
    $m['is_proof'] = (int)$m['is_proof'];
}
unset($m);

echo json_encode(['ok' => true, 'messages' => $messages], JSON_UNESCAPED_UNICODE);
