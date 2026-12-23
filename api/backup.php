<?php
require __DIR__ . '/bootstrap.php';
$u = hm_require_login(); hm_require_role($u, ['superadmin','admin']); $cid = hm_effective_clinic_id($u);
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Disposition: attachment; filename="hospital-backup-' . date('Y-m-d') . '.json"');
    hm_json(hm_full_state($cid)); // this clinic only, users without password hashes
}
$body = hm_body(); hm_csrf_check($body);
$state = $body['state'] ?? $body;
if (!is_array($state) || !isset($state['patients'], $state['users'])) hm_fail(422, 'Invalid backup');
$pdo = hm_db(); $pdo->beginTransaction();
try {
    foreach (hm_collections() as $name => $def) if (isset($state[$name]) && is_array($state[$name])) hm_sync_collection($name, $state[$name], $cid);
    if (isset($state['center'])) $pdo->prepare("INSERT INTO settings (clinic_id,setting_key,setting_value) VALUES (?,'center',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute([$cid, json_encode($state['center'], JSON_UNESCAPED_UNICODE)]);
    $pdo->commit();
} catch (Throwable $e) { $pdo->rollBack(); hm_fail(500, $e->getMessage()); }
hm_json(['ok'=>true]);
