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
const FL_DOCS_EQ = ['customs' => 'البطاقة الجمركية', 'tuv' => 'شهادة / رخصة TÜV', 'ins' => 'التأمين', 'svc' => 'تغيير الفلاتر والزيوت (الموعد القادم)', 'insp' => 'الفحص الدوري (الموعد القادم)'];
const FL_DOCS_DRV = ['lic' => 'رخصة السائق / المشغّل', 'permits' => 'تصاريح السائق', 'tuv' => 'شهادة TÜV للمشغّل'];
// vehicles (the MAN water tanker and the Isuzu «وايت رش MC», which sprays MC1/RC2/MC70 for asphalt work) have their own papers, different from the heavy equipment (Ahmed, Dec 16 2026)
const FL_VEH_KINDS = ['water', 'spray'];
const FL_DOCS_VEH = ['vlic' => 'رخصة السيارة', 'reg' => 'الاستمارة', 'dlic' => 'رخصة السائق', 'vins' => 'تأمين السيارة', 'dmed' => 'التأمين الطبي للسائق', 'svc' => 'تغيير الفلاتر والزيوت (الموعد القادم)'];
function fl_is_vehicle($e) { return in_array($e['kind'] ?? '', FL_VEH_KINDS, true); }
// the papers kept for one item: driver, vehicle, or heavy equipment
function fl_doc_kinds($owner, $item = null) { return $owner === 'drv' ? FL_DOCS_DRV : ($item && fl_is_vehicle($item) ? FL_DOCS_VEH : FL_DOCS_EQ); }
function fl_doc_label($owner, $kind) { return ($owner === 'drv' ? FL_DOCS_DRV : FL_DOCS_EQ + FL_DOCS_VEH)[$kind] ?? 'ورقة'; }
const FL_SOON = 30; // days before expiry that count as "ends soon"

// an Isuzu entered before the spray kind existed (kind water, model MC1/RC2/MC70 or brand Isuzu) reads as spray; it is saved that way on its next edit
function fl_kind_fix($e) {
  if (is_array($e) && ($e['kind'] ?? '') === 'water' && (stripos($e['model'] ?? '', 'MC1') !== false || strcasecmp(trim($e['brand'] ?? ''), 'ISUZU') === 0)) $e['kind'] = 'spray';
  return $e;
}
function fl_eq() { return array_map('fl_kind_fix', sigma_json('equipment.json')); }
function fl_crews() { $c = sigma_json('crews.json'); uasort($c, fn($a, $b) => $a['no'] <=> $b['no']); return $c; }
function fl_drivers() { return sigma_json('drivers.json'); }
function fl_docs() { return sigma_json('docs.json'); }
function fl_bookings() { return sigma_json('bookings.json'); }
function fl_id() { return bin2hex(random_bytes(6)); }
function fl_next_code($list, $prefix) {
  $n = 0; foreach ($list as $x) if (preg_match('/^' . preg_quote($prefix, '/') . '(\d+)$/', $x['code'] ?? '', $m)) $n = max($n, (int)$m[1]);
  return $prefix . str_pad((string)($n + 1), 3, '0', STR_PAD_LEFT);
}
function fl_eq_label($e) { return ($e['code'] ?? '') . ' · ' . ($e['name'] ?? '') . (!empty($e['chassis']) ? ' · هيكل ' . $e['chassis'] : ''); }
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
  foreach ($docs as $d) { $s = fl_doc_state($d); if ($s === 'expired' || $s === 'soon') $out[] = $d + ['st' => $s]; }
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
