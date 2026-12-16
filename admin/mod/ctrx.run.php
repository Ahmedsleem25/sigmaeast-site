<?php
// Edit or delete a contract. Main admin only, with a confirmation and an activity-log entry.
// Edit: only before the client uploads the signed copy (issued or rejected), and only the delivery date, language and the client's name
// and phone on the contract. Prices and items come from the accepted quote: change the quote, cancel this contract and issue a new one.
// Delete: for test contracts. The contract leaves the contracts list, its public link and the verify page; a copy is kept in
// contracts-deleted.json so its number is never reused. Its handover records go with it, its unpaid invoices are cancelled,
// machines it still had out go back to available, and timesheet hours stay as they are. A contract with a paid invoice cannot be deleted.
if (!defined('SIGMA_DATA')) exit;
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
  } else { // c_del
    $why = sigma_clean($_POST['why'] ?? '', 300); $typed = sd_no_norm($_POST['confirm_no'] ?? '');
    $IA = inv_all(); $mine = array_filter($IA, fn($i) => $i['cid'] === $cid && $i['state'] !== 'void');
    $paid = array_filter($mine, fn($i) => inv_paid_sum($i) > 0);
    if ($typed !== sd_no_norm($c['no'])) { $msg = ($typed === '' ? 'اكتب رقم العقد ' : 'الرقم المكتوب مش مطابق. اكتب رقم العقد ') . $c['no'] . ' في خانة التأكيد.'; $_GET['p'] = 'ctr'; $_GET['c'] = $cid; }
    elseif (mb_strlen($why) < 3) { $msg = 'اكتب سبب الحذف، زي «عقد تجربة».'; $_GET['p'] = 'ctr'; $_GET['c'] = $cid; }
    elseif ($paid) { $msg = 'العقد عليه فواتير مسجل فيها دفعات (' . implode('، ', array_map(fn($i) => $i['no'] ?: $i['month'], $paid)) . ')، فما ينفعش يتحذف. ألغِ العقد بدل الحذف.'; $_GET['p'] = 'ctr'; $_GET['c'] = $cid; }
    else {
      // unpaid invoices of this contract are cancelled
      foreach ($mine as $iid => $I) { $IA[$iid]['state'] = 'void'; $IA[$iid]['void'] = ['by' => $xBy, 'at' => date('c'), 'why' => 'حُذف العقد ' . $c['no'] . ': ' . $why]; }
      if ($mine) inv_put($IA);
      // machines this contract still has out with the client go back to available
      $back = []; $fe = fl_eq(); $feCh = false;
      foreach (array_unique(array_column(ho_list($c), 'eq')) as $code) { $o = ho_open_out($c, $code); if ($o && !empty($o['eid']) && isset($fe[$o['eid']]) && ($fe[$o['eid']]['status'] ?? '') === 'rented') { $fe[$o['eid']]['status'] = 'available'; $back[] = $fe[$o['eid']]['code']; $feCh = true; } }
      if ($feCh) sigma_json_put('equipment.json', $fe);
      // a copy is kept so the number is never reused; the contract leaves the list, its link and the verify page
      $del = sigma_json('contracts-deleted.json'); $del[$cid] = $c + ['deleted' => ['by' => $xBy, 'at' => date('c'), 'why' => $why]]; sigma_json_put('contracts-deleted.json', $del);
      unset($cs[$cid]); sigma_json_put('contracts.json', $cs);
      sg_audit('حذف عقد', $c['no'], 'السبب: ' . $why . ($mine ? ' · أُلغيت فواتير: ' . count($mine) : '') . (ho_list($c) ? ' · محاضر: ' . count(ho_list($c)) : '') . ($back ? ' · رجعت متاحة: ' . implode('، ', $back) : ''));
      $msg = 'حُذف العقد ' . $c['no'] . '.' . ($mine ? ' أُلغيت ' . count($mine) . ' فاتورة غير مدفوعة عليه.' : '') . ($back ? ' رجعت المعدات ' . implode('، ', $back) . ' متاحة.' : '') . ' تقدر تصدر عقد جديد من عرض السعر ' . $c['qno'] . '.';
      $_GET['p'] = 'ctr'; unset($_GET['c']);
    }
  }
  if ($msg !== '' && !preg_match('/^(حُ|تم)/u', $msg)) $cxMsg = [$act, $msg]; // also shown inside the edit or delete box
}
