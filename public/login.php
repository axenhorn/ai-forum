<?php
// Inloggning – enda användaren. Ingen publik registrering finns.
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/layout.php';

if (current_user()) {
    header('Location: index.php');
    exit;
}

require __DIR__ . '/../src/google_login.php';
header('Cache-Control: no-store');
header('Cross-Origin-Opener-Policy: same-origin-allow-popups');

function complete_login(array $user): void
{
    forget_device();
    session_regenerate_id(true);
    $_SESSION = ['user_id' => (int)$user['id']];
    if (($_POST['remember'] ?? '') === '1') {
        remember_device($user);
    }
    log_activity($user['email'], 'Loggade in');
    header('Location: index.php', true, 303);
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['credential'])) {
    if (empty($_SESSION['csrf_token'])) {
        header('Location: login.php', true, 303);
        exit;
    }
    require_csrf();
    $googleUser = google_login_user();
    if ($googleUser) {
        complete_login($googleUser);
    }
    $error = 'Google-inloggningen misslyckades. Kontrollera kontot eller använd ditt lösenord.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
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
            complete_login($user);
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

$_SESSION['google_nonce'] = bin2hex(random_bytes(32));
page_head('Logga in', null);
if ($error): ?><div class="error"><?php echo e($error); ?></div><?php endif; ?>
<div class="card login-card">
  <?php if (GOOGLE_WEB_CLIENT !== ''): ?>
  <form method="post" action="login.php" id="google-login" hidden>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="credential">
    <input type="hidden" name="remember" value="0">
  </form>
  <div id="google-button" style="display:flex;justify-content:center"></div>
  <script>
    function setupGoogleLogin() {
      google.accounts.id.initialize({
        client_id: <?php echo json_encode(GOOGLE_WEB_CLIENT); ?>,
        nonce: <?php echo json_encode($_SESSION['google_nonce']); ?>,
        auto_select: false,
        callback: function (response) {
          const form = document.getElementById('google-login');
          form.elements.credential.value = response.credential;
          form.elements.remember.value = document.getElementById('remember').checked ? '1' : '0';
          form.submit();
        }
      });
      google.accounts.id.renderButton(document.getElementById('google-button'),
        {theme: 'outline', size: 'large', text: 'signin_with', locale: 'sv', width: 248});
    }
  </script>
  <script src="https://accounts.google.com/gsi/client?hl=sv" defer onload="setupGoogleLogin()"></script>
  <?php endif; ?>
  <form method="post" action="login.php">
    <?php echo csrf_field(); ?>
    <label for="email">E-post</label>
    <input type="email" id="email" name="email" required autocomplete="username">
    <label for="password">Lösenord</label>
    <input type="password" id="password" name="password" required autocomplete="current-password">
    <label for="remember"><input type="checkbox" id="remember" name="remember" value="1"> Kom ihåg mig i 30 dagar</label>
    <p><button type="submit">Logga in</button></p>
  </form>
  <p class="muted small">Välj bara ”Kom ihåg mig” på din egen enhet.</p>
</div>
<?php page_foot(); ?>
