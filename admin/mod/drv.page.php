<?php
if (!defined('SIGMA_DATA')) exit;
$dr = fl_drivers(); $docs = fl_docs(); $ro = sg_previewing(); $cAdd = can('eq', 'add') && !$ro; $cEd = can('eq', 'edit') && !$ro; $cDel = can('eq', 'delete') && !$ro;
$editD = $dr[preg_replace('/[^a-f0-9]/', '', $_GET['d'] ?? '')] ?? null;
uasort($dr, fn($a, $b) => strcmp($a['code'], $b['code']));
$dform = function ($d) use ($hid, $dr) { $isNew = !$d; $d = $d ?: ['name' => '', 'phone' => '', 'role' => 'driver', 'status' => 'active', 'note' => ''];
  ob_start(); ?>
<form method="post" id="add"><?= $hid($isNew ? 'drv_save' : 'drv_edit') ?><?php if (!$isNew) echo '<input type="hidden" name="id" value="' . e($d['id']) . '">'; ?>
<div class="form w4"><label>الكود<input readonly dir="ltr" value="<?= e($isNew ? fl_next_code($dr, 'SG-DR-') : $d['code']) ?>"></label>
<label>الاسم<input name="name" required maxlength="80" value="<?= e($d['name']) ?>"></label>
<label>الجوال<input name="phone" dir="ltr" inputmode="tel" placeholder="05XXXXXXXX" value="<?= e($d['phone'] ? '0' . substr($d['phone'], 3) : '') ?>"></label>
<label>الصفة<select name="role"><option value="driver">سائق</option><option value="operator"<?= $d['role'] === 'operator' ? ' selected' : '' ?>>مشغّل معدة</option></select></label>
<label>الحالة<select name="status"><option value="active">على رأس العمل</option><option value="off"<?= $d['status'] === 'off' ? ' selected' : '' ?>>متوقف</option></select></label>
<label class="w2">ملاحظة<input name="note" maxlength="200" value="<?= e($d['note']) ?>"></label></div>
<p class="acts" style="margin:12px 0 0"><button><?= $isNew ? 'إضافة' : 'حفظ' ?></button><?php if (!$isNew) echo ' <a class="btn gh" href="?p=drv">إلغاء</a>'; ?></p></form>
<?php return ob_get_clean(); };
?>
<header class="top"><div class="tt"><h1>السائقون والمشغّلون</h1><p>كل سائق بكود ثابت. أوراقه الرسمية في صفحة الوثائق، وربطه بالمعدات في جدول الساعات.</p></div><?php if ($cAdd && !$editD): ?><a class="btn" href="#add">+ إضافة سائق</a><?php endif; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php if ($editD && $cEd): ?><section class="card"><h2>تعديل <?= e($editD['code']) ?></h2><?= $dform($editD) ?></section><?php endif; ?>
<section class="card"><h2>القائمة</h2><?php if (!$dr) echo '<p class="empty">لا يوجد سائقون بعد.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>الكود</th><th>الاسم</th><th>الجوال</th><th>الصفة</th><th>الوثائق</th><th></th></tr></thead><tbody>
<?php foreach ($dr as $d): $bad = 0; foreach (FL_DOCS_DRV as $k => $l) if (fl_doc_state(fl_doc_of($docs, 'drv', $d['id'], $k)) !== 'valid') $bad++; ?>
<tr><td class="en"><?= e($d['code']) ?></td><td><b><?= e($d['name']) ?></b><?= $d['status'] === 'off' ? ' <span class="pill plain">متوقف</span>' : '' ?></td><td class="en"><?= e(sg_mask($d['phone'])) ?></td><td><?= $d['role'] === 'operator' ? 'مشغّل' : 'سائق' ?></td>
<td><a href="?p=docs&o=drv:<?= e($d['id']) ?>"><span class="pill <?= $bad ? 'wr' : 'ok' ?>"><?= $bad ? $bad . ' تحتاج متابعة' : 'مكتملة' ?></span></a></td>
<td class="acts"><?php if ($cEd) echo '<a class="btn gh sm" href="?p=drv&d=' . e($d['id']) . '">تعديل</a> '; if ($cDel) echo '<details style="display:inline-block"><summary class="btn gh sm dg">حذف</summary><form method="post" class="bar" style="margin-top:6px">' . $hid('drv_del') . '<input type="hidden" name="id" value="' . e($d['id']) . '"><input name="reason" required placeholder="سبب الحذف"><button class="btn sm dg">تأكيد</button></form></details>'; ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?></section>
<?php if ($cAdd && !$editD): ?><section class="card"><h2>إضافة سائق أو مشغّل</h2><?= $dform(null) ?></section><?php endif; ?>
</main>
