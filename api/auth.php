<?php
require __DIR__ . '/bootstrap.php';
$action = $_GET['action'] ?? '';
if ($action === 'captcha') hm_json(['ok'=>true] + hm_captcha_new());
if ($action === 'me') {
    $u = hm_current_user();
    hm_session();
    $clinic = $u ? hm_clinic_public(hm_clinic_row(hm_effective_clinic_id($u))) : null;
    hm_json(['ok'=>true,'user'=>$u ? hm_user_row($u) : null,'clinic'=>$clinic,'csrf'=>$_SESSION['csrf']]);
}
$body = hm_body();
if ($action === 'logout') {
    // Robust + secure logout: POST only, CSRF-checked. If the token is
    // stale (e.g. session rotated in another tab), do NOT silently fail:
    // return 419 with the current token so the frontend can retry once.
    // If there is no logged-in session left, logout is idempotent (ok).
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') hm_fail(405, 'Logout requires POST', 'method_not_allowed');
    hm_session();
    if (!empty($_SESSION['uid']) && !hm_csrf_valid($body)) {
        hm_json(['ok'=>false,'error'=>'CSRF token mismatch. Retry logout.','code'=>'csrf_mismatch','csrf'=>$_SESSION['csrf']], 419);
    }
    hm_destroy_session();
    hm_json(['ok'=>true,'message'=>'Logged out · লগআউট হয়েছে']);
}
hm_csrf_check($body);
if ($action === 'login') {
    hm_captcha_check($body);
    $username = trim((string)($body['username'] ?? ''));
    $pass = (string)($body['password'] ?? '');
    $pdo = hm_db(); $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $st = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE username=? AND success=0 AND attempted_at > (NOW() - INTERVAL 5 MINUTE)');
    $st->execute([$username]);
    if ((int)$st->fetchColumn() >= 5) hm_fail(429, 'Too many attempts. Try again in 5 minutes.');
    $st = $pdo->prepare('SELECT * FROM users WHERE username=?');
    $st->execute([$username]); $u = $st->fetch();
    $ok = $u && $u['password_hash'] && password_verify($pass, $u['password_hash']);
    $pdo->prepare('INSERT INTO login_attempts (username,ip,success) VALUES (?,?,?)')->execute([$username,$ip,$ok?1:0]);
    if (!$ok) hm_fail(401, 'Wrong ID or password · ভুল আইডি বা পাসওয়ার্ড');
    if ($u['status'] !== 'active') hm_fail(403, 'Account suspended · অ্যাকাউন্ট বন্ধ আছে। Admin-এর সঙ্গে যোগাযোগ করুন।', 'account_suspended');
    hm_assert_clinic_access($u); // AFTER password verified: paused/expired clinic gets explicit subscription message, never 'wrong password' (superadmin bypass)
    hm_session(); session_regenerate_id(true);
    $_SESSION['switch_clinic_id'] = ($u['role'] === 'superadmin') ? 1 : (int)($u['clinic_id'] ?? 1);
    $_SESSION['uid'] = $u['id']; $_SESSION['auth_version'] = (int)($u['auth_version'] ?? 1); $_SESSION['csrf'] = bin2hex(random_bytes(32)); $_SESSION['last'] = time();
    hm_json(['ok'=>true,'user'=>hm_user_row($u),'clinic'=>hm_clinic_public(hm_clinic_row(hm_effective_clinic_id($u))),'csrf'=>$_SESSION['csrf']]);
}
if ($action === 'signup') {
    hm_captcha_check($body);
    $name = trim((string)($body['name'] ?? '')); $phone = trim((string)($body['phone'] ?? ''));
    $email = trim((string)($body['email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) hm_fail(422, 'Valid email required, or leave it empty');
    $username = trim((string)($body['username'] ?? '')); $pass = (string)($body['password'] ?? '');
    if (!$name || !preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $username) || strlen($pass) < 6) hm_fail(422, 'Name, valid User ID (3-40 chars) and password (min 6) required');
    $pdo = hm_db();
    $st = $pdo->prepare('SELECT id FROM users WHERE username=?'); $st->execute([$username]);
    if ($st->fetch()) hm_fail(409, 'User ID already exists');
    if ($email !== '') { $st = $pdo->prepare('SELECT id FROM users WHERE email=?'); $st->execute([$email]);
        if ($st->fetch()) hm_fail(409, 'Email already used by another account'); }
    // Patient chooses clinic (id or slug); must be active.
    $clinicId = 1;
    if (!empty($body['clinicSlug']) || !empty($body['clinicId'])) {
        $st = $pdo->prepare('SELECT * FROM clinics WHERE slug=? OR id=?');
        $st->execute([(string)($body['clinicSlug'] ?? ''), (int)($body['clinicId'] ?? 0)]);
        $clinic = $st->fetch();
        if (!$clinic || hm_clinic_computed_status($clinic) !== 'active')
            hm_fail(403, 'Selected clinic is paused/expired · নির্বাচিত ক্লিনিকের সাবস্ক্রিপশন বন্ধ আছে।');
        $clinicId = (int)$clinic['id'];
    } else {
        $c1 = hm_clinic_row(1);
        if ($c1 && hm_clinic_computed_status($c1) !== 'active') hm_fail(403, hm_clinic_blocked_msg(hm_clinic_computed_status($c1)));
    }
    $pid = hm_uid('p'); $uid = hm_uid('u');
    $patient = ['id'=>$pid,'name'=>$name,'phone'=>$phone,'age'=>'','gender'=>'','blood'=>'','address'=>'','referredBy'=>''];
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO patients (id,clinic_id,name,phone,payload) VALUES (?,?,?,?,?)')->execute([$pid,$clinicId,$name,$phone,json_encode($patient, JSON_UNESCAPED_UNICODE)]);
    $pdo->prepare('INSERT INTO users (id,clinic_id,name,username,email,password_hash,role,status,patient_id) VALUES (?,?,?,?,?,?,?,?,?)')
        ->execute([$uid,$clinicId,$name,$username,$email ?: null,password_hash($pass, PASSWORD_DEFAULT),'patient','active',$pid]);
    $pdo->commit();
    hm_session(); session_regenerate_id(true);
    $_SESSION['uid'] = $uid; $_SESSION['auth_version'] = 1; $_SESSION['csrf'] = bin2hex(random_bytes(32)); $_SESSION['switch_clinic_id'] = $clinicId;
    hm_json(['ok'=>true,'user'=>['id'=>$uid,'name'=>$name,'username'=>$username,'email'=>$email,'role'=>'patient','status'=>'active','clinicId'=>$clinicId,'patientId'=>$pid],'clinic'=>hm_clinic_public(hm_clinic_row($clinicId)),'csrf'=>$_SESSION['csrf']]);
}
hm_fail(404, 'Unknown action');
