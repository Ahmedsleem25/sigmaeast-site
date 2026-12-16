<?php
// Commercial register from the clients page: uploaded for an existing client, or to add a new one. The reader runs in the admin's
// own browser (cr.js), and the reviewer approves the checked fields into the client record. Nothing goes to the client or outside.
if (!defined('SIGMA_DATA')) exit;
if (in_array($act, ['crc_upload', 'crc_approve', 'crc_reject'], true)) {
  require_once __DIR__ . '/../../api/cr-lib.php';
  $ccMe = sg_me(); $ccName = $ccMe['name'] ?? $who; $ccEmp = ($ccMe['role'] ?? '') === 'employee'; $ccUid = $ccMe['id'] ?? '';
  $ccCls = crm_clients(); $ccCid = preg_replace('/[^a-f0-9]/', '', $_POST['cid'] ?? ''); $ccKey = preg_replace('/[^a-f0-9]/', '', $_POST['d'] ?? '');
  if ($act === 'crc_upload') {
    if ($ccCid !== '' && !isset($ccCls[$ccCid])) $msg = 'العميل غير موجود.';
    elseif ($ccCid !== '' && !can('co', 'edit')) $msg = 'رفع سجل لعميل موجود يحتاج صلاحية تعديل العملاء.';
    elseif ($ccCid !== '' && $ccEmp && ($ccCls[$ccCid]['owner'] ?? '') !== $ccUid) $msg = 'هذا العميل ليس مسجلاً باسمك.';
    else {
      $ccKey = $ccCid !== '' ? $ccCid : bin2hex(random_bytes(6));
      $r = cr_save_upload($ccKey, $_FILES['file'] ?? null, $ccName, CR_CL, ['cid' => $ccCid, 'uid' => $ccUid]);
      if (!is_array($r)) $msg = $r;
      else {
        sg_audit('رفع سجل تجاري', $ccCid !== '' ? $ccCls[$ccCid]['name'] : 'عميل جديد', $r['file']['o']);
        $msg = 'رُفع السجل التجاري. راجع الحقول المستخرجة ثم اعتمدها.';
        if ($ccCid !== '') $_GET['c'] = $ccCid; else $_GET['crd'] = $ccKey;
      }
    }
  } else {
    $doc = cr_get($ccKey, CR_CL); $dc = $doc['cid'] ?? '';
    if (!$doc) $msg = 'لا يوجد سجل تجاري مرفوع بهذا الرقم.';
    elseif ($dc !== '' && !isset($ccCls[$dc])) $msg = 'العميل غير موجود.';
    elseif ($ccEmp && ($dc !== '' ? ($ccCls[$dc]['owner'] ?? '') : ($doc['uid'] ?? '')) !== $ccUid) $msg = 'هذا السجل ليس مسجلاً باسمك.';
    elseif (($doc['state'] ?? '') !== 'pending' || ($_POST['sha'] ?? '') !== ($doc['file']['sha'] ?? '')) $msg = 'تغيّر السجل التجاري بعد فتح الصفحة. حدّث الصفحة وراجعه مرة أخرى.';
    elseif ($act === 'crc_reject') {
      $why = sigma_clean($_POST['why'] ?? '', 300);
      if (mb_strlen($why) < 3) $msg = 'اكتب سبب الرفض.';
      else {
        $all = cr_all(CR_CL); $all[$ccKey]['state'] = 'rejected'; $all[$ccKey]['review'] = ['why' => $why, 'by' => $ccName, 'at' => date('c')]; cr_put($all, CR_CL);
        sg_audit('رفض سجل تجاري', $dc !== '' ? $ccCls[$dc]['name'] : 'عميل جديد', $why); $msg = 'رُفض السجل التجاري، ولم يتغير شيء في بيانات العميل.';
      }
      if ($dc !== '') $_GET['c'] = $dc;
    } else { // crc_approve
      $f = cr_fields($_POST);
      if ($dc !== '') foreach (['name', 'unified', 'cr'] as $k) if ($f[$k] === '' && !empty($ccCls[$dc][$k])) $f[$k] = $ccCls[$dc][$k]; // left empty: keep what the client record has
      $host = cr_gov_url($f['qr']); $why = sigma_clean($_POST['why'] ?? '', 300); $err = cr_approve_err($f, $host, $why); $to = $dc;
      if (!$err) {
        $strong = array_filter(crm_client_dupes($f + ['phone' => ''], $ccCls, $dc), fn($d) => $d['strong']);
        if ($strong && $dc !== '') $err = 'الرقم الموجود في السجل مسجل لعميل آخر: ' . reset($strong)['c']['name'] . '. راجع العميلين قبل الاعتماد.';
        elseif ($strong) $to = array_key_first($strong); // the company is already a client: update it instead of a second record
      }
      if ($err) { $msg = $err; if ($dc !== '') $_GET['c'] = $dc; else $_GET['crd'] = $ccKey; }
      else {
        $new = $to === '';
        if ($new) { $to = bin2hex(random_bytes(5)); $ccCls[$to] = ['id' => $to, 'kind' => 'company', 'level' => 'new', 'owner' => $ccEmp ? $ccUid : '', 'reqs' => [], 'created' => date('c'), 'by' => $ccName,
          'vat' => '', 'nat' => '', 'cname' => '', 'crole' => '', 'phone' => '', 'email' => '', 'note' => '']; }
        $ccCls[$to] = cr_apply($ccCls[$to], $f, $doc, $host, $why, $ccName, ['src' => 'clients']); crm_clients_put($ccCls);
        $all = cr_all(CR_CL); $rec = $all[$ccKey];
        $rec['state'] = 'approved'; $rec['cid'] = $to; $rec['review'] = ['fields' => $f, 'client' => $to, 'qr_host' => $host, 'why' => $why, 'by' => $ccName, 'at' => date('c')];
        if ($ccKey !== $to) { // a new client's document moves under the client id, after any document that client already had
          $prev = $all[$to] ?? null;
          if ($prev) $rec['hist'] = array_slice(array_merge($prev['hist'] ?? [], [['file' => $prev['file'], 'state' => $prev['state'], 'at' => $prev['at'], 'by' => $prev['by'], 'review' => $prev['review'] ?? null]], $rec['hist'] ?? []), -10);
          unset($all[$ccKey]);
        }
        $all[$to] = $rec; cr_put($all, CR_CL);
        sg_audit('اعتماد سجل تجاري', $f['name'], ($new ? 'عميل جديد' : 'تحديث العميل') . ' · موحد ' . ($f['unified'] ?: '—') . ' · ' . ($host ? 'QR ' . $host : 'بدون QR حكومي: ' . $why));
        $msg = 'اعتُمد السجل التجاري و' . ($new ? 'أُضيف العميل ' : 'حُدّثت بيانات العميل ') . $f['name'] . ($dc === '' && !$new ? ' (كان مسجلاً من قبل)' : '') . '.';
        $_GET['c'] = $to; unset($_GET['crd']);
      }
    }
  }
}
