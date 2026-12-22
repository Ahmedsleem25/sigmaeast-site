<?php
// Printable monthly invoice (internal invoice and statement, not a ZATCA e-invoice).
if (!defined('SIGMA_DATA')) exit;
if ($_GET['file'] === 'inv' && can('inv')) {
  $I = inv_all()[preg_replace('/[^a-f0-9]/', '', $_GET['i'] ?? '')] ?? null;
  if (!$I || $I['state'] === 'draft') { http_response_code(404); exit('الفاتورة غير موجودة أو لم تصدر بعد.'); }
  sg_audit('طباعة فاتورة', $I['no'], $I['cno']);
  $E = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); $paid = inv_paid_sum($I);
  header('Content-Type: text/html; charset=utf-8'); header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'");
  ?><!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><title><?= $E($I['no']) ?></title>
<style>@page{size:A4;margin:14mm}body{font-family:Tahoma,Arial,sans-serif;color:#111;font-size:13px;line-height:1.6;margin:0 auto;max-width:182mm}
h1{font-size:19px;margin:0}header{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #111;padding-bottom:8px;margin-bottom:12px}
.mu{color:#555;font-size:12px}table{width:100%;border-collapse:collapse;margin:8px 0}th,td{border:1px solid #999;padding:5px 7px;text-align:right;vertical-align:top}th{background:#f1f1f1}
.en{direction:ltr;unicode-bidi:embed}.n{direction:ltr;text-align:left;white-space:nowrap}.void{border:2px solid #b00;color:#b00;padding:6px 10px;font-weight:bold}.np{margin:14px 0}@media print{.np{display:none}}</style></head><body>
<p class="np"><button onclick="print()">طباعة / حفظ PDF</button></p>
<?php if ($I['state'] === 'void') echo '<p class="void">ملغاة' . (($I['void']['why'] ?? '') !== '' ? ': ' . $E($I['void']['why']) : '') . '</p>'; ?>
<header><div><h1>فاتورة إيجار شهرية</h1><div class="mu"><?= $E(sd_co('co_ar')) ?> · السجل التجاري <span class="en"><?= $E(sd_co('cr')) ?></span> · الرقم الضريبي <span class="en"><?= $E(sd_co('tax')) ?></span></div></div>
<div style="text-align:left"><b class="en"><?= $E($I['no']) ?></b><div class="mu">تاريخ الإصدار <span class="en"><?= $E(substr($I['issued_at'] ?? '', 0, 10)) ?></span></div></div></header>
<table><tr><th style="width:28%">العميل</th><td><?= $E($I['client']) ?> <span class="en"><?= $E($I['phone']) ?></span></td></tr>
<tr><th>العقد / عرض السعر</th><td><span class="en"><?= $E($I['cno']) ?></span> · <span class="en"><?= $E($I['qno']) ?></span></td></tr>
<tr><th>الفترة</th><td><span><?= $E(inv_plabel($I['month'])) ?></span> · <span class="en"><?= $E($I['from'] . ' → ' . $I['to']) ?></span> (<?= (int)$I['days'] ?> يوم)</td></tr>
<tr><th>موعد السداد</th><td class="en" style="text-align:right"><?= $E($I['due']) ?></td></tr></table>
<table><tr><th>البند</th><th>العدد</th><th>الكمية</th><th>الوحدة</th><th>السعر</th><th>المبلغ</th></tr>
<?php foreach ($I['lines'] as $l) if ($l['units'] > 0) echo '<tr><td>' . $E($l['label']) . '<div class="mu">' . $E($l['basis']) . '</div></td><td class="n">' . $E(qs_num($l['qty'])) . '</td><td class="n">' . $E(qs_num($l['units'])) . '</td><td>' . $E($l['unit']) . '</td><td class="n">' . qs_money($l['price']) . '</td><td class="n">' . qs_money($l['qty'] * $l['units'] * $l['price']) . '</td></tr>'; ?>
<tr><td colspan="5">المجموع</td><td class="n"><?= qs_money($I['T']['sub']) ?></td></tr>
<?php if ($I['T']['disc'] > 0): ?><tr><td colspan="5">الخصم</td><td class="n">-<?= qs_money($I['T']['disc']) ?></td></tr><?php endif; ?>
<?php if (!empty($I['T']['novat'])): ?><tr><td colspan="5">منها غير خاضع للضريبة</td><td class="n"><?= qs_money($I['T']['novat']) ?></td></tr><?php endif; ?><tr><td colspan="5">ضريبة القيمة المضافة <?= $E(qs_num($I['T']['vat_pct'])) ?>٪</td><td class="n"><?= qs_money($I['T']['vat']) ?></td></tr>
<tr><th colspan="5">الإجمالي (ريال)</th><th class="n"><?= qs_money($I['T']['total']) ?></th></tr>
<tr><td colspan="5">المسدد</td><td class="n"><?= qs_money($paid) ?></td></tr><tr><th colspan="5">المتبقي</th><th class="n"><?= qs_money($I['T']['total'] - $paid) ?></th></tr></table>
<p class="mu">بصمة الفاتورة <span class="en"><?= $E(substr($I['hash'] ?? '', 0, 16)) ?></span>. هذه فاتورة داخلية وكشف حساب من سجما، وليست فاتورة إلكترونية معتمدة من هيئة الزكاة والضريبة والجمارك.</p>
</body></html><?php exit;
}
