<?php
// Sigma admin dashboard (Arabic): requests, quotes, payments, visitors, approved companies. Sign-in by company e-mail code.
require __DIR__ . '/../api/config.php';
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
header('X-Robots-Tag: noindex, nofollow');
function e($s) { return is_array($s) ? '' : htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
require_once __DIR__ . '/../api/quote-lib.php';
require_once __DIR__ . '/../api/pay-lib.php';
require_once __DIR__ . '/../api/files-lib.php';
require_once __DIR__ . '/../api/geo-lib.php';
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf'];
$msg = '';
$act = $_POST['act'] ?? ($_GET['act'] ?? '');
$okCsrf = isset($_POST['csrf']) && hash_equals($csrf, $_POST['csrf']);

// security: secret link, lockout, two-step verification, alerts
require __DIR__ . '/security.php';
require_once __DIR__ . '/../api/users-lib.php';
require_once __DIR__ . '/../api/fleet-lib.php';
require_once __DIR__ . '/../api/docs-lib.php';
require_once __DIR__ . '/../api/ho-lib.php';
require_once __DIR__ . '/../api/end-lib.php';
require_once __DIR__ . '/../api/portal-lib.php';
require_once __DIR__ . '/../api/inv-lib.php';
require_once __DIR__ . '/../api/crm-lib.php';
require_once __DIR__ . '/../api/docs-render.php';
require_once __DIR__ . '/../api/ts-lib.php';
require_once __DIR__ . '/../api/vis-lib.php';
sg_gate_check();
header('Cache-Control: no-store');
// admin language (Ahmed, 24 Dec 2026: «واضف تغير لغه انجليزي»): ?lang=en|ar keeps the choice in a cookie for a year
if (isset($_GET['lang']) && in_array($_GET['lang'], ['ar', 'en'], true)) {
  setcookie('sg_lang', $_GET['lang'], ['expires' => time() + 31536000, 'path' => '/admin/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
  $q = $_GET; unset($q['lang']); header('Location: ./' . ($q ? '?' . http_build_query($q) : '')); exit; }
$sgLang = ($_COOKIE['sg_lang'] ?? '') === 'en' ? 'en' : 'ar';
$lockMin = sg_locked();
// a password works only after it was changed from the dashboard (emergency route); the built-in default never signs in
$pwOn = file_exists(SIGMA_PW_FILE);
$after1 = function ($who, $uid = '') {
  session_regenerate_id(true); $_SESSION['who'] = $who; $_SESSION['uid'] = $uid; unset($_SESSION['as']);
  $u = $uid === 'emergency' ? ['role' => 'admin'] : (sg_users()[$uid] ?? []);
  // the authenticator app belongs to the main admin; other roles sign in without it
  if (sg_totp_enabled() && ($u['role'] ?? '') === 'admin') { $_SESSION['pre'] = time(); header('Location: ./'); exit; }
  sg_clear(); $_SESSION['ok'] = 1; sg_login_alert($who); header('Location: ./'); exit;
};
if ($act === 'send_code') {
  $email = strtolower(trim((string)($_POST['email'] ?? '')));
  if ($lockMin) { $msg = "تم إيقاف المحاولات مؤقتاً. حاول بعد $lockMin دقيقة."; }
  elseif (time() - ($_SESSION['code_sent'] ?? 0) < 60) { $msg = 'انتظر دقيقة قبل طلب رمز جديد.'; $_SESSION['code_step'] = 1; }
  else {
    $_SESSION['code_step'] = 1; $_SESSION['code_sent'] = time(); unset($_SESSION['code']);
    $cu = sg_user_find($email);
    if (sigma_is_company_mail($email) && $cu && $cu['status'] === 'active' && strtolower($cu['email']) === $email) {
      $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
      $_SESSION['code'] = ['h' => password_hash($code, PASSWORD_DEFAULT), 'email' => $email, 'uid' => $cu['id'], 'exp' => time() + 600, 'n' => 0];
      sg_send_log('رمز دخول', $cu['id'], 'email', $email, 'طُلب الإرسال', $email);
      sg_mail_to($email, 'رمز الدخول إلى لوحة سجما: ' . $code, "رمز الدخول إلى لوحة طلبات سجما:\n\n$code\n\nالرمز صالح 10 دقائق ولمرة واحدة.\nالوقت: " . date('Y-m-d H:i') . " (الرياض)\nالعنوان: " . sg_ip() . "\n\nإن لم تطلب هذا الرمز فتجاهل الرسالة.");
    } else { usleep(400000); }
    $msg = 'إذا كان البريد من بريد الشركة المسموح له بالدخول، فستصله رسالة فيها رمز من 6 أرقام خلال دقيقة.';
  }
}
if ($act === 'code' && !empty($_SESSION['code_step'])) {
  $c = $_SESSION['code'] ?? null;
  if ($lockMin) { $msg = "تم إيقاف المحاولات مؤقتاً. حاول بعد $lockMin دقيقة."; }
  elseif (!$c || $c['exp'] < time()) { unset($_SESSION['code'], $_SESSION['code_step']); $msg = 'انتهت صلاحية الرمز. اطلب رمزاً جديداً.'; }
  elseif (password_verify(preg_replace('/\D/', '', (string)($_POST['code'] ?? '')), $c['h'])) { unset($_SESSION['code'], $_SESSION['code_step']); $after1($c['email'], $c['uid'] ?? ''); }
  else {
    $_SESSION['code']['n']++; sg_fail(); $lockMin = sg_locked();
    if ($_SESSION['code']['n'] >= 3) { unset($_SESSION['code'], $_SESSION['code_step']); $msg = 'الرمز غير صحيح 3 مرات. اطلب رمزاً جديداً.'; }
    else $msg = 'الرمز غير صحيح.';
  }
}
if ($act === 'restart') { unset($_SESSION['code'], $_SESSION['code_step']); header('Location: ./'); exit; }
if ($act === 'login' && $pwOn) {
  if ($lockMin) { $msg = "تم إيقاف المحاولات مؤقتاً. حاول بعد $lockMin دقيقة."; }
  elseif (password_verify($_POST['pw'] ?? '', sigma_hash())) { $after1('كلمة المرور (طوارئ)', 'emergency'); }
  else { sg_fail(); $lockMin = sg_locked(); $msg = $lockMin ? "تم إيقاف المحاولات $lockMin دقيقة بعد 5 محاولات خاطئة." : 'كلمة المرور غير صحيحة.'; }
}
// sign-in with mobile number or e-mail and the password the user set from the invitation
if ($act === 'plogin') {
  $pu = sg_user_find($_POST['ident'] ?? '');
  if ($lockMin) { $msg = "تم إيقاف المحاولات مؤقتاً. حاول بعد $lockMin دقيقة."; }
  elseif ($pu && $pu['status'] === 'active' && !empty($pu['pw']) && password_verify((string)($_POST['pw'] ?? ''), $pu['pw'])) { $after1($pu['name'] ?: ($pu['email'] ?: $pu['phone']), $pu['id']); }
  else { sg_fail(); $lockMin = sg_locked(); usleep(300000); $msg = $pu && $pu['status'] === 'suspended' ? 'هذا الحساب موقوف. تواصل مع الأدمن الرئيسي.' : ($lockMin ? "تم إيقاف المحاولات $lockMin دقيقة بعد 5 محاولات خاطئة." : 'بيانات الدخول غير صحيحة.'); }
}
if ($act === 'otp' && !empty($_SESSION['pre'])) {
  if ($lockMin) { $msg = "تم إيقاف المحاولات مؤقتاً. حاول بعد $lockMin دقيقة."; }
  elseif (time() - $_SESSION['pre'] > 300) { unset($_SESSION['pre']); $msg = 'انتهت المهلة. سجّل الدخول مرة أخرى.'; }
  elseif (sg_totp_ok(sg_totp_secret(), $_POST['code'] ?? '')) { unset($_SESSION['pre']); session_regenerate_id(true); sg_clear(); $_SESSION['ok'] = 1; sg_login_alert($_SESSION['who'] ?? ''); header('Location: ./'); exit; }
  else { sg_fail(); $lockMin = sg_locked(); $msg = 'رمز التحقق غير صحيح.'; }
}
if ($act === 'logout') { $_SESSION = []; session_destroy(); header('Location: ./'); exit; }
$auth = !empty($_SESSION['ok']);
// reload the signed-in user on every request: a suspended or removed user is signed out at once
if ($auth && !sg_me_load()) { $_SESSION = []; session_destroy(); session_start(); $auth = false; $msg = 'تم إيقاف هذا الحساب أو حذفه. تواصل مع الأدمن الرئيسي.'; }
$pre = !$auth && !empty($_SESSION['pre']);
$codeStep = !$auth && !$pre && !empty($_SESSION['code_step']);
$who = $_SESSION['who'] ?? '';
$newGate = '';
const STATUSES = SIGMA_STATUSES;
const SOURCES = ['website' => 'الموقع', 'emp_link' => 'الموقع من رابط موظف', 'emp' => 'موظف (نموذج داخلي)', 'whatsapp' => 'واتساب', 'email' => 'البريد', 'phone' => 'هاتف', 'other' => 'أخرى'];
const CO_KINDS = ['reg' => 'جهة سجما معتمدة لديها', 'sub' => 'شركة معتمدة لدى سجما'];

// server-side permission check and audit for every action
$SG_EXTRA_ACTS = [];
foreach (glob(__DIR__ . '/mod/*.acts.php') as $mf) require $mf; // modules register their actions in $SG_EXTRA_ACTS
if ($auth && $okCsrf && $act !== '' && $act !== 'logout') {
  if (!sg_can_act($act, $SG_EXTRA_ACTS)) { $msg = sg_previewing() ? 'أنت في وضع المعاينة، والحفظ متوقف فيه. اخرج من المعاينة أولاً.' : 'ليست لديك صلاحية لهذا الإجراء.'; sg_audit('رفض صلاحية', $act); $act = ''; }
  else sg_audit_post($act, $_POST);
}
if ($auth && $okCsrf) {
  foreach (glob(__DIR__ . '/mod/*.run.php') as $mf) require $mf; // module action handlers
  if ($act === 'add') {
    $src = array_key_exists($_POST['source'] ?? '', SOURCES) ? $_POST['source'] : 'other';
    sigma_append('requests.jsonl', ['ts' => date('c', strtotime($_POST['date'] ?? 'now') ?: time()), 'v' => '', 'lang' => '', 'id' => bin2hex(random_bytes(5)), 'source' => $src,
      'equipment' => sigma_clean($_POST['equipment'] ?? '', 120), 'city' => sigma_clean($_POST['city'] ?? '', 120), 'period' => sigma_clean($_POST['period'] ?? '', 40),
      'operator' => sigma_clean($_POST['operator'] ?? '', 40), 'name' => sigma_clean($_POST['name'] ?? '', 120), 'phone' => sigma_clean($_POST['phone'] ?? '', 30), 'note' => sigma_clean($_POST['note'] ?? '', 400)]
      + ((sg_me()['role'] ?? '') === 'employee' ? ['owner' => sg_me()['id'], 'owner_by' => 'أدخله الموظف'] : []));
    $msg = 'أُضيف الطلب.';
  }
  if ($act === 'status') {
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $ns = (string)($_POST['status'] ?? ''); $cur = $id ? sigma_status_of($id) : '';
    if ($id && $ns === 'وافق العميل' && $cur !== 'وافق العميل' && !(($sa = sd_state($id)['accepted']) && ($lv = sd_latest($id)) && $sa['v'] === $lv['v'])) $msg = 'الطلب يصير «وافق العميل» بموافقة العميل على العرض من رابطه فقط. لا يُضبط يدوياً.';
    elseif ($id && in_array($ns, STATUSES, true)) { sigma_status_set($id, $ns, (float)($_POST['value'] ?? 0), sg_me()['name'] ?? $who, 'تعديل يدوي'); $msg = 'حُدّثت الحالة.'; }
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
  if ($act === 'rates') {
    $r = sigma_rates(); $num = fn($v) => max(0, round((float)$v, 2));
    foreach (SIGMA_EQ as $m => $n) foreach (['day', 'week', 'month', 'op_day', 'op_week', 'op_month'] as $k) $r['eq'][$m][$k] = $num($_POST['eq'][$m][$k] ?? 0);
    foreach (array_keys(SIGMA_COST) as $k) $r['extra'][$k] = $num($_POST['extra'][$k] ?? 0);
    foreach (SIGMA_ATT as $a => $_) foreach (['day', 'week', 'month'] as $k) $r['att'][$a][$k] = $num($_POST['att'][$a][$k] ?? 0);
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
          'unit' => sigma_clean($it['unit'] ?? '', 20), 'price' => max(0, round((float)($it['price'] ?? 0), 2)), 'who' => in_array($it['who'] ?? '', ['renter', 'in'], true) ? $it['who'] : 'sigma', 'k' => preg_replace('/[^a-z]/', '', substr((string)($it['k'] ?? ''), 0, 12))];
      }
      $q = ['items' => $items, 'vat' => max(0, (float)($_POST['vat'] ?? 15)), 'discount' => max(0, round((float)($_POST['discount'] ?? 0), 2)),
        'pay' => sigma_clean($_POST['pay'] ?? '', 80), 'inst' => qs_inst($_POST, sigma_json('quotes.json')[$id]['inst'] ?? []), 'validity' => max(1, (int)($_POST['validity'] ?? 7)),
        'terms' => mb_substr(trim(strip_tags((string)($_POST['terms'] ?? ''))), 0, 2000), 'date' => date('Y-m-d'), 'by' => $who];
      if ($crewErr = qs_crew_err($q)) { $msg = $crewErr; $_GET['q'] = $id; $qUnsaved = $q; } // not saved: the form shows what was typed
      else {
      $all = sigma_json('quotes.json'); $all[$id] = $q; sigma_json_put('quotes.json', $all);
      $t = qs_totals($q); $cur = sigma_status_of($id); sigma_status_set($id, $cur === 'جديد' ? 'قيد التسعير' : $cur, $t['total'], $who, 'حفظ بنود العرض');
      header('Location: ?q=' . $id . '&saved=1'); exit;
      }
    }
  }
  if ($act === 'quote_sent') {
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? '');
    $t = qs_totals(sigma_json('quotes.json')[$id] ?? ['items' => []]);
    if ($id && in_array(sigma_status_of($id), ['جديد', 'قيد التسعير', 'طلب تعديل'], true)) sigma_status_set($id, 'أُرسل العرض', $t['total'], $who, 'إرسال العرض');
    exit('ok');
  }
  if ($act === 'pw') {
    $n = $_POST['new'] ?? '';
    if ($pwOn && !password_verify($_POST['old'] ?? '', sigma_hash())) $msg = 'كلمة المرور الحالية غير صحيحة.';
    elseif (mb_strlen($n) < 10) $msg = 'كلمة المرور الجديدة يجب أن تكون 10 أحرف على الأقل.';
    else { file_put_contents(SIGMA_PW_FILE, password_hash($n, PASSWORD_DEFAULT), LOCK_EX); $msg = 'تم تغيير كلمة المرور.'; sg_mail('تغيير كلمة مرور لوحة سجما', 'تم تغيير كلمة المرور بتاريخ ' . date('Y-m-d H:i')); }
  }
  // ---------- payments ----------
  if ($act === 'pay_set') {
    // Ahmed, 23 Dec 2026: «السداد لابد ان الصفحه تسجله»: a payment is recorded only as a receipt on the contract's invoice;
    // this form sets an instalment's due date and leaves anything else stored as it is
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $i = (int)($_POST['i'] ?? -1); $all = sigma_json('quotes.json');
    if ($id && isset($all[$id]['inst'][$i])) {
      $v = qs_date($_POST['due'] ?? ''); if ($v === '') unset($all[$id]['inst'][$i]['due']); else $all[$id]['inst'][$i]['due'] = $v;
      sigma_json_put('quotes.json', $all); $msg = 'حُفظ موعد الدفعة.';
    }
  }
  if ($act === 'pay_mail') { sigma_json_put('pay-settings.json', ['mail' => empty($_POST['on']) ? 0 : 1]); $msg = empty($_POST['on']) ? 'أُوقف ملخص الدفعات اليومي.' : 'فُعّل ملخص الدفعات اليومي على بريد الشركة.'; }
  // ---------- approved companies and their documents ----------
  if ($act === 'co_save') {
    $cos = sigma_json('companies.json'); $cid = preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? '') ?: bin2hex(random_bytes(5));
    $name = sigma_clean($_POST['name'] ?? '', 120);
    if ($name === '') $msg = 'اكتب اسم الشركة أو الجهة.';
    else {
      $cos[$cid] = array_merge($cos[$cid] ?? ['files' => [], 'at' => date('c'), 'by' => $who], ['name' => $name, 'kind' => array_key_exists($_POST['kind'] ?? '', CO_KINDS) ? $_POST['kind'] : 'reg',
        'cr' => sigma_clean($_POST['cr'] ?? '', 40), 'person' => sigma_clean($_POST['person'] ?? '', 120), 'phone' => sigma_clean($_POST['phone'] ?? '', 30),
        'email' => sigma_clean($_POST['email'] ?? '', 120), 'field' => sigma_clean($_POST['field'] ?? '', 120), 'note' => sigma_clean($_POST['note'] ?? '', 600)]);
      sigma_json_put('companies.json', $cos); header('Location: ?p=co&c=' . $cid . '&ok=1'); exit;
    }
  }
  if ($act === 'co_del') {
    $cos = sigma_json('companies.json'); $cid = preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? '');
    if (isset($cos[$cid])) { foreach ($cos[$cid]['files'] as $f) files_delete($f['n']); unset($cos[$cid]); sigma_json_put('companies.json', $cos); header('Location: ?p=co&del=1'); exit; }
  }
  if ($act === 'co_file') {
    $cos = sigma_json('companies.json'); $cid = preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? '');
    if (isset($cos[$cid])) {
      $saved = files_save($_FILES['file'] ?? null);
      if (is_string($saved)) $msg = $saved;
      else {
        $cos[$cid]['files'][] = $saved + ['title' => sigma_clean($_POST['title'] ?? '', 120) ?: $saved['o'], 'exp' => qs_date($_POST['exp'] ?? ''), 'by' => $who];
        sigma_json_put('companies.json', $cos); header('Location: ?p=co&c=' . $cid . '&up=1'); exit;
      }
    }
  }
  if ($act === 'co_file_del') {
    $cos = sigma_json('companies.json'); $cid = preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? ''); $n = (string)($_POST['n'] ?? '');
    if (isset($cos[$cid])) { $cos[$cid]['files'] = array_values(array_filter($cos[$cid]['files'], fn($f) => $f['n'] !== $n)); files_delete($n); sigma_json_put('companies.json', $cos); $msg = 'حُذف الملف.'; }
  }
}

if ($auth) {
  // open an uploaded file (signed-in only)
  if (isset($_GET['file'])) {
    if ($_GET['file'] === 'co' && can('co')) { $c = sigma_json('companies.json')[preg_replace('/[^a-f0-9]/', '', $_GET['c'] ?? '')] ?? null; foreach ($c['files'] ?? [] as $f) if ($f['n'] === ($_GET['n'] ?? '')) files_send($f['n'], $f['o']); }
    if ($_GET['file'] === 'qdoc' && can('req')) { $f = sd_state(preg_replace('/[^a-f0-9]/', '', $_GET['id'] ?? ''))['accepted']['docs'][(string)($_GET['d'] ?? '')] ?? null; if (!empty($f['n'])) files_send($f['n'], $f['o']); } // client papers sent with the approval
    if ($_GET['file'] === 'pay' && can('pay')) { $p = sigma_json('quotes.json')[preg_replace('/[^a-f0-9]/', '', $_GET['id'] ?? '')]['inst'][(int)($_GET['i'] ?? -1)] ?? null; if (!empty($p['file'])) files_send($p['file']['n'], $p['file']['o']); }
    foreach (glob(__DIR__ . '/mod/*.files.php') as $mf) require $mf; // module downloads (each checks its own permission)
    http_response_code(404); exit('الملف غير موجود.');
  }
  pay_daily_mail();
  require_once __DIR__ . '/../api/task-lib.php'; tk_tick(); // reminders the day before a task is due, and the late notice to its writer
  require_once __DIR__ . '/../api/rep-lib.php'; rep_tick(); // the automatic collection reports, if one is due (the server's scheduled job sends them too)
  ts_autofill(); // draft timesheet lines of the day for machines on a contract in force (once a day)
  $visits = sigma_read('visits.jsonl'); $clicks = sigma_read('clicks.jsonl'); $reqs = sigma_read('requests.jsonl');
  $st = sigma_status_all();
  $rmeta = crm_req_meta(); // later changes kept beside the append-only request log: owner, linked client, follow-up
  foreach ($reqs as &$r) { $r = crm_req($r, $rmeta); $r['status'] = $st[$r['id']]['s'] ?? 'جديد'; $r['value'] = $st[$r['id']]['value'] ?? 0; } unset($r);
  usort($reqs, fn($a, $b) => strcmp($b['ts'], $a['ts']));
  // an employee sees only the requests registered in their name
  if ((sg_me()['role'] ?? '') === 'employee') $reqs = array_values(array_filter($reqs, fn($r) => ($r['owner'] ?? '') === sg_me()['id']));
  $quotes = sigma_json('quotes.json');
  // CSV export
  if ($act === 'csv' && (($_GET['k'] ?? 'requests') === 'visits' ? can('rep') : can('req'))) {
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
  $won = array_sum(array_map(fn($r) => in_array($r['status'], SIGMA_ST_WON, true) ? $r['value'] : 0, $reqs));
  // payments
  $pay = pay_rows($reqs, $quotes, $today); $lateC = pay_late_clients($pay);
  $sumSt = function ($s) use ($pay) { return array_sum(array_map(fn($r) => $r['st'] === $s ? $r['amount'] : 0, $pay)); };
  $lateSum = $sumSt('late'); $soonSum = $sumSt('soon');
  $paidMonth = array_sum(array_map(fn($r) => $r['paid'] !== '' && substr($r['paid'], 0, 7) === substr($today, 0, 7) ? $r['amount'] : 0, $pay));
  $noDate = count(array_filter($pay, fn($r) => $r['st'] === 'nodate'));
  // companies and documents that expire within 30 days
  $cos = sigma_json('companies.json'); $in30 = date('Y-m-d', strtotime('+30 days')); $expiring = [];
  foreach ($cos as $cid => $c) foreach ($c['files'] as $f) if (!empty($f['exp']) && $f['exp'] <= $in30) $expiring[] = ['c' => $cid, 'co' => $c['name'], 'title' => $f['title'], 'exp' => $f['exp']];
  usort($expiring, fn($a, $b) => strcmp($a['exp'], $b['exp']));
  // visitor places
  $geoCount = function ($from) use ($visits) {
    $o = ['n' => 0, 'known' => 0, 'sa' => 0, 'rg' => [], 'ct' => [], 'cc' => [], 'dev' => [], 'page' => [], 'u' => [], 'bot' => 0];
    static $vb = null; $vb = $vb ?? vis_bots($visits); // visitors with more than 20 page views a day are left out as automated (final design file)
    foreach ($visits as $v) {
      if (substr($v['ts'], 0, 10) < $from) continue;
      if (vis_is_bot($v, $vb)) { $o['bot']++; continue; }
      $o['n']++; $o['u'][$v['v']] = 1; $d = ($v['dev'] ?? '') ?: '—'; $o['dev'][$d] = ($o['dev'][$d] ?? 0) + 1;
      $pg = ($v['page'] ?? '/') ?: '/'; $o['page'][$pg] = ($o['page'][$pg] ?? 0) + 1;
      if (!array_key_exists('cc', $v)) continue;
      $o['known']++; $cc = $v['cc']; $o['cc'][$cc] = ($o['cc'][$cc] ?? 0) + 1;
      if ($cc === 'SA') { $o['sa']++; $o['rg'][$v['rg']] = ($o['rg'][$v['rg']] ?? 0) + 1; $o['ct'][$v['ct']] = ($o['ct'][$v['ct']] ?? 0) + 1; }
    }
    foreach (['rg', 'ct', 'cc', 'dev', 'page'] as $k) arsort($o[$k]);
    return $o;
  };
}
// page chrome
$page = isset($_GET['q']) ? 'req' : (isset($_GET['rates']) ? 'rates' : preg_replace('/[^a-z]/', '', $_GET['p'] ?? 'home'));
$NAV = [ // key => [label, icon, required permission, group]; groups follow Ahmed's seven sections (20 Dec 2026)
  'home' => ['الرئيسية', 'M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z', 'home', 'الرئيسية'],
  'req' => ['الطلبات وعروض الأسعار', 'M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6', 'req', 'العمل'],
  'task' => ['التوجيهات والمتابعة', 'M9 6h11M9 12h11M9 18h11M4 6l1 1 2-2M4 12l1 1 2-2M4 18l1 1 2-2', 'any', 'العمل'],
  'board' => ['لوحة العمل', 'M4 4h5v16H4zM10 4h5v10h-5zM16 4h4v13h-4z', 'req', 'العمل'],
  'ctr' => ['العقود', 'M6 3h9l4 4v14H6zM9 12h7M9 16h5M14 3v4h4', 'ctr', 'العمل'],
  'eq' => ['المعدات والأطقم', 'M3 17h18M5 17l2-6h8l3 3v3M7 18.5a1.5 1.5 0 1 0 0-.01M17 18.5a1.5 1.5 0 1 0 0-.01', 'eq', 'التشغيل'],
  'idle' => ['المعدات الفاضية', 'M4 7h16v10H4zM8 11h8M12 7V4', 'eq', 'التشغيل'],
  'meter' => ['العدادات وتغيير الزيت', 'M12 13l3-3M5 18a8 8 0 1 1 14 0z', 'eq', 'التشغيل'],
  'docs' => ['الأوراق الرسمية', 'M6 3h9l4 4v14H6zM9 14l2 2 4-4', 'docs', 'التشغيل'],
  'cal' => ['تقويم التوفر', 'M4 5h16v16H4zM4 10h16M9 3v4M15 3v4', 'eq', 'التشغيل'],
  'ts' => ['التايم شيت', 'M12 7v5l3 2M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'ts', 'التشغيل'],
  'drv' => ['السائقون والمشغلون', 'M12 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM5 20c1-4 4-6 7-6s6 2 7 6', 'eq', 'التشغيل'],
  'sales' => ['المبيعات', 'M12 3v18M16 7.5c0-1.5-1.8-2.5-4-2.5s-4 1-4 2.5 1.8 2.3 4 2.5 4 1 4 2.5-1.8 2.5-4 2.5-4-1-4-2.5', 'money', 'المبيعات'],
  'money' => ['كل الحسابات', 'M3 6h18v12H3zM12 9v6M9.5 10.5c0-1 1-1.5 2.5-1.5s2.5.6 2.5 1.5-1 1.3-2.5 1.5-2.5.5-2.5 1.5 1 1.5 2.5 1.5 2.5-.5 2.5-1.5', 'money', 'الحسابات'],
  'pay' => ['الدفعات والمتأخرات', 'M3 6h18v12H3zM3 10h18M7 15h3', 'pay', 'الحسابات'],
  'inv' => ['الفواتير الشهرية', 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6M9 16h3', 'inv', 'الحسابات'],
  'fin' => ['الملخص المالي', 'M4 20h16M6 16V10M11 16V6M16 16v-4', 'money', 'الحسابات'],
  'lg' => ['الفواتير والسندات', 'M12 8v4l2 2M4 12a8 8 0 1 0 2.3-5.6M4 4v3h3', 'money', 'الحسابات'],
  'qa' => ['ربط قيود', 'M4 12h6M14 12h6M10 9l-3 3 3 3M14 15l3-3-3-3', 'admin', 'الحسابات'],
  'led' => ['الحسابات والعهد', 'M4 7h16v12H4zM4 11h16M15 15h2M7 4h10', 'money', 'الحسابات'],
  'cl' => ['العملاء والتحقق', 'M4 20V9l8-5 8 5v11M9 20v-5h6v5M15 11l-3 3-2-2', 'co', 'العملاء والفريق'],
  'co' => ['الشركات المعتمدة', 'M4 21V5l8-3 8 3v16M9 21v-4h6v4M8 8h2M14 8h2M8 12h2M14 12h2', 'co', 'العملاء والفريق'],
  'emp' => ['الموظفون والعمولة', 'M9 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM3 20c.7-3.5 3-5 6-5s5.3 1.5 6 5M16 11h5M18.5 8.5v5', 'emp', 'العملاء والفريق'],
  'rep' => ['تقارير التحصيل', 'M6 3h9l4 4v14H6zM9 17v-3M12 17v-6M15 17v-4', 'money', 'التقارير'],
  'yc' => ['إقفال السنة', 'M4 5h16v16H4zM4 10h16M9 3v4M15 3v4M9 15l2 2 4-4', 'admin', 'التقارير'],
  'vis' => ['الزوار ومناطقهم', 'M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21zM12 12a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z', 'rep', 'التقارير'],
  'rates' => ['الأسعار والشروط', 'M20 12l-8 8-9-9V3h8zM7.5 7.5h.01', 'set', 'الإعدادات'],
  'stamp' => ['بيانات الشركة والختم والتوقيع', 'M8 3h8v6l3 3v3H5v-3l3-3zM5 19h14', 'admin', 'الإعدادات'],
  'usr' => ['المستخدمون والصلاحيات', 'M12 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM5 20c1-4 4-6 7-6s6 2 7 6M19 8v4M17 10h4', 'usr', 'الإعدادات'],
  'log' => ['سجل النشاط', 'M4 6h16M4 12h16M4 18h10', 'usr', 'الإعدادات'],
  'acc' => ['الدخول والأمان', 'M6 11V8a6 6 0 0 1 12 0v3M5 11h14v10H5zM12 15v2', 'admin', 'الإعدادات'],
  'notif' => ['إشعاراتي', 'M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 20a2 2 0 0 0 4 0', 'any', ''],
  'find' => ['البحث', 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-5-5', 'any', ''],
  'credits' => ['حقوق التصميم', 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM15 9.5a3.5 3.5 0 1 0 0 5', 'any', '']];
// hide pages that are not built yet, and pages the user may not see (the server refuses them too)
foreach ($NAV as $k => $n) if (!in_array($k, ['home', 'req', 'pay', 'co', 'vis', 'rates', 'acc', 'find'], true) && !is_file(__DIR__ . "/mod/$k.page.php")) unset($NAV[$k]);
function sg_page_ok($perm) {
  if ($perm === 'admin') return sg_is_admin();
  if ($perm === 'money') return sg_sees_money();
  if ($perm === 'any') return true;
  if ($perm === 'home') return can('req') || can('pay');
  foreach (explode('|', $perm) as $p) if (can($p)) return true;
  return false;
}
if ($auth) {
  foreach ($NAV as $k => $n) if (!sg_page_ok($n[2])) unset($NAV[$k]);
  if (!isset($NAV[$page]) && $NAV) { if ($page !== 'home') { sg_audit('رفض صلاحية', 'صفحة ' . $page); } $page = array_key_first($NAV); }
}
if (!isset($NAV[$page])) $page = $NAV ? array_key_first($NAV) : 'home';
function ico($d, $s = 20) { return '<svg width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"/></svg>'; }
function money($v) { return '<span class="num">' . number_format((float)$v, 2) . '</span>'; }
function ard($d, $t = false) { if (!$d) return '—'; $ts = strtotime($d); if (!$ts) return e($d); $M = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر']; return '<span class="dt">' . date('j', $ts) . ' ' . $M[date('n', $ts) - 1] . ' ' . date('Y', $ts) . ($t ? ' · <span class="num">' . date('H:i', $ts) . '</span>' : '') . '</span>'; }
function barlist($arr, $label, $total, $max = 8, $empty = 'لا توجد بيانات بعد.') {
  if (!$arr) return '<p class="mu">' . $empty . '</p>';
  $o = '<div class="bl">'; $top = max(1, max($arr));
  foreach (array_slice($arr, 0, $max, true) as $k => $v) $o .= '<div class="bl-r"><span class="bl-n">' . e($label($k)) . '</span><span class="bl-t"><i style="width:' . round($v / $top * 100) . '%"></i></span><b class="num">' . $v . '</b><small class="num mu">' . ($total ? round($v / $total * 100) : 0) . '%</small></div>';
  return $o . '</div>';
}
const PAY_LABEL = ['late' => ['متأخرة', 'dg'], 'soon' => ['خلال 7 أيام', 'wr'], 'later' => ['قادمة', 'nt'], 'nodate' => ['بدون موعد', 'nt'], 'paid' => ['مدفوعة', 'ok']];
const DEV_AR = ['mobile' => 'جوال', 'desktop' => 'كمبيوتر', 'tablet' => 'تابلت', '—' => 'غير معروف'];
// Every date the page shows reads with the month's Arabic name (Ahmed, 20 Dec 2026: «اي تاريخ الشهر يكتب شهر مثال اكتوبر نوفمبر»).
// Display only: text between tags is rewritten (2026-12-16 → 16 ديسمبر 2026, 2026-12 → ديسمبر 2026); form values, links, scripts and stored dates are not touched.
function sg_ar_dates($html) {
  $M = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
  $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE); $skip = '';
  foreach ($parts as $i => $p) {
    if ($i % 2) { if ($skip === '' && preg_match('/^<(script|style|textarea)\b/i', $p, $m)) $skip = strtolower($m[1]); elseif ($skip !== '' && preg_match('/^<\/' . $skip . '\b/i', $p)) $skip = ''; continue; }
    if ($skip !== '' || !preg_match('/\d{4}-\d{2}/', $p)) continue;
    $p = preg_replace_callback('/(?<![\w\-\/.])(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}:\d{2})(?::\d{2})?)?(?![\w\-\/])/u', function ($m) use ($M) { $mo = (int)$m[2]; $d = (int)$m[3]; if ($mo < 1 || $mo > 12 || $d < 1 || $d > 31) return $m[0]; return $d . ' ' . $M[$mo - 1] . ' ' . $m[1] . (!empty($m[4]) ? ' · ' . $m[4] : ''); }, $p);
    $p = preg_replace_callback('/(?<![\w\-\/.])(\d{4})-(\d{2})(?![\w\-\/])/u', function ($m) use ($M) { $mo = (int)$m[2]; return $mo >= 1 && $mo <= 12 && $m[1] >= 2000 && $m[1] <= 2100 ? $M[$mo - 1] . ' ' . $m[1] : $m[0]; }, $p);
    $parts[$i] = $p;
  }
  return implode('', $parts);
}
// the riyal sign beside each money tile's number (Ahmed, 20 Dec 2026: «اضف علامه الريال جنب المبلغ»): a tile whose note starts with «ريال»
function sg_kpi_rs($html) {
  return preg_replace_callback('~(<(?:div|a)\s[^>]*class="kpi\b[^"]*"[^>]*>\s*<span>[^<]*</span>\s*)<b([^>]*)>((?:(?!</b>|</div>|</a>).)*)</b>(\s*)<small>ريال(?:\s*·\s*)?~su', function ($m) {
    $cls = preg_match('/class="([^"]*)"/', $m[2], $c) ? str_replace($c[0], 'class="' . $c[1] . ' rsx"', $m[2]) : $m[2] . ' class="rsx"';
    return $m[1] . '<b' . $cls . ' title="ريال سعودي">' . $m[3] . '</b>' . $m[4] . '<small>'; }, $html) ?? $html;
}
// «مدير» sees the money pages but only the main admin changes money: post forms whose action they may not take are left out of the page
$sgRoForms = function ($h) { if (!sg_sees_money() || sg_is_admin()) return $h;
  return preg_replace_callback('~<form\b[^>]*method="post"[^>]*>.*?</form>~is', function ($m) { return preg_match('~name="act" value="([a-z0-9_]+)"~i', $m[0], $a) && !sg_can_act($a[1], $GLOBALS['SG_EXTRA_ACTS'] ?? []) ? '' : $m[0]; }, $h) ?? $h; };
$sgI18n = function ($h) use ($sgLang) { if ($sgLang !== 'en' || empty($_SESSION['ok'])) return $h; /* the sign-in page stays Arabic */ static $D = null; $D ??= require __DIR__ . '/i18n-en.php';
  global $page; $map = $D['frame'] + (in_array($page ?? '', ['home', 'eq', 'credits'], true) ? $D['page'] : []);
  $h = preg_replace(array_keys($D['re']), array_values($D['re']), $h) ?? $h;
  // text the page's own scripts write later (chart captions, counts) gets the same words in the browser
  $js = '<script>(()=>{const M=' . json_encode(array_filter($map, fn($k) => !str_contains($k, '<') && !str_contains($k, "'"), ARRAY_FILTER_USE_KEY), JSON_UNESCAPED_UNICODE) . ',K=Object.keys(M).sort((a,b)=>b.length-a.length),U={"حركة":"entries","عميل":"clients","سند":"receipts","يوم":"days","ريال":"SAR","فاتورة":"invoices","بند":"items","معدة":"machines"};'
   . 'const tr=t=>{if(!/[\u0600-\u06FF]/.test(t))return t;for(const k of K)if(t.includes(k))t=t.split(k).join(M[k]);return t.replace(/([\d][\d,.]*) (حركة|عميل|سند|يوم|ريال|فاتورة|بند|معدة)/g,(m,n,u)=>n+" "+U[u]).replace(/(^|[ ·(])(ريال)(?=$|[ ·)])/g,(m,a)=>a+"SAR")};'
   . 'const run=r=>{const w=document.createTreeWalker(r,NodeFilter.SHOW_TEXT);let n;while(n=w.nextNode()){const v=tr(n.nodeValue);if(v!==n.nodeValue)n.nodeValue=v}r.querySelectorAll&&r.querySelectorAll("[title],[placeholder],[aria-label]").forEach(e=>["title","placeholder","aria-label"].forEach(a=>{const v=e.getAttribute(a);if(v){const x=tr(v);if(x!==v)e.setAttribute(a,x)}}))};'
   . 'const go=()=>{run(document.body);new MutationObserver(ms=>ms.forEach(m=>m.addedNodes.forEach(x=>x.nodeType===1?run(x):x.nodeType===3&&(x.nodeValue=tr(x.nodeValue))))).observe(document.body,{childList:true,subtree:true,characterData:false})};document.readyState==="loading"?document.addEventListener("DOMContentLoaded",go):go()})();</script>';
  $h = strtr(str_replace('<html lang="ar" dir="rtl">', '<html lang="en" dir="ltr">', $h), $map);
  $p = strrpos($h, '</body>'); return $p === false ? $h . $js : substr($h, 0, $p) . $js . substr($h, $p); };
ob_start(fn($h) => $sgI18n(sg_ar_dates(sg_kpi_rs($sgRoForms($h)))));
?><!DOCTYPE html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="color-scheme" content="light dark"><link rel="manifest" href="manifest.webmanifest"><meta name="theme-color" content="#0f2340"><link rel="apple-touch-icon" href="../icons/admin-apple-180.png"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="لوحة سجما"><meta name="apple-mobile-web-app-status-bar-style" content="default"><script>(()=>{let t=null;try{t=localStorage.getItem("sg-theme")}catch(e){}if(t!=="light"&&t!=="dark")t=window.matchMedia&&matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";document.documentElement.dataset.theme=t})()</script>
<title><?= $auth ? e($NAV[$page][0] ?? '') . ' | ' : '' ?>لوحة سجما</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@400;500;600;700&family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=IBM+Plex+Sans:wght@500;600&family=Inter:wght@500;600;700&family=Noto+Naskh+Arabic:wght@600;700&family=Outfit:wght@500;800&display=swap" rel="stylesheet">
<style>
:root{--bg:#eef1f6;--side:#0f2340;--side-act:#1c3560;--side-ln:#26406a;--side-tx:#dbe3ef;--side-mu:#93a3bd;--navy:#13294b;--navy2:#1d3a66;--sf:#fff;--sf2:#f8fafc;--ln:#e3e7ee;--ln-s:#edf1f6;--ln2:#cbd3de;--ink:#141517;--ink2:#334155;--mu:#64748b;--brand:#ee7b30;--pr:#c2541a;--prh:#a8471a;--prs:#fff4ec;--chip:#e9edf3;--dg:#b42318;--dgs:#fdecea;--ok:#1f7a4a;--oks:#e6f4ec;--wrs:#fbf1de;--wr:#8a5a00;--r:14px;--sh:0 1px 2px #0f1b2d0a}
*{box-sizing:border-box}html,body{margin:0}body{font:14.5px/1.6 "IBM Plex Sans Arabic",Tahoma,sans-serif;color:var(--ink);background:var(--bg);-webkit-font-smoothing:antialiased}
.num,.en{font-family:"Inter","IBM Plex Sans","IBM Plex Sans Arabic",sans-serif;direction:ltr;unicode-bidi:isolate;font-variant-numeric:tabular-nums;font-feature-settings:"tnum","cv11"}
h1{font:700 28px/1.35 "Noto Naskh Arabic","IBM Plex Sans Arabic",serif;margin:0;color:var(--ink)}
h2,h3{font-family:"IBM Plex Sans Arabic",sans-serif;font-weight:600;margin:0;color:var(--ink)}
a{color:var(--pr);text-underline-offset:3px}.mu{color:var(--mu)}small{font-size:12.5px}b{font-weight:600}
:focus-visible{outline:2px solid var(--brand);outline-offset:2px}
/* shell */
.app{display:grid;grid-template-columns:256px minmax(0,1fr);min-height:100vh}
.side{background:var(--side);color:var(--side-tx);display:flex;flex-direction:column;position:sticky;top:0;height:100vh;overflow-y:auto;padding:20px 14px 16px}
.brand{display:flex;align-items:center;gap:12px;padding:4px 6px 18px;margin-bottom:8px;border-bottom:1px solid var(--side-ln)}
.brand img{height:40px;width:auto;background:#fff;border-radius:8px;padding:4px 6px}.brand b{display:block;color:#fff;font-size:14.5px;line-height:1.3}.brand small{color:var(--side-mu);font-size:12px}
.nav-h{color:var(--side-mu);font-size:11.5px;letter-spacing:.3px;margin:16px 12px 6px}
.nav a{display:flex;align-items:center;gap:10px;color:var(--side-tx);text-decoration:none;padding:9px 12px;border-radius:8px;margin-bottom:2px;font-size:14px}
.nav a svg{opacity:.75;flex:none}.nav a:hover{background:#1a3157;color:#fff}.nav a[aria-current]{background:var(--side-act);color:#fff;font-weight:600;box-shadow:inset -3px 0 0 var(--brand)}.nav a[aria-current] svg{opacity:1;color:var(--brand)}
.nav a .cnt{margin-inline-start:auto;background:var(--dg);color:#fff;font:600 11.5px/1.6 "IBM Plex Sans";border-radius:999px;padding:0 7px;min-width:20px;text-align:center}.nav a .cnt.wr{background:#b7791f}
.side-f{margin-top:auto;border-top:1px solid var(--side-ln);padding:14px 6px 0;display:grid;gap:12px}
.who{display:flex;align-items:center;gap:10px;font-size:12px;color:var(--side-mu);min-width:0}.who .av{width:32px;height:32px;border-radius:50%;background:var(--side-act);color:#fff;display:grid;place-items:center;font:600 13px "IBM Plex Sans";flex:none;text-transform:uppercase}
.who span{min-width:0}.who b{display:block;color:var(--side-tx);font-weight:500;font-size:12.5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.side-f form button{width:100%;background:transparent;border:1px solid var(--side-ln);color:var(--side-tx);min-height:38px;font-size:13.5px}.side-f form button:hover{background:#16253b;border-color:#3a4c66}
.made{display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:12px;color:var(--side-mu)}
.wkd{display:inline-flex;align-items:center;text-decoration:none;padding:5px 10px;border:1px solid #ffffff26;border-radius:6px;background:#ffffff0d}.wkd:hover{border-color:var(--brand)}
.wkd-mark{display:inline-flex;align-items:baseline;gap:4px;line-height:1;direction:ltr;color:#fff}.wkd-mark b{font:800 14px Outfit,sans-serif;letter-spacing:.06em}.wkd-mark i{font:500 10px Outfit,sans-serif;font-style:normal;letter-spacing:.28em;color:var(--brand)}
.main{min-width:0}
.top{display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap;padding:30px 40px 0;max-width:1400px}
.top .tt{margin-inline-end:auto;min-width:0}.top .tt p{margin:6px 0 0;color:var(--mu);font-size:14px;max-width:760px}
.crumb{display:inline-flex;align-items:center;gap:6px;font-size:13px;color:var(--mu);text-decoration:none;margin-bottom:6px}.crumb:hover{color:var(--ink)}
.body{padding:22px 40px 56px;display:grid;gap:20px;max-width:1400px}
/* parts */
.card{background:var(--sf);border:1px solid var(--ln);border-radius:var(--r);padding:18px 20px;box-shadow:var(--sh);min-width:0}
.card>h2{font-size:15.5px;display:flex;align-items:center;gap:10px;margin:-18px -20px 16px;padding:14px 20px;border-bottom:1px solid var(--ln)}
.card>h2 .mu,.card>h2>a{font:400 13px "IBM Plex Sans Arabic";margin-inline-start:auto;color:var(--mu);text-decoration:none}.card>h2>a:hover{color:var(--pr)}
.card>.tbl{margin:-16px -20px -18px;border:0;border-radius:0 0 var(--r) var(--r);box-shadow:none}.card>.tbl:not(:last-child){margin-bottom:16px;border-bottom:1px solid var(--ln)}
.card>h2+.tbl{margin-top:-16px}.card>.tabs+.tbl,.card>p+.tbl{margin-top:0}
.sub{font-size:14px;color:var(--ink2);margin:20px 0 10px;padding-top:16px;border-top:1px solid var(--ln)}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px}
.kpi{display:flex;flex-direction:column;gap:2px;background:var(--sf);border:1px solid var(--ln);border-radius:var(--r);padding:16px 18px;box-shadow:var(--sh);text-decoration:none;color:inherit;position:relative}
a.kpi:hover{border-color:var(--ln2)}
.kpi>span{color:var(--mu);font-size:13px;display:flex;align-items:center;gap:8px}.kpi>span::before{content:"";width:8px;height:8px;border-radius:50%;background:var(--ln2);flex:none}
.kpi b{font:600 28px/1.25 "IBM Plex Sans";direction:ltr;text-align:right;margin-top:4px;color:var(--ink)}.kpi b.t{font:600 19px/1.5 "IBM Plex Sans Arabic";direction:rtl}
.kpi small{color:var(--mu)}
.kpi.dg span::before{background:var(--dg)}.kpi.dg b{color:var(--dg)}.kpi.wr span::before{background:#d99a1f}.kpi.wr b{color:var(--wr)}.kpi.ok span::before{background:var(--ok)}.kpi.ok b{color:var(--ok)}.kpi.pr span::before{background:var(--brand)}
.bento{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));grid-auto-flow:dense;gap:14px;margin-bottom:20px}
.tile{grid-column:span 3;display:flex;flex-direction:column;gap:4px;background:var(--sf);border:1px solid var(--ln);border-radius:var(--r);padding:16px 18px;box-shadow:var(--sh);text-decoration:none;color:inherit;min-width:0}
a.tile:hover{border-color:var(--ln2)}a.tile:focus-visible{outline:3px solid #fbe0cd;border-color:var(--pr)}
.tile .tl{color:var(--ink2);font-size:13.5px;font-weight:500;display:flex;align-items:center;gap:8px}.tile .tl::before{content:"";width:8px;height:8px;border-radius:50%;background:var(--ln2);flex:none}
.tile>b{font:600 30px/1.25 "IBM Plex Sans";color:var(--ink);margin-top:2px}.tile>b i{font:500 14px "IBM Plex Sans Arabic";font-style:normal;color:var(--mu)}.tile small{color:var(--mu);margin-top:auto}
.tile.dg .tl::before{background:var(--dg)}.tile.dg>b{color:var(--dg)}.tile.wr .tl::before{background:#d99a1f}.tile.wr>b{color:var(--wr)}.tile.ok .tl::before{background:var(--ok)}.tile.ok>b{color:var(--ok)}
.t-hero{grid-row:span 2;background:var(--side);border-color:var(--side);color:#fff}.t-hero .tl{color:var(--side-tx)}.t-hero .tl::before{background:var(--brand)}.t-hero>b{font-size:56px;color:#fff;margin:auto 0 0}.t-hero small{color:var(--side-tx);margin-top:6px}a.t-hero:hover{border-color:var(--brand)}
.t-w{grid-column:span 5}.t-w2{grid-column:span 4}.t-chart{grid-column:span 8}.t-side{grid-column:span 4}.t-al{grid-column:span 5}.t-last{grid-column:span 7}
.tile>h2{font:600 15px "IBM Plex Sans Arabic";margin:0 0 8px;display:flex;align-items:baseline;gap:8px;flex-wrap:wrap}.tile>h2 .mu,.tile>h2>a{font:400 13px "IBM Plex Sans Arabic";margin-inline-start:auto;color:var(--mu);text-decoration:none}.tile>h2>a:hover{color:var(--pr)}
.ch{width:100%;height:auto;direction:ltr}.ch .b{fill:#f3b78f}.ch .b-now{fill:var(--brand)}.ch g:hover .b{fill:var(--pr)}.ch .ax{stroke:var(--ln2)}.ch text{font:500 11px "IBM Plex Sans";fill:var(--mu);text-anchor:middle}.ch text.v{fill:var(--ink);font-weight:600}
.hb{list-style:none;margin:0;padding:0;display:grid;gap:10px}.hb li{display:grid;grid-template-columns:1fr auto;gap:4px 10px;font-size:13.5px}.hb li i{grid-column:1/-1;height:8px;border-radius:4px;background:var(--brand);min-width:4px}
.tile .more{margin-top:auto;padding-top:10px;font-size:13px;color:var(--pr);text-decoration:none}.tile .more:hover{text-decoration:underline}
.al+.al{border-top:1px solid var(--ln-s);margin-top:10px;padding-top:10px}.al h3{font:600 13.5px "IBM Plex Sans Arabic";margin:0 0 6px;color:var(--ink2)}.al h3 .num{background:var(--chip);border-radius:999px;padding:0 8px;font-size:12px;margin-inline-start:4px}.al p{margin:0;font-size:13px}
.al ul,.lr{list-style:none;margin:0;padding:0}.al li a,.lr li a{display:flex;align-items:center;gap:10px;padding:7px 4px;border-radius:8px;color:inherit;text-decoration:none;min-height:40px}.al li a:hover,.lr li a:hover{background:var(--sf2)}
.al .dot{width:8px;height:8px;border-radius:50%;flex:none;background:#d99a1f}.al .dot.dg{background:var(--dg)}.al .x{flex:1;min-width:0;font-size:13.5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.al .w{font-size:12.5px;color:var(--wr);white-space:nowrap}.al .w.dg{color:var(--dg)}
.lr li+li{border-top:1px solid var(--ln-s)}.lr .x{flex:1;min-width:0;display:flex;flex-direction:column}.lr .x b{font-size:14px}.lr .x span{font-size:12.5px;color:var(--mu);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.lr .w{font-size:12.5px;color:var(--mu);white-space:nowrap;min-width:92px;text-align:left}
@media(max-width:1100px){.bento{grid-template-columns:repeat(6,minmax(0,1fr))}.tile,.t-w,.t-w2{grid-column:span 3}.t-hero{grid-column:span 6;grid-row:auto}.t-hero>b{font-size:44px}.t-chart,.t-side,.t-al,.t-last{grid-column:span 6}}
@media(max-width:600px){.bento{grid-template-columns:1fr}.tile,.t-w,.t-w2,.t-hero,.t-chart,.t-side,.t-al,.t-last{grid-column:auto}.lr .w{display:none}}
.crx-f{background:#fff8dc!important;border-color:#c9a227!important}
.hmoney .kpis{margin:14px 0 18px}.hmoney .hm3{font-size:15px;margin:0 0 10px}.hmoney .hm3 .mu{font-weight:400;font-size:13px}.hmoney .btn.sm{margin-top:8px}
.hm-f{display:flex;flex-wrap:wrap;gap:10px 14px;align-items:flex-end;margin-top:6px}.hm-f label{display:flex;flex-direction:column;gap:4px;font-size:12.5px;color:var(--mu)}.hm-f select,.hm-f input{font:inherit;font-size:14px;padding:7px 10px;border:1px solid var(--ln2);border-radius:10px;background:var(--sf);color:var(--ink);min-width:150px}.hm-s input{min-width:220px}.sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
.hm-ch{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-bottom:18px}.hm-ch figure{margin:0;border:1px solid var(--ln);border-radius:12px;padding:12px 14px;background:var(--sf2)}.hm-ch figcaption{font-size:13.5px;font-weight:600;margin-bottom:8px}.hm-ch figcaption .mu{font-weight:400;font-size:12px}
.hm-d{display:flex;align-items:center;gap:14px}.hm-d .dn{width:130px;flex:none}.dn .s-ok{stroke:var(--ok)}.dn .s-wr{stroke:#e0a83a}.dn .s-dg{stroke:var(--dg)}.dn .dv{font:700 20px "IBM Plex Sans";text-anchor:middle;fill:var(--ink)}.dn .dl{font-size:11px;text-anchor:middle;fill:var(--mu)}
.hm-d .lg{list-style:none;margin:0;padding:0;font-size:12.5px;display:grid;gap:6px}.hm-d .lg i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-inline-end:6px;vertical-align:middle}.lg i.s-ok{background:var(--ok)}.lg i.s-wr{background:#e0a83a}.lg i.s-dg{background:var(--dg)}.hm-d .lg b{display:block;font-size:13px}
.ch .b-dg{fill:#e07a6e}.ch g.ck{cursor:pointer}.ch g.ck.on .b-dg,.ch g.ck:hover .b-dg{fill:var(--dg)}.ch g.ck:hover .b{fill:#e8b4ad}
.lnk{background:none;border:0;padding:0 4px;color:var(--pr);font:inherit;font-size:12px;cursor:pointer}.lnk:hover{text-decoration:underline}
@media(max-width:900px){.hm-ch{grid-template-columns:minmax(0,1fr)}}
/* Ahmed's design (20 Dec 2026): navy, Power BI-like bento, Sigma orange for what matters most, red for late, green for collected. No motion. */
.nav .ng{margin-top:4px}.ngh{display:flex;align-items:center;gap:10px;width:100%;background:transparent;border:0;color:var(--side-tx);padding:9px 12px;border-radius:8px;font:500 14px "IBM Plex Sans Arabic";cursor:pointer;min-height:0;text-align:start}
.ngh:hover{background:#1a3157;color:#fff}.ngh svg{opacity:.8;flex:none}.ngh i{margin-inline-start:auto;width:7px;height:7px;border-inline-end:1.5px solid currentColor;border-bottom:1.5px solid currentColor;transform:rotate(45deg);opacity:.6}
.ng .nsr{display:flex;align-items:center}.ng .nsr>a:first-child{flex:1;min-width:0}.ng .nsp{flex:none;width:30px;height:30px;display:inline-flex;align-items:center;justify-content:center;border-radius:8px;font-size:20px;line-height:1;color:var(--side-tx);text-decoration:none;padding:0!important}.ng .nsp:hover{background:#1a3157;color:#fff}
.ng .ns{display:none;padding:2px 0 6px;margin-inline-start:14px;border-inline-start:1px solid var(--side-ln)}.ng .ns a{font-size:13.5px;padding:7px 12px}
.ng.on .ns{display:block}.ng.on>.ngh,.ng:hover>.ngh{color:#fff}.ng.on>.ngh i{transform:rotate(225deg)}.ng.cur>.ngh{font-weight:600}
.gbar{display:flex;align-items:center;gap:12px;padding:12px 40px;background:var(--sf);border-bottom:1px solid var(--ln);position:sticky;top:0;z-index:5}
.gs{flex:1;max-width:620px}.gs label{display:flex;align-items:center;gap:8px;border:1px solid var(--ln2);border-radius:10px;padding:0 12px;background:var(--sf2);color:var(--mu)}
.gs input{border:0;background:transparent;font:inherit;flex:1;min-height:38px;padding:0;outline:0;color:var(--ink)}.gs label:focus-within{border-color:var(--navy2);box-shadow:0 0 0 3px #1d3a6626}
.bell{position:relative;display:grid;place-items:center;width:40px;height:40px;border-radius:10px;color:var(--navy);border:1px solid var(--ln);background:var(--sf)}.bell:hover{border-color:var(--ln2)}
.bellw{position:relative}.bellw>summary{list-style:none;cursor:pointer}.bellw>summary::-webkit-details-marker{display:none}
.bellm{position:absolute;top:46px;inset-inline-end:0;width:min(360px,88vw);background:var(--sf);border:1px solid var(--ln);border-radius:14px;box-shadow:0 12px 32px rgba(14,27,42,.16);z-index:60;overflow:hidden}
.bellh{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:10px 14px;border-bottom:1px solid var(--ln)}.bellh form{margin:0}.bell0{margin:0;padding:14px}
.belll{list-style:none;margin:0;padding:0;max-height:360px;overflow:auto}.belll li+li{border-top:1px solid var(--ln)}.belll a{display:flex;flex-direction:column;gap:2px;padding:10px 14px;color:inherit;text-decoration:none}.belll a:hover{background:var(--sf2)}
.belll small{color:var(--mu);font-size:12px}.belll b{font-weight:500}.belll li.un b{font-weight:700}.belll li.un{background:color-mix(in srgb,var(--brand) 7%,transparent)}.belll span{font-size:13px;color:var(--mu)}
.bellf{display:flex;justify-content:space-between;gap:8px;padding:10px 14px;border-top:1px solid var(--ln);font-size:13px}
.bell b{position:absolute;top:-6px;inset-inline-end:-6px;background:var(--brand);color:#fff;font:600 11px/18px "IBM Plex Sans";min-width:18px;height:18px;border-radius:9px;padding:0 5px;text-align:center}.bell.dg b{background:var(--dg)}
.fab{position:fixed;bottom:22px;inset-inline-start:22px;z-index:20}.fab summary{list-style:none;display:flex;align-items:center;gap:8px;background:var(--brand);color:#fff;padding:12px 18px;border-radius:999px;font-weight:600;cursor:pointer;box-shadow:0 4px 14px #0f234033}
.fab summary::-webkit-details-marker{display:none}.fab[open] summary{background:var(--navy)}.fabm{position:absolute;bottom:56px;inset-inline-start:0;background:var(--sf);border:1px solid var(--ln);border-radius:12px;box-shadow:0 8px 24px #0f234026;min-width:230px;padding:6px}
.fabm a{display:block;padding:10px 12px;border-radius:8px;color:var(--ink);text-decoration:none}.fabm a:hover{background:var(--sf2);color:var(--navy)}
.card>h2,.tile>h2{color:var(--navy)}.kpi,.tile{border-top:3px solid var(--navy)}.kpi.ok,.tile.ok{border-top-color:var(--ok)}.kpi.dg,.tile.dg{border-top-color:var(--dg)}.kpi.wr,.tile.wr,.kpi.pr,.t-hero{border-top-color:var(--brand)}
.ldt{margin:0 0 6px}.ldt .kpi b{font-size:24px}.ldt .kpi small{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:4px}.ldt .kpi.on{outline:2px solid var(--brand);outline-offset:2px}
input[type=date]{direction:ltr;text-align:right}
.kpi.wr b,.tile.wr>b{color:var(--pr)}.kpi.wr span::before,.tile.wr .tl::before{background:var(--brand)}
.att{border-top:3px solid var(--brand)}.att .todo{margin-bottom:0}.att>h2{background:var(--prs);border-radius:var(--r) var(--r) 0 0}.att .todo li.more{display:none}.att.all .todo li.more{display:flex}
.bd{display:grid;grid-template-columns:repeat(6,minmax(200px,1fr));gap:12px;overflow-x:auto;align-items:start}.bdc{background:#e6ebf3;border-radius:12px;padding:10px;min-height:200px;border:2px solid transparent}.bdc.ov{border-color:var(--brand);background:var(--prs)}
.bdc>h2{font-size:14.5px;color:var(--navy);margin:2px 4px 10px;display:flex;align-items:center;gap:6px;flex-wrap:wrap}.bdc>h2 .num{background:var(--navy);color:#fff;border-radius:99px;padding:0 8px;font-size:12px}.bdc>h2 small{margin-inline-start:auto;color:var(--mu);font-weight:500}
.bdl{display:grid;gap:8px}.bdk{background:var(--sf);border:1px solid var(--ln);border-radius:10px;padding:10px 12px;display:grid;gap:4px;font-size:13px;cursor:grab}.bdk.dg{opacity:.5}.bdk a{text-decoration:none;color:var(--ink)}.bdk a b{font-size:14px}
.bdm{display:flex;align-items:center;gap:6px;flex-wrap:wrap}.bdm .w{margin-inline-start:auto;color:var(--mu);font-size:12px}.bdm .w.dg{color:var(--dg)}.bdf{display:flex;gap:6px;margin-top:4px}.bdf select{flex:1;font:inherit;font-size:12.5px;min-height:30px}.bde{margin:6px 4px;font-size:13px}
#bdq{border:1px solid var(--ln);border-radius:14px;padding:18px 20px;max-width:420px}#bdq h2{font-size:16px;color:var(--navy);margin:0 0 8px}
.dd-h{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0 0 8px;font-size:13.5px}.dd-h .dd-s{font-size:12.5px;color:var(--mu);font-weight:400}.hm-ch figure.dd-on{grid-column:1/-1}.ch.hb text.nm{font-size:12px;fill:var(--ink2)}.ch.hb rect{transform-origin:100% 50%}.ch.hb a g{cursor:pointer}.ch.hb a:hover text.nm{fill:var(--brand)}.hm-ch figure.w2{grid-column:1/-1}.ch .b-ok{fill:#3f9a6b}.ch .hit{fill:transparent}.ch text.v{font-size:10.5px}.ch g.ck:hover .b-ok,.ch g.ck.on .b-ok{fill:#2c7a52}.ch g.ck.on .b,.ch g.ck.on .b-now{fill:var(--pr)}.ch g.ck:focus{outline:none}.ch g.ck:focus-visible rect.hit{stroke:var(--brand);stroke-width:2}
.hm-tip{position:fixed;z-index:60;background:#13294b;color:#fff;border-radius:8px;padding:8px 12px;font-size:12.5px;line-height:1.7;white-space:pre-line;pointer-events:none;box-shadow:0 6px 18px rgba(0,0,0,.18);max-width:300px;direction:rtl;font-variant-numeric:tabular-nums}
.hm-md{margin-top:12px;border-top:1px solid var(--ln);padding-top:10px}.hm-md.w2{grid-column:1/-1;border:1px solid var(--ln);border-radius:12px;padding:12px 14px;background:var(--sf2);margin-top:0}.hm-mh{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:8px}.hm-mh .btn{margin-inline-start:auto}.num.dg{color:var(--dg)}.hm-pd{display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap}.hm-pd [hidden]{display:none}.fnd .lr{margin:-6px 0}
@media(max-width:900px){.side .nav{display:block;overflow:visible}.nav .ng:hover:not(.on) .ns,.nav .ng:focus-within:not(.on) .ns{display:none}.gbar{position:static}}
@media(max-width:700px){.gbar{padding:10px 14px}.fab span{display:none}.fab summary{padding:14px}}

.qx{margin-top:14px;border-top:1px solid var(--ln);padding-top:10px}.qx>summary{cursor:pointer;font-weight:600;padding:6px 0}.qh{display:inline-block;margin-inline-start:6px;vertical-align:middle}.qh>summary{cursor:pointer;list-style:none}.qh ul{margin:8px 0 0;padding-inline-start:18px;font-size:13px;text-align:start;min-width:220px}.qh li{margin-bottom:8px}
.qcc{border:1px solid var(--ln);border-radius:12px;padding:12px;margin-top:12px}.qch{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:8px}.qch b.num{font-size:17px}.qcn{flex:1 1 260px}.qcn input{width:100%}.qch small{flex-basis:100%}.qcw{color:var(--wr,#b45309);font-weight:600}.qc select{max-width:260px}.qcs{position:sticky;bottom:0;z-index:2}
.g{display:grid;gap:20px}.g2{grid-template-columns:repeat(2,minmax(0,1fr))}.g3{grid-template-columns:repeat(3,minmax(0,1fr))}.g21{grid-template-columns:minmax(0,1.6fr) minmax(0,1fr)}
.row{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--ln-s);font-size:14px}.row:first-of-type{padding-top:0}.row:last-child{border-bottom:0;padding-bottom:0}
.row b.num{font-weight:600}
/* to-do list (as in Bolisa home) */
.todo{list-style:none;margin:-16px -20px -18px;padding:0}
.todo li{display:flex;align-items:center;gap:16px;padding:14px 20px;border-bottom:1px solid var(--ln-s);flex-wrap:wrap}.todo li:last-child{border-bottom:0}
.todo .k{flex:0 0 108px;font-size:12px;font-weight:600}.todo .k.dg{color:var(--dg)}.todo .k.wr{color:var(--wr)}.todo .k.ok{color:var(--ok)}.todo .k.pr{color:var(--pr)}
.todo .x{flex:1 1 240px;display:flex;flex-direction:column;gap:1px;min-width:0}.todo .x b{font-size:14px}.todo .x span{font-size:13px;color:var(--mu)}
.todo .w{font-size:13px;color:var(--ink2);white-space:nowrap}.todo .w.dg{color:var(--dg)}
.todo .empty{padding:28px 20px}
/* charts */
.bars{display:flex;align-items:flex-end;gap:5px;height:168px;direction:ltr;padding-top:8px;border-bottom:1px solid var(--ln)}.bars div{flex:1;background:#f3b78f;min-height:2px;border-radius:3px 3px 0 0;position:relative}.bars div:last-child{background:var(--brand)}.bars div:hover{background:var(--pr)}
.bars div:hover::after{content:attr(data-t);position:absolute;bottom:100%;left:50%;translate:-50% -6px;background:var(--ink);color:#fff;font:12px "IBM Plex Sans";padding:3px 8px;border-radius:6px;white-space:nowrap;z-index:2}
.bars-x{display:flex;justify-content:space-between;direction:ltr;font:12px "IBM Plex Sans";color:var(--mu);margin-top:6px}
.bl{display:grid;gap:11px}.bl-r{display:grid;grid-template-columns:minmax(96px,1.1fr) 2fr 40px 40px;align-items:center;gap:12px;font-size:13.5px}.bl-n{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.bl-t{height:8px;background:var(--chip);border-radius:99px;overflow:hidden}.bl-t i{display:block;height:100%;background:var(--brand);border-radius:99px}.bl-r b{text-align:left;font-weight:600}.bl-r small{text-align:left}
/* tables */
.tbl{overflow-x:auto;border:1px solid var(--ln);border-radius:var(--r);background:var(--sf);box-shadow:var(--sh)}
table{width:100%;border-collapse:separate;border-spacing:0;font-size:14px}
th,td{text-align:right;padding:13px 16px;border-bottom:1px solid var(--ln-s);vertical-align:middle}
th{background:var(--sf2);color:var(--mu);font-weight:600;font-size:12.5px;white-space:nowrap;border-bottom-color:var(--ln);padding-block:11px}
tbody tr:hover td,table tr:hover>td{background:#fbfcfd}tr:last-child>td{border-bottom:0}
td .mu,td small{font-size:12.5px}td.act{white-space:nowrap;text-align:left}td.act>*{vertical-align:middle}td.act form{display:inline}
tr.ed>td{background:var(--sf2)!important;padding:16px}tr[hidden]{display:none}
.l2{display:block;font-size:12.5px;color:var(--mu);margin-top:1px}.dgt{color:var(--dg)}.okt{color:var(--ok)}.fnl{display:flex;gap:8px;align-items:stretch;flex-wrap:wrap}.fnl-s{flex:1 1 140px;background:var(--sf2);border:1px solid var(--ln);border-radius:12px;padding:10px 12px;display:flex;flex-direction:column;gap:2px}.fnl-s span{color:var(--mu);font-size:13px}.fnl-s b{font-size:24px}.fnl-s small{color:var(--ink2);font-weight:600}.fnl-s em{font-style:normal;color:var(--mu);font-size:12px}.fnl-a{align-self:center;color:var(--mu)}
.ldt{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px}.ldk{display:flex;flex-direction:column;gap:2px;border:1px solid var(--ln);border-radius:10px;padding:10px 12px;background:var(--sf2);color:var(--ink);text-decoration:none}.ldk:hover{border-color:var(--navy,#13294b)}.ldk span{font-weight:600}.ldk b{font-size:19px}.ldk b.dg{color:var(--dg)}.ldk small{color:var(--mu);font-size:12px}
/* pills */
.pill{display:inline-flex;align-items:center;gap:6px;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:600;background:var(--chip);color:var(--ink2);white-space:nowrap;line-height:1.8}
.pill::before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor;opacity:.7}.pill.plain::before{display:none}
.pill.dg{background:var(--dgs);color:var(--dg)}.pill.ok{background:var(--oks);color:var(--ok)}.pill.wr{background:var(--wrs);color:var(--wr)}.pill.pr{background:var(--prs);color:var(--pr)}
.tabs{display:inline-flex;gap:2px;flex-wrap:wrap;background:var(--chip);padding:3px;border-radius:10px}
.tabs a{padding:6px 14px;border-radius:8px;color:var(--ink2);text-decoration:none;font-size:13.5px;display:inline-flex;gap:6px;align-items:center}.tabs a:hover{color:var(--ink)}
.tabs a[aria-current]{background:var(--sf);color:var(--ink);font-weight:600;box-shadow:0 1px 2px #0f1b2d1f}.tabs a .num{font-size:12px;color:var(--mu)}
.bar{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px}
/* forms */
input,select,textarea{font:inherit;font-size:14px;border:1px solid var(--ln2);border-radius:10px;padding:9px 12px;width:100%;background:var(--sf);color:var(--ink);min-height:42px}
input:focus,select:focus,textarea:focus{outline:3px solid #fbe0cd;border-color:var(--pr)}input[type=file]{padding:7px;min-height:auto;font-size:13px;background:var(--sf2)}
label{display:grid;gap:5px;font-size:13px;color:var(--ink2);font-weight:500}
.form{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}.form .w2{grid-column:span 2}.form .w4{grid-column:1/-1}
.acts{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.form .acts{grid-column:1/-1;padding-top:4px}
button,.btn{font:500 14px "IBM Plex Sans Arabic",sans-serif;background:var(--pr);color:#fff;border:1px solid var(--pr);border-radius:10px;padding:8px 16px;min-height:42px;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:6px;white-space:nowrap}
button:hover,.btn:hover{background:var(--prh);border-color:var(--prh)}.btn.s,button.s{background:var(--sf);color:var(--ink);border-color:var(--ln2)}.btn.s:hover,button.s:hover{background:var(--sf2);border-color:#b5c0ce}
.btn.sm,button.sm{min-height:34px;padding:4px 12px;font-size:13px;border-radius:8px}.btn.wa{background:#128C4A;border-color:#128C4A}.btn.wa:hover{background:#0e733c}
.btn.dg,button.dg{background:var(--sf);color:var(--dg);border-color:#f0c5c0}.btn.dg:hover,button.dg:hover{background:var(--dgs)}
.btn.gh,button.gh{background:transparent;border-color:transparent;color:var(--mu)}.btn.gh:hover,button.gh:hover{background:var(--chip);color:var(--ink)}
.msg{background:var(--oks);border:1px solid #bfe0cc;color:#14532d;padding:11px 16px;border-radius:12px;margin:0;font-size:14px}.msg.e{background:var(--prs);border-color:#f4c7a6;color:#7a3410}
.note{background:var(--sf2);border:1px solid var(--ln);border-radius:12px;padding:12px 16px;color:var(--ink2);font-size:13.5px;margin:0}
.foot{font-size:12.5px;color:var(--mu);margin:0}
.q td input,.q td select{min-width:70px;min-height:38px;padding:6px 9px}.q td{padding:8px 6px}.q th{padding-inline:8px}.q .tot{font:600 14px "IBM Plex Sans";white-space:nowrap}
.inst-r{display:grid;grid-template-columns:2fr .8fr 1fr 1.1fr 1.1fr;gap:10px;margin-bottom:10px;align-items:end}
.sum{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-top:18px;padding:14px 18px;background:var(--sf2);border:1px solid var(--ln);border-radius:12px}.sum .big{font:600 22px "IBM Plex Sans"}
.facts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:18px}.facts dt{font-size:12.5px;color:var(--mu);margin-bottom:3px}.facts dd{margin:0;font-weight:600}.facts dd small{display:block;font-weight:400;color:var(--ink2)}
.co-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px}
.co{display:flex;flex-direction:column;gap:12px;background:var(--sf);border:1px solid var(--ln);border-radius:var(--r);padding:18px;text-decoration:none;color:inherit;box-shadow:var(--sh)}.co:hover{border-color:var(--ln2);box-shadow:0 6px 18px #0f1b2d12}
.co-h{display:flex;gap:12px;align-items:center}.co-h .ini{width:42px;height:42px;border-radius:10px;background:var(--side);color:#fff;display:grid;place-items:center;font-weight:700;font-size:16px;flex:none}
.co h3{font-size:15.5px;line-height:1.4}.co .meta{display:flex;gap:8px 14px;flex-wrap:wrap;align-items:center;font-size:12.5px;color:var(--mu)}
.co .ft{display:flex;justify-content:space-between;align-items:center;gap:8px;padding-top:12px;border-top:1px solid var(--ln-s);font-size:12.5px;color:var(--mu)}
details>summary{cursor:pointer;color:var(--pr);font-weight:500}
.empty{text-align:center;padding:32px 16px;color:var(--mu)}
.stack{display:grid;gap:8px}
/* sign-in */
.auth{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);min-height:100vh}
.auth-side{background:var(--side);color:var(--side-tx);padding:56px;display:flex;flex-direction:column;gap:28px}
.auth-side .logo{background:#fff;border-radius:14px;padding:10px 14px;width:max-content}.auth-side .logo img{height:76px;display:block}
.auth-side h1{color:#fff;font-size:32px;line-height:1.5}.auth-side>p{margin:-14px 0 0;color:var(--side-tx);max-width:440px}.auth-side ul{list-style:none;padding:0;margin:0;display:grid;gap:18px;max-width:460px}
.auth-side li{display:flex;gap:14px;align-items:flex-start;font-size:14px}.auth-side li span{width:40px;height:40px;border-radius:10px;background:var(--side-act);display:grid;place-items:center;color:var(--brand);flex:none}
.auth-side li b{display:block;color:#fff;font-weight:600;margin-bottom:2px}.auth-side .made{margin-top:auto;justify-content:flex-start;gap:12px}
.auth-form{display:grid;place-items:center;padding:32px;background:var(--bg)}.auth-form .box{width:100%;max-width:420px;display:grid;gap:16px;background:var(--sf);border:1px solid var(--ln);border-radius:18px;padding:32px;box-shadow:0 10px 30px #0f1b2d0f}
.auth-form h2{font:700 24px "Noto Naskh Arabic",serif}.auth-form .box>p{margin:0}.otp{text-align:center;font:600 26px "IBM Plex Sans";letter-spacing:.35em;direction:ltr}
@media(max-width:1180px){.g3{grid-template-columns:repeat(2,minmax(0,1fr))}.form{grid-template-columns:repeat(2,minmax(0,1fr))}.facts{grid-template-columns:repeat(2,minmax(0,1fr))}.g21{grid-template-columns:minmax(0,1fr)}}
@media(max-width:900px){.app{grid-template-columns:minmax(0,1fr)}.side{position:static;height:auto;padding:12px;overflow:visible}.brand{padding-bottom:10px}.nav-h,.side-f .made,.who{display:none}
 .nav{display:flex;overflow-x:auto;gap:4px}.nav a{white-space:nowrap}.side-f{margin-top:8px;padding-top:8px}
 .top{padding:22px 16px 0}.body{padding:16px 16px 40px}.g2,.g3{grid-template-columns:minmax(0,1fr)}.auth{grid-template-columns:minmax(0,1fr)}.auth-side{padding:28px}.inst-r{grid-template-columns:1fr 1fr}
 .form,.facts{grid-template-columns:minmax(0,1fr)}.form .w2{grid-column:auto}.todo .k{flex-basis:100%}}
.preview{display:flex;gap:12px;align-items:center;justify-content:space-between;background:#141517;color:#fff;padding:10px 22px;font-size:14px}.preview b{color:var(--brand)}.preview form{margin:0}
.chk{display:grid;gap:0;border:1px solid var(--ln);border-radius:12px;overflow:hidden}.chk table{margin:0}.chk th,.chk td{text-align:center;padding:8px 6px}.chk td:first-child,.chk th:first-child{text-align:right}
.chk input{width:20px;height:20px;accent-color:var(--pr)}.seg{display:flex;gap:0;border:1px solid var(--ln2);border-radius:10px;overflow:hidden;width:max-content}.seg label{display:flex;align-items:center;gap:6px;padding:9px 14px;cursor:pointer;margin:0;font-weight:600}.seg input{accent-color:var(--pr)}.seg label:has(input:checked){background:var(--prs);color:var(--pr)}
.field-on{outline:2px solid var(--brand);outline-offset:1px;border-radius:10px}.kv{display:grid;grid-template-columns:max-content 1fr;gap:4px 14px;margin:0}.kv dt{color:var(--mu)}.kv dd{margin:0;font-weight:600}
.code{font:600 13px "IBM Plex Sans",monospace;background:var(--chip);padding:2px 8px;border-radius:6px;direction:ltr;unicode-bidi:isolate;white-space:nowrap}
.cal{overflow:auto;border:1px solid var(--ln);border-radius:12px;background:var(--sf)}.cal table{border-collapse:collapse;min-width:100%}.cal th,.cal td{border:1px solid var(--ln-s);padding:0;height:34px;min-width:30px;text-align:center;font-size:12px}.cal td.n{min-width:220px;text-align:right;padding:4px 10px;position:sticky;right:0;background:var(--sf);z-index:1}
.cal .bk{background:#fde3cf;color:#7a3410;font-weight:700}.cal .mt{background:#e5e7eb;color:#374151}.cal .wk{background:#fafafa}.cal .td{outline:2px solid var(--brand);outline-offset:-2px}
.legend{display:flex;gap:14px;flex-wrap:wrap;font-size:13px;color:var(--mu)}.legend i{display:inline-block;width:14px;height:14px;border-radius:4px;vertical-align:-2px;margin-left:5px;border:1px solid var(--ln2)}


/* home charts in the same navy family as the sales charts (Ahmed, 20 Dec 2026: «لون واحد متدرج», «نفس التفاصيل … الداش بورد الرئيسي») */
.ch .b,.ch .b-dg,.ch .b-ok{fill:#5a78bd}.ch .b-now,.ch g.ck.on .b,.ch g.ck.on .b-now,.ch g.ck.on .b-dg,.ch g.ck.on .b-ok{fill:#183480}.ch g:hover .b,.ch g.ck:hover .b,.ch g.ck:hover .b-dg,.ch g.ck:hover .b-ok{fill:#2f4f9e}
.dn .s-ok{stroke:#183480}.dn .s-wr{stroke:#5a78bd}.dn .s-dg{stroke:#9eb8e8}.lg i.s-ok{background:#183480}.lg i.s-wr{background:#5a78bd}.lg i.s-dg{background:#9eb8e8}.dn .dv,.ch text{font-family:"Inter","IBM Plex Sans",sans-serif}
html[data-theme=dark] .ch rect,html[data-theme=dark] .dn circle,html[data-theme=dark] .dn path,html[data-theme=dark] .lg i{filter:brightness(1.6) saturate(.85)}
/* KPI tiles (Ahmed, 20 Dec 2026, «منسق مثل هذا»): a coloured header with the label, a big number under it; money shows the riyal sign */
.kpi{padding:0;overflow:hidden;gap:0;text-align:center;border-top:0!important}.kpi>span{display:block;padding:7px 12px;background:var(--kh,var(--navy));color:#fff;font-weight:600;font-size:13.5px;text-align:center}.kpi>span::before{display:none}
.kpi{container-type:inline-size}.kpi>b{display:flex;align-items:center;justify-content:center;gap:.28em;white-space:nowrap;direction:ltr;text-align:center;font:700 22px/1.2 "Inter","IBM Plex Sans",sans-serif;font-size:min(28px,9.2cqi);font-variant-numeric:tabular-nums;margin:12px 8px 4px;color:var(--ink);overflow:hidden}.kpi>small{display:block;padding:0 12px 12px;font-size:12.5px}
.kpi.ok{--kh:var(--ok)}.kpi.dg{--kh:var(--dg)}.kpi.wr{--kh:#c9861a}.kpi.pr{--kh:var(--brand)}.kpi.bl{--kh:#2f6fdb}.kpi.dg>b{color:var(--dg)}.kpi.ok>b{color:var(--ok)}.kpi.wr>b{color:var(--wr)}.kpi.pr>b{color:var(--ink)}
.ldt .kpi>b{font-size:min(24px,9.2cqi)}.ldt .kpi>small{justify-content:center}
.rs,.rsx::before{display:inline-block;width:.78em;height:.86em;background:currentColor;-webkit-mask:var(--rs) no-repeat center/contain;mask:var(--rs) no-repeat center/contain;vertical-align:-.06em}.rsx::before{content:"";flex:none}.rs{margin-inline-start:.25em}
:root{--rs:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 1124.14 1256.39'%3E%3Cpath d='M699.62 1113.02c-20.06 44.48-33.32 92.75-38.4 143.37l424.51-90.24c20.06-44.47 33.31-92.75 38.4-143.37z'/%3E%3Cpath d='M1085.73 895.8c20.06-44.47 33.32-92.75 38.4-143.37l-330.68 70.33v-135.2l292.27-62.11c20.06-44.47 33.32-92.75 38.4-143.37l-330.68 70.27V66.13c-50.67 28.45-95.67 66.32-132.25 110.99v403.35l-132.25 28.11V0c-50.67 28.44-95.67 66.32-132.25 110.99v525.69l-295.91 62.88c-20.06 44.47-33.33 92.75-38.42 143.37l334.33-71.05v170.26l-358.3 76.14c-20.06 44.47-33.32 92.75-38.4 143.37l375.04-79.7c30.53-6.35 56.77-24.4 73.83-49.24l68.78-101.97v-.02c7.14-10.55 11.3-23.27 11.3-36.97v-149.98l132.25-28.11v270.4z'/%3E%3C/svg%3E")}
/* night mode (Ahmed, 20 Dec 2026: «الوضع النهاري والوضع الليلي»), screen only: printing stays light */
@media screen{html[data-theme=dark]{--bg:#0b1220;--sf:#121c2e;--sf2:#0f1828;--ln:#24324a;--ln-s:#1c2940;--ln2:#35496b;--ink:#e7ecf4;--ink2:#c4cedd;--mu:#93a3ba;--chip:#1c2a42;--navy:#a9c0ec;--navy2:#c4d4f2;--dg:#f1776c;--dgs:#3b1715;--ok:#4cc38a;--oks:#0f2e20;--wr:#e8b85a;--wrs:#33280c;--prs:#3b2314;--sh:0 1px 2px #0006;--side:#0a1424;--side-act:#18304f;--side-ln:#1e3150}
html[data-theme=dark] body{color-scheme:dark}html[data-theme=dark] .kpi>span{color:#0b1220}html[data-theme=dark] .kpi:not(.ok):not(.dg):not(.wr):not(.pr):not(.bl)>span{background:#2b4a85;color:#fff}html[data-theme=dark] .kpi.pr>span{color:#fff}
html[data-theme=dark] .msg{background:var(--oks);color:var(--ink)}html[data-theme=dark] .msg.e{background:var(--dgs)}html[data-theme=dark] .pill{filter:brightness(.92) saturate(1.1)}html[data-theme=dark] a{color:#8fb4ff}html[data-theme=dark] .nav a,html[data-theme=dark] .btn,html[data-theme=dark] .ng a{color:inherit}html[data-theme=dark] .btn:not(.s):not(.gh):not(.dg){color:#fff}
html[data-theme=dark] img.logo,html[data-theme=dark] .brand img{background:#fff}html[data-theme=dark] tr:hover td{background:#16223a}}
.thm{display:grid;place-items:center;width:40px;height:40px;border-radius:10px;color:var(--navy);border:1px solid var(--ln);background:var(--sf);padding:0;min-height:0;cursor:pointer}.thm:hover{border-color:var(--ln2);background:var(--sf2)}.thm .i-sun{display:none}html[data-theme=dark] .thm .i-sun{display:block}html[data-theme=dark] .thm .i-moon{display:none}
.brand{flex-direction:column;align-items:stretch;gap:6px;text-align:center}.brand img{display:block;width:100%;height:auto;max-height:120px;object-fit:contain;background:#fff;border-radius:10px;padding:8px 12px;box-sizing:border-box}.brand small{font-size:12.5px}
.wkd-logo{display:block;height:14px;width:auto}
.navb{display:none;place-items:center;width:42px;height:42px;flex:none;border-radius:10px;color:var(--navy);border:1px solid var(--ln);background:var(--sf);padding:0;min-height:0;cursor:pointer}.navx{position:fixed;inset:0;background:rgba(10,18,32,.5);z-index:55}
@media screen and (max-width:900px){.app.nb .side{display:none}.app.nb .navb{display:grid}
 html.nav-open .app.nb .side{display:flex;position:fixed;top:0;bottom:0;inset-inline-start:0;width:min(86vw,320px);height:100%;max-height:none;z-index:60;overflow-y:auto;overscroll-behavior:contain;padding:16px 14px calc(16px + env(safe-area-inset-bottom));box-shadow:0 0 40px rgba(0,0,0,.35)}
 html.nav-open,html.nav-open body{overflow:hidden}html.nav-open .app.nb .who{display:flex}
 .gbar{gap:8px}.gbar .gs{min-width:0;flex:1}.kpis{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.fab{bottom:calc(18px + env(safe-area-inset-bottom))}}
@media screen and (max-width:380px){.kpis{grid-template-columns:minmax(0,1fr)}}
@media (display-mode:standalone){.side{padding-top:max(16px,env(safe-area-inset-top))}}

/* «رملي» (Ahmed, 22 Dec 2026: «وعواز التصميم والشارت كله بنفس تصميم بولصيه» + «رملي ويكون اكثر تفاعلا ومنسق في الخطوط والكتابه»):
   Bolisa's sand palette, one type family (Readex Pro, English tabular numbers), rounded buttons, charts that grow in, a tooltip on every chart item */
@media screen{
:root{--bg:#F3EFE7;--sf:#FFFDF9;--sf2:#F7F2E9;--ln:#E4DDD0;--ln-s:#EDE6D8;--ln2:#D6CCBA;--ink:#1E2A38;--ink2:#3A4250;--mu:#6A6458;--chip:#EFEBE3;
 --side:#13233A;--side-act:#24375A;--side-ln:#22324D;--side-tx:#D9D2C3;--side-mu:#A9A294;--navy:#13233A;--navy2:#24375A;--brand:#B5562A;--cu:#B5562A;
 --pr:#13233A;--prh:#24375A;--prs:#EDE6D8;--dg:#A63A32;--dgs:#FBEDEC;--ok:#0E6B4E;--oks:#E7F3EE;--wr:#8A5A00;--wrs:#FBF3E4;--bl:#2B4A73;--bls:#E8EEF7;
 --r:14px;--sh:0 1px 2px #1e2a380a,0 1px 1px #1e2a3805;--shh:0 8px 24px #1e2a3814;
 --k0:#13233A;--k1:#D3C8B2;--cb:#9AA6B8;--cn:#13233A;--chv:#B5562A;--c-ok:#13233A;--c-wr:#B5562A;--c-dg:#D3C8B2;--sel:#EDE6D8}
html[data-theme=dark]{--bg:#111824;--sf:#182233;--sf2:#152031;--ln:#26324A;--ln-s:#202B40;--ln2:#33425E;--ink:#ECE6DA;--ink2:#D2CBBE;--mu:#A9A294;--chip:#1F2B40;
 --side:#0B1220;--side-act:#1C2A42;--side-ln:#1A2639;--navy:#E2D6BD;--navy2:#ECE6DA;--brand:#E8956A;--cu:#E8956A;--pr:#E2D6BD;--prh:#ECE2CC;--prs:#1F2B40;
 --dg:#FF9A90;--dgs:#2A1515;--ok:#5FD3A2;--oks:#0F2A20;--wr:#F0C060;--wrs:#2B2210;--bl:#9DBBE6;--bls:#152238;--sh:0 1px 2px #0007;--shh:0 10px 28px #0009;
 --k0:#E2D6BD;--k1:#3A4A66;--cb:#4A5A78;--cn:#E2D6BD;--chv:#E8956A;--c-ok:#E2D6BD;--c-wr:#E8956A;--c-dg:#3A4A66;--sel:#1F2B40}
body,button,.btn,input,select,textarea,h1,h2,h3,.num,.en,.kpi b,.kpi>b,.code,.otp,.who .av,.nav a .cnt,.card>h2 .mu,.card>h2>a,.auth-form h2,svg text,.ch text,.dn .dv,.kitdv{font-family:"Readex Pro",Tahoma,sans-serif!important}
.num,.en,.kpi b,.kitdv,svg text{font-variant-numeric:tabular-nums lining-nums;font-feature-settings:"tnum","lnum"}
body{font-size:14.5px;letter-spacing:0}h1{font-weight:700;font-size:26px;line-height:1.4;letter-spacing:-.2px}h2,h3{font-weight:600}.card>h2{font-size:15px;color:var(--ink)}b{font-weight:600}
a{color:var(--bl)}html[data-theme=dark] a{color:var(--bl)}
.side{background:var(--side)}.nav a{border-radius:10px;transition:background .18s,color .18s}.nav a:hover{background:#1C2E4A;color:#fff}html[data-theme=dark] .nav a:hover{background:#16233A}
.nav a[aria-current]{background:var(--side-act);color:#fff;box-shadow:inset -3px 0 0 #E2D6BD}.nav a[aria-current] svg{color:#E2D6BD}.nav a .cnt{background:var(--cu)}
.card,.kpi,.tile,.kitk{border-radius:14px;border-color:var(--ln);box-shadow:var(--sh);transition:box-shadow .22s ease,border-color .22s}
.card:hover,.kitk:hover,a.kpi:hover{box-shadow:var(--shh)}
.kpi>span{background:var(--kh,var(--navy));color:#fff;letter-spacing:.1px}html[data-theme=dark] .kpi>span,html[data-theme=dark] .kpi:not(.ok):not(.dg):not(.wr):not(.pr):not(.bl)>span{background:var(--kh,#24375A);color:#fff}
.kpi.ok{--kh:#0E6B4E}.kpi.dg{--kh:#A63A32}.kpi.wr{--kh:#8A5A00}.kpi.pr{--kh:#B5562A}.kpi.bl{--kh:#2B4A73}.kpi.pr>b{color:var(--cu)}
html[data-theme=dark] .kpi.pr>span{color:#fff}
button,.btn{border-radius:999px;transition:background .18s,border-color .18s,box-shadow .18s,transform .12s}button:active,.btn:active{transform:scale(.98)}
.btn.s,button.s,.btn.gh,button.gh{background:var(--sf);color:var(--ink);border-color:var(--ln)}.btn.s:hover,button.s:hover,.btn.gh:hover,button.gh:hover{background:var(--sf2);border-color:var(--ln2)}
html[data-theme=dark] .btn:not(.s):not(.gh):not(.dg),html[data-theme=dark] button:not(.s):not(.gh):not(.dg):not(.thm):not(.navb):not(.kitbr):not(.kitcc):not(.kitlg){color:#13233A}
input,select,textarea{border-radius:10px;border-color:var(--ln2);transition:border-color .18s,box-shadow .18s}input:focus,select:focus,textarea:focus{outline:0;border-color:var(--navy);box-shadow:0 0 0 3px #13233A22}
html[data-theme=dark] input:focus,html[data-theme=dark] select:focus,html[data-theme=dark] textarea:focus{box-shadow:0 0 0 3px #E2D6BD33}
:focus-visible{outline-color:var(--navy)}
th{color:var(--mu);font-weight:500}tr td{transition:background .15s}tr:hover td{background:#F7F2E9}html[data-theme=dark] tr:hover td{background:#1C2738}
.pill{border-radius:999px;font-weight:500;display:inline-flex;align-items:center;gap:5px}.pill::before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor;flex:none}
.pill.dg{background:var(--dgs);color:var(--dg)}.pill.ok{background:var(--oks);color:var(--ok)}.pill.wr{background:var(--wrs);color:var(--wr)}.pill.pr{background:var(--bls);color:var(--bl)}
html[data-theme=dark] .pill{filter:none}
.msg{border-radius:12px}.mvb{border-radius:999px}
.brand img{border-radius:12px}
/* charts: navy for the biggest, sand for the smallest; copper on hover */
.ch .b,.ch .b-dg,.ch .b-ok{fill:var(--cb)}.ch .b-now,.ch g.ck.on .b,.ch g.ck.on .b-now,.ch g.ck.on .b-dg,.ch g.ck.on .b-ok{fill:var(--cn)}
.ch g:hover .b,.ch g:hover .b-now,.ch g.ck:hover .b,.ch g.ck:hover .b-dg,.ch g.ck:hover .b-ok{fill:var(--chv)}
.dn .s-ok{stroke:var(--c-ok)}.dn .s-wr{stroke:var(--c-wr)}.dn .s-dg{stroke:var(--c-dg)}.lg i.s-ok{background:var(--c-ok)}.lg i.s-wr{background:var(--c-wr)}.lg i.s-dg{background:var(--c-dg)}
html[data-theme=dark] .ch rect,html[data-theme=dark] .dn circle,html[data-theme=dark] .dn path,html[data-theme=dark] .lg i{filter:none}
.ch text,.dn text{fill:var(--mu)}.dn .dv{fill:var(--ink)}
.ch rect{transform-box:fill-box;transform-origin:50% 100%;transition:fill .18s}.ch g{cursor:default}.ch g.ck{cursor:pointer}
@keyframes sgy{from{transform:scaleY(0)}to{transform:scaleY(1)}}@keyframes sgx{from{transform:scaleX(0)}to{transform:scaleX(1)}}
@keyframes sgd{from{opacity:0;transform:rotate(-30deg) scale(.9)}to{opacity:1;transform:none}}
.ch rect{animation:sgy .7s cubic-bezier(.2,.7,.2,1) both}.ch g:nth-child(n+4) rect{animation-delay:.05s}.ch g:nth-child(n+8) rect{animation-delay:.1s}.ch g:nth-child(n+12) rect{animation-delay:.15s}
.dn,.kitd svg{animation:sgd .8s cubic-bezier(.2,.7,.2,1) both;transform-origin:50% 50%}
.sgtt{position:fixed;z-index:90;pointer-events:none;background:#13233A;color:#F3EFE7;font:500 12.5px/1.5 "Readex Pro",Tahoma,sans-serif;padding:7px 11px;border-radius:10px;box-shadow:0 8px 22px #0003;max-width:280px;opacity:0;transform:translateY(4px);transition:opacity .12s,transform .12s;white-space:pre-line;font-variant-numeric:tabular-nums}
.sgtt.on{opacity:1;transform:none}html[data-theme=dark] .sgtt{background:#E2D6BD;color:#13233A}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important}}
}
/* new look (Ahmed, 24 Dec 2026: «تمام مع المحافظة ما ذكر من إظهار التفصيل»): DashStack cards and tables, Car Rental equipment widgets,
   Material Dashboard RTL navy sidebar (three free Figma Community designs, CC BY 4.0, credited on ?p=credits). Readex Pro, light and dark. */
@media screen{
:root{--bg:#F5F6FA;--sf:#FFFFFF;--sf2:#F8F9FC;--ln:#E6E8EF;--ln-s:#EEF0F5;--ln2:#D5D9E3;--ink:#1B2433;--ink2:#3A4357;--mu:#6B7385;--chip:#EEF1F7;
 --side:#13233A;--side-act:#24375A;--side-tx:#C9D2E0;--side-mu:#8E9AB0;--brand:#D9680F;--cu:#D9680F;--or:#D9680F;--orS:#FDF0E4;
 --ok:#0E7A52;--oks:#E6F4EE;--dg:#B23A32;--dgs:#FBECEB;--wr:#8A5A00;--wrs:#FBF3E2;--bl:#2E5AAC;--bls:#E9EFFA;
 --sh:0 2px 10px rgba(20,30,60,.06);--shh:0 10px 28px rgba(20,30,60,.10);
 --cb:#7E9BD6;--cn:#2E5AAC;--chv:#D9680F;--c-ok:#0E7A52;--c-wr:#2E5AAC;--c-dg:#B23A32;--sel:#EEF1F7;--k0:#2E5AAC;--k1:#D6E0F3}
html[data-theme=dark]{--bg:#0F1623;--sf:#182132;--sf2:#1B2537;--ln:#263147;--ln-s:#202A3D;--ln2:#33405A;--ink:#EAEDF3;--ink2:#CDD3DF;--mu:#9AA3B5;--chip:#1F2A3E;
 --side:#0A111D;--side-act:#1C2A42;--brand:#F59A4A;--cu:#F59A4A;--or:#F59A4A;--orS:#2E2113;
 --ok:#5FD3A2;--oks:#0F2A20;--dg:#FF9A90;--dgs:#2A1515;--wr:#F0C060;--wrs:#2B2210;--bl:#8FB2F0;--bls:#15223A;--sh:none;--shh:0 10px 28px #0008;
 --cb:#4F6FA8;--cn:#8FB2F0;--chv:#F59A4A;--c-ok:#5FD3A2;--c-wr:#8FB2F0;--c-dg:#FF9A90;--sel:#1F2A3E;--k0:#8FB2F0;--k1:#2A3A58}
body{background:var(--bg)}
@media(min-width:901px){.app{grid-template-columns:240px minmax(0,1fr)}.side{margin:14px;border-radius:16px;top:14px;height:calc(100vh - 28px)}}
.nav a{border-radius:10px;min-height:42px}.nav a[aria-current]{background:var(--side-act);color:#fff;box-shadow:inset -3px 0 0 #F58921}.nav a[aria-current] svg{color:#F58921}
.card{border-radius:14px;border-color:var(--ln);box-shadow:var(--sh)}
.top h1{font-size:26px}
/* KPI: white card, small label, big number, a soft colour chip with an icon at the far side */
.kpi{padding:16px 16px 14px;padding-inline-end:66px;text-align:start;gap:2px;min-height:104px;justify-content:center;overflow:visible}
.kpi>span,html[data-theme=dark] .kpi>span,html[data-theme=dark] .kpi:not(.ok):not(.dg):not(.wr):not(.pr):not(.bl)>span{background:none!important;color:var(--mu)!important;padding:0;font-weight:500;font-size:13px;text-align:start;display:block}
.kpi>b,.kitt .kpi>b{justify-content:flex-end;margin:6px 0 2px;font-size:20px;color:var(--ink)}@media(min-width:1440px){.kpi>b,.kitt .kpi>b{font-size:23px}}.kpi.pr>b{color:var(--or)}
.kpi>small{text-align:start;color:var(--mu);font-size:12.5px}
.kpi::after{content:"";position:absolute;top:50%;inset-inline-end:14px;width:40px;height:40px;margin-top:-20px;border-radius:12px;background:var(--kc,var(--bls)) var(--ki) center/22px no-repeat}
.kpi{--ki:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%232E5AAC' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M4 20V10M10 20V4M16 20v-7M22 20H2'/%3E%3C/svg%3E")}
.kpi.ok{--kc:var(--oks);--ki:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%230E7A52' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect x='2' y='6' width='20' height='12' rx='2'/%3E%3Ccircle cx='12' cy='12' r='3'/%3E%3C/svg%3E")}
.kpi.dg{--kc:var(--dgs);--ki:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23B23A32' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M12 3l10 18H2zM12 10v5M12 18v.1'/%3E%3C/svg%3E")}
.kpi.wr{--kc:var(--orS);--ki:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23D9680F' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M3 7h18v12H3zM3 11h18M7 15h3'/%3E%3C/svg%3E")}
.kpi.pr{--kc:var(--orS);--ki:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23D9680F' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M4 16l6-6 4 4 6-6M14 8h6v6'/%3E%3C/svg%3E")}
.kpi.bl{--kc:var(--bls);--ki:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%232E5AAC' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='12' cy='12' r='9'/%3E%3Cpath d='M12 7v5l3 2'/%3E%3C/svg%3E")}
html[data-theme=dark] .kpi::after{filter:brightness(1.35)}
a.kpi:hover{box-shadow:var(--shh);border-color:var(--ln2)}
/* tables: soft header band with rounded ends, codes as small grey chips */
th{background:var(--bg);color:var(--mu);font-weight:500;font-size:12.5px;border:0}th:first-child{border-start-start-radius:8px;border-end-start-radius:8px}th:last-child{border-start-end-radius:8px;border-end-end-radius:8px}
tr:hover td{background:color-mix(in srgb,var(--bg) 70%,transparent)}html[data-theme=dark] tr:hover td{background:#1C2639}
.code,.en b.tagc{font-weight:600;background:var(--bg);border-radius:8px;padding:3px 9px;display:inline-block;direction:ltr}
.pill.pr{background:var(--orS);color:var(--or)}.pill.bl{background:var(--bls);color:var(--bl)}
.main .btn:not(.s):not(.gh):not(.dg),.main button:not(.s):not(.gh):not(.dg):not(.thm):not(.navb):not(.kitbr):not(.kitcc):not(.kitlg):not(.lnk):not(.ngh){background:var(--side);border-color:var(--side);color:#fff}
html[data-theme=dark] .main .btn:not(.s):not(.gh):not(.dg),html[data-theme=dark] .main button:not(.s):not(.gh):not(.dg):not(.thm):not(.navb):not(.kitbr):not(.kitcc):not(.kitlg):not(.lnk):not(.ngh){background:#E2D6BD;border-color:#E2D6BD;color:#13233A}
.sgtt{background:#13233A;color:#fff}
/* line chart: invoices and collections month by month */
svg.lc{width:100%;height:240px;display:block;direction:ltr}svg.lc text{font-size:11px;fill:var(--mu)}svg.lc .gl{stroke:var(--ln)}svg.lc .sa{fill:none;stroke:var(--bl);stroke-width:2.5}svg.lc .sb{fill:none;stroke:var(--ok);stroke-width:2.5}
svg.lc .ar{fill:var(--bl);opacity:.1}svg.lc g.pt{cursor:pointer}svg.lc g.pt circle{fill:var(--sf);stroke-width:2}svg.lc g.pt:hover circle,svg.lc g.pt:focus circle{r:6}svg.lc .hit{fill:transparent}
.lcl{display:flex;gap:16px;font-size:13px;color:var(--mu);flex-wrap:wrap;margin:0 0 4px}.lcl i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-inline-end:6px}
/* equipment now: status table + oil change soon */
.eqnow{display:grid;grid-template-columns:minmax(0,1.7fr) minmax(0,1fr);gap:16px}@media(max-width:1100px){.eqnow{grid-template-columns:minmax(0,1fr)}}
.eqnow .card{margin:0}.oil{list-style:none;margin:0;padding:0}.oil li{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:10px;align-items:center;padding:10px 0;border-bottom:1px solid var(--ln);font-size:14px}.oil li:last-child{border:0}
.oil .dot{width:9px;height:9px;border-radius:50%}
/* Dec 24 fixes (his «الارقام مش مظبوط» + «تنبيك اليوم اجعلها اصغر وفي الجانب بشكل مرتب» + «اختار خط افضل»):
   numbers get the whole tile width (icon chip moves to the top corner), today's list is a narrow side panel, IBM Plex Sans Arabic */
body,button,.btn,input,select,textarea,h1,h2,h3,.num,.en,.kpi b,.kpi>b,.code,.otp,.who .av,.nav a .cnt,.card>h2 .mu,.card>h2>a,.auth-form h2,svg text,.ch text,.dn .dv,.kitdv{font-family:"IBM Plex Sans Arabic","IBM Plex Sans",Tahoma,sans-serif!important}
.kpi{padding:14px 16px 14px;min-height:96px}.kpi>span{padding-inline-end:44px!important;min-height:34px;display:flex!important;align-items:center}
.kpi::after{top:12px;margin-top:0;inset-inline-end:12px;width:34px;height:34px;border-radius:10px;background-size:18px}
.kpi>b,.kitt .kpi>b{display:block;white-space:nowrap;overflow:visible;text-align:start;direction:rtl;font-size:min(23px,10.5cqi)!important;margin:8px 0 2px;letter-spacing:-.2px}
html[dir=ltr] .kpi>b{direction:ltr}.kpi>b>*{direction:ltr;unicode-bidi:isolate}
@media(min-width:1201px){.body.hmg{grid-template-columns:minmax(0,1fr) 330px;align-items:start}.body.hmg>*{grid-column:1}
 .body.hmg>#todo{grid-column:2;grid-row:1 / span 20;position:static;max-height:calc(100vh - 28px);overflow:auto} /* his «لا ينزل مع الصفحه ويفضل بنفس الحجم»: stays in its place, same size */}
#todo{padding:0}#todo>h2{font-size:14.5px;padding:12px 14px;margin:0}#todo .todo{margin:0}
#todo .todo li{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:2px 8px;padding:10px 14px;align-items:center}
#todo .todo li .k{grid-column:1/-1;font-size:11.5px;width:auto;justify-self:start;padding:1px 8px;border-radius:999px;background:var(--chip)}
#todo .todo li .x b{font-size:13.5px}#todo .todo li .x span{font-size:12px;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
#todo .todo li .w{font-size:11.5px;grid-column:1}#todo .todo li .btn{font-size:12px;padding:4px 10px;min-height:28px}
#todo .todo li>a.btn,#todo .todo li>.btn{grid-column:2}#todo>p{padding:0 14px 12px}
@media(min-width:1201px) and (max-width:1699px){.body.hmg .g2.hm-t{grid-template-columns:minmax(0,1fr)}}
.hm-d{flex-wrap:wrap}.hm-d .lg{min-width:150px;flex:1}
/* Dec 24 evening (his «اريد ان يكون نفس المعاينة بالنسبة لالوان الشارت والكروت»): colours exactly as the approved preview:
   numbers dark with only «المتبقي» in orange, a 46px soft chip, solid chart colours by meaning (blue invoices/due, green collected,
   aging green→blue→amber→red, donut green/blue/red) */
.kpi>b,.kpi.ok>b,.kpi.dg>b,.kpi.wr>b,.kpi.pr>b,.kpi.bl>b,.kitt .kpi>b,html[data-theme=dark] .kpi>b{color:var(--ink)!important}.body.hmg .kpi.wr>b{color:var(--or)!important}
.kpi::after{width:46px;height:46px;border-radius:14px;background-size:22px}.kpi>span{padding-inline-end:56px!important;min-height:46px}
.ch .b,.ch .b-now{fill:var(--bl)}.ch .b-ok{fill:var(--ok)}.ch .b-dg{fill:var(--dg)}.ch .b-am{fill:var(--wr)}.ch .b-off{fill:var(--ln2)}
.ch g.ck.on .b,.ch g.ck.on .b-now{fill:var(--bl)}.ch g.ck.on .b-ok{fill:var(--ok)}.ch g.ck.on .b-dg{fill:var(--dg)}.ch g.ck:hover rect{opacity:.85}
.hm-ch figure:has(#hmC3) .ch .b-now{fill:var(--or)}
.dn .s-ok{stroke:var(--ok)}.dn .s-wr{stroke:var(--bl)}.dn .s-dg{stroke:var(--dg)}.lg i.s-ok{background:var(--ok)}.lg i.s-wr{background:var(--bl)}.lg i.s-dg{background:var(--dg)}
.body.hmg>#todo{max-height:none!important;overflow:auto}#todo .todo{overflow:visible}
.kd{cursor:pointer}.kpi.kd:hover{box-shadow:var(--shh);border-color:var(--ln2)}.kpi.kd.on{outline:2px solid var(--bl);outline-offset:-2px}.hm-mg .kd{border-radius:10px;padding:4px 6px;margin:-4px -6px}.hm-mg .kd:hover,.hm-mg .kd.on{background:var(--bg)}
.hm-kd{margin:0 0 18px;border:1px solid var(--ln);border-radius:12px;padding:12px 14px;background:var(--sf2)}.hm-kd .dd-go{font-size:13px;margin-inline-start:auto}
@media(min-width:1201px){.body.hmg.tdin{grid-template-columns:minmax(0,1fr)}.body.hmg.tdin>*{grid-column:1}
 #hm.tdin{display:grid;grid-template-columns:minmax(0,1fr) 320px;column-gap:18px;align-items:start}#hm.tdin>*{grid-column:1/-1}
 #hm.tdin>h2,#hm.tdin>.hm-f{grid-column:1}#hm.tdin>#todo{grid-column:2;grid-row:1 / 3;margin:0;position:static;box-shadow:none;align-self:start;overflow:auto;max-height:none}}
#todo:not(.all) .todo li.more{display:none}
.lng{display:grid;place-items:center;min-width:42px;height:42px;padding:0 10px;border-radius:12px;border:1px solid var(--ln);background:var(--sf);color:var(--ink);font:600 13px "IBM Plex Sans Arabic",sans-serif;text-decoration:none}
.lng:hover{border-color:var(--ln2)}html[dir=ltr] .nav a[aria-current]{box-shadow:inset 3px 0 0 #F58921}
.side .ngh,html[data-theme=dark] .side .ngh{background:none!important;border-color:transparent!important;color:var(--side-tx)!important}.side .ngh:hover,.side .ng.on>.ngh,.side .ng:hover>.ngh{color:#fff!important}.side .ngh:hover{background:#ffffff12!important}.side .credl{display:block;margin-top:10px;font-size:12px;color:var(--side-mu);text-decoration:none}.side .credl:hover{color:#fff}
}
</style></head><body>
<?php
$wkd = '<span class="made"><span>تصميم وتطوير</span><a class="wkd" href="https://www.wkd-works.com" target="_blank" rel="noopener" title="WKD Works: تصميم المواقع وتطويرها"><img class="wkd-logo" src="../wkd-works-reversed.svg" alt="WKD Works" width="104" height="14"></a></span>';
$hid = fn($a) => '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="act" value="' . $a . '">';
if (!$auth): ?>
<div class="auth">
 <section class="auth-side">
  <div class="logo"><img src="../logo-lg.webp" alt="سجما المعمارية للمقاولات العامة"></div>
  <h1>لوحة إدارة سجما</h1>
  <ul>
   <li><span><?= ico($NAV['req'][1]) ?></span><div><b>الطلبات وعروض الأسعار</b>كل طلب من الموقع أو واتساب في مكان واحد، وعرض السعر جاهز للإرسال.</div></li>
   <li><span><?= ico($NAV['pay'][1]) ?></span><div><b>الدفعات والمتأخرات</b>مواعيد الدفعات، ومن المتأخر، وتذكير بضغطة.</div></li>
   <li><span><?= ico($NAV['co'][1]) ?></span><div><b>الشركات المعتمدة</b>ملفات وشهادات كل شركة مع تنبيه قبل انتهائها.</div></li>
  </ul>
  <?= $wkd ?>
 </section>
 <section class="auth-form"><div class="box">
<?php if ($pre): ?>
  <h2>التحقق بخطوتين</h2><?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
  <p class="mu">اكتب الرمز المكوّن من 6 أرقام من تطبيق Google Authenticator.</p>
  <form method="post" style="display:grid;gap:12px"><input type="hidden" name="act" value="otp"><input class="otp" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000" autofocus required><button>تحقق</button></form>
  <a href="?act=logout" class="mu">إلغاء</a>
<?php elseif ($codeStep): ?>
  <h2>رمز الدخول</h2><?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
  <p class="mu">اكتب الرمز المكوّن من 6 أرقام الذي وصل إلى بريد الشركة.</p>
  <form method="post" style="display:grid;gap:12px"><input type="hidden" name="act" value="code"><input class="otp" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000" autofocus required><button>دخول</button></form>
  <a href="?act=restart" class="mu">استخدم بريداً آخر أو اطلب رمزاً جديداً</a>
<?php else: ?>
  <h2>تسجيل الدخول</h2><?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
  <form method="post" style="display:grid;gap:12px"><input type="hidden" name="act" value="plogin"><label>رقم الجوال أو إيميل سجما<input name="ident" placeholder="05XXXXXXXX أو name@<?= e(SIGMA_MAIL_DOMAIN) ?>" dir="ltr" autocomplete="username" autofocus required></label><label>كلمة المرور<input type="password" name="pw" autocomplete="current-password" required></label><button>دخول</button></form>
  <p class="mu" style="font-size:13px;margin:4px 0 0">كلمة المرور تعيّنها أنت من رابط الدعوة الذي وصلك. نسيتها؟ اطلب من الأدمن الرئيسي رابطاً جديداً.</p>
  <details style="margin-top:14px"<?= ($_POST['act'] ?? '') === 'send_code' ? ' open' : '' ?>><summary>الدخول برمز على إيميل سجما</summary>
  <form method="post" style="display:grid;gap:12px;margin-top:10px"><input type="hidden" name="act" value="send_code"><label>البريد الرسمي<input type="email" name="email" placeholder="name@<?= e(SIGMA_MAIL_DOMAIN) ?>" dir="ltr" autocomplete="username" required></label><button class="s">أرسل رمز الدخول</button></form></details>
  <?php if ($pwOn): ?><details><summary>دخول طوارئ بكلمة المرور</summary><form method="post" style="display:grid;gap:10px;margin-top:10px"><input type="hidden" name="act" value="login"><input type="password" name="pw" placeholder="كلمة المرور" autocomplete="current-password" required><button class="s">دخول</button></form></details><?php endif; ?>
<?php endif; ?>
 </div></section>
</div>
<?php else: ?>
<?php // the to-do list feeds the home screen, the alerts bell on every page and the «يحتاج انتباهك اليوم» box (Ahmed, 20 Dec 2026)
 $todo = [];
 $fleetOn = can('eq') || can('docs');
 if ($fleetOn) { $flEq = fl_eq(); $flSt = array_count_values(array_column($flEq, 'status')); $flAl = fl_alerts(); $flEqAll = $flEq; $flDr = fl_drivers();
  foreach ($flAl as $a) { $own = $a['owner'] === 'drv' ? ($flDr[$a['oid']] ?? null) : ($flEqAll[$a['oid']] ?? null); if (!$own) continue; $kl = fl_doc_label($a['owner'], $a['kind']);
   $todo[] = [$a['st'] === 'expired' ? 'dg' : 'wr', $a['st'] === 'expired' ? 'وثيقة معدة منتهية' : 'وثيقة تنتهي قريباً', fl_no($own) . ' · ' . $own['name'], $kl, ($a['st'] === 'expired' ? 'انتهت ' : 'تنتهي ') . strip_tags(ard($a['exp'])), $a['st'] === 'expired' ? 'dg' : '', '?p=docs&o=' . $a['owner'] . ':' . $a['oid'], 'تحديث الورقة']; } }
 foreach ($lateC as $c) $todo[] = ['dg', 'دفعة متأخرة', $c['name'], $c['count'] . ' دفعة بإجمالي ' . number_format($c['amount'], 2) . ' ريال', 'متأخر ' . $c['days'] . ' يوم', 'dg', '?p=pay&f=late', 'متابعة الدفعة'];
 foreach ($expiring as $x) if ($x['exp'] < $today) $todo[] = ['dg', 'مستند منتهي', $x['co'], $x['title'], 'انتهى ' . strip_tags(ard($x['exp'])), 'dg', '?p=co&c=' . $x['c'], 'تجديد المستند'];
 foreach ($pay as $r) if ($r['st'] === 'soon') $todo[] = ['wr', 'دفعة قريبة', $r['name'], $r['label'] . ' · ' . number_format($r['amount'], 2) . ' ريال', 'تستحق ' . strip_tags(ard($r['due'])), '', '?p=pay&f=soon', 'تسجيل الدفع'];
 if (can('req')) foreach (sd_states() as $sqid => $sst) foreach ($sst['changes'] ?? [] as $chg) if ($chg['state'] === 'open') $todo[] = ['wr', 'طلب تعديل من العميل', $chg['name'], mb_substr($chg['text'], 0, 80), strip_tags(ard(substr($chg['at'], 0, 10))), '', '?q=' . $sqid . '#flow', 'مراجعة الطلب'];
 if (can('co', 'edit')) { require_once __DIR__ . '/../api/cr-lib.php'; $crReqs = array_column($reqs, null, 'id'); foreach (cr_pending() as $crq => $crd) if (isset($crReqs[$crq])) $todo[] = ['wr', 'سجل تجاري بانتظار المراجعة', ($crReqs[$crq]['name'] ?? '') ?: 'عميل بدون اسم', ($crd['by'] === 'client' ? 'رفعه العميل' : 'رفعه ' . $crd['by']) . ' · ' . ($crReqs[$crq]['no'] ?? ''), strip_tags(ard(substr($crd['at'], 0, 10))), '', '?q=' . $crq . '#cr', 'مراجعة واعتماد'];
   $crCls = crm_clients(); foreach (cr_pending(CR_CL) as $crk => $crd) { $crc = $crd['cid'] ?? ''; if ($crc !== '' && !isset($crCls[$crc])) continue;
     $todo[] = ['wr', 'سجل تجاري بانتظار المراجعة', $crc !== '' ? $crCls[$crc]['name'] : 'عميل جديد', 'رفعه ' . $crd['by'] . ' من صفحة العملاء', strip_tags(ard(substr($crd['at'], 0, 10))), '', $crc !== '' ? '?p=cl&c=' . $crc . '#crc' : '?p=cl&crd=' . $crk, 'مراجعة واعتماد']; } }
 if (can('ctr')) foreach (sd_contracts() as $sc) if ($sc['state'] === 'uploaded') $todo[] = ['pr', 'عقد موقع بانتظار الاعتماد', $sc['req']['name'] ?? '', $sc['no'], '', '', '?p=ctr&c=' . $sc['id'], 'مراجعة العقد'];
 if (can('inv')) foreach (inv_all() as $iv) { if (inv_is_late($iv)) $todo[] = ['dg', 'فاتورة شهرية متأخرة', $iv['client'], $iv['no'] . ' · المتبقي ' . number_format($iv['T']['total'] - inv_paid_sum($iv), 2) . ' ريال', 'متأخرة ' . inv_late_days($iv) . ' يوم', 'dg', '?p=inv&i=' . $iv['id'], 'متابعة السداد'];
  elseif ($iv['state'] === 'draft' && $today >= inv_last_day($iv['month'])) $todo[] = ['wr', 'مسودة فاتورة جاهزة للإصدار', $iv['client'], $iv['cno'] . ' · ' . inv_plabel($iv['month']), 'تستحق ' . strip_tags(ard($iv['due'])), '', '?p=inv&i=' . $iv['id'], 'مراجعة وإصدار']; }
 if (can('ts', 'approve')) { $tsP = []; foreach (ts_all() as $tr) if (in_array(ts_state($tr), ['draft', 'sent'], true) && $tr['date'] < $today) $tsP[$tr['date']] = ($tsP[$tr['date']] ?? 0) + 1; ksort($tsP); if ($tsP) $todo[] = ['wr', 'تايم شيت بانتظار الاعتماد', array_sum($tsP) . ' سجل في ' . count($tsP) . ' يوم', 'أقدمها يوم ' . array_key_first($tsP), strip_tags(ard(array_key_first($tsP))), '', '?p=ts&d=' . array_key_first($tsP), 'مراجعة واعتماد']; }
 if (can('ts', 'add')) { $tsR = array_filter(ts_all(), fn($tr) => ts_state($tr) === 'rej'); if ($tsR) { usort($tsR, fn($a, $b) => strcmp($a['date'], $b['date'])); $todo[] = ['dg', 'تايم شيت مرفوض', count($tsR) . ' سجل', 'السبب: ' . mb_substr($tsR[0]['rej']['why'] ?? '', 0, 60), strip_tags(ard($tsR[0]['date'])), 'dg', '?p=ts&d=' . $tsR[0]['date'], 'تعديل وإرسال']; } }
 // warning before the month closes (final design file): days with no line for machines on a rental, and lines not yet approved
 if (can('ts')) { [$tsCm, $tsCl] = ts_close_month($today); if ($tsCm) { $tsAll2 = ts_all(); $tsMiss = array_sum(array_map('count', ts_missing($tsCm, $tsAll2, fl_eq(), $today))); $tsOpen = count(array_filter($tsAll2, fn($tr) => substr($tr['date'], 0, 7) === $tsCm && ts_state($tr) !== 'ok'));
   if ($tsMiss || $tsOpen) $todo[] = ['dg', 'إقفال شهر التايم شيت', $tsCm, ($tsMiss ? $tsMiss . ' يوم ناقص تسجيل' : '') . ($tsMiss && $tsOpen ? ' · ' : '') . ($tsOpen ? $tsOpen . ' سجل غير معتمد' : ''), 'يتقفل ' . strip_tags(ard($tsCl)), 'dg', '?p=ts&v=month&m=' . $tsCm, 'استكمال الشهر']; } }
 foreach ($reqs as $r) if (!empty($r['fu']) && $r['fu'] <= $today && !in_array($r['status'], CRM_CLOSED, true)) $todo[] = [$r['fu'] < $today ? 'dg' : 'wr', 'متابعة مستحقة', ($r['name'] ?? '') ?: 'عميل بدون اسم', ($r['fnote'] ?? '') ?: (($r['equipment'] ?? '') . (!empty($r['owner']) ? ' · ' . crm_user_name($r['owner']) : '')), 'موعدها ' . strip_tags(ard($r['fu'])), $r['fu'] < $today ? 'dg' : '', '?q=' . $r['id'] . '#crm', 'فتح الطلب'];
 if (can('eq')) foreach (fl_wait_list($reqs) as $wq) if ($wq['ready']) $todo[] = ['ok', 'أصبحت معدة متاحة لطلب انتظار', ($wq['r']['name'] ?? '') ?: 'عميل بدون اسم', implode('، ', array_map(fn($k) => FL_SITE_CATS[$k][0] ?? $k, array_keys(array_filter($wq['cats'], fn($c) => $c['free'] > 0)))) . ' · طلب ' . ($wq['r']['no'] ?? ''), 'تواصل مع العميل أولاً', '', '?p=idle#wait', 'قائمة الانتظار'];
 foreach ($reqs as $r) if ($r['status'] === 'جديد' && !isset($quotes[$r['id']])) $todo[] = ['ok', 'طلب جديد', ($r['name'] ?? '') ?: 'عميل بدون اسم', ($r['equipment'] ?? '') . ' · ' . ($r['city'] ?? ''), strip_tags(ard(substr($r['ts'], 0, 10))), '', '?q=' . $r['id'], 'إعداد عرض سعر'];
 foreach ($expiring as $x) if ($x['exp'] >= $today) $todo[] = ['wr', 'مستند ينتهي قريباً', $x['co'], $x['title'], 'ينتهي ' . strip_tags(ard($x['exp'])), '', '?p=co&c=' . $x['c'], 'فتح الملف'];
 if (sg_sees_money()) { require_once __DIR__ . '/../api/legal-lib.php'; $lgCl2 = crm_clients(); foreach (legal_open() as $lcid => $lr) if (isset($lgCl2[$lcid])) { $le0 = legal_last($lr); $todo[] = ['pr', 'قضية مفتوحة', $lgCl2[$lcid]['name'], LEGAL_ST[$lr['st']][0] . ($le0 ? ' · آخر حدث: ' . mb_substr($le0['text'], 0, 70) : ''), $le0 ? strip_tags(ard($le0['date'])) : '', '', '?p=cl&c=' . $lcid . '#legal', 'متابعة القضية']; } }
 if (can('req')) { $okC = sd_contracts(); foreach ($reqs as $r) if (($r['status'] ?? '') === 'وافق العميل') { $hasC = false; foreach ($okC as $cc) if (($cc['qid'] ?? '') === $r['id'] && ($cc['state'] ?? '') !== 'void') $hasC = true; if (!$hasC) $todo[] = ['ok', 'العميل وافق على العرض', ($r['name'] ?? '') ?: 'عميل بدون اسم', ($r['equipment'] ?? '') . ' · طلب ' . ($r['no'] ?? ''), 'لم يصدر العقد بعد', '', '?q=' . $r['id'] . '#flow', 'إصدار العقد']; } }
 if (sg_sees_money()) { require_once __DIR__ . '/../api/cfu-lib.php'; $fuCl = crm_clients(); foreach (cfu_all() as $fcid => $fr) if (isset($fuCl[$fcid])) foreach (cfu_live($fr['pr'] ?? []) as $fp) if (($fp['state'] ?? 'open') === 'open' && $fp['date'] <= $today)
  $todo[] = [$fp['date'] < $today ? 'dg' : 'wr', $fp['date'] < $today ? 'وعد سداد فات موعده' : 'وعد سداد اليوم', $fuCl[$fcid]['name'], number_format($fp['amount'], 2) . ' ريال' . (($fp['note'] ?? '') !== '' ? ' · ' . $fp['note'] : ''), strip_tags(ard($fp['date'])), $fp['date'] < $today ? 'dg' : '', '?p=cl&c=' . $fcid . '#follow', 'متابعة الوعد']; }
 // payment due dates and amounts in this month (Ahmed, 22 Dec 2026: «ومن ضمن التنبيهات تاريخ السداد والمبلغ خلال الشهر»): main admin, read-only.
 // Site instalments due within 7 days and late ones already have their own alerts above, so they are not listed twice.
 $finHF = null; if (sg_sees_money()) { require_once __DIR__ . '/../api/fin-lib.php'; $finHF = fin_board($reqs, $pay, $today); $mS = substr($today, 0, 8) . '01'; $mE = date('Y-m-t', strtotime($today));
  $mDue = [];
  foreach ($finHF['late'] as $x) if (($x['src'] ?? 'new') === 'old' && $x['since'] >= $mS) $mDue[] = [$x, $x['since'], true];
  foreach ($finHF['next'] as $x) if ($x['on'] <= $mE && !(($x['src'] ?? 'new') === 'new' && str_starts_with((string)$x['link'], '?p=pay') && $x['days'] <= 7)) $mDue[] = [$x, $x['on'], false];
  usort($mDue, fn($a, $b) => strcmp($a[1], $b[1]));
  foreach ($mDue as [$x, $on, $past]) $todo[] = [$past ? 'dg' : 'wr', $past ? 'سداد فات موعده هذا الشهر' : 'سداد مستحق هذا الشهر', $finHF['rows'][$x['key']]['name'] ?? '—', $x['what'] . ' · ' . number_format($x['amount'], 2) . ' ريال', ($past ? 'كان يستحق ' : 'يستحق ') . strip_tags(ard($on)), $past ? 'dg' : '', $x['link'], 'فتح']; }
 if ($noDate) $todo[] = ['pr', 'دفعات بدون موعد', $noDate . ' دفعة', 'حدّد مواعيدها ليشتغل تنبيه المتأخرات', '', '', '?p=pay&f=nodate', 'تحديد المواعيد'];
 // final design file (20 Dec 2026): counts with a direct action for what blocks the work: papers not uploaded, unverified clients,
 // equipment without a default price, missing company payment details, and two-step sign-in for the main admin
 if ($fleetOn) { $flDocs = fl_docs(); $msE = 0; $msD = 0; $paperK = fn($ks) => array_diff_key($ks, ['svc' => 1, 'insp' => 1, 'bank' => 1]);
  foreach ($flEqAll as $fid => $fx) foreach ($paperK(fl_doc_kinds('eq', $fx)) as $fk => $_) if (fl_doc_state(fl_doc_of($flDocs, 'eq', $fid, $fk)) === 'missing') $msE++;
  foreach ($flDr as $fid => $fx) foreach ($paperK(FL_DOCS_DRV) as $fk => $_) if (fl_doc_state(fl_doc_of($flDocs, 'drv', $fid, $fk)) === 'missing') $msD++;
  if ($msE + $msD) $todo[] = ['pr', 'أوراق رسمية غير مرفوعة', ($msE + $msD) . ' ورقة', $msE . ' للمعدات · ' . $msD . ' للسواقين', '', '', '?p=docs', 'رفع الأوراق']; 
  // oil change by hours / kilometres (22 Dec 2026)
  $mtA = mt_all(); $mtL = 0; $mtS = 0; foreach ($flEqAll as $fx) { if (!is_array($fx)) continue; $mst = mt_state($fx, $mtA)['st']; if ($mst === 'late') $mtL++; elseif ($mst === 'soon') $mtS++; }
  if ($mtL + $mtS) $todo[] = [$mtL ? 'dg' : 'wr', 'تغيير الزيت', ($mtL + $mtS) . ' معدة', ($mtL ? $mtL . ' فات موعدها' : '') . ($mtL && $mtS ? ' · ' : '') . ($mtS ? $mtS . ' اقترب موعدها' : ''), '', $mtL ? 'dg' : '', '?p=meter', 'العدادات']; }
 if (can('co')) { $unv = 0; foreach (crm_clients() as $ucl) if (($ucl['level'] ?? 'new') === 'new') $unv++; if ($unv) $todo[] = ['wr', 'عملاء غير موثقين', $unv . ' عميل', 'وثّقهم برفع السجل التجاري وقراءة QR', '', '', '?p=cl&l=new', 'توثيق العملاء']; }
 if (can('set')) { $rtE = sigma_rates()['eq']; $noPr = 0; foreach (SIGMA_EQ as $rm => $_) if (!array_filter(array_map('floatval', (array)($rtE[$rm] ?? [])))) $noPr++; if ($noPr) $todo[] = ['wr', 'معدات بدون سعر افتراضي', $noPr . ' من ' . count(SIGMA_EQ) . ' موديل', 'أي عرض يصدر قبل تسعيرها يطلع بسعر صفر', '', '', '?rates=1', 'إدخال الأسعار']; }
 if (sg_is_admin() && ($pmis = sd_pay_missing())) $todo[] = ['dg', 'بيانات الحساب البنكي ناقصة', implode('، ', $pmis), 'العروض والعقود لا تصدر قبل إكمالها', '', 'dg', '?p=stamp', 'إكمال البيانات'];
 // tasks directed to me (Ahmed, 24 Dec 2026): new, due today or late, until I mark them done
 foreach (tk_all() as $tkx) if (($tkx['st'] ?? '') !== 'done' && in_array(sg_me()['id'] ?? '', (array)($tkx['to'] ?? []), true) && (($tkx['st'] ?? '') === 'new' || (($tkx['due'] ?? '') !== '' && $tkx['due'] <= $today))) {
  $tkL = tk_late($tkx, $today); $todo[] = [$tkL || ($tkx['prio'] ?? '') === 'urgent' ? 'dg' : 'wr', $tkL ? 'مهمة متأخرة' : 'مهمة موجّهة إليك', $tkx['title'], 'من ' . ($tkx['by_name'] ?? '') . ' · ' . (TK_PRIO[$tkx['prio']][0] ?? 'عادي'), ($tkx['due'] ?? '') !== '' ? ($tkL ? 'كان موعدها ' : 'موعدها ') . strip_tags(ard($tkx['due'])) : '', $tkL ? 'dg' : '', '?p=task&t=' . $tkx['id'] . '#t-' . $tkx['id'], 'فتح المهمة']; }
 if (sg_is_admin() && !sg_totp_enabled()) $todo[] = ['pr', 'التحقق بخطوتين غير مفعّل', 'حساب الأدمن الرئيسي', 'فعّله من الدخول والأمان بتطبيق المصادقة على جوالك', '', '', '?p=acc#sec', 'تفعيل'];
?>
<div class="app<?= $NAV ? ' nb' : '' ?>">
<aside class="side" id="side" aria-label="القائمة">
 <div class="brand"><img src="../logo-lg.webp" alt="سجما المعمارية للمقاولات العامة" width="694" height="408"><small>لوحة الإدارة</small></div>
 <nav class="nav" aria-label="القائمة الرئيسية"><?php // seven sections; the open one is the current page's, and hovering or focusing a section opens its pages
 $nvG = []; foreach ($NAV as $k => $n) if (!in_array($k, ['find', 'sales', 'notif', 'credits'], true)) $nvG[$n[3]][$k] = $n; $nvI = 0;
 $nvA = function ($k, $l, $d) use ($page, $lateC, $expiring) { return '<a href="' . ($k === 'home' ? './' : ($k === 'rates' ? '?rates=1' : '?p=' . $k)) . '"' . ($k === $page ? ' aria-current="page"' : '') . '>' . ico($d, 18) . '<span>' . $l . '</span>' . ($k === 'pay' && $lateC ? '<span class="cnt" title="عملاء متأخرون">' . count($lateC) . '</span>' : '') . ($k === 'co' && $expiring ? '<span class="cnt wr" title="مستندات تنتهي خلال 30 يوماً">' . count($expiring) . '</span>' : '') . '</a>'; };
 $nvIco = ['العمل' => 'M4 7h16v13H4zM9 7V4h6v3', 'التشغيل' => 'M3 17h18M5 17l2-6h8l3 3v3M7 18.5a1.5 1.5 0 1 0 0-.01M17 18.5a1.5 1.5 0 1 0 0-.01', 'الحسابات' => 'M4 20h16M6 16V10M11 16V6M16 16v-4', 'العملاء والفريق' => 'M9 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM3 20c.7-3.5 3-5 6-5s5.3 1.5 6 5M17 11a2.5 2.5 0 1 0 0-5M21 20c-.4-2.5-1.8-4-4-4.5', 'التقارير' => 'M4 4h16v16H4zM8 15v-3M12 15V9M16 15v-5', 'الإعدادات' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19 12l2-1-2-4-2 .5-1.5-1L15 4h-6l-.5 2.5-1.5 1L5 7l-2 4 2 1v0l-2 1 2 4 2-.5 1.5 1L9 20h6l.5-2.5 1.5-1 2 .5 2-4z'];
 foreach ($nvG as $g => $items) {
  if (count($items) === 1 && $g === 'الرئيسية') { echo $nvA('home', $items['home'][0], $items['home'][1]);
   // «المبيعات» like Qoyod's menu (Ahmed, 20 Dec 2026): each row opens its list, and the + beside it opens a new one where the site makes one
   $slV = $page === 'sales' ? (string)($_GET['v'] ?? 'inv') : ''; $slS = [
    ['sales', 'العملاء', '?p=sales&v=cl', isset($NAV['cl']) ? '?p=cl#new' : '', 'M9 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM3 20c.7-3.5 3-5 6-5s5.3 1.5 6 5M17 11a2.5 2.5 0 1 0 0-5M21 20c-.4-2.5-1.8-4-4-4.5', $slV === 'cl'],
    ['sales', 'عروض الأسعار', '?p=sales&v=qt', '?p=req#add', 'M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6', $slV === 'qt'],
    ['sales', 'العقود', '?p=sales&v=ctr', isset($NAV['lg']) ? '?p=lg#addc' : '', 'M6 3h9l4 4v14H6zM9 12h7M9 16h5M14 3v4h4', $slV === 'ctr'],
    ['sales', 'فواتير المبيعات', '?p=sales&v=inv', isset($NAV['inv']) ? '?p=inv#mk' : '', 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6M9 16h3', $slV === 'inv'],
    ['sales', 'الإشعارات الدائنة', '?p=sales&v=crn', '', 'M6 3h12v18H6zM9 9h6M9 13h6M10 17h4', $slV === 'crn'],
    ['sales', 'سندات العملاء', '?p=sales&v=rcpt', isset($NAV['money']) ? '?p=money&tab=rcpt&new=rv' : '', 'M4 6h16v12H4zM8 10h8M8 14h5', $slV === 'rcpt']];
   $slS = array_filter($slS, fn($r) => isset($NAV[$r[0]]));
   if ($slS) { $slOn = (bool)array_filter($slS, fn($r) => $r[5]); $nvI++;
    echo '<div class="ng ngs' . ($slOn ? ' on' : '') . '"><button type="button" class="ngh" aria-expanded="' . ($slOn ? 'true' : 'false') . '" aria-controls="ng' . $nvI . '">' . ico('M12 3v18M16 7.5c0-1.5-1.8-2.5-4-2.5s-4 1-4 2.5 1.8 2.3 4 2.5 4 1 4 2.5-1.8 2.5-4 2.5-4-1-4-2.5', 18) . '<span>المبيعات</span><i aria-hidden="true"></i></button><div class="ns" id="ng' . $nvI . '">';
    foreach ($slS as [$k, $l, $h, $nw, $d, $cur]) echo '<div class="nsr"><a href="' . e($h) . '"' . ($cur ? ' aria-current="page"' : '') . '>' . ico($d, 18) . '<span>' . $l . '</span></a>' . ($nw !== '' ? '<a class="nsp" href="' . e($nw) . '" title="' . $l . ': جديد" aria-label="' . $l . ': جديد">+</a>' : '') . '</div>';
    echo '</div></div>'; }
   continue; }
  $on = isset($items[$page]); $nvI++;
  echo '<div class="ng' . ($on ? ' on' : '') . '"><button type="button" class="ngh" aria-expanded="' . ($on ? 'true' : 'false') . '" aria-controls="ng' . $nvI . '">' . ico($nvIco[$g] ?? 'M4 6h16M4 12h16M4 18h16', 18) . '<span>' . $g . '</span><i aria-hidden="true"></i></button><div class="ns" id="ng' . $nvI . '">';
  foreach ($items as $k => [$l, $d]) echo $nvA($k, $l, $d);
  echo '</div></div>'; } ?></nav>
 <script>(()=>{let M={};try{M=JSON.parse(localStorage.getItem('sg-nav')||'{}')||{}}catch(e){}const key=b=>(b.querySelector('span')||b).textContent.trim();
document.querySelectorAll('.ngh').forEach(b=>{const g=b.parentNode,k=key(b);if(g.querySelector('[aria-current]'))g.classList.add('cur');if(k in M&&!g.classList.contains('cur')){g.classList.toggle('on',!!M[k]);b.setAttribute('aria-expanded',!!M[k])}
 b.addEventListener('click',()=>{const o=!g.classList.contains('on');g.classList.toggle('on',o);b.setAttribute('aria-expanded',o);M[k]=o?1:0;try{localStorage.setItem('sg-nav',JSON.stringify(M))}catch(e){}})})})();</script>
 <div class="side-f">
  <div class="who"><span class="av"><?= e(mb_substr(sg_me()['name'] ?? $who, 0, 1)) ?></span><span><?= e((function_exists('tk_title') ? tk_title(sg_me() ?? []) : '') ?: (SG_ROLES[sg_me()['role'] ?? ''] ?? 'داخل باسم')) ?><b><?= e(sg_me()['name'] ?? $who) ?></b></span></div>
  <form method="post"><?= $hid('logout') ?><button>تسجيل الخروج</button></form>
  <?= $wkd ?>
  <a class="credl" href="?p=credits">حقوق التصميم</a>
 </div>
</aside>
<div class="main">
<?php if ($NAV): $tdN = count($todo); $tdD = count(array_filter($todo, fn($t) => $t[0] === 'dg'));
 $fab = array_filter(['req' => [can('req'), '?p=req#add', 'طلب أو عرض سعر جديد'], 'pay' => [can('pay'), '?p=pay&f=open', 'تسجيل دفعة من عميل'], 'ts' => [can('ts'), '?p=ts', 'تايم شيت اليوم'], 'led' => [sg_is_admin(), '?p=led#mv', 'حركة حساب أو عهدة'], 'lg' => [sg_is_admin(), '?p=lg#addp', 'دفعة أو عقد يدوي'], 'eq' => [can('eq'), '?p=eq', 'حالة معدة']], fn($x) => $x[0]); ?>
<div class="gbar"><button type="button" class="navb" id="navb" aria-controls="side" aria-expanded="false" title="القائمة"><?= ico('M4 6h16M4 12h16M4 18h16', 20) ?><span class="sr">فتح القائمة</span></button><form class="gs" role="search" method="get" action="./"><input type="hidden" name="p" value="find"><label><span class="sr">ابحث في الأدمن</span><?= ico('M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-5-5', 17) ?><input type="search" name="s" value="<?= e($page === 'find' ? (string)($_GET['s'] ?? '') : '') ?>" placeholder="ابحث باسم عميل، رقم جوال، رقم عقد أو فاتورة، أو كود معدة" maxlength="80" autocomplete="off"></label></form>
 <?php // the bell: this user's own notifications first (Ahmed, 24 Dec 2026: «لكل موظف يكون في اشعارات خاصه بيه»), then today's list
 $ntMe = sg_me()['id'] ?? ''; $ntL = $ntMe !== '' ? array_slice(nt_mine($ntMe), 0, 8) : []; $ntU = $ntMe !== '' ? nt_unread($ntMe) : 0; ?>
 <details class="bellw"><summary class="bell<?= $ntU || $tdD ? ' dg' : '' ?>" title="الإشعارات"><?= ico('M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 20a2 2 0 0 0 4 0', 19) ?><span class="sr">الإشعارات</span><?= $ntU ? '<b class="num">' . $ntU . '</b>' : ($tdN ? '<b class="num">' . $tdN . '</b>' : '') ?></summary>
 <div class="bellm"><div class="bellh"><b>إشعاراتي</b><?php if ($ntU && !sg_previewing()): ?><form method="post"><?= $hid('nt_read') ?><button class="gh sm">تمت قراءة الكل</button></form><?php endif; ?></div>
 <?php if (!$ntL) echo '<p class="mu bell0">لا توجد إشعارات خاصة بك بعد.</p>'; else { echo '<ul class="belll">'; foreach ($ntL as $nx) echo '<li' . (empty($nx['read']) ? ' class="un"' : '') . '><a href="?p=task&amp;t=' . e($nx['tid']) . '#t-' . e($nx['tid']) . '"><small>' . e(NT_KIND[$nx['k']] ?? 'إشعار') . ' · ' . ard(date('Y-m-d', strtotime($nx['at']))) . ' · <span class="num" dir="ltr">' . e(date('H:i', strtotime($nx['at']))) . '</span></small><b>' . e($nx['title']) . '</b><span>' . e($nx['line']) . '</span></a></li>'; echo '</ul>'; } ?>
 <div class="bellf"><a href="?p=notif">كل إشعاراتي</a><a href="./#todo">يحتاج انتباهك اليوم<?= $tdN ? ' (<span class="num">' . $tdN . '</span>)' : '' ?></a></div></div></details>
 <?php $lq = $_GET; $lq['lang'] = $sgLang === 'en' ? 'ar' : 'en'; ?><a class="lng" href="?<?= e(http_build_query($lq)) ?>" title="<?= $sgLang === 'en' ? 'العربية' : 'English' ?>" lang="<?= $sgLang === 'en' ? 'ar' : 'en' ?>"><?= $sgLang === 'en' ? 'عربي' : 'EN' ?></a>
 <button type="button" class="thm" id="thm" title="الوضع الليلي / النهاري" aria-label="تبديل الوضع الليلي والنهاري"><span class="i-moon"><?= ico('M21 13A9 9 0 1 1 11 3a7 7 0 0 0 10 10z', 18) ?></span><span class="i-sun"><?= ico('M12 4V2M12 22v-2M4 12H2M22 12h-2M5.6 5.6 4.2 4.2M19.8 19.8l-1.4-1.4M5.6 18.4l-1.4 1.4M19.8 4.2l-1.4 1.4M12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10z', 18) ?></span></button>
 <script>document.getElementById('thm').onclick=()=>{const r=document.documentElement,t=r.dataset.theme==='dark'?'light':'dark';r.dataset.theme=t;try{localStorage.setItem('sg-theme',t)}catch(e){}};</script></div>
<div class="navx" id="navx" hidden></div>
<script>(()=>{const h=document.documentElement,b=document.getElementById('navb'),x=document.getElementById('navx'),sd=document.getElementById('side');
const set=o=>{h.classList.toggle('nav-open',o);b.setAttribute('aria-expanded',o);x.hidden=!o;if(o){const f=sd.querySelector('[aria-current],a,button');f&&f.focus()}else if(document.activeElement&&sd.contains(document.activeElement))b.focus()};
b.addEventListener('click',()=>set(!h.classList.contains('nav-open')));x.addEventListener('click',()=>set(false));
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&h.classList.contains('nav-open'))set(false)});
sd.addEventListener('click',e=>{if(e.target.closest('a'))set(false)});
matchMedia('(min-width:901px)').addEventListener&&matchMedia('(min-width:901px)').addEventListener('change',m=>{if(m.matches)set(false)})})();</script>
<?php if ($fab && !sg_previewing()): ?><details class="fab"><summary><?= ico('M12 5v14M5 12h14', 20) ?><span>تسجيل حركة</span></summary><div class="fabm"><?php foreach ($fab as [$_o, $u, $l]) echo '<a href="' . $u . '">' . $l . '</a>'; ?></div></details><?php endif; ?>
<?php endif; ?>
<?php if (sg_previewing()): ?><div class="preview"><span>معاينة: أنت ترى اللوحة كما يراها <b><?= e($_SESSION['as']['label']) ?></b>. الحفظ متوقف في المعاينة.</span><form method="post"><?= $hid('as_off') ?><button class="sm">إنهاء المعاينة</button></form></div><?php endif; ?>
<?php if (!$NAV): ?><main class="body"><?php if ($msg) echo '<p class="msg e">' . e($msg) . '</p>'; ?><div class="card empty">لم تُمنح لحسابك صلاحيات بعد. تواصل مع الأدمن الرئيسي.</div></main>
<?php elseif ($page === 'home'): $g30 = $geoCount($since(29));
 $AR_D = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
 $hour = (int)date('G'); include __DIR__ . '/mod/home.part.php'; ?>

<?php elseif ($page === 'pay'): $f = preg_replace('/[^a-z]/', '', $_GET['f'] ?? 'open');
 $FT = ['open' => 'غير مدفوعة', 'late' => 'متأخرة', 'soon' => 'خلال 7 أيام', 'nodate' => 'بدون موعد', 'paid' => 'مدفوعة', 'all' => 'الكل'];
 if (!isset($FT[$f])) $f = 'open';
 $list = array_filter($pay, fn($r) => $f === 'all' || ($f === 'open' ? $r['st'] !== 'paid' : $r['st'] === $f));
 $paySet = sigma_json('pay-settings.json', ['mail' => 1]);
 // old work (main admin only, read-only): its collections show with the paid instalments; edited on its own page
 $lgP = []; $lgMonP = 0; $lgCl = []; $lgCtr = [];
 if (sg_sees_money()) { require_once __DIR__ . '/../api/legacy-lib.php'; $lgD = lg_all(); $lgP = $lgD['pay']; $lgCtr = $lgD['ctr']; uasort($lgP, fn($a, $b) => strcmp($b['date'], $a['date'])); $lgMonP = lg_month_paid($lgD, substr($today, 0, 7)); $lgCl = crm_clients(); }
 $lgShow = in_array($f, ['paid', 'all'], true) ? $lgP : [];
 // every invoice too (Ahmed, 23 Dec 2026: «ليه مسجل هنا غير في الصفحه الرائيسه» → «ابنيها»): for the main admin the page shows what the home
 // screen and «الملخص المالي» show (Qoyod invoices, invoices typed on the site, monthly invoices and contract instalments), from the same fin_board.
 // Contract instalments keep their own rows; the other due amounts, and the money that came in, are added beside them. Read-only.
 $XR = []; $PF = null; $LC = []; $pmon = substr($today, 0, 7); $pmTot = null;
 if (sg_sees_money()) { require_once __DIR__ . '/../api/fin-lib.php'; $PF = fin_board($reqs, $pay, $today); $pcl = $lgCl ?: crm_clients();
  foreach ($PF['late'] as $x) if (!str_starts_with($x['link'], '?p=pay')) $XR[] = ['st' => 'late', 'k' => $x['key'], 'what' => $x['what'], 'amount' => $x['amount'], 'due' => $x['since'], 'days' => $x['days'], 'o' => $x['o'] ?? '', 'u' => $x['link'], 'paid' => ''];
  foreach ($PF['next'] as $x) if (!str_starts_with($x['link'], '?p=pay')) $XR[] = ['st' => $x['days'] <= 7 ? 'soon' : 'later', 'k' => $x['key'], 'what' => $x['what'], 'amount' => $x['amount'], 'due' => $x['on'], 'days' => $x['days'], 'o' => $x['o'] ?? '', 'u' => $x['link'], 'paid' => ''];
  foreach ($PF['col'] as $x) if (!str_starts_with($x['u'], '?p=pay') && !str_starts_with($x['src'], 'lg:pay:')) $XR[] = ['st' => 'paid', 'k' => $x['key'], 'what' => $x['w'], 'amount' => $x['a'], 'due' => '', 'days' => 0, 'o' => '', 'u' => $x['u'], 'paid' => $x['d']];
  $lateSum = $PF['T']['late']; $soonSum = 0.0; foreach ($PF['next'] as $x) if ($x['days'] <= 7) $soonSum += $x['amount'];
  $pmTot = 0.0; foreach ($PF['col'] as $x) if (substr($x['d'], 0, 7) === $pmon) $pmTot += $x['a'];
  // late clients from every source, the longest wait first
  foreach ($PF['late'] as $x) { $cid = str_starts_with($x['key'], 'c:') ? substr($x['key'], 2) : ''; $c = &$LC[$x['key']];
   $c = $c ?? ['name' => $PF['rows'][$x['key']]['name'] ?? '—', 'phone' => (string)($pcl[$cid]['phone'] ?? ''), 'items' => [], 'days' => 0, 'amount' => 0.0, 'count' => 0];
   $c['items'][] = $x; $c['days'] = max($c['days'], $x['days']); $c['amount'] += $x['amount']; $c['count']++; unset($c); }
  uasort($LC, fn($a, $b) => $b['days'] <=> $a['days']); }
 $xIn = fn($k, $r) => $k === 'all' || ($k === 'open' ? $r['st'] !== 'paid' : $r['st'] === $k);
 $xList = array_values(array_filter($XR, fn($r) => $xIn($f, $r)));
 usort($xList, fn($a, $b) => $f === 'paid' ? strcmp($b['paid'], $a['paid']) : ([$a['st'] === 'paid', $a['st'] !== 'late', $a['due']] <=> [$b['st'] === 'paid', $b['st'] !== 'late', $b['due']])); ?>
<header class="top"><div class="tt"><h1>الدفعات والمتأخرات</h1><p><?= $PF ? 'كل المبالغ المستحقة على العملاء في مكان واحد: فواتير قيود، والفواتير المسجلة في الموقع، ودفعات العقود، بنفس أرقام الرئيسية و«الملخص المالي». السداد يُسجّل بسند قبض من «تسجيل سداد».' : 'دفعات العقود حسب ما وافق عليه العميل. الدفعة تصبح مدفوعة فقط بسند قبض على فاتورة العقد، من «تسجيل دفعة».' ?></p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<div class="kpis">
 <a class="kpi dg" href="?p=pay&f=late"><span>المتأخر</span><b><?= number_format($lateSum, 2) ?></b><small>ريال · <?= $PF ? $PF['T']['lateC'] : count($lateC) ?> عميل</small></a>
 <a class="kpi wr" href="?p=pay&f=soon"><span>مستحق خلال 7 أيام</span><b><?= number_format($soonSum, 2) ?></b><small>ريال</small></a>
 <a class="kpi ok" href="?p=pay&f=paid"><span>محصّل هذا الشهر</span><b><?= number_format($pmTot ?? ($paidMonth + $lgMonP), 2) ?></b><small>ريال<?= $lgMonP ? ' · منها ' . number_format($lgMonP, 2) . ' من الدفعات المُدخلة يدوياً' : '' ?></small></a>
 <a class="kpi" href="?p=pay&f=nodate"><span>دفعات بدون موعد</span><b><?= $noDate ?></b><small>حدّد مواعيدها من الجدول</small></a>
</div>
<?php if ($PF && $LC): ?>
<section class="card"><h2>العملاء المتأخرون <span class="mu">الأكثر تأخيراً أولاً</span></h2>
<div class="tbl"><table><thead><tr><th>العميل</th><th>المبالغ المتأخرة</th><th>أطول تأخير</th><th>المبلغ المتأخر</th><th></th></tr></thead><tbody>
<?php foreach ($LC as $k => $c): $wa = sigma_phone_wa($c['phone']); $txt = 'السلام عليكم' . ($c['name'] !== '—' ? ' ' . $c['name'] : '') . "،\nنذكّركم بوجود " . ($c['count'] > 1 ? $c['count'] . ' مبالغ مستحقة' : 'مبلغ مستحق') . ' بإجمالي ' . qs_money($c['amount']) . " ريال:\n" . implode("\n", array_map(fn($r) => '- ' . $r['what'] . ': ' . qs_money($r['amount']) . ' ريال، موعده ' . $r['since'], $c['items'])) . "\nإذا تم التحويل فنرجو إرسال صورة الإيصال.\nشكراً لكم، سجما المعمارية للمقاولات العامة"; ?>
<tr><td><b><a href="<?= e($PF['rows'][$k]['link'] ?? '#') ?>"><?= e($c['name']) ?></a></b><?= $c['phone'] !== '' ? '<span class="l2 en">' . e($c['phone']) . '</span>' : '' ?></td><td><?= implode('<br>', array_map(fn($r) => e($r['what']) . ' <small class="mu">· ' . money($r['amount']) . '</small>', array_slice($c['items'], 0, 4))) . ($c['count'] > 4 ? '<br><small class="mu">و' . ($c['count'] - 4) . ' غيرها</small>' : '') ?></td>
<td><span class="pill dg"><?= $c['days'] ?> يوم</span></td><td><b><?= money($c['amount']) ?></b> <small class="mu">ريال</small></td>
<td class="act"><?= $wa ? '<a class="btn wa sm" href="https://wa.me/' . e($wa) . '?text=' . rawurlencode($txt) . '" target="_blank" rel="noopener">تذكير على واتساب</a>' : '<small class="mu">لا يوجد جوال</small>' ?></td></tr>
<?php endforeach; ?></tbody></table></div></section>
<?php elseif ($lateC): ?>
<section class="card"><h2>العملاء المتأخرون <span class="mu">الأكثر تأخيراً أولاً</span></h2>
<div class="tbl"><table><thead><tr><th>العميل</th><th>الدفعات المتأخرة</th><th>أطول تأخير</th><th>المبلغ المتأخر</th><th></th></tr></thead><tbody>
<?php foreach ($lateC as $c): $wa = sigma_phone_wa($c['phone']); $txt = pay_reminder_text($c['items'][0] + ['amount' => $c['items'][0]['amount']]); if ($c['count'] > 1) $txt = 'السلام عليكم ' . ($c['name'] !== '—' ? $c['name'] : '') . "،\nنذكّركم بوجود " . $c['count'] . ' دفعات مستحقة بإجمالي ' . qs_money($c['amount']) . " ريال:\n" . implode("\n", array_map(fn($r) => '- ' . $r['label'] . ' (طلب ' . $r['no'] . '): ' . qs_money($r['amount']) . ' ريال، موعدها ' . $r['due'], $c['items'])) . "\nإذا تم التحويل فنرجو إرسال صورة الإيصال.\nشكراً لكم، سجما المعمارية للمقاولات العامة"; ?>
<tr><td><b><?= e($c['name']) ?></b><span class="l2 en"><?= e($c['phone']) ?></span></td><td><?= implode('<br>', array_map(fn($r) => e($r['label']) . ' <small class="mu">· طلب ' . e($r['no']) . '</small>', $c['items'])) ?></td>
<td><span class="pill dg"><?= $c['days'] ?> يوم</span></td><td><b><?= money($c['amount']) ?></b> <small class="mu">ريال</small></td>
<td class="act"><?= $wa ? '<a class="btn wa sm" href="https://wa.me/' . e($wa) . '?text=' . rawurlencode($txt) . '" target="_blank" rel="noopener">تذكير على واتساب</a>' : '<small class="mu">لا يوجد جوال</small>' ?></td></tr>
<?php endforeach; ?></tbody></table></div></section>
<?php endif; ?>
<section class="card"><h2>كل الدفعات</h2>
<div class="bar"><nav class="tabs" aria-label="تصفية الدفعات"><?php foreach ($FT as $k => $l) echo '<a href="?p=pay&f=' . $k . '"' . ($k === $f ? ' aria-current="page"' : '') . '>' . $l . ' <span class="num">' . (count(array_filter($pay, fn($r) => $k === 'all' || ($k === 'open' ? $r['st'] !== 'paid' : $r['st'] === $k))) + (in_array($k, ['paid', 'all'], true) ? count($lgP) : 0) + count(array_filter($XR, fn($r) => $xIn($k, $r)))) . '</span></a>'; ?></nav></div>
<?php if (!$pay && !$lgP && !$XR): ?><div class="empty">لا توجد دفعات بعد. تظهر الدفعات هنا بعد موافقة العميل على العرض، ما دام الطلب غير ملغي.</div>
<?php elseif (!$list && !$lgShow && !$xList): ?><div class="empty">لا توجد دفعات في هذا التصنيف.</div>
<?php else: ?><div class="tbl"><table><thead><tr><th>العميل والطلب</th><th>الدفعة</th><th>المبلغ (ريال)</th><th>الاستحقاق</th><th>الحالة</th><th>السداد</th><th></th></tr></thead><tbody>
<?php foreach ($list as $r): $eid = 'e-' . $r['id'] . '-' . (int)$r['i']; ?><tr>
<td><b><?= e($r['name']) ?></b><span class="l2">طلب <a href="?q=<?= e($r['id']) ?>"><?= e($r['no']) ?></a> · <?= e($r['eq']) ?></span></td>
<td><?= e($r['label']) ?><span class="l2 num"><?= e(qs_num($r['pct'])) ?>%</span></td><td><b><?= money($r['amount']) ?></b></td>
<td><?= $r['due'] ? ard($r['due']) : '<span class="mu">لم يحدد</span>' ?></td>
<td><span class="pill <?= PAY_LABEL[$r['st']][1] ?>"><?= $r['st'] === 'late' ? 'متأخرة ' . $r['late'] . ' يوم' : PAY_LABEL[$r['st']][0] ?></span></td>
<td><?= $r['paid'] ? ard($r['paid']) . ($r['ref'] ? '<span class="l2">مرجع <span class="en">' . e($r['ref']) . '</span></span>' : '') . ($r['file'] ? '<span class="l2"><a href="?file=pay&id=' . e($r['id']) . '&i=' . (int)$r['i'] . '" target="_blank" rel="noopener">الإيصال</a></span>' : '') . ($r['refund'] ? '<span class="l2"><span class="pill dg">رُد ' . money($r['refund']['amt']) . '</span> ' . ard($r['refund']['date']) . '</span>' : '') : '<span class="mu">—</span>' ?></td>
<td class="act"><?php if (!empty($r['ctr'])): ?><a class="btn sm" href="?p=ctr&amp;c=<?= e($r['ctr']) ?>#cpay"><?= $r['st'] === 'paid' ? 'الفواتير والسندات' : 'تسجيل دفعة' ?></a><?php else: ?><button type="button" class="s sm" data-edit="<?= $eid ?>" aria-expanded="false">تعديل الموعد</button><?php endif; ?></td></tr>
<?php if (empty($r['ctr'])): ?><tr class="ed" id="<?= $eid ?>" hidden><td colspan="7"><form method="post" class="form"><?= $hid('pay_set') ?><input type="hidden" name="id" value="<?= e($r['id']) ?>"><input type="hidden" name="i" value="<?= (int)$r['i'] ?>">
 <label>موعد الاستحقاق<input type="date" name="due" value="<?= e($r['due']) ?>"></label><p class="mu" style="font-size:13px;margin:0;align-self:center">السداد يُسجّل بسند قبض من صفحة العقد بعد إصداره.</p>


 <div class="acts"><button class="sm">حفظ الموعد</button><button type="button" class="gh sm" data-edit="<?= $eid ?>">إلغاء</button></div>
</form></td></tr><?php endif; ?>
<?php endforeach;
foreach ($lgShow as $lgp): $lc = $lgCtr[$lgp['lc'] ?? ''] ?? null; ?><tr>
<td><b><?= e($lgCl[$lgp['cid']]['name'] ?? '—') ?></b><span class="l2">دفعة يدوية<?= $lc ? ' · عقد <a href="?p=lg&amp;c=' . e($lgp['cid']) . '">' . e($lc['no'] !== '' ? $lc['no'] : mb_substr($lc['eq'], 0, 30)) . '</a>' : '' ?></span></td>
<td><?= e(LG_METHODS[$lgp['method']] ?? 'دفعة') ?></td><td><b><?= money($lgp['amount']) ?></b></td><td><span class="mu">—</span></td>
<td><span class="pill ok">مدفوعة · يدوية</span></td><td><?= ard($lgp['date']) . ($lgp['ref'] !== '' ? '<span class="l2">مرجع <span class="en">' . e($lgp['ref']) . '</span></span>' : '') ?></td>
<td class="act"><a class="btn s sm" href="?p=lg&amp;c=<?= e($lgp['cid']) ?>">فتح</a></td></tr>
<?php endforeach;
foreach ($xList as $x): ?><tr>
<td><b><a href="<?= e($PF['rows'][$x['k']]['link'] ?? '#') ?>"><?= e($PF['rows'][$x['k']]['name'] ?? '—') ?></a></b><span class="l2"><?= $x['st'] === 'paid' ? 'سند قبض' : 'فاتورة' ?></span></td>
<td><?= e($x['what']) ?></td><td><b><?= money($x['amount']) ?></b></td>
<td><?= $x['due'] !== '' ? ard($x['due']) : '<span class="mu">—</span>' ?></td>
<td><span class="pill <?= PAY_LABEL[$x['st']][1] ?>"><?= $x['st'] === 'late' ? 'متأخرة ' . $x['days'] . ' يوم' : PAY_LABEL[$x['st']][0] ?></span></td>
<td><?= $x['paid'] !== '' ? ard($x['paid']) : '<span class="mu">—</span>' ?></td>
<td class="act"><?php if ($x['st'] !== 'paid' && preg_match('/^(qy:inv|ni):/', $x['o'])): ?><a class="btn sm" href="?p=money&amp;o=<?= e(rawurlencode($x['o'])) ?>&amp;a=pay#o">تسجيل سداد</a><?php else: ?><a class="btn s sm" href="<?= e($x['u']) ?>">فتح</a><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<section class="card"><h2>الملخص اليومي على بريد الشركة <span class="pill <?= $paySet['mail'] ? 'ok' : '' ?>" style="margin-inline-start:auto"><?= $paySet['mail'] ? 'مفعّل' : 'متوقف' ?></span></h2>
<div class="bar" style="margin:0;justify-content:space-between"><p class="mu" style="margin:0;max-width:760px">كل صباح، إذا كانت هناك دفعات متأخرة أو مستحقة خلال 3 أيام، يصل ملخص بها إلى <span class="en"><?= e(implode('، ', sigma_admins())) ?></span>. وعند تسجيل أي دفعة يصل تنبيه إلى <span class="en">info@sigmaeast.com</span>.</p>
<form method="post"><?= $hid('pay_mail') ?><?php if ($paySet['mail']): ?><button class="s sm">إيقاف الملخص</button><?php else: ?><input type="hidden" name="on" value="1"><button class="sm">تفعيل الملخص</button><?php endif; ?></form></div></section>
</main>

<?php elseif ($page === 'vis'): $pd = in_array((int)($_GET['d'] ?? 30), [7, 30, 90, 365], true) ? (int)($_GET['d'] ?? 30) : 30; $G = $geoCount($since($pd - 1)); $topRg = array_key_first($G['rg']); ?>
<header class="top"><div class="tt"><h1>الزوار ومناطقهم</h1><p>من أي دولة يدخل الزوار، وداخل السعودية من أي منطقة ومدينة. نحدد المكان وقت الزيارة ولا نحفظ عنوان IP.</p></div><nav class="tabs" aria-label="الفترة"><?php foreach ([7 => '7 أيام', 30 => '30 يوماً', 90 => '90 يوماً', 365 => 'سنة'] as $k => $l) echo '<a href="?p=vis&d=' . $k . '"' . ($k === $pd ? ' aria-current="page"' : '') . '>' . $l . '</a>'; ?></nav><a class="btn s" href="?act=csv&k=visits">تصدير CSV</a></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^تم/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<div class="kpis">
 <div class="kpi"><span>زيارات</span><b><?= $G['n'] ?></b></div>
 <div class="kpi"><span>زوار مختلفون</span><b><?= count($G['u']) ?></b></div>
 <div class="kpi"><span>من داخل السعودية</span><b><?= $G['known'] ? round($G['sa'] / $G['known'] * 100) . '%' : '—' ?></b><small><?= $G['sa'] ?> زيارة</small></div>
 <div class="kpi"><span>أكثر منطقة</span><b class="t"><?= $topRg !== null ? e(geo_region_ar($topRg)) : '—' ?></b></div>
</div>
<?php if ($G['n'] && $G['known'] < $G['n']) echo '<p class="note">' . ($G['n'] - $G['known']) . ' زيارة في هذه الفترة كانت قبل تفعيل تحديد المناطق، فهي محسوبة في الأرقام وغير ظاهرة في المناطق.</p>'; ?>
<p class="note">نسب المناطق والمدن محسوبة من <?= $G['sa'] ?> زيارة من داخل السعودية معروف مكانها، ونسب الدول من <?= $G['known'] ?> زيارة معروف مكانها.<?= $G['bot'] ? ' وأُزيلت ' . $G['bot'] . ' زيارة آلية واضحة (زائر فتح أكثر من ' . VIS_BOT_DAY . ' صفحة في يوم واحد).' : '' ?></p>
<?php $VF = vis_funnel($visits, $clicks, $reqs, $since($pd - 1)); ?>
<section class="card" id="funnel"><h2>من زيارة لعقد</h2>
<div class="fnl"><?php foreach ($VF['steps'] as $i => [$lb, $n, $basis, $rate]) echo ($i ? '<span class="fnl-a" aria-hidden="true">←</span>' : '') . '<div class="fnl-s"><span>' . e($lb) . '</span><b class="num">' . $n . '</b>' . ($rate !== null ? '<small>' . $rate . '% من الفترة السابقة</small>' : '<small>&nbsp;</small>') . '<em>' . e($basis) . '</em></div>'; ?></div>
<p class="mu" style="font-size:13px;margin-bottom:0">النسبة تحت كل مرحلة = عددها ÷ عدد المرحلة السابقة في الفترة نفسها. الطلبات تشمل كل الطلبات المسجلة، من الموقع أو التي أدخلتموها أنتم.</p></section>
<?php $VL = vis_contact_clicks($clicks, $visits, $since($pd - 1)); ?>
<section class="card" id="leads"><h2>نقرات تواصل محتاجة متابعة <span class="mu"><?= count(array_filter($VL, fn($x) => !$x['lead'])) ?> من غير طلب</span></h2>
<?php if (!$VL) echo '<p class="empty">لا توجد نقرات تواصل في هذه الفترة.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>الوقت</th><th>النقرة</th><th>من أين في الموقع</th><th></th></tr></thead><tbody>
<?php foreach ($VL as $x): $eqn = vis_item_eq($x['item'] ?? ''); ?><tr><td><?= ard(substr($x['ts'], 0, 10)) ?> <span class="num mu"><?= e(substr($x['ts'], 11, 5)) ?></span></td><td><?= e(VIS_CONTACT[$x['kind']]) ?></td><td><?= e($eqn ?: (($x['item'] ?? '') !== '' ? $x['item'] : '—')) ?></td>
<td class="act"><?php if ($x['lead']): ?><a class="btn s sm" href="?q=<?= e($x['lead']['rid']) ?>">فتح الطلب</a><?php elseif (can('req', 'add') && !sg_previewing()): ?><form method="post" style="display:inline"><?= $hid('vis_lead') ?><input type="hidden" name="k" value="<?= e($x['key']) ?>"><button class="s sm">تسجيل كطلب</button></form><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div><p class="mu" style="font-size:13px;margin-bottom:0">لا يعرف الموقع اسم من ضغط ولا رقمه. «تسجيل كطلب» ينشئ طلباً فيه المصدر والمعدة ووقت النقرة، وتُكمل الاسم والجوال عند تواصله معكم.</p><?php } ?></section>
<div class="g g2">
 <section class="card"><h2>المناطق داخل السعودية</h2><?= barlist($G['rg'], 'geo_region_ar', $G['sa'], 13) ?></section>
 <section class="card"><h2>المدن داخل السعودية</h2><?= barlist($G['ct'], 'geo_city_ar', $G['sa'], 12) ?></section>
</div>
<div class="g g3">
 <section class="card"><h2>الدول</h2><?= barlist($G['cc'], 'geo_country_ar', $G['known'], 10) ?></section>
 <section class="card"><h2>الأجهزة</h2><?= barlist($G['dev'], fn($k) => DEV_AR[$k === 'm' ? 'mobile' : ($k === 'd' ? 'desktop' : $k)] ?? $k, $G['n'], 4) ?></section>
 <section class="card"><h2>مصادر الزيارات</h2><?php $rf = []; foreach ($visits as $v) if (substr($v['ts'], 0, 10) >= $since($pd - 1)) { $h = parse_url($v['ref'] ?? '', PHP_URL_HOST) ?: 'مباشر'; $rf[$h] = ($rf[$h] ?? 0) + 1; } arsort($rf); echo barlist($rf, fn($k) => $k, $G['n'], 8); ?></section>
</div>
<p class="foot">تحديد المكان تقريبي ويعتمد على شبكة الزائر. يتضمن هذا المنتج بيانات GeoLite2 من MaxMind، المتاحة على <span class="en">maxmind.com</span>.</p>

</main>

<?php elseif ($page === 'co'): $cid = preg_replace('/[^a-f0-9]/', '', $_GET['c'] ?? ''); $C = $cos[$cid] ?? null; $kf = $_GET['k'] ?? ''; ?>
<?php if ($C): ?>
<header class="top"><div class="tt"><a class="crumb" href="?p=co">→ الشركات المعتمدة</a><h1><?= e($C['name']) ?></h1><p><span class="pill pr"><?= e(CO_KINDS[$C['kind']] ?? '') ?></span><?= $C['field'] ? ' <span class="mu">· ' . e($C['field']) . '</span>' : '' ?><?= $C['cr'] ? ' <span class="mu">· سجل تجاري <span class="num">' . e($C['cr']) . '</span></span>' : '' ?></p></div><a class="btn" href="#up">+ رفع ملف</a></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; elseif (isset($_GET['up'])) echo '<p class="msg">رُفع الملف.</p>'; elseif (isset($_GET['ok'])) echo '<p class="msg">حُفظت بيانات الشركة.</p>'; ?>
<section class="card"><h2>الملفات والشهادات <span class="mu"><?= count($C['files']) ?> ملف</span></h2>
<?php if (!$C['files']): ?><p class="mu">لا توجد ملفات بعد. ارفع السجل التجاري أو شهادة الاعتماد أو العقد من النموذج أدناه.</p><?php else: ?>
<div class="tbl"><table><thead><tr><th>الملف</th><th>تاريخ الانتهاء</th><th>الحجم</th><th>رُفع</th><th></th></tr></thead><tbody>
<?php foreach (array_reverse($C['files']) as $fl): $ex = $fl['exp'] ?? ''; ?><tr><td><b><?= e($fl['title']) ?></b><span class="l2"><?= e($fl['o']) ?></span></td>
<td><?= $ex ? '<span class="pill ' . ($ex < $today ? 'dg' : ($ex <= $in30 ? 'wr' : 'ok')) . '">' . ($ex < $today ? 'انتهى ' : '') . strip_tags(ard($ex)) . '</span>' : '<span class="mu">بدون تاريخ</span>' ?></td><td class="num"><?= files_size($fl['size']) ?></td>
<td><?= ard(substr($fl['at'], 0, 10)) ?><span class="l2 en"><?= e($fl['by'] ?? '') ?></span></td>
<td class="act"><a class="btn s sm" href="?file=co&c=<?= e($cid) ?>&n=<?= e($fl['n']) ?>" target="_blank" rel="noopener">فتح</a>
<details style="display:inline-block"><summary class="btn gh sm dg">حذف</summary><form method="post" style="display:inline;margin-inline-start:6px"><?= $hid('co_file_del') ?><input type="hidden" name="c" value="<?= e($cid) ?>"><input type="hidden" name="n" value="<?= e($fl['n']) ?>"><button class="dg sm">تأكيد حذف الملف نهائياً</button></form></details></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
<h3 class="sub" id="up">رفع ملف جديد</h3>
<form method="post" enctype="multipart/form-data" class="form"><?= $hid('co_file') ?><input type="hidden" name="c" value="<?= e($cid) ?>">
 <label class="w2">اسم الملف<input name="title" placeholder="مثال: شهادة الاعتماد كمورد 2027"></label><label>تاريخ الانتهاء (اختياري)<input type="date" name="exp"></label><span></span>
 <label class="w2">الملف<input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx"></label><div class="acts" style="grid-column:span 2;align-self:end"><button>رفع الملف</button><small class="mu">PDF أو صورة أو Word أو Excel، حتى 15 ميجابايت</small></div></form>
</section>
<section class="card"><h2>بيانات الشركة</h2>
<form method="post" class="form"><?= $hid('co_save') ?><input type="hidden" name="c" value="<?= e($cid) ?>">
<?php $cf = $C; include __DIR__ . '/co-fields.php'; ?><div class="acts"><button>حفظ التعديلات</button></div></form>
<h3 class="sub">حذف الشركة</h3><div class="bar" style="margin:0;justify-content:space-between"><p class="mu" style="margin:0">يحذف بيانات الشركة وكل ملفاتها نهائياً، ولا يمكن التراجع.</p>
<details><summary class="btn gh sm dg">حذف الشركة وملفاتها</summary><form method="post" style="margin-top:6px"><?= $hid('co_del') ?><input type="hidden" name="c" value="<?= e($cid) ?>"><button class="dg sm">تأكيد حذف الشركة وكل ملفاتها نهائياً</button></form></details></div></section>
</main>
<?php else: $shown = array_filter($cos, fn($c) => $kf === '' || $c['kind'] === $kf); ?>
<header class="top"><div class="tt"><h1>الشركات المعتمدة</h1><p>ملف لكل شركة أو جهة: السجل التجاري، شهادات الاعتماد، العقود، مع تنبيه قبل انتهاء أي مستند.</p></div><a class="btn" href="#new">+ إضافة شركة</a></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; elseif (isset($_GET['del'])) echo '<p class="msg">حُذفت الشركة وملفاتها.</p>'; ?>
<div class="bar" style="margin:0"><nav class="tabs" aria-label="نوع الشركة"><a href="?p=co"<?= $kf === '' ? ' aria-current="page"' : '' ?>>الكل <span class="num"><?= count($cos) ?></span></a><?php foreach (CO_KINDS as $k => $l) echo '<a href="?p=co&k=' . $k . '"' . ($kf === $k ? ' aria-current="page"' : '') . '>' . $l . ' <span class="num">' . count(array_filter($cos, fn($c) => $c['kind'] === $k)) . '</span></a>'; ?></nav></div>
<?php if (!$shown): ?><div class="card empty">لا توجد شركات بعد. أضف أول شركة من النموذج أدناه، ثم ارفع ملفاتها.</div><?php else: ?>
<div class="co-list"><?php foreach ($shown as $k => $c): $ne = ''; foreach ($c['files'] as $fl) if (!empty($fl['exp']) && ($ne === '' || $fl['exp'] < $ne)) $ne = $fl['exp']; ?>
<a class="co" href="?p=co&c=<?= e($k) ?>"><div class="co-h"><span class="ini"><?= e(mb_substr(preg_replace('/^(شركة|مؤسسة|الشركة)\s+/u', '', $c['name']), 0, 1)) ?></span><div><h3><?= e($c['name']) ?></h3><div class="meta"><?= $c['field'] ? '<span>' . e($c['field']) . '</span>' : '' ?><?= $c['cr'] ? '<span>سجل <span class="num">' . e($c['cr']) . '</span></span>' : '' ?></div></div></div>
<div><span class="pill pr plain"><?= e(CO_KINDS[$c['kind']] ?? '') ?></span></div>
<div class="ft"><span><?= count($c['files']) ?> ملف</span><?= $ne ? '<span class="pill ' . ($ne < $today ? 'dg' : ($ne <= $in30 ? 'wr' : 'ok')) . '">' . ($ne < $today ? 'انتهى ' : 'أقرب انتهاء ') . strip_tags(ard($ne)) . '</span>' : '<span>لا توجد تواريخ انتهاء</span>' ?></div></a>
<?php endforeach; ?></div><?php endif; ?>
<section class="card" id="new"><h2>إضافة شركة أو جهة</h2>
<form method="post" class="form"><?= $hid('co_save') ?><?php $cf = []; include __DIR__ . '/co-fields.php'; ?><div class="acts"><button>إضافة ثم رفع الملفات</button></div></form></section>
</main>
<?php endif; ?>
<?php elseif ($page === 'req' && isset($_GET['q'])):
  $qid = preg_replace('/[^a-f0-9]/', '', $_GET['q']); $R = null; foreach ($reqs as $x) if ($x['id'] === $qid) $R = $x;
  $saved = $qUnsaved ?? $quotes[$qid] ?? null; $Q = $saved ?: ($R ? qs_prefill($R, sigma_rates()) : null); if ($Q) $Q += ['items' => [], 'vat' => 0, 'discount' => 0, 'validity' => 7, 'pay' => '', 'terms' => '', 'inst' => [['كامل المبلغ', 100]]]; ?>
<header class="top"><div class="tt"><a class="crumb" href="?p=req">→ الطلبات وعروض الأسعار</a><h1>عرض سعر <?= $R ? '<span class="num">' . e($R['no'] ?? $R['id']) . '</span>' : '' ?></h1><p><?= $R ? '<span class="pill">' . e($R['status']) . '</span>' : '' ?><?= $R && !empty($R['wait']['cats']) ? ' <a class="pill wr" href="?p=idle#wait">قائمة انتظار: ' . e(implode('، ', array_map(fn($k) => FL_SITE_CATS[$k][0] ?? $k, array_keys($R['wait']['cats'])))) . ' كانت محجوزة بالكامل وقت الطلب</a>' : '' ?></p></div></header>
<main class="body">
<?php if (!$R): ?><p class="msg">الطلب غير موجود.</p><?php else: $T = qs_totals($Q); $url = sigma_quote_url($qid); $issuedV = sd_latest($qid); if ($issuedV) $T = $issuedV['T'];
 $waMsg = 'السلام عليكم ' . ($R['name'] ?? '') . "،\nمرفق عرض سعر سجما لطلبكم رقم " . ($R['no'] ?? $qid) . ":\n" . $url . "\nالإجمالي: " . qs_money($T['total']) . " ريال شامل الضريبة.\nمن نفس الرابط تقدر توافق على العرض أو ترسل طلب تعديل رسمي. وللتحقق من صحة العرض: " . SIGMA_SITE . '/verify';
 $waTo = sigma_phone_wa($R['phone'] ?? ''); ?>
<?php if (isset($_GET['saved'])) echo '<p class="msg">حُفظت مسودة عرض السعر. أصدر نسخة للعميل من القسم تحت عندما تكون جاهزة.</p>'; if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<section class="card"><h2>بيانات الطلب <span class="mu"><?= ard(substr($R['ts'], 0, 10)) ?> · <?= e(SOURCES[$R['source']] ?? $R['source']) ?></span></h2>
<dl class="facts" style="margin:0">
 <div><dt>العميل</dt><dd><?= e($R['name'] ?: '—') ?><small class="en"><?= e($R['phone'] ?? '') ?></small></dd></div>
 <div><dt>المعدة</dt><dd><?php if (!empty($R['items'])) { foreach ($R['items'] as $ri => $row) echo ($ri ? '<small>' : '') . e(qs_row_text($row)) . ($ri ? '</small>' : ''); } else echo e($R['equipment']) . (($R['qty'] ?? 1) > 1 ? ' × ' . e($R['qty']) : ''); ?></dd></div>
 <div><dt>الموقع والبدء</dt><dd><?= e($R['city']) ?><?= !empty($R['site']) ? '<small>' . e($R['site']) . '</small>' : '' ?><?= !empty($R['start']) ? '<small>يبدأ ' . ard($R['start']) . '</small>' : '' ?><?= !empty($R['end']) ? '<small>الانتهاء المتوقع ' . ard($R['end']) . '</small>' : '' ?></dd></div>
 <div><dt>المدة والتشغيل</dt><dd><?= e($R['period']) ?> · <?= e($R['operator']) ?><?= !empty($R['hours']) ? '<small>' . (int)$R['hours'] . ' ساعة تشغيل يومياً</small>' : '' ?><?= !empty($R['shifts']) ? '<small>' . ((int)$R['shifts'] === 2 ? 'ورديتان' : 'وردية واحدة') . '</small>' : '' ?><?php foreach (($R['cost'] ?? []) as $k => $w) if ($w !== 'na') echo '<small>' . e(SIGMA_COST[$k] ?? $k) . ': ' . ($w === 'sigma' ? 'على سجما' : 'على المستأجر') . '</small>'; ?></dd></div>
</dl><?= !empty($R['note']) ? '<p class="note" style="margin-top:14px"><b>ملاحظات العميل:</b> ' . e($R['note']) . '</p>' : '' ?></section>
<?php if (is_file(__DIR__ . '/mod/reqcrm.part.php')) require __DIR__ . '/mod/reqcrm.part.php'; ?>
<?php if (is_file(__DIR__ . '/mod/cr.part.php')) require __DIR__ . '/mod/cr.part.php'; ?>
<form class="card q" method="post" id="qform"><h2>بنود عرض السعر <span class="mu">الأسعار قبل الضريبة. البند الذي على المستأجر يظهر بدون سعر</span></h2>
<input type="hidden" name="act" value="quote_save"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= e($qid) ?>">
<div class="tbl" style="box-shadow:none"><table id="qt"><tr><th>البند</th><th>التفاصيل</th><th>العدد</th><th>المدة/الكمية</th><th>الوحدة</th><th>سعر الوحدة</th><th>على</th><th>الإجمالي</th><th></th></tr>
<?php foreach (array_merge($Q['items'], [['label' => '', 'detail' => '', 'qty' => 1, 'units' => 1, 'unit' => '', 'price' => 0, 'who' => 'sigma']]) as $i => $it): ?>
<tr><td><input name="it[<?= $i ?>][label]" value="<?= e($it['label']) ?>" placeholder="بند إضافي"><input type="hidden" name="it[<?= $i ?>][k]" value="<?= e($it['k'] ?? '') ?>"></td><td><input name="it[<?= $i ?>][detail]" value="<?= e($it['detail'] ?? '') ?>"></td>
<td><input name="it[<?= $i ?>][qty]" type="number" step="any" min="0" value="<?= e(qs_num($it['qty'])) ?>" style="width:70px"></td><td><input name="it[<?= $i ?>][units]" type="number" step="any" min="0" value="<?= e(qs_num($it['units'])) ?>" style="width:80px"></td>
<td><input name="it[<?= $i ?>][unit]" value="<?= e($it['unit']) ?>" style="width:80px"></td><td><input name="it[<?= $i ?>][price]" type="number" step="0.01" min="0" value="<?= e(qs_num($it['price'])) ?>" style="width:110px"></td>
<td><select name="it[<?= $i ?>][who]"><option value="sigma"<?= $it['who'] === 'sigma' ? ' selected' : '' ?>>سجما</option><option value="renter"<?= $it['who'] === 'renter' ? ' selected' : '' ?>>المستأجر</option><option value="in"<?= $it['who'] === 'in' ? ' selected' : '' ?>>ضمن البند السابق</option></select></td>
<td class="tot num">—</td><td><button type="button" class="rm s sm" title="حذف البند">×</button></td></tr>
<?php endforeach; ?></table></div>
<p style="margin:12px 0 18px"><button type="button" id="addRow" class="s sm">+ بند جديد</button></p>
<div class="form">
 <label>خصم (ريال)<input name="discount" type="number" step="0.01" min="0" value="<?= e(qs_num($Q['discount'] ?? 0)) ?>"></label>
 <label>الضريبة %<input name="vat" type="number" step="0.01" min="0" value="<?= e(qs_num($Q['vat'])) ?>"></label>
 <label>صلاحية العرض (يوم)<input name="validity" type="number" min="1" value="<?= e($Q['validity']) ?>"></label>
 <label>طريقة الدفع<input name="pay" value="<?= e($Q['pay']) ?>" list="pays"></label>
</div>
<datalist id="pays"><option>تحويل بنكي</option><option>نقداً</option><option>شيك</option><option>تحويل بنكي أو شيك</option></datalist>
<h3 class="sub">الدفعات ومواعيدها</h3>
<p class="mu" style="margin:0 0 10px;font-size:13.5px">موعد الاستحقاق يظهر للعميل في العرض والعقد المطبوعين، وفي صفحة الدفعات، وتنبيه المتأخرات يعمل بعد موافقة العميل على العرض. الدفعة التي ليس لها موعد تظهر «يُحدد عند التأكيد». السداد لا يُكتب هنا: يُسجّل بسند قبض من صفحة العقد عند استلام المبلغ.</p>
<div id="inst">
<?php foreach (array_merge($Q['inst'], [['', 0]]) as $i => $p): ?><div class="inst-r">
 <label>الدفعة<input name="inst[<?= $i ?>][label]" value="<?= e($p[0]) ?>" placeholder="مثال: دفعة مقدمة عند التأكيد"></label>
 <label>النسبة %<input name="inst[<?= $i ?>][pct]" type="number" step="any" min="0" max="100" value="<?= e($p[1] ? qs_num($p[1]) : '') ?>"></label>
 <label>المبلغ<span class="num ia" style="min-height:44px;display:flex;align-items:center">—</span></label>
 <label>موعد الاستحقاق<input type="date" name="inst[<?= $i ?>][due]" value="<?= e($p['due'] ?? '') ?>"></label>
 <input type="hidden" name="inst[<?= $i ?>][paid]" value="<?= e($p['paid'] ?? '') ?>"><input type="hidden" name="inst[<?= $i ?>][ref]" value="<?= e($p['ref'] ?? '') ?>">
</div><?php endforeach; ?></div>
<label style="margin-top:10px">الشروط والملاحظات (تظهر في العرض)<textarea name="terms" rows="4"><?= e($Q['terms']) ?></textarea></label>
<div class="sum"><span class="mu">قبل الضريبة <b class="num" id="tSub" style="color:var(--ink)">—</b> · الضريبة <b class="num" id="tVat" style="color:var(--ink)">—</b></span><span>الإجمالي <b class="num big" id="tTot">—</b> ريال</span></div>
<p class="acts" style="margin:18px 0 0"><button>حفظ عرض السعر</button>
<?php if ($saved && $issuedV): ?><a class="btn s" href="<?= e($url) ?>" target="_blank" rel="noopener">فتح نسخة العميل / حفظ PDF</a>
<?php if ($waTo && empty($issuedV['req']['email'])): ?><a class="btn wa" id="waSend" href="https://wa.me/<?= e($waTo) ?>?text=<?= rawurlencode($waMsg) ?>" target="_blank" rel="noopener">أرسل النسخة <?= (int)$issuedV['v'] ?> للعميل على واتساب</a><?php endif; ?>
<?php elseif ($saved): ?><span class="mu" style="align-self:center">حُفظت المسودة. اعتمدها وأصدر نسخة للعميل من القسم تحت ليظهر الرابط وزر الواتساب.</span>
<?php else: ?><span class="mu" style="align-self:center">احفظ البنود أولاً، ثم أصدر نسخة للعميل.</span><?php endif; ?></p>
</form>
<script>
(()=>{const f=document.getElementById('qform'),fmt=v=>v.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
const calc=()=>{let sub=0;f.querySelectorAll('#qt tr').forEach((tr,i)=>{if(!i)return;const g=n=>parseFloat((tr.querySelector(`[name$="[${n}]"]`)||{}).value)||0;const w=tr.querySelector('select').value;const t=w=='renter'||w=='in'?0:g('qty')*g('units')*g('price');sub+=t;tr.querySelector('.tot').textContent=w=='renter'?'على المستأجر':w=='in'?'مشمول':fmt(t)});
 const d=Math.min(sub,parseFloat(f.discount.value)||0),net=sub-d,vat=net*(parseFloat(f.vat.value)||0)/100,tot=net+vat;
 document.getElementById('tSub').textContent=fmt(net);document.getElementById('tVat').textContent=fmt(vat);document.getElementById('tTot').textContent=fmt(tot);
 let ps=0;f.querySelectorAll('#inst .inst-r').forEach(r=>{const p=parseFloat(r.querySelector('[name$="[pct]"]').value)||0;ps+=p;r.querySelector('.ia').textContent=p?fmt(tot*p/100):'—'});
 document.getElementById('inst').style.outline=Math.abs(ps-100)>0.01?'2px solid #b42318':'none'};
let n=<?= count($Q['items']) + 1 ?>;
document.getElementById('addRow').onclick=()=>{const t=document.getElementById('qt'),last=t.rows[t.rows.length-1],c=last.cloneNode(true);c.querySelectorAll('[name]').forEach(x=>{x.name=x.name.replace(/it\[\d+\]/,`it[${n}]`);if(x.tagName=='INPUT')x.value=x.type=='number'?(/qty|units/.test(x.name)?1:0):''});n++;t.tBodies[0].appendChild(c);calc()};
f.addEventListener('click',e=>{if(e.target.classList.contains('rm')){const t=document.getElementById('qt');if(t.rows.length>2)e.target.closest('tr').remove();calc()}});
f.addEventListener('input',calc);f.addEventListener('change',calc);calc();
const ws=document.getElementById('waSend');if(ws)ws.addEventListener('click',()=>{const b=new FormData();b.append('act','quote_sent');b.append('csrf',f.csrf.value);b.append('id',f.id.value);fetch('./',{method:'POST',body:b})});
})();
</script>
<?php require __DIR__ . '/mod/qflow.part.php'; ?>
<?php if (sg_is_admin() && is_file(__DIR__ . '/mod/purge.part.php')) { require_once __DIR__ . '/mod/purge.part.php'; echo $pgBox('q', $qid, $R['no'] ?? $qid, '?q=' . $qid . '#qdel'); } ?>
<?php endif; ?>
</main>

<?php elseif ($page === 'req'): ?>
<header class="top"><div class="tt"><h1>الطلبات وعروض الأسعار</h1><p>طلبات نموذج الموقع تظهر هنا تلقائياً، وطلبات واتساب والهاتف تضيفها من النموذج أسفل الصفحة.</p></div><a class="btn s" href="?act=csv&k=requests">تصدير CSV</a><a class="btn" href="#add">+ طلب جديد</a></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; $rf = $_GET['s'] ?? ''; $shownR = array_filter($reqs, fn($r) => $rf === '' || $r['status'] === $rf); ?>
<div class="bar" style="margin:0"><nav class="tabs" aria-label="تصفية الطلبات"><a href="?p=req"<?= $rf === '' ? ' aria-current="page"' : '' ?>>الكل <span class="num"><?= count($reqs) ?></span></a><?php foreach (STATUSES as $s) echo '<a href="?p=req&s=' . rawurlencode($s) . '"' . ($rf === $s ? ' aria-current="page"' : '') . '>' . $s . ' <span class="num">' . ($byStatus[$s] ?? 0) . '</span></a>'; ?></nav></div>
<div class="tbl"><table><thead><tr><th>الطلب</th><th>العميل</th><th>المعدة والموقع</th><th>المدة والتشغيل</th><th>الحالة</th><th>القيمة (ريال)</th><th></th></tr></thead><tbody>
<?php $ST_C = ['جديد' => 'pr', 'قيد التسعير' => '', 'أُرسل العرض' => 'wr', 'وافق العميل' => 'ok', 'طلب تعديل' => 'wr', 'تم التسليم' => 'ok', 'تم التحصيل' => 'ok', 'ملغي' => 'dg'];
foreach (array_slice($shownR, 0, 300) as $r): $eid = 'r-' . $r['id']; $hasQ = isset($quotes[$r['id']]); ?>
<tr><td><b class="num"><?= e($r['no'] ?? '—') ?></b><span class="l2"><?= ard(substr($r['ts'], 0, 10)) ?> · <?= e(SOURCES[$r['source']] ?? $r['source']) ?></span></td>
<td><b><?= e(($r['name'] ?? '') ?: '—') ?></b><span class="l2 en"><?= e($r['phone'] ?? '') ?></span></td>
<td><?= e($r['equipment']) ?><?= ($r['qty'] ?? 1) > 1 ? ' × ' . e($r['qty']) : '' ?><span class="l2"><?= e($r['city']) ?><?= !empty($r['start']) ? ' · يبدأ ' . strip_tags(ard($r['start'])) : '' ?></span></td>
<td><?= e($r['period']) ?><span class="l2"><?= e($r['operator']) ?></span></td>
<td><span class="pill <?= $ST_C[$r['status']] ?? '' ?>"><?= e($r['status']) ?></span><?= !empty($r['wait']['cats']) ? ' <a class="pill wr" href="?p=idle#wait">قائمة انتظار</a>' : '' ?></td>
<td><?= $r['value'] ? '<b>' . money($r['value']) . '</b>' : '<span class="mu">—</span>' ?></td>
<td class="act"><a class="btn sm <?= $hasQ ? 's' : '' ?>" href="?q=<?= e($r['id']) ?>"><?= $hasQ ? 'عرض السعر' : 'إعداد عرض' ?></a> <button type="button" class="s sm" data-edit="<?= $eid ?>" aria-expanded="false">تعديل</button></td></tr>
<tr class="ed" id="<?= $eid ?>" hidden><td colspan="7">
<?php $cl = []; foreach (($r['cost'] ?? []) as $ck => $cw) if ($cw !== 'na') $cl[] = e(SIGMA_COST[$ck] ?? $ck) . ': ' . ($cw === 'sigma' ? 'على سجما' : 'على المستأجر'); if ($cl || !empty($r['note'])) echo '<p class="mu" style="margin:0 0 12px;font-size:13px">' . implode(' · ', $cl) . (!empty($r['note']) ? ($cl ? '<br>' : '') . 'ملاحظات العميل: ' . e($r['note']) : '') . '</p>'; ?>
<form method="post" class="form"><?= $hid('status') ?><input type="hidden" name="id" value="<?= e($r['id']) ?>">
<label>الحالة<select name="status"><?php foreach (STATUSES as $s) echo '<option' . ($s === $r['status'] ? ' selected' : '') . '>' . $s . '</option>'; ?></select></label>
<label>القيمة بالريال<input name="value" type="number" step="0.01" min="0" value="<?= e($r['value']) ?>"></label>
<div class="acts" style="grid-column:span 2;align-self:end"><button class="sm">حفظ</button><button type="button" class="gh sm" data-edit="<?= $eid ?>">إلغاء</button></div></form></td></tr>
<?php endforeach;  if (!$shownR) echo '<tr><td colspan="7" class="empty">' . ($reqs ? 'لا توجد طلبات بهذه الحالة.' : 'لا توجد طلبات بعد. طلبات نموذج الموقع تظهر هنا تلقائياً.') . '</td></tr>'; ?>
</tbody></table></div>
<section class="card" id="add"><h2>إضافة طلب من واتساب أو البريد أو الهاتف</h2>
<form class="form" method="post"><?= $hid('add') ?>
 <label>المصدر<select name="source"><?php foreach (SOURCES as $k => $l) if (!in_array($k, ['website', 'emp_link', 'emp'], true)) echo "<option value=\"$k\">$l</option>"; ?></select></label>
 <label>التاريخ<input type="date" name="date" value="<?= $today ?>"></label>
 <label>الاسم أو الجهة<input name="name"></label><label>الجوال<input name="phone" dir="ltr"></label>
 <label>المعدة<input name="equipment" list="eqs"></label><label>الموقع<input name="city"></label>
 <label>المدة<select name="period"><option>يومي</option><option>أسبوعي</option><option selected>شهري</option><option>حسب مدة المشروع</option></select></label>
 <label>التشغيل<select name="operator"><option>مع مشغّل</option><option>بدون مشغّل</option></select></label>
 <label class="w4">ملاحظات<input name="note"></label><div class="acts"><button>إضافة الطلب</button></div>
 <datalist id="eqs"><?php foreach (SIGMA_EQ as $nm) echo '<option>' . e($nm) . '</option>'; ?></datalist>
</form></section>
</main>

<?php elseif ($page === 'rates'): $RT = sigma_rates(); ?>
<header class="top"><div class="tt"><h1>الأسعار الافتراضية وشروط العروض</h1><p>تُستخدم لتعبئة أول نسخة من كل عرض سعر تلقائياً، وتقدر تعدّلها داخل كل عرض. الأسعار بالريال وقبل الضريبة. كل مدة تأخذ سعر عمودها فقط: إذا كان الشهري صفراً يبقى صفراً في العرض ولا يُؤخذ سعر اليومي مكانه. «حسب مدة المشروع» تُسعّر بالسعر الشهري.</p></div></header>
<main class="body"><?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<form class="card" method="post"><?= $hid('rates') ?>
<div class="tbl" style="box-shadow:none"><table><tr><th>المعدة</th><th>إيجار يومي</th><th>أسبوعي</th><th>شهري</th><th>مشغّل يومي</th><th>أسبوعي</th><th>شهري</th></tr>
<?php foreach (SIGMA_EQ as $m => $nm): ?><tr><td><?= e($nm) ?></td><?php foreach (['day', 'week', 'month', 'op_day', 'op_week', 'op_month'] as $k): ?><td><input name="eq[<?= e($m) ?>][<?= $k ?>]" type="number" step="0.01" min="0" value="<?= e(qs_num($RT['eq'][$m][$k] ?? 0)) ?>" style="width:100px"></td><?php endforeach; ?></tr><?php endforeach; ?>
</table></div>
<h3 class="sub">ملحقات الحفار</h3><p class="mu" style="margin:0 0 8px">يختارها العميل في طلب عرض السعر (الدقائق أو الباكت أو كلاهما)، وتظهر بنداً مستقلاً في العرض والعقد. السعر صفر يعني أنك تحدده داخل العرض.</p>
<div class="tbl" style="box-shadow:none"><table><tr><th>الملحق</th><th>يومي</th><th>أسبوعي</th><th>شهري</th></tr>
<?php foreach (SIGMA_ATT as $a => $an): ?><tr><td><?= e($an) ?></td><?php foreach (['day', 'week', 'month'] as $k): ?><td><input name="att[<?= $a ?>][<?= $k ?>]" type="number" step="0.01" min="0" value="<?= e(qs_num($RT['att'][$a][$k] ?? 0)) ?>" style="width:100px"></td><?php endforeach; ?></tr><?php endforeach; ?>
</table></div>
<h3 class="sub">التكاليف الإضافية (عندما تكون على سجما)</h3><p class="mu" style="margin:0 0 8px">التحميل والنقل ذهاباً وإياباً وديزل المعدة دائماً على المستأجر.</p>
<div class="form"><label>سكن المشغّل (لليوم)<input name="extra[housing]" type="number" step="0.01" min="0" value="<?= e(qs_num($RT['extra']['housing'])) ?>"></label>
<label>إعاشة المشغّل (لليوم)<input name="extra[food]" type="number" step="0.01" min="0" value="<?= e(qs_num($RT['extra']['food'])) ?>"></label></div>
<h3 class="sub">إعدادات العرض</h3>
<div class="form"><label>الضريبة %<input name="vat" type="number" step="0.01" min="0" value="<?= e(qs_num($RT['vat'])) ?>"></label><label>صلاحية العرض (يوم)<input name="validity" type="number" min="1" value="<?= e($RT['validity']) ?>"></label><label class="w2">طريقة الدفع<input name="pay" value="<?= e($RT['pay']) ?>"></label></div>
<h3 class="sub">الدفعات الافتراضية</h3>
<?php foreach (array_merge($RT['inst'], [['', 0], ['', 0]]) as $i => $p): ?><div class="form" style="grid-template-columns:2fr 1fr;margin-bottom:8px"><input name="inst[<?= $i ?>][label]" value="<?= e($p[0]) ?>" placeholder="مثال: دفعة مقدمة عند التأكيد"><input name="inst[<?= $i ?>][pct]" type="number" step="any" min="0" max="100" value="<?= e($p[1] ? qs_num($p[1]) : '') ?>" placeholder="%"></div><?php endforeach; ?>
<label style="margin-top:10px">الشروط والملاحظات الافتراضية (مثل بيانات الحساب البنكي)<textarea name="terms" rows="5"><?= e($RT['terms']) ?></textarea></label>
<p class="acts" style="margin:18px 0 0"><button>حفظ الأسعار والشروط</button></p></form></main>

<?php elseif (is_file(__DIR__ . "/mod/$page.page.php")): require __DIR__ . "/mod/$page.page.php"; ?>
<?php elseif ($page === 'acc'): ?>
<header class="top"><div class="tt"><h1>الدخول والأمان</h1><p>من يستطيع دخول اللوحة، والرابط السري، والتحقق بخطوتين.</p></div></header>
<main class="body"><?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<section class="card" id="mails"><h2>من يدخل اللوحة</h2>
<p class="mu" style="margin:0 0 10px">إضافة المستخدمين بإيميل سجما أو برقم الجوال، وأدوارهم وصلاحياتهم وإيقافهم، صارت في صفحة «المستخدمون والصلاحيات». الدخول بإيميل الشركة برمز من 6 أرقام ما زال يعمل لكل مستخدم نشط له إيميل.</p>
<a class="btn s" href="?p=usr">فتح المستخدمين والصلاحيات</a></section>
<section class="card" id="sec"><h2>الأمان</h2>
<?php if ($newGate): $gl = (sg_https() ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/admin/?k=' . $newGate; ?>
<div class="msg" style="margin-bottom:14px"><b>رابط الدخول السري (احفظه في المفضلة الآن، لن يظهر مرة أخرى):</b><br><input readonly value="<?= e($gl) ?>" dir="ltr" onclick="this.select()" style="margin-top:6px"></div>
<?php endif; ?>
<div class="g g2">
<div><h3 style="font-size:15px;margin:0 0 6px">رابط الدخول السري</h3>
<p class="mu" style="margin:0 0 10px">عند تفعيله تظهر صفحة «غير موجود» لكل من يفتح /admin بدون الرابط السري. المتصفح الذي تفعّله منه يُحفظ تلقائياً.</p>
<p><span class="pill <?= sg_gate_enabled() ? 'ok' : '' ?>"><?= sg_gate_enabled() ? 'مفعّل' : 'غير مفعّل' ?></span></p>
<form method="post" style="display:inline"><?= $hid('gate') ?><button><?= sg_gate_enabled() ? 'إنشاء رابط جديد' : 'تفعيل الرابط السري' ?></button></form>
<?php if (sg_gate_enabled()): ?><form method="post" style="display:inline"><?= $hid('gate_off') ?><button class="s">إلغاء</button></form><?php endif; ?></div>
<div><h3 style="font-size:15px;margin:0 0 6px">التحقق بخطوتين</h3>
<p class="mu" style="margin:0 0 10px">رمز من تطبيق Google Authenticator على جوالك عند كل دخول، بالإضافة إلى رمز البريد.</p>
<?php if (sg_totp_enabled()): ?>
<p><span class="pill ok">مفعّل</span></p><form method="post" style="display:flex;gap:8px;max-width:380px"><?= $hid('totp_off') ?><input name="code" placeholder="الرمز للإلغاء" inputmode="numeric" dir="ltr"><button class="s">إلغاء التفعيل</button></form>
<?php elseif (!empty($_SESSION['totp_new'])): $uri = 'otpauth://totp/Sigma%20Dashboard:' . rawurlencode('info@sigmaeast.com') . '?secret=' . $_SESSION['totp_new'] . '&issuer=Sigma%20Dashboard'; ?>
<ol style="margin:0 0 10px;padding-right:18px;color:var(--ink2)"><li>افتح Google Authenticator واضغط + ثم «مسح رمز QR».</li><li>امسح الرمز، أو أدخل المفتاح يدوياً.</li><li>اكتب الرمز الظاهر في التطبيق واضغط تأكيد.</li></ol>
<div id="qr" style="background:#fff;padding:10px;display:inline-block;border:1px solid var(--ln);border-radius:10px"></div>
<p class="en" style="font-size:13px;word-break:break-all;margin:8px 0"><?= e(trim(chunk_split($_SESSION['totp_new'], 4, ' '))) ?></p>
<form method="post" style="display:flex;gap:8px;max-width:380px"><?= $hid('totp_confirm') ?><input name="code" placeholder="000000" inputmode="numeric" dir="ltr" required><button>تأكيد</button></form>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script><script>new QRCode(document.getElementById('qr'),{text:<?= json_encode($uri) ?>,width:180,height:180});</script>
<?php else: ?>
<p><span class="pill">غير مفعّل</span></p><form method="post"><?= $hid('totp_start') ?><button>تفعيل التحقق بخطوتين</button></form>
<?php endif; ?></div>
</div>
<p class="mu" style="font-size:13px;margin:14px 0 0">إيقاف تلقائي 30 دقيقة لأي جهاز بعد 5 محاولات خاطئة، وتصل رسالة إلى info@sigmaeast.com عند كل دخول ناجح أو تغيير في إعدادات الأمان. للطوارئ: احذف api/data/gate.hash أو api/data/totp.secret من File Manager في Hostinger.</p>
</section>
<section class="card"><h2>كلمة مرور الطوارئ</h2><p class="mu" style="margin:0 0 10px">تُستخدم فقط إذا تعذّر وصول رمز البريد. <?= $pwOn ? 'مفعّلة.' : 'غير مفعّلة: اكتب كلمة جديدة لتفعيلها (اترك الحالية فارغة).' ?></p>
<form class="form" method="post"><?= $hid('pw') ?><label>الحالية<input type="password" name="old"<?= $pwOn ? ' required' : '' ?>></label><label>الجديدة (10 أحرف على الأقل)<input type="password" name="new" required></label><div style="align-self:end"><button>تغيير</button></div></form></section>
</main>
<?php endif; ?>
</div></div>
<script>document.querySelectorAll('input[type=date]').forEach(i=>{const ph=i.placeholder||'اختر التاريخ',t=()=>{if(!i.value){i.type='text';i.placeholder=ph}};i.addEventListener('focus',()=>{if(i.type==='text'){i.type='date';try{i.showPicker()}catch(e){}}});i.addEventListener('blur',t);t()});</script>
<script>document.addEventListener('click',e=>{const b=e.target.closest('[data-edit]');if(!b)return;const r=document.getElementById(b.dataset.edit);if(!r)return;r.hidden=!r.hidden;document.querySelectorAll('[data-edit="'+b.dataset.edit+'"][aria-expanded]').forEach(x=>x.setAttribute('aria-expanded',String(!r.hidden)));if(!r.hidden){const f=r.querySelector('input,select');f&&f.focus()}});</script>
<?php endif; ?>
<script>if('serviceWorker'in navigator&&location.protocol==='https:')addEventListener('load',()=>navigator.serviceWorker.register('sw.js',{scope:'./'}).catch(()=>{}));</script>
<script>/* «رملي» (22 Dec 2026): a tooltip on every chart item; numbers stay still (final design file: «بلا أرقام تعدّ») */
(()=>{const tt=document.createElement('div');tt.className='sgtt';tt.setAttribute('aria-hidden','true');document.body.appendChild(tt);let cur=null;
const SEL='.ch g,.dn circle,.dn path,.kitd path,.kitd circle,.kitbr,.kitcc,.kitlg,[data-sgt]';
const txt=el=>{if(el.dataset.sgt!==undefined)return el.dataset.sgt;let t='';const ti=el.querySelector(':scope>title');if(ti){t=ti.textContent;el.setAttribute('aria-label',t);ti.remove()}else if(el.getAttribute('title')){t=el.getAttribute('title');el.removeAttribute('title');if(!el.getAttribute('aria-label'))el.setAttribute('aria-label',t)}el.dataset.sgt=t;return t};
const place=e=>{const w=tt.offsetWidth,h=tt.offsetHeight;let x=e.clientX-w/2,y=e.clientY-h-14;if(y<6)y=e.clientY+18;x=Math.max(6,Math.min(innerWidth-w-6,x));tt.style.left=x+'px';tt.style.top=y+'px'};
document.addEventListener('pointerover',e=>{const el=e.target.closest&&e.target.closest(SEL);if(!el||!el.closest('.ch,.dn,.kitk,.kitd,[data-sgt]'))return;const t=txt(el);if(!t)return;cur=el;tt.textContent=t;tt.classList.add('on');place(e)});
document.addEventListener('pointermove',e=>{if(cur)place(e)},{passive:true});
document.addEventListener('pointerout',e=>{if(cur&&(!e.relatedTarget||!cur.contains(e.relatedTarget))){cur=null;tt.classList.remove('on')}});
addEventListener('scroll',()=>{cur=null;tt.classList.remove('on')},{passive:true});
})();</script>
</body></html>
