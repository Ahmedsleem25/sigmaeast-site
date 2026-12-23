<?php
// Qoyod: the main admin uploads the export file (the same layout as the first one) and its customers, invoices, receipts and credit notes come in.
if (!defined('SIGMA_DATA')) exit;
if ($act === 'qy_import' && sg_is_admin()) {
  require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qy-lib.php';
  $up = $_FILES['file'] ?? null;
  if (!is_array($up) || ($up['error'] ?? 4) !== 0) $msg = 'اختر ملف قيود أولاً.';
  elseif ($up['size'] > 5 * 1024 * 1024) $msg = 'الملف أكبر من 5 ميجابايت.';
  elseif (!preg_match('/\.(md|txt)$/i', $up['name'] ?? '')) $msg = 'يجب أن يكون الملف بنفس شكل ملف قيود الأصلي (.md).';
  else {
    $P = qy_parse(file_get_contents($up['tmp_name']));
    if (!$P['inv'] && !$P['cus']) $msg = 'لم نجد في الملف جدول عملاء ولا جدول فواتير بعناوين ملف قيود نفسها.';
    else {
      $cls = crm_clients(); $before = count($cls);
      [$QD, $n] = qy_import($P, sg_me()['name'] ?? $who, $cls, $up['name']);
      if (count($cls) !== $before) crm_clients_put($cls);
      qy_put($QD);
      sg_audit('رفع ملف قيود', $up['name'], $n['inv_new'] . ' فاتورة جديدة، ' . $n['inv_upd'] . ' محدثة، ' . $n['cl_new'] . ' عميل جديد');
      $msg = 'تم إدخال ملف قيود: ' . $n['inv_new'] . ' فاتورة جديدة، ' . $n['inv_upd'] . ' فاتورة حُدّثت، ' . (!empty($n['paid_sync']) ? $n['paid_sync'] . ' فاتورة معدّلة يدوياً حُدّث سدادها من قيود، ' : '') . $n['rcpt'] . ' سند قبض، ' . $n['crn'] . ' إشعار دائن، ' . $n['cl_new'] . ' عميل جديد.' . ($n['kept'] ? ' ' . $n['kept'] . ' عُدّلت يدوياً من قبل فتركناها كما هي.' : '') . ($n['skip'] ? ' ' . $n['skip'] . ' سطر لم يُقرأ.' : '');
    }
  }
}

// Editing one Qoyod invoice, receipt or credit note by hand: main admin only, with a reason; the number stays, old values stay in its history.
if ($act === 'qy_edit' && sg_is_admin()) {
  require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qy-lib.php';
  $kind = (string)($_POST['kind'] ?? ''); $ref = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_POST['oref'] ?? ($_POST['ref'] ?? ''))));
  $QD = qy_all();
  if (!isset(QY_EDIT[$kind]) || !isset($QD[$kind][$ref])) $msg = 'المستند غير موجود.';
  else {
    [$rec, $ch] = qy_edit_apply($QD[$kind][$ref], $kind, $_POST, sg_me()['name'] ?? $who, $_POST['why'] ?? '');
    if (!$rec) $msg = $ch;
    else {
      $nref = $rec['ref']; $rec['ref'] = $ref; $QD[$kind][$ref] = $rec; $QD2 = $QD;
      if ($nref !== $ref) { [$QD2, $rerr] = qy_rename($QD, $kind, $ref, $nref); if (!$QD2) $msg = $rerr; }
    }
    if ($rec && $QD2) {
      qy_backup_today(); $QD = $QD2; qy_put($QD); $ref = $nref;
      $lb = array_map(fn($k) => QY_EDIT[$kind][$k] ?? $k, $ch);
      sg_audit('تعديل ' . QY_KINDS[$kind] . ' من قيود', $ref, implode('، ', $lb) . (sigma_clean($_POST['why'] ?? '', 200) !== '' ? ' · السبب: ' . sigma_clean($_POST['why'] ?? '', 200) : ''));
      $msg = 'تم تعديل ' . QY_KINDS[$kind] . ' ' . $ref . ': ' . implode('، ', $lb) . '. القيم السابقة للتعديل محفوظة في سجل التعديلات.';
    }
  }
}
if ($act === 'qy_del' && sg_is_admin()) {
  require_once __DIR__ . '/../../api/qy-lib.php';
  $kind = (string)($_POST['kind'] ?? ''); $ref = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_POST['oref'] ?? ''))); $QD = qy_all();
  if (!isset(QY_KINDS[$kind])) $msg = 'المستند غير موجود.';
  else { [$ND, $err] = qy_delete($QD, $kind, $ref, sg_me()['name'] ?? $who, (string)($_POST['why'] ?? ''));
    if (!$ND) $msg = $err;
    else { qy_backup_today(); qy_put($ND); sg_audit('حذف ' . QY_KINDS[$kind] . ' من قيود', $ref, (sigma_clean($_POST['why'] ?? '', 200) !== '' ? 'السبب: ' . sigma_clean($_POST['why'] ?? '', 200) : '')); $msg = 'تم حذف ' . QY_KINDS[$kind] . ' ' . $ref . '. نسخته محفوظة في الملف، ورفع ملف قيود بعد ذلك لن يُعيده.'; } }
}
// a payment on a Qoyod invoice from «كل الحسابات»: main admin only (Ahmed, 20 Dec 2026)
if ($act === 'qy_pay' && sg_is_admin()) {
  require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qy-lib.php';
  $ref = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_POST['oref'] ?? '')));
  [$ND, $err, $rno] = qy_pay(qy_all(), $ref, $_POST, sg_me()['name'] ?? $who, date('Y-m-d'));
  if (!$ND) $msg = $err;
  else { qy_backup_today(); qy_put($ND); $a = $ND['rcpt'][$rno]['amount'];
    sg_audit('سداد فاتورة', $ref, number_format($a, 2) . ' ريال · سند ' . $rno . ' · ' . $ND['rcpt'][$rno]['date']);
    $msg = 'تم تسجيل سداد ' . number_format($a, 2) . ' ريال على الفاتورة ' . $ref . ' بسند ' . $rno . '. المتبقي عليها الآن ' . number_format($ND['inv'][$ref]['due'] + $ND['inv'][$ref]['ret'], 2) . ' ريال.'; }
}
// one receipt over several invoices of one client, from the client's accounts (main admin)
if ($act === 'qy_pay_many' && sg_is_admin()) {
  require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qy-lib.php';
  [$ND, $err, $rno, $sum] = qy_pay_many(qy_all(), (array)($_POST['alloc'] ?? []), $_POST, sg_me()['name'] ?? $who, date('Y-m-d'));
  if (!$ND) $msg = $err;
  else { qy_backup_today(); qy_put($ND); $al = $ND['rcpt'][$rno]['alloc'];
    sg_audit('سند قبض على أكثر من فاتورة', $rno, number_format($sum, 2) . ' ريال · ' . implode('، ', array_map(fn($r, $a) => $r . ' ' . number_format($a, 2), array_keys($al), $al)));
    $msg = 'تم تسجيل سند ' . $rno . ' بمبلغ ' . number_format($sum, 2) . ' ريال على ' . count($al) . ' فاتورة: ' . implode('، ', array_map(fn($r, $a) => $r . ' (' . number_format($a, 2) . ')', array_keys($al), $al)) . '.'; }
}
// moving a Qoyod invoice to another client, with the receipts and credit notes the admin ticks (Ahmed, 22 Dec 2026): main admin only
if ($act === 'qy_move' && sg_is_admin()) {
  require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qy-lib.php';
  $ref = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_POST['oref'] ?? ''))); $to = preg_replace('/[^a-f0-9]/', '', (string)($_POST['to'] ?? '')); $CLm = crm_clients();
  $clean = fn($a) => array_values(array_filter(array_map(fn($v) => strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string)$v)), (array)$a), 'strlen'));
  if (!isset($CLm[$to])) $msg = 'اختر العميل الذي تنتقل إليه الفاتورة.';
  else {
    [$ND, $err, $info] = qy_move(qy_all(), $ref, $to, $CLm[$to]['name'] ?? '', $clean($_POST['mr'] ?? []), $clean($_POST['mc'] ?? []), sg_me()['name'] ?? $who, (string)($_POST['why'] ?? ''));
    if (!$ND) $msg = $err;
    else {
      qy_backup_today(); qy_put($ND);
      sg_audit('نقل فاتورة إلى عميل آخر', $ref, $info['from'] . ' ← ' . ($CLm[$to]['name'] ?? '') . ($info['n'] ? ' · ومعها ' . $info['n'] . ' مستند' : ''));
      $msg = 'نُقلت الفاتورة ' . $ref . ' إلى ' . ($CLm[$to]['name'] ?? '') . ($info['n'] ? '، ومعها ' . $info['n'] . ' من السندات والإشعارات' : '') . '. '
        . ($info['new_ctr'] !== '' ? 'صارت ضمن العقد ' . $info['new_ctr'] . '.' : 'العميل ليس له عقد، فبقيت الفاتورة بدون عقد.')
        . ' رقمها ومبالغها كما هي، والعميل السابق محفوظ في سجلها.';
    }
  }
}
// a new invoice or credit note typed on the site, on the client's contract (Ahmed, 22 Dec 2026): main admin only
if ($act === 'qy_new' && sg_is_admin()) {
  require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qy-lib.php';
  $kind = ($_POST['kind'] ?? '') === 'crn' ? 'crn' : 'inv'; $to = preg_replace('/[^a-f0-9]/', '', (string)($_POST['c'] ?? '')); $CLn = crm_clients();
  if (!isset($CLn[$to])) $msg = 'اختر العميل.';
  else {
    [$ND, $err, $no, $cno] = qy_new_doc(qy_all(), $kind, $to, $CLn[$to]['name'] ?? '', $_POST, sg_me()['name'] ?? $who, date('Y-m-d'));
    if (!$ND) $msg = $err;
    else {
      qy_backup_today(); qy_put($ND); $x = $ND[$kind][$no];
      sg_audit($kind === 'crn' ? 'إنشاء إشعار دائن' : 'إنشاء فاتورة', $no, ($CLn[$to]['name'] ?? '') . ($cno !== '' ? ' · عقد ' . $cno : '') . ' · ' . number_format($x['total'], 2) . ' ريال');
      $msg = 'تم إنشاء ' . ($kind === 'crn' ? 'الإشعار الدائن ' : 'الفاتورة ') . $no . ' بمبلغ ' . number_format($x['total'], 2) . ' ريال' . ($cno !== '' ? ' على عقد العميل ' . $cno : ($kind === 'inv' ? ' بدون عقد' : '')) . '.';
      $_GET['c'] = $to; unset($_GET['new']);
    }
  }
}
