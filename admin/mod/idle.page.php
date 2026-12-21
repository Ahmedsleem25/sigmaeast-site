<?php
if (!defined('SIGMA_DATA')) exit;
// equipment that is not rented today, longest idle first, so the team knows what to push
$today = date('Y-m-d'); $idle = fl_idle($today); $all = fl_eq(); $crews = fl_crews();
$cnt = array_count_values(array_column(array_filter($all, 'is_array'), 'status'));
$HOW = ['back' => 'رجعت من عميل', 'booking' => 'انتهى حجزها', 'added' => 'من يوم ما أضيفت'];
$crewOf = []; foreach ($crews as $cid => $c) foreach (array_keys(fl_crew_members($cid)) as $m) $crewOf[$m] = $c['name'];
$fullCrews = (int)(fl_avail_public()['crews'] ?? 0);
$cst = fl_cat_state($today); $wl = fl_wait_list($reqs ?? []); $nReady = count(array_filter($wl, fn($w) => $w['ready']));
$catTx = fn($k) => FL_SITE_CATS[$k][0] ?? $k;
?>
<header class="top"><div class="tt"><h1>المعدات الفاضية وقائمة الانتظار</h1><p>المعدات غير المؤجرة اليوم، الأقدم في التوقف أولاً. هذا الترتيب نفسه يجعل المتاح يظهر أولاً في صور الموقع وفي اختيارات طلب عرض السعر.</p></div></header>
<main class="body">
<div class="kpis" style="margin-bottom:14px"><div class="kpi"><span>متاحة اليوم</span><b class="num"><?= count($idle) ?></b></div><div class="kpi"><span>مؤجرة</span><b class="num"><?= (int)($cnt['rented'] ?? 0) ?></b></div><div class="kpi"><span>في الصيانة</span><b class="num"><?= (int)($cnt['maintenance'] ?? 0) ?></b></div><div class="kpi"><span>أطقم أسفلت كاملة متاحة</span><b class="num"><?= $fullCrews ?></b></div></div>
<?php if ($nReady) echo '<p class="msg">أصبحت معدة متاحة من فئة عليها قائمة انتظار: ' . $nReady . ' طلب جاهز، تواصل مع صاحبه أولاً. التفاصيل في «قائمة الانتظار» أدناه.</p>'; ?>
<section class="card"><h2>الفئات</h2><p class="mu" style="margin:-4px 0 10px">العدد من «العدد في الموقع» في صفحة المعدات، أو المسجل إذا لم تكتب عدداً. عندما تكون الفئة كلها مشغولة، يكتب الموقع عليها «محجوزة حالياً» وأقرب موعد متاح، وتصل الطلبات عليها بعلامة «قائمة انتظار».</p>
<div class="tbl"><table><thead><tr><th>الفئة</th><th>العدد</th><th>مشغولة</th><th>متاحة</th><th>أقرب موعد تتاح فيه</th></tr></thead><tbody>
<?php foreach ($cst as $k => $c): ?><tr><td><?= e($catTx($k)) ?></td><td class="num"><?= (int)$c['n'] ?></td><td class="num"><?= (int)$c['busy'] ?></td><td><?= $c['full'] ? '<span class="pill dg">محجوزة بالكامل</span>' : '<span class="num">' . (int)$c['free'] . '</span>' ?></td><td><?= $c['full'] ? ($c['next'] ? '<span class="num">' . e($c['next']) . '</span>' : '<span class="mu">غير معروف من الحجوزات</span>') : '<span class="mu">—</span>' ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<section class="card" id="wait"><h2>قائمة الانتظار</h2>
<?php if (!$wl) echo '<p class="empty">لا توجد طلبات انتظار مفتوحة. يدخل الطلب هنا إذا طلب العميل فئة كانت محجوزة بالكامل وقت الطلب.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>الطلب</th><th>العميل</th><th>الفئة</th><th>الحالة الآن</th><th></th></tr></thead><tbody>
<?php foreach ($wl as $w): $r = $w['r']; ?><tr><td><b class="num"><?= e($r['no'] ?? '—') ?></b><span class="l2"><?= ard(substr($r['ts'] ?? '', 0, 10)) ?> · <?= e($r['status'] ?? '') ?></span></td>
<td><b><?= e(($r['name'] ?? '') ?: '—') ?></b><span class="l2 en"><?= e($r['phone'] ?? '') ?></span></td>
<td><?= e(implode('، ', array_map($catTx, array_keys($w['cats'])))) ?></td>
<td><?php foreach ($w['cats'] as $k => $c) echo '<div>' . ($c['free'] > 0 ? '<span class="pill ok">أصبح متاحاً ' . (int)$c['free'] . '، تواصل مع العميل</span>' : '<span class="pill wr">ما زالت محجوزة' . ($c['next'] ? ' · تتاح ' . e($c['next']) : '') . '</span>') . '</div>'; ?></td>
<td><a class="btn gh sm" href="?q=<?= e($r['id']) ?>">الطلب</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php } ?></section>
<section class="card"><h2>المعدات الفاضية</h2>
<?php if (!$all) echo '<p class="empty">أضف المعدات أولاً من صفحة المعدات.</p>';
elseif (!$idle) echo '<p class="empty">كل المعدات تعمل أو في الصيانة اليوم.</p>';
else { ?>
<div class="tbl"><table><thead><tr><th>المعدة</th><th>النوع</th><th>متاحة منذ</th><th>كيف</th><th>الحجز القادم</th><th></th></tr></thead><tbody>
<?php foreach ($idle as $id => $e): $nx = $e['next']; ?>
<tr><td><span class="en"><?= e($e['code'] ?? '') ?></span> <?= e($e['name'] ?? '') ?><?= isset($crewOf[$id]) ? ' <span class="pill ok">' . e($crewOf[$id]) . '</span>' : '' ?></td>
<td><?= e(FL_KINDS[$e['kind'] ?? ''] ?? ($e['kind'] ?? '')) ?><?= !empty($e['model']) ? ' <span class="mu en">' . e($e['model']) . '</span>' : '' ?></td>
<td><?= $e['since'] ? '<span class="num">' . e($e['since']) . '</span> · <b>' . (int)$e['days'] . '</b> يوم' : '—' ?></td>
<td><?= e($HOW[$e['how']] ?? '') ?></td>
<td><?= $nx ? '<span class="num">' . e($nx['from']) . '</span>' . (!empty($nx['client']) ? ' · ' . e($nx['client']) : '') : '<span class="mu">لا يوجد</span>' ?></td>
<td><a class="btn gh sm" href="?p=cal&t=eq:<?= e($id) ?>#book">احجزها</a></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php } ?></section>
</main>
