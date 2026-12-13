<?php
// Sigma requests & visits dashboard (Arabic). Protected by password.
require __DIR__ . '/../api/config.php';
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
header('X-Robots-Tag: noindex, nofollow');
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
require_once __DIR__ . '/../api/quote-lib.php';
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf'];
$msg = '';
$act = $_POST['act'] ?? ($_GET['act'] ?? '');
$okCsrf = isset($_POST['csrf']) && hash_equals($csrf, $_POST['csrf']);

// security: secret link, lockout, two-step verification, alerts
require __DIR__ . '/security.php';
sg_gate_check();
header('Cache-Control: no-store');
$lockMin = sg_locked();
// a password works only after it was changed from the dashboard (emergency route); the built-in default never signs in
$pwOn = file_exists(SIGMA_PW_FILE);
$after1 = function ($who) {
  session_regenerate_id(true); $_SESSION['who'] = $who;
  if (sg_totp_enabled()) { $_SESSION['pre'] = time(); header('Location: ./'); exit; }
  sg_clear(); $_SESSION['ok'] = 1; sg_login_alert($who); header('Location: ./'); exit;
};
if ($act === 'send_code') {
  $email = strtolower(trim((string)($_POST['email'] ?? '')));
  if ($lockMin) { $msg = "تم إيقاف المحاولات مؤقتاً. حاول بعد $lockMin دقيقة."; }
  elseif (time() - ($_SESSION['code_sent'] ?? 0) < 60) { $msg = 'انتظر دقيقة قبل طلب رمز جديد.'; $_SESSION['code_step'] = 1; }
  else {
    $_SESSION['code_step'] = 1; $_SESSION['code_sent'] = time(); unset($_SESSION['code']);
    if (sigma_is_company_mail($email) && in_array($email, sigma_admins(), true)) {
      $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
      $_SESSION['code'] = ['h' => password_hash($code, PASSWORD_DEFAULT), 'email' => $email, 'exp' => time() + 600, 'n' => 0];
      sg_mail_to($email, 'رمز الدخول إلى لوحة سجما: ' . $code, "رمز الدخول إلى لوحة طلبات سجما:\n\n$code\n\nالرمز صالح 10 دقائق ولمرة واحدة.\nالوقت: " . date('Y-m-d H:i') . " (الرياض)\nالعنوان: " . sg_ip() . "\n\nإن لم تطلب هذا الرمز فتجاهل الرسالة.");
    } else { usleep(400000); }
    $msg = 'إذا كان البريد من بريد الشركة المسموح له بالدخول، فستصله رسالة فيها رمز من 6 أرقام خلال دقيقة.';
  }
}
if ($act === 'code' && !empty($_SESSION['code_step'])) {
  $c = $_SESSION['code'] ?? null;
  if ($lockMin) { $msg = "تم إيقاف المحاولات مؤقتاً. حاول بعد $lockMin دقيقة."; }
  elseif (!$c || $c['exp'] < time()) { unset($_SESSION['code'], $_SESSION['code_step']); $msg = 'انتهت صلاحية الرمز. اطلب رمزاً جديداً.'; }
  elseif (password_verify(preg_replace('/\D/', '', (string)($_POST['code'] ?? '')), $c['h'])) { unset($_SESSION['code'], $_SESSION['code_step']); $after1($c['email']); }
  else {
    $_SESSION['code']['n']++; sg_fail(); $lockMin = sg_locked();
    if ($_SESSION['code']['n'] >= 3) { unset($_SESSION['code'], $_SESSION['code_step']); $msg = 'الرمز غير صحيح 3 مرات. اطلب رمزاً جديداً.'; }
    else $msg = 'الرمز غير صحيح.';
  }
}
if ($act === 'restart') { unset($_SESSION['code'], $_SESSION['code_step']); header('Location: ./'); exit; }
if ($act === 'login' && $pwOn) {
  if ($lockMin) { $msg = "تم إيقاف المحاولات مؤقتاً. حاول بعد $lockMin دقيقة."; }
  elseif (password_verify($_POST['pw'] ?? '', sigma_hash())) { $after1('كلمة المرور (طوارئ)'); }
  else { sg_fail(); $lockMin = sg_locked(); $msg = $lockMin ? "تم إيقاف المحاولات $lockMin دقيقة بعد 5 محاولات خاطئة." : 'كلمة المرور غير صحيحة.'; }
}
if ($act === 'otp' && !empty($_SESSION['pre'])) {
  if ($lockMin) { $msg = "تم إيقاف المحاولات مؤقتاً. حاول بعد $lockMin دقيقة."; }
  elseif (time() - $_SESSION['pre'] > 300) { unset($_SESSION['pre']); $msg = 'انتهت المهلة. سجّل الدخول مرة أخرى.'; }
  elseif (sg_totp_ok(sg_totp_secret(), $_POST['code'] ?? '')) { unset($_SESSION['pre']); session_regenerate_id(true); sg_clear(); $_SESSION['ok'] = 1; sg_login_alert($_SESSION['who'] ?? ''); header('Location: ./'); exit; }
  else { sg_fail(); $lockMin = sg_locked(); $msg = 'رمز التحقق غير صحيح.'; }
}
if ($act === 'logout') { $_SESSION = []; session_destroy(); header('Location: ./'); exit; }
$auth = !empty($_SESSION['ok']);
$pre = !$auth && !empty($_SESSION['pre']);
$codeStep = !$auth && !$pre && !empty($_SESSION['code_step']);
$who = $_SESSION['who'] ?? '';
$newGate = '';

const STATUSES = ['جديد', 'تم الرد', 'أُرسل عرض سعر', 'مؤكد', 'مكتمل', 'ملغي'];
const SOURCES = ['website' => 'الموقع', 'whatsapp' => 'واتساب', 'email' => 'البريد', 'phone' => 'هاتف', 'other' => 'أخرى'];

if ($auth && $okCsrf) {
  if ($act === 'add') {
    $src = array_key_exists($_POST['source'] ?? '', SOURCES) ? $_POST['source'] : 'other';
    sigma_append('requests.jsonl', ['ts' => date('c', strtotime($_POST['date'] ?? 'now') ?: time()), 'v' => '', 'lang' => '', 'id' => bin2hex(random_bytes(5)), 'source' => $src,
      'equipment' => sigma_clean($_POST['equipment'] ?? '', 120), 'city' => sigma_clean($_POST['city'] ?? '', 120), 'period' => sigma_clean($_POST['period'] ?? '', 40),
      'operator' => sigma_clean($_POST['operator'] ?? '', 40), 'name' => sigma_clean($_POST['name'] ?? '', 120), 'phone' => sigma_clean($_POST['phone'] ?? '', 30), 'note' => sigma_clean($_POST['note'] ?? '', 400)]);
    $msg = 'أُضيف الطلب.';
  }
  if ($act === 'status') {
    $sf = SIGMA_DATA . '/status.json'; $st = file_exists($sf) ? (json_decode(file_get_contents($sf), true) ?: []) : [];
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? '');
    if ($id && in_array($_POST['status'] ?? '', STATUSES, true)) { $st[$id] = ['s' => $_POST['status'], 'value' => (float)($_POST['value'] ?? 0), 'at' => date('c')]; file_put_contents($sf, json_encode($st, JSON_UNESCAPED_UNICODE), LOCK_EX); $msg = 'حُدّثت الحالة.'; }
  }
  if ($act === 'gate') { $newGate = sg_gate_create(); $msg = 'تم إنشاء رابط الدخول السري. احفظه الآن.'; }
  if ($act === 'gate_off') { @unlink(SG_GATE); $msg = 'أُلغي الرابط السري. اللوحة متاحة على /admin.'; }
  if ($act === 'totp_start') { $_SESSION['totp_new'] = sg_totp_new(); }
  if ($act === 'totp_confirm' && !empty($_SESSION['totp_new'])) {
    if (sg_totp_ok($_SESSION['totp_new'], $_POST['code'] ?? '')) { file_put_contents(SG_TOTP, $_SESSION['totp_new'], LOCK_EX); unset($_SESSION['totp_new']); $msg = 'تم تفعيل التحقق بخطوتين.'; sg_mail('تفعيل التحقق بخطوتين في لوحة سجما', 'تم تفعيل التحقق بخطوتين بتاريخ ' . date('Y-m-d H:i')); }
    else $msg = 'الرمز غير صحيح. أعد المحاولة بالرمز الظاهر في التطبيق.';
  }
  if ($act === 'totp_off') {
    if (sg_totp_enabled() && sg_totp_ok(sg_totp_secret(), $_POST['code'] ?? '')) { @unlink(SG_TOTP); $msg = 'أُلغي التحقق بخطوتين.'; sg_mail('إلغاء التحقق بخطوتين في لوحة سجما', 'تم إلغاء التحقق بخطوتين بتاريخ ' . date('Y-m-d H:i')); }
    else $msg = 'الرمز غير صحيح.';
  }
  if ($act === 'mail_add') {
    $e = strtolower(trim((string)($_POST['email'] ?? '')));
    if (!sigma_is_company_mail($e)) $msg = 'أضف بريداً على نطاق الشركة فقط (@' . SIGMA_MAIL_DOMAIN . ').';
    else { $l = sigma_admins(); if (!in_array($e, $l, true)) $l[] = $e; sigma_json_put('admins.json', array_values($l)); $msg = 'أُضيف البريد ' . $e . '.'; sg_mail('إضافة بريد إلى دخول لوحة سجما', "أُضيف $e إلى قائمة الدخول بواسطة $who بتاريخ " . date('Y-m-d H:i')); }
  }
  if ($act === 'mail_del') {
    $e = strtolower(trim((string)($_POST['email'] ?? ''))); $l = array_values(array_diff(sigma_admins(), [$e]));
    if (!$l) $msg = 'لا يمكن حذف آخر بريد في القائمة.';
    else { sigma_json_put('admins.json', $l); $msg = 'حُذف البريد ' . $e . '.'; sg_mail('حذف بريد من دخول لوحة سجما', "حُذف $e من قائمة الدخول بواسطة $who بتاريخ " . date('Y-m-d H:i')); }
  }
  if ($act === 'rates') {
    $r = sigma_rates(); $num = fn($v) => max(0, round((float)$v, 2));
    foreach (SIGMA_EQ as $m => $n) foreach (['day', 'week', 'month', 'op_day', 'op_week', 'op_month'] as $k) $r['eq'][$m][$k] = $num($_POST['eq'][$m][$k] ?? 0);
    foreach (array_keys(SIGMA_COST) as $k) $r['extra'][$k] = $num($_POST['extra'][$k] ?? 0);
    $r['vat'] = $num($_POST['vat'] ?? 15); $r['validity'] = max(1, (int)($_POST['validity'] ?? 7));
    $r['pay'] = sigma_clean($_POST['pay'] ?? '', 80); $r['terms'] = mb_substr(trim(strip_tags((string)($_POST['terms'] ?? ''))), 0, 2000);
    $r['inst'] = qs_inst($_POST);
    sigma_json_put('rates.json', $r); $msg = 'حُفظت الأسعار الافتراضية.';
  }
  if ($act === 'quote_save') {
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? '');
    if ($id) {
      $items = [];
      foreach ((array)($_POST['it'] ?? []) as $it) {
        $label = sigma_clean($it['label'] ?? '', 120); if ($label === '') continue;
        $items[] = ['label' => $label, 'detail' => sigma_clean($it['detail'] ?? '', 160), 'qty' => max(0, (float)($it['qty'] ?? 1)), 'units' => max(0, (float)($it['units'] ?? 1)),
          'unit' => sigma_clean($it['unit'] ?? '', 20), 'price' => max(0, round((float)($it['price'] ?? 0), 2)), 'who' => ($it['who'] ?? '') === 'renter' ? 'renter' : 'sigma'];
      }
      $q = ['items' => $items, 'vat' => max(0, (float)($_POST['vat'] ?? 15)), 'discount' => max(0, round((float)($_POST['discount'] ?? 0), 2)),
        'pay' => sigma_clean($_POST['pay'] ?? '', 80), 'inst' => qs_inst($_POST), 'validity' => max(1, (int)($_POST['validity'] ?? 7)),
        'terms' => mb_substr(trim(strip_tags((string)($_POST['terms'] ?? ''))), 0, 2000), 'date' => date('Y-m-d'), 'by' => $who];
      $all = sigma_json('quotes.json'); $all[$id] = $q; sigma_json_put('quotes.json', $all);
      $t = qs_totals($q); $sf = SIGMA_DATA . '/status.json'; $st = file_exists($sf) ? (json_decode(file_get_contents($sf), true) ?: []) : [];
      $st[$id] = ['s' => $st[$id]['s'] ?? 'جديد', 'value' => $t['total'], 'at' => date('c')]; file_put_contents($sf, json_encode($st, JSON_UNESCAPED_UNICODE), LOCK_EX);
      header('Location: ?q=' . $id . '&saved=1'); exit;
    }
  }
  if ($act === 'quote_sent') {
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $sf = SIGMA_DATA . '/status.json'; $st = file_exists($sf) ? (json_decode(file_get_contents($sf), true) ?: []) : [];
    $t = qs_totals(sigma_json('quotes.json')[$id] ?? ['items' => []]);
    if ($id) { $st[$id] = ['s' => 'أُرسل عرض سعر', 'value' => $t['total'], 'at' => date('c')]; file_put_contents($sf, json_encode($st, JSON_UNESCAPED_UNICODE), LOCK_EX); }
    exit('ok');
  }
  if ($act === 'pw') {
    $n = $_POST['new'] ?? '';
    if ($pwOn && !password_verify($_POST['old'] ?? '', sigma_hash())) $msg = 'كلمة المرور الحالية غير صحيحة.';
    elseif (mb_strlen($n) < 10) $msg = 'كلمة المرور الجديدة يجب أن تكون 10 أحرف على الأقل.';
    else { file_put_contents(SIGMA_PW_FILE, password_hash($n, PASSWORD_DEFAULT), LOCK_EX); $msg = 'تم تغيير كلمة المرور.'; sg_mail('تغيير كلمة مرور لوحة سجما', 'تم تغيير كلمة المرور بتاريخ ' . date('Y-m-d H:i')); }
  }
}

if ($auth) {
  $visits = sigma_read('visits.jsonl'); $clicks = sigma_read('clicks.jsonl'); $reqs = sigma_read('requests.jsonl');
  $sf = SIGMA_DATA . '/status.json'; $st = file_exists($sf) ? (json_decode(file_get_contents($sf), true) ?: []) : [];
  foreach ($reqs as &$r) { $r['status'] = $st[$r['id']]['s'] ?? 'جديد'; $r['value'] = $st[$r['id']]['value'] ?? 0; } unset($r);
  usort($reqs, fn($a, $b) => strcmp($b['ts'], $a['ts']));
  $quotes = sigma_json('quotes.json');

  // CSV export
  if ($act === 'csv') {
    $kind = $_GET['k'] ?? 'requests';
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="sigma-' . $kind . '-' . date('Y-m-d') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    if ($kind === 'visits') {
      $d = []; foreach ($visits as $v) { $day = substr($v['ts'], 0, 10); $d[$day]['visits'] = ($d[$day]['visits'] ?? 0) + 1; $d[$day]['u'][$v['v']] = 1; }
      $c = []; foreach ($clicks as $k) { $day = substr($k['ts'], 0, 10); $c[$day][$k['kind']] = ($c[$day][$k['kind']] ?? 0) + 1; }
      fputcsv($o, ['date', 'page_views', 'unique_visitors', 'whatsapp_clicks', 'call_clicks', 'email_clicks', 'profile_downloads']);
      $days = array_unique(array_merge(array_keys($d), array_keys($c))); sort($days);
      foreach ($days as $day) fputcsv($o, [$day, $d[$day]['visits'] ?? 0, count($d[$day]['u'] ?? []), $c[$day]['whatsapp'] ?? 0, $c[$day]['call'] ?? 0, $c[$day]['email'] ?? 0, $c[$day]['profile'] ?? 0]);
    } else {
      fputcsv($o, ['date', 'request_no', 'source', 'name', 'phone', 'equipment', 'qty', 'city', 'site', 'start', 'period', 'operator', 'transport', 'housing', 'food', 'diesel', 'status', 'value_sar', 'note', 'id']);
      foreach (array_reverse($reqs) as $r) fputcsv($o, [substr($r['ts'], 0, 10), $r['no'] ?? '', $r['source'], $r['name'] ?? '', $r['phone'] ?? '', $r['equipment'], $r['qty'] ?? 1, $r['city'], $r['site'] ?? '', $r['start'] ?? '', $r['period'], $r['operator'], $r['cost']['transport'] ?? '', $r['cost']['housing'] ?? '', $r['cost']['food'] ?? '', $r['cost']['diesel'] ?? '', $r['status'], $r['value'], $r['note'] ?? '', $r['id']]);
    }
    exit;
  }

  $today = date('Y-m-d'); $since = fn($n) => date('Y-m-d', strtotime("-$n days"));
  $cnt = function ($arr, $from) { return count(array_filter($arr, fn($x) => substr($x['ts'], 0, 10) >= $from)); };
  $uniq = function ($arr, $from) { $u = []; foreach ($arr as $x) if (substr($x['ts'], 0, 10) >= $from) $u[$x['v']] = 1; return count($u); };
  $days = []; for ($i = 29; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i days"))] = 0;
  foreach ($visits as $v) { $d = substr($v['ts'], 0, 10); if (isset($days[$d])) $days[$d]++; }
  $max = max(1, max($days));
  $bySrc = []; foreach ($reqs as $r) $bySrc[$r['source']] = ($bySrc[$r['source']] ?? 0) + 1;
  $byEq = []; foreach ($reqs as $r) { $k = $r['equipment'] ?: '—'; $byEq[$k] = ($byEq[$k] ?? 0) + 1; } arsort($byEq);
  $byStatus = []; foreach ($reqs as $r) $byStatus[$r['status']] = ($byStatus[$r['status']] ?? 0) + 1;
  $clk = []; foreach ($clicks as $k) if (substr($k['ts'], 0, 10) >= $since(29)) $clk[$k['kind']] = ($clk[$k['kind']] ?? 0) + 1;
  $refs = []; foreach ($visits as $v) if (substr($v['ts'], 0, 10) >= $since(29)) { $h = parse_url($v['ref'] ?? '', PHP_URL_HOST) ?: 'مباشر'; $refs[$h] = ($refs[$h] ?? 0) + 1; } arsort($refs);
  $won = array_sum(array_map(fn($r) => in_array($r['status'], ['مؤكد', 'مكتمل']) ? $r['value'] : 0, $reqs));
}
?><!DOCTYPE html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>لوحة طلبات سجما</title>
<link href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@300;400;500;600&family=Montserrat:wght@500;600&display=swap" rel="stylesheet">
<style>
:root{--ink:#141517;--or:#F58921;--gr:#F4F5F7;--ln:#E2E4E8;--tx:#4A4D53;--mu:#8A8D93}
*{box-sizing:border-box}body{margin:0;font:15px/1.7 "Readex Pro",Tahoma,sans-serif;color:var(--ink);background:var(--gr)}
.en{font-family:Montserrat,"Readex Pro",sans-serif;direction:ltr;unicode-bidi:isolate}
header{background:#fff;border-bottom:3px solid var(--or);padding:12px 24px;display:flex;align-items:center;gap:16px}
header img{height:44px}header h1{font-size:18px;margin:0 auto 0 0;font-weight:600}
main{max-width:1240px;margin:24px auto;padding:0 16px;display:grid;gap:20px}
.card{background:#fff;border:1px solid var(--ln);border-radius:8px;padding:20px}
.kpis{display:grid;grid-template-columns:repeat(6,1fr);gap:12px}
.kpi{background:#fff;border:1px solid var(--ln);border-radius:8px;padding:16px;border-top:3px solid var(--ink)}
.kpi:nth-child(1){border-top-color:var(--or)}.kpi b{display:block;font:600 28px Montserrat,"Readex Pro"}.kpi span{color:var(--mu);font-size:13px}
h2{font-size:18px;margin:0 0 14px;font-weight:600}
.bars{display:flex;align-items:flex-end;gap:4px;height:160px;direction:ltr}.bars div{flex:1;background:var(--or);min-height:2px;border-radius:2px 2px 0 0;position:relative}
.bars div:hover::after{content:attr(data-t);position:absolute;bottom:100%;left:50%;translate:-50% -4px;background:var(--ink);color:#fff;font-size:11px;padding:2px 6px;border-radius:4px;white-space:nowrap}
.g2{display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px}
table{width:100%;border-collapse:collapse;font-size:14px}th,td{text-align:right;padding:8px;border-bottom:1px solid var(--ln);vertical-align:top}th{background:var(--ink);color:#fff;font-weight:500}
.row{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid var(--ln)}
input,select,textarea{font:inherit;border:1px solid var(--ln);border-radius:6px;padding:8px;width:100%;background:#fff}
.form{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}.form .w2{grid-column:span 2}
button,.btn{font:inherit;background:var(--ink);color:#fff;border:0;border-radius:6px;padding:9px 16px;cursor:pointer;text-decoration:none;display:inline-block}
.btn.o{background:var(--or);color:var(--ink)}
.tag{display:inline-block;padding:2px 8px;border-radius:4px;background:var(--gr);font-size:12px}
.tag.website{background:#fde9d4}.tag.whatsapp{background:#d8f2e2}.tag.email{background:#e3e9f7}
.msg{background:#fff4e8;border:1px solid var(--or);padding:10px 14px;border-radius:6px}
.q td input,.q td select{min-width:70px}.q td{padding:6px 4px}.q .tot{font:600 15px Montserrat,"Readex Pro"}
.bt{display:inline-block;padding:5px 10px;border-radius:6px;background:var(--or);color:var(--ink);text-decoration:none;font-size:13px;white-space:nowrap}
.login{max-width:380px;margin:12vh auto;background:#fff;padding:30px;border-radius:8px;border-top:4px solid var(--or);text-align:center}
@media(max-width:900px){.kpis{grid-template-columns:repeat(2,1fr)}.g2{grid-template-columns:1fr}.form{grid-template-columns:1fr 1fr}}
</style></head><body>
<?php if ($pre): ?>
<form class="login" method="post"><img src="../logo-lg.webp" alt="سجما" style="height:70px"><h1 style="font-size:20px">التحقق بخطوتين</h1>
<?php if ($msg) echo '<p class="msg">' . e($msg) . '</p>'; ?>
<p style="color:var(--mu)">اكتب الرمز المكوّن من 6 أرقام من تطبيق Google Authenticator.</p>
<input type="hidden" name="act" value="otp"><input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000" dir="ltr" style="text-align:center;font-size:24px;letter-spacing:.3em" autofocus required><p><button style="width:100%">تحقق</button></p><p><a href="?act=logout" style="color:var(--mu)">إلغاء</a></p></form>
<?php elseif ($codeStep): ?>
<form class="login" method="post"><img src="../logo-lg.webp" alt="سجما" style="height:70px"><h1 style="font-size:20px">رمز الدخول</h1>
<?php if ($msg) echo '<p class="msg">' . e($msg) . '</p>'; ?>
<p style="color:var(--mu)">اكتب الرمز المكوّن من 6 أرقام الذي وصل إلى بريد الشركة.</p>
<input type="hidden" name="act" value="code"><input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000" dir="ltr" style="text-align:center;font-size:24px;letter-spacing:.3em" autofocus required><p><button style="width:100%">دخول</button></p><p><a href="?act=restart" style="color:var(--mu)">استخدم بريداً آخر أو اطلب رمزاً جديداً</a></p></form>
<?php elseif (!$auth): ?>
<div class="login"><img src="../logo-lg.webp" alt="سجما" style="height:70px"><h1 style="font-size:20px">لوحة طلبات سجما</h1>
<?php if ($msg) echo '<p class="msg">' . e($msg) . '</p>'; ?>
<form method="post"><p style="color:var(--mu)">ادخل ببريد الشركة <span class="en">@<?= e(SIGMA_MAIL_DOMAIN) ?></span>، ويصلك رمز دخول على نفس البريد.</p>
<input type="hidden" name="act" value="send_code"><input type="email" name="email" placeholder="name@<?= e(SIGMA_MAIL_DOMAIN) ?>" dir="ltr" autocomplete="username" autofocus required><p><button style="width:100%">أرسل رمز الدخول</button></p></form>
<?php if ($pwOn): ?><details style="text-align:right;margin-top:10px"><summary style="cursor:pointer;color:var(--mu);font-size:13px">دخول طوارئ بكلمة المرور</summary>
<form method="post" style="margin-top:10px"><input type="hidden" name="act" value="login"><input type="password" name="pw" placeholder="كلمة المرور" autocomplete="current-password" required><p><button style="width:100%">دخول</button></p></form></details><?php endif; ?>
</div>
<?php elseif (isset($_GET['q'])):
  $qid = preg_replace('/[^a-f0-9]/', '', $_GET['q']); $R = null; foreach ($reqs as $x) if ($x['id'] === $qid) $R = $x;
  $saved = sigma_json('quotes.json')[$qid] ?? null; $Q = $saved ?: ($R ? qs_prefill($R, sigma_rates()) : null);
?>
<header><img src="../logo-lg.webp" alt="سجما"><h1>عرض سعر <?= $R ? '<span class="en">' . e($R['no'] ?? $R['id']) . '</span>' : '' ?></h1><a class="btn" href="./" style="background:#fff;color:var(--ink);border:1px solid var(--ln)">رجوع للطلبات</a></header>
<main>
<?php if (!$R): ?><p class="msg">الطلب غير موجود.</p><?php else: $T = qs_totals($Q); $url = sigma_quote_url($qid);
 $waMsg = 'السلام عليكم ' . ($R['name'] ?? '') . "،\nمرفق عرض سعر سجما لطلبكم رقم " . ($R['no'] ?? $qid) . ":\n" . $url . "\nالإجمالي: " . qs_money($T['total']) . ' ريال شامل الضريبة.';
 $waTo = sigma_phone_wa($R['phone'] ?? ''); ?>
<?php if (isset($_GET['saved'])) echo '<p class="msg">حُفظ عرض السعر.</p>'; ?>
<section class="card"><h2>بيانات الطلب</h2>
<div class="g2" style="grid-template-columns:repeat(4,1fr);gap:10px">
 <div><span style="color:var(--mu)">العميل</span><br><b><?= e($R['name'] ?: '—') ?></b><br><span class="en"><?= e($R['phone'] ?? '') ?></span></div>
 <div><span style="color:var(--mu)">المعدة</span><br><b><?= e($R['equipment']) ?></b><?= ($R['qty'] ?? 1) > 1 ? ' × ' . e($R['qty']) : '' ?></div>
 <div><span style="color:var(--mu)">الموقع والبدء</span><br><b><?= e($R['city']) ?></b><?= !empty($R['site']) ? '<br><small>' . e($R['site']) . '</small>' : '' ?><?= !empty($R['start']) ? '<br><span class="en">' . e($R['start']) . '</span>' : '' ?></div>
 <div><span style="color:var(--mu)">المدة والتشغيل</span><br><b><?= e($R['period']) ?> / <?= e($R['operator']) ?></b>
 <?php foreach (($R['cost'] ?? []) as $k => $w) if ($w !== 'na') echo '<br><small>' . e(SIGMA_COST[$k] ?? $k) . ': ' . ($w === 'sigma' ? 'على سجما' : 'على المستأجر') . '</small>'; ?></div>
</div><?= !empty($R['note']) ? '<p style="margin:10px 0 0"><b>ملاحظات العميل:</b> ' . e($R['note']) . '</p>' : '' ?></section>
<form class="card q" method="post" id="qform"><h2>بنود عرض السعر <small style="color:var(--mu);font-weight:400">(الأسعار قبل الضريبة. البند الذي على المستأجر يظهر في العرض بدون سعر)</small></h2>
<input type="hidden" name="act" value="quote_save"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= e($qid) ?>">
<div style="overflow-x:auto"><table id="qt"><tr><th>البند</th><th>التفاصيل</th><th>العدد</th><th>المدة/الكمية</th><th>الوحدة</th><th>سعر الوحدة</th><th>على</th><th>الإجمالي</th><th></th></tr>
<?php foreach (array_merge($Q['items'], [['label' => '', 'detail' => '', 'qty' => 1, 'units' => 1, 'unit' => '', 'price' => 0, 'who' => 'sigma']]) as $i => $it): ?>
<tr><td><input name="it[<?= $i ?>][label]" value="<?= e($it['label']) ?>" placeholder="بند إضافي"></td><td><input name="it[<?= $i ?>][detail]" value="<?= e($it['detail']) ?>"></td>
<td><input name="it[<?= $i ?>][qty]" type="number" step="any" min="0" value="<?= e(qs_num($it['qty'])) ?>" style="width:70px"></td><td><input name="it[<?= $i ?>][units]" type="number" step="any" min="0" value="<?= e(qs_num($it['units'])) ?>" style="width:80px"></td>
<td><input name="it[<?= $i ?>][unit]" value="<?= e($it['unit']) ?>" style="width:80px"></td><td><input name="it[<?= $i ?>][price]" type="number" step="0.01" min="0" value="<?= e(qs_num($it['price'])) ?>" style="width:110px"></td>
<td><select name="it[<?= $i ?>][who]"><option value="sigma"<?= $it['who'] === 'sigma' ? ' selected' : '' ?>>سجما</option><option value="renter"<?= $it['who'] === 'renter' ? ' selected' : '' ?>>المستأجر</option></select></td>
<td class="tot en">—</td><td><button type="button" class="rm" title="حذف البند" style="background:#fff;color:var(--ink);border:1px solid var(--ln);padding:6px 10px">×</button></td></tr>
<?php endforeach; ?></table></div>
<p><button type="button" id="addRow" style="background:#fff;color:var(--ink);border:1px solid var(--ln)">+ بند جديد</button></p>
<div class="form" style="margin-top:6px">
 <label>خصم (ريال)<input name="discount" type="number" step="0.01" min="0" value="<?= e(qs_num($Q['discount'] ?? 0)) ?>"></label>
 <label>الضريبة %<input name="vat" type="number" step="0.01" min="0" value="<?= e(qs_num($Q['vat'])) ?>"></label>
 <label>صلاحية العرض (يوم)<input name="validity" type="number" min="1" value="<?= e($Q['validity']) ?>"></label>
 <label>طريقة الدفع<input name="pay" value="<?= e($Q['pay']) ?>" list="pays"></label>
</div>
<datalist id="pays"><option>تحويل بنكي</option><option>نقداً</option><option>شيك</option><option>تحويل بنكي أو شيك</option></datalist>
<h3 style="font-size:16px;margin:16px 0 6px">الدفعات</h3><div id="inst">
<?php foreach (array_merge($Q['inst'], [['', 0]]) as $i => $p): ?><div class="form" style="grid-template-columns:2fr 1fr 1fr;margin-bottom:6px"><input name="inst[<?= $i ?>][label]" value="<?= e($p[0]) ?>" placeholder="مثال: دفعة مقدمة عند التأكيد"><input name="inst[<?= $i ?>][pct]" type="number" step="any" min="0" max="100" value="<?= e($p[1] ? qs_num($p[1]) : '') ?>" placeholder="%"><span class="en ia" style="align-self:center">—</span></div><?php endforeach; ?></div>
<label style="display:block;margin-top:10px">الشروط والملاحظات (تظهر في العرض)<textarea name="terms" rows="4"><?= e($Q['terms']) ?></textarea></label>
<div class="row" style="margin-top:14px;border:0"><span>الإجمالي قبل الضريبة <b class="en" id="tSub">—</b> · الضريبة <b class="en" id="tVat">—</b></span><span>الإجمالي <b class="en" id="tTot" style="font-size:22px">—</b> ريال</span></div>
<p style="display:flex;gap:10px;flex-wrap:wrap"><button>حفظ عرض السعر</button>
<?php if ($saved): ?><a class="btn o" href="<?= e($url) ?>" target="_blank" rel="noopener">فتح العرض / حفظ PDF</a>
<?php if ($waTo): ?><a class="btn" id="waSend" style="background:#128C4A" href="https://wa.me/<?= e($waTo) ?>?text=<?= rawurlencode($waMsg) ?>" target="_blank" rel="noopener">أرسل العرض للعميل على واتساب</a><?php endif; ?>
<?php else: ?><span style="color:var(--mu);align-self:center">احفظ العرض أولاً لتظهر أزرار الفتح والإرسال.</span><?php endif; ?></p>
</form>
<script>
(()=>{const f=document.getElementById('qform'),fmt=v=>v.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
const calc=()=>{let sub=0;f.querySelectorAll('#qt tr').forEach((tr,i)=>{if(!i)return;const g=n=>parseFloat((tr.querySelector(`[name$="[${n}]"]`)||{}).value)||0;const w=tr.querySelector('select').value;const t=w=='renter'?0:g('qty')*g('units')*g('price');sub+=t;tr.querySelector('.tot').textContent=w=='renter'?'على المستأجر':fmt(t)});
 const d=Math.min(sub,parseFloat(f.discount.value)||0),net=sub-d,vat=net*(parseFloat(f.vat.value)||0)/100,tot=net+vat;
 document.getElementById('tSub').textContent=fmt(net);document.getElementById('tVat').textContent=fmt(vat);document.getElementById('tTot').textContent=fmt(tot);
 let ps=0;f.querySelectorAll('#inst .form').forEach(r=>{const p=parseFloat(r.querySelector('[name$="[pct]"]').value)||0;ps+=p;r.querySelector('.ia').textContent=p?fmt(tot*p/100):'—'});
 document.getElementById('inst').style.outline=Math.abs(ps-100)>0.01?'2px solid #d33':'none'};
let n=<?= count($Q['items']) + 1 ?>;
document.getElementById('addRow').onclick=()=>{const t=document.getElementById('qt'),last=t.rows[t.rows.length-1],c=last.cloneNode(true);c.querySelectorAll('[name]').forEach(x=>{x.name=x.name.replace(/it\[\d+\]/,`it[${n}]`);if(x.tagName=='INPUT')x.value=x.type=='number'?(/qty|units/.test(x.name)?1:0):''});n++;t.tBodies[0].appendChild(c);calc()};
f.addEventListener('click',e=>{if(e.target.classList.contains('rm')){const t=document.getElementById('qt');if(t.rows.length>2)e.target.closest('tr').remove();calc()}});
f.addEventListener('input',calc);f.addEventListener('change',calc);calc();
const ws=document.getElementById('waSend');if(ws)ws.addEventListener('click',()=>{const b=new FormData();b.append('act','quote_sent');b.append('csrf',f.csrf.value);b.append('id',f.id.value);fetch('./',{method:'POST',body:b})});
})();
</script>
<?php endif; ?>
</main>
<?php elseif (isset($_GET['rates'])): $RT = sigma_rates(); ?>
<header><img src="../logo-lg.webp" alt="سجما"><h1>الأسعار الافتراضية وشروط العروض</h1><a class="btn" href="./" style="background:#fff;color:var(--ink);border:1px solid var(--ln)">رجوع للطلبات</a></header>
<main><?php if ($msg) echo '<p class="msg">' . e($msg) . '</p>'; ?>
<form class="card" method="post"><input type="hidden" name="act" value="rates"><input type="hidden" name="csrf" value="<?= $csrf ?>">
<p style="color:var(--tx);margin-top:0">تُستخدم هذه الأسعار لتعبئة أول نسخة من كل عرض سعر تلقائياً، وتقدر تعدّلها داخل كل عرض. الأسعار بالريال وقبل الضريبة.</p>
<div style="overflow-x:auto"><table><tr><th>المعدة</th><th>إيجار يومي</th><th>أسبوعي</th><th>شهري</th><th>مشغّل يومي</th><th>أسبوعي</th><th>شهري</th></tr>
<?php foreach (SIGMA_EQ as $m => $nm): ?><tr><td><?= e($nm) ?></td><?php foreach (['day', 'week', 'month', 'op_day', 'op_week', 'op_month'] as $k): ?><td><input name="eq[<?= e($m) ?>][<?= $k ?>]" type="number" step="0.01" min="0" value="<?= e(qs_num($RT['eq'][$m][$k] ?? 0)) ?>" style="width:100px"></td><?php endforeach; ?></tr><?php endforeach; ?>
</table></div>
<h3 style="font-size:16px;margin:18px 0 8px">التكاليف الإضافية (عندما تكون على سجما)</h3>
<div class="form"><label>التحميل والنقل (لكل رحلة)<input name="extra[transport]" type="number" step="0.01" min="0" value="<?= e(qs_num($RT['extra']['transport'])) ?>"></label>
<label>سكن المشغّل (لليوم)<input name="extra[housing]" type="number" step="0.01" min="0" value="<?= e(qs_num($RT['extra']['housing'])) ?>"></label>
<label>إعاشة المشغّل (لليوم)<input name="extra[food]" type="number" step="0.01" min="0" value="<?= e(qs_num($RT['extra']['food'])) ?>"></label>
<label>الديزل (لليوم)<input name="extra[diesel]" type="number" step="0.01" min="0" value="<?= e(qs_num($RT['extra']['diesel'])) ?>"></label></div>
<h3 style="font-size:16px;margin:18px 0 8px">إعدادات العرض</h3>
<div class="form"><label>الضريبة %<input name="vat" type="number" step="0.01" min="0" value="<?= e(qs_num($RT['vat'])) ?>"></label><label>صلاحية العرض (يوم)<input name="validity" type="number" min="1" value="<?= e($RT['validity']) ?>"></label><label class="w2">طريقة الدفع<input name="pay" value="<?= e($RT['pay']) ?>"></label></div>
<h3 style="font-size:16px;margin:18px 0 8px">الدفعات الافتراضية</h3>
<?php foreach (array_merge($RT['inst'], [['', 0], ['', 0]]) as $i => $p): ?><div class="form" style="grid-template-columns:2fr 1fr;margin-bottom:6px"><input name="inst[<?= $i ?>][label]" value="<?= e($p[0]) ?>" placeholder="مثال: دفعة مقدمة عند التأكيد"><input name="inst[<?= $i ?>][pct]" type="number" step="any" min="0" max="100" value="<?= e($p[1] ? qs_num($p[1]) : '') ?>" placeholder="%"></div><?php endforeach; ?>
<label style="display:block;margin-top:10px">الشروط والملاحظات الافتراضية (مثل بيانات الحساب البنكي)<textarea name="terms" rows="5"><?= e($RT['terms']) ?></textarea></label>
<p><button>حفظ</button></p></form></main>
<?php else: ?>
<header><img src="../logo-lg.webp" alt="سجما"><h1>لوحة الطلبات والزيارات</h1>
<a class="btn o" href="?rates=1">الأسعار الافتراضية</a><a class="btn" href="?act=csv&k=requests">تصدير الطلبات CSV</a><a class="btn" href="?act=csv&k=visits">تصدير الزيارات CSV</a><span style="color:var(--mu);font-size:13px" class="en"><?= e($who) ?></span><a class="btn" href="?act=logout" style="background:#fff;color:var(--ink);border:1px solid var(--ln)">خروج</a></header>
<main>
<?php if ($msg) echo '<p class="msg">' . e($msg) . '</p>'; ?>
<div class="kpis">
 <div class="kpi"><b><?= $cnt($visits, $today) ?></b><span>زيارات اليوم</span></div>
 <div class="kpi"><b><?= $cnt($visits, $since(6)) ?></b><span>زيارات آخر 7 أيام</span></div>
 <div class="kpi"><b><?= $uniq($visits, $since(29)) ?></b><span>زوار مختلفون (30 يوماً)</span></div>
 <div class="kpi"><b><?= count($reqs) ?></b><span>إجمالي الطلبات</span></div>
 <div class="kpi"><b><?= $cnt($reqs, $since(29)) ?></b><span>طلبات آخر 30 يوماً</span></div>
 <div class="kpi"><b class="en"><?= number_format($won) ?></b><span>قيمة الطلبات المؤكدة (ريال)</span></div>
</div>
<section class="card"><h2>الزيارات اليومية — آخر 30 يوماً</h2>
 <div class="bars"><?php foreach ($days as $d => $v) echo '<div style="height:' . round($v / $max * 100) . '%" data-t="' . e($d) . ': ' . $v . '"></div>'; ?></div></section>
<div class="g2">
 <section class="card"><h2>الطلبات حسب المصدر</h2><?php foreach (SOURCES as $k => $l) echo '<div class="row"><span>' . $l . '</span><b class="en">' . ($bySrc[$k] ?? 0) . '</b></div>'; ?></section>
 <section class="card"><h2>نقرات آخر 30 يوماً</h2><?php foreach (['whatsapp' => 'واتساب', 'call' => 'اتصال', 'email' => 'بريد', 'profile' => 'تحميل البروفايل', 'map' => 'الخريطة', 'facebook' => 'فيسبوك'] as $k => $l) echo '<div class="row"><span>' . $l . '</span><b class="en">' . ($clk[$k] ?? 0) . '</b></div>'; ?></section>
 <section class="card"><h2>حالة الطلبات</h2><?php foreach (STATUSES as $s) echo '<div class="row"><span>' . $s . '</span><b class="en">' . ($byStatus[$s] ?? 0) . '</b></div>'; ?></section>
</div>
<div class="g2" style="grid-template-columns:2fr 1fr">
 <section class="card"><h2>أكثر المعدات طلباً</h2><?php foreach (array_slice($byEq, 0, 8, true) as $k => $v) echo '<div class="row"><span>' . e($k) . '</span><b class="en">' . $v . '</b></div>'; if (!$byEq) echo '<p style="color:var(--mu)">لا توجد طلبات بعد.</p>'; ?></section>
 <section class="card"><h2>مصادر الزيارات</h2><?php foreach (array_slice($refs, 0, 8, true) as $k => $v) echo '<div class="row"><span class="en">' . e($k) . '</span><b class="en">' . $v . '</b></div>'; if (!$refs) echo '<p style="color:var(--mu)">لا توجد زيارات بعد.</p>'; ?></section>
</div>
<section class="card"><h2>إضافة طلب من واتساب أو البريد أو الهاتف</h2>
<form class="form" method="post"><input type="hidden" name="act" value="add"><input type="hidden" name="csrf" value="<?= $csrf ?>">
 <label>المصدر<select name="source"><?php foreach (SOURCES as $k => $l) if ($k !== 'website') echo "<option value=\"$k\">$l</option>"; ?></select></label>
 <label>التاريخ<input type="date" name="date" value="<?= $today ?>"></label>
 <label>الاسم أو الجهة<input name="name"></label><label>الجوال<input name="phone" dir="ltr"></label>
 <label>المعدة<input name="equipment" list="eqs"></label><label>الموقع<input name="city"></label>
 <label>المدة<select name="period"><option>يومي</option><option>أسبوعي</option><option selected>شهري</option><option>حسب مدة المشروع</option></select></label>
 <label>التشغيل<select name="operator"><option>مع مشغّل</option><option>بدون مشغّل</option></select></label>
 <label class="w2">ملاحظات<input name="note"></label><div style="align-self:end"><button>إضافة الطلب</button></div>
 <datalist id="eqs"><option>جريدر SHANTUI SG27-C5</option><option>حفار SHANTUI SE220</option><option>رصاصة ترابية SHANTUI SR12-B6</option><option>رصاصة استيل SANY STR100C-8C</option><option>رصاصة كفرات أسفلت SANY SPR160C-8</option><option>فرادة أسفلت SANY SSP90C-8C</option><option>فرادة أسفلت SHANTUI SPS60-C6</option><option>ماكينة كشط أسفلت SANY SCM2000C-10R</option></datalist>
</form></section>
<section class="card" style="overflow-x:auto"><h2>سجل الطلبات</h2>
<table><tr><th>التاريخ والرقم</th><th>المصدر</th><th>العميل</th><th>المعدة</th><th>الموقع</th><th>المدة / التشغيل</th><th>عرض السعر</th><th>الحالة والقيمة</th></tr>
<?php foreach (array_slice($reqs, 0, 300) as $r): ?>
<tr><td class="en"><?= e(substr($r['ts'], 0, 16)) ?><?= !empty($r['no']) ? '<br><b>' . e($r['no']) . '</b>' : '' ?></td><td><span class="tag <?= e($r['source']) ?>"><?= e(SOURCES[$r['source']] ?? $r['source']) ?></span></td>
<td><?= e($r['name'] ?? '') ?><br><span class="en" style="color:var(--mu)"><?= e($r['phone'] ?? '') ?></span></td><td><?= e($r['equipment']) ?><?= ($r['qty'] ?? 1) > 1 ? ' × ' . e($r['qty']) : '' ?></td><td><?= e($r['city']) ?><?= !empty($r['start']) ? '<br><small class="en">' . e($r['start']) . '</small>' : '' ?></td><td><?= e($r['period']) ?> / <?= e($r['operator']) ?><?php foreach (($r['cost'] ?? []) as $ck => $cw) if ($cw !== 'na') echo '<br><small>' . e(SIGMA_COST[$ck] ?? $ck) . ': ' . ($cw === 'sigma' ? 'سجما' : 'المستأجر') . '</small>'; ?><?= !empty($r['note']) ? '<br><small>' . e($r['note']) . '</small>' : '' ?></td>
<td><a class="bt" href="?q=<?= e($r['id']) ?>"><?= isset($quotes[$r['id']]) ? 'عرض / تعديل' : 'إعداد عرض' ?></a></td>
<td><form method="post" style="display:flex;gap:6px"><input type="hidden" name="act" value="status"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= e($r['id']) ?>">
<select name="status"><?php foreach (STATUSES as $s) echo '<option' . ($s === $r['status'] ? ' selected' : '') . '>' . $s . '</option>'; ?></select><input name="value" type="number" step="1" min="0" value="<?= e($r['value']) ?>" style="width:110px" title="القيمة بالريال"><button>حفظ</button></form></td></tr>
<?php endforeach;  if (!$reqs) echo '<tr><td colspan="8" style="color:var(--mu)">لا توجد طلبات بعد. طلبات نموذج الموقع تظهر هنا تلقائياً.</td></tr>'; ?>
</table></section>
<section class="card" id="mails"><h2>الدخول ببريد الشركة</h2>
<p style="color:var(--tx);margin:0 0 10px">هذه العناوين فقط تقدر تدخل اللوحة. عند الدخول يصل رمز من 6 أرقام إلى البريد نفسه، صالح 10 دقائق. يُقبل بريد <span class="en">@<?= e(SIGMA_MAIL_DOMAIN) ?></span> فقط.</p>
<?php foreach (sigma_admins() as $m): ?><div class="row"><span class="en"><?= e($m) ?></span><form method="post" style="margin:0"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="act" value="mail_del"><input type="hidden" name="email" value="<?= e($m) ?>"><button style="background:#fff;color:var(--ink);border:1px solid var(--ln);padding:4px 10px">حذف</button></form></div><?php endforeach; ?>
<form method="post" style="display:flex;gap:8px;max-width:460px;margin-top:12px"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="act" value="mail_add"><input type="email" name="email" placeholder="name@<?= e(SIGMA_MAIL_DOMAIN) ?>" dir="ltr" required><button style="white-space:nowrap">إضافة</button></form>
</section>
<section class="card" id="sec"><h2>الأمان</h2>
<?php if ($newGate): $gl = (sg_https() ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/admin/?k=' . $newGate; ?>
<div class="msg" style="margin-bottom:14px"><b>رابط الدخول السري (احفظه في المفضلة الآن، لن يظهر مرة أخرى):</b><br><input readonly value="<?= e($gl) ?>" dir="ltr" onclick="this.select()" style="margin-top:6px"></div>
<?php endif; ?>
<div class="g2" style="grid-template-columns:1fr 1fr">
<div><h3 style="font-size:16px;margin:0 0 6px">رابط الدخول السري</h3>
<p style="color:var(--tx);margin:0 0 10px">عند تفعيله تظهر صفحة «غير موجود» لكل من يفتح /admin بدون الرابط السري. المتصفح الذي تفعّله منه يُحفظ تلقائياً.</p>
<p><b><?= sg_gate_enabled() ? 'مفعّل' : 'غير مفعّل' ?></b></p>
<form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="act" value="gate"><button><?= sg_gate_enabled() ? 'إنشاء رابط جديد' : 'تفعيل الرابط السري' ?></button></form>
<?php if (sg_gate_enabled()): ?><form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="act" value="gate_off"><button style="background:#fff;color:var(--ink);border:1px solid var(--ln)">إلغاء</button></form><?php endif; ?></div>
<div><h3 style="font-size:16px;margin:0 0 6px">التحقق بخطوتين</h3>
<p style="color:var(--tx);margin:0 0 10px">رمز من تطبيق Google Authenticator على جوالك عند كل دخول، بالإضافة إلى كلمة المرور.</p>
<?php if (sg_totp_enabled()): ?>
<p><b>مفعّل</b></p><form method="post" style="display:flex;gap:8px;max-width:360px"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="act" value="totp_off"><input name="code" placeholder="الرمز للإلغاء" inputmode="numeric" dir="ltr"><button style="background:#fff;color:var(--ink);border:1px solid var(--ln);white-space:nowrap">إلغاء التفعيل</button></form>
<?php elseif (!empty($_SESSION['totp_new'])): $uri = 'otpauth://totp/Sigma%20Dashboard:' . rawurlencode('info@sigmaeast.com') . '?secret=' . $_SESSION['totp_new'] . '&issuer=Sigma%20Dashboard'; ?>
<ol style="margin:0 0 10px;padding-right:18px;color:var(--tx)"><li>افتح Google Authenticator واضغط + ثم «مسح رمز QR».</li><li>امسح الرمز، أو أدخل المفتاح يدوياً.</li><li>اكتب الرمز الظاهر في التطبيق واضغط تأكيد.</li></ol>
<div id="qr" style="background:#fff;padding:10px;display:inline-block;border:1px solid var(--ln)"></div>
<p class="en" style="font-size:13px;word-break:break-all;margin:8px 0"><?= e(trim(chunk_split($_SESSION['totp_new'], 4, ' '))) ?></p>
<form method="post" style="display:flex;gap:8px;max-width:360px"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="act" value="totp_confirm"><input name="code" placeholder="000000" inputmode="numeric" dir="ltr" required><button>تأكيد</button></form>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script><script>new QRCode(document.getElementById('qr'),{text:<?= json_encode($uri) ?>,width:180,height:180});</script>
<?php else: ?>
<p><b>غير مفعّل</b></p><form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="act" value="totp_start"><button class="btn o" style="border:0">تفعيل التحقق بخطوتين</button></form>
<?php endif; ?></div>
</div>
<p style="color:var(--mu);font-size:13px;margin:14px 0 0">إيقاف تلقائي 30 دقيقة لأي جهاز بعد 5 محاولات خاطئة، وتصل رسالة إلى info@sigmaeast.com عند كل دخول ناجح أو تغيير في إعدادات الأمان. للطوارئ: احذف api/data/gate.hash أو api/data/totp.secret من File Manager في Hostinger.</p>
</section>
<section class="card"><h2>كلمة مرور الطوارئ</h2><p style="color:var(--tx);margin:0 0 10px">تُستخدم فقط إذا تعذّر وصول رمز البريد. <?= $pwOn ? 'مفعّلة.' : 'غير مفعّلة: اكتب كلمة جديدة لتفعيلها (اترك الحالية فارغة).' ?></p>
<form class="form" method="post"><input type="hidden" name="act" value="pw"><input type="hidden" name="csrf" value="<?= $csrf ?>"><label>الحالية<input type="password" name="old"<?= $pwOn ? ' required' : '' ?>></label><label>الجديدة (10 أحرف على الأقل)<input type="password" name="new" required></label><div style="align-self:end"><button>تغيير</button></div></form></section>
</main>
<?php endif; ?>
</body></html>
