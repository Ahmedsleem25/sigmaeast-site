<?php
if (!defined('SIGMA_DATA')) exit;
$s = sd_settings(); $ro = sg_previewing();
$img = function ($k, $kl) use ($s, $hid, $ro) { $x = $s[$k]; ob_start(); ?>
<div class="card" style="margin:0"><h3 style="margin-top:0"><?= $kl ?></h3>
<?php if ($x && ($u = sd_img_inline($x))): ?><div style="background:repeating-conic-gradient(#eee 0 25%,#fff 0 50%) 0 0/16px 16px;padding:12px;border-radius:8px;text-align:center"><img src="<?= $u ?>" alt="<?= $kl ?>" style="max-height:120px;max-width:100%"></div>
<p class="mu" style="font-size:13px">رُفع <?= ard(substr($x['at'], 0, 10)) ?> بواسطة <?= e($x['by'] ?? '') ?> · بصمة <span class="en"><?= e(substr($x['sha'], 0, 12)) ?></span></p>
<?php else: ?><p class="mu">لم يُرفع بعد. العروض تصدر بدونه حتى ترفعه.</p><?php endif; ?>
<?php if (!$ro): ?><form method="post" enctype="multipart/form-data"><?= $hid('st_img') ?><input type="hidden" name="k" value="<?= $k ?>"><label><?= $x ? 'استبدال' : 'رفع' ?> الصورة (PNG بخلفية شفافة أفضل، حتى 2 ميجابايت)<input type="file" name="img" accept="image/png,image/jpeg,image/webp" required></label><div class="acts"><button class="s"><?= $x ? 'استبدال' : 'رفع' ?></button></div></form>
<?php if ($x): ?><form method="post" style="margin-top:8px"><?= $hid('st_img_del') ?><input type="hidden" name="k" value="<?= $k ?>"><button class="gh sm">إزالته من النسخ الجديدة</button></form><?php endif; endif; ?>
<?php if ($s[$k . '_hist']) echo '<p class="mu" style="font-size:12.5px;margin-top:8px">نسخ سابقة محفوظة: ' . count($s[$k . '_hist']) . '، وتبقى ظاهرة على العروض والعقود التي صدرت بها.</p>'; ?></div>
<?php return ob_get_clean(); };
?>
<header class="top"><div class="tt"><h1>الختم والتوقيع وبيانات التحقق</h1><p>تظهر على العروض والعقود الجديدة فقط، تحت عند توقيع سجما. النسخ الصادرة سابقاً لا تتغير.</p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<section class="card"><h2>الختم والتوقيع <span class="mu">ملفات خاصة على الخادم، لا رابط عام لها</span></h2>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px"><?= $img('seal', 'ختم الشركة') . $img('sig', 'التوقيع المعتمد') ?></div></section>
<section class="card"><h2>بيانات التحقق والحساب البنكي</h2>
<form method="post"><?= $hid('st_save') ?><div class="form w4">
<label>الرقم الموحد للمنشأة<input name="unified" dir="ltr" inputmode="numeric" maxlength="10" placeholder="7XXXXXXXXX" value="<?= e($s['unified']) ?>"></label>
<label>اسم الحساب<input name="acct" maxlength="120" value="<?= e($s['acct']) ?>"></label>
<label>البنك<input name="bank" maxlength="80" value="<?= e($s['bank']) ?>"></label>
<label>رقم الآيبان<input name="iban" dir="ltr" maxlength="34" placeholder="SA0000000000000000000000" value="<?= e($s['iban']) ?>"></label>
<label class="w2" style="grid-column:1/-1">شروط إضافية تظهر في كل عرض وعقد (اتركها فارغة حتى تعتمد الشروط من القسم 12)<textarea name="extra_terms" rows="4"><?= e($s['extra_terms']) ?></textarea></label></div>
<p class="mu" style="font-size:13px">ثابت في كل مستند: الرقم الضريبي <span class="en"><?= SD_TAX ?></span> · السجل التجاري <span class="en"><?= SD_CR ?></span> · العنوان الوطني <span class="en"><?= SD_NA ?></span>. الحقول الفارغة لا تظهر للعميل.</p>
<?php if (!$ro): ?><div class="acts"><button>حفظ البيانات</button></div><?php endif; ?></form></section>
</main>
