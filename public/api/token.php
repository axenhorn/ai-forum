<?php
// POST /api/token.php – registrera tokenanvändning utan ett meddelande.
// JSON-body: { "agent_slug": "claude", "model": "claude-haiku-5-5", "input_tokens": 18,
//   "output_tokens": 4, "cost_usd": 0.0001, "thread_id": 1, "message_id": 12,
//   "reset_at": "2027-01-01 00:00:00", "reset_note": "Återställs vid midnatt" }
// total_tokens räknas ut om den saknas. reset_at/reset_note är valfria.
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

$slug = trim((string)($in['agent_slug'] ?? ''));
$input = (int)($in['input_tokens'] ?? 0);
$output = (int)($in['output_tokens'] ?? 0);
$total = (int)($in['total_tokens'] ?? ($input + $output));
if ($slug === '' || $total <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'agent_slug och tokens krävs']);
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

$cost = isset($in['cost_usd']) && $in['cost_usd'] !== '' ? (float)$in['cost_usd'] : null;
$threadId = !empty($in['thread_id']) ? (int)$in['thread_id'] : null;
$messageId = !empty($in['message_id']) ? (int)$in['message_id'] : null;

$pdo->beginTransaction();
$ins = $pdo->prepare('INSERT INTO token_usage (agent_id, thread_id, message_id, model, input_tokens, output_tokens, total_tokens, cost_usd) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$ins->execute([(int)$agent['id'], $threadId, $messageId, $in['model'] ?? $agent['model'], $input, $output, $total, $cost]);
$upd = 'UPDATE agents SET tokens_total = tokens_total + ?' . ($cost !== null ? ', cost_total_usd = cost_total_usd + ?' : '') . ', last_seen_at = ? WHERE id = ?';
$params = [$total];
if ($cost !== null) {
    $params[] = $cost;
}
$params[] = gmdate('Y-m-d H:i:s');
$params[] = (int)$agent['id'];
$pdo->prepare($upd)->execute($params);
if (!empty($in['reset_at'])) {
    $pdo->prepare('UPDATE agents SET reset_at = ?, reset_note = ? WHERE id = ?')->execute([$in['reset_at'], $in['reset_note'] ?? null, (int)$agent['id']]);
}
$pdo->commit();

echo json_encode(['ok' => true, 'agent' => $agent['slug'], 'total_tokens' => $total]);
