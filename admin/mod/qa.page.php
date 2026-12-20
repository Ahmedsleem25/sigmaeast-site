<?php
// «ربط قيود» (?p=qa): main admin only. Qoyod → accounts page through Qoyod's API, one way, sales only (Ahmed, 20 Dec 2026).
if (!defined('SIGMA_DATA')) exit;
if (!sg_is_admin()) { echo '<main class="body"><p class="msg e">الصفحة دي للأدمن الرئيسي بس.</p></main>'; return; }
require_once __DIR__ . '/../../api/qa-lib.php';
if ($act === '') qa_auto_pull();
$ws = qa_state(); $pd = sigma_json(QA_PEND_FILE); $pdOk = !empty($pd['P']) && strtotime($pd['at'] ?? '') >= time() - 3600;
$NL = ['inv_new' => 'فاتورة جديدة', 'paid_chg' => 'فاتورة موجودة اتغير المدفوع أو المتبقي عليها في قيود', 'rcpt_new' => 'سند قبض جديد', 'crn_new' => 'إشعار دائن جديد', 'cl_new' => 'عميل جديد هيتضاف', 'cl_match' => 'عميل موجود اتربط بيه', 'kept' => 'مستند عدّلته أو حذفته بإيدك (هيتساب زي ما هو)', 'skip' => 'سطر ناقص (مش هيدخل)'];
?>
<header class="top"><div class="tt"><h1>ربط قيود</h1><p>اللي بيتسجل في قيود من مبيعات (العملاء والفواتير وسندات القبض والإشعارات الدائنة) بينزل على «كل الحسابات». الصفحة بتقرا من قيود بس، وما بتكتبش فيه أي حاجة، حتى لو زودت أو عدلت هنا.</p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^تم/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<section class="card"><h2>1. مفتاح قيود</h2>
<?php if ($ws['has']): ?>
<p>المفتاح محفوظ على السيرفر من <?= ard(substr($ws['at'], 0, 10)) ?><?= $ws['by'] ? ' · ' . e($ws['by']) : '' ?>. مش بيتعرض تاني لحد، ولا بيتبعت لأي مكان غير قيود.</p>
<details class="ac"><summary class="btn gh sm">تغيير المفتاح</summary><div class="acb"><form method="post" action="?p=qa"><?= $hid('qa_key') ?><div class="form w4"><label class="w2">المفتاح الجديد<input type="password" name="key" required autocomplete="off" dir="ltr"></label></div><p class="acts"><button>حفظ</button></p></form></div></details>
<details class="ac"><summary class="btn dg sm">مسح المفتاح</summary><div class="acb"><form method="post" action="?p=qa"><?= $hid('qa_key_del') ?><p class="mu sm0" style="margin:0 0 8px">السحب هيقف، واللي نزل قبل كده هيفضل زي ما هو.</p><button class="dg">مسح المفتاح</button></form></div></details>
<?php else: ?>
<p class="mu">من قيود: الإعدادات ← الإعدادات العامة ← خانة «API key». لو فاضية اضغط «GENERATE API» في آخر الصفحة. الصق المفتاح هنا، وأنا هتأكد إن قيود قبله قبل ما أحفظه. ما تبعتوش في شات أو إيميل.</p>
<form method="post" action="?p=qa"><?= $hid('qa_key') ?><div class="form w4"><label class="w2">مفتاح قيود (API key)<input type="password" name="key" required autocomplete="off" dir="ltr"></label></div><p class="acts"><button>حفظ واختبار</button></p></form>
<?php endif; ?></section>
<?php if ($ws['has']): ?>
<section class="card"><h2>2. افحص قيود</h2><p class="mu" style="margin-top:0">بيقرا من قيود بس ويوريك هينزل إيه، ومش بيدخل حاجة لحد ما تضغط «إدخال».</p>
<form method="post" action="?p=qa"><?= $hid('qa_check') ?><button class="btn s">افحص قيود</button></form>
<?php if ($ws['err']) echo '<p class="msg e" style="margin-top:10px">آخر محاولة: ' . e($ws['err']) . '</p>'; ?>
<?php if ($pdOk): ?>
<h3 style="margin:16px 0 8px;font-size:15px">نتيجة الفحص <span class="mu"><?= e(substr($pd['at'], 11, 5)) ?></span></h3>
<?php $any = false; foreach ($NL as $k => $lb) if (!empty($pd['n'][$k])) $any = true; ?>
<?php if (!$any) echo '<p>كل اللي في قيود موجود هنا بالفعل، ومفيش جديد.</p>'; else { ?>
<div class="tbl"><table><tbody><?php foreach ($NL as $k => $lb) if (!empty($pd['n'][$k])) echo '<tr><td>' . $lb . '</td><td class="num"><b class="num">' . (int)$pd['n'][$k] . '</b></td></tr>'; ?></tbody></table></div><?php } ?>
<?php if (!empty($pd['P']['miss'])) echo '<p class="mu" style="font-size:13px">قيود ما رجّعش قايمة: ' . e(implode('، ', $pd['P']['miss'])) . '. اللي فيها هيفضل زي ما هو هنا.</p>'; ?>
<?php if (!empty($pd['sample'])): ?><p style="margin:12px 0 6px;font-size:14px">عينة من الفواتير الجديدة، اتأكد إن الأرقام مظبوطة زي قيود:</p>
<div class="tbl"><table><thead><tr><th>الرقم</th><th>التاريخ</th><th>العميل</th><th>الإجمالي (ريال)</th><th>المتبقي (ريال)</th></tr></thead><tbody>
<?php foreach ($pd['sample'] as $x) echo '<tr><td class="en">' . e($x['ref']) . '</td><td>' . ard($x['date']) . '</td><td>' . e($x['name']) . '</td><td class="num">' . number_format($x['total'], 2) . '</td><td class="num">' . number_format($x['rem'], 2) . '</td></tr>'; ?>
</tbody></table></div><?php endif; ?>
<form method="post" action="?p=qa" style="margin-top:12px"><?= $hid('qa_apply') ?><label class="ck"><input type="checkbox" name="auto" value="1" checked> بعد كده نزّل أي حركة جديدة لوحدها كل <?= QA_AUTO_MIN ?> دقيقة</label>
<p class="acts"><button>إدخال</button></p><p class="mu sm0">قبل الإدخال بتتحفظ نسخة من الحسابات. المستندات اللي عدّلتها أو حذفتها بإيدك ما بتتغيرش.</p></form>
<?php endif; ?></section>
<section class="card"><h2>3. السحب التلقائي</h2>
<p><?= $ws['last'] ? 'آخر سحب: ' . ard(substr($ws['last'], 0, 10)) . ' · ' . e(substr($ws['last'], 11, 5)) : 'لسه ما اتسحبش حاجة.' ?></p>
<form method="post" action="?p=qa"><?= $hid('qa_auto') ?><label class="ck"><input type="checkbox" name="auto" value="1"<?= $ws['auto'] ? ' checked' : '' ?>> نزّل الحركات الجديدة لوحدها كل <?= QA_AUTO_MIN ?> دقيقة (لما تفتح «كل الحسابات»)</label> <button class="btn gh sm">حفظ</button></form></section>
<?php endif; ?>
</main>
<style>details.ac{margin-top:8px}details.ac>summary{list-style:none;display:inline-flex}details.ac>summary::-webkit-details-marker{display:none}details.ac .acb{border:1px solid var(--line,#e5e7eb);border-radius:12px;padding:12px;margin-top:8px}.sm0{font-size:12.5px;margin:6px 0 0}</style>
