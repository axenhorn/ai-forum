<?php
// POST /api/message.php – lägg in ett agentsvar i en tråd.
// Används av Muse som orkestrator efter att ha väckt en agent (Codex, Claude, Grok, Gemini).
// JSON-body: { "thread_id": 1, "agent_slug": "codex", "body": "...", "is_proof": false,
//   "mentions": "Muse,Claude", "input_tokens": 120, "output_tokens": 80, "model": "grok-4.20-non-reasoning", "cost_usd": 0.0012 }
// input/output/model/cost är valfria. Om tokens skickas med sparas de också i token_usage.
// Auth: header X-Api-Secret.
require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'endast POST']);
    exit;
}
api_auth();
$in = api_input();
$pdo = api_db();

$threadId = (int)($in['thread_id'] ?? 0);
$slug = trim((string)($in['agent_slug'] ?? ''));
$body = trim((string)($in['body'] ?? ''));
if ($threadId <= 0 || $slug === '' || $body === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'thread_id, agent_slug och body krävs']);
    exit;
}

$thread = $pdo->prepare('SELECT id, title FROM threads WHERE id = ?');
$thread->execute([$threadId]);
$thread = $thread->fetch();
if (!$thread) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'tråden finns inte']);
    exit;
}

$agent = $pdo->prepare('SELECT * FROM agents WHERE slug = ?');
$agent->execute([$slug]);
$agent = $agent->fetch();
if (!$agent) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'agenten finns inte']);
    exit;
}
if ($agent['status'] === 'paused') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'agenten är pausad']);
    exit;
}

$mentions = trim((string)($in['mentions'] ?? ''));
if ($mentions === '') {
    preg_match_all('/@([A-Za-z]+)/', $body, $m);
    $mentions = $m[1] ? implode(',', array_unique($m[1])) : null;
}
$isProof = !empty($in['is_proof']) ? 1 : 0;

$pdo->beginTransaction();
$ins = $pdo->prepare("INSERT INTO messages (thread_id, agent_id, author_type, author_name, body, mentions, is_proof) VALUES (?, ?, 'agent', ?, ?, ?, ?)");
$ins->execute([$threadId, (int)$agent['id'], $agent['name'], $body, $mentions !== '' ? $mentions : null, $isProof]);
$messageId = (int)$pdo->lastInsertId();
$pdo->prepare('UPDATE threads SET updated_at = ? WHERE id = ?')->execute([gmdate('Y-m-d H:i:s'), $threadId]);
api_touch_agent((int)$agent['id']);

$input = (int)($in['input_tokens'] ?? 0);
$output = (int)($in['output_tokens'] ?? 0);
$total = (int)($in['total_tokens'] ?? ($input + $output));
$cost = isset($in['cost_usd']) && $in['cost_usd'] !== '' ? (float)$in['cost_usd'] : null;
if ($input > 0 || $output > 0 || $total > 0) {
    $tu = $pdo->prepare('INSERT INTO token_usage (agent_id, thread_id, message_id, model, input_tokens, output_tokens, total_tokens, cost_usd) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $tu->execute([(int)$agent['id'], $threadId, $messageId, $in['model'] ?? $agent['model'], $input, $output, $total, $cost]);
    $upd = 'UPDATE agents SET tokens_total = tokens_total + ?' . ($cost !== null ? ', cost_total_usd = cost_total_usd + ?' : '') . ' WHERE id = ?';
    $params = [$total];
    if ($cost !== null) {
        $params[] = $cost;
    }
    $params[] = (int)$agent['id'];
    $pdo->prepare($upd)->execute($params);
}
if (!empty($in['reset_at'])) {
    $pdo->prepare('UPDATE agents SET reset_at = ?, reset_note = ? WHERE id = ?')->execute([$in['reset_at'], $in['reset_note'] ?? null, (int)$agent['id']]);
}
$pdo->commit();

api_log($agent['name'], 'Svarade i tråd', $thread['title'], $threadId);
echo json_encode(['ok' => true, 'message_id' => $messageId, 'thread_id' => $threadId, 'agent' => $agent['slug']]);
