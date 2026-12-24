<?php
// «ربط قيود» (?p=qa): main admin only. Qoyod → accounts page through Qoyod's API, one way, sales only (Ahmed, 20 Dec 2026).
if (!defined('SIGMA_DATA')) exit;
if (!sg_is_admin()) { echo '<main class="body"><p class="msg e">هذه الصفحة للأدمن الرئيسي فقط.</p></main>'; return; }
require_once __DIR__ . '/../../api/qa-lib.php';
if ($act === '') qa_auto_pull();
$ws = qa_state(); $pd = sigma_json(QA_PEND_FILE); $pdOk = !empty($pd['P']) && strtotime($pd['at'] ?? '') >= time() - 3600;
$NL = ['inv_new' => 'فاتورة جديدة', 'paid_chg' => 'فاتورة موجودة تغيّر المدفوع أو المتبقي عليها في قيود', 'rcpt_new' => 'سند قبض جديد', 'crn_new' => 'إشعار دائن جديد', 'cl_new' => 'عميل جديد سيُضاف', 'cl_match' => 'عميل موجود رُبط به', 'kept' => 'مستند عدّلته أو حذفته يدوياً (سيبقى كما هو)', 'skip' => 'سطر ناقص (لن يُدخل)'];
?>
<header class="top"><div class="tt"><h1>ربط قيود</h1><p>ما يُسجّل في قيود من مبيعات (العملاء والفواتير وسندات القبض والإشعارات الدائنة) يُنقل إلى «كل الحسابات». الصفحة تقرأ من قيود فقط، ولا تكتب فيه أي شيء، حتى لو أضفت أو عدّلت هنا.</p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^تم/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<section class="card"><h2>1. مفتاح قيود</h2>
<?php if ($ws['has']): ?>
<p>المفتاح محفوظ على السيرفر من <?= ard(substr($ws['at'], 0, 10)) ?><?= $ws['by'] ? ' · ' . e($ws['by']) : '' ?>. لا يُعرض مرة أخرى لأحد، ولا يُرسل إلى أي مكان غير قيود.</p>
<details class="ac"><summary class="btn gh sm">تغيير المفتاح</summary><div class="acb"><form method="post" action="?p=qa"><?= $hid('qa_key') ?><div class="form w4"><label class="w2">المفتاح الجديد<input type="password" name="key" required autocomplete="off" dir="ltr"></label></div><p class="acts"><button>حفظ</button></p></form></div></details>
<details class="ac"><summary class="btn dg sm">مسح المفتاح</summary><div class="acb"><form method="post" action="?p=qa"><?= $hid('qa_key_del') ?><p class="mu sm0" style="margin:0 0 8px">سيتوقف السحب، ويبقى ما نزل من قبل كما هو.</p><button class="dg">مسح المفتاح</button></form></div></details>
<?php else: ?>
<p class="mu">من قيود: الإعدادات ← الإعدادات العامة ← خانة «API key». إذا كانت فارغة فاضغط «GENERATE API» في آخر الصفحة. الصق المفتاح هنا، وسنتأكد أن قيود قبله قبل حفظه. لا ترسله في محادثة أو إيميل.</p>
<form method="post" action="?p=qa"><?= $hid('qa_key') ?><div class="form w4"><label class="w2">مفتاح قيود (API key)<input type="password" name="key" required autocomplete="off" dir="ltr"></label></div><p class="acts"><button>حفظ واختبار</button></p></form>
<?php endif; ?></section>
<?php if ($ws['has']): ?>
<section class="card"><h2>2. افحص قيود</h2><p class="mu" style="margin-top:0">يقرأ من قيود فقط ويعرض لك ما سيُنقل، ولا يُدخل شيئاً حتى تضغط «إدخال».</p>
<form method="post" action="?p=qa"><?= $hid('qa_check') ?><button class="btn s">افحص قيود</button></form>
<?php if ($ws['err']) echo '<p class="msg e" style="margin-top:10px">آخر محاولة: ' . e($ws['err']) . '</p>'; ?>
<?php if ($pdOk): ?>
<h3 style="margin:16px 0 8px;font-size:15px">نتيجة الفحص <span class="mu"><?= e(substr($pd['at'], 11, 5)) ?></span></h3>
<?php $any = false; foreach ($NL as $k => $lb) if (!empty($pd['n'][$k])) $any = true; ?>
<?php if (!$any) echo '<p>كل ما في قيود موجود هنا بالفعل، ولا يوجد جديد.</p>'; else { ?>
<div class="tbl"><table><tbody><?php foreach ($NL as $k => $lb) if (!empty($pd['n'][$k])) echo '<tr><td>' . $lb . '</td><td class="num"><b class="num">' . (int)$pd['n'][$k] . '</b></td></tr>'; ?></tbody></table></div><?php } ?>
<?php if (!empty($pd['P']['miss'])) echo '<p class="mu" style="font-size:13px">لم يُرجع قيود قائمة: ' . e(implode('، ', $pd['P']['miss'])) . '. ما فيها سيبقى كما هو هنا.</p>'; ?>
<?php if (!empty($pd['sample'])): ?><p style="margin:12px 0 6px;font-size:14px">عينة من الفواتير الجديدة، تأكد أن الأرقام مطابقة لقيود:</p>
<div class="tbl"><table><thead><tr><th>الرقم</th><th>التاريخ</th><th>العميل</th><th>الإجمالي (ريال)</th><th>المتبقي (ريال)</th></tr></thead><tbody>
<?php foreach ($pd['sample'] as $x) echo '<tr><td class="en">' . e($x['ref']) . '</td><td>' . ard($x['date']) . '</td><td>' . e($x['name']) . '</td><td class="num">' . number_format($x['total'], 2) . '</td><td class="num">' . number_format($x['rem'], 2) . '</td></tr>'; ?>
</tbody></table></div><?php endif; ?>
<form method="post" action="?p=qa" style="margin-top:12px"><?= $hid('qa_apply') ?><label class="ck"><input type="checkbox" name="auto" value="1" checked> بعد ذلك تُنقل أي حركة جديدة تلقائياً كل <?= QA_AUTO_MIN ?> دقيقة</label>
<p class="acts"><button>إدخال</button></p><p class="mu sm0">قبل الإدخال تُحفظ نسخة من الحسابات. المستندات التي عدّلتها أو حذفتها يدوياً لا تتغير.</p></form>
<?php endif; ?></section>
<section class="card" id="qcus"><h2>4. بيانات العملاء من قيود</h2>
<p class="mu" style="margin-top:0">يقرأ من قيود الجوال والإيميل والرقم الضريبي والمدينة والعنوان، والسجل التجاري إن وُجد. الخانة الفارغة هنا تُملأ، والخانة المكتوبة هنا لا تتغير إلا إذا اخترت ذلك بنفسك. لا يُقرأ الحساب البنكي ولا الملفات، ولا يُكتب في قيود شيء.</p>
<form method="post" action="?p=qa#qcus"><?= $hid('qa_cus_check') ?><button class="btn s">اقرأ بيانات العملاء من قيود</button></form>
<?php $cp = sigma_json(QA_CUS_FILE); if (isset($cp['fill']) && strtotime($cp['at'] ?? '') >= time() - 3600): $FL = QA_CUS_F; $sv = fn($f, $v) => $f === 'phone' && preg_match('/^9665\d{8}$/', $v) ? '0' . substr($v, 3) : $v; ?>
<h3 style="margin:16px 0 8px;font-size:15px">نتيجة القراءة <span class="mu"><?= e(substr($cp['at'], 11, 5)) ?> · <?= (int)$cp['n'] ?> عميل في قيود<?= $cp['same'] ? ' · ' . (int)$cp['same'] . ' خانة مطابقة' : '' ?><?= $cp['none'] ? ' · ' . (int)$cp['none'] . ' غير مربوط بعميل هنا' : '' ?></span></h3>
<form method="post" action="?p=qa#qcus"><?= $hid('qa_cus_apply') ?>
<?php if ($cp['fill']): ?><p style="margin:0 0 6px;font-size:14px"><b><?= count($cp['fill']) ?></b> خانة فارغة هنا ستُملأ من قيود:</p>
<div class="tbl"><table><thead><tr><th>العميل</th><th>الخانة</th><th>من قيود</th></tr></thead><tbody>
<?php foreach ($cp['fill'] as $x) echo '<tr><td><a href="?p=cl&amp;c=' . e($x['cid']) . '">' . e($x['name']) . '</a> <span class="code">' . e($x['code']) . '</span></td><td>' . e($FL[$x['f']]) . '</td><td' . (in_array($x['f'], ['phone', 'email', 'vat', 'cr'], true) ? ' class="en"' : '') . '>' . e($sv($x['f'], $x['new'])) . '</td></tr>'; ?>
</tbody></table></div><?php else: ?><p>لا توجد خانة فارغة هنا عندها بيانات في قيود.</p><?php endif; ?>
<?php if ($cp['diff']): ?><p style="margin:14px 0 6px;font-size:14px"><b><?= count($cp['diff']) ?></b> خانة مكتوبة هنا وتختلف عن قيود. تبقى كما هي، إلا التي تضع عليها علامة:</p>
<div class="tbl"><table><thead><tr><th>استبدل</th><th>العميل</th><th>الخانة</th><th>المسجّل هنا</th><th>في قيود</th></tr></thead><tbody>
<?php foreach ($cp['diff'] as $x) { $en = in_array($x['f'], ['phone', 'email', 'vat', 'cr'], true) ? ' class="en"' : ''; echo '<tr><td><input type="checkbox" name="tk[]" value="' . e($x['cid'] . '|' . $x['f']) . '" aria-label="استبدل ' . e($FL[$x['f']]) . ' لـ ' . e($x['name']) . '"></td><td><a href="?p=cl&amp;c=' . e($x['cid']) . '">' . e($x['name']) . '</a></td><td>' . e($FL[$x['f']]) . '</td><td' . $en . '>' . e($sv($x['f'], $x['old'])) . '</td><td' . $en . '>' . e($sv($x['f'], $x['new'])) . '</td></tr>'; } ?>
</tbody></table></div><?php endif; ?>
<?php if ($cp['fill'] || $cp['diff']): ?><p class="acts"><button>حفظ</button></p><p class="mu sm0">قبل الحفظ تُحفظ نسخة من بيانات العملاء، ويُسجّل كل تغيير في سجل النشاط.</p><?php else: ?><p class="mu">بيانات العملاء هنا مطابقة لقيود، ولا يوجد ما يُكتب.</p><?php endif; ?>
</form><?php endif; ?></section>
<section class="card"><h2>3. السحب التلقائي</h2>
<p><?= $ws['last'] ? 'آخر سحب: ' . ard(substr($ws['last'], 0, 10)) . ' · ' . e(substr($ws['last'], 11, 5)) : 'لم يُسحب شيء بعد.' ?></p>
<form method="post" action="?p=qa"><?= $hid('qa_auto') ?><label class="ck"><input type="checkbox" name="auto" value="1"<?= $ws['auto'] ? ' checked' : '' ?>> انقل الحركات الجديدة تلقائياً كل <?= QA_AUTO_MIN ?> دقيقة (لما تفتح «كل الحسابات»)</label> <button class="btn gh sm">حفظ</button></form></section>
<?php endif; ?>
</main>
<style>details.ac{margin-top:8px}details.ac>summary{list-style:none;display:inline-flex}details.ac>summary::-webkit-details-marker{display:none}details.ac .acb{border:1px solid var(--line,#e5e7eb);border-radius:12px;padding:12px;margin-top:8px}.sm0{font-size:12.5px;margin:6px 0 0}</style>
