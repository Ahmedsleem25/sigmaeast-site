<?php
// Invoices and receipts (الفواتير والسندات): Qoyod invoices, receipts and credit notes with their contract numbers, and contracts and payments
// the admin types in by hand. Not part of quotes, system contracts, payments or monthly invoices.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/legacy-lib.php';
$D = lg_all(); $cls = crm_clients(); $ro = sg_previewing();
$okm = fn($m) => preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $m);
$fc = preg_replace('/[^a-f0-9]/', '', $_GET['c'] ?? ''); if (!isset($cls[$fc])) $fc = '';
$eC = $D['ctr'][preg_replace('/[^a-f0-9]/', '', $_GET['lc'] ?? '')] ?? null; $eP = $D['pay'][preg_replace('/[^a-f0-9]/', '', $_GET['lp'] ?? '')] ?? null;
$cname = fn($cid) => $cls[$cid]['name'] ?? 'عميل محذوف';
$ctrLabel = fn($c) => ($c['no'] !== '' ? $c['no'] : mb_substr($c['eq'], 0, 40));
$byName = $cls; uasort($byName, fn($a, $b) => strcmp($a['name'], $b['name']));
$S = lg_sum($D, $fc);
$ctrs = array_filter($D['ctr'], fn($c) => $fc === '' || $c['cid'] === $fc); uasort($ctrs, fn($a, $b) => strcmp($b['date'] ?: $b['from'], $a['date'] ?: $a['from']));
$pays = array_filter($D['pay'], fn($p) => $fc === '' || $p['cid'] === $fc); uasort($pays, fn($a, $b) => strcmp($b['date'], $a['date']));
$q = $fc !== '' ? '&c=' . $fc : '';
$cform = function ($c) use ($hid, $byName, $fc, $q) { $isNew = !$c; $c = $c ?: ['cid' => $fc, 'no' => '', 'date' => '', 'from' => '', 'to' => '', 'eq' => '', 'site' => '', 'total' => '', 'note' => ''];
  ob_start(); ?>
<form method="post" enctype="multipart/form-data"><?= $hid('lg_ctr_save') ?><?php if (!$isNew) echo '<input type="hidden" name="id" value="' . e($c['id']) . '">'; ?>
<div class="form w4">
 <label class="w2">العميل<select name="cid"><option value="">— عميل جديد (اكتب اسمه تحت) —</option><?php foreach ($byName as $x) echo '<option value="' . e($x['id']) . '"' . ($c['cid'] === $x['id'] ? ' selected' : '') . '>' . e($x['name']) . '</option>'; ?></select></label>
 <?php if ($isNew): ?><label>اسم عميل جديد<input name="nname" maxlength="120" placeholder="فقط إذا لم يكن في القائمة"></label>
 <label>جواله<input name="nphone" dir="ltr" inputmode="tel" placeholder="05XXXXXXXX"></label>
 <label>الرقم الموحد (إن وجد)<input name="nunified" dir="ltr" inputmode="numeric" maxlength="10" placeholder="7XXXXXXXXX"></label><?php endif; ?>
 <label>رقم العقد كما هو مكتوب<input name="no" maxlength="40" value="<?= e($c['no']) ?>"></label>
 <label>تاريخ العقد<input type="date" name="date" value="<?= e($c['date']) ?>"></label>
 <label>من<input type="date" name="from" value="<?= e($c['from']) ?>"></label>
 <label>إلى<input type="date" name="to" value="<?= e($c['to']) ?>"></label>
 <label class="w2">المعدات<input name="eq" maxlength="300" value="<?= e($c['eq']) ?>" placeholder="مثال: جريدر SG27-C5 مع مشغّل"></label>
 <label>الموقع<input name="site" maxlength="160" value="<?= e($c['site']) ?>"></label>
 <label>قيمة العقد (ريال)<input name="total" required inputmode="decimal" dir="ltr" value="<?= e($c['total']) ?>"></label>
 <label class="w2">ملاحظة<input name="note" maxlength="400" value="<?= e($c['note']) ?>"></label>
 <label class="w2">صورة العقد (اختياري)<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx"><?= !$isNew && !empty($c['file']) ? '<small class="mu">مرفوع: ' . e($c['file']['o']) . '. ملف جديد يستبدله.</small>' : '' ?></label>
</div><p class="acts" style="margin:12px 0 0"><button><?= $isNew ? 'إضافة العقد' : 'حفظ' ?></button><?php if (!$isNew) echo ' <a class="btn gh" href="?p=lg' . $q . '">إلغاء</a>'; ?></p></form>
<?php return ob_get_clean(); };
$pform = function ($p) use ($hid, $byName, $D, $fc, $q, $cname, $ctrLabel) { $isNew = !$p; $p = $p ?: ['lc' => '', 'cid' => $fc, 'date' => date('Y-m-d'), 'amount' => '', 'method' => 'bank', 'ref' => '', 'note' => ''];
  $cs = $D['ctr']; uasort($cs, fn($a, $b) => strcmp($cname($a['cid']) . $a['no'], $cname($b['cid']) . $b['no']));
  ob_start(); ?>
<form method="post" enctype="multipart/form-data"><?= $hid('lg_pay_save') ?><?php if (!$isNew) echo '<input type="hidden" name="id" value="' . e($p['id']) . '">'; ?>
<div class="form w4">
 <label class="w2">العقد<select name="lc"><option value="">— بدون عقد محدد —</option><?php foreach ($cs as $c) if ($fc === '' || $c['cid'] === $fc) { $left = $c['total'] - lg_paid($D, $c['id']); echo '<option value="' . e($c['id']) . '"' . ($p['lc'] === $c['id'] ? ' selected' : '') . '>' . e($cname($c['cid']) . ' · ' . $ctrLabel($c) . ' · المتبقي ' . number_format($left, 2)) . '</option>'; } ?></select></label>
 <label class="w2">أو العميل (إذا كانت بدون عقد)<select name="cid"><option value="">—</option><?php foreach ($byName as $x) echo '<option value="' . e($x['id']) . '"' . ($p['cid'] === $x['id'] && $p['lc'] === '' ? ' selected' : '') . '>' . e($x['name']) . '</option>'; ?></select></label>
 <label>التاريخ<input type="date" name="date" required value="<?= e($p['date']) ?>"></label>
 <label>المبلغ (ريال)<input name="amount" required inputmode="decimal" dir="ltr" value="<?= e($p['amount']) ?>"></label>
 <label>الطريقة<select name="method"><?php foreach (LG_METHODS as $k => $l) echo '<option value="' . $k . '"' . ($p['method'] === $k ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
 <label>رقم الحوالة أو الإيصال<input name="ref" maxlength="80" dir="auto" value="<?= e($p['ref']) ?>"></label>
 <label class="w2">ملاحظة<input name="note" maxlength="300" value="<?= e($p['note']) ?>"></label>
 <label class="w2">صورة الإيصال (اختياري)<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp"><?= !$isNew && !empty($p['file']) ? '<small class="mu">مرفوع: ' . e($p['file']['o']) . '. ملف جديد يستبدله.</small>' : '' ?></label>
</div><p class="acts" style="margin:12px 0 0"><button><?= $isNew ? 'إضافة الدفعة' : 'حفظ' ?></button><?php if (!$isNew) echo ' <a class="btn gh" href="?p=lg' . $q . '">إلغاء</a>'; ?></p></form>
<?php return ob_get_clean(); };
$del = fn($a, $id) => '<details style="display:inline-block"><summary class="btn gh sm dg">حذف</summary><form method="post" class="bar" style="margin-top:6px">' . $hid($a) . '<input type="hidden" name="id" value="' . e($id) . '"><input name="reason" required minlength="3" placeholder="سبب الحذف"><button class="btn sm dg">تأكيد</button></form></details>';
?>
<?php if (($_GET['v'] ?? '') === 'ctr') { require __DIR__ . '/qc.page.php'; return; } ?>
<header class="top"><div class="tt"><h1>الفواتير والسندات</h1><p>فواتير وسندات وإشعارات قيود، والعقود والدفعات اللي بتدخلها بإيدك، كلها بأرقام عقود. للأدمن فقط، ولا يراها العملاء ولا تدخل في الفواتير الشهرية.</p></div><?php if (!$ro): ?><a class="btn" href="#addc">+ عقد يدوي</a><?php endif; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . ($okm($msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<section class="card"><form method="get" class="bar" style="margin:0"><input type="hidden" name="p" value="lg"><label>العميل <select name="c" onchange="this.form.submit()"><option value="">كل العملاء</option><?php foreach ($byName as $x) echo '<option value="' . e($x['id']) . '"' . ($fc === $x['id'] ? ' selected' : '') . '>' . e($x['name']) . '</option>'; ?></select></label><noscript><button class="sm">عرض</button></noscript><?php if ($fc) echo ' <a class="btn gh sm" href="?p=cl&c=' . e($fc) . '">صفحة العميل</a>'; ?></form>
<dl class="facts" id="lgsum" style="margin:14px 0 0">
 <div><dt>العقود المُدخلة يدوياً</dt><dd class="num"><?= $S['n'] ?></dd></div>
 <div><dt>قيمة العقود</dt><dd><?= money($S['total']) ?> <small>ريال</small></dd></div>
 <div><dt>المحصّل</dt><dd><?= money($S['paid']) ?> <small><?= $S['np'] ?> دفعة</small></dd></div>
 <div><dt>المتبقي على العقود</dt><dd><?= money($S['rem']) ?> <small>ريال</small></dd></div>
</dl></section>
<?php if ($ro) echo '<p class="note">أنت في وضع المعاينة، والإضافة متوقفة فيه.</p>'; ?>
<?php if ($eC && !$ro): ?><section class="card" id="edc"><h2>تعديل عقد</h2><?= $cform($eC) ?></section><?php endif; ?>
<?php if ($eP && !$ro): ?><section class="card" id="edp"><h2>تعديل دفعة</h2><?= $pform($eP) ?></section><?php endif; ?>
<section class="card" id="lgc"><h2>العقود المُدخلة يدوياً <span class="mu"><?= count($ctrs) ?></span></h2><?php if (!$ctrs) echo '<p class="empty">لا توجد عقود مُدخلة يدوياً' . ($fc ? ' لهذا العميل' : '') . ' بعد.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>العقد</th><th>العميل</th><th>المدة</th><th>المعدات</th><th>القيمة</th><th>المحصّل</th><th>المتبقي</th><th></th></tr></thead><tbody>
<?php foreach ($ctrs as $c): $pd = lg_paid($D, $c['id']); $left = $c['total'] - $pd; ?>
<tr><td><b><?= e($c['no'] ?: '—') ?></b><?= $c['date'] ? '<small class="mu"> ' . ard($c['date']) . '</small>' : '' ?><?= !empty($c['file']) ? ' <a class="sm" target="_blank" rel="noopener" href="?file=lg&k=ctr&id=' . e($c['id']) . '">الملف</a>' : '' ?></td>
<td><a href="?p=lg&c=<?= e($c['cid']) ?>"><?= e($cname($c['cid'])) ?></a></td><td><?= $c['from'] || $c['to'] ? ard($c['from']) . ' ← ' . ard($c['to']) : '—' ?></td><td><?= e($c['eq'] ?: '—') ?><?= $c['site'] ? '<small class="mu"> · ' . e($c['site']) . '</small>' : '' ?></td>
<td><?= money($c['total']) ?></td><td><?= money($pd) ?></td><td><?= $left > 0.009 ? '<span class="pill wr">' . money($left) . '</span>' : '<span class="pill ok">مسدد</span>' ?></td>
<td class="acts"><?php if (!$ro) echo '<a class="btn gh sm" href="?p=lg' . $q . '&lc=' . e($c['id']) . '#edc">تعديل</a> ' . $del('lg_ctr_del', $c['id']); ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?></section>
<section class="card" id="lgp"><h2>الدفعات المُدخلة يدوياً <span class="mu"><?= count($pays) ?></span></h2><?php if (!$pays) echo '<p class="empty">لا توجد دفعات مُدخلة يدوياً' . ($fc ? ' لهذا العميل' : '') . ' بعد.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>التاريخ</th><th>العميل</th><th>العقد</th><th>المبلغ</th><th>الطريقة</th><th>ملاحظة</th><th></th></tr></thead><tbody>
<?php foreach ($pays as $p): $c = $D['ctr'][$p['lc']] ?? null; ?>
<tr><td><?= ard($p['date']) ?></td><td><a href="?p=lg&c=<?= e($p['cid']) ?>"><?= e($cname($p['cid'])) ?></a></td><td><?= $c ? e($ctrLabel($c)) : '<span class="mu">بدون عقد</span>' ?></td><td><?= money($p['amount']) ?></td>
<td><?= LG_METHODS[$p['method']] ?? '' ?><?= $p['ref'] !== '' ? '<small class="mu en"> ' . e($p['ref']) . '</small>' : '' ?></td><td><?= e($p['note']) ?><?= !empty($p['file']) ? ' <a class="sm" target="_blank" rel="noopener" href="?file=lg&k=pay&id=' . e($p['id']) . '">الإيصال</a>' : '' ?></td>
<td class="acts"><?php if (!$ro) echo '<a class="btn gh sm" href="?p=lg' . $q . '&lp=' . e($p['id']) . '#edp">تعديل</a> ' . $del('lg_pay_del', $p['id']); ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?></section>
<?php require_once __DIR__ . '/../../api/qc-lib.php'; $QY = qy_all(); $QS = qy_sum($QY, $fc); $QCof = qc_of($QY);
$qinv = array_filter($QY['inv'], fn($i) => $fc === '' || qy_cid($QY, $i['code']) === $fc); uasort($qinv, fn($a, $b) => strcmp($b['date'], $a['date']) ?: strnatcmp($b['ref'], $a['ref']));
$qcn = fn($code) => $cls[qy_cid($QY, $code)]['name'] ?? ($QY['cus'][$code]['name'] ?? $code);
$qlast = end($QY['imports']) ?: null;
// hand edit of one Qoyod document (main admin): ?qe=inv:INV76, rcpt:REF or crn:REF
[$qeK, $qeR] = array_pad(explode(':', (string)($_GET['qe'] ?? ''), 2), 2, ''); $qeR = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', $qeR));
$qeRec = !$ro && isset(QY_EDIT[$qeK]) ? ($QY[$qeK][$qeR] ?? null) : null;
$qeLink = fn($k, $r) => $ro ? '' : '<a class="btn gh sm" href="?p=lg' . $q . '&qe=' . $k . ':' . e($r) . '#qed">تعديل</a>';
$qeHist = function ($r, $k) { if (empty($r['hist'])) return ''; $o = '<details class="qh"><summary class="pill pr">عُدّلت ' . count($r['hist']) . '×</summary><ul>';
  foreach (array_reverse($r['hist']) as $h) { $parts = []; foreach ($h['new'] as $f => $v) { $ov = $h['old'][$f] ?? ''; $fmt = fn($x) => is_bool($x) ? ($x ? 'نعم' : 'لا') : (is_float($x) || is_int($x) ? number_format((float)$x, 2) : ($x === '' ? '—' : $x)); $parts[] = e(QY_EDIT[$k][$f] ?? $f) . ': ' . e($fmt($ov)) . ' ← ' . e($fmt($v)); }
    $o .= '<li><small class="mu">' . e(substr($h['at'], 0, 16)) . ' · ' . e($h['by']) . '</small><br>' . implode('<br>', $parts) . '<br><small>السبب: ' . e($h['why']) . '</small></li>'; }
  return $o . '</ul></details>'; }; ?>
<?php if ($qeRec): $r = $qeRec; $k = $qeK; ?>
<section class="card" id="qed"><h2>تعديل <?= QY_KINDS[$k] ?> <b class="en"><?= e($r['ref']) ?></b> <span class="mu"><?= e($qcn($r['code'] ?? '')) ?></span></h2>
<p class="mu" style="margin-top:0">تقدر تعدّل أي خانة، الرقم كمان. القيم اللي قبل التعديل بتتحفظ في سجل التعديلات، وبنحتفظ بنسخة من ملف قيود قبل أول تعديل في اليوم، ورفع ملف قيود بعد كده مش هيغيّر اللي عدّلته.</p>
<form method="post"><?= $hid('qy_edit') ?><input type="hidden" name="kind" value="<?= $k ?>"><input type="hidden" name="oref" value="<?= e($r['ref']) ?>">
<div class="form w4">
<?php foreach (QY_EDIT[$k] as $f => $lbl): $v = $r[$f] ?? '';
  if ($f === 'draft') echo '<label class="ck"><input type="checkbox" name="draft" value="1"' . (!empty($v) ? ' checked' : '') . '> مسودة (ما بتتحسبش)</label>';
  elseif ($f === 'ref') echo '<label>' . $lbl . '<input name="ref" required maxlength="30" dir="ltr" class="en" pattern="[A-Za-z0-9][A-Za-z0-9\-]*" value="' . e($v) . '"></label>';
  elseif ($f === 'notax') echo '<label>' . $lbl . ' (ريال)<input name="notax" inputmode="decimal" dir="ltr" value="' . e(number_format((float)$v, 2, '.', '')) . '"><small class="mu">الجزء اللي مفيش عليه ضريبة، لو موجود</small></label>';
  elseif ($f === 'desc') echo '<label class="w2">' . $lbl . '<input name="desc" maxlength="300" value="' . e($v) . '"></label>';
  elseif (in_array($f, ['date', 'due_on', 'ret_on'], true)) echo '<label>' . $lbl . '<input type="date" name="' . $f . '" value="' . e($v) . '"' . ($f === 'date' ? ' required' : '') . '></label>';
  else echo '<label>' . $lbl . ' (ريال)<input name="' . $f . '" required inputmode="decimal" dir="ltr" value="' . e(is_numeric($v) ? number_format((float)$v, 2, '.', '') : $v) . '"></label>';
endforeach; ?>
 <label class="w2">سبب التعديل<input name="why" required minlength="3" maxlength="200" placeholder="مثال: العميل دفع باقي الفاتورة بتحويل"></label>
</div><?php if (isset(QY_EDIT[$k]['vat'])): ?><p class="mu" style="margin:10px 0 0;font-size:13px">الإجمالي = الخاضع للضريبة + غير الخاضع + الضريبة. <button type="button" class="btn gh sm" id="qvat">احسب الضريبة 15% والإجمالي</button></p>
<script>document.getElementById('qvat').onclick=function(){const f=this.closest('form'),n=x=>parseFloat((f[x].value||'0').replace(/,/g,''))||0,v=Math.round(n('net')*15)/100;f.vat.value=v.toFixed(2);f.total.value=(n('net')+n('notax')+v).toFixed(2)};</script><?php endif; ?>
<p class="acts" style="margin:12px 0 0"><button>حفظ التعديل</button> <a class="btn gh" href="?p=lg<?= $q ?>#qy">إلغاء</a></p></form>
<details style="margin-top:12px"><summary class="btn dg sm" style="display:inline-flex">حذف <?= QY_KINDS[$k] ?></summary><form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-top:8px"><?= $hid('qy_del') ?><input type="hidden" name="kind" value="<?= $k ?>"><input type="hidden" name="oref" value="<?= e($r['ref']) ?>"><label style="flex:1;min-width:220px">سبب الحذف<input name="why" required minlength="3" maxlength="200"></label><button class="dg">حذف نهائي من الحسابات</button></form><p class="mu" style="font-size:13px;margin:6px 0 0">بتفضل نسخة منه محفوظة في الملف وسجل النشاط.</p></details>
<?= $qeHist($r, $k) ?></section>
<?php endif; ?>
<?php $qst = in_array($_GET['st'] ?? '', ['late', 'run', 'done'], true) ? $_GET['st'] : '';
$QCs = []; foreach ((array)($QY['ctr'] ?? []) as $c) if (!empty($c['refs']) && ($fc === '' || qy_cid($QY, $c['code']) === $fc)) $QCs[] = $c + ['M' => qc_money($QY, $c['refs'], $today)];
usort($QCs, fn($a, $b) => strnatcmp($b['no'], $a['no']));
$qcnt = fn($s) => count(array_filter($QCs, fn($c) => $s === '' || $c['M']['st'] === $s));
$qfree = count(array_filter($qinv, fn($i) => !isset($QCof[$i['ref']]))); ?>
<section class="card" id="qct"><h2>العقود <span class="mu"><?= count($QCs) ?> عقد</span><?php if (!$ro && $QY['inv']) echo ' <a href="?p=lg&v=ctr">' . (empty($QY['ctr']) ? 'راجع اقتراح أرقام العقود' : 'تعديل تقسيم العقود') . '</a>'; ?></h2>
<?php if (empty($QY['ctr'])): ?><p class="<?= $QY['inv'] ? 'msg' : 'empty' ?>" style="margin:0"><?= $QY['inv'] ? 'فواتير قيود لسه من غير أرقام عقود. جهزت لك اقتراح يقسمها على عقود حسب العميل والمشروع، ومفيش حاجة هتتحفظ غير لما تأكد.' : 'لا توجد فواتير من قيود بعد.' ?><?php if ($QY['inv'] && !$ro) echo ' <a class="btn sm" href="?p=lg&v=ctr">راجع الاقتراح</a>'; ?></p>
<?php else: ?><?php if ($qfree && !$ro) echo '<p class="msg e" style="margin:0 0 10px">' . $qfree . ' فاتورة لسه من غير عقد. <a href="?p=lg&v=ctr">اربطها بعقد</a></p>'; ?>
<div class="bar"><nav class="tabs" aria-label="حالة العقد"><?php foreach (['' => 'الكل', 'late' => 'متأخر', 'run' => 'شغّال', 'done' => 'منتهي'] as $k => $l) echo '<a href="?p=lg' . $q . ($k !== '' ? '&st=' . $k : '') . '#qct"' . ($k === $qst ? ' aria-current="page"' : '') . '>' . $l . ' <span class="num">' . $qcnt($k) . '</span></a>'; ?></nav></div>
<div class="tbl"><table><thead><tr><th>رقم العقد</th><th>العميل</th><th>العقد</th><th>الفواتير</th><th>الإجمالي (ريال)</th><th>المدفوع</th><th>المتبقي</th><th>المتأخر</th><th>الحالة</th></tr></thead><tbody>
<?php foreach ($QCs as $c) if ($qst === '' || $c['M']['st'] === $qst) { $M = $c['M']; echo '<tr><td><b class="en num">' . e($c['no']) . '</b></td><td><a href="?p=lg&c=' . e(qy_cid($QY, $c['code'])) . '#qct">' . e($qcn($c['code'])) . '</a></td><td>' . e($c['name']) . (!empty($c['hist']) ? ' <small class="mu">عُدّل ' . count($c['hist']) . '×</small>' : '') . '</td><td class="num">' . $M['n'] . ($M['drafts'] ? '<small class="mu"> + ' . $M['drafts'] . ' مسودة</small>' : '') . '</td><td><b>' . money($M['total']) . '</b></td><td>' . money($M['paid']) . '</td><td>' . ($M['rem'] > 0.009 ? money($M['rem']) : '<span class="pill ok">خالص</span>') . '</td><td>' . ($M['late'] > 0.009 ? '<b>' . money($M['late']) . '</b>' : '<span class="mu">—</span>') . '</td><td><span class="pill ' . QC_ST[$M['st']][1] . '">' . QC_ST[$M['st']][0] . '</span></td></tr>'; } ?>
</tbody></table></div>
<p class="mu" style="font-size:13px;margin:10px 0 0">متأخر: فيه مبلغ عدى ميعاده. شغّال: فيه متبقي لسه ميعاده ما جاش، أو آخر فاتورة من أقل من 45 يوم. منتهي: كله مدفوع ومفيش فواتير قريبة.</p><?php endif; ?></section>
<section class="card" id="qy"><h2>فواتير قيود <span class="mu"><?= count($qinv) ?> فاتورة</span></h2>
<p class="mu" style="margin-top:0">الفاتورة بتستحق بعد شهر من تاريخها، وحجز جودة الأعمال بعد سنة من تاريخ الفاتورة. المسودات ما بتتحسبش.<?= $qlast ? ' آخر ملف: ' . e($qlast['file']) . ' · ' . strip_tags(ard(substr($qlast['at'], 0, 10))) . ' · ' . e($qlast['by']) : '' ?></p>
<?php if ($QS['n']): ?><dl class="facts" style="margin:0 0 14px"><div><dt>إجمالي الفواتير</dt><dd><?= money($QS['total']) ?> <small>ريال · منها ضريبة <?= money($QS['vat']) ?></small></dd></div><div><dt>المدفوع</dt><dd><?= money($QS['paid']) ?> <small>ريال</small></dd></div><div><dt>المستحق</dt><dd><?= money($QS['due']) ?> <small>ريال</small></dd></div><div><dt>حجز جودة الأعمال</dt><dd><?= money($QS['ret']) ?> <small>ريال</small></dd></div></dl><?php endif; ?>
<?php if (!$qinv) echo '<p class="empty">لا توجد فواتير من قيود' . ($fc ? ' لهذا العميل' : '') . ' بعد.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>الفاتورة</th><th>العقد</th><th>العميل</th><th>الوصف</th><th>قبل الضريبة</th><th>الضريبة</th><th>الإجمالي</th><th>المدفوع</th><th>المستحق</th><th>حجز الجودة</th><th></th></tr></thead><tbody>
<?php foreach ($qinv as $i): $lateD = !$i['draft'] && $i['due'] > 0.009 && $i['due_on'] < $today; $lateR = !$i['draft'] && $i['ret'] > 0.009 && $i['ret_on'] < $today; ?>
<tr><td><b class="en"><?= e($i['ref']) ?></b><small class="mu"> <?= ard($i['date']) ?></small><?= $i['draft'] ? ' <span class="pill plain">مسودة</span>' : '' ?></td><td><?= isset($QCof[$i['ref']]) ? '<span class="en num">' . e($QCof[$i['ref']]['no']) . '</span>' : '<span class="mu">—</span>' ?></td><td><a href="?p=lg&c=<?= e(qy_cid($QY, $i['code'])) ?>#qy"><?= e($qcn($i['code'])) ?></a></td><td><?= e($i['desc'] ?: '—') ?></td>
<td><?= money($i['net']) ?></td><td><?= money($i['vat']) ?></td><td><b><?= money($i['total']) ?></b></td><td><?= money($i['paid']) ?></td>
<td><?= $i['due'] > 0.009 ? '<span class="pill ' . ($lateD ? 'dg' : 'wr') . '">' . money($i['due']) . '</span><small class="mu"> ' . ($lateD ? 'متأخر من ' : 'يستحق ') . ard($i['due_on']) . '</small>' : '<span class="pill ok">مسدد</span>' ?></td>
<td><?= $i['ret'] > 0.009 ? '<span class="pill ' . ($lateR ? 'dg' : 'plain') . '">' . money($i['ret']) . '</span><small class="mu"> ' . ($lateR ? 'متأخر من ' : 'يستحق ') . ard($i['ret_on']) . '</small>' : '<span class="mu">—</span>' ?></td><td class="acts"><?= $qeLink('inv', $i['ref']) ?><?= $qeHist($i, 'inv') ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?>
<?php $qr = array_filter($QY['rcpt'], fn($x) => $fc === '' || qy_cid($QY, $x['code'] ?? '') === $fc); uasort($qr, fn($a, $b) => strcmp($b['date'], $a['date']) ?: strnatcmp($b['ref'], $a['ref']));
$qc = array_filter($QY['crn'], fn($x) => $fc === '' || qy_cid($QY, $x['code'] ?? '') === $fc); uasort($qc, fn($a, $b) => strcmp($b['date'], $a['date']) ?: strnatcmp($b['ref'], $a['ref'])); ?>
<details class="qx" id="qyr"<?= $qeK === 'rcpt' ? ' open' : '' ?>><summary>سندات القبض <span class="mu"><?= count($qr) ?></span></summary>
<?php if (!$qr) echo '<p class="empty">لا توجد سندات.</p>'; else { ?><div class="tbl"><table><thead><tr><th>السند</th><th>العميل</th><th>الوصف</th><th>المبلغ</th><th></th></tr></thead><tbody>
<?php foreach ($qr as $x): ?><tr><td><b class="en"><?= e($x['ref']) ?></b><small class="mu"> <?= ard($x['date']) ?></small></td><td><?= e($qcn($x['code'] ?? '')) ?></td><td><?= e($x['desc'] ?: '—') ?></td><td><b><?= money($x['amount']) ?></b></td><td class="acts"><?= $qeLink('rcpt', $x['ref']) ?><?= $qeHist($x, 'rcpt') ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?></details>
<details class="qx" id="qyc"<?= $qeK === 'crn' ? ' open' : '' ?>><summary>الإشعارات الدائنة <span class="mu"><?= count($qc) ?></span></summary>
<?php if (!$qc) echo '<p class="empty">لا توجد إشعارات.</p>'; else { ?><div class="tbl"><table><thead><tr><th>الإشعار</th><th>العميل</th><th>الوصف</th><th>الإجمالي</th><th>المستحق</th><th></th></tr></thead><tbody>
<?php foreach ($qc as $x): ?><tr><td><b class="en"><?= e($x['ref']) ?></b><small class="mu"> <?= ard($x['date']) ?></small></td><td><?= e($qcn($x['code'] ?? '')) ?></td><td><?= e($x['desc'] ?: '—') ?></td><td><b><?= money($x['total']) ?></b></td><td><?= money($x['due']) ?></td><td class="acts"><?= $qeLink('crn', $x['ref']) ?><?= $qeHist($x, 'crn') ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?></details>
<p class="mu" style="font-size:13px;margin:10px 0 0">المدفوع على كل فاتورة محسوب في سندات القبض. سندات الصرف للموردين مش داخلة. التعديل للأدمن الرئيسي بس، وبسبب مكتوب.</p>
<?php if (!$ro): ?><form method="post" enctype="multipart/form-data" class="bar" style="margin-top:14px"><?= $hid('qy_import') ?><label>ملف قيود (.md بنفس شكل الملف الأول)<input type="file" name="file" required accept=".md,.txt"></label><button class="s">رفع وإدخال</button></form>
<p class="mu" style="font-size:13px;margin:6px 0 0">الرفع بيضيف الفواتير اللي لسه ما دخلتش ويحدّث المدفوع والمستحق للفواتير اللي دخلت قبل كده، والعميل اللي مش موجود بيتضاف. مفيش حاجة تانية بتتمسح أو تتغير.</p><?php endif; ?></section>
<?php if (!$ro): ?>
<section class="card" id="addc"><h2>إضافة عقد يدوي</h2><p class="mu" style="margin-top:0">اختر العميل، أو اكتب اسم عميل جديد فيُضاف لقائمة العملاء. لا يحتاج عرض سعر ولا موافقة.</p><?= $cform(null) ?></section>
<section class="card" id="addp"><h2>إضافة دفعة يدوية</h2><p class="mu" style="margin-top:0">اربط الدفعة بعقدها حتى يُحسب المتبقي، أو اختر العميل فقط إذا لم يكن لها عقد.</p><?= $pform(null) ?></section>
<?php endif; ?>
</main>
