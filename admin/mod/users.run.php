<?php
// Users and permissions: add by Sigma e-mail or mobile number, invitations, roles, suspension, preview, own password.
if (!defined('SIGMA_DATA')) exit;
$INV_OUT = $INV_OUT ?? null;
$perms_from_post = function () {
  $p = [];
  foreach ((array)($_POST['perms'] ?? []) as $sec => $acts) {
    if (!isset(SG_SECTIONS[$sec])) continue;
    $a = array_values(array_intersect(array_keys(SG_ACTIONS), (array)$acts));
    if ($a && !in_array('view', $a, true)) array_unshift($a, 'view'); // any action implies seeing the section
    if ($a) $p[$sec] = $a;
  }
  return $p;
};
$perm_txt = function ($u) { $o = []; foreach (sg_perms_of($u) as $s => $a) $o[] = (SG_SECTIONS[$s] ?? $s) . ': ' . implode('/', array_map(fn($x) => SG_ACTIONS[$x] ?? $x, $a)); return implode('، ', $o); };
$meName = sg_me()['name'] ?? $who;

if (in_array($act, ['usr_add', 'usr_edit'], true)) {
  require_once __DIR__ . '/../../api/task-lib.php';
  $users = sg_users(); $isNew = $act === 'usr_add';
  $uid = $isNew ? sg_uid() : preg_replace('/[^a-f0-9]/', '', $_POST['uid'] ?? '');
  $old = $users[$uid] ?? null;
  $name = sigma_clean($_POST['name'] ?? '', 80);
  $method = ($_POST['method'] ?? '') === 'phone' ? 'phone' : 'email';
  $email = strtolower(trim((string)($_POST['email'] ?? '')));
  $phoneRaw = trim((string)($_POST['phone'] ?? '')); $phone = $phoneRaw === '' ? '' : sg_norm_phone($phoneRaw);
  $role = array_key_exists($_POST['role'] ?? '', SG_ROLES) ? $_POST['role'] : 'viewer';
  $channel = in_array($_POST['channel'] ?? '', ['email', 'whatsapp'], true) ? $_POST['channel'] : ($method === 'phone' ? 'whatsapp' : 'email');
  $err = '';
  if (!$isNew && !$old) $err = 'المستخدم غير موجود.';
  elseif ($name === '') $err = 'اكتب اسم المستخدم.';
  elseif ($email !== '' && !sigma_is_company_mail($email)) $err = 'يجب أن يكون الإيميل من إيميلات سجما (@' . SIGMA_MAIL_DOMAIN . ').';
  elseif ($phoneRaw !== '' && !$phone) $err = 'رقم الجوال غير صحيح. اكتبه بصيغة 05XXXXXXXX.';
  elseif ($method === 'email' && $email === '') $err = 'اخترت الدخول بالإيميل، فاكتب إيميل سجما.';
  elseif ($method === 'phone' && $phone === '') $err = 'اخترت الدخول برقم الجوال، فاكتب رقم الجوال.';
  elseif ($channel === 'email' && $email === '') $err = 'قناة الدعوة إيميل، لكن لا يوجد إيميل مسجل.';
  elseif ($channel === 'whatsapp' && $phone === '') $err = 'قناة الدعوة واتساب، لكن لا يوجد رقم جوال مسجل.';
  elseif ($role === 'admin' && !sg_is_admin()) $err = 'إضافة أدمن رئيسي من صلاحية الأدمن الرئيسي فقط.';
  else foreach ($users as $x) {
    if ($x['id'] === $uid) continue;
    if ($email !== '' && strtolower($x['email'] ?? '') === $email) { $err = 'هذا الإيميل مسجل لمستخدم آخر: ' . $x['name'] . '.'; break; }
    if ($phone !== '' && ($x['phone'] ?? '') === $phone) { $err = 'رقم الجوال مسجل لمستخدم آخر: ' . $x['name'] . '.'; break; }
  }
  if (!$err && $old && $old['role'] === 'admin' && $role !== 'admin' && count(sg_active_admins($users)) <= 1 && $old['status'] === 'active') $err = 'لا يمكن تغيير دور آخر أدمن رئيسي نشط.';
  if ($err) $msg = $err;
  else {
    $u = ($old ?: ['id' => $uid, 'status' => 'invited', 'created' => date('c'), 'by' => $meName]);
    $u = array_merge($u, ['name' => $name, 'method' => $method, 'email' => $email, 'phone' => $phone, 'role' => $role, 'channel' => $channel,
      'title' => array_key_exists($_POST['title'] ?? '', TK_TITLES) || ($_POST['title'] ?? '') === 'x' ? $_POST['title'] : '', 'title_x' => ($_POST['title'] ?? '') === 'x' ? sigma_clean($_POST['title_x'] ?? '', 60) : '',
      'perms' => $role === 'custom' ? $perms_from_post() : [], 'drv' => preg_replace('/[^a-f0-9]/', '', $_POST['drv'] ?? ($old['drv'] ?? '')), 'emp' => preg_replace('/[^a-f0-9]/', '', $_POST['emp'] ?? ($old['emp'] ?? ''))]);
    if ($isNew) {
      $link = sg_invite_make($u); $users[$uid] = $u; sg_users_put($users);
      $INV_OUT = sg_invite_send($u, $link, $meName) + ['name' => $name, 'link' => $link];
      sg_audit('إضافة مستخدم', $name, 'الدور: ' . SG_ROLES[$role] . ' · الدخول: ' . ($method === 'phone' ? 'جوال' : 'إيميل') . ' · ' . $perm_txt($u));
      $msg = 'أُضيف المستخدم ' . $name . '. الدعوة: ' . $INV_OUT['result'] . '.';
    } else {
      $users[$uid] = $u; sg_users_put($users);
      $chg = [];
      if (($old['title'] ?? '') !== $u['title'] || ($old['title_x'] ?? '') !== $u['title_x']) $chg[] = 'المسمى: ' . (tk_title($u) ?: 'بدون');
      if ($old['role'] !== $role) $chg[] = 'الدور: ' . (SG_ROLES[$old['role']] ?? $old['role']) . ' ← ' . SG_ROLES[$role];
      if ($perm_txt($old) !== $perm_txt($u)) $chg[] = 'الصلاحيات: ' . $perm_txt($u);
      if (($old['email'] ?? '') !== $email || ($old['phone'] ?? '') !== $phone || ($old['method'] ?? '') !== $method) $chg[] = 'بيانات الدخول تغيرت';
      sg_audit('تعديل مستخدم', $name, implode(' · ', $chg) ?: 'بدون تغيير في الدور أو الصلاحيات');
      $msg = 'حُفظت بيانات ' . $name . '.';
    }
  }
}
if ($act === 'usr_invite') {
  $users = sg_users(); $uid = preg_replace('/[^a-f0-9]/', '', $_POST['uid'] ?? ''); $u = $users[$uid] ?? null;
  if (!$u) $msg = 'المستخدم غير موجود.';
  elseif ($u['status'] === 'suspended') $msg = 'المستخدم موقوف. فعّله أولاً ثم أرسل الدعوة.';
  else {
    $link = sg_invite_make($u); $users[$uid] = $u; sg_users_put($users);
    $INV_OUT = sg_invite_send($u, $link, $meName) + ['name' => $u['name'], 'link' => $link];
    sg_audit('إرسال دعوة / تعيين كلمة مرور', $u['name'], 'القناة: ' . $INV_OUT['channel'] . ' · ' . $INV_OUT['result']);
    $msg = 'تم تجهيز دعوة جديدة لـ ' . $u['name'] . ': ' . $INV_OUT['result'] . '.';
  }
}
if (in_array($act, ['usr_suspend', 'usr_resume', 'usr_del'], true)) {
  $users = sg_users(); $uid = preg_replace('/[^a-f0-9]/', '', $_POST['uid'] ?? ''); $u = $users[$uid] ?? null;
  $lastAdmin = $u && $u['role'] === 'admin' && $u['status'] === 'active' && count(sg_active_admins($users)) <= 1;
  if (!$u) $msg = 'المستخدم غير موجود.';
  elseif ($act !== 'usr_resume' && $uid === (sg_me()['id'] ?? '')) $msg = 'لا يمكن إيقاف أو حذف حسابك أنت.';
  elseif ($act !== 'usr_resume' && $lastAdmin) $msg = 'لا يمكن إيقاف أو حذف آخر أدمن رئيسي نشط.';
  elseif ($u['role'] === 'admin' && !sg_is_admin()) $msg = 'إدارة حساب الأدمن الرئيسي من صلاحية الأدمن الرئيسي فقط.';
  elseif ($act === 'usr_del') {
    { unset($users[$uid]); sg_users_put($users); sg_audit('حذف مستخدم', $u['name'], (sigma_clean($_POST['reason'] ?? '', 200) !== '' ? 'السبب: ' . sigma_clean($_POST['reason'] ?? '', 200) : '')); $msg = 'حُذف المستخدم ' . $u['name'] . '.'; }
  } else {
    $users[$uid]['status'] = $act === 'usr_suspend' ? 'suspended' : ((!empty($u['pw']) || ($u['method'] === 'email' && $u['email'])) ? 'active' : 'invited');
    if ($act === 'usr_suspend') unset($users[$uid]['inv']);
    sg_users_put($users);
    sg_audit($act === 'usr_suspend' ? 'إيقاف مستخدم' : 'تفعيل مستخدم', $u['name'], sigma_clean($_POST['reason'] ?? '', 200));
    $msg = $act === 'usr_suspend' ? 'أُوقف ' . $u['name'] . '، ولن يقدر يدخل من الآن.' : 'تم تفعيل ' . $u['name'] . '.';
  }
}
if ($act === 'as_on') {
  $t = $_POST['as'] ?? ''; $users = sg_users();
  if (isset(SG_ROLES[$t]) && $t !== 'custom' && $t !== 'admin') $_SESSION['as'] = ['label' => SG_ROLES[$t], 'perms' => sg_role_perms($t), 'role' => $t];
  elseif (isset($users[$t])) $_SESSION['as'] = ['label' => $users[$t]['name'] . ' (' . (SG_ROLES[$users[$t]['role']] ?? '') . ')', 'perms' => sg_perms_of($users[$t]), 'role' => $users[$t]['role'] ?? ''];
  if (!empty($_SESSION['as'])) { sg_audit('بدء معاينة', $_SESSION['as']['label']); header('Location: ./'); exit; }
}
if ($act === 'as_off') { unset($_SESSION['as']); header('Location: ?p=usr'); exit; }
if ($act === 'my_pw') {
  $users = sg_users(); $me = sg_me(); $u = $users[$me['id'] ?? ''] ?? null; $n = (string)($_POST['new'] ?? '');
  if (!$u) $msg = 'هذا الإجراء لحسابات المستخدمين فقط.';
  elseif (!empty($u['pw']) && !password_verify((string)($_POST['cur'] ?? ''), $u['pw'])) $msg = 'كلمة المرور الحالية غير صحيحة.';
  elseif (mb_strlen($n) < 10) $msg = 'كلمة المرور الجديدة 10 أحرف على الأقل.';
  elseif ($n !== (string)($_POST['new2'] ?? '')) $msg = 'التأكيد لا يطابق كلمة المرور الجديدة.';
  else { $users[$u['id']]['pw'] = password_hash($n, PASSWORD_DEFAULT); sg_users_put($users); sg_audit('تغيير كلمة المرور', $u['name']); $msg = 'تم تغيير كلمة المرور.'; }
}
