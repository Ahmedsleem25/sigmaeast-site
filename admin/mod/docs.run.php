<?php
// Issued documents: quote versions, client change requests, booking after approval, contracts, signed-copy review, handover, stamp settings.
if (!defined('SIGMA_DATA')) exit;
$meName = sg_me()['name'] ?? $who;
$sd_date = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : '';
$sd_req = function ($id) { foreach (sigma_read('requests.jsonl') as $x) if (($x['id'] ?? '') === $id) { $em = crm_req_meta()[$id]['email'] ?? ''; if ($em !== '') $x['email'] = $em; return $x; } return null; }; // an official e-mail added in the admin is kept in the request's meta
$sd_setstatus = fn($id, $s, $value = null, $why = '') => sigma_status_set($id, $s, $value, $meName, $why);

if ($act === 'q_issue') {
  $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $R = $sd_req($id); $q = sigma_json('quotes.json')[$id] ?? null;
  $eq = fl_eq(); $crews = fl_crews(); $ctr = sd_contract_of($id);
  $targets = []; foreach ((array)($_POST['tg'] ?? []) as $t) { $t = (string)$t; [$k, $tid] = array_pad(explode(':', $t, 2), 2, ''); if (($k === 'eq' && isset($eq[$tid])) || ($k === 'crew' && isset($crews[$tid]))) $targets[] = $t; }
  $dst = []; foreach (array_merge(array_keys(SD_CHK_EQ), array_keys(SD_CHK_OP), array_keys(SD_CHK_VEH), array_keys(SD_CHK_VDR)) as $k) $dst[$k] = array_key_exists($_POST['dst'][$k] ?? '', SD_DOC_ST) ? $_POST['dst'][$k] : 'del';
  $lang = ($_POST['lang'] ?? '') === 'en' ? 'en' : 'ar';
  $via = ($_POST['via'] ?? '') === 'wa' ? 'wa' : 'email'; // Ahmed, 23 Dec 2026: «والعرض يتم عليه الموافق من خلال اختيار الادمن واتس او ايميل»
  if ($pm = sd_pay_missing()) $msg = 'أكمل بيانات الحساب البنكي باسم الشركة في الإعدادات أولاً (' . implode('، ', $pm) . ')، لأن العرض لا يصدر ببيانات دفع ناقصة.';
  elseif (!$R || !$q) $msg = 'احفظ بنود عرض السعر أولاً ثم أصدر النسخة.';
  elseif (!array_filter($q['items'], fn($it) => ($it['who'] ?? 'sigma') === 'sigma' && $it['price'] > 0)) $msg = 'لا يوجد بند مسعّر. سعّر بنداً واحداً على الأقل.';
  elseif ($crewErr = qs_crew_err($q)) $msg = $crewErr;
  elseif ($via === 'email' && !sd_email_ok($R['email'] ?? '')) $msg = 'اكتب الإيميل الرسمي للعميل أولاً في خانة «الإيميل الرسمي للعميل»، لأن العرض يُرسل إليه والموافقة تتم منه. أو اختر الإرسال على واتساب.';
  elseif ($ctr && $ctr['state'] !== 'rejected' && $ctr['state'] !== 'issued') $msg = 'يوجد عقد ' . $ctr['no'] . ' لهذا العرض. ألغِ العقد أولاً بطلب رسمي قبل إصدار نسخة جديدة.';
  else {
    $all = sd_versions(); $vs = $all[$id] ?? []; $s = sd_settings(); $op = ($R['op'] ?? '') === 'with' || ($R['operator'] ?? '') === 'مع مشغّل';
    $T = qs_totals($q);
    $ver = ['v' => count($vs) + 1, 'at' => date('c'), 'by' => $meName, 'lang' => $lang, 'q' => $q, 'T' => $T,
      'req' => ['no' => $R['no'] ?? strtoupper($id), 'ts' => $R['ts'] ?? '', 'name' => $R['name'] ?? '', 'phone' => $R['phone'] ?? '', 'city' => $R['city'] ?? '', 'site' => $R['site'] ?? '', 'map' => $R['map'] ?? '',
        'start' => $R['start'] ?? '', 'period' => $R['period'] ?? '', 'equipment' => $R['equipment'] ?? '', 'operator' => $R['operator'] ?? '', 'cost' => $R['cost'] ?? [], 'email' => $via === 'email' ? strtolower(trim($R['email'])) : ''],
      'targets' => $targets, 'docs' => sd_checklist($targets, $op, $eq, $crews), 'dst' => $dst, 'op' => $op, 'seal' => sd_snap($s, 'seal'), 'sig' => sd_snap($s, 'sig'), 'tv' => 3, 'co' => sd_co_all(), 'via' => $via]; // tv 2: payment independence clause; co: company details printed on it
    $ver['q']['date'] = date('Y-m-d');
    $ver['hash'] = sd_hash([$ver['v'], $ver['lang'], $ver['q'], $ver['T'], $ver['req'], $ver['docs'], $ver['dst'], $ver['seal'], $ver['sig']]);
    $vs[] = $ver; $all[$id] = $vs; sigma_json_put('qver.json', $all);
    $st = sd_state($id); $st['targets'] = $targets; $st['dst'] = $dst; $st['lang'] = $lang;
    foreach ($st['changes'] as &$c) if ($c['state'] === 'open') { $c['state'] = 'done'; $c['reply'] = 'صدرت نسخة محدثة رقم ' . $ver['v'] . '.'; $c['by'] = $meName; $c['done_at'] = date('c'); } unset($c);
    sd_state_put($id, $st);
    if ($ctr && $ctr['state'] === 'issued') { $cs = sd_contracts(); $cs[$ctr['id']]['state'] = 'void'; $cs[$ctr['id']]['void'] = ['by' => $meName, 'at' => date('c'), 'reason' => 'صدرت نسخة جديدة من العرض']; sigma_json_put('contracts.json', $cs); }
    if (in_array(sigma_status_of($id), ['جديد', 'قيد التسعير', 'طلب تعديل', 'أُرسل العرض'], true)) $sd_setstatus($id, 'أُرسل العرض', $T['total'], 'إصدار النسخة ' . $ver['v']);
    sg_audit('إصدار نسخة عرض سعر', $ver['req']['no'], 'نسخة ' . $ver['v'] . ' · ' . ($lang === 'en' ? 'إنجليزي' : 'عربي') . ' · ' . qs_money($T['total']) . ' · بصمة ' . substr($ver['hash'], 0, 12));
    if ($via === 'wa') $msg = 'تم إصدار النسخة ' . $ver['v'] . ' من العرض للموافقة على واتساب. اضغط «أرسل النسخة على واتساب»، ويوافق العميل من الرابط.';
    else { $sent = sd_send_quote($id, $ver); $st = sd_state($id); $st['mails'][] = ['k' => 'q', 'v' => $ver['v'], 'to' => $ver['req']['email'], 'at' => date('c'), 'ok' => $sent, 'by' => $meName]; sd_state_put($id, $st);
    sg_audit($sent ? 'إرسال عرض السعر على إيميل العميل' : 'تعذر إرسال عرض السعر على الإيميل', $ver['req']['no'], 'نسخة ' . $ver['v'] . ' · ' . $ver['req']['email']);
    $msg = 'تم إصدار النسخة ' . $ver['v'] . ' من العرض' . ($sent ? ' وإرسالها على الإيميل الرسمي ' . $ver['req']['email'] . '. تتم الموافقة من الرابط الذي وصل إليه.' : '. تعذّر إرسال الإيميل (' . ($GLOBALS['SD_MAIL_ERR'] ?? '') . ')، فاضغط «إعادة إرسال الإيميل».'); }
  }
}
if ($act === 'q_change') {
  $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $cid = preg_replace('/[^a-f0-9]/', '', $_POST['cid'] ?? ''); $st = sd_state($id); $reply = sigma_clean($_POST['reply'] ?? '', 500);
  $dec = ($_POST['dec'] ?? '') === 'reject' ? 'rejected' : 'done'; $ok = false;
  foreach ($st['changes'] as &$c) if ($c['id'] === $cid && $c['state'] === 'open') {
    $c['state'] = $dec; $c['reply'] = $reply; $c['by'] = $meName; $c['done_at'] = date('c'); $ok = true;
  } unset($c);
  if ($ok) { sd_state_put($id, $st); sg_audit($dec === 'rejected' ? 'رفض طلب تعديل' : 'إغلاق طلب تعديل', sd_latest($id)['req']['no'] ?? $id, $reply); $msg = $dec === 'rejected' ? 'رُفض طلب التعديل، والسبب يظهر للعميل في رابط العرض.' : 'تم إغلاق طلب التعديل.'; }
  elseif (!$msg) $msg = 'طلب التعديل غير موجود أو أُغلق.';
}
if ($act === 'q_book') {
  $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $ver = sd_latest($id); $st = sd_state($id); $eq = fl_eq(); $bk = fl_bookings();
  $from = $sd_date($_POST['from'] ?? ''); $to = $sd_date($_POST['to'] ?? '');
  if (!$ver || empty($st['accepted']) || $st['accepted']['v'] !== $ver['v']) $msg = 'الحجز يتأكد بعد موافقة العميل على آخر نسخة من العرض.';
  elseif (!$ver['targets']) $msg = 'لم تُحدَّد معدات أو أطقم في هذه النسخة. أصدر نسخة بعد اختيار المعدات.';
  elseif (!$from || !$to || $to < $from) $msg = 'اكتب موعد التسليم وتاريخ نهاية الإيجار.';
  elseif (array_filter($st['booked'], fn($b) => ($bk[$b]['state'] ?? '') === 'active')) $msg = 'الحجز مؤكد بالفعل لهذا العرض.';
  else {
    $err = [];
    foreach ($ver['targets'] as $t) {
      if (str_starts_with($t, 'crew:') && ($miss = fl_crew_missing(substr($t, 5), $eq))) $err[] = fl_target_label($t, $eq) . ' ناقص ' . implode('، ', array_map(fn($k) => FL_KINDS[$k], $miss));
      foreach (fl_conflicts($t, $from, $to, '', $bk, $eq) as $c) $err[] = (fl_no($eq[$c['eq']] ?? [])) . ' ' . ($c['b']['kind'] === 'maint' ? 'في صيانة' : 'محجوزة') . ' من ' . $c['b']['from'] . ' إلى ' . $c['b']['to'];
      if ($from <= date('Y-m-d')) foreach (fl_targets_eq($t, $eq) as $i) if (in_array($eq[$i]['status'] ?? '', ['maintenance', 'rented'], true)) $err[] = fl_no($eq[$i] ?? []) . ' حالتها الآن ' . FL_STATUS[$eq[$i]['status']];
    }
    if ($err) $msg = 'لا يمكن تأكيد الحجز بسبب تعارض: ' . implode('؛ ', array_unique($err)) . '.';
    else {
      $ids = [];
      foreach ($ver['targets'] as $t) { $bid = fl_id(); $bk[$bid] = ['id' => $bid, 'target' => $t, 'from' => $from, 'to' => $to, 'kind' => 'rent', 'client' => $ver['req']['name'], 'site' => trim($ver['req']['city'] . ' ' . $ver['req']['site']), 'ref' => $ver['req']['no'], 'qid' => $id, 'note' => '', 'state' => 'active', 'by' => $meName, 'at' => date('c')]; $ids[] = $bid; }
      sigma_json_put('bookings.json', $bk); $st['booked'] = $ids; $st['delivery'] = $from; $st['to'] = $to; sd_state_put($id, $st);
      sg_audit('تأكيد حجز بعد موافقة العميل', $ver['req']['no'], implode('، ', array_map(fn($t) => fl_target_label($t, $eq), $ver['targets'])) . " · $from ← $to");
      $msg = 'تم تأكيد الحجز وتثبيت موعد التسليم ' . $from . '. المعدات ظاهرة في التقويم.';
    }
  }
}
if ($act === 'c_issue') {
  $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $ver = sd_latest($id); $st = sd_state($id); $lang = in_array($_POST['lang'] ?? '', ['ar', 'en', 'both'], true) ? $_POST['lang'] : 'ar';
  if ($pm = sd_pay_missing()) $msg = 'أكمل بيانات الحساب البنكي باسم الشركة في الإعدادات أولاً (' . implode('، ', $pm) . ')، لأن العقد لا يصدر ببيانات دفع ناقصة.';
  elseif (!$ver || empty($st['accepted']) || $st['accepted']['v'] !== $ver['v']) $msg = 'إصدار العقد يتفعل بعد موافقة العميل على آخر نسخة من العرض.';
  elseif (($cur = sd_contract_of($id)) && $cur['state'] !== 'void') $msg = 'يوجد عقد ' . $cur['no'] . ' لهذا العرض بالفعل.';
  elseif (!sd_email_ok($cEmail = strtolower(trim((string)($_POST['email'] ?? '') ?: ($ver['req']['email'] ?? '') ?: ($sd_req($id)['email'] ?? ''))))) $msg = 'اكتب الإيميل الرسمي للعميل، لأن الموافقة على العقد تتم من الإيميل فقط.';
  else {
    require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qc-lib.php';
    $cs = sd_contracts(); $n = 0; foreach (qc_used_nos() as $no => $_) if (preg_match('/^SC-' . date('Y') . '-(\d+)$/', $no, $m)) $n = max($n, (int)$m[1]); // deleted numbers and Qoyod contract numbers are never reused
    $s = sd_settings(); $cid = fl_id(); $hw = $ver['req']['cost']['housing'] ?? ($ver['op'] ? 'renter' : 'na');
    $housing = $hw === 'sigma' ? ['على سجما', 'On Sigma'] : ($hw === 'na' || !$ver['op'] ? ['لا ينطبق (بدون مشغّل)', 'Not applicable (without operator)'] : ['على المستأجر', 'On the renter']);
    $c = ['id' => $cid, 'no' => 'SC-' . date('Y') . '-' . str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT), 'qid' => $id, 'qno' => $ver['req']['no'], 'qv' => $ver['v'], 'acc_at' => $st['accepted']['at'], 'acc_name' => $st['accepted']['name'],
      'at' => date('c'), 'by' => $meName, 'lang' => $lang, 'req' => array_merge($ver['req'], ['email' => $cEmail]), 'q' => $ver['q'], 'T' => $ver['T'], 'eqs' => $ver['docs'], 'housing' => $housing, 'delivery' => $st['delivery'] ?? '',
      'seal' => sd_snap($s, 'seal'), 'sig' => sd_snap($s, 'sig'), 'state' => 'issued', 'uploads' => [], 'handover' => [], 'tv' => 5, 'co' => sd_co_all()]; // tv 5 (24 Dec 2026): no filters-and-oils term; tv 3: timesheet approval clause; tv 4: correspondence through the official e-mail
    if ((int)($s['end_notice'] ?? 0) > 0) $c['endn'] = (int)$s['end_notice']; // the ending clause, once Ahmed set its notice period
    $c['hash'] = sd_ctr_hash($c);
    $cs[$cid] = $c; sigma_json_put('contracts.json', $cs);
    sg_audit('إصدار عقد', $c['no'], 'مرتبط بعرض ' . $c['qno'] . ' نسخة ' . $c['qv'] . ' · ' . qs_money($c['T']['total']));
    $msg = 'تم إصدار العقد ' . $c['no'] . '.';
    if (sd_email_ok($c['req']['email'] ?? '')) { $sent = sd_send_contract($c); $cs = sd_contracts(); $cs[$cid]['mails'][] = ['to' => $c['req']['email'], 'at' => date('c'), 'ok' => $sent, 'by' => $meName]; sigma_json_put('contracts.json', $cs);
      sg_audit($sent ? 'إرسال العقد على إيميل العميل' : 'تعذر إرسال العقد على الإيميل', $c['no'], $c['req']['email']);
      $msg = 'تم إصدار العقد ' . $c['no'] . ($sent ? ' وإرساله على الإيميل الرسمي ' . $c['req']['email'] . '. يوافق العميل عليه من الرابط الموجود في الإيميل، أو يرفع نسخة مختومة وموقعة.' : '. تعذّر إرسال الإيميل (' . ($GLOBALS['SD_MAIL_ERR'] ?? '') . ')، فاضغط «إعادة إرسال الإيميل» من صفحة العقد.'); }
  }
}
if (in_array($act, ['c_review', 'c_void', 'c_end', 'c_held'], true)) {
  $cs = sd_contracts(); $cid = preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? ''); $c = $cs[$cid] ?? null; $reason = sigma_clean($_POST['reason'] ?? '', 300);
  if (!$c) $msg = 'العقد غير موجود.';
  elseif ($act === 'c_review') {
    $dec = $_POST['dec'] ?? '';
    if ($c['state'] !== 'uploaded') $msg = 'لا توجد نسخة موقعة بانتظار المراجعة.';
    else {
      $k = array_key_last($c['uploads']); $c['uploads'][$k]['review'] = ['dec' => $dec === 'reject' ? 'rejected' : 'approved', 'by' => $meName, 'at' => date('c'), 'reason' => $reason];
      $c['state'] = $dec === 'reject' ? 'rejected' : 'active'; if ($c['state'] === 'active') $c['active_at'] = date('c');
      $cs[$cid] = $c; sigma_json_put('contracts.json', $cs);
      if ($c['state'] === 'active' && !in_array(sigma_status_of($c['qid']), ['تم التسليم', 'تم التحصيل'], true)) $sd_setstatus($c['qid'], 'وافق العميل', $c['T']['total'], 'اعتماد العقد الموقع');
      sg_audit($c['state'] === 'active' ? 'اعتماد العقد الموقع' : 'رفض النسخة الموقعة', $c['no'], $reason ?: 'بصمة الملف ' . substr($c['uploads'][$k]['sha'], 0, 12));
      $msg = $c['state'] === 'active' ? 'تم اعتماد العقد ' . $c['no'] . '، وصار ساري. التسليم متاح الآن.' : 'رُفضت النسخة الموقعة، ويقدر العميل يرفع نسخة جديدة من رابط العقد.';
    }
  } elseif ($act === 'c_end') {
    // ending a signed contract over a dispute (Ahmed, 21 Dec 2026): main admin only; nothing recorded is deleted
    $ed = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['date'] ?? '')) ? $_POST['date'] : '';
    if (!sg_is_admin()) $msg = 'إنهاء العقد للأدمن الرئيسي فقط.';
    elseif ($c['state'] !== 'active') $msg = 'الإنهاء بسبب خلاف للعقد الساري فقط.';
    elseif (empty($_POST['sure'])) $msg = 'ضع علامة على «متأكد» لإنهاء العقد.';
    elseif ($ed === '' || $ed > date('Y-m-d')) $msg = 'اكتب تاريخ الإنهاء، ولا يجوز أن يكون تاريخاً قادماً.';
    elseif ($ed < substr($c['active_at'] ?? $c['at'], 0, 10)) $msg = 'تاريخ الإنهاء قبل اعتماد العقد.';
    else {
      $sm = end_summary($c, $ed); $clId = end_client_of($c);
      $c['state'] = 'ended'; $c['end'] = ['date' => $ed, 'reason' => $reason, 'by' => $meName, 'at' => date('c'), 'out' => array_values(array_filter(array_column(array_filter($sm['mach'], fn($m) => $m['out'] !== ''), 'eq'), 'strlen')), 'held' => [], 'legal' => $clId];
      $cs[$cid] = $c; sigma_json_put('contracts.json', $cs);
      sg_audit('إنهاء عقد بسبب خلاف', $c['no'], $ed . ($reason !== '' ? ' · ' . $reason : '') . ' · مستحق حتى الإنهاء ' . qs_money($sm['due_total']));
      if ($clId !== '') { // a legal file on the client at «إنذار», or one more event on an open one
        require_once __DIR__ . '/../../api/legal-lib.php'; $LG = legal_all(); $r = $LG[$clId] ?? ['st' => '', 'ev' => [], 'hist' => []];
        if (in_array($r['st'] ?? '', ['', 'closed'], true)) { $r['hist'][] = ['at' => date('c'), 'by' => $meName, 'old' => $r['st'] ?? '', 'new' => 'warn']; $r['st'] = 'warn'; }
        $r['ev'][] = ['id' => bin2hex(random_bytes(5)), 'date' => $ed, 'text' => 'إنهاء العقد ' . $c['no'] . ' بسبب خلاف' . ($reason !== '' ? ': ' . $reason : ''), 'st' => $r['st'], 'at' => date('c'), 'by' => $meName];
        $r['upd'] = date('c'); $LG[$clId] = $r; legal_put($LG); sg_audit('إجراء قضائي', crm_clients()[$clId]['name'] ?? '', LEGAL_ST[$r['st']][0] . ' · إنهاء العقد ' . $c['no']);
      }
      $msg = 'تم إنهاء العقد ' . $c['no'] . ' بسبب خلاف بتاريخ ' . $ed . '. ' . ($c['end']['out'] ? 'سجّل محضر استلام لكل معدة ما زالت لدى العميل.' : 'كل المعدات أُعيدت.') . ($clId !== '' ? ' وفُتح ملف القضية على العميل.' : ' العقد غير مربوط بعميل في العملاء، فاربطه ليُفتح ملف القضية.');
    }
  } elseif ($act === 'c_held') {
    $k = sigma_clean($_POST['eq'] ?? '', 40); $on = !empty($_POST['on']);
    if (!sg_is_admin()) $msg = 'للأدمن الرئيسي فقط.';
    elseif ($c['state'] !== 'ended' || !ho_open_out($c, $k)) $msg = 'هذه المعدة ليست لدى العميل على عقد منتهٍ.';
    else { if ($on) $c['end']['held'][$k] = ['at' => date('c'), 'by' => $meName]; else unset($c['end']['held'][$k]); $cs[$cid] = $c; sigma_json_put('contracts.json', $cs);
      sg_audit($on ? 'معدة محجوزة بخلاف' : 'إلغاء حجز معدة بخلاف', $c['no'], $k ?: 'كل المعدات'); $msg = 'تم ' . ($on ? 'تعليم المعدة «محجوزة بخلاف»: العميل رافض يسلّمها.' : 'إلغاء علامة «محجوزة بخلاف».'); }
  } elseif ($act === 'c_void') {
    if ($c['state'] === 'void') $msg = 'العقد ملغي بالفعل.';
    elseif (in_array($c['state'], ['active', 'ended'], true)) $msg = 'العقد موقّع ومعتمد، فلا يمكن إلغاؤه. إذا كان هناك خلاف فاستخدم «إنهاء العقد بسبب خلاف».';
    else { $c['state'] = 'void'; $c['void'] = ['by' => $meName, 'at' => date('c'), 'reason' => $reason]; $cs[$cid] = $c; sigma_json_put('contracts.json', $cs); sg_audit('إلغاء عقد', $c['no'], $reason); $msg = 'أُلغي العقد ' . $c['no'] . '.'; }
  }
}
// resend the latest quote version or the contract to the client's official e-mail, and set that e-mail on a request (kept in its meta)
if ($act === 'q_mail') {
  $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $ver = sd_latest($id);
  if (!$ver || !sd_email_ok($ver['req']['email'] ?? '')) $msg = 'آخر نسخة من العرض ليس لها إيميل رسمي. اكتب الإيميل وأصدر نسخة جديدة.';
  elseif (!sd_rate('qmail-' . $id, 5, 3600)) $msg = 'أُرسل الإيميل عدة مرات في هذه الساعة. انتظر قليلاً.';
  else { $sent = sd_send_quote($id, $ver); $st = sd_state($id); $st['mails'][] = ['k' => 'q', 'v' => $ver['v'], 'to' => $ver['req']['email'], 'at' => date('c'), 'ok' => $sent, 'by' => $meName]; sd_state_put($id, $st);
    sg_audit($sent ? 'إعادة إرسال عرض السعر على الإيميل' : 'تعذر إرسال عرض السعر على الإيميل', $ver['req']['no'], $ver['req']['email']); $msg = $sent ? 'تم إرسال العرض على ' . $ver['req']['email'] . '.' : 'تعذّر إرسال الإيميل (' . ($GLOBALS['SD_MAIL_ERR'] ?? '') . '). حاول مرة أخرى بعد قليل.'; }
}
if ($act === 'c_mail') {
  $cid = preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? ''); $cs = sd_contracts(); $c = $cs[$cid] ?? null;
  $newEm = strtolower(trim((string)($_POST['email'] ?? '')));
  // Ahmed, 23 Dec 2026: «تكون موافقه مباشره من الايميل»: a contract issued before the e-mail step gets the client's official e-mail here.
  // The e-mail is not part of the contract's fingerprint, so its text and number stay as issued.
  if ($c && $newEm !== '' && in_array($c['state'], ['issued', 'rejected'], true) && empty($c['eacc'])) {
    if (!sd_email_ok($newEm) || mb_strlen($newEm) > 120) $emBad = true;
    elseif ($newEm !== strtolower($c['req']['email'] ?? '')) { $old = $c['req']['email'] ?? ''; $cs[$cid]['req']['email'] = $newEm; $cs[$cid]['email_set'][] = ['from' => $old, 'to' => $newEm, 'by' => $meName, 'at' => date('c')]; sigma_json_put('contracts.json', $cs); $c = $cs[$cid];
      sg_audit('الإيميل الرسمي للعقد', $c['no'], ($old ?: '—') . ' ← ' . $newEm); }
  }
  if (!empty($emBad)) $msg = 'اكتب إيميل صحيح.';
  elseif (!$c || !sd_email_ok($c['req']['email'] ?? '')) $msg = 'اكتب الإيميل الرسمي للعميل لإرسال العقد للموافقة.';
  elseif (!in_array($c['state'], ['issued', 'rejected'], true)) $msg = 'العقد ليس بانتظار موافقة العميل.';
  elseif (!sd_rate('cmail-' . $cid, 5, 3600)) $msg = 'أُرسل الإيميل عدة مرات في هذه الساعة. انتظر قليلاً.';
  else { $sent = sd_send_contract($c); $cs[$cid]['mails'][] = ['to' => $c['req']['email'], 'at' => date('c'), 'ok' => $sent, 'by' => $meName]; sigma_json_put('contracts.json', $cs);
    sg_audit($sent ? 'إرسال العقد للموافقة على الإيميل' : 'تعذر إرسال العقد على الإيميل', $c['no'], $c['req']['email']); $msg = $sent ? 'تم إرسال العقد للموافقة على ' . $c['req']['email'] . '.' : 'تعذّر إرسال الإيميل (' . ($GLOBALS['SD_MAIL_ERR'] ?? '') . '). حاول مرة أخرى بعد قليل.'; }
}
// a contract's invoice, from the contract page (Ahmed, 23 Dec 2026: «اين الفاتوره والسندات له»). It joins «كل الحسابات» under the contract's number.
if ($act === 'c_inv' && sg_is_admin()) {
  require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qy-lib.php';
  $cid = preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? ''); $c = sd_contracts()[$cid] ?? null; $cl = $c ? sd_ctr_client($c) : ''; $CLn = crm_clients();
  if (!$c || !in_array($c['state'], ['active', 'ended'], true)) $msg = 'تصدر فاتورة العقد بعد اعتماده.';
  elseif ($cl === '' || !isset($CLn[$cl])) $msg = 'اربط الطلب بعميل أولاً من صفحة الطلب، لأن الفاتورة تُسجل في حساب العميل.';
  else {
    $d = qy_all(); [$d, $code] = qy_code_for($d, $cl, $CLn[$cl]['name'] ?? '');
    $qx = sd_ctr_qy_id($d, $c);
    if ($qx === null) { $qx = 'sc' . $c['id']; $d['ctr'][$qx] = ['id' => $qx, 'no' => $c['no'], 'code' => $code, 'name' => trim(($c['req']['equipment'] ?? '') . ' · ' . ($c['req']['city'] ?? ''), ' ·'), 'refs' => [], 'sc' => $c['id'], 'at' => date('c'), 'by' => $meName, 'why' => '', 'hist' => []]; }
    [$ND, $err, $no] = qy_new_doc($d, 'inv', $cl, $CLn[$cl]['name'] ?? '', ['ctr' => $qx] + $_POST, $meName, date('Y-m-d'));
    if (!$ND) $msg = $err;
    else { qy_backup_today(); qy_put($ND); $x = $ND['inv'][$no];
      sg_audit('إصدار فاتورة للعقد', $no, $c['no'] . ' · ' . number_format($x['total'], 2) . ' ريال');
      $msg = 'تم إصدار الفاتورة ' . $no . ' بمبلغ ' . number_format($x['total'], 2) . ' ريال على العقد ' . $c['no'] . '. سجّل الدفعة عند السداد من «تسجيل دفعة».'; }
  }
}
// a payment is a receipt on one of the contract's invoices; it is edited or deleted from the receipt itself in «كل الحسابات»
if ($act === 'c_pay' && sg_is_admin()) {
  require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qy-lib.php';
  $cid = preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? ''); $c = sd_contracts()[$cid] ?? null; $ref = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_POST['oref'] ?? '')));
  $M = $c ? sd_ctr_money($c) : null;
  if (!$c || !isset($M['inv'][$ref])) $msg = 'اختر فاتورة من فواتير هذا العقد.';
  else { [$ND, $err, $rno] = qy_pay(qy_all(), $ref, $_POST, $meName, date('Y-m-d'));
    if (!$ND) $msg = $err;
    else { qy_backup_today(); qy_put($ND); $a = $ND['rcpt'][$rno]['amount'];
      sg_audit('تسجيل دفعة على العقد', $c['no'], number_format($a, 2) . ' ريال · سند ' . $rno . ' · فاتورة ' . $ref);
      $msg = 'تم تسجيل دفعة ' . number_format($a, 2) . ' ريال بسند قبض ' . $rno . ' على الفاتورة ' . $ref . '.';
      // the request is collected once every instalment of the contract is paid by receipts and the equipment is delivered
      if (!array_filter(sd_ctr_inst($c, sd_ctr_money($c, $ND)), fn($x) => $x['st'] !== 'paid') && sigma_status_of($c['qid']) === 'تم التسليم') { sigma_status_set($c['qid'], 'تم التحصيل', null, $meName, 'سُددت كل دفعات العقد ' . $c['no']); $msg .= ' اكتمل السداد وصار الطلب «تم التحصيل».'; } } }
}
// change an approved contract before anything started on it (Ahmed, 23 Dec 2026: «لا يمكني تغير من 10 ايام في العقد الي 5 ايام»):
// the contract is cancelled and kept in its history, the quote opens for a new version, the client approves it and a new contract is issued
if ($act === 'c_reopen' && sg_is_admin()) {
  $cid = preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? ''); $cs = sd_contracts(); $c = $cs[$cid] ?? null;
  if (!$c || $c['state'] !== 'active') $msg = 'هذا الزر للعقد الساري فقط.';
  elseif ($why = sd_ctr_started($c)) $msg = 'لا يمكن فتح العقد للتعديل لأنه ' . $why . '. استخدم «إنهاء العقد بسبب خلاف» أو ملحق تعديل.';
  elseif (empty($_POST['sure'])) $msg = 'علّم على خانة التأكيد أولاً.';
  else { $cs[$cid]['state'] = 'void'; $cs[$cid]['void'] = ['by' => $meName, 'at' => date('c'), 'reason' => 'فُتح للتعديل قبل بدء التنفيذ', 'was' => 'active']; sigma_json_put('contracts.json', $cs);
    $st = sd_state($c['qid']); $st['reopened'][] = ['ctr' => $c['no'], 'v' => $st['accepted']['v'] ?? null, 'by' => $meName, 'at' => date('c')]; sd_state_put($c['qid'], $st);
    sg_audit('فتح العقد للتعديل', $c['no'], 'أُلغي العقد قبل بدء التنفيذ، والعرض جاهز لنسخة جديدة');
    header('Location: ?q=' . rawurlencode($c['qid']) . '&reopened=' . rawurlencode($c['no']) . '#flow'); exit; }
}
// the client's account page for a contract: a note shown to the client, stop the link, or make a new QR (the old one stops working)
if ($act === 'c_portal') {
  $cid = preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? ''); $cs = sd_contracts(); $c = $cs[$cid] ?? null; $do = (string)($_POST['do'] ?? '');
  if (!$c) $msg = 'العقد غير موجود.';
  elseif ($do === 'note') { $cs[$cid]['portal_note'] = mb_substr(trim(strip_tags((string)($_POST['note'] ?? ''))), 0, 600); sigma_json_put('contracts.json', $cs); sg_audit('ملحوظة صفحة حساب العميل', $c['no'], mb_substr($cs[$cid]['portal_note'], 0, 80) ?: '(مُسحت)'); $msg = 'حُفظت الملاحظة التي تظهر للعميل.'; }
  elseif ($do === 'new') { $cs[$cid]['portal_rev'] = pt_rev($c) + 1; unset($cs[$cid]['portal_off']); sigma_json_put('contracts.json', $cs); sg_audit('رابط جديد لصفحة حساب العميل', $c['no'], 'أُوقف الرابط القديم'); $msg = 'أُنشئ رابط ورمز QR جديدان، وأُوقف القديم.'; }
  elseif ($do === 'off') { $cs[$cid]['portal_off'] = ['by' => $meName, 'at' => date('c')]; sigma_json_put('contracts.json', $cs); sg_audit('إيقاف صفحة حساب العميل', $c['no'], ''); $msg = 'تم إيقاف صفحة حساب العميل.'; }
  elseif ($do === 'on') { unset($cs[$cid]['portal_off']); sigma_json_put('contracts.json', $cs); sg_audit('تشغيل صفحة حساب العميل', $c['no'], ''); $msg = 'تم تشغيل صفحة حساب العميل.'; }
}
if ($act === 'q_email') {
  $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $em = strtolower(trim((string)($_POST['email'] ?? '')));
  if (!$sd_req($id)) $msg = 'الطلب غير موجود.';
  elseif (!sd_email_ok($em) || mb_strlen($em) > 120) $msg = 'اكتب إيميل صحيح.';
  else { $meta = crm_req_meta(); $old = $meta[$id]['email'] ?? ($sd_req($id)['email'] ?? ''); $meta[$id]['email'] = $em; crm_req_meta_put($meta);
    sg_audit('تعديل الإيميل الرسمي للعميل', $sd_req($id)['no'] ?? $id, ($old ?: '—') . ' ← ' . $em); $msg = 'حُفظ الإيميل الرسمي للعميل. يظهر في النسخة القادمة من العرض وفي العقد الذي يصدر بعدها.'; }
}
// sending client e-mails through the company mailbox (Ahmed, 23 Dec 2026). The password is kept on the server only and never shown again.
if ($act === 'st_smtp') {
  require_once __DIR__ . '/../../api/smtp-lib.php'; $u = strtolower(trim((string)($_POST['user'] ?? ''))); $pw = (string)($_POST['pass'] ?? '');
  if (!empty($_POST['off'])) { smtp_off(); sg_audit('إيقاف الإرسال من صندوق البريد', $u, ''); $msg = 'أُوقف الإرسال من صندوق البريد، وتُرسل الإيميلات من خادم الموقع.'; }
  elseif (!sd_email_ok($u) || !str_ends_with($u, '@' . SIGMA_MAIL_DOMAIN)) $msg = 'اكتب بريداً من بريد الشركة (@' . SIGMA_MAIL_DOMAIN . ').';
  elseif ($pw === '' && !smtp_on()) $msg = 'اكتب كلمة مرور صندوق البريد.';
  else { smtp_save($u, $pw, $meName); sg_audit('ضبط الإرسال من صندوق البريد', $u, $pw !== '' ? 'كلمة مرور جديدة' : ''); $msg = 'حُفظ. أرسل إيميلاً تجريبياً لبريدك للتأكد.'; }
}
if ($act === 'st_mailtest') {
  $to = strtolower(trim((string)($_POST['to'] ?? '')));
  if (!sd_email_ok($to)) $msg = 'اكتب إيميل صحيح.';
  elseif (!sd_rate('mailtest', 10, 3600)) $msg = 'أُرسلت عدة رسائل تجريبية في هذه الساعة. انتظر قليلاً.';
  else { $html = sd_mail_card(['title' => 'رسالة تجريبية من نظام سجما', 'ref_label' => 'رقم تجريبي', 'ref' => 'SC-TEST-0000', 'hint' => 'هذا شكل رسالة الموافقة التي تصل إلى العميل.', 'important' => 'هذه رسالة تجريبية فقط، ولا تحتاج إلى أي إجراء.',
      'intro' => 'هذه رسالة تجريبية أرسلها ' . $meName . ' من الإعدادات للتأكد من وصول إيميلات سجما.', 'btn' => 'فتح موقع سجما', 'url' => SIGMA_SITE . '/', 'need' => '']);
    $ok = sd_mail($to, 'رسالة تجريبية من ' . sd_co('co_ar'), "رسالة تجريبية من نظام سجما.\n" . SIGMA_SITE . sd_mail_foot(), null, $html);
    sg_audit($ok ? 'إرسال إيميل تجريبي' : 'تعذر إرسال إيميل تجريبي', $to, $GLOBALS['SD_MAIL_ERR'] ?? '');
    $msg = $ok ? 'تم إرسال رسالة تجريبية إلى ' . $to . '. افتح بريدك، وإن لم تجدها فابحث في الرسائل غير المرغوب فيها.' : 'تعذّر الإرسال: ' . ($GLOBALS['SD_MAIL_ERR'] ?? '') . '.'; }
}
if ($act === 'st_save') {
  // final design file (20 Dec 2026): the IBAN was found empty after an earlier save. Arabic digits are read as digits,
  // and a field left empty never wipes a saved value unless «مسح» is ticked for it.
  $s = sd_settings(); $old = $s; $keep = fn($k, $v) => ($v === '' && empty($_POST['clr'][$k])) ? ($old[$k] ?? '') : $v;
  $s['unified'] = $keep('unified', preg_replace('/[^0-9]/', '', sd_digits($_POST['unified'] ?? '')));
  require_once __DIR__ . '/../../api/banks-lib.php';
  // 24 Dec 2026: the bank is picked from the Saudi banks list (or typed under «بنك آخر»); account number and a file added. Old free-text bank kept as is.
  $s['bank'] = $keep('bank', isset($_POST['bank_pick']) ? bank_posted('bank') : sigma_clean($_POST['bank'] ?? '', 80));
  $s['acct_no'] = $keep('acct_no', bank_acct($_POST['acct_no'] ?? ''));
  $bkErr = ''; if (!empty($_FILES['bank_file']['name'])) { $sv = files_save($_FILES['bank_file']); if (is_string($sv)) $bkErr = $sv; else { if (!empty($old['bank_file'])) $s['bank_file_hist'] = array_merge($old['bank_file_hist'] ?? [], [$old['bank_file']]); $s['bank_file'] = $sv + ['by' => $meName ?? '']; } }
  $ib = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', sd_digits($_POST['iban'] ?? ''))); $ibRaw = trim((string)($_POST['iban'] ?? ''));
  $s['iban'] = $keep('iban', $ib); $s['acct'] = sigma_clean($_POST['acct'] ?? '', 120) ?: ($old['acct'] ?: SD_CO_AR);
  $s['extra_terms'] = mb_substr(trim(strip_tags((string)($_POST['extra_terms'] ?? ''))), 0, 2000);
  $enRaw = trim(sd_digits($_POST['end_notice'] ?? '')); $s['end_notice'] = $enRaw === '' ? '' : (string)(int)$enRaw;
  $co = $s['co'] ?? []; foreach (SD_CO_KEYS as $k => $_) if (isset($_POST['co'][$k])) { $v = sigma_clean(in_array($k, ['cr', 'tax'], true) ? preg_replace('/[^0-9]/', '', sd_digits($_POST['co'][$k])) : sd_digits($_POST['co'][$k]), 160); $co[$k] = $v; }
  $s['co'] = $co;
  if ($bkErr !== '') $msg = $bkErr;
  elseif ($ibRaw !== '' && $ib === '') $msg = 'رقم الآيبان المكتوب غير مقروء. اكتبه بالحروف والأرقام: SA يليه 22 رقماً.';
  elseif ($s['iban'] !== '' && !preg_match('/^SA\d{22}$/', $s['iban'])) $msg = 'رقم الآيبان السعودي يبدأ بـ SA ويليه 22 رقماً.';
  elseif ($s['unified'] !== '' && !preg_match('/^7\d{9}$/', $s['unified'])) $msg = 'الرقم الموحد للمنشأة 10 أرقام يبدأ بـ 7.';
  elseif (($co['cr'] ?? '') !== '' && !preg_match('/^\d{10}$/', $co['cr'])) $msg = 'السجل التجاري 10 أرقام.';
  elseif (($co['tax'] ?? '') !== '' && !preg_match('/^3\d{13}3$/', $co['tax'])) $msg = 'الرقم الضريبي 15 رقماً يبدأ وينتهي بالرقم 3.';
  elseif (($co['mail'] ?? '') !== '' && !filter_var($co['mail'], FILTER_VALIDATE_EMAIL)) $msg = 'البريد غير صحيح.';
  elseif ($s['end_notice'] !== '' && ((int)$s['end_notice'] < 1 || (int)$s['end_notice'] > 90 || !ctype_digit($enRaw))) $msg = 'مدة الإنذار قبل الإنهاء عدد أيام من 1 إلى 90، أو اتركها فارغة.';
  else {
    $chg = []; foreach (['unified' => 'الرقم الموحد', 'bank' => 'البنك', 'acct_no' => 'رقم الحساب', 'iban' => 'الآيبان', 'acct' => 'اسم الحساب', 'extra_terms' => 'الشروط الإضافية', 'end_notice' => 'مدة الإنذار قبل الإنهاء'] as $k => $lb) if (($old[$k] ?? '') !== $s[$k]) $chg[] = $lb . (($s[$k] === '' && ($old[$k] ?? '') !== '') ? ' (مُسح)' : '');
    foreach (SD_CO_KEYS as $k => [$lb, $_]) if (($old['co'][$k] ?? '') !== ($co[$k] ?? '')) $chg[] = $lb;
    if (($s['bank_file']['n'] ?? '') !== ($old['bank_file']['n'] ?? '')) $chg[] = 'ملف الحساب البنكي';
    sd_settings_put($s); sg_audit('تعديل بيانات الشركة والحساب', 'الإعدادات', $chg ? 'تغيّر: ' . implode('، ', $chg) : 'بدون تغيير');
    $msg = 'حُفظت بيانات الشركة. تظهر على العروض والعقود الجديدة، والنسخ الصادرة تبقى ببياناتها.';
  }
}
if ($act === 'st_img' || $act === 'st_img_del') {
  $k = ($_POST['k'] ?? '') === 'sig' ? 'sig' : 'seal'; $kl = $k === 'sig' ? 'التوقيع' : 'الختم'; $s = sd_settings();
  if ($act === 'st_img') { $r = sd_img_save($_FILES['img'] ?? null);
    if (is_string($r)) $msg = $r;
    else { if ($s[$k]) $s[$k . '_hist'][] = $s[$k] + ['until' => date('c')]; $s[$k] = $r + ['at' => date('c'), 'by' => $meName]; sd_settings_put($s); sg_audit('رفع ' . $kl, 'الإعدادات', 'بصمة ' . substr($r['sha'], 0, 12)); $msg = 'حُفظ ' . $kl . '. يظهر على العروض والعقود الجديدة فقط، والنسخ الصادرة تبقى كما هي.'; }
  } elseif ($s[$k]) { $s[$k . '_hist'][] = $s[$k] + ['until' => date('c')]; $s[$k] = null; sd_settings_put($s); sg_audit('إزالة ' . $kl, 'الإعدادات', ''); $msg = 'أُزيل ' . $kl . ' من النسخ الجديدة. النسخ الصادرة سابقاً تحتفظ به.'; }
}
