<?php
// Shared backend bootstrap: config, PDO, session, CSRF, auth, role rules.
declare(strict_types=1);

function hm_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $file = __DIR__ . '/../config/config.php';
    if (!is_file($file)) { hm_fail(503, 'Database not installed: create config/config.php from config.example.php, then open install.php'); }
    $cfg = require $file;
    if (!is_array($cfg) || empty($cfg['db_name']) || str_contains((string)$cfg['db_name'], 'CHANGE_ME')) {
        hm_fail(503, 'Database not configured: fill config/config.php, then open install.php?key=YOUR_INSTALL_KEY');
    }
    return $cfg;
}
function hm_db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = hm_config();
    $dsn = 'mysql:host=' . $c['db_host'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (Throwable $e) { hm_fail(503, 'Database connection failed. Check config/config.php and that the MySQL database/user exist in hPanel.'); }
    return $pdo;
}
function hm_session_cookie_params(): array {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    return ['lifetime'=>0,'path'=>'/','secure'=>$https,'httponly'=>true,'samesite'=>'Lax'];
}
function hm_destroy_session(): void {
    // Properly end the session AND expire the browser cookie with the
    // exact same params it was set with (path/secure/httponly/samesite).
    // session_destroy() alone leaves the cookie in the browser, which
    // can resurrect a stale/empty session and confuse the frontend.
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_set_cookie_params(hm_session_cookie_params());
        @session_start();
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?: '/',
            'domain' => $params['domain'] ?? '',
            'secure' => (bool)($params['secure'] ?? false),
            'httponly' => (bool)($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
}
function hm_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_set_cookie_params(hm_session_cookie_params());
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    if (!empty($_SESSION['uid']) && !empty($_SESSION['last']) && time() - (int)$_SESSION['last'] > 1800) {
        hm_destroy_session(); hm_session(); return;
    }
    $_SESSION['last'] = time();
}
function hm_json($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function hm_fail(int $code, string $msg, ?string $errorCode = null): void {
    $out = ['ok'=>false,'error'=>$msg];
    if ($errorCode !== null) $out['code'] = $errorCode;
    hm_json($out, $code);
}
function hm_body(): array {
    $raw = file_get_contents('php://input') ?: '';
    $d = json_decode($raw, true);
    return is_array($d) ? $d : $_POST;
}
function hm_csrf_valid(array $body): bool {
    hm_session();
    $t = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($body['csrf'] ?? '');
    return is_string($t) && $t !== '' && hash_equals($_SESSION['csrf'] ?? '', $t);
}
function hm_csrf_check(array $body): void {
    if (!hm_csrf_valid($body)) hm_fail(419, 'CSRF token mismatch. Reload the page.', 'csrf_mismatch');
}
function hm_captcha_new(): array {
    hm_session();
    $a = random_int(2, 9); $b = random_int(2, 9);
    $_SESSION['captcha'] = $a + $b;
    return ['a'=>$a,'b'=>$b,'csrf'=>$_SESSION['csrf']];
}
function hm_captcha_check(array $body): void {
    hm_session();
    if (!empty($body['honeypot'])) hm_fail(422, 'Bot check failed');
    $ans = $body['captcha'] ?? null;
    if (!isset($_SESSION['captcha']) || (int)$ans !== (int)$_SESSION['captcha']) hm_fail(422, 'Bot check failed. Try the new math question.');
    unset($_SESSION['captcha']);
}
function hm_user_row(array $u): array {
    return ['id'=>$u['id'],'name'=>$u['name'],'username'=>$u['username'],'email'=>$u['email'] ?? '',
        'role'=>$u['role'],'status'=>$u['status'],'clinicId'=>isset($u['clinic_id'])&&$u['clinic_id']!==null?(int)$u['clinic_id']:null,
        'doctorId'=>$u['doctor_id'] ?? null,
        'nurseId'=>$u['nurse_id'] ?? null,'partnerId'=>$u['partner_id'] ?? null,'patientId'=>$u['patient_id'] ?? null];
}
// ---- SaaS multi-clinic helpers ----
function hm_clinic_row($id): ?array {
    if ($id === null || $id === '') return null;
    try { $st = hm_db()->prepare('SELECT * FROM clinics WHERE id=?'); $st->execute([(int)$id]); }
    catch (Throwable $e) { return null; } // pre-SaaS DB: migration not run yet
    $c = $st->fetch(); return $c ?: null;
}
function hm_clinic_computed_status(?array $c): string {
    if (!$c) return 'missing';
    if (($c['status'] ?? 'active') === 'paused') return 'paused';
    if (($c['plan_type'] ?? 'monthly') === 'permanent') return 'active'; // permanent never expires
    if (!empty($c['paid_until']) && $c['paid_until'] < date('Y-m-d')) return 'expired';
    if (($c['status'] ?? 'active') === 'expired') return 'expired';
    return 'active';
}
function hm_clinic_public(?array $c): ?array {
    if (!$c) return null;
    return ['id'=>(int)$c['id'],'name'=>$c['name'],'slug'=>$c['slug'],'owner'=>$c['owner'] ?? '',
      'phone'=>$c['phone'] ?? '','email'=>$c['email'] ?? '','planType'=>$c['plan_type'],
      'monthlyFee'=>(float)$c['monthly_fee'],'oneTimeFee'=>(float)$c['one_time_fee'],
      'status'=>$c['status'],'computedStatus'=>hm_clinic_computed_status($c),
      'billingStart'=>$c['billing_start'],'nextDueDate'=>$c['next_due_date'],'paidUntil'=>$c['paid_until'],
      'createdAt'=>$c['created_at'] ?? null];
}
function hm_clinic_blocked_msg(string $status): string {
    return $status === 'paused'
      ? 'Subscription paused · আপনার ক্লিনিকের সাবস্ক্রিপশন বন্ধ (pause) করা আছে। অনুগ্রহ করে সফটওয়্যার প্রদানকারীর (Super Admin) সঙ্গে যোগাযোগ করুন।'
      : 'Subscription expired · আপনার ক্লিনিকের মাসিক বিলের মেয়াদ শেষ। অনুগ্রহ করে বিল পরিশোধ করে সফটওয়্যার প্রদানকারীর (Super Admin) সঙ্গে যোগাযোগ করুন।';
}
// Super Admin is global (clinic_id NULL) and can never be paused.
function hm_assert_clinic_access(array $u): ?array {
    if (($u['role'] ?? '') === 'superadmin') return null;
    $cid = $u['clinic_id'] ?? 1; // pre-SaaS rows belong to clinic 1
    $c = hm_clinic_row($cid);
    if (!$c) return null; // migration not run yet: do not lock out live clinic
    $status = hm_clinic_computed_status($c);
    if ($status !== 'active') hm_fail(403, hm_clinic_blocked_msg($status), 'subscription_' . $status);
    return $c;
}
function hm_effective_clinic_id(array $u): int {
    hm_session();
    if (($u['role'] ?? '') === 'superadmin') {
        $sw = (int)($_SESSION['switch_clinic_id'] ?? 1);
        return $sw > 0 ? $sw : 1;
    }
    return (int)($u['clinic_id'] ?? 1) ?: 1;
}
function hm_current_user(): ?array {
    hm_session();
    if (empty($_SESSION['uid'])) return null;
    $st = hm_db()->prepare('SELECT * FROM users WHERE id=? AND status="active"');
    $st->execute([$_SESSION['uid']]);
    $u = $st->fetch();
    if (!$u) return null;
    // Password reset bumps users.auth_version: any session created before
    // the reset (older/missing version) is signed out.
    if (array_key_exists('auth_version', $u) && (int)($_SESSION['auth_version'] ?? 0) !== (int)$u['auth_version']) {
        hm_destroy_session();
        return null;
    }
    return $u;
}
function hm_require_login(): array { $u = hm_current_user(); if (!$u) hm_fail(401, 'Login required'); hm_assert_clinic_access($u); return $u; }
function hm_require_role(array $u, array $roles): void { if (!in_array($u['role'], $roles, true)) hm_fail(403, 'Not allowed for your role'); }
function hm_uid(string $p='id'): string { return $p . bin2hex(random_bytes(8)); }

// Frontend collection => [table, extracted columns: column => payload key]
function hm_collections(): array {
    return [
        'doctors'     => ['doctors', ['name'=>'name','spec'=>'spec','fee'=>'fee']],
        'partners'    => ['partners', ['name'=>'name','commission_rate'=>'rate']],
        'patients'    => ['patients', ['name'=>'name','phone'=>'phone','age'=>'age','gender'=>'gender','blood'=>'blood','address'=>'address','referred_by'=>'referredBy']],
        'tests'       => ['tests', ['name'=>'name','price'=>'price','ref_range'=>'ref','available'=>'available']],
        'visits'      => ['visits', ['visit_date'=>'date','patient_id'=>'patientId','doctor_id'=>'doctorId','serial_no'=>'serial','status'=>'status','fee'=>'fee']],
        'reports'     => ['lab_reports', ['report_date'=>'date','patient_id'=>'patientId','doctor_id'=>'doctorId','test_id'=>'testId','status'=>'status','hardcopy'=>'hardcopy']],
        'admissions'  => ['admissions', ['patient_id'=>'patientId','bed'=>'bed','cabin'=>'cabin','nurse_id'=>'nurseId','doctor_id'=>'doctorId']],
        'nurseUpdates'=> ['nurse_updates', ['update_date'=>'date','nurse_id'=>'nurseId','patient_id'=>'patientId']],
        'bills'       => ['invoices', ['invoice_date'=>'date','patient_id'=>'patientId','discount'=>'discount']],
        'expenses'    => ['expenses', ['expense_date'=>'date','category'=>'cat','amount'=>'amount']],
        'tickets'     => ['tickets', ['ticket_date'=>'date','from_user'=>'fromUser','patient_id'=>'patientId','doctor_id'=>'doctorId','type'=>'type','status'=>'status']],
    ];
}
// Which roles may WRITE (sync) each collection. Server-side authorization.
function hm_write_roles(): array {
    return [
        'doctors'=>['superadmin','admin'], 'partners'=>['superadmin','admin'], 'tests'=>['superadmin','admin','lab'],
        'patients'=>['superadmin','admin','manager','reception','doctor','nurse','lab'],
        'visits'=>['superadmin','admin','reception','doctor'],
        'reports'=>['superadmin','admin','lab','doctor','reception','patient'],
        'admissions'=>['superadmin','admin','nurse','reception','doctor'],
        'nurseUpdates'=>['superadmin','admin','nurse'],
        'bills'=>['superadmin','admin','manager','reception'],
        'expenses'=>['superadmin','admin','manager'],
        'tickets'=>['superadmin','admin','manager','partner','doctor','nurse','reception','lab','patient'],
        'users'=>['superadmin','admin'], 'center'=>['superadmin','admin'],
    ];
}
function hm_payload_rows(string $table, int $clinicId = 1): array {
    $st = hm_db()->prepare("SELECT payload FROM `$table` WHERE clinic_id=? ORDER BY created_at, id");
    $st->execute([$clinicId]); $rows = $st->fetchAll();
    $out = [];
    foreach ($rows as $r) { $d = json_decode((string)$r['payload'], true); if (is_array($d)) $out[] = $d; }
    return $out;
}
function hm_sync_collection(string $name, array $rows, int $clinicId = 1): void {
    [$table, $cols] = hm_collections()[$name];
    $pdo = hm_db();
    // Data isolation: only this clinic's rows are replaced.
    $pdo->prepare("DELETE FROM `$table` WHERE clinic_id=?")->execute([$clinicId]);
    $colNames = array_merge(['id','clinic_id'], array_keys($cols), ['payload']);
    $sql = "INSERT INTO `$table` (`" . implode('`,`', $colNames) . "`) VALUES (" . implode(',', array_fill(0, count($colNames), '?')) . ")";
    $st = $pdo->prepare($sql);
    foreach ($rows as $row) {
        if (!is_array($row) || empty($row['id'])) continue;
        $vals = [(string)$row['id'], $clinicId];
        foreach ($cols as $col => $key) {
            $v = $row[$key] ?? null;
            if ($col === 'available') $v = !empty($v) ? 1 : 0;
            if (in_array($col, ['age','serial_no'], true)) $v = ($v === '' || $v === null) ? null : (int)$v;
            if (str_ends_with($col, '_date')) $v = $v ?: date('Y-m-d');
            $vals[] = $v;
        }
        $vals[] = json_encode($row, JSON_UNESCAPED_UNICODE);
        $st->execute($vals);
    }
    if ($name === 'visits') hm_sync_appointments($rows, $clinicId);
    if ($name === 'bills') hm_sync_invoice_parts($rows, $clinicId);
    if ($name === 'reports') hm_sync_hardcopy($rows, $clinicId);
}
function hm_sync_appointments(array $visits, int $clinicId = 1): void {
    $pdo = hm_db(); $pdo->prepare('DELETE FROM appointments WHERE clinic_id=?')->execute([$clinicId]);
    $st = $pdo->prepare('INSERT INTO appointments (id,clinic_id,visit_date,patient_id,doctor_id,serial_no,status,payload) VALUES (?,?,?,?,?,?,?,?)');
    foreach ($visits as $v) { if (!empty($v['id'])) $st->execute([$v['id'], $clinicId, $v['date'] ?? date('Y-m-d'), $v['patientId'] ?? null, $v['doctorId'] ?? null, (int)($v['serial'] ?? 0), $v['status'] ?? 'waiting', json_encode($v, JSON_UNESCAPED_UNICODE)]); }
}
function hm_sync_invoice_parts(array $bills, int $clinicId = 1): void {
    $pdo = hm_db();
    $pdo->prepare('DELETE FROM invoice_items WHERE clinic_id=?')->execute([$clinicId]);
    $pdo->prepare('DELETE FROM payments WHERE clinic_id=?')->execute([$clinicId]);
    $si = $pdo->prepare('INSERT INTO invoice_items (clinic_id,invoice_id,item_key,amount) VALUES (?,?,?,?)');
    $sp = $pdo->prepare('INSERT INTO payments (clinic_id,invoice_id,amount,method,paid_when) VALUES (?,?,?,?,?)');
    foreach ($bills as $b) {
        foreach (($b['items'] ?? []) as $k => $amt) $si->execute([$clinicId, $b['id'], $k, (float)$amt]);
        foreach (($b['advances'] ?? []) as $a) $sp->execute([$clinicId, $b['id'], (float)($a['amount'] ?? 0), $a['method'] ?? '', $a['when'] ?? '']);
    }
}
function hm_sync_hardcopy(array $reports, int $clinicId = 1): void {
    $pdo = hm_db(); $pdo->prepare('DELETE FROM hard_copy_requests WHERE clinic_id=?')->execute([$clinicId]);
    $st = $pdo->prepare('INSERT INTO hard_copy_requests (id,clinic_id,report_id,patient_id,status,payload) VALUES (?,?,?,?,?,?)');
    foreach ($reports as $r) {
        if (in_array($r['hardcopy'] ?? '', ['ready','requested','delivered'], true)) {
            $st->execute(['hc' . $clinicId . '_' . $r['id'], $clinicId, $r['id'], $r['patientId'] ?? null, $r['hardcopy'], json_encode($r, JSON_UNESCAPED_UNICODE)]);
        }
    }
}
function hm_full_state(int $clinicId = 1): array {
    $state = [];
    foreach (hm_collections() as $name => $def) $state[$name] = hm_payload_rows($def[0], $clinicId);
    // Only this clinic's users (Super Admin is global, managed in SaaS panel).
    $st = hm_db()->prepare('SELECT * FROM users WHERE clinic_id=? ORDER BY created_at');
    $st->execute([$clinicId]);
    $state['users'] = array_map('hm_user_row', $st->fetchAll());
    $st = hm_db()->prepare("SELECT setting_value FROM settings WHERE clinic_id=? AND setting_key='center'");
    $st->execute([$clinicId]); $c = $st->fetchColumn();
    $clinic = hm_clinic_row($clinicId);
    $state['center'] = $c ? json_decode((string)$c, true) : ['name'=>$clinic['name'] ?? 'City Diagnostic & Clinic','bn'=>'সিটি ডায়াগনস্টিক অ্যান্ড ক্লিনিক','address'=>'Rohanpur, Gomastapur, Chapainawabganj','phone'=>$clinic['phone'] ?? '+880 1707-240307'];
    $state['clinic'] = hm_clinic_public($clinic);
    return $state;
}
