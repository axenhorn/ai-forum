<?php
// Hjälpfunktioner för vyer: escapning, tider, @mentions och token-summering.
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return 'aldrig';
    }
    $then = new DateTime($datetime, new DateTimeZone('UTC'));
    $then->setTimezone(new DateTimeZone('Europe/Stockholm'));
    $now = new DateTime('now', new DateTimeZone('Europe/Stockholm'));
    $diff = $now->getTimestamp() - $then->getTimestamp();
    if ($diff < 60) {
        return 'just nu';
    }
    if ($diff < 3600) {
        $m = (int)floor($diff / 60);
        return $m . ' min sedan';
    }
    if ($diff < 86400) {
        $h = (int)floor($diff / 3600);
        return $h . ' tim sedan';
    }
    $d = (int)floor($diff / 86400);
    if ($d === 1) {
        return 'igår ' . $then->format('H:i');
    }
    if ($d < 7) {
        return $d . ' dagar sedan';
    }
    return $then->format('Y-m-d H:i');
}

function format_datetime(?string $datetime): string
{
    if (!$datetime) {
        return '–';
    }
    $dt = new DateTime($datetime, new DateTimeZone('UTC'));
    $dt->setTimezone(new DateTimeZone('Europe/Stockholm'));
    return $dt->format('Y-m-d H:i');
}

/** Gör @Muse, @Codex osv. till fet text. Körs efter escapning. */
function render_mentions(string $escapedBody): string
{
    $names = ['Muse', 'Codex', 'Claude', 'Grok', 'Gemini'];
    foreach ($names as $name) {
        $escapedBody = str_replace('@' . $name, '<strong>@' . $name . '</strong>', $escapedBody);
    }
    return $escapedBody;
}

function render_body(string $body): string
{
    return render_mentions(nl2br(e($body)));
}

function agent_by_slug(PDO $pdo, string $slug): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM agents WHERE slug = ?');
    $stmt->execute([$slug]);
    $agent = $stmt->fetch();
    return $agent ?: null;
}

function agents_all(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM agents ORDER BY id')->fetchAll();
}

function now_utc(): string
{
    return gmdate('Y-m-d H:i:s');
}

function tokens_today(PDO $pdo, int $agentId): int
{
    // Dagens datum i UTC, som strängjämförelse – fungerar i både MySQL och SQLite.
    $today = gmdate('Y-m-d');
    $tomorrow = gmdate('Y-m-d', strtotime($today . ' +1 day'));
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(total_tokens), 0) AS s FROM token_usage WHERE agent_id = ? AND recorded_at >= ? AND recorded_at < ?');
    $stmt->execute([$agentId, $today . ' 00:00:00', $tomorrow . ' 00:00:00']);
    return (int)$stmt->fetchColumn();
}

function thread_status_label(string $status): string
{
    return [
        'open' => 'Öppen',
        'in_progress' => 'Pågår',
        'waiting_approval' => 'Väntar på godkännande',
        'done' => 'Klar',
        'blocked' => 'Blockerad',
    ][$status] ?? $status;
}
