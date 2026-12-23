<?php
// Generic CRUD: api/resource.php?collection=patients  (GET list, POST create/update, DELETE ?id=)
// Role rules come from hm_write_roles(); reads require login, patient reads are own-only.
require __DIR__ . '/bootstrap.php';
$u = hm_require_login();
$collection = $_GET['collection'] ?? '';
$cols = hm_collections();
if (!isset($cols[$collection])) hm_fail(404, 'Unknown collection');
$table = $cols[$collection][0]; $cid = hm_effective_clinic_id($u);
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = hm_payload_rows($table, $cid);
    if ($u['role'] === 'patient') $rows = array_values(array_filter($rows, fn($r)=>($r['patientId']??$r['id']??null)===$u['patient_id']));
    hm_json(['ok'=>true,'rows'=>$rows]);
}
$body = hm_body(); hm_csrf_check($body);
if (!in_array($u['role'], hm_write_roles()[$collection] ?? [], true)) hm_fail(403, 'Not allowed for your role');
$rows = hm_payload_rows($table, $cid);
if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    $id = $_GET['id'] ?? ($body['id'] ?? '');
    $rows = array_values(array_filter($rows, fn($r)=>($r['id']??null)!==$id));
} else {
    $row = $body['row'] ?? null;
    if (!is_array($row)) hm_fail(422, 'Missing row');
    if (empty($row['id'])) $row['id'] = hm_uid(substr($collection,0,2));
    $found = false;
    foreach ($rows as &$r) if (($r['id']??null)===$row['id']) { $r = $row; $found = true; }
    if (!$found) $rows[] = $row;
}
$pdo = hm_db(); $pdo->beginTransaction();
try { hm_sync_collection($collection, $rows, $cid); $pdo->commit(); }
catch (Throwable $e) { $pdo->rollBack(); hm_fail(500, $e->getMessage()); }
hm_json(['ok'=>true,'rows'=>$rows]);
