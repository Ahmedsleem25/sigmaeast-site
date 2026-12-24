<?php
if (!defined('SIGMA_DATA')) exit;
// scan of an old contract or receipt: admin only
if ($_GET['file'] === 'lg' && sg_sees_money()) {
  require_once __DIR__ . '/../../api/legacy-lib.php';
  $k = ($_GET['k'] ?? '') === 'pay' ? 'pay' : 'ctr'; $r = lg_all()[$k][preg_replace('/[^a-f0-9]/', '', $_GET['id'] ?? '')] ?? null;
  if (!empty($r['file'])) { sg_audit('فتح ملف من الفواتير والسندات', $k === 'ctr' ? 'عقد ' . ($r['no'] ?: $r['eq']) : 'دفعة ' . $r['date'], $r['file']['o']); files_send($r['file']['n'], $r['file']['o']); }
}
