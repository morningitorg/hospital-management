<?php
// One-time installer: open install.php?key=YOUR_INSTALL_KEY (from config/config.php)
// Creates tables from database/schema.sql and seeds demo users/tests/patients.
// AFTER success: delete this file or rename it. Re-running does not duplicate demo users.
require __DIR__ . '/api/bootstrap.php';
$cfg = hm_config();
if (!hash_equals((string)($cfg['install_key'] ?? ''), (string)($_GET['key'] ?? '')) || str_contains((string)$cfg['install_key'], 'CHANGE_ME')) {
    http_response_code(403); echo 'Forbidden: set a real install_key in config/config.php and open install.php?key=THAT_KEY'; exit;
}
$pdo = hm_db();
$sql = file_get_contents(__DIR__ . '/database/schema.sql');
foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $stmt) {
    if (str_starts_with($stmt, '--') || str_starts_with($stmt, 'SET ')) continue;
    $pdo->exec($stmt);
}
// Migration for DBs installed before forgot-password: ensure table + column.
$pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (id BIGINT AUTO_INCREMENT PRIMARY KEY, user_id VARCHAR(40) NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE, expires_at DATETIME NOT NULL, used_at DATETIME NULL, requested_ip VARCHAR(60) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, KEY idx_pr_user (user_id, created_at), KEY idx_pr_ip (requested_ip, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$hasCol = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='auth_version'")->fetchColumn();
if ($hasCol === 0) $pdo->exec('ALTER TABLE users ADD COLUMN auth_version INT NOT NULL DEFAULT 1');
// SaaS migration for existing DBs (idempotent): clinics tables come from schema.sql;
// add clinic_id everywhere, widen role enum, assign existing data to clinic 1.
$pdo->exec("ALTER TABLE users MODIFY role ENUM('superadmin','admin','manager','partner','doctor','nurse','reception','lab','patient') NOT NULL DEFAULT 'patient'");
$saasTables = ['users','doctors','partners','patients','appointments','visits','tests','lab_reports','hard_copy_requests','beds','admissions','nurse_updates','tickets','invoices','invoice_items','payments','expenses','referrals','settings'];
foreach ($saasTables as $t) {
    $has = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$t' AND COLUMN_NAME='clinic_id'")->fetchColumn();
    if ($has === 0) $pdo->exec($t === 'users' ? "ALTER TABLE users ADD COLUMN clinic_id BIGINT NULL" : "ALTER TABLE `$t` ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1");
}
try { $pdo->exec('ALTER TABLE settings DROP PRIMARY KEY, ADD PRIMARY KEY (clinic_id, setting_key)'); } catch (Throwable $e) {}
try { $pdo->exec('ALTER TABLE appointments DROP INDEX uq_serial_per_doctor_day, ADD UNIQUE KEY uq_serial_per_doctor_day (clinic_id, doctor_id, visit_date, serial_no)'); } catch (Throwable $e) {}
$pdo->prepare("INSERT INTO clinics (id,name,slug,owner,phone,plan_type,monthly_fee,one_time_fee,status,billing_start,next_due_date,paid_until) VALUES (1,'City Diagnostic & Clinic','city-diagnostic','Morning-IT','+880 1707-240307','monthly',3000,50000,'active',CURDATE(),DATE_ADD(CURDATE(),INTERVAL 1 MONTH),DATE_ADD(CURDATE(),INTERVAL 1 MONTH)) ON DUPLICATE KEY UPDATE id=id")->execute();
$pdo->prepare("INSERT INTO clinics (id,name,slug,owner,plan_type,monthly_fee,one_time_fee,status,billing_start,next_due_date,paid_until) VALUES (2,'Demo Paused Clinic','demo-paused','Demo Owner','monthly',3000,50000,'paused',CURDATE(),DATE_SUB(CURDATE(),INTERVAL 1 DAY),DATE_SUB(CURDATE(),INTERVAL 1 DAY)) ON DUPLICATE KEY UPDATE id=id")->execute();
$pdo->exec("UPDATE users SET clinic_id=1 WHERE clinic_id IS NULL AND role<>'superadmin'");
// Super Admin (Josim, global) + paused demo clinic admin: seed if missing, never overwrite.
foreach ([['u0',null,'Super Admin (Josim)','superadmin','super123','superadmin'],
          ['u9',2,'Demo Paused Clinic Admin','clinic2admin','clinic2admin123','admin']] as $su) {
    $st = $pdo->prepare('SELECT id FROM users WHERE username=?'); $st->execute([$su[3]]);
    if (!$st->fetch()) $pdo->prepare('INSERT INTO users (id,clinic_id,name,username,password_hash,role,status) VALUES (?,?,?,?,?,?,?)')
        ->execute([$su[0],$su[1],$su[2],$su[3],password_hash($su[4], PASSWORD_DEFAULT),$su[5],'active']);
}
$st = $pdo->prepare("SELECT setting_value FROM settings WHERE clinic_id=2 AND setting_key='center'"); $st->execute();
if (!$st->fetchColumn()) $pdo->prepare("INSERT INTO settings (clinic_id,setting_key,setting_value) VALUES (2,'center',?)")
    ->execute([json_encode(['name'=>'Demo Paused Clinic','bn'=>'ডেমো ক্লিনিক','address'=>'Demo','phone'=>''], JSON_UNESCAPED_UNICODE)]);
$today = date('Y-m-d'); $yday = date('Y-m-d', strtotime('-1 day'));
$seed = [
 'center'=>['name'=>'City Diagnostic & Clinic','bn'=>'সিটি ডায়াগনস্টিক অ্যান্ড ক্লিনিক','address'=>'Rohanpur, Gomastapur, Chapainawabganj','phone'=>'+880 1707-240307'],
 'doctors'=>[['id'=>'d1','name'=>'Dr. Arif Rahman','spec'=>'Medicine','fee'=>700],['id'=>'d2','name'=>'Dr. Sharmin Akter','spec'=>'Gynecology','fee'=>800],['id'=>'d3','name'=>'Dr. Tanvir Hasan','spec'=>'Orthopedics','fee'=>700]],
 'partners'=>[['id'=>'pa1','name'=>'Partner A','rate'=>10],['id'=>'pa2','name'=>'Partner B','rate'=>8]],
 'patients'=>[
   ['id'=>'p1','name'=>'Md. Rahim Uddin','phone'=>'01710000001','age'=>45,'gender'=>'Male','blood'=>'B+','address'=>'Rohanpur','referredBy'=>'pa1'],
   ['id'=>'p2','name'=>'Fatema Begum','phone'=>'01710000002','age'=>32,'gender'=>'Female','blood'=>'O+','address'=>'Gomastapur','referredBy'=>'pa2'],
   ['id'=>'p3','name'=>'Abdul Karim','phone'=>'01710000003','age'=>58,'gender'=>'Male','blood'=>'A+','address'=>'Chapainawabganj','referredBy'=>''],
   ['id'=>'p4','name'=>'Nasrin Sultana','phone'=>'01710000004','age'=>27,'gender'=>'Female','blood'=>'AB+','address'=>'Rohanpur','referredBy'=>'pa1']],
 'visits'=>[
   ['id'=>'v1','date'=>$today,'patientId'=>'p1','doctorId'=>'d1','serial'=>1,'problem'=>'Fever and weakness','diagnosis'=>'Viral fever under observation','prescription'=>'Paracetamol 500 mg - 1+1+1 after food, 3 days; ORS as needed','followUp'=>date('Y-m-d',strtotime('+3 days')),'status'=>'checked','fee'=>700],
   ['id'=>'v2','date'=>$today,'patientId'=>'p2','doctorId'=>'d2','serial'=>1,'problem'=>'Pregnancy checkup','diagnosis'=>'Routine antenatal checkup','prescription'=>'Folic acid 5 mg - 0+0+1, 30 days','followUp'=>date('Y-m-d',strtotime('+14 days')),'status'=>'checked','fee'=>800],
   ['id'=>'v3','date'=>$today,'patientId'=>'p3','doctorId'=>'d1','serial'=>2,'problem'=>'Back pain','diagnosis'=>'','prescription'=>'','followUp'=>'','status'=>'waiting','fee'=>700]],
 'reports'=>[
   ['id'=>'r1','date'=>$today,'patientId'=>'p1','testId'=>'t1','result'=>'WBC 9.8','remark'=>'Within range','status'=>'ready','hardcopy'=>'ready','doctorId'=>'d1'],
   ['id'=>'r2','date'=>$today,'patientId'=>'p1','testId'=>'t9','result'=>'','remark'=>'','status'=>'pending','hardcopy'=>'not-ready','doctorId'=>'d1'],
   ['id'=>'r3','date'=>$yday,'patientId'=>'p2','testId'=>'t21','result'=>'Single live pregnancy','remark'=>'Follow doctor advice','status'=>'delivered','hardcopy'=>'delivered','doctorId'=>'d2']],
 'admissions'=>[
   ['id'=>'a1','patientId'=>'p1','bed'=>'Bed 01','cabin'=>'','nurseId'=>'n1','doctorId'=>'d1','condition'=>'Stable, fever decreasing','care'=>'Saline 500 ml running; injection given; BP check every 4 hours'],
   ['id'=>'a2','patientId'=>'p4','bed'=>'','cabin'=>'Cabin 02','nurseId'=>'n1','doctorId'=>'d2','condition'=>'Observation','care'=>'Oral medicine on time; temperature chart; dressing check']],
 'nurseUpdates'=>[['id'=>'nu1','date'=>$today,'nurseId'=>'n1','patientId'=>'p1','shift'=>'Morning','vitals'=>'BP 120/80, Temp 99F, Pulse 82, SpO2 98%','task'=>'Medicine and saline checked','note'=>'Patient stable']],
 'bills'=>[
   ['id'=>'b1','date'=>$today,'patientId'=>'p1','items'=>['test'=>1000,'medicineInjection'=>350,'medicineBought'=>600,'bed'=>800,'aya'=>300,'nurseCost'=>200,'doctorCost'=>700,'other'=>0],'discount'=>300,'advances'=>[['amount'=>1500,'method'=>'Cash','when'=>$today.' 10:30 AM'],['amount'=>500,'method'=>'bKash','when'=>$today.' 01:15 PM']]],
   ['id'=>'b2','date'=>$today,'patientId'=>'p2','items'=>['test'=>1000,'medicineInjection'=>0,'medicineBought'=>250,'bed'=>0,'aya'=>0,'nurseCost'=>0,'doctorCost'=>800,'other'=>0],'discount'=>200,'advances'=>[['amount'=>1850,'method'=>'Cash','when'=>$today.' 11:00 AM']]]],
 'expenses'=>[['id'=>'e1','date'=>$today,'cat'=>'Reagent / Chemical','amount'=>2200,'note'=>'Lab reagent'],['id'=>'e2','date'=>$today,'cat'=>'Staff Food','amount'=>600,'note'=>'Duty staff'],['id'=>'e3','date'=>$yday,'cat'=>'Electricity','amount'=>1800,'note'=>'Utility']],
 'tickets'=>[
   ['id'=>'tk1','date'=>$today,'fromUser'=>'patient','fromName'=>'Md. Rahim Uddin','patientId'=>'p1','doctorId'=>'d1','type'=>'Emergency','subject'=>'Fever increased at night','body'=>'Please advise what to do now.','status'=>'open','reply'=>''],
   ['id'=>'tk2','date'=>$today,'fromUser'=>'nurse','fromName'=>'Nurse Rina','patientId'=>'','doctorId'=>'','type'=>'Complaint','subject'=>'Bed 03 fan not working','body'=>'Maintenance requested.','status'=>'open','reply'=>'']],
];
$tests = [['CBC',400,'4.0-11.0'],['Hemoglobin (Hb)',250,'12-16 g/dL'],['ESR',200,'0-20'],['Blood Sugar (FBS)',200,'3.9-5.5'],['Blood Sugar (RBS)',200,'<7.8'],['HbA1c',900,'<5.7%'],['Lipid Profile',1000,'See report'],['Liver Function Test (LFT)',1200,'See report'],['Kidney Function / Creatinine',600,'0.6-1.3'],['Dengue NS1',700,'Negative'],['Widal Test (Typhoid)',500,'Negative'],['HBsAg',600,'Negative'],['Anti-HCV',800,'Negative'],['TSH',700,'0.4-4.2'],['Urine R/E',300,'Normal'],['Stool R/E',300,'Normal'],['ECG',500,'Normal'],['X-Ray Chest P/A',700,'Normal'],['X-Ray Spine',900,'Normal'],['Ultrasonogram Abdomen',1200,'Normal'],['Ultrasonogram Pregnancy',1000,'See report'],['Ultrasonogram KUB',1100,'Normal'],['Echocardiogram',2500,'Normal'],['Blood Grouping',250,'-'],['Serum Electrolytes',900,'See report'],['CRP',700,'<6']];
$seed['tests'] = [];
foreach ($tests as $i => $t) $seed['tests'][] = ['id'=>'t'.($i+1),'name'=>$t[0],'price'=>$t[1],'ref'=>$t[2],'available'=>$i<22];

$exists = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE username='admin'")->fetchColumn(); // superadmin may already be seeded above
if ($exists === 0) {
    $pdo->beginTransaction();
    foreach (hm_collections() as $name => $def) if (isset($seed[$name])) hm_sync_collection($name, $seed[$name], 1);
    $pdo->prepare("INSERT INTO settings (clinic_id,setting_key,setting_value) VALUES (1,'center',?)")->execute([json_encode($seed['center'], JSON_UNESCAPED_UNICODE)]);
    $pdo->prepare("INSERT INTO clinic_payments (clinic_id,amount,method,pay_date,period,note) VALUES (1,3000,'Cash',CURDATE(),'monthly','First monthly SaaS payment (demo seed)')")->execute();
    // Clinic 2 gets its own copy of the test catalog (clinic-unique ids).
    $c2tests = []; foreach ($seed['tests'] as $t) { $t['id'] = 'c2_' . $t['id']; $c2tests[] = $t; }
    hm_sync_collection('tests', $c2tests, 2);
    $demo = [
      ['u1','System Admin','admin','admin123','admin',null,null,null,null],
      ['u2','Dr. Arif Rahman','doctor','doctor123','doctor','d1',null,null,null],
      ['u3','Nurse Rina','nurse','nurse123','nurse',null,'n1',null,null],
      ['u4','Reception Desk','reception','reception123','reception',null,null,null,null],
      ['u5','Lab Technologist','lab','lab123','lab',null,null,null,null],
      ['u6','Partner A','partner','partner123','partner',null,null,'pa1',null],
      ['u7','Md. Rahim Uddin','patient','patient123','patient',null,null,null,'p1'],
      ['u8','Clinic Manager','manager','manager123','manager',null,null,null,null],
    ];
    $st = $pdo->prepare('INSERT INTO users (id,clinic_id,name,username,password_hash,role,status,doctor_id,nurse_id,partner_id,patient_id) VALUES (?,1,?,?,?,?,?,?,?,?,?)');
    foreach ($demo as $d) $st->execute([$d[0],$d[1],$d[2],password_hash($d[3], PASSWORD_DEFAULT),$d[4],'active',$d[5],$d[6],$d[7],$d[8]]);
    // beds mirror of admissions
    foreach ($seed['admissions'] as $a) $pdo->prepare('INSERT INTO beds (id,bed,cabin,patient_id,nurse_id,doctor_id,payload) VALUES (?,?,?,?,?,?,?)')
        ->execute([$a['id'],$a['bed'],$a['cabin'],$a['patientId'],$a['nurseId'],$a['doctorId'],json_encode($a, JSON_UNESCAPED_UNICODE)]);
    $pdo->commit();
    echo '<h2>Install complete ✅</h2><p>Tables created, demo users/tests/patients seeded.</p>';
} else {
    echo '<h2>Already installed</h2><p>Users table is not empty; seed skipped.</p>';
}
echo '<p><b>Now delete install.php</b> (or rename it), then open <a href="/">the software</a> and login: '
   . '<b>superadmin / super123</b> (SaaS Super Admin, change password now), admin / admin123 (Clinic 1). '
   . 'clinic2admin / clinic2admin123 is the paused demo clinic and must be blocked at login.</p>';
