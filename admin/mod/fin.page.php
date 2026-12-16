<?php
// Money summary (main admin only): every client with contract value, paid, remaining, late amount and since when; new work and old work together. Reads only.
if (!defined('SIGMA_DATA')) exit;
if (!sg_is_admin()) { echo '<main class="body"><p class="msg e">هذه الصفحة للأدمن الرئيسي فقط.</p></main>'; return; }
require_once __DIR__ . '/../../api/fin-lib.php';
$FB = fin_board($reqs, $pay, $today);
$ff = in_array($_GET['f'] ?? '', ['rem', 'late'], true) ? $_GET['f'] : '';
$shownF = array_filter($FB['rows'], fn($r) => $ff === '' || ($ff === 'rem' ? $r['rem'] > 0.009 : $r['late'] > 0.009));
$cntF = fn($f) => count(array_filter($FB['rows'], fn($r) => $f === '' || ($f === 'rem' ? $r['rem'] > 0.009 : $r['late'] > 0.009)));
$T = $FB['T'];
$split = fn($n, $l) => $l > 0 ? '<span class="l2 mu">جديد ' . number_format($n) . ' · قديم ' . number_format($l) . '</span>' : '';
?>
<header class="top"><div class="tt"><h1>الملخص المالي</h1><p>كل العملاء في مكان واحد: قيمة العقود والمدفوع والمتبقي والمتأخر ومن إمتى، الشغل الجديد والقديم مع بعض. الصفحة بتعرض بس، والتعديل من صفحات الدفعات والفواتير والشغل القديم.</p></div></header>
<main class="body">
<div class="kpis">
 <div class="kpi"><span>إجمالي قيمة العقود</span><b><?= number_format($T['value']) ?></b><small>ريال · <?= $T['n'] ?> عقد وفاتورة</small></div>
 <div class="kpi ok"><span>المدفوع</span><b><?= number_format($T['paid']) ?></b><small>ريال</small></div>
 <a class="kpi wr" href="?p=fin&f=rem"><span>المتبقي</span><b><?= number_format($T['rem']) ?></b><small>ريال<?= $T['ret'] > 0.009 ? ' · منها حجز جودة ' . number_format($T['ret']) : '' ?></small></a>
 <a class="kpi dg" href="?p=fin&f=late"><span>المتأخر</span><b><?= number_format($T['late']) ?></b><small>ريال · <?= $T['lateC'] ?> عميل</small></a>
</div>
<section class="card"><h2>العملاء <span class="mu">الأكثر تأخيراً أولاً</span></h2>
<div class="bar"><nav class="tabs" aria-label="تصفية العملاء"><?php foreach (['' => 'الكل', 'rem' => 'عليهم متبقي', 'late' => 'متأخرين'] as $k => $l) echo '<a href="?p=fin' . ($k !== '' ? '&f=' . $k : '') . '"' . ($k === $ff ? ' aria-current="page"' : '') . '>' . $l . ' <span class="num">' . $cntF($k) . '</span></a>'; ?></nav></div>
<?php if (!$FB['rows']): ?><p class="empty">لا توجد مبالغ مسجلة بعد. تظهر هنا العقود والدفعات والفواتير والشغل القديم أول ما تتسجل.</p>
<?php elseif (!$shownF): ?><p class="empty">لا يوجد عملاء في هذا التصنيف.</p>
<?php else: ?><div class="tbl"><table><thead><tr><th>العميل</th><th>رقم السجل</th><th>الرقم الضريبي</th><th>العقود والفواتير</th><th>الإجمالي (ريال)</th><th>المدفوع</th><th>المتبقي</th><th>المتأخر</th><th>متأخر من</th></tr></thead><tbody>
<?php foreach ($shownF as $r): ?><tr>
<td><a href="<?= e($r['link']) ?>"><b><?= e($r['name']) ?></b></a></td>
<td class="num"><?= $r['cr'] !== '' ? e($r['cr']) : '<span class="mu">—</span>' ?></td>
<td class="num"><?= $r['vat'] !== '' ? e($r['vat']) : '<span class="mu">—</span>' ?></td>
<td class="num"><?= $r['n'] + $r['ln'] + $r['qn'] ?><?= $r['ln'] ? '<span class="l2 mu">منها ' . $r['ln'] . ' عقد قديم</span>' : '' ?><?= $r['qn'] ? '<span class="l2 mu">منها ' . $r['qn'] . ' فاتورة قيود</span>' : '' ?></td>
<td><b><?= money($r['value']) ?></b><?= $split($r['nv'], $r['lv']) ?></td>
<td><?= money($r['paid']) ?><?= $split($r['np'], $r['lp']) ?></td>
<td><?= $r['rem'] > 0.009 ? '<b>' . money($r['rem']) . '</b>' . $split($r['nrem'], $r['lrem']) . ($r['ret'] > 0.009 ? '<span class="l2 mu">منها حجز جودة ' . number_format($r['ret'], 2) . '</span>' : '') : '<span class="pill ok">خالص</span>' ?></td>
<td><?= $r['late'] > 0.009 ? '<b>' . money($r['late']) . '</b><span class="l2 mu">' . $r['lateN'] . ' بند</span>' : '<span class="mu">—</span>' ?></td>
<td><?= $r['since'] !== '' ? ard($r['since']) . ' <span class="pill dg">' . $r['days'] . ' يوم</span>' : '<span class="mu">—</span>' ?></td></tr>
<?php endforeach; ?>
<tr><th>الإجمالي</th><th></th><th></th><th class="num"><?= $T['n'] ?></th><th><?= money($T['value']) ?></th><th><?= money($T['paid']) ?></th><th><?= money($T['rem']) ?></th><th><?= money($T['late']) ?></th><th></th></tr>
</tbody></table></div><?php endif; ?></section>
<section class="card"><h2>تفاصيل المتأخرات <span class="mu">الأقدم أولاً</span></h2>
<?php if (!$FB['late']): ?><p class="empty">لا توجد مبالغ متأخرة.</p><?php else: ?>
<div class="tbl"><table><thead><tr><th>العميل</th><th>البند</th><th>المبلغ (ريال)</th><th>متأخر من</th><th></th></tr></thead><tbody>
<?php foreach ($FB['late'] as $x): ?><tr><td><?= e($FB['rows'][$x['key']]['name'] ?? '') ?></td><td><?= e($x['what']) ?></td><td><b><?= money($x['amount']) ?></b></td><td><?= ard($x['since']) ?> <span class="pill dg"><?= $x['days'] ?> يوم</span></td><td class="act"><a class="btn s sm" href="<?= e($x['link']) ?>">فتح</a></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
<p class="mu" style="font-size:13px;margin:10px 0 0">فواتير قيود بتستحق بعد شهر من تاريخها، وحجز جودة الأعمال بعد سنة من تاريخ الفاتورة. العقد القديم المكتوب باليد بيتحسب متأخر من نهاية مدته. الشغل الجديد بيتحسب من موعد الدفعة أو الفاتورة.</p></section>
</main>
