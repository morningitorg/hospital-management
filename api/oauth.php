<?php
// Real Google / Facebook OAuth 2.0 flow.
// Start:    api/oauth.php?provider=google   (or facebook)
// Callback: api/oauth.php?provider=google&code=...  (register this exact URL in the provider app)
// Client ID/secret come from config/config.php. See README for app-creation steps.
require __DIR__ . '/bootstrap.php';
$cfg = hm_config();
$provider = $_GET['provider'] ?? '';
if (!in_array($provider, ['google','facebook'], true)) hm_fail(404, 'Unknown provider');
$redirect = rtrim($cfg['app_url'], '/') . '/api/oauth.php?provider=' . $provider;
hm_session();

function hm_http_json(string $url, ?array $post = null): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>20]);
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $raw = curl_exec($ch); curl_close($ch);
    $d = json_decode((string)$raw, true);
    return is_array($d) ? $d : [];
}

if (empty($_GET['code'])) {
    $_SESSION['oauth_state'] = bin2hex(random_bytes(16));
    $_SESSION['oauth_clinic'] = trim((string)($_GET['clinic'] ?? '')); // slug or id chosen at signup
    if ($provider === 'google') {
        if (empty($cfg['google_client_id'])) hm_fail(503, 'Google login not configured yet: add google_client_id/secret in config/config.php (see README).');
        $url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id'=>$cfg['google_client_id'],'redirect_uri'=>$redirect,'response_type'=>'code',
            'scope'=>'openid email profile','state'=>$_SESSION['oauth_state'],'prompt'=>'select_account']);
    } else {
        if (empty($cfg['facebook_app_id'])) hm_fail(503, 'Facebook login not configured yet: add facebook_app_id/secret in config/config.php (see README).');
        $url = 'https://www.facebook.com/v19.0/dialog/oauth?' . http_build_query([
            'client_id'=>$cfg['facebook_app_id'],'redirect_uri'=>$redirect,'response_type'=>'code',
            'scope'=>'email,public_profile','state'=>$_SESSION['oauth_state']]);
    }
    header('Location: ' . $url); exit;
}
// Callback
if (empty($_GET['state']) || !hash_equals($_SESSION['oauth_state'] ?? '', (string)$_GET['state'])) hm_fail(400, 'OAuth state mismatch');
unset($_SESSION['oauth_state']);
$code = (string)$_GET['code'];
if ($provider === 'google') {
    $tok = hm_http_json('https://oauth2.googleapis.com/token', [
        'code'=>$code,'client_id'=>$cfg['google_client_id'],'client_secret'=>$cfg['google_client_secret'],
        'redirect_uri'=>$redirect,'grant_type'=>'authorization_code']);
    if (empty($tok['access_token'])) hm_fail(502, 'Google token exchange failed');
    $ch = curl_init('https://openidconnect.googleapis.com/v1/userinfo');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>['Authorization: Bearer ' . $tok['access_token']]]);
    $info = json_decode((string)curl_exec($ch), true) ?: []; curl_close($ch);
    $oid = (string)($info['sub'] ?? ''); $email = (string)($info['email'] ?? ''); $name = (string)($info['name'] ?? 'Patient');
} else {
    $tok = hm_http_json('https://graph.facebook.com/v19.0/oauth/access_token?' . http_build_query([
        'client_id'=>$cfg['facebook_app_id'],'client_secret'=>$cfg['facebook_app_secret'],
        'redirect_uri'=>$redirect,'code'=>$code]));
    if (empty($tok['access_token'])) hm_fail(502, 'Facebook token exchange failed');
    $info = hm_http_json('https://graph.facebook.com/me?fields=id,name,email&access_token=' . urlencode($tok['access_token']));
    $oid = (string)($info['id'] ?? ''); $email = (string)($info['email'] ?? ''); $name = (string)($info['name'] ?? 'Patient');
}
if ($oid === '') hm_fail(502, 'Provider did not return a user id');
$pdo = hm_db();
$st = $pdo->prepare('SELECT * FROM users WHERE oauth_provider=? AND oauth_id=?');
$st->execute([$provider, $oid]); $u = $st->fetch();
if (!$u && $email !== '') { // link by verified email if account exists
    $st = $pdo->prepare('SELECT * FROM users WHERE email=?'); $st->execute([$email]); $u = $st->fetch();
    if ($u) $pdo->prepare('UPDATE users SET oauth_provider=?,oauth_id=? WHERE id=?')->execute([$provider,$oid,$u['id']]);
}
if (!$u) { // create patient account + patient record in selected/default clinic
    $clinicId = 1; $sel = trim((string)($_SESSION['oauth_clinic'] ?? ''));
    if ($sel !== '') {
        $st = $pdo->prepare('SELECT * FROM clinics WHERE slug=? OR id=?'); $st->execute([$sel, (int)$sel]);
        $clinic = $st->fetch();
        if (!$clinic || hm_clinic_computed_status($clinic) !== 'active')
            hm_fail(403, 'Selected clinic is paused/expired · নির্বাচিত ক্লিনিকের সাবস্ক্রিপশন বন্ধ আছে।');
        $clinicId = (int)$clinic['id'];
    }
    $pid = hm_uid('p'); $uid = hm_uid('u');
    $username = $provider . '_' . substr(hash('sha256', $oid), 0, 12);
    $patient = ['id'=>$pid,'name'=>$name,'phone'=>'','age'=>'','gender'=>'','blood'=>'','address'=>'','referredBy'=>''];
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO patients (id,clinic_id,name,payload) VALUES (?,?,?,?)')->execute([$pid,$clinicId,$name,json_encode($patient, JSON_UNESCAPED_UNICODE)]);
    $pdo->prepare('INSERT INTO users (id,clinic_id,name,username,email,role,status,patient_id,oauth_provider,oauth_id) VALUES (?,?,?,?,?,?,?,?,?,?)')
        ->execute([$uid,$clinicId,$name,$username,$email ?: null,'patient','active',$pid,$provider,$oid]);
    $pdo->commit();
    $st = $pdo->prepare('SELECT * FROM users WHERE id=?'); $st->execute([$uid]); $u = $st->fetch();
}
if ($u['status'] !== 'active') hm_fail(403, 'Account suspended');
hm_assert_clinic_access($u);
session_regenerate_id(true);
$_SESSION['switch_clinic_id'] = ($u['role'] === 'superadmin') ? 1 : (int)($u['clinic_id'] ?? 1);
$_SESSION['uid'] = $u['id']; $_SESSION['auth_version'] = (int)($u['auth_version'] ?? 1); $_SESSION['csrf'] = bin2hex(random_bytes(32)); $_SESSION['last'] = time();
header('Location: ' . rtrim($cfg['app_url'], '/') . '/'); exit;
