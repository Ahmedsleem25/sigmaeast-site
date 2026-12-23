<?php
// Collection reports: settings (who receives them and when), a one-time send by e-mail, and a test send. Nothing else is written.
if (!defined('SIGMA_DATA')) exit;
if (in_array($act, ['rep_set', 'rep_mail', 'rep_test'], true)) {
  require_once __DIR__ . '/../../api/rep-lib.php'; $repMe = sg_me()['name'] ?? $who;
  if ($act === 'rep_set') {
    $raw = sigma_json(REP_FILE); $badM = []; $badW = [];
    foreach (rep_split($_POST['mails'] ?? '') as $x) if (($x = trim($x)) !== '' && rep_mail_norm($x) === '') $badM[] = $x;
    foreach (rep_split($_POST['wa'] ?? '', true) as $x) if (($x = trim($x)) !== '' && rep_wa_norm($x) === '') $badW[] = $x;
    if ($badM) $msg = 'عنوان بريد غير صحيح: ' . implode('، ', array_slice($badM, 0, 3));
    elseif ($badW) $msg = 'رقم واتساب غير صحيح: ' . implode('، ', array_slice($badW, 0, 3));
    else {
      $h = max(0, min(23, (int)($_POST['hour'] ?? 21))); $now = date('Y-m-d'); $old = rep_cfg();
      $raw['mails'] = array_slice(rep_list($_POST['mails'] ?? '', 'rep_mail_norm'), 0, 10); $raw['wa'] = array_slice(rep_list($_POST['wa'] ?? '', 'rep_wa_norm'), 0, 10);
      $raw['daily'] = !empty($_POST['daily']) ? 1 : 0; $raw['hour'] = $h; $raw['monthly'] = !empty($_POST['monthly']) ? 1 : 0;
      // the first automatic send is the next one due from now, never one for a day or a month that has already passed
      if ($raw['daily'] && (!$old['daily'] || $h !== $old['hour']) && (int)date('G') >= $h) $raw['sent']['d'] = $now;
      if ($raw['monthly'] && !$old['monthly']) $raw['sent']['m'] = date('Y-m', strtotime(date('Y-m-01') . ' -1 day'));
      $raw['by'] = $repMe; $raw['at'] = date('c'); rep_cfg_put($raw);
      sg_audit('إعدادات تقارير التحصيل', 'التقارير', count($raw['mails']) . ' بريد · ' . count($raw['wa']) . ' واتساب · يومي ' . ($raw['daily'] ? 'الساعة ' . $h : 'متوقف') . ' · شهري ' . ($raw['monthly'] ? 'يوم 1' : 'متوقف'));
      $msg = 'حُفظت إعدادات التقارير.';
    }
  }
  if ($act === 'rep_mail' || $act === 'rep_test') {
    $c = rep_cfg();
    if ($act === 'rep_test') { $P = rep_period('day'); $to = $c['mails']; }
    else { $P = rep_period((string)($_POST['k'] ?? 'month'), (string)($_POST['a'] ?? ''), (string)($_POST['b'] ?? ''));
      $one = rep_mail_norm($_POST['one'] ?? ''); $to = ($_POST['to'] ?? 'all') === 'one' ? ($one !== '' ? [$one] : []) : $c['mails']; }
    if (!$to) $msg = ($act === 'rep_mail' && ($_POST['to'] ?? '') === 'one') ? 'اكتب عنوان بريد صحيحاً.' : 'سجّل عنوان بريد واحداً على الأقل في إعدادات التقارير.';
    else {
      [$ok, $bad] = rep_send(rep_data($P), $to, $act === 'rep_test' ? 'test' : 'manual');
      sg_audit($act === 'rep_test' ? 'تقرير تجريبي' : 'إرسال تقرير التحصيل', 'التقارير', $P['label'] . ' · ' . implode('، ', $to) . ($bad ? ' · فشل ' . $bad : ''));
      $msg = $bad ? 'لم يُرسل التقرير إلى ' . $bad . ' من ' . count($to) . '. ' . ($GLOBALS['SD_MAIL_ERR'] ?? '') : 'أُرسل التقرير إلى ' . implode('، ', $to) . '.';
    }
  }
}
