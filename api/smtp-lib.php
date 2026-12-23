<?php
// Sending client e-mails through the company mailbox (Ahmed, 23 Dec 2026: «لماذا لا تفعل ارسال الايميل للموافقه مباشرتا من خلال الايميل»).
// PHP mail() leaves from the web server, which the domain's SPF and DKIM do not cover, so Gmail and Outlook can drop it or put it in spam.
// Once the main admin types the mailbox password in Settings, every client e-mail goes through Hostinger's mail server (SMTP over SSL)
// as the mailbox itself, signed with the domain's DKIM. The password stays in a private file on the server (0600) and is never shown again.
if (!defined('SIGMA_DATA')) exit;

const SMTP_FILE = 'smtp.json';
const SMTP_HOST = 'smtp.hostinger.com';
const SMTP_PORT = 465;

function smtp_cfg() { $c = sigma_json(SMTP_FILE); return ['user' => (string)($c['user'] ?? ''), 'pass' => (string)($c['pass'] ?? ''), 'at' => (string)($c['at'] ?? ''), 'by' => (string)($c['by'] ?? ''), 'last' => (array)($c['last'] ?? [])]; }
function smtp_on() { $c = smtp_cfg(); return $c['user'] !== '' && $c['pass'] !== ''; }
function smtp_save($user, $pass, $by) {
  $c = smtp_cfg(); $c['user'] = $user; if ($pass !== '') $c['pass'] = $pass; $c['at'] = date('c'); $c['by'] = $by;
  $f = SIGMA_DATA . '/' . SMTP_FILE; file_put_contents($f, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); @chmod($f, 0600);
}
function smtp_off() { $f = SIGMA_DATA . '/' . SMTP_FILE; $c = smtp_cfg(); $c['pass'] = ''; file_put_contents($f, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); @chmod($f, 0600); }
function smtp_note_result($ok, $err) { $f = SIGMA_DATA . '/' . SMTP_FILE; if (!is_file($f)) return; $c = sigma_json(SMTP_FILE); $c['last'] = ['at' => date('c'), 'ok' => (bool)$ok, 'err' => mb_substr((string)$err, 0, 200)]; file_put_contents($f, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); @chmod($f, 0600); }

// $headers: full header block (From, Reply-To, MIME…), each line ending in \r\n; $subject already encoded. Returns [ok, error text].
function smtp_send($to, $subjectEnc, $body, $headers) {
  $c = smtp_cfg(); if ($c['user'] === '' || $c['pass'] === '') return [false, 'لم تُكتب كلمة مرور البريد في الإعدادات'];
  $host = getenv('SIGMA_SMTP_TEST') ?: ('ssl://' . SMTP_HOST . ':' . SMTP_PORT); // local tests only point this at a fake server
  $fp = @stream_socket_client($host, $en, $es, 20, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => SMTP_HOST]]));
  if (!$fp) return [false, 'تعذر الاتصال بخادم البريد'];
  stream_set_timeout($fp, 20);
  $read = function () use ($fp) { $d = ''; while (($l = fgets($fp, 1024)) !== false) { $d .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; } return $d; };
  $cmd = function ($s, $want) use ($fp, $read) { if ($s !== null) fwrite($fp, $s . "\r\n"); $r = $read(); return [str_starts_with($r, (string)$want), trim($r)]; };
  $fail = function ($why) use ($fp) { @fwrite($fp, "QUIT\r\n"); @fclose($fp); return [false, $why]; };
  [$ok] = $cmd(null, 220); if (!$ok) return $fail('خادم البريد لم يستجب');
  [$ok] = $cmd('EHLO sigmaeast.com', 250); if (!$ok) return $fail('خادم البريد رفض بدء الجلسة');
  [$ok] = $cmd('AUTH LOGIN', 334); if (!$ok) return $fail('خادم البريد رفض تسجيل الدخول');
  [$ok] = $cmd(base64_encode($c['user']), 334); if (!$ok) return $fail('خادم البريد رفض اسم البريد');
  [$ok] = $cmd(base64_encode($c['pass']), 235); if (!$ok) return $fail('كلمة مرور البريد غير صحيحة');
  [$ok] = $cmd('MAIL FROM:<' . $c['user'] . '>', 250); if (!$ok) return $fail('خادم البريد رفض المرسل');
  [$ok, $r] = $cmd('RCPT TO:<' . $to . '>', 250); if (!$ok) return $fail('خادم البريد رفض عنوان المستلم');
  [$ok] = $cmd('DATA', 354); if (!$ok) return $fail('خادم البريد رفض الرسالة');
  $msg = 'To: <' . $to . ">\r\nSubject: " . $subjectEnc . "\r\nDate: " . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . '@sigmaeast.com>' . "\r\n" . $headers . "\r\n" . $body;
  $msg = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $msg));
  [$ok] = $cmd($msg . "\r\n.", 250); if (!$ok) return $fail('خادم البريد لم يقبل الرسالة');
  @fwrite($fp, "QUIT\r\n"); @fclose($fp); return [true, ''];
}
