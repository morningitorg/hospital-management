<?php
// SaaS Super Admin multi-clinic control.
// GET  api/saas.php?action=clinics   public: active clinics for patient signup
// GET  api/saas.php?action=dashboard superadmin: clinics + payments + SaaS stats
// POST api/saas.php?action=create|update|pay|pause|activate|delete|switch (superadmin, CSRF)
require __DIR__ . '/bootstrap.php';
$action = $_GET['action'] ?? '';

function hm_slugify(string $s): string {
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
    return $s !== '' ? substr($s, 0, 60) : 'clinic-' . bin2hex(random_bytes(3));
}
function hm_seed_clinic_tests(PDO $pdo, int $clinicId): void {
    // Copy clinic 1 test catalog (or built-in names) with clinic-unique ids.
    $rows = [];
    try { $rows = hm_payload_rows('tests', 1); } catch (Throwable $e) { $rows = []; }
    if ($rows) {
        $copy = [];
        foreach ($rows as $t) { $t['id'] = 'c' . $clinicId . '_' . $t['id']; $copy[] = $t; }
        hm_sync_collection('tests', $copy, $clinicId);
    }
    foreach (['doctors','partners'] as $coll) {
        try { $src = hm_payload_rows($coll, 1); } catch (Throwable $e) { $src = []; }
        $copy = [];
        foreach ($src as $r) { $r['id'] = 'c' . $clinicId . '_' . $r['id']; $copy[] = $r; }
        if ($copy) hm_sync_collection($coll, $copy, $clinicId);
    }
}

if ($action === 'clinics') {
    $out = [];
    try {
        foreach (hm_db()->query('SELECT * FROM clinics ORDER BY id')->fetchAll() as $c) {
            if (hm_clinic_computed_status($c) === 'active')
                $out[] = ['id'=>(int)$c['id'],'name'=>$c['name'],'slug'=>$c['slug']];
        }
    } catch (Throwable $e) { /* pre-SaaS DB */ }
    if (!$out) $out[] = ['id'=>1,'name'=>'City Diagnostic & Clinic','slug'=>'city-diagnostic'];
    hm_json(['ok'=>true,'clinics'=>$out]);
}

$u = hm_require_login(); // superadmin bypasses clinic pause inside
hm_require_role($u, ['superadmin']);
$pdo = hm_db();

if ($action === 'dashboard') {
    $clinics = [];
    foreach ($pdo->query('SELECT * FROM clinics ORDER BY id')->fetchAll() as $c) {
        $pub = hm_clinic_public($c);
        $st = $pdo->prepare('SELECT COUNT(*) FROM users WHERE clinic_id=?'); $st->execute([$c['id']]);
        $pub['userCount'] = (int)$st->fetchColumn();
        $st = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM clinic_payments WHERE clinic_id=?'); $st->execute([$c['id']]);
        $pub['totalPaid'] = (float)$st->fetchColumn();
        $clinics[] = $pub;
    }
    $payments = $pdo->query('SELECT cp.*, c.name AS clinic_name FROM clinic_payments cp JOIN clinics c ON c.id=cp.clinic_id ORDER BY cp.pay_date DESC, cp.id DESC LIMIT 100')->fetchAll();
    $monthIncome = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM clinic_payments WHERE DATE_FORMAT(pay_date,'%Y-%m')=DATE_FORMAT(CURDATE(),'%Y-%m')")->fetchColumn();
    $due = array_values(array_filter($clinics, fn($c)=>$c['planType'] !== 'permanent' && ($c['computedStatus'] !== 'active' || ($c['paidUntil'] && $c['paidUntil'] <= date('Y-m-d', strtotime('+7 days'))))));
    hm_session();
    hm_json(['ok'=>true,'clinics'=>$clinics,'payments'=>$payments,'switchClinicId'=>hm_effective_clinic_id($u),
      'stats'=>['totalClinics'=>count($clinics),'active'=>count(array_filter($clinics, fn($c)=>$c['computedStatus']==='active')),
        'paused'=>count(array_filter($clinics, fn($c)=>$c['computedStatus']==='paused')),
        'expired'=>count(array_filter($clinics, fn($c)=>$c['computedStatus']==='expired')),
        'permanent'=>count(array_filter($clinics, fn($c)=>$c['planType']==='permanent')),
        'monthIncome'=>$monthIncome,'dueCount'=>count($due)],'due'=>$due,'csrf'=>$_SESSION['csrf']]);
}

$body = hm_body(); hm_csrf_check($body);
$id = (int)($body['id'] ?? 0);

if ($action === 'switch') {
    $c = hm_clinic_row($id); if (!$c) hm_fail(404, 'Clinic not found');
    hm_session(); $_SESSION['switch_clinic_id'] = $id;
    hm_json(['ok'=>true,'clinic'=>hm_clinic_public($c)]);
}
if ($action === 'create') {
    $name = trim((string)($body['name'] ?? ''));
    $adminUser = trim((string)($body['adminUsername'] ?? ''));
    $adminPass = (string)($body['adminPassword'] ?? '');
    $plan = in_array($body['planType'] ?? '', ['monthly','permanent','trial'], true) ? $body['planType'] : 'monthly';
    if ($name === '' || !preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $adminUser) || strlen($adminPass) < 6)
        hm_fail(422, 'Clinic name, valid admin User ID and password (min 6) required');
    $st = $pdo->prepare('SELECT id FROM users WHERE username=?'); $st->execute([$adminUser]);
    if ($st->fetch()) hm_fail(409, 'Admin User ID already exists (User IDs are unique across all clinics)');
    $slug = hm_slugify((string)($body['slug'] ?? $name));
    $st = $pdo->prepare('SELECT id FROM clinics WHERE slug=?'); $st->execute([$slug]);
    if ($st->fetch()) $slug .= '-' . bin2hex(random_bytes(2));
    $monthly = (float)($body['monthlyFee'] ?? 0); $oneTime = (float)($body['oneTimeFee'] ?? 0);
    $today = date('Y-m-d');
    $paidUntil = $plan === 'permanent' ? null : date('Y-m-d', strtotime($plan === 'trial' ? '+14 days' : '+1 month'));
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO clinics (name,slug,owner,phone,email,plan_type,monthly_fee,one_time_fee,status,billing_start,next_due_date,paid_until) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$name,$slug,trim((string)($body['owner'] ?? '')),trim((string)($body['phone'] ?? '')),
              trim((string)($body['email'] ?? '')) ?: null,$plan,$monthly,$oneTime,'active',$today,$paidUntil,$paidUntil]);
        $cid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO users (id,clinic_id,name,username,email,password_hash,role,status) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([hm_uid('u'),$cid,trim((string)($body['adminName'] ?? $name . ' Admin')),$adminUser,
              trim((string)($body['email'] ?? '')) ?: null,password_hash($adminPass, PASSWORD_DEFAULT),'admin','active']);
        $center = ['name'=>$name,'bn'=>$name,'address'=>trim((string)($body['address'] ?? '')),'phone'=>trim((string)($body['phone'] ?? ''))];
        $pdo->prepare("INSERT INTO settings (clinic_id,setting_key,setting_value) VALUES (?,'center',?)")
            ->execute([$cid, json_encode($center, JSON_UNESCAPED_UNICODE)]);
        hm_seed_clinic_tests($pdo, $cid);
        if ($plan === 'permanent' && $oneTime > 0)
            $pdo->prepare('INSERT INTO clinic_payments (clinic_id,amount,method,pay_date,period,note) VALUES (?,?,?,?,?,?)')
                ->execute([$cid,$oneTime,(string)($body['method'] ?? 'Cash'),$today,'permanent','One-time permanent access payment']);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); hm_fail(500, $e->getMessage()); }
    hm_json(['ok'=>true,'clinic'=>hm_clinic_public(hm_clinic_row($cid))]);
}
$c = hm_clinic_row($id); if (!$c) hm_fail(404, 'Clinic not found');
if ($action === 'update') {
    $plan = in_array($body['planType'] ?? '', ['monthly','permanent','trial'], true) ? $body['planType'] : $c['plan_type'];
    $paidUntil = $plan === 'permanent' ? null : ((($body['paidUntil'] ?? '') ?: $c['paid_until']) ?: date('Y-m-d', strtotime('+1 month')));
    $pdo->prepare('UPDATE clinics SET name=?,owner=?,phone=?,email=?,plan_type=?,monthly_fee=?,one_time_fee=?,paid_until=?,next_due_date=? WHERE id=?')
        ->execute([trim((string)($body['name'] ?? $c['name'])),trim((string)($body['owner'] ?? $c['owner'])),
          trim((string)($body['phone'] ?? $c['phone'])),trim((string)($body['email'] ?? $c['email'])) ?: null,$plan,
          (float)($body['monthlyFee'] ?? $c['monthly_fee']),(float)($body['oneTimeFee'] ?? $c['one_time_fee']),
          $paidUntil,$paidUntil,$id]);
    hm_json(['ok'=>true,'clinic'=>hm_clinic_public(hm_clinic_row($id))]);
}
if ($action === 'pay') {
    $permanent = !empty($body['permanent']) || ($c['plan_type'] === 'permanent');
    $amount = (float)($body['amount'] ?? ($permanent ? $c['one_time_fee'] : $c['monthly_fee']));
    if ($amount < 0) hm_fail(422, 'Amount required');
    $today = date('Y-m-d'); $pdo->beginTransaction();
    try {
        if ($permanent) {
            $pdo->prepare("UPDATE clinics SET plan_type='permanent',status='active',paid_until=NULL,next_due_date=NULL WHERE id=?")->execute([$id]);
            $period = 'permanent';
        } else {
            $base = ($c['paid_until'] && $c['paid_until'] > $today) ? $c['paid_until'] : $today;
            $until = date('Y-m-d', strtotime($base . ' +1 month'));
            $pdo->prepare("UPDATE clinics SET plan_type='monthly',status='active',paid_until=?,next_due_date=? WHERE id=?")->execute([$until,$until,$id]);
            $period = $today . ' to ' . $until;
        }
        $pdo->prepare('INSERT INTO clinic_payments (clinic_id,amount,method,pay_date,period,note) VALUES (?,?,?,?,?,?)')
            ->execute([$id,$amount,(string)($body['method'] ?? 'Cash'),$today,$period,trim((string)($body['note'] ?? ''))]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); hm_fail(500, $e->getMessage()); }
    hm_json(['ok'=>true,'clinic'=>hm_clinic_public(hm_clinic_row($id))]);
}
if ($action === 'pause') { $pdo->prepare("UPDATE clinics SET status='paused' WHERE id=?")->execute([$id]); hm_json(['ok'=>true,'clinic'=>hm_clinic_public(hm_clinic_row($id))]); }
if ($action === 'activate') { $pdo->prepare("UPDATE clinics SET status='active' WHERE id=?")->execute([$id]); hm_json(['ok'=>true,'clinic'=>hm_clinic_public(hm_clinic_row($id))]); }
if ($action === 'delete') {
    if (($body['confirmSlug'] ?? '') !== $c['slug']) hm_fail(422, 'Type the clinic slug to confirm delete');
    $pdo->beginTransaction();
    try {
        foreach (['doctors','partners','patients','tests','visits','lab_reports','admissions','nurse_updates','invoices','expenses','tickets','appointments','beds','hard_copy_requests','invoice_items','payments','referrals','settings'] as $t)
            $pdo->prepare("DELETE FROM `$t` WHERE clinic_id=?")->execute([$id]);
        $pdo->prepare('DELETE FROM users WHERE clinic_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM clinic_payments WHERE clinic_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM clinics WHERE id=?')->execute([$id]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); hm_fail(500, $e->getMessage()); }
    hm_json(['ok'=>true]);
}
hm_fail(404, 'Unknown action');
