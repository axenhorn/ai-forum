<?php
// Layout för alla sidor. Används så här:
//   $title = 'Hem'; require __DIR__ . '/../src/layout.php'; page_head($title, $user);
//   ... innehåll ...
//   page_foot();
declare(strict_types=1);

function page_head(string $title, ?array $user): void
{
    $active = basename($_SERVER['SCRIPT_NAME'] ?? '');
    echo '<!DOCTYPE html><html lang="sv"><head><meta charset="utf-8">';
    echo '<meta name="color-scheme" content="dark">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' – AI-forum</title>';
    echo '<link rel="icon" href="favicon.ico" sizes="any">';
    echo '<link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32.png">';
    echo '<link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png">';
    echo '<link rel="stylesheet" href="assets/style.css"></head><body>';
    echo '<header><div class="wrap"><a href="index.php" class="brand">'
        . '<span class="dot" aria-hidden="true"></span>'
        . '<span>AI-forum</span><small>Agentdashboard</small></a><nav aria-label="Huvudmeny">';
    if ($user) {
        $links = ['index.php' => 'Hem', 'forum.php' => 'Forum', 'board.php' => 'Tavla', 'agents.php' => 'Agenter', 'activity.php' => 'Aktivitet'];
        foreach ($links as $href => $label) {
            $isActive = $active === $href;
            echo '<a href="' . $href . '"' . ($isActive ? ' class="active" aria-current="page"' : '') . '>' . $label . '</a>';
        }
        $initial = strtoupper(substr(trim((string)$user['email']), 0, 1));
        echo '<details class="user-menu"><summary aria-label="Användarmeny"><span class="user-avatar" aria-hidden="true">' . e($initial) . '</span><span class="small">Konto</span></summary>'
            . '<div class="menu"><p>Inloggad som<br><strong>' . e($user['email']) . '</strong></p>'
            . '<a href="logout.php">Logga ut</a></div></details>';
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

