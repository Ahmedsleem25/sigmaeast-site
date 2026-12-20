<?php
// Sales pages laid out like Qoyod (Ahmed, 20 Dec 2026: «عاوزها كده مع اضفه خانه البحث واعاده التعين» and «مع اضافه خانه العقود بمثل التفصيل»):
// clients, quotes, sales invoices, credit notes, customer receipts and contracts (?p=sales&v=...). Each page: path, buttons on top,
// a dark title bar, an overview of the documents in charts, filters with «بحث» and «إعادة تعيين», rows per page, sortable columns,
// status badges and the options beside each row. Read only: every button opens the page that already owns the record
// («كل الحسابات» for paying, editing and printing), so nothing here writes.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qy-lib.php'; require_once __DIR__ . '/../../api/fin-lib.php'; require_once __DIR__ . '/../../api/qc-lib.php'; require_once __DIR__ . '/../../api/quote-lib.php';
$SVIEWS = ['cl' => 'العملاء', 'qt' => 'عروض الأسعار', 'inv' => 'فواتير المبيعات', 'crn' => 'الإشعارات الدائنة', 'rcpt' => 'سندات العملاء', 'ctr' => 'العقود'];
parse_str((string)($_SERVER['QUERY_STRING'] ?? ''), $SQ);
$sv = isset($SVIEWS[$SQ['v'] ?? '']) ? $SQ['v'] : 'inv';
$fv = function ($k, $n = 80) use ($SQ) { return trim(sigma_clean((string)($SQ[$k] ?? ''), $n)); };
$fday = fn($k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($SQ[$k] ?? '')) ? (string)$SQ[$k] : '';
$fnum = function ($k) use ($SQ) { $v = str_replace([',', ' '], '', (string)($SQ[$k] ?? '')); return is_numeric($v) ? (float)$v : null; };
$F = ['ref' => $fv('ref', 40), 'cl' => $fv('cl'), 'st' => $fv('st', 40), 'fr' => $fday('fr'), 'to' => $fday('to'), 'min' => $fnum('min'), 'max' => $fnum('max'), 'ctr' => $fv('ctr', 40)];
$MF = fin_board($reqs, $pay, $today); $QD = qy_all(); $LG = lg_all(); $IA = inv_all(); $QC = qc_of($QD);
$cn = fn($k) => $MF['rows'][$k]['name'] ?? '—';
$m2 = fn($v) => '<span class="num">' . number_format((float)$v, 2) . '</span>';
$mo = fn($src, $a) => '?p=money&o=' . rawurlencode($src) . '&a=' . $a . ($a === 'print' ? '' : '#o');
// the state of one document, read from its record (the same reading as «كل الحسابات»)
$stOf = function ($src) use ($QD, $LG, $IA, $today) {
  $p = array_pad(explode(':', (string)$src, 3), 3, '');
  if ($p[0] === 'qy' && $p[1] === 'inv' && isset($QD['inv'][$p[2]])) { $r = $QD['inv'][$p[2]]; $rem = round($r['due'] + $r['ret'], 2);
    $s = $rem <= 0.009 ? ['دفعت', 'ok'] : ($r['due'] > 0.009 && ($r['due_on'] ?? '') !== '' && $r['due_on'] < $today ? ['متأخرة', 'dg'] : ($r['paid'] > 0.009 ? ['دفعت جزئياً', 'wr'] : ['موافق عليه', 'pr']));
    return [$s, $rem, $r['due_on'] ?? '', $r]; }
  if ($p[0] === 'ni' && isset($IA[$p[1]])) { $r = $IA[$p[1]]; $rem = round($r['T']['total'] - inv_paid_sum($r), 2); $s = INV_ST[$r['state']] ?? ['', 'plain'];
    if (in_array($r['state'], ['issued', 'part'], true) && ($r['due'] ?? '') !== '' && $r['due'] < $today) $s = ['متأخرة', 'dg'];
    return [$s, $rem, $r['due'] ?? '', $r]; }
  if ($p[0] === 'qy' && isset($QD[$p[1]][$p[2]])) return [$p[1] === 'crn' ? ['مستعمل', 'ok'] : ['مستعمل', 'ok'], 0.0, '', $QD[$p[1]][$p[2]]];
  if ($p[0] === 'lg' && $p[1] === 'pay' && isset($LG['pay'][$p[2]])) return [['مقبوض', 'ok'], 0.0, '', $LG['pay'][$p[2]]];
  return [['', 'plain'], 0.0, '', null];
};
// one row of the table: [cells for sorting and showing], kept generic so every view shares the table, the filters and the charts
$rows = []; $cols = []; $btns = []; $stList = [];
$noOf = fn($src, $w) => preg_match('/^qy:\w+:(.+)$/', $src, $m) ? $m[1] : (preg_match('/(SG-[A-Z]+-\d+|INV[\w\-]+|SC-\d{4}-\d+)/', $w, $m) ? $m[1] : '');
if (in_array($sv, ['inv', 'crn', 'rcpt'], true)) {
  $types = ['inv' => ['inv', 'inst'], 'crn' => ['crn', 'ref'], 'rcpt' => ['rcpt', 'pay']][$sv];
  $L = []; foreach ($MF['bill'] as $x) $L[] = $x + ['dir' => 'bill']; foreach ($MF['col'] as $x) $L[] = $x + ['dir' => 'col'];
  foreach ($L as $x) { if (!in_array($x['t'], $types, true)) continue;
    [$st, $rem, $due, $rec] = $stOf($x['src']); if ($x['t'] === 'inst') $st = ['دفعة مستحقة', 'wr'];
    if ($x['t'] === 'ref') $st = ['مسترجع', 'dg'];
    $no = $noOf($x['src'], $x['w']); $ctrNo = str_starts_with($x['src'], 'qy:inv:') ? ($QC[substr($x['src'], 7)]['no'] ?? '') : '';
    $rows[] = ['src' => $x['src'], 'u' => $x['u'], 'no' => $no !== '' ? $no : '—', 'w' => $x['w'], 'cl' => $cn($x['key']), 'key' => $x['key'], 'd' => $x['d'], 'due' => $due, 'a' => $x['a'], 'rem' => $rem, 'st' => $st, 'ctr' => $ctrNo,
      'desc' => $rec ? html_entity_decode((string)($rec['desc'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '', 'dir' => $x['dir'], 'draft' => !empty($rec['draft'])]; }
} elseif ($sv === 'cl') {
  foreach ($MF['rows'] as $k => $r) { $st = $r['late'] > 0.009 ? ['متأخر', 'dg'] : ($r['rem'] > 0.009 ? ['عليه رصيد', 'wr'] : ['نشط', 'ok']);
    $rows[] = ['src' => '', 'u' => $r['u'] ?? '', 'no' => str_starts_with($k, 'c:') ? substr($k, 2, 6) : $k, 'cl' => $r['name'], 'key' => $k, 'd' => (string)($r['since'] ?? ''), 'a' => $r['value'], 'paid' => $r['paid'], 'rem' => $r['rem'], 'late' => $r['late'], 'st' => $st, 'n' => ($r['n'] ?? 0) + ($r['ln'] ?? 0) + ($r['qn'] ?? 0), 'w' => '', 'desc' => '', 'due' => '', 'ctr' => '']; }
} elseif ($sv === 'qt') {
  foreach (sigma_json('quotes.json') as $rid => $q) { $R = null; foreach ($reqs as $rq) if (($rq['id'] ?? '') === $rid) { $R = $rq; break; }
    $T = qs_totals($q); [$qs, $ql] = sd_quote_status($rid); $ver = sd_latest($rid);
    $st = ['none' => ['مسودة', 'plain'], 'issued' => ['صادر', 'pr'], 'change' => ['طلب تعديل', 'wr'], 'accepted' => ['موافق عليه', 'ok'], 'expired' => ['منتهي', 'dg']][$qs] ?? [$ql, 'plain'];
    $rows[] = ['src' => '', 'u' => '?q=' . rawurlencode($rid), 'no' => (string)($R['no'] ?? strtoupper($rid)), 'cl' => (string)($R['name'] ?? '—'), 'key' => '', 'd' => (string)($q['date'] ?? substr((string)($R['ts'] ?? ''), 0, 10)), 'due' => $ver ? sd_exp($ver) : '', 'a' => $T['total'], 'rem' => 0.0, 'st' => $st, 'w' => '', 'desc' => '', 'ctr' => '', 'qurl' => $ver ? sigma_quote_url($rid) : '']; }
} elseif ($sv === 'ctr') {
  foreach ((array)($QD['ctr'] ?? []) as $c) { if (empty($c['refs'])) continue; $M = qc_money($QD, $c['refs'], $today); $ds = array_map(fn($r) => $QD['inv'][$r]['date'] ?? '', $c['refs']); sort($ds);
    $st = ['late' => ['متأخر', 'dg'], 'run' => ['شغّال', 'pr'], 'done' => ['منتهي', 'ok']][$M['st']];
    $rows[] = ['src' => '', 'u' => '?p=sales&v=inv&ctr=' . rawurlencode($c['no']), 'no' => $c['no'], 'cl' => $QD['cus'][$c['code']]['name'] ?? $c['code'], 'key' => 'c:' . ($QD['cus'][$c['code']]['cid'] ?? ''), 'd' => $ds[0] ?? '', 'due' => end($ds) ?: '', 'a' => $M['total'], 'paid' => $M['paid'], 'rem' => $M['rem'], 'late' => $M['late'], 'n' => $M['n'], 'st' => $st, 'w' => $c['name'], 'desc' => $c['name'], 'ctr' => $c['no'], 'kind' => 'قيود']; }
  foreach ($LG['ctr'] as $c) { $paid = lg_paid($LG, $c['id']); $rem = round($c['total'] - $paid, 2);
    $rows[] = ['src' => 'lg:ctr:' . $c['id'], 'u' => '?p=lg&c=' . $c['cid'], 'no' => $c['no'] !== '' ? $c['no'] : '—', 'cl' => crm_clients()[$c['cid']]['name'] ?? '—', 'key' => 'c:' . $c['cid'], 'd' => $c['date'] ?: ($c['from'] ?? ''), 'due' => $c['to'] ?? '', 'a' => $c['total'], 'paid' => $paid, 'rem' => $rem, 'late' => 0, 'n' => 0, 'st' => $rem <= 0.009 ? ['منتهي', 'ok'] : (($c['to'] ?? '') !== '' && $c['to'] < $today ? ['متأخر', 'dg'] : ['شغّال', 'pr']), 'w' => (string)($c['eq'] ?? ''), 'desc' => (string)($c['eq'] ?? ''), 'ctr' => $c['no'], 'kind' => 'يدوي']; }
  foreach (sd_contracts() as $c) { if (($c['state'] ?? '') === 'void') continue;
    $rows[] = ['src' => '', 'u' => '?p=ctr', 'no' => $c['no'], 'cl' => (string)($c['req']['name'] ?? '—'), 'key' => '', 'd' => substr($c['at'], 0, 10), 'due' => '', 'a' => $c['T']['total'] ?? 0, 'paid' => 0, 'rem' => 0, 'late' => 0, 'n' => 0, 'st' => SD_C_ST[$c['state']] ?? ['', 'plain'], 'w' => '', 'desc' => '', 'ctr' => $c['no'], 'kind' => 'من عرض سعر']; }
}
foreach ($rows as $r) if ($r['st'][0] !== '') $stList[$r['st'][0]] = 1;
// the filters («بحث» sends them, «إعادة تعيين» clears them)
$hit = fn($hay, $n) => $n === '' || mb_stripos($hay, $n) !== false;
$rows = array_values(array_filter($rows, fn($r) => $hit($r['no'] . ' ' . $r['w'], $F['ref']) && $hit($r['cl'], $F['cl']) && ($F['st'] === '' || $r['st'][0] === $F['st'])
  && ($F['fr'] === '' || $r['d'] >= $F['fr']) && ($F['to'] === '' || ($r['d'] !== '' && $r['d'] <= $F['to'])) && ($F['min'] === null || abs($r['a']) >= $F['min']) && ($F['max'] === null || abs($r['a']) <= $F['max'])
  && ($F['ctr'] === '' || $r['ctr'] === $F['ctr'])));
usort($rows, fn($a, $b) => strcmp($b['d'], $a['d']) ?: strcmp($b['no'], $a['no']));
$filtered = array_filter($F, fn($v) => $v !== '' && $v !== null);
// overview charts: by status, share of the total, and by month (last six months with movement)
$byS = []; $byC = []; $byM = []; foreach ($rows as $r) { $v = abs($r['a']); $byS[$r['st'][0] ?: 'بدون حالة'] = ($byS[$r['st'][0] ?: 'بدون حالة'] ?? 0) + $v; $byC[$r['cl']] = ($byC[$r['cl']] ?? 0) + ($sv === 'cl' || $sv === 'ctr' ? $r['rem'] : $v);
  if ($r['d'] !== '') { $mk = substr($r['d'], 0, 7); $byM[$mk] = ($byM[$mk] ?? 0) + $v; } }
ksort($byM); $byM = array_slice($byM, -6, 6, true); arsort($byC); $byC = array_filter(array_slice($byC, 0, 8, true), fn($v) => $v > 0.009); arsort($byS);
// one colour family, dark to light navy (Ahmed, 20 Dec 2026: «الشارتات لون واحد متدرج»): the bigger the value, the darker its shade
$shade = function ($i, $n) { $t = $n > 1 ? $i / ($n - 1) : 0; $c0 = [31, 58, 138]; $c1 = [167, 190, 232]; return sprintf('#%02x%02x%02x', ...array_map(fn($a, $b) => (int)round($a + ($b - $a) * $t), $c0, $c1)); };
$rank = function ($data) { $v = $data; arsort($v); return array_flip(array_keys($v)); };
$MON = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
// every bar, column and slice is a button: pressing it shows only its rows in the table under it, pressing it again shows all
// (Ahmed, 20 Dec 2026: «لو ضغط على الذيابي يجيب الذيابي تحته، وهكذا في كل الشارتات»)
$hbars = function ($data, $label, $f) use ($shade, $rank) { if (!$data) return '<p class="mu sz">مفيش أرقام بالفلاتر دي.</p>'; $mx = max($data) ?: 1; $rk = $rank($data); $n = count($data);
  $o = '<div class="sgbars" role="group" aria-label="' . e($label) . '">';
  foreach ($data as $k => $v) $o .= '<button type="button" class="sgbar" data-f="' . $f . '" data-v="' . e($k) . '" title="' . e($k) . ': ' . number_format($v, 2) . '"><span class="sgbl">' . e($k) . '</span><span class="sgbt"><i style="width:' . max(1.5, round(100 * $v / $mx, 1)) . '%;background:' . $shade($rk[$k], $n) . '"></i></span><b class="num">' . number_format($v, 2) . '</b></button>';
  return $o . '</div>'; };
$vbars = function ($data, $labels, $label, $f) use ($shade, $rank) { if (!$data) return '<p class="mu sz">مفيش أرقام بالفلاتر دي.</p>'; $mx = max($data) ?: 1; $rk = $rank($data); $n = count($data);
  $o = '<div class="sgcols" role="group" aria-label="' . e($label) . '">';
  foreach ($data as $k => $v) $o .= '<button type="button" class="sgcol" data-f="' . $f . '" data-v="' . e($k) . '" title="' . e($labels[$k] ?? $k) . ': ' . number_format($v, 2) . '"><b class="num">' . number_format($v, 2) . '</b><span class="sgct"><i style="height:' . max(2, round(100 * $v / $mx, 1)) . '%;background:' . $shade($rk[$k], $n) . '"></i></span><span class="sgcl">' . e($labels[$k] ?? $k) . '</span></button>';
  return $o . '</div>'; };
$donut = function ($data, $label, $f, $pct = true) use ($shade, $rank) { $t = array_sum($data); if ($t <= 0) return '<p class="mu sz">مفيش أرقام بالفلاتر دي.</p>'; $rk = $rank($data); $n = count($data); $a0 = -M_PI / 2;
  $o = '<div class="sgd"><svg viewBox="0 0 120 120" role="img" aria-label="' . e($label) . '">'; $lg = '';
  foreach ($data as $k => $v) { $q = $v / $t; $c = $shade($rk[$k], $n); $at = ' class="sgsl" data-f="' . $f . '" data-v="' . e($k) . '" fill="none" stroke="' . $c . '" stroke-width="22"';
    if ($q >= .9999) $o .= '<circle cx="60" cy="60" r="44"' . $at . '><title>' . e($k) . '</title></circle>';
    else { $a1 = $a0 + 2 * M_PI * $q; $o .= '<path d="M' . round(60 + 44 * cos($a0), 2) . ' ' . round(60 + 44 * sin($a0), 2) . ' A44 44 0 ' . ($q > .5 ? 1 : 0) . ' 1 ' . round(60 + 44 * cos($a1), 2) . ' ' . round(60 + 44 * sin($a1), 2) . '"' . $at . '><title>' . e($k) . ': ' . round($q * 100) . '%</title></path>'; $a0 = $a1; }
    $lg .= '<li><button type="button" class="sgbar sglg" data-f="' . $f . '" data-v="' . e($k) . '"><i style="background:' . $c . '"></i>' . e($k) . ' <b class="num">' . round($q * 100) . '%</b>' . ($pct ? '' : ' <span class="mu num">(' . (int)$v . ')</span>') . '</button></li>'; }
  return $o . '</svg><ul>' . $lg . '</ul></div>'; };
$mLabels = []; foreach ($byM as $k => $v) $mLabels[$k] = $MON[(int)substr($k, 5, 2) - 1] . ' ' . substr($k, 0, 4);
// top buttons, like Qoyod's, each one opening the page that makes it
$TOP = ['cl' => [['+ إضافة عميل', '?p=cl#new'], ['كشف حساب العملاء', '?p=money&tab=all']], 'qt' => [['+ إنشاء عرض سعر', '?p=req#add'], ['لوحة العمل', '?p=board']],
  'inv' => [['+ إنشاء فاتورة', isset($NAV['inv']) ? '?p=inv#mk' : ''], ['+ إنشاء سند عميل', '?p=money&tab=rcpt&new=rv'], ['الإشعارات الدائنة', '?p=sales&v=crn'], ['إدارة السندات', '?p=sales&v=rcpt'], ['ربط قيود', '?p=qa']],
  'crn' => [['فواتير المبيعات', '?p=sales&v=inv'], ['ربط قيود', '?p=qa']], 'rcpt' => [['+ إنشاء سند عميل', '?p=money&tab=rcpt&new=rv'], ['كشف حساب العملاء', '?p=money&tab=all']],
  'ctr' => [['+ إضافة عقد', '?p=lg#addc'], ['تعديل تقسيم العقود', '?p=lg&v=ctr'], ['عقود عروض الأسعار', '?p=ctr']]][$sv];
// table columns per view: [title, cell, sort value, sort kind]
$opt = function ($r) use ($sv, $mo) { $ib = fn($k, $href, $t, $blank = false) => '<a class="ib ib-' . $k . '" href="' . e($href) . '" title="' . $t . '" aria-label="' . $t . ' ' . e($r['no']) . '"' . ($blank ? ' target="_blank" rel="noopener"' : '') . '>' . SL_IC[$k] . '</a>';
  if ($sv === 'cl') return $ib('view', '?p=money&c=' . rawurlencode($r['key']) . '&tab=inv', 'تفاصيل العميل') . ($r['u'] !== '' ? $ib('edit', $r['u'], 'بيانات العميل') : '') . ($r['rem'] > 0.009 ? $ib('pay', '?p=money&tab=rcpt&new=rv&c=' . rawurlencode($r['key']) . '#rv', 'سند قبض') : '');
  if ($sv === 'qt') return $ib('view', $r['u'], 'فتح العرض') . ($r['qurl'] !== '' ? $ib('print', $r['qurl'], 'نسخة العميل والطباعة', true) : '') . $ib('edit', $r['u'], 'تعديل');
  if ($sv === 'ctr') return $ib('view', $r['u'], 'فواتير العقد') . ($r['src'] !== '' ? $ib('edit', $mo($r['src'], 'edit'), 'تعديل') . ($r['rem'] > 0.009 ? $ib('pay', $mo($r['src'], 'pay'), 'تسديد') : '') : $ib('edit', $r['ctr'] !== '' && str_starts_with($r['u'], '?p=sales') ? '?p=lg&v=ctr' : $r['u'], 'تعديل'));
  if ($r['src'] === '') return $r['u'] !== '' ? $ib('view', $r['u'], 'عرض') : '';
  $o = $ib('view', $mo($r['src'], 'view'), 'عرض');
  if ($r['dir'] === 'bill' && $r['rem'] > 0.009 && preg_match('/^(qy:inv|ni):/', $r['src']) && !$r['draft']) $o .= $ib('pay', $mo($r['src'], 'pay'), 'تسديد');
  if (str_starts_with($r['src'], 'qy:')) $o .= $ib('print', $mo($r['src'], 'print'), 'طباعة', true);
  return $o . $ib('edit', $mo($r['src'], 'edit'), 'تعديل'); };
const SL_IC = ['view' => '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>',
  'pay' => '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18M7 15h3"/></svg>',
  'print' => '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 9V3h10v6M7 17H4v-7h16v7h-3M7 14h10v7H7z"/></svg>',
  'edit' => '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4L19 9l-4-4L4 16zM13 7l4 4"/></svg>'];
$dCell = fn($d) => $d !== '' ? '<span class="en">' . e($d) . '</span>' : '<span class="mu">—</span>';
$stCell = fn($s) => $s[0] !== '' ? '<span class="pill ' . $s[1] . '">' . e($s[0]) . '</span>' : '';
$COLS = [
  'cl' => [['العميل', fn($r) => '<a class="sgn" href="?p=money&amp;c=' . rawurlencode($r['key']) . '&amp;tab=inv"><b>' . e($r['cl']) . '</b></a>', fn($r) => $r['cl'], 't'], ['عدد المستندات', fn($r) => '<span class="num">' . (int)$r['n'] . '</span>', fn($r) => $r['n'], 'n'], ['إجمالي التعامل', fn($r) => $m2($r['a']), fn($r) => $r['a'], 'n'], ['المدفوع', fn($r) => $m2($r['paid']), fn($r) => $r['paid'], 'n'], ['الرصيد', fn($r) => '<b>' . $m2($r['rem']) . '</b>', fn($r) => $r['rem'], 'n'], ['متأخرة', fn($r) => $r['late'] > 0.009 ? '<b class="dg">' . $m2($r['late']) . '</b>' : $m2(0), fn($r) => $r['late'], 'n']],
  'qt' => [['المرجع', fn($r) => '<b class="en">' . e($r['no']) . '</b>', fn($r) => $r['no'], 't'], ['اسم العميل', fn($r) => e($r['cl']), fn($r) => $r['cl'], 't'], ['تاريخ الإصدار', fn($r) => $dCell($r['d']), fn($r) => $r['d'], 't'], ['تاريخ الانتهاء', fn($r) => $dCell($r['due']), fn($r) => $r['due'], 't'], ['القيمة الإجمالية', fn($r) => $m2($r['a']), fn($r) => $r['a'], 'n']],
  'inv' => [['المرجع', fn($r) => '<b class="en">' . e($r['no']) . '</b>' . ($r['ctr'] !== '' ? '<span class="l2 en">' . e($r['ctr']) . '</span>' : ''), fn($r) => $r['no'], 'r'], ['اسم العميل', fn($r) => e($r['cl']), fn($r) => $r['cl'], 't'], ['تاريخ الإصدار', fn($r) => $dCell($r['d']), fn($r) => $r['d'], 't'], ['تاريخ الاستحقاق', fn($r) => $dCell($r['due']), fn($r) => $r['due'], 't'], ['القيمة الإجمالية', fn($r) => $m2($r['a']), fn($r) => $r['a'], 'n'], ['الرصيد', fn($r) => $r['rem'] > 0.009 ? '<b>' . $m2($r['rem']) . '</b>' : '<span class="mu">' . $m2(0) . '</span>', fn($r) => $r['rem'], 'n']],
  'crn' => [['المرجع', fn($r) => '<b class="en">' . e($r['no']) . '</b>', fn($r) => $r['no'], 'r'], ['اسم العميل', fn($r) => e($r['cl']), fn($r) => $r['cl'], 't'], ['التاريخ', fn($r) => $dCell($r['d']), fn($r) => $r['d'], 't'], ['الوصف', fn($r) => '<span class="sdesc">' . e(mb_substr($r['desc'] ?: $r['w'], 0, 90)) . '</span>', fn($r) => $r['desc'], 't'], ['القيمة الإجمالية', fn($r) => $m2(abs($r['a'])), fn($r) => abs($r['a']), 'n']],
  'rcpt' => [['الجهة', fn($r) => e($r['cl']), fn($r) => $r['cl'], 't'], ['رقم المرجع', fn($r) => '<b class="en">' . e($r['no']) . '</b>', fn($r) => $r['no'], 'r'], ['النوع', fn($r) => $r['a'] < 0 ? 'استرداد' : 'قبض', fn($r) => $r['a'] < 0 ? 1 : 0, 'n'], ['الوصف', fn($r) => '<span class="sdesc">' . e(mb_substr($r['desc'] ?: $r['w'], 0, 90)) . '</span>', fn($r) => $r['desc'], 't'], ['التاريخ', fn($r) => $dCell($r['d']), fn($r) => $r['d'], 't'], ['المبلغ', fn($r) => $m2($r['a']), fn($r) => $r['a'], 'n']],
  'ctr' => [['رقم العقد', fn($r) => '<b class="en">' . e($r['no']) . '</b><span class="l2">' . e($r['kind']) . '</span>', fn($r) => $r['no'], 'r'], ['اسم العميل', fn($r) => e($r['cl']), fn($r) => $r['cl'], 't'], ['أول حركة', fn($r) => $dCell($r['d']), fn($r) => $r['d'], 't'], ['آخر حركة', fn($r) => $dCell($r['due']), fn($r) => $r['due'], 't'], ['الفواتير', fn($r) => '<span class="num">' . (int)$r['n'] . '</span>', fn($r) => $r['n'], 'n'], ['القيمة', fn($r) => $m2($r['a']), fn($r) => $r['a'], 'n'], ['المدفوع', fn($r) => $m2($r['paid']), fn($r) => $r['paid'], 'n'], ['المتبقي', fn($r) => $r['rem'] > 0.009 ? '<b>' . $m2($r['rem']) . '</b>' : '<span class="mu">' . $m2(0) . '</span>', fn($r) => $r['rem'], 'n']],
][$sv];
$tot = array_sum(array_map(fn($r) => abs($r['a']), $rows)); $totRem = array_sum(array_map(fn($r) => $r['rem'], $rows));
$fields = ['cl' => ['cl', 'st'], 'qt' => ['ref', 'cl', 'st', 'fr', 'to', 'min', 'max'], 'inv' => ['ref', 'cl', 'st', 'ctr', 'fr', 'to', 'min', 'max'], 'crn' => ['ref', 'cl', 'fr', 'to', 'min', 'max'], 'rcpt' => ['ref', 'cl', 'st', 'fr', 'to', 'min', 'max'], 'ctr' => ['ref', 'cl', 'st', 'fr', 'to', 'min', 'max']][$sv];
$FL = ['ref' => 'المرجع', 'cl' => $sv === 'rcpt' ? 'اسم الجهة' : 'اسم العميل', 'st' => 'الحالة', 'ctr' => 'رقم العقد', 'fr' => 'من', 'to' => 'إلى', 'min' => 'حد أقل', 'max' => 'حد أعلى'];
?>
<header class="top sgtop"><div class="tt"><p class="crumb2"><a href="?p=sales&amp;v=inv">المبيعات</a> / <?= $SVIEWS[$sv] ?></p>
<div class="sgb"><?php foreach ($TOP as [$l, $h]) if ($h !== '') echo '<a class="btn" href="' . e($h) . '">' . e($l) . '</a>'; ?></div></div></header>
<main class="body">
<section class="card sgc">
<h1 class="sgh"><?= $SVIEWS[$sv] ?></h1>
<?php if ($sv !== 'cl'): ?><h2 class="sgo">نظرة عامة على المستندات <span class="mu"><?= count($rows) ?> <?= $sv === 'ctr' ? 'عقد' : 'مستند' ?> · الإجمالي <?= $m2($tot) ?><?= in_array($sv, ['inv', 'ctr'], true) ? ' · المتبقي ' . $m2($totRem) : '' ?></span></h2>
<div class="sgg"><div class="sgk"><h3>حسب الحالة</h3><?= $hbars($byS, 'حسب الحالة', 'st') ?></div>
<div class="sgk"><h3><?= $sv === 'ctr' ? 'المتبقي حسب العميل' : 'حسب الشهر' ?></h3><?= $sv === 'ctr' ? $hbars($byC, 'المتبقي حسب العميل', 'cl') : $vbars($byM, $mLabels, 'حسب الشهر', 'm') ?></div>
<div class="sgk"><h3>المساهمة في الإجمالي</h3><?= $donut($byS, 'المساهمة في الإجمالي', 'st') ?></div></div>
<?php else: ?><div class="sgg sgg2"><div class="sgk"><h3>الرصيد حسب العميل <span class="mu">أكبر <?= count($byC) ?></span></h3><?= $hbars($byC, 'الرصيد حسب العميل', 'cl') ?></div><div class="sgk"><h3>العملاء حسب الحالة</h3><?php $cS = array_count_values(array_map(fn($r) => $r['st'][0], $rows)); arsort($cS); echo $donut($cS, 'العملاء حسب الحالة', 'st', false); ?></div></div><?php endif; ?>
<p class="sgfx" id="sgfx" hidden><span></span> <button type="button" class="btn gh sm" id="sgfxc">عرض الكل</button></p>
<p class="mu sz sghint">اضغط على أي عمود أو جزء من الشارت عشان تشوف بياناته بس في الجدول اللي تحت.</p>
<form method="get" class="sgf" id="sgf"><input type="hidden" name="p" value="sales"><input type="hidden" name="v" value="<?= $sv ?>">
<?php foreach ($fields as $k) {
  if ($k === 'st') { echo '<select name="st" aria-label="الحالة"><option value="">الحالة</option>'; foreach (array_keys($stList) as $s0) echo '<option' . ($s0 === $F['st'] ? ' selected' : '') . '>' . e($s0) . '</option>'; echo '</select>'; continue; }
  if ($k === 'fr' || $k === 'to') { echo '<input type="date" name="' . $k . '" value="' . e($F[$k]) . '" placeholder="' . $FL[$k] . '" aria-label="' . $FL[$k] . '">'; continue; }
  if ($k === 'min' || $k === 'max') { echo '<input name="' . $k . '" inputmode="decimal" dir="ltr" value="' . e($F[$k] === null ? '' : (string)$F[$k]) . '" placeholder="' . $FL[$k] . '" aria-label="' . $FL[$k] . '">'; continue; }
  echo '<input name="' . $k . '" value="' . e($F[$k]) . '" placeholder="' . $FL[$k] . '" aria-label="' . $FL[$k] . '"' . ($k === 'ref' || $k === 'ctr' ? ' dir="auto"' : '') . '>'; } ?>
<div class="sgfb"><button class="s"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 5h18l-7 8v6l-4-2v-4z"/></svg> بحث</button><a class="btn sgrs" href="?p=sales&amp;v=<?= $sv ?>"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 12a8 8 0 1 1-2.3-5.7M20 4v4h-4"/></svg> إعادة تعيين</a></div></form>
<?php if ($filtered) echo '<p class="mu sz" style="margin:0 0 8px">النتايج بالفلاتر: ' . count($rows) . '.</p>'; ?>
<div class="sgpp"><label>في الصفحة <select id="sgpp"><option>15</option><option>30</option><option>50</option><option>100</option></select></label><span class="mu sz" id="sgpi"></span></div>
<?php if (!$rows) echo '<p class="mu">مفيش ' . ($sv === 'ctr' ? 'عقود' : 'مستندات') . ' هنا' . ($filtered ? ' بالفلاتر دي. اضغط «إعادة تعيين».' : '.') . '</p>'; else { ?>
<div class="tbl"><table class="sgt" id="sgt"><thead><tr><?php foreach ($COLS as $i => $c) echo '<th data-k="' . $c[3] . '" data-i="' . $i . '" tabindex="0" aria-sort="none">' . $c[0] . '<i aria-hidden="true"></i></th>'; ?><th data-k="t" data-i="<?= count($COLS) ?>" tabindex="0" aria-sort="none">الحالة<i aria-hidden="true"></i></th><th>الخيارات</th></tr></thead><tbody>
<?php foreach ($rows as $r) { echo '<tr data-cl="' . e($r['cl']) . '" data-st="' . e($r['st'][0] ?: 'بدون حالة') . '" data-m="' . e(substr($r['d'], 0, 7)) . '">'; foreach ($COLS as $c) echo '<td data-s="' . e((string)$c[2]($r)) . '">' . $c[1]($r) . '</td>'; echo '<td data-s="' . e($r['st'][0]) . '">' . $stCell($r['st']) . '</td><td><span class="ibs">' . $opt($r) . '</span></td></tr>'; } ?>
</tbody></table></div>
<nav class="sgpg" id="sgpg" aria-label="الصفحات"></nav><?php } ?>
</section></main>
<style>.sgtop{display:block}.crumb2{margin:0 0 10px;color:var(--mu);font-size:14px}.crumb2 a{color:var(--mu)}.sgb{display:flex;flex-wrap:wrap;gap:8px}.sgb .btn{background:#1f3a8a;color:#fff;border-color:#1f3a8a}
.sgc{padding:0;overflow:hidden}.sgh{background:#13263f;color:#fff;margin:0;padding:16px 22px;font-size:22px;font-weight:500;border-top:4px solid #1f3a8a}.sgo{font-size:16px;margin:18px 20px 10px}.sgo .mu{font-size:13px;font-weight:400}
.sgg{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;padding:0 20px}.sgg2{padding-top:18px}.sgk{border:1px solid var(--line,#e5e7eb);border-radius:10px;padding:12px 14px}.sgk h3{font-size:15px;margin:0 0 10px;padding-bottom:10px;border-bottom:1px solid var(--line,#eef0f3)}
.sgk h3 .mu{font-size:12px;font-weight:400}.sgbars{display:flex;flex-direction:column;gap:4px}
.sgbar{all:unset;box-sizing:border-box;display:grid;grid-template-columns:minmax(90px,38%) 1fr auto;align-items:center;gap:10px;padding:6px 8px;border-radius:8px;cursor:pointer;font-size:13px;transition:background .15s,opacity .15s}
.sgbar:hover,.sgbar:focus-visible{background:#eef3fb}.sgbar:focus-visible,.sgcol:focus-visible{outline:2px solid #1f3a8a;outline-offset:1px}.sgbl{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--ink)}
.sgbt{height:14px;background:#f1f4f9;border-radius:7px;overflow:hidden}.sgbt i{display:block;height:100%;border-radius:7px;transition:width .3s}.sgbar>b{font-size:12.5px;color:var(--ink2);min-width:84px;text-align:left;direction:ltr}
.sgcols{display:flex;align-items:stretch;gap:6px;height:190px}.sgcol{all:unset;box-sizing:border-box;flex:1;display:flex;flex-direction:column;align-items:center;gap:4px;padding:4px 2px;border-radius:8px;cursor:pointer;min-width:0;transition:background .15s,opacity .15s}.sgcol:hover{background:#eef3fb}
.sgcol>b{font-size:11px;color:var(--ink2);direction:ltr;white-space:nowrap}.sgct{flex:1;width:70%;max-width:42px;display:flex;align-items:flex-end;background:#f6f8fc;border-radius:6px}.sgct i{display:block;width:100%;border-radius:6px 6px 2px 2px}.sgcl{font-size:12px;color:var(--mu);white-space:nowrap}
.sgd{display:flex;align-items:center;gap:14px}.sgd svg{width:150px;flex:none}.sgsl{cursor:pointer;transition:opacity .15s}.sgsl:hover{opacity:.8}.sgd ul{list-style:none;margin:0;padding:0;flex:1;min-width:0}.sgd .sglg{display:flex;grid-template-columns:none;gap:8px;padding:5px 8px}.sgd .sglg i{width:12px;height:12px;border-radius:3px;flex:none}
.sgk.has .sgbar:not(.on),.sgk.has .sgcol:not(.on){opacity:.4}.sgk.has .sgsl:not(.on){opacity:.3}.sgbar.on,.sgcol.on{background:#e3ebf8}
.sgfx{display:flex;align-items:center;gap:10px;margin:12px 20px 0;padding:8px 12px;background:#eef3fb;border:1px solid #c8d6f0;border-radius:8px;font-size:14px}.sgfx[hidden]{display:none}.sghint{margin:8px 20px 0}
.sgf{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;padding:18px 20px 6px}.sgf input,.sgf select{width:100%}.sgfb{display:flex;gap:8px;align-items:center}.sgfb .btn,.sgfb button{display:inline-flex;align-items:center;gap:6px}.sgfb button{background:#1f3a8a;border-color:#1f3a8a;color:#fff}.sgrs{background:#13263f;color:#fff;border-color:#13263f}
.sgpp{display:flex;justify-content:space-between;align-items:center;padding:6px 20px 10px}.sgpp label{display:flex;align-items:center;gap:8px;font-size:14px}.sgpp select{width:auto;min-width:80px}.sz{font-size:13px}
.sgc .tbl{margin:0 20px}.sgt th{cursor:pointer;user-select:none;white-space:nowrap}.sgt th i{display:inline-block;width:7px;height:7px;margin-inline-start:6px;border-inline-end:1.5px solid #9aa3ad;border-bottom:1.5px solid #9aa3ad;transform:rotate(45deg);opacity:.5}.sgt th[aria-sort="ascending"] i{transform:rotate(225deg);opacity:1}.sgt th[aria-sort="descending"] i{opacity:1}
.sgt .sgn{color:#1d4ed8}.sgt .l2{display:block;font-size:12px;color:var(--mu)}.sgt .sdesc{display:block;max-width:280px;font-size:13px;color:var(--ink2)}.sgt .ibs{display:inline-grid;grid-template-columns:repeat(2,34px);gap:6px}.sgt .ib{display:inline-flex;align-items:center;justify-content:center;width:34px;height:32px;border:1px solid var(--line,#e5e7eb);border-radius:8px;color:var(--ink2);background:#fff}.sgt .ib:hover{color:var(--ink);border-color:var(--ink2)}.sgt .ib-pay{color:#0f7a4a}.sgt b.dg{color:var(--dg)}
.sgpg{display:flex;flex-wrap:wrap;gap:6px;padding:14px 20px 20px}.sgpg button{min-width:36px;padding:4px 10px}.sgpg button[aria-current]{background:#1f3a8a;color:#fff;border-color:#1f3a8a}</style>
<script>(()=>{const t=document.getElementById('sgt');if(!t)return;const tb=t.tBodies[0],rows=[...tb.rows],pp=document.getElementById('sgpp'),pg=document.getElementById('sgpg'),pi=document.getElementById('sgpi');let page=1,base=rows,list=rows,sorter=null;
const draw=()=>{const n=+pp.value,pages=Math.max(1,Math.ceil(list.length/n));page=Math.min(page,pages);tb.replaceChildren(...list.slice((page-1)*n,page*n));pi.textContent='يتم عرض '+Math.min(list.length,(page-1)*n+1)+' إلى '+Math.min(list.length,page*n)+' من '+list.length;
 pg.replaceChildren();if(pages>1)for(let i=1;i<=pages;i++){const b=document.createElement('button');b.type='button';b.className='btn gh sm';b.textContent=i;if(i===page)b.setAttribute('aria-current','page');b.onclick=()=>{page=i;draw()};pg.append(b)}};
t.tHead.querySelectorAll('th[data-k]').forEach(th=>{const go=()=>{const i=+th.dataset.i,k=th.dataset.k,d=th.getAttribute('aria-sort')==='ascending'?-1:1;t.tHead.querySelectorAll('th').forEach(x=>x.setAttribute('aria-sort','none'));th.setAttribute('aria-sort',d>0?'ascending':'descending');
 const v=r=>r.cells[i].dataset.s||'';sorter=(a,b)=>{if(k==='n')return d*((parseFloat(v(a))||0)-(parseFloat(v(b))||0));if(k==='r'){const x=v(a).match(/\d+/g),y=v(b).match(/\d+/g);const nx=x?+x.join(''):0,ny=y?+y.join(''):0;return d*(nx-ny||v(a).localeCompare(v(b)))}return d*v(a).localeCompare(v(b),'ar')};list=[...base].sort(sorter);page=1;draw()};
 th.addEventListener('click',go);th.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();go()}})});pp.onchange=()=>{page=1;draw()};
const fx=document.getElementById('sgfx'),FN={cl:'العميل',st:'الحالة',m:'الشهر'};let cur=null;
const pick=(f,v,lb)=>{cur=cur&&cur.f===f&&cur.v===v?null:{f,v};document.querySelectorAll('[data-f]').forEach(el=>el.classList.toggle('on',!!cur&&el.dataset.f===cur.f&&el.dataset.v===cur.v));
 document.querySelectorAll('.sgk').forEach(k=>k.classList.toggle('has',!!cur&&!!k.querySelector('[data-f="'+(cur?cur.f:'')+'"]')));
 base=cur?rows.filter(r=>r.dataset[cur.f]===cur.v):rows;list=sorter?[...base].sort(sorter):base;page=1;draw();
 if(fx){fx.hidden=!cur;if(cur)fx.querySelector('span').textContent=FN[f]+': '+(lb||v)+' · '+base.length+' صف';}if(cur)t.scrollIntoView({behavior:'smooth',block:'nearest'})};
document.querySelectorAll('.sgk [data-f]').forEach(el=>{const lb=el.querySelector('.sgcl')?el.querySelector('.sgcl').textContent:'';el.addEventListener('click',()=>pick(el.dataset.f,el.dataset.v,lb));if(el.tagName!=='BUTTON'){el.setAttribute('tabindex','0');el.setAttribute('role','button');el.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();pick(el.dataset.f,el.dataset.v,lb)}})}});
const c=document.getElementById('sgfxc');if(c)c.onclick=()=>{if(cur)pick(cur.f,cur.v)};draw()})();</script>
