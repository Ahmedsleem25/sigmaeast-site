<?php
// Monthly invoices: list with late alerts, the draft maker, and one invoice's detail.
if (!defined('SIGMA_DATA')) exit;
$IA = inv_all(); $ro = sg_previewing(); $iAdd = can('inv', 'add') && !$ro; $iEd = can('inv', 'edit') && !$ro; $iOk = can('inv', 'approve') && !$ro; $iDel = can('inv', 'delete') && !$ro;
$okm = fn($m) => preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $m);
$one = $IA[$GLOBALS['invOpen'] ?? preg_replace('/[^a-f0-9]/', '', $_GET['i'] ?? '')] ?? null; $today = date('Y-m-d');
$note = 'فاتورة داخلية وكشف حساب من سجما، وليست فاتورة إلكترونية معتمدة من هيئة الزكاة والضريبة والجمارك (فاتورة).';
?>
<?php if ($one): $I = $one; $paid = inv_paid_sum($I); $left = round($I['T']['total'] - $paid, 2); $unok = array_sum(array_column($I['ts'], 'n')) - array_sum(array_column($I['ts'], 'ok')); ?>
<header class="top"><div class="tt"><a class="crumb" href="?p=inv">→ الفواتير الشهرية</a><h1>فاتورة <?= $I['no'] ? '<span class="num">' . e($I['no']) . '</span>' : 'مسودة' ?> · <?= e(inv_plabel($I['month'])) ?></h1>
<p><span class="pill <?= INV_ST[$I['state']][1] ?>"><?= INV_ST[$I['state']][0] ?></span><?= inv_is_late($I) ? ' <span class="pill dg">متأخرة ' . inv_late_days($I) . ' يوم</span>' : '' ?></p></div>
<?php if ($I['state'] !== 'draft'): ?><a class="btn s" target="_blank" rel="noopener" href="?file=inv&i=<?= e($I['id']) ?>">طباعة / حفظ PDF</a><?php endif; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . ($okm($msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<section class="card"><dl class="facts" style="margin:0">
 <div><dt>العميل</dt><dd><?= e($I['client'] ?: '—') ?><small class="en"><?= e($I['phone']) ?></small></dd></div>
 <div><dt>العقد</dt><dd><a class="num" href="?p=ctr&c=<?= e($I['cid']) ?>"><?= e($I['cno']) ?></a><small>عرض <span class="en"><?= e($I['qno']) ?></span></small></dd></div>
 <div><dt>فترة الفاتورة</dt><dd><?= $I['days'] ? ard($I['from']) . ' ← ' . ard($I['to']) : '—' ?><small><?= (int)$I['days'] ?> يوم إيجار</small></dd></div>
 <div><dt>موعد السداد</dt><dd><?= ard($I['due']) ?><small>72 ساعة بعد نهاية الشهر</small></dd></div>
</dl></section>
<?php if ($unok > 0 && $I['state'] === 'draft'): ?><p class="msg e"><?= $unok ?> سطر في التايم شيت لهذا الشهر لم يُعتمد بعد. اعتمده قبل إصدار الفاتورة حتى تكون الكميات نهائية.</p><?php endif; ?>
<section class="card"><h2>البنود</h2><p class="mu" style="font-size:13px;margin-top:0">الأسعار من العقد ولا تتغير هنا. في المسودة تُصحح الكمية فقط مع سبب مكتوب.</p>
<form method="post"><?= $hid('inv_edit') ?><input type="hidden" name="i" value="<?= e($I['id']) ?>"><div class="tbl" style="box-shadow:none"><table><tr><th>البند</th><th>العدد</th><th>الكمية</th><th>الوحدة</th><th>السعر</th><th>المبلغ</th><th>أساس الحساب</th></tr>
<?php foreach ($I['lines'] as $k => $l) echo '<tr><td>' . e($l['label']) . '</td><td class="num">' . e(qs_num($l['qty'])) . '</td><td>' . ($I['state'] === 'draft' && $iEd ? '<input name="units[' . $k . ']" value="' . e(qs_num($l['units'])) . '" inputmode="decimal" dir="ltr" style="width:90px">' : '<span class="num">' . e(qs_num($l['units'])) . '</span>') . '</td><td>' . e($l['unit']) . '</td><td class="num">' . qs_money($l['price']) . '</td><td class="num">' . qs_money($l['qty'] * $l['units'] * $l['price']) . '</td><td class="mu" style="font-size:12.5px">' . e($l['basis']) . '</td></tr>'; ?>
<tr><td colspan="5">المجموع</td><td class="num"><?= qs_money($I['T']['sub']) ?></td><td></td></tr>
<?php if ($I['T']['disc'] > 0): ?><tr><td colspan="5">حصة هذه الفاتورة من خصم العقد</td><td class="num">−<?= qs_money($I['T']['disc']) ?></td><td></td></tr><?php endif; ?>
<?php if (!empty($I['T']['novat'])): ?><tr><td colspan="5">منها غير خاضع للضريبة</td><td class="num"><?= qs_money($I['T']['novat']) ?></td><td></td></tr><?php endif; ?><tr><td colspan="5">ضريبة القيمة المضافة <?= e(qs_num($I['T']['vat_pct'])) ?>٪</td><td class="num"><?= qs_money($I['T']['vat']) ?></td><td></td></tr>
<tr><th colspan="5">الإجمالي</th><th class="num"><?= qs_money($I['T']['total']) ?> ريال</th><th></th></tr></table></div>
<?php if ($I['state'] === 'draft' && $iEd): ?><div class="form" style="align-items:end;margin-top:10px"><label class="w2">سبب تعديل الكمية<input name="why" maxlength="200"></label><div class="acts"><button class="s">حفظ الكميات</button></div></div><?php endif; ?></form>
<?php if ($I['ts']): ?><p class="mu" style="font-size:13px">التايم شيت: <?= implode(' · ', array_map(fn($t) => e($t['code']) . ' ' . $t['days'] . ' يوم، ' . e(qs_num($t['hrs'])) . ' ساعة (' . $t['ok'] . ' من ' . $t['n'] . ' معتمد)', $I['ts'])) ?></p><?php endif; ?>
<?php foreach ($I['edits'] as $ed) echo '<p class="mu" style="font-size:12.5px;margin:4px 0">عدّل ' . e($ed['by']) . ' ' . e(substr($ed['at'], 0, 16)) . ': ' . e(implode('؛ ', $ed['chg'])) . ' · ' . e($ed['why']) . '</p>'; ?>
<p class="mu" style="font-size:12.5px"><?= e($note) ?></p></section>

<?php if ($I['state'] === 'draft' && $iOk): ?><section class="card"><h2>إصدار الفاتورة</h2>
<?php if ($today < inv_last_day($I['month'])): ?><p class="mu">تصدر فاتورة <?= e(inv_plabel($I['month'])) ?> من <?= ard(inv_last_day($I['month'])) ?>. حتى ذلك اليوم تبقى مسودة وتُحدّث من «إنشاء مسودة» مرة أخرى.</p>
<?php else: ?><form method="post"><?= $hid('inv_issue') ?><input type="hidden" name="i" value="<?= e($I['id']) ?>"><p class="mu" style="margin-top:0">بعد الإصدار يأخذ رقماً ولا تُعدّل بنوده. موعد السداد <?= ard($I['due']) ?>.</p><div class="acts"><button>إصدار الفاتورة</button></div></form><?php endif; ?></section><?php endif; ?>

<?php if ($I['state'] !== 'draft' && $I['state'] !== 'void'): ?><section class="card"><h2>السداد</h2>
<p>المحصّل <b class="num"><?= qs_money($paid) ?></b> من <span class="num"><?= qs_money($I['T']['total']) ?></span> ريال · المتبقي <b class="num"><?= qs_money($left) ?></b></p>
<?php if ($I['pays'] || $I['refunds']): ?><div class="tbl" style="box-shadow:none"><table><tr><th>النوع</th><th>التاريخ</th><th>المبلغ</th><th>مرجع / سبب</th><th>سجّله</th></tr>
<?php foreach ($I['pays'] as $p) echo '<tr><td>سداد</td><td>' . ard($p['date']) . '</td><td class="num">' . qs_money($p['amount']) . '</td><td>' . e($p['ref'] ?: '—') . '</td><td>' . e($p['by']) . '</td></tr>';
foreach ($I['refunds'] as $p) echo '<tr><td><span class="pill dg">رد</span></td><td>' . ard($p['date']) . '</td><td class="num">−' . qs_money($p['amount']) . '</td><td>' . e($p['why']) . '</td><td>' . e($p['by']) . '</td></tr>'; ?></table></div><?php endif; ?>
<?php if ($left > 0 && $iEd): ?><form method="post" class="form" style="align-items:end;margin-top:10px"><?= $hid('inv_pay') ?><input type="hidden" name="i" value="<?= e($I['id']) ?>">
<label>المبلغ<input name="amount" inputmode="decimal" dir="ltr" value="<?= e($left) ?>" required></label><label>تاريخ السداد<input type="date" name="date" max="<?= $today ?>" value="<?= $today ?>" required></label><label>مرجع التحويل<input name="ref" maxlength="80"></label><div class="acts"><button>تسجيل السداد</button></div></form><?php endif; ?>
<?php if ($paid > 0 && $iOk): ?><details style="margin-top:10px"><summary class="btn s sm" style="display:inline-flex">تسجيل رد مبلغ</summary><form method="post" class="form" style="align-items:end;margin-top:10px"><?= $hid('inv_refund') ?><input type="hidden" name="i" value="<?= e($I['id']) ?>">
<label>المبلغ<input name="amount" inputmode="decimal" dir="ltr" required></label><label>التاريخ<input type="date" name="date" max="<?= $today ?>" value="<?= $today ?>" required></label><label class="w2">السبب<input name="why" maxlength="200" required></label><div class="acts"><button class="s dg">تسجيل الرد</button></div></form></details><?php endif; ?>
</section><?php endif; ?>
<?php if (sg_is_admin() && !sg_previewing() && !in_array($I['state'], ['draft', 'void'], true)): $vpc = $I['T']['vat_pct'] ?? 0; ?>
<section class="card" id="invfix"><h2>تعديل الفاتورة <span class="mu">للأدمن الرئيسي · بسبب مكتوب</span></h2>
<details<?= !empty($_POST['act']) && $_POST['act'] === 'inv_fix' ? ' open' : '' ?>><summary class="btn s sm" style="display:inline-flex">فتح التعديل</summary>
<form method="post" style="margin-top:12px"><?= $hid('inv_fix') ?><input type="hidden" name="i" value="<?= e($I['id']) ?>"><div class="form w4">
<label>رقم الفاتورة<input name="no" required maxlength="30" dir="ltr" class="en" value="<?= e($I['no']) ?>"></label><label>تاريخ الإصدار<input type="date" name="issued" required value="<?= e(substr($I['issued_at'] ?? '', 0, 10)) ?>"></label>
<label>تاريخ الاستحقاق<input type="date" name="due" required value="<?= e($I['due']) ?>"></label><label>نسبة الضريبة %<input name="vat_pct" inputmode="decimal" dir="ltr" value="<?= e(qs_num($vpc)) ?>"></label></div>
<div class="tbl" style="box-shadow:none;margin-top:10px"><table><tr><th>البند</th><th>الكمية</th><th>السعر (ريال)</th><th>من غير ضريبة</th></tr>
<?php foreach ($I['lines'] as $k => $l) echo '<tr><td>' . e($l['label']) . '</td><td><input name="units[' . $k . ']" inputmode="decimal" dir="ltr" style="width:110px" value="' . e(qs_num($l['units'])) . '"></td><td><input name="price[' . $k . ']" inputmode="decimal" dir="ltr" style="width:130px" value="' . e(number_format((float)$l['price'], 2, '.', '')) . '"></td><td><input type="checkbox" name="novat[' . $k . ']" value="1"' . (!empty($l['novat']) ? ' checked' : '') . ' aria-label="هذا البند دون ضريبة"></td></tr>'; ?>
</table></div><div class="form w4" style="margin-top:10px"><label class="w2">سبب التعديل<input name="why" required minlength="3" maxlength="200"></label></div>
<p class="acts" style="margin:12px 0 0"><button>حفظ التعديل</button></p></form></details>
</section><?php endif; ?>

<?php if ($I['state'] === 'void'): ?><p class="msg e">أُلغيت بواسطة <?= e($I['void']['by']) ?> في <?= e(substr($I['void']['at'], 0, 16)) ?>: <?= e($I['void']['why']) ?></p>
<?php elseif ($iDel && $paid <= 0): ?><section class="card"><h2>إلغاء الفاتورة</h2><form method="post" class="form" style="align-items:end"><?= $hid('inv_void') ?><input type="hidden" name="i" value="<?= e($I['id']) ?>"><label class="w2">سبب الإلغاء<input name="why" required maxlength="200"></label><div class="acts"><button class="s dg">إلغاء الفاتورة</button></div></form></section><?php endif; ?>
</main>
<?php else: $act_c = array_filter(sd_contracts(), fn($c) => in_array($c['state'], ['active', 'ended'], true)); $late = array_filter($IA, fn($i) => inv_is_late($i));
 $lateSum = array_sum(array_map(fn($i) => $i['T']['total'] - inv_paid_sum($i), $late)); ?>
<header class="top"><div class="tt"><h1>الفواتير الشهرية</h1><p>تُبنى الفاتورة من بنود العقد الساري وأيام التايم شيت ومحاضر التسليم، وتُستحق بعد 72 ساعة من نهاية الشهر، أو من نهاية الأسبوع لعقود طقم الأسفلت.</p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . ($okm($msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php if ($late): ?><p class="msg e"><?= count($late) ?> فاتورة متأخرة عن موعد السداد، المتبقي عليها <?= qs_money($lateSum) ?> ريال.</p><?php endif; ?>
<?php if ($iAdd): ?><section class="card" id="mk"><h2>إنشاء مسودة فاتورة</h2>
<?php if (!$act_c): ?><p class="mu">لا يوجد عقد ساري. الفاتورة تُنشأ من عقد اعتُمدت نسخته الموقعة.</p>
<?php else: ?><form method="post" class="form" style="align-items:end"><?= $hid('inv_make') ?><label class="w2">العقد<select name="c" required><?php foreach ($act_c as $c) echo '<option value="' . e($c['id']) . '">' . e($c['no'] . ' · ' . ($c['req']['name'] ?? '')) . '</option>'; ?></select></label>
<label>الشهر<input type="month" name="m" value="<?= date('Y-m') ?>" max="<?= date('Y-m') ?>"></label><label>أول يوم في الأسبوع (عقود طقم الأسفلت)<input type="date" name="w" max="<?= date('Y-m-d') ?>"></label><div class="acts"><button>إنشاء المسودة</button></div></form>
<p class="mu" style="font-size:13px"><b>تصدر الفاتورة من تايم شيت معتمد مربوط بالعقد فقط.</b> إذا كان للعقد سجل في الفترة ما زال مسودة أو مرسلاً أو مرفوضاً، فلن تُنشأ المسودة حتى يُعتمد.</p>
<p class="mu" style="font-size:13px">العقد الذي فيه طقم أسفلت يُفوتر أسبوعياً (7 أيام من اليوم الذي تختاره) لأن دفعه كل أسبوع على الأكثر، وباقي العقود شهرياً. بنود الشهر الجزئي تُحسب بنسبة الأيام وتظهر «تقديري» حتى تُعتمد شروط الدفع (قرار من القسم 12).</p><?php endif; ?></section><?php endif; ?>
<?php if (!$IA): ?><section class="card"><p class="mu">لا توجد فواتير بعد.</p></section>
<?php else: ?><div class="tbl"><table><tr><th>الفاتورة</th><th>الفترة</th><th>العقد</th><th>العميل</th><th>الإجمالي</th><th>المتبقي</th><th>الاستحقاق</th><th>الحالة</th></tr>
<?php foreach ($IA as $i) echo '<tr><td><a href="?p=inv&i=' . e($i['id']) . '" class="num">' . e($i['no'] ?: 'مسودة') . '</a></td><td>' . e(inv_plabel($i['month'])) . '</td><td class="num">' . e($i['cno']) . '</td><td>' . e($i['client']) . '</td><td class="num">' . qs_money($i['T']['total']) . '</td><td class="num">' . ($i['state'] === 'void' ? '—' : qs_money($i['T']['total'] - inv_paid_sum($i))) . '</td><td>' . ard($i['due']) . (inv_is_late($i) ? '<span class="l2" style="color:var(--dg,#b00)">متأخرة ' . inv_late_days($i) . ' يوم</span>' : '') . '</td><td><span class="pill ' . INV_ST[$i['state']][1] . '">' . INV_ST[$i['state']][0] . '</span></td></tr>'; ?></table></div><?php endif; ?>
<p class="mu" style="font-size:12.5px"><?= e($note) ?></p>
</main>
<?php endif; ?>
