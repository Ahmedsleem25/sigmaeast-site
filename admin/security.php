<?php
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
// Security layer for the Sigma dashboard: secret entry link, per-device lockout,
// two-step verification (TOTP, Google Authenticator) and login e-mail alerts.
// Recovery: delete api/data/gate.hash or api/data/totp.secret from Hostinger File Manager.

const SG_GATE = SIGMA_DATA . '/gate.hash';
const SG_TOTP = SIGMA_DATA . '/totp.secret';
const SG_LOCK = SIGMA_DATA . '/lock.json';
const SG_ALERT_TO = 'info@sigmaeast.com';

function sg_ip() { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }
function sg_iph() { return substr(hash('sha256', sg_ip() . SIGMA_DEFAULT_HASH), 0, 24); }
function sg_https() { return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }

// ---------- secret entry link ----------
function sg_gate_enabled() { return file_exists(SG_GATE); }
function sg_gate_check() {
  if (!sg_gate_enabled()) return;
  $h = trim(file_get_contents(SG_GATE));
  if (isset($_GET['k']) && hash_equals($h, hash('sha256', (string)$_GET['k']))) {
    setcookie('sg_gate', (string)$_GET['k'], ['expires' => time() + 31536000, 'path' => '/admin/', 'secure' => sg_https(), 'httponly' => true, 'samesite' => 'Strict']);
    header('Location: ./'); exit;
  }
  if (isset($_COOKIE['sg_gate']) && hash_equals($h, hash('sha256', (string)$_COOKIE['sg_gate']))) return;
  http_response_code(404);
  header('Content-Type: text/html; charset=utf-8');
  exit('<!DOCTYPE html><title>404 Not Found</title><h1>Not Found</h1><p>The requested URL was not found on this server.</p>');
}
function sg_gate_create() {
  $k = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
  file_put_contents(SG_GATE, hash('sha256', $k), LOCK_EX);
  setcookie('sg_gate', $k, ['expires' => time() + 31536000, 'path' => '/admin/', 'secure' => sg_https(), 'httponly' => true, 'samesite' => 'Strict']);
  return $k;
}

// ---------- lockout: 5 failures => 30 minutes per device address ----------
function sg_locks() { return file_exists(SG_LOCK) ? (json_decode(file_get_contents(SG_LOCK), true) ?: []) : []; }
function sg_locked() { $l = sg_locks()[sg_iph()] ?? null; return $l && ($l['until'] ?? 0) > time() ? (int)ceil(($l['until'] - time()) / 60) : 0; }
function sg_fail() {
  $all = sg_locks(); $k = sg_iph(); $r = $all[$k] ?? ['n' => 0, 'until' => 0];
  if (($r['until'] ?? 0) && $r['until'] <= time()) $r = ['n' => 0, 'until' => 0];
  $r['n']++; if ($r['n'] >= 5) $r['until'] = time() + 1800;
  foreach ($all as $kk => $v) if (($v['until'] ?? 0) && $v['until'] < time() - 86400) unset($all[$kk]);
  $all[$k] = $r; file_put_contents(SG_LOCK, json_encode($all), LOCK_EX);
  usleep(800000);
  if ($r['n'] == 5) sg_mail('تنبيه: محاولات دخول خاطئة إلى لوحة سجما', "تم إيقاف محاولات الدخول من أحد الأجهزة لمدة 30 دقيقة بعد 5 محاولات خاطئة.\nالوقت: " . date('Y-m-d H:i') . "\nالعنوان: " . sg_ip());
}
function sg_clear() { $all = sg_locks(); unset($all[sg_iph()]); file_put_contents(SG_LOCK, json_encode($all), LOCK_EX); }

// ---------- TOTP (RFC 6238) ----------
function sg_b32e($bin) { $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT); $o = ''; foreach (str_split($bits, 5) as $ch) $o .= $a[bindec(str_pad($ch, 5, '0'))]; return $o; }
function sg_b32d($s) { $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s)); $bits = ''; foreach (str_split($s) as $c) $bits .= str_pad(decbin(strpos($a, $c)), 5, '0', STR_PAD_LEFT); $o = ''; foreach (str_split($bits, 8) as $b) if (strlen($b) == 8) $o .= chr(bindec($b)); return $o; }
function sg_code($secret, $t) { $k = sg_b32d($secret); $h = hash_hmac('sha1', pack('N*', 0) . pack('N*', $t), $k, true); $o = ord($h[19]) & 0xf; $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]); return str_pad($n % 1000000, 6, '0', STR_PAD_LEFT); }
function sg_totp_ok($secret, $code) { $code = preg_replace('/\D/', '', (string)$code); if (strlen($code) !== 6) return false; $t = floor(time() / 30); for ($i = -1; $i <= 1; $i++) if (hash_equals(sg_code($secret, $t + $i), $code)) return true; return false; }
function sg_totp_enabled() { return file_exists(SG_TOTP); }
function sg_totp_secret() { return trim(file_get_contents(SG_TOTP)); }
function sg_totp_new() { return sg_b32e(random_bytes(20)); }

// ---------- e-mail alerts ----------
function sg_mail_to($to, $subject, $body) {
  $h = "From: Sigma Dashboard <no-reply@sigmaeast.com>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
  return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $h);
}
function sg_mail($subject, $body) { return sg_mail_to(SG_ALERT_TO, $subject, $body); }
function sg_login_alert($who = '') {
  $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 160);
  sg_mail('تسجيل دخول إلى لوحة طلبات سجما', "تم تسجيل دخول ناجح إلى لوحة الطلبات.\nبواسطة: $who\nالوقت: " . date('Y-m-d H:i') . " (الرياض)\nالعنوان: " . sg_ip() . "\nالجهاز: $ua\n\nإن لم تكن أنت، احذف البريد من قائمة الدخول وفعّل التحقق بخطوتين من اللوحة.");
}
