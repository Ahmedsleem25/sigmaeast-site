<?php
if (!defined('SIGMA_DATA')) exit;
// Users, roles and permissions for the Sigma admin (spec section 10), plus the audit log and the send log.
// Permissions are checked on the server for every page and every action; the sidebar only hides what is not allowed.

const SG_SECTIONS = [
  'eq' => 'المعدات والأطقم', 'docs' => 'الأوراق الرسمية', 'req' => 'الطلبات والعروض', 'ctr' => 'العقود',
  'ts' => 'التايم شيت', 'co' => 'الشركات والعملاء', 'pay' => 'الدفعات والمتأخرات', 'inv' => 'الفواتير الشهرية', 'emp' => 'الموظفون والعمولة',
  'usr' => 'المستخدمون', 'set' => 'الإعدادات', 'rep' => 'التقارير',
];
const SG_ACTIONS = ['view' => 'عرض', 'add' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف', 'approve' => 'اعتماد'];
const SG_ROLES = [
  'admin' => 'الأدمن الرئيسي', 'manager' => 'مدير', 'supervisor' => 'مشرف', 'site' => 'مشرف موقع (تايم شيت فقط)',
  'employee' => 'موظف', 'driver' => 'سائق / مشغّل', 'viewer' => 'مشاهدة فقط', 'custom' => 'مخصص',
];
const SG_ST = ['invited' => 'بانتظار تفعيل الدعوة', 'active' => 'نشط', 'suspended' => 'موقوف'];

// permission templates: section => list of actions
function sg_role_perms($role) {
  $all = array_keys(SG_ACTIONS); $p = [];
  switch ($role) {
    case 'admin': foreach (SG_SECTIONS as $s => $_) $p[$s] = $all; break;
    case 'manager': foreach (SG_SECTIONS as $s => $_) if ($s !== 'usr') $p[$s] = $all; break;
    case 'supervisor': $p = ['eq' => ['view'], 'docs' => ['view', 'add', 'edit'], 'ts' => ['view', 'add', 'edit', 'approve'], 'req' => ['view'], 'ctr' => ['view'], 'co' => ['view']]; break;
    case 'site': $p = ['ts' => ['view', 'add', 'edit']]; break;
    case 'employee': $p = ['req' => ['view', 'add'], 'emp' => ['view']]; break;
    case 'driver': $p = ['ts' => ['view']]; break;
    case 'viewer': foreach (SG_SECTIONS as $s => $_) if ($s !== 'usr') $p[$s] = ['view']; break;
  }
  return $p;
}

// ---------- store ----------
function sg_users() {
  $u = sigma_json('users.json', null);
  if ($u === null) { // first run: every e-mail already on the old allow-list becomes a main admin
    $u = [];
    foreach (sigma_admins() as $em) { $id = sg_uid(); $u[$id] = ['id' => $id, 'name' => strstr($em, '@', true), 'method' => 'email', 'email' => $em, 'phone' => '', 'role' => 'admin', 'perms' => [], 'status' => 'active', 'created' => date('c'), 'by' => 'ترحيل من قائمة الدخول القديمة']; }
    if (is_dir(SIGMA_DATA)) sigma_json_put('users.json', $u);
  }
  return $u;
}
function sg_users_put($u) { sigma_json_put('users.json', $u); }
function sg_uid() { return bin2hex(random_bytes(6)); }
function sg_norm_phone($p) { $d = sigma_phone_wa($p); return preg_match('/^9665\d{8}$/', $d) ? $d : ''; }
function sg_user_find($ident) {
  $ident = strtolower(trim((string)$ident)); $ph = sg_norm_phone($ident);
  foreach (sg_users() as $u) {
    if ($ident !== '' && strtolower($u['email'] ?? '') === $ident) return $u;
    if ($ph && ($u['phone'] ?? '') === $ph) return $u;
  }
  return null;
}
function sg_perms_of($u) {
  if (!$u) return [];
  if (($u['role'] ?? '') === 'custom') return $u['perms'] ?? [];
  return sg_role_perms($u['role'] ?? '');
}
function sg_active_admins($users) { return array_filter($users, fn($x) => $x['role'] === 'admin' && $x['status'] === 'active'); }

// ---------- current user and checks ----------
$GLOBALS['SG_ME'] = null; $GLOBALS['SG_PERMS'] = [];
function sg_me_load() {
  $uid = $_SESSION['uid'] ?? '';
  if ($uid === 'emergency') { $u = ['id' => 'emergency', 'name' => 'دخول الطوارئ', 'role' => 'admin', 'status' => 'active', 'email' => '', 'phone' => '', 'method' => 'password']; }
  else {
    $users = sg_users(); $u = $users[$uid] ?? null;
    if (!$u && !empty($_SESSION['who'])) { $u = sg_user_find($_SESSION['who']); if ($u) $_SESSION['uid'] = $u['id']; } // sessions opened before users existed
    if (!$u || $u['status'] !== 'active') return false; // removed or suspended: signed out at once
  }
  $GLOBALS['SG_ME'] = $u; $GLOBALS['SG_PERMS'] = sg_perms_of($u);
  if (!empty($_SESSION['as']) && $u['role'] === 'admin') $GLOBALS['SG_PERMS'] = $_SESSION['as']['perms'];
  return true;
}
function sg_me() { return $GLOBALS['SG_ME']; }
function sg_previewing() { return !empty($_SESSION['as']) && (sg_me()['role'] ?? '') === 'admin'; }
function sg_is_admin() { return (sg_me()['role'] ?? '') === 'admin' && !sg_previewing(); }
// money figures and finance pages: the main admin and «مدير» see the same amounts (Ahmed, 24 Dec 2026: «ابني التاني»).
// Changing money stays with the main admin; a manager only views. In preview the previewed role decides.
function sg_sees_money() { if (sg_previewing()) return in_array($_SESSION['as']['role'] ?? '', ['admin', 'manager'], true); return in_array(sg_me()['role'] ?? '', ['admin', 'manager'], true); }
function can($sec, $a = 'view') { return in_array($a, $GLOBALS['SG_PERMS'][$sec] ?? [], true); }

// every POST action and the permission it needs; actions not listed are refused
const SG_ACT_PERM = [
  'add' => ['req', 'add'], 'status' => ['req', 'edit'], 'quote_save' => ['req', 'edit'], 'quote_sent' => ['req', 'edit'],
  'rates' => ['set', 'edit'], 'pay_set' => ['pay', 'edit'], 'pay_mail' => ['pay', 'edit'],
  'co_save' => ['co', 'edit'], 'co_del' => ['co', 'delete'], 'co_file' => ['co', 'edit'], 'co_file_del' => ['co', 'delete'],
  'gate' => ['admin'], 'gate_off' => ['admin'], 'totp_start' => ['admin'], 'totp_confirm' => ['admin'], 'totp_off' => ['admin'], 'pw' => ['admin'],
  'usr_add' => ['usr', 'add'], 'usr_edit' => ['usr', 'edit'], 'usr_invite' => ['usr', 'edit'], 'usr_suspend' => ['usr', 'edit'], 'usr_resume' => ['usr', 'edit'], 'usr_del' => ['usr', 'delete'],
  'as_on' => ['admin'], 'as_off' => ['any'], 'my_pw' => ['any'],
];
function sg_can_act($act, $extra = []) {
  $map = SG_ACT_PERM + $extra; if (!isset($map[$act])) return false;
  $r = $map[$act];
  if ($r[0] === 'any') return true;
  if (sg_previewing()) return false; // preview is read-only
  if ($r[0] === 'admin') return sg_is_admin();
  return can($r[0], $r[1]);
}

// ---------- invitations ----------
function sg_invite_make(&$u) {
  $t = bin2hex(random_bytes(24));
  $u['inv'] = ['h' => hash('sha256', $t), 'exp' => time() + 72 * 3600];
  return SIGMA_SITE . '/admin/invite.php?t=' . $t;
}
function sg_invite_user($t) {
  $h = hash('sha256', (string)$t);
  foreach (sg_users() as $u) if (!empty($u['inv']['h']) && hash_equals($u['inv']['h'], $h)) return ($u['inv']['exp'] ?? 0) > time() && $u['status'] !== 'suspended' ? $u : false;
  return null;
}
function sg_invite_text($u, $link) {
  return 'السلام عليكم ' . $u['name'] . "،\nتمت إضافتك إلى لوحة إدارة سجما المعمارية للمقاولات العامة بدور: " . (SG_ROLES[$u['role']] ?? $u['role']) .
    ".\nعيّن كلمة المرور الخاصة بك من هذا الرابط (صالح 72 ساعة ولمرة واحدة):\n$link\n\nلن نطلب منك كلمة المرور أبدًا في رسالة أو مكالمة.";
}
// send an invitation by the channel chosen for this user; WhatsApp has no provider yet, so it gives a ready link to send by hand
function sg_invite_send($u, $link, $by) {
  $txt = sg_invite_text($u, $link); $out = ['channel' => $u['channel'] ?? $u['method'], 'wa' => ''];
  if ($out['channel'] === 'email') {
    $ok = $u['email'] ? sg_mail_to($u['email'], 'دعوة إلى لوحة إدارة سجما', $txt) : false;
    $out['result'] = $ok ? 'أُرسلت بالبريد' : 'تعذر الإرسال بالبريد';
    $out['to'] = $u['email'];
  } else {
    $out['to'] = $u['phone']; $out['result'] = 'جاهزة للإرسال اليدوي من واتساب الشركة (لا يوجد مزود واتساب بعد)';
    $out['wa'] = 'https://wa.me/' . $u['phone'] . '?text=' . rawurlencode($txt);
  }
  sg_send_log('دعوة دخول', $u['id'], $out['channel'], $out['to'], $out['result'], $by);
  return $out;
}

// ---------- logs ----------
function sg_mask($to) { if (strpos($to, '@')) { [$a, $d] = explode('@', $to, 2); return mb_substr($a, 0, 2) . '***@' . $d; } return $to ? substr($to, 0, 5) . '****' . substr($to, -2) : ''; }
function sg_send_log($purpose, $uid, $channel, $to, $result, $by) {
  sigma_append('sends.jsonl', ['at' => date('c'), 'purpose' => $purpose, 'uid' => $uid, 'channel' => $channel, 'to' => sg_mask((string)$to), 'result' => $result, 'by' => $by]);
}
function sg_audit($action, $target = '', $detail = '') {
  $me = sg_me();
  sigma_append('audit.jsonl', ['at' => date('c'), 'uid' => $me['id'] ?? '', 'who' => $me['name'] ?? ($_SESSION['who'] ?? ''), 'act' => $action, 'target' => mb_substr((string)$target, 0, 160), 'detail' => mb_substr((string)$detail, 0, 600), 'ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
}
// short summary of a posted action for the audit log: which fields were sent, never what was typed in them
// (final design file, 20 Dec 2026: «إخفاء النص الخام والقيم الحساسة من سجل النشاط»)
function sg_audit_post($act, $p) {
  $skip = ['csrf', 'act', 'pw', 'pw2', 'code', 'cur', 'new', 'new2', 'secret', 'key'];
  $bits = [];
  foreach ($p as $k => $v) {
    if (in_array($k, $skip, true) || (!is_array($v) && trim((string)$v) === '')) continue;
    $bits[] = (string)$k;
    if (count($bits) >= 12) break;
  }
  $t = $p['id'] ?? ($p['uid'] ?? ($p['c'] ?? '')); $t = is_array($t) ? '' : preg_replace('/[^A-Za-z0-9\-]/', '', (string)$t);
  sg_audit($act, $t, $bits ? 'الحقول: ' . implode('، ', $bits) : '');
}