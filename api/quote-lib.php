<?php
// Quote helpers shared by the dashboard and the printable quote page.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }

// instalments: [0 => label, 1 => percent, 'due' => due date, 'paid' => paid date, 'ref' => payment reference, 'file' => receipt]
function qs_date($d) { $d = trim((string)$d); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : ''; }
function qs_inst($src, $old = []) {
  $out = [];
  foreach ((array)($src['inst'] ?? []) as $i => $r) {
    $l = sigma_clean($r['label'] ?? '', 80); $p = max(0, min(100, (float)($r['pct'] ?? 0)));
    if ($l === '' || $p <= 0) continue;
    $row = [$l, $p];
    foreach (['due', 'paid'] as $k) if (($v = qs_date($r[$k] ?? '')) !== '') $row[$k] = $v;
    if (($v = sigma_clean($r['ref'] ?? '', 80)) !== '') $row['ref'] = $v;
    $f = $old[$i]['file'] ?? ''; if ($f !== '' && ($old[$i][0] ?? '') === $l) $row['file'] = $f;
    if (!empty($old[$i]['refund']) && ($old[$i][0] ?? '') === $l) $row['refund'] = $old[$i]['refund'];
    $out[] = $row;
  }
  return $out ?: [['كامل المبلغ', 100]];
}
function qs_line($it) { return in_array($it['who'] ?? 'sigma', ['renter', 'in'], true) ? 0 : round($it['qty'] * $it['units'] * $it['price'], 2); }
function qs_totals($q) {
  $sub = 0; foreach ($q['items'] ?? [] as $it) $sub += qs_line($it);
  $disc = min($sub, (float)($q['discount'] ?? 0)); $net = $sub - $disc;
  $vat = round($net * ((float)($q['vat'] ?? 0)) / 100, 2);
  return ['sub' => round($sub, 2), 'disc' => round($disc, 2), 'net' => round($net, 2), 'vat' => $vat, 'total' => round($net + $vat, 2)];
}
// tidy a place name typed by the client before it goes into the quote: trim, single spaces, no doubled or stray punctuation
function qs_place($s) {
  $s = preg_replace('/\s+/u', ' ', trim((string)$s));
  $s = preg_replace('/\s*([،,؛;])(\s*[،,؛;])*\s*/u', '$1 ', $s);
  $s = preg_replace('/\s*([\-\/])(\s*[\-\/])*\s*/u', ' $1 ', $s);
  $s = preg_replace('/\s*[\-\/]\s*([،,؛;])/u', '$1', $s); $s = preg_replace('/([،,؛;])\s*[\-\/]\s*/u', '$1 ', $s);
  $s = preg_replace('/\s+([.!؟?])/u', '$1', $s);
  return trim(preg_replace('/^[\s،,؛;\-\/.]+|[\s،,؛;\-\/]+$/u', '', $s));
}
// unit of a request: the stored unit, or read from the free-text period of requests typed in by hand
function qs_unit($r) {
  $u = $r['dur_u'] ?? '';
  if (isset(SIGMA_UNITS[$u])) return $u;
  $p = (string)($r['period'] ?? '');
  foreach (['project' => '/مشروع|project/u', 'day' => '/يوم|daily|day/u', 'week' => '/أسبوع|اسبوع|week/u', 'month' => '/شهر|month/u'] as $k => $re) if (preg_match($re, $p)) return $k;
  return 'month';
}
// model of a request: the stored model, or found from the equipment name
function qs_model($r) {
  $m = $r['model'] ?? '';
  if (isset(SIGMA_EQ[$m]) || isset(SIGMA_EQ_OLD[$m])) return $m;
  $e = (string)($r['equipment'] ?? '');
  foreach (SIGMA_EQ as $k => $nm) if ($e !== '' && ($e === $nm || stripos($e, $k) !== false)) return $k;
  return '';
}
// equipment rows of a request (new requests carry several rows; older ones a single machine)
function qs_rows($r) {
  if (!empty($r['items']) && is_array($r['items'])) return $r['items'];
  return [['model' => qs_model($r), 'eq' => $r['equipment'] ?? '', 'qty' => (int)($r['qty'] ?? 1) ?: 1, 'dn' => (float)($r['dur_n'] ?? 1) ?: 1, 'du' => qs_unit($r), 'att' => '', 'crew' => 0]];
}
// one line per requested row, for the admin screens
function qs_row_text($row) {
  $u = $row['du'] ?? 'month'; $t = !empty($row['crew']) ? SIGMA_CREW_LABEL . ' (' . implode(' + ', array_map(fn($m) => SIGMA_EQ[$m], SIGMA_CREW)) . ')' : (sigma_eq_name($row['model'] ?? '') ?: ($row['eq'] ?? '') ?: 'معدة');
  if (($row['qty'] ?? 1) > 1) $t .= ' × ' . (int)$row['qty'];
  $t .= ' · ' . ($u === 'project' ? 'حسب مدة المشروع' . (($row['dn'] ?? 0) ? ' (تقدير ' . qs_num($row['dn']) . ' شهر)' : '') : qs_num($row['dn'] ?? 1) . ' ' . (SIGMA_UNITS[$u] ?? ''));
  $a = $row['att'] ?? ''; if ($a === 'both') $t .= ' · مع ' . implode(' و', SIGMA_ATT); elseif (isset(SIGMA_ATT[$a])) $t .= ' · مع ' . SIGMA_ATT[$a];
  if (!empty($row['asked'])) $t .= ' · اختار العميل ' . $row['asked'] . ' منفردة، فحُولت إلى طقم';
  return $t;
}
// first draft of a quote from the request and the default prices.
// The unit price is the price of the unit the client asked for; a monthly request never falls back to the daily price.
function qs_prefill($r, $rates) {
  $withOp = ($r['op'] ?? '') === 'with' || ($r['operator'] ?? '') === 'مع مشغّل';
  $cost = $r['cost'] ?? []; $place = qs_place($r['city'] ?? ''); $it = []; $machines = 0; $opers = 0; $maxDays = 0; $multi = count(qs_rows($r)) > 1;
  foreach (qs_rows($r) as $ri => $row) {
    $u = isset(SIGMA_UNITS[$row['du'] ?? '']) ? $row['du'] : 'month'; $pu = $u === 'project' ? 'month' : $u; $ul = SIGMA_UNITS[$pu];
    $n = max(0.01, (float)($row['dn'] ?? 1)); $q = max(1, (int)($row['qty'] ?? 1)); $maxDays = max($maxDays, $n * SIGMA_UNIT_DAYS[$u]);
    $det = []; if (!$ri && $place !== '') $det[] = 'موقع التأجير: ' . $place; if ($u === 'project') $det[] = 'المدة حسب مدة المشروع، والتقدير الأولي ' . qs_num($n) . ' شهر';
    $models = !empty($row['crew']) ? SIGMA_CREW : [$row['model'] ?? ''];
    foreach ($models as $mi => $m) {
      $er = $rates['eq'][$m] ?? []; $nm = sigma_eq_name($m) ?: ($row['eq'] ?? '') ?: 'معدة';
      $d = $det; if (!empty($row['crew'])) $d[] = 'ضمن ' . SIGMA_CREW_LABEL;
      $it[] = ['label' => 'إيجار ' . $nm, 'detail' => $mi ? (!empty($row['crew']) ? 'ضمن ' . SIGMA_CREW_LABEL : '') : implode('، ', $d), 'qty' => $q, 'units' => $n, 'unit' => $ul, 'price' => (float)($er[$pu] ?? 0), 'who' => 'sigma', 'k' => 'rent'];
      $machines += $q;
      if ($withOp) { $it[] = ['label' => ($multi || !empty($row['crew']) ? 'مشغّل ' . $nm : 'مشغّل'), 'detail' => '', 'qty' => $q, 'units' => $n, 'unit' => $ul, 'price' => (float)($er['op_' . $pu] ?? 0), 'who' => 'sigma', 'k' => 'op']; $opers += $q; }
      if (empty($row['crew']) && in_array($m, SIGMA_ATT_MODELS, true)) {
        $att = $row['att'] ?? ''; $keys = $att === 'both' ? array_keys(SIGMA_ATT) : (isset(SIGMA_ATT[$att]) ? [$att] : []);
        foreach ($keys as $ak) $it[] = ['label' => 'ملحق ' . SIGMA_ATT[$ak] . ' للحفار', 'detail' => '', 'qty' => $q, 'units' => $n, 'unit' => $ul, 'price' => (float)($rates['att'][$ak][$pu] ?? 0), 'who' => 'sigma', 'k' => 'att'];
      }
    }
  }
  $ex = $rates['extra'];
  $add = function ($k, $qty, $units, $unit, $price) use (&$it, $cost) {
    $w = in_array($k, ['transport', 'diesel'], true) ? 'renter' : ($cost[$k] ?? 'renter'); if ($w === 'na' || $qty <= 0) return;
    $it[] = ['label' => SIGMA_COST[$k], 'detail' => '', 'qty' => $qty, 'units' => $units, 'unit' => $unit, 'price' => $w === 'sigma' ? (float)$price : 0, 'who' => $w, 'k' => $k];
  };
  $add('transport', $machines, 2, 'رحلة', 0);
  if ($withOp) { $add('housing', $opers, $maxDays, 'يوم', $ex['housing']); $add('food', $opers, $maxDays, 'يوم', $ex['food']); }
  $add('diesel', $machines, $maxDays, 'يوم', 0);
  return ['items' => $it, 'vat' => $rates['vat'], 'discount' => 0, 'pay' => $rates['pay'], 'inst' => $rates['inst'], 'validity' => $rates['validity'], 'terms' => $rates['terms'], 'date' => date('Y-m-d'), 'by' => ''];
}
function qs_money($v) { return number_format((float)$v, 2); }
function qs_num($v) { return rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.'); }
