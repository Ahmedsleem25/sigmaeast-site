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

<section class="card" id="ho"><h2>محاضر الاستلام والتسليم</h2>
<?php $hos = ho_list($c); if ($hos): ?><div class="tbl" style="box-shadow:none"><table><tr><th>المحضر</th><th>النوع</th><th>التاريخ</th><th>المعدة</th><th>العداد</th><th>الديزل</th><th>الحالة</th><th>توقيع العميل</th><th></th></tr>
<?php foreach ($hos as $h): $iss = array_filter($h['chk'], fn($x) => $x[0] === 'issue'); ?>
<tr><td class="num"><?= e($h['no'] ?: '—') ?></td><td><?= HO_DIR[$h['dir']] ?></td><td><?= ard($h['date']) ?><?= $h['time'] ? '<span class="l2 en">' . e($h['time']) . '</span>' : '' ?></td><td class="en"><?= e($h['eq'] ?: '—') ?></td>
<td class="num"><?= e($h['hours']) ?><?= isset($h['used']) && $h['used'] !== null ? '<span class="l2">عمل ' . e(qs_num($h['used'])) . ' ساعة</span>' : '' ?></td><td><?= e(ho_diesel_label($h['diesel'])) ?></td>
<td><?= $h['issues'] ? '<span class="pill dg">ملاحظات جديدة ' . count($h['issues']) . '</span><span class="l2">' . e(implode('؛ ', $h['issues'])) . '</span>' : ($iss ? '<span class="pill wr">' . count($iss) . ' ملاحظة</span>' : ($h['chk'] ? '<span class="pill ok">سليمة</span>' : e($h['cond']))) ?></td>
<td><?php if (!empty($h['signed'])): ?><a href="?file=hos&c=<?= e($c['id']) ?>&h=<?= e($h['id']) ?>">النسخة الموقعة</a><span class="l2 en"><?= e(substr($h['signed']['sha'], 0, 12)) ?></span>
<?php elseif ($cEd && !str_starts_with($h['id'], 'old')): ?><form method="post" enctype="multipart/form-data" style="display:flex;gap:6px;align-items:center"><?= $hid('c_hand_sign') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><input type="hidden" name="h" value="<?= e($h['id']) ?>"><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required style="max-width:170px"><button class="s sm">رفع</button></form>
<?php else: ?><span class="mu">لم تُرفع</span><?php endif; ?></td>
<td class="act"><?php if (!str_starts_with($h['id'], 'old')): ?><a class="btn s sm" target="_blank" rel="noopener" href="?file=ho&c=<?= e($c['id']) ?>&h=<?= e($h['id']) ?>">طباعة</a><?php endif; ?><?php foreach ($h['photos'] as $pi => $_) echo ' <a href="?file=hop&c=' . e($c['id']) . '&h=' . e($h['id']) . '&i=' . $pi . '" target="_blank" rel="noopener">صورة ' . ($pi + 1) . '</a>'; ?></td></tr>
<?php endforeach; ?></table></div><?php endif; ?>
<?php if ($c['state'] !== 'active'): ?><p class="mu">لا تسليم قبل اعتماد النسخة الموقعة والمختومة من العميل.</p>
<?php elseif ($cEd): $outNow = array_filter(array_column($c['eqs'] ?: [['eq' => '']], 'eq'), fn($k) => ho_open_out($c, $k)); ?>
<details<?= $hos ? '' : ' open' ?>><summary class="btn s sm" style="display:inline-flex">+ محضر جديد</summary>
<form method="post" enctype="multipart/form-data" style="margin-top:12px"><?= $hid('c_hand') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><div class="form w4">
<label>النوع<select name="dir"><option value="out">تسليم للعميل</option><option value="in"<?= $outNow ? ' selected' : '' ?>>استلام من العميل</option></select></label>
<label>التاريخ<input type="date" name="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></label><label>الوقت<input type="time" name="time" value="<?= date('H:i') ?>"></label>
<label>المعدة<select name="eq"><?php foreach ($c['eqs'] ?: [['eq' => '', 'name' => 'كل المعدات', 'chassis' => '']] as $r) echo '<option value="' . e($r['eq']) . '">' . e(trim($r['eq'] . ' ' . $r['name'] . (!empty($r['chassis']) ? ' · هيكل ' . $r['chassis'] : ''))) . (in_array($r['eq'], $outNow, true) ? ' (لدى العميل)' : '') . '</option>'; ?></select></label>
<label>عداد الساعات<input name="hours" inputmode="decimal" dir="ltr" required></label><label>مستوى الديزل<select name="diesel" required><option value="">اختر</option><?php foreach (HO_DIESEL as $k => $l) echo '<option value="' . $k . '">' . $l . '</option>'; ?></select></label>
<label>اسم المستلم أو المسلّم من طرف العميل<input name="rcv" required maxlength="80"></label><label>صفته<input name="rcv_role" maxlength="60" placeholder="مهندس الموقع، مشرف…"></label></div>
<div class="tbl" style="box-shadow:none;margin-top:10px"><table><tr><th>البند</th><th>الحالة</th><th>الملاحظة (مطلوبة لو عليه ملاحظة)</th></tr>
<?php foreach (HO_CHK as $k => $l) echo '<tr><td>' . $l . '</td><td><select name="chk[' . $k . ']"><option value="ok">سليم</option><option value="issue">عليه ملاحظة</option></select></td><td><input name="chn[' . $k . ']" maxlength="160"></td></tr>'; ?></table></div>
<div class="form w4" style="margin-top:10px"><label class="w2">ملاحظات عامة<input name="cond" maxlength="400" placeholder="نواقص، ملحقات مسلّمة، أي اتفاق في الموقع"></label>
<label class="w2">صور عند الحاجة فقط (حتى <?= HO_PH_MAX ?>)<input type="file" name="ph[]" accept=".jpg,.jpeg,.png,.webp" multiple></label></div>
<p class="mu" style="font-size:13px;margin:8px 0">العميل يوقّع المحضر المطبوع بنفسه. بعد التسجيل اطبع المحضر، ثم ارفع النسخة الموقعة من الجدول.</p>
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
 <label class="w2">سبب التعديل<input name="why" maxlength="300"></label>
 <div class="acts"><button class="s">حفظ التعديل</button></div></form>
<?php else: ?><p class="mu" style="margin:0">العقد <?= e(SD_C_ST[$c['state']][0]) ?>، فما ينفعش يتعدّل. لو فيه غلط: ألغِ العقد وأصدر عقد جديد من عرض السعر، أو احذفه لو كان تجربة.</p><?php endif; ?>
</section>
<?php require_once __DIR__ . '/purge.part.php'; echo $pgBox('c', $c['id'], $c['no'], '?p=ctr&c=' . $c['id'] . '#cdel'); ?>
<?php endif; ?>
<?php if ($cDel && $c['state'] !== 'void'): ?><section class="card"><h2>إلغاء العقد</h2><form method="post" class="form" style="align-items:end"><?= $hid('c_void') ?><input type="hidden" name="c" value="<?= e($c['id']) ?>"><label class="w2">سبب الإلغاء (طلب رسمي)<input name="reason" required maxlength="300"></label><div class="acts"><button class="s dg">إلغاء العقد</button></div></form></section><?php endif; ?>
</main>
<?php else: $cnt = array_count_values(array_column($cs, 'state'));
  // old work (main admin only, read-only): listed with the contracts; edited on its own page
  $lgOn = sg_is_admin(); $QYc = []; $qyAct = 0; $lgC = []; $lgCl = []; $lgD = ['ctr' => [], 'pay' => []]; $today = date('Y-m-d');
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
