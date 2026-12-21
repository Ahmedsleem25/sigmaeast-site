<?php
// «شركاء النجاح» box on the client page (main admin only): show this client on the website with a logo, the kind of work and an optional quote
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/partners-lib.php';
$ptBox = function ($C) use ($hid) {
  if (!sg_is_admin()) return '';
  $p = pt_get($C['id'], $C); $ro = sg_previewing(); $cb = 'display:flex;gap:6px;align-items:center;font-weight:400';
  ob_start(); ?>
<section class="card" id="ptcl"><h2>شركاء النجاح في الموقع <span class="pill <?= $p['on'] ? 'ok' : '' ?>"><?= $p['on'] ? 'ظاهر في الموقع' : 'غير ظاهر' ?></span></h2>
<p class="mu" style="margin:0 0 12px">العميل يظهر في شريط «شركاء النجاح» تحت المعدات في الموقع فقط لما تختار «اعرضه في الموقع». خد موافقة الشركة قبل ما تعرض اسمها ولوجوها.</p>
<div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap;margin-bottom:12px">
<?php if (!empty($p['logo']['n']) && pt_logo_path($p['logo']['n'])): ?><img src="?file=ptlogo&amp;c=<?= e($C['id']) ?>&amp;v=<?= e($p['logo']['sha']) ?>" alt="لوجو <?= e($C['name']) ?>" style="max-height:64px;max-width:180px;object-fit:contain;background:#fff;border:1px solid var(--ln,#e2e4e8);border-radius:8px;padding:6px">
<?php if (!$ro): ?><details style="display:inline-block"><summary class="btn gh sm">حذف اللوجو</summary><form method="post" style="margin-top:6px"><?= $hid('pt_logo_del') ?><input type="hidden" name="cid" value="<?= e($C['id']) ?>"><button class="dg sm">تأكيد حذف اللوجو</button></form></details><?php endif; ?>
<?php else: ?><span class="mu">لا يوجد لوجو بعد.</span><?php endif; ?>
<?php if (!$ro): ?><form method="post" enctype="multipart/form-data" class="bar" style="margin:0"><?= $hid('pt_logo') ?><input type="hidden" name="cid" value="<?= e($C['id']) ?>"><input type="file" name="logo" required accept=".png,.jpg,.jpeg,.webp"><button class="s sm"><?= !empty($p['logo']) ? 'تغيير اللوجو' : 'رفع اللوجو' ?></button></form><?php endif; ?>
</div>
<?php if (!$ro): ?><form method="post" class="form"><?= $hid('pt_save') ?><input type="hidden" name="cid" value="<?= e($C['id']) ?>">
 <label>الاسم في الموقع<input name="name" maxlength="80" value="<?= e($p['name'] ?: $C['name']) ?>"></label>
 <label>نوع العمل<input name="work" maxlength="80" value="<?= e($p['work']) ?>" placeholder="طقم أسفلت، الرياض"></label>
 <label class="w2">رأي العميل (اختياري، جملة قصيرة)<input name="quote" maxlength="220" value="<?= e($p['quote']) ?>"></label>
 <label>صاحب الرأي (اختياري)<input name="qby" maxlength="80" value="<?= e($p['qby']) ?>" placeholder="مدير المشروع"></label>
 <label>الترتيب في الشريط<input name="ord" type="number" min="0" max="999" value="<?= (int)$p['ord'] ?>"></label>
 <label style="<?= $cb ?>"><input type="checkbox" name="on" value="1" style="width:auto"<?= $p['on'] ? ' checked' : '' ?>> اعرضه في الموقع</label>
 <?php if (empty($p['ok_by'])): ?><label class="w2" style="<?= $cb ?>"><input type="checkbox" name="agreed" value="1" style="width:auto"> الشركة وافقت على ظهور اسمها ولوجوها في موقع سجما</label>
 <?php else: ?><p class="note w2" style="margin:0">سُجّلت موافقة الشركة بواسطة <?= e($p['ok_by']) ?> · <?= ard(substr($p['ok_at'], 0, 10)) ?></p>
 <?php if (!$p['on']): ?><label class="w2" style="<?= $cb ?>"><input type="checkbox" name="forget_ok" value="1" style="width:auto"> امسح الموافقة المسجلة (الشركة سحبت موافقتها)</label><?php endif; endif; ?>
 <div class="acts"><button class="s">حفظ</button></div>
</form><?php endif; ?>
</section>
<?php return ob_get_clean();
};
