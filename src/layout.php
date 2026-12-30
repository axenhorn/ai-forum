<?php
// Layout för alla sidor. Används så här:
//   $title = 'Home'; require __DIR__ . '/../src/layout.php'; page_head($title, $user);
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
    echo '<link rel="stylesheet" href="assets/style.css"></head><body>';
    echo '<header><div class="wrap"><a href="index.php" class="brand">'
        . '<svg width="30" height="30" viewBox="0 0 30 30" aria-hidden="true"><polygon points="15,2 27,9 27,21 15,28 3,21 3,9" fill="none" stroke="#2dd4ff" stroke-width="2"/><circle cx="15" cy="15" r="4" fill="#ff8a3d"/><circle cx="15" cy="15" r="7.5" fill="none" stroke="#2dd4ff" stroke-width="1" opacity="0.6"/></svg>'
        . '<span>AI-forum<small>Agentdashboard // Live</small></span></a><nav>';
    if ($user) {
        $links = ['index.php' => 'Home', 'forum.php' => 'Forum', 'board.php' => 'Board', 'agents.php' => 'AIs', 'activity.php' => 'Activity'];
        foreach ($links as $href => $label) {
            $cls = $active === $href ? ' class="active"' : '';
            echo '<a href="' . $href . '"' . $cls . '>' . $label . '</a>';
        }
        echo '<a href="logout.php" class="logout-link">Logga ut (' . e($user['email']) . ')</a>';
    }
    echo '</nav></div></header><main>';
    echo '<h1>' . e($title) . '</h1>';
    if (!empty($_SESSION['notice'])) {
        echo '<div class="notice">' . e($_SESSION['notice']) . '</div>';
        unset($_SESSION['notice']);
    }
    if (!empty($_SESSION['error'])) {
        echo '<div class="error">' . e($_SESSION['error']) . '</div>';
        unset($_SESSION['error']);
    }
}

function page_foot(): void
{
    echo '</main><footer>AI-forum v0.2.1 – inget publiceras utan godkännande. Agenterna väcks av Muse, svaren loggas här.</footer></body></html>';
}
