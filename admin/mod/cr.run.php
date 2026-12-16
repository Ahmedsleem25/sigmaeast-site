<?php
// Commercial register: the team uploads one for a request (when the client sent it on WhatsApp), and the admin approves the reviewed
// fields into the client record or rejects the document with a reason. Nothing is sent to the client or to any outside service.
if (!defined('SIGMA_DATA')) exit;
if (in_array($act, ['cr_upload', 'cr_approve', 'cr_reject'], true)) {
  require_once __DIR__ . '/../../api/cr-lib.php';
  $crMe = sg_me(); $crName = $crMe['name'] ?? $who;
  $crId = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $crR = null;
  foreach (crm_all_requests() as $x) if (($x['id'] ?? '') === $crId) $crR = $x;
  $crNo = $crR['no'] ?? $crId; $doc = cr_get($crId);
  if (!$crR) $msg = 'الطلب غير موجود.';
  elseif (($crMe['role'] ?? '') === 'employee' && ($crR['owner'] ?? '') !== ($crMe['id'] ?? '')) $msg = 'هذا الطلب ليس مسجلاً باسمك.';
  elseif ($act === 'cr_upload') {
    $r = cr_save_upload($crId, $_FILES['file'] ?? null, $crName);
    if (!is_array($r)) $msg = $r;
    else { sg_audit('رفع سجل تجاري', $crNo, $r['file']['o']); $msg = 'رُفع السجل التجاري. راجع الحقول المستخرجة ثم اعتمدها.'; }
  } elseif (!$doc) $msg = 'لا يوجد سجل تجاري مرفوع لهذا الطلب.';
  elseif (($doc['state'] ?? '') !== 'pending' || ($_POST['sha'] ?? '') !== ($doc['file']['sha'] ?? '')) $msg = 'تغيّر السجل التجاري بعد فتح الصفحة. حدّث الصفحة وراجعه مرة أخرى.';
  elseif ($act === 'cr_reject') {
    $why = sigma_clean($_POST['why'] ?? '', 300);
    if (mb_strlen($why) < 3) $msg = 'اكتب سبب الرفض. يظهر للعميل في صفحة العرض ليرفع نسخة صحيحة.';
    else {
      $all = cr_all(); $all[$crId]['state'] = 'rejected'; $all[$crId]['review'] = ['why' => $why, 'by' => $crName, 'at' => date('c')]; cr_put($all);
      sg_audit('رفض سجل تجاري', $crNo, $why); $msg = 'رُفض السجل التجاري، وسيرى العميل السبب في صفحة العرض.';
    }
  } else { // cr_approve
    $f = cr_fields($_POST); $err = cr_check($f); $host = cr_gov_url($f['qr']); $why = sigma_clean($_POST['why'] ?? '', 300);
    if ($err) $msg = $err;
    elseif ($host === '' && mb_strlen($why) < 3) $msg = $f['qr'] === '' ? 'لم يُقرأ رمز QR من الوثيقة. اكتب كيف تحققت من السجل (مثل: طابقته في موقع وزارة التجارة) قبل الاعتماد.' : 'رمز QR لا يشير إلى نطاق حكومي (gov.sa). اكتب كيف تحققت من السجل، أو ارفض الوثيقة.';
    else {
      $cls = crm_clients(); $meta = crm_req_meta(); $cid = $meta[$crId]['client'] ?? '';
      if ($cid === '' || !isset($cls[$cid])) { $cid = ''; foreach (crm_client_dupes($f + ['phone' => ''], $cls) as $k => $d) if ($d['strong']) { $cid = $k; break; } }
      $new = $cid === '';
      if ($new) { $cid = bin2hex(random_bytes(5)); $cls[$cid] = ['id' => $cid, 'kind' => 'company', 'level' => 'new', 'owner' => $crR['owner'] ?? '', 'reqs' => [], 'created' => date('c'), 'by' => $crName,
        'vat' => crm_digits($crR['vat'] ?? '', 15), 'nat' => '', 'cname' => sigma_clean($crR['cname'] ?? '', 80), 'crole' => sigma_clean($crR['crole'] ?? '', 60), 'phone' => sigma_phone_wa($crR['phone'] ?? ''), 'email' => '', 'note' => '']; }
      $c = $cls[$cid];
      foreach (['name', 'unified', 'cr', 'city', 'activity', 'address', 'managers'] as $k) if ($f[$k] !== '') $c[$k] = $f[$k];
      if (($c['level'] ?? 'new') === 'new') { $c['level'] = 'verified'; $c['verified_at'] = date('c'); $c['verified_by'] = $crName . ' (من السجل التجاري)'; }
      $c['cr_doc'] = ['req' => $crId, 'n' => $doc['file']['n'], 'sha' => $doc['file']['sha'], 'qr_host' => $host, 'at' => date('c'), 'by' => $crName] + ($host === '' ? ['why' => $why] : []);
      $c['reqs'] = array_values(array_unique(array_merge($c['reqs'] ?? [], [$crId]))); $c['upd'] = date('c'); $c['upd_by'] = $crName;
      $cls[$cid] = $c; crm_clients_put($cls); $meta[$crId]['client'] = $cid; crm_req_meta_put($meta);
      $all = cr_all(); $all[$crId]['state'] = 'approved'; $all[$crId]['review'] = ['fields' => $f, 'client' => $cid, 'qr_host' => $host, 'why' => $why, 'by' => $crName, 'at' => date('c')]; cr_put($all);
      sg_audit('اعتماد سجل تجاري', $crNo, ($new ? 'عميل جديد: ' : 'تحديث العميل: ') . $f['name'] . ' · موحد ' . ($f['unified'] ?: '—') . ' · ' . ($host ? 'QR ' . $host : 'بدون QR حكومي: ' . $why));
      $msg = 'اعتُمد السجل التجاري و' . ($new ? 'أُنشئ العميل ' : 'حُدّث العميل ') . $f['name'] . ' ورُبط به الطلب.';
    }
  }
}
