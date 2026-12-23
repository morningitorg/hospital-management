<?php
require __DIR__ . '/bootstrap.php';
$u = hm_require_login();
hm_require_role($u, ['superadmin','admin','manager','partner','reception']);
$date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) hm_fail(422, 'Bad date');
$s = hm_full_state(hm_effective_clinic_id($u));
$paid = fn($b)=>array_sum(array_column($b['advances'] ?? [], 'amount'));
$total = fn($b)=>array_sum($b['items'] ?? []) - (float)($b['discount'] ?? 0);
$bills = array_filter($s['bills'], fn($b)=>($b['date']??null)===$date);
$income = array_sum(array_map($paid, $bills));
$expense = array_sum(array_column(array_filter($s['expenses'], fn($e)=>($e['date']??null)===$date), 'amount'));
hm_json(['ok'=>true,'date'=>$date,'income'=>$income,'expense'=>$expense,'profit'=>$income-$expense,
  'patients_today'=>count(array_filter($s['visits'], fn($v)=>($v['date']??null)===$date)),
  'pending_reports'=>count(array_filter($s['reports'], fn($r)=>($r['status']??null)==='pending')),
  'open_tickets'=>count(array_filter($s['tickets'], fn($t)=>($t['status']??null)==='open')),
  'total_due'=>array_sum(array_map(fn($b)=>max(0,$total($b)-$paid($b)), $s['bills']))]);
