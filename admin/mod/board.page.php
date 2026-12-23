<?php
// Work board (?p=board): requests as cards in six columns (final design file, 20 Dec 2026), moved by drag and drop or by the «نقل إلى» list on each card.
// Moves into or out of «معتمد» and «عقد», or of a request with money paid, ask for a confirmation; the server checks every rule again.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/board-lib.php';
$bdC = sd_contracts(); $ro = sg_previewing() || !can('req', 'edit'); $ask = $GLOBALS['BD_ASK'] ?? null;
$okm2 = fn($m) => preg_match('/^(تم|حُ)/u', $m);
$cols = array_fill_keys(array_keys(BD_COLS), []); $closed = 0;
foreach ($reqs as $r) { $c = bd_col($r, $bdC); if ($c === null) { $closed++; continue; } $cols[$c][] = $r; }
foreach ($cols as &$L) usort($L, fn($a, $b) => strcmp($b['ts'] ?? '', $a['ts'] ?? '')); unset($L);
$val = function ($r) use ($quotes) { $q = $quotes[$r['id']] ?? null; return $q ? qs_totals($q)['total'] : 0; };
$ageD = fn($r) => max(0, (int)floor((time() - strtotime($r['ts'] ?? 'now')) / 86400));
$bdName = []; foreach ($reqs as $r) $bdName[$r['id']] = ($r['name'] ?? '') ?: 'عميل بدون اسم';
?>
<header class="top"><div class="tt"><h1>لوحة العمل</h1><p>كل طلب بطاقة. اسحبه إلى عمود آخر أو اختر من «نقل إلى». النقل إلى «معتمد» يتم بموافقة العميل من رابطه، و«عقد» بعد إصدار العقد من صفحة الطلب، و«تفعيل وتسليم» بعد اعتماد العقد الموقع أو التسليم. أي نقل فيه اعتماد أو مبالغ أو عقد يطلب تأكيداً ويُسجل.</p></div><?php if (can('req', 'add')): ?><a class="btn" href="?p=req#add">+ طلب جديد</a><?php endif; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . ($okm2($msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php if ($ask && isset($bdName[$ask['id']])): ?><section class="card att" id="bdask"><h2>تأكيد النقل</h2><p style="margin:0 0 12px">نقل طلب <b><?= e($bdName[$ask['id']]) ?></b> إلى «<?= e(BD_COLS[$ask['to']][0]) ?>». سيُسجل هذا النقل في سجل النشاط.</p>
<form method="post"><?= $hid('board_move') ?><input type="hidden" name="id" value="<?= e($ask['id']) ?>"><input type="hidden" name="to" value="<?= e($ask['to']) ?>"><input type="hidden" name="confirm" value="1"><button>تأكيد النقل</button> <a class="btn gh" href="?p=board">إلغاء</a></form></section><?php endif; ?>
<div class="bd" id="bd">
<?php foreach (BD_COLS as $ck => [$cl]): $sum = array_sum(array_map($val, $cols[$ck])); ?>
<section class="bdc" data-col="<?= $ck ?>" aria-label="<?= e($cl) ?>"><h2><?= e($cl) ?> <span class="num"><?= count($cols[$ck]) ?></span><?php if ($sum > 0) echo '<small class="num">' . number_format($sum, 2) . '</small>'; ?></h2>
<div class="bdl">
<?php if (!$cols[$ck]) echo '<p class="mu bde">لا توجد طلبات</p>'; foreach ($cols[$ck] as $r): $v = $val($r); $ag = $ageD($r); $ct = bd_contract_of($r['id'], $bdC); ?>
<article class="bdk" draggable="<?= $ro ? 'false' : 'true' ?>" data-id="<?= e($r['id']) ?>" data-col="<?= $ck ?>" data-money="<?= bd_has_money($quotes[$r['id']] ?? [], $r['id']) ? 1 : 0 ?>">
<a href="?q=<?= e($r['id']) ?>"><b><?= e($bdName[$r['id']]) ?></b></a>
<span class="mu"><?= e(mb_substr($r['equipment'] ?? '', 0, 60)) ?><?= ($r['city'] ?? '') !== '' ? ' · ' . e($r['city']) : '' ?></span>
<span class="bdm"><?= $v > 0 ? '<b class="num">' . number_format($v, 2) . '</b> ريال' : '<span class="mu">بدون عرض</span>' ?><?= ($r['status'] ?? '') === 'طلب تعديل' ? ' <span class="pill wr">طلب تعديل</span>' : '' ?><?= $ct ? ' <span class="pill ok en">' . e($ct['no']) . '</span>' . ($ck === 'live' ? ' <span class="pill ok">' . (($r['status'] ?? '') === 'تم التسليم' ? 'تم التسليم' : 'مفعّل') . '</span>' : '') : '' ?><span class="w<?= $ck === 'new' && $ag >= 1 ? ' dg' : '' ?>"><?= $ag ? 'من ' . $ag . ' يوم' : 'النهاردة' ?></span></span>
<?php if (!$ro && !in_array($ck, BD_FIXED, true)): ?><form method="post" class="bdf"><?= $hid('board_move') ?><input type="hidden" name="id" value="<?= e($r['id']) ?>"><label><span class="sr">نقل إلى</span><select name="to"><?php foreach (BD_COLS as $k2 => [$l2]) if ($k2 !== $ck && !in_array($k2, BD_FIXED, true)) echo '<option value="' . $k2 . '">' . e($l2) . '</option>'; ?></select></label><button class="s sm">نقل</button></form><?php endif; ?>
</article>
<?php endforeach; ?></div></section>
<?php endforeach; ?>
</div>
<?php if ($closed) echo '<p class="mu" style="font-size:13px;margin:0">' . $closed . ' الطلب المقفل (المحصّل أو الملغى) لا يظهر هنا. تجده في صفحة الطلبات.</p>'; ?>
<?php if (!$ro): ?>
<form method="post" id="bdgo" hidden><?= $hid('board_move') ?><input type="hidden" name="id"><input type="hidden" name="to"><input type="hidden" name="confirm"></form>
<dialog id="bdq" aria-labelledby="bdqt"><h2 id="bdqt">تأكيد النقل</h2><p id="bdqx"></p><p class="acts"><button type="button" id="bdqy">تأكيد النقل</button> <button type="button" class="gh" id="bdqn">إلغاء</button></p></dialog>
<script>
(function(){const G=['ok','ctr','live'],L=<?= json_encode(array_map(fn($c) => $c[0], BD_COLS), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,f=document.getElementById('bdgo'),dq=document.getElementById('bdq');let drag=null;
const go=(id,to,c)=>{f.elements['id'].value=id;f.elements['to'].value=to;f.elements['confirm'].value=c?'1':'';f.submit()};
document.querySelectorAll('.bdk[draggable=true]').forEach(k=>{k.addEventListener('dragstart',e=>{drag=k;k.classList.add('dg');e.dataTransfer.setData('text/plain',k.dataset.id)});k.addEventListener('dragend',()=>{k.classList.remove('dg');document.querySelectorAll('.bdc.ov').forEach(c=>c.classList.remove('ov'))})});
document.querySelectorAll('.bdc').forEach(c=>{c.addEventListener('dragover',e=>{if(drag&&drag.dataset.col!==c.dataset.col){e.preventDefault();c.classList.add('ov')}});c.addEventListener('dragleave',()=>c.classList.remove('ov'));
 c.addEventListener('drop',e=>{e.preventDefault();c.classList.remove('ov');if(!drag)return;const id=drag.dataset.id,from=drag.dataset.col,to=c.dataset.col;if(from===to)return;
  if(G.includes(to)||G.includes(from)||drag.dataset.money==='1'){document.getElementById('bdqx').textContent='نقل «'+drag.querySelector('b').textContent+'» من «'+L[from]+'» إلى «'+L[to]+'». سيُسجل هذا النقل في سجل النشاط.';dq.showModal();document.getElementById('bdqy').onclick=()=>{dq.close();go(id,to,1)};}
  else go(id,to,0)})});
document.getElementById('bdqn').onclick=()=>dq.close();})();
</script><?php endif; ?>
</main>
