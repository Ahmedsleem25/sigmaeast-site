<?php
// Printable quote for the client: opened from the WhatsApp link, saved as PDF from the browser.
require __DIR__ . '/../api/config.php';
require __DIR__ . '/../api/quote-lib.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
if (!function_exists('e')) { function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); } }
$id = preg_replace('/[^a-f0-9]/', '', $_GET['id'] ?? '');
$Q = $id ? (sigma_json('quotes.json')[$id] ?? null) : null;
if (!$Q || !hash_equals(sigma_quote_key($id), (string)($_GET['k'] ?? ''))) { http_response_code(404); readfile(__DIR__ . '/../404.html'); exit; }
$R = null; foreach (sigma_read('requests.jsonl') as $x) if (($x['id'] ?? '') === $id) $R = $x;
require __DIR__ . '/../api/fleet-lib.php'; require __DIR__ . '/../api/docs-lib.php'; require __DIR__ . '/../api/docs-render.php';
if (sd_versions($id)) { require __DIR__ . '/issued.php'; exit; }
$T = qs_totals($Q); $no = $R['no'] ?? strtoupper($id);
$exp = date('Y-m-d', strtotime($Q['date'] . ' +' . (int)$Q['validity'] . ' days'));
?><!DOCTYPE html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>عرض سعر <?= e($no) ?> | سجما</title>
<link href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@300;400;500;600&family=Montserrat:wght@500;600&display=swap" rel="stylesheet">
<style>
:root{--ink:#141517;--or:#F58921;--gr:#F3F4F6;--ln:#E2E4E8;--tx:#4A4D53;--mu:#8A8D93}
*{box-sizing:border-box}body{margin:0;background:var(--gr);color:var(--ink);font:14px/1.7 "Readex Pro",Tahoma,sans-serif}
.en{font-family:Montserrat,"Readex Pro",sans-serif;direction:ltr;unicode-bidi:isolate}
.bar{max-width:820px;margin:16px auto 0;padding:0 12px;display:flex;gap:10px;justify-content:flex-end}
.bar button,.bar a{font:500 15px "Readex Pro";border:0;border-radius:6px;padding:10px 18px;cursor:pointer;background:var(--ink);color:#fff;text-decoration:none}
.bar a{background:#128C4A}
.doc{max-width:820px;margin:12px auto 24px;background:#fff;padding:36px 40px;border-top:6px solid var(--or)}
.hd{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;border-bottom:2px solid var(--ink);padding-bottom:16px}
.hd img{height:78px}.hd .co{text-align:left;color:var(--tx);font-size:12px;line-height:1.6}
h1{font-size:24px;margin:20px 0 4px}.meta{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin:14px 0 20px;background:var(--gr);padding:12px 14px;border-radius:6px}
.meta span{display:block;color:var(--mu);font-size:12px}.meta b{font-weight:500}
table{width:100%;border-collapse:collapse}th{background:var(--ink);color:#fff;font-weight:500;padding:8px;text-align:right;font-size:13px}
td{padding:8px;border-bottom:1px solid var(--ln);vertical-align:top}td.n{font-family:Montserrat,"Readex Pro";white-space:nowrap}
.rt{color:var(--mu)}
.tot{margin:14px 0 0 0;margin-inline-start:auto;width:min(340px,100%)}.tot div{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid var(--ln)}
.tot .g{font-size:18px;font-weight:600;border-bottom:2px solid var(--ink)}
h2{font-size:16px;margin:22px 0 8px}.terms{white-space:pre-line;color:var(--tx)}
.sig{display:flex;justify-content:space-between;margin-top:40px;color:var(--mu);font-size:13px}.sig div{width:45%;border-top:1px solid var(--ln);padding-top:6px}
.ft{margin-top:28px;border-top:1px solid var(--ln);padding-top:10px;color:var(--mu);font-size:12px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px}
@media(max-width:640px){.doc{padding:22px 16px}.meta{grid-template-columns:1fr 1fr}.hd{flex-direction:column}.hd .co{text-align:right}th:nth-child(2),td:nth-child(2){display:none}}
@page{size:A4;margin:12mm}
@media print{body{background:#fff}.bar{display:none}.doc{margin:0;padding:0;border:0;max-width:none}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
</style></head><body>
<div class="bar"><a href="https://wa.me/966507080207?text=<?= rawurlencode('بخصوص عرض السعر رقم ' . $no) ?>" target="_blank" rel="noopener">تواصل على واتساب</a><button onclick="print()">حفظ PDF / طباعة</button></div>
<div class="doc">
 <div class="hd"><img src="/logo-lg.webp" alt="سجما"><div class="co"><b style="color:var(--ink)">شركة سجما المعمارية للمقاولات العامة</b><br><span class="en">Sigma Almimariya Contracting Co.</span><br>
 السجل التجاري <span class="en">7034357538</span> · الرقم الضريبي <span class="en">313001003700003</span><br>شارع الندوة، الرياض <span class="en">14813</span> · <span class="en">RSRA7334</span><br><span class="en">+966 50 708 0207 · 011 470 1600 · info@sigmaeast.com</span></div></div>
 <h1>عرض سعر تأجير معدات</h1>
 <div class="meta">
  <div><span>رقم العرض</span><b class="en"><?= e($no) ?></b></div><div><span>التاريخ</span><b class="en"><?= e($Q['date']) ?></b></div>
  <div><span>العميل</span><b><?= e($R['name'] ?? '') ?></b><?= !empty($R['phone']) ? '<br><span class="en" style="color:var(--tx);font-size:13px">' . e($R['phone']) . '</span>' : '' ?></div>
  <div><span>موقع التأجير</span><b><?= e($R['city'] ?? '') ?></b><?= !empty($R['start']) ? '<br><span style="color:var(--tx);font-size:13px">البدء: <span class="en">' . e($R['start']) . '</span></span>' : '' ?></div>
 </div>
 <table><tr><th>البند</th><th>التفاصيل</th><th>العدد</th><th>المدة</th><th>سعر الوحدة</th><th>الإجمالي</th></tr>
 <?php foreach ($Q['items'] as $it): $rt = $it['who'] === 'renter'; ?>
 <tr<?= $rt ? ' class="rt"' : '' ?>><td><?= e($it['label']) ?></td><td><?= e($it['detail']) ?></td><td class="n"><?= e(qs_num($it['qty'])) ?></td><td><?= e(qs_num($it['units']) . ' ' . $it['unit']) ?></td>
 <?php if ($rt): ?><td colspan="2">على المستأجر</td><?php else: ?><td class="n"><?= qs_money($it['price']) ?></td><td class="n"><?= qs_money(qs_line($it)) ?></td><?php endif; ?></tr>
 <?php endforeach; ?></table>
 <div class="tot"><div><span>المجموع</span><b class="en"><?= qs_money($T['sub']) ?></b></div>
 <?php if ($T['disc'] > 0): ?><div><span>الخصم</span><b class="en">-<?= qs_money($T['disc']) ?></b></div><?php endif; ?>
 <div><span>ضريبة القيمة المضافة <?= e(qs_num($Q['vat'])) ?>%</span><b class="en"><?= qs_money($T['vat']) ?></b></div>
 <div class="g"><span>الإجمالي (ريال)</span><b class="en"><?= qs_money($T['total']) ?></b></div></div>
 <h2>طريقة الدفع والدفعات</h2>
 <p style="margin:0 0 6px"><?= e($Q['pay']) ?></p>
 <table><tr><th>الدفعة</th><th>النسبة</th><th>المبلغ (ريال)</th></tr>
 <?php foreach ($Q['inst'] as $p): ?><tr><td><?= e($p[0]) ?></td><td class="n"><?= e(qs_num($p[1])) ?>%</td><td class="n"><?= qs_money($T['total'] * $p[1] / 100) ?></td></tr><?php endforeach; ?></table>
 <?php if (trim($Q['terms'])): ?><h2>الشروط والملاحظات</h2><div class="terms"><?= e($Q['terms']) ?></div><?php endif; ?>
 <p style="color:var(--tx);margin-top:16px">العرض صالح حتى <span class="en"><?= e($exp) ?></span>.</p>
 <div class="sig"><div>عن سجما</div><div>اعتماد العميل</div></div>
 <div class="ft"><span>www.sigmaeast.com</span><span>السبت–الخميس 8 ص–6 م</span></div>
</div></body></html>
