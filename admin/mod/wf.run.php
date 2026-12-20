<?php
// Wafeq: save or remove the key, check what a pull would bring, bring it in. Only GET requests go to Wafeq.
if (!defined('SIGMA_DATA')) exit;
if (str_starts_with($act, 'wf_') && sg_is_admin()) {
  require_once __DIR__ . '/../../api/wf-lib.php';
  $wfBy = sg_me()['name'] ?? $who;
  if ($act === 'wf_key') {
    $k = trim((string)($_POST['key'] ?? ''));
    if ($k === '' || strlen($k) > 300 || preg_match('/\s/', $k)) $msg = 'الصق مفتاح وافق زي ما هو، من غير مسافات.';
    else { [$j, $e] = wf_get('contacts/?page_size=1', $k);
      if ($j === null) $msg = 'المفتاح ما اتحفظش: ' . $e;
      else { wf_state_put(['key' => $k, 'at' => date('c'), 'by' => $wfBy, 'err' => '']); sg_audit('ربط وافق', 'حفظ المفتاح', 'اتأكدنا إن وافق قبله'); $msg = 'تم حفظ مفتاح وافق، ووافق قبله. اضغط «افحص وافق» عشان تشوف هينزل إيه.'; } }
  } elseif ($act === 'wf_key_del') {
    wf_state_put(['key' => '', 'auto' => false]); @unlink(SIGMA_DATA . '/' . WF_PEND_FILE); sg_audit('ربط وافق', 'مسح المفتاح', ''); $msg = 'تم مسح مفتاح وافق ووقف السحب التلقائي. اللي نزل قبل كده فاضل زي ما هو.';
  } elseif ($act === 'wf_auto') {
    $on = !empty($_POST['auto']); wf_state_put(['auto' => $on]); sg_audit('ربط وافق', $on ? 'تشغيل السحب التلقائي' : 'وقف السحب التلقائي', ''); $msg = $on ? 'تم: الحركات الجديدة في وافق هتنزل لوحدها كل ' . WF_AUTO_MIN . ' دقيقة.' : 'تم وقف السحب التلقائي.';
  } elseif ($act === 'wf_check') {
    $key = wf_key();
    if ($key === '') $msg = 'احفظ مفتاح وافق الأول.';
    else { [$P, $e] = wf_pull($key);
      if ($P === null) { wf_state_put(['err' => $e]); $msg = 'السحب من وافق وقف: ' . $e; }
      else { $cls = crm_clients(); [, $n, $sample, $dup] = wf_plan($P, $wfBy, $cls);
        sigma_json_put(WF_PEND_FILE, ['at' => date('c'), 'P' => $P, 'n' => $n, 'sample' => $sample, 'dup' => $dup]); @chmod(SIGMA_DATA . '/' . WF_PEND_FILE, 0600);
        $msg = 'تم فحص وافق. راجع اللي هينزل تحت، ولو تمام اضغط «إدخال».'; } }
  } elseif ($act === 'wf_apply') {
    $pd = sigma_json(WF_PEND_FILE);
    if (empty($pd['P']) || strtotime($pd['at'] ?? '') < time() - 3600) $msg = 'افحص وافق تاني الأول (الفحص بيفضل صالح ساعة).';
    else { $cls = crm_clients(); $before = count($cls); [$ND, $n] = wf_plan($pd['P'], $wfBy, $cls);
      qy_backup_today(); qy_put($ND); if (count($cls) !== $before) crm_clients_put($cls); @unlink(SIGMA_DATA . '/' . WF_PEND_FILE);
      wf_state_put(['last' => date('c'), 'n' => $n, 'err' => '', 'auto' => !empty($_POST['auto'])]);
      sg_audit('سحب من وافق', 'إدخال', $n['inv_new'] . ' فاتورة جديدة، ' . $n['inv_upd'] . ' محدثة، ' . $n['rcpt'] . ' سند، ' . $n['crn'] . ' إشعار، ' . $n['cl_new'] . ' عميل جديد، ' . $n['dup'] . ' موجودة قبل كده');
      $msg = 'تم إدخال اللي في وافق: ' . $n['inv_new'] . ' فاتورة جديدة، ' . $n['inv_upd'] . ' فاتورة اتحدثت، ' . $n['rcpt'] . ' سند قبض، ' . $n['crn'] . ' إشعار دائن، ' . $n['cl_new'] . ' عميل جديد. ' . ($n['dup'] ? $n['dup'] . ' مستند رقمه موجود قبل كده فسيبناه زي ما هو.' : ''); }
  }
}
