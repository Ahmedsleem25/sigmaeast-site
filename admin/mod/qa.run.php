<?php
// «ربط قيود»: save or remove the key, check what a pull would bring, bring it in. Only GET requests go to Qoyod.
if (!defined('SIGMA_DATA')) exit;
if (str_starts_with($act, 'qa_') && sg_is_admin()) {
  require_once __DIR__ . '/../../api/qa-lib.php';
  $qaBy = sg_me()['name'] ?? $who;
  if ($act === 'qa_key') {
    $k = trim((string)($_POST['key'] ?? ''));
    if ($k === '' || strlen($k) > 300 || preg_match('/\s/', $k)) $msg = 'الصق مفتاح قيود كما هو، دون مسافات.';
    else { [$j, $e] = qa_get('customers?page=1&per_page=1', $k);
      if ($j === null) $msg = 'لم يُحفظ المفتاح: ' . $e;
      else { qa_state_put(['key' => $k, 'at' => date('c'), 'by' => $qaBy, 'err' => '']); sg_audit('ربط قيود', 'حفظ المفتاح', 'قيود قبله'); $msg = 'تم حفظ مفتاح قيود، وقيود قبله. اضغط «افحص قيود» لترى ما سيُنقل.'; } }
  } elseif ($act === 'qa_key_del') {
    qa_state_put(['key' => '', 'auto' => false]); @unlink(SIGMA_DATA . '/' . QA_PEND_FILE); sg_audit('ربط قيود', 'مسح المفتاح', ''); $msg = 'تم مسح مفتاح قيود وإيقاف السحب التلقائي. ما نُقل من قبل باقٍ كما هو.';
  } elseif ($act === 'qa_auto') {
    $on = !empty($_POST['auto']); qa_state_put(['auto' => $on]); sg_audit('ربط قيود', $on ? 'تشغيل السحب التلقائي' : 'وقف السحب التلقائي', ''); $msg = $on ? 'تم: الحركات الجديدة في قيود ستُنقل تلقائياً كل ' . QA_AUTO_MIN . ' دقيقة.' : 'تم وقف السحب التلقائي.';
  } elseif ($act === 'qa_check') {
    if (qa_key() === '') $msg = 'احفظ مفتاح قيود أولاً.';
    else { [$P, $e] = qa_pull(qa_key());
      if ($P === null) { qa_state_put(['err' => $e]); $msg = 'السحب من قيود وقف: ' . $e; }
      else { $cls = crm_clients(); [, $n, $sample] = qa_plan($P, $qaBy, $cls);
        sigma_json_put(QA_PEND_FILE, ['at' => date('c'), 'P' => $P, 'n' => $n, 'sample' => $sample]); @chmod(SIGMA_DATA . '/' . QA_PEND_FILE, 0600);
        $msg = 'تم فحص قيود. راجع ما سيُنقل أدناه، وإذا كان صحيحاً فاضغط «إدخال».'; } }
  } elseif ($act === 'qa_cus_check') { // clients' details: read from Qoyod, show what would be filled and what differs
    if (qa_key() === '') $msg = 'احفظ مفتاح قيود أولاً.';
    else { [$Q, $e] = qa_cus_fetch(qa_key());
      if ($Q === null) $msg = 'قراءة العملاء من قيود وقفت: ' . $e;
      else { $pl = qa_cus_plan($Q, crm_clients(), qy_all()); sigma_json_put(QA_CUS_FILE, ['at' => date('c')] + $pl); @chmod(SIGMA_DATA . '/' . QA_CUS_FILE, 0600);
        $msg = 'تم قراءة بيانات ' . $pl['n'] . ' عميل من قيود. راجع ما سيُكتب أدناه، ولن يتغير شيء حتى تضغط «حفظ».'; } }
  } elseif ($act === 'qa_cus_apply') {
    $pl = sigma_json(QA_CUS_FILE);
    if (!isset($pl['fill']) || strtotime($pl['at'] ?? '') < time() - 3600) $msg = 'اقرأ بيانات العملاء من قيود مرة أخرى أولاً (القراءة صالحة لمدة ساعة).';
    else { $ticks = array_values(array_filter((array)($_POST['tk'] ?? []), 'is_string')); $done = qa_cus_apply($pl, $ticks, $qaBy); @unlink(SIGMA_DATA . '/' . QA_CUS_FILE);
      $nf = 0; foreach ($done as $fs) $nf += count($fs);
      $msg = $done ? 'تم: كُتبت ' . $nf . ' خانة في بيانات ' . count($done) . ' عميل. باقي بيانات العملاء كما هي.' : 'لم يتغير شيء.'; }
  } elseif ($act === 'qa_apply') {
    $pd = sigma_json(QA_PEND_FILE);
    if (empty($pd['P']) || strtotime($pd['at'] ?? '') < time() - 3600) $msg = 'افحص قيود مرة أخرى أولاً (الفحص صالح لمدة ساعة).';
    else { $cls = crm_clients(); $nc = count($cls); [$d, $n] = qa_plan($pd['P'], $qaBy, $cls);
      qy_backup_today(); qy_put($d); if (count($cls) !== $nc) crm_clients_put($cls); @unlink(SIGMA_DATA . '/' . QA_PEND_FILE);
      qa_state_put(['last' => date('c'), 'n' => $n, 'err' => '', 'auto' => !empty($_POST['auto'])]);
      sg_audit('سحب من قيود', 'إدخال', $n['inv_new'] . ' فاتورة جديدة، ' . $n['paid_chg'] . ' تغيّر سدادها، ' . $n['rcpt_new'] . ' سند جديد، ' . $n['crn_new'] . ' إشعار جديد، ' . $n['cl_new'] . ' عميل جديد');
      $msg = 'تم إدخال ما في قيود: ' . $n['inv_new'] . ' فاتورة جديدة، ' . $n['paid_chg'] . ' فاتورة تغيّر سدادها، ' . $n['rcpt_new'] . ' سند قبض جديد، ' . $n['crn_new'] . ' إشعار دائن جديد، ' . $n['cl_new'] . ' عميل جديد.' . ($n['kept'] ? ' ' . $n['kept'] . ' مستند عدّلته يدوياً فتركناه كما هو.' : ''); }
  }
}
