<?php
// Client follow-up actions: change the status, log an action, add a payment promise, mark it kept or not kept, delete an entry with a reason.
if (!defined('SIGMA_DATA')) exit;
if (in_array($act, ['cfu_st', 'cfu_act', 'cfu_pr', 'cfu_pr_set', 'cfu_del'], true) && sg_is_admin()) {
  require_once __DIR__ . '/../../api/cfu-lib.php';
  $fW = sg_me()['name'] ?? $who; $cid = preg_replace('/[^a-f0-9]/', '', (string)($_POST['cid'] ?? '')); $CLF = crm_clients(); $ALL = cfu_all();
  $r = cfu_of($cid); $dt = fn($k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST[$k] ?? '')) ? $_POST[$k] : '';
  $nm = $CLF[$cid]['name'] ?? '';
  if (!isset($CLF[$cid])) $msg = 'العميل غير موجود.';
  elseif ($act === 'cfu_st') {
    $st = (string)($_POST['st'] ?? '');
    if (!isset(CFU_ST[$st]) || $st === 'legal') $msg = 'اختار حالة صحيحة. «إجراء قضائي» بيتحدد من كارت الإجراء القضائي.';
    elseif ($st === $r['st']) $msg = 'الحالة دي هي الحالية.';
    else { $r['hist'][] = ['at' => date('c'), 'by' => $fW, 'old' => $r['st'], 'new' => $st]; $r['st'] = $st; $ALL[$cid] = $r; cfu_put($ALL); sg_audit('تغيير حالة عميل', $nm, CFU_ST[$st][0]); $msg = 'تم تغيير حالة العميل إلى «' . CFU_ST[$st][0] . '».'; }
  } elseif ($act === 'cfu_act') {
    $d = $dt('date'); $t = sigma_clean($_POST['text'] ?? '', 300);
    if ($d === '' || $t === '') $msg = 'اكتب الإجراء وتاريخه.';
    else { $r['acts'][] = ['id' => bin2hex(random_bytes(5)), 'date' => $d, 'text' => $t, 'by' => $fW, 'at' => date('c')]; $ALL[$cid] = $r; cfu_put($ALL); sg_audit('إجراء متابعة على عميل', $nm, $d); $msg = 'تم تسجيل الإجراء للعميل ' . $nm . '.'; }
  } elseif ($act === 'cfu_pr') {
    $d = $dt('date'); $a = round((float)sd_digits($_POST['amount'] ?? 0), 2); $t = sigma_clean($_POST['note'] ?? '', 200);
    if ($d === '') $msg = 'اكتب تاريخ الوعد.';
    elseif ($a <= 0) $msg = 'اكتب المبلغ اللي وعد بيه العميل.';
    else { $r['pr'][] = ['id' => bin2hex(random_bytes(5)), 'date' => $d, 'amount' => $a, 'note' => $t, 'state' => 'open', 'by' => $fW, 'at' => date('c')]; $ALL[$cid] = $r; cfu_put($ALL); sg_audit('وعد سداد من عميل', $nm, $d . ' · ' . number_format($a, 2)); $msg = 'تم تسجيل وعد السداد.'; }
  } else {
    $kind = $act === 'cfu_pr_set' ? 'pr' : (($_POST['k'] ?? '') === 'pr' ? 'pr' : 'acts'); $eid = preg_replace('/[^a-f0-9]/', '', (string)($_POST['eid'] ?? '')); $ix = null;
    foreach ($r[$kind] as $i => $x) if (($x['id'] ?? '') === $eid && empty($x['del'])) $ix = $i;
    if ($ix === null) $msg = 'البند غير موجود.';
    elseif ($act === 'cfu_pr_set') {
      $s2 = (string)($_POST['state'] ?? '');
      if (!isset(CFU_PR[$s2])) $msg = 'اختار حالة الوعد.';
      else { $r['pr'][$ix]['hist'][] = ['at' => date('c'), 'by' => $fW, 'old' => $r['pr'][$ix]['state']]; $r['pr'][$ix]['state'] = $s2; $ALL[$cid] = $r; cfu_put($ALL); sg_audit('حالة وعد سداد', $nm, $r['pr'][$ix]['date'] . ' · ' . CFU_PR[$s2][0]); $msg = 'تم تحديث الوعد: ' . CFU_PR[$s2][0] . '.'; }
    } else {
      $why = sigma_clean($_POST['why'] ?? '', 200);
      if (mb_strlen($why) < 3) $msg = 'اكتب سبب الحذف.';
      else { $r[$kind][$ix]['del'] = ['at' => date('c'), 'by' => $fW, 'why' => $why]; $ALL[$cid] = $r; cfu_put($ALL); sg_audit($kind === 'pr' ? 'حذف وعد سداد' : 'حذف إجراء متابعة', $nm, 'السبب: ' . $why); $msg = 'تم الحذف، ونسخته محفوظة.'; }
    }
  }
}
