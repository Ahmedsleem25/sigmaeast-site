<?php
// All money in one list (?p=money), main admin only (Ahmed, 20 Dec 2026: «مفيش جديد وقديم، كله شغل واحد»): every contract, invoice, instalment,
// credit note, receipt and payment, whatever page it was entered on, with its date, client and amount, and a link to open or edit it there.
// Read-only: built from the same records as «الملخص المالي».
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qy-lib.php'; require_once __DIR__ . '/../../api/fin-lib.php';
$MF = fin_board($reqs, $pay, $today);
$MT = ['inv' => 'فاتورة', 'ctr' => 'عقد', 'inst' => 'دفعة مستحقة', 'crn' => 'إشعار دائن', 'rcpt' => 'سند قبض', 'pay' => 'تحصيل', 'ref' => 'استرداد'];
$mc = (string)($_GET['c'] ?? ''); if (!isset($MF['rows'][$mc])) $mc = '';
$mt = isset($MT[$_GET['t'] ?? '']) ? $_GET['t'] : '';
$day = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : '';
$mfr = $day($_GET['fr'] ?? ''); $mto = $day($_GET['to'] ?? ''); $ms = trim(sigma_clean((string)($_GET['s'] ?? ''), 60));
$L = [];
foreach ($MF['bill'] as $x) $L[] = $x + ['dir' => 'bill'];
foreach ($MF['col'] as $x) $L[] = $x + ['dir' => 'col'];
$L = array_values(array_filter($L, fn($x) => ($mc === '' || $x['key'] === $mc) && ($mt === '' || $x['t'] === $mt) && ($mfr === '' || $x['d'] >= $mfr) && ($mto === '' || $x['d'] <= $mto)
  && ($ms === '' || mb_stripos($x['w'] . ' ' . ($MF['rows'][$x['key']]['name'] ?? ''), $ms) !== false)));
usort($L, fn($a, $b) => strcmp($b['d'], $a['d']) ?: strcmp($a['dir'], $b['dir']));
$sB = 0.0; $sC = 0.0; foreach ($L as $x) { if ($x['dir'] === 'bill') $sB += $x['a']; else $sC += $x['a']; }
$R = $mc !== '' ? $MF['rows'][$mc] : null; $T = $MF['T'];
$cl = $MF['rows']; uasort($cl, fn($a, $b) => strcmp($a['name'], $b['name']));
$show = array_slice($L, 0, 400);
?>
<header class="top"><div class="tt"><h1>كل الفلوس</h1><p>كل عقد وفاتورة ودفعة وإشعار وسند قبض في قايمة واحدة، مهما كانت الصفحة اللي اتسجل منها. اضغط «فتح» عشان تعدّل البند في مكانه.</p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg e">' . e($msg) . '</p>'; ?>
<form method="get" class="card hm-f" style="margin:0"><input type="hidden" name="p" value="money">
 <label><span>العميل</span><select name="c"><option value="">كل العملاء</option><?php foreach ($cl as $k => $r) echo '<option value="' . e($k) . '"' . ($k === $mc ? ' selected' : '') . '>' . e($r['name']) . '</option>'; ?></select></label>
 <label><span>النوع</span><select name="t"><option value="">كل الأنواع</option><?php foreach ($MT as $k => $l) echo '<option value="' . $k . '"' . ($k === $mt ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
 <label><span>من</span><input type="date" name="fr" value="<?= e($mfr) ?>"></label><label><span>إلى</span><input type="date" name="to" value="<?= e($mto) ?>"></label>
 <label class="hm-s"><span>بحث</span><input type="search" name="s" value="<?= e($ms) ?>" placeholder="رقم فاتورة أو عقد أو كلمة من الوصف"></label>
 <button class="btn s sm">عرض</button><?php if ($mc . $mt . $mfr . $mto . $ms !== '') echo ' <a class="btn gh sm" href="?p=money">مسح الفلاتر</a>'; ?></form>
<div class="kpis">
 <div class="kpi"><span>المطلوب (عقود وفواتير)</span><b><?= number_format($sB, 2) ?></b><small>ريال · في القايمة دي</small></div>
 <div class="kpi ok"><span>المحصّل</span><b><?= number_format($sC, 2) ?></b><small>ريال · في القايمة دي</small></div>
 <div class="kpi wr"><span>المتبقي<?= $R ? ' على العميل' : '' ?></span><b><?= number_format($R ? $R['rem'] : $T['rem'], 2) ?></b><small>ريال · لحد النهاردة</small></div>
 <div class="kpi dg"><span>المتأخر<?= $R ? ' على العميل' : '' ?></span><b><?= number_format($R ? $R['late'] : $T['late'], 2) ?></b><small>ريال<?= $R && $R['since'] ? ' · من ' . strip_tags(ard($R['since'])) : '' ?></small></div>
</div>
<section class="card"><h2>البنود <span class="mu"><?= count($L) ?> بند<?= count($L) > 400 ? ' · أول 400' : '' ?></span></h2>
<?php if (!$L) echo '<p class="mu">مفيش بنود بالفلاتر دي.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>التاريخ</th><th>العميل</th><th>البند</th><th>النوع</th><th>مطلوب (ريال)</th><th>محصّل (ريال)</th><th></th></tr></thead><tbody>
<?php foreach ($show as $x) echo '<tr><td>' . ard($x['d']) . '</td><td>' . e($MF['rows'][$x['key']]['name'] ?? '—') . '</td><td>' . e($x['w']) . '</td><td><span class="pill ' . ($x['dir'] === 'col' ? 'ok' : ($x['t'] === 'crn' ? 'dg' : 'plain')) . '">' . e($MT[$x['t']] ?? '') . '</span></td><td class="num">' . ($x['dir'] === 'bill' ? '<span class="num' . ($x['a'] < 0 ? ' dg' : '') . '">' . number_format($x['a'], 2) . '</span>' : '') . '</td><td class="num">' . ($x['dir'] === 'col' ? '<span class="num' . ($x['a'] < 0 ? ' dg' : '') . '">' . number_format($x['a'], 2) . '</span>' : '') . '</td><td>' . ($x['u'] !== '' ? '<a class="btn gh sm" href="' . e($x['u']) . '">فتح</a>' : '') . '</td></tr>'; ?>
</tbody><tfoot><tr><th colspan="4">الإجمالي</th><th class="num"><?= number_format($sB, 2) ?></th><th class="num"><?= number_format($sC, 2) ?></th><th></th></tr></tfoot></table></div><?php } ?>
<p class="mu" style="font-size:13px;margin:10px 0 0">الإشعار الدائن بيظهر بالسالب في المطلوب، والاسترداد بالسالب في المحصّل. المتبقي والمتأخر محسوبين زي «الملخص المالي».</p></section>
</main>
