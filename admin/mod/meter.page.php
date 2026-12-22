<?php
if (!defined('SIGMA_DATA')) exit;
// Meters and oil changes (Ahmed, 22 Dec 2026): «تغير الزيوت يتوقف علي عدد الساعات للمعده والوايت والتنكر يتوقف علي عدد الكيلوميتر
// وانقلهم لقسم خاص يكتب بها ارقام العداد للسيارات وعدد الساعات للمعدات»
$eq = array_filter(fl_eq(), 'is_array'); uasort($eq, fn($a, $b) => strcmp($a['code'], $b['code']));
$mt = mt_all(); $ro = sg_previewing(); $cAdd = can('eq', 'add') && !$ro; $cEd = can('eq', 'edit') && !$ro; $cDel = can('eq', 'delete') && !$ro;
$today = date('Y-m-d'); $sel = preg_replace('/[^a-f0-9]/', '', (string)($_GET['e'] ?? ''));
$fmt = fn($v) => $v === null || $v === '' ? '—' : number_format((float)$v, fmod((float)$v, 1) ? 1 : 0);
$ST = ['late' => ['فات موعده', 'dg'], 'soon' => ['اقترب موعده', 'wr'], 'ok' => ['في موعده', 'ok'], 'nooil' => ['سجّل آخر تغيير زيت', 'pr'], 'noevery' => ['حدّد كل كم يتغير', 'pr']];
$rows = []; $cnt = ['late' => 0, 'soon' => 0, 'ok' => 0, 'nooil' => 0, 'noevery' => 0];
foreach ($eq as $id => $e) { $s = mt_state($e, $mt, $today); $rows[$id] = $s; $cnt[$s['st']] = ($cnt[$s['st']] ?? 0) + 1; }
$ord = ['late' => 0, 'soon' => 1, 'nooil' => 2, 'noevery' => 3, 'ok' => 4];
uksort($rows, fn($a, $b) => [$ord[$rows[$a]['st']], $rows[$a]['left'] ?? 0, $eq[$a]['code']] <=> [$ord[$rows[$b]['st']], $rows[$b]['left'] ?? 0, $eq[$b]['code']]);
$kinds = []; foreach ($eq as $e) $kinds[$e['kind'] ?? 'other'] = $e;
?>
<header class="top"><div class="tt"><h1>العدادات وتغيير الزيت</h1><p>تغيير الزيت والفلاتر للمعدات بعدد الساعات، وللوايت والتنكر بعدد الكيلومترات. سجّل قراءة العداد كل فترة، وسجّل كل تغيير زيت بقراءته، فيحسب الموقع الموعد القادم.</p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<div class="kpis" style="margin-bottom:14px"><div class="kpi"><span>فات موعد تغيير الزيت</span><b class="num"><?= $cnt['late'] ?></b></div><div class="kpi"><span>اقترب موعده</span><b class="num"><?= $cnt['soon'] ?></b></div><div class="kpi"><span>في موعده</span><b class="num"><?= $cnt['ok'] ?></b></div><div class="kpi"><span>تنقصها بيانات</span><b class="num"><?= $cnt['nooil'] + $cnt['noevery'] ?></b></div></div>
<?php if (!$eq) echo '<p class="empty">أضف المعدات أولاً من صفحة المعدات.</p>'; else { ?>
<section class="card"><h2>كل المعدات والسيارات</h2>
<div class="tbl"><table><thead><tr><th>المعدة</th><th>العداد</th><th>آخر قراءة</th><th>آخر تغيير زيت</th><th>يتغير كل</th><th>الموعد القادم</th><th>الحالة</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $id => $s): $e = $eq[$id]; $u = mt_unit_tx($e); $c = $s['cur']; $o = $s['oil']; ?>
<tr<?= $id === $sel ? ' style="outline:2px solid var(--pr)"' : '' ?>><td><b class="en"><?= e(fl_no($e)) ?></b> <?= e($e['name'] ?? '') ?><span class="l2"><?= e(FL_KINDS[$e['kind'] ?? ''] ?? '') ?></span></td>
<td><?= fl_is_vehicle($e) ? 'كيلومتر' : 'ساعات' ?></td>
<td><?= $c ? '<b class="num">' . $fmt($c['v']) . '</b> ' . $u . '<span class="l2">' . ard($c['d']) . '</span>' : '<span class="mu">لا توجد</span>' ?></td>
<td><?= $o ? '<span class="num">' . $fmt($o['v']) . '</span> ' . $u . '<span class="l2">' . ard($o['d']) . '</span>' : '<span class="mu">لم يُسجل</span>' ?></td>
<td><?= $s['every'] ? '<span class="num">' . $fmt($s['every']) . '</span> ' . $u . (isset($mt['every_eq'][$id]) ? ' <span class="mu">(خاص بها)</span>' : '') : '<span class="mu">—</span>' ?></td>
<td><?= $s['due'] !== null ? '<b class="num">' . $fmt($s['due']) . '</b> ' . $u . '<span class="l2">' . ($s['left'] > 0 ? 'باقي ' . $fmt($s['left']) . ' ' . $u : 'تجاوز بـ ' . $fmt(-$s['left']) . ' ' . $u) . '</span>' : '<span class="mu">—</span>' ?></td>
<td><span class="pill <?= $ST[$s['st']][1] ?>"><?= $ST[$s['st']][0] ?></span></td>
<td><a class="btn gh sm" href="?p=meter&e=<?= e($id) ?>#rec">تسجيل</a></td></tr>
<?php endforeach; ?></tbody></table></div></section>
<?php if ($sel && isset($eq[$sel])): $e = $eq[$sel]; $u = mt_unit_tx($e); $ul = mt_unit_tx($e, true); $s = $rows[$sel]; $m = $mt['m'][$sel] ?? []; ?>
<section class="card" id="rec"><h2><?= e(fl_no($e)) ?> · <?= e($e['name'] ?? '') ?></h2>
<p class="mu" style="margin:-4px 0 10px">العداد بالـ<?= $ul ?>. آخر قراءة: <?= $s['cur'] ? '<b class="num">' . $fmt($s['cur']['v']) . '</b> ' . $u . ' (' . ard($s['cur']['d']) . ')' : 'لا توجد' ?>.</p>
<?php if ($cAdd): ?>
<div class="g2" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px">
<form method="post" class="form"><?= $hid('mt_read') ?><input type="hidden" name="id" value="<?= e($sel) ?>"><h3 style="margin:0">قراءة العداد</h3>
 <label>التاريخ<input type="date" name="d" value="<?= $today ?>" max="<?= $today ?>"></label>
 <label>قراءة العداد (<?= $u ?>)<input name="v" inputmode="decimal" required dir="ltr"></label>
 <label>ملاحظة<input name="note" maxlength="160"></label>
 <label class="chk"><input type="checkbox" name="new" value="1"> عداد جديد أو صُفّر (تُقبل قراءة أقل من السابقة)</label>
 <button class="btn">حفظ القراءة</button></form>
<form method="post" class="form"><?= $hid('mt_oil') ?><input type="hidden" name="id" value="<?= e($sel) ?>"><h3 style="margin:0">تغيير زيت وفلاتر</h3>
 <label>تاريخ التغيير<input type="date" name="d" value="<?= $today ?>" max="<?= $today ?>"></label>
 <label>قراءة العداد عند التغيير (<?= $u ?>)<input name="v" inputmode="decimal" required dir="ltr"></label>
 <label>ملاحظة<input name="note" maxlength="160" placeholder="مثل: زيت محرك وفلتر ديزل"></label>
 <label class="chk"><input type="checkbox" name="new" value="1"> عداد جديد أو صُفّر</label>
 <button class="btn">حفظ تغيير الزيت</button></form>
</div>
<?php endif; ?>
<?php if ($cEd): ?>
<form method="post" class="bar" style="margin-top:14px"><?= $hid('mt_every') ?><input type="hidden" name="id" value="<?= e($sel) ?>">
 <label>مدة خاصة بهذه المعدة: كل<input name="v" inputmode="decimal" dir="ltr" style="width:110px" value="<?= isset($mt['every_eq'][$sel]) ? e((string)$mt['every_eq'][$sel]) : '' ?>"> <?= $u ?></label>
 <button class="btn gh sm">حفظ</button><span class="mu">اتركها فارغة لتتبع مدة النوع (<?= ($k = (float)($mt['every'][$e['kind'] ?? ''] ?? 0)) ? 'كل ' . $fmt($k) . ' ' . $u : 'غير محددة' ?>).</span></form>
<?php endif; ?>
<?php $hist = []; foreach ((array)($m['r'] ?? []) as $x) $hist[] = ['r', $x]; foreach ((array)($m['o'] ?? []) as $x) $hist[] = ['o', $x];
usort($hist, fn($a, $b) => [$b[1]['d'], $b[1]['at'] ?? ''] <=> [$a[1]['d'], $a[1]['at'] ?? '']); ?>
<h3>السجل</h3>
<?php if (!$hist) echo '<p class="empty">لم تُسجل قراءات بعد.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>التاريخ</th><th>النوع</th><th>القراءة</th><th>ملاحظة</th><th>سجّلها</th><th></th></tr></thead><tbody>
<?php foreach ($hist as [$t, $x]): ?><tr><td><?= ard($x['d']) ?></td><td><?= $t === 'o' ? '<span class="pill ok">تغيير زيت</span>' : 'قراءة' ?><?= !empty($x['new']) ? ' <span class="pill wr">عداد جديد</span>' : '' ?></td><td><b class="num"><?= $fmt($x['v']) ?></b> <?= $u ?></td><td><?= e($x['note'] ?? '') ?></td><td><?= e($x['by'] ?? '') ?></td>
<td><?php if ($cDel) echo '<form method="post" style="display:inline">' . $hid('mt_del') . '<input type="hidden" name="id" value="' . e($sel) . '"><input type="hidden" name="eid" value="' . e($x['id']) . '"><button class="btn gh sm dg">حذف</button></form>'; ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?>
</section>
<?php endif; ?>
<section class="card"><h2>كل كم يتغير الزيت لكل نوع</h2>
<p class="mu" style="margin:-4px 0 10px">اكتب المدة من كتيب الشركة المصنعة أو حسب نظام الورشة. المعدات بالساعات، والوايت والتنكر بالكيلومترات. يمكن تحديد مدة خاصة لأي معدة من صفحتها هنا.</p>
<div class="tbl"><table><thead><tr><th>النوع</th><th>العداد</th><th>يتغير كل</th></tr></thead><tbody>
<?php foreach ($kinds as $k => $ex): $u = mt_unit_tx($ex); ?><tr><td><?= e(FL_KINDS[$k] ?? $k) ?></td><td><?= fl_is_vehicle($ex) ? 'كيلومتر' : 'ساعات' ?></td>
<td><?php if ($cEd): ?><form method="post" class="bar" style="margin:0"><?= $hid('mt_every') ?><input type="hidden" name="kind" value="<?= e($k) ?>"><input name="v" inputmode="decimal" dir="ltr" style="width:110px" value="<?= isset($mt['every'][$k]) ? e((string)$mt['every'][$k]) : '' ?>" placeholder="اكتب الرقم"> <?= $u ?> <button class="btn gh sm">حفظ</button></form><?php else: echo isset($mt['every'][$k]) ? '<span class="num">' . $fmt($mt['every'][$k]) . '</span> ' . $u : '<span class="mu">غير محددة</span>'; endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div></section>
<?php } ?>
</main>
