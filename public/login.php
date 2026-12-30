<?php
// Inloggning – enda användaren. Ingen publik registrering finns.
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/layout.php';

if (current_user()) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    // Enkel spärr mot upprepade gissningar i samma session.
    $attempts = (int)($_SESSION['login_attempts'] ?? 0);
    $blockedUntil = (int)($_SESSION['login_blocked_until'] ?? 0);
    if ($blockedUntil > time()) {
        $error = 'För många försök. Vänta en stund och försök igen.';
    } else {
        $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['login_attempts'] = 0;
            $_SESSION['login_blocked_until'] = 0;
            log_activity($user['email'], 'Loggade in');
            header('Location: index.php');
            exit;
        }
        $attempts++;
        $_SESSION['login_attempts'] = $attempts;
        if ($attempts >= 5) {
            $_SESSION['login_blocked_until'] = time() + 300;
            $_SESSION['login_attempts'] = 0;
        }
        // Vänta lite vid fel lösenord, så att gissningar går långsamt.
        sleep(1);
        $error = 'Fel e-post eller lösenord.';
    }
}

page_head('Logga in', null);
if ($error): ?><div class="error"><?php echo e($error); ?></div><?php endif; ?>
<div class="card login-card">
  <form method="post" action="login.php">
    <label for="email">E-post</label>
    <input type="email" id="email" name="email" required autocomplete="username">
    <label for="password">Lösenord</label>
    <input type="password" id="password" name="password" required autocomplete="current-password">
    <p><button type="submit">Logga in</button></p>
  </form>
  <p class="muted small">Endast Christopher har ett konto. Det finns ingen registrering här. Första kontot skapas med scripts/create_user.php, se README.md.</p>
</div>
<?php page_foot(); ?>
