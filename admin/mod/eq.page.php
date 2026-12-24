<?php
if (!defined('SIGMA_DATA')) exit;
$eq = fl_eq(); $crews = fl_crews(); $bk = fl_bookings(); $docs = fl_docs(); $today = date('Y-m-d');
$ro = sg_previewing(); $cAdd = can('eq', 'add') && !$ro; $cEd = can('eq', 'edit') && !$ro; $cDel = can('eq', 'delete') && !$ro;
$editE = $eq[preg_replace('/[^a-f0-9]/', '', $_GET['e'] ?? '')] ?? null;
$fk = $_GET['k'] ?? ''; $fs = $_GET['s'] ?? ''; $fq = trim((string)($_GET['q2'] ?? ''));
$list = array_filter($eq, fn($e) => (!$fk || $e['kind'] === $fk) && (!$fs || $e['status'] === $fs) && (!$fq || stripos($e['code'] . ' ' . fl_no($e) . ' ' . $e['name'] . ' ' . $e['chassis'] . ' ' . ($e['model'] ?? ''), $fq) !== false));
uasort($list, fn($a, $b) => strcmp($a['code'], $b['code']));
$ST_P = ['available' => 'bl', 'rented' => 'ok', 'maintenance' => 'wr']; // as the approved preview: working green, available blue, maintenance amber
$cnt = array_count_values(array_column($eq, 'status'));
$docBad = function ($id) use ($docs, $eq) { $n = 0; foreach (fl_doc_kinds('eq', $eq[$id] ?? null) as $k => $l) { $s = fl_doc_state(fl_doc_of($docs, 'eq', $id, $k)); if ($s !== 'valid') $n++; } return $n; };
$eform = function ($e) use ($hid, $crews, $eq) {
  $isNew = !$e; $e = $e ?: ['name' => '', 'kind' => 'paver', 'brand' => '', 'model' => '', 'year' => '', 'specs' => '', 'chassis' => '', 'plate' => '', 'status' => 'available', 'crew' => '', 'site' => '', 'note' => ''];
  ob_start(); ?>
<form method="post" id="add" data-eqf><?= $hid($isNew ? 'eq_save' : 'eq_edit') ?><?php if (!$isNew) echo '<input type="hidden" name="id" value="' . e($e['id']) . '">'; ?>
<div class="form w4">
 <label>رقم المعدة<input value="<?= e($isNew ? '' : fl_no($e)) ?>" readonly dir="ltr" placeholder="يتكوّن من نوع المعدة وآخر 3 أرقام من الشاسيه" title="حروف النوع وآخر 3 أرقام من رقم الهيكل"></label>
 <label>تعبئة سريعة من موديل<select data-model><option value="">اختر موديلاً</option><?php foreach (FL_MODELS as $m => [$k, $b]) echo '<option value="' . e($m) . '" data-k="' . $k . '" data-b="' . e($b) . '">' . e($b . ' ' . $m . ' · ' . FL_KINDS[$k]) . '</option>'; ?></select></label>
 <label>النوع<select name="kind" required><?php foreach (FL_KINDS as $k => $l) echo '<option value="' . $k . '"' . ($k === $e['kind'] ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
 <label>الاسم الداخلي<input name="name" value="<?= e($e['name']) ?>" maxlength="80" placeholder="مثل: فرادة 1"></label>
 <label>الماركة<input name="brand" value="<?= e($e['brand']) ?>" maxlength="40" dir="ltr"></label>
 <label>الموديل<input name="model" value="<?= e($e['model']) ?>" maxlength="40" dir="ltr"></label>
 <label>سنة الصنع<input name="year" value="<?= e((string)$e['year']) ?>" inputmode="numeric" pattern="(19|20)[0-9]{2}" dir="ltr"></label>
 <label>رقم الهيكل (الشاسيه)<input name="chassis" value="<?= e($e['chassis']) ?>" required maxlength="40" dir="ltr" title="يُكتب من البطاقة الجمركية، ولا يتكرر"></label>
 <label>رقم اللوحة إن وجد<input name="plate" value="<?= e($e['plate']) ?>" maxlength="30"></label>
 <label>الحالة<select name="status"><?php foreach (FL_STATUS as $k => $l) echo '<option value="' . $k . '"' . ($k === $e['status'] ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
 <label>ضمن طقم أسفلت<select name="crew"><option value="">ليست ضمن طقم</option><?php foreach ($crews as $c) echo '<option value="' . e($c['id']) . '"' . ($c['id'] === $e['crew'] ? ' selected' : '') . '>' . e($c['name']) . '</option>'; ?><option value="new">+ طقم جديد (الرقم التالي)</option></select></label>
 <label>الموقع الحالي<input name="site" value="<?= e($e['site']) ?>" maxlength="120"></label>
 <label class="w2">المواصفات المختصرة<input name="specs" value="<?= e($e['specs']) ?>" maxlength="160" placeholder="مثل: عرض فرد 9 م، وزن 12 طن"></label>
 <label class="w2">ملاحظة داخلية<input name="note" value="<?= e($e['note']) ?>" maxlength="300"></label>
</div>
<p class="mu" style="margin:10px 0 0">لا صور للمعدات هنا. الأوراق الرسمية لكل معدة تُرفع من صفحة الوثائق.</p>
<p class="acts" style="margin:12px 0 0"><button><?= $isNew ? 'إضافة المعدة' : 'حفظ التعديلات' ?></button><?php if (!$isNew) echo ' <a class="btn gh" href="?p=eq">إلغاء</a>'; ?></p>
</form>
<?php return ob_get_clean(); };
?>
<header class="top"><div class="tt"><h1>المعدات وأطقم الأسفلت</h1><p>كل معدة بكود ورقم هيكل خاص بها. طقم الأسفلت = فرادة + رصاصة استيل + رصاصة كفرات.</p></div><?php if ($cAdd && !$editE): ?><a class="btn" href="#add">+ إضافة معدة</a><?php endif; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php require_once __DIR__ . '/eqk.part.php'; $eqBlock = kit_eq_block(true); if ($eqBlock !== '') echo '<section class="card"><h2>مؤشرات المعدات <span class="mu">اضغط على أي جزء ليعرض السجل أدناه معداته فقط</span></h2>' . $eqBlock . '</section>'; else echo '<div class="kpis" style="margin-bottom:16px"><div class="kpi"><span>كل المعدات</span><b>0</b></div></div>'; ?>
<?php // equipment now (24 Dec 2026, from the «Car Rental» design): each machine with its driver today, where it is and its state; oil changes due soon
 $nowL = array_filter($eq, fn($x) => is_array($x) && ($x['status'] ?? '') !== 'retired'); if ($nowL) { require_once __DIR__ . '/../../api/ts-lib.php';
 $lk = ts_links(); $drA = fl_drivers(); $mtA = mt_all(); $oilL = [];
 foreach ($nowL as $x) { $m = mt_state($x, $mtA); if (in_array($m['st'], ['late', 'soon'], true)) $oilL[] = [$x, $m]; }
 usort($oilL, fn($a, $b) => $a[1]['left'] <=> $b[1]['left']);
 $rk = ['rented' => 0, 'maintenance' => 1, 'available' => 2]; uasort($nowL, fn($a, $b) => [($rk[$a['status']] ?? 3), fl_no($a)] <=> [($rk[$b['status']] ?? 3), fl_no($b)]); ?>
<div class="eqnow">
<section class="card"><h2>حالة المعدات الآن <span class="mu">كل معدة بسائقها اليوم وموقعها</span></h2>
<div class="tbl"><table><thead><tr><th>المعدة</th><th>النوع</th><th>السائق اليوم</th><th>الموقع أو العميل</th><th>الحالة</th></tr></thead><tbody>
<?php foreach (array_slice($nowL, 0, 12, true) as $x): $dv = ts_link_driver($x['id'], $today, '07:00', '', $lk); $bb = fl_day_booking($x['id'], $today, $bk, $eq); $where = $bb ? (($bb['kind'] ?? '') === 'maint' ? 'في الصيانة' : ($bb['client'] ?? '')) : ''; $where = $where !== '' ? $where : ($x['site'] ?? ''); ?>
<tr><td><a href="?p=eq&amp;e=<?= e($x['id']) ?>"><span class="code"><?= e(fl_no($x)) ?></span></a></td><td><?= e(FL_KINDS[$x['kind']] ?? 'أخرى') ?></td><td><?= $dv && isset($drA[$dv]) ? e($drA[$dv]['name']) : '<span class="mu">—</span>' ?></td><td><?= $where !== '' ? e($where) : '<span class="mu">—</span>' ?></td><td><span class="pill <?= ['available' => 'ok', 'rented' => 'pr', 'maintenance' => 'wr'][$x['status']] ?? '' ?>"><?= e(FL_STATUS[$x['status']] ?? $x['status']) ?></span></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php if (count($nowL) > 12) echo '<p class="mu" style="margin:8px 0 0;font-size:13px">أول 12 معدة من ' . count($nowL) . '، والباقي في «سجل المعدات» أدناه.</p>'; ?>
</section>
<section class="card"><h2>تغيير الزيت قرّب <span class="mu">من العدادات</span></h2>
<?php if ($oilL): ?><ul class="oil"><?php foreach (array_slice($oilL, 0, 6) as [$x, $m]) echo '<li><span class="code">' . e(fl_no($x)) . '</span><span>' . ($m['left'] <= 0 ? 'فات موعده بـ ' . number_format(-$m['left']) : 'باقي ' . number_format($m['left'])) . ' ' . e(mt_unit_tx($x)) . '</span><span class="dot" style="background:var(--' . ($m['left'] <= 0 ? 'dg' : 'or') . ')"></span></li>'; ?></ul>
<?php else: ?><p class="mu" style="margin:0">لا توجد معدة قرب موعد تغيير الزيت. <?= array_filter($mtA['every']) ? '' : 'اكتب كل كم يتغير الزيت لكل نوع من <a href="?p=meter">العدادات</a> ليشتغل التنبيه.' ?></p><?php endif; ?>
<p style="margin:10px 0 0"><a class="btn gh sm" href="?p=meter">العدادات وتغيير الزيت</a></p>
</section>
</div>
<?php } ?>
<?php require_once __DIR__ . '/sc.part.php'; echo $scBox($cEd); ?>
<?php if ($editE && $cEd): ?><section class="card"><h2>تعديل <?= e(fl_no($editE)) ?></h2><?= $eform($editE) ?></section><?php endif; ?>
<section class="card"><h2>أطقم الأسفلت</h2>
<?php if (!$crews) echo '<p class="empty">لا توجد أطقم بعد. أنشئ طقماً، أو اختر «طقم جديد» وأنت تضيف الفرادة.</p>'; ?>
<div class="crews" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:12px">
<?php foreach ($crews as $c): $mem = fl_crew_members($c['id'], $eq); $miss = fl_crew_missing($c['id'], $eq); $busy = array_filter($mem, fn($m) => fl_day_booking($m['id'], $today, $bk, $eq)); ?>
<div class="card" style="margin:0;padding:14px 16px" data-crew="<?= e($c['id']) ?>"><h3 style="margin:0 0 8px;font-size:15px"><?= e($c['name']) ?> <span class="pill <?= $miss ? 'wr' : ($busy ? 'pr' : 'ok') ?>"><?= $miss ? 'ناقص' : ($busy ? 'محجوز اليوم' : 'مكتمل') ?></span></h3>
<ul style="margin:0;padding:0 18px 0 0;font-size:13px"><?php foreach (FL_CREW_KINDS as $k) { $m = array_values(array_filter($mem, fn($x) => $x['kind'] === $k))[0] ?? null;
  echo '<li>' . FL_KINDS[$k] . ': ' . ($m ? '<a href="?p=eq&e=' . e($m['id']) . '">' . e(fl_no($m)) . '</a> <span class="mu en">' . e($m['chassis']) . '</span>' : '<span class="pill dg">غير مضافة</span>') . '</li>'; } ?></ul>
<p class="acts" style="margin:10px 0 0"><a class="btn gh sm" href="?p=cal&t=crew:<?= e($c['id']) ?>">التقويم والحجز</a><?php if ($cDel && !$mem) echo '<form method="post" style="display:inline">' . $hid('crew_del') . '<input type="hidden" name="id" value="' . e($c['id']) . '"><button class="btn gh sm dg">حذف الطقم</button></form>'; ?></p></div>
<?php endforeach; ?></div>
<?php if ($cAdd) echo '<form method="post" style="margin-top:12px">' . $hid('crew_add') . '<button class="btn gh sm">+ طقم أسفلت جديد (طقم ' . ($crews ? max(array_column($crews, 'no')) + 1 : 1) . ')</button></form>'; ?>
</section>
<section class="card"><h2>سجل المعدات</h2>
<form method="get" class="bar" style="margin-bottom:12px"><input type="hidden" name="p" value="eq"><input name="q2" value="<?= e($fq) ?>" placeholder="بحث بالكود أو الهيكل أو الموديل"><select name="k"><option value="">كل الأنواع</option><?php foreach (FL_KINDS as $k => $l) echo '<option value="' . $k . '"' . ($fk === $k ? ' selected' : '') . '>' . $l . '</option>'; ?></select><select name="s"><option value="">كل الحالات</option><?php foreach (FL_STATUS as $k => $l) echo '<option value="' . $k . '"' . ($fs === $k ? ' selected' : '') . '>' . $l . '</option>'; ?></select><button class="btn gh sm">تصفية</button></form>
<?php if (!$list) echo '<p class="empty">' . ($eq ? 'لا توجد معدات بهذه التصفية.' : 'لم تُضف معدات بعد. ابدأ من نموذج الإضافة بالأسفل.') . '</p>'; else { ?>
<div class="tbl"><table id="eqt"><thead><tr><th>الكود</th><th>المعدة</th><th>رقم الهيكل</th><th>الطقم</th><th>الحالة</th><th>اليوم</th><th>الوثائق</th><th></th></tr></thead><tbody>
<?php foreach ($list as $x): $b = fl_day_booking($x['id'], $today, $bk, $eq); $bad = $docBad($x['id']); ?>
<tr data-s="<?= e($x['status']) ?>" data-k="<?= e($x['kind']) ?>" data-e="<?= e($x['id']) ?>"><td class="en"><b><?= e(fl_no($x)) ?></b></td><td><b><?= e($x['name']) ?></b><div class="mu"><?= e((FL_KINDS[$x['kind']] ?? 'أخرى') . ($x['brand'] || $x['model'] ? ' · ' . trim($x['brand'] . ' ' . $x['model']) : '') . ($x['year'] ? ' · ' . $x['year'] : '')) ?></div></td>
<td class="en"><?= e($x['chassis']) ?></td><td><?= $x['crew'] && isset($crews[$x['crew']]) ? e($crews[$x['crew']]['name']) : '<span class="mu">—</span>' ?></td>
<td><span class="pill <?= $ST_P[$x['status']] ?>"><?= FL_STATUS[$x['status']] ?></span></td>
<td><?= $b ? '<span class="pill ' . ($b['kind'] === 'maint' ? 'wr' : 'pr') . '">' . ($b['kind'] === 'maint' ? 'صيانة' : 'محجوزة') . '</span> <span class="mu">' . e($b['client']) . '</span>' : '<span class="mu">متاحة</span>' ?></td>
<td><a href="?p=docs&o=eq:<?= e($x['id']) ?>"><?= $bad ? '<span class="pill ' . ($bad ? 'wr' : 'ok') . '">' . $bad . ' تحتاج متابعة</span>' : '<span class="pill ok">مكتملة</span>' ?></a></td>
<td class="acts"><?php if ($cEd) echo '<a class="btn gh sm" href="?p=eq&e=' . e($x['id']) . '">تعديل</a> '; ?><a class="btn gh sm" href="?p=cal&t=eq:<?= e($x['id']) ?>">التقويم</a><?php if (can('ts')) echo ' <a class="btn gh sm" href="?p=ts&amp;v=blank&amp;eq=' . e($x['id']) . '" title="ورقة شهرية فارغة للسائق">تايم شيت فارغ</a>'; ?>
<?php if ($cDel) echo '<details style="display:inline-block"><summary class="btn gh sm dg">حذف</summary><form method="post" class="bar" style="margin-top:6px">' . $hid('eq_del') . '<input type="hidden" name="id" value="' . e($x['id']) . '"><button class="btn sm dg">تأكيد الحذف</button></form></details>'; ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?>
</section>
<?php if ($cAdd && !$editE): ?><section class="card"><h2>إضافة معدة</h2><?= $eform(null) ?></section><?php endif; ?>
</main>
<script>
document.querySelectorAll('[data-eqf]').forEach(f => { const s = f.querySelector('[data-model]'); if (!s) return;
  s.addEventListener('change', () => { const o = s.selectedOptions[0]; if (!o.value) return; f.model.value = o.value; f.brand.value = o.dataset.b; f.kind.value = o.dataset.k; if (!f.name.value) f.name.value = o.textContent.split(' · ')[1]; }); });
</script>
<?= function_exists('kit_filter_js') ? kit_filter_js('eqt') : '' ?>
