<?php
// Handover and return records (محضر الاستلام والتسليم): condition checklist, hour meter and diesel level for each machine,
// at delivery to the client and at return. The client signs the printed record on paper; the signed scan is kept and locked.
if (!defined('SIGMA_DATA')) exit;

const HO_CHK = ['body' => 'الهيكل والطلاء', 'tracks' => 'الإطارات أو الجنزير', 'leaks' => 'الزيوت والتسريبات', 'lights' => 'الأنوار والإشارات وصفارة الرجوع',
  'cab' => 'الكابينة والزجاج والمرايا', 'start' => 'التشغيل والأداء', 'att' => 'الملحقات المسلّمة', 'safety' => 'أدوات السلامة (طفاية الحريق)'];
const HO_DIESEL = ['e' => 'فارغ تقريباً', 'q' => 'ربع خزان', 'h' => 'نصف خزان', 't' => 'ثلاثة أرباع', 'f' => 'خزان ممتلئ'];
const HO_DIR = ['out' => 'تسليم للعميل', 'in' => 'استلام من العميل'];
const HO_PH_MAX = 3; // photos only when needed (spec 8): at most three per record

// records of a contract, older free-text records included, each with an id
function ho_list($c) {
  $o = [];
  foreach ($c['handover'] ?? [] as $i => $h) {
    $h += ['id' => 'old' . $i, 'no' => '', 'time' => '', 'eid' => '', 'chk' => [], 'rcv' => '', 'rcv_role' => '', 'photos' => [], 'signed' => null, 'pair' => '', 'issues' => []];
    $o[$h['id']] = $h;
  }
  return $o;
}
function ho_diesel_label($v) { return HO_DIESEL[$v] ?? (string)$v; }
// the delivery record of a machine that has not come back yet
function ho_open_out($c, $eqCode) {
  $open = null;
  foreach (ho_list($c) as $h) if ($h['eq'] === $eqCode) $open = $h['dir'] === 'out' ? $h : null;
  return $open;
}
// every machine of the contract is back
function ho_all_back($c) {
  $codes = array_column($c['eqs'] ?? [], 'eq') ?: [''];
  foreach ($codes as $k) { $l = array_filter(ho_list($c), fn($h) => $h['eq'] === $k); if (!$l || end($l)['dir'] !== 'in') return false; }
  return true;
}
function ho_next_no() {
  $n = 0; foreach (sigma_json('contracts.json') + sigma_json('contracts-deleted.json') as $c) foreach ($c['handover'] ?? [] as $h) if (preg_match('/^HO-' . date('Y') . '-(\d+)$/', $h['no'] ?? '', $m)) $n = max($n, (int)$m[1]);
  return 'HO-' . date('Y') . '-' . str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT);
}
// items that were fine at delivery and have an issue at return: a possible damage claim to settle with the client
function ho_new_issues($out, $in) {
  $o = [];
  foreach (HO_CHK as $k => $l) if (($in['chk'][$k][0] ?? 'ok') === 'issue' && ($out['chk'][$k][0] ?? 'ok') !== 'issue') $o[] = $l . (($in['chk'][$k][1] ?? '') !== '' ? ': ' . $in['chk'][$k][1] : '');
  return $o;
}
// fleet record of a contract machine, by its code
function ho_fleet_id($code) { foreach (fl_eq() as $e) if (($e['code'] ?? '') === $code && $code !== '') return $e['id']; return ''; }
