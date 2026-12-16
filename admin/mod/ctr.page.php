<?php
if (!defined('SIGMA_DATA')) exit;
$cs = sd_contracts(); $ro = sg_previewing(); $cOk = can('ctr', 'approve') && !$ro; $cEd = can('ctr', 'edit') && !$ro; $cDel = can('ctr', 'delete') && !$ro;
uasort($cs, fn($a, $b) => strcmp($b['at'], $a['at'])); $one = $cs[preg_replace('/[^a-f0-9]/', '', $_GET['c'] ?? '')] ?? null;
$ok = fn($m) => preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $m);
?>
<?php if ($one): $c = $one; $url = sd_contract_url($c['id']); $waTo = sigma_phone_wa($c['req']['phone'] ?? '');
 $waMsg = 'السلام عليكم ' . ($c['req']['name'] ?? '') . "،\nعقد تأجير سجما رقم " . $c['no'] . ' المرتبط بعرض السعر رقم ' . $c['qno'] . ":\n" . $url . "\nنرجو تنزيل العقد وختمه وتوقيعه ثم رفعه من نفس الرابط. وللتحقق من صحة العقد: " . SIGMA_SITE . '/verify'; ?>
<header class="top"><div class="tt"><a class="crumb" href="?p=ctr">→ العقود</a><h1>عقد <span class="num"><?= e($c['no']) ?></span></h1><p><span class="pill <?= SD_C_ST[$c['state']][1] ?>"><?= SD_C_ST[$c['state']][0] ?></span></p></div>
<?php if ($c['state'] !== 'void'): ?><a class="btn s" href="<?= e($url) ?>" target="_blank" rel="noopener">فتح العقد / حفظ PDF</a><?php if ($waTo && in_array($c['state'], ['issued', 'rejected'], true)): ?><a class="btn wa" href="https://wa.me/<?= e($waTo) ?>?text=<?= rawurlencode($waMsg) ?>" target="_blank" rel="noopener">أرسل رابط العقد على واتساب</a><?php endif; endif; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . ($ok($msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<section class="card"><h2>بيانات العقد</h2><dl class="facts" style="margin:0">
 <div><dt>العميل</dt><dd><?= e($c['req']['name'] ?: '—') ?><small class="en"><?= e($c['req']['phone'] ?? '') ?></small></dd></div>
 <div><dt>عرض السعر</dt><dd><a href="?q=<?= e($c['qid']) ?>#flow" class="num"><?= e($c['qno']) ?></a><small>النسخة <?= (int)$c['qv'] ?> · وافق <?= e($c['acc_name'] ?? '') ?> <?= ard(substr($c['acc_at'], 0, 10)) ?></small></dd></div>
 <div><dt>الإجمالي</dt><dd class="num"><?= qs_money($c['T']['total']) ?> ريال</dd></div>
 <div><dt>التسليم</dt><dd><?= $c['delivery'] ? ard($c['delivery']) : '—' ?><small><?= $c['lang'] === 'both' ? 'عربي وإنجليزي' : ($c['lang'] === 'en' ? 'إنجليزي' : 'عربي') ?> · بصمة <span class="en"><?= e(substr($c['hash'], 0, 12)) ?></span></small></dd></div>
</dl>
<?php if ($c['eqs']): ?><div class="tbl" style="box-shadow:none;margin-top:12px"><table><tr><th>الكود</th><th>المعدة</th><th>رقم الهيكل</th><th>الطقم</th></tr><?php foreach ($c['eqs'] as $r) echo '<tr><td class="en">' . e($r['eq']) . '</td><td>' . e($r['name']) . '</td><td class="en">' . e($r['chassis']) . '</td><td>' . e($r['crew'] ?: '—') . '</td></tr>'; ?></table></div><?php endif; ?></section>

<section class="card"><h2>النسخة الموقعة من العميل</h2>
<?php if (!$c['uploads']): ?><p class="mu">لم يرفع العميل النسخة المختومة والموقعة بعد. أرسل له رابط العقد.</p>
<?php else: ?><div class="tbl" style="box-shadow:none"><table><tr><th>#</th><th>الملف</th><th>وقت الرفع</th><th>رافع الملف</th><th>البصمة</th><th>المراجعة</th></tr>
<?php foreach ($c['uploads'] as $i => $u) echo '<tr><td class="num">' . ($i + 1) . '</td><td><a href="?file=ctr&c=' . e($c['id']) . '&u=' . $i . '">' . e($u['o']) . '</a> <span class="mu">' . files_size($u['size']) . '</span></td><td class="en">' . e(substr($u['at'], 0, 16)) . '</td><td>' . e($u['name']) . '</td><td class="en">' . e(substr($u['sha'], 0, 12)) . '</td><td>' . (isset($u['review']) ? ($u['review']['dec'] === 'approved' ? '<span class="pill ok">اعتُمد</span>' : '<span class="pill dg">رُفض</span> ' . e($u['review']['reason'])) : '<span class="pill pr">بانتظار المراجعة</span>') . '</td></tr>'; ?></table></div>
<p class="mu" style="font-size:13px">تأكيد الرفع برمز تحقق على واتساب أو الإيميل ينتظر اختيار مزود الإرسال (قرار من القسم 12). الرفع الآن مقفل برقم النسخة وبصمة الملف.</p>
<?php if ($c['state'] === 'uploaded' && $cOk): ?><div class="acts"><form method="post" style="display:inline"><?= $hid('c_review') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><input type="hidden" name="dec" value="approve"><button>اعتماد النسخة الموقعة وتفعيل العقد</button></form></div>
<form method="post" class="form" style="align-items:end;margin-top:10px"><?= $hid('c_review') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><input type="hidden" name="dec" value="reject"><label class="w2">سبب الرفض (يظهر للعميل)<input name="reason" required maxlength="300"></label><div class="acts"><button class="s dg">رفض النسخة</button></div></form><?php endif; ?>
<?php endif; ?></section>

<section class="card"><h2>محاضر الاستلام والتسليم</h2>
<?php if ($c['handover']): ?><div class="tbl" style="box-shadow:none"><table><tr><th>النوع</th><th>التاريخ</th><th>المعدة</th><th>عداد الساعات</th><th>الديزل</th><th>الحالة والملاحظات</th><th>بواسطة</th></tr>
<?php foreach ($c['handover'] as $h) echo '<tr><td>' . ($h['dir'] === 'out' ? 'تسليم للعميل' : 'استلام من العميل') . '</td><td>' . ard($h['date']) . '</td><td class="en">' . e($h['eq']) . '</td><td class="num">' . e($h['hours']) . '</td><td>' . e($h['diesel']) . '</td><td>' . e($h['cond']) . '</td><td>' . e($h['by']) . '</td></tr>'; ?></table></div><?php endif; ?>
<?php if ($c['state'] !== 'active'): ?><p class="mu">لا تسليم قبل اعتماد النسخة الموقعة والمختومة من العميل.</p>
<?php elseif ($cEd): ?><form method="post"><?= $hid('c_hand') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><div class="form w4">
<label>النوع<select name="dir"><option value="out">تسليم للعميل</option><option value="in">استلام من العميل</option></select></label><label>التاريخ<input type="date" name="date" value="<?= date('Y-m-d') ?>" required></label>
<label>المعدة<select name="eq"><?php foreach ($c['eqs'] ?: [['eq' => '', 'name' => 'كل المعدات']] as $r) echo '<option value="' . e($r['eq']) . '">' . e(trim($r['eq'] . ' ' . $r['name'])) . '</option>'; ?></select></label>
<label>عداد الساعات<input name="hours" inputmode="decimal" dir="ltr"></label><label>مستوى الديزل<input name="diesel" placeholder="مثال: ربع خزان"></label><label class="w2">الحالة والملاحظات<input name="cond" maxlength="400" placeholder="خدوش، نواقص، ملحقات مسلّمة"></label></div>
<div class="acts"><button>تسجيل المحضر</button></div></form><?php endif; ?></section>

<?php if ($cDel && $c['state'] !== 'void'): ?><section class="card"><h2>إلغاء العقد</h2><form method="post" class="form" style="align-items:end"><?= $hid('c_void') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><label class="w2">سبب الإلغاء (طلب رسمي)<input name="reason" required maxlength="300"></label><div class="acts"><button class="s dg">إلغاء العقد</button></div></form></section><?php endif; ?>
</main>
<?php else: $cnt = array_count_values(array_column($cs, 'state')); ?>
<header class="top"><div class="tt"><h1>العقود</h1><p>يصدر العقد من صفحة عرض السعر بعد موافقة العميل، ويتفعل بعد اعتماد النسخة الموقعة.</p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . ($ok($msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<div class="kpis" style="margin-bottom:14px"><div class="kpi"><span>بانتظار توقيع العميل</span><b class="num"><?= ($cnt['issued'] ?? 0) + ($cnt['rejected'] ?? 0) ?></b></div><div class="kpi"><span>بانتظار اعتمادك</span><b class="num"><?= $cnt['uploaded'] ?? 0 ?></b></div><div class="kpi"><span>عقود سارية</span><b class="num"><?= $cnt['active'] ?? 0 ?></b></div></div>
<?php if (!$cs): ?><div class="card empty">لا توجد عقود بعد. أول عقد يصدر من صفحة عرض السعر بعد موافقة العميل.</div><?php else: ?>
<div class="tbl"><table><tr><th>رقم العقد</th><th>العميل</th><th>عرض السعر</th><th>الإجمالي</th><th>التاريخ</th><th>الحالة</th></tr>
<?php foreach ($cs as $c) echo '<tr><td><a class="num" href="?p=ctr&c=' . e($c['id']) . '">' . e($c['no']) . '</a></td><td>' . e($c['req']['name'] ?? '') . '</td><td class="num">' . e($c['qno']) . '</td><td class="num">' . qs_money($c['T']['total']) . '</td><td>' . ard(substr($c['at'], 0, 10)) . '</td><td><span class="pill ' . SD_C_ST[$c['state']][1] . '">' . SD_C_ST[$c['state']][0] . '</span></td></tr>'; ?></table></div><?php endif; ?>
</main>
<?php endif; ?>
