<?php
if (!defined('SIGMA_DATA')) exit;
$eq = fl_eq(); $dr = fl_drivers(); $crews = fl_crews(); $all = ts_all(); $links = ts_links(); $today = date('Y-m-d'); $ro = sg_previewing();
uasort($eq, fn($a, $b) => strcmp($a['code'], $b['code'])); uasort($dr, fn($a, $b) => strcmp($a['code'], $b['code']));
$cAdd = can('ts', 'add') && !$ro; $cEd = can('ts', 'edit') && !$ro; $cDel = can('ts', 'delete') && !$ro; $cOk = can('ts', 'approve') && !$ro;
$myDrv = ts_my_driver(); // null = not a driver account; '' = driver account with no matching driver record
$v = in_array($_GET['v'] ?? '', ['month', 'grid', 'links', 'blank'], true) ? $_GET['v'] : 'day';
$d = ts_date($_GET['d'] ?? '') ?: $today; $ym = preg_match('/^\d{4}-\d{2}$/', $_GET['m'] ?? '') ? $_GET['m'] : substr($d, 0, 7);
$fDrv = preg_replace('/[^a-f0-9]/', '', $_GET['drv'] ?? ''); $fEq = preg_replace('/[^a-f0-9]/', '', $_GET['eq'] ?? '');
if ($myDrv !== null) { $v = $v === 'links' ? 'links' : 'month'; $fDrv = $myDrv; $fEq = ''; $cAdd = $cEd = $cDel = $cOk = false; }
$AR_M = ['', 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
$mLabel = fn($m) => $AR_M[(int)substr($m, 5, 2)] . ' ' . substr($m, 0, 4);
$eqName = fn($id) => isset($eq[$id]) ? fl_no($eq[$id]) . ' · ' . $eq[$id]['name'] : 'معدة محذوفة';
$drName = fn($id) => $id === '' ? '—' : ($dr[$id]['name'] ?? 'سائق محذوف');
$ctrs = sd_contracts();
$eqOpts = function ($sel = '') use ($eq) { $h = '<option value="">اختر المعدة بكودها</option>'; foreach ($eq as $e) if (($e['status'] ?? '') !== 'retired') $h .= '<option value="' . e($e['id']) . '" data-k="' . e($e['kind']) . '"' . ($sel === $e['id'] ? ' selected' : '') . '>' . e(fl_no($e) . ' · ' . $e['name'] . ($e['chassis'] ? ' · ' . $e['chassis'] : '')) . '</option>'; return $h; };
$drOpts = function ($sel = 'auto', $withAuto = true) use ($dr) { $h = ($withAuto ? '<option value="auto"' . ($sel === 'auto' ? ' selected' : '') . '>السائق المرتبط بالمعدة</option>' : '') . '<option value="none"' . ($sel === 'none' ? ' selected' : '') . '>بدون سائق (مشغّل العميل أو بلا مشغّل)</option>';
  foreach ($dr as $x) if ($x['status'] !== 'off' || $x['id'] === $sel) $h .= '<option value="' . e($x['id']) . '"' . ($sel === $x['id'] ? ' selected' : '') . '>' . e($x['code'] . ' · ' . $x['name']) . '</option>'; return $h; };
$shOpts = function ($sel = '') { $h = ''; foreach (TS_SHIFTS as $k => $l) $h .= '<option value="' . $k . '"' . ($sel === $k ? ' selected' : '') . '>' . $l . '</option>'; return $h; };
$attTxt = function ($r) { $o = []; foreach ($r['att'] ?? [] as $k => $h) $o[] = TS_ATT[$k] . ' ' . ts_fmt($h); if (!empty($r['wait'])) $o[] = 'انتظار ' . ts_fmt($r['wait']); if (!empty($r['down'])) $o[] = 'توقف ' . ts_fmt($r['down']); return $o ? '<br><small class="mu">' . implode(' · ', $o) . ' س</small>' : ''; };
$wdIn = fn($r = []) => '<label>منها انتظار (ساعة)<input name="wait" inputmode="decimal" placeholder="0" value="' . e(!empty($r['wait']) ? ts_fmt($r['wait']) : '') . '"></label><label>منها توقف (ساعة)<input name="down" inputmode="decimal" placeholder="0" value="' . e(!empty($r['down']) ? ts_fmt($r['down']) : '') . '"></label>';
$std = ts_std();
$where = function ($r) use ($ctrs) { $c = $r['ctr'] !== '' ? ($ctrs[$r['ctr']]['no'] ?? '') : ''; return e($r['site'] ?: '—') . ($c ? '<br><small class="mu en">' . e($c) . '</small>' : ''); };
$tabs = function ($cur) use ($d, $ym, $myDrv) { $T = $myDrv !== null ? ['month' => 'تايم شيتي', 'links' => 'معدتي'] : ['day' => 'اليوم', 'grid' => 'شهر كل سائق', 'month' => 'مجموع الشهر', 'links' => 'ربط السائقين بالمعدات'];
  $h = '<nav class="tabs" aria-label="عرض التايم شيت">'; foreach ($T as $k => $l) $h .= '<a href="?p=ts&v=' . $k . '&d=' . $d . '&m=' . $ym . '"' . ($k === $cur ? ' aria-current="page"' : '') . '>' . $l . '</a>'; return $h . '</nav>'; };
if ($v === 'blank') { include __DIR__ . '/tsb.part.php'; return; }
?>
<header class="top"><div class="tt"><h1>التايم شيت</h1><p>ساعات كل معدة يومياً، مع سائقها إن وُجد. مجموع اليوم والشهر يُحسب تلقائياً، والتعارض في نفس الوقت ممنوع.</p></div><?php if ($cAdd && $v === 'day') echo '<a class="btn" href="#add">تسجيل اليوم</a>'; ?><?php if ($myDrv === null) echo '<a class="btn gh" href="?p=ts&amp;v=blank&amp;m=' . e($ym) . ($fEq !== '' ? '&amp;eq=' . e($fEq) : '') . '">طباعة تايم شيت فارغ</a>'; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<div class="bar"><?= $tabs($v) ?></div>
<?php if ($myDrv === ''): ?><section class="card"><p class="empty">حسابك غير مربوط بسجل سائق بعد. يربطه المشرف بنفس رقم جوالك في صفحة السائقين.</p></section></main><?php return; endif; ?>
<?php if (!$eq): ?><section class="card"><p class="empty">أضف المعدات أولاً من صفحة المعدات، ثم سجّل ساعاتها هنا.</p></section></main><?php return; endif; ?>

<?php if ($v === 'day'):
  $day = array_filter($all, fn($r) => $r['date'] === $d); uasort($day, fn($a, $b) => strcmp(($eq[$a['eq']]['code'] ?? '') . $a['from'], ($eq[$b['eq']]['code'] ?? '') . $b['from']));
  $dayH = array_sum(array_column($day, 'hrs')); $pend = count(array_filter($day, fn($r) => in_array(ts_state($r), ['draft', 'sent'], true)));
  $dst = []; foreach ($day as $r) { $k = ts_state($r); $dst[$k] = ($dst[$k] ?? 0) + 1; } $toSend = ($dst['draft'] ?? 0) + ($dst['rej'] ?? 0); ?>
<section class="card"><div class="bar" style="justify-content:space-between;margin-bottom:12px">
 <div class="bar"><a class="btn gh sm" href="?p=ts&d=<?= date('Y-m-d', strtotime($d . ' -1 day')) ?>" aria-label="اليوم السابق">›</a>
 <form method="get" class="bar" style="margin:0"><input type="hidden" name="p" value="ts"><input type="date" name="d" value="<?= $d ?>" max="<?= $today ?>" onchange="this.form.submit()" aria-label="التاريخ"></form>
 <a class="btn gh sm" href="?p=ts&d=<?= date('Y-m-d', strtotime($d . ' +1 day')) ?>" aria-label="اليوم التالي">‹</a><?= $d === $today ? ' <span class="pill plain">اليوم</span>' : '' ?></div>
 <?php if ($cAdd): ?><form method="post" style="margin:0"><?= $hid('ts_copy') ?><input type="hidden" name="date" value="<?= $d ?>"><button class="btn gh" title="ينسخ سجلات <?= date('Y-m-d', strtotime($d . ' -1 day')) ?> إلى هذا اليوم دون تكرار ما هو مسجل">نسخ اليوم السابق</button></form><?php endif; ?></div>
<div class="kpis" style="margin-bottom:14px"><div class="kpi"><span>مجموع ساعات اليوم</span><b class="num"><?= ts_fmt($dayH) ?></b></div><div class="kpi"><span>معدات اشتغلت</span><b><?= count(array_unique(array_column($day, 'eq'))) ?></b></div><div class="kpi"><span>مسودة</span><b><?= $dst['draft'] ?? 0 ?></b></div><div class="kpi"><span>مرسل للاعتماد</span><b><?= $dst['sent'] ?? 0 ?></b></div><div class="kpi"><span>معتمد</span><b><?= $dst['ok'] ?? 0 ?></b></div><div class="kpi"><span>مرفوض</span><b<?= !empty($dst['rej']) ? ' class="dgt"' : '' ?>><?= $dst['rej'] ?? 0 ?></b></div></div>
<?php if (!$day) echo '<p class="empty">لا توجد سجلات لهذا اليوم. سجّل من النموذج تحت، أو انسخ اليوم السابق.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>المعدة</th><th>السائق / المشغّل</th><th>من – إلى</th><th>الساعات</th><th>الموقع / العقد</th><th>الحالة</th><th></th></tr></thead><tbody>
<?php foreach ($day as $r): $lock = !empty($r['approved']); ?>
<tr><td><span class="en"><?= e($eq[$r['eq']]['code'] ?? '') ?></span> <span class="mu"><?= e($eq[$r['eq']]['name'] ?? '') ?></span></td>
<td><?= $r['drv'] ? e($drName($r['drv'])) : '<span class="mu">بدون سائق</span>' ?><?= $r['shift'] ? '<br><small class="mu">' . TS_SHIFTS[$r['shift']] . '</small>' : '' ?></td>
<td class="num"><?= e($r['from'] . ' – ' . $r['to']) ?></td><td><b class="num"><?= ts_fmt($r['hrs']) ?></b><?= $attTxt($r) ?></td><td><?= $where($r) ?></td>
<td><?= ts_pill($r) ?></td>
<td class="acts"><?php if (!$lock && $cEd): ?><details style="display:inline-block"><summary class="btn gh sm">تعديل</summary><form method="post" class="form w4" style="margin-top:8px;min-width:320px"><?= $hid('ts_edit') ?><input type="hidden" name="id" value="<?= e($r['id']) ?>">
<label>المعدة<select name="eq" required><?= $eqOpts($r['eq']) ?></select></label><label>السائق<select name="drv"><?= $drOpts($r['drv'] ?: 'none') ?></select></label>
<label>من<input type="time" name="from" value="<?= e($r['from']) ?>" required></label><label>إلى<input type="time" name="to" value="<?= e($r['to']) ?>" required></label>
<label>الوردية<select name="shift"><?= $shOpts($r['shift']) ?></select></label><label>الموقع<input name="site" value="<?= e($r['site']) ?>" maxlength="120"></label><?= $wdIn($r) ?>
<?php if (($eq[$r['eq']]['kind'] ?? '') === 'excavator') foreach (TS_ATT as $k => $l) echo '<label>ساعات ' . $l . '<input name="att_' . $k . '" inputmode="decimal" value="' . e(isset($r['att'][$k]) ? ts_fmt($r['att'][$k]) : '') . '"></label>'; ?>
<p class="acts" style="margin:0"><button class="btn sm">حفظ</button></p></form></details> <?php endif;
if (!$lock && $cDel): ?><details style="display:inline-block"><summary class="btn gh sm dg">حذف</summary><form method="post" class="bar" style="margin-top:6px"><?= $hid('ts_del') ?><input type="hidden" name="id" value="<?= e($r['id']) ?>"><button class="btn sm dg">تأكيد</button></form></details> <?php endif;
if (!$lock && $cOk): ?><details style="display:inline-block"><summary class="btn gh sm dg">رفض</summary><form method="post" class="bar" style="margin-top:6px"><?= $hid('ts_reject') ?><input type="hidden" name="id" value="<?= e($r['id']) ?>"><input name="why" maxlength="200" placeholder="سبب الرفض (اختياري)"><button class="btn sm dg">تأكيد الرفض</button></form></details> <?php endif;
if ($lock && $cOk): ?><form method="post" style="display:inline"><?= $hid('ts_unapprove') ?><input type="hidden" name="id" value="<?= e($r['id']) ?>"><button class="btn gh sm">إلغاء الاعتماد</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></tbody><tfoot><tr><td colspan="3"><b>مجموع اليوم</b></td><td><b class="num"><?= ts_fmt($dayH) ?></b></td><td colspan="3"></td></tr></tfoot></table></div>
<div class="bar" style="margin-top:12px"><?php if ($cAdd && $toSend): ?><form method="post" style="margin:0"><?= $hid('ts_send') ?><input type="hidden" name="date" value="<?= $d ?>"><button class="btn gh">إرسال سجلات اليوم للاعتماد (<?= $toSend ?>)</button></form><?php endif; ?>
<?php if ($cOk && $pend): ?><form method="post" style="margin:0"><?= $hid('ts_approve') ?><input type="hidden" name="date" value="<?= $d ?>"><button class="btn gh">اعتماد سجلات هذا اليوم (<?= $pend ?>)</button></form><?php endif; ?></div>
<p class="mu" style="font-size:13px;margin-bottom:0">تُرسل المسودة للاعتماد، ويعتمدها المعتمِد أو يرفضها بسبب. المرفوض يُعدّل ويُرسل مرة أخرى، والمعتمد فقط هو الذي تصدر منه الفاتورة.</p><?php } ?>
</section>

<?php if ($cAdd): ?>
<section class="card" id="add"><h2>تسجيل اليوم</h2>
<form method="post" data-tsq><?= $hid('ts_add') ?>
<div class="form w4"><label>التاريخ<input type="date" name="date" value="<?= $d ?>" max="<?= $today ?>" required></label>
<label>المعدة<select name="eq" required data-eqsel><?= $eqOpts() ?></select></label>
<label>السائق / المشغّل<select name="drv"><?= $drOpts() ?></select></label>
<label>الوردية<select name="shift"><?= $shOpts() ?></select></label>
<label>من الساعة<input type="time" name="from" value="07:00" required></label><label>إلى الساعة<input type="time" name="to" value="17:00" required></label>
<label>العقد / الموقع<input name="site" maxlength="120" placeholder="يُملأ من حجز المعدة تلقائياً"></label>
<label>مجموع اليوم<output data-tot class="num" style="font-weight:700;font-size:18px;padding:8px 0">10</output></label>
<?= $wdIn() ?>
<?php foreach (TS_ATT as $k => $l) echo '<label data-att hidden>ساعات ' . $l . ' (للبوكلين)<input name="att_' . $k . '" inputmode="decimal" placeholder="0"></label>'; ?>
<label class="w2">ملاحظة<input name="note" maxlength="200"></label></div>
<p class="mu" style="margin:10px 0 0">«السائق المرتبط بالمعدة» يأخذ السائق من جدول الربط في هذا الوقت، وإن لم يوجد تُسجل الساعات على المعدة وحدها. وقت نهاية قبل البداية يعني أن الوردية عبرت منتصف الليل. الانتظار والتوقف جزء من وقت من–إلى، والباقي ساعات تشغيل.</p>
<p class="acts" style="margin:12px 0 0"><button>تسجيل اليوم</button></p></form></section>

<section class="card"><details><summary><h2 style="display:inline">إدخال جماعي</h2> <span class="mu">وقت وموقع موحدان لعدة معدات بزر واحد</span></summary>
<form method="post" style="margin-top:12px"><?= $hid('ts_bulk') ?>
<div class="form w4"><label>التاريخ<input type="date" name="date" value="<?= $d ?>" max="<?= $today ?>" required></label><label>من الساعة<input type="time" name="from" value="07:00" required></label>
<label>إلى الساعة<input type="time" name="to" value="17:00" required></label><label>الوردية<select name="shift"><?= $shOpts() ?></select></label>
<label class="w2">العقد / الموقع الموحد<input name="site" maxlength="120" placeholder="اتركه فارغاً ليؤخذ من حجز كل معدة"></label></div>
<div class="tbl" style="margin-top:12px"><table><thead><tr><th style="width:40px"><input type="checkbox" aria-label="تحديد الكل" onclick="this.closest('table').querySelectorAll('[name=&quot;sel[]&quot;]').forEach(c=>c.checked=this.checked)"></th><th>المعدة</th><th>الحالة اليوم</th><th>السائق</th></tr></thead><tbody>
<?php foreach ($eq as $e): if (($e['status'] ?? '') === 'retired') continue; $ld = ts_link_driver($e['id'], $d, '07:00', '', $links); $rent = ts_rental($e['id'], $d, $eq); $mt = ts_in_maint($e['id'], $d, $eq); $has = array_filter($day, fn($r) => $r['eq'] === $e['id']); ?>
<tr><td><input type="checkbox" name="sel[]" value="<?= e($e['id']) ?>" aria-label="<?= e(fl_no($e)) ?>"<?= $mt ? ' disabled' : '' ?>></td><td><span class="en"><?= e(fl_no($e)) ?></span> <?= e($e['name']) ?><?= ($e['crew'] ?? '') ? ' <span class="mu">(' . e($crews[$e['crew']]['name'] ?? '') . ')</span>' : '' ?></td>
<td><?= $mt ? '<span class="pill wr">صيانة</span>' : ($rent ? '<span class="pill pr">' . e($rent['site'] ?: $rent['client']) . '</span>' : '<span class="mu">—</span>') ?><?= $has ? ' <span class="pill ok">مسجلة</span>' : '' ?></td>
<td><select name="bd[<?= e($e['id']) ?>]" aria-label="سائق <?= e(fl_no($e)) ?>"><?= $drOpts('auto') ?></select><?= $ld ? '<br><small class="mu">المرتبط: ' . e($drName($ld)) . '</small>' : '' ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<p class="acts" style="margin:12px 0 0"><button>تسجيل المحدد مرة واحدة</button></p></form></details></section>
<script>
(function(){var f=document.querySelector('[data-tsq]');if(!f)return;var o=f.querySelector('[data-tot]'),s=f.querySelector('[data-eqsel]');
function m(v){var p=(v||'').split(':');return p.length<2?NaN:(+p[0])*60+(+p[1]);}
function calc(){var a=m(f.from.value),b=m(f.to.value);if(isNaN(a)||isNaN(b)){o.textContent='—';return;}var d=b-a;if(d<=0)d+=1440;o.textContent=String(Math.round(d/60*100)/100);}
function att(){var k=s.options[s.selectedIndex]?s.options[s.selectedIndex].getAttribute('data-k'):'';f.querySelectorAll('[data-att]').forEach(function(l){l.hidden=k!=='excavator';});}
f.from.addEventListener('input',calc);f.to.addEventListener('input',calc);s.addEventListener('change',att);calc();att();})();
</script>
<?php endif; ?>

<?php elseif ($v === 'grid'):
  // each driver's month on one strip (Ahmed, 22 Dec 2026), Fridays in their own colour («وميز يوم الجمعه بالون اخر»)
  $prev = date('Y-m', strtotime($ym . '-01 -1 month')); $next = date('Y-m', strtotime($ym . '-01 +1 month')); $nd = (int)date('t', strtotime($ym . '-01'));
  $days = []; for ($i = 1; $i <= $nd; $i++) $days[] = $ym . '-' . str_pad((string)$i, 2, '0', STR_PAD_LEFT);
  $WD = ['أحد', 'إثنين', 'ثلاثاء', 'أربعاء', 'خميس', 'جمعة', 'سبت']; $lastOk = date('Y-m-d', strtotime('+1 day'));
  $gDr = array_filter($dr, fn($x) => ($x['status'] ?? '') !== 'off' || $x['id'] === $fDrv); if ($fDrv) $gDr = array_intersect_key($gDr, [$fDrv => 1]);
  $by = []; foreach ($all as $r) if ($r['drv'] !== '' && substr($r['date'], 0, 7) === $ym) $by[$r['drv']][$r['date']][] = $r;
  $base = '?p=ts&v=grid&m='; $q = $fDrv ? '&drv=' . $fDrv : ''; ?>
<section class="card"><div class="bar" style="justify-content:space-between;margin-bottom:12px"><div class="bar"><a class="btn gh sm" href="<?= $base . $prev . $q ?>" aria-label="الشهر السابق">›</a><b><?= $mLabel($ym) ?></b><a class="btn gh sm" href="<?= $base . $next . $q ?>" aria-label="الشهر التالي">‹</a></div>
<form method="get" class="bar" style="margin:0"><input type="hidden" name="p" value="ts"><input type="hidden" name="v" value="grid"><input type="hidden" name="m" value="<?= $ym ?>">
<select name="drv" onchange="this.form.submit()" aria-label="اختيار السائق"><option value="">كل السائقين</option><?php foreach ($dr as $x) echo '<option value="' . e($x['id']) . '"' . ($fDrv === $x['id'] ? ' selected' : '') . '>' . e($x['name']) . '</option>'; ?></select></form></div>
<p class="mu" style="margin:0 0 10px">اكتب ساعات كل يوم تحت اسم السائق، ثم احفظ مرة واحدة. اليوم الجديد يُسجل من الساعة <?= TS_AUTO_START ?> على المعدة المربوط بها السائق في ذلك اليوم، أو على المعدة المختارة في سطره. اليوم المعتمد أو المرسل يظهر رقماً فقط، ويُعدَّل من صفحة اليوم. <span class="tsg-fri-k">الجمعة</span> بلون مختلف.</p>
<?php if (!$gDr) echo '<p class="empty">لا يوجد سائقون. أضفهم من صفحة السائقين، ثم اكتب ساعاتهم هنا.</p>'; else { ?>
<form method="post"><?= $hid('ts_grid') ?><input type="hidden" name="m" value="<?= $ym ?>">
<div class="tsg"><table><thead><tr><th class="tsg-n">السائق</th><?php foreach ($days as $dd) { $w = (int)date('w', strtotime($dd)); echo '<th class="' . ($w === 5 ? 'fri' : '') . ($dd === $today ? ' td' : '') . '"><b class="num">' . (int)substr($dd, 8) . '</b><small>' . $WD[$w] . '</small></th>'; } ?><th class="tsg-t">المجموع</th></tr></thead><tbody>
<?php foreach ($gDr as $did => $x): $open = ts_open_link($did, $links); $tot = 0; ?>
<tr><th class="tsg-n" scope="row"><b><?= e($x['name']) ?></b><span class="l2"><?= $open && isset($eq[$open['eq']]) ? 'مربوط بـ <span class="en">' . e(fl_no($eq[$open['eq']])) . '</span>' : 'غير مربوط بمعدة' ?></span>
<?php if ($cAdd): ?><select name="e[<?= e($did) ?>]" aria-label="معدة <?= e($x['name']) ?> للأيام غير المربوطة" class="tsg-e"><option value="">المعدة للأيام غير المربوطة</option><?php foreach ($eq as $ee) if (($ee['status'] ?? '') !== 'retired') echo '<option value="' . e($ee['id']) . '"' . ($open && $open['eq'] === $ee['id'] ? ' selected' : '') . '>' . e(fl_no($ee) . ' · ' . $ee['name']) . '</option>'; ?></select><?php endif; ?></th>
<?php foreach ($days as $dd): $w = (int)date('w', strtotime($dd)); $ls = $by[$did][$dd] ?? []; $h = array_sum(array_column($ls, 'hrs')); $tot += $h; $cls = ($w === 5 ? 'fri' : '') . ($dd === $today ? ' td' : '');
  $one = count($ls) === 1 ? reset($ls) : null; $st = $one ? ts_state($one) : ($ls ? 'many' : '');
  $tip = $ls ? implode(' · ', array_map(fn($r) => (isset($eq[$r['eq']]) ? fl_no($eq[$r['eq']]) : '') . ' ' . $r['from'] . '–' . $r['to'], $ls)) : ''; ?>
<td class="<?= trim($cls . ($st ? ' s-' . $st : '')) ?>"<?= $tip ? ' data-sgt="' . e(ard($dd) . ' · ' . $tip) . '"' : '' ?>><?php
  if ($ls && !($one && $cEd && in_array($st, ['draft', 'rej'], true))) echo '<a class="num" href="?p=ts&d=' . $dd . '">' . ts_fmt($h) . '</a>';
  elseif ($ls) echo '<input name="h[' . e($did) . '][' . $dd . ']" value="' . ts_fmt($h) . '" inputmode="decimal" class="num" aria-label="' . e($x['name'] . ' ' . $dd) . '">';
  elseif ($cAdd && $dd <= $lastOk) echo '<input name="h[' . e($did) . '][' . $dd . ']" inputmode="decimal" class="num" aria-label="' . e($x['name'] . ' ' . $dd) . '">';
  else echo '<span class="mu">·</span>'; ?></td>
<?php endforeach; ?><td class="tsg-t"><b class="num" data-tot><?= ts_fmt($tot) ?></b></td></tr>
<?php endforeach; ?></tbody></table></div>
<div class="legend" style="margin-top:10px"><span><i class="s-ok"></i>معتمد</span><span><i class="s-sent"></i>أُرسل للاعتماد</span><span><i class="s-draft"></i>مسودة</span><span><i class="s-rej"></i>مرفوض</span><span><i class="fri"></i>الجمعة</span></div>
<?php if ($cAdd) echo '<p style="margin-top:12px"><button class="btn">حفظ ساعات الشهر</button></p>'; ?>
</form>
<script>(()=>{document.querySelectorAll('.tsg tbody tr').forEach(tr=>{const t=tr.querySelector('[data-tot]');if(!t)return;const sum=()=>{let s=0;tr.querySelectorAll('td').forEach(td=>{const i=td.querySelector('input');const a=td.querySelector('a.num');const v=parseFloat(((i?i.value:(a?a.textContent:''))||'').replace(',','.'));if(v>0&&v<24)s+=v});t.textContent=Math.round(s*100)/100};tr.addEventListener('input',sum)})})();</script>
<?php } ?></section>
<style>.tsg{overflow-x:auto;border:1px solid var(--ln);border-radius:12px;background:var(--sf)}.tsg table{border-collapse:separate;border-spacing:0;min-width:100%}
.tsg th,.tsg td{border-bottom:1px solid var(--ln-s);border-inline-start:1px solid var(--ln-s);padding:4px 3px;text-align:center;min-width:46px;font-size:12.5px}
.tsg thead th{position:sticky;top:0;background:var(--sf2);font-weight:500;color:var(--mu)}.tsg thead th b{display:block;color:var(--ink);font-size:13px}.tsg thead th small{font-size:10.5px}
.tsg .tsg-n{position:sticky;right:0;z-index:2;background:var(--sf);text-align:right;min-width:190px;padding:8px 10px}.tsg thead .tsg-n{z-index:3;background:var(--sf2)}.tsg .tsg-n .l2{display:block;font-size:12px;color:var(--mu);font-weight:400}
.tsg .tsg-e{margin-top:6px;min-height:34px;font-size:12px;padding:4px 8px}.tsg .tsg-t{min-width:70px;background:var(--sf2)}
.tsg td input{width:44px;min-height:34px;padding:4px 2px;text-align:center;border-radius:8px;font-size:13px}.tsg td a.num{display:block;font-weight:600;text-decoration:none;color:var(--ink);padding:6px 0;border-radius:8px}
.tsg .fri,.legend i.fri{background:#FBF3E4}html[data-theme=dark] .tsg .fri,html[data-theme=dark] .legend i.fri{background:#2B2210}.tsg thead th.fri b,.tsg thead th.fri small{color:#8A5A00}html[data-theme=dark] .tsg thead th.fri b,html[data-theme=dark] .tsg thead th.fri small{color:#F0C060}
.tsg .td{box-shadow:inset 0 -3px 0 var(--navy)}.tsg td.s-ok a{background:var(--oks);color:var(--ok)}.tsg td.s-sent a{background:var(--bls,#E8EEF7);color:var(--bl,#2B4A73)}.tsg td.s-rej a,.tsg td.s-rej input{background:var(--dgs);color:var(--dg)}.tsg td.s-draft input,.tsg td.s-draft a{background:var(--chip)}
.legend i.s-ok{background:var(--oks)}.legend i.s-sent{background:var(--bls,#E8EEF7)}.legend i.s-draft{background:var(--chip)}.legend i.s-rej{background:var(--dgs)}.tsg-fri-k{background:#FBF3E4;color:#8A5A00;padding:0 6px;border-radius:6px}html[data-theme=dark] .tsg-fri-k{background:#2B2210;color:#F0C060}</style>
<?php elseif ($v === 'month'):
  $prev = date('Y-m', strtotime($ym . '-01 -1 month')); $next = date('Y-m', strtotime($ym . '-01 +1 month'));
  $mRows = array_filter($all, fn($r) => substr($r['date'], 0, 7) === $ym && (!$fDrv || $r['drv'] === $fDrv) && (!$fEq || $r['eq'] === $fEq));
  [$E, $D] = ts_month($ym, $mRows);
  $base = '?p=ts&v=month&m='; ?>
<section class="card"><div class="bar" style="justify-content:space-between;margin-bottom:12px"><div class="bar"><a class="btn gh sm" href="<?= $base . $prev . ($fDrv && $myDrv === null ? '&drv=' . $fDrv : '') . ($fEq ? '&eq=' . $fEq : '') ?>" aria-label="الشهر السابق">›</a><b><?= $mLabel($ym) ?></b><a class="btn gh sm" href="<?= $base . $next . ($fDrv && $myDrv === null ? '&drv=' . $fDrv : '') . ($fEq ? '&eq=' . $fEq : '') ?>" aria-label="الشهر التالي">‹</a></div>
<?php if ($myDrv === null): ?><form method="get" class="bar" style="margin:0"><input type="hidden" name="p" value="ts"><input type="hidden" name="v" value="month"><input type="hidden" name="m" value="<?= $ym ?>">
<select name="eq" onchange="this.form.submit()" aria-label="تايم شيت معدة"><option value="">كل المعدات</option><?php foreach ($eq as $e) echo '<option value="' . e($e['id']) . '"' . ($fEq === $e['id'] ? ' selected' : '') . '>' . e(fl_no($e) . ' · ' . $e['name']) . '</option>'; ?></select>
<select name="drv" onchange="this.form.submit()" aria-label="تايم شيت سائق"><option value="">كل السائقين</option><?php foreach ($dr as $x) echo '<option value="' . e($x['id']) . '"' . ($fDrv === $x['id'] ? ' selected' : '') . '>' . e($x['code'] . ' · ' . $x['name']) . '</option>'; ?></select></form><?php endif; ?></div>
<?php if ($fDrv || $fEq): $title = $fDrv ? 'تايم شيت ' . $drName($fDrv) : 'تايم شيت ' . $eqName($fEq); uasort($mRows, fn($a, $b) => strcmp($a['date'] . $a['from'], $b['date'] . $b['from'])); $tot = array_sum(array_column($mRows, 'hrs')); $days = count(array_unique(array_column($mRows, 'date'))); ?>
<h2><?= e($title) ?></h2>
<div class="kpis" style="margin-bottom:14px"><div class="kpi"><span>ساعات الشهر</span><b class="num"><?= ts_fmt($tot) ?></b></div><div class="kpi"><span>أيام العمل</span><b><?= $days ?></b></div></div>
<?php if (!$mRows) echo '<p class="empty">لا توجد ساعات مسجلة في هذا الشهر.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>التاريخ</th><th><?= $fDrv ? 'المعدة' : 'السائق' ?></th><th>من – إلى</th><th>الساعات</th><th>الموقع / العقد</th><th>الحالة</th></tr></thead><tbody>
<?php foreach ($mRows as $r): ?><tr><td><?= ard($r['date']) ?></td><td><?= $fDrv ? '<span class="en">' . e($eq[$r['eq']]['code'] ?? '') . '</span>' : ($r['drv'] ? e($drName($r['drv'])) : '<span class="mu">بدون سائق</span>') ?></td><td class="num"><?= e($r['from'] . ' – ' . $r['to']) ?></td><td><b class="num"><?= ts_fmt($r['hrs']) ?></b><?= $attTxt($r) ?></td><td><?= $where($r) ?></td><td><?= ts_pill($r) ?></td></tr><?php endforeach; ?>
</tbody><tfoot><tr><td colspan="3"><b>مجموع الشهر</b></td><td><b class="num"><?= ts_fmt($tot) ?></b></td><td colspan="2"></td></tr></tfoot></table></div><?php }
if ($fDrv && $D): ?><h3 class="sub">توزيع ساعاته على المعدات</h3><div class="tbl"><table><thead><tr><th>المعدة</th><th>أيام</th><th>ساعات</th></tr></thead><tbody>
<?php foreach ($D[$fDrv]['by'] as $eid => $x) echo '<tr><td><span class="en">' . e(fl_no($eq[$eid] ?? [])) . '</span> ' . e($eq[$eid]['name'] ?? '') . '</td><td>' . count($x['days']) . '</td><td><b class="num">' . ts_fmt($x['hrs']) . '</b></td></tr>'; ?></tbody></table></div><?php endif; ?>
<?php if ($myDrv === null) echo '<p style="margin-top:12px"><a href="' . $base . $ym . '">← كل المعدات والسائقين</a></p>'; ?>
<?php else:
  $mst = []; foreach ($mRows as $r) { $k = ts_state($r); $mst[$k] = ($mst[$k] ?? 0) + 1; }
  $miss = ts_missing($ym, $all, $eq, $today); $missN = array_sum(array_map('count', $miss));
  [$cm, $cLast] = ts_close_month($today); $closing = $cm === $ym; $rejRows = array_filter($mRows, fn($r) => ts_state($r) === 'rej'); ?>
<h2>حالة تايم شيت الشهر</h2>
<?php if ($closing && ($missN || !empty($mst['draft']) || !empty($mst['sent']) || !empty($mst['rej']))): ?><p class="msg e">يُقفل الشهر <?= ard($cLast) ?>، ويعتمد المستأجر الكشف خلال 48 ساعة من نهايته. ما زال هناك<?= $missN ? ' ' . $missN . ' يوم من غير تسجيل لمعدات محجوزة' : '' ?><?= ($mst['draft'] ?? 0) + ($mst['sent'] ?? 0) ? ($missN ? ' و' : ' ') . (($mst['draft'] ?? 0) + ($mst['sent'] ?? 0)) . ' سجل بانتظار الاعتماد' : '' ?><?= !empty($mst['rej']) ? ' و' . $mst['rej'] . ' سجل مرفوض' : '' ?>.</p><?php endif; ?>
<div class="kpis" style="margin-bottom:14px"><?php foreach (TS_ST as $k => [$l, $c]) echo '<div class="kpi"><span>' . $l . '</span><b' . ($k === 'rej' && !empty($mst[$k]) ? ' class="dgt"' : '') . '>' . ($mst[$k] ?? 0) . '</b></div>'; ?><div class="kpi"><span>أيام ناقصة</span><b<?= $missN ? ' class="dgt"' : '' ?>><?= $missN ?></b></div></div>
<?php if ($miss): ?><details><summary>الأيام الناقصة: معدات محجوزة على إيجار وليس لها تسجيل</summary><div class="tbl" style="margin-top:8px"><table><thead><tr><th>المعدة</th><th>الأيام</th></tr></thead><tbody>
<?php foreach ($miss as $eid => $ds) echo '<tr><td><span class="en">' . e(fl_no($eq[$eid] ?? [])) . '</span> ' . e($eq[$eid]['name'] ?? '') . '</td><td>' . implode('، ', array_map(fn($x) => '<a href="?p=ts&d=' . $x . '">' . (int)substr($x, 8, 2) . '</a>', $ds)) . '</td></tr>'; ?>
</tbody></table></div></details><?php endif; ?>
<?php if ($rejRows): ?><details open><summary>السجلات المرفوضة وأسبابها</summary><div class="tbl" style="margin-top:8px"><table><thead><tr><th>التاريخ</th><th>المعدة</th><th>السبب</th><th>رفضها</th></tr></thead><tbody>
<?php foreach ($rejRows as $r) echo '<tr><td><a href="?p=ts&d=' . e($r['date']) . '">' . ard($r['date']) . '</a></td><td><span class="en">' . e($eq[$r['eq']]['code'] ?? '') . '</span></td><td>' . e($r['rej']['why'] ?? '') . '</td><td>' . e($r['rej']['by'] ?? '') . '</td></tr>'; ?>
</tbody></table></div></details><?php endif; ?>
<?php if ($cOk && sg_is_admin()): ?><div class="bar" style="margin:12px 0;gap:16px;align-items:end">
<?php if (($mst['draft'] ?? 0) + ($mst['sent'] ?? 0)): ?><details><summary class="btn">اعتماد الشهر كله (<?= ($mst['draft'] ?? 0) + ($mst['sent'] ?? 0) ?> سجل)</summary><form method="post" class="bar" style="margin-top:8px"><?= $hid('ts_approve_month') ?><input type="hidden" name="m" value="<?= $ym ?>"><span class="mu">سيُعتمد كل ما هو بانتظار الاعتماد في <?= $mLabel($ym) ?>، والمرفوض سيبقى كما هو.</span><button class="btn sm">تأكيد الاعتماد</button></form></details><?php endif; ?>
<form method="post" class="bar" style="margin:0"><?= $hid('ts_std') ?><label>ساعات اليوم الأساسية (للإضافي)<input name="std" inputmode="decimal" style="width:90px" value="<?= $std ? e(ts_fmt($std)) : '' ?>" placeholder="10"></label><button class="btn gh sm">حفظ</button></form></div><?php endif; ?>
<p class="mu" style="font-size:13px">اليوم الأساسي <?= e(ts_fmt($std)) ?> ساعات، وأي ساعة بعدها في نفس اليوم تتحسب إضافي.</p>
<h2>مجموع كل معدة</h2>
<?php if (!$E) echo '<p class="empty">لا توجد ساعات مسجلة في هذا الشهر.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>المعدة</th><th>أيام العمل</th><th>الساعات</th><th>تشغيل</th><th>انتظار</th><th>توقف</th><th>إضافي</th><th>منها بلا سائق</th><th>ملحق البوكلين</th><th>الموقع / العقد</th><th>معتمد</th></tr></thead><tbody>
<?php foreach ($eq as $eid => $e): if (!isset($E[$eid])) continue; $x = $E[$eid]; $att = []; foreach ($x['att'] as $k => $h) $att[] = TS_ATT[$k] . ' ' . ts_fmt($h); ?>
<tr><td><a href="<?= $base . $ym ?>&eq=<?= e($eid) ?>"><span class="en"><?= e(fl_no($e)) ?></span></a> <span class="mu"><?= e($e['name']) ?></span></td><td><?= count($x['days']) ?></td><td><b class="num"><?= ts_fmt($x['hrs']) ?></b></td><td class="num"><?= ts_fmt($x['op']) ?></td><td class="num"><?= $x['wait'] ? ts_fmt($x['wait']) : '—' ?></td><td class="num"><?= $x['down'] ? ts_fmt($x['down']) : '—' ?></td><td class="num"><?= $std ? ts_fmt(ts_ot($x['dh'], $std)) : '—' ?></td><td class="num"><?= $x['nodrv'] ? ts_fmt($x['nodrv']) : '—' ?></td><td><?= $att ? e(implode(' · ', $att)) . ' س' : '—' ?></td>
<td><?= e(implode('، ', array_keys($x['sites'])) ?: '—') ?><?php foreach (array_keys($x['ctr']) as $c) echo '<br><small class="en mu">' . e($ctrs[$c]['no'] ?? '') . '</small>'; ?></td><td><?= $x['ok'] ?> / <?= $x['n'] ?></td></tr>
<?php endforeach; ?></tbody><tfoot><tr><td><b>المجموع</b></td><td></td><td><b class="num"><?= ts_fmt(array_sum(array_column($E, 'hrs'))) ?></b></td><td class="num"><?= ts_fmt(array_sum(array_column($E, 'op'))) ?></td><td class="num"><?= ts_fmt(array_sum(array_column($E, 'wait'))) ?></td><td class="num"><?= ts_fmt(array_sum(array_column($E, 'down'))) ?></td><td class="num"><?= $std ? ts_fmt(array_sum(array_map(fn($x) => ts_ot($x['dh'], $std), $E))) : '—' ?></td><td colspan="4"></td></tr></tfoot></table></div><?php } ?>
<h2 style="margin-top:22px">مجموع كل سائق (موزعة على المعدات)</h2>
<?php if (!$D) echo '<p class="empty">لا توجد ساعات لسائقين في هذا الشهر.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>السائق</th><th>أيام العمل</th><th>الساعات</th><th>انتظار / توقف</th><th>إضافي</th><th>على المعدات</th></tr></thead><tbody>
<?php foreach ($dr as $did => $x): if (!isset($D[$did])) continue; $y = $D[$did]; $by = []; foreach ($y['by'] as $eid => $z) $by[] = '<span class="en">' . e(fl_no($eq[$eid] ?? [])) . '</span>: ' . ts_fmt($z['hrs']) . ' س (' . count($z['days']) . ' يوم)'; ?>
<tr><td><a href="<?= $base . $ym ?>&drv=<?= e($did) ?>"><?= e($x['name']) ?></a> <span class="mu en"><?= e($x['code']) ?></span></td><td><?= count($y['days']) ?></td><td><b class="num"><?= ts_fmt($y['hrs']) ?></b></td><td class="num"><?= $y['wait'] || $y['down'] ? ts_fmt($y['wait']) . ' / ' . ts_fmt($y['down']) : '—' ?></td><td class="num"><?= $std ? ts_fmt(ts_ot($y['dh'], $std)) : '—' ?></td><td><?= implode('<br>', $by) ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?>
<?php // monthly hours sheet per contract, ready for invoicing (amounts wait on the open payment decisions)
$byC = []; foreach ($mRows as $r) if ($r['ctr'] !== '' && isset($ctrs[$r['ctr']])) { $z = &$byC[$r['ctr']][$r['eq']]; $z = $z ?? ['hrs' => 0, 'days' => [], 'att' => []]; $z['hrs'] += $r['hrs']; $z['days'][$r['date']] = 1; foreach ($r['att'] ?? [] as $k => $h) $z['att'][$k] = ($z['att'][$k] ?? 0) + $h; unset($z); }
$due = date('Y-m-d H:i', strtotime($next . '-01 00:00 +72 hours')); ?>
<h2 style="margin-top:22px">كشف ساعات الشهر لكل عقد</h2>
<p class="mu" style="margin-top:0">يُستخدم في فاتورة الشهر. السداد بحد أقصى 72 ساعة بعد نهاية الشهر الميلادي: حتى <b class="num"><?= $due ?></b>. المبالغ تُضاف بعد اعتماد باقي شروط الدفع.</p>
<?php if (!$byC) echo '<p class="empty">لا توجد ساعات مربوطة بعقد في هذا الشهر. تُربط تلقائياً حين تكون المعدة محجوزة على عرض له عقد.</p>'; else foreach ($byC as $cid => $rows): $c = $ctrs[$cid]; ?>
<div class="tbl" style="margin-bottom:12px"><table><thead><tr><th colspan="3"><span class="en"><?= e($c['no']) ?></span> · <?= e($c['req']['name'] ?? '') ?> <span class="pill plain"><?= e(SD_C_ST[$c['state']] ?? $c['state']) ?></span></th></tr><tr><th>المعدة</th><th>أيام</th><th>ساعات</th></tr></thead><tbody>
<?php foreach ($rows as $eid => $z) { $att = []; foreach ($z['att'] as $k => $h) $att[] = TS_ATT[$k] . ' ' . ts_fmt($h); echo '<tr><td><span class="en">' . e(fl_no($eq[$eid] ?? [])) . '</span> ' . e($eq[$eid]['name'] ?? '') . ($eq[$eid]['chassis'] ?? '' ? ' <small class="mu en">' . e($eq[$eid]['chassis']) . '</small>' : '') . '</td><td>' . count($z['days']) . '</td><td><b class="num">' . ts_fmt($z['hrs']) . '</b>' . ($att ? '<br><small class="mu">' . e(implode(' · ', $att)) . ' س</small>' : '') . '</td></tr>'; } ?>
</tbody></table></div><?php endforeach; ?>
<?php endif; ?>
<?php if ($myDrv === null): require_once __DIR__ . '/../../api/tsdoc-lib.php'; require_once __DIR__ . '/../../api/maillog-lib.php'; $TC = tsd_month_contracts($ym, $all); $MLa = ml_all(); ?>
<h2 style="margin-top:22px" id="tsmail">إرسال التايم شيت المعتمد للعميل</h2>
<p class="mu" style="margin-top:0">بعد اعتماد كل سطور الشهر للعقد، يُرسل التايم شيت إلى الإيميل الرسمي للعميل برابط للاطلاع والطباعة، ويُسجّل الإرسال في صفحة العميل وصفحة حسابه.</p>
<?php if (!$TC) echo '<p class="empty">لا توجد سطور تايم شيت مربوطة بعقد في هذا الشهر.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>العقد</th><th>العميل</th><th>السطور المعتمدة</th><th>الساعات</th><th>آخر إرسال</th><th></th></tr></thead><tbody>
<?php foreach ($TC as $tcid => [$tc, $tl]): [$tn, $tok2, $th] = tsd_count($tl); $why = tsd_block($tc, $tl); $last = null; foreach ($MLa as $x) if (($x['kind'] ?? '') === 'ts' && ($x['ctr'] ?? '') === $tcid && ($x['ym'] ?? '') === $ym && !empty($x['ok'])) $last = $x; ?>
<tr><td><b class="en"><?= e($tc['no']) ?></b></td><td><?= e($tc['req']['name'] ?? '') ?><?= ($tc['req']['email'] ?? '') !== '' ? '<br><small class="mu en">' . e($tc['req']['email']) . '</small>' : '' ?></td><td class="num"><?= $tok2 ?> / <?= $tn ?></td><td class="num"><?= ts_fmt($th) ?></td><td><?= $last ? ml_when($last['at']) . '<br><small class="mu">' . e($last['by']) . '</small>' : '—' ?></td>
<td class="acts"><a class="btn gh sm" href="<?= e(tsd_url($tcid, $ym)) ?>" target="_blank" rel="noopener">عرض وطباعة</a>
<?php if ($cOk && $why === ''): ?><form method="post" style="display:inline"><?= $hid('ts_mail') ?><input type="hidden" name="c" value="<?= e($tcid) ?>"><input type="hidden" name="m" value="<?= $ym ?>"><button class="btn sm"><?= $last ? 'إعادة الإرسال إلى الإيميل' : 'إرسال إلى الإيميل' ?></button></form>
<?php elseif ($why !== ''): ?><br><small class="mu"><?= e($why) ?></small><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } endif; ?></section>

<?php else: // links
  $open = array_filter($links, fn($l) => $l['end'] === '' && (!$fDrv || $l['drv'] === $fDrv)); $hist = array_filter($links, fn($l) => $l['end'] !== '' && (!$fDrv || $l['drv'] === $fDrv));
  uasort($hist, fn($a, $b) => strcmp($b['start'], $a['start'])); $now = date('Y-m-d\TH:i'); ?>
<section class="card"><h2><?= $myDrv !== null ? 'المعدة التي أعمل عليها' : 'الربط الحالي' ?></h2>
<?php if (!$open) echo '<p class="empty">' . ($myDrv !== null ? 'لست مرتبطاً بمعدة الآن.' : 'لا يوجد سائق مرتبط بمعدة الآن.') . '</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>السائق</th><th>المعدة</th><th>منذ</th><th>الوردية</th><?php if ($cEd) echo '<th></th>'; ?></tr></thead><tbody>
<?php foreach ($open as $l): ?><tr><td><?= e($drName($l['drv'])) ?> <span class="mu en"><?= e($dr[$l['drv']]['code'] ?? '') ?></span></td><td><span class="en"><?= e($eq[$l['eq']]['code'] ?? '') ?></span> <?= e($eq[$l['eq']]['name'] ?? '') ?></td><td class="num"><?= e($l['start']) ?></td><td><?= e(TS_SHIFTS[$l['shift'] ?? ''] ?? '') ?></td>
<?php if ($cEd): ?><td class="acts"><details style="display:inline-block"><summary class="btn gh sm">نقل السائق</summary><form method="post" class="form w4" style="margin-top:8px;min-width:300px"><?= $hid('lk_move') ?><input type="hidden" name="drv" value="<?= e($l['drv']) ?>">
<label>إلى المعدة<select name="eq" required><?= $eqOpts() ?></select></label><label>تاريخ وساعة النقل<input type="datetime-local" name="at" value="<?= $now ?>" required></label><label>الوردية<select name="shift"><?= $shOpts($l['shift'] ?? '') ?></select></label>
<p class="acts" style="margin:0"><button class="btn sm">نقل</button></p></form></details>
<details style="display:inline-block"><summary class="btn gh sm">إنهاء الربط</summary><form method="post" class="bar" style="margin-top:6px"><?= $hid('lk_end') ?><input type="hidden" name="drv" value="<?= e($l['drv']) ?>"><input type="datetime-local" name="at" value="<?= $now ?>" required aria-label="تاريخ وساعة الإنهاء"><button class="btn sm">تأكيد</button></form></details></td><?php endif; ?></tr>
<?php endforeach; ?></tbody></table></div><?php } ?>
<p class="mu" style="margin-bottom:0">النقل يُغلق الربط الأول بتاريخ وساعة ويبدأ ربطاً جديداً، فتتوزع ساعات الشهر على المعدتين دون خلط. معدة بسائقين لا تُقبل إلا بورديتين منفصلتين.</p></section>
<?php if ($cEd): $free = array_filter($dr, fn($x) => $x['status'] !== 'off' && !ts_open_link($x['id'], $links)); ?>
<section class="card" id="link"><h2>ربط سائق بمعدة</h2><?php if (!$dr) echo '<p class="empty">أضف السائقين أولاً من صفحة السائقين.</p>'; elseif (!$free) echo '<p class="empty">كل السائقين مرتبطون الآن. استخدم «نقل السائق» من الجدول.</p>'; else { ?>
<form method="post"><?= $hid('lk_start') ?><div class="form w4"><label>السائق<select name="drv" required><option value="">اختر السائق</option><?php foreach ($free as $x) echo '<option value="' . e($x['id']) . '">' . e($x['code'] . ' · ' . $x['name']) . '</option>'; ?></select></label>
<label>المعدة<select name="eq" required><?= $eqOpts() ?></select></label><label>من تاريخ وساعة<input type="datetime-local" name="at" value="<?= $now ?>" required></label><label>الوردية<select name="shift"><?= $shOpts() ?></select></label></div>
<p class="acts" style="margin:12px 0 0"><button>ربط</button></p></form><?php } ?></section>
<?php endif; ?>
<?php if ($hist): ?><section class="card"><h2>سجل الربط السابق</h2><div class="tbl"><table><thead><tr><th>السائق</th><th>المعدة</th><th>من</th><th>إلى</th></tr></thead><tbody>
<?php foreach (array_slice($hist, 0, 60) as $l) echo '<tr><td>' . e($drName($l['drv'])) . '</td><td><span class="en">' . e($eq[$l['eq']]['code'] ?? '') . '</span></td><td class="num">' . e($l['start']) . '</td><td class="num">' . e($l['end']) . '</td></tr>'; ?>
</tbody></table></div></section><?php endif; ?>
<?php endif; ?>
</main>
