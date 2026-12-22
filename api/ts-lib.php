<?php
// Timesheet: daily hours per equipment (with or without a driver), driver-to-equipment links with dated transfers,
// conflict checks (one driver on two machines, or one machine with two drivers at the same time), and monthly totals.
if (!defined('SIGMA_DATA')) exit;

const TS_SHIFTS = ['' => 'بدون وردية', 'day' => 'وردية نهارية', 'night' => 'وردية ليلية'];
const TS_ATT = ['breaker' => 'الدقاق', 'bucket' => 'الباكت'];

function sd_digits_safe($v) { return function_exists('sd_digits') ? sd_digits($v) : strtr($v, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','٫'=>'.']); }
function ts_all() { return sigma_json('ts.json'); }
function ts_links() { return sigma_json('links.json'); }
function ts_time($v) { return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$v) ? (string)$v : ''; }
function ts_date($v) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) && strtotime($v) ? (string)$v : ''; }
function ts_dt($v) { $v = str_replace('T', ' ', trim((string)$v)); return preg_match('/^\d{4}-\d{2}-\d{2} ([01]\d|2[0-3]):[0-5]\d$/', $v) && strtotime($v) ? $v : ''; }
// absolute start/end in minutes; a "to" at or before "from" runs past midnight into the next day
function ts_span($date, $from, $to) {
  $s = (int)(strtotime($date . ' ' . $from) / 60); $e = (int)(strtotime($date . ' ' . $to) / 60);
  if ($e <= $s) $e += 1440;
  return [$s, $e];
}
function ts_hours($from, $to) { [$s, $e] = ts_span('2000-01-01', $from, $to); return round(($e - $s) / 60, 2); }
function ts_fmt($h) { $h = round((float)$h, 2); return rtrim(rtrim(number_format($h, 2, '.', ''), '0'), '.'); }

// the driver linked to a machine at a moment (shift picks between two linked drivers on separate shifts)
function ts_link_driver($eqId, $date, $from, $shift = '', $links = null) {
  $at = $date . ' ' . $from; $hit = [];
  foreach ($links ?? ts_links() as $l) if ($l['eq'] === $eqId && $l['start'] <= $at && ($l['end'] === '' || $l['end'] > $at)) $hit[] = $l;
  if (count($hit) === 1) return $hit[0]['drv'];
  foreach ($hit as $l) if ($shift !== '' && ($l['shift'] ?? '') === $shift) return $l['drv'];
  return '';
}
function ts_link_eq($drvId, $date, $from, $links = null) {
  $at = $date . ' ' . $from;
  foreach ($links ?? ts_links() as $l) if ($l['drv'] === $drvId && $l['start'] <= $at && ($l['end'] === '' || $l['end'] > $at)) return $l['eq'];
  return '';
}
function ts_open_link($drvId, $links = null) { foreach ($links ?? ts_links() as $l) if ($l['drv'] === $drvId && $l['end'] === '') return $l; return null; }

// a link may not overlap another link of the same driver, nor of the same machine unless both are on separate named shifts
function ts_link_clash($drv, $eq, $start, $end, $shift, $links, $skip = '') {
  foreach ($links as $l) {
    if ($l['id'] === $skip) continue;
    $over = $start < ($l['end'] === '' ? '9999' : $l['end']) && ($end === '' ? '9999' : $end) > $l['start'];
    if (!$over) continue;
    if ($l['drv'] === $drv) return 'السائق مرتبط بمعدة أخرى في هذه الفترة. استخدم «نقل السائق» أو أنهِ ربطه أولاً.';
    if ($l['eq'] === $eq && !($shift !== '' && ($l['shift'] ?? '') !== '' && $shift !== $l['shift'])) return 'المعدة مرتبطة بسائق آخر في هذه الفترة. سجّل كل سائق بوردية منفصلة (نهارية/ليلية) أو أنهِ الربط الآخر.';
  }
  return '';
}

// conflicts for one timesheet line against the rest
function ts_conflict($r, $all, $skip = '') {
  [$s, $e] = ts_span($r['date'], $r['from'], $r['to']);
  foreach ($all as $x) {
    if ($x['id'] === $skip || $x['id'] === $r['id']) continue;
    if (abs(strtotime($x['date']) - strtotime($r['date'])) > 86400 * 2) continue;
    [$xs, $xe] = ts_span($x['date'], $x['from'], $x['to']);
    if (!($s < $xe && $e > $xs)) continue;
    if ($x['eq'] === $r['eq']) return ['eq', $x];
    if ($r['drv'] !== '' && $x['drv'] === $r['drv']) return ['drv', $x];
  }
  return null;
}
function ts_conflict_msg($c, $eq, $dr) {
  [$k, $x] = $c; $t = $x['date'] . ' ' . $x['from'] . '–' . $x['to'];
  if ($k === 'eq') return 'المعدة ' . (fl_no($eq[$x['eq']] ?? [])) . ' مسجلة في نفس الوقت (' . $t . ')' . ($x['drv'] ? ' مع ' . ($dr[$x['drv']]['name'] ?? '') : '') . '. لسائقين على نفس المعدة سجّل ورديات منفصلة بأوقات لا تتداخل.';
  return 'السائق ' . ($dr[$x['drv']]['name'] ?? '') . ' مسجل على المعدة ' . (fl_no($eq[$x['eq']] ?? [])) . ' في نفس الوقت (' . $t . ').';
}
// a machine in a maintenance booking that day cannot log operating hours
function ts_in_maint($eqId, $date, $eq) {
  foreach (fl_bookings() as $b) if (($b['state'] ?? '') !== 'cancelled' && ($b['kind'] ?? '') === 'maint' && $b['from'] <= $date && $b['to'] >= $date && in_array($eqId, fl_targets_eq($b['target'], $eq), true)) return $b;
  return null;
}
// the rental (booking → quote → contract) a machine is on that day: fills the site and contract automatically
function ts_rental($eqId, $date, $eq) {
  foreach (fl_bookings() as $b) if (($b['state'] ?? '') !== 'cancelled' && ($b['kind'] ?? '') === 'rent' && $b['from'] <= $date && $b['to'] >= $date && in_array($eqId, fl_targets_eq($b['target'], $eq), true)) {
    $c = !empty($b['qid']) && function_exists('sd_contract_of') ? sd_contract_of($b['qid']) : null;
    return ['site' => $b['site'] ?? '', 'client' => $b['client'] ?? '', 'qid' => $b['qid'] ?? '', 'ref' => $b['ref'] ?? '', 'ctr' => $c && $c['state'] !== 'void' ? $c['id'] : '', 'ctr_no' => $c && $c['state'] !== 'void' ? $c['no'] : ''];
  }
  return null;
}

// timesheet states (final design file): draft, sent for approval, approved, rejected with a reason.
// Derived from the record, so lines saved before Dec 20 2026 read as draft or approved with nothing rewritten.
const TS_ST = ['draft' => ['مسودة', 'plain'], 'sent' => ['مرسل للاعتماد', 'pr'], 'ok' => ['معتمد', 'ok'], 'rej' => ['مرفوض', 'dg']];
function ts_state($r) { if (!empty($r['approved'])) return 'ok'; if (!empty($r['rej'])) return 'rej'; if (!empty($r['sent'])) return 'sent'; return 'draft'; }
function ts_pill($r) {
  $s = ts_state($r); $tip = $s === 'ok' ? ($r['approved']['by'] ?? '') : ($s === 'sent' ? ($r['sent']['by'] ?? '') : '');
  return '<span class="pill ' . TS_ST[$s][1] . '"' . ($tip !== '' ? ' title="' . e($tip) . '"' : '') . '>' . TS_ST[$s][0] . '</span>' . ($s === 'rej' ? '<br><small class="dgt">' . e($r['rej']['why'] ?? '') . '</small>' : '');
}
// standard hours of a working day, set by the main admin; overtime is counted only once it is set
// Ahmed, 20 Dec 2026: «اقصي عدد ساعات يومي 10 الاساسي والباقي اضافي» — 10 hours unless the main admin sets another number
const TS_STD_DEFAULT = 10;
function ts_std() { $h = (float)(sigma_json('settings.json', [])['ts_std'] ?? TS_STD_DEFAULT); return $h > 0 && $h <= 24 ? $h : TS_STD_DEFAULT; }
// waiting and downtime are parts of the from–to time; operating = total − waiting − downtime
function ts_parts($r) { $w = (float)($r['wait'] ?? 0); $d = (float)($r['down'] ?? 0); return ['op' => max(0, round($r['hrs'] - $w - $d, 2)), 'wait' => $w, 'down' => $d]; }
// overtime of one machine or driver: hours of each day above the standard day
function ts_ot($dayHours, $std) { if ($std <= 0) return 0; $o = 0; foreach ($dayHours as $h) $o += max(0, $h - $std); return round($o, 2); }
// days in a month (up to today) when a machine on a rental booking has no timesheet line and is not in maintenance
function ts_missing($ym, $all, $eq, $today = null) {
  $today = $today ?? date('Y-m-d'); $m1 = $ym . '-01'; $m2 = min(date('Y-m-t', strtotime($m1)), $today); $has = []; $miss = [];
  if ($m2 < $m1) return [];
  foreach ($all as $r) if (substr($r['date'], 0, 7) === $ym) $has[$r['eq'] . '|' . $r['date']] = 1;
  foreach (fl_bookings() as $b) {
    if (($b['state'] ?? '') === 'cancelled' || ($b['kind'] ?? '') !== 'rent' || $b['to'] < $m1 || $b['from'] > $m2) continue;
    foreach (fl_targets_eq($b['target'], $eq) as $eid) {
      if (!isset($eq[$eid]) || ($eq[$eid]['status'] ?? '') === 'retired') continue;
      for ($d = max($m1, $b['from']); $d <= min($m2, $b['to']); $d = date('Y-m-d', strtotime($d . ' +1 day')))
        if (empty($has[$eid . '|' . $d]) && !ts_in_maint($eid, $d, $eq)) $miss[$eid][$d] = 1;
    }
  }
  return array_map('array_keys', $miss);
}
// the month the close warning is about: the current month in its last 3 days, the previous month in the first 2 days
// (the renter approves within 48 hours of the month end)
function ts_close_month($today = null) {
  $t = $today ?? date('Y-m-d'); $last = date('Y-m-t', strtotime($t));
  if ($t >= date('Y-m-d', strtotime($last . ' -2 days'))) return [substr($t, 0, 7), $last];
  if ((int)substr($t, 8, 2) <= 2) { $pm = date('Y-m', strtotime(substr($t, 0, 7) . '-01 -1 day')); return [$pm, date('Y-m-t', strtotime($pm . '-01'))]; }
  return [null, null];
}
// timesheet of a contract in an invoice period: [lines, lines not approved]
function ts_of_contract($qid, $p1, $p2, $all = null) { $n = 0; $bad = 0; foreach ($all ?? ts_all() as $r) if (($r['qid'] ?? '') === $qid && $qid !== '' && $r['date'] >= $p1 && $r['date'] <= $p2) { $n++; if (ts_state($r) !== 'ok') $bad++; } return [$n, $bad]; }

// build and validate one line; returns [record, error]
function ts_build($in, $all, $eq, $dr, $links, $skip = '') {
  $date = ts_date($in['date'] ?? ''); $from = ts_time($in['from'] ?? ''); $to = ts_time($in['to'] ?? '');
  $eid = preg_replace('/[^a-f0-9]/', '', (string)($in['eq'] ?? '')); $shift = array_key_exists($in['shift'] ?? '', TS_SHIFTS) ? (string)($in['shift'] ?? '') : '';
  if (!$date) return [null, 'التاريخ غير صحيح.'];
  if ($date > date('Y-m-d', strtotime('+1 day'))) return [null, 'لا يُسجل دوام لتاريخ قادم.'];
  if (!isset($eq[$eid])) return [null, 'اختر المعدة بكودها.'];
  if (!$from || !$to || $from === $to) return [null, 'اكتب وقت البداية والنهاية (من – إلى).'];
  $dsel = (string)($in['drv'] ?? 'auto'); $src = 'manual';
  if ($dsel === 'none') { $did = ''; $src = 'none'; }
  elseif ($dsel === 'auto' || $dsel === '') { $did = ts_link_driver($eid, $date, $from, $shift, $links); $src = $did ? 'link' : 'none'; }
  else { $did = preg_replace('/[^a-f0-9]/', '', $dsel); if (!isset($dr[$did])) return [null, 'السائق غير موجود.']; }
  $hrs = ts_hours($from, $to);
  $rent = ts_rental($eid, $date, $eq);
  $site = sigma_clean($in['site'] ?? '', 120) ?: ($rent['site'] ?? ($eq[$eid]['site'] ?? ''));
  $att = []; if (($eq[$eid]['kind'] ?? '') === 'excavator') foreach (TS_ATT as $k => $l) { $v = (float)str_replace(',', '.', (string)($in['att_' . $k] ?? '')); if ($v > 0) $att[$k] = min($hrs, round($v, 2)); }
  if (array_sum($att) > $hrs + 0.001) return [null, 'ساعات الملحق أكثر من ساعات اليوم.'];
  $num = fn($k) => max(0, round((float)str_replace([',', '٫'], '.', sd_digits_safe((string)($in[$k] ?? ''))), 2));
  $wait = $num('wait'); $down = $num('down');
  if ($wait + $down > $hrs + 0.001) return [null, 'ساعات الانتظار والتوقف أكثر من ساعات اليوم.'];
  $r = ['id' => $skip ?: fl_id(), 'date' => $date, 'eq' => $eid, 'drv' => $did, 'src' => $src, 'from' => $from, 'to' => $to, 'hrs' => $hrs, 'shift' => $shift,
    'site' => $site, 'ctr' => $rent['ctr'] ?? '', 'qid' => $rent['qid'] ?? '', 'att' => $att, 'note' => sigma_clean($in['note'] ?? '', 200)] + ($wait > 0 ? ['wait' => $wait] : []) + ($down > 0 ? ['down' => $down] : []);
  if (ts_in_maint($eid, $date, $eq)) return [null, 'المعدة ' . fl_no($eq[$eid] ?? []) . ' في صيانة بهذا التاريخ حسب التقويم.'];
  if ($c = ts_conflict($r, $all, $skip)) return [null, ts_conflict_msg($c, $eq, $dr)];
  return [$r, ''];
}

// monthly totals: per machine and per driver (split by machine), with working days
function ts_month($month, $all = null) {
  $E = []; $D = [];
  foreach ($all ?? ts_all() as $r) {
    if (substr($r['date'], 0, 7) !== $month) continue;
    $e = &$E[$r['eq']]; $e = $e ?? ['hrs' => 0, 'days' => [], 'att' => [], 'nodrv' => 0, 'sites' => [], 'ctr' => [], 'n' => 0, 'ok' => 0, 'op' => 0, 'wait' => 0, 'down' => 0, 'dh' => [], 'st' => []];
    $e['hrs'] += $r['hrs']; $e['days'][$r['date']] = 1; $e['n']++; if (!empty($r['approved'])) $e['ok']++;
    $pp = ts_parts($r); foreach ($pp as $pk => $pv) $e[$pk] += $pv; $e['dh'][$r['date']] = ($e['dh'][$r['date']] ?? 0) + $r['hrs']; $sk = ts_state($r); $e['st'][$sk] = ($e['st'][$sk] ?? 0) + 1;
    foreach ($r['att'] ?? [] as $k => $v) $e['att'][$k] = ($e['att'][$k] ?? 0) + $v;
    if ($r['drv'] === '') $e['nodrv'] += $r['hrs'];
    if ($r['site'] !== '') $e['sites'][$r['site']] = 1; if ($r['ctr'] !== '') $e['ctr'][$r['ctr']] = 1;
    unset($e);
    if ($r['drv'] !== '') {
      $d = &$D[$r['drv']]; $d = $d ?? ['hrs' => 0, 'days' => [], 'by' => [], 'dh' => [], 'wait' => 0, 'down' => 0];
      $d['hrs'] += $r['hrs']; $d['days'][$r['date']] = 1; $d['dh'][$r['date']] = ($d['dh'][$r['date']] ?? 0) + $r['hrs']; $d['wait'] += (float)($r['wait'] ?? 0); $d['down'] += (float)($r['down'] ?? 0);
      $d['by'][$r['eq']] = $d['by'][$r['eq']] ?? ['hrs' => 0, 'days' => []]; $d['by'][$r['eq']]['hrs'] += $r['hrs']; $d['by'][$r['eq']]['days'][$r['date']] = 1;
      unset($d);
    }
  }
  return [$E, $D];
}
// a driver account sees only the driver record with the same mobile number
function ts_my_driver() {
  $me = sg_me(); if (($me['role'] ?? '') !== 'driver') return null;
  foreach (fl_drivers() as $d) if ($d['phone'] !== '' && $d['phone'] === ($me['phone'] ?? '')) return $d['id'];
  return '';
}

// Ahmed, 21 Dec 2026: «التيم شيت يعبه اتومتك يوميا ويمكن للمشرف او من عنده صلاحية التعديل فقط عند ربط العقد بمعدة».
// Once a day, each machine on a rental whose contract is in force gets a draft line for every day up to today that has none: the standard
// day from 07:00, with the driver linked to the machine. Fridays and maintenance days are left for the supervisor. It starts from the day the
// feature first ran, so earlier days and every line already recorded stay as they are; editing stays with whoever has the timesheet edit right.
const TS_AUTO_START = '07:00';
function ts_autofill($today = null) {
  if (getenv('SIGMA_TS_AUTO') === 'off') return 0; // local test server only
  $today = $today ?? date('Y-m-d'); $S = sigma_json('ts-auto.json');
  if (empty($S['from'])) $S['from'] = $today;
  if (($S['last'] ?? '') === $today) return 0;
  if (!function_exists('sd_contracts')) require_once __DIR__ . '/docs-lib.php';
  $all = ts_all(); $eq = fl_eq(); $dr = fl_drivers(); $links = ts_links(); $std = ts_std(); $n = 0; $has = [];
  foreach ($all as $r) $has[$r['eq'] . '|' . $r['date']] = 1;
  $ctrQ = []; foreach (sd_contracts() as $c) if ($c['state'] === 'active') $ctrQ[$c['qid']] = 1;
  $to = date('H:i', strtotime('2000-01-01 ' . TS_AUTO_START) + (int)round($std * 3600));
  foreach (fl_bookings() as $b) {
    if (($b['state'] ?? '') === 'cancelled' || ($b['kind'] ?? '') !== 'rent' || empty($b['qid']) || empty($ctrQ[$b['qid']])) continue;
    $d1 = max($S['from'], $b['from']); $d2 = min($today, $b['to']);
    for ($d = $d1; $d <= $d2; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
      if ((int)date('w', strtotime($d)) === 5) continue;
      foreach (fl_targets_eq($b['target'], $eq) as $eid) {
        if (!isset($eq[$eid]) || ($eq[$eid]['status'] ?? '') === 'retired' || !empty($has[$eid . '|' . $d])) continue;
        [$r, $err] = ts_build(['date' => $d, 'eq' => $eid, 'from' => TS_AUTO_START, 'to' => $to, 'drv' => 'auto', 'note' => 'تعبئة تلقائية: يراجعها المشرف ويعدّلها'], $all, $eq, $dr, $links);
        if ($err || !$r) continue;
        $r += ['auto' => 1, 'by' => 'تعبئة تلقائية', 'at' => date('c'), 'approved' => null];
        $all[$r['id']] = $r; $has[$eid . '|' . $d] = 1; $n++;
      }
    }
  }
  if ($n) { sigma_json_put('ts.json', $all); if (function_exists('sg_audit')) sg_audit('تعبئة التايم شيت تلقائياً', (string)$n . ' سطر', $today); }
  $S['last'] = $today; sigma_json_put('ts-auto.json', $S);
  return $n;
}
