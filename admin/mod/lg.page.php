<?php
// Old work: contracts and collections from before the new system, typed in by the admin. Not part of quotes, contracts, payments or invoices.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/legacy-lib.php';
$D = lg_all(); $cls = crm_clients(); $ro = sg_previewing();
$okm = fn($m) => preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $m);
$fc = preg_replace('/[^a-f0-9]/', '', $_GET['c'] ?? ''); if (!isset($cls[$fc])) $fc = '';
$eC = $D['ctr'][preg_replace('/[^a-f0-9]/', '', $_GET['lc'] ?? '')] ?? null; $eP = $D['pay'][preg_replace('/[^a-f0-9]/', '', $_GET['lp'] ?? '')] ?? null;
$cname = fn($cid) => $cls[$cid]['name'] ?? 'عميل محذوف';
$ctrLabel = fn($c) => ($c['no'] !== '' ? $c['no'] : mb_substr($c['eq'], 0, 40));
$byName = $cls; uasort($byName, fn($a, $b) => strcmp($a['name'], $b['name']));
$S = lg_sum($D, $fc);
$ctrs = array_filter($D['ctr'], fn($c) => $fc === '' || $c['cid'] === $fc); uasort($ctrs, fn($a, $b) => strcmp($b['date'] ?: $b['from'], $a['date'] ?: $a['from']));
$pays = array_filter($D['pay'], fn($p) => $fc === '' || $p['cid'] === $fc); uasort($pays, fn($a, $b) => strcmp($b['date'], $a['date']));
$q = $fc !== '' ? '&c=' . $fc : '';
$cform = function ($c) use ($hid, $byName, $fc, $q) { $isNew = !$c; $c = $c ?: ['cid' => $fc, 'no' => '', 'date' => '', 'from' => '', 'to' => '', 'eq' => '', 'site' => '', 'total' => '', 'note' => ''];
  ob_start(); ?>
<form method="post" enctype="multipart/form-data"><?= $hid('lg_ctr_save') ?><?php if (!$isNew) echo '<input type="hidden" name="id" value="' . e($c['id']) . '">'; ?>
<div class="form w4">
 <label class="w2">العميل<select name="cid"><option value="">— عميل جديد (اكتب اسمه تحت) —</option><?php foreach ($byName as $x) echo '<option value="' . e($x['id']) . '"' . ($c['cid'] === $x['id'] ? ' selected' : '') . '>' . e($x['name']) . '</option>'; ?></select></label>
 <?php if ($isNew): ?><label>اسم عميل جديد<input name="nname" maxlength="120" placeholder="فقط إذا لم يكن في القائمة"></label>
 <label>جواله<input name="nphone" dir="ltr" inputmode="tel" placeholder="05XXXXXXXX"></label>
 <label>الرقم الموحد (إن وجد)<input name="nunified" dir="ltr" inputmode="numeric" maxlength="10" placeholder="7XXXXXXXXX"></label><?php endif; ?>
 <label>رقم العقد كما هو مكتوب<input name="no" maxlength="40" value="<?= e($c['no']) ?>"></label>
 <label>تاريخ العقد<input type="date" name="date" value="<?= e($c['date']) ?>"></label>
 <label>من<input type="date" name="from" value="<?= e($c['from']) ?>"></label>
 <label>إلى<input type="date" name="to" value="<?= e($c['to']) ?>"></label>
 <label class="w2">المعدات<input name="eq" maxlength="300" value="<?= e($c['eq']) ?>" placeholder="مثال: جريدر SG27-C5 مع مشغّل"></label>
 <label>الموقع<input name="site" maxlength="160" value="<?= e($c['site']) ?>"></label>
 <label>قيمة العقد (ريال)<input name="total" required inputmode="decimal" dir="ltr" value="<?= e($c['total']) ?>"></label>
 <label class="w2">ملاحظة<input name="note" maxlength="400" value="<?= e($c['note']) ?>"></label>
 <label class="w2">صورة العقد (اختياري)<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx"><?= !$isNew && !empty($c['file']) ? '<small class="mu">مرفوع: ' . e($c['file']['o']) . '. ملف جديد يستبدله.</small>' : '' ?></label>
</div><p class="acts" style="margin:12px 0 0"><button><?= $isNew ? 'إضافة العقد' : 'حفظ' ?></button><?php if (!$isNew) echo ' <a class="btn gh" href="?p=lg' . $q . '">إلغاء</a>'; ?></p></form>
<?php return ob_get_clean(); };
$pform = function ($p) use ($hid, $byName, $D, $fc, $q, $cname, $ctrLabel) { $isNew = !$p; $p = $p ?: ['lc' => '', 'cid' => $fc, 'date' => date('Y-m-d'), 'amount' => '', 'method' => 'bank', 'ref' => '', 'note' => ''];
  $cs = $D['ctr']; uasort($cs, fn($a, $b) => strcmp($cname($a['cid']) . $a['no'], $cname($b['cid']) . $b['no']));
  ob_start(); ?>
<form method="post" enctype="multipart/form-data"><?= $hid('lg_pay_save') ?><?php if (!$isNew) echo '<input type="hidden" name="id" value="' . e($p['id']) . '">'; ?>
<div class="form w4">
 <label class="w2">العقد القديم<select name="lc"><option value="">— بدون عقد محدد —</option><?php foreach ($cs as $c) if ($fc === '' || $c['cid'] === $fc) { $left = $c['total'] - lg_paid($D, $c['id']); echo '<option value="' . e($c['id']) . '"' . ($p['lc'] === $c['id'] ? ' selected' : '') . '>' . e($cname($c['cid']) . ' · ' . $ctrLabel($c) . ' · المتبقي ' . number_format($left, 2)) . '</option>'; } ?></select></label>
 <label class="w2">أو العميل (إذا كانت بدون عقد)<select name="cid"><option value="">—</option><?php foreach ($byName as $x) echo '<option value="' . e($x['id']) . '"' . ($p['cid'] === $x['id'] && $p['lc'] === '' ? ' selected' : '') . '>' . e($x['name']) . '</option>'; ?></select></label>
 <label>التاريخ<input type="date" name="date" required value="<?= e($p['date']) ?>"></label>
 <label>المبلغ (ريال)<input name="amount" required inputmode="decimal" dir="ltr" value="<?= e($p['amount']) ?>"></label>
 <label>الطريقة<select name="method"><?php foreach (LG_METHODS as $k => $l) echo '<option value="' . $k . '"' . ($p['method'] === $k ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
 <label>رقم الحوالة أو الإيصال<input name="ref" maxlength="80" dir="auto" value="<?= e($p['ref']) ?>"></label>
 <label class="w2">ملاحظة<input name="note" maxlength="300" value="<?= e($p['note']) ?>"></label>
 <label class="w2">صورة الإيصال (اختياري)<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp"><?= !$isNew && !empty($p['file']) ? '<small class="mu">مرفوع: ' . e($p['file']['o']) . '. ملف جديد يستبدله.</small>' : '' ?></label>
</div><p class="acts" style="margin:12px 0 0"><button><?= $isNew ? 'إضافة الدفعة' : 'حفظ' ?></button><?php if (!$isNew) echo ' <a class="btn gh" href="?p=lg' . $q . '">إلغاء</a>'; ?></p></form>
<?php return ob_get_clean(); };
$del = fn($a, $id) => '<details style="display:inline-block"><summary class="btn gh sm dg">حذف</summary><form method="post" class="bar" style="margin-top:6px">' . $hid($a) . '<input type="hidden" name="id" value="' . e($id) . '"><input name="reason" required minlength="3" placeholder="سبب الحذف"><button class="btn sm dg">تأكيد</button></form></details>';
?>
<header class="top"><div class="tt"><h1>الشغل القديم</h1><p>عقود وتحصيلات ما قبل النظام الجديد، تُسجَّل كما هي بدون عروض أسعار أو موافقات. للأدمن فقط، ولا يراها العملاء ولا تدخل في الفواتير الشهرية.</p></div><?php if (!$ro): ?><a class="btn" href="#addc">+ عقد قديم</a><?php endif; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . ($okm($msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<section class="card"><form method="get" class="bar" style="margin:0"><input type="hidden" name="p" value="lg"><label>العميل <select name="c" onchange="this.form.submit()"><option value="">كل العملاء</option><?php foreach ($byName as $x) echo '<option value="' . e($x['id']) . '"' . ($fc === $x['id'] ? ' selected' : '') . '>' . e($x['name']) . '</option>'; ?></select></label><noscript><button class="sm">عرض</button></noscript><?php if ($fc) echo ' <a class="btn gh sm" href="?p=cl&c=' . e($fc) . '">صفحة العميل</a>'; ?></form>
<dl class="facts" id="lgsum" style="margin:14px 0 0">
 <div><dt>العقود القديمة</dt><dd class="num"><?= $S['n'] ?></dd></div>
 <div><dt>قيمة العقود</dt><dd><?= money($S['total']) ?> <small>ريال</small></dd></div>
 <div><dt>المحصّل</dt><dd><?= money($S['paid']) ?> <small><?= $S['np'] ?> دفعة</small></dd></div>
 <div><dt>المتبقي على العقود</dt><dd><?= money($S['rem']) ?> <small>ريال</small></dd></div>
</dl></section>
<?php if ($ro) echo '<p class="note">أنت في وضع المعاينة، والإضافة متوقفة فيه.</p>'; ?>
<?php if ($eC && !$ro): ?><section class="card" id="edc"><h2>تعديل عقد قديم</h2><?= $cform($eC) ?></section><?php endif; ?>
<?php if ($eP && !$ro): ?><section class="card" id="edp"><h2>تعديل دفعة قديمة</h2><?= $pform($eP) ?></section><?php endif; ?>
<section class="card" id="lgc"><h2>العقود القديمة <span class="mu"><?= count($ctrs) ?></span></h2><?php if (!$ctrs) echo '<p class="empty">لا توجد عقود قديمة مسجلة' . ($fc ? ' لهذا العميل' : '') . ' بعد.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>العقد</th><th>العميل</th><th>المدة</th><th>المعدات</th><th>القيمة</th><th>المحصّل</th><th>المتبقي</th><th></th></tr></thead><tbody>
<?php foreach ($ctrs as $c): $pd = lg_paid($D, $c['id']); $left = $c['total'] - $pd; ?>
<tr><td><b><?= e($c['no'] ?: '—') ?></b><?= $c['date'] ? '<small class="mu"> ' . ard($c['date']) . '</small>' : '' ?><?= !empty($c['file']) ? ' <a class="sm" target="_blank" rel="noopener" href="?file=lg&k=ctr&id=' . e($c['id']) . '">الملف</a>' : '' ?></td>
<td><a href="?p=lg&c=<?= e($c['cid']) ?>"><?= e($cname($c['cid'])) ?></a></td><td><?= $c['from'] || $c['to'] ? ard($c['from']) . ' ← ' . ard($c['to']) : '—' ?></td><td><?= e($c['eq'] ?: '—') ?><?= $c['site'] ? '<small class="mu"> · ' . e($c['site']) . '</small>' : '' ?></td>
<td><?= money($c['total']) ?></td><td><?= money($pd) ?></td><td><?= $left > 0.009 ? '<span class="pill wr">' . money($left) . '</span>' : '<span class="pill ok">مسدد</span>' ?></td>
<td class="acts"><?php if (!$ro) echo '<a class="btn gh sm" href="?p=lg' . $q . '&lc=' . e($c['id']) . '#edc">تعديل</a> ' . $del('lg_ctr_del', $c['id']); ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?></section>
<section class="card" id="lgp"><h2>التحصيل القديم <span class="mu"><?= count($pays) ?></span></h2><?php if (!$pays) echo '<p class="empty">لا توجد دفعات قديمة مسجلة' . ($fc ? ' لهذا العميل' : '') . ' بعد.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>التاريخ</th><th>العميل</th><th>العقد</th><th>المبلغ</th><th>الطريقة</th><th>ملاحظة</th><th></th></tr></thead><tbody>
<?php foreach ($pays as $p): $c = $D['ctr'][$p['lc']] ?? null; ?>
<tr><td><?= ard($p['date']) ?></td><td><a href="?p=lg&c=<?= e($p['cid']) ?>"><?= e($cname($p['cid'])) ?></a></td><td><?= $c ? e($ctrLabel($c)) : '<span class="mu">بدون عقد</span>' ?></td><td><?= money($p['amount']) ?></td>
<td><?= LG_METHODS[$p['method']] ?? '' ?><?= $p['ref'] !== '' ? '<small class="mu en"> ' . e($p['ref']) . '</small>' : '' ?></td><td><?= e($p['note']) ?><?= !empty($p['file']) ? ' <a class="sm" target="_blank" rel="noopener" href="?file=lg&k=pay&id=' . e($p['id']) . '">الإيصال</a>' : '' ?></td>
<td class="acts"><?php if (!$ro) echo '<a class="btn gh sm" href="?p=lg' . $q . '&lp=' . e($p['id']) . '#edp">تعديل</a> ' . $del('lg_pay_del', $p['id']); ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?></section>
<?php require_once __DIR__ . '/../../api/qy-lib.php'; $QY = qy_all(); $QS = qy_sum($QY, $fc);
$qinv = array_filter($QY['inv'], fn($i) => $fc === '' || qy_cid($QY, $i['code']) === $fc); uasort($qinv, fn($a, $b) => strcmp($b['date'], $a['date']) ?: strnatcmp($b['ref'], $a['ref']));
$qcn = fn($code) => $cls[qy_cid($QY, $code)]['name'] ?? ($QY['cus'][$code]['name'] ?? $code);
$qlast = end($QY['imports']) ?: null; ?>
<section class="card" id="qy"><h2>فواتير قيود <span class="mu"><?= count($qinv) ?> فاتورة</span></h2>
<p class="mu" style="margin-top:0">الفاتورة بتستحق بعد شهر من تاريخها، وحجز جودة الأعمال بعد سنة من تاريخ الفاتورة. المسودات ما بتتحسبش.<?= $qlast ? ' آخر ملف: ' . e($qlast['file']) . ' · ' . strip_tags(ard(substr($qlast['at'], 0, 10))) . ' · ' . e($qlast['by']) : '' ?></p>
<?php if ($QS['n']): ?><dl class="facts" style="margin:0 0 14px"><div><dt>إجمالي الفواتير</dt><dd><?= money($QS['total']) ?> <small>ريال · منها ضريبة <?= money($QS['vat']) ?></small></dd></div><div><dt>المدفوع</dt><dd><?= money($QS['paid']) ?> <small>ريال</small></dd></div><div><dt>المستحق</dt><dd><?= money($QS['due']) ?> <small>ريال</small></dd></div><div><dt>حجز جودة الأعمال</dt><dd><?= money($QS['ret']) ?> <small>ريال</small></dd></div></dl><?php endif; ?>
<?php if (!$qinv) echo '<p class="empty">لا توجد فواتير من قيود' . ($fc ? ' لهذا العميل' : '') . ' بعد.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>الفاتورة</th><th>العميل</th><th>الوصف</th><th>قبل الضريبة</th><th>الضريبة</th><th>الإجمالي</th><th>المدفوع</th><th>المستحق</th><th>حجز الجودة</th></tr></thead><tbody>
<?php foreach ($qinv as $i): $lateD = !$i['draft'] && $i['due'] > 0.009 && $i['due_on'] < $today; $lateR = !$i['draft'] && $i['ret'] > 0.009 && $i['ret_on'] < $today; ?>
<tr><td><b class="en"><?= e($i['ref']) ?></b><small class="mu"> <?= ard($i['date']) ?></small><?= $i['draft'] ? ' <span class="pill plain">مسودة</span>' : '' ?></td><td><a href="?p=lg&c=<?= e(qy_cid($QY, $i['code'])) ?>#qy"><?= e($qcn($i['code'])) ?></a></td><td><?= e($i['desc'] ?: '—') ?></td>
<td><?= money($i['net']) ?></td><td><?= money($i['vat']) ?></td><td><b><?= money($i['total']) ?></b></td><td><?= money($i['paid']) ?></td>
<td><?= $i['due'] > 0.009 ? '<span class="pill ' . ($lateD ? 'dg' : 'wr') . '">' . money($i['due']) . '</span><small class="mu"> ' . ($lateD ? 'متأخر من ' : 'يستحق ') . ard($i['due_on']) . '</small>' : '<span class="pill ok">مسدد</span>' ?></td>
<td><?= $i['ret'] > 0.009 ? '<span class="pill ' . ($lateR ? 'dg' : 'plain') . '">' . money($i['ret']) . '</span><small class="mu"> ' . ($lateR ? 'متأخر من ' : 'يستحق ') . ard($i['ret_on']) . '</small>' : '<span class="mu">—</span>' ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?>
<p class="mu" style="font-size:13px;margin:10px 0 0"><?= count($QY['rcpt']) ?> سند قبض و<?= count($QY['crn']) ?> إشعار دائن محفوظين كسجل، والمدفوع على كل فاتورة محسوب فيه. سندات الصرف للموردين مش داخلة.</p>
<?php if (!$ro): ?><form method="post" enctype="multipart/form-data" class="bar" style="margin-top:14px"><?= $hid('qy_import') ?><label>ملف قيود (.md بنفس شكل الملف الأول)<input type="file" name="file" required accept=".md,.txt"></label><button class="s">رفع وإدخال</button></form>
<p class="mu" style="font-size:13px;margin:6px 0 0">الرفع بيضيف الفواتير الجديدة ويحدّث المدفوع والمستحق للفواتير اللي دخلت قبل كده، والعميل اللي مش موجود بيتضاف. مفيش حاجة تانية بتتمسح أو تتغير.</p><?php endif; ?></section>
<?php if (!$ro): ?>
<section class="card" id="addc"><h2>إضافة عقد قديم</h2><p class="mu" style="margin-top:0">اختر العميل، أو اكتب اسم عميل جديد فيُضاف لقائمة العملاء. لا يحتاج عرض سعر ولا موافقة.</p><?= $cform(null) ?></section>
<section class="card" id="addp"><h2>إضافة دفعة قديمة</h2><p class="mu" style="margin-top:0">اربط الدفعة بعقدها حتى يُحسب المتبقي، أو اختر العميل فقط إذا لم يكن لها عقد.</p><?= $pform(null) ?></section>
<?php endif; ?>
</main>
