<?php
// Accounts and custody (?p=led), main admin only. One simple entry (from, to, amount, type), every account's balance with its carried
// opening balance, totals of custody / salary / advance per account, and a statement per account. Movements can be edited or deleted with a reason.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/led-lib.php';
$LD = led_all(); $ro = sg_previewing(); $okm = fn($m) => preg_match('/^(تم|أضيف)/u', $m);
$lfr = led_day($_GET['fr'] ?? ''); $lto = led_day($_GET['to'] ?? '');
$la = preg_replace('/[^a-f0-9]/', '', (string)($_GET['a'] ?? '')); $A = $LD['acc'][$la] ?? null;
$le = preg_replace('/[^a-f0-9]/', '', (string)($_GET['e'] ?? '')); $E = ($LD['mv'][$le] ?? null); if ($E && !empty($E['del'])) $E = null;
$nm = fn($id) => $LD['acc'][$id]['name'] ?? '—';
$SUM = led_summary($LD, $lfr, $lto);
$accs = $LD['acc']; uasort($accs, fn($x, $y) => strcmp($x['name'], $y['name']));
$qs = ($lfr !== '' ? '&fr=' . $lfr : '') . ($lto !== '' ? '&to=' . $lto : '');
$live = led_live($LD); $mon = substr($today, 0, 7);
$monN = count(array_filter($live, fn($m) => substr($m['date'], 0, 7) === $mon));
$ownerBal = null; foreach ($accs as $id => $a) if (($a['kind'] ?? '') === 'owner') $ownerBal = ($ownerBal ?? 0) + $SUM[$id]['bal'];
$custOpen = 0.0; $owed = 0.0; foreach ($accs as $id => $a) if (($a['kind'] ?? 'person') === 'person') { if ($SUM[$id]['bal'] > 0.009) $custOpen += $SUM[$id]['bal']; elseif ($SUM[$id]['bal'] < -0.009) $owed -= $SUM[$id]['bal']; }
$mvForm = function ($m) use ($hid, $accs, $today, $ro) { $isNew = !$m; $m = $m ?: ['date' => $today, 'from' => '', 'to' => '', 'amount' => '', 'type' => 'custody', 'note' => ''];
  $opt = fn($sel) => '<option value="">— اختر حساباً أو اكتب اسماً جديداً أدناه —</option>' . implode('', array_map(fn($a) => '<option value="' . e($a['id']) . '"' . ($a['id'] === $sel ? ' selected' : '') . '>' . e($a['name']) . '</option>', $accs));
  $o = '<form method="post">' . $hid('led_mv_save') . ($isNew ? '' : '<input type="hidden" name="id" value="' . e($m['id']) . '">') . '<div class="form w4">';
  $o .= '<label>التاريخ<input type="date" name="date" required value="' . e($m['date']) . '"></label>';
  $o .= '<label>من (الدافع)<select name="from">' . $opt($m['from']) . '</select><input name="from_name" maxlength="80" placeholder="أو اكتب اسم حساب جديد" list="ledn"></label>';
  $o .= '<label>إلى (المستلم)<select name="to">' . $opt($m['to']) . '</select><input name="to_name" maxlength="80" placeholder="أو اكتب اسم حساب جديد" list="ledn"></label>';
  $o .= '<label>المبلغ (ريال)<input name="amount" required inputmode="decimal" dir="ltr" value="' . e($m['amount'] === '' ? '' : number_format((float)$m['amount'], 2, '.', '')) . '" placeholder="0.00"></label>';
  $o .= '<label>النوع<select name="type">' . implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . ($k === $m['type'] ? ' selected' : '') . '>' . $l . '</option>', array_keys(LED_TYPES), LED_TYPES)) . '</select></label>';
  $o .= '<label class="w2">ملاحظة<input name="note" maxlength="200" value="' . e($m['note']) . '" placeholder="مثال: عهدة ديزل لموقع الرياض"></label>';
  if (!$isNew) $o .= '<label class="w2">سبب التعديل<input name="why" required minlength="3" maxlength="200"></label>';
  return $o . '</div><p class="acts" style="margin:12px 0 0"><button' . ($ro ? ' disabled' : '') . '>' . ($isNew ? 'تسجيل الحركة' : 'حفظ التعديل') . '</button>' . ($isNew ? '' : ' <a class="btn gh" href="?p=led">إلغاء</a>') . '</p></form>'; };
$ms = fn($v, $k = 'person', $left = false) => led_money_side($v, $k, $left);
$sideSel = function ($open) { $l = (float)$open < 0; return '<label>له ولا عليه؟<select name="side"><option value="lah"' . ($l ? ' selected' : '') . '>له: الشركة مديونة له</option><option value="alayh"' . (!$l ? ' selected' : '') . '>عليه: لديه مال للشركة (عهدة أو سلفة)</option></select></label>'; };
// one tile per account (Ahmed, 20 Dec 2026): the name, what is left «متبقي له / عليه», a click opens its statement; a new account gets its own tile
$ord = ['owner' => 0, 'person' => 1]; $tiles = $accs; uasort($tiles, fn($x, $y) => (($ord[$x['kind'] ?? 'person'] ?? 2) <=> ($ord[$y['kind'] ?? 'person'] ?? 2)) ?: strcmp($x['name'], $y['name']));
$tileRow = function ($cur) use ($tiles, $SUM, $qs) { if (!$tiles) return ''; $o = '<div class="kpis ldt">';
  foreach ($tiles as $id => $a) { $k = $a['kind'] ?? 'person'; $b = $SUM[$id]['bal']; [$w, $c] = led_side($b, $k); $cl = ['wr' => 'wr', 'ok' => 'ok', 'dg' => 'dg'][$c] ?? '';
    $o .= '<a class="kpi ' . $cl . ($id === $cur ? ' on' : '') . '" href="?p=led&amp;a=' . e($id) . $qs . '"' . ($id === $cur ? ' aria-current="page"' : '') . '><span>' . e($a['name']) . '</span><b>' . number_format(abs($b), 2) . '</b>'
      . '<small>' . ($w !== '' ? '<span class="pill ' . $c . '">' . (in_array($w, ['له', 'عليه'], true) ? 'متبقي ' . $w : $w) . '</span> · ' : '') . e(LED_KINDS[$k] ?? '') . '</small></a>'; }
  return $o . '</div>'; };
$tyCell = fn($arr) => implode('<br>', array_map(fn($k, $v) => e(LED_TYPES[$k] ?? $k) . ' <b class="num">' . number_format($v, 2) . '</b>', array_keys($arr), $arr)) ?: '<span class="mu">—</span>';
?>
<header class="top"><div class="tt"><?php if ($A): ?><a class="crumb" href="?p=led<?= $qs ?>">→ الحسابات والعهد</a><?php endif; ?><h1><?= $A ? e($A['name']) : 'الحسابات والعهد' ?></h1>
<p><?= $A ? 'كشف الحساب: الرصيد المرحّل، وكل حركة داخلة وخارجة مع الرصيد بعدها.' : 'كل حركة مالية من حساب إلى حساب: عهدة، راتب، سلفة، مصروف، تحويل. يبدأ الرصيد من الرصيد المرحّل لكل حساب.' ?></p></div>
<form method="get" class="hm-f" style="margin:0"><input type="hidden" name="p" value="led"><?php if ($A) echo '<input type="hidden" name="a" value="' . e($la) . '">'; ?><label><span>من</span><input type="date" name="fr" value="<?= e($lfr) ?>"></label><label><span>إلى</span><input type="date" name="to" value="<?= e($lto) ?>"></label><button class="btn s sm">عرض الفترة</button><?php if ($qs) echo ' <a class="btn gh sm" href="?p=led' . ($A ? '&a=' . e($la) : '') . '">كل الفترات</a>'; ?></form></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . ($okm($msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<datalist id="ledn"><?php foreach ($accs as $a) echo '<option value="' . e($a['name']) . '">'; ?></datalist>
<?php if ($A): $ST = led_statement($LD, $la, $lfr, $lto); $S = $SUM[$la]; ?>
<?= $tileRow($la) ?>
<?php $K = $A['kind'] ?? 'person'; ?><div class="kpis"><div class="kpi"><span>الرصيد المرحّل<?= $lfr ? ' قبل ' . strip_tags(ard($lfr)) : '' ?></span><b style="font-size:inherit"><?= $ms($ST['start'], $K) ?></b><small>ريال</small></div>
<div class="kpi"><span>استلم في الفترة</span><b><?= number_format(array_sum($S['in']), 2) ?></b><small>ريال · يزيد «عليه»</small></div>
<div class="kpi"><span>دفع في الفترة</span><b><?= number_format(array_sum($S['out']), 2) ?></b><small>ريال · يزيد «له»</small></div>
<div class="kpi wr"><span>الرصيد<?= $lto ? ' في ' . strip_tags(ard($lto)) : ' الحالي' ?></span><b style="font-size:inherit"><?= $ms($ST['end'], $K, true) ?></b><small>ريال</small></div></div>
<p class="mu" style="font-size:13px;margin:0 0 12px">«عليه» يعني أن لديه مالاً للشركة (عهدة أو سلفة). «له» يعني أن الشركة مدينة له. أي مبلغ يستلمه يزيد ما عليه، وأي مبلغ يدفعه من ماله الخاص يزيد ما له.</p>
<section class="card"><h2>الإجمالي حسب النوع <span class="mu"><?= $qs ? 'في الفترة' : 'كل الفترات' ?></span></h2><div class="g g2"><div><h3 class="hm3">استلم</h3><?= $tyCell($S['in']) ?></div><div><h3 class="hm3">دفع</h3><?= $tyCell($S['out']) ?></div></div></section>
<section class="card"><h2>كشف الحساب <span class="mu"><?= count($ST['rows']) ?> حركة</span></h2><div class="tbl"><table><thead><tr><th>التاريخ</th><th>الحركة</th><th>النوع</th><th>استلم</th><th>دفع</th><th>الرصيد بعدها</th><th></th></tr></thead><tbody>
<tr><td colspan="5"><b>الرصيد المرحّل</b><?= !empty($A['open_on']) && !$lfr ? '<span class="l2 mu">بتاريخ ' . strip_tags(ard($A['open_on'])) . '</span>' : '' ?></td><td><?= $ms($ST['start'], $K) ?></td><td></td></tr>
<?php foreach ($ST['rows'] as $m) echo '<tr><td>' . ard($m['date']) . '</td><td>' . ($m['in'] ? 'من ' . e($nm($m['from'])) : 'إلى ' . e($nm($m['to']))) . ($m['note'] !== '' ? '<span class="l2 mu">' . e($m['note']) . '</span>' : '') . '</td><td>' . e(LED_TYPES[$m['type']] ?? '') . '</td><td class="num">' . ($m['in'] ? number_format($m['amount'], 2) : '') . '</td><td class="num">' . (!$m['in'] ? number_format($m['amount'], 2) : '') . '</td><td>' . $ms($m['run'], $K, true) . '</td><td>' . ($ro ? '' : '<a class="btn gh sm" href="?p=led&e=' . e($m['id']) . '#mve">تعديل</a>') . '</td></tr>'; ?>
</tbody></table></div></section>
<section class="card" id="acf"><h2>بيانات الحساب</h2><form method="post"><?= $hid('led_acc_save') ?><input type="hidden" name="id" value="<?= e($la) ?>"><div class="form w4">
<label>الاسم<input name="name" required maxlength="80" value="<?= e($A['name']) ?>"></label><label>النوع<select name="kind"><?php foreach (LED_KINDS as $k => $l) echo '<option value="' . $k . '"' . (($A['kind'] ?? '') === $k ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
<label>الرصيد المرحّل (ريال)<input name="open" inputmode="decimal" dir="ltr" value="<?= e(number_format(abs((float)$A['open']), 2, '.', '')) ?>"></label><?= $sideSel($A['open']) ?><label>مرحّل بتاريخ<input type="date" name="open_on" value="<?= e($A['open_on'] ?? '') ?>"></label>
<label class="w2">ملاحظة<input name="note" maxlength="200" value="<?= e($A['note'] ?? '') ?>"></label><label class="w2">سبب التعديل<input name="why" required minlength="3" maxlength="200"></label></div>
<p class="acts" style="margin:12px 0 0"><button<?= $ro ? ' disabled' : '' ?>>حفظ</button></p></form>
<details style="margin-top:12px"><summary class="btn dg sm" style="display:inline-flex">حذف الحساب</summary><form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-top:8px"><?= $hid('led_acc_del') ?><input type="hidden" name="id" value="<?= e($la) ?>"><label style="flex:1;min-width:220px">سبب الحذف<input name="why" required minlength="3" maxlength="200"></label><button class="dg"<?= $ro ? ' disabled' : '' ?>>حذف</button></form><p class="mu" style="font-size:13px;margin:6px 0 0">يُحذف الحساب عندما لا تبقى عليه حركات.</p></details></section>
<?php else: ?>
<?= $tileRow('') ?><p class="mu" style="font-size:13px;margin:8px 0 16px">اضغط على أي اسم لفتح كشف حسابه. أي حساب جديد يظهر هنا تلقائياً. · حركات الشهر: <b class="num"><?= $monN ?></b></p>
<?php if ($E): ?><section class="card" id="mve"><h2>تعديل حركة <span class="mu"><?= e($nm($E['from'])) ?> ← <?= e($nm($E['to'])) ?></span></h2><?= $mvForm($E) ?>
<form method="post" style="margin-top:14px;border-top:1px solid var(--ln);padding-top:12px"><?= $hid('led_mv_del') ?><input type="hidden" name="id" value="<?= e($E['id']) ?>"><div class="form w4"><label class="w2">سبب الحذف<input name="why" required minlength="3" maxlength="200"></label></div><p class="acts" style="margin:10px 0 0"><button class="dg"<?= $ro ? ' disabled' : '' ?>>حذف الحركة</button></p></form>
<?php if (!empty($E['hist'])) { echo '<details class="qh"><summary class="pill pr">عُدّلت ' . count($E['hist']) . '×</summary><ul>'; foreach (array_reverse($E['hist']) as $h) echo '<li><small class="mu">' . ard(substr($h['at'], 0, 10)) . ' · ' . e($h['by']) . '</small> · السبب: ' . e($h['why']) . '</li>'; echo '</ul></details>'; } ?></section><?php endif; ?>
<section class="card" id="mv"><h2>تسجيل حركة <span class="mu">من، إلى، مبلغ، نوع</span></h2><?= $mvForm(null) ?><p class="mu" style="margin:8px 0 0;font-size:13px">«من» = الدافع، و«إلى» = المستلم. مثال: المالك دفع لأحمد 300 من ماله ← من «جاري المالك» إلى أحمد. ما لأحمد يقل 300، ويصبح لجاري المالك 300 (المالك موّل الشركة). الاسم المكتوب غير الموجود يُضاف حساباً جديداً برصيد مرحّل صفر.</p></section>
<section class="card"><h2>الحسابات <span class="mu"><?= $qs ? 'الإجمالي في الفترة' : 'كل الفترات' ?></span></h2><?php if (!$accs) echo '<p class="mu">لا توجد حسابات بعد. سجّل أول حركة أعلاه، أو أضف حساباً أدناه.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>الحساب</th><th>الرصيد المرحّل</th><th>عهدة</th><th>راتب</th><th>سلفة</th><th>الرصيد الحالي</th></tr></thead><tbody>
<?php foreach ($accs as $id => $a) { $S = $SUM[$id]; $tt = fn($t) => (($S['in'][$t] ?? 0) - ($S['out'][$t] ?? 0)); $cell = fn($v) => abs($v) > 0.009 ? '<span class="num' . ($v < 0 ? ' dg' : '') . '">' . number_format($v, 2) . '</span>' : '<span class="mu">—</span>';
  echo '<tr><td><a href="?p=led&a=' . e($id) . $qs . '"><b>' . e($a['name']) . '</b></a><span class="l2 mu">' . e(LED_KINDS[$a['kind'] ?? 'person'] ?? '') . '</span></td><td>' . $ms($a['open'], $a['kind'] ?? 'person') . '</td><td>' . $cell($tt('custody')) . '</td><td>' . $cell($tt('salary')) . '</td><td>' . $cell($tt('advance')) . '</td><td>' . $ms($S['bal'], $a['kind'] ?? 'person', true) . '</td></tr>'; } ?>
</tbody></table></div><p class="mu" style="margin:8px 0 0;font-size:13px">«عليه» يعني أن لديه مالاً للشركة، و«له» يعني أن الشركة مدينة له. العهدة والراتب والسلفة هنا = ما استلمه مطروحاً منه ما دفعه من هذا النوع.</p><?php } ?></section>
<section class="card"><h2>آخر الحركات</h2><?php $lst = array_filter($live, fn($m) => ($lfr === '' || $m['date'] >= $lfr) && ($lto === '' || $m['date'] <= $lto)); uasort($lst, fn($x, $y) => strcmp($y['date'] . $y['at'], $x['date'] . $x['at']));
 if (!$lst) echo '<p class="mu">لا توجد حركات في هذه الفترة.</p>'; else { ?><div class="tbl"><table><thead><tr><th>التاريخ</th><th>من</th><th>إلى</th><th>النوع</th><th>المبلغ (ريال)</th><th></th></tr></thead><tbody>
<?php foreach (array_slice($lst, 0, 60) as $m) echo '<tr><td>' . ard($m['date']) . '</td><td>' . e($nm($m['from'])) . '</td><td>' . e($nm($m['to'])) . ($m['note'] !== '' ? '<span class="l2 mu">' . e($m['note']) . '</span>' : '') . '</td><td>' . e(LED_TYPES[$m['type']] ?? '') . '</td><td><b class="num">' . number_format($m['amount'], 2) . '</b></td><td>' . ($ro ? '' : '<a class="btn gh sm" href="?p=led&e=' . e($m['id']) . '#mve">تعديل أو حذف</a>') . '</td></tr>'; ?>
</tbody></table></div><?php } ?></section>
<section class="card" id="acn"><h2>إضافة حساب</h2><form method="post"><?= $hid('led_acc_save') ?><div class="form w4">
<label>الاسم<input name="name" required maxlength="80" placeholder="مثال: عهدة حسن"></label><label>النوع<select name="kind"><?php foreach (LED_KINDS as $k => $l) echo '<option value="' . $k . '">' . $l . '</option>'; ?></select></label>
<label>الرصيد المرحّل (ريال)<input name="open" inputmode="decimal" dir="ltr" placeholder="0.00"></label><?= $sideSel(1) ?><label>مرحّل بتاريخ<input type="date" name="open_on"></label><label class="w2">ملاحظة<input name="note" maxlength="200"></label></div>
<p class="acts" style="margin:12px 0 0"><button<?= $ro ? ' disabled' : '' ?>>إضافة الحساب</button></p></form></section>
<?php endif; ?>
</main>
