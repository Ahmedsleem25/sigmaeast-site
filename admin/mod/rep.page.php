<?php
if (!defined('SIGMA_DATA')) exit;
// Collection reports (Ahmed, 23 Dec 2026): a report for any period on the page, as a PDF, by e-mail to the registered addresses or one typed address,
// or shared to WhatsApp (the PDF itself on a phone, or WhatsApp with the message and the file downloaded on a computer).
// Below: who receives the automatic reports and when. Read-only on the money records.
require_once __DIR__ . '/../../api/rep-lib.php';
$rc = rep_cfg(); $ro = sg_previewing();
$rk = in_array($_GET['k'] ?? '', ['day', 'month', 'range'], true) ? $_GET['k'] : 'month';
$ra = (string)($_GET['a'] ?? ''); $rb = (string)($_GET['b'] ?? '');
$RP = rep_period($rk, $ra, $rb); $R = rep_data($RP);
$qa = $RP['kind'] === 'month' ? substr($RP['from'], 0, 7) : $RP['from']; $qb = $RP['kind'] === 'range' ? $RP['to'] : '';
$pdfU = '?file=rep&k=' . $RP['kind'] . '&a=' . rawurlencode($qa) . ($qb !== '' ? '&b=' . rawurlencode($qb) : '');
$today = date('Y-m-d'); $tm = substr($today, 0, 7);
$sends = array_slice(array_reverse(array_filter(ml_all_rep())), 0, 12);
function ml_all_rep() { require_once __DIR__ . '/../../api/maillog-lib.php'; return array_filter(ml_all(), fn($m) => ($m['kind'] ?? '') === 'rep'); }
?>
<header class="top"><div class="tt"><h1>تقارير التحصيل</h1><p>المحصّل، والمستحق ولم يُحصّل، ومن عليه متأخرات، والعملاء الذين عليهم إجراء قضائي. الأرقام من السندات والفواتير المسجّلة، والتقرير لا يغيّر شيئاً فيها.</p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|أُ)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<section class="card rpf"><h2>الفترة</h2>
<nav class="tabs" aria-label="نوع الفترة"><a href="?p=rep&k=day"<?= $rk === 'day' ? ' aria-current="page"' : '' ?>>يوم</a><a href="?p=rep&k=month"<?= $rk === 'month' ? ' aria-current="page"' : '' ?>>شهر</a><a href="?p=rep&k=range"<?= $rk === 'range' ? ' aria-current="page"' : '' ?>>من تاريخ إلى تاريخ</a></nav>
<form method="get" class="rpq"><input type="hidden" name="p" value="rep"><input type="hidden" name="k" value="<?= $rk ?>">
<?php if ($rk === 'day'): ?><label>اليوم<input type="date" name="a" value="<?= e($RP['from']) ?>" max="<?= $today ?>"></label>
<?php elseif ($rk === 'month'): ?><label>الشهر<input type="month" name="a" value="<?= e(substr($RP['from'], 0, 7)) ?>"></label>
<?php else: ?><label>من<input type="date" name="a" value="<?= e($RP['from']) ?>"></label><label>إلى<input type="date" name="b" value="<?= e($RP['to']) ?>"></label><?php endif; ?>
<button class="btn s sm">عرض</button>
<?php if ($rk !== 'day'): ?><a class="btn gh sm" href="?p=rep&k=day">اليوم</a><?php endif; ?><?php if ($rk !== 'month' || substr($RP['from'], 0, 7) !== $tm): ?><a class="btn gh sm" href="?p=rep&k=month">هذا الشهر</a><?php endif; ?>
</form></section>

<section class="card rpr"><h2><?= e($RP['title']) ?> <span class="mu"><?= e($RP['label']) ?></span></h2>
<div class="rpa">
 <a class="btn" href="<?= e($pdfU) ?>" target="_blank" rel="noopener">عرض PDF</a>
 <a class="btn s" href="<?= e($pdfU) ?>&amp;dl=1">تنزيل PDF</a>
 <button type="button" class="btn s rpwa" id="rpWa" data-pdf="<?= e($pdfU) ?>" data-name="<?= e(rep_name($R)) ?>" data-text="<?= e(rep_wa_text($R)) ?>" data-wa="<?= e(implode(',', $rc['wa'])) ?>">إرسال واتساب</button>
 <?php if (!$ro): ?><details class="rpm"><summary class="btn s">إرسال بالإيميل</summary>
 <form method="post" class="form" style="margin-top:8px"><?= $hid('rep_mail') ?><input type="hidden" name="k" value="<?= $RP['kind'] ?>"><input type="hidden" name="a" value="<?= e($qa) ?>"><input type="hidden" name="b" value="<?= e($qb) ?>">
  <label class="ck"><input type="radio" name="to" value="all"<?= $rc['mails'] ? ' checked' : ' disabled' ?>> العناوين المسجّلة<?= $rc['mails'] ? ': <span class="en">' . e(implode('، ', $rc['mails'])) . '</span>' : ' (لا يوجد عنوان مسجّل بعد)' ?></label>
  <label class="ck"><input type="radio" name="to" value="one"<?= $rc['mails'] ? '' : ' checked' ?>> عنوان واحد لهذه المرة</label>
  <input type="email" name="one" placeholder="name@example.com" dir="ltr">
  <button class="btn sm">إرسال التقرير</button></form></details><?php endif; ?>
</div>
<p class="mu rpwn" id="rpWaN" hidden></p>
<div class="rpb"><?= rep_body($R) ?></div>
</section>

<section class="card" id="repset"><h2>الإرسال التلقائي ومن يستلم التقارير</h2>
<p class="mu" style="margin:-4px 0 10px">التقارير تُرسل فقط إلى العناوين التي تكتبها هنا. اتركها فارغة ولن يُرسل شيء. الإرسال من بريد الشركة الذي فعّلته في الإعدادات.</p>
<form method="post" class="form rps"><?= $hid('rep_set') ?>
 <label>عناوين البريد التي تستلم التقارير <span class="mu">(عنوان في كل سطر أو بينها فاصلة)</span><textarea name="mails" rows="3" dir="ltr"<?= $ro ? ' disabled' : '' ?>><?= e(implode("\n", $rc['mails'])) ?></textarea></label>
 <label>أرقام الواتساب للإرسال بضغطة <span class="mu">(مثل 0501234567)</span><textarea name="wa" rows="2" dir="ltr"<?= $ro ? ' disabled' : '' ?>><?= e(implode("\n", array_map(fn($n) => '+' . $n, $rc['wa']))) ?></textarea></label>
 <div class="rpsr"><label class="ck"><input type="checkbox" name="daily" value="1"<?= $rc['daily'] ? ' checked' : '' ?>> التقرير اليومي كل يوم</label>
  <label>الساعة<select name="hour"><?php for ($i = 0; $i < 24; $i++) echo '<option value="' . $i . '"' . ($i === $rc['hour'] ? ' selected' : '') . '>' . ($i % 12 ?: 12) . ':00 ' . ($i < 12 ? 'صباحاً' : 'مساءً') . '</option>'; ?></select></label>
  <label class="ck"><input type="checkbox" name="monthly" value="1"<?= $rc['monthly'] ? ' checked' : '' ?>> التقرير الشهري يوم 1 من كل شهر عن الشهر الذي انتهى (الساعة 9 صباحاً)</label></div>
 <?php if (!$ro): ?><div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn">حفظ</button></div><?php endif; ?>
</form>
<?php if (!$ro && $rc['mails']): ?><form method="post" style="margin-top:10px"><?= $hid('rep_test') ?><button class="btn s sm">إرسال تقرير اليوم تجريبياً إلى العناوين المسجّلة</button></form><?php endif; ?>
<?php if ($rc['at']): ?><p class="mu" style="margin:10px 0 0">آخر تعديل: <?= e($rc['by']) ?> · <?= ard($rc['at'], true) ?><?= !empty($rc['sent']['d']) ? ' · آخر تقرير يومي: ' . ard($rc['sent']['d']) : '' ?><?= !empty($rc['sent']['m']) ? ' · آخر تقرير شهري عن: ' . e(REP_MN[(int)substr($rc['sent']['m'], 5, 2) - 1] . ' ' . substr($rc['sent']['m'], 0, 4)) : '' ?></p><?php endif; ?>
</section>

<?php if ($sends): ?><section class="card"><h2>التقارير المرسلة</h2><div class="tbl"><table><thead><tr><th>الوقت</th><th>إلى</th><th>التقرير</th><th>الحالة</th></tr></thead><tbody>
<?php foreach ($sends as $m) echo '<tr><td>' . ard($m['at'], true) . '</td><td class="en">' . e($m['to']) . '</td><td>' . e($m['s']) . '<span class="l2">' . e($m['by']) . '</span></td><td>' . ($m['ok'] ? '<span class="pill ok">أُرسل</span>' : '<span class="pill dg">لم يُرسل</span><span class="l2">' . e($m['err'] ?? '') . '</span>') . '</td></tr>'; ?>
</tbody></table></div></section><?php endif; ?>
</main>
<style>
.rpq{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-top:10px}.rpq label{display:flex;flex-direction:column;gap:4px;font-size:13px;color:var(--mu)}
.rpa{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-start;margin:6px 0 14px}.rpm>summary{list-style:none;cursor:pointer}.rpm>summary::-webkit-details-marker{display:none}.rpm[open]{flex-basis:100%}
.rpm .form{max-width:520px;display:flex;flex-direction:column;gap:8px}.ck{display:flex;gap:8px;align-items:center;font-size:14px}
.rpwa{border-color:#1f8f4e!important;color:#1f8f4e!important}.rpwa:hover{background:#1f8f4e!important;color:#fff!important}
.rpb h2{font-size:16px;margin:20px 0 8px;padding-inline-start:10px;border-inline-start:4px solid var(--or,#F58921)}.rpb h2 small{font-size:12px;color:var(--mu);font-weight:400}
.rpb .kpis{margin:0 0 6px}.rbar{height:8px;border-radius:99px;background:var(--ln-s,#eee);overflow:hidden;margin:10px 0 4px}.rbar div{height:100%;background:var(--ok);border-radius:99px}.rmu{color:var(--mu);font-size:12.5px;margin:0}
.rt{width:100%;border-collapse:collapse;font-size:14px}.rt th{background:var(--navy);color:#fff;text-align:start;padding:8px 10px;font-weight:600}.rt td{padding:7px 10px;border-bottom:1px solid var(--ln);vertical-align:top}.rt tfoot td{font-weight:700;border-top:2px solid var(--navy)}
.rpb{overflow-x:auto}.rt .mn{direction:ltr;display:inline-block;white-space:nowrap;font-weight:700;font-family:Inter,"Readex Pro",sans-serif}.rt .mn.ok{color:var(--ok)}.rt .mn.dg{color:var(--dg)}.rt small{color:var(--mu)}
.pl{display:inline-block;padding:1px 9px;border-radius:99px;background:var(--ln-s,#eee);font-size:12px}.pl.wr{background:#fbe9cf;color:#8a4f00}.pl.dg{background:#fde3e1;color:#b3261e}.rem{color:var(--mu);background:var(--ln-s,#f6f1e8);padding:10px 12px;border-radius:10px}
.rps{display:flex;flex-direction:column;gap:10px;max-width:640px}.rps label.ck,.rpm label.ck{display:flex!important;flex-direction:row!important;align-items:center;gap:8px;font-size:14px;color:var(--tx,inherit)}.rps .ck input,.rpm .ck input{width:18px!important;height:18px;flex:none;margin:0}.rps textarea{font:inherit}.rpsr{display:flex;flex-wrap:wrap;gap:14px;align-items:center}.rpsr label{display:flex;gap:6px;align-items:center}
</style>
<script>
(function(){var b=document.getElementById('rpWa');if(!b)return;var n=document.getElementById('rpWaN');
b.addEventListener('click',async function(){var t=b.dataset.text,nm=b.dataset.name,wa=(b.dataset.wa||'').split(',').filter(Boolean);b.disabled=true;var old=b.textContent;b.textContent='يجهّز الملف…';
 try{var r=await fetch(b.dataset.pdf,{credentials:'same-origin'});if(!r.ok)throw 0;var bl=await r.blob();var f=new File([bl],nm,{type:'application/pdf'});
  if(navigator.canShare&&navigator.canShare({files:[f]})){await navigator.share({files:[f],title:nm,text:t});}
  else{var a=document.createElement('a');a.href=URL.createObjectURL(bl);a.download=nm;document.body.appendChild(a);a.click();a.remove();
   var num=wa[0]||'';if(wa.length>1){var p=prompt('إلى أي رقم؟\n'+wa.map(function(x,i){return (i+1)+') +'+x}).join('\n'),'1');var i=parseInt(p,10)-1;if(wa[i])num=wa[i];else if(p===null){b.disabled=false;b.textContent=old;return;}}
   window.open('https://wa.me/'+num+'?text='+encodeURIComponent(t),'_blank','noopener');n.hidden=false;n.textContent='نُزّل الملف '+nm+'. أرفقه في محادثة الواتساب التي فُتحت.';}
 }catch(e){if(e&&e.name==='AbortError'){}else{n.hidden=false;n.textContent='تعذّر تجهيز الملف. جرّب «تنزيل PDF».';}}
 b.disabled=false;b.textContent=old;});})();
</script>
