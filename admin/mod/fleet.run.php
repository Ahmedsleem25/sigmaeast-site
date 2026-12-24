<?php
// Fleet actions: equipment, crews, drivers, documents, bookings.
if (!defined('SIGMA_DATA')) exit;
$meName = sg_me()['name'] ?? $who;
$fl_date = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : '';

if ($act === 'eq_save' || $act === 'eq_edit') {
  $eq = fl_eq(); $crews = fl_crews(); $isNew = $act === 'eq_save';
  $id = $isNew ? fl_id() : preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $old = $eq[$id] ?? null;
  $kind = array_key_exists($_POST['kind'] ?? '', FL_KINDS) ? $_POST['kind'] : 'other';
  $f = ['name' => sigma_clean($_POST['name'] ?? '', 80) ?: FL_KINDS[$kind], 'kind' => $kind, 'brand' => sigma_clean($_POST['brand'] ?? '', 40), 'model' => sigma_clean($_POST['model'] ?? '', 40),
    'year' => preg_match('/^(19|20)\d{2}$/', $_POST['year'] ?? '') ? (int)$_POST['year'] : '', 'specs' => sigma_clean($_POST['specs'] ?? '', 160),
    'chassis' => strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_POST['chassis'] ?? ''))), 'plate' => sigma_clean($_POST['plate'] ?? '', 30),
    'status' => array_key_exists($_POST['status'] ?? '', FL_STATUS) ? $_POST['status'] : 'available', 'site' => sigma_clean($_POST['site'] ?? '', 120), 'note' => sigma_clean($_POST['note'] ?? '', 300)];
  $crew = (string)($_POST['crew'] ?? '');
  $err = '';
  if (!$isNew && !$old) $err = 'المعدة غير موجودة.';
  elseif ($f['chassis'] === '') $err = 'رقم الهيكل مطلوب لكل معدة.';
  else foreach ($eq as $x) if ($x['id'] !== $id && ($x['chassis'] ?? '') === $f['chassis']) { $err = 'رقم الهيكل مسجل لمعدة أخرى: ' . fl_no($x) . '.'; break; }
  if (!$err && $crew !== '') {
    if (!in_array($kind, FL_CREW_KINDS, true)) $err = 'طقم الأسفلت فيه فرادة ورصاصة استيل ورصاصة كفرات فقط.';
    elseif ($crew === 'new') { $no = $crews ? max(array_column($crews, 'no')) + 1 : 1; $crew = fl_id(); $crews[$crew] = ['id' => $crew, 'no' => $no, 'name' => 'طقم أسفلت ' . $no, 'created' => date('c')]; $newCrew = true; }
    elseif (!isset($crews[$crew])) $err = 'الطقم غير موجود.';
    if (!$err) foreach (fl_crew_members($crew, $eq) as $m) if ($m['id'] !== $id && $m['kind'] === $kind) { $err = $crews[$crew]['name'] . ' فيه ' . FL_KINDS[$kind] . ' بالفعل (' . fl_no($m) . '). انقلها أولاً.'; break; }
  }
  if ($err) $msg = $err;
  else {
    if (!empty($newCrew)) sigma_json_put('crews.json', $crews);
    $rec = ($old ?: ['id' => $id, 'code' => fl_next_code($eq, 'SG-EQ-'), 'created' => date('c'), 'by' => $meName]);
    $rec = array_merge($rec, $f, ['crew' => $crew]);
    $eq[$id] = $rec; fl_eq_put($eq);
    $chg = []; if ($old) foreach (['status', 'crew', 'chassis', 'site'] as $k) if (($old[$k] ?? '') !== $rec[$k]) $chg[] = $k . ': ' . ($old[$k] ?? '') . ' ← ' . $rec[$k];
    $recNo = fl_no(fl_eq()[$id] ?? $rec); sg_audit($isNew ? 'إضافة معدة' : 'تعديل معدة', $recNo, $isNew ? fl_eq_label($rec) : implode(' · ', $chg));
    $msg = ($isNew ? 'أُضيفت المعدة ' : 'حُفظت المعدة ') . $recNo . (!empty($newCrew) ? ' وأُنشئ ' . $crews[$crew]['name'] : '') . '.';
  }
}
if ($act === 'eq_del') {
  $eq = fl_eq(); $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $r = trim((string)($_POST['reason'] ?? ''));
  $used = array_filter(fl_bookings(), fn($b) => ($b['state'] ?? '') !== 'cancelled' && $b['to'] >= date('Y-m-d') && in_array($id, fl_targets_eq($b['target'], $eq), true));
  if (!isset($eq[$id])) $msg = 'المعدة غير موجودة.';
  elseif ($used) $msg = 'المعدة عليها حجز قائم أو قادم. ألغِ الحجز أولاً.';
  else { $c = fl_no($eq[$id] ?? []); unset($eq[$id]); fl_eq_put($eq); sg_audit('حذف معدة', $c, (sigma_clean($r, 200) !== '' ? 'السبب: ' . sigma_clean($r, 200) : '')); $msg = 'حُذفت المعدة ' . $c . '.'; }
}
if ($act === 'crew_add') {
  $crews = fl_crews(); $no = $crews ? max(array_column($crews, 'no')) + 1 : 1; $id = fl_id();
  $crews[$id] = ['id' => $id, 'no' => $no, 'name' => 'طقم أسفلت ' . $no, 'created' => date('c')]; sigma_json_put('crews.json', $crews);
  sg_audit('إضافة طقم أسفلت', 'طقم أسفلت ' . $no); $msg = 'أُضيف طقم أسفلت ' . $no . '. أضف له معداته من نموذج المعدة.';
}
if ($act === 'crew_del') {
  $crews = fl_crews(); $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? '');
  if (!isset($crews[$id])) $msg = 'الطقم غير موجود.';
  elseif (fl_crew_members($id)) $msg = 'انقل معدات الطقم أولاً ثم احذفه.';
  else { $n = $crews[$id]['name']; unset($crews[$id]); sigma_json_put('crews.json', $crews); sg_audit('حذف طقم', $n); $msg = 'حُذف ' . $n . '.'; }
}
if ($act === 'drv_save' || $act === 'drv_edit') {
  $dr = fl_drivers(); $isNew = $act === 'drv_save'; $id = $isNew ? fl_id() : preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $old = $dr[$id] ?? null;
  $name = sigma_clean($_POST['name'] ?? '', 80); $ph = trim((string)($_POST['phone'] ?? '')); $phone = $ph === '' ? '' : sg_norm_phone($ph);
  if (!$isNew && !$old) $msg = 'السائق غير موجود.';
  elseif ($name === '') $msg = 'اكتب اسم السائق أو المشغّل.';
  elseif ($ph !== '' && !$phone) $msg = 'رقم الجوال غير صحيح.';
  else {
    $rec = ($old ?: ['id' => $id, 'code' => fl_next_code($dr, 'SG-DR-'), 'created' => date('c'), 'by' => $meName]);
    $rec = array_merge($rec, ['name' => $name, 'phone' => $phone, 'role' => ($_POST['role'] ?? '') === 'operator' ? 'operator' : 'driver', 'status' => ($_POST['status'] ?? '') === 'off' ? 'off' : 'active', 'note' => sigma_clean($_POST['note'] ?? '', 200)]);
    $dr[$id] = $rec; sigma_json_put('drivers.json', $dr); sg_audit($isNew ? 'إضافة سائق' : 'تعديل سائق', $rec['code'] . ' ' . $name);
    $msg = ($isNew ? 'أُضيف ' : 'حُفظ ') . $name . ' بالكود ' . $rec['code'] . '.';
  }
}
if ($act === 'drv_del') {
  $dr = fl_drivers(); $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? '');
  if (!isset($dr[$id])) $msg = 'السائق غير موجود.';
  else { $n = $dr[$id]['code'] . ' ' . $dr[$id]['name']; unset($dr[$id]); sigma_json_put('drivers.json', $dr); sg_audit('حذف سائق', $n, (sigma_clean($_POST['reason'] ?? '', 200) !== '' ? 'السبب: ' . sigma_clean($_POST['reason'] ?? '', 200) : '')); $msg = 'حُذف ' . $n . '.'; }
}
if ($act === 'doc_save') {
  require_once __DIR__ . '/../../api/banks-lib.php';
  $docs = fl_docs(); $owner = ($_POST['owner'] ?? '') === 'drv' ? 'drv' : 'eq'; $oid = preg_replace('/[^a-f0-9]/', '', $_POST['oid'] ?? '');
  $list = $owner === 'drv' ? fl_drivers() : fl_eq();
  $kinds = fl_doc_kinds($owner, $list[$oid] ?? null); $kind = array_key_exists($_POST['kind'] ?? '', $kinds) ? $_POST['kind'] : '';
  $exp = $fl_date($_POST['exp'] ?? '');
  if (!isset($list[$oid]) || !$kind) $msg = 'اختر المعدة أو السائق ونوع الورقة.';
  elseif ($kind === 'bank' && ($bkIb = bank_iban($_POST['iban'] ?? '')) !== '' && !preg_match('/^SA\d{22}$/', $bkIb)) $msg = 'رقم الآيبان السعودي يبدأ بـ SA ويليه 22 رقماً.';
  elseif ($kind === 'bank' && bank_posted('bank') === '') $msg = 'اختر البنك أو اكتب اسمه.';
  elseif ($exp === '' && !in_array($kind, FL_DOCS_NOEXP, true)) $msg = 'اكتب تاريخ الانتهاء أو الموعد القادم، حتى يشتغل التنبيه.';
  else {
    $cur = fl_doc_of($docs, $owner, $oid, $kind); $id = $cur['id'] ?? fl_id();
    $file = $cur['file'] ?? null; $err = '';
    if (!empty($_FILES['file']['name'])) { $sv = files_save($_FILES['file']); if (is_string($sv)) $err = $sv; else { if ($file) $hist = array_merge($cur['hist'] ?? [], [$file + ['exp' => $cur['exp'] ?? '']]); $file = $sv; } }
    if ($err) $msg = $err;
    else {
      $docs[$id] = ['id' => $id, 'owner' => $owner, 'oid' => $oid, 'kind' => $kind, 'no' => sigma_clean($_POST['no'] ?? '', 40), 'exp' => $exp, 'file' => $file, 'hist' => $hist ?? ($cur['hist'] ?? []), 'by' => $meName, 'at' => date('c')]
        + ($kind === 'bank' ? ['bank' => bank_posted('bank'), 'iban' => bank_iban($_POST['iban'] ?? ''), 'acct_no' => bank_acct($_POST['acct_no'] ?? ''), 'no' => ''] : []);
      sigma_json_put('docs.json', $docs);
      sg_audit($cur ? 'تحديث ورقة رسمية' : 'إضافة ورقة رسمية', ($owner === 'eq' ? fl_no($list[$oid] ?? []) : ($list[$oid]['code'] ?? '')) . ' · ' . $kinds[$kind], 'ينتهي ' . $exp . (!empty($_FILES['file']['name']) ? ' · رُفع ملف' : ''));
      $msg = 'حُفظت ورقة «' . $kinds[$kind] . '» لـ ' . ($owner === 'eq' ? fl_no($list[$oid] ?? []) : ($list[$oid]['code'] ?? '')) . '.';
    }
  }
}
if ($act === 'doc_del') {
  $docs = fl_docs(); $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? '');
  if (isset($docs[$id])) { sg_audit('حذف ورقة رسمية', $docs[$id]['kind'] . ' ' . $docs[$id]['oid']); unset($docs[$id]); sigma_json_put('docs.json', $docs); $msg = 'حُذفت الورقة.'; }
}
if ($act === 'bk_save') {
  $bk = fl_bookings(); $eq = fl_eq(); $target = (string)($_POST['target'] ?? '');
  $from = $fl_date($_POST['from'] ?? ''); $to = $fl_date($_POST['to'] ?? ''); $kind = ($_POST['kind'] ?? '') === 'maint' ? 'maint' : 'rent';
  $ids = fl_targets_eq($target, $eq);
  if (!$ids) $msg = 'اختر معدة أو طقماً فيه معدات.';
  elseif (!$from || !$to || $to < $from) $msg = 'اكتب تاريخ البداية والنهاية، والنهاية بعد البداية.';
  elseif (str_starts_with($target, 'crew:') && $kind === 'rent' && ($miss = fl_crew_missing(substr($target, 5), $eq))) $msg = 'الطقم ناقص: ' . implode('، ', array_map(fn($k) => FL_KINDS[$k], $miss)) . '. لا يُحجز طقم غير مكتمل.';
  else {
    $cf = fl_conflicts($target, $from, $to, '', $bk, $eq);
    $maintNow = $from <= date('Y-m-d') && $to >= date('Y-m-d') ? array_filter($ids, fn($i) => in_array($eq[$i]['status'] ?? '', $kind === 'rent' ? ['maintenance', 'rented'] : ['rented'], true)) : [];
    if ($cf || $maintNow) {
      $l = []; foreach ($cf as $c) $l[] = (fl_no($eq[$c['eq']] ?? [])) . ' ' . ($c['b']['kind'] === 'maint' ? 'في صيانة' : 'محجوزة') . ' من ' . $c['b']['from'] . ' إلى ' . $c['b']['to'] . ($c['b']['client'] ? ' (' . $c['b']['client'] . ')' : '');
      foreach ($maintNow as $i) $l[] = fl_no($eq[$i] ?? []) . ' حالتها الآن ' . FL_STATUS[$eq[$i]['status']];
      $msg = 'لا يمكن الحجز بسبب تعارض: ' . implode('؛ ', array_unique($l)) . '.';
    } else {
      $id = fl_id();
      $bk[$id] = ['id' => $id, 'target' => $target, 'from' => $from, 'to' => $to, 'kind' => $kind, 'client' => sigma_clean($_POST['client'] ?? '', 120), 'site' => sigma_clean($_POST['site'] ?? '', 120),
        'ref' => sigma_clean($_POST['ref'] ?? '', 40), 'note' => sigma_clean($_POST['note'] ?? '', 200), 'state' => 'active', 'by' => $meName, 'at' => date('c')];
      sigma_json_put('bookings.json', $bk); sg_audit($kind === 'maint' ? 'جدولة صيانة' : 'حجز معدة', fl_target_label($target, $eq), "$from ← $to · " . $bk[$id]['client']);
      $msg = 'تم ' . ($kind === 'maint' ? 'تسجيل الصيانة' : 'الحجز') . ': ' . fl_target_label($target, $eq) . " من $from إلى $to.";
    }
  }
}
if ($act === 'bk_cancel') {
  $bk = fl_bookings(); $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? '');
  if (isset($bk[$id])) { $bk[$id]['state'] = 'cancelled'; $bk[$id]['cancel'] = ['by' => $meName, 'at' => date('c'), 'reason' => sigma_clean($_POST['reason'] ?? '', 200)]; sigma_json_put('bookings.json', $bk); sg_audit('إلغاء حجز', fl_target_label($bk[$id]['target']), $bk[$id]['from'] . ' ← ' . $bk[$id]['to']); $msg = 'أُلغي الحجز.'; }
}
