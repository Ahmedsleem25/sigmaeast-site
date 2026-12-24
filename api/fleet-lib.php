<?php
// Fleet: individual equipment (no photos), numbered asphalt crews, drivers/operators, official documents per item, and bookings with conflict checks.
if (!defined('SIGMA_DATA')) exit;

// spray: the Isuzu «وايت رش MC» (sprays MC1/RC2/MC70 for asphalt work), listed next to the asphalt crew but not part of a crew (Ahmed, Dec 16 2026)
const FL_KINDS = ['paver' => 'فرادة أسفلت', 'steel' => 'رصاصة استيل', 'tire' => 'رصاصة كفرات أسفلت', 'spray' => 'وايت رش MC (رش مواد الأسفلت)', 'grader' => 'جريدر', 'excavator' => 'حفار / بوكلين',
  'soil' => 'رصاصة ترابية', 'water' => 'تنكر مياه', 'other' => 'أخرى'];
const FL_CREW_KINDS = ['paver', 'steel', 'tire']; // an asphalt crew = paver + steel roller + tire roller
const FL_STATUS = ['available' => 'متاحة', 'rented' => 'مؤجرة', 'maintenance' => 'صيانة'];
// fleet models already on the website: quick-fill for the add form (chassis numbers are always typed by the admin)
const FL_MODELS = ['SG27-C5' => ['grader', 'SHANTUI'], 'SE220' => ['excavator', 'SHANTUI'], 'SR12-B6' => ['soil', 'SHANTUI'], 'STR100C-8C' => ['steel', 'SANY'],
  'SPR160C-8' => ['tire', 'SANY'], 'SSP90C-8C' => ['paver', 'SANY'], 'SPS60-C6' => ['paver', 'SHANTUI'],
  '18 TON' => ['water', 'MAN'], 'MC1/RC2/MC70' => ['spray', 'ISUZU']];
// official documents and service dates, per equipment and per driver (each item on its own)
const FL_DOCS_EQ = ['customs' => 'البطاقة الجمركية', 'tuv' => 'شهادة / رخصة TÜV', 'ins' => 'التأمين'];
const FL_DOCS_DRV = ['lic' => 'رخصة السائق / المشغّل', 'permits' => 'هوية السائق', 'tuv' => 'شهادة TÜV للمشغّل', 'bank' => 'الحساب البنكي'];
const FL_DOCS_NOEXP = ['permits', 'bank']; // no expiry date needed
const FL_DOCS_OPT = ['bank']; // not an official paper: never counted as missing (Ahmed, 24 Dec 2026)
// vehicles (the MAN water tanker and the Isuzu «وايت رش MC», which sprays MC1/RC2/MC70 for asphalt work) have their own papers, different from the heavy equipment (Ahmed, Dec 16 2026)
const FL_VEH_KINDS = ['water', 'spray'];
const FL_DOCS_VEH = ['vlic' => 'رخصة السيارة', 'reg' => 'الاستمارة', 'dlic' => 'رخصة السائق', 'vins' => 'تأمين السيارة', 'dmed' => 'التأمين الطبي للسائق', 'insp' => 'الفحص الدوري (الموعد القادم)'];
// Ahmed, 22 Dec 2026: oil changes go by the hour meter (equipment) or the odometer (water tanker and spray truck) on the meters page,
// and the periodic inspection is for those two vehicles only. These labels stay so a paper recorded under the old rows still reads.
const FL_DOCS_OLD = ['svc' => 'تغيير الفلاتر والزيوت (الموعد القادم)', 'insp' => 'الفحص الدوري (الموعد القادم)'];
function fl_is_vehicle($e) { return in_array($e['kind'] ?? '', FL_VEH_KINDS, true); }
// the papers kept for one item: driver, vehicle, or heavy equipment
function fl_doc_kinds($owner, $item = null) { return $owner === 'drv' ? FL_DOCS_DRV : ($item && fl_is_vehicle($item) ? FL_DOCS_VEH : FL_DOCS_EQ); }
function fl_doc_label($owner, $kind) { return ($owner === 'drv' ? FL_DOCS_DRV : FL_DOCS_EQ + FL_DOCS_VEH + FL_DOCS_OLD)[$kind] ?? 'ورقة'; }
const FL_SOON = 30; // days before expiry that count as "ends soon"

// an Isuzu entered before the spray kind existed (kind water, model MC1/RC2/MC70 or brand Isuzu) reads as spray; it is saved that way on its next edit
function fl_kind_fix($e) {
  if (is_array($e) && ($e['kind'] ?? '') === 'water' && (stripos($e['model'] ?? '', 'MC1') !== false || strcasecmp(trim($e['brand'] ?? ''), 'ISUZU') === 0)) $e['kind'] = 'spray';
  return $e;
}
function fl_eq() { return fl_tags(array_map('fl_kind_fix', sigma_json('equipment.json'))); }
// Each machine's number by type (Ahmed, 22 Dec 2026: «الحفار يبدء ex- وبعدها اخر 3 ارقام في الرقم التسلسلي وهكذا لكل نوع معده او سياره»):
// the type's letters, then the last 3 digits of the chassis number (the plate's when there is no chassis). Worked out when read, never saved,
// so a registered machine stays as it was recorded; two machines of one type with the same last 3 digits both show 4.
const FL_TAG = ['excavator' => 'EX', 'soil' => 'SR', 'grader' => 'GR', 'paver' => 'PV', 'tire' => 'TR', 'steel' => 'DR', 'water' => 'WT', 'spray' => 'SP', 'other' => 'EQ'];
function fl_tag_digits($e) { $d = preg_replace('/\D/', '', (string)($e['chassis'] ?? '')); if (strlen($d) < 3) { $p = preg_replace('/\D/', '', (string)($e['plate'] ?? '')); if (strlen($p) > strlen($d)) $d = $p; }
  if ($d === '') $d = preg_replace('/\D/', '', (string)($e['code'] ?? '')); return $d; } // no digits at all: the internal number, so no SG-EQ shows (22 Dec 2026)
function fl_tags($eq) {
  $base = []; foreach ($eq as $id => $e) { if (!is_array($e)) continue; $d = fl_tag_digits($e); $base[$id] = $d === '' ? '' : (FL_TAG[$e['kind'] ?? 'other'] ?? 'EQ') . '-' . str_pad(substr($d, -3), 3, '0', STR_PAD_LEFT); }
  $cnt = array_count_values(array_filter($base, 'strlen'));
  foreach ($eq as $id => $e) { if (!is_array($e)) continue; $t = $base[$id] ?? '';
    if ($t !== '' && $cnt[$t] > 1) { $d = fl_tag_digits($e); $t = (FL_TAG[$e['kind'] ?? 'other'] ?? 'EQ') . '-' . str_pad(substr($d, -4), 4, '0', STR_PAD_LEFT); }
    $eq[$id]['tag'] = $t !== '' ? $t : (string)($e['code'] ?? ''); }
  return $eq;
}
function fl_eq_put($eq) { foreach ($eq as $id => $e) if (is_array($e)) unset($eq[$id]['tag']); sigma_json_put('equipment.json', $eq); }
function fl_no($e) { return (string)($e['tag'] ?? ($e['code'] ?? '')); }
function fl_crews() { $c = sigma_json('crews.json'); uasort($c, fn($a, $b) => $a['no'] <=> $b['no']); return $c; }
function fl_drivers() { return sigma_json('drivers.json'); }
function fl_docs() { return sigma_json('docs.json'); }
function fl_bookings() { return sigma_json('bookings.json'); }
function fl_id() { return bin2hex(random_bytes(6)); }
function fl_next_code($list, $prefix) {
  $n = 0; foreach ($list as $x) if (preg_match('/^' . preg_quote($prefix, '/') . '(\d+)$/', $x['code'] ?? '', $m)) $n = max($n, (int)$m[1]);
  return $prefix . str_pad((string)($n + 1), 3, '0', STR_PAD_LEFT);
}
function fl_eq_label($e) { return fl_no($e) . ' · ' . ($e['name'] ?? '') . (!empty($e['chassis']) ? ' · هيكل ' . $e['chassis'] : ''); }
function fl_crew_members($crewId, $eq = null) { $eq = $eq ?? fl_eq(); return array_filter($eq, fn($e) => ($e['crew'] ?? '') === $crewId); }
function fl_crew_missing($crewId, $eq = null) { $have = array_column(fl_crew_members($crewId, $eq), 'kind'); return array_values(array_diff(FL_CREW_KINDS, $have)); }

// document state: valid / soon / expired / missing
function fl_doc_state($d, $today = null) {
  $today = $today ?? date('Y-m-d');
  if (!$d) return 'missing';
  if (empty($d['exp'])) return 'valid';
  if ($d['exp'] < $today) return 'expired';
  return $d['exp'] <= date('Y-m-d', strtotime("+" . FL_SOON . " days", strtotime($today))) ? 'soon' : 'valid';
}
const FL_DOC_ST = ['valid' => ['سارية', 'ok'], 'soon' => ['تنتهي قريباً', 'wr'], 'expired' => ['منتهية', 'dg'], 'missing' => ['غير مرفوعة', '']];
function fl_doc_of($docs, $owner, $oid, $kind) { foreach ($docs as $d) if ($d['owner'] === $owner && $d['oid'] === $oid && $d['kind'] === $kind) return $d; return null; }
// alerts for the dashboard: expired or ending-soon documents and service dates, per equipment and driver
function fl_alerts() {
  $out = []; $docs = fl_docs();
  $eq = null;
  foreach ($docs as $d) { $s = fl_doc_state($d); if ($s !== 'expired' && $s !== 'soon') continue;
    // a row that no longer belongs to this machine (the old oil-change date, or the inspection on equipment) stays saved but raises no alert
    if (($d['owner'] ?? '') === 'eq' && isset(FL_DOCS_OLD[$d['kind'] ?? ''])) { $eq ??= fl_eq(); if (!isset(fl_doc_kinds('eq', $eq[$d['oid'] ?? ''] ?? null)[$d['kind']])) continue; }
    $out[] = $d + ['st' => $s]; }
  usort($out, fn($a, $b) => strcmp($a['exp'], $b['exp']));
  return $out;
}

// ---------- bookings ----------
// a booking targets one machine ("eq:<id>") or a whole crew ("crew:<id>"); a crew booking blocks each of its machines
function fl_targets_eq($target, $eq = null) {
  [$t, $id] = array_pad(explode(':', (string)$target, 2), 2, '');
  if ($t === 'eq') return [$id];
  if ($t === 'crew') return array_keys(fl_crew_members($id, $eq));
  return [];
}
function fl_overlap($a1, $a2, $b1, $b2) { return $a1 <= $b2 && $b1 <= $a2; }
// returns a list of conflicts [booking, equipment id] for a proposed booking
function fl_conflicts($target, $from, $to, $skipId = '', $bookings = null, $eq = null) {
  $eq = $eq ?? fl_eq(); $bookings = $bookings ?? fl_bookings(); $mine = fl_targets_eq($target, $eq); $out = [];
  foreach ($bookings as $b) {
    if ($b['id'] === $skipId || ($b['state'] ?? '') === 'cancelled') continue;
    if (!fl_overlap($from, $to, $b['from'], $b['to'])) continue;
    $hit = array_intersect($mine, fl_targets_eq($b['target'], $eq));
    foreach ($hit as $eid) $out[] = ['b' => $b, 'eq' => $eid];
  }
  return $out;
}
function fl_target_label($target, $eq = null, $crews = null) {
  [$t, $id] = array_pad(explode(':', (string)$target, 2), 2, '');
  if ($t === 'crew') { $c = ($crews ?? fl_crews())[$id] ?? null; return $c ? $c['name'] . ' كامل' : 'طقم محذوف'; }
  $e = ($eq ?? fl_eq())[$id] ?? null; return $e ? fl_eq_label($e) : 'معدة محذوفة';
}
// what a machine is doing on a given day: '' free, or the booking
function fl_day_booking($eid, $day, $bookings, $eq) {
  foreach ($bookings as $b) if (($b['state'] ?? '') !== 'cancelled' && $day >= $b['from'] && $day <= $b['to'] && in_array($eid, fl_targets_eq($b['target'], $eq), true)) return $b;
  return null;
}

// ---------- idle equipment (not rented now), for the team to work on, and the site's order (Ahmed, Dec 16 2026) ----------
// idle: status «متاحة» and no rental or maintenance booking today. since: the last return from a client, else the end of its
// last booking, else when it was added. next: its next booking, if one is coming.
function fl_idle($today = null) {
  $today = $today ?? date('Y-m-d'); $eq = fl_eq(); $bk = fl_bookings(); $out = [];
  $back = []; // last return per machine, from the handover records
  foreach (sigma_json('contracts.json') as $c) foreach ($c['handover'] ?? [] as $h) if (($h['dir'] ?? '') === 'in' && !empty($h['eid']) && ($h['date'] ?? '') > ($back[$h['eid']] ?? '')) $back[$h['eid']] = $h['date'];
  foreach ($eq as $id => $e) {
    if (!is_array($e) || ($e['status'] ?? '') !== 'available' || fl_day_booking($id, $today, $bk, $eq)) continue;
    $last = ''; $next = null;
    foreach ($bk as $b) {
      if (($b['state'] ?? '') === 'cancelled' || !in_array($id, fl_targets_eq($b['target'], $eq), true)) continue;
      if ($b['to'] < $today && $b['to'] > $last) $last = $b['to'];
      if ($b['from'] > $today && (!$next || $b['from'] < $next['from'])) $next = $b;
    }
    $since = max($back[$id] ?? '', $last) ?: substr($e['created'] ?? '', 0, 10);
    $out[$id] = $e + ['since' => $since, 'days' => $since ? max(0, (int)((strtotime($today) - strtotime($since)) / 86400)) : null, 'next' => $next, 'how' => isset($back[$id]) && $back[$id] >= $last ? 'back' : ($last ? 'booking' : 'added')];
  }
  uasort($out, fn($a, $b) => [$b['days'] ?? -1, $a['code'] ?? ''] <=> [$a['days'] ?? -1, $b['code'] ?? '']);
  return $out;
}
// for the website: how many machines of each model are idle now, and how many full asphalt crews. Counts only, no names or clients.
function fl_avail_public() {
  $idle = fl_idle(); $m = [];
  foreach ($idle as $e) { $k = strtoupper(trim($e['model'] ?? '')); if ($k !== '') $m[$k] = ($m[$k] ?? 0) + 1; }
  $crews = 0; foreach (fl_crews() as $cid => $c) { $mem = fl_crew_members($cid); if (!fl_crew_missing($cid) && $mem && !array_diff_key($mem, $idle)) $crews++; }
  return ['models' => $m ?: new stdClass(), 'crews' => $crews, 'on' => (bool)array_filter(fl_eq(), 'is_array'), 'full' => fl_full_public() ?: new stdClass()];
}
// the number on the website (Ahmed, Dec 16 2026): he types how many of each category Sigma has; the site total is their sum.
// The asphalt set counts as three machines: paver, steel roller and tire roller. Kept apart from the fleet records, which may be incomplete.
const FL_SITE_CATS = ['grader' => ['جريدر', 1, ['grader']], 'excavator' => ['حفار', 1, ['excavator']], 'soil' => ['رصاصة ترابية', 1, ['soil']],
  'asph' => ['طقم أسفلت (3 معدات: فرادة + رصاصة استيل + رصاصة كفرات)', 3, []], 'water' => ['تنكر مياه', 1, ['water']], 'spray' => ['وايت رش MC', 1, ['spray']]];
function fl_site_counts() { $c = sigma_json('site-counts.json'); $o = []; foreach (FL_SITE_CATS as $k => $x) if (isset($c[$k]) && is_int($c[$k])) $o[$k] = $c[$k]; return $o; }
// null while he has typed nothing, so the site keeps its old count
function fl_site_total() { $c = fl_site_counts(); if (!$c) return null; $t = 0; foreach ($c as $k => $n) $t += $n * FL_SITE_CATS[$k][1]; return $t; }
// what the fleet records hold for each category, shown beside his number
function fl_site_registered() {
  $eq = array_filter(fl_eq(), 'is_array'); $o = [];
  foreach (FL_SITE_CATS as $k => $x) $o[$k] = $k === 'asph' ? count(fl_crews()) : count(array_filter($eq, fn($e) => in_array($e['kind'] ?? '', $x[2], true)));
  return $o;
}
// waiting list (Ahmed, Dec 16 2026): when every unit of a category is busy, the site keeps the card with «محجوزة حالياً» and the next free date,
// and a request for it still arrives, marked «قائمة انتظار». The admin shows those requests and says when a unit of the category is free.
const FL_CAT_MODEL = ['grader' => 'SG27-C5', 'excavator' => 'SE220', 'soil' => 'SR12-B6', 'asph' => 'CREW', 'water' => '18 TON', 'spray' => 'MC1/RC2/MC70'];
function fl_cat_of_row($row) { if (!empty($row['crew'])) return 'asph'; $k = array_search(strtoupper((string)($row['model'] ?? '')), FL_CAT_MODEL, true); return $k === false ? '' : $k; }
// the day a busy machine is free again: the day after the booking that covers today; '' when unknown (rented with no booking, or in maintenance)
function fl_free_on($id, $today, $bk, $eq) {
  $b = fl_day_booking($id, $today, $bk, $eq); if (!$b) return '';
  $end = $b['to'];
  for ($i = 0; $i < 30 && ($n = fl_day_booking($id, date('Y-m-d', strtotime($end . ' +1 day')), $bk, $eq)); $i++) $end = $n['to']; // back-to-back bookings
  return date('Y-m-d', strtotime($end . ' +1 day'));
}
// per category: n (his count, or the registered count while he typed none), busy, free, full, next (earliest known free day)
function fl_cat_state($today = null) {
  $today = $today ?? date('Y-m-d'); $idle = fl_idle($today); $eq = fl_eq(); $bk = fl_bookings(); $typed = fl_site_counts(); $reg = fl_site_registered(); $out = [];
  foreach (FL_SITE_CATS as $k => $x) {
    $dates = []; $busy = 0;
    if ($k === 'asph') {
      foreach (fl_crews() as $cid => $c) {
        $mem = fl_crew_members($cid, $eq); if (!$mem) continue;
        if (!fl_crew_missing($cid, $eq) && !array_diff_key($mem, $idle)) continue;
        $busy++; $d = ''; $unk = false;
        foreach ($mem as $mid => $m) if (!isset($idle[$mid])) { $f = fl_free_on($mid, $today, $bk, $eq); if ($f === '') $unk = true; elseif ($f > $d) $d = $f; }
        if (!$unk && $d !== '' && !fl_crew_missing($cid, $eq)) $dates[] = $d;
      }
    } else foreach ($eq as $id => $e) {
      if (!is_array($e) || !in_array($e['kind'] ?? '', $x[2], true) || isset($idle[$id])) continue;
      $busy++; $f = fl_free_on($id, $today, $bk, $eq); if ($f !== '') $dates[] = $f;
    }
    $n = $typed[$k] ?? $reg[$k]; $free = max(0, $n - $busy);
    $out[$k] = ['n' => $n, 'busy' => min($busy, $n), 'free' => $free, 'full' => $n > 0 && $free === 0, 'next' => $dates ? min($dates) : null];
  }
  return $out;
}
// for the website: the categories that are fully busy, by model code (CREW for the asphalt set), with the next free day or null
function fl_full_public() { $o = []; foreach (fl_cat_state() as $k => $s) if ($s['full']) $o[FL_CAT_MODEL[$k]] = $s['next']; return $o; }
// a new request: mark each row whose category is fully busy now (decided here, not by the browser)
function fl_wait_mark($rec) {
  $st = fl_cat_state(); $cats = [];
  foreach ($rec['items'] ?? [] as $i => $row) { $k = fl_cat_of_row($row); if ($k !== '' && !empty($st[$k]['full'])) { $rec['items'][$i]['wait'] = 1; $cats[$k] = $st[$k]['next']; } }
  if ($cats) $rec['wait'] = ['cats' => $cats, 'at' => date('c')];
  return $rec;
}
// waiting requests still open, with whether a unit of their category is free now (the alert to call the client)
const FL_WAIT_DONE = ['وافق العميل', 'تم التسليم', 'تم التحصيل', 'ملغي'];
function fl_wait_list($reqs) {
  $st = fl_cat_state(); $o = [];
  foreach ($reqs as $r) {
    if (empty($r['wait']['cats']) || in_array($r['status'] ?? '', FL_WAIT_DONE, true)) continue;
    $cats = []; foreach (array_keys($r['wait']['cats']) as $k) if (isset(FL_SITE_CATS[$k])) $cats[$k] = $st[$k];
    $o[] = ['r' => $r, 'cats' => $cats, 'ready' => (bool)array_filter($cats, fn($s) => $s['free'] > 0)];
  }
  usort($o, fn($a, $b) => [$b['ready'], $a['r']['ts'] ?? ''] <=> [$a['ready'], $b['r']['ts'] ?? '']);
  return $o;
}

// ---------- meters and oil changes (Ahmed, 22 Dec 2026) ----------
// «تغير الزيوت يتوقف علي عدد الساعات للمعده والوايت والتنكر يتوقف علي عدد الكيلوميتر»: equipment counts hours, the two vehicles count kilometres.
// meters.json: every[kind] and every_eq[id] = how many hours/km between oil changes (typed by the team, no default),
// m[id] = ['r' => readings, 'o' => oil changes], each entry {id, d, v, by, at, note, new}. Nothing in equipment.json is touched.
function mt_all() { $d = sigma_json('meters.json'); return ['every' => (array)($d['every'] ?? []), 'every_eq' => (array)($d['every_eq'] ?? []), 'm' => (array)($d['m'] ?? [])]; }
function mt_put($d) { sigma_json_put('meters.json', $d); }
function mt_unit($e) { return fl_is_vehicle($e) ? 'km' : 'h'; }
function mt_unit_tx($e, $long = false) { return fl_is_vehicle($e) ? ($long ? 'كيلومتر' : 'كم') : 'ساعة'; }
function mt_every($e, $all = null) { $all ??= mt_all(); $v = (float)($all['every_eq'][$e['id'] ?? ''] ?? 0); return $v > 0 ? $v : (float)($all['every'][$e['kind'] ?? ''] ?? 0); }
// the latest entry by date then time it was written; a reading taken at an oil change counts as a reading too
function mt_last($list) { $b = null; foreach ((array)$list as $x) if (!$b || [$x['d'], $x['at'] ?? ''] > [$b['d'], $b['at'] ?? '']) $b = $x; return $b; }
function mt_state($e, $all = null, $today = null) {
  $all ??= mt_all(); $m = $all['m'][$e['id'] ?? ''] ?? []; $r = (array)($m['r'] ?? []); $o = (array)($m['o'] ?? []);
  $cur = mt_last(array_merge($r, $o)); $oil = mt_last($o); $every = mt_every($e, $all);
  $st = ['cur' => $cur, 'oil' => $oil, 'every' => $every, 'due' => null, 'left' => null, 'st' => 'none'];
  if (!$every) { $st['st'] = 'noevery'; return $st; }
  if (!$oil) { $st['st'] = 'nooil'; return $st; }
  $st['due'] = (float)$oil['v'] + $every; $st['left'] = $st['due'] - (float)($cur['v'] ?? $oil['v']);
  $st['st'] = $st['left'] <= 0 ? 'late' : ($st['left'] <= $every * 0.1 ? 'soon' : 'ok');
  return $st;
}

// a machine's number by its internal code (contracts and handovers keep the internal code as their key; Ahmed, 22 Dec 2026: «SG-EQ-001 الكود ده امسحه الكود هو EX-319»)
function fl_code_tag($code) { static $m = null; if ($m === null) { $m = []; foreach (fl_eq() as $e) if (is_array($e) && ($e['code'] ?? '') !== '') $m[$e['code']] = fl_no($e); } return $m[$code] ?? (string)$code; }
