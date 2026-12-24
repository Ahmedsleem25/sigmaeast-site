<?php
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/banks-lib.php';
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
<header class="top"><div class="tt"><h1>بيانات الشركة والختم والتوقيع</h1><p>تُدخل مرة واحدة وتظهر في كل عرض وعقد ومحضر جديد. النسخ الصادرة سابقاً تبقى ببياناتها.</p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php if ($pm = sd_pay_missing()) echo '<p class="msg e">ناقص في بيانات الحساب البنكي: ' . e(implode('، ', $pm)) . '. العروض والعقود لا تصدر قبل إكمالها، والتحويل لحساب باسم الشركة فقط.</p>'; ?>
<form method="post" enctype="multipart/form-data"><?= $hid('st_save') ?>
<section class="card"><h2>بيانات الشركة <span class="mu">تظهر في ترويسة كل الأوراق وتذييلها</span></h2><div class="form w4">
<?php $co = sd_co_all(); foreach (SD_CO_KEYS as $k => [$lb, $def]) echo '<label>' . e($lb) . '<input name="co[' . $k . ']" maxlength="160"' . (in_array($k, ['co_ar', 'addr_ar'], true) ? '' : ' dir="ltr"') . (in_array($k, ['cr', 'tax'], true) ? ' inputmode="numeric"' : '') . ' value="' . e($s['co'][$k] ?? '') . '" placeholder="' . e($def) . '"></label>'; ?>
<label>الرقم الموحد للمنشأة <span class="mu">كما في صورة السجل التجاري</span><input name="unified" dir="ltr" inputmode="numeric" maxlength="10" placeholder="7XXXXXXXXX" value="<?= e($s['unified']) ?>"></label>
</div><p class="mu" style="font-size:13px">الحقل الفارغ يأخذ البيان المكتوب فيه بالرمادي، وهو المستخدم في الأوراق الآن.</p></section>
<section class="card"><h2>الحساب البنكي باسم الشركة <span class="mu">مطلوب قبل إصدار أي عرض أو عقد</span></h2><div class="form w4">
<label>اسم الحساب<input name="acct" maxlength="120" value="<?= e($s['acct']) ?>"></label>
<label>البنك<?= bank_select('bank', $s['bank']) ?><?php if ($s['bank'] !== '') echo '<span class="mu" style="font-size:12px"><input type="checkbox" name="clr[bank]" value="1" style="width:auto"> مسح البنك</span>'; ?></label>
<label>رقم الآيبان<input name="iban" dir="ltr" maxlength="40" placeholder="SA0000000000000000000000" value="<?= e($s['iban']) ?>"><?php if ($s['iban'] !== '') echo '<span class="mu" style="font-size:12px"><input type="checkbox" name="clr[iban]" value="1" style="width:auto"> مسح الآيبان</span>'; ?></label>
<label>رقم الحساب<input name="acct_no" dir="ltr" inputmode="numeric" maxlength="30" value="<?= e($s['acct_no'] ?? '') ?>"><?php if (($s['acct_no'] ?? '') !== '') echo '<span class="mu" style="font-size:12px"><input type="checkbox" name="clr[acct_no]" value="1" style="width:auto"> مسح رقم الحساب</span>'; ?></label>
<label>ملف الحساب <span class="mu">شهادة الآيبان أو خطاب البنك</span><input type="file" name="bank_file" accept=".pdf,.jpg,.jpeg,.png"><?php if (!empty($s['bank_file']['n'])) echo '<span class="mu" style="font-size:12px"><a href="?file=cobank">' . e($s['bank_file']['o']) . '</a> · رُفع ' . ard(substr($s['bank_file']['at'], 0, 10)) . '</span>'; ?></label>
</div><p class="mu" style="font-size:13px">يمكن كتابة الآيبان بالأرقام العربية أو الإنجليزية وبمسافات. ترك الخانة فارغة لا يمسح المحفوظ، والمسح بعلامة «مسح» فقط.</p></section>
<section class="card"><h2>شروط إضافية</h2><label>تظهر في كل عرض وعقد جديد<textarea name="extra_terms" rows="4"><?= e($s['extra_terms']) ?></textarea></label></section>
<section class="card" id="endc"><h2>بند إنهاء العقد عند الإخلال <span class="mu">صيغة مقترحة لمراجعتك</span></h2>
<p style="margin:0 0 10px;line-height:1.9"><?= e(str_replace('%d', $s['end_notice'] !== '' ? $s['end_notice'] : '___', SD_END_AR)) ?></p>
<div class="form w4"><label>مدة الإنذار قبل الإنهاء (يوم)<input name="end_notice" type="number" min="1" max="90" inputmode="numeric" value="<?= e($s['end_notice']) ?>" placeholder="متاحة = البند لا يظهر"></label></div>
<p class="mu" style="font-size:13px">يظهر البند في العقود الجديدة فقط بعد كتابة المدة، والعقود التي صدرت قبل ذلك تبقى كما هي. لتغيير الصيغة نفسها تواصل معنا.</p></section>
<?php if (!$ro): ?><div class="acts" style="margin-bottom:18px"><button>حفظ بيانات الشركة</button></div><?php endif; ?></form>
<?php require_once __DIR__ . '/../../api/smtp-lib.php'; $smc = smtp_cfg(); $smOn = smtp_on(); ?>
<section class="card" id="smtp"><h2>إرسال الإيميلات للعملاء <span class="mu"><?= $smOn ? 'من صندوق البريد <span class="en">' . e($smc['user']) . '</span>' : 'من خادم الموقع (قد يصل إلى الرسائل غير المرغوب فيها)' ?></span></h2>
<p class="mu" style="margin:0 0 10px;font-size:13.5px">العروض والعقود ورموز الدخول والتايم شيت تُرسل من صندوق بريد الشركة نفسه بعد كتابة كلمة مروره هنا، فتصل كرسالة موقعة من نطاق sigmaeast.com. كلمة المرور تُحفظ في ملف خاص على الخادم ولا تظهر مرة أخرى.</p>
<?php if ($smc['last']): ?><p style="margin:0 0 10px;font-size:13.5px">آخر محاولة: <?= ard(substr($smc['last']['at'], 0, 10)) ?> <span class="en"><?= e(substr($smc['last']['at'], 11, 5)) ?></span> · <?= $smc['last']['ok'] ? 'أُرسلت' : '<b style="color:#b42318">لم تُرسل: ' . e($smc['last']['err']) . '</b>' ?></p><?php endif; ?>
<?php if (!$ro): ?><form method="post" class="form w4" style="align-items:end"><?= $hid('st_smtp') ?><label>صندوق البريد<input name="user" type="email" dir="ltr" maxlength="120" value="<?= e($smc['user'] ?: (sd_co('mail') ?: SD_MAIL)) ?>" required></label>
<label>كلمة مرور صندوق البريد<input name="pass" type="password" autocomplete="new-password" placeholder="<?= $smOn ? 'محفوظة، اتركها فارغة للإبقاء عليها' : 'كلمة مرور البريد من Hostinger' ?>"<?= $smOn ? '' : ' required' ?>></label>
<div class="acts"><button class="sm">حفظ</button><?php if ($smOn): ?> <button class="s sm dg" name="off" value="1" formnovalidate>إيقاف والإرسال من خادم الموقع</button><?php endif; ?></div></form>
<form method="post" class="form w4" style="align-items:end;margin-top:12px"><?= $hid('st_mailtest') ?><label class="w2">إرسال إيميل تجريبي إلى (بريدك أنت)<input name="to" type="email" dir="ltr" maxlength="120" required placeholder="name@example.com"></label><div class="acts"><button class="s sm">إرسال إيميل تجريبي</button></div></form><?php endif; ?></section>
<section class="card"><h2>الختم والتوقيع <span class="mu">ملفات خاصة على الخادم، لا رابط عام لها، وتظهر أسفل الأوراق فقط</span></h2>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px"><?= $img('seal', 'ختم الشركة') . $img('sig', 'التوقيع المعتمد') ?></div></section>
</main>
