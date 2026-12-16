<?php
if (!defined('SIGMA_DATA')) exit;
$LOG = array_reverse(sigma_read('audit.jsonl'));
$fq = trim((string)($_GET['s'] ?? '')); $fw = trim((string)($_GET['w'] ?? ''));
$whoL = array_values(array_unique(array_filter(array_column($LOG, 'who'))));
$shown = array_filter($LOG, fn($x) => ($fw === '' || $x['who'] === $fw) && ($fq === '' || mb_stripos($x['act'] . ' ' . $x['target'] . ' ' . $x['detail'], $fq) !== false));
?>
<header class="top"><div class="tt"><h1>سجل النشاط</h1><p>من أضاف أو عدّل أو حذف ماذا ومتى: المستخدمون والصلاحيات، الطلبات وحالاتها وأسعار العروض، الختم والتوقيع، المعدات والعقود والتايم شيت.</p></div></header>
<main class="body">
<form class="bar" method="get" style="gap:8px;flex-wrap:wrap"><input type="hidden" name="p" value="log">
<select name="w" style="max-width:220px"><option value="">كل المستخدمين</option><?php foreach ($whoL as $w) echo '<option' . ($w === $fw ? ' selected' : '') . '>' . e($w) . '</option>'; ?></select>
<input name="s" value="<?= e($fq) ?>" placeholder="بحث: اسم، رقم طلب، إجراء" style="max-width:300px"><button class="s">بحث</button></form>
<section class="card"><div class="tbl"><table><thead><tr><th>الوقت</th><th>المستخدم</th><th>الإجراء</th><th>على</th><th>التفاصيل</th></tr></thead><tbody>
<?php foreach (array_slice($shown, 0, 500) as $x) echo '<tr><td class="num" style="white-space:nowrap">' . e(date('Y-m-d H:i', strtotime($x['at']))) . '</td><td>' . e($x['who']) . '</td><td><b>' . e($x['act']) . '</b></td><td>' . e($x['target']) . '</td><td class="mu" style="max-width:420px">' . e($x['detail']) . '</td></tr>';
if (!$shown) echo '<tr><td colspan="5" class="empty">' . ($LOG ? 'لا توجد نتائج لهذا البحث.' : 'لا يوجد نشاط مسجل بعد.') . '</td></tr>'; ?>
</tbody></table></div><?php if (count($shown) > 500) echo '<p class="mu">يظهر آخر 500 إجراء. ضيّق البحث لرؤية الأقدم.</p>'; ?></section>
</main>
