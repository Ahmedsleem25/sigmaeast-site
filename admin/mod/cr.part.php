<?php
// On the request page: the client's commercial register, read in the browser (cr.js) into the fields below for review, then approved into the client record.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/cr-lib.php';
$crD = cr_get($R['id']); $crSt = $crD['state'] ?? ''; $crMine = (sg_me()['role'] ?? '') !== 'employee' || ($R['owner'] ?? '') === (sg_me()['id'] ?? '');
$crCanUp = can('req', 'add') && $crMine; $crCanRev = can('co', 'edit') && $crMine;
?>
<section class="card" id="cr"><h2>السجل التجاري <?= $crD ? '<span class="pill ' . CR_STATE_C[$crSt] . '">' . CR_STATES[$crSt] . '</span>' : '<span class="pill plain">لم يُرفع</span>' ?></h2>
<?php if (!$crD): ?><p class="mu" style="margin:0">يرفعه العميل من رابط عرض السعر، أو ارفعه أنت إن وصلك على واتساب. بعد الرفع يقرأ النظام الاسم والرقم الموحد والنشاط والعنوان والمديرين ورمز QR، وتراجعها هنا قبل الحفظ.</p>
<?php else: $crF = $crD['file']; ?>
<p class="mu" style="margin:0 0 12px">رفعه <?= $crD['by'] === 'client' ? 'العميل' : e($crD['by']) ?> · <?= ard(substr($crD['at'], 0, 10)) ?> · <a href="?file=cr&amp;q=<?= e($R['id']) ?>" target="_blank" rel="noopener"><?= e($crF['o']) ?></a> <span class="num"><?= files_size($crF['size']) ?></span></p>
<?php if ($crSt === 'approved'): $rv = $crD['review']; ?>
<p class="note">اعتمده <?= e($rv['by']) ?> <?= ard(substr($rv['at'], 0, 10)) ?>: <b><?= e($rv['fields']['name']) ?></b> · الموحد <span class="num"><?= e($rv['fields']['unified'] ?: '—') ?></span><?= $rv['qr_host'] ? ' · QR من <span class="en">' . e($rv['qr_host']) . '</span>' : ' · بدون QR حكومي: ' . e($rv['why']) ?><?php if (!empty($rv['client'])) echo ' · <a href="?p=cl&amp;c=' . e($rv['client']) . '">ملف العميل</a>'; ?></p>
<?php elseif ($crSt === 'rejected'): ?><p class="msg e">رفضه <?= e($crD['review']['by']) ?><?= ($crD['review']['why'] ?? '') !== '' ? ': ' . e($crD['review']['why']) : '' ?>. ينتظر نسخة جديدة من العميل.</p>
<?php elseif ($crCanRev): $kind = cr_kind($crF['n']); ?>
<form method="post" class="form crx"><?= $hid('cr_approve') ?><input type="hidden" name="id" value="<?= e($R['id']) ?>"><input type="hidden" name="sha" value="<?= e($crF['sha']) ?>"><input type="hidden" name="qr">
 <div class="w3" data-cr-src="?file=cr&amp;q=<?= e($R['id']) ?>&amp;bg=1" data-cr-kind="<?= $kind ?>" style="grid-column:1/-1;display:grid;gap:8px"><p data-cr-st class="note" role="status">تُقرأ الوثيقة في متصفحك عند فتح الصفحة.</p><p data-cr-qr class="note" role="status" hidden></p></div>
 <label class="w2">اسم الشركة كما في السجل<input name="name" maxlength="160" placeholder="<?= e($R['name'] ?? '') ?>" required></label>
 <label>الرقم الموحد (يبدأ بـ 7)<input name="unified" inputmode="numeric" dir="ltr" maxlength="10"></label>
 <label>رقم السجل<input name="cr" inputmode="numeric" dir="ltr" maxlength="10"></label>
 <label class="w2">النشاط<input name="activity" maxlength="300"></label>
 <label class="w2">العنوان<input name="address" maxlength="300"></label>
 <label>المدينة<input name="city" maxlength="80"></label>
 <label class="w2">المديرون الظاهرون في السجل<input name="managers" maxlength="300"></label>
 <label class="w2">إن لم يُقرأ رمز QR حكومي: كيف تحققت من السجل؟<input name="why" maxlength="300" placeholder="مثال: طابقته في موقع وزارة التجارة"></label>
 <div class="acts" style="grid-column:1/-1"><button>اعتماد وحفظ في ملف العميل</button><small class="mu">الحقول المظللة استخرجها النظام من الوثيقة. لا يُحفظ شيء قبل الضغط على الاعتماد.</small></div></form>
<form method="post" class="form" style="margin-top:10px"><?= $hid('cr_reject') ?><input type="hidden" name="id" value="<?= e($R['id']) ?>"><input type="hidden" name="sha" value="<?= e($crF['sha']) ?>">
 <label class="w2">سبب الرفض (اختياري، يظهر للعميل)<input name="why" maxlength="300" placeholder="مثال: السجل منتهي، أرسل نسخة محدثة"></label><div class="acts" style="align-self:end"><button class="gh sm">رفض الوثيقة</button></div></form>
<script src="cr.js?v=1" defer></script>
<?php else: ?><p class="note">بانتظار مراجعة من لديه صلاحية تعديل العملاء.</p><?php endif; ?>
<?php if (!empty($crD['hist'])): ?><details style="margin-top:10px"><summary class="mu">نسخ سابقة (<?= count($crD['hist']) ?>)</summary><ul class="mu" style="font-size:13px"><?php foreach ($crD['hist'] as $hi => $h) echo '<li><a href="?file=cr&amp;q=' . e($R['id']) . '&amp;h=' . $hi . '" target="_blank" rel="noopener">' . e($h['file']['o']) . '</a> · ' . ard(substr($h['at'], 0, 10)) . ' · ' . (CR_STATES[$h['state']] ?? '') . '</li>'; ?></ul></details><?php endif; ?>
<?php endif; ?>
<?php if ($crCanUp && $crSt !== 'approved' || ($crCanRev && $crSt === 'approved')): ?>
<form method="post" class="form" enctype="multipart/form-data" style="margin-top:12px"><?= $hid('cr_upload') ?><input type="hidden" name="id" value="<?= e($R['id']) ?>">
 <label class="w2"><?= $crD ? 'رفع نسخة أحدث' : 'رفع السجل التجاري' ?><input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.webp"></label><div class="acts" style="align-self:end"><button class="s">رفع</button><small class="mu">PDF من وزارة التجارة أفضل، حتى 8 ميجابايت</small></div></form>
<?php endif; ?>
</section>
