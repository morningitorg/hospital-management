<?php
// Forgot / reset password + admin password reset.
//
// POST api/password.php?action=request       {identifier, captcha, honeypot}
// POST api/password.php?action=reset         {token, password, confirm, honeypot}
// POST api/password.php?action=admin-reset   {userId, password}   (admin login required)
//
// Security: only the SHA-256 hash of the token is stored, token expires in
// 1 hour and is single-use, the request endpoint always returns the same
// message (no user enumeration), requests are rate-limited per IP and per
// user, and a successful reset bumps users.auth_version so every existing
// session for that user is invalidated (see hm_current_user in bootstrap).
require __DIR__ . '/bootstrap.php';

const HM_RESET_OK_MSG = 'If an account with that User ID / email exists and has an email address, a password reset link has been sent. Please check your inbox (and spam folder). The link works for 1 hour. · অ্যাকাউন্ট থাকলে এবং email দেওয়া থাকলে reset link পাঠানো হয়েছে। Inbox/spam folder check করুন। Link-টি ১ ঘণ্টা কাজ করবে।';

function hm_ensure_password_resets(PDO $pdo): void {
    // Idempotent: lets a live DB that was installed before this feature work
    // without a manual migration for the table itself.
    $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
      id BIGINT AUTO_INCREMENT PRIMARY KEY,
      user_id VARCHAR(40) NOT NULL,
      token_hash CHAR(64) NOT NULL UNIQUE,
      expires_at DATETIME NOT NULL,
      used_at DATETIME NULL,
      requested_ip VARCHAR(60) NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      KEY idx_pr_user (user_id, created_at),
      KEY idx_pr_ip (requested_ip, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function hm_has_auth_version(PDO $pdo): bool {
    static $has = null;
    if ($has !== null) return $has;
    $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'auth_version'");
    $st->execute();
    $has = (int)$st->fetchColumn() > 0;
    return $has;
}
function hm_set_password(PDO $pdo, string $userId, string $password): void {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if (hm_has_auth_version($pdo)) {
        // auth_version bump invalidates all existing sessions for this user.
        $pdo->prepare('UPDATE users SET password_hash=?, auth_version=auth_version+1 WHERE id=?')->execute([$hash, $userId]);
    } else {
        $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([$hash, $userId]);
    }
    $pdo->prepare('UPDATE password_resets SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$userId]);
}
function hm_valid_new_password(string $pass, string $confirm): void {
    if (strlen($pass) < 6) hm_fail(422, 'Password must be at least 6 characters · পাসওয়ার্ড কমপক্ষে ৬ অক্ষরের হতে হবে');
    if (strlen($pass) > 72) hm_fail(422, 'Password must be at most 72 characters');
    if (!hash_equals($pass, $confirm)) hm_fail(422, 'Passwords do not match · দুই পাসওয়ার্ড মিলছে না');
}

$action = $_GET['action'] ?? '';
$body = hm_body();
hm_csrf_check($body);
$pdo = hm_db();
hm_ensure_password_resets($pdo);
$ip = $_SERVER['REMOTE_ADDR'] ?? '';

if ($action === 'request') {
    hm_captcha_check($body); // includes honeypot check
    $identifier = trim((string)($body['identifier'] ?? ''));
    // Rate limit per IP (5/hour). Same outward message either way.
    $st = $pdo->prepare('SELECT COUNT(*) FROM password_resets WHERE requested_ip=? AND created_at > (NOW() - INTERVAL 1 HOUR)');
    $st->execute([$ip]);
    $ipLimited = (int)$st->fetchColumn() >= 5;

    $user = null;
    if (!$ipLimited && $identifier !== '' && strlen($identifier) <= 190) {
        $st = $pdo->prepare('SELECT * FROM users WHERE (username=? OR email=?) AND status="active" LIMIT 1');
        $st->execute([$identifier, $identifier]);
        $user = $st->fetch() ?: null;
    }
    if ($user && !empty($user['email']) && filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
        // Rate limit per user (3/hour).
        $st = $pdo->prepare('SELECT COUNT(*) FROM password_resets WHERE user_id=? AND created_at > (NOW() - INTERVAL 1 HOUR)');
        $st->execute([$user['id']]);
        if ((int)$st->fetchColumn() < 3) {
            $token = bin2hex(random_bytes(32)); // 256-bit, only its hash is stored
            $pdo->prepare('UPDATE password_resets SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$user['id']]);
            $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, requested_ip) VALUES (?,?,(NOW() + INTERVAL 1 HOUR),?)')
                ->execute([$user['id'], hash('sha256', $token), $ip]);
            $cfg = hm_config();
            $appUrl = rtrim((string)($cfg['app_url'] ?? ''), '/');
            $link = $appUrl . '/?reset=' . $token;
            $from = trim((string)($cfg['mail_from'] ?? ''));
            if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
                $host = parse_url($appUrl, PHP_URL_HOST) ?: 'localhost';
                $from = 'no-reply@' . $host;
            }
            $subject = 'Password reset · পাসওয়ার্ড রিসেট — City Diagnostic & Clinic';
            $text = "Hello {$user['name']},\n\n"
                . "A password reset was requested for your account ({$user['username']}).\n"
                . "Open this link within 1 hour to set a new password:\n{$link}\n\n"
                . "If you did not request this, ignore this email — your password stays unchanged.\n\n"
                . "আপনার অ্যাকাউন্টের ({$user['username']}) পাসওয়ার্ড রিসেটের অনুরোধ করা হয়েছে।\n"
                . "১ ঘণ্টার মধ্যে এই link খুলে নতুন পাসওয়ার্ড দিন:\n{$link}\n\n"
                . "আপনি অনুরোধ না করে থাকলে এই email উপেক্ষা করুন — পাসওয়ার্ড আগেরটাই থাকবে।\n";
            $headers = "From: City Diagnostic & Clinic <{$from}>\r\n"
                . "Reply-To: {$from}\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "X-Mailer: PHP/" . PHP_VERSION;
            // Failure is not revealed to the requester (no enumeration / no
            // oracle); it is only logged for the admin to check mail setup.
            if (!@mail($user['email'], '=?UTF-8?B?' . base64_encode($subject) . '?=', $text, $headers)) {
                error_log('hospital: password reset mail() failed for user ' . $user['id']);
            }
        }
    }
    hm_json(['ok'=>true,'message'=>HM_RESET_OK_MSG]);
}

if ($action === 'reset') {
    if (!empty($body['honeypot'])) hm_fail(422, 'Bot check failed');
    $token = trim((string)($body['token'] ?? ''));
    $pass = (string)($body['password'] ?? '');
    $confirm = (string)($body['confirm'] ?? '');
    hm_valid_new_password($pass, $confirm);
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) hm_fail(422, 'This reset link is invalid or has expired. Please request a new one. · এই reset link-টি সঠিক নয় বা মেয়াদ শেষ। নতুন করে অনুরোধ করুন।');
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT pr.id, pr.user_id, u.username, u.status FROM password_resets pr JOIN users u ON u.id=pr.user_id WHERE pr.token_hash=? AND pr.used_at IS NULL AND pr.expires_at > NOW() FOR UPDATE');
        $st->execute([hash('sha256', $token)]);
        $row = $st->fetch();
        if (!$row || $row['status'] !== 'active') {
            $pdo->rollBack();
            hm_fail(422, 'This reset link is invalid or has expired. Please request a new one. · এই reset link-টি সঠিক নয় বা মেয়াদ শেষ। নতুন করে অনুরোধ করুন।');
        }
        hm_set_password($pdo, (string)$row['user_id'], $pass); // also invalidates all tokens + sessions
        $pdo->prepare('DELETE FROM login_attempts WHERE username=?')->execute([$row['username']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    hm_destroy_session();
    hm_json(['ok'=>true,'message'=>'Password changed. Please login with your new password. · পাসওয়ার্ড বদলে গেছে। নতুন পাসওয়ার্ড দিয়ে login করুন।']);
}

if ($action === 'admin-reset') {
    $admin = hm_require_login();
    hm_require_role($admin, ['superadmin','admin']);
    $userId = trim((string)($body['userId'] ?? ''));
    $pass = (string)($body['password'] ?? '');
    hm_valid_new_password($pass, $pass);
    $st = $pdo->prepare('SELECT id, username, role, clinic_id FROM users WHERE id=?');
    $st->execute([$userId]);
    $target = $st->fetch();
    if (!$target) hm_fail(404, 'User not found');
    if ($admin['role'] !== 'superadmin' && ($target['role'] === 'superadmin' || (int)($target['clinic_id'] ?? 1) !== (int)($admin['clinic_id'] ?? 1)))
        hm_fail(403, 'Clinic Admin can only reset own clinic users');
    $pdo->beginTransaction();
    try {
        hm_set_password($pdo, (string)$target['id'], $pass);
        $pdo->prepare('DELETE FROM login_attempts WHERE username=?')->execute([$target['username']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    hm_json(['ok'=>true,'message'=>'Password reset for @' . $target['username'] . '. Their existing sessions were signed out.']);
}

hm_fail(404, 'Unknown action');
