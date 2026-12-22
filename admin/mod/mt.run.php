<?php
// Meter readings (hours for equipment, kilometres for the water tanker and the spray truck) and oil changes.
if (!defined('SIGMA_DATA')) exit;
if (in_array($act, ['mt_read', 'mt_oil', 'mt_every', 'mt_del'], true)) {
  $mtMe = sg_me()['name'] ?? $who; $mtEq = fl_eq(); $mt = mt_all();
  $mtId = preg_replace('/[^a-f0-9]/', '', (string)($_POST['id'] ?? '')); $mtE = $mtEq[$mtId] ?? null;
  $mtNum = fn($v) => is_numeric($v = str_replace([',', '٬', ' '], '', strtr((string)$v, '٠١٢٣٤٥٦٧٨٩٫', '0123456789.'))) ? round((float)$v, 1) : null;
  if ($act === 'mt_read' || $act === 'mt_oil') {
    $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['d'] ?? '')) ? (string)$_POST['d'] : date('Y-m-d');
    $v = $mtNum($_POST['v'] ?? ''); $isNew = !empty($_POST['new']);
    $last = $mtE ? mt_last(array_merge((array)($mt['m'][$mtId]['r'] ?? []), (array)($mt['m'][$mtId]['o'] ?? []))) : null;
    if (!$mtE) $msg = 'المعدة غير موجودة.';
    elseif ($v === null || $v < 0) $msg = 'اكتب قراءة العداد رقماً.';
    elseif ($d > date('Y-m-d')) $msg = 'تاريخ القراءة لا يكون بعد اليوم.';
    elseif ($last && !$isNew && $v < (float)$last['v']) $msg = 'القراءة أقل من آخر قراءة (' . rtrim(rtrim(number_format((float)$last['v'], 1, '.', ''), '0'), '.') . '). إذا تغيّر العداد أو صُفّر فعلِّم «عداد جديد».';
    else {
      $rec = ['id' => fl_id(), 'd' => $d, 'v' => $v, 'by' => $mtMe, 'at' => date('c'), 'note' => sigma_clean($_POST['note'] ?? '', 160)] + ($isNew ? ['new' => 1] : []);
      $mt['m'][$mtId][$act === 'mt_oil' ? 'o' : 'r'][] = $rec; mt_put($mt);
      $u = mt_unit_tx($mtE);
      sg_audit($act === 'mt_oil' ? 'تسجيل تغيير زيت' : 'تسجيل قراءة عداد', fl_no($mtE), fl_no($mtE) . ' · ' . $v . ' ' . $u . ' · ' . $d);
      $msg = ($act === 'mt_oil' ? 'سُجّل تغيير الزيت على ' : 'سُجّلت القراءة على ') . fl_no($mtE) . ': ' . $v . ' ' . $u . '.';
    }
  }
  if ($act === 'mt_every') {
    $kind = (string)($_POST['kind'] ?? ''); $v = $mtNum($_POST['v'] ?? '');
    if ($v !== null && $v < 0) $v = null;
    if ($mtE) { if ($v) $mt['every_eq'][$mtId] = $v; else unset($mt['every_eq'][$mtId]); $lab = fl_no($mtE); }
    elseif (isset(FL_KINDS[$kind])) { if ($v) $mt['every'][$kind] = $v; else unset($mt['every'][$kind]); $lab = FL_KINDS[$kind]; }
    else $lab = '';
    if ($lab === '') $msg = 'اختر النوع أو المعدة.';
    else { mt_put($mt); sg_audit('مدة تغيير الزيت', $lab, $v ? (string)$v : 'حُذفت'); $msg = $v ? 'حُفظت مدة تغيير الزيت لـ ' . $lab . ': كل ' . $v . '.' : 'حُذفت المدة الخاصة لـ ' . $lab . '.'; }
  }
  if ($act === 'mt_del') {
    $eid = preg_replace('/[^a-f0-9]/', '', (string)($_POST['eid'] ?? '')); $found = null;
    foreach (['r', 'o'] as $t) foreach ((array)($mt['m'][$mtId][$t] ?? []) as $i => $x) if (($x['id'] ?? '') === $eid) { $found = [$t, $x]; unset($mt['m'][$mtId][$t][$i]); $mt['m'][$mtId][$t] = array_values($mt['m'][$mtId][$t]); }
    if (!$found) $msg = 'القيد غير موجود.';
    else { mt_put($mt); sg_audit($found[0] === 'o' ? 'حذف تغيير زيت' : 'حذف قراءة عداد', $mtE ? fl_no($mtE) : $mtId, ($mtE ? fl_no($mtE) . ' · ' : '') . $found[1]['v'] . ' · ' . $found[1]['d']); $msg = 'حُذف القيد.'; }
  }
}
