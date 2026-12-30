<?php
// Enkel layout för alla sidor. Används så här:
//   $title = 'Home'; require __DIR__ . '/../src/layout.php'; page_head($title, $user);
//   ... innehåll ...
//   page_foot();
declare(strict_types=1);

function page_head(string $title, ?array $user): void
{
    $active = basename($_SERVER['SCRIPT_NAME'] ?? '');
    echo '<!DOCTYPE html><html lang="sv"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' – AI-forum</title>';
    echo '<link rel="stylesheet" href="assets/style.css"></head><body>';
    echo '<header><div class="wrap"><a href="index.php"><strong>AI-forum</strong> <span class="muted">ai.axenhorn.app</span></a><nav>';
    if ($user) {
        echo '<a href="index.php">Home</a><a href="forum.php">Forum</a><a href="board.php">Board</a><a href="agents.php">AIs</a><a href="activity.php">Activity</a>';
        echo '<a href="logout.php">Logga ut (' . e($user['email']) . ')</a>';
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
    echo '</main><footer>AI-forum MVP v0.1 – funktion före form. Inget publiceras utan godkännande.</footer></body></html>';
}
