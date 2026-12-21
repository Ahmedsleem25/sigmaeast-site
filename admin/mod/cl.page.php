<?php
// Clients: three levels (new request, verified company, approved client), reading the commercial registration from Wathq with a manual fallback, and duplicate checks.
if (!defined('SIGMA_DATA')) exit;
$cls = crm_clients(); $users = sg_users(); $ro = sg_previewing();
$cAdd = can('co', 'add') && !$ro; $cEd = can('co', 'edit') && !$ro; $cDel = can('co', 'delete') && !$ro; $isAdmin = sg_is_admin() && !$ro;
$C = $cls[preg_replace('/[^a-f0-9]/', '', $_GET['c'] ?? '')] ?? null;
$lf = array_key_exists($_GET['l'] ?? '', CRM_LEVELS) ? $_GET['l'] : '';
$qs = trim((string)($_GET['s'] ?? ''));
$allReq = crm_all_requests();
$reqsOf = fn($c) => array_values(array_filter($allReq, fn($x) => in_array($x['id'], $c['reqs'] ?? [], true) || ($x['client'] ?? '') === $c['id']));
$wcfg = crm_wathq_cfg(); $wready = crm_wathq_ready();
$wqOff = true; // Wathq cancelled (Ahmed, 20 Dec 2026: «تفعيل Wathq ملغي، فلا تبنِ له أي شاشة أو خطوة»): its lookup and settings are hidden; uploading the CR with its QR stays
$lgOn2 = sg_is_admin(); if ($lgOn2) require_once __DIR__ . '/../../api/legal-lib.php'; $LEG = $lgOn2 ? legal_all() : []; // legal action, main admin only (Ahmed, 20 Dec 2026)
$clForm = function ($c, $isNew, $wqc = null) use ($hid, $users, $isAdmin, $cEd) {
  $c = $c + ['kind' => 'company', 'name' => '', 'unified' => '', 'cr' => '', 'vat' => '', 'nat' => '', 'city' => '', 'cname' => '', 'crole' => '', 'phone' => '', 'email' => '', 'note' => '', 'level' => 'new', 'owner' => ''];
  if ($wqc) $c = array_merge($c, array_filter(['name' => $wqc['name'], 'unified' => preg_match('/^7\d{9}$/', $wqc['unified']) ? $wqc['unified'] : '', 'cr' => $wqc['cr'], 'city' => $wqc['city']]), ['level' => 'verified']);
  ob_start(); ?>
<form method="post"><?= $hid('cl_save') ?><?php if (!$isNew) echo '<input type="hidden" name="cid" value="' . e($c['id']) . '">'; if ($wqc) echo '<input type="hidden" name="wq_num" value="' . e($wqc['num']) . '">'; ?>
<div class="form">
 <label>النوع<select name="kind"><option value="company">شركة أو مؤسسة</option><option value="person"<?= $c['kind'] === 'person' ? ' selected' : '' ?>>فرد</option></select></label>
 <label class="w2">الاسم كما في السجل التجاري<input name="name" required maxlength="160" value="<?= e($c['name']) ?>"></label>
 <label>المستوى<select name="level"><?php foreach (CRM_LEVELS as $k => $l) echo '<option value="' . $k . '"' . ($c['level'] === $k ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
 <label>الرقم الموحد<input name="unified" dir="ltr" inputmode="numeric" maxlength="10" placeholder="7XXXXXXXXX" value="<?= e($c['unified']) ?>"></label>
 <label>رقم السجل التجاري<input name="cr" dir="ltr" inputmode="numeric" maxlength="10" value="<?= e($c['cr']) ?>"></label>
 <label>الرقم الضريبي<input name="vat" dir="ltr" inputmode="numeric" maxlength="15" value="<?= e($c['vat']) ?>"></label>
 <label>العنوان الوطني المختصر<input name="nat" dir="ltr" maxlength="8" placeholder="ABCD1234" value="<?= e($c['nat']) ?>"></label>
 <label>المدينة<input name="city" maxlength="80" value="<?= e($c['city']) ?>"></label>
 <label>مسؤول التواصل<input name="cname" maxlength="80" value="<?= e($c['cname']) ?>"></label>
 <label>صفته<input name="crole" maxlength="60" value="<?= e($c['crole']) ?>"></label>
 <label>جوال المسؤول<input name="phone" dir="ltr" inputmode="tel" value="<?= e($c['phone'] ? '0' . substr($c['phone'], 3) : '') ?>"></label>
 <label>البريد<input name="email" type="email" dir="ltr" value="<?= e($c['email']) ?>"></label>
 <?php if ($isAdmin): ?><label>مسجل باسم<select name="owner"><option value="">بدون موظف</option><?php foreach ($users as $u) if (($u['status'] ?? '') === 'active') echo '<option value="' . e($u['id']) . '"' . ($c['owner'] === $u['id'] ? ' selected' : '') . '>' . e($u['name'] . (!empty($u['emp']) ? ' (' . $u['emp'] . ')' : '')) . '</option>'; ?></select></label><?php endif; ?>
 <label class="w2">ملاحظة<input name="note" maxlength="400" value="<?= e($c['note']) ?>"></label>
 <label class="w2">سبب سجل منفصل (فقط إذا ظهر تنبيه بوجود نفس الشركة)<input name="reason" maxlength="200"></label>
</div><p class="acts" style="margin:12px 0 0"><button><?= $isNew ? ($wqc ? 'حفظ كعميل موثق' : 'إضافة العميل') : 'حفظ' ?></button><?php if (!$isNew) echo ' <a class="btn gh" href="?p=cl">رجوع للقائمة</a>'; ?></p></form>
<?php return ob_get_clean(); };
$wqCard = function ($card, $from, $at) { ob_start(); ?>
<dl class="facts" style="margin:0">
 <div><dt>الاسم</dt><dd><?= e($card['name'] ?: '—') ?><?= $card['type'] ? '<small>' . e($card['type']) . '</small>' : '' ?></dd></div>
 <div><dt>الأرقام</dt><dd><?= $card['unified'] ? 'الموحد <span class="num">' . e($card['unified']) . '</span>' : '—' ?><?= $card['cr'] ? '<small>السجل <span class="num">' . e($card['cr']) . '</span></small>' : '' ?></dd></div>
 <div><dt>الحالة</dt><dd><?= e($card['status'] ?: '—') ?><?= $card['expiry'] ? '<small>تاريخ التأكيد أو الانتهاء ' . e($card['expiry']) . '</small>' : '' ?></dd></div>
 <div><dt>النشاط والمدينة</dt><dd><?= e($card['activity'] ?: '—') ?><?= $card['city'] ? '<small>' . e($card['city']) . '</small>' : '' ?></dd></div>
 <?php if ($card['parties']): ?><div><dt>الملاك والمديرون</dt><dd><?= e(implode('، ', array_slice($card['parties'], 0, 6))) ?></dd></div><?php endif; ?>
</dl><p class="mu" style="margin:8px 0 0;font-size:12.5px"><?= $from === 'cache' ? 'من نسخة محفوظة بتاريخ ' : 'من واثق بتاريخ ' ?><?= e(substr($at, 0, 10)) ?></p>
<?php return ob_get_clean(); };
// money per client, new work and old work together (main admin only, read-only): contract value, collected, remaining
$acOn = sg_is_admin(); $acCtr = []; $acInv = []; $acLg = ['ctr' => [], 'pay' => []];
$acQy = ['inv' => [], 'cus' => []];
if ($acOn) { require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qy-lib.php'; $acLg = lg_all(); $acQy = qy_all(); $acCtr = array_filter(sd_contracts(), fn($k) => ($k['state'] ?? '') !== 'void'); $acInv = array_filter(inv_all(), fn($i) => ($i['state'] ?? '') !== 'void'); }
$acc = function ($c) use ($reqsOf, $acCtr, $acInv, $acLg, $acQy, $pay) {
  $rids = array_column($reqsOf($c), 'id'); $o = ['nv' => 0.0, 'np' => 0.0, 'n' => 0];
  foreach ($acCtr as $k) if (in_array($k['qid'] ?? '', $rids, true)) { $o['nv'] += $k['T']['total']; $o['n']++; }
  foreach ($pay as $r) if ($r['paid'] !== '' && in_array($r['id'], $rids, true)) $o['np'] += $r['amount'] - (float)($r['refund']['amt'] ?? 0);
  foreach ($acInv as $i) if (in_array($i['qid'] ?? '', $rids, true)) $o['np'] += inv_paid_sum($i);
  $Q = $acQy['inv'] ? qy_sum($acQy, $c['id']) : ['n' => 0];
  $L = $Q['n'] ? ['total' => $Q['total'], 'paid' => $Q['paid'], 'n' => $Q['n'], 'rem' => $Q['rem']] : lg_sum($acLg, $c['id']); // Qoyod invoices replace typed-in old work for that client
  return $o + ['qy' => $Q['n'] > 0, 'lv' => $L['total'], 'lp' => $L['paid'], 'ln' => $L['n'], 'value' => $o['nv'] + $L['total'], 'paid' => $o['np'] + $L['paid'], 'rem' => max(0, $o['nv'] - $o['np']) + $L['rem']];
};
require __DIR__ . '/crc.part.php'; // commercial register upload and reading on this page
require __DIR__ . '/pt.part.php'; // «شركاء النجاح»: show this client on the website (main admin only)
?>
<?php if ($C): $rq = $reqsOf($C); ?>
<header class="top"><div class="tt"><a class="crumb" href="?p=cl">→ العملاء والتحقق</a><h1><?= e($C['name']) ?></h1><p><span class="pill <?= CRM_LEVEL_C[$C['level']] ?>"><?= CRM_LEVELS[$C['level']] ?></span><?= !empty($C['owner']) ? ' <span class="mu">· مسجل باسم ' . e(crm_user_name($C['owner'])) . '</span>' : '' ?><?= !empty($C['verified_at']) ? ' <span class="mu">· وُثق ' . strip_tags(ard(substr($C['verified_at'], 0, 10))) . ' بواسطة ' . e($C['verified_by'] ?? '') . '</span>' : '' ?></p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php if (!empty($C['wathq'])): ?><section class="card"><h2>بيانات السجل من واثق</h2><?= $wqCard($C['wathq'], 'wathq', $C['wathq']['at'] ?? '') ?></section><?php endif; ?>
<?= $crcBox($C['id'], $C) ?>
<?php if ($lgOn2): require_once __DIR__ . '/../../api/cfu-lib.php'; $FU = cfu_of($C['id']); $FUs = cfu_status($C['id'], $FU, legal_open()); $FUp = cfu_live($FU['pr']); usort($FUp, fn($a, $b) => strcmp($b['date'], $a['date'])); $FUa = cfu_live($FU['acts']); usort($FUa, fn($a, $b) => strcmp($b['date'] . $b['at'], $a['date'] . $a['at'])); $FUl = cfu_last_act($FU, $LEG[$C['id']] ?? null); $FUn = cfu_next_promise($FU); ?>
<section class="card" id="follow"><h2>حالة العميل والمتابعة <span class="pill <?= CFU_ST[$FUs][1] ?>"><?= CFU_ST[$FUs][0] ?></span></h2>
<dl class="facts" style="margin:0 0 12px"><div><dt>آخر إجراء</dt><dd><?= $FUl ? ard($FUl['date']) . ' · ' . e($FUl['text']) : '<span class="mu">لا يوجد</span>' ?></dd></div><div><dt>أقرب وعد سداد</dt><dd><?= $FUn ? ard($FUn['date']) . ' · ' . money($FUn['amount']) . ' ريال' . ($FUn['date'] < $today ? ' <span class="pill dg">فات موعده</span>' : '') : '<span class="mu">لا يوجد</span>' ?></dd></div></dl>
<?php if (!$ro): ?><div class="g g3" style="gap:14px">
<form method="post" class="form"><?= $hid('cfu_st') ?><input type="hidden" name="cid" value="<?= e($C['id']) ?>"><label>الحالة<select name="st"><?php foreach (CFU_ST as $k => [$l]) if ($k !== 'legal') echo '<option value="' . $k . '"' . ($k === ($FU['st'] ?? 'active') ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label><div class="acts" style="align-self:end"><button class="s">حفظ الحالة</button></div></form>
<form method="post" class="form"><?= $hid('cfu_act') ?><input type="hidden" name="cid" value="<?= e($C['id']) ?>"><label>تاريخ الإجراء<input type="date" name="date" value="<?= e($today) ?>" required></label><label class="w2">الإجراء<input name="text" maxlength="300" required placeholder="مثال: اتصال بالمحاسب، وعد بالتحويل الأسبوع القادم"></label><div class="acts"><button class="s">تسجيل إجراء</button></div></form>
<form method="post" class="form"><?= $hid('cfu_pr') ?><input type="hidden" name="cid" value="<?= e($C['id']) ?>"><label>تاريخ الوعد<input type="date" name="date" required></label><label>المبلغ (ريال)<input name="amount" inputmode="decimal" dir="ltr" required></label><label class="w2">ملاحظة<input name="note" maxlength="200"></label><div class="acts"><button class="s">تسجيل وعد سداد</button></div></form>
</div><?php endif; ?>
<?php if ($FUp): ?><h3 class="sub">وعود السداد</h3><div class="tbl"><table><thead><tr><th>التاريخ</th><th>المبلغ (ريال)</th><th>ملاحظة</th><th>الحالة</th><th></th></tr></thead><tbody>
<?php foreach ($FUp as $p) { $late = ($p['state'] ?? 'open') === 'open' && $p['date'] < $today; echo '<tr><td>' . ard($p['date']) . '</td><td>' . money($p['amount']) . '</td><td>' . e($p['note'] ?? '') . '</td><td><span class="pill ' . ($late ? 'dg' : CFU_PR[$p['state'] ?? 'open'][1]) . '">' . ($late ? 'فات موعده' : CFU_PR[$p['state'] ?? 'open'][0]) . '</span></td><td class="act">';
 if (!$ro) { foreach (['kept', 'broken'] as $ps) if (($p['state'] ?? 'open') !== $ps) echo '<form method="post" style="display:inline">' . $hid('cfu_pr_set') . '<input type="hidden" name="cid" value="' . e($C['id']) . '"><input type="hidden" name="eid" value="' . e($p['id']) . '"><input type="hidden" name="state" value="' . $ps . '"><button class="gh sm">' . CFU_PR[$ps][0] . '</button></form> ';
  echo '<details style="display:inline-block"><summary class="btn gh sm">حذف</summary><form method="post" class="form" style="margin-top:6px">' . $hid('cfu_del') . '<input type="hidden" name="cid" value="' . e($C['id']) . '"><input type="hidden" name="k" value="pr"><input type="hidden" name="eid" value="' . e($p['id']) . '"><label>السبب<input name="why" required minlength="3"></label><button class="dg sm">حذف الوعد</button></form></details>'; }
 echo '</td></tr>'; } ?></tbody></table></div><?php endif; ?>
<?php if ($FUa): ?><h3 class="sub">سجل الإجراءات</h3><ul class="lr"><?php foreach ($FUa as $fa) { echo '<li><span class="x"><b>' . ard($fa['date']) . '</b><span>' . e($fa['text']) . ' <small class="mu">· ' . e($fa['by']) . '</small></span></span>';
 if (!$ro) echo '<details><summary class="btn gh sm">حذف</summary><form method="post" class="form" style="margin-top:6px">' . $hid('cfu_del') . '<input type="hidden" name="cid" value="' . e($C['id']) . '"><input type="hidden" name="k" value="acts"><input type="hidden" name="eid" value="' . e($fa['id']) . '"><label>السبب<input name="why" required minlength="3"></label><button class="dg sm">حذف الإجراء</button></form></details>';
 echo '</li>'; } ?></ul><?php endif; ?>
</section><?php endif; ?>
<?php if ($lgOn2): $LR = $LEG[$C['id']] ?? ['st' => '', 'ev' => []]; $LRst = $LR['st'] ?? ''; $LRev = array_filter((array)($LR['ev'] ?? []), fn($x) => empty($x['del'])); usort($LRev, fn($a, $b) => strcmp($b['date'] . $b['at'], $a['date'] . $a['at'])); ?>
<section class="card" id="legal"><h2>الإجراء القضائي <span class="mu"><?= $LRst !== '' ? '<span class="pill ' . LEGAL_ST[$LRst][1] . '">' . LEGAL_ST[$LRst][0] . '</span>' : 'لا يوجد إجراء' ?></span></h2>
<?php if ($LRev) { $L0 = $LRev[0]; echo '<p style="margin:0 0 12px"><b>آخر حدث:</b> ' . ard($L0['date']) . ' · ' . e($L0['text']) . '</p>'; } ?>
<?php if (!$ro): ?><form method="post"><?= $hid('legal_save') ?><input type="hidden" name="cid" value="<?= e($C['id']) ?>"><div class="form w4">
<label>الحالة<select name="st"><option value="">لا يوجد إجراء</option><?php foreach (LEGAL_ST as $k => [$l]) echo '<option value="' . $k . '"' . ($k === $LRst ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
<label>تاريخ الحدث<input type="date" name="date" value="<?= e($today) ?>"></label><label class="w2">الحدث<input name="text" maxlength="400" placeholder="مثال: جلسة أولى في المحكمة التجارية بالرياض"></label></div>
<p class="acts" style="margin:12px 0 0"><button>حفظ</button></p></form><?php endif; ?>
<?php if ($LRev): ?><h3 class="sub">سجل الأحداث</h3><ul class="lr"><?php foreach ($LRev as $ev) echo '<li><span class="x"><b>' . ard($ev['date']) . ($ev['st'] !== '' && isset(LEGAL_ST[$ev['st']]) ? ' · ' . LEGAL_ST[$ev['st']][0] : '') . '</b><span>' . e($ev['text']) . '</span></span><span class="w">' . e($ev['by']) . '</span>' . ($ro ? '' : '<details><summary class="btn gh sm">حذف</summary><form method="post" style="display:flex;gap:6px;margin-top:6px">' . $hid('legal_ev_del') . '<input type="hidden" name="cid" value="' . e($C['id']) . '"><input type="hidden" name="eid" value="' . e($ev['id']) . '"><input name="why" required minlength="3" maxlength="200" placeholder="سبب الحذف"><button class="dg sm">حذف</button></form></details>') . '</li>'; ?></ul><?php endif; ?>
</section><?php endif; ?>
<?= $ptBox($C) ?>
<?php if ($acOn): $A = $acc($C); if ($A['n'] || $A['ln'] || $A['paid']): ?>
<section class="card" id="acc"><h2>حساب العميل <span class="mu">كل العقود والفواتير</span></h2>
<dl class="facts" style="margin:0"><div><dt>قيمة العقود</dt><dd><?= money($A['value']) ?> <small>ريال · <?= $A['qy'] ? $A['n'] . ' عقد و' . $A['ln'] . ' فاتورة قيود' : ($A['n'] + $A['ln']) . ' عقد' . ($A['ln'] ? '، منها ' . $A['ln'] . ' مُدخل يدوياً' : '') ?></small></dd></div>
<div><dt>المحصّل</dt><dd><?= money($A['paid']) ?> <small>ريال<?= $A['lp'] ? ' · منها ' . money($A['lp']) . ' من فواتير قيود والعقود المُدخلة يدوياً' : '' ?></small></dd></div>
<div><dt>المتبقي</dt><dd><?= money($A['rem']) ?> <small>ريال</small></dd></div></dl></section>
<?php endif; endif; ?>
<?php if (sg_is_admin()): require_once __DIR__ . '/../../api/legacy-lib.php'; $lgD = lg_all(); $lgS = lg_sum($lgD, $C['id']); ?>
<section class="card" id="lgcl"><h2>الفواتير والسندات <span class="mu"><?= $lgS['n'] ?> عقد · <?= $lgS['np'] ?> دفعة</span></h2><?php if (!$lgS['n'] && !$lgS['np']) echo '<p class="mu">لا توجد فواتير أو عقود مُدخلة يدوياً لهذا العميل.</p>'; else { ?>
<dl class="facts" style="margin:0"><div><dt>قيمة العقود</dt><dd><?= money($lgS['total']) ?> <small>ريال</small></dd></div><div><dt>المحصّل</dt><dd><?= money($lgS['paid']) ?> <small>ريال</small></dd></div><div><dt>المتبقي</dt><dd><?= money($lgS['rem']) ?> <small>ريال</small></dd></div></dl><?php } ?>
<p class="acts" style="margin:12px 0 0"><a class="btn gh sm" href="?p=lg&c=<?= e($C['id']) ?>">فتح الفواتير والسندات</a><?php if (!sg_previewing()) echo ' <a class="btn gh sm" href="?p=lg&c=' . e($C['id']) . '#addc">+ عقد يدوي</a>'; ?></p></section>
<?php endif; ?>
<section class="card"><h2>الطلبات <span class="mu"><?= count($rq) ?></span></h2><?php if (!$rq) echo '<p class="mu">لا توجد طلبات مرتبطة بعد. اربط الطلب من صفحته.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>الطلب</th><th>المعدة</th><th>المسؤول</th><th>التاريخ</th></tr></thead><tbody>
<?php foreach (array_reverse($rq) as $x) echo '<tr><td><a href="?q=' . e($x['id']) . '" class="num">' . e($x['no'] ?? $x['id']) . '</a> <span class="pill">' . e(crm_req_status($x['id'])) . '</span></td><td>' . e($x['equipment'] ?? '') . '</td><td>' . (!empty($x['owner']) ? e(crm_user_name($x['owner'])) : '<span class="mu">بدون</span>') . '</td><td>' . ard(substr($x['ts'], 0, 10)) . '</td></tr>'; ?>
</tbody></table></div><?php } ?></section>
<?php if ($cEd): ?><section class="card"><h2>بيانات العميل</h2><?= $clForm($C, false) ?></section><?php endif; ?>
<?php if (!empty($C['dup_reason'])) echo '<p class="note">سُجل منفصلاً رغم تشابه البيانات: ' . e($C['dup_reason']) . '</p>'; ?>
<?php if ($cDel): require_once __DIR__ . '/../../api/purge-lib.php'; require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/partners-lib.php'; require_once __DIR__ . '/../../api/cr-lib.php';
  $clP = pg_client_plan($C['id']); global $clDelMsg; ?>
<section class="card" id="cldel"><h2>حذف العميل <span class="mu">للعملاء التجريبيين</span></h2>
<?php if (!empty($clDelMsg)) echo '<p class="msg e" style="margin:0 0 10px">' . e($clDelMsg) . '</p>'; ?>
<?php if (isset($clP['err'])): ?><p class="msg e" style="margin:0"><?= e($clP['err']) ?></p>
<?php elseif ($clP['subs'] && !$isAdmin): ?><p class="mu" style="margin:0">العميل عليه طلبات، وحذفه للأدمن الرئيسي فقط.</p>
<?php else: ?><p style="margin:0 0 6px">ما سيُحذف معه:</p><ul style="margin:0 0 10px;padding-inline-start:20px;font-size:14px"><?php foreach (pg_client_lines($clP) as $l) echo '<li>' . e($l) . '</li>'; ?></ul>
<p class="mu" style="margin:0 0 10px;font-size:13px">تُحفظ نسخة من كل ذلك في السجل، ولا تتكرر الأرقام.</p>
<form method="post" class="form" style="align-items:end" action="?p=cl&amp;c=<?= e($C['id']) ?>#cldel"><?= $hid('cl_del') ?><input type="hidden" name="cid" value="<?= e($C['id']) ?>">
<label>للتأكيد اكتب كلمة: <b>حذف</b><input name="confirm_word" autocomplete="off" spellcheck="false"></label>
<label>سبب الحذف (مثلاً: عميل تجربة)<input name="why" maxlength="300"></label>
<div class="acts"><button class="s dg">حذف العميل <?= e($C['name']) ?></button></div></form><?php endif; ?></section><?php endif; ?>
</main>
<?php else:
  $shown = array_filter($cls, function ($c) use ($lf, $qs) {
    if ($lf !== '' && $c['level'] !== $lf) return false;
    if ($qs === '') return true; $n = crm_norm_name($qs); $d = crm_digits($qs);
    return ($n !== '' && mb_strpos(crm_norm_name($c['name']), $n) !== false) || ($d !== '' && strlen($d) >= 4 && (strpos($c['unified'] . $c['cr'] . $c['vat'] . $c['phone'], $d) !== false));
  });
  uasort($shown, fn($a, $b) => strcmp($b['upd'] ?? $b['created'], $a['upd'] ?? $a['created'])); ?>
<header class="top"><div class="tt"><h1>العملاء والتحقق</h1><p>كل عميل يمر بثلاث مراحل: طلب جديد غير موثق، ثم شركة موثقة بعد قراءة السجل، ثم عميل معتمد للتعامل.</p></div><?php if ($cAdd): ?><a class="btn" href="#new">+ إضافة عميل</a><?php endif; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php $crdK = preg_replace('/[^a-f0-9]/', '', $_GET['crd'] ?? ''); $crdD = $crdK !== '' ? cr_get($crdK, CR_CL) : null;
if ($crdD && ($crdD['cid'] ?? '') === '' && $crcMine($crdD, null)): echo $crcBox($crdK, null);
elseif ($cAdd): ?><section class="card" id="crnew"><h2>إضافة عميل من السجل التجاري</h2>
<form method="post" class="form" enctype="multipart/form-data"><?= $hid('crc_upload') ?><label class="w2">ملف السجل التجاري<input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.webp"></label><div class="acts" style="align-self:end"><button class="s">رفع وقراءة</button></div></form>
<p class="mu" style="margin:8px 0 0;font-size:13px">ارفع السجل (يُفضّل PDF من وزارة التجارة، حتى 8 ميجابايت). تُقرأ البيانات ورمز QR في متصفحك، وتراجعها قبل إضافة العميل. إذا كانت الشركة مسجلة من قبل، تُحدّث بياناتها.</p>
<?php if ($crcWaiting): ?><h3 class="sub">بانتظار المراجعة</h3><ul style="margin:0;padding-inline-start:18px"><?php foreach ($crcWaiting as $wk => $wd) echo '<li><a href="?p=cl&amp;crd=' . e($wk) . '">' . e($wd['file']['o']) . '</a> <span class="mu">· رفعه ' . e($wd['by']) . ' · ' . ard(substr($wd['at'], 0, 10)) . '</span></li>'; ?></ul><?php endif; ?>
</section><?php endif; ?>
<?php if ($cAdd && !$wqOff): ?><section class="card" id="wq"><h2>قراءة سجل تجاري <span class="pill <?= $wready ? 'ok' : 'wr' ?>"><?= $wready ? 'الربط مع واثق مفعّل' : 'واثق غير مفعّل: إدخال يدوي' ?></span></h2>
<form method="post" class="form"><?= $hid('cl_wathq') ?><label>الرقم الموحد أو رقم السجل<input name="num" dir="ltr" inputmode="numeric" maxlength="10" required placeholder="7XXXXXXXXX" value="<?= e($wq['num'] ?? '') ?>"></label>
 <label style="display:flex;gap:6px;align-items:center;font-weight:400;align-self:end"><input type="checkbox" name="force" value="1" style="width:auto"> تجاهل النسخة المحفوظة</label><div class="acts" style="align-self:end"><button class="s">قراءة السجل</button></div></form>
<p class="mu" style="margin:8px 0 0;font-size:13px">القراءة تتم من الخادم، والمفتاح لا يظهر في المتصفح. النتيجة تُحفظ 7 أيام لتقليل الاستعلامات. إذا لم يكن الربط مفعّلاً، اكتب البيانات من السجل في النموذج أدناه، ويستمر الطلب.</p>
<?php if (!empty($wq['ok'])): $dd = crm_client_dupes(['unified' => $wq['card']['unified'], 'cr' => $wq['card']['cr'] ?: $wq['num'], 'name' => $wq['card']['name']], $cls); ?>
<h3 class="sub">نتيجة السجل</h3><?= $wqCard($wq['card'], $wq['from'], $wq['at']) ?>
<?php if ($dd): ?><p class="msg e" style="margin-top:12px">يوجد عميل مسجل يشبه هذه الشركة: <?php $i = 0; foreach ($dd as $cid => $d) { if ($i++) echo '، '; echo '<a href="?p=cl&c=' . e($cid) . '">' . e($d['c']['name']) . '</a>'; } ?>. افتحه ووثّقه بدلاً من إضافة سجل جديد.</p><?php endif; ?>
<h3 class="sub">حفظ كعميل موثق</h3><?= $clForm([], true, $wq['card']) ?>
<?php endif; ?></section><?php endif; ?>
<div class="bar" style="margin:0"><nav class="tabs" aria-label="مستوى العميل"><a href="?p=cl"<?= $lf === '' ? ' aria-current="page"' : '' ?>>الكل <span class="num"><?= count($cls) ?></span></a><?php foreach (CRM_LEVELS as $k => $l) echo '<a href="?p=cl&l=' . $k . '"' . ($lf === $k ? ' aria-current="page"' : '') . '>' . $l . ' <span class="num">' . count(array_filter($cls, fn($c) => $c['level'] === $k)) . '</span></a>'; ?></nav>
<form method="get" style="display:flex;gap:8px"><input type="hidden" name="p" value="cl"><?php if ($lf) echo '<input type="hidden" name="l" value="' . e($lf) . '">'; ?><input name="s" value="<?= e($qs) ?>" placeholder="اسم أو رقم موحد أو جوال"><button class="s sm">بحث</button></form></div>
<section class="card"><?php if (!$shown) echo '<p class="empty">' . ($cls ? 'لا توجد نتائج.' : 'لا يوجد عملاء بعد. أنشئ العميل من صفحة الطلب، أو اقرأ السجل التجاري، أو أضفه يدوياً.') . '</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>العميل</th><th>الأرقام</th><th>مسجل باسم</th><th>الطلبات</th><?php if ($acOn) echo '<th>قيمة العقود</th><th>المحصّل</th>'; ?><th>آخر تحديث</th></tr></thead><tbody>
<?php foreach ($shown as $c): $n = count($reqsOf($c)); ?><tr><td><a href="?p=cl&c=<?= e($c['id']) ?>"><b><?= e($c['name']) ?></b></a><span class="l2"><span class="pill <?= CRM_LEVEL_C[$c['level']] ?>"><?= CRM_LEVELS[$c['level']] ?></span><?= $c['kind'] === 'person' ? ' <span class="pill plain">فرد</span>' : '' ?><?= !empty($LEG[$c['id']]['st']) && $LEG[$c['id']]['st'] !== 'closed' ? ' <span class="pill dg">قضية: ' . LEGAL_ST[$LEG[$c['id']]['st']][0] . '</span>' : '' ?></span></td>
<td class="num"><?= e(($c['unified'] ?? '') ?: (($c['cr'] ?? '') ?: '—')) ?></td><td><?= !empty($c['owner']) ? e(crm_user_name($c['owner'])) : '<span class="mu">بدون</span>' ?></td><td class="num"><?= $n ?></td><?php if ($acOn) { $A = $acc($c); echo '<td class="num">' . ($A['value'] ? money($A['value']) : '<span class="mu">—</span>') . '</td><td class="num">' . ($A['paid'] ? money($A['paid']) : '<span class="mu">—</span>') . '</td>'; } ?><td><?= ard(substr($c['upd'] ?? $c['created'], 0, 10)) ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?></section>
<?php if ($cAdd): ?><section class="card" id="new"><h2>إضافة عميل يدوياً</h2><?= $clForm([], true) ?></section><?php endif; ?>
<?php if ($isAdmin && !$wqOff): ?><section class="card"><h2>إعدادات الربط مع واثق <span class="mu">للأدمن الرئيسي فقط</span></h2>
<p class="note">لم نشترك في واثق بعد. بعد الاشتراك، انسخ عنوان خدمة السجل التجاري ومفتاح الربط من حسابك في واثق. المفتاح يُحفظ على الخادم فقط ولا يظهر هنا بعد الحفظ.</p>
<form method="post" class="form" style="margin-top:12px" autocomplete="off"><?= $hid('wq_set') ?>
 <label class="w2">عنوان خدمة السجل التجاري<input name="url" dir="ltr" placeholder="https://api.wathq.sa/..." value="<?= e($wcfg['url']) ?>"></label>
 <label>مفتاح الربط<input name="key" type="password" dir="ltr" autocomplete="new-password" placeholder="<?= $wcfg['key'] !== '' ? 'محفوظ ومخفي، اتركه فارغاً لإبقائه' : 'غير محفوظ' ?>"></label>
 <label style="display:flex;gap:6px;align-items:center;font-weight:400;align-self:end"><input type="checkbox" name="on" value="1" style="width:auto"<?= $wcfg['on'] ? ' checked' : '' ?>> تفعيل الربط</label>
 <label style="display:flex;gap:6px;align-items:center;font-weight:400"><input type="checkbox" name="clear" value="1" style="width:auto"> حذف المفتاح المحفوظ</label>
 <div class="acts" style="grid-column:1/-1"><button class="s">حفظ إعدادات واثق</button></div></form></section><?php endif; ?>
</main>
<?php endif; ?>
