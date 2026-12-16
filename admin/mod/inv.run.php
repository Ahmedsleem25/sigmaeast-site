<?php
// Monthly invoices: build a draft from the contract and the timesheet, correct quantities, issue, record payments and refunds, void with a reason.
if (!defined('SIGMA_DATA')) exit;
if (str_starts_with($act, 'inv_')) {
  $invBy = sg_me()['name'] ?? $who; $IA = inv_all(); $iid = preg_replace('/[^a-f0-9]/', '', $_POST['i'] ?? ''); $I = $IA[$iid] ?? null;
  $money = fn($v) => round((float)str_replace(',', '', (string)$v), 2);
  if ($act === 'inv_make') {
    $c = sd_contracts()[preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? '')] ?? null; $wk = $c && inv_weekly($c); $m = $wk ? inv_week_ok($_POST['w'] ?? '') : inv_month_ok($_POST['m'] ?? '');
    $overlap = $c && $m ? array_filter(inv_of_contract($c['id'], $IA), fn($x) => $x['month'] !== $m && inv_first_day($x['month']) <= inv_last_day($m) && inv_last_day($x['month']) >= inv_first_day($m)) : [];
    $same = $c ? array_filter(inv_of_contract($c['id'], $IA), fn($x) => $x['month'] === $m) : [];
    $cur = $same ? reset($same) : null;
    if (!$c) $msg = 'اختر العقد.';
    elseif (!$m) $msg = $wk ? 'هذا العقد فيه طقم أسفلت ويُفوتر أسبوعياً. اختر أول يوم في الأسبوع.' : 'اختر الشهر.';
    elseif (!in_array($c['state'], ['active'], true)) $msg = 'الفاتورة تُنشأ من عقد ساري فقط.';
    elseif ($wk ? $m > date('Y-m-d') : $m > date('Y-m')) $msg = $wk ? 'لا تُنشأ فاتورة لأسبوع لم يبدأ.' : 'لا تُنشأ فاتورة لشهر قادم.';
    elseif ($overlap) { $o = reset($overlap); $msg = 'هذه الفترة تتداخل مع فاتورة ' . ($o['no'] ?: 'مسودة') . ' (' . inv_plabel($o['month']) . ') لنفس العقد.'; }
    elseif ($cur && $cur['state'] !== 'draft') $msg = 'يوجد فاتورة ' . $cur['no'] . ' لهذا العقد عن ' . inv_plabel($m) . '. ألغها أولاً بسبب مكتوب إذا احتجت فاتورة جديدة.';
    else {
      $b = inv_build($c, $m);
      if (!array_filter($b['lines'], fn($l) => $l['units'] > 0)) $msg = 'لا يوجد ما يُفوتر لهذا العقد في ' . inv_plabel($m) . ': ' . ($b['lines'][0]['basis'] ?? 'لا بنود مسعّرة في العقد') . '.';
      else {
        $id = $cur['id'] ?? fl_id();
        $inv = ['id' => $id, 'no' => '', 'cid' => $c['id'], 'cno' => $c['no'], 'qid' => $c['qid'], 'qno' => $c['qno'], 'client' => $c['req']['name'] ?? '', 'phone' => $c['req']['phone'] ?? '', 'month' => $m,
          'state' => 'draft', 'lines' => $b['lines'], 'qsub' => $b['qsub'], 'days' => $b['days'], 'from' => $b['from'], 'to' => $b['to'], 'ts' => $b['ts'], 'due' => inv_due($m), 'at' => date('c'), 'by' => $invBy, 'pays' => [], 'refunds' => [], 'edits' => []];
        $inv['T'] = inv_totals($inv, $c['q']); $IA[$id] = $inv; inv_put($IA);
        sg_audit($cur ? 'إعادة بناء مسودة فاتورة' : 'إنشاء مسودة فاتورة', $c['no'], $m . ' · ' . qs_money($inv['T']['total']));
        $GLOBALS['invOpen'] = $id; $msg = 'تم إنشاء مسودة فاتورة ' . inv_plabel($m) . ' للعقد ' . $c['no'] . '. راجع الكميات ثم أصدرها.';
      }
    }
  } elseif (!$I) $msg = 'الفاتورة غير موجودة.';
  elseif ($act === 'inv_edit') {
    $why = sigma_clean($_POST['why'] ?? '', 200); $chg = [];
    if ($I['state'] !== 'draft') $msg = 'الفاتورة الصادرة لا تُعدّل. ألغها بسبب مكتوب وأنشئ غيرها.';
    elseif (mb_strlen($why) < 3) $msg = 'اكتب سبب تعديل الكمية.';
    else {
      foreach ($I['lines'] as $k => &$l) { $v = str_replace(',', '.', trim((string)($_POST['units'][$k] ?? ''))); if (is_numeric($v) && (float)$v >= 0 && round((float)$v, 4) != $l['units']) { $chg[] = $l['label'] . ': ' . qs_num($l['units']) . ' ← ' . qs_num($v); $l['units'] = round((float)$v, 4); $l['basis'] = 'عُدّلت يدوياً: ' . $why; } } unset($l);
      if (!$chg) $msg = 'لم تتغير أي كمية.';
      else { $c = sd_contracts()[$I['cid']] ?? null; $I['T'] = inv_totals($I, $c['q'] ?? []); $I['edits'][] = ['by' => $invBy, 'at' => date('c'), 'why' => $why, 'chg' => $chg]; $IA[$iid] = $I; inv_put($IA); sg_audit('تعديل كمية في مسودة فاتورة', $I['cno'], implode('؛ ', $chg) . ' · ' . $why); $msg = 'حُفظ تعديل الكمية في المسودة.'; }
    }
    $GLOBALS['invOpen'] = $iid;
  } elseif ($act === 'inv_issue') {
    if ($I['state'] !== 'draft') $msg = 'الفاتورة صادرة بالفعل.';
    elseif (date('Y-m-d') < inv_last_day($I['month'])) $msg = 'فاتورة ' . inv_plabel($I['month']) . ' تصدر في آخر يوم منها (' . inv_last_day($I['month']) . ') أو بعده.';
    elseif ($I['T']['total'] <= 0) $msg = 'إجمالي الفاتورة صفر.';
    else {
      $I['no'] = inv_next_no(); $I['state'] = 'issued'; $I['issued_at'] = date('c'); $I['issued_by'] = $invBy;
      $I['hash'] = sd_hash([$I['no'], $I['cno'], $I['month'], $I['lines'], $I['T'], $I['due']]); $IA[$iid] = $I; inv_put($IA);
      sg_audit('إصدار فاتورة', $I['no'], $I['cno'] . ' · ' . inv_plabel($I['month']) . ' · ' . qs_money($I['T']['total']) . ' · الاستحقاق ' . $I['due']);
      $msg = 'تم إصدار الفاتورة ' . $I['no'] . '. موعد السداد ' . $I['due'] . ' (72 ساعة بعد نهاية الشهر).';
    }
    $GLOBALS['invOpen'] = $iid;
  } elseif ($act === 'inv_pay') {
    $amt = $money($_POST['amount'] ?? 0); $d = qs_date($_POST['date'] ?? ''); $left = round($I['T']['total'] - inv_paid_sum($I), 2);
    if (!in_array($I['state'], ['issued', 'part'], true)) $msg = 'سجّل الدفع على فاتورة صادرة غير مسددة.';
    elseif ($amt <= 0 || $amt > $left + 0.009) $msg = 'المبلغ بين 0.01 و' . qs_money($left) . ' ريال.';
    elseif (!$d || $d > date('Y-m-d')) $msg = 'اكتب تاريخ السداد، ولا يكون تاريخاً قادماً.';
    else {
      $I['pays'][] = ['date' => $d, 'amount' => $amt, 'ref' => sigma_clean($_POST['ref'] ?? '', 80), 'by' => $invBy, 'at' => date('c')];
      $I['state'] = inv_paid_sum($I) >= $I['T']['total'] - 0.009 ? 'paid' : 'part'; $IA[$iid] = $I; inv_put($IA);
      sg_audit('تسجيل سداد فاتورة', $I['no'], qs_money($amt) . ' · ' . $d . ' · ' . INV_ST[$I['state']][0]);
      if ($I['state'] === 'paid' && ($c = sd_contracts()[$I['cid']] ?? null)) inv_close_check($c, $invBy);
      $msg = 'تم تسجيل سداد ' . qs_money($amt) . ' ريال على الفاتورة ' . $I['no'] . '.';
    }
    $GLOBALS['invOpen'] = $iid;
  } elseif ($act === 'inv_refund') {
    $amt = $money($_POST['amount'] ?? 0); $d = qs_date($_POST['date'] ?? ''); $why = sigma_clean($_POST['why'] ?? '', 200);
    if (inv_paid_sum($I) <= 0) $msg = 'لا يوجد مبلغ محصّل على هذه الفاتورة.';
    elseif ($amt <= 0 || $amt > inv_paid_sum($I) + 0.009) $msg = 'مبلغ الرد أكبر من المحصّل.';
    elseif (!$d || $d > date('Y-m-d')) $msg = 'اكتب تاريخ الرد.';
    elseif (mb_strlen($why) < 3) $msg = 'اكتب سبب الرد.';
    else {
      $I['refunds'][] = ['date' => $d, 'amount' => $amt, 'why' => $why, 'by' => $invBy, 'at' => date('c')];
      $I['state'] = inv_paid_sum($I) >= $I['T']['total'] - 0.009 ? 'paid' : (inv_paid_sum($I) > 0 ? 'part' : 'issued'); $IA[$iid] = $I; inv_put($IA);
      sg_audit('رد مبلغ من فاتورة', $I['no'], qs_money($amt) . ' · ' . $d . ' · ' . $why); $msg = 'تم تسجيل رد ' . qs_money($amt) . ' ريال. تُخصم العمولة المقابلة في كشف شهر الرد.';
    }
    $GLOBALS['invOpen'] = $iid;
  } elseif ($act === 'inv_void') {
    $why = sigma_clean($_POST['why'] ?? '', 200);
    if ($I['state'] === 'void') $msg = 'الفاتورة ملغاة بالفعل.';
    elseif (inv_paid_sum($I) > 0) $msg = 'على الفاتورة مبلغ محصّل. سجّل رده أولاً ثم ألغها.';
    elseif (mb_strlen($why) < 3) $msg = 'اكتب سبب الإلغاء.';
    else { $I['state'] = 'void'; $I['void'] = ['by' => $invBy, 'at' => date('c'), 'why' => $why]; $IA[$iid] = $I; inv_put($IA); sg_audit('إلغاء فاتورة', $I['no'] ?: ('مسودة ' . $I['cno'] . ' ' . $I['month']), $why); $msg = 'أُلغيت الفاتورة.'; }
  }
}
