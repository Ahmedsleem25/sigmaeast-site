<?php
// Invitation link: the invited user sets their own password here (link valid 72 hours, single use).
require __DIR__ . '/../api/config.php';
require __DIR__ . '/security.php';
require_once __DIR__ . '/../api/users-lib.php';
header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
$t = preg_replace('/[^a-f0-9]/', '', $_GET['t'] ?? ($_POST['t'] ?? ''));
$u = $t ? sg_invite_user($t) : null; $msg = ''; $done = false;
if (sg_locked()) { $u = false; $msg = 'تم إيقاف المحاولات مؤقتاً من هذا الجهاز. حاول لاحقاً.'; }
elseif (!$u) { if ($t) sg_fail(); }
if ($u && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $p1 = (string)($_POST['pw'] ?? ''); $p2 = (string)($_POST['pw2'] ?? '');
  if (mb_strlen($p1) < 10) $msg = 'كلمة المرور 10 أحرف على الأقل.';
  elseif ($p1 !== $p2) $msg = 'التأكيد لا يطابق كلمة المرور.';
  elseif (preg_match('/^\d+$/', $p1) || in_array(strtolower($p1), ['1234567890', 'password12', 'sigma12345'], true)) $msg = 'اختر كلمة مرور أقوى من أرقام متتالية أو كلمة شائعة.';
  else {
    $users = sg_users(); $users[$u['id']]['pw'] = password_hash($p1, PASSWORD_DEFAULT); $users[$u['id']]['status'] = 'active'; unset($users[$u['id']]['inv']);
    $users[$u['id']]['activated'] = date('c'); sg_users_put($users);
    $GLOBALS['SG_ME'] = $u; sg_audit('تفعيل الحساب من الدعوة', $u['name'], 'عيّن كلمة المرور بنفسه'); $done = true;
  }
}
?><!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>تفعيل حسابك | لوحة سجما</title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;600;700&display=swap" rel="stylesheet">
<style>*{box-sizing:border-box}body{margin:0;font:15px/1.7 "IBM Plex Sans Arabic",Tahoma,sans-serif;background:#f4f5f7;color:#141517;display:grid;place-items:center;min-height:100vh;padding:20px}
.box{background:#fff;border:1px solid #e3e7ee;border-top:4px solid #ee7b30;border-radius:14px;padding:28px;width:100%;max-width:420px}h1{font-size:22px;margin:0 0 6px}.mu{color:#64748b}
label{display:grid;gap:6px;font-weight:600;margin-top:14px}input{font:inherit;padding:12px;border:1px solid #cbd3de;border-radius:10px}button,.btn{display:block;width:100%;margin-top:18px;background:#c2541a;color:#fff;border:0;border-radius:10px;padding:13px;font:700 15px inherit;font-family:inherit;text-align:center;text-decoration:none;cursor:pointer}
.msg{background:#fdecea;color:#b42318;padding:10px 12px;border-radius:10px}.ok{background:#e6f4ec;color:#1f7a4a}img{height:44px;margin-bottom:14px}</style></head><body><div class="box">
<img src="../logo.webp" alt="سجما">
<?php if ($done): ?>
<h1>تم تفعيل حسابك</h1><p class="msg ok">عيّنت كلمة المرور بنجاح. ادخل الآن برقم جوالك أو إيميلك وكلمة المرور.</p><a class="btn" href="./">الذهاب إلى تسجيل الدخول</a>
<?php elseif (!$u): ?>
<h1>الرابط غير صالح</h1><p class="mu"><?= e($msg ?: 'الرابط منتهي أو استُخدم من قبل أو غير صحيح. اطلب من الأدمن الرئيسي في سجما دعوة جديدة.') ?></p>
<?php else: ?>
<h1>أهلاً <?= e($u['name']) ?></h1><p class="mu">عيّن كلمة المرور الخاصة بك للدخول إلى لوحة سجما بدور «<?= e(SG_ROLES[$u['role']] ?? '') ?>». الدخول سيكون <?= $u['method'] === 'phone' ? 'برقم جوالك' : 'بإيميلك' ?> <span dir="ltr"><?= e($u['method'] === 'phone' ? '0' . substr($u['phone'], 3) : $u['email']) ?></span>.</p>
<?php if ($msg) echo '<p class="msg">' . e($msg) . '</p>'; ?>
<form method="post"><input type="hidden" name="t" value="<?= e($t) ?>">
<label>كلمة المرور الجديدة<input type="password" name="pw" minlength="10" autocomplete="new-password" required></label>
<label>تأكيد كلمة المرور<input type="password" name="pw2" minlength="10" autocomplete="new-password" required></label>
<button>تفعيل الحساب</button></form>
<p class="mu" style="font-size:13px;margin-top:14px">لا تشارك كلمة المرور مع أحد. سجما لا تطلبها منك أبداً في رسالة أو مكالمة.</p>
<?php endif; ?>
</div></body></html>
