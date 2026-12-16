<?php
// Timesheet actions: quick day entry, copy the previous day, bulk entry, edit/delete, approval, and driver-to-equipment links.
if (!defined('SIGMA_DATA')) exit;
$meName = sg_me()['name'] ?? $who;

if (in_array($act, ['ts_add', 'ts_copy', 'ts_bulk', 'ts_edit', 'ts_del', 'ts_approve', 'ts_unapprove'], true)) {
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
        $all[$id] = array_merge($old, $r, ['upd' => date('c'), 'upd_by' => $meName]); sigma_json_put('ts.json', $all);
        sg_audit('تعديل دوام', $eq[$r['eq']]['code'], $old['from'] . '–' . $old['to'] . ' ← ' . $r['from'] . '–' . $r['to'] . ' (' . ts_fmt($r['hrs']) . ' س)');
        $msg = 'حُفظ التعديل. مجموع المعدة في هذا اليوم ' . ts_fmt($dayTotal($r['date'], $r['eq'], $all)) . ' ساعة.';
      }
    }
  }

  if ($act === 'ts_approve') {
    $date = ts_date($_POST['date'] ?? ''); $ids = array_map(fn($v) => preg_replace('/[^a-f0-9]/', '', (string)$v), (array)($_POST['ids'] ?? [])); $n = 0;
    foreach ($all as $k => $x) if (empty($x['approved']) && (($date && $x['date'] === $date) || in_array($k, $ids, true))) { $all[$k]['approved'] = ['by' => $meName, 'at' => date('c')]; $n++; }
    if (!$n) $msg = 'لا توجد سجلات غير معتمدة هنا.';
    else { sigma_json_put('ts.json', $all); sg_audit('اعتماد تايم شيت', $date ?: implode(',', $ids), $n . ' سجل'); $msg = 'تم اعتماد ' . $n . ' سجل' . ($date ? ' ليوم ' . $date : '') . '.'; }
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
