<?php
// Year close (final design file, 20 Dec 2026): close a year and start the next with carried values — an opening balance for every client,
// the documents still open, and every custody account — and keep the closed year in its own read-only tab for comparison.
// Closing changes no invoice, receipt, contract or movement: it saves a snapshot (yearclose.json) of what was carried, with who and when.
// A year's figures come from the same billed and collected lines as «كل الفلوس» (fin_board), so every total opens its detail there.
if (!defined('SIGMA_DATA')) exit;
const YC_FILE = 'yearclose.json';
function yc_all() { return sigma_json(YC_FILE); }
function yc_ok_year($y) { $y = (int)$y; return $y >= 2000 && $y <= (int)date('Y') ? $y : 0; }
// a year closes once it has ended
function yc_can_close($y, $today = null) { return (int)$y < (int)substr($today ?? date('Y-m-d'), 0, 4); }
// figures of one year from fin_board(): per client opening (billed − collected before the year), billed and collected in it, closing
function yc_year($MF, $y) {
  $a = $y . '-01-01'; $b = $y . '-12-31'; $R = [];
  $row = function ($k) use (&$R, $MF) { return $R[$k] = $R[$k] ?? ['key' => $k, 'name' => $MF['rows'][$k]['name'] ?? $k, 'link' => $MF['rows'][$k]['link'] ?? '', 'open' => 0.0, 'bill' => 0.0, 'col' => 0.0]; };
  foreach ($MF['bill'] as $x) { if ($x['d'] > $b) continue; $row($x['key']); if ($x['d'] < $a) $R[$x['key']]['open'] += $x['a']; else $R[$x['key']]['bill'] += $x['a']; }
  foreach ($MF['col'] as $x) { if ($x['d'] > $b) continue; $row($x['key']); if ($x['d'] < $a) $R[$x['key']]['open'] -= $x['a']; else $R[$x['key']]['col'] += $x['a']; }
  $T = ['open' => 0.0, 'bill' => 0.0, 'col' => 0.0, 'close' => 0.0, 'n' => 0];
  foreach ($R as $k => &$r) {
    foreach (['open', 'bill', 'col'] as $f) $r[$f] = round($r[$f], 2);
    $r['close'] = round($r['open'] + $r['bill'] - $r['col'], 2);
    if (abs($r['open']) < 0.005 && abs($r['bill']) < 0.005 && abs($r['col']) < 0.005) { unset($R[$k]); continue; }
    foreach (['open', 'bill', 'col', 'close'] as $f) $T[$f] += $r[$f]; $T['n']++;
  } unset($r);
  foreach ($T as $f => $v) if ($f !== 'n') $T[$f] = round($v, 2);
  uasort($R, fn($p, $q) => [$q['close'], $p['name']] <=> [$p['close'], $q['name']]);
  return ['y' => $y, 'rows' => $R, 'T' => $T];
}
// custody account balances at the end of a year
function yc_ledger($y) {
  if (!function_exists('led_all')) return [];
  $d = led_all(); $o = [];
  foreach ($d['acc'] as $id => $a) { if (!empty($a['del'])) continue; $o[$id] = ['name' => $a['name'] ?? '', 'bal' => round((float)led_balance($d, $id, $y . '-12-31'), 2)]; }
  return $o;
}
// documents still open at the end of the year (late or not yet due), from fin_board's late and coming lists
function yc_open_docs($MF, $y) {
  $b = $y . '-12-31'; $o = [];
  foreach (array_merge($MF['late'] ?? [], $MF['next'] ?? []) as $x) { $d = (string)($x['on'] ?? $x['since'] ?? ''); if ($d !== '' && $d > $b) continue; $o[] = $x; }
  return $o;
}
