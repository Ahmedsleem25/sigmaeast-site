<?php
// One search for the whole admin (Ahmed, 20 Dec 2026): clients, requests, contracts, invoices and receipts, equipment and drivers.
// Read-only. Each group shows only to users whose permissions cover its data; an employee sees only the requests the server already scoped to them.
if (!defined('SIGMA_DATA')) exit;
$fq = trim(sigma_clean((string)($_GET['s'] ?? ''), 80));
$fn = function ($t) { $t = mb_strtolower((string)$t); $t = strtr($t, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ـ' => '', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']); return preg_replace('/\s+/u', ' ', $t); };
$words = array_values(array_filter(explode(' ', $fn($fq)), fn($w) => $w !== ''));
// a phone typed as 05..., 5... or 9665... matches the stored 9665...
$ph = preg_replace('/\D/', '', strtr($fq, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
$phK = strlen($ph) >= 6 ? ltrim(preg_replace('/^(00)?966/', '', $ph), '0') : '';
$hit = function (...$f) use ($words, $fn, $phK) {
  $h = $fn(implode(' ', array_map('strval', $f)));
  if ($phK !== '' && strpos(preg_replace('/\D/', '', $h), $phK) !== false) return true;
  foreach ($words as $w) if (mb_strpos($h, $w) === false) return false;
  return (bool)$words;
};
$G = []; // group => [[title, sub, link]]
if ($words) {
  if (can('co')) foreach (crm_clients() as $cid => $c) if ($hit($c['name'] ?? '', $c['phone'] ?? '', $c['cr'] ?? '', $c['vat'] ?? '', $c['city'] ?? ''))
    $G['العملاء'][] = [$c['name'] ?? '', trim((($c['cr'] ?? '') !== '' ? 'سجل ' . $c['cr'] : '') . (($c['vat'] ?? '') !== '' ? ' · ضريبي ' . $c['vat'] : '')), '?p=cl&c=' . $cid];
  if (can('req')) foreach ($reqs as $r) if ($hit($r['name'] ?? '', $r['phone'] ?? '', $r['no'] ?? '', $r['equipment'] ?? '', $r['city'] ?? '', $r['company'] ?? ''))
    $G['الطلبات وعروض الأسعار'][] = [(($r['name'] ?? '') ?: 'عميل بدون اسم') . ' · ' . ($r['no'] ?? ''), mb_substr($r['equipment'] ?? '', 0, 80) . ' · ' . ($r['status'] ?? ''), '?q=' . $r['id']];
  if (can('ctr')) foreach (sd_contracts() as $c) if ($hit($c['no'] ?? '', $c['qno'] ?? '', $c['req']['name'] ?? '', $c['req']['phone'] ?? ''))
    $G['العقود'][] = [($c['no'] ?? '') . ' · ' . ($c['req']['name'] ?? ''), (SD_C_ST[$c['state']][0] ?? '') . ' · ' . number_format((float)($c['T']['total'] ?? 0), 2) . ' ريال', '?p=ctr&c=' . $c['id']];
  if (can('inv')) foreach (inv_all() as $i) if ($hit($i['no'] ?? '', $i['client'] ?? '', $i['cno'] ?? ''))
    $G['الفواتير الشهرية'][] = [(($i['no'] ?? '') ?: 'مسودة') . ' · ' . ($i['client'] ?? ''), inv_plabel($i['month']) . ' · ' . number_format((float)$i['T']['total'], 2) . ' ريال', '?p=inv&i=' . $i['id']];
  if (sg_sees_money()) {
    require_once __DIR__ . '/../../api/qy-lib.php'; require_once __DIR__ . '/../../api/legacy-lib.php'; $FQ = qy_all(); $fcl = crm_clients();
    $fcn = fn($code) => $fcl[qy_cid($FQ, $code)]['name'] ?? ($FQ['cus'][$code]['name'] ?? $code);
    foreach ((array)($FQ['ctr'] ?? []) as $c) if ($c['refs'] && $hit($c['no'], $c['name'], $fcn($c['code'])))
      $G['الفواتير والسندات'][] = ['عقد ' . $c['no'] . ' · ' . $fcn($c['code']), $c['name'] . ' · ' . count($c['refs']) . ' فاتورة', '?p=lg&c=' . qy_cid($FQ, $c['code']) . '#qct'];
    foreach (['inv' => 'فاتورة', 'rcpt' => 'سند قبض', 'crn' => 'إشعار دائن'] as $k => $l) foreach ($FQ[$k] as $x) if ($hit($x['ref'], $x['desc'] ?? '', $x['party'] ?? '', $fcn($x['code'] ?? '')))
      $G['الفواتير والسندات'][] = [$l . ' ' . $x['ref'] . ' · ' . $fcn($x['code'] ?? ''), strip_tags(ard($x['date'])) . ' · ' . number_format((float)($x['total'] ?? $x['amount'] ?? 0), 2) . ' ريال' . (($x['desc'] ?? '') !== '' ? ' · ' . mb_substr($x['desc'], 0, 50) : ''), '?p=lg&qe=' . $k . ':' . rawurlencode($x['ref']) . '#qed'];
    $FL = lg_all(); foreach ($FL['ctr'] as $c) if ($hit($c['no'] ?? '', $c['eq'] ?? '', $fcl[$c['cid']]['name'] ?? ''))
      $G['الفواتير والسندات'][] = ['عقد يدوي ' . (($c['no'] ?? '') ?: '') . ' · ' . ($fcl[$c['cid']]['name'] ?? ''), mb_substr($c['eq'] ?? '', 0, 60), '?p=lg&c=' . $c['cid']];
  }
  if (can('eq')) {
    foreach (fl_eq() as $id => $q) if ($hit(($q['code'] ?? '') . ' ' . fl_no($q), $q['name'] ?? '', $q['model'] ?? '', $q['brand'] ?? '', $q['plate'] ?? '', $q['serial'] ?? ''))
      $G['المعدات'][] = [fl_no($q) . ' · ' . ($q['name'] ?? ''), (FL_KINDS[$q['kind']] ?? '') . ' · ' . trim(($q['brand'] ?? '') . ' ' . ($q['model'] ?? '')), '?p=eq&e=' . $id];
    foreach (fl_drivers() as $id => $d) if ($hit($d['code'] ?? '', $d['name'] ?? '', $d['phone'] ?? ''))
      $G['السائقون والمشغلون'][] = [($d['code'] ?? '') . ' · ' . ($d['name'] ?? ''), ($d['role'] ?? '') === 'operator' ? 'مشغّل' : 'سائق', '?p=drv&d=' . $id];
  }
}
$fN = array_sum(array_map('count', $G));
?>
<header class="top"><div class="tt"><h1>البحث</h1><p><?= $fq === '' ? 'اكتب في خانة البحث فوق: اسم عميل، رقم جوال، رقم سجل أو ضريبي، رقم عقد أو فاتورة أو سند، أو كود معدة.' : ($fN ? $fN . ' نتيجة لـ «' . e($fq) . '»' : 'لا توجد نتائج لـ «' . e($fq) . '». جرّب كلمة أقصر أو جزء من الرقم.') ?></p></div></header>
<main class="body">
<?php foreach ($G as $g => $L): ?>
<section class="card fnd"><h2><?= e($g) ?> <span class="mu"><?= count($L) ?></span></h2><ul class="lr">
<?php foreach (array_slice($L, 0, 30) as [$t, $sub, $u]) echo '<li><a href="' . e($u) . '"><span class="x"><b>' . e($t) . '</b><span>' . e($sub) . '</span></span></a></li>'; ?>
</ul><?php if (count($L) > 30) echo '<p class="mu" style="margin:8px 0 0;font-size:13px">وهناك ' . (count($L) - 30) . ' نتيجة أخرى. اكتب كلمة أدق.</p>'; ?></section>
<?php endforeach; ?>
</main>
