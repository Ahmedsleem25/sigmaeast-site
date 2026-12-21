<?php
// Review page for contract numbers of Qoyod invoices (?p=lg&v=ctr), main admin only. Shows the proposal (or the confirmed
// grouping), lets the admin move invoices between contracts of the same client, give an invoice its own contract and rename
// contracts, preview, then confirm. Nothing is saved until «تأكيد». Invoice records are never touched here.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/qc-lib.php';
$QY = qy_all(); $first = empty($QY['ctr']);
$P = qc_propose($QY); $G = $P['groups'];
$post = $GLOBALS['QC_POST'] ?? null; // posted choices after «معاينة» or a refused save
$assign = $post['to'] ?? []; $names = $post['nm'] ?? [];
[$dv, $verr, , $gmap] = array_pad(qc_save($QY, $assign, $names, $meName ?? '', 'معاينة', $today), 4, []);
$cn = fn($code) => $cls[qy_cid($QY, $code)]['name'] ?? ($QY['cus'][$code]['name'] ?? $code);
// targets per client, in the order they will show: every page group of that client, plus invoices given a contract of their own
$tgt = []; foreach ($P['refOf'] as $ref => $gid) { $t = (string)($assign[$ref] ?? $gid); $tid = str_starts_with($t, 'new:') ? 'n' . substr(md5(substr($t, 4)), 0, 9) : $t; $tgt[$QY['inv'][$ref]['code']][$tid][] = $ref; }
foreach ($G as $gid => $g) $tgt[$g['code']][$gid] = $tgt[$g['code']][$gid] ?? [];
uksort($tgt, fn($a, $b) => strcmp($cn($a), $cn($b)));
$noOf = fn($t) => $dv && isset($gmap[$t]) ? ($dv['ctr'][$gmap[$t]]['no'] ?? '') : ($G[$t]['no'] ?? '');
$isNew = fn($t) => !isset($QY['ctr'][$t]);
$nmOf = fn($t, $refs) => $names[$t] ?? ($G[$t]['name'] ?? ($refs ? 'فاتورة ' . $refs[0] : ''));
$nC = 0; $nNew = 0; foreach ($tgt as $code => $ts) foreach ($ts as $t => $refs) if ($refs) { $nC++; if ($isNew($t)) $nNew++; }
$unassigned = count(array_filter($P['refOf'], fn($gid) => !isset($QY['ctr'][$gid])));
?>
<header class="top"><div class="tt"><a class="crumb" href="?p=lg">→ الفواتير والسندات</a><h1><?= $first ? 'اقتراح أرقام العقود' : 'تقسيم العقود' ?></h1>
<p><?= $first ? 'قسّمنا فواتير قيود على عقود حسب العميل واسم المشروع أو رقم العقد المكتوب في وصف الفاتورة. راجعها، وانقل أي فاتورة إلى عقد آخر للعميل نفسه أو اجعلها عقداً مستقلاً، وعدّل الأسماء. لن تُحفظ الأرقام إلا عند الضغط على «تأكيد».' : 'كل فاتورة مربوطة برقم عقد. يمكنك نقل فاتورة بين عقود العميل نفسه أو إعادة تسمية العقد، بسبب مكتوب. رقم العقد لا يتغير ولا يتكرر.' ?></p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . ($okm($msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php if ($verr) echo '<p class="msg e">' . e($verr) . '</p>'; ?>
<div class="kpis"><div class="kpi"><span>عقود</span><b><?= $nC ?></b><small><?= $nNew ? $nNew . ' سيأخذ رقماً عند التأكيد' : 'كلها مؤكدة' ?></small></div>
<div class="kpi"><span>فواتير</span><b><?= count($P['refOf']) ?></b><small><?= $unassigned ? $unassigned . ' ما زالت دون عقد' : 'كلها مربوطة بعقد' ?></small></div>
<div class="kpi"><span>العملاء</span><b><?= count($tgt) ?></b><small>كل عقد لعميل واحد</small></div></div>
<?php if (!$P['refOf']): ?><p class="empty">لا توجد فواتير من قيود بعد. ارفع ملف قيود من صفحة «الفواتير والسندات».</p>
<?php else: ?>
<form method="post" id="qcf"><?= $hid('qc_save') ?>
<?php foreach ($tgt as $code => $ts): $opts = []; foreach ($ts as $t => $refs) if (isset($G[$t])) $opts[$t] = $t; ?>
<section class="card qc"><h2><?= e($cn($code)) ?> <span class="mu en"><?= e($code) ?></span></h2>
<?php foreach ($ts as $t => $refs): if (!$refs) continue; $M = qc_money($QY, $refs, $today); $no = $noOf($t); ?>
<div class="qcc">
<div class="qch"><b class="en num"><?= e($no ?: '—') ?></b><?= $isNew($t) ? ' <span class="pill pr">رقم مقترح</span>' : '' ?> <span class="pill <?= QC_ST[$M['st']][1] ?>"><?= QC_ST[$M['st']][0] ?></span>
<label class="qcn"><span class="sr">اسم العقد</span><input name="nm[<?= e($t) ?>]" maxlength="120" value="<?= e($nmOf($t, $refs)) ?>"<?= $ro ? ' readonly' : '' ?>></label>
<small class="mu"><?= count($refs) ?> فاتورة · الإجمالي <?= money($M['total']) ?> · المدفوع <?= money($M['paid']) ?> · المتبقي <?= money($M['rem']) ?><?= $M['late'] > 0.009 ? ' · المتأخر <b>' . money($M['late']) . '</b>' : '' ?></small></div>
<div class="tbl"><table><thead><tr><th>الفاتورة</th><th>الوصف</th><th>الإجمالي</th><th>المستحق</th><th>سبب وجودها هنا</th><th>العقد</th></tr></thead><tbody>
<?php foreach ($refs as $r): $i = $QY['inv'][$r]; $cur = (string)($assign[$r] ?? $P['refOf'][$r]); $why = $G[$P['refOf'][$r]]['why'][$r] ?? 'gen'; if ($cur !== $P['refOf'][$r]) $why = ''; ?>
<tr><td><b class="en"><?= e($r) ?></b><small class="mu"> <?= ard($i['date']) ?></small><?= $i['draft'] ? ' <span class="pill plain">مسودة</span>' : '' ?></td><td><?= e($i['desc'] ?: '—') ?></td><td><?= money($i['total']) ?></td><td><?= $i['due'] + $i['ret'] > 0.009 ? money($i['due'] + $i['ret']) : '<span class="pill ok">مسدد</span>' ?></td>
<td><small class="<?= in_array($why, ['near', 'one', 'gen'], true) ? 'qcw' : 'mu' ?>"><?= $why !== '' ? QC_WHY[$why] : 'نقلتها إنت' ?></small></td>
<td><select name="to[<?= e($r) ?>]" aria-label="عقد الفاتورة <?= e($r) ?>"<?= $ro ? ' disabled' : '' ?>><?php foreach ($opts as $o) { $n2 = $noOf($o); echo '<option value="' . e($o) . '"' . ($o === $t && !str_starts_with($cur, 'new:') ? ' selected' : '') . '>' . e(($n2 ?: 'عقد') . ' · ' . mb_substr($nmOf($o, $ts[$o] ?? []), 0, 40)) . '</option>'; }
 echo '<option value="new:' . e($r) . '"' . (str_starts_with($cur, 'new:') ? ' selected' : '') . '>عقد مستقل</option>'; ?></select></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php endforeach; ?></section>
<?php endforeach; ?>
<?php if (!$ro): ?><section class="card qcs"><p class="mu" style="margin-top:0">ما كُتب بجانبه «وصف قريب» أو «العميل له مشروع واحد» أو «دون اسم مشروع» تقدير منّا، فراجعه قبل التأكيد. «معاينة» تُحدّث الأرقام والمجاميع دون حفظ أي شيء.</p>
<?php if (!$first): ?><label class="w2" style="display:block;margin-bottom:10px">سبب التعديل<input name="why" maxlength="200" placeholder="مثال: هذه الفاتورة تابعة لمشروع المطار"></label><?php endif; ?>
<p class="acts" style="margin:0"><button name="mode" value="preview" class="s">معاينة</button> <button name="mode" value="save"><?= $first ? 'تأكيد وحفظ أرقام العقود' : 'حفظ التعديل' ?></button> <a class="btn gh" href="?p=lg&v=ctr">رجوع للاقتراح الأصلي</a></p></section><?php endif; ?>
</form>
<?php endif; ?>
</main>
