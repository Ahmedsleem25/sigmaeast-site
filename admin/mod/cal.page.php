<?php
if (!defined('SIGMA_DATA')) exit;
$eq = fl_eq(); $crews = fl_crews(); $bk = fl_bookings(); $today = date('Y-m-d'); $ro = sg_previewing(); $cEd = can('eq', 'edit') && !$ro;
uasort($eq, fn($a, $b) => strcmp($a['code'], $b['code']));
$ym = preg_match('/^\d{4}-\d{2}$/', $_GET['m'] ?? '') ? $_GET['m'] : date('Y-m'); $t0 = strtotime("$ym-01"); $nd = (int)date('t', $t0);
$prev = date('Y-m', strtotime('-1 month', $t0)); $next = date('Y-m', strtotime('+1 month', $t0));
$tsel = (string)($_GET['t'] ?? ''); $selIds = $tsel ? fl_targets_eq($tsel, $eq) : array_keys($eq);
$AR_M = ['', 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
$upcoming = array_filter($bk, fn($b) => ($b['state'] ?? '') !== 'cancelled' && $b['to'] >= $today && (!$tsel || array_intersect($selIds, fl_targets_eq($b['target'], $eq))));
uasort($upcoming, fn($a, $b) => strcmp($a['from'], $b['from']));
// old work (main admin only, read-only): its contract periods show in this month's grid and in the current and coming list
$lgOn = sg_is_admin(); $lgM = []; $lgUp = []; $lgCl = [];
if ($lgOn) { require_once __DIR__ . '/../../api/legacy-lib.php'; $lgD = lg_all(); $lgCl = crm_clients();
  $lgM = lg_in_range($lgD, "$ym-01", sprintf('%s-%02d', $ym, $nd)); uasort($lgM, fn($a, $b) => strcmp($a['from'], $b['from']));
  $lgUp = array_filter($lgD['ctr'], fn($c) => ($c['from'] ?? '') !== '' && (($c['to'] ?? '') === '' ? $c['from'] >= $today : $c['to'] >= $today)); uasort($lgUp, fn($a, $b) => strcmp($a['from'], $b['from'])); }
$lgName = fn($c) => $lgCl[$c['cid']]['name'] ?? '—';
$tgtOpts = function ($sel) use ($eq, $crews) { $h = '<optgroup label="أطقم كاملة">'; foreach ($crews as $c) $h .= '<option value="crew:' . e($c['id']) . '"' . ($sel === 'crew:' . $c['id'] ? ' selected' : '') . '>' . e($c['name']) . '</option>';
  $h .= '</optgroup><optgroup label="معدة واحدة">'; foreach ($eq as $e) $h .= '<option value="eq:' . e($e['id']) . '"' . ($sel === 'eq:' . $e['id'] ? ' selected' : '') . '>' . e($e['code'] . ' · ' . $e['name']) . '</option>'; return $h . '</optgroup>'; };
?>
<header class="top"><div class="tt"><h1>تقويم توفر المعدات</h1><p>الحجز يمنع التعارض تلقائياً، وحجز الطقم يحجز معداته الثلاث معاً.</p></div><?php if ($cEd && $eq) echo '<a class="btn" href="#book">+ حجز أو صيانة</a>'; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<section class="card"><div class="bar" style="justify-content:space-between;margin-bottom:12px"><div class="bar"><a class="btn gh sm" href="?p=cal&m=<?= $prev ?>&t=<?= e($tsel) ?>" aria-label="الشهر السابق">›</a><b><?= $AR_M[(int)date('n', $t0)] . ' ' . date('Y', $t0) ?></b><a class="btn gh sm" href="?p=cal&m=<?= $next ?>&t=<?= e($tsel) ?>" aria-label="الشهر التالي">‹</a></div>
<form method="get" class="bar"><input type="hidden" name="p" value="cal"><input type="hidden" name="m" value="<?= $ym ?>"><select name="t" onchange="this.form.submit()"><option value="">كل المعدات</option><?= $tgtOpts($tsel) ?></select></form></div>
<p class="legend" style="margin:0 0 10px"><span><i style="background:#fde3cf"></i>محجوزة</span><span><i style="background:#e5e7eb"></i>صيانة</span><span><i></i>متاحة</span></p>
<?php if (!$eq && !$lgM) echo '<p class="empty">أضف المعدات أولاً من صفحة المعدات.</p>'; else { ?>
<div class="cal"><table><thead><tr><th>المعدة</th><?php for ($d = 1; $d <= $nd; $d++) { $ds = sprintf('%s-%02d', $ym, $d); $w = (int)date('w', strtotime($ds)); echo '<th class="' . ($ds === $today ? 'td' : ($w === 5 ? 'wk' : '')) . '">' . $d . '</th>'; } ?></tr></thead><tbody>
<?php $groups = []; $used = [];
foreach ($crews as $c) { $mem = array_values(array_intersect(array_keys(fl_crew_members($c['id'], $eq)), $selIds)); if ($mem) { $groups[] = [$c['name'], $mem]; $used = array_merge($used, $mem); } }
$rest = array_values(array_diff(array_intersect(array_keys($eq), $selIds), $used)); if ($rest) $groups[] = [$crews && $used ? 'معدات خارج الأطقم' : '', $rest];
foreach ($groups as [$gl, $ids]): if ($gl !== '') echo '<tr><td class="n" colspan="' . ($nd + 1) . '" style="background:var(--bg);font-weight:600">' . e($gl) . '</td></tr>';
foreach ($ids as $id): $e = $eq[$id]; ?>
<tr><td class="n"><span class="en"><?= e($e['code']) ?></span> <span class="mu"><?= e($e['name']) ?></span></td>
<?php for ($d = 1; $d <= $nd; $d++) { $ds = sprintf('%s-%02d', $ym, $d); $b = fl_day_booking($id, $ds, $bk, $eq);
  echo '<td class="' . ($b ? ($b['kind'] === 'maint' ? 'mt' : 'bk') : '') . ($ds === $today ? ' td' : '') . '"' . ($b ? ' title="' . e(($b['kind'] === 'maint' ? 'صيانة' : 'محجوزة') . ': ' . $b['from'] . ' ← ' . $b['to'] . ($b['client'] ? ' · ' . $b['client'] : '')) . '"' : '') . '></td>'; } ?></tr>
<?php endforeach; endforeach;
if ($lgM) { echo '<tr><td class="n" colspan="' . ($nd + 1) . '" style="background:var(--bg);font-weight:600">عقود مُدخلة يدوياً</td></tr>';
  foreach ($lgM as $c) { $t = 'عقد يدوي: ' . $c['from'] . ' ← ' . (($c['to'] ?? '') !== '' ? $c['to'] : $c['from']) . ' · ' . $lgName($c);
    echo '<tr><td class="n"><a class="en" href="?p=lg&amp;c=' . e($c['cid']) . '">' . e($c['no'] !== '' ? $c['no'] : 'عقد يدوي') . '</a> <span class="mu">' . e(mb_substr($c['eq'] ?: $lgName($c), 0, 40)) . '</span></td>';
    for ($d = 1; $d <= $nd; $d++) { $ds = sprintf('%s-%02d', $ym, $d); $in = $ds >= $c['from'] && $ds <= (($c['to'] ?? '') !== '' ? $c['to'] : $c['from']);
      echo '<td class="' . ($in ? 'bk' : '') . ($ds === $today ? ' td' : '') . '"' . ($in ? ' title="' . e($t) . '"' : '') . '></td>'; }
    echo '</tr>'; } } ?></tbody></table></div><?php } ?></section>
<?php if ($cEd && $eq): ?><section class="card" id="book"><h2>حجز أو صيانة</h2>
<form method="post"><?= $hid('bk_save') ?><div class="form w4">
<label class="w2">المعدة أو الطقم<select name="target" required><option value="">اختر</option><?= $tgtOpts($tsel) ?></select></label>
<label>النوع<select name="kind"><option value="rent">تأجير لعميل</option><option value="maint">صيانة</option></select></label>
<label>رقم العرض أو العقد<input name="ref" maxlength="40" dir="ltr"></label>
<label>من<input type="date" name="from" required></label><label>إلى<input type="date" name="to" required></label>
<label>العميل<input name="client" maxlength="120"></label><label>الموقع<input name="site" maxlength="120"></label>
<label class="w4">ملاحظة<input name="note" maxlength="200"></label></div>
<p class="acts" style="margin:12px 0 0"><button>حفظ الحجز</button></p></form></section><?php endif; ?>
<section class="card"><h2>الحجوزات الحالية والقادمة</h2><?php if (!$upcoming && !$lgUp) echo '<p class="empty">لا توجد حجوزات قادمة.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>المعدة / الطقم</th><th>الفترة</th><th>النوع</th><th>العميل والموقع</th><th>المرجع</th><th></th></tr></thead><tbody>
<?php foreach ($upcoming as $b): ?><tr><td><?= e(fl_target_label($b['target'], $eq, $crews)) ?></td><td class="en"><?= e($b['from'] . ' ← ' . $b['to']) ?></td><td><span class="pill <?= $b['kind'] === 'maint' ? 'wr' : 'pr' ?>"><?= $b['kind'] === 'maint' ? 'صيانة' : 'تأجير' ?></span></td><td><?= e(trim($b['client'] . ' · ' . $b['site'], ' ·')) ?></td><td class="en"><?= e($b['ref']) ?></td>
<td><?php if ($cEd) echo '<details><summary class="btn gh sm dg">إلغاء</summary><form method="post" class="bar" style="margin-top:6px">' . $hid('bk_cancel') . '<input type="hidden" name="id" value="' . e($b['id']) . '"><input name="reason" placeholder="السبب" maxlength="200"><button class="btn sm dg">تأكيد الإلغاء</button></form></details>'; ?></td></tr><?php endforeach;
foreach ($lgUp as $c) echo '<tr><td>' . e(mb_substr($c['eq'], 0, 60) ?: '—') . '</td><td class="en">' . e($c['from'] . ' ← ' . (($c['to'] ?? '') !== '' ? $c['to'] : '—')) . '</td><td><span class="pill plain">عقد يدوي</span></td><td>' . e(trim($lgName($c) . ' · ' . ($c['site'] ?? ''), ' ·')) . '</td><td class="en"><a href="?p=lg&amp;c=' . e($c['cid']) . '">' . e($c['no'] !== '' ? $c['no'] : 'عقد يدوي') . '</a></td><td></td></tr>'; ?>
</tbody></table></div><?php } ?></section>
</main>
