<?php
// Handover and return records on a contract: checklist, hour meter, diesel level, receiver, optional photos, and the signed scan.
if (!defined('SIGMA_DATA')) exit;
if ($act === 'c_hand' || $act === 'c_hand_sign') {
  $hoName = sg_me()['name'] ?? $who;
  $cs = sd_contracts(); $cid = preg_replace('/[^a-f0-9]/', '', $_POST['c'] ?? ''); $c = $cs[$cid] ?? null;
  if (!$c) $msg = 'العقد غير موجود.';
  elseif ($act === 'c_hand') {
    $dir = ($_POST['dir'] ?? '') === 'in' ? 'in' : 'out';
    $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['date'] ?? '')) ? $_POST['date'] : '';
    $tm = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)($_POST['time'] ?? '')) ? $_POST['time'] : '';
    $codes = array_column($c['eqs'] ?? [], 'eq'); $code = sigma_clean($_POST['eq'] ?? '', 40);
    $hrsRaw = str_replace(',', '.', trim((string)($_POST['hours'] ?? ''))); $hrs = is_numeric($hrsRaw) ? round((float)$hrsRaw, 1) : null;
    $dsl = array_key_exists($_POST['diesel'] ?? '', HO_DIESEL) ? $_POST['diesel'] : '';
    $rcv = sigma_clean($_POST['rcv'] ?? '', 80);
    $chk = []; foreach (HO_CHK as $k => $l) $chk[$k] = [($_POST['chk'][$k] ?? 'ok') === 'issue' ? 'issue' : 'ok', sigma_clean($_POST['chn'][$k] ?? '', 160)];
    $open = ho_open_out($c, $code);
    if ($c['state'] === 'ended' && $dir === 'out') $msg = 'العقد منتهٍ بسبب خلاف، والمتاح عليه محضر استلام فقط.';
    elseif ($c['state'] !== 'active' && $c['state'] !== 'ended') $msg = 'لا تسليم قبل اعتماد النسخة الموقعة والمختومة من العميل.';
    elseif (!$d) $msg = 'اكتب تاريخ المحضر.';
    elseif ($d > date('Y-m-d')) $msg = 'لا يُسجل محضر بتاريخ قادم.';
    elseif ($codes && !in_array($code, $codes, true)) $msg = 'اختر المعدة من معدات العقد.';
    elseif ($hrs === null || $hrs < 0) $msg = 'اكتب قراءة عداد الساعات بالأرقام.';
    elseif ($dsl === '') $msg = 'اختر مستوى الديزل.';
    elseif (mb_strlen($rcv) < 3) $msg = 'اكتب اسم ' . ($dir === 'out' ? 'المستلم من طرف العميل' : 'المسلّم من طرف العميل') . '.';
    elseif (array_filter($chk, fn($x) => $x[0] === 'issue' && $x[1] === '')) $msg = 'اكتب ملاحظة لكل بند عليه ملاحظة.';
    elseif ($dir === 'out' && $open) $msg = 'المعدة ' . $code . ' مسلّمة للعميل منذ ' . $open['date'] . ' ولم تُستلم بعد.';
    elseif ($dir === 'in' && !$open) $msg = 'لا يوجد محضر تسليم مفتوح للمعدة ' . ($code ?: '') . '. سجّل التسليم أولاً.';
    elseif ($dir === 'in' && $d < $open['date']) $msg = 'تاريخ الاستلام قبل تاريخ التسليم (' . $open['date'] . ').';
    elseif ($dir === 'in' && is_numeric($open['hours']) && $hrs < (float)$open['hours']) $msg = 'قراءة العداد أقل من قراءته عند التسليم (' . $open['hours'] . ').';
    else {
      // photos are optional: only when the condition needs proof
      $ph = []; $err = '';
      if (!empty($_FILES['ph']['name']) && is_array($_FILES['ph']['name'])) foreach ($_FILES['ph']['name'] as $i => $nm) {
        if (($_FILES['ph']['error'][$i] ?? 4) === 4) continue;
        if (count($ph) >= HO_PH_MAX) { $err = 'الحد ' . HO_PH_MAX . ' صور للمحضر.'; break; }
        if (!preg_match('/\.(jpe?g|png|webp)$/i', $nm)) { $err = 'صور المحضر بصيغة JPG أو PNG أو WEBP فقط.'; break; }
        $r = files_save(['name' => $nm, 'type' => $_FILES['ph']['type'][$i], 'tmp_name' => $_FILES['ph']['tmp_name'][$i], 'error' => $_FILES['ph']['error'][$i], 'size' => $_FILES['ph']['size'][$i]]);
        if (is_string($r)) { $err = $r; break; } $ph[] = $r;
      }
      if ($err) { foreach ($ph as $f) files_delete($f['n']); $msg = $err; }
      else {
        $h = ['id' => fl_id(), 'no' => ho_next_no(), 'dir' => $dir, 'date' => $d, 'time' => $tm, 'eq' => $code, 'eid' => ho_fleet_id($code), 'hours' => $hrs, 'diesel' => $dsl, 'chk' => $chk,
          'cond' => sigma_clean($_POST['cond'] ?? '', 400), 'rcv' => $rcv, 'rcv_role' => sigma_clean($_POST['rcv_role'] ?? '', 60), 'photos' => $ph, 'signed' => null, 'by' => $hoName, 'at' => date('c'), 'pair' => '', 'issues' => []];
        if ($dir === 'in') { $h['pair'] = $open['id']; $h['used'] = is_numeric($open['hours']) ? round($hrs - (float)$open['hours'], 1) : null; $h['issues'] = ho_new_issues($open, $h); }
        $c['handover'][] = $h; $cs[$cid] = $c; sigma_json_put('contracts.json', $cs);
        // the machine's status follows the record, and the first delivery moves the request to «تم التسليم»
        if ($h['eid']) { $fe = fl_eq(); if (isset($fe[$h['eid']])) { $fe[$h['eid']]['status'] = $dir === 'out' ? 'rented' : 'available'; sigma_json_put('equipment.json', $fe); } }
        if ($dir === 'out' && in_array(sigma_status_of($c['qid']), ['جديد', 'قيد التسعير', 'أُرسل العرض', 'وافق العميل', 'طلب تعديل'], true)) sigma_status_set($c['qid'], 'تم التسليم', null, $hoName, 'محضر تسليم ' . $h['no']);
        sg_audit(HO_DIR[$dir], $c['no'], $h['no'] . ' · ' . ($code ?: 'كل المعدات') . " · $d · عداد $hrs · ديزل " . HO_DIESEL[$dsl] . ($h['issues'] ? ' · ملاحظات جديدة: ' . count($h['issues']) : ''));
        if ($h['issues']) sg_audit('خلاف تلف محتمل', $c['no'], $h['no'] . ' · ' . implode('؛ ', $h['issues']));
        $msg = 'تم تسجيل محضر ' . ($dir === 'out' ? 'التسليم' : 'الاستلام') . ' ' . $h['no'] . '. اطبعه ليوقّعه العميل، ثم ارفع النسخة الموقعة.' . ($h['issues'] ? ' عليه ملاحظات لم تكن عند التسليم.' : '');
      }
    }
  } else {
    $hid0 = preg_replace('/[^a-f0-9]/', '', $_POST['h'] ?? ''); $k = null;
    foreach ($c['handover'] ?? [] as $i => $h) if (($h['id'] ?? '') === $hid0) $k = $i;
    if ($k === null) $msg = 'المحضر غير موجود.';
    elseif (!empty($c['handover'][$k]['signed'])) $msg = 'النسخة الموقعة من هذا المحضر مرفوعة ومقفلة.';
    else {
      $r = files_save($_FILES['file'] ?? null);
      if (is_string($r)) $msg = $r;
      else {
        $r['sha'] = hash_file('sha256', FILES_DIR . '/' . $r['n']); $r['by'] = $hoName;
        $c['handover'][$k]['signed'] = $r; $cs[$cid] = $c; sigma_json_put('contracts.json', $cs);
        sg_audit('رفع محضر موقع', $c['no'], $c['handover'][$k]['no'] . ' · بصمة ' . substr($r['sha'], 0, 12));
        $msg = 'تم رفع النسخة الموقعة من المحضر ' . $c['handover'][$k]['no'] . ' وقفلها ببصمة الملف.';
      }
    }
  }
}
