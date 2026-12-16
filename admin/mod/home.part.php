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
$lgOn = sg_is_admin(); $LG = ['ctr' => [], 'pay' => []]; $lgAct = 0; $lgMon = 0;
if ($lgOn) { require_once __DIR__ . '/../../api/legacy-lib.php'; $LG = lg_all(); $lgAct = lg_active_n($LG, $today); $lgMon = lg_month_paid($LG, $mon); }
$collected += $lgMon;
$due72 = $canPay ? array_values(array_filter($pay, fn($r) => $r['st'] !== 'paid' && $r['due'] !== '' && $r['due'] >= $today && $r['due'] <= $in72)) : [];
// fleet
$rentKind = [];
if ($fleetOn) foreach ($flEq as $q) if (($q['status'] ?? '') === 'rented') { $k = FL_KINDS[$q['kind']] ?? 'أخرى'; $rentKind[$k] = ($rentKind[$k] ?? 0) + 1; }
arsort($rentKind);
// documents near expiry: machine and driver papers, and approved companies' files
$docAl = [];
if ($fleetOn) foreach ($flAl as $a) { $own = $a['owner'] === 'drv' ? ($flDr[$a['oid']] ?? null) : ($flEqAll[$a['oid']] ?? null); if (!$own) continue;
  $docAl[] = [$a['st'] === 'expired', fl_doc_label($a['owner'], $a['kind']) . ' · ' . $own['code'], $a['exp'], '?p=docs&o=' . $a['owner'] . ':' . $a['oid']]; }
if (can('co')) foreach ($expiring as $x) $docAl[] = [$x['exp'] < $today, $x['title'] . ' · ' . $x['co'], $x['exp'], '?p=co&c=' . $x['c']];
usort($docAl, fn($a, $b) => strcmp($a[2], $b[2]));
$ago = function ($ts) { $h = max(0, (int)floor((time() - strtotime($ts)) / 3600)); return $h < 1 ? 'منذ أقل من ساعة' : ($h < 48 ? 'منذ ' . $h . ' ساعة' : 'منذ ' . floor($h / 24) . ' يوم'); };
$pct = fn($a, $b) => $b ? round(($a - $b) / $b * 100) : null;
$stPill = ['جديد' => 'pr', 'قيد التسعير' => 'wr', 'أُرسل العرض' => 'wr', 'وافق العميل' => 'ok', 'طلب تعديل' => 'wr', 'تم التسليم' => 'ok', 'تم التحصيل' => 'ok', 'ملغي' => 'dg'];
?>
<header class="top"><div class="tt"><h1><?= $hour < 12 ? 'صباح الخير' : 'مساء الخير' ?></h1><p><?= $AR_D[(int)date('w')] ?> <?= ard($today) ?> · <?= $todo ? 'عندك ' . count($todo) . ' أمور تحتاج متابعة' : 'لا توجد أمور متأخرة اليوم' ?></p></div><?php if ($canReq): ?><a class="btn" href="?p=req#add">+ طلب جديد</a><?php endif; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<div class="bento" aria-label="لوحة المتابعة">
<?php if ($canReq): ?>
 <a class="tile t-hero" href="?p=req"><span class="tl">طلبات اليوم</span><b><?= $todayN ?></b><small>أمس <span class="num"><?= $yestN ?></span> · آخر 14 يوماً <span class="num"><?= $n14 ?></span></small></a>
 <a class="tile<?= $waitQ ? ' wr' : '' ?>" href="?p=req&s=<?= rawurlencode('أُرسل العرض') ?>"><span class="tl">عروض بانتظار رد العميل</span><b><?= count($waitQ) ?></b><small><?= $waitQ ? 'أقدمها ' . e($ago(min(array_column($waitQ, 'ts')))) : 'لا توجد عروض معلقة' ?></small></a>
<?php endif; if ($canCtr): ?>
 <a class="tile ok" href="?p=ctr"><span class="tl">عقود نشطة</span><b><?= $ctrAct + $lgAct ?></b><small><?= $ctrUp ? 'موقعة بانتظار الاعتماد <span class="num">' . $ctrUp . '</span>' : 'لا توجد عقود بانتظار الاعتماد' ?><?= $lgAct ? ' · منها <span class="num">' . $lgAct . '</span> من الشغل القديم' : '' ?></small></a>
<?php endif; if ($fleetOn): ?>
 <a class="tile" href="?p=idle"><span class="tl">المعدات المؤجرة / المتاحة</span><b><span class="num"><?= $flSt['rented'] ?? 0 ?></span> <i>/</i> <span class="num"><?= $flSt['available'] ?? 0 ?></span></b><small>من <span class="num"><?= count($flEq) ?></span> معدة · صيانة <span class="num"><?= $flSt['maintenance'] ?? 0 ?></span></small></a>
<?php endif; if ($canPay || $canInv): ?>
 <a class="tile t-w<?= $overdue > 0 ? ' dg' : '' ?>" href="<?= $canPay ? '?p=pay&f=late' : '?p=inv' ?>"><span class="tl">المتأخرات</span><b><?= number_format($overdue) ?> <i>ريال</i></b><small><?= $overdue > 0 ? 'دفعات وفواتير متأخرة على <span class="num">' . $overdueN . '</span> ' . ($overdueN === 1 ? 'عميل أو فاتورة' : 'عملاء وفواتير') : 'لا توجد متأخرات' ?></small></a>
 <a class="tile t-w2 ok" href="<?= $canPay ? '?p=pay&f=paid' : '?p=inv' ?>"><span class="tl">تحصيل الشهر</span><b><?= number_format($collected) ?> <i>ريال</i></b><small>المسجل كمدفوع منذ أول الشهر<?= $lgMon ? ' · منها <span class="num">' . number_format($lgMon) . '</span> من الشغل القديم' : '' ?></small></a>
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
    array_map(fn($r) => ['wr', $r['name'] . ' · ' . $r['label'], number_format($r['amount']) . ' ريال · ' . ($r['due'] === $today ? 'اليوم' : strip_tags(ard($r['due']))), '?p=pay&f=soon'], $due72),
    array_map(fn($v) => ['wr', $v['client'] . ' · فاتورة ' . $v['no'], number_format($v['T']['total'] - inv_paid_sum($v)) . ' ريال · ' . ($v['due'] === $today ? 'اليوم' : strip_tags(ard($v['due']))), '?p=inv&i=' . $v['id']], $invDue)), 'لا توجد دفعات مستحقة خلال 72 ساعة.', $canPay ? '?p=pay&f=soon' : '?p=inv');
  if ($canReq) $grp('طلبات بلا رد', array_map(fn($r) => [(time() - strtotime($r['ts'])) > 86400 ? 'dg' : 'wr', (($r['name'] ?? '') ?: 'عميل بدون اسم') . ' · ' . ($r['equipment'] ?? ''), $ago($r['ts']), '?q=' . $r['id']], $noReply), 'كل الطلبات الجديدة عليها عرض سعر.', '?p=req&s=' . rawurlencode('جديد')); ?>
 </section>
<?php if ($canReq): ?>
 <section class="tile t-last"><h2>آخر الطلبات <a href="?p=req">كل الطلبات</a></h2>
  <?php if (!$latest) echo '<p class="mu">لم تصل طلبات بعد.</p>'; else { echo '<ul class="lr">'; foreach ($latest as $r) echo '<li><a href="?q=' . e($r['id']) . '"><span class="x"><b>' . e(($r['name'] ?? '') ?: 'عميل بدون اسم') . '</b><span>' . e(mb_substr($r['equipment'] ?? '', 0, 70)) . ($r['city'] ?? '' ? ' · ' . e($r['city']) : '') . '</span></span><span class="pill ' . ($stPill[$r['status']] ?? '') . '">' . e($r['status']) . '</span><span class="w">' . e($ago($r['ts'])) . '</span></a></li>'; echo '</ul>'; } ?></section>
<?php endif; ?>
</div>
<section class="card"><h2>مطلوب منك <span class="mu">الأهم أولاً</span></h2>
<ul class="todo"><?php if (!$todo) echo '<li class="empty">لا توجد دفعات متأخرة أو طلبات جديدة أو مستندات تنتهي قريباً.</li>';
 foreach (array_slice($todo, 0, 7) as [$k, $kl, $n, $d, $w, $wc, $u, $b]) echo '<li><span class="k ' . $k . '">' . $kl . '</span><div class="x"><b>' . e($n) . '</b><span>' . e($d) . '</span></div>' . ($w !== '' ? '<span class="w ' . $wc . '">' . e($w) . '</span>' : '') . '<a class="btn s sm" href="' . e($u) . '">' . $b . '</a></li>';
 if (count($todo) > 7) echo '<li class="empty" style="padding:12px 20px">و' . (count($todo) - 7) . ' أمور أخرى في صفحات الدفعات والطلبات والشركات.</li>'; ?></ul></section>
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
