<?php
// Issued documents: quote versions, client change requests, booking after approval, contracts, signed-copy review, handover, stamp settings.
if (!defined('SIGMA_DATA')) exit;
$meName = sg_me()['name'] ?? $who;
$sd_date = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : '';
$sd_req = function ($id) { foreach (sigma_read('requests.jsonl') as $x) if (($x['id'] ?? '') === $id) return $x; return null; };
$sd_setstatus = function ($id, $s, $value = null) {
  $sf = SIGMA_DATA . '/status.json'; $ss = file_exists($sf) ? (json_decode(file_get_contents($sf), true) ?: []) : [];
  $ss[$id] = ['s' => $s, 'value' => $value ?? ($ss[$id]['value'] ?? 0), 'at' => date('c')]; file_put_contents($sf, json_encode($ss, JSON_UNESCAPED_UNICODE), LOCK_EX);
};

if ($act === 'q_issue') {
  $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $R = $sd_req($id); $q = sigma_json('quotes.json')[$id] ?? null;
  $eq = fl_eq(); $crews = fl_crews(); $ctr = sd_contract_of($id);
  $targets = []; foreach ((array)($_POST['tg'] ?? []) as $t) { $t = (string)$t; [$k, $tid] = array_pad(explode(':', $t, 2), 2, ''); if (($k === 'eq' && isset($eq[$tid])) || ($k === 'crew' && isset($crews[$tid]))) $targets[] = $t; }
  $dst = []; foreach (array_merge(array_keys(SD_CHK_EQ), array_keys(SD_CHK_OP)) as $k) $dst[$k] = array_key_exists($_POST['dst'][$k] ?? '', SD_DOC_ST) ? $_POST['dst'][$k] : 'del';
  $lang = ($_POST['lang'] ?? '') === 'en' ? 'en' : 'ar';
  if (!$R || !$q) $msg = 'احفظ بنود عرض السعر أولاً ثم أصدر النسخة.';
  elseif (!array_filter($q['items'], fn($it) => ($it['who'] ?? 'sigma') === 'sigma' && $it['price'] > 0)) $msg = 'لا يوجد بند مسعّر. سعّر بنداً واحداً على الأقل.';
  elseif ($ctr && $ctr['state'] !== 'rejected' && $ctr['state'] !== 'issued') $msg = 'يوجد عقد ' . $ctr['no'] . ' لهذا العرض. ألغِ العقد أولاً بطلب رسمي قبل إصدار نسخة جديدة.';
  else {
    $all = sd_versions(); $vs = $all[$id] ?? []; $s = sd_settings(); $op = ($R['op'] ?? '') === 'with' || ($R['operator'] ?? '') === 'مع مشغّل';
    $T = qs_totals($q);
    $ver = ['v' => count($vs) + 1, 'at' => date('c'), 'by' => $meName, 'lang' => $lang, 'q' => $q, 'T' => $T,
      'req' => ['no' => $R['no'] ?? strtoupper($id), 'ts' => $R['ts'] ?? '', 'name' => $R['name'] ?? '', 'phone' => $R['phone'] ?? '', 'city' => $R['city'] ?? '', 'site' => $R['site'] ?? '', 'map' => $R['map'] ?? '',
        'start' => $R['start'] ?? '', 'period' => $R['period'] ?? '', 'equipment' => $R['equipment'] ?? '', 'operator' => $R['operator'] ?? '', 'cost' => $R['cost'] ?? []],
      'targets' => $targets, 'docs' => sd_checklist($targets, $op, $eq, $crews), 'dst' => $dst, 'op' => $op, 'seal' => sd_snap($s, 'seal'), 'sig' => sd_snap($s, 'sig')];
    $ver['q']['date'] = date('Y-m-d');
    $ver['hash'] = sd_hash([$ver['v'], $ver['lang'], $ver['q'], $ver['T'], $ver['req'], $ver['docs'], $ver['dst'], $ver['seal'], $ver['sig']]);
    $vs[] = $ver; $all[$id] = $vs; sigma_json_put('qver.json', $all);
    $st = sd_state($id); $st['targets'] = $targets; $st['dst'] = $dst; $st['lang'] = $lang;
    foreach ($st['changes'] as &$c) if ($c['state'] === 'open') { $c['state'] = 'done'; $c['reply'] = 'صدرت نسخة محدثة رقم ' . $ver['v'] . '.'; $c['by'] = $meName; $c['done_at'] = date('c'); } unset($c);
    sd_state_put($id, $st);
    if ($ctr && $ctr['state'] === 'issued') { $cs = sd_contracts(); $cs[$ctr['id']]['state'] = 'void'; $cs[$ctr['id']]['void'] = ['by' => $meName, 'at' => date('c'), 'reason' => 'صدرت نسخة جديدة من العرض']; sigma_json_put('contracts.json', $cs); }
    sg_audit('إصدار نسخة عرض سعر', $ver['req']['no'], 'نسخة ' . $ver['v'] . ' · ' . ($lang === 'en' ? 'إنجليزي' : 'عربي') . ' · ' . qs_money($T['total']) . ' · بصمة ' . substr($ver['hash'], 0, 12));
    $msg = 'تم إصدار النسخة ' . $ver['v'] . ' من العرض. رابط العميل وزر الواتساب جاهزان.';
  }
}
if ($act === 'q_change') {
  $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $cid = preg_replace('/[^a-f0-9]/', '', $_POST['cid'] ?? ''); $st = sd_state($id); $reply = sigma_clean($_POST['reply'] ?? '', 500);
  $dec = ($_POST['dec'] ?? '') === 'reject' ? 'rejected' : 'done'; $ok = false;
  foreach ($st['changes'] as &$c) if ($c['id'] === $cid && $c['state'] === 'open') {
    if ($dec === 'rejected' && mb_strlen($reply) < 3) { $msg = 'اكتب سبب رفض طلب التعديل، يظهر للعميل.'; break; }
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
      foreach (fl_conflicts($t, $from, $to, '', $bk, $eq) as $c) $err[] = ($eq[$c['eq']]['code'] ?? '') . ' ' . ($c['b']['kind'] === 'maint' ? 'في صيانة' : 'محجوزة') . ' من ' . $c['b']['from'] . ' إلى ' . $c['b']['to'];
      if ($from <= date('Y-m-d')) foreach (fl_targets_eq($t, $eq) as $i) if (in_array($eq[$i]['status'] ?? '', ['maintenance', 'rented'], true)) $err[] = $eq[$i]['code'] . ' حالتها الآن ' . FL_STATUS[$eq[$i]['status']];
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
  if (!$ver || empty($st['accepted']) || $st['accepted']['v'] !== $ver['v']) $msg = 'إصدار العقد يتفعل بعد موافقة العميل على آخر نسخة من العرض.';
  elseif (($cur = sd_contract_of($id)) && $cur['state'] !== 'void') $msg = 'يوجد عقد ' . $cur['no'] . ' لهذا العرض بالفعل.';
  else {
    $cs = sd_contracts(); $n = 0; foreach ($cs as $c) if (preg_match('/^SC-' . date('Y') . '-(\d+)$/', $c['no'], $m)) $n = max($n, (int)$m[1]);
    $s = sd_settings(); $cid = fl_id(); $hw = $ver['req']['cost']['housing'] ?? ($ver['op'] ? 'renter' : 'na');
    $housing = $hw === 'sigma' ? ['على سجما', 'On Sigma'] : ($hw === 'na' || !$ver['op'] ? ['لا ينطبق (بدون مشغّل)', 'Not applicable (without operator)'] : ['على المستأجر', 'On the renter']);
    $c = ['id' => $cid, 'no' => 'SC-' . date('Y') . '-' . str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT), 'qid' => $id, 'qno' => $ver['req']['no'], 'qv' => $ver['v'], 'acc_at' => $st['accepted']['at'], 'acc_name' => $st['accepted']['name'],
      'at' => date('c'), 'by' => $meName, 'lang' => $lang, 'req' => $ver['req'], 'q' => $ver['q'], 'T' => $ver['T'], 'eqs' => $ver['docs'], 'housing' => $housing, 'delivery' => $st['delivery'] ?? '',
      'seal' => sd_snap($s, 'seal'), 'sig' => sd_snap($s, 'sig'), 'state' => 'issued', 'uploads' => [], 'handover' => []];
    $c['hash'] = sd_hash([$c['no'], $c['qno'], $c['qv'], $c['lang'], $c['q'], $c['T'], $c['eqs'], $c['housing'], $c['delivery'], $c['seal'], $c['sig']]);
    $cs[$cid] = $c; sigma_json_put('contracts.json', $cs);
    sg_audit('إصدار عقد', $c['no'], 'مرتبط بعرض ' . $c['qno'] . ' نسخة ' . $c['qv'] . ' · ' . qs_money($c['T']['total']));
    $msg = 'تم إصدار العقد ' . $c['no'] . '. أرسل رابطه للعميل ليختمه ويوقعه ويرفعه.';
  }
}
if (in_array($act, ['c_review', 'c_void', 'c_hand'], true)) {
  $cs = sd_contracts(); $cid = preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? ''); $c = $cs[$cid] ?? null; $reason = sigma_clean($_POST['reason'] ?? '', 300);
  if (!$c) $msg = 'العقد غير موجود.';
  elseif ($act === 'c_review') {
    $dec = $_POST['dec'] ?? '';
    if ($c['state'] !== 'uploaded') $msg = 'لا توجد نسخة موقعة بانتظار المراجعة.';
    elseif ($dec === 'reject' && mb_strlen($reason) < 3) $msg = 'اكتب سبب رفض النسخة الموقعة، يظهر للعميل.';
    else {
      $k = array_key_last($c['uploads']); $c['uploads'][$k]['review'] = ['dec' => $dec === 'reject' ? 'rejected' : 'approved', 'by' => $meName, 'at' => date('c'), 'reason' => $reason];
      $c['state'] = $dec === 'reject' ? 'rejected' : 'active'; if ($c['state'] === 'active') $c['active_at'] = date('c');
      $cs[$cid] = $c; sigma_json_put('contracts.json', $cs);
      if ($c['state'] === 'active') $sd_setstatus($c['qid'], 'مؤكد', $c['T']['total']);
      sg_audit($c['state'] === 'active' ? 'اعتماد العقد الموقع' : 'رفض النسخة الموقعة', $c['no'], $reason ?: 'بصمة الملف ' . substr($c['uploads'][$k]['sha'], 0, 12));
      $msg = $c['state'] === 'active' ? 'تم اعتماد العقد ' . $c['no'] . '، وصار ساري. التسليم متاح الآن.' : 'رُفضت النسخة الموقعة، ويقدر العميل يرفع نسخة جديدة من رابط العقد.';
    }
  } elseif ($act === 'c_void') {
    if (mb_strlen($reason) < 3) $msg = 'اكتب سبب إلغاء العقد.';
    elseif ($c['state'] === 'void') $msg = 'العقد ملغي بالفعل.';
    else { $c['state'] = 'void'; $c['void'] = ['by' => $meName, 'at' => date('c'), 'reason' => $reason]; $cs[$cid] = $c; sigma_json_put('contracts.json', $cs); sg_audit('إلغاء عقد', $c['no'], $reason); $msg = 'أُلغي العقد ' . $c['no'] . '.'; }
  } else {
    $dir = ($_POST['dir'] ?? '') === 'in' ? 'in' : 'out'; $d = $sd_date($_POST['date'] ?? '');
    if ($c['state'] !== 'active') $msg = 'لا تسليم قبل اعتماد النسخة الموقعة والمختومة من العميل.';
    elseif (!$d) $msg = 'اكتب تاريخ المحضر.';
    else {
      $c['handover'][] = ['dir' => $dir, 'date' => $d, 'eq' => sigma_clean($_POST['eq'] ?? '', 40), 'hours' => sigma_clean($_POST['hours'] ?? '', 20), 'diesel' => sigma_clean($_POST['diesel'] ?? '', 30),
        'cond' => sigma_clean($_POST['cond'] ?? '', 400), 'by' => $meName, 'at' => date('c')];
      $cs[$cid] = $c; sigma_json_put('contracts.json', $cs); sg_audit($dir === 'out' ? 'محضر تسليم للعميل' : 'محضر استلام من العميل', $c['no'], "$d · عداد " . ($_POST['hours'] ?? '') . ' · ديزل ' . ($_POST['diesel'] ?? ''));
      $msg = 'تم تسجيل محضر ' . ($dir === 'out' ? 'التسليم' : 'الاستلام') . '.';
    }
  }
}
if ($act === 'st_save') {
  $s = sd_settings();
  $s['unified'] = preg_replace('/[^0-9]/', '', (string)($_POST['unified'] ?? '')); $s['bank'] = sigma_clean($_POST['bank'] ?? '', 80);
  $s['iban'] = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['iban'] ?? ''))); $s['acct'] = sigma_clean($_POST['acct'] ?? '', 120) ?: SD_CO_AR;
  $s['extra_terms'] = mb_substr(trim(strip_tags((string)($_POST['extra_terms'] ?? ''))), 0, 2000);
  if ($s['iban'] !== '' && !preg_match('/^SA\d{22}$/', $s['iban'])) $msg = 'رقم الآيبان السعودي يبدأ بـ SA ويليه 22 رقماً.';
  elseif ($s['unified'] !== '' && !preg_match('/^7\d{9}$/', $s['unified'])) $msg = 'الرقم الموحد للمنشأة 10 أرقام يبدأ بـ 7.';
  else { sd_settings_put($s); sg_audit('تعديل بيانات التحقق والحساب', 'الإعدادات', 'الموحد ' . ($s['unified'] ?: '—') . ' · البنك ' . ($s['bank'] ?: '—')); $msg = 'حُفظت بيانات التحقق. تظهر على النسخ الجديدة فقط.'; }
}
if ($act === 'st_img' || $act === 'st_img_del') {
  $k = ($_POST['k'] ?? '') === 'sig' ? 'sig' : 'seal'; $kl = $k === 'sig' ? 'التوقيع' : 'الختم'; $s = sd_settings();
  if ($act === 'st_img') { $r = sd_img_save($_FILES['img'] ?? null);
    if (is_string($r)) $msg = $r;
    else { if ($s[$k]) $s[$k . '_hist'][] = $s[$k] + ['until' => date('c')]; $s[$k] = $r + ['at' => date('c'), 'by' => $meName]; sd_settings_put($s); sg_audit('رفع ' . $kl, 'الإعدادات', 'بصمة ' . substr($r['sha'], 0, 12)); $msg = 'حُفظ ' . $kl . '. يظهر على العروض والعقود الجديدة فقط، والنسخ الصادرة تبقى كما هي.'; }
  } elseif ($s[$k]) { $s[$k . '_hist'][] = $s[$k] + ['until' => date('c')]; $s[$k] = null; sd_settings_put($s); sg_audit('إزالة ' . $kl, 'الإعدادات', ''); $msg = 'أُزيل ' . $kl . ' من النسخ الجديدة. النسخ الصادرة سابقاً تحتفظ به.'; }
}
