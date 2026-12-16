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
// first draft of a quote from the request and the default prices
function qs_prefill($r, $rates) {
  $u = $r['dur_u'] ?? 'month'; $n = (float)($r['dur_n'] ?? 1); $qty = (float)($r['qty'] ?? 1);
  $m = $r['model'] ?? ''; $er = $rates['eq'][$m] ?? []; $ul = SIGMA_UNITS[$u] ?? 'شهر';
  $days = $n * (SIGMA_UNIT_DAYS[$u] ?? 30); $cost = $r['cost'] ?? [];
  $it = [['label' => 'إيجار ' . ($r['equipment'] ?: 'معدة'), 'detail' => ($r['city'] ?? '') ? 'موقع التأجير: ' . $r['city'] : '', 'qty' => $qty, 'units' => $n, 'unit' => $ul, 'price' => (float)($er[$u] ?? 0), 'who' => 'sigma']];
  if (($r['op'] ?? '') === 'with' || ($r['operator'] ?? '') === 'مع مشغّل') $it[] = ['label' => 'مشغّل', 'detail' => '', 'qty' => $qty, 'units' => $n, 'unit' => $ul, 'price' => (float)($er['op_' . $u] ?? 0), 'who' => 'sigma'];
  $ex = $rates['extra'];
  $add = function ($k, $units, $unit, $price) use (&$it, $cost, $qty) {
    $w = in_array($k, ['transport', 'diesel'], true) ? 'renter' : ($cost[$k] ?? 'renter'); if ($w === 'na') return;
    $it[] = ['label' => SIGMA_COST[$k], 'detail' => '', 'qty' => $qty, 'units' => $units, 'unit' => $unit, 'price' => $w === 'sigma' ? (float)$price : 0, 'who' => $w];
  };
  $add('transport', 2, 'رحلة', 0);
  $add('housing', $days, 'يوم', $ex['housing']);
  $add('food', $days, 'يوم', $ex['food']);
  $add('diesel', $days, 'يوم', 0);
  return ['items' => $it, 'vat' => $rates['vat'], 'discount' => 0, 'pay' => $rates['pay'], 'inst' => $rates['inst'], 'validity' => $rates['validity'], 'terms' => $rates['terms'], 'date' => date('Y-m-d'), 'by' => ''];
}
function qs_money($v) { return number_format((float)$v, 2); }
function qs_num($v) { return rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.'); }
