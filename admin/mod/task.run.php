<?php
// Directions and follow-up: write and direct a task (directors only), change its state, reply or attach a file (the people it is directed to,
// and directors), edit or delete it (its writer or the main admin). Only tasks.json and uploaded files change.
if (!defined('SIGMA_DATA')) exit;
$TK_OUT = $TK_OUT ?? null;
if ($act === 'nt_read' && !sg_previewing()) { require_once __DIR__ . '/../../api/task-lib.php'; $nn = nt_read(sg_me()['id'] ?? '', preg_replace('/[^a-f0-9]/', '', $_POST['nid'] ?? '')); $msg = $nn ? 'تمت قراءة الإشعارات.' : 'لا توجد إشعارات جديدة.'; }
if (in_array($act, ['tk_add', 'tk_edit', 'tk_st', 'tk_reply', 'tk_del'], true)) {
  require_once __DIR__ . '/../../api/task-lib.php'; require_once __DIR__ . '/../../api/files-lib.php';
  $tkMe = sg_me(); $tkUsers = sg_users(); $tkAll = tk_all(); $tkNow = date('c'); $tkName = $tkMe['name'] ?? $who;
  $tkId = preg_replace('/[^a-f0-9]/', '', $_POST['tid'] ?? ''); $tk = $tkAll[$tkId] ?? null;
  $tkTo = function () use ($tkUsers) { $o = []; foreach ((array)($_POST['to'] ?? []) as $id) { $id = preg_replace('/[^a-f0-9]/', '', (string)$id); if (isset($tkUsers[$id]) && ($tkUsers[$id]['status'] ?? '') !== 'suspended') $o[] = $id; } return array_values(array_unique($o)); };
  $tkDate = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) && strtotime((string)$v) ? (string)$v : '';
  if (sg_previewing()) $msg = 'أنت في وضع المعاينة، والحفظ متوقف فيه. اخرج من المعاينة أولاً.';
  elseif ($act === 'tk_add' || $act === 'tk_edit') {
    $title = sigma_clean($_POST['title'] ?? '', 200); $note = sigma_clean($_POST['note'] ?? '', 2000); $to = $tkTo();
    $prio = isset(TK_PRIO[$_POST['prio'] ?? '']) ? $_POST['prio'] : 'normal'; $kind = isset(TK_KIND[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'task'; $due = $tkDate($_POST['due'] ?? '');
    $link = (string)($_POST['link'] ?? ''); if (!preg_match('/^\?[A-Za-z0-9=&_:%.#\-]{1,200}$/', $link)) $link = ''; // a page of this admin only
    if (!tk_director($tkMe)) $msg = 'كتابة التوجيهات للمدير العام والمدير التنفيذي ومدير التخطيط والتطوير الاستراتيجي.';
    elseif ($act === 'tk_edit' && (!$tk || ($tk['by'] !== ($tkMe['id'] ?? '') && !sg_is_admin()))) $msg = 'تعديل المهمة لمن كتبها أو للأدمن الرئيسي.';
    elseif ($title === '') $msg = 'اكتب المهمة أو اختر أمراً من «يحتاج انتباهك اليوم».';
    elseif (!$to) $msg = 'اختر شخصاً واحداً على الأقل توجّه إليه المهمة.';
    else {
      if ($act === 'tk_add') {
        $tkId = bin2hex(random_bytes(6));
        $tk = ['id' => $tkId, 'kind' => $kind, 'title' => $title, 'note' => $note, 'prio' => $prio, 'due' => $due, 'to' => $to, 'link' => $link, 'src' => sigma_clean($_POST['src'] ?? '', 120),
          'st' => 'new', 'by' => $tkMe['id'] ?? '', 'by_name' => $tkName, 'at' => $tkNow, 'replies' => [], 'hist' => [['at' => $tkNow, 'by' => $tkName, 'what' => 'كتب ' . TK_KIND[$kind] . ' ووجّهها إلى ' . tk_names(['to' => $to], $tkUsers)]], 'sent' => []];
        $new = $to;
      } else {
        $chg = []; foreach (['title' => 'النص', 'note' => 'التفاصيل', 'prio' => 'الأولوية', 'due' => 'الموعد', 'kind' => 'النوع'] as $k => $l) if (($tk[$k] ?? '') !== $$k) $chg[] = $l;
        if ($tk['to'] !== $to) $chg[] = 'الموجّه إليهم';
        $new = array_values(array_diff($to, (array)$tk['to']));
        if ($due !== ($tk['due'] ?? '')) unset($tk['sent']['pre'], $tk['sent']['late']); // a new date gets its own reminder
        $tk = array_merge($tk, ['kind' => $kind, 'title' => $title, 'note' => $note, 'prio' => $prio, 'due' => $due, 'to' => $to]);
        $tk['hist'][] = ['at' => $tkNow, 'by' => $tkName, 'what' => 'عدّل ' . ($chg ? implode('، ', $chg) : 'بدون تغيير')];
      }
      // the e-mail sent now already tells them the date: no day-before reminder the same day, and no late notice for a date already past
      if ($due !== '' && $due <= date('Y-m-d', strtotime('+1 day')) && empty($tk['sent']['pre'])) $tk['sent']['pre'] = date('Y-m-d');
      if ($due !== '' && $due < date('Y-m-d') && empty($tk['sent']['late'])) $tk['sent']['late'] = date('Y-m-d');
      $tkAll[$tkId] = $tk; tk_put($tkAll);
      $TK_OUT = ['id' => $tkId, 'sent' => []];
      nt_add($new, 'new', $tk, 'من ' . $tkName . ((($tk['due'] ?? '') !== '') ? ' · موعدها ' . $tk['due'] : ''), $tkMe['id'] ?? '');
      if ($act === 'tk_edit') nt_add(array_diff((array)$tk['to'], $new), 'edit', $tk, 'عدّلها ' . $tkName, $tkMe['id'] ?? '');
      foreach ($new as $uid) { $u = $tkUsers[$uid]; $TK_OUT['sent'][] = ['name' => $u['name'], 'res' => tk_mail_user($u, $tk, 'new', $tkUsers, $tkName), 'wa' => tk_wa($u, $tk, 'new', $tkUsers)]; }
      sg_audit($act === 'tk_add' ? 'توجيه مهمة' : 'تعديل مهمة', mb_substr($title, 0, 80), 'إلى ' . tk_names($tk, $tkUsers));
      $msg = $act === 'tk_add' ? 'تم توجيه ' . TK_KIND[$kind] . ' إلى ' . tk_names($tk, $tkUsers) . '.' : 'تم حفظ التعديل.';
    }
  } elseif (!$tk || !tk_sees($tk, $tkMe)) $msg = 'المهمة غير موجودة.';
  elseif ($act === 'tk_st') {
    $st = isset(TK_ST[$_POST['st'] ?? '']) ? $_POST['st'] : '';
    $mine = in_array($tkMe['id'] ?? '', (array)$tk['to'], true);
    if ($st === '' || (!$mine && !tk_director($tkMe))) $msg = 'تغيير الحالة لمن وُجّهت إليه المهمة أو للمدير.';
    elseif ($st === $tk['st']) $msg = 'الحالة كما هي.';
    else {
      $tk['hist'][] = ['at' => $tkNow, 'by' => $tkName, 'what' => 'غيّر الحالة: ' . TK_ST[$tk['st']][0] . ' ← ' . TK_ST[$st][0]];
      $tk['st'] = $st; $tk['done_at'] = $st === 'done' ? $tkNow : '';
      $tkAll[$tkId] = $tk; tk_put($tkAll);
      nt_add(array_merge([$tk['by']], (array)$tk['to']), $st === 'done' ? 'done' : 'st', $tk, $tkName . ': ' . TK_ST[$st][0], $tkMe['id'] ?? '');
      if ($st === 'done' && ($tk['by'] ?? '') !== ($tkMe['id'] ?? '')) tk_mail_user($tkUsers[$tk['by']] ?? null, $tk, 'done', $tkUsers, $tkName);
      sg_audit('حالة مهمة', mb_substr($tk['title'], 0, 80), TK_ST[$st][0]);
      $msg = 'تم تغيير الحالة إلى «' . TK_ST[$st][0] . '».';
    }
  } elseif ($act === 'tk_reply') {
    $text = sigma_clean($_POST['text'] ?? '', 2000); $file = null; $err = '';
    if (!empty($_FILES['file']['name'])) { $sv = files_save($_FILES['file']); if (is_string($sv)) $err = $sv; else $file = $sv; }
    if ($err) $msg = $err;
    elseif ($text === '' && !$file) $msg = 'اكتب الرد أو أرفق ملفاً.';
    else {
      $tk['replies'][] = ['at' => $tkNow, 'uid' => $tkMe['id'] ?? '', 'by' => $tkName, 'text' => $text] + ($file ? ['file' => $file] : []);
      nt_add(array_merge([$tk['by']], (array)$tk['to']), 'reply', $tk, $tkName . ': ' . mb_substr($text !== '' ? $text : 'أرفق ملفاً', 0, 120), $tkMe['id'] ?? '');
      $tkAll[$tkId] = $tk; tk_put($tkAll); sg_audit('رد على مهمة', mb_substr($tk['title'], 0, 80), $file ? 'مع ملف' : '');
      $msg = 'تم إضافة الرد.';
    }
  } elseif ($act === 'tk_del') {
    if ($tk['by'] !== ($tkMe['id'] ?? '') && !sg_is_admin()) $msg = 'حذف المهمة لمن كتبها أو للأدمن الرئيسي.';
    else { $gone = sigma_json('tasks-deleted.json'); $gone[$tkId] = $tk + ['del' => ['at' => $tkNow, 'by' => $tkName]]; sigma_json_put('tasks-deleted.json', $gone);
      unset($tkAll[$tkId]); tk_put($tkAll); sg_audit('حذف مهمة', mb_substr($tk['title'], 0, 80)); $msg = 'تم حذف المهمة، ونسخة منها محفوظة في سجل المحذوفات.'; }
  }
}
