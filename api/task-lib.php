<?php
// Directions and follow-up («التوجيهات والمتابعة»), Ahmed, 24 Dec 2026: the General Manager, the Executive Manager and the planning manager write
// a note or a task and direct it to one or more admin users, picked by e-mail or mobile number from the permissions list. A task is free text,
// or taken with one tap from the home page's «يحتاج انتباهك اليوم»; it is not tied to a client or an invoice («غير مربوطه بعملاء او فواتير ...
// حتي لو خارج العمل»). Each has a due date, a priority and a state (new → in progress → done); the person it is directed to replies or attaches a file.
// Notices: an e-mail when a task is directed to someone (and a ready WhatsApp message for the sender to send by hand, as there is no WhatsApp
// provider), a reminder the day before it is due, and a notice to its writer when it is late or done. Kept in tasks.json; nothing else is touched.
if (!defined('SIGMA_DATA')) exit;
const TK_FILE = 'tasks.json';
// the four main job titles in the permissions (Ahmed, 24 Dec 2026; «ابنيها بالاقتراح 1» for his own title)
const TK_TITLES = ['gm' => 'المدير العام', 'em' => 'المدير التنفيذي', 'plan' => 'مدير التخطيط والتطوير الاستراتيجي', 'ops' => 'مشرف التشغيل والأسطول'];
const TK_DIRECT = ['gm', 'em', 'plan']; // titles that write and direct tasks and see them all
const TK_PRIO = ['urgent' => ['عاجل', 'dg'], 'high' => ['مهم', 'wr'], 'normal' => ['عادي', 'nt']];
const TK_ST = ['new' => ['جديدة', 'pr'], 'doing' => ['قيد التنفيذ', 'wr'], 'done' => ['تمت', 'ok']];
const TK_KIND = ['task' => 'مهمة', 'note' => 'ملحوظة'];

function tk_all() { $d = sigma_json(TK_FILE); return is_array($d) ? $d : []; }
function tk_put($d) { sigma_json_put(TK_FILE, $d); }
function tk_title($u) { $t = (string)($u['title'] ?? ''); return $t === 'x' ? trim((string)($u['title_x'] ?? '')) : (TK_TITLES[$t] ?? ''); }
// who may write and direct: the main admin, and users whose job title is one of TK_DIRECT
function tk_director($u) { return $u && (($u['role'] ?? '') === 'admin' || in_array($u['title'] ?? '', TK_DIRECT, true)); }
function tk_sees($t, $u) { return tk_director($u) || in_array($u['id'] ?? '', (array)($t['to'] ?? []), true) || ($t['by'] ?? '') === ($u['id'] ?? ''); }
function tk_late($t, $today) { return ($t['st'] ?? '') !== 'done' && ($t['due'] ?? '') !== '' && $t['due'] < $today; }
function tk_contact($u) { return ($u['email'] ?? '') !== '' ? $u['email'] : (($u['phone'] ?? '') !== '' ? '0' . substr($u['phone'], 3) : ''); }
function tk_names($t, $users) { return implode('، ', array_map(fn($id) => $users[$id]['name'] ?? 'مستخدم محذوف', (array)($t['to'] ?? []))); }

function tk_text($t, $kind, $users) {
  $due = ($t['due'] ?? '') !== '' ? "\nالموعد: " . $t['due'] : '';
  $head = ['new' => 'وُجّهت إليك ' . (TK_KIND[$t['kind'] ?? 'task'] ?? 'مهمة') . ' من ' . ($t['by_name'] ?? ''), 'pre' => 'تذكير: موعد هذه المهمة غداً', 'late' => 'تأخرت هذه المهمة عن موعدها', 'done' => 'أنهى ' . tk_names($t, $users) . ' هذه المهمة'][$kind];
  return $head . ":\n\n" . $t['title'] . (($t['note'] ?? '') !== '' ? "\n" . $t['note'] : '') . $due . "\nالأولوية: " . (TK_PRIO[$t['prio']][0] ?? 'عادي')
    . ($kind === 'late' || $kind === 'done' ? "\nموجّهة إلى: " . tk_names($t, $users) : '') . "\n\nللمتابعة من لوحة الإدارة: " . SIGMA_SITE . '/admin/?p=task&t=' . $t['id'];
}
function tk_subject($t, $kind) { return ['new' => 'مهمة جديدة: ', 'pre' => 'تذكير بموعد مهمة: ', 'late' => 'مهمة متأخرة: ', 'done' => 'تمت المهمة: '][$kind] . mb_substr($t['title'], 0, 70); }
// one e-mail to one user; returns the result line kept in the send log
function tk_mail_user($u, $t, $kind, $users, $by) {
  if (!$u || ($u['email'] ?? '') === '') return 'لا يوجد بريد مسجل';
  require_once __DIR__ . '/docs-lib.php';
  $ok = sd_mail_send($u['email'], tk_subject($t, $kind), tk_text($t, $kind, $users));
  $res = $ok ? 'أُرسل بالبريد' : 'تعذر الإرسال بالبريد';
  if (function_exists('sg_send_log')) sg_send_log(['new' => 'توجيه مهمة', 'pre' => 'تذكير بموعد مهمة', 'late' => 'مهمة متأخرة', 'done' => 'مهمة منتهية'][$kind], $u['id'], 'email', $u['email'], $res, $by);
  return $res;
}
// WhatsApp: a ready message to send by hand to the registered number
function tk_wa($u, $t, $kind, $users) { return ($u['phone'] ?? '') !== '' ? 'https://wa.me/' . $u['phone'] . '?text=' . rawurlencode(tk_text($t, $kind, $users)) : ''; }

// once a day at most per task and notice: the day-before reminder to the people it is directed to, and the late notice to its writer
function tk_tick() {
  $f = SIGMA_DATA . '/' . TK_FILE; if (!is_file($f)) return 0;
  $lk = @fopen(SIGMA_DATA . '/tasks.lock', 'c'); if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) return 0;
  $today = date('Y-m-d'); $tom = date('Y-m-d', strtotime('+1 day')); $d = tk_all(); $users = function_exists('sg_users') ? sg_users() : sigma_json('users.json'); $n = 0;
  foreach ($d as $id => $t) {
    if (($t['st'] ?? '') === 'done' || ($t['due'] ?? '') === '') continue;
    if ($t['due'] === $tom && empty($t['sent']['pre'])) { foreach ((array)$t['to'] as $uid) tk_mail_user($users[$uid] ?? null, $t, 'pre', $users, 'تذكير تلقائي'); nt_add($t['to'], 'pre', $t, 'موعدها غداً'); $d[$id]['sent']['pre'] = $today; $n++; }
    if ($t['due'] < $today && empty($t['sent']['late'])) { tk_mail_user($users[$t['by']] ?? null, $t, 'late', $users, 'تنبيه تلقائي'); nt_add(array_merge([$t['by']], (array)$t['to']), 'late', $t, 'فات موعدها ' . $t['due']); $d[$id]['sent']['late'] = $today; $n++; }
  }
  if ($n) tk_put($d);
  flock($lk, LOCK_UN); fclose($lk); return $n;
}

// Personal notifications («إشعاراتي», Ahmed, 24 Dec 2026: «لكل موظف يكون في اشعارات خاصه بيه»): each user's own list, shown under the bell.
// notifs.json: user id => newest first, at most NT_MAX each. Read marks are the user's own. Nothing else is written.
const NT_FILE = 'notifs.json'; const NT_MAX = 100;
const NT_KIND = ['new' => 'مهمة جديدة', 'reply' => 'رد على مهمة', 'st' => 'تغيّرت حالة مهمة', 'pre' => 'تذكير بموعد', 'late' => 'مهمة متأخرة', 'done' => 'مهمة منتهية', 'edit' => 'تعديل مهمة'];
function nt_all() { $d = sigma_json(NT_FILE); return is_array($d) ? $d : []; }
// one notice to each user in $uids (the person who did the act is left out); $t the task it is about
function nt_add($uids, $kind, $t, $line, $skip = '') {
  $uids = array_values(array_unique(array_filter((array)$uids, fn($u) => $u !== '' && $u !== $skip))); if (!$uids) return;
  $d = nt_all(); $now = date('c');
  foreach ($uids as $u) { $L = (array)($d[$u] ?? []); array_unshift($L, ['id' => bin2hex(random_bytes(5)), 'at' => $now, 'k' => $kind, 'tid' => $t['id'], 'title' => mb_substr($t['title'], 0, 160), 'line' => mb_substr($line, 0, 200), 'read' => 0]); $d[$u] = array_slice($L, 0, NT_MAX); }
  sigma_json_put(NT_FILE, $d);
}
function nt_mine($uid) { return (array)(nt_all()[$uid] ?? []); }
function nt_unread($uid) { return count(array_filter(nt_mine($uid), fn($n) => empty($n['read']))); }
// mark read: one notice, all of one task's notices, or all
function nt_read($uid, $id = '', $tid = '') {
  $d = nt_all(); if (empty($d[$uid])) return 0; $n = 0;
  foreach ($d[$uid] as &$x) if (empty($x['read']) && ($id === '' && $tid === '' || $x['id'] === $id || ($tid !== '' && $x['tid'] === $tid))) { $x['read'] = 1; $n++; } unset($x);
  if ($n) sigma_json_put(NT_FILE, $d); return $n;
}
