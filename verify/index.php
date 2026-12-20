<?php
// Public verification of a Sigma quotation or contract by its number: company, number, date, status and total only.
require __DIR__ . '/../api/config.php';
require __DIR__ . '/../api/quote-lib.php';
require __DIR__ . '/../api/fleet-lib.php'; require __DIR__ . '/../api/docs-lib.php';
header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: no-store'); header('X-Frame-Options: DENY');
if (!function_exists('e')) { function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); } }
$n = substr(trim((string)($_GET['n'] ?? '')), 0, 40); $r = null; $limited = false;
if ($n !== '') { if (!sd_rate('verify', 30)) $limited = true; else $r = sd_verify($n); }
$s = sd_settings();
?><!DOCTYPE html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>التحقق من مستند سجما</title>
<link href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@300;400;500;600;700&family=Montserrat:wght@500;600&display=swap" rel="stylesheet">
<style><?= sd_css() ?>
.vf{max-width:560px;margin:24px auto;background:#fff;padding:26px 28px;border-top:6px solid var(--or)}.vf h1{margin-top:0}
.vf form{display:flex;gap:8px;margin:14px 0}.vf input{flex:1;font:inherit;padding:10px 12px;border:1px solid #c9ccd1;border-radius:6px;direction:ltr;text-align:left}
.vf button{font:500 15px "Readex Pro";border:0;border-radius:6px;padding:10px 18px;background:var(--ink);color:#fff;cursor:pointer}
.res{border:1px solid var(--ln);border-radius:8px;padding:4px 14px;margin-top:10px}.res div{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px solid var(--ln)}.res div:last-child{border:0}.res span{color:var(--mu)}
.okb{background:#ecfdf3;color:#05603a;padding:10px 14px;border-radius:6px;font-weight:500}.bad{background:#fef3f2;color:#b42318;padding:10px 14px;border-radius:6px}</style></head><body>
<div class="vf"><img src="/logo-lg.webp" alt="سجما" style="height:56px"><h1>التحقق من عرض سعر أو عقد</h1>
<p style="color:var(--tx);margin:0">اكتب رقم المستند كما هو مطبوع في أعلى العرض أو العقد.</p>
<form method="get"><input name="n" value="<?= e($n) ?>" placeholder="SG-… أو SC-…" required maxlength="40" aria-label="رقم المستند"><button>تحقق</button></form>
<?php if ($limited): ?><p class="bad">محاولات كثيرة. حاول بعد قليل.</p>
<?php elseif ($n !== '' && !$r): ?><p class="bad">لا يوجد مستند صادر من سجما بهذا الرقم. لا تعتمد المستند وتواصل معنا على <span class="en"><?= SD_PHONE ?></span>.</p>
<?php elseif ($r): ?><p class="okb">هذا المستند صادر من <?= e(sd_co('co_ar')) ?>.</p>
<div class="res">
 <div><span>النوع</span><b><?= $r['type'] === 'contract' ? 'عقد تأجير معدات' : 'عرض سعر تأجير معدات' ?></b></div>
 <div><span>الرقم</span><b class="en"><?= e($r['no']) ?></b></div>
 <div><span>تاريخ الإصدار</span><b class="en"><?= e($r['date']) ?></b></div>
 <div><span>الحالة</span><b><?= e($r['status']) ?></b></div>
 <div><span>الإجمالي شامل الضريبة</span><b class="en"><?= qs_money($r['total']) ?> SAR</b></div>
 <?php if ($r['type'] === 'quote'): ?><div><span>آخر نسخة</span><b class="en"><?= (int)$r['ver'] ?></b></div><div><span>صالح حتى</span><b class="en"><?= e($r['exp']) ?></b></div><?php else: ?><div><span>مرجع عرض السعر</span><b class="en"><?= e($r['ref']) ?></b></div><?php endif; ?>
 <div><span>بصمة النسخة</span><b class="en"><?= e($r['hash']) ?></b></div>
</div><p style="color:var(--tx);font-size:12.5px">قارن الإجمالي والبصمة بما في المستند الذي معك. أي اختلاف يعني أن المستند معدّل.</p><?php endif; ?>
<p style="color:#9a3412;font-size:12.5px;margin-top:14px">لا تعتمد أي عرض أو تحويل من رقم أو حساب شخصي. التحويل لحساب باسم الشركة فقط.</p>
<p style="color:var(--mu);font-size:12px"><?= e(sd_co('co_ar')) ?><?= $s['unified'] !== '' ? ' · الرقم الموحد <span class="en">' . e($s['unified']) . '</span>' : '' ?> · الرقم الضريبي <span class="en"><?= e(sd_co('tax')) ?></span> · السجل التجاري <span class="en"><?= e(sd_co('cr')) ?></span></p></div>
</body></html>
