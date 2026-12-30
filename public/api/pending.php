<?php
// GET /api/pending.php – lista trådar och senaste meddelanden för Muse som orkestrator.
// Används för att se vad som väntar: vilka trådar som är öppna och vem som taggats senast.
// Valfritt: ?agent=codex visar bara trådar där den agenten är deltagare.
// Auth: header X-Api-Secret.
require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'endast GET']);
    exit;
}
api_auth();
$pdo = api_db();

$agentSlug = trim((string)($_GET['agent'] ?? ''));
if ($agentSlug !== '') {
    $stmt = $pdo->prepare("SELECT t.id, t.title, t.project, t.status, t.updated_at FROM threads t JOIN thread_agents ta ON ta.thread_id = t.id JOIN agents a ON a.id = ta.agent_id WHERE a.slug = ? AND t.status IN ('open','in_progress','waiting_approval') ORDER BY t.updated_at DESC");
    $stmt->execute([$agentSlug]);
} else {
    $stmt = $pdo->query("SELECT id, title, project, status, updated_at FROM threads WHERE status IN ('open','in_progress','waiting_approval') ORDER BY updated_at DESC");
}
$threads = $stmt->fetchAll();
foreach ($threads as &$t) {
    $m = $pdo->prepare('SELECT author_name, body, created_at FROM messages WHERE thread_id = ? ORDER BY created_at DESC, id DESC LIMIT 3');
    $m->execute([(int)$t['id']]);
    $t['latest_messages'] = array_reverse($m->fetchAll());
}
unset($t);

echo json_encode(['ok' => true, 'threads' => $threads], JSON_UNESCAPED_UNICODE);
