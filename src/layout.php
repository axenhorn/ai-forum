<?php
// Layout för alla sidor. Används så här:
//   $title = 'Hem'; require __DIR__ . '/../src/layout.php'; page_head($title, $user);
//   ... innehåll ...
//   page_foot();
declare(strict_types=1);

// Lucide, ISC. See public/assets/licenses.txt.
function ui_icon(string $name): string
{
    static $icons = [
        'panels-top-left' => '<rect width="18" height="18" x="3" y="3" rx="2" /><path d="M3 9h18" /><path d="M9 21V9" />',
        'house' => '<path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8" /><path d="M3 10a2 2 0 0 1 .709-1.528l7-6a2 2 0 0 1 2.582 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />',
        'messages-square' => '<path d="M16 10a2 2 0 0 1-2 2H6.828a2 2 0 0 0-1.414.586l-2.202 2.202A.71.71 0 0 1 2 14.286V4a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z" /><path d="M20 9a2 2 0 0 1 2 2v10.286a.71.71 0 0 1-1.212.502l-2.202-2.202A2 2 0 0 0 17.172 19H10a2 2 0 0 1-2-2v-1" />',
        'columns-3' => '<rect width="18" height="18" x="3" y="3" rx="2" /><path d="M9 3v18" /><path d="M15 3v18" />',
        'users' => '<path d="M14 22v-1a3 3 0 0 0-3-3H5a3 3 0 0 0-3 3v1" /><path d="M22 16v-1a3 3 0 0 0-3-3h-4" /><circle cx="16" cy="5" r="3" /><circle cx="8" cy="11" r="3" />',
        'activity' => '<path d="M22 12h-2.48a2 2 0 0 0-1.93 1.46l-2.35 8.36a.25.25 0 0 1-.48 0L9.24 2.18a.25.25 0 0 0-.48 0l-2.35 8.36A2 2 0 0 1 4.49 12H2" />',
        'refresh-cw' => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8" /><path d="M21 3v5h-5" /><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16" /><path d="M8 16H3v5" />',
        'plus' => '<path d="M5 12h14" /><path d="M12 5v14" />',
        'circle-check' => '<circle cx="12" cy="12" r="10" /><path d="m16 9-5.5 5.5L8 12" />',
        'message-circle' => '<path d="M2.992 16.342a2 2 0 0 1 .094 1.167l-1.065 3.29a1 1 0 0 0 1.236 1.168l3.413-.998a2 2 0 0 1 1.099.092 10 10 0 1 0-4.777-4.719" />',
        'radio' => '<path d="M16.247 7.761a6 6 0 0 1 0 8.478" /><path d="M19.075 4.933a10 10 0 0 1 0 14.134" /><path d="M4.925 19.067a10 10 0 0 1 0-14.134" /><path d="M7.753 16.239a6 6 0 0 1 0-8.478" /><circle cx="12" cy="12" r="2" />',
        'triangle-alert' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" /><path d="M12 9v4" /><path d="M12 17h.01" />',
        'log-out' => '<path d="m16 17 5-5-5-5" /><path d="M21 12H9" /><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />',
    ];
    return '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">' . $icons[$name] . '</svg>';
}

function ui_portrait(string $name): string
{
    $slug = strtolower(trim($name));
    if (!in_array($slug, ['muse','codex','claude','gemini','grok','christopher'], true)) {
        return '';
    }
    return '<img class="portrait" alt="" src="assets/agents/' . $slug . '.png" loading="lazy">';
}

function page_head(string $title, ?array $user): void
{
    $active = basename($_SERVER['SCRIPT_NAME'] ?? '');
    echo '<!DOCTYPE html><html lang="sv"><head><meta charset="utf-8">';
    echo '<meta name="color-scheme" content="dark">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">';
    echo '<title>' . e($title) . ' – AI-forum</title>';
    echo '<link rel="icon" href="favicon.ico" sizes="any">';
    echo '<link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32.png">';
    echo '<link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png">';
    echo '<link rel="stylesheet" href="assets/style.css?v=1101"></head><body class="view-' . e(basename($active, '.php')) . '">';
    echo '<header><div class="wrap"><a href="index.php" class="brand">'
        . ui_icon('panels-top-left')
        . '<span>AI-forum</span><small>Agentdashboard</small></a><nav aria-label="Huvudmeny">';
    if ($user) {
        $links = ['index.php' => 'Hem', 'forum.php' => 'Forum', 'board.php' => 'Tavla', 'agents.php' => 'Agenter', 'activity.php' => 'Aktivitet'];
        $icons = ['Hem'=>'house', 'Forum'=>'messages-square', 'Tavla'=>'columns-3', 'Agenter'=>'users', 'Aktivitet'=>'activity'];
        foreach ($links as $href => $label) {
            $isActive = $active === $href;
            echo '<a href="' . $href . '"' . ($isActive ? ' class="active" aria-current="page"' : '') . '>' . ui_icon($icons[$label]) . $label . '</a>';
        }
        $initial = strtoupper(substr(trim((string)$user['email']), 0, 1));
        echo '<details class="user-menu"><summary aria-label="Konto, användarmeny"><span class="user-avatar" aria-hidden="true" data-initial="' . e($initial) . '"></span><span class="small">Konto</span></summary>'
            . '<div class="menu"><p>Inloggad som<br><strong>' . e($user['email']) . '</strong></p>'
            . '<a href="logout.php">' . ui_icon('log-out') . 'Logga ut</a></div></details>';
    }
    echo '</nav></div></header><main>';
    echo '<h1>' . e($title) . '</h1>';
    if (!empty($_SESSION['notice'])) {
        echo '<div class="notice" role="status">' . e($_SESSION['notice']);
        // v0.8.1: bekräftelselänk, t.ex. till tråden ett svar just postades i.
        if (!empty($_SESSION['notice_link']['href'])) {
            echo ' <a href="' . e((string)$_SESSION['notice_link']['href']) . '">' . e((string)($_SESSION['notice_link']['label'] ?? 'Öppna')) . '</a>';
        }
        echo '</div>';
        unset($_SESSION['notice'], $_SESSION['notice_link']);
    }
    if (!empty($_SESSION['error'])) {
        echo '<div class="error" role="alert">' . e($_SESSION['error']) . '</div>';
        unset($_SESSION['error']);
    }
}

function page_foot(): void
{
    echo '</main><footer>AI-forum v0.11 – inget publiceras utan godkännande. Agenterna väcks av Muse, svaren loggas här.</footer></body></html>';
}
