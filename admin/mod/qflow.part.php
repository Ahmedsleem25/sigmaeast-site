<?php
// Quote editor, lower part: issue a client version (stamp, signature, QR), follow the client's reply, confirm the booking, issue the contract.
if (!defined('SIGMA_DATA')) exit;
$fvs = sd_versions($qid); $fst = sd_state($qid); $fset = sd_settings(); $flat = $fvs ? end($fvs) : null; [$fqk, $fql] = sd_quote_status($qid);
$fctr = sd_contract_of($qid); $feq = fl_eq(); $fcrews = fl_crews(); $fbk = fl_bookings();
$fwarn = [];
if ($fset['unified'] === '') $fwarn[] = 'الرقم الموحد غير مُدخل، فلن يظهر في كتلة التحقق.';
if (!$fset['seal']) $fwarn[] = 'لم يُرفع ختم الشركة بعد.';
if (!$fset['sig']) $fwarn[] = 'لم يُرفع التوقيع بعد.';
$fpill = ['accepted' => 'ok', 'change' => 'wr', 'expired' => 'dg', 'issued' => 'pr', 'none' => 'plain'];
$fsel = $fst['targets'] ?: [];
$fcanReq = can('req', 'edit'); $fcanCtr = can('ctr', 'add'); $fcanBk = can('eq', 'edit');
?>
<section class="card" id="flow"><h2>نسخة العميل والموافقة والعقد <span class="pill <?= $fpill[$fqk] ?>"><?= e($fql) ?></span></h2>
<?php // the client's official e-mail: required before issuing; the quote and contract go to it and are approved from it (Ahmed, 21 Dec 2026)
$fem = crm_req_meta()[$qid]['email'] ?? ($R['email'] ?? ''); $fmails = $fst['mails'] ?? []; ?>
<div class="note" style="margin-bottom:12px<?= $fem === '' ? ';border-inline-start:4px solid #b42318' : '' ?>"><b>الإيميل الرسمي للعميل:</b> <?= $fem !== '' ? '<span class="en">' . e($fem) . '</span>' : '<span style="color:#b42318">غير مكتوب. لا يصدر العرض بدونه.</span>' ?>
<?php if ($fcanReq && !sg_previewing()): ?><form method="post" class="form" style="align-items:end;margin-top:8px"><?= $hid('q_email') ?><input type="hidden" name="id" value="<?= e($qid) ?>"><label class="w2"><?= $fem !== '' ? 'تغيير الإيميل (للنسخ القادمة)' : 'اكتب الإيميل الرسمي للعميل' ?><input type="email" name="email" dir="ltr" maxlength="120" required value="<?= e($fem) ?>"></label><div class="acts"><button class="s sm">حفظ الإيميل</button></div></form><?php endif; ?>
<?php if ($fmails): $lm = end($fmails); ?><p class="mu" style="margin:8px 0 0;font-size:13px">آخر إرسال: النسخة <?= (int)$lm['v'] ?> إلى <span class="en"><?= e($lm['to']) ?></span> · <?= ard(substr($lm['at'], 0, 10)) ?> <span class="en"><?= e(substr($lm['at'], 11, 5)) ?></span> · <?= $lm['ok'] ? 'أُرسل' : '<b style="color:#b42318">لم يُرسل</b>' ?></p><?php endif; ?>
<?php if ($flat && !empty($flat['req']['email']) && $fqk === 'issued' && $fcanReq && !sg_previewing()): ?><form method="post" style="margin-top:8px"><?= $hid('q_mail') ?><input type="hidden" name="id" value="<?= e($qid) ?>"><button class="s sm">إعادة إرسال الإيميل</button></form><?php endif; ?></div>
<?php // draft edited after the last issued version (Ahmed, 23 Dec 2026: the contract kept the approved 10 days while the draft said 5)
$fdr = sigma_json('quotes.json')[$qid] ?? null; $fdi = fn($q) => json_encode(array_map(fn($p) => [(string)($p[0] ?? ''), round((float)($p[1] ?? 0), 2), (string)($p['due'] ?? '')], (array)($q['inst'] ?? [])));
if (!empty($_GET['reopened'])) echo '<p class="msg">فُتح العرض للتعديل وأُلغي العقد ' . e(preg_replace('/[^A-Z0-9\-]/', '', (string)$_GET['reopened'])) . ' ويبقى في السجل. عدّل البنود فوق واحفظ، ثم أصدر نسخة جديدة تُرسل للعميل.</p>';
if ($flat && $fdr && (abs(qs_totals($fdr)['total'] - $flat['T']['total']) > 0.009 || $fdi($fdr) !== $fdi($flat['q']))): ?><div class="note" style="margin-bottom:12px;border-inline-start:4px solid #b54708"><b>بنود العرض المحفوظة تختلف عن آخر نسخة أُرسلت للعميل.</b> الإجمالي في المسودة <b class="num"><?= qs_money(qs_totals($fdr)['total']) ?></b> ريال، وفي النسخة <?= (int)$flat['v'] ?> <b class="num"><?= qs_money($flat['T']['total']) ?></b> ريال. التعديل لا يدخل العقد ولا يراه العميل إلا بعد إصدار نسخة جديدة وموافقته عليها.<?= $fctr && $fctr['state'] === 'active' ? ' والعقد <a href="?p=ctr&amp;c=' . e($fctr['id']) . '#creopen">' . e($fctr['no']) . '</a> ساري، فافتحه للتعديل من صفحته أولاً.' : '' ?></div><?php endif; ?>
<?php if ($flat): ?><p class="mu" style="margin:0 0 12px">آخر نسخة: <b class="num" style="color:var(--ink)"><?= (int)$flat['v'] ?></b> · صدرت <?= ard(substr($flat['at'], 0, 10)) ?> بواسطة <?= e($flat['by']) ?> · صالحة حتى <?= ard(sd_exp($flat)) ?> · الإجمالي <b class="num" style="color:var(--ink)"><?= qs_money($flat['T']['total']) ?></b> · بصمة <span class="en"><?= e(substr($flat['hash'], 0, 12)) ?></span></p><?php endif; ?>

<?php foreach ($fst['changes'] as $c) if ($c['state'] === 'open'): ?>
<div class="note" style="border-inline-start:4px solid #b54708;margin-bottom:12px"><b>طلب تعديل رسمي من <?= e($c['name']) ?></b> <span class="mu"><?= ard(substr($c['at'], 0, 10)) ?> · على النسخة <?= (int)$c['v'] ?></span><p style="margin:6px 0"><?= nl2br(e($c['text'])) ?></p>
<?php if ($fcanReq): ?><p class="mu" style="margin:0 0 8px">لتنفيذه: عدّل البنود فوق واحفظ، ثم أصدر نسخة جديدة، ويُغلق الطلب تلقائياً. أو ارفضه بسبب يظهر للعميل.</p>
<form method="post" class="form" style="align-items:end"><?= $hid('q_change') ?><input type="hidden" name="id" value="<?= e($qid) ?>"><input type="hidden" name="cid" value="<?= e($c['id']) ?>"><input type="hidden" name="dec" value="reject">
<label class="w2">سبب الرفض (اختياري، يظهر للعميل)<input name="reply" maxlength="500"></label><div class="acts"><button class="s dg">رفض طلب التعديل</button></div></form><?php endif; ?></div>
<?php endif; ?>

<?php if ($fqk === 'accepted'): $acc = $fst['accepted']; $booked = array_filter($fst['booked'], fn($b) => ($fbk[$b]['state'] ?? '') === 'active'); ?>
<div class="note" style="border-inline-start:4px solid #067647;margin-bottom:12px"><b>وافق العميل على النسخة <?= (int)$acc['v'] ?></b> · <?= e($acc['name']) ?><?= $acc['role'] ? ' (' . e($acc['role']) . ')' : '' ?> · <span class="en"><?= e(substr($acc['at'], 0, 16)) ?></span><?= !empty($acc['email']) ? ' · من الإيميل الرسمي <span class="en">' . e($acc['email']) . '</span>' : '' ?>
<?php if (!empty($acc['docs'])) { echo '<br>أوراق الشركة: '; $dn = ['cr' => 'السجل التجاري', 'na' => 'العنوان الوطني', 'vat' => 'شهادة ضريبة القيمة المضافة']; echo implode(' · ', array_map(fn($k, $f) => '<a href="?file=qdoc&amp;id=' . e($qid) . '&amp;d=' . $k . '">' . ($dn[$k] ?? $k) . '</a> <span class="mu">' . files_size($f['size']) . '</span>', array_keys($acc['docs']), $acc['docs'])); } ?></div>
<h3 class="sub">تأكيد الحجز وموعد التسليم</h3>
<?php if ($booked): ?><p>الحجز مؤكد: <?= implode('، ', array_map(fn($b) => e(fl_target_label($fbk[$b]['target'], $feq, $fcrews)), $booked)) ?> · من <?= ard($fbk[reset($booked)]['from']) ?> إلى <?= ard($fbk[reset($booked)]['to']) ?> · <a href="?p=cal&m=<?= e(substr($fbk[reset($booked)]['from'], 0, 7)) ?>">فتح التقويم</a></p>
<?php elseif (!$flat['targets']): ?><p class="mu">لم تُحدَّد معدات في النسخة المعتمدة، فالحجز يتم من صفحة التقويم.</p>
<?php elseif ($fcanBk): $du = $R['dur_u'] ?? 'month'; $dn = (float)($R['dur_n'] ?? 1); $d0 = $R['start'] ?? '' ?: date('Y-m-d', strtotime('+1 day')); $d1 = date('Y-m-d', strtotime($d0 . ' +' . max(1, (int)round($dn * (SIGMA_UNIT_DAYS[$du] ?? 30)) - 1) . ' days')); ?>
<form method="post" class="form" style="align-items:end"><?= $hid('q_book') ?><input type="hidden" name="id" value="<?= e($qid) ?>">
<label>موعد التسليم<input type="date" name="from" value="<?= e($d0) ?>" required></label><label>نهاية الإيجار<input type="date" name="to" value="<?= e($d1) ?>" required></label>
<div class="acts"><button>تأكيد الحجز</button></div></form><p class="mu" style="margin:4px 0 0;font-size:13px">يحجز: <?= implode('، ', array_map(fn($t) => e(fl_target_label($t, $feq, $fcrews)), $flat['targets'])) ?>. النظام يرفض الحجز إذا تعارض مع حجز أو صيانة.</p>
<?php else: ?><p class="mu">تأكيد الحجز من صلاحية مسؤول المعدات.</p><?php endif; ?>

<h3 class="sub">عقد التأجير</h3>
<?php if ($fctr): ?><p>العقد <a href="?p=ctr&c=<?= e($fctr['id']) ?>"><b class="num"><?= e($fctr['no']) ?></b></a> · <span class="pill <?= SD_C_ST[$fctr['state']][1] ?>"><?= SD_C_ST[$fctr['state']][0] ?></span></p>
<?php elseif ($fcanCtr): ?><form method="post" class="form" style="align-items:end"><?= $hid('c_issue') ?><input type="hidden" name="id" value="<?= e($qid) ?>">
<label>لغة العقد<select name="lang"><option value="ar">عربي</option><option value="en">إنجليزي</option><option value="both">عربي وإنجليزي في ملف واحد (العربي هو المعتمد)</option></select></label>
<label class="w2">الإيميل الرسمي للعميل (يُرسل إليه العقد، والموافقة منه فقط)<input type="email" name="email" dir="ltr" maxlength="120" required value="<?= e(($flat['req']['email'] ?? '') ?: $fem) ?>"></label>
<div class="acts"><button>إصدار العقد وإرساله للموافقة</button></div></form><p class="mu" style="margin:4px 0 0;font-size:13px">يصل العقد إلى الإيميل بزر «مراجعة العقد والموافقة عليه»، ولا موافقة على العقد من واتساب. ينقل بنود النسخة <?= (int)$flat['v'] ?> وأسعارها ومعداتها بأكوادها وأرقام هيكلها كما هي، ويذكر رقم العرض في بطاقة العقد وتمهيده.</p>
<?php else: ?><p class="mu">إصدار العقد من صلاحية مسؤول العقود.</p><?php endif; ?>
<?php else: ?><p class="mu" style="margin:0 0 12px">زر «إصدار عقد التأجير» يتفعل بعد موافقة العميل على آخر نسخة من رابط العرض.</p><?php endif; ?>

<?php if ($fcanReq && ($fqk !== 'accepted' || !$fctr)): ?>
<h3 class="sub"><?= $flat ? 'إصدار نسخة جديدة' : 'اعتماد وإصدار نسخة للعميل' ?></h3>
<?php if ($fwarn): ?><div class="note" style="margin-bottom:10px"><b>قبل الإصدار:</b> <?= implode(' ', array_map('e', $fwarn)) ?> <?= sg_is_admin() ? '<a href="?p=stamp">إكمالها من الإعدادات</a>' : 'يكملها الأدمن الرئيسي من الإعدادات.' ?></div><?php endif; ?>
<?php if (!$saved): ?><p class="mu">احفظ بنود العرض أولاً.</p><?php else: ?>
<form method="post"><?= $hid('q_issue') ?><input type="hidden" name="id" value="<?= e($qid) ?>">
<p class="mu" style="margin:0 0 6px">المعدات أو الأطقم المخصصة لهذا العرض (تظهر أوراقها في العرض، وتُحجز بعد الموافقة):</p>
<div style="display:flex;flex-wrap:wrap;gap:6px 18px;margin-bottom:12px">
<?php foreach ($fcrews as $cr): $miss = fl_crew_missing($cr['id'], $feq); ?><label style="display:flex;gap:6px;align-items:center;font-weight:400"><input type="checkbox" name="tg[]" value="crew:<?= e($cr['id']) ?>" style="width:auto"<?= in_array('crew:' . $cr['id'], $fsel, true) ? ' checked' : '' ?>><?= e($cr['name']) ?> كامل<?= $miss ? ' <span class="pill wr">ناقص</span>' : '' ?></label><?php endforeach; ?>
<?php foreach ($feq as $x) if (($x['status'] ?? '') !== 'retired'): ?><label style="display:flex;gap:6px;align-items:center;font-weight:400"><input type="checkbox" name="tg[]" value="eq:<?= e($x['id']) ?>" style="width:auto"<?= in_array('eq:' . $x['id'], $fsel, true) ? ' checked' : '' ?>><span class="en"><?= e(fl_no($x)) ?></span> <?= e($x['name']) ?><?= ($x['crew'] ?? '') ? ' <span class="mu">(' . e($fcrews[$x['crew']]['name'] ?? '') . ')</span>' : '' ?></label><?php endif; ?>
<?php if (!$feq) echo '<span class="mu">لا توجد معدات مسجلة بعد. أضفها من صفحة المعدات.</span>'; ?></div>
<div class="form">
<?php foreach (SD_CHK_EQ + SD_CHK_OP + (array_filter($feq, 'fl_is_vehicle') ? SD_CHK_VEH + SD_CHK_VDR : []) as $k => $n): ?><label><?= e($n[0]) ?><select name="dst[<?= $k ?>]"><?php foreach (SD_DOC_ST as $sk => $sn) echo '<option value="' . $sk . '"' . (($fst['dst'][$k] ?? 'del') === $sk ? ' selected' : '') . '>' . $sn[0] . '</option>'; ?></select></label><?php endforeach; ?>
<label>لغة العرض<select name="lang"><option value="ar"<?= $fst['lang'] === 'ar' ? ' selected' : '' ?>>عربي</option><option value="en"<?= $fst['lang'] === 'en' ? ' selected' : '' ?>>إنجليزي</option></select></label>
<label>طريقة الإرسال والموافقة<select name="via"><option value="email"<?= ($flat['via'] ?? 'email') !== 'wa' || $fem !== '' ? ' selected' : '' ?>>على الإيميل الرسمي (الموافقة من الرابط في الإيميل)</option><option value="wa"<?= $fem === '' ? ' selected' : '' ?>>على واتساب (الموافقة من الرابط في الرسالة)</option></select></label>
</div>
<p class="mu" style="font-size:13px">النسخة تُثبَّت ببنودها الحالية وختم وتوقيع الإعدادات وبصمة، ولا تتغير بعد إصدارها. أي تعديل لاحق يصدر نسخة جديدة برقم جديد.<?= $fctr && $fctr['state'] === 'issued' ? ' سيُلغى العقد غير الموقع ' . e($fctr['no']) . ' تلقائياً.' : '' ?></p>
<div class="acts"><button><?= $flat ? 'إصدار النسخة ' . ((int)$flat['v'] + 1) : 'اعتماد وإصدار نسخة للعميل' ?></button></div></form>
<?php endif; endif; ?>

<?php if (count($fvs) > 0): ?><details style="margin-top:14px"><summary>سجل النسخ (<?= count($fvs) ?>)</summary><div class="tbl" style="box-shadow:none"><table><tr><th>النسخة</th><th>التاريخ</th><th>بواسطة</th><th>اللغة</th><th>الإجمالي</th><th>البصمة</th></tr>
<?php foreach (array_reverse($fvs) as $v) echo '<tr><td class="num">' . (int)$v['v'] . '</td><td>' . ard(substr($v['at'], 0, 10)) . '</td><td>' . e($v['by']) . '</td><td>' . ($v['lang'] === 'en' ? 'إنجليزي' : 'عربي') . '</td><td class="num">' . qs_money($v['T']['total']) . '</td><td class="en">' . e(substr($v['hash'], 0, 12)) . '</td></tr>'; ?>
</table></div>
<?php foreach ($fst['changes'] as $c) if ($c['state'] !== 'open') echo '<p class="mu" style="margin:6px 0;font-size:13px">طلب تعديل من ' . e($c['name']) . ' (' . ard(substr($c['at'], 0, 10)) . '): ' . e(mb_substr($c['text'], 0, 120)) . ' ← ' . ($c['state'] === 'rejected' ? 'رُفض' : 'نُفذ') . ($c['reply'] ? ': ' . e($c['reply']) : '') . '</p>'; ?></details><?php endif; ?>
</section>
