<?php
require __DIR__ . '/bootstrap.php';
$u = hm_require_login();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $cid = hm_effective_clinic_id($u); $s = hm_full_state($cid); $role = $u['role'];
    // Server-side visibility filtering.
    if ($role === 'patient') {
        $pid = $u['patient_id'];
        $s['patients'] = array_values(array_filter($s['patients'], fn($p)=>$p['id']===$pid));
        foreach (['visits','reports','bills','admissions','nurseUpdates'] as $k)
            $s[$k] = array_values(array_filter($s[$k], fn($r)=>($r['patientId']??null)===$pid));
        $s['tickets'] = array_values(array_filter($s['tickets'], fn($t)=>($t['fromUser']??null)===$u['username']));
        $s['expenses'] = []; $s['partners'] = [];
        $s['users'] = [hm_user_row($u)];
    } elseif ($role === 'doctor') {
        $s['expenses'] = [];
        $s['tickets'] = array_values(array_filter($s['tickets'], fn($t)=>($t['doctorId']??null)===$u['doctor_id'] || ($t['fromUser']??null)===$u['username']));
        $s['users'] = [hm_user_row($u)];
    } elseif ($role === 'partner') {
        $s['partners'] = array_values(array_filter($s['partners'], fn($p)=>$p['id']===$u['partner_id']));
        $mine = array_column(array_filter($s['patients'], fn($p)=>($p['referredBy']??null)===$u['partner_id']), 'id');
        $s['patients'] = array_values(array_filter($s['patients'], fn($p)=>in_array($p['id'],$mine,true)));
        $s['bills'] = array_values(array_filter($s['bills'], fn($b)=>in_array($b['patientId']??null,$mine,true)));
        $s['users'] = [hm_user_row($u)];
    } elseif (!in_array($role, ['admin','superadmin'], true)) {
        $s['users'] = [hm_user_row($u)];
    }
    hm_session();
    hm_json(['ok'=>true,'state'=>$s,'user'=>hm_user_row($u),'csrf'=>$_SESSION['csrf']]);
}
// POST: sync only collections this role may write.
$body = hm_body(); hm_csrf_check($body);
$state = $body['state'] ?? null;
if (!is_array($state)) hm_fail(422, 'Missing state');
$write = hm_write_roles(); $pdo = hm_db(); $cid = hm_effective_clinic_id($u);
$pdo->beginTransaction();
try {
    foreach (hm_collections() as $name => $def) {
        if (!isset($state[$name]) || !is_array($state[$name])) continue;
        if (!in_array($u['role'], $write[$name] ?? [], true)) continue; // silently keep server data
        $rows = $state[$name];
        if ($u['role'] === 'patient' && $name === 'tickets') {
            // Patient may only add own tickets; keep everyone else's.
            $existing = hm_payload_rows('tickets', $cid);
            $others = array_filter($existing, fn($t)=>($t['fromUser']??null)!==$u['username']);
            $mine = array_filter($rows, fn($t)=>($t['fromUser']??null)===$u['username']);
            $rows = array_values(array_merge($others, $mine));
        }
        if ($u['role'] === 'patient' && $name === 'reports') {
            // Patient may only request hard copy of own reports.
            $existing = hm_payload_rows('lab_reports', $cid);
            foreach ($existing as &$r) {
                foreach ($rows as $nr) {
                    if (($nr['id']??null)===$r['id'] && ($r['patientId']??null)===$u['patient_id']
                        && in_array($nr['hardcopy']??'', ['requested','ready'], true)) $r['hardcopy'] = $nr['hardcopy'];
                }
            }
            $rows = $existing;
        }
        hm_sync_collection($name, $rows, $cid);
    }
    if (in_array($u['role'], ['admin','superadmin'], true) && isset($state['center']) && is_array($state['center'])) {
        $pdo->prepare("INSERT INTO settings (clinic_id,setting_key,setting_value) VALUES (?,'center',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")
            ->execute([$cid, json_encode($state['center'], JSON_UNESCAPED_UNICODE)]);
    }
    if (in_array($u['role'], ['admin','superadmin'], true) && isset($state['users']) && is_array($state['users'])) {
        $keep = [];
        foreach ($state['users'] as $nu) {
            if (empty($nu['username'])) continue;
            $id = $nu['id'] ?? hm_uid('u'); $keep[] = $id;
            $hash = null;
            if (!empty($nu['pass']) && strlen((string)$nu['pass']) >= 6) $hash = password_hash((string)$nu['pass'], PASSWORD_DEFAULT);
            if (($nu['role'] ?? '') === 'superadmin') continue; // clinic admin cannot create Super Admin
            $st = $pdo->prepare('SELECT id,password_hash,clinic_id,role FROM users WHERE id=?'); $st->execute([$id]); $old = $st->fetch();
            if ($old && ((int)($old['clinic_id'] ?? 1) !== $cid || $old['role'] === 'superadmin')) { $keep = array_diff($keep, [$id]); continue; }
            if ($old) {
                $email = trim((string)($nu['email'] ?? ''));
                $pdo->prepare('UPDATE users SET name=?,username=?,email=?,role=?,status=?,doctor_id=?,nurse_id=?,partner_id=?,patient_id=?,password_hash=? WHERE id=?')
                    ->execute([$nu['name']??$nu['username'],$nu['username'],($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) ? $email : null,$nu['role']??'patient',$nu['status']??'active',
                        $nu['doctorId']??null,$nu['nurseId']??null,$nu['partnerId']??null,$nu['patientId']??null,
                        $hash ?: $old['password_hash'],$id]);
            } else {
                $email = trim((string)($nu['email'] ?? ''));
                $pdo->prepare('INSERT INTO users (id,clinic_id,name,username,email,password_hash,role,status,doctor_id,nurse_id,partner_id,patient_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$id,$cid,$nu['name']??$nu['username'],$nu['username'],($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) ? $email : null,$hash,$nu['role']??'patient',$nu['status']??'active',
                        $nu['doctorId']??null,$nu['nurseId']??null,$nu['partnerId']??null,$nu['patientId']??null]);
            }
        }
        if ($keep) {
            $in = implode(',', array_fill(0, count($keep), '?'));
            // Only this clinic's non-superadmin users can be removed here.
            $pdo->prepare("DELETE FROM users WHERE clinic_id=? AND role<>'superadmin' AND id NOT IN ($in)")
                ->execute(array_merge([$cid], $keep));
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    hm_fail(500, 'Save failed: ' . $e->getMessage());
}
hm_json(['ok'=>true]);
