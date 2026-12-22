<?php
// Commercial register on the clients page: upload, read in the browser (cr.js fills the shaded fields and checks the QR), then approve
// into the client record. $crcBox($key, $C) draws the card for client $C (or for a new client's upload when $C is null).
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/cr-lib.php';
$crcMe = sg_me(); $crcEmp = ($crcMe['role'] ?? '') === 'employee'; $crcRo = sg_previewing();
$crcMine = fn($d, $C) => !$crcEmp || ($C ? ($C['owner'] ?? '') : ($d['uid'] ?? '')) === ($crcMe['id'] ?? '');
$crcBox = function ($key, $C) use ($hid, $crcMine, $crcRo) {
  $d = cr_get($key, CR_CL); $st = $d['state'] ?? ''; $mine = $crcMine($d ?? [], $C);
  $canUp = !$crcRo && $mine && ($C ? can('co', 'edit') : can('co', 'add')); $canRev = !$crcRo && $mine && can('co', 'edit');
  $cdoc = $C['cr_doc'] ?? null;
  ob_start(); ?>
<section class="card" id="crc"><h2><?= $C ? 'السجل التجاري' : 'عميل جديد من السجل التجاري' ?> <?= $d ? '<span class="pill ' . CR_STATE_C[$st] . '">' . CR_STATES[$st] . '</span>' : '<span class="pill plain">لم يُرفع</span>' ?></h2>
<?php if (!$d): ?><p class="mu" style="margin:0">ارفع السجل التجاري (يُفضّل PDF من وزارة التجارة) ليقرأ النظام الاسم والرقم الموحد ورقم السجل والنشاط والعنوان والمدينة والمديرين ورمز QR، وتراجعها قبل الحفظ في بيانات العميل.<?php if ($cdoc && !empty($cdoc['req'])) echo ' آخر سجل اعتُمد لهذا العميل جاء من <a href="?q=' . e($cdoc['req']) . '#cr">صفحة الطلب</a> بتاريخ ' . ard(substr($cdoc['at'], 0, 10)) . '.'; ?></p>
<?php else: $F = $d['file']; ?>
<p class="mu" style="margin:0 0 12px">رفعه <?= e($d['by']) ?> · <?= ard(substr($d['at'], 0, 10)) ?> · <a href="?file=crc&amp;d=<?= e($key) ?>" target="_blank" rel="noopener"><?= e($F['o']) ?></a> <span class="num"><?= files_size($F['size']) ?></span></p>
<?php if ($st === 'approved'): $rv = $d['review']; ?>
<p class="note">اعتمده <?= e($rv['by']) ?> <?= ard(substr($rv['at'], 0, 10)) ?>: <b><?= e($rv['fields']['name']) ?></b> · الموحد <span class="num"><?= e($rv['fields']['unified'] ?: '—') ?></span><?= $rv['qr_host'] ? ' · QR من <span class="en">' . e($rv['qr_host']) . '</span>' : ' · بدون QR حكومي: ' . e($rv['why']) ?></p>
<?php if ($C): ?><dl class="facts" style="margin:0"><?php foreach (['activity' => 'النشاط', 'address' => 'العنوان', 'city' => 'المدينة', 'managers' => 'المديرون'] as $k => $l) if (!empty($C[$k])) echo '<div><dt>' . $l . '</dt><dd>' . e($C[$k]) . '</dd></div>'; ?></dl><?php endif; ?>
<?php elseif ($st === 'rejected'): ?><p class="msg e">رفضه <?= e($d['review']['by']) ?><?= ($d['review']['why'] ?? '') !== '' ? ': ' . e($d['review']['why']) : '' ?>.</p>
<?php elseif ($canRev): $ph = fn($k) => e($C[$k] ?? ''); ?>
<form method="post" class="form crx"><?= $hid('crc_approve') ?><input type="hidden" name="d" value="<?= e($key) ?>"><input type="hidden" name="sha" value="<?= e($F['sha']) ?>"><input type="hidden" name="qr">
 <div class="w3" data-cr-src="?file=crc&amp;d=<?= e($key) ?>&amp;bg=1" data-cr-kind="<?= cr_kind($F['n']) ?>" style="grid-column:1/-1;display:grid;gap:8px"><p data-cr-st class="note" role="status">تُقرأ الوثيقة في متصفحك عند فتح الصفحة.</p><p data-cr-qr class="note" role="status" hidden></p></div>
 <label class="w2">اسم الشركة كما في السجل<input name="name" maxlength="160" placeholder="<?= $ph('name') ?>"<?= $C ? '' : ' required' ?>></label>
 <label>الرقم الموحد (يبدأ بـ 7)<input name="unified" inputmode="numeric" dir="ltr" maxlength="10" placeholder="<?= $ph('unified') ?>"></label>
 <label>رقم السجل<input name="cr" inputmode="numeric" dir="ltr" maxlength="10" placeholder="<?= $ph('cr') ?>"></label>
 <label class="w2">النشاط<input name="activity" maxlength="300" placeholder="<?= $ph('activity') ?>"></label>
 <label class="w2">العنوان<input name="address" maxlength="300" placeholder="<?= $ph('address') ?>"></label>
 <label>المدينة<input name="city" maxlength="80" placeholder="<?= $ph('city') ?>"></label>
 <label class="w2">المديرون الظاهرون في السجل<input name="managers" maxlength="300" placeholder="<?= $ph('managers') ?>"></label>
 <label class="w2">إن لم يُقرأ رمز QR حكومي: كيف تحققت من السجل؟<input name="why" maxlength="300" placeholder="مثال: طابقته في موقع وزارة التجارة"></label>
 <div class="acts" style="grid-column:1/-1"><button><?= $C ? 'اعتماد وتحديث بيانات العميل' : 'اعتماد وإضافة العميل' ?></button><small class="mu">الحقول المظللة استخرجها النظام من الوثيقة.<?= $C ? ' الحقل الفارغ يبقى كما هو في بيانات العميل.' : ' إذا كانت الشركة مسجلة من قبل بنفس الرقم، تُحدّث بياناتها بدل إضافة عميل ثانٍ.' ?> لا يُحفظ شيء قبل الضغط على الاعتماد.</small></div></form>
<form method="post" class="form" style="margin-top:10px"><?= $hid('crc_reject') ?><input type="hidden" name="d" value="<?= e($key) ?>"><input type="hidden" name="sha" value="<?= e($F['sha']) ?>">
 <label class="w2">سبب الرفض (اختياري)<input name="why" maxlength="300" placeholder="مثال: السجل منتهي"></label><div class="acts" style="align-self:end"><button class="gh sm">رفض الوثيقة</button></div></form>
<script src="cr.js?v=1" defer></script>
<?php else: ?><p class="note">بانتظار مراجعة من لديه صلاحية تعديل العملاء.</p><?php endif; ?>
<?php if (!empty($d['hist'])): ?><details style="margin-top:10px"><summary class="mu">نسخ سابقة (<?= count($d['hist']) ?>)</summary><ul class="mu" style="font-size:13px"><?php foreach ($d['hist'] as $hi => $h) echo '<li><a href="?file=crc&amp;d=' . e($key) . '&amp;h=' . $hi . '" target="_blank" rel="noopener">' . e($h['file']['o']) . '</a> · ' . ard(substr($h['at'], 0, 10)) . ' · ' . (CR_STATES[$h['state']] ?? '') . '</li>'; ?></ul></details><?php endif; ?>
<?php endif; ?>
<?php if ($C && $canUp && $st !== 'pending'): ?>
<form method="post" class="form" enctype="multipart/form-data" style="margin-top:12px"><?= $hid('crc_upload') ?><input type="hidden" name="cid" value="<?= e($C['id']) ?>">
 <label class="w2"><?= $d ? 'رفع نسخة أحدث' : 'رفع السجل التجاري' ?><input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.webp"></label><div class="acts" style="align-self:end"><button class="s">رفع وقراءة</button><small class="mu">حتى 8 ميجابايت</small></div></form>
<?php elseif ($C && $canUp): ?>
<details style="margin-top:10px"><summary class="mu">الملف غير صحيح؟ ارفع ملفاً آخر بدلاً منه</summary><form method="post" class="form" enctype="multipart/form-data" style="margin-top:8px"><?= $hid('crc_upload') ?><input type="hidden" name="cid" value="<?= e($C['id']) ?>">
 <label class="w2">ملف السجل التجاري<input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.webp"></label><div class="acts" style="align-self:end"><button class="s sm">رفع</button></div></form></details>
<?php endif; ?>
</section>
<?php return ob_get_clean(); };
// the new-client uploads still waiting, for the list page: reviewers see all, an employee sees his own
$crcWaiting = array_filter(cr_all(CR_CL), fn($d) => ($d['cid'] ?? '') === '' && ($d['state'] ?? '') === 'pending' && (can('co', 'edit') || ($d['uid'] ?? '') === ($crcMe['id'] ?? '')) && $crcMine($d, null));
