<?php
// Edit or delete a contract. Main admin only, with a confirmation and an activity-log entry.
// Edit: only before the client uploads the signed copy (issued or rejected), and only the delivery date, language and the client's name
// and phone on the contract. Prices and items come from the accepted quote: change the quote, cancel this contract and issue a new one.
// Delete: for test contracts. The contract leaves the contracts list, its public link and the verify page; a copy is kept in
// contracts-deleted.json so its number is never reused. Its handover records go with it, its unpaid invoices are cancelled,
// machines it still had out go back to available, and timesheet hours stay as they are. A contract with a paid invoice cannot be deleted.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/purge-lib.php'; require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/partners-lib.php';
if (!function_exists('sd_no_norm')) { function sd_no_norm($s) { $s = strtr((string)$s, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']); return preg_replace('/[^A-Z0-9]/', '', strtoupper($s)); } }
if (in_array($act, ['c_edit', 'c_del'], true)) {
  $cs = sd_contracts(); $cid = preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? ''); $c = $cs[$cid] ?? null; $xBy = sg_me()['name'] ?? $who;
  if (!sg_is_admin()) $msg = 'تعديل العقد أو حذفه للأدمن الرئيسي فقط.';
  elseif (!$c) $msg = 'العقد غير موجود.';
  elseif ($act === 'c_edit') {
    $why = sigma_clean($_POST['why'] ?? '', 300);
    $lang = in_array($_POST['lang'] ?? '', ['ar', 'en', 'both'], true) ? $_POST['lang'] : $c['lang'];
    $dlv = (string)($_POST['delivery'] ?? ''); $nm = sigma_clean($_POST['cname'] ?? '', 120); $ph = sigma_clean($_POST['cphone'] ?? '', 30);
    if (!in_array($c['state'], ['issued', 'rejected'], true)) $msg = 'العقد وقّعه العميل أو اتعتمد، فما ينفعش يتعدّل. لو فيه غلط: ألغِ العقد وأصدر عقد جديد من عرض السعر، أو احذفه لو تجربة.';
    elseif ($dlv !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dlv)) $msg = 'تاريخ التسليم غير صحيح.';
    elseif ($nm === '') $msg = 'اسم العميل على العقد مطلوب.';
    elseif (mb_strlen($why) < 3) $msg = 'اكتب سبب التعديل.';
    else {
      $old = ['delivery' => $c['delivery'], 'lang' => $c['lang'], 'name' => $c['req']['name'] ?? '', 'phone' => $c['req']['phone'] ?? ''];
      $new = ['delivery' => $dlv, 'lang' => $lang, 'name' => $nm, 'phone' => $ph];
      $chg = array_keys(array_diff_assoc($new, $old));
      if (!$chg) $msg = 'لا يوجد تغيير في بيانات العقد.';
      else {
        $c['delivery'] = $dlv; $c['lang'] = $lang; $c['req']['name'] = $nm; $c['req']['phone'] = $ph;
        $c['hash'] = sd_hash([$c['no'], $c['qno'], $c['qv'], $c['lang'], $c['q'], $c['T'], $c['eqs'], $c['housing'], $c['delivery'], $c['seal'], $c['sig']]);
        $c['edits'][] = ['by' => $xBy, 'at' => date('c'), 'why' => $why, 'old' => array_intersect_key($old, array_flip($chg)), 'new' => array_intersect_key($new, array_flip($chg))];
        $cs[$cid] = $c; sigma_json_put('contracts.json', $cs);
        $L = ['delivery' => 'تاريخ التسليم', 'lang' => 'اللغة', 'name' => 'اسم العميل', 'phone' => 'جوال العميل'];
        sg_audit('تعديل عقد', $c['no'], implode('، ', array_map(fn($k) => $L[$k] . ': ' . ($old[$k] ?: '—') . ' ← ' . ($new[$k] ?: '—'), $chg)) . ' · السبب: ' . $why);
        $msg = 'تم تعديل العقد ' . $c['no'] . '. لو كنت أرسلت الرابط للعميل، الرابط نفسه يعرض النسخة المعدّلة.';
      }
    }
    $_GET['p'] = 'ctr'; $_GET['c'] = $cid;
  } else { // c_del: the contract and everything that came from it (see api/purge-lib.php)
    $why = sigma_clean($_POST['why'] ?? '', 300); $typed = sd_no_norm($_POST['confirm_no'] ?? '');
    $P = pg_plan('c', $cid);
    if ($typed !== sd_no_norm($c['no'])) { $msg = ($typed === '' ? 'اكتب رقم العقد ' : 'الرقم المكتوب مش مطابق. اكتب رقم العقد ') . $c['no'] . ' في خانة التأكيد.'; $_GET['p'] = 'ctr'; $_GET['c'] = $cid; }
    elseif (mb_strlen($why) < 3) { $msg = 'اكتب سبب الحذف، زي «عقد تجربة».'; $_GET['p'] = 'ctr'; $_GET['c'] = $cid; }
    elseif (isset($P['err'])) { $msg = $P['err']; $_GET['p'] = 'ctr'; $_GET['c'] = $cid; }
    else {
      $lines = pg_lines($P); $back = pg_run($P, $xBy, $why);
      sg_audit('حذف عقد', $c['no'], 'السبب: ' . $why . ' · اتحذف معاه: ' . implode(' · ', $lines) . ($back ? ' · رجعت متاحة: ' . implode('، ', $back) : ''));
      $msg = 'حُذف العقد ' . $c['no'] . ($P['withReq'] && ($P['rows'] || $P['quote'] || $P['vers']) ? ' ومعاه طلب العميل وعرض السعر' : '') . (($P['client'] && $P['clientKeep'] === '') ? ' والعميل ' . $P['client']['name'] : '') . '.' . ($back ? ' رجعت المعدات ' . implode('، ', $back) . ' متاحة.' : '');
      $_GET['p'] = 'ctr'; unset($_GET['c']);
    }
  }
  if ($msg !== '' && !preg_match('/^(حُ|تم)/u', $msg)) $cxMsg = [$act, $msg]; // also shown inside the edit or delete box
}

// q_del: a request and its quote that never became a contract, with everything that came from it. Main admin only.
if ($act === 'q_del') {
  $rid = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $why = sigma_clean($_POST['why'] ?? '', 300); $typed = sd_no_norm($_POST['confirm_no'] ?? '');
  $P = pg_plan('q', $rid); $no = $P['rno'] ?? '';
  if (!sg_is_admin()) $msg = 'حذف عرض السعر للأدمن الرئيسي فقط.';
  elseif (isset($P['err'])) $msg = $P['err'];
  elseif ($typed !== sd_no_norm($no)) $msg = ($typed === '' ? 'اكتب رقم الطلب ' : 'الرقم المكتوب مش مطابق. اكتب رقم الطلب ') . $no . ' في خانة التأكيد.';
  elseif (mb_strlen($why) < 3) $msg = 'اكتب سبب الحذف، زي «طلب تجربة».';
  else {
    $lines = pg_lines($P); pg_run($P, sg_me()['name'] ?? $who, $why);
    sg_audit('حذف طلب وعرض سعر', $no, 'السبب: ' . $why . ' · اتحذف: ' . implode(' · ', $lines));
    $msg = 'حُذف الطلب ' . $no . ' وعرض السعر' . (($P['client'] && $P['clientKeep'] === '') ? ' والعميل ' . $P['client']['name'] : '') . '.';
    $_GET['p'] = 'req'; unset($_GET['q']);
  }
  if (!preg_match('/^حُ/u', $msg)) { $cxMsg = ['q_del', $msg]; $_GET['q'] = $rid; }
}
