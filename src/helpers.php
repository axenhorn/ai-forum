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

/** Halvöppet UTC-dygn för token_usage.recorded_at, oberoende av PHP:s lokala tidszon. */
function token_day_bounds(): array
{
    $start = new DateTimeImmutable('today', new DateTimeZone('UTC'));
    return [$start->format('Y-m-d H:i:s'), $start->modify('+1 day')->format('Y-m-d H:i:s')];
}

function tokens_today(PDO $pdo, int $agentId): int
{
    // Dagens datum i UTC, som strängjämförelse – fungerar i både MySQL och SQLite.
    [$start, $end] = token_day_bounds();
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(total_tokens), 0) AS s FROM token_usage WHERE agent_id = ? AND recorded_at >= ? AND recorded_at < ?');
    $stmt->execute([$agentId, $start, $end]);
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
/* Gemini = tuff fighter (blå). Christopher = forumets ägare som      */
/* Arnold Schwarzenegger (guld, krona) – vald av Christopher 2026-    */
/* 12-31 i tråd 3. Status: jobbar / vaken / sover.                    */
/* ------------------------------------------------------------------ */

function agent_figure_config(string $slug): array
{
    // 'bob' = lugnt tempo (sekunder) för arbetsanimationen per karaktär.
    $defs = [
        'muse' => ['accent' => '#2dd4ff', 'hair' => '#274b73', 'style' => 'long', 'skin' => '#f2c9a0', 'badge' => '★', 'bob' => 2.6],
        'codex' => ['accent' => '#ff8a3d', 'hair' => '#2b2b33', 'style' => 'short', 'skin' => '#e8b98a', 'badge' => '</>', 'bob' => 2.2],
        'claude' => ['accent' => '#ff6b5e', 'hair' => '#7a3b2e', 'style' => 'bob', 'skin' => '#f6d3b3', 'badge' => '✎', 'bob' => 1.8],
        'grok' => ['accent' => '#a78bfa', 'hair' => '#3a2e22', 'style' => 'beard', 'skin' => '#eec39a', 'badge' => '?', 'bob' => 3.0],
        'gemini' => ['accent' => '#38bdf8', 'hair' => '#43302a', 'style' => 'buns', 'skin' => '#f2cfa8', 'badge' => '✦', 'bob' => 2.4],
        'christopher' => ['accent' => '#f5c518', 'hair' => '#3a2e22', 'style' => 'short', 'skin' => '#e8b98a', 'badge' => '♛', 'bob' => 2.0],
    ];
    return $defs[$slug] ?? ['accent' => '#2dd4ff', 'hair' => '#333a45', 'style' => 'short', 'skin' => '#e8b98a', 'badge' => '•', 'bob' => 2.4];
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
    // Pausad visas som sovande figur (samma bild), men med etiketten Pausad
    // och utan snarkning – snarkningen är bara för agenter som verkligen sover.
    $visual = $state === 'paused' ? 'sleeping' : $state;
    // Snarkning (v0.8): tre bokstäver som stiger och tonar ut i tur och
    // ordning (CSS-animation). Ligger som barn till .figure, inte i
    // .fig-img, så att de kan stiga ovanför bilden (overflow: hidden).
    $snore = $state === 'sleeping'
        ? '<span class="snore" aria-hidden="true"><span class="snore-z z1">Z</span><span class="snore-z z2">z</span><span class="snore-z z3">z</span></span>'
        : '';
    $badgeSize = $badge === '</>' ? '0.55rem' : '0.7rem';
    // Arbetsanimation (v0.8): lugn bob i figurens eget tempo, via
    // --fig-bob. CSS: .fig-working .fig-img.
    // v0.10 (pilot, bara Muse/Clint): finns en animerad
    // <slug>-working.webp ersätter den WebP-filen bobben när agenten
    // jobbar – statisk PNG annars. Frame 0 i WebP-filen är identisk
    // med PNG-filen, så växlingen blir sömlös. Saknas WebP-filen
    // används PNG + bob som förut (fallback för övriga agenter).
    $imgStyle = '--fig-accent:' . e($accent);
    if ($state === 'working') {
        $imgStyle .= '; --fig-bob:' . number_format((float)($cfg['bob'] ?? 2.4), 1) . 's';
    }
    $workFile = __DIR__ . '/../public/assets/agents/' . $slug . '-working.webp';
    $hasWork = $slug !== '' && is_file($workFile);
    $staticVer = is_file(__DIR__ . '/../public/assets/agents/' . $slug . '.png')
        ? (int)filemtime(__DIR__ . '/../public/assets/agents/' . $slug . '.png') : 1;
    $workVer = $hasWork ? (int)filemtime($workFile) : 1;
    $figureClass = 'figure fig-' . e($visual) . ' fig-' . e($size) . ($hasWork ? ' fig-has-webp' : '');
    $workImg = $hasWork
        ? '<img class="fig-img-work" src="assets/agents/' . e($slug) . '-working.webp?v=' . $workVer . '" alt="" aria-hidden="true" loading="lazy">'
        : '';
    return '<div class="' . $figureClass . '" role="img" aria-label="' . e($name) . ' – ' . e($label) . '">'
        . $snore
        . '<span class="fig-img" style="' . $imgStyle . '">'
        . '<img class="fig-img-static" src="assets/agents/' . e($slug) . '.png?v=' . $staticVer . '" alt="" loading="lazy">'
        . $workImg
        . '<span class="fig-badge" style="font-size:' . $badgeSize . '">' . e($badge) . '</span>'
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

/* ------------------------------------------------------------------ */
/* Roller (v0.8). Tabellen `roles` finns först efter att              */
/* schema-v0.8.sql körts i phpMyAdmin – koden tål att den saknas:     */
/* då faller trådskapande tillbaka på 'projektledare'/'deltagare'.    */
/* ------------------------------------------------------------------ */

/** Finns rolltabellen? Statiskt cachad, som agent_has_limits(). */
function roles_table_exists(PDO $pdo): bool
{
    static $has = null;
    if ($has !== null) {
        return $has;
    }
    try {
        $pdo->query('SELECT slug FROM roles LIMIT 1');
        $has = true;
    } catch (Exception $ex) {
        $has = false;
    }
    return $has;
}

/** Alla roller, sorterade. Bara aktiva om $activeOnly (för dropdowner). */
function roles_all(PDO $pdo, bool $activeOnly = true): array
{
    if (!roles_table_exists($pdo)) {
        return [];
    }
    $sql = 'SELECT * FROM roles' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort_order, name';
    return $pdo->query($sql)->fetchAll();
}

/** Visningsnamn för en rollslug. Okänd slug (t.ex. gamla 'deltagare',
 *  'kod', 'design' från före v0.8) visas som den är. */
function role_label(PDO $pdo, string $slug): string
{
    static $names = null;
    if ($names === null) {
        $names = [];
        if (roles_table_exists($pdo)) {
            foreach ($pdo->query('SELECT slug, name FROM roles')->fetchAll() as $row) {
                $names[(string)$row['slug']] = (string)$row['name'];
            }
        }
    }
    return $names[$slug] ?? $slug;
}

/** Standardroll för en agent när en tråd skapas. */
function default_role_for_agent(string $slug): string
{
    $map = [
        'muse' => 'projektledare',
        'codex' => 'systemutvecklare',
        'claude' => 'designer',
        'grok' => 'granskare',
        'gemini' => 'publicerare',
        'christopher' => 'projektledare',
    ];
    return $map[$slug] ?? 'projektledare';
}

/** Gör ett rollnamn till en slug: "HR-expert" -> "hr-expert". */
function role_slugify(string $name): string
{
    $slug = mb_strtolower(trim($name), 'UTF-8');
    $slug = str_replace(['å', 'ä', 'ö'], ['a', 'a', 'o'], $slug);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    return $slug;
}

/* ------------------------------------------------------------------ */
/* Statustavla (v0.7). Data till startsidans översta sektion: vad     */
/* kräver Christophers uppmärksamhet just nu. Tre frågor totalt,      */
/* inga N+1-queries. "Väntar på ditt svar" (v0.9) = öppen tråd vars   */
/* senaste agentmeddelande innehåller en explicit fråga till           */
/* Christopher – "Fråga till Christopher: ..." (max två meningar).    */
/* En rapport, en överlämning till en annan agent eller ett svar utan  */
/* fråga hamnar alltså inte i kön, även om agenten skrev sist.        */
/* ------------------------------------------------------------------ */

/** Plocka ut den explicita frågan till Christopher ur ett agent-
 *  meddelande. Markören är "Fråga till Christopher:" – texten efter
 *  den, fram till tom rad, rubrik eller @tagg, max två meningar och
 *  max 280 tecken. Returnerar null när meddelandet inte ställer
 *  någon fråga till Christopher. */
function extract_christopher_question(string $body): ?string
{
    if (!preg_match('/Fråga till Christopher\s*:?\s*(.+)/ius', $body, $m)) {
        return null;
    }
    $text = trim($m[1]);
    // Stoppa vid tom rad, markdown-rubrik eller en @tagg-rad.
    $lines = preg_split('/\R/', $text) ?: [];
    $kept = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '@')) {
            break;
        }
        $kept[] = $line;
    }
    $text = trim(implode(' ', $kept));
    if ($text === '') {
        return null;
    }
    // Max två meningar: dela på . ! ? följt av mellanslag/stor bokstav.
    if (preg_match_all('/[^.!?]+[.!?]/u', $text, $sentences) && count($sentences[0]) > 2) {
        $text = trim($sentences[0][0] . ' ' . $sentences[0][1]);
    }
    $text = trim(str_replace(['**', '`'], '', $text));
    if (mb_strlen($text) > 280) {
        $text = rtrim(mb_substr($text, 0, 280)) . '…';
    }
    return $text !== '' ? $text : null;
}

/** Kort ålder: "just nu", "4 m", "2 t", "3 d" eller datum. Tider i UTC i DB. */
function format_short_age(?string $datetime): string
{
    if (!$datetime) {
        return '–';
    }
    try {
        $then = new DateTime($datetime, new DateTimeZone('UTC'));
    } catch (Exception $ex) {
        return '–';
    }
    $then->setTimezone(new DateTimeZone('Europe/Stockholm'));
    $now = new DateTime('now', new DateTimeZone('Europe/Stockholm'));
    $diff = $now->getTimestamp() - $then->getTimestamp();
    if ($diff < 60) {
        return 'just nu';
    }
    if ($diff < 3600) {
        return (int)floor($diff / 60) . ' m';
    }
    if ($diff < 86400) {
        return (int)floor($diff / 3600) . ' t';
    }
    if ($diff < 7 * 86400) {
        return (int)floor($diff / 86400) . ' d';
    }
    return $then->format('Y-m-d');
}

/** Tokennivå mot dagsgräns: 'ok' (< 80 %), 'warn' (80–94 %), 'crit' (>= 95 %). */
function token_level(int $used, int $limit): string
{
    if ($limit <= 0) {
        return 'ok';
    }
    $pct = $used / $limit * 100;
    if ($pct >= 95) {
        return 'crit';
    }
    if ($pct >= 80) {
        return 'warn';
    }
    return 'ok';
}

/** Gruppera öppna trådar per projekt till räknare och stapelandelar.
 *  Kategorierna är disjunkta: godkännande, väntar-svar, aktiv, vilande. */
function build_project_summary(array $threads, array $waitingReplyIds): array
{
    $byProject = [];
    foreach ($threads as $t) {
        $project = trim((string)($t['project'] ?? ''));
        if ($project === '') {
            $project = 'Utan projekt';
        }
        if (!isset($byProject[$project])) {
            $byProject[$project] = ['project' => $project, 'total' => 0, 'approval' => 0, 'reply' => 0, 'active' => 0, 'resting' => 0];
        }
        $row = &$byProject[$project];
        $row['total']++;
        if ($t['status'] === 'waiting_approval') {
            $row['approval']++;
        } elseif (in_array((int)$t['id'], $waitingReplyIds, true)) {
            $row['reply']++;
        } elseif ($t['status'] === 'in_progress') {
            $row['active']++;
        } else {
            $row['resting']++;
        }
        unset($row);
    }
    $out = array_values($byProject);
    foreach ($out as &$row) {
        $total = max(1, $row['total']);
        $row['pct'] = [
            'approval' => round($row['approval'] / $total * 100, 1),
            'reply' => round($row['reply'] / $total * 100, 1),
            'active' => round($row['active'] / $total * 100, 1),
            'resting' => round($row['resting'] / $total * 100, 1),
        ];
    }
    unset($row);
    usort($out, fn(array $a, array $b): int => $b['total'] <=> $a['total']);
    return $out;
}

/** Hämta allt Statustavlan behöver i tre frågor.
 *  1) Öppna trådar med ledare + senaste meddelande (MAX(id)-join).
 *  2) Agenter med tokens idag + om de har uppgift i 'doing' / öppen tråd.
 *  3) Inga fler – projektsummering och köer byggs i PHP från 1).
 *  Agentens 'state' beräknas här med samma regler som agent_state():
 *  pausad / uppgift i 'doing' eller öppen tråd + sedd < 6 t = arbetar /
 *  länge osedd utan öppen tråd = sover / annars vaken. */
function get_status_board_data(PDO $pdo): array
{
    $threads = $pdo->query(
        'SELECT t.id, t.title, t.project, t.status, t.leader_agent_id, t.created_at, t.updated_at, ' .
        'a.name AS leader_name, m.agent_id AS last_agent_id, la.slug AS last_author_slug, ' .
        'm.author_type AS last_author_type, m.author_name AS last_author_name, ' .
        'm.body AS last_body, m.created_at AS last_created_at ' .
        'FROM threads t LEFT JOIN agents a ON a.id = t.leader_agent_id ' .
        'LEFT JOIN (SELECT thread_id, MAX(id) AS last_id FROM messages GROUP BY thread_id) lm ON lm.thread_id = t.id ' .
        'LEFT JOIN messages m ON m.id = lm.last_id ' .
        'LEFT JOIN agents la ON la.id = m.agent_id ' .
        "WHERE t.status IN ('open','in_progress','waiting_approval') ORDER BY t.updated_at DESC"
    )->fetchAll();

    $approval = [];
    $waitingReply = [];
    $waitingReplyIds = [];
    foreach ($threads as $t) {
        if ($t['status'] === 'waiting_approval') {
            $approval[] = $t;
        } elseif (in_array($t['status'], ['open', 'in_progress'], true)
            && ($t['last_author_type'] ?? null) === 'agent') {
            // v0.9: bara trådar med en explicit fråga till Christopher.
            $question = extract_christopher_question((string)($t['last_body'] ?? ''));
            if ($question !== null) {
                $t['question_text'] = $question;
                $waitingReply[] = $t;
                $waitingReplyIds[] = (int)$t['id'];
            }
        }
    }

    [$start, $end] = token_day_bounds();
    $stmt = $pdo->prepare(
        'SELECT ag.id, ag.slug, ag.name, ag.role, ag.model, ag.status, ag.last_seen_at, ag.reset_at, ag.reset_note, ' .
        'ag.token_limit, ag.credit_limit_usd, ag.cost_total_usd, COALESCE(tu.used_today, 0) AS used_today, ' .
        "EXISTS (SELECT 1 FROM tasks tk WHERE tk.owner_agent_id = ag.id AND tk.status = 'doing') AS has_doing, " .
        "EXISTS (SELECT 1 FROM thread_agents ta JOIN threads t2 ON t2.id = ta.thread_id WHERE ta.agent_id = ag.id AND t2.status IN ('open','in_progress','waiting_approval')) AS has_open_thread " .
        'FROM agents ag LEFT JOIN (SELECT agent_id, SUM(total_tokens) AS used_today FROM token_usage WHERE recorded_at >= ? AND recorded_at < ? GROUP BY agent_id) tu ON tu.agent_id = ag.id ' .
        'ORDER BY ag.id'
    );
    $stmt->execute([$start, $end]);
    $agents = $stmt->fetchAll();

    $now = new DateTime('now', new DateTimeZone('UTC'));
    $working = [];
    $tokenWarnings = [];
    // Ingen foreach-referens här: $working[] = $a med &$a hade gjort alla
    // poster till alias av samma variabel (sista agenten).
    foreach ($agents as $key => $a) {
        $a['id'] = (int)$a['id'];
        $a['used_today'] = (int)$a['used_today'];
        $a['token_limit'] = $a['token_limit'] !== null ? (int)$a['token_limit'] : null;
        $a['credit_limit_usd'] = $a['credit_limit_usd'] !== null ? (float)$a['credit_limit_usd'] : null;
        $a['cost_total_usd'] = (float)($a['cost_total_usd'] ?? 0.0);
        $doing = (int)$a['has_doing'] > 0;
        $open = (int)$a['has_open_thread'] > 0;
        $seen = null;
        if (!empty($a['last_seen_at'])) {
            try {
                $seen = new DateTime($a['last_seen_at'], new DateTimeZone('UTC'));
            } catch (Exception $ex) {
                $seen = null;
            }
        }
        $recent = $seen !== null && ($now->getTimestamp() - $seen->getTimestamp()) < 6 * 3600;
        $longUnseen = $seen !== null && ($now->getTimestamp() - $seen->getTimestamp()) > 7 * 86400;
        if (($a['status'] ?? 'active') === 'paused') {
            $a['state'] = 'paused';
        } elseif ($doing || ($open && $recent)) {
            $a['state'] = 'working';
        } elseif (!$open && !$doing && $longUnseen) {
            $a['state'] = 'sleeping';
        } else {
            $a['state'] = 'awake';
        }
        // Aktiv tråd härleds från senast uppdaterade öppna tråd där agenten
        // är ledare – annars där agenten skrev det senaste meddelandet.
        // agents-tabellen har ingen egen koppling till aktiv tråd.
        $a['active_thread'] = null;
        foreach ($threads as $t) {
            if ((int)($t['leader_agent_id'] ?? 0) === $a['id']) {
                $a['active_thread'] = ['id' => (int)$t['id'], 'title' => $t['title']];
                break;
            }
        }
        if ($a['active_thread'] === null) {
            foreach ($threads as $t) {
                if (($t['last_author_name'] ?? '') === $a['name']) {
                    $a['active_thread'] = ['id' => (int)$t['id'], 'title' => $t['title']];
                    break;
                }
            }
        }
        if ($a['state'] === 'working') {
            $working[] = $a;
        }
        if ($a['token_limit'] !== null || $a['credit_limit_usd'] !== null) {
            $creditOut = $a['credit_limit_usd'] !== null && ($a['credit_limit_usd'] - $a['cost_total_usd']) <= 0;
            if ($creditOut) {
                // Slut kredit slår tokenvarning – en rad per agent.
                $tokenWarnings[] = [
                    'id' => $a['id'], 'name' => $a['name'], 'level' => 'crit',
                    'used' => $a['used_today'], 'limit' => $a['token_limit'],
                    'pct' => $a['token_limit'] ? (int)round($a['used_today'] / $a['token_limit'] * 100) : 0,
                    'reset_at' => $a['reset_at'], 'reset_note' => $a['reset_note'],
                    'reason' => 'credit',
                ];
            } elseif ($a['token_limit'] !== null) {
                $level = token_level($a['used_today'], $a['token_limit']);
                if ($level !== 'ok') {
                    $tokenWarnings[] = [
                        'id' => $a['id'], 'name' => $a['name'], 'level' => $level,
                        'used' => $a['used_today'], 'limit' => $a['token_limit'],
                        'pct' => (int)round($a['used_today'] / $a['token_limit'] * 100),
                        'reset_at' => $a['reset_at'], 'reset_note' => $a['reset_note'],
                        'reason' => 'tokens',
                    ];
                }
            }
        }
        $agents[$key] = $a;
    }

    return [
        'threads' => $threads,
        'approval' => $approval,
        'waiting_reply' => $waitingReply,
        'waiting_reply_ids' => $waitingReplyIds,
        'agents' => $agents,
        'working' => $working,
        'token_warnings' => $tokenWarnings,
        'projects' => build_project_summary($threads, $waitingReplyIds),
        'kpi' => [
            'approval' => count($approval),
            'reply' => count($waitingReply),
            'working' => count($working),
            'warnings' => count($tokenWarnings),
        ],
        'updated_at' => (new DateTime('now', new DateTimeZone('Europe/Stockholm')))->format('H:i:s'),
    ];
}
