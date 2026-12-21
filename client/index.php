<?php
// The client's account page for one contract: opened from the QR on the contract, then a one-time code sent to the official e-mail. Read-only.
require __DIR__ . '/../api/config.php';
require __DIR__ . '/../api/quote-lib.php';
require __DIR__ . '/../api/fleet-lib.php'; require __DIR__ . '/../api/docs-lib.php'; require __DIR__ . '/../api/inv-lib.php'; require __DIR__ . '/../api/portal-lib.php';
header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: no-store'); header('X-Frame-Options: DENY'); header('Referrer-Policy: no-referrer');
if (!function_exists('e')) { function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); } }
$cid = preg_replace('/[^a-f0-9]/', '', $_GET['c'] ?? ''); $c = sd_contracts()[$cid] ?? null;
if (!$c || !pt_on($c) || !hash_equals(pt_key($c), (string)($_GET['k'] ?? ''))) { http_response_code(404); readfile(__DIR__ . '/../404.html'); exit; }
sd_co_use($c['co'] ?? null);
$em = $c['req']['email']; $tok = sd_tok('p:' . $cid . ':' . pt_rev($c)); $note = ''; $bad = false; $PT = sigma_json('portal.json'); $pc = $PT[$cid] ?? [];
$M = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
$ad = fn($d) => $d && ($t = strtotime($d)) ? (int)date('j', $t) . ' ' . $M[(int)date('n', $t) - 1] . ' ' . date('Y', $t) : '—';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($tok, (string)($_POST['t'] ?? '')) || !sd_same_origin()) { $note = 'الصفحة قديمة. حدّثها وحاول مرة أخرى.'; $bad = true; }
  elseif (($_POST['a'] ?? '') === 'send') {
    if (!sd_rate('pcode-' . $cid, 5, 3600)) { $note = 'طلبت رموزاً كثيرة في هذه الساعة. انتظر قليلاً ثم حاول مرة أخرى.'; $bad = true; }
    else {
      $code = (string)random_int(100000, 999999); $PT[$cid] = ['h' => hash_hmac('sha256', $code, sigma_secret()), 'exp' => time() + PT_CODE_MIN * 60, 'tries' => 0]; sigma_json_put('portal.json', $PT); $pc = $PT[$cid];
      $ok = sd_mail($em, 'رمز الدخول لصفحة حسابك في سجما', 'رمز الدخول لصفحة حساب العقد ' . $c['no'] . ":\n\n" . $code . "\n\nالرمز صالح " . PT_CODE_MIN . " دقيقة. إذا لم تطلب الرمز، فتجاهل الرسالة." . sd_mail_foot(), ['kind' => 'code', 'no' => $c['no'], 'ctr' => $cid, 'qid' => $c['qid']]);
      $note = $ok ? 'أرسلنا رمزاً من 6 أرقام إلى ' . sd_mask($em) . '. اكتبه أدناه.' : 'تعذّر إرسال الرمز الآن. حاول بعد قليل.'; $bad = !$ok;
    }
  } elseif (($_POST['a'] ?? '') === 'code') {
    $in = preg_replace('/\D/', '', strtr((string)($_POST['code'] ?? ''), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
    if (!$pc || $pc['exp'] < time() || $pc['tries'] >= 5) { $note = 'الرمز انتهى. اطلب رمز جديد.'; $bad = true; }
    elseif (!hash_equals($pc['h'], hash_hmac('sha256', $in, sigma_secret()))) { $PT[$cid]['tries'] = $pc['tries'] + 1; sigma_json_put('portal.json', $PT); $note = 'الرمز غير صحيح.'; $bad = true; }
    else {
      unset($PT[$cid]); sigma_json_put('portal.json', $PT); $exp = time() + PT_DAYS * 86400;
      setcookie(pt_cookie_name($c), pt_cookie_val($c, $exp), ['expires' => $exp, 'path' => '/client/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'httponly' => true, 'samesite' => 'Lax']);
      $_COOKIE[pt_cookie_name($c)] = pt_cookie_val($c, $exp);
      sigma_append('audit.jsonl', ['at' => date('c'), 'uid' => 'client', 'who' => 'العميل', 'act' => 'دخول العميل لصفحة حسابه', 'target' => $c['no'], 'detail' => sd_mask($em), 'ip' => '']);
    }
  }
}
$in = pt_signed_in($c); $S = $in ? pt_statement($c) : null;
$quoteUrl = sigma_quote_url($c['qid']); $ctrUrl = sd_contract_url($c['id']);
?><!DOCTYPE html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>حساب العقد <?= e($c['no']) ?> | سجما</title>
<link href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@300;400;500;600;700&family=Montserrat:wght@500;600&display=swap" rel="stylesheet">
<style><?= sd_css() ?>
.pt{max-width:860px;margin:18px auto;padding:0 12px}.pt .card{background:#fff;border:1px solid var(--ln);border-radius:10px;padding:18px 20px;margin-bottom:14px}
.pt h1{font-size:22px;margin:0 0 4px}.pt h2{font-size:16px;margin:0 0 10px}.pt .tiles{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}
.pt .tiles div{background:var(--gr);border-radius:8px;padding:10px 12px}.pt .tiles span{display:block;color:var(--mu);font-size:12px}.pt .tiles b{font:600 18px Montserrat,"Readex Pro"}
.pt .late b{color:#b42318}.pt table{width:100%;border-collapse:collapse}.pt th{background:var(--ink);color:#fff;font-weight:500;padding:8px;text-align:right;font-size:13px}.pt td{padding:8px;border-bottom:1px solid var(--ln)}
.pt td.n{font-family:Montserrat,"Readex Pro";white-space:nowrap}.pt .lt{color:#b42318;font-weight:600}.pt .ok{color:#067647}.pt form{display:grid;gap:10px;max-width:380px}
.pt input{font:inherit;padding:10px;border:1px solid var(--ln);border-radius:6px}.pt button{font:500 15px "Readex Pro";border:0;border-radius:6px;padding:10px 18px;cursor:pointer;background:var(--ink);color:#fff}
.pt button.sec{background:#fff;color:var(--ink);border:1px solid var(--ln)}.pt .links a{display:inline-block;margin:0 0 6px 10px;color:var(--ink);font-weight:500}.pt .tb{overflow-x:auto}
@media(max-width:640px){.pt .tiles{grid-template-columns:1fr 1fr}.pt table,.pt tbody,.pt tr,.pt td{display:block}.pt tr.hd{display:none}.pt tr{border:1px solid var(--ln);border-radius:8px;padding:8px 12px;margin-bottom:10px}.pt td{border:0;padding:3px 0;display:flex;justify-content:space-between;gap:12px}.pt td[data-l]::before{content:attr(data-l);color:var(--mu);font-size:13px}.pt td.w{font-weight:600;color:var(--ink)}}
</style></head><body><div class="pt">
<div class="card"><img src="/logo-lg.webp" alt="سجما" style="height:58px;float:left"><h1>حساب العقد <span class="en"><?= e($c['no']) ?></span></h1><p style="margin:0;color:var(--tx)"><?= e($c['req']['name'] ?? '') ?> · <?= e(SD_C_ST[$c['state']][0]) ?></p></div>
<?php if ($note) echo '<p class="note' . ($bad ? ' e' : '') . '" role="status">' . e($note) . '</p>'; ?>
<?php if (!$in): ?><div class="card"><h2>الدخول برمز على الإيميل الرسمي</h2>
<p style="margin:0 0 12px;color:var(--tx)">حفاظاً على بيانات حسابكم، نرسل رمزاً من 6 أرقام إلى الإيميل الرسمي المسجل في العقد <span class="en"><?= e(sd_mask($em)) ?></span>.</p>
<?php $codeOn = $pc && $pc['exp'] > time(); ?><?php if ($pc && $pc['exp'] > time()): ?><form method="post" style="margin-bottom:14px"><input type="hidden" name="t" value="<?= $tok ?>"><input type="hidden" name="a" value="code"><label>الرمز<input name="code" inputmode="numeric" maxlength="6" dir="ltr" required autocomplete="one-time-code"></label><button>دخول</button></form><?php endif; ?>
<form method="post"><input type="hidden" name="t" value="<?= $tok ?>"><input type="hidden" name="a" value="send"><button<?= $codeOn ? ' class="sec"' : '' ?>><?= $codeOn ? 'أرسل رمزاً جديداً' : 'أرسل رمز الدخول' ?></button></form>
</div>
<?php else: ?>
<div class="card"><div class="tiles"><div><span>قيمة المستحقات</span><b><?= qs_money($S['amt']) ?></b></div><div><span>المدفوع</span><b class="ok"><?= qs_money($S['paid']) ?></b></div><div><span>المتبقي</span><b><?= qs_money($S['rem']) ?></b></div><div class="<?= $S['late'] > 0 ? 'late' : '' ?>"><span>متأخر</span><b><?= qs_money($S['late']) ?></b></div></div></div>
<?php if (!empty($c['portal_note'])): ?><div class="card" style="border-inline-start:4px solid var(--or)"><h2>ملحوظة من سجما</h2><p style="margin:0;white-space:pre-line"><?= e($c['portal_note']) ?></p></div><?php endif; ?>
<div class="card"><h2>كشف الحساب ومواعيد الدفعات</h2><div class="tb"><table><tr class="hd"><th>البند</th><th>موعد الاستحقاق</th><th>المبلغ</th><th>المدفوع</th><th>المتبقي</th><th>الحالة</th></tr>
<?php foreach ($S['rows'] as $r) echo '<tr><td class="w">' . e($r['what']) . '</td><td data-l="موعد الاستحقاق">' . $ad($r['due']) . '</td><td class="n" data-l="المبلغ">' . qs_money($r['amt']) . '</td><td class="n" data-l="المدفوع">' . qs_money($r['paid']) . '</td><td class="n" data-l="المتبقي">' . qs_money($r['rem']) . '</td><td data-l="الحالة">' . ($r['rem'] < 0.01 ? '<span class="ok">مدفوع</span>' : ($r['late'] ? '<span class="lt">متأخر ' . $r['late'] . ' يوم</span>' : 'لم يحن بعد')) . '</td></tr>';
if (!$S['rows']) echo '<tr><td colspan="6" style="color:var(--mu)">لا توجد مستحقات مسجلة حتى الآن.</td></tr>'; ?></table></div>
<p style="margin:10px 0 0;color:var(--mu);font-size:12.5px">المبالغ بالريال شاملة الضريبة. إذا كانت لديكم ملاحظة على الكشف، تواصلوا معنا على <span class="en"><?= e(sd_co('phone')) ?></span>.</p></div>
<div class="card links"><h2>المستندات</h2><a href="<?= e($ctrUrl) ?>" target="_blank" rel="noopener">العقد <span class="en"><?= e($c['no']) ?></span></a><a href="<?= e($quoteUrl) ?>" target="_blank" rel="noopener">عرض السعر المرتبط <span class="en"><?= e($c['qno']) ?></span></a></div>
<div class="card"><h2>المراسلات الرسمية</h2><?php require_once __DIR__ . '/../api/maillog-lib.php'; echo ml_table(ml_for_contract($c)); ?></div>
<?php endif; ?>
<p style="text-align:center;color:var(--mu);font-size:12px"><?= e(sd_co('co_ar')) ?> · www.sigmaeast.com</p></div></body></html>
