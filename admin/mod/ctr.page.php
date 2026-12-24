<?php
if (!defined('SIGMA_DATA')) exit;
$cs = sd_contracts(); $ro = sg_previewing(); $cOk = can('ctr', 'approve') && !$ro; $cEd = can('ctr', 'edit') && !$ro; $cDel = can('ctr', 'delete') && !$ro;
uasort($cs, fn($a, $b) => strcmp($b['at'], $a['at'])); $one = $cs[preg_replace('/[^a-f0-9]/', '', $_GET['c'] ?? '')] ?? null;
$ok = fn($m) => preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $m);
?>
<?php if ($one): $c = $one; $url = sd_contract_url($c['id']); $waTo = sigma_phone_wa($c['req']['phone'] ?? '');
 $waMsg = 'السلام عليكم ' . ($c['req']['name'] ?? '') . "،\nعقد تأجير سجما رقم " . $c['no'] . ' المرتبط بعرض السعر رقم ' . $c['qno'] . ":\n" . $url . "\nنرجو تنزيل العقد وختمه وتوقيعه ثم رفعه من نفس الرابط. وللتحقق من صحة العقد: " . SIGMA_SITE . '/verify'; ?>
<header class="top"><div class="tt"><a class="crumb" href="?p=ctr">→ العقود</a><h1>عقد <span class="num"><?= e($c['no']) ?></span></h1><p><span class="pill <?= SD_C_ST[$c['state']][1] ?>"><?= SD_C_ST[$c['state']][0] ?></span></p></div>
<?php if ($c['state'] !== 'void'): ?><a class="btn s" href="<?= e($url) ?>" target="_blank" rel="noopener">فتح العقد / حفظ PDF</a><?php endif; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . ($ok($msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<section class="card"><h2>بيانات العقد</h2><dl class="facts" style="margin:0">
 <div><dt>العميل</dt><dd><?= e($c['req']['name'] ?: '—') ?><small class="en"><?= e($c['req']['phone'] ?? '') ?></small></dd></div>
 <div><dt>عرض السعر</dt><dd><a href="?q=<?= e($c['qid']) ?>#flow" class="num"><?= e($c['qno']) ?></a><small>النسخة <?= (int)$c['qv'] ?> · وافق <?= e($c['acc_name'] ?? '') ?> <?= ard(substr($c['acc_at'], 0, 10)) ?></small></dd></div>
 <div><dt>الإجمالي</dt><dd class="num"><?= qs_money($c['T']['total']) ?> ريال</dd></div>
 <div><dt>التسليم</dt><dd><?= $c['delivery'] ? ard($c['delivery']) : '—' ?><small><?= $c['lang'] === 'both' ? 'عربي وإنجليزي' : ($c['lang'] === 'en' ? 'إنجليزي' : 'عربي') ?> · بصمة <span class="en"><?= e(substr($c['hash'], 0, 12)) ?></span></small></dd></div>
</dl>
<?php if ($c['eqs']): ?><div class="tbl" style="box-shadow:none;margin-top:12px"><table><tr><th>رقم المعدة</th><th>المعدة</th><th>رقم الهيكل</th><th>الطقم</th></tr><?php foreach ($c['eqs'] as $r) echo '<tr><td class="en">' . e(fl_code_tag($r['eq'])) . '</td><td>' . e($r['name']) . '</td><td class="en">' . e($r['chassis']) . '</td><td>' . e($r['crew'] ?: '—') . '</td></tr>'; ?></table></div><?php endif; ?></section>

<?php $cWait = in_array($c['state'], ['issued', 'rejected'], true) && empty($c['eacc']);
if (!empty($c['req']['email']) || ($cWait && $cEd)): $cml = $c['mails'] ?? []; $clm = $cml ? end($cml) : null; $cFem = $c['req']['email'] ?? '' ?: (crm_req_meta()[$c['qid']]['email'] ?? ''); ?><section class="card" id="cmail"><h2>الموافقة من الإيميل الرسمي <span class="mu">موافقة العقد من الإيميل فقط</span></h2>
<?php if (!empty($c['req']['email'])): ?><p style="margin:0">الإيميل: <span class="en"><?= e($c['req']['email']) ?></span><?= $clm ? ' · آخر إرسال ' . ard(substr($clm['at'], 0, 10)) . ' <span class="en">' . e(substr($clm['at'], 11, 5)) . '</span> ' . ($clm['ok'] ? 'أُرسل' : '<b style="color:#b42318">لم يُرسل</b>') : ' · <b style="color:#b54708">لم يُرسل بعد</b>' ?></p>
<?php else: ?><p style="margin:0;color:#b42318">صدر هذا العقد دون إيميل رسمي، فلم يُرسل للعميل. اكتب الإيميل تحت واضغط «إرسال للموافقة».</p><?php endif; ?>
<?php if (!empty($c['eacc'])): ?><p class="msg" style="margin:10px 0 0">وافق على العقد <?= e($c['eacc']['name']) ?><?= $c['eacc']['role'] ? ' (' . e($c['eacc']['role']) . ')' : '' ?> من الإيميل الرسمي · <?= ard(substr($c['eacc']['at'], 0, 10)) ?> <span class="en"><?= e(substr($c['eacc']['at'], 11, 5)) ?></span>. العقد ساري.</p>
<?php elseif ($cWait && $cEd): ?><p class="mu" style="margin:8px 0">يصل العقد إلى الإيميل بزر «مراجعة العقد والموافقة عليه»، ويوافق العميل منه باسمه وصفته. ويمكنه أيضاً رفع نسخة مختومة وموقعة.</p>
<form method="post" class="form" style="align-items:end"><?= $hid('c_mail') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><label class="w2">الإيميل الرسمي للعميل<input type="email" name="email" dir="ltr" maxlength="120" required value="<?= e($cFem) ?>"></label><div class="acts"><button class="sm"><?= !empty($c['req']['email']) && $cml ? 'إعادة إرسال للموافقة' : 'إرسال للموافقة' ?></button></div></form><?php endif; ?></section><?php endif; ?>
<?php if (in_array($c['state'], ['active', 'ended'], true)): // invoices and payments of the contract (Ahmed, 23 Dec 2026): a payment is only a receipt, added, edited or deleted here and in «كل الحسابات»
require_once __DIR__ . '/../../api/qy-lib.php'; $cM = sd_ctr_money($c); $cIn = sd_ctr_inst($c, $cM); $cCl = sd_ctr_client($c); $cAd = sg_is_admin() && !$ro; $cAcc = $cCl !== '' ? '?p=money&amp;c=' . rawurlencode('c:' . $cCl) : '';
$cOpen = array_filter($cM['inv'], fn($i) => ((float)($i['due'] ?? 0)) > 0.009); $cVat = (float)($c['q']['vat'] ?? 0);
$cInvd = round(array_sum(array_column($cM['inv'], 'total')), 2); $cNext = null; $acc = 0.0; foreach ($cIn as $ii) { $acc += $ii['amount']; if ($acc > $cInvd + 0.009) { $cNext = $ii; break; } } ?>
<section class="card" id="cpay"><h2>الفواتير والسداد <span class="mu">السداد يُسجّل بسند قبض فقط، ومواعيد الدفعات مواعيد استحقاق</span></h2>
<dl class="facts" style="margin:0 0 12px"><div><dt>قيمة العقد</dt><dd class="num"><?= qs_money($c['T']['total']) ?> ريال</dd></div><div><dt>صدر فواتير</dt><dd class="num"><?= qs_money($cM['total']) ?> ريال<small><?= count($cM['inv']) ?> فاتورة</small></dd></div><div><dt>المدفوع</dt><dd class="num"><?= qs_money($cM['paid']) ?> ريال<small><?= count($cM['rcpt']) ?> سند</small></dd></div><div><dt>المتبقي من العقد</dt><dd class="num"><b><?= qs_money(max(0, $c['T']['total'] - $cM['paid'])) ?></b> ريال</dd></div></dl>
<div class="tbl" style="box-shadow:none"><table><tr><th>الدفعة</th><th>المبلغ</th><th>موعد الاستحقاق</th><th>الحالة</th></tr>
<?php foreach ($cIn as $ii) echo '<tr><td>' . e($ii['label'] ?: 'دفعة ' . ($ii['i'] + 1)) . ' <small class="mu num">' . e(qs_num($ii['pct'])) . '%</small></td><td class="num">' . qs_money($ii['amount']) . '</td><td>' . ($ii['due'] ? ard($ii['due']) : '<span class="mu">لم يحدد</span>') . '</td><td>'
  . ($ii['st'] === 'paid' ? '<span class="pill ok">مدفوعة ' . ard($ii['paid']) . '</span>' : ($ii['left'] < $ii['amount'] - 0.009 ? '<span class="pill wr">مدفوع جزء · متبقي ' . qs_money($ii['left']) . '</span>' : '<span class="pill ' . ($ii['st'] === 'late' ? 'dg' : 'nt') . '">' . ($ii['st'] === 'late' ? 'متأخرة' : 'غير مدفوعة') . '</span>')) . '</td></tr>'; ?></table></div>
<?php if ($cM['inv']): ?><h3 class="sub">فواتير العقد</h3><div class="tbl" style="box-shadow:none"><table><tr><th>الفاتورة</th><th>التاريخ</th><th>الإجمالي</th><th>المدفوع</th><th>المتبقي</th></tr>
<?php foreach ($cM['inv'] as $rf => $iv) echo '<tr><td class="en"><b>' . e($rf) . '</b><span class="l2">' . e($iv['desc'] ?? '') . '</span></td><td>' . ard($iv['date']) . '</td><td class="num">' . qs_money($iv['total']) . '</td><td class="num">' . qs_money($iv['paid'] ?? 0) . '</td><td class="num"><b>' . qs_money(($iv['due'] ?? 0) + ($iv['ret'] ?? 0)) . '</b></td></tr>'; ?></table></div><?php endif; ?>
<?php if ($cM['rcpt']): ?><h3 class="sub">سندات القبض</h3><div class="tbl" style="box-shadow:none"><table><tr><th>السند</th><th>التاريخ</th><th>المبلغ</th><th>على الفاتورة</th></tr>
<?php foreach ($cM['rcpt'] as $rn => $rc) echo '<tr><td class="en"><b>' . e($rn) . '</b></td><td>' . ard($rc['date']) . '</td><td class="num">' . qs_money($rc['amount']) . '</td><td class="en">' . e($rc['inv']) . '</td></tr>'; ?></table></div>
<?php if ($cAcc): ?><p class="mu" style="font-size:13px;margin:6px 0 0">لتعديل سند أو حذفه: افتحه من <a href="<?= $cAcc ?>&amp;tab=rcpt">حسابات العميل</a> واضغط على رقمه.</p><?php endif; endif; ?>
<?php if ($cAd): ?>
<?php if ($cOpen): $fo = reset($cOpen); ?><details class="ac" open style="margin-top:14px"><summary class="btn sm">تسجيل دفعة من العميل</summary><form method="post" class="form w4" style="align-items:end;margin-top:10px"><?= $hid('c_pay') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>">
<label>الفاتورة<select name="oref"><?php foreach ($cOpen as $rf => $iv) echo '<option value="' . e($rf) . '">' . e($rf) . ' · متبقي ' . qs_money($iv['due']) . '</option>'; ?></select></label>
<label>المبلغ (ريال)<input name="amount" inputmode="decimal" dir="ltr" required value="<?= e(number_format((float)$fo['due'], 2, '.', '')) ?>"></label>
<label>تاريخ الاستلام<input type="date" name="date" required value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></label>
<label>ملاحظة (اختياري)<input name="note" maxlength="200" placeholder="مثال: تحويل بنكي"></label>
<div class="acts"><button class="sm">حفظ سند القبض</button></div></form><p class="mu" style="font-size:13px;margin:4px 0 0">يأخذ السند الرقم التالي (<span class="en"><?= e(qy_next_rv(qy_all())) ?></span>)، ويظهر في كل الحسابات وكشف حساب العميل.</p></details><?php endif; ?>
<?php if ($cNext && $cCl !== ''): $nAmt = round(min($cNext['amount'], $c['T']['total'] - $cInvd), 2); $nNet = round($nAmt / (1 + $cVat / 100), 2); ?><details class="ac"<?= $cOpen ? '' : ' open' ?> style="margin-top:14px"><summary class="btn s sm">إصدار فاتورة للعقد</summary><form method="post" class="form w4" style="align-items:end;margin-top:10px"><?= $hid('c_inv') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>">
<label class="w2">الوصف<input name="desc" maxlength="300" value="<?= e(($cNext['label'] ?: 'دفعة ' . ($cNext['i'] + 1)) . ' · عقد ' . $c['no']) ?>"></label>
<label>التاريخ<input type="date" name="date" required value="<?= date('Y-m-d') ?>"></label>
<label>رقم الفاتورة<input name="no" maxlength="30" dir="ltr" class="en" placeholder="<?= e(qy_next_doc(qy_all(), 'inv')) ?> تلقائياً"></label>
<label>المبلغ قبل الضريبة<input name="net" inputmode="decimal" dir="ltr" required value="<?= e(number_format($nNet, 2, '.', '')) ?>"></label>
<label>نسبة الضريبة %<input name="vat_pct" inputmode="decimal" dir="ltr" value="<?= e(qs_num($cVat)) ?>"></label><input type="hidden" name="notax" value="0">
<div class="acts"><button class="s sm">إصدار الفاتورة</button></div></form><p class="mu" style="font-size:13px;margin:4px 0 0">المبلغ مقترح من الدفعة التالية في العقد (<?= qs_money($nAmt) ?> ريال شامل الضريبة)، ويمكنك تغييره.</p></details>
<?php elseif ($cCl === ''): ?><p class="mu" style="margin:12px 0 0">اربط الطلب بعميل من صفحة الطلب لتصدر فواتير العقد.</p><?php endif; ?>
<?php endif; ?></section>
<?php if ($c['state'] === 'active' && sg_is_admin() && !$ro): $cWhy = sd_ctr_started($c); ?><section class="card" id="creopen"><h2>تعديل العقد <span class="mu">قبل بدء التنفيذ فقط</span></h2>
<?php if ($cWhy): ?><p class="mu" style="margin:0">لا يمكن فتح العقد للتعديل لأنه <?= e($cWhy) ?>.</p>
<?php else: ?><p style="margin:0 0 8px">لتغيير المدة أو الأسعار أو مواعيد الدفعات: يُلغى هذا العقد ويبقى في السجل، ويُفتح العرض لتصدر نسخة جديدة تُرسل للعميل، وبعد موافقته يصدر عقد جديد برقم جديد.</p>
<form method="post" class="form" style="align-items:end"><?= $hid('c_reopen') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><label style="display:flex;gap:8px;align-items:center;font-weight:400"><input type="checkbox" name="sure" value="1" required style="width:auto">أؤكد إلغاء العقد <?= e($c['no']) ?> لإصدار نسخة معدلة</label><div class="acts"><button class="dg sm">فتح العقد للتعديل</button></div></form><?php endif; ?></section><?php endif; ?>
<?php endif; ?>
<?php if (in_array($c['state'], ['active', 'ended'], true)): $ptU = pt_url($c); ?><section class="card" id="portal"><h2>صفحة حساب العميل <span class="mu">من QR العقد، والدخول برمز على الإيميل الرسمي</span></h2>
<?php if (!sd_email_ok($c['req']['email'] ?? '')): ?><p class="mu" style="margin:0">صدر هذا العقد دون إيميل رسمي، فصفحة الحساب غير متاحة له.</p>
<?php else: ?><div style="display:flex;gap:18px;flex-wrap:wrap;align-items:flex-start"><?php if (empty($c['portal_off'])): ?><div data-qr="<?= e($ptU) ?>" style="background:#fff;padding:8px;border:1px solid var(--ln);border-radius:8px"></div><?php endif; ?>
<div style="flex:1;min-width:240px"><p style="margin:0 0 8px"><?= empty($c['portal_off']) ? 'يمسح العميل رمز QR المطبوع على العقد، ويدخل برمز يصله على <span class="en">' . e($c['req']['email']) . '</span>. يطّلع على كشف الحساب ومواعيد الدفعات والمتأخرات والعقد والعرض المرتبط، دون أن يتمكن من تعديل أي شيء.' : '<b style="color:#b42318">الصفحة متوقفة.</b>' ?></p>
<?php if (empty($c['portal_off'])): ?><input readonly dir="ltr" value="<?= e($ptU) ?>" onclick="this.select()" style="margin-bottom:8px"><?php endif; ?>
<?php if ($cEd && !$ro): ?><form method="post" class="form" style="align-items:end"><?= $hid('c_portal') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><input type="hidden" name="do" value="note"><label class="w2">ملحوظة تظهر للعميل في صفحته (اختياري)<textarea name="note" rows="2" maxlength="600"><?= e($c['portal_note'] ?? '') ?></textarea></label><div class="acts"><button class="s sm">حفظ الملحوظة</button></div></form>
<div class="acts" style="margin-top:8px"><?php foreach (empty($c['portal_off']) ? ['new' => 'رابط وQR جديد (القديم يتوقف)', 'off' => 'إيقاف الصفحة'] : ['on' => 'تشغيل الصفحة'] as $dk => $dl) echo '<form method="post" style="display:inline">' . $hid('c_portal') . '<input type="hidden" name="c" value="' . e($c['id']) . '"><input type="hidden" name="do" value="' . $dk . '"><button class="' . ($dk === 'off' ? 'gh' : 's') . ' sm">' . $dl . '</button></form> '; ?></div><?php endif; ?></div></div>
<?= sd_qr_js() ?><?php endif; ?></section><?php endif; ?>
<section class="card"><h2>النسخة الموقعة من العميل</h2>
<?php if (!$c['uploads']): ?><p class="mu">لم يرفع العميل النسخة المختومة والموقعة بعد. أرسل له رابط العقد.</p>
<?php else: ?><div class="tbl" style="box-shadow:none"><table><tr><th>#</th><th>الملف</th><th>وقت الرفع</th><th>رافع الملف</th><th>البصمة</th><th>المراجعة</th></tr>
<?php foreach ($c['uploads'] as $i => $u) echo '<tr><td class="num">' . ($i + 1) . '</td><td><a href="?file=ctr&c=' . e($c['id']) . '&u=' . $i . '">' . e($u['o']) . '</a> <span class="mu">' . files_size($u['size']) . '</span></td><td class="en">' . e(substr($u['at'], 0, 16)) . '</td><td>' . e($u['name']) . '</td><td class="en">' . e(substr($u['sha'], 0, 12)) . '</td><td>' . (isset($u['review']) ? ($u['review']['dec'] === 'approved' ? '<span class="pill ok">اعتُمد</span>' : '<span class="pill dg">رُفض</span> ' . e($u['review']['reason'])) : '<span class="pill pr">بانتظار المراجعة</span>') . '</td></tr>'; ?></table></div>
<p class="mu" style="font-size:13px">تأكيد الرفع برمز تحقق على واتساب أو الإيميل ينتظر اختيار مزود الإرسال (قرار من القسم 12). الرفع الآن مقفل برقم النسخة وبصمة الملف.</p>
<?php if ($c['state'] === 'uploaded' && $cOk): ?><div class="acts"><form method="post" style="display:inline"><?= $hid('c_review') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><input type="hidden" name="dec" value="approve"><button>اعتماد النسخة الموقعة وتفعيل العقد</button></form></div>
<form method="post" class="form" style="align-items:end;margin-top:10px"><?= $hid('c_review') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><input type="hidden" name="dec" value="reject"><label class="w2">سبب الرفض (اختياري، يظهر للعميل)<input name="reason" maxlength="300"></label><div class="acts"><button class="s dg">رفض النسخة</button></div></form><?php endif; ?>
<?php endif; ?></section>

<section class="card" id="ho"><h2>محاضر الاستلام والتسليم</h2>
<?php $hos = ho_list($c); if ($hos): ?><div class="tbl" style="box-shadow:none"><table><tr><th>المحضر</th><th>النوع</th><th>التاريخ</th><th>المعدة</th><th>العداد</th><th>الديزل</th><th>الحالة</th><th>توقيع العميل</th><th></th></tr>
<?php foreach ($hos as $h): $iss = array_filter($h['chk'], fn($x) => $x[0] === 'issue'); ?>
<tr><td class="num"><?= e($h['no'] ?: '—') ?></td><td><?= HO_DIR[$h['dir']] ?></td><td><?= ard($h['date']) ?><?= $h['time'] ? '<span class="l2 en">' . e($h['time']) . '</span>' : '' ?></td><td class="en"><?= e($h['eq'] !== '' ? fl_code_tag($h['eq']) : '—') ?></td>
<td class="num"><?= e($h['hours']) ?><?= isset($h['used']) && $h['used'] !== null ? '<span class="l2">عمل ' . e(qs_num($h['used'])) . ' ساعة</span>' : '' ?></td><td><?= e(ho_diesel_label($h['diesel'])) ?></td>
<td><?= $h['issues'] ? '<span class="pill dg">ملاحظات جديدة ' . count($h['issues']) . '</span><span class="l2">' . e(implode('؛ ', $h['issues'])) . '</span>' : ($iss ? '<span class="pill wr">' . count($iss) . ' ملاحظة</span>' : ($h['chk'] ? '<span class="pill ok">سليمة</span>' : e($h['cond']))) ?></td>
<td><?php if (!empty($h['signed'])): ?><a href="?file=hos&c=<?= e($c['id']) ?>&h=<?= e($h['id']) ?>">النسخة الموقعة</a><span class="l2 en"><?= e(substr($h['signed']['sha'], 0, 12)) ?></span>
<?php elseif ($cEd && !str_starts_with($h['id'], 'old')): ?><form method="post" enctype="multipart/form-data" style="display:flex;gap:6px;align-items:center"><?= $hid('c_hand_sign') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><input type="hidden" name="h" value="<?= e($h['id']) ?>"><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required style="max-width:170px"><button class="s sm">رفع</button></form>
<?php else: ?><span class="mu">لم تُرفع</span><?php endif; ?></td>
<td class="act"><?php if (!str_starts_with($h['id'], 'old')): ?><a class="btn s sm" target="_blank" rel="noopener" href="?file=ho&c=<?= e($c['id']) ?>&h=<?= e($h['id']) ?>">طباعة</a><?php endif; ?><?php foreach ($h['photos'] as $pi => $_) echo ' <a href="?file=hop&c=' . e($c['id']) . '&h=' . e($h['id']) . '&i=' . $pi . '" target="_blank" rel="noopener">صورة ' . ($pi + 1) . '</a>'; ?></td></tr>
<?php endforeach; ?></table></div><?php endif; ?>
<?php if ($c['state'] !== 'active' && $c['state'] !== 'ended'): ?><p class="mu">لا تسليم قبل اعتماد النسخة الموقعة والمختومة من العميل.</p>
<?php elseif ($c['state'] === 'ended' && !array_filter(array_column($c['eqs'] ?: [['eq' => '']], 'eq'), fn($k) => ho_open_out($c, $k))): ?><p class="mu">العقد منتهي بسبب خلاف، وكل المعدات راجعة.</p>
<?php elseif ($cEd): $outNow = array_filter(array_column($c['eqs'] ?: [['eq' => '']], 'eq'), fn($k) => ho_open_out($c, $k)); ?>
<details<?= $hos ? '' : ' open' ?>><summary class="btn s sm" style="display:inline-flex">+ محضر جديد</summary>
<form method="post" enctype="multipart/form-data" style="margin-top:12px"><?= $hid('c_hand') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><div class="form w4">
<label>النوع<select name="dir"><?php if ($c['state'] !== 'ended'): ?><option value="out">تسليم للعميل</option><?php endif; ?><option value="in"<?= $outNow ? ' selected' : '' ?>>استلام من العميل</option></select></label>
<label>التاريخ<input type="date" name="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></label><label>الوقت<input type="time" name="time" value="<?= date('H:i') ?>"></label>
<label>المعدة<select name="eq"><?php foreach ($c['eqs'] ?: [['eq' => '', 'name' => 'كل المعدات', 'chassis' => '']] as $r) echo '<option value="' . e($r['eq']) . '">' . e(trim(($r['eq'] !== '' ? fl_code_tag($r['eq']) : '') . ' ' . $r['name'] . (!empty($r['chassis']) ? ' · هيكل ' . $r['chassis'] : ''))) . (in_array($r['eq'], $outNow, true) ? ' (لدى العميل)' : '') . '</option>'; ?></select></label>
<label>عداد الساعات<input name="hours" inputmode="decimal" dir="ltr" required></label><label>مستوى الديزل<select name="diesel" required><option value="">اختر</option><?php foreach (HO_DIESEL as $k => $l) echo '<option value="' . $k . '">' . $l . '</option>'; ?></select></label>
<label>اسم المستلم أو المسلّم من طرف العميل<input name="rcv" required maxlength="80"></label><label>صفته<input name="rcv_role" maxlength="60" placeholder="مهندس الموقع، مشرف…"></label></div>
<div class="tbl" style="box-shadow:none;margin-top:10px"><table><tr><th>البند</th><th>الحالة</th><th>الملاحظة (مطلوبة لو عليه ملاحظة)</th></tr>
<?php foreach (HO_CHK as $k => $l) echo '<tr><td>' . $l . '</td><td><select name="chk[' . $k . ']"><option value="ok">سليم</option><option value="issue">عليه ملاحظة</option></select></td><td><input name="chn[' . $k . ']" maxlength="160"></td></tr>'; ?></table></div>
<div class="form w4" style="margin-top:10px"><label class="w2">ملاحظات عامة<input name="cond" maxlength="400" placeholder="نواقص، ملحقات مسلّمة، أي اتفاق في الموقع"></label>
<label class="w2">صور عند الحاجة فقط (حتى <?= HO_PH_MAX ?>)<input type="file" name="ph[]" accept=".jpg,.jpeg,.png,.webp" multiple></label></div>
<p class="mu" style="font-size:13px;margin:8px 0">يوقّع العميل المحضر المطبوع بنفسه. بعد التسجيل اطبع المحضر، ثم ارفع النسخة الموقعة من الجدول.</p>
<div class="acts"><button>تسجيل المحضر</button></div></form></details><?php endif; ?></section>

<?php if (sg_is_admin() && !$ro): $cEdOk = in_array($c['state'], ['issued', 'rejected'], true); ?>
<section class="card" id="cedit"><h2>تعديل العقد <span class="mu">للأدمن الرئيسي</span></h2>
<?php if (!empty($c['edits'])): ?><ul class="mu" style="margin:0 0 10px;padding-inline-start:18px;font-size:13px"><?php foreach ($c['edits'] as $ed) echo '<li>' . e($ed['by']) . ' · ' . ard(substr($ed['at'], 0, 10)) . ': ' . e($ed['why']) . '</li>'; ?></ul><?php endif; ?>
<?php if ($cEdOk): ?><p class="mu" style="margin:0 0 10px">قبل ما العميل يرفع النسخة الموقعة تقدر تعدّل التسليم واللغة واسم وجوال العميل على العقد. الأسعار والمعدات من عرض السعر المعتمد: عدّل العرض، ثم ألغِ هذا العقد وأصدر عقد جديد.</p>
<?php if (($cxMsg[0] ?? '') === 'c_edit') echo '<p class="msg e" style="margin:0 0 10px">' . e($cxMsg[1]) . '</p>'; ?>
<form method="post" class="form" action="?p=ctr&amp;c=<?= e($c['id']) ?>#cedit"><?= $hid('c_edit') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>">
 <label>اسم العميل على العقد<input name="cname" maxlength="120" value="<?= e($c['req']['name'] ?? '') ?>"></label>
 <label>جوال العميل<input name="cphone" maxlength="30" dir="ltr" value="<?= e($c['req']['phone'] ?? '') ?>"></label>
 <label>تاريخ التسليم<input type="date" name="delivery" value="<?= e($c['delivery']) ?>"></label>
 <label>لغة العقد<select name="lang"><?php foreach (['ar' => 'عربي', 'en' => 'إنجليزي', 'both' => 'عربي وإنجليزي'] as $k => $l) echo '<option value="' . $k . '"' . ($c['lang'] === $k ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
 
 <div class="acts"><button class="s">حفظ التعديل</button></div></form>
<?php else: ?><p class="mu" style="margin:0">العقد <?= e(SD_C_ST[$c['state']][0]) ?>، فلا يمكن تعديله. إذا كان فيه خطأ: ألغِ العقد وأصدر عقداً جديداً من عرض السعر، أو احذفه إذا كان تجربة.</p><?php endif; ?>
</section>
<?php require_once __DIR__ . '/purge.part.php'; echo $pgBox('c', $c['id'], $c['no'], '?p=ctr&c=' . $c['id'] . '#cdel'); ?>
<?php endif; ?>
<?php // ending a signed contract over a dispute (Ahmed, 21 Dec 2026): what is settled, then the main admin ends it with a reason
if (in_array($c['state'], ['active', 'ended'], true) && sg_is_admin()):
  $eDate = $c['state'] === 'ended' ? $c['end']['date'] : date('Y-m-d'); $ES = end_summary($c, $eDate); $eCl = $c['state'] === 'ended' ? ($c['end']['legal'] ?? '') : end_client_of($c); ?>
<section class="card" id="cend"><h2><?= $c['state'] === 'ended' ? 'انتهى العقد بسبب خلاف' : 'إنهاء العقد بسبب خلاف' ?> <span class="mu">للأدمن الرئيسي · لا يُحذف أي شيء مسجل</span></h2>
<?php if ($c['state'] === 'ended'): ?><p style="margin:0 0 12px">بتاريخ <b><?= ard($c['end']['date']) ?></b> · بواسطة <?= e($c['end']['by']) ?><?= ($c['end']['reason'] ?? '') !== '' ? '<br>السبب: ' . e($c['end']['reason']) : '' ?></p>
<?php else: ?><p class="mu" style="margin:0 0 12px">هذا ملخص التسوية لو أُنهي العقد اليوم. الفواتير والدفعات والمحاضر كلها تبقى كما هي.</p><?php endif; ?>
<h3 class="sub">المعدات</h3><div class="tbl" style="box-shadow:none"><table><tr><th>المعدة</th><th>الحالة</th><th></th></tr>
<?php foreach ($ES['mach'] as $m) { $st = $m['out'] !== '' ? ($m['held'] ? '<span class="pill dg">محجوزة بخلاف</span> العميل رافض يسلّمها' : '<span class="pill wr">عند العميل</span> من ' . ard($m['out']) . ' · مطلوب محضر استلام') : ($m['back'] !== '' ? '<span class="pill ok">راجعة</span> ' . ard($m['back']) . ($m['issues'] ? ' · <b>ملاحظات تلف:</b> ' . e(implode('؛ ', $m['issues'])) : '') : '<span class="pill">لم تُسلَّم</span>');
  $tg = ($c['state'] === 'ended' && $m['out'] !== '' && !$ro) ? '<form method="post" style="margin:0">' . $hid('c_held') . '<input type="hidden" name="c" value="' . e($c['id']) . '"><input type="hidden" name="eq" value="' . e($m['eq']) . '">' . ($m['held'] ? '<button class="gh sm">إلغاء العلامة</button>' : '<input type="hidden" name="on" value="1"><button class="s sm">العميل رافض يسلّم</button>') . '</form>' : '';
  echo '<tr><td>' . e(trim(($m['eq'] !== '' ? fl_code_tag($m['eq']) : '') . ' ' . $m['name'])) . '</td><td>' . $st . '</td><td>' . $tg . '</td></tr>'; } ?></table></div>
<h3 class="sub">المبالغ</h3><div class="tbl" style="box-shadow:none"><table><tr><th>البند</th><th>الموعد</th><th>المبلغ المتبقي</th></tr>
<?php foreach ($ES['invs'] as $iv) echo '<tr><td>فاتورة <a class="num" href="?p=inv&i=' . e($iv['id']) . '">' . e($iv['no']) . '</a></td><td>' . ard($iv['due']) . '</td><td class="num">' . qs_money($iv['rem']) . '</td></tr>';
foreach ($ES['inst']['due'] as $p) echo '<tr><td>دفعة «' . e($p['label']) . '»</td><td>' . ard($p['due']) . '</td><td class="num">' . qs_money($p['amt']) . '</td></tr>';
foreach (array_merge($ES['inst']['later'], $ES['inst']['nodate']) as $p) echo '<tr class="mu"><td>دفعة «' . e($p['label']) . '» <small>(بعد تاريخ الإنهاء)</small></td><td>' . ($p['due'] !== '' ? ard($p['due']) : '—') . '</td><td class="num">' . qs_money($p['amt']) . '</td></tr>';
if (!$ES['invs'] && !array_filter($ES['inst'])) echo '<tr><td colspan="3" class="mu">لا توجد مبالغ مفتوحة على العقد.</td></tr>'; ?>
<tr><th colspan="2">المستحق حتى تاريخ الإنهاء</th><th class="num"><?= qs_money($ES['due_total']) ?> ريال</th></tr></table></div>
<p class="mu" style="font-size:13px;margin:8px 0 12px">الدفعات التي يحل موعدها بعد الإنهاء تبقى مسجلة كما هي، وتقرر تحصيلها أو تسويتها مع العميل. يُحسب الإيجار حتى تستلم المعدة فعلياً بمحضر استلام.</p>
<p style="margin:0 0 12px"><b>القضية:</b> <?= $eCl !== '' ? ($c['state'] === 'ended' ? 'فُتح ملف على العميل ' : 'سيُفتح ملف على العميل ') . '<a href="?p=cl&amp;c=' . e($eCl) . '#legal">' . e(crm_clients()[$eCl]['name'] ?? '') . '</a> على مرحلة «إنذار»، وتكمّل منه.' : '<span class="mu">العقد غير مربوط بعميل في صفحة العملاء، فلن يُفتح ملف القضية تلقائياً. اربط الطلب بالعميل أولاً.</span>' ?></p>
<?php if ($c['state'] === 'active' && !$ro): ?><form method="post" class="form" style="align-items:end"> بسبب خلاف؟ سيصبح العقد «منتهياً بسبب خلاف» ولن يعود سارياً.')"><?= $hid('c_end') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>">
<label>تاريخ الإنهاء<input type="date" name="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></label><label class="w2">سبب الخلاف (اختياري)<input name="reason" maxlength="300" placeholder="مثال: تأخر سداد فاتورة نوفمبر بعد الإنذار"></label>
<label class="w2" style="flex-direction:row;align-items:center;gap:8px"><input type="checkbox" name="sure" value="1" required style="width:auto"> متأكد: سيصبح العقد «منتهياً بسبب خلاف» ولن يعود سارياً</label><div class="acts"><button class="s dg">إنهاء العقد بسبب خلاف</button></div></form><?php endif; ?></section>
<?php endif; ?>
<?php if ($cDel && in_array($c['state'], ['issued', 'uploaded', 'rejected'], true)): ?><section class="card"><h2>إلغاء العقد</h2><form method="post" class="form" style="align-items:end"><?= $hid('c_void') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><div class="acts"><button class="s dg">إلغاء العقد</button></div></form></section><?php endif; ?>
</main>
<?php else: $cnt = array_count_values(array_column($cs, 'state'));
  // old work (main admin only, read-only): listed with the contracts; edited on its own page
  $lgOn = sg_sees_money(); $QYc = []; $qyAct = 0; $lgC = []; $lgCl = []; $lgD = ['ctr' => [], 'pay' => []]; $today = date('Y-m-d');
  if ($lgOn) { require_once __DIR__ . '/../../api/legacy-lib.php'; $lgD = lg_all(); $lgC = $lgD['ctr']; uasort($lgC, fn($a, $b) => strcmp(($b['date'] ?: $b['from']) ?: $b['at'], ($a['date'] ?: $a['from']) ?: $a['at'])); $lgCl = crm_clients();
    require_once __DIR__ . '/../../api/qc-lib.php'; $QYd = qy_all(); foreach ((array)($QYd['ctr'] ?? []) as $qc) if (!empty($qc['refs'])) $QYc[] = $qc + ['M' => qc_money($QYd, $qc['refs'], $today), 'cid' => qy_cid($QYd, $qc['code'])];
    usort($QYc, fn($a, $b) => strnatcmp($b['no'], $a['no'])); $qyAct = count(array_filter($QYc, fn($c) => $c['M']['st'] !== 'done')); }
  $lgAct = $lgOn ? lg_active_n($lgD, $today) : 0; ?>
<header class="top"><div class="tt"><h1>العقود</h1><p>يصدر العقد من صفحة عرض السعر بعد موافقة العميل، ويتفعل بعد اعتماد النسخة الموقعة.</p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . ($ok($msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<div class="kpis" style="margin-bottom:14px"><div class="kpi"><span>بانتظار توقيع العميل</span><b class="num"><?= ($cnt['issued'] ?? 0) + ($cnt['rejected'] ?? 0) ?></b></div><div class="kpi"><span>بانتظار اعتمادك</span><b class="num"><?= $cnt['uploaded'] ?? 0 ?></b></div><div class="kpi"><span>عقود سارية</span><b class="num"><?= ($cnt['active'] ?? 0) + $lgAct + $qyAct ?></b><?= $lgAct || $qyAct ? '<small>منها ' . implode(' و', array_filter([$qyAct ? $qyAct . ' من قيود' : '', $lgAct ? $lgAct . ' مُدخل يدوياً' : ''])) . '</small>' : '' ?></div><?php if ($lgOn && ($cs || $lgC || $QYc)): $sumQ = array_sum(array_map(fn($c) => $c['M']['total'], $QYc)); $sumN = array_sum(array_map(fn($c) => $c['state'] === 'void' ? 0 : $c['T']['total'], $cs)); $sumL = array_sum(array_column($lgC, 'total')); ?><div class="kpi"><span>قيمة العقود</span><b class="num"><?= number_format($sumN + $sumL + $sumQ, 2) ?></b><small>ريال<?= $sumQ ? ' · منها ' . number_format($sumQ, 2) . ' من قيود' : '' ?><?= $sumL ? ' · ' . number_format($sumL, 2) . ' مُدخل يدوياً' : '' ?></small></div><?php endif; ?></div>
<?php if (!$cs && !$lgC && !$QYc): ?><div class="card empty">لا توجد عقود بعد. أول عقد يصدر من صفحة عرض السعر بعد موافقة العميل.</div><?php else: ?>
<div class="tbl"><table><tr><th>رقم العقد</th><th>العميل</th><th>عرض السعر</th><th>الإجمالي</th><th>التاريخ</th><th>الحالة</th></tr>
<?php foreach ($cs as $c) echo '<tr><td><a class="num" href="?p=ctr&c=' . e($c['id']) . '">' . e($c['no']) . '</a></td><td>' . e($c['req']['name'] ?? '') . '</td><td class="num">' . e($c['qno']) . '</td><td class="num">' . qs_money($c['T']['total']) . '</td><td>' . ard(substr($c['at'], 0, 10)) . '</td><td><span class="pill ' . SD_C_ST[$c['state']][1] . '">' . SD_C_ST[$c['state']][0] . '</span></td></tr>';
foreach ($lgC as $c) { $st = LG_CTR_ST[lg_ctr_state($c, $today)]; echo '<tr><td><a class="num" href="?p=lg&amp;c=' . e($c['cid']) . '">' . e($c['no'] !== '' ? $c['no'] : 'بدون رقم') . '</a></td><td>' . e($lgCl[$c['cid']]['name'] ?? '—') . '</td><td><span class="mu">' . e(mb_substr($c['eq'], 0, 40) ?: 'عقد مُدخل يدوياً') . '</span></td><td class="num">' . qs_money($c['total']) . '</td><td>' . ($c['date'] !== '' ? ard($c['date']) : ($c['from'] !== '' ? ard($c['from']) : '—')) . '</td><td><span class="pill ' . $st[1] . '">' . $st[0] . '</span></td></tr>'; }
foreach ($QYc as $c) echo '<tr><td><a class="num en" href="?p=lg&amp;c=' . e($c['cid']) . '#qct">' . e($c['no']) . '</a></td><td>' . e($lgCl[$c['cid']]['name'] ?? ($QYd['cus'][$c['code']]['name'] ?? '—')) . '</td><td><span class="mu">' . e(mb_substr($c['name'], 0, 50)) . '</span> <span class="pill plain">قيود</span></td><td class="num">' . qs_money($c['M']['total']) . '</td><td>' . ($c['refs'] ? ard(min(array_map(fn($r) => $QYd['inv'][$r]['date'] ?? '9999', $c['refs']))) : '—') . '</td><td><span class="pill ' . QC_ST[$c['M']['st']][1] . '">' . QC_ST[$c['M']['st']][0] . '</span></td></tr>'; ?></table></div><?php endif; ?>
</main>
<?php endif; ?>
