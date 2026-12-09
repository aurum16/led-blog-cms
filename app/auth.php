<?php
/**
 * Kimlik doğrulama, ilk kurulum kontrolü ve brute-force koruması.
 */

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access denied.');
}

function auth_needs_setup(PDO $pdo): bool
{
    $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    return $count === 0;
}

function auth_is_logged_in(): bool
{
    return !empty($_SESSION['_admin_user_id']) && !empty($_SESSION['_admin_username']);
}

function auth_current_username(): string
{
    return (string) ($_SESSION['_admin_username'] ?? '');
}

function auth_client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 64);
}

function auth_is_rate_limited(PDO $pdo): int
{
    $ip = auth_client_ip();
    $stmt = $pdo->prepare('SELECT attempts, locked_until FROM login_attempts WHERE ip = :ip');
    $stmt->execute([':ip' => $ip]);
    $row = $stmt->fetch();
    if (!$row) {
        return 0;
    }
    $remaining = (int) $row['locked_until'] - time();
    return $remaining > 0 ? $remaining : 0;
}

function auth_record_failure(PDO $pdo): void
{
    $ip = auth_client_ip();
    $stmt = $pdo->prepare('SELECT attempts, locked_until FROM login_attempts WHERE ip = :ip');
    $stmt->execute([':ip' => $ip]);
    $row = $stmt->fetch();

    $attempts = $row ? ((int) $row['attempts'] + 1) : 1;
    $lockedUntil = 0;
    if ($attempts >= 5) {
        $lockedUntil = time() + 600; // 10 dakika kilit
        $attempts = 0;
    }

    $upsert = $pdo->prepare('
        INSERT OR REPLACE INTO login_attempts (ip, attempts, locked_until)
        VALUES (:ip, :a, :l)
    ');
    $upsert->execute([':ip' => $ip, ':a' => $attempts, ':l' => $lockedUntil]);
}

function auth_clear_failures(PDO $pdo): void
{
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE ip = :ip');
    $stmt->execute([':ip' => auth_client_ip()]);
}

function auth_attempt_login(PDO $pdo, string $username, string $password): array
{
    $wait = auth_is_rate_limited($pdo);
    if ($wait > 0) {
        $mins = (int) ceil($wait / 60);
        return ['ok' => false, 'error' => "Çok fazla hatalı deneme yapıldı. Lütfen {$mins} dakika sonra tekrar deneyin."];
    }

    $stmt = $pdo->prepare('SELECT id, username, password_hash FROM users WHERE username = :u LIMIT 1');
    $stmt->execute([':u' => trim($username)]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        auth_record_failure($pdo);
        return ['ok' => false, 'error' => 'Kullanıcı adı veya şifre hatalı.'];
    }

    auth_clear_failures($pdo);
    session_regenerate_id(true);
    $_SESSION['_admin_user_id'] = (int) $user['id'];
    $_SESSION['_admin_username'] = (string) $user['username'];
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

    return ['ok' => true];
}

function auth_create_user(PDO $pdo, string $username, string $password): array
{
    $username = trim($username);
    if (!preg_match('/^[a-zA-Z0-9_\-\.]{3,32}$/', $username)) {
        return ['ok' => false, 'error' => 'Kullanıcı adı 3–32 karakter arası olmalı ve yalnızca harf, rakam, nokta, tire veya alt çizgi içermelidir.'];
    }
    if (strlen($password) < 8) {
        return ['ok' => false, 'error' => 'Şifre en az 8 karakter olmalıdır.'];
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('INSERT INTO users (username, password_hash, created_at) VALUES (:u, :h, :c)');
    $stmt->execute([
        ':u' => $username,
        ':h' => $hash,
        ':c' => date('Y-m-d H:i:s'),
    ]);

    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

function auth_update_password(PDO $pdo, int $userId, string $newPassword): array
{
    if (strlen($newPassword) < 8) {
        return ['ok' => false, 'error' => 'Yeni şifre en az 8 karakter olmalıdır.'];
    }
    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id');
    $stmt->execute([':h' => $hash, ':id' => $userId]);
    return ['ok' => true];
}

function auth_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}
