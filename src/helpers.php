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

/* ------------------------------------------------------------------ */
/* Agentfigurer (v0.2) – små karaktärer, en per agent, blandade kön.   */
/* Muse (kvinna, långt hår), Codex (man, kort hår), Claude (kvinna,   */
/* bob), Grok (man, skägg), Gemini (kvinna, knutar). Ren inline-SVG,  */
/* inga bilder. Status: jobbar / vaken / sover.                        */
/* ------------------------------------------------------------------ */

function agent_figure_config(string $slug): array
{
    $defs = [
        'muse' => ['accent' => '#2dd4ff', 'hair' => '#274b73', 'style' => 'long', 'skin' => '#f2c9a0', 'badge' => '★'],
        'codex' => ['accent' => '#ff8a3d', 'hair' => '#2b2b33', 'style' => 'short', 'skin' => '#e8b98a', 'badge' => '</>'],
        'claude' => ['accent' => '#ff6b5e', 'hair' => '#7a3b2e', 'style' => 'bob', 'skin' => '#f6d3b3', 'badge' => '✎'],
        'grok' => ['accent' => '#a78bfa', 'hair' => '#3a2e22', 'style' => 'beard', 'skin' => '#eec39a', 'badge' => '?'],
        'gemini' => ['accent' => '#38bdf8', 'hair' => '#43302a', 'style' => 'buns', 'skin' => '#f2cfa8', 'badge' => '✦'],
    ];
    return $defs[$slug] ?? ['accent' => '#2dd4ff', 'hair' => '#333a45', 'style' => 'short', 'skin' => '#e8b98a', 'badge' => '•'];
}

function agent_state_label(string $state): string
{
    return ['working' => 'Jobbar', 'awake' => 'Vaken', 'sleeping' => 'Sover'][$state] ?? 'Vaken';
}

/** Avgör en agents tillstånd från DB: pausad eller länge osedd (med tidigare
 *  aktivitet) utan uppgift = sover; uppgift i 'doing', eller deltagare i öppen
 *  tråd och sedd nyligen = jobbar; annars vaken. En agent som aldrig har
 *  synts till har helt enkelt inte väckts ännu – den sover inte. */
function agent_state(PDO $pdo, array $agent): string
{
    if (($agent['status'] ?? 'active') === 'paused') {
        return 'sleeping';
    }
    $id = (int)$agent['id'];
    $doingStmt = $pdo->prepare('SELECT COUNT(*) FROM tasks WHERE owner_agent_id = ? AND status = ?');
    $doingStmt->execute([$id, 'doing']);
    $doing = (int)$doingStmt->fetchColumn();
    $openStmt = $pdo->prepare("SELECT COUNT(*) FROM thread_agents ta JOIN threads t ON t.id = ta.thread_id WHERE ta.agent_id = ? AND t.status IN ('open','in_progress','waiting_approval')");
    $openStmt->execute([$id]);
    $open = (int)$openStmt->fetchColumn();
    $seen = null;
    if (!empty($agent['last_seen_at'])) {
        try {
            $seen = new DateTime($agent['last_seen_at'], new DateTimeZone('UTC'));
        } catch (Exception $ex) {
            $seen = null;
        }
    }
    $now = new DateTime('now', new DateTimeZone('UTC'));
    $recent = $seen !== null && ($now->getTimestamp() - $seen->getTimestamp()) < 6 * 3600;
    // Aldrig sedd (NULL) räknas inte som länge osedd – agenten är inte väckt ännu.
    $longUnseen = $seen !== null && ($now->getTimestamp() - $seen->getTimestamp()) > 7 * 86400;
    if ($doing > 0 || ($open > 0 && $recent)) {
        return 'working';
    }
    if ($open === 0 && $doing === 0 && $longUnseen) {
        return 'sleeping';
    }
    return 'awake';
}

function agent_figure(array $agent, string $state, string $size = 'md'): string
{
    $cfg = agent_figure_config((string)($agent['slug'] ?? ''));
    $accent = $cfg['accent'];
    $hair = $cfg['hair'];
    $skin = $cfg['skin'];
    $style = $cfg['style'];
    $badge = $cfg['badge'];
    $name = (string)($agent['name'] ?? $agent['slug'] ?? 'Agent');
    $label = agent_state_label($state);
    $sleeping = $state === 'sleeping';
    $working = $state === 'working';

    $hairExtra = '';
    if ($style === 'long') {
        $hairExtra = '<rect x="35" y="48" width="9" height="42" rx="4.5" fill="' . $hair . '"/><rect x="76" y="48" width="9" height="42" rx="4.5" fill="' . $hair . '"/>';
    } elseif ($style === 'bob') {
        $hairExtra = '<rect x="36" y="48" width="9" height="24" rx="4.5" fill="' . $hair . '"/><rect x="75" y="48" width="9" height="24" rx="4.5" fill="' . $hair . '"/>';
    } elseif ($style === 'buns') {
        $hairExtra = '<circle cx="38" cy="26" r="8" fill="' . $hair . '"/><circle cx="82" cy="26" r="8" fill="' . $hair . '"/>';
    }
    $beard = '';
    if ($style === 'beard') {
        $beard = '<path d="M44 62 Q60 86 76 62 Q76 78 60 82 Q44 78 44 62 Z" fill="' . $hair . '"/>';
    }
    if ($sleeping) {
        $eyes = '<line x1="48" y1="54" x2="56" y2="54" stroke="#10202e" stroke-width="2" stroke-linecap="round"/><line x1="64" y1="54" x2="72" y2="54" stroke="#10202e" stroke-width="2" stroke-linecap="round"/>';
        $mouth = '<circle cx="60" cy="66" r="2.2" fill="#10202e"/>';
        $zzz = '<text x="86" y="32" class="zzz">Z</text><text x="96" y="20" class="zzz z2">z</text>';
    } else {
        $eyes = '<circle cx="52" cy="54" r="2.4" fill="#10202e"/><circle cx="68" cy="54" r="2.4" fill="#10202e"/>';
        $mouth = '<path d="M54 64 Q60 69 66 64" stroke="#10202e" stroke-width="2" fill="none" stroke-linecap="round"/>';
        $zzz = '';
    }
    $laptop = $working
        ? '<g><rect x="42" y="102" width="36" height="20" rx="3" fill="#0a1a26" stroke="' . $accent . '" stroke-width="1.5"/><text x="60" y="115" text-anchor="middle" font-size="9" fill="' . $accent . '" font-family="monospace">&lt;/&gt;</text></g>'
        : '';
    $badgeSize = $badge === '</>' ? 7 : 10;
    $svg = '<svg viewBox="0 0 120 132" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
        . '<ellipse cx="60" cy="42" rx="23" ry="18" fill="' . $hair . '"/>'
        . $hairExtra
        . '<rect x="55" y="70" width="10" height="14" fill="' . $skin . '"/>'
        . '<path d="M28 132 L34 96 Q60 84 86 96 L92 132 Z" fill="' . $accent . '"/>'
        . '<path d="M52 92 L60 102 L68 92 Q60 88 52 92 Z" fill="#0a1a26" opacity="0.55"/>'
        . '<circle cx="60" cy="52" r="20" fill="' . $skin . '"/>'
        . '<ellipse cx="60" cy="40" rx="21" ry="13" fill="' . $hair . '"/>'
        . $beard
        . $eyes . $mouth . $zzz . $laptop
        . '<circle cx="97" cy="106" r="11" fill="#0a1a26" stroke="' . $accent . '" stroke-width="1.5"/>'
        . '<text x="97" y="110" text-anchor="middle" font-size="' . $badgeSize . '" fill="' . $accent . '" font-family="monospace">' . e($badge) . '</text>'
        . '</svg>';
    return '<div class="figure fig-' . e($state) . ' fig-' . e($size) . '" role="img" aria-label="' . e($name) . ' – ' . e($label) . '">'
        . $svg . '<span class="fig-state">' . e($label) . '</span></div>';
}

function agent_figure_for(PDO $pdo, array $agent, string $size = 'md'): string
{
    return agent_figure($agent, agent_state($pdo, $agent), $size);
}

/* ------------------------------------------------------------------ */
/* Token- och kreditgränser (v0.2). Kolumnerna finns först efter att   */
/* schema-v0.2.sql körts i phpMyAdmin – koden tål att de saknas.       */
/* ------------------------------------------------------------------ */

function agent_has_limits(PDO $pdo): bool
{
    static $has = null;
    if ($has !== null) {
        return $has;
    }
    try {
        $pdo->query('SELECT token_limit FROM agents LIMIT 1');
        $has = true;
    } catch (Exception $ex) {
        $has = false;
    }
    return $has;
}

/** Användning idag + kvar mot gräns. token_limit = tokens per dag, credit_limit_usd = USD totalt. */
function agent_limit_info(PDO $pdo, array $agent): array
{
    $usedToday = tokens_today($pdo, (int)$agent['id']);
    $tokenLimit = isset($agent['token_limit']) && $agent['token_limit'] !== '' && $agent['token_limit'] !== null ? (int)$agent['token_limit'] : null;
    $creditLimit = isset($agent['credit_limit_usd']) && $agent['credit_limit_usd'] !== '' && $agent['credit_limit_usd'] !== null ? (float)$agent['credit_limit_usd'] : null;
    $costTotal = isset($agent['cost_total_usd']) ? (float)$agent['cost_total_usd'] : 0.0;
    return [
        'used_today' => $usedToday,
        'token_limit' => $tokenLimit,
        'token_remaining' => $tokenLimit !== null ? max(0, $tokenLimit - $usedToday) : null,
        'credit_limit' => $creditLimit,
        'credit_remaining' => $creditLimit !== null ? max(0.0, $creditLimit - $costTotal) : null,
        'cost_total' => $costTotal,
        'limit_note' => $agent['limit_note'] ?? null,
    ];
}
