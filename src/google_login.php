<?php
declare(strict_types=1);

// Public web client ID only. No OAuth client secret or Google API access is needed.
const GOOGLE_WEB_CLIENT = '';
const GOOGLE_OWNER_EMAIL_SHA256 = 'd2ed23b089cd241ec973a8d8c449e37cf90ea69409492a3a4c48261be98061d5';

// firebase/php-jwt v7.3.1, commit 3fa0862d301f0a84395ae359332315206ae64bf3
foreach (['JWTExceptionWithPayloadInterface','BeforeValidException','ExpiredException',
          'SignatureInvalidException','Key','JWT'] as $class) {
    require_once __DIR__ . '/php-jwt/' . $class . '.php';
}

function google_certificates(): array
{
    $ch = curl_init('https://www.googleapis.com/oauth2/v1/certs');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FAILONERROR => true,
        CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 6,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $result = curl_exec($ch);
    if (!is_string($result) || curl_getinfo($ch, CURLINFO_RESPONSE_CODE) !== 200) {
        throw new RuntimeException('Google certificates unavailable');
    }
    return json_decode($result, true, 8, JSON_THROW_ON_ERROR);
}

function verified_google_owner(string $jwt, string $nonce, array $certificates): string
{
    $keys = [];
    foreach ($certificates as $id => $pem) {
        $keys[$id] = new Firebase\JWT\Key($pem, 'RS256');
    }
    $claims = Firebase\JWT\JWT::decode($jwt, $keys);
    if (GOOGLE_WEB_CLIENT === '' || ($claims->aud ?? null) !== GOOGLE_WEB_CLIENT
        || (isset($claims->azp) && $claims->azp !== GOOGLE_WEB_CLIENT)
        || !in_array($claims->iss ?? null, ['accounts.google.com', 'https://accounts.google.com'], true)
        || !is_int($claims->exp ?? null) || $claims->exp <= time()
        || !is_int($claims->iat ?? null) || $claims->iat < time() - 600
        || !is_string($claims->sub ?? null) || $claims->sub === ''
        || $nonce === '' || !hash_equals($nonce, $claims->nonce ?? '')
        || ($claims->email_verified ?? null) !== true || !is_string($claims->email ?? null)
        || !hash_equals(GOOGLE_OWNER_EMAIL_SHA256, hash('sha256', strtolower($claims->email)))) {
        throw new UnexpectedValueException('Google sign-in rejected');
    }
    return strtolower($claims->email);
}

function google_login_user(): ?array
{
    $nonce = $_SESSION['google_nonce'] ?? '';
    unset($_SESSION['google_nonce']);
    $jwt = $_POST['credential'] ?? '';
    if ($nonce === '' || !is_string($jwt) || strlen($jwt) > 8192 || substr_count($jwt, '.') !== 2) {
        return null;
    }
    try {
        $email = verified_google_owner($jwt, $nonce, google_certificates());
        $stmt = db()->prepare('SELECT id, email, password_hash FROM users WHERE LOWER(email) = ? LIMIT 2');
        $stmt->execute([$email]);
        $rows = $stmt->fetchAll();
        return count($rows) === 1 && strtolower($rows[0]['email']) === $email ? $rows[0] : null;
    } catch (Throwable $e) {
        return null;
    }
}


