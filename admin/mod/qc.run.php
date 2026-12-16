<?php
// Contract numbers for Qoyod invoices: preview the grouping, or confirm it (main admin only). Confirming gives SC numbers to new
// contracts; invoice records stay exactly as they are. Every save is logged, and qoyod.json is backed up once a day before the first change.
if (!defined('SIGMA_DATA')) exit;
if ($act === 'qc_save' && sg_is_admin()) {
  require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qc-lib.php';
  $clean = function ($a, $re) { $o = []; foreach ((array)$a as $k => $v) if (is_string($k) && is_string($v) && preg_match($re, $k)) $o[$k] = $v; return $o; };
  $QC_POST = ['to' => $clean($_POST['to'] ?? [], '/^[A-Z0-9\-]{2,20}$/'), 'nm' => array_map(fn($v) => sigma_clean($v, 120), $clean($_POST['nm'] ?? [], '/^[a-z0-9]{2,12}$/'))];
  if (($_POST['mode'] ?? '') === 'save') {
    $QD = qy_all(); $first = empty($QD['ctr']); $why = sigma_clean($_POST['why'] ?? '', 200);
    [$ND, $err, $done] = array_pad(qc_save($QD, $QC_POST['to'], $QC_POST['nm'], sg_me()['name'] ?? $who, $why, $today ?? date('Y-m-d')), 3, []);
    if (!$ND) $msg = $err;
    elseif (!$done) { $msg = 'ما فيش تغيير يتحفظ.'; $QC_POST = null; }
    else {
      qy_backup_today(); qy_put($ND); $QC_POST = null;
      $nAll = count(array_filter($ND['ctr'], fn($c) => !empty($c['refs'])));
      sg_audit($first ? 'تأكيد أرقام عقود فواتير قيود' : 'تعديل تقسيم عقود فواتير قيود', count($done) . ' عقد', implode('، ', array_slice($done, 0, 40)) . ($why !== '' ? ' · السبب: ' . $why : ''));
      $msg = $first ? 'تم حفظ أرقام العقود: ' . $nAll . ' عقد، وكل فاتورة مربوطة برقم عقدها. أرقام الفواتير ومبالغها زي ما هي.' : 'تم حفظ التعديل على ' . count($done) . ' عقد. أرقام العقود زي ما هي.';
    }
  }
}
