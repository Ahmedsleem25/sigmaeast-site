<?php
// Timesheet actions: quick day entry, copy the previous day, bulk entry, edit/delete, approval, and driver-to-equipment links.
if (!defined('SIGMA_DATA')) exit;
$meName = sg_me()['name'] ?? $who;

if (in_array($act, ['ts_add', 'ts_copy', 'ts_bulk', 'ts_edit', 'ts_del', 'ts_approve', 'ts_unapprove', 'ts_send', 'ts_reject', 'ts_approve_month', 'ts_std'], true)) {
  $all = ts_all(); $eq = fl_eq(); $dr = fl_drivers(); $links = ts_links();
  $stamp = fn($r) => $r + ['by' => $meName, 'at' => date('c'), 'approved' => null];
  $dayTotal = function ($date, $eid, $list) { $h = 0; foreach ($list as $x) if ($x['date'] === $date && $x['eq'] === $eid) $h += $x['hrs']; return $h; };

  if ($act === 'ts_add') {
    [$r, $err] = ts_build($_POST, $all, $eq, $dr, $links);
    if ($err) $msg = $err;
    else {
      $all[$r['id']] = $stamp($r); sigma_json_put('ts.json', $all);
      sg_audit('تسجيل دوام', $eq[$r['eq']]['code'], $r['date'] . ' ' . $r['from'] . '–' . $r['to'] . ' (' . ts_fmt($r['hrs']) . ' س)' . ($r['drv'] ? ' · ' . $dr[$r['drv']]['name'] : ' · بدون سائق'));
      $msg = 'سُجل اليوم: ' . $eq[$r['eq']]['code'] . ' ' . ts_fmt($r['hrs']) . ' ساعة' . ($r['drv'] ? ' مع ' . $dr[$r['drv']]['name'] : ' بدون سائق') . '. مجموع المعدة في هذا اليوم ' . ts_fmt($dayTotal($r['date'], $r['eq'], $all)) . ' ساعة.';
      if ($r['drv'] && ($le = ts_link_eq($r['drv'], $r['date'], $r['from'], $links)) && $le !== $r['eq']) $msg .= ' تنبيه: السائق مرتبط في هذا الوقت بالمعدة ' . ($eq[$le]['code'] ?? '') . '.';
    }
  }

  if ($act === 'ts_copy') {
    $to = ts_date($_POST['date'] ?? ''); $from = $to ? date('Y-m-d', strtotime($to . ' -1 day')) : '';
    $src = array_filter($all, fn($x) => $x['date'] === $from);
    if (!$to) $msg = 'اختر التاريخ الذي تنسخ إليه.';
    elseif (!$src) $msg = 'لا توجد سجلات في اليوم السابق (' . $from . ') لنسخها.';
    else {
      $n = 0; $dup = 0; $bad = [];
      usort($src, fn($a, $b) => strcmp($a['from'], $b['from']));
      foreach ($src as $x) {
        $in = ['date' => $to, 'eq' => $x['eq'], 'drv' => ($x['src'] ?? '') === 'link' ? 'auto' : ($x['drv'] === '' ? 'none' : $x['drv']), 'from' => $x['from'], 'to' => $x['to'], 'shift' => $x['shift'] ?? '', 'site' => $x['site'], 'note' => $x['note'] ?? ''];
        foreach ($x['att'] ?? [] as $k => $v) $in['att_' . $k] = $v;
        [$r, $err] = ts_build($in, $all, $eq, $dr, $links);
        if (!$r) { $c = ts_conflict(['id' => '-', 'date' => $to, 'eq' => $x['eq'], 'drv' => '', 'from' => $x['from'], 'to' => $x['to']], $all);
          if ($c && $c[1]['date'] === $to) $dup++; else $bad[] = ($eq[$x['eq']]['code'] ?? '') . ': ' . $err; continue; }
        $all[$r['id']] = $stamp($r + ['copied' => $from]); $n++;
      }
      if ($n) { sigma_json_put('ts.json', $all); sg_audit('نسخ اليوم السابق', $to, $n . ' سجل من ' . $from . ($dup ? '، تخطي ' . $dup . ' مسجل أصلاً' : '')); }
      $msg = ($n ? 'تم نسخ ' . $n . ' سجل من ' . $from . ' إلى ' . $to : 'لم يُنسخ شيء') . ($dup ? '، وتخطي ' . $dup . ' مسجل أصلاً' : '') . '.' . ($bad ? ' لم يُنسخ: ' . implode(' · ', $bad) : '');
    }
  }

  if ($act === 'ts_bulk') {
    $sel = array_values(array_unique(array_map(fn($v) => preg_replace('/[^a-f0-9]/', '', (string)$v), (array)($_POST['sel'] ?? []))));
    $drvs = (array)($_POST['bd'] ?? []); $n = 0; $bad = []; $done = [];
    if (!$sel) $msg = 'اختر معدة واحدة على الأقل من الجدول.';
    else {
      foreach ($sel as $eid) {
        $in = ['date' => $_POST['date'] ?? '', 'from' => $_POST['from'] ?? '', 'to' => $_POST['to'] ?? '', 'site' => $_POST['site'] ?? '', 'shift' => $_POST['shift'] ?? '', 'eq' => $eid, 'drv' => (string)($drvs[$eid] ?? 'auto')];
        [$r, $err] = ts_build($in, $all, $eq, $dr, $links);
        if (!$r) { $bad[] = ($eq[$eid]['code'] ?? 'معدة') . ': ' . $err; continue; }
        $all[$r['id']] = $stamp($r + ['bulk' => 1]); $n++; $done[] = $eq[$eid]['code'];
      }
      if ($n) { sigma_json_put('ts.json', $all); sg_audit('إدخال جماعي للدوام', ts_date($_POST['date'] ?? ''), implode('، ', $done)); }
      $msg = ($n ? 'تم تسجيل ' . $n . ' معدة مرة واحدة' : 'لم يُسجل شيء') . '.' . ($bad ? ' لم يُسجل: ' . implode(' · ', $bad) : '');
    }
  }

  if ($act === 'ts_edit' || $act === 'ts_del') {
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $old = $all[$id] ?? null;
    if (!$old) $msg = 'السجل غير موجود.';
    elseif (!empty($old['approved'])) $msg = 'هذا اليوم معتمد. يلغي المعتمِد الاعتماد أولاً ثم يُعدّل.';
    elseif ($act === 'ts_del') {
      unset($all[$id]); sigma_json_put('ts.json', $all);
      sg_audit('حذف دوام', $eq[$old['eq']]['code'] ?? '', $old['date'] . ' ' . $old['from'] . '–' . $old['to'] . ' · ' . sigma_clean($_POST['reason'] ?? '', 120));
      $msg = 'حُذف السجل.';
    } else {
      [$r, $err] = ts_build($_POST + ['date' => $old['date']], $all, $eq, $dr, $links, $id);
      if ($err) $msg = $err;
      else {
        $nw = array_merge($old, $r, ['upd' => date('c'), 'upd_by' => $meName]);
        foreach (['wait', 'down'] as $pk) if (!isset($r[$pk])) unset($nw[$pk]);
        if (!empty($nw['rej'])) { $nw['rejh'][] = $nw['rej']; unset($nw['rej']); } unset($nw['sent']); // an edited line goes back to draft
        $all[$id] = $nw; sigma_json_put('ts.json', $all);
        sg_audit('تعديل دوام', $eq[$r['eq']]['code'], $old['from'] . '–' . $old['to'] . ' ← ' . $r['from'] . '–' . $r['to'] . ' (' . ts_fmt($r['hrs']) . ' س)');
        $msg = 'حُفظ التعديل. مجموع المعدة في هذا اليوم ' . ts_fmt($dayTotal($r['date'], $r['eq'], $all)) . ' ساعة.';
      }
    }
  }

  if ($act === 'ts_approve') {
    $date = ts_date($_POST['date'] ?? ''); $ids = array_map(fn($v) => preg_replace('/[^a-f0-9]/', '', (string)$v), (array)($_POST['ids'] ?? [])); $n = 0;
    foreach ($all as $k => $x) if (empty($x['approved']) && empty($x['rej']) && (($date && $x['date'] === $date) || in_array($k, $ids, true))) { $all[$k]['approved'] = ['by' => $meName, 'at' => date('c')]; $n++; }
    if (!$n) $msg = 'لا توجد سجلات غير معتمدة هنا. المرفوض يُعدّل أولاً ثم يُرسل مرة أخرى.';
    else { sigma_json_put('ts.json', $all); sg_audit('اعتماد تايم شيت', $date ?: implode(',', $ids), $n . ' سجل'); $msg = 'تم اعتماد ' . $n . ' سجل' . ($date ? ' ليوم ' . $date : '') . '.'; }
  }
  if ($act === 'ts_send') { // send draft (or corrected) lines of a day, or picked lines, for approval
    $date = ts_date($_POST['date'] ?? ''); $ids = array_map(fn($v) => preg_replace('/[^a-f0-9]/', '', (string)$v), (array)($_POST['ids'] ?? [])); $n = 0;
    foreach ($all as $k => $x) if (in_array(ts_state($x), ['draft', 'rej'], true) && (($date && $x['date'] === $date) || in_array($k, $ids, true))) {
      if (!empty($x['rej'])) { $all[$k]['rejh'][] = $x['rej']; unset($all[$k]['rej']); }
      $all[$k]['sent'] = ['by' => $meName, 'at' => date('c')]; $n++; }
    if (!$n) $msg = 'لا توجد سجلات مسودة أو مرفوضة هنا للإرسال.';
    else { sigma_json_put('ts.json', $all); sg_audit('إرسال تايم شيت للاعتماد', $date ?: implode(',', $ids), $n . ' سجل'); $msg = 'تم إرسال ' . $n . ' سجل للاعتماد' . ($date ? ' ليوم ' . $date : '') . '.'; }
  }
  if ($act === 'ts_reject') {
    $ids = array_map(fn($v) => preg_replace('/[^a-f0-9]/', '', (string)$v), (array)($_POST['ids'] ?? [$_POST['id'] ?? ''])); $why = sigma_clean($_POST['why'] ?? '', 200); $n = 0;
    if (mb_strlen($why) < 3) $msg = 'اكتب سبب الرفض.';
    else {
      foreach ($ids as $k) if (isset($all[$k]) && empty($all[$k]['approved'])) { $all[$k]['rej'] = ['by' => $meName, 'at' => date('c'), 'why' => $why]; unset($all[$k]['sent']); $n++; }
      if (!$n) $msg = 'السجل معتمد أو غير موجود. يُلغى اعتماد المعتمد أولاً.';
      else { sigma_json_put('ts.json', $all); sg_audit('رفض تايم شيت', implode(',', array_map(fn($k) => ($eq[$all[$k]['eq'] ?? '']['code'] ?? '') . ' ' . ($all[$k]['date'] ?? ''), array_filter($ids, fn($k) => isset($all[$k])))), $why); $msg = 'تم رفض ' . $n . ' سجل بسبب: ' . $why . '. يُعدّل ويُرسل مرة أخرى.'; }
    }
  }
  if ($act === 'ts_approve_month') { // bulk approval of a whole month, main admin only
    $ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_POST['m'] ?? '') ? $_POST['m'] : ''; $n = 0;
    if (!sg_is_admin()) $msg = 'الاعتماد الجماعي للشهر للأدمن الرئيسي.';
    elseif (!$ym) $msg = 'اختر الشهر.';
    else {
      foreach ($all as $k => $x) if (substr($x['date'], 0, 7) === $ym && in_array(ts_state($x), ['draft', 'sent'], true)) { $all[$k]['approved'] = ['by' => $meName, 'at' => date('c'), 'bulk' => $ym]; $n++; }
      if (!$n) $msg = 'لا توجد سجلات بانتظار الاعتماد في هذا الشهر.';
      else { sigma_json_put('ts.json', $all); sg_audit('اعتماد جماعي لشهر تايم شيت', $ym, $n . ' سجل'); $msg = 'تم اعتماد ' . $n . ' سجل في شهر ' . $ym . '. بقي المرفوض كما هو.'; }
    }
  }
  if ($act === 'ts_std') { // standard working hours a day, for overtime
    $v = trim(str_replace([',', '٫'], '.', sd_digits((string)($_POST['std'] ?? ''))));
    if (!sg_is_admin()) $msg = 'ساعات اليوم الأساسية يحددها الأدمن الرئيسي.';
    elseif ($v !== '' && (!is_numeric($v) || (float)$v <= 0 || (float)$v > 24)) $msg = 'ساعات اليوم الأساسية رقم بين 1 و24، أو اتركها فارغة لتعود إلى 10.';
    else {
      $st = sigma_json('settings.json', []); $old = $st['ts_std'] ?? '';
      if ($v === '') unset($st['ts_std']); else $st['ts_std'] = round((float)$v, 2);
      sigma_json_put('settings.json', $st); sg_audit('ساعات اليوم الأساسية للتايم شيت', $old === '' ? '10' : (string)$old, $v === '' ? '10' : $v);
      $msg = $v === '' ? 'رجعت ساعات اليوم الأساسية لـ 10 ساعات.' : 'تم حفظ ساعات اليوم الأساسية: ' . $v . ' ساعة. ما يزيد عليها في اليوم يُحسب إضافياً.';
    }
  }
  if ($act === 'ts_unapprove') {
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? '');
    if (empty($all[$id]['approved'])) $msg = 'السجل غير معتمد أصلاً.';
    else { $all[$id]['approved'] = null; sigma_json_put('ts.json', $all); sg_audit('إلغاء اعتماد دوام', $eq[$all[$id]['eq']]['code'] ?? '', $all[$id]['date']); $msg = 'أُلغي اعتماد السجل ويمكن تعديله الآن.'; }
  }
}

if (in_array($act, ['lk_start', 'lk_move', 'lk_end'], true)) {
  $links = ts_links(); $eq = fl_eq(); $dr = fl_drivers();
  $did = preg_replace('/[^a-f0-9]/', '', $_POST['drv'] ?? ''); $eid = preg_replace('/[^a-f0-9]/', '', $_POST['eq'] ?? '');
  $at = ts_dt($_POST['at'] ?? ''); $shift = array_key_exists($_POST['shift'] ?? '', TS_SHIFTS) ? (string)($_POST['shift'] ?? '') : '';
  $open = $did ? ts_open_link($did, $links) : null;
  if (!isset($dr[$did])) $msg = 'اختر السائق.';
  elseif (!$at) $msg = 'اكتب التاريخ والساعة.';
  elseif ($act === 'lk_start') {
    if (!isset($eq[$eid])) $msg = 'اختر المعدة بكودها.';
    elseif (($dr[$did]['status'] ?? '') === 'off') $msg = 'السائق متوقف عن العمل في سجله.';
    elseif ($open) $msg = 'السائق مرتبط الآن بالمعدة ' . ($eq[$open['eq']]['code'] ?? '') . '. استخدم «نقل السائق».';
    elseif ($e = ts_link_clash($did, $eid, $at, '', $shift, $links)) $msg = $e;
    else {
      $id = fl_id(); $links[$id] = ['id' => $id, 'drv' => $did, 'eq' => $eid, 'start' => $at, 'end' => '', 'shift' => $shift, 'by' => $meName, 'at' => date('c')];
      sigma_json_put('links.json', $links); sg_audit('ربط سائق بمعدة', $dr[$did]['code'], $dr[$did]['name'] . ' ← ' . $eq[$eid]['code'] . ' من ' . $at);
      $msg = 'تم ربط ' . $dr[$did]['name'] . ' بالمعدة ' . $eq[$eid]['code'] . ' من ' . $at . '.';
    }
  } elseif (!$open) $msg = 'السائق غير مرتبط بمعدة الآن.';
  elseif ($at <= $open['start']) $msg = 'وقت النقل أو الإنهاء يجب أن يكون بعد بداية الربط الحالي (' . $open['start'] . ').';
  elseif ($act === 'lk_end') {
    $links[$open['id']]['end'] = $at; $links[$open['id']]['end_by'] = $meName; sigma_json_put('links.json', $links);
    sg_audit('إنهاء ربط سائق', $dr[$did]['code'], ($eq[$open['eq']]['code'] ?? '') . ' حتى ' . $at);
    $msg = 'تم إنهاء ربط ' . $dr[$did]['name'] . ' بالمعدة ' . ($eq[$open['eq']]['code'] ?? '') . ' في ' . $at . '.';
  } else {
    $test = $links; $test[$open['id']]['end'] = $at;
    if (!isset($eq[$eid])) $msg = 'اختر المعدة الجديدة.';
    elseif ($eid === $open['eq']) $msg = 'السائق على هذه المعدة أصلاً.';
    elseif ($e = ts_link_clash($did, $eid, $at, '', $shift, $test)) $msg = $e;
    else {
      $test[$open['id']]['end_by'] = $meName; $id = fl_id();
      $test[$id] = ['id' => $id, 'drv' => $did, 'eq' => $eid, 'start' => $at, 'end' => '', 'shift' => $shift, 'by' => $meName, 'at' => date('c'), 'from_link' => $open['id']];
      sigma_json_put('links.json', $test);
      sg_audit('نقل سائق بين معدتين', $dr[$did]['code'], ($eq[$open['eq']]['code'] ?? '') . ' ← ' . $eq[$eid]['code'] . ' في ' . $at);
      $msg = 'تم نقل ' . $dr[$did]['name'] . ' من ' . ($eq[$open['eq']]['code'] ?? '') . ' إلى ' . $eq[$eid]['code'] . ' في ' . $at . '.';
    }
  }
}

// Ahmed, 21 Dec 2026: the approved timesheet of a contract for a month goes to the client's official e-mail from here, and the send is logged
// on the client's page. Only when every line of that month is approved; the lines themselves are not touched.
if ($act === 'ts_mail') {
  require_once __DIR__ . '/../../api/tsdoc-lib.php';
  $mc = sd_contracts()[preg_replace('/[^a-f0-9]/', '', (string)($_POST['c'] ?? ''))] ?? null; $mym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)($_POST['m'] ?? '')) ? $_POST['m'] : '';
  if (!$mc || $mym === '') $msg = 'العقد أو الشهر غير صحيح.';
  elseif (($why = tsd_block($mc, tsd_lines($mc, $mym))) !== '') $msg = 'لم يُرسل التايم شيت: ' . $why;
  elseif (!sd_rate('tsmail-' . $mc['id'] . '-' . $mym, 3, 3600)) $msg = 'أُرسل هذا التايم شيت عدة مرات في هذه الساعة. انتظر قليلاً.';
  else {
    $ok = tsd_send($mc, $mym, tsd_lines($mc, $mym));
    sg_audit($ok ? 'إرسال التايم شيت المعتمد للعميل' : 'تعذّر إرسال التايم شيت المعتمد', $mc['no'], tsd_month_label($mym) . ' · ' . $mc['req']['email']);
    $msg = $ok ? 'أُرسل التايم شيت المعتمد لشهر ' . tsd_month_label($mym) . ' للعقد ' . $mc['no'] . ' إلى ' . $mc['req']['email'] . '، وسُجّل في صفحة العميل.' : 'تعذّر إرسال الإيميل. حاول مرة أخرى بعد قليل.';
  }
}
