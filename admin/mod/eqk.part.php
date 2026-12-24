<?php
// Equipment KPIs (Ahmed, 20 Dec 2026: «مع kpi للمعدات»), from what the site already records: the status of each machine, its kind,
// machines standing with no booking today, and this month's timesheet hours. On the home screen each part links to the equipment
// list; on the equipment page it filters the table under it. Reads only.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/kit.php'; require_once __DIR__ . '/../../api/fleet-lib.php'; require_once __DIR__ . '/../../api/ts-lib.php';
if (!function_exists('kit_eq_block')) {
function kit_eq_block($onEqPage = false) {
  $eq = array_filter(fl_eq(), fn($e) => is_array($e) && ($e['status'] ?? '') !== 'retired'); $n = count($eq); if (!$n) return '';
  $st = array_count_values(array_map(fn($e) => $e['status'] ?? 'available', $eq)); $idle = count(fl_idle());
  $kinds = []; foreach ($eq as $e) { $k = $e['kind'] ?? ''; $kinds[$k] = ($kinds[$k] ?? 0) + 1; } arsort($kinds);
  // this month's timesheet hours per machine (rows read defensively: older rows may lack a field)
  $month = date('Y-m'); $hrs = []; $allH = 0; $opH = 0;
  foreach (ts_all() as $r) { if (!is_array($r) || substr((string)($r['date'] ?? ''), 0, 7) !== $month) continue; $h = (float)($r['hrs'] ?? 0); $id = (string)($r['eq'] ?? ''); $allH += $h;
    $opH += max(0, $h - (float)($r['wait'] ?? 0) - (float)($r['down'] ?? 0)); if (isset($eq[$id])) $hrs[$id] = ($hrs[$id] ?? 0) + $h; }
  arsort($hrs); $hrs = array_slice($hrs, 0, 8, true);
  $rented = $st['rented'] ?? 0; $use = round($rented / $n * 100);
  $go = fn($q) => $onEqPage ? null : fn($k) => '?p=eq&' . $q . '=' . rawurlencode((string)$k);
  $o = kit_css() . kit_tiles([
    ['كل المعدات', (string)$n, '', '', $onEqPage ? '' : '?p=eq'],
    ['مؤجرة', (string)$rented, '', 'pr', $onEqPage ? '' : '?p=eq&s=rented'],
    ['متاحة', (string)($st['available'] ?? 0), '', 'ok', $onEqPage ? '' : '?p=eq&s=available'],
    ['في الصيانة', (string)($st['maintenance'] ?? 0), '', 'wr', $onEqPage ? '' : '?p=eq&s=maintenance'],
    ['واقفة بدون حجز', (string)$idle, '', 'dg', can('eq') && !$onEqPage ? '?p=idle' : ''],
    ['نسبة التأجير', $use . '%', 'مؤجرة من كل المعدات', 'bl'],
    ['ساعات التشغيل هذا الشهر', number_format($allH, 1), $opH > 0 && $opH < $allH ? 'منها تشغيل فعلي ' . number_format($opH, 1) : 'من التايم شيت', ''],
  ]);
  $stL = fn($k) => FL_STATUS[$k] ?? $k; $kL = fn($k) => FL_KINDS[$k] ?? 'أخرى';
  $o .= '<div class="kitg">' . kit_card('المعدات حسب الحالة', kit_donut($st, 'المعدات حسب الحالة', ['colors' => ['rented' => 'var(--ok)', 'available' => 'var(--bl)', 'maintenance' => 'var(--wr)'], 'money' => false, 'f' => 's', 'lab' => $stL, 'mid' => 'معدة', 'href' => $go('s')]))
    . kit_card('المعدات حسب النوع', kit_hbars($kinds, 'المعدات حسب النوع', ['money' => false, 'f' => 'k', 'lab' => $kL, 'href' => $go('k')]))
    . kit_card('ساعات التشغيل حسب المعدة', $hrs ? kit_hbars($hrs, 'ساعات التشغيل حسب المعدة', ['money' => false, 'f' => 'e', 'lab' => fn($id) => trim(fl_no($eq[$id] ?? []) . ' ' . ($eq[$id]['name'] ?? '')), 'href' => $onEqPage ? null : fn($id) => '?p=ts&m=' . date('Y-m')]) : '<p class="kitn">لا توجد ساعات مسجلة هذا الشهر.</p>', 'هذا الشهر') . '</div>';
  if ($onEqPage) $o .= '<p class="kitfx" id="kitfx" hidden><span></span> <button type="button" class="btn gh sm" id="kitfxc">عرض الكل</button></p>';
  return $o;
}
}
