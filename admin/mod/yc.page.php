<?php
// Year close (?p=yc), main admin only: the current year as it stands, each earlier year in its own read-only tab, and closing an ended year.
// Every total opens «كل الحسابات» filtered to that year (and that client), where each line can be opened and edited in its place.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/yc-lib.php'; require_once __DIR__ . '/../../api/fin-lib.php'; require_once __DIR__ . '/../../api/led-lib.php';
if (!sg_is_admin()) { echo '<main class="body"><p class="msg e">إقفال السنة للأدمن الرئيسي.</p></main>'; return; }
$ycW = sg_me()['name'] ?? $who;
// closing runs here, after the dashboard data is loaded; the permission was already checked on the server for the action
if ($act === 'yc_close') {
  $y = yc_ok_year($_POST['y'] ?? 0); $YC0 = yc_all();
  if (!$y) $msg = 'اختار السنة.';
  elseif (!yc_can_close($y, $today)) $msg = 'سنة ' . $y . ' لسه ما خلصتش. الإقفال بيبقى من أول يوم في ' . ($y + 1) . '.';
  elseif (isset($YC0[$y])) $msg = 'سنة ' . $y . ' مقفلة من قبل كده يوم ' . substr($YC0[$y]['at'], 0, 10) . '.';
  elseif (trim(sd_digits((string)($_POST['ok'] ?? ''))) !== (string)$y) $msg = 'اكتب رقم السنة ' . $y . ' في خانة التأكيد عشان تقفلها.';
  else {
    $MF0 = fin_board($reqs, $pay, $today); $Y0 = yc_year($MF0, $y);
    $YC0[$y] = ['y' => $y, 'at' => date('c'), 'by' => $ycW, 'T' => $Y0['T'],
      'rows' => array_map(fn($r) => array_intersect_key($r, array_flip(['key', 'name', 'link', 'open', 'bill', 'col', 'close'])), $Y0['rows']),
      'led' => yc_ledger($y), 'docs' => array_map(fn($x) => array_intersect_key($x, array_flip(['key', 'what', 'amount', 'since', 'on', 'link'])), yc_open_docs($MF0, $y))];
    sigma_json_put(YC_FILE, $YC0);
    sg_audit('إقفال سنة', (string)$y, count($Y0['rows']) . ' عميل · رصيد مرحل ' . number_format($Y0['T']['close'], 2));
    $msg = 'تم إقفال سنة ' . $y . '. الأرصدة المرحلة اتحفظت كأرصدة افتتاحية لسنة ' . ($y + 1) . '، ومفيش أي فاتورة أو سند أو عقد اتغير.';
  }
}
$YC = yc_all(); $MF = fin_board($reqs, $pay, $today); $cy = (int)substr($today, 0, 4);
$years = [$cy]; foreach ($MF['bill'] as $x) $years[] = (int)substr($x['d'], 0, 4); foreach ($MF['col'] as $x) $years[] = (int)substr($x['d'], 0, 4); foreach (array_keys($YC) as $k) $years[] = (int)$k;
$years = array_values(array_unique(array_filter($years, fn($v) => $v >= 2000 && $v <= $cy))); rsort($years);
$y = in_array((int)($_GET['y'] ?? 0), $years, true) ? (int)$_GET['y'] : $cy;
$snap = $YC[$y] ?? null; $Y = $snap ? ['rows' => $snap['rows'], 'T' => $snap['T']] : yc_year($MF, $y);
$prev = $YC[$y - 1] ?? null; $P = $prev ? $prev['T'] : (in_array($y - 1, $years, true) ? yc_year($MF, $y - 1)['T'] : null);
$led = $snap ? $snap['led'] : yc_ledger($y);
$mlink = fn($k = '') => '?p=money&fr=' . $y . '-01-01&to=' . $y . '-12-31' . ($k !== '' ? '&c=' . rawurlencode($k) : '');
$m = fn($v) => number_format((float)$v, 2);
$delta = function ($k) use ($Y, $P, $y) { if (!$P || abs($P[$k]) < 0.005) return ''; $d = round(($Y['T'][$k] - $P[$k]) / abs($P[$k]) * 100); return '<small class="' . ($d >= 0 ? 'okt' : 'dgt') . '">' . ($d >= 0 ? '+' : '') . $d . '% عن ' . ($y - 1) . '</small>'; };
?>
<header class="top"><div class="tt"><h1>إقفال السنة</h1><p>كل سنة في تاب لوحدها: الرصيد الافتتاحي، والفواتير، والتحصيل، والرصيد المرحل لكل عميل وكل حساب عهدة. الإقفال بيحفظ الأرصدة المرحلة للسنة الجديدة، ومش بيغير أي فاتورة أو سند أو عقد.</p></div>
<nav class="tabs" aria-label="السنة"><?php foreach ($years as $yy) echo '<a href="?p=yc&y=' . $yy . '"' . ($yy === $y ? ' aria-current="page"' : '') . '>' . $yy . (isset($YC[$yy]) ? ' · مقفلة' : ($yy === $cy ? ' · الحالية' : '')) . '</a>'; ?></nav></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^تم/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php if ($snap): ?><p class="msg">سنة <?= $y ?> مقفلة يوم <?= ard(substr($snap['at'], 0, 10)) ?> بواسطة <?= e($snap['by']) ?>. الأرقام هنا للقراءة والمقارنة، زي ما كانت وقت الإقفال.</p>
<?php elseif ($y < $cy): ?><p class="msg e">سنة <?= $y ?> خلصت ولسه ما اتقفلتش. الأرقام محسوبة من المسجل دلوقتي.</p><?php endif; ?>
<div class="kpis">
 <a class="kpi" href="<?= e($mlink()) ?>"><span>رصيد أول السنة</span><b class="num"><?= $m($Y['T']['open']) ?></b><small>المتبقي على العملاء من قبل <?= $y ?></small></a>
 <a class="kpi" href="<?= e($mlink()) ?>"><span>فواتير وعقود السنة</span><b class="num"><?= $m($Y['T']['bill']) ?></b><?= $delta('bill') ?></a>
 <a class="kpi" href="<?= e($mlink()) ?>"><span>تحصيل السنة</span><b class="num"><?= $m($Y['T']['col']) ?></b><?= $delta('col') ?></a>
 <a class="kpi" href="<?= e($mlink()) ?>"><span>الرصيد المرحل لـ <?= $y + 1 ?></span><b class="num"><?= $m($Y['T']['close']) ?></b><small><?= (int)$Y['T']['n'] ?> عميل</small></a>
</div>
<section class="card"><h2>الأرصدة لكل عميل</h2>
<?php if (!$Y['rows']) echo '<p class="empty">مفيش فواتير ولا تحصيل في سنة ' . $y . '.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>العميل</th><th>رصيد أول السنة</th><th>فواتير السنة</th><th>تحصيل السنة</th><th>الرصيد المرحل</th></tr></thead><tbody>
<?php foreach ($Y['rows'] as $r): ?><tr><td><?= $r['link'] ? '<a href="' . e($r['link']) . '">' . e($r['name']) . '</a>' : e($r['name']) ?></td>
<td class="num"><?= $m($r['open']) ?></td><td class="num"><a href="<?= e($mlink($r['key'])) ?>"><?= $m($r['bill']) ?></a></td><td class="num"><a href="<?= e($mlink($r['key'])) ?>"><?= $m($r['col']) ?></a></td><td class="num"><b><?= $m($r['close']) ?></b></td></tr><?php endforeach; ?>
</tbody><tfoot><tr><td><b>المجموع</b></td><td class="num"><?= $m($Y['T']['open']) ?></td><td class="num"><?= $m($Y['T']['bill']) ?></td><td class="num"><?= $m($Y['T']['col']) ?></td><td class="num"><b><?= $m($Y['T']['close']) ?></b></td></tr></tfoot></table></div>
<p class="mu" style="font-size:13px;margin-bottom:0">رصيد أول السنة = كل الفواتير والعقود قبل <?= $y ?> ناقص كل التحصيل قبلها. الرصيد المرحل = رصيد أول السنة + فواتير السنة − تحصيل السنة. اضغط أي رقم يفتحلك تفاصيله في «كل الحسابات».</p><?php } ?></section>
<?php if ($snap && !empty($snap['docs'])): ?><section class="card"><h2>المستندات اللي كانت مفتوحة وقت الإقفال</h2><div class="tbl"><table><thead><tr><th>البند</th><th>المبلغ</th><th>التاريخ</th></tr></thead><tbody>
<?php foreach ($snap['docs'] as $x) echo '<tr><td>' . (($x['link'] ?? '') !== '' ? '<a href="' . e($x['link']) . '">' . e($x['what']) . '</a>' : e($x['what'])) . '</td><td class="num">' . $m($x['amount']) . '</td><td>' . ard($x['on'] ?? $x['since'] ?? '') . '</td></tr>'; ?>
</tbody></table></div></section><?php endif; ?>
<section class="card"><h2>حسابات العهد في آخر <?= $y ?></h2>
<?php if (!$led) echo '<p class="empty">مفيش حسابات عهد.</p>'; else { ?><div class="tbl"><table><thead><tr><th>الحساب</th><th>الرصيد في 31 ديسمبر <?= $y ?></th></tr></thead><tbody>
<?php foreach ($led as $id => $a) echo '<tr><td><a href="?p=led&a=' . e($id) . '">' . e($a['name']) . '</a></td><td class="num">' . $m($a['bal']) . '</td></tr>'; ?></tbody></table></div><?php } ?></section>
<?php if (!$snap): ?><section class="card"><h2>إقفال سنة <?= $y ?></h2>
<?php if (!yc_can_close($y, $today)): ?><p class="mu" style="margin:0">سنة <?= $y ?> لسه ما خلصتش. زرار الإقفال بيظهر من أول يوم في <?= $y + 1 ?>، والأرقام فوق بتتحدث لحد كده.</p>
<?php else: ?><p class="mu">الإقفال بيحفظ رصيد كل عميل وكل حساب عهدة والمستندات المفتوحة كأرصدة افتتاحية لسنة <?= $y + 1 ?>، وسنة <?= $y ?> بتفضل في تابها للقراءة. مش بيغير أي فاتورة أو سند أو عقد.</p>
<details><summary class="btn">إقفال سنة <?= $y ?></summary><form method="post" class="bar" style="margin-top:8px"><?= $hid('yc_close') ?><input type="hidden" name="y" value="<?= $y ?>"><label>اكتب <?= $y ?> للتأكيد<input name="ok" inputmode="numeric" style="width:90px" required></label><button>تأكيد الإقفال</button></form></details><?php endif; ?></section><?php endif; ?>
</main>
