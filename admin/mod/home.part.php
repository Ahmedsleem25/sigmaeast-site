<?php
// Admin home: a bento dashboard (key figures, two simple charts, alerts, latest requests), then the full to-do list and the visitor reports.
// Every block shows only to users whose permissions cover its data; the server already scoped $reqs to an employee's own requests.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
$canReq = can('req'); $canPay = can('pay'); $canInv = can('inv'); $canCtr = can('ctr');
$in72 = date('Y-m-d', strtotime($today . ' +3 days')); $mon = substr($today, 0, 7);
$dayOf = fn($r) => substr($r['ts'] ?? '', 0, 10);
// requests
$todayN = count(array_filter($reqs, fn($r) => $dayOf($r) === $today));
$yestN = count(array_filter($reqs, fn($r) => $dayOf($r) === $since(1)));
$waitQ = array_values(array_filter($reqs, fn($r) => $r['status'] === 'أُرسل العرض'));
$noReply = array_values(array_filter($reqs, fn($r) => $r['status'] === 'جديد' && !isset($quotes[$r['id']])));
usort($noReply, fn($a, $b) => strcmp($a['ts'], $b['ts']));
$latest = $reqs; usort($latest, fn($a, $b) => strcmp($b['ts'] ?? '', $a['ts'] ?? '')); $latest = array_slice($latest, 0, 6);
$d14 = []; for ($i = 13; $i >= 0; $i--) $d14[$since($i)] = 0;
foreach ($reqs as $r) { $d = $dayOf($r); if (isset($d14[$d])) $d14[$d]++; }
$n14 = array_sum($d14); $p14 = 0; foreach ($reqs as $r) { $d = $dayOf($r); if ($d >= $since(27) && $d < $since(13)) $p14++; }
// contracts
$ctrAll = $canCtr ? sd_contracts() : [];
$ctrAct = count(array_filter($ctrAll, fn($c) => ($c['state'] ?? '') === 'active'));
$ctrUp = count(array_filter($ctrAll, fn($c) => ($c['state'] ?? '') === 'uploaded'));
// money: late instalments and late invoices; what came in this month
$invAll = $canInv ? inv_all() : [];
$invLate = 0; $invLateN = 0; $invMon = 0; $invDue = [];
foreach ($invAll as $iv) {
  if (inv_is_late($iv)) { $invLate += $iv['T']['total'] - inv_paid_sum($iv); $invLateN++; }
  foreach ($iv['pays'] ?? [] as $p) if (substr($p['date'] ?? '', 0, 7) === $mon) $invMon += (float)$p['amount'];
  foreach ($iv['refunds'] ?? [] as $p) if (substr($p['date'] ?? '', 0, 7) === $mon) $invMon -= (float)$p['amount'];
  if (($iv['state'] ?? '') === 'issued' && !inv_is_late($iv) && ($iv['due'] ?? '') !== '' && $iv['due'] <= $in72 && $iv['T']['total'] - inv_paid_sum($iv) > 0) $invDue[] = $iv;
}
$overdue = ($canPay ? $lateSum : 0) + $invLate; $overdueN = ($canPay ? count($lateC) : 0) + $invLateN;
$collected = ($canPay ? $paidMonth : 0) + $invMon;
// old work (main admin only, read-only): its running contracts and this month's collections count like new ones
$lgOn = sg_sees_money(); $LG = ['ctr' => [], 'pay' => []]; $lgAct = 0; $lgMon = 0;
if ($lgOn) { require_once __DIR__ . '/../../api/legacy-lib.php'; $LG = lg_all(); $lgAct = lg_active_n($LG, $today); $lgMon = lg_month_paid($LG, $mon); }
$collected += $lgMon;
// money board on the home screen (main admin only, read-only): the same figures as «الملخص المالي», old and new work together (Ahmed, 16 Dec 2026)
$HF = null; if ($lgOn) { require_once __DIR__ . '/../../api/fin-lib.php'; $HF = $finHF ?? fin_board($reqs, $pay, $today); $overdue = $HF['T']['late']; $overdueN = $HF['T']['lateC']; }
$due72 = $canPay ? array_values(array_filter($pay, fn($r) => $r['st'] !== 'paid' && $r['due'] !== '' && $r['due'] >= $today && $r['due'] <= $in72)) : [];
// fleet
$rentKind = [];
if ($fleetOn) foreach ($flEq as $q) if (($q['status'] ?? '') === 'rented') { $k = FL_KINDS[$q['kind']] ?? 'أخرى'; $rentKind[$k] = ($rentKind[$k] ?? 0) + 1; }
arsort($rentKind);
// documents near expiry: machine and driver papers, and approved companies' files
$docAl = [];
if ($fleetOn) foreach ($flAl as $a) { $own = $a['owner'] === 'drv' ? ($flDr[$a['oid']] ?? null) : ($flEqAll[$a['oid']] ?? null); if (!$own) continue;
  $docAl[] = [$a['st'] === 'expired', fl_doc_label($a['owner'], $a['kind']) . ' · ' . fl_no($own), $a['exp'], '?p=docs&o=' . $a['owner'] . ':' . $a['oid']]; }
if (can('co')) foreach ($expiring as $x) $docAl[] = [$x['exp'] < $today, $x['title'] . ' · ' . $x['co'], $x['exp'], '?p=co&c=' . $x['c']];
usort($docAl, fn($a, $b) => strcmp($a[2], $b[2]));
$ago = function ($ts) { $h = max(0, (int)floor((time() - strtotime($ts)) / 3600)); return $h < 1 ? 'منذ أقل من ساعة' : ($h < 48 ? 'منذ ' . $h . ' ساعة' : 'منذ ' . floor($h / 24) . ' يوم'); };
$pct = fn($a, $b) => $b ? round(($a - $b) / $b * 100) : null;
$stPill = ['جديد' => 'pr', 'قيد التسعير' => 'wr', 'أُرسل العرض' => 'wr', 'وافق العميل' => 'ok', 'طلب تعديل' => 'wr', 'تم التسليم' => 'ok', 'تم التحصيل' => 'ok', 'ملغي' => 'dg'];
?>
<header class="top"><div class="tt"><h1><?= $hour < 12 ? 'صباح الخير' : 'مساء الخير' ?></h1><p><?= $AR_D[(int)date('w')] ?> <?= ard($today) ?> · <?= $todo ? 'لديك ' . count($todo) . ' أمور تحتاج متابعة' : 'لا توجد أمور متأخرة اليوم' ?></p></div><?php if ($canReq): ?><a class="btn" href="?p=req#add">+ طلب جديد</a><?php endif; ?></header>
<main class="body hmg">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php $tdS = $todo; usort($tdS, fn($a, $b) => (['dg' => 0, 'wr' => 1, 'pr' => 2, 'ok' => 3][$a[0]] ?? 4) <=> (['dg' => 0, 'wr' => 1, 'pr' => 2, 'ok' => 3][$b[0]] ?? 4)); ?>
<section class="card att" id="todo"><h2>يحتاج انتباهك اليوم <span class="mu"><?= $tdS ? count($tdS) . ' أمر · الأهم أولاً' : 'كله تمام' ?></span></h2>
<ul class="todo"><?php if (!$tdS) echo '<li class="empty">لا توجد دفعات متأخرة أو طلبات جديدة أو أوراق تنتهي قريباً.</li>';
 $tdDir = function_exists('tk_director') && tk_director(sg_me()) && !sg_previewing(); // directors pass any item on as a task (Ahmed, 24 Dec 2026)
 foreach ($tdS as $i => [$k, $kl, $n, $d, $w, $wc, $u, $b]) echo '<li' . ($i >= 6 ? ' class="more"' : '') . '><span class="k ' . $k . '">' . $kl . '</span><div class="x"><b>' . e($n) . '</b><span>' . e($d) . '</span></div>' . ($w !== '' ? '<span class="w ' . $wc . '">' . e($w) . '</span>' : '') . '<a class="btn s sm" href="' . e($u) . '">' . $b . '</a>'
  . ($tdDir && !str_starts_with($u, '?p=task') ? '<a class="btn gh sm" href="?p=task&amp;new=1&amp;tt=' . rawurlencode(mb_substr($kl . ': ' . $n . ($d !== '' ? ' · ' . $d : ''), 0, 200)) . '&amp;tl=' . rawurlencode($u) . '&amp;ts=' . rawurlencode($kl) . '#tkadd" title="توجيه هذا الأمر لشخص من الفريق">توجيه</a>' : '') . '</li>'; ?></ul>
<?php if (count($tdS) > 6): ?><p style="margin:12px 0 0"><button type="button" class="btn s sm" onclick="var c=this.closest('.att');c.classList.toggle('all');this.textContent=c.classList.contains('all')?'أقل':'عرض الكل (<?= count($tdS) ?>)'">عرض الكل (<?= count($tdS) ?>)</button></p><?php endif; ?></section>
<?php if ($HF): $HT = $HF['T'];
 $hRows = []; foreach ($HF['rows'] as $k => $r) $hRows[$k] = ['n' => $r['name'], 'u' => $r['link'], 'nv' => round($r['nv'], 2), 'np' => round($r['np'], 2), 'nr' => round($r['nrem'], 2), 'lv' => round($r['lv'], 2), 'lp' => round($r['lp'], 2), 'lr' => round($r['lrem'], 2), 'rt' => round($r['ret'], 2)];
 // client status, last action and nearest payment promise on each client row (final design file, 20 Dec 2026)
 require_once __DIR__ . '/../../api/cfu-lib.php'; require_once __DIR__ . '/../../api/legal-lib.php'; $fuAll = cfu_all(); $fuLg = legal_all(); $fuOpen = legal_open();
 foreach ($hRows as $k => &$hr) { if (strpos($k, 'c:') !== 0) continue; $fcid = substr($k, 2); $fr = ($fuAll[$fcid] ?? []) + ['st' => 'active', 'pr' => [], 'acts' => []];
  $hr['st'] = cfu_status($fcid, $fr, $fuOpen); if ($la = cfu_last_act($fr, $fuLg[$fcid] ?? null)) $hr['la'] = [$la['date'], mb_substr($la['text'], 0, 70)]; if ($np = cfu_next_promise($fr)) $hr['pr'] = [$np['date'], round($np['amount'], 2)]; }
 unset($hr);
 $hIt = fn($x, $d) => ['k' => $x['key'], 'w' => $x['what'], 'a' => $x['amount'], 'd' => $x[$d], 'g' => $x['days'], 'u' => $x['link'], 's' => $x['src'] ?? 'new'];
 $hMv = fn($x) => ['k' => $x['key'], 'd' => $x['d'], 'a' => $x['a'], 'w' => $x['w'], 't' => $x['t'] ?? '', 'u' => $x['u'] ?? ''];
 $hData = ['today' => $today, 'stl' => CFU_ST, 'rows' => $hRows, 'late' => array_map(fn($x) => $hIt($x, 'since'), $HF['late']), 'next' => array_map(fn($x) => $hIt($x, 'on'), $HF['next']), 'col' => array_map($hMv, $HF['col']), 'bill' => array_map($hMv, $HF['bill'])];
 $hKs = $hRows; uasort($hKs, fn($a, $b) => strcmp($a['n'], $b['n'])); $hYrs = []; foreach (array_merge($HF['col'], $HF['bill']) as $x) $hYrs[substr($x['d'], 0, 4)] = 1; $hYrs[substr($today, 0, 4)] = 1; krsort($hYrs); ?>
<section class="card hmoney" id="hm" aria-label="التحصيل والعملاء"><h2>التحصيل والعملاء <span class="mu">كل العقود والفواتير · للعرض فقط</span> <a href="?p=fin">الملخص المالي</a></h2>
<form class="hm-f" role="search" aria-label="فلاتر المبالغ" onsubmit="return false">
 <label><span>العميل</span><select id="hmK"><option value="">كل العملاء</option><?php foreach ($hKs as $k => $r) echo '<option value="' . e($k) . '">' . e($r['n']) . '</option>'; ?></select></label>
 <label class="hm-s"><span class="sr">بحث باسم العميل</span><input type="search" id="hmQ" placeholder="ابحث باسم العميل" autocomplete="off"></label>
 <div class="hm-pd"><label><span>فترة التحصيل</span><select id="hmPm"><option value="">كل الفترات</option><option value="range">من تاريخ لتاريخ</option><option value="month">شهر</option><option value="year">سنة</option></select></label>
  <label data-pm="range" hidden><span>من</span><input type="date" id="hmFr"></label><label data-pm="range" hidden><span>إلى</span><input type="date" id="hmTo"></label>
  <label data-pm="month" hidden><span>الشهر</span><input type="month" id="hmMo" value="<?= substr($today, 0, 7) ?>"></label>
  <label data-pm="year" hidden><span>السنة</span><select id="hmYr"><?php foreach ($hYrs as $y => $_) echo '<option' . ($y == substr($today, 0, 4) ? ' selected' : '') . '>' . e($y) . '</option>'; ?></select></label></div>
 <nav class="tabs" id="hmT" aria-label="حالة العميل"><a href="#hm" data-t="" aria-current="page">الكل</a><a href="#hm" data-t="late">متأخر</a><a href="#hm" data-t="run">شغّال</a><a href="#hm" data-t="done">منتهي</a></nav>
 <label><span>عمر التأخير</span><select id="hmA"><option value="">كل المتأخرات</option><option value="0-30">أقل من 30 يوم</option><option value="31-90">من 31 إلى 90 يوماً</option><option value="91-180">من 91 إلى 180 يوماً</option><option value="181-99999">أكثر من 180 يوماً</option></select></label>
 <label><span>مواعيد السداد</span><select id="hmP"><option value="7">خلال 7 أيام</option><option value="30" selected>خلال 30 يوم</option><option value="90">خلال 3 شهور</option><option value="365">خلال سنة</option><option value="99999">كل المواعيد</option></select></label>
 <button type="button" class="btn s sm" id="hmR" hidden>مسح الفلاتر</button>
</form>
<?php // this month's collection (Ahmed, 22 Dec 2026: «اريد من ضمن الرائسيه مربع يكون في تحصيل الشهر»): what came in since the 1st, and what is still due by the month's end
 $hmS = substr($today, 0, 8) . '01'; $hmE = date('Y-m-t', strtotime($today)); $hmIn = 0.0; $hmInN = 0; foreach ($HF['col'] as $x) if ($x['d'] >= $hmS && $x['d'] <= $hmE) { $hmIn += $x['a']; $hmInN++; }
 $hmDue = 0.0; $hmDueN = 0; foreach ($HF['next'] as $x) if ($x['on'] <= $hmE) { $hmDue += $x['amount']; $hmDueN++; } foreach ($HF['late'] as $x) if ($x['since'] >= $hmS) { $hmDue += $x['amount']; $hmDueN++; }
 $hmMN = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'][(int)substr($today, 5, 2) - 1]; $hmPc = $hmIn + $hmDue > 0 ? (int)round($hmIn / ($hmIn + $hmDue) * 100) : 0; ?>
<div class="hm-mon card" aria-label="تحصيل شهر <?= $hmMN ?>">
 <div class="hm-mt"><b>تحصيل شهر <?= $hmMN ?></b><span class="mu">من 1 <?= $hmMN ?> حتى اليوم</span></div>
 <div class="hm-mg"><div class="kd" data-kd="mc" tabindex="0" role="button"><span>المحصّل</span><b class="num rsx" title="ريال سعودي"><?= number_format($hmIn, 2) ?></b><small class="mu"><?= $hmInN ?> سند</small></div>
 <div class="kd" data-kd="md" tabindex="0" role="button"><span>مستحق خلال الشهر ولم يُحصّل</span><b class="num wr rsx" title="ريال سعودي"><?= number_format($hmDue, 2) ?></b><small class="mu"><?= $hmDueN ?> دفعة حتى <?= (int)substr($hmE, 8) ?> <?= $hmMN ?></small></div></div>
 <div class="hm-mb" role="img" aria-label="حُصّل <?= $hmPc ?>% من المطلوب هذا الشهر"><i style="width:<?= $hmPc ?>%"></i></div><small class="mu">حُصّل <?= $hmPc ?>% مما يخص هذا الشهر · اضغط على أي رقم لتفاصيله</small></div>
<style>.hm-mon{display:block;text-decoration:none;color:inherit;margin:14px 0 0;padding:16px 18px;border-top:3px solid var(--ok)}.hm-mt{display:flex;justify-content:space-between;align-items:baseline;gap:10px;flex-wrap:wrap}.hm-mt b{font-size:16px;color:var(--navy)}.hm-mg{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin:12px 0}.hm-mg div{display:flex;flex-direction:column;gap:2px}.hm-mg span{font-size:13px;color:var(--mu)}.hm-mg b{font-size:24px;direction:ltr;display:flex;align-items:center;gap:.28em;justify-content:flex-end;color:var(--ok)}.hm-mg b.wr{color:var(--wr)}.hm-mg b small{font-size:13px;color:var(--mu);font-weight:400}.hm-mb{height:8px;border-radius:99px;background:var(--ln-s,#eee);overflow:hidden;margin:0 0 6px}.hm-mb i{display:block;height:100%;background:var(--ok);border-radius:99px}</style>
<div class="kpis" aria-live="polite">
 <div class="kpi ok kd" data-kd="cl" tabindex="0" role="button"><span>المحصّل في الفترة</span><b data-k="cl">0</b><small>ريال · <span data-k="cln">0</span> حركة · <span data-k="pl">كل الفترات</span></small></div>
 <div class="kpi kd" data-kd="bl" tabindex="0" role="button"><span>المفوتر في الفترة</span><b data-k="bl">0</b><small>ريال · عقود وفواتير بتاريخها</small></div>
 <div class="kpi kd" data-kd="v" tabindex="0" role="button"><span>إجمالي العقود والفواتير</span><b data-k="v"><?= number_format($HT['value'], 2) ?></b><small>ريال · <span data-k="c"><?= count($HF['rows']) ?></span> عميل</small></div>
 <div class="kpi ok kd" data-kd="p" tabindex="0" role="button"><span>المدفوع</span><b data-k="p"><?= number_format($HT['paid'], 2) ?></b><small>ريال · <span data-k="pp"><?= $HT['value'] > 0 ? round($HT['paid'] / $HT['value'] * 100) : 0 ?>%</span> من الإجمالي</small></div>
 <div class="kpi wr kd" data-kd="r" tabindex="0" role="button"><span>المتبقي</span><b data-k="r"><?= number_format($HT['rem'], 2) ?></b><small>ريال<span data-k="rt"><?= $HT['ret'] > 0.009 ? ' · منها حجز جودة ' . number_format($HT['ret'], 2) : '' ?></span></small></div>
 <div class="kpi dg kd" data-kd="l" tabindex="0" role="button"><span>المتأخر</span><b data-k="l"><?= number_format($HT['late'], 2) ?></b><small>ريال · <span data-k="lc"><?= $HT['lateC'] ?></span> عميل</small></div>
 <div class="kpi pr kd" data-kd="n" tabindex="0" role="button"><span>مستحق في الفترة</span><b data-k="n"><?= number_format($HT['n30'], 2) ?></b><small>ريال · <span data-k="nc">خلال 30 يوم</span></small></div>
</div>
<div id="hmKd" class="hm-md hm-kd" hidden></div>
<div class="hm-ch">
 <figure class="w2"><figcaption>الفواتير والتحصيل <span class="mu">آخر 8 شهور بالريال · اضغط على شهر لعملائه</span></figcaption><div class="lcl"><span><i style="background:var(--bl)"></i>الفواتير</span><span><i style="background:var(--ok)"></i>المحصّل</span></div><div id="hmC5"></div></figure>
 <figure class="w2" id="hmF4"><figcaption>التحصيل شهر بشهر <span class="mu" id="hmC4n"></span> <span class="mu">· قف على الشهر لملخصه، واضغط عليه لعملائه</span></figcaption><div id="hmC4"></div><div id="hmC4d" class="hm-md" hidden></div></figure>
 <figure><figcaption>المدفوع والمتبقي <span class="mu">اضغط على جزء لعملائه</span></figcaption><div id="hmC1" class="hm-d"></div></figure>
 <figure><figcaption>أعمار المتأخرات <span class="mu">اضغط على عمود لعملائه</span></figcaption><div id="hmC2"></div></figure>
 <figure><figcaption>المستحق في الأشهر القادمة <span class="mu">اضغط على شهر لعملائه</span></figcaption><div id="hmC3"></div></figure>
 <div id="hmC3d" class="hm-md w2" hidden></div>
</div>
<div class="g g2 hm-t">
 <div><h3 class="hm3">العملاء <span class="mu" id="hmCn"></span></h3><div class="tbl"><table><thead><tr><th>العميل</th><th>المتبقي (ريال)</th><th>المتأخر</th><th>متأخر من</th></tr></thead><tbody id="hmCl"></tbody></table></div><button type="button" class="btn s sm" id="hmMore" hidden>عرض كل العملاء</button></div>
 <div class="hm-co"><h3 class="hm3">حركات التحصيل <span class="mu" id="hmCon"></span></h3><div class="tbl"><table><thead><tr><th>العميل</th><th>الحركة</th><th>المبلغ (ريال)</th><th>التاريخ</th></tr></thead><tbody id="hmCo"></tbody></table></div><button type="button" class="btn s sm" id="hmMore3" hidden>عرض كل الحركات</button></div>
 <div><h3 class="hm3">آخر الفواتير <span class="mu" id="hmBn"></span></h3><div class="tbl"><table><thead><tr><th>الفاتورة</th><th>العميل</th><th>المبلغ (ريال)</th><th>التاريخ</th></tr></thead><tbody id="hmBl"></tbody></table></div></div>
 <div><h3 class="hm3">مواعيد السداد القادمة <span class="mu" id="hmNn"></span></h3><div class="tbl"><table><thead><tr><th>العميل</th><th>البند</th><th>المبلغ (ريال)</th><th>الموعد</th></tr></thead><tbody id="hmNx"></tbody></table></div><button type="button" class="btn s sm" id="hmMore2" hidden>عرض كل المواعيد</button></div>
</div>
<p class="mu" style="font-size:13px;margin:10px 0 0">فواتير قيود تستحق بعد شهر من تاريخها، وحجز جودة الأعمال بعد سنة. الأرقام هنا للعرض فقط، والتعديل من صفحات الدفعات والفواتير وصفحة «الفواتير والسندات».</p>
<noscript><p class="mu">الفلاتر والرسوم محتاجة تشغيل JavaScript في المتصفح. الأرقام فوق صحيحة من غيرها، والتفاصيل في «الملخص المالي».</p></noscript>
<script type="application/json" id="hmData"><?= json_encode($hData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script>
(function(){
const D=JSON.parse(document.getElementById('hmData').textContent),$=id=>document.getElementById(id);
const M=['يناير','فبراير','مارس','أبريل','مايو','يونيو','يوليو','أغسطس','سبتمبر','أكتوبر','نوفمبر','ديسمبر'];
const f0=n=>(Math.round(n*100)/100).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2}),esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const dt=d=>{const p=d.split('-');return (+p[2])+' '+M[+p[1]-1]+' '+p[0]};
const S={kd:'',kdk:'',cm:'',nm:'',ak:'',cmk:'',nmk:'',dn:'',q:'',t:'',a:'',p:30,all:false,all2:false,all3:false,k:'',pm:'',fr:'',to:'',mo:'',yr:''};
const pr=()=>S.pm==='range'?[S.fr||'0000-00-00',S.to||'9999-12-31']:S.pm==='month'&&S.mo?[S.mo+'-01',S.mo+'-31']:S.pm==='year'&&S.yr?[S.yr+'-01-01',S.yr+'-12-31']:null;
const inP=d=>{const r=pr();return !r||(d>=r[0]&&d<=r[1])};
const okK=k=>!S.k||k===S.k;
const inAge=g=>{if(!S.a)return true;const [x,y]=S.a.split('-').map(Number);return g>=x&&g<=y};
const lateBy={};D.late.forEach(x=>{lateBy[x.k]=(lateBy[x.k]||0)+x.a});
const stOf=k=>{const r=D.rows[k];return (lateBy[k]||0)>0.009?'late':(r.nr+r.lr)>0.009?'run':'done'};
const okT=k=>!S.t||(D.rows[k]&&stOf(k)===S.t),okQ0=k=>!S.q||(D.rows[k]&&D.rows[k].n.toLowerCase().includes(S.q)),okQ=k=>okK(k)&&okQ0(k);
function bars(el,data,opt){ // data: [{l,v,cls,key,tip}] simple vertical bars, values in riyals with halalas (Ahmed, 20 Dec 2026: full English numbers, no «ك»)
 const bw=78,W=Math.max(360,data.length*bw),H=150,mx=Math.max(1,...data.map(d=>d.v)),sw=W/data.length;
 el.innerHTML='<svg class="ch" viewBox="0 0 '+W+' '+(H+30)+'" role="img" aria-label="'+esc(opt.label)+'">'+data.map((d,i)=>{const h=Math.round(d.v/mx*(H-24)),x=i*sw+sw*.18,w=sw*.64;
  return '<g'+(d.key!==undefined?' data-key="'+esc(d.key)+'" class="ck'+(d.on?' on':'')+'" tabindex="0" role="button"':'')+(d.tip?' data-tip="'+esc(d.tip)+'"':'')+'><title>'+esc(d.l)+': '+f0(d.v)+' ريال</title><rect x="'+i*sw+'" y="0" width="'+sw+'" height="'+H+'" class="hit"/><rect x="'+x+'" y="'+(H-Math.max(h,2))+'" width="'+w+'" height="'+Math.max(h,2)+'" rx="3" class="'+(d.cls||'b')+'"/>'+(d.v?'<text x="'+(x+w/2)+'" y="'+(H-h-6)+'" class="v">'+f0(d.v)+'</text>':'')+'<text x="'+(x+w/2)+'" y="'+(H+18)+'" class="d">'+esc(d.l)+'</text></g>'}).join('')+'<line x1="0" y1="'+(H+.5)+'" x2="'+W+'" y2="'+(H+.5)+'" class="ax"/></svg>';
}
// drill-down (Ahmed, 24 Dec 2026: «اضغط علي اي شي في الشارت يتغير علي حسب بيانته»): a click turns the chart into the chart of what is inside
// the bar (clients, then that client's invoices and payments), with a back button. Horizontal bars, names on the right.
function hbars(el,data,opt){
 const fg=el.closest('figure');if(fg)fg.classList.add('dd-on');
 const W=760,LW=280,RH=30,top=data.slice(0,14),rest=data.slice(14),rows=rest.length?top.concat([{l:'باقي '+rest.length+' بند',v:rest.reduce((a,d)=>a+d.v,0),cls:'b'}]):top;
 const mx=Math.max(1,...rows.map(d=>d.v)),H=Math.max(1,rows.length)*RH+6,BW=W-LW-110;
 const head='<div class="dd-h"><button type="button" class="btn s sm" data-back="1">← رجوع</button> <b>'+esc(opt.title)+'</b> <small class="dd-s">'+esc(opt.sub||'')+'</small></div>';
 if(!rows.length){el.innerHTML=head+'<p class="mu">'+esc(opt.empty||'لا توجد بيانات.')+'</p>';return}
 el.innerHTML=head+'<svg class="ch hb" viewBox="0 0 '+W+' '+H+'" role="img" aria-label="'+esc(opt.title)+'">'+rows.map((d,i)=>{const y=i*RH+3,w=Math.max(2,Math.round(d.v/mx*BW)),x=W-LW-8-w,nmT=d.l.length>44?d.l.slice(0,43)+'…':d.l;
  const g='<g'+(d.key!==undefined?' data-key="'+esc(d.key)+'" class="ck" tabindex="0" role="button"':'')+(d.tip?' data-tip="'+esc(d.tip)+'"':'')+'><title>'+esc(d.l)+': '+f0(d.v)+' ريال</title><rect x="0" y="'+y+'" width="'+W+'" height="'+(RH-2)+'" class="hit"/><rect x="'+x+'" y="'+(y+6)+'" width="'+w+'" height="'+(RH-14)+'" rx="3" class="'+(d.cls||'b')+'"/><text x="'+(x-6)+'" y="'+(y+RH/2+3)+'" class="v" style="text-anchor:end">'+f0(d.v)+'</text><text x="'+(W-2)+'" y="'+(y+RH/2+4)+'" class="d nm" style="text-anchor:end">'+esc(nmT)+'</text></g>';
  return d.u&&d.key===undefined?'<a href="'+esc(d.u)+'">'+g+'</a>':g}).join('')+'</svg>';
}
// invoices and collections month by month, a point opens that month's clients in the chart below (24 Dec 2026)
function lineCh(el,ms,A,B){const W=760,H=240,p=[22,56,30,14],mx=Math.max(1,...A,...B)*1.12,n=ms.length;
 const X=i=>W-p[1]-(n>1?i*(W-p[1]-p[3])/(n-1):0),Y=v=>p[0]+(1-v/mx)*(H-p[0]-p[2]),pth=a=>a.map((v,i)=>(i?'L':'M')+X(i).toFixed(1)+' '+Y(v).toFixed(1)).join(' ');
 let g='';[0,.5,1].forEach(t=>{const v=mx/1.12*t,y=Y(v);g+='<line x1="'+p[3]+'" x2="'+(W-p[1])+'" y1="'+y+'" y2="'+y+'" class="gl"/><text x="'+(W-4)+'" y="'+(y+4)+'" text-anchor="end">'+(v>=1000?Math.round(v/1000).toLocaleString('en-US')+'k':Math.round(v))+'</text>'});
 if(n>1)g+='<path d="'+pth(A)+' L'+X(n-1)+' '+(H-p[2])+' L'+X(0)+' '+(H-p[2])+'Z" class="ar"/>';g+='<path d="'+pth(A)+'" class="sa"/><path d="'+pth(B)+'" class="sb"/>';
 ms.forEach((m,i)=>{const lab=M[+m.slice(5)-1]+' '+m.slice(0,4);g+='<g class="pt" data-key="c'+m+'" tabindex="0" role="button" data-tip="'+esc(lab+'\nالفواتير: '+f0(A[i])+' ريال\nالمحصّل: '+f0(B[i])+' ريال')+'"><rect class="hit" x="'+(X(i)-30)+'" y="0" width="60" height="'+H+'"/><circle cx="'+X(i)+'" cy="'+Y(A[i])+'" r="4" style="stroke:var(--bl)"/><circle cx="'+X(i)+'" cy="'+Y(B[i])+'" r="4" style="stroke:var(--ok)"/><text x="'+X(i)+'" y="'+(H-8)+'" text-anchor="middle">'+M[+m.slice(5)-1]+'</text></g>'});
 el.innerHTML='<svg class="lc" viewBox="0 0 '+W+' '+H+'" role="img" aria-label="الفواتير والتحصيل شهر بشهر">'+g+'</svg>'}
// group items by client, largest first
const byClient=(items,cls)=>{const by={};items.forEach(x=>{(by[x.k]=by[x.k]||[]).push(x)});return Object.entries(by).map(([k,it])=>({l:nm(k)||'عميل',v:it.reduce((a,x)=>a+x.a,0),key:'k:'+k,cls,tip:tipOf(nm(k)||'عميل',it)})).sort((a,b)=>b.v-a.v)};
// one client's items, each bar opens its invoice or receipt
const itemBars=(items,cls)=>items.slice().sort((a,b)=>b.a-a.a).map(x=>({l:x.w+' · '+dt(x.d),v:x.a,cls,u:x.u||undefined}));
// hover card and click details for one month (Ahmed, 20 Dec 2026: «عند الوقوف علي شهر يتم الضغط عليه ويظهر تفاصيل الشهر»)
const nm=k=>D.rows[k]?D.rows[k].n:'';
// status pill, last action and nearest payment promise under the client's name
const fu=c=>{let o='';if(c.st&&c.st!=='active'&&D.stl[c.st])o+=' <span class="pill '+D.stl[c.st][1]+'">'+esc(D.stl[c.st][0])+'</span>';const b=[];if(c.la)b.push('آخر إجراء '+dt(c.la[0])+': '+esc(c.la[1]));if(c.pr)b.push('<span class="'+(c.pr[0]<D.today?'dgt':'')+'">وعد سداد '+dt(c.pr[0])+' · '+f0(c.pr[1])+'</span>');return o+(b.length?'<span class="l2">'+b.join(' · ')+'</span>':'')};
function tipOf(lab,items){const t=items.reduce((a,x)=>a+x.a,0),by={};items.forEach(x=>{by[x.k]=(by[x.k]||0)+x.a});
 const top=Object.entries(by).sort((a,b)=>b[1]-a[1]).slice(0,3).map(([k,v])=>(nm(k)||'عميل')+': '+f0(v));
 return [lab,'الإجمالي: '+f0(t)+' ريال',items.length+' حركة · '+Object.keys(by).length+' عميل'].concat(top).join('\n')}
function monthBox(el,title,items,empty){
 if(!items){el.hidden=true;el.innerHTML='';return}
 const t=items.reduce((a,x)=>a+x.a,0),cl=new Set(items.map(x=>x.k)).size;
 el.hidden=false;el.innerHTML='<div class="hm-mh"><b>'+esc(title)+'</b> <span class="mu">'+items.length+' حركة · '+cl+' عميل · الإجمالي <b class="num">'+f0(t)+'</b> ريال</span> <button type="button" class="btn s sm" data-close="1">إغلاق</button></div>'
  +(items.length?'<div class="tbl"><table><thead><tr><th>العميل</th><th>البند</th><th>المبلغ (ريال)</th><th>التاريخ</th></tr></thead><tbody>'+items.slice().sort((a,b)=>a.d<b.d?-1:a.d>b.d?1:b.a-a.a).map(x=>'<tr><td>'+esc(nm(x.k))+'</td><td>'+(x.u?'<a href="'+esc(x.u)+'">'+esc(x.w)+'</a>':esc(x.w))+'</td><td><b class="num'+(x.a<0?' dg':'')+'">'+f0(x.a)+'</b></td><td>'+dt(x.d)+'</td></tr>').join('')+'</tbody></table></div>':'<p class="mu">'+empty+'</p>');
}
function donut(el,parts){const t=parts.reduce((a,p)=>a+p.v,0)||1;let a=0,R=52,C=2*Math.PI*R,o='';
 parts.forEach(p=>{const l=p.v/t*C;o+='<circle r="'+R+'" cx="70" cy="70" fill="none" stroke-width="20" class="'+p.cls+'"'+(p.key?' data-dn="'+p.key+'" tabindex="0" role="button" style="cursor:pointer"':'')+' stroke-dasharray="'+l+' '+(C-l)+'" stroke-dashoffset="'+(-a)+'"><title>'+esc(p.l)+': '+f0(p.v)+' ريال</title></circle>';a+=l});
 el.innerHTML='<svg viewBox="0 0 140 140" class="dn" role="img" aria-label="المدفوع والمتبقي"><g transform="rotate(-90 70 70)">'+o+'</g><text x="70" y="66" class="dv">'+Math.round(parts[0].v/t*100)+'%</text><text x="70" y="86" class="dl">مدفوع</text></svg><ul class="lg">'+parts.map(p=>'<li'+(p.key?' data-dn="'+p.key+'" style="cursor:pointer"':'')+'><i class="'+p.cls+'"></i>'+esc(p.l)+' <b class="num">'+f0(p.v)+'</b></li>').join('')+'</ul>';}
function draw(){
 document.querySelectorAll('#hm figure.dd-on').forEach(f=>f.classList.remove('dd-on'));
 const keys=Object.keys(D.rows).filter(k=>okQ(k)&&okT(k)),late=D.late.filter(x=>okT(x.k)&&okQ(x.k)),lateA=late.filter(x=>inAge(x.g)),next=D.next.filter(x=>okT(x.k)&&okQ(x.k));
 const nextP=next.filter(x=>x.g<=S.p);let V=0,P=0,R=0,RT=0;const per={};
 keys.forEach(k=>{const r=D.rows[k],v=r.nv+r.lv,p=r.np+r.lp,rm=r.nr+r.lr;
  V+=v;P+=p;R+=rm;RT+=r.rt;per[k]={k,n:r.n,u:r.u,v,rem:rm,late:0,since:'',g:0,st:r.st||'',la:r.la||null,pr:r.pr||null}});
 lateA.forEach(x=>{const c=per[x.k];if(!c)return;c.late+=x.a;if(!c.since||x.d<c.since){c.since=x.d;c.g=x.g}});
 const L=lateA.reduce((a,x)=>a+x.a,0),N=nextP.reduce((a,x)=>a+x.a,0);
 let list=Object.values(per).filter(c=>c.v>0||c.rem>0);if(S.a)list=list.filter(c=>c.late>0.009);
 list.sort((a,b)=>b.g-a.g||b.rem-a.rem||a.n.localeCompare(b.n,'ar'));
 const K=k=>document.querySelector('#hm [data-k="'+k+'"]');
 K('v').textContent=f0(V);K('p').textContent=f0(P);K('r').textContent=f0(R);K('l').textContent=f0(L);K('n').textContent=f0(N);
 K('c').textContent=list.length;K('pp').textContent=(V?Math.round(P/V*100):0)+'%';K('rt').textContent=RT>0.009?' · منها حجز جودة '+f0(RT):'';
 K('lc').textContent=list.filter(c=>c.late>0.009).length;K('nc').textContent=$('hmP').selectedOptions[0].textContent;
 const DN={p:['المدفوع حسب العميل','p'],r:['المتبقي غير المتأخر حسب العميل','r'],l:['المتأخر حسب العميل','l']};
 if(S.dn){const pc=Object.values(per).map(c=>({l:c.n,u:c.u,v:S.dn==='p'?c.v-c.rem:S.dn==='l'?c.late:Math.max(0,c.rem-c.late),cls:S.dn==='l'?'b-dg':S.dn==='p'?'b-ok':'b'})).filter(d=>d.v>0.009).sort((a,b)=>b.v-a.v);
  $('hmC1').classList.remove('hm-d');hbars($('hmC1'),pc,{title:DN[S.dn][0],sub:pc.length+' عميل · '+f0(pc.reduce((a,d)=>a+d.v,0))+' ريال',empty:'لا يوجد عملاء.'});}
 else{$('hmC1').classList.add('hm-d');donut($('hmC1'),[{l:'المدفوع',v:P,cls:'s-ok',key:'p'},{l:'متبقٍ غير متأخر',v:Math.max(0,R-L),cls:'s-wr',key:'r'},{l:'متأخر',v:Math.min(L,R),cls:'s-dg',key:'l'}]);}
 const B=[['0-30','أقل من 30'],['31-90','31–90'],['91-180','91–180'],['181-99999','+180']];
 const bL=k=>(B.find(b=>b[0]===k)||['',''])[1];
 if(S.a){const it=late.filter(x=>inAge(x.g));
  if(S.ak){const mine=it.filter(x=>x.k===S.ak);hbars($('hmC2'),itemBars(mine,'b-dg'),{title:nm(S.ak)+' · متأخر '+bL(S.a)+' يوم',sub:mine.length+' بند · '+f0(mine.reduce((a,x)=>a+x.a,0))+' ريال · اضغط على البند لفتحه',empty:'لا توجد بنود.'})}
  else{const cb=byClient(it,'b-dg');hbars($('hmC2'),cb,{title:'متأخر '+bL(S.a)+' يوم حسب العميل',sub:cb.length+' عميل · '+f0(it.reduce((a,x)=>a+x.a,0))+' ريال · اضغط على العميل لفواتيره',empty:'لا توجد متأخرات في هذه الفئة.'})}}
 else bars($('hmC2'),B.map(([k,l])=>{const [x,y]=k.split('-').map(Number);return {l:l+' يوم',key:k,on:S.a===k,cls:S.a&&S.a!==k?'b-off':['b-ok','b','b-am','b-dg'][B.findIndex(z=>z[0]===k)]||'b-dg',v:late.filter(z=>z.g>=x&&z.g<=y).reduce((a,z)=>a+z.a,0),tip:tipOf('متأخر '+l+' يوم',late.filter(z=>z.g>=x&&z.g<=y))}}),{label:'المتأخرات حسب عمر التأخير'});
 const mo=[];const t0=new Date(D.today+'T00:00:00');for(let i=0;i<6;i++){const d=new Date(t0.getFullYear(),t0.getMonth()+i,1);mo.push(d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0'))}
 if(S.nm){const it=next.filter(x=>x.d.slice(0,7)===S.nm),lab=M[+S.nm.slice(5)-1]+' '+S.nm.slice(0,4);
  if(S.nmk){const mine=it.filter(x=>x.k===S.nmk);hbars($('hmC3'),itemBars(mine,'b'),{title:nm(S.nmk)+' · المستحق في '+lab,sub:mine.length+' بند · '+f0(mine.reduce((a,x)=>a+x.a,0))+' ريال · اضغط على البند لفتحه'})}
  else{const cb=byClient(it,'b');hbars($('hmC3'),cb,{title:'المستحق في '+lab+' حسب العميل',sub:cb.length+' عميل · '+f0(it.reduce((a,x)=>a+x.a,0))+' ريال',empty:'لا توجد مبالغ مستحقة في هذا الشهر.'})}}
 else bars($('hmC3'),mo.map((m,i)=>{const it=next.filter(x=>x.d.slice(0,7)===m),lab=M[+m.slice(5)-1]+' '+m.slice(0,4);return {l:M[+m.slice(5)-1],key:'n'+m,on:S.nm===m,cls:i?'b':'b-now',v:it.reduce((a,x)=>a+x.a,0),tip:tipOf('المستحق في '+lab,it)}}),{label:'المبالغ المستحقة في كل شهر من الأشهر الستة القادمة'});
 monthBox($('hmC3d'),S.nm?'المستحق في '+M[+S.nm.slice(5)-1]+' '+S.nm.slice(0,4):'',S.nm?next.filter(x=>x.d.slice(0,7)===S.nm&&(!S.nmk||x.k===S.nmk)):null,'لا توجد مبالغ مستحقة في هذا الشهر.');
 const shown=S.all?list:list.slice(0,8);
 $('hmCl').innerHTML=shown.length?shown.map(c=>'<tr><td><a href="'+esc(c.u)+'"><b>'+esc(c.n)+'</b></a> <button type="button" class="lnk" data-q="'+esc(c.n)+'" title="عرض هذا العميل فقط">تصفية</button>'+fu(c)+'</td><td>'+(c.rem>0.009?'<b class="num">'+f0(c.rem)+'</b>':'<span class="pill ok">مسدد</span>')+'</td><td>'+(c.late>0.009?'<b class="num">'+f0(c.late)+'</b>':'<span class="mu">—</span>')+'</td><td>'+(c.since?dt(c.since)+' <span class="pill dg">'+c.g+' يوم</span>':'<span class="mu">—</span>')+'</td></tr>').join(''):'<tr><td colspan="4" class="empty">لا يوجد عملاء بهذه الفلاتر.</td></tr>';
 $('hmCn').textContent=list.length+' عميل';$('hmMore').hidden=list.length<=8;$('hmMore').textContent=S.all?'أقل':'عرض كل العملاء ('+list.length+')';
 const shown2=S.all2?nextP:nextP.slice(0,8);
 $('hmNx').innerHTML=shown2.length?shown2.map(x=>'<tr><td>'+esc(D.rows[x.k]?D.rows[x.k].n:'')+'</td><td><a href="'+esc(x.u)+'">'+esc(x.w)+'</a></td><td><b class="num">'+f0(x.a)+'</b></td><td>'+dt(x.d)+' <span class="pill '+(x.g<=7?'wr':'')+'">'+(x.g===0?'اليوم':'بعد '+x.g+' يوم')+'</span></td></tr>').join(''):'<tr><td colspan="4" class="empty">لا توجد مواعيد سداد في هذه الفترة.</td></tr>';
 $('hmNn').textContent=nextP.length+' بند · '+f0(N)+' ريال';$('hmMore2').hidden=nextP.length<=8;$('hmMore2').textContent=S.all2?'أقل':'عرض كل المواعيد ('+nextP.length+')';
 const colA=D.col.filter(x=>okQ(x.k)&&okT(x.k)),colP=colA.filter(x=>inP(x.d)),billP=D.bill.filter(x=>okQ(x.k)&&okT(x.k)&&inP(x.d));
 const CL=colP.reduce((a,x)=>a+x.a,0),BL=billP.reduce((a,x)=>a+x.a,0),r0=pr();
 K('cl').textContent=f0(CL);K('cln').textContent=colP.length;K('bl').textContent=f0(BL);
 K('pl').textContent=!r0?'كل الفترات':S.pm==='month'?M[+S.mo.slice(5)-1]+' '+S.mo.slice(0,4):S.pm==='year'?'سنة '+S.yr:(S.fr?dt(S.fr):'البداية')+' لـ '+(S.to?dt(S.to):'اليوم');
 let m0,m1;if(r0&&S.pm!=='range'||(r0&&S.fr&&S.to)){m0=r0[0].slice(0,7);m1=(r0[1]>D.today?D.today:r0[1]).slice(0,7)}else{const t=new Date(D.today+'T00:00:00');m1=D.today.slice(0,7);const s=new Date(t.getFullYear(),t.getMonth()-11,1);m0=s.getFullYear()+'-'+String(s.getMonth()+1).padStart(2,'0')}
 const ms=[];{let [y,m]=m0.split('-').map(Number);for(let i=0;i<36;i++){const k=y+'-'+String(m).padStart(2,'0');if(k>m1)break;ms.push(k);m++;if(m>12){m=1;y++}}}if(!ms.length)ms.push(m1);
 {const billA=D.bill.filter(x=>okQ(x.k)&&okT(x.k)),m8=[];const t=new Date(D.today+'T00:00:00');for(let i=7;i>=0;i--){const d=new Date(t.getFullYear(),t.getMonth()-i,1);m8.push(d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0'))}
  lineCh($('hmC5'),m8,m8.map(m=>billA.filter(x=>x.d.slice(0,7)===m).reduce((a,x)=>a+x.a,0)),m8.map(m=>colA.filter(x=>x.d.slice(0,7)===m).reduce((a,x)=>a+x.a,0)));
  const lb=billA.slice().sort((a,b)=>a.d<b.d?1:a.d>b.d?-1:0).slice(0,6);
  $('hmBl').innerHTML=lb.length?lb.map(x=>'<tr><td>'+(x.u?'<a href="'+esc(x.u)+'">'+esc(x.w)+'</a>':esc(x.w))+'</td><td>'+esc(nm(x.k))+'</td><td><b class="num">'+f0(x.a)+'</b></td><td>'+dt(x.d)+'</td></tr>').join(''):'<tr><td colspan="4" class="empty">لا توجد فواتير بهذه الفلاتر.</td></tr>';$('hmBn').textContent=billA.length+' فاتورة';}
 if(S.cm){const it=colA.filter(x=>x.d.slice(0,7)===S.cm),lab=M[+S.cm.slice(5)-1]+' '+S.cm.slice(0,4);
  if(S.cmk){const mine=it.filter(x=>x.k===S.cmk);hbars($('hmC4'),itemBars(mine,'b-ok'),{title:nm(S.cmk)+' · التحصيل في '+lab,sub:mine.length+' حركة · '+f0(mine.reduce((a,x)=>a+x.a,0))+' ريال'})}
  else{const cb=byClient(it,'b-ok');hbars($('hmC4'),cb,{title:'التحصيل في '+lab+' حسب العميل',sub:cb.length+' عميل · '+f0(it.reduce((a,x)=>a+x.a,0))+' ريال',empty:'لا يوجد تحصيل في هذا الشهر.'})}}
 else bars($('hmC4'),ms.slice(-24).map(m=>{const it=colA.filter(x=>x.d.slice(0,7)===m);return {l:M[+m.slice(5)-1]+(ms.length>12?' '+m.slice(2,4):''),key:'c'+m,on:S.cm===m,cls:'b-ok',v:it.reduce((a,x)=>a+x.a,0),tip:tipOf('التحصيل في '+M[+m.slice(5)-1]+' '+m.slice(0,4),it)}}),{label:'المحصّل في كل شهر'});
 monthBox($('hmC4d'),S.cm?'التحصيل في '+M[+S.cm.slice(5)-1]+' '+S.cm.slice(0,4):'',S.cm?colA.filter(x=>x.d.slice(0,7)===S.cm&&(!S.cmk||x.k===S.cmk)):null,'لا يوجد تحصيل في هذا الشهر.');
 $('hmC4n').textContent=f0(CL)+' ريال في الفترة';
 const shown3=S.all3?colP:colP.slice(0,8);
 $('hmCo').innerHTML=shown3.length?shown3.map(x=>'<tr><td>'+esc(D.rows[x.k]?D.rows[x.k].n:'')+'</td><td>'+esc(x.w)+'</td><td><b class="num'+(x.a<0?' dg':'')+'">'+f0(x.a)+'</b></td><td>'+dt(x.d)+'</td></tr>').join(''):'<tr><td colspan="4" class="empty">لا يوجد تحصيل في هذه الفترة.</td></tr>';
 $('hmCon').textContent=colP.length+' حركة';$('hmMore3').hidden=colP.length<=8;$('hmMore3').textContent=S.all3?'أقل':'عرض كل الحركات ('+colP.length+')';
 // a tile's number opens what is inside it right here (Ahmed, 24 Dec 2026: «لو ضغط علي رقم لماذا يرل لصفحه اخر يظهر المحتوي بنفس الرقم»)
 document.querySelectorAll('#hm [data-kd]').forEach(t=>t.classList.toggle('on',t.dataset.kd===S.kd));
 const kd=$('hmKd');
 if(!S.kd){kd.hidden=true;kd.innerHTML=''}else{
  const m0=D.today.slice(0,8)+'01',m1=D.today.slice(0,7)+'-31',lb=M[+D.today.slice(5,7)-1];
  const per2=k=>per[k]||{v:0,rem:0,late:0};
  const KD={cl:['المحصّل في الفترة','b-ok',colP],bl:['المفوتر في الفترة','b',billP],l:['المتأخر','b-dg',lateA],n:['مستحق في الفترة','b',nextP],
   mc:['المحصّل في شهر '+lb,'b-ok',colA.filter(x=>x.d>=m0&&x.d<=m1)],md:['مستحق خلال شهر '+lb+' ولم يُحصّل','b',next.filter(x=>x.d<=m1).concat(late.filter(x=>x.d>=m0))]};
  const SUM={v:['إجمالي العقود والفواتير','b',k=>per2(k).v,k=>D.bill.filter(x=>x.k===k)],p:['المدفوع','b-ok',k=>per2(k).v-per2(k).rem,k=>D.col.filter(x=>x.k===k)],
   r:['المتبقي','b',k=>per2(k).rem,k=>late.filter(x=>x.k===k).concat(next.filter(x=>x.k===k))]};
  const go={v:'?p=fin',r:'?p=fin&f=rem',l:'?p=fin&f=late',mc:'?p=money&tab=rcpt&fr='+m0+'&to='+D.today.slice(0,7)+'-'+new Date(+D.today.slice(0,4),+D.today.slice(5,7),0).getDate()}[S.kd];
  kd.hidden=false;let t='',cls='b',data=[];
  if(KD[S.kd]){const [ti,c,it]=KD[S.kd];t=ti;cls=c;
   if(S.kdk){const mine=it.filter(x=>x.k===S.kdk);data=itemBars(mine,c);t=nm(S.kdk)+' · '+ti}else data=byClient(it,c)}
  else if(SUM[S.kd]){const [ti,c,val,its]=SUM[S.kd];t=ti;cls=c;
   if(S.kdk){data=itemBars(its(S.kdk),c);t=nm(S.kdk)+' · '+ti}else data=Object.keys(per).map(k=>({l:nm(k)||'عميل',v:val(k),key:'k:'+k,cls:c})).filter(d=>d.v>0.009).sort((a,b)=>b.v-a.v)}
  const tot=data.reduce((a,d)=>a+d.v,0);
  hbars(kd,data,{title:t,sub:(S.kdk?data.length+' بند':data.length+' عميل')+' · '+f0(tot)+' ريال'+(S.kdk?' · اضغط على البند لفتحه':' · اضغط على العميل لتفاصيله'),empty:'لا توجد مبالغ بهذه الفلاتر.'});
  const h=kd.querySelector('.dd-h');if(h){h.insertAdjacentHTML('beforeend',' <button type="button" class="btn gh sm" data-close="1">إغلاق</button>'+(go&&!S.kdk?' <a class="dd-go" href="'+esc(go)+'">الصفحة الكاملة</a>':''))}}
 document.querySelectorAll('[data-pm]').forEach(l=>l.hidden=l.dataset.pm!==S.pm);
 $('hmR').hidden=!(S.q||S.t||S.a||S.p!==30||S.k||S.pm);
 document.querySelectorAll('#hmT a').forEach(a=>a.dataset.t===S.t?a.setAttribute('aria-current','page'):a.removeAttribute('aria-current'));
}
$('hmQ').addEventListener('input',e=>{S.q=e.target.value.trim().toLowerCase();draw()});
$('hmT').addEventListener('click',e=>{const a=e.target.closest('a[data-t]');if(!a)return;e.preventDefault();S.t=a.dataset.t;draw()});
$('hmA').addEventListener('change',e=>{S.a=e.target.value;S.ak='';draw()});
$('hmP').addEventListener('change',e=>{S.p=+e.target.value;draw()});
$('hmC2').addEventListener('click',e=>{if(e.target.closest('[data-back]')){if(S.ak)S.ak='';else{S.a='';$('hmA').value=''}draw();return}const g=e.target.closest('g[data-key]');if(!g)return;const k=g.dataset.key;
 if(k.startsWith('k:'))S.ak=k.slice(2);else{S.a=k;S.ak='';$('hmA').value=S.a}draw()});
const kdOpen=t=>{const k=t.dataset.kd;S.kd=S.kd===k?'':k;S.kdk='';draw();const p=$('hmKd');if(S.kd&&p.scrollIntoView)p.scrollIntoView({block:'nearest',behavior:'smooth'})};
document.querySelectorAll('#hm [data-kd]').forEach(t=>{t.addEventListener('click',()=>kdOpen(t));t.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();kdOpen(t)}})});
$('hmKd').addEventListener('click',e=>{if(e.target.closest('[data-close]')){S.kd='';S.kdk='';draw();return}if(e.target.closest('[data-back]')){if(S.kdk)S.kdk='';else S.kd='';draw();return}
 const g=e.target.closest('g[data-key]');if(g&&g.dataset.key.startsWith('k:')){S.kdk=g.dataset.key.slice(2);draw()}});
// today's list keeps to the height of the filters beside it and scrolls inside (Ahmed, 24 Dec 2026: «تنبيهك اليوم في هذه المساحه فقط»)
// and what is under it takes the whole width (24 Dec 2026: «المساحه لاتخليها فاضيه خلي الي تحت ياخذ حجم الصفحه»): on a wide screen the list
// sits inside the money card beside its title and filters, and everything below the filters spans the full width
const fitTodo=()=>{const t=$('todo'),c=$('hm'),f=c&&c.querySelector('.hm-f'),h=c&&c.querySelector(':scope>h2');if(!t||!f)return;
 const wide=innerWidth>=1201;
 if(wide&&t.parentNode!==c){f.after(t);c.classList.add('tdin');c.closest('.body').classList.add('tdin')}
 else if(!wide&&t.parentNode===c){const b=c.closest('.body');b.insertBefore(t,b.querySelector('#hm'));c.classList.remove('tdin');b.classList.remove('tdin')}
 if(!wide){t.style.height='';return}
 t.style.height='0px';t.style.height=Math.max(260,Math.round(f.getBoundingClientRect().bottom-(h||c).getBoundingClientRect().top))+'px'};
addEventListener('resize',fitTodo);fitTodo();
$('hmC1').addEventListener('click',e=>{if(e.target.closest('[data-back]')){S.dn='';draw();return}const d=e.target.closest('[data-dn]');if(!d)return;S.dn=d.dataset.dn;draw()});
const pickM=(id,f)=>{const go=e=>{if(e.target.closest('[data-back]')){if(S[f+'k'])S[f+'k']='';else S[f]='';draw();return}const g=e.target.closest('g[data-key]');if(!g)return;const k=g.dataset.key;if(k.startsWith('k:')){S[f+'k']=k.slice(2);draw();return}S[f]=k.slice(1);S[f+'k']='';draw()};$(id).addEventListener('click',go);$(id).addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();go(e)}})};
pickM('hmC4','cm');pickM('hmC3','nm');
const lcGo=e=>{const g=e.target.closest('g[data-key]');if(!g)return;S.cm=g.dataset.key.slice(1);S.cmk='';draw();const f=$('hmF4');if(f&&f.scrollIntoView)f.scrollIntoView({block:'start',behavior:'smooth'})};
$('hmC5').addEventListener('click',lcGo);$('hmC5').addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();lcGo(e)}});
[['hmC4d','cm'],['hmC3d','nm']].forEach(([id,f])=>$(id).addEventListener('click',e=>{if(e.target.closest('[data-close]')){S[f]='';S[f+'k']='';draw()}}));
const tip=document.createElement('div');tip.className='hm-tip';tip.hidden=true;document.body.appendChild(tip);
const showTip=(g,x,y)=>{tip.textContent=g.dataset.tip;tip.hidden=false;const r=tip.getBoundingClientRect();tip.style.left=Math.max(8,Math.min(innerWidth-r.width-8,x-r.width/2))+'px';tip.style.top=Math.max(8,y-r.height-14)+'px'};
['hmC1','hmC2','hmC3','hmC4','hmC5','hmKd'].forEach(id=>{const el=$(id);
 el.addEventListener('mousemove',e=>{const g=e.target.closest('g[data-tip]');if(!g){tip.hidden=true;return}g.querySelector('title')&&g.querySelector('title').remove();showTip(g,e.clientX,e.clientY)});
 el.addEventListener('mouseleave',()=>{tip.hidden=true});
 el.addEventListener('focusin',e=>{const g=e.target.closest('g[data-tip]');if(!g)return;const r=g.getBoundingClientRect();showTip(g,r.left+r.width/2,r.top)});el.addEventListener('focusout',()=>{tip.hidden=true})});
$('hmCl').addEventListener('click',e=>{const b=e.target.closest('[data-q]');if(!b)return;$('hmQ').value=b.dataset.q;S.q=b.dataset.q.toLowerCase();draw()});
$('hmMore').addEventListener('click',()=>{S.all=!S.all;draw()});$('hmMore3').addEventListener('click',()=>{S.all3=!S.all3;draw()});
$('hmK').addEventListener('change',e=>{S.k=e.target.value;draw()});
$('hmPm').addEventListener('change',e=>{S.pm=e.target.value;S.mo=$('hmMo').value;S.yr=$('hmYr').value;draw()});
[['hmFr','fr'],['hmTo','to'],['hmMo','mo'],['hmYr','yr']].forEach(([id,f])=>$(id).addEventListener('change',e=>{S[f]=e.target.value;draw()}));$('hmMore2').addEventListener('click',()=>{S.all2=!S.all2;draw()});
$('hmR').addEventListener('click',()=>{S.q='';S.t='';S.a='';S.p=30;S.k='';S.pm='';$('hmQ').value='';$('hmA').value='';$('hmP').value='30';$('hmK').value='';$('hmPm').value='';draw()});
draw();
})();
</script></section>
<?php endif; ?>
<?php if ($fleetOn): require_once __DIR__ . '/eqk.part.php'; $eqBlock = kit_eq_block(false); if ($eqBlock !== '') echo '<section class="card" id="eqk" aria-label="مؤشرات المعدات"><h2>مؤشرات المعدات <a href="?p=eq">سجل المعدات</a></h2>' . $eqBlock . '</section>'; endif; ?>
<?php if (sg_sees_money()): require_once __DIR__ . '/../../api/led-lib.php'; $LDd = led_all(); $LDs = led_summary($LDd); $LDacc = $LDd['acc']; uasort($LDacc, fn($a, $b) => strcmp($a['name'], $b['name']));
 if ($LDacc): // a tile per account: custody, salary and advances in one account for each person, with the carried balance (final design file, 20 Dec 2026) ?>
<section class="card" id="ledt" aria-label="حسابات العهد"><h2>حسابات العهد والرواتب والسلف <span class="mu"><?= count($LDacc) ?> حساب</span> <a href="?p=led">كل الحسابات</a></h2>
<div class="ldt"><?php foreach ($LDacc as $lid => $la) { $sm = $LDs[$lid]; $by = []; foreach (['custody', 'salary', 'advance'] as $tk) { $v = ($sm['in'][$tk] ?? 0) - ($sm['out'][$tk] ?? 0); if (abs($v) > 0.009) $by[] = LED_TYPES[$tk] . ' <span class="num">' . number_format($v, 2) . '</span>'; }
 echo '<a class="ldk" href="?p=led&amp;a=' . e($lid) . '"><span>' . e($la['name']) . '</span><b>' . led_money_side($sm['bal'], $la['kind'] ?? 'person', true) . '</b><small>رصيد مرحل <span class="num">' . number_format(abs((float)$la['open']), 2) . '</span> ' . led_side($la['open'], $la['kind'] ?? 'person')[0] . ($by ? ' · ' . implode(' · ', $by) : '') . '</small></a>'; } ?></div></section>
<?php endif; endif; ?>
<div class="bento" aria-label="لوحة المتابعة">
<?php if ($canReq): ?>
 <a class="tile t-hero" href="?p=req"><span class="tl">طلبات اليوم</span><b><?= $todayN ?></b><small>أمس <span class="num"><?= $yestN ?></span> · آخر 14 يوماً <span class="num"><?= $n14 ?></span></small></a>
 <a class="tile<?= $waitQ ? ' wr' : '' ?>" href="?p=req&s=<?= rawurlencode('أُرسل العرض') ?>"><span class="tl">عروض بانتظار رد العميل</span><b><?= count($waitQ) ?></b><small><?= $waitQ ? 'أقدمها ' . e($ago(min(array_column($waitQ, 'ts')))) : 'لا توجد عروض معلقة' ?></small></a>
<?php endif; if ($canCtr): ?>
 <a class="tile ok" href="?p=ctr"><span class="tl">عقود نشطة</span><b><?= $ctrAct + $lgAct ?></b><small><?= $ctrUp ? 'موقعة بانتظار الاعتماد <span class="num">' . $ctrUp . '</span>' : 'لا توجد عقود بانتظار الاعتماد' ?><?= $lgAct ? ' · منها <span class="num">' . $lgAct . '</span> مُدخل يدوياً' : '' ?></small></a>
<?php endif; if ($fleetOn): ?>
 <a class="tile" href="?p=idle"><span class="tl">المعدات المؤجرة / المتاحة</span><b><span class="num"><?= $flSt['rented'] ?? 0 ?></span> <i>/</i> <span class="num"><?= $flSt['available'] ?? 0 ?></span></b><small>من <span class="num"><?= count($flEq) ?></span> معدة · صيانة <span class="num"><?= $flSt['maintenance'] ?? 0 ?></span></small></a>
<?php endif; if ($canPay || $canInv): ?>
 <a class="tile t-w<?= $overdue > 0 ? ' dg' : '' ?>" href="<?= $canPay ? '?p=pay&f=late' : '?p=inv' ?>"><span class="tl">المتأخرات</span><b><?= number_format($overdue, 2) ?> <i class="rs" role="img" aria-label="ريال"></i></b><small><?= $overdue > 0 ? 'دفعات وفواتير متأخرة على <span class="num">' . $overdueN . '</span> ' . ($overdueN === 1 ? 'عميل أو فاتورة' : 'عملاء وفواتير') : 'لا توجد متأخرات' ?></small></a>
 <a class="tile t-w2 ok" href="<?= $canPay ? '?p=pay&f=paid' : '?p=inv' ?>"><span class="tl">تحصيل الشهر</span><b><?= number_format($collected, 2) ?> <i class="rs" role="img" aria-label="ريال"></i></b><small>المسجل كمدفوع منذ أول الشهر<?= $lgMon ? ' · منها <span class="num">' . number_format($lgMon, 2) . '</span> من الدفعات المُدخلة يدوياً' : '' ?></small></a>
<?php endif; ?>
<?php if ($canReq): $mx = max(1, max($d14)); ?>
 <section class="tile t-chart"><h2>الطلبات آخر 14 يوماً <span class="mu"><span class="num"><?= $n14 ?></span> طلب<?php $c = $pct($n14, $p14); if ($c !== null) echo ' · ' . ($c >= 0 ? 'زيادة' : 'نقص') . ' <span class="num">' . abs($c) . '%</span> عن الأسبوعين السابقين'; ?></span></h2>
  <svg class="ch" viewBox="0 0 560 170" role="img" aria-label="عدد الطلبات في كل يوم من آخر 14 يوماً"><?php $i = 0; foreach ($d14 as $d => $v): $h = round($v / $mx * 120); $x = 8 + $i * 39.4; ?>
   <g><title><?= e(strip_tags(ard($d))) ?>: <?= $v ?> طلب</title><rect x="<?= $x ?>" y="<?= 140 - max($h, 2) ?>" width="28" height="<?= max($h, 2) ?>" rx="3" class="<?= $d === $today ? 'b-now' : 'b' ?>"/><?php if ($v) echo '<text x="' . ($x + 14) . '" y="' . (134 - $h) . '" class="v">' . $v . '</text>'; ?><?php if ($i % 2 === 1 || $d === $today) echo '<text x="' . ($x + 14) . '" y="160" class="d">' . ($d === $today ? 'اليوم' : (int)substr($d, 8, 2) . '/' . (int)substr($d, 5, 2)) . '</text>'; ?></g><?php $i++; endforeach; ?>
   <line x1="0" y1="140.5" x2="560" y2="140.5" class="ax"/></svg></section>
<?php endif; if ($fleetOn): $rk = array_sum($rentKind); ?>
 <section class="tile t-side"><h2>توزيع المعدات المؤجرة <span class="mu"><span class="num"><?= $rk ?></span> معدة</span></h2>
  <?php if (!$rentKind) echo '<p class="mu">لا توجد معدات مؤجرة الآن.</p>'; else { echo '<ul class="hb">'; foreach (array_slice($rentKind, 0, 6, true) as $k => $v) echo '<li><span>' . e($k) . '</span><b class="num">' . $v . '</b><i style="width:' . round($v / max($rentKind) * 100) . '%"></i></li>'; echo '</ul>'; } ?>
  <a class="more" href="?p=eq&s=rented">المعدات المؤجرة</a></section>
<?php endif; ?>
 <section class="tile t-al"><h2>تنبيهات</h2>
  <?php $grp = function ($title, $items, $empty, $all) { echo '<div class="al"><h3>' . $title . ' <span class="num">' . count($items) . '</span></h3>'; if (!$items) echo '<p class="mu">' . $empty . '</p>'; else { echo '<ul>'; foreach (array_slice($items, 0, 3) as [$k, $t, $w, $u]) echo '<li><a href="' . e($u) . '"><span class="dot ' . $k . '"></span><span class="x">' . e($t) . '</span><span class="w ' . $k . '">' . $w . '</span></a></li>'; echo '</ul>'; if (count($items) > 3 && $all) echo '<a class="more" href="' . e($all) . '">و' . (count($items) - 3) . ' غيرها</a>'; } echo '</div>'; };
  if ($fleetOn || can('co')) $grp('أوراق قرب الانتهاء', array_map(fn($a) => [$a[0] ? 'dg' : 'wr', $a[1], ($a[0] ? 'انتهت ' : 'تنتهي ') . strip_tags(ard($a[2])), $a[3]], $docAl), 'لا توجد أوراق تنتهي خلال 30 يوماً.', $fleetOn ? '?p=docs' : '?p=co');
  if ($canPay || $canInv) $grp('دفعات مستحقة خلال 72 ساعة', array_merge(
    array_map(fn($r) => ['wr', $r['name'] . ' · ' . $r['label'], number_format($r['amount'], 2) . ' ريال · ' . ($r['due'] === $today ? 'اليوم' : strip_tags(ard($r['due']))), '?p=pay&f=soon'], $due72),
    array_map(fn($v) => ['wr', $v['client'] . ' · فاتورة ' . $v['no'], number_format($v['T']['total'] - inv_paid_sum($v), 2) . ' ريال · ' . ($v['due'] === $today ? 'اليوم' : strip_tags(ard($v['due']))), '?p=inv&i=' . $v['id']], $invDue)), 'لا توجد دفعات مستحقة خلال 72 ساعة.', $canPay ? '?p=pay&f=soon' : '?p=inv');
  if ($canReq) $grp('طلبات بلا رد', array_map(fn($r) => [(time() - strtotime($r['ts'])) > 86400 ? 'dg' : 'wr', (($r['name'] ?? '') ?: 'عميل بدون اسم') . ' · ' . ($r['equipment'] ?? ''), $ago($r['ts']), '?q=' . $r['id']], $noReply), 'كل الطلبات الجديدة عليها عرض سعر.', '?p=req&s=' . rawurlencode('جديد')); ?>
 </section>
<?php if ($canReq): ?>
 <section class="tile t-last"><h2>آخر الطلبات <a href="?p=req">كل الطلبات</a></h2>
  <?php if (!$latest) echo '<p class="mu">لم تصل طلبات بعد.</p>'; else { echo '<ul class="lr">'; foreach ($latest as $r) echo '<li><a href="?q=' . e($r['id']) . '"><span class="x"><b>' . e(($r['name'] ?? '') ?: 'عميل بدون اسم') . '</b><span>' . e(mb_substr($r['equipment'] ?? '', 0, 70)) . ($r['city'] ?? '' ? ' · ' . e($r['city']) : '') . '</span></span><span class="pill ' . ($stPill[$r['status']] ?? '') . '">' . e($r['status']) . '</span><span class="w">' . e($ago($r['ts'])) . '</span></a></li>'; echo '</ul>'; } ?></section>
<?php endif; ?>
</div>
<?php if (can('rep')): ?>
<div class="g g21">
 <section class="card"><h2>الزيارات اليومية <span class="mu">اليوم <span class="num"><?= $cnt($visits, $today) ?></span> · 30 يوماً <span class="num"><?= $cnt($visits, $since(29)) ?></span> · زوار مختلفون <span class="num"><?= $uniq($visits, $since(29)) ?></span></span></h2>
  <div class="bars"><?php foreach ($days as $d => $v) echo '<div style="height:' . round($v / $max * 100) . '%" data-t="' . e(strip_tags(ard($d))) . ': ' . $v . '"></div>'; ?></div>
  <div class="bars-x"><span><?= strip_tags(ard(array_key_first($days))) ?></span><span>اليوم</span></div></section>
 <section class="card"><h2>من أين يدخل الزوار <a href="?p=vis">التفاصيل</a></h2>
  <?php $top = []; foreach ($g30['rg'] as $k => $v) $top[geo_region_ar($k)] = $v; foreach ($g30['cc'] as $k => $v) if ($k !== 'SA') $top[geo_country_ar($k)] = $v; arsort($top);
  echo barlist($top, fn($k) => $k, $g30['known'], 6, 'تبدأ المناطق في الظهور من أول زيارة بعد نشر التحديث.'); ?></section>
</div>
<?php endif; if ($canReq): ?>
<div class="g g3">
 <section class="card"><h2>حالة الطلبات <a href="?p=req">كل الطلبات</a></h2><?php foreach (STATUSES as $s) echo '<div class="row"><span>' . $s . '</span><b class="num">' . ($byStatus[$s] ?? 0) . '</b></div>'; ?></section>
 <section class="card"><h2>أكثر المعدات طلباً</h2><?= barlist($byEq, fn($k) => $k, count($reqs), 6, 'لا توجد طلبات بعد.') ?></section>
 <section class="card"><h2>القنوات <span class="mu">آخر 30 يوماً</span></h2>
  <?php foreach (['whatsapp' => 'نقرات واتساب', 'call' => 'نقرات الاتصال', 'email' => 'نقرات البريد', 'profile' => 'تحميل البروفايل'] as $k => $l) echo '<div class="row"><span>' . $l . '</span><b class="num">' . ($clk[$k] ?? 0) . '</b></div>'; ?>
  <div class="row"><span>طلبات من الموقع</span><b class="num"><?= $bySrc['website'] ?? 0 ?></b></div><div class="row"><span>طلبات من واتساب</span><b class="num"><?= $bySrc['whatsapp'] ?? 0 ?></b></div></section>
</div>
<?php endif; ?>
</main>
