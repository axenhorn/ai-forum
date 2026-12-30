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
/* Agentfigurer (v0.3) – illustrerade karaktärsporträtt, en per agent, */
/* i public/assets/agents/<slug>.png. Styliserade arketyper, inte     */
/* foton av verkliga personer: Muse = lugn western-gunslinger (cyan), */
/* Codex = skäggig actionhjälte (orange), Claude = martial-arts-      */
/* mästare (röd), Grok = aikidomästare med långt hår (violett),       */
/* Gemini = tuff fighter (blå). Status: jobbar / vaken / sover.       */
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
    return ['working' => 'Arbetar', 'awake' => 'Vaken', 'sleeping' => 'Sover', 'paused' => 'Pausad'][$state] ?? 'Vaken';
}

/** En enda status per agent: Pausad = kan inte väckas alls. Arbetar = har
 *  en uppgift igång just nu. Vaken = redo, men jobbar inte just nu.
 *  Sover = inte aktiv på länge. */
function agent_status_label(string $state): string
{
    return agent_state_label($state);
}

/** Rätt svensk form för antal öppna trådar: "1 öppen tråd", "2 öppna trådar". */
function threads_count_label(int $count): string
{
    return $count === 1 ? '1 öppen tråd' : $count . ' öppna trådar';
}

/** Avgör en agents tillstånd från DB: pausad eller länge osedd (med tidigare
 *  aktivitet) utan uppgift = sover; uppgift i 'doing', eller deltagare i öppen
 *  tråd och sedd nyligen = jobbar; annars vaken. En agent som aldrig har
 *  synts till har helt enkelt inte väckts ännu – den sover inte. */
function agent_state(PDO $pdo, array $agent): string
{
    if (($agent['status'] ?? 'active') === 'paused') {
        return 'paused';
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
    $badge = $cfg['badge'];
    $slug = (string)($agent['slug'] ?? '');
    $name = (string)($agent['name'] ?? $slug ?: 'Agent');
    $label = agent_state_label($state);
    // Pausad visas som sovande figur (samma bild), men med etiketten Pausad.
    $visual = $state === 'paused' ? 'sleeping' : $state;
    $sleeping = $visual === 'sleeping';
    $zzz = $sleeping ? '<span class="zzz" aria-hidden="true">Zzz</span>' : '';
    $badgeSize = $badge === '</>' ? '0.55rem' : '0.7rem';
    return '<div class="figure fig-' . e($visual) . ' fig-' . e($size) . '" role="img" aria-label="' . e($name) . ' – ' . e($label) . '">'
        . '<span class="fig-img" style="--fig-accent:' . e($accent) . '">'
        . '<img src="assets/agents/' . e($slug) . '.png" alt="" loading="lazy">'
        . '<span class="fig-badge" style="font-size:' . $badgeSize . '">' . e($badge) . '</span>'
        . $zzz
        . '</span>'
        . '<span class="fig-state">' . e($label) . '</span></div>';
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
