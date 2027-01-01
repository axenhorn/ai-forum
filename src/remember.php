<?php
declare(strict_types=1);

const REMEMBER_COOKIE = '__Host-ai_forum_remember';

function device_cookie(string $value, int $expires): void
{
    setcookie(REMEMBER_COOKIE, $value, [
        'expires' => $expires, 'path' => '/', 'secure' => true,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function device_token(): ?string
{
    $token = $_COOKIE[REMEMBER_COOKIE] ?? null;
    return is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) ? $token : null;
}

function forget_device(): void
{
    $token = device_token();
    if ($token !== null) {
        try {
            db()->prepare('DELETE FROM remembered_devices WHERE token_hash = ?')
                ->execute([hash('sha256', $token)]);
        } catch (PDOException $e) {
            error_log('AI-forum: kunde inte återkalla enhetsinloggningen.');
        }
    }
    unset($_COOKIE[REMEMBER_COOKIE], $_SESSION['device_until']);
    device_cookie('', 1);
}

function remember_device(array $user): void
{
    $token = bin2hex(random_bytes(32));
    $expires = time() + 30 * 86400;
    try {
        $pdo = db();
        $pdo->exec('CREATE TABLE IF NOT EXISTS remembered_devices (
            token_hash CHAR(64) PRIMARY KEY,
            user_id BIGINT NOT NULL,
            password_stamp CHAR(64) NOT NULL,
            expires_at BIGINT NOT NULL
        )');
        $pdo->prepare('DELETE FROM remembered_devices WHERE expires_at <= ?')->execute([time()]);
        $pdo->prepare('INSERT INTO remembered_devices (token_hash, user_id, password_stamp, expires_at) VALUES (?, ?, ?, ?)')
            ->execute([hash('sha256', $token), $user['id'], hash('sha256', $user['password_hash']), $expires]);
        $_SESSION['device_until'] = $expires;
        device_cookie($token, $expires);
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Du är inloggad, men det gick inte att komma ihåg enheten.';
    }
}

function restore_device(): void
{
    $token = device_token();
    if ($token === null) {
        return;
    }
    try {
        $pdo = db();
        $hash = hash('sha256', $token);
        $stmt = $pdo->prepare('SELECT d.user_id, d.password_stamp, d.expires_at, u.password_hash
            FROM remembered_devices d JOIN users u ON u.id = d.user_id
            WHERE d.token_hash = ? AND d.expires_at > ?');
        $stmt->execute([$hash, time()]);
        $row = $stmt->fetch();
        if (!$row || !hash_equals($row['password_stamp'], hash('sha256', $row['password_hash']))) {
            device_cookie('', 1);
            return;
        }
        // Rotera vid återinloggning utan att förlänga de 30 dagarna.
        $next = bin2hex(random_bytes(32));
        $rotate = $pdo->prepare('UPDATE remembered_devices SET token_hash = ? WHERE token_hash = ? AND expires_at > ?');
        $rotate->execute([hash('sha256', $next), $hash, time()]);
        if ($rotate->rowCount() !== 1) {
            return;
        }
        session_regenerate_id(true);
        $_SESSION = ['user_id' => (int)$row['user_id'], 'device_until' => (int)$row['expires_at']];
        device_cookie($next, (int)$row['expires_at']);
    } catch (PDOException $e) {
        error_log('AI-forum: automatisk inloggning misslyckades.');
    }
}
