<?php
// Clients and company checks, request owners and follow-ups, employee codes, the commission rate and the employee's internal request form.
// Nothing here sends WhatsApp or e-mail to a client: the employee presses the wa.me link on the page himself.
if (!defined('SIGMA_DATA')) exit;
$meName = sg_me()['name'] ?? $who; $meId = sg_me()['id'] ?? '';
$isEmpRole = (sg_me()['role'] ?? '') === 'employee';
$wq = null; // result of a Wathq lookup, shown on the clients page

// the fields a client record keeps
$clFields = function ($src) {
  $email = filter_var(trim((string)($src['email'] ?? '')), FILTER_VALIDATE_EMAIL) ? strtolower(substr(trim($src['email']), 0, 120)) : '';
  return ['kind' => ($src['kind'] ?? '') === 'person' ? 'person' : 'company', 'name' => sigma_clean($src['name'] ?? '', 160),
    'unified' => crm_digits($src['unified'] ?? '', 10), 'cr' => crm_digits($src['cr'] ?? '', 10), 'vat' => crm_digits($src['vat'] ?? '', 15),
    'nat' => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string)($src['nat'] ?? '')), 0, 8)), 'city' => sigma_clean($src['city'] ?? '', 80),
    'cname' => sigma_clean($src['cname'] ?? '', 80), 'crole' => sigma_clean($src['crole'] ?? '', 60), 'phone' => sigma_phone_wa($src['phone'] ?? ''), 'email' => $email,
    'note' => sigma_clean($src['note'] ?? '', 400)];
};
$dupText = function ($d) { $c = $d['c']; return $c['name'] . ($c['owner'] ?? '' ? ' (مسجل باسم ' . crm_user_name($c['owner']) . ')' : '') . ' — ' . implode('، ', $d['why']); };
$findReq = function ($id) { foreach (crm_all_requests() as $r) if (($r['id'] ?? '') === $id) return $r; return null; };
$mayTouch = fn($r) => !$isEmpRole || ($r['owner'] ?? '') === $meId; // an employee works only on his own requests

if ($act === 'rq_client_new' || $act === 'rq_client_link') {
  $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $r = $findReq($id); $meta = crm_req_meta(); $cls = crm_clients();
  if (!$r) $msg = 'الطلب غير موجود.';
  elseif ($act === 'rq_client_link') {
    $cid = preg_replace('/[^a-f0-9]/', '', $_POST['cid'] ?? '');
    if (!isset($cls[$cid])) $msg = 'اختر عميلاً من القائمة.';
    else {
      $meta[$id]['client'] = $cid; crm_req_meta_put($meta);
      $cls[$cid]['reqs'] = array_values(array_unique(array_merge($cls[$cid]['reqs'] ?? [], [$id]))); crm_clients_put($cls);
      sg_audit('ربط طلب بعميل', $r['no'] ?? $id, $cls[$cid]['name']); $msg = 'رُبط الطلب بالعميل ' . $cls[$cid]['name'] . '.';
    }
  } else {
    $c = $clFields(['kind' => ($r['unified'] ?? '') || ($r['cr'] ?? '') ? 'company' : ($_POST['kind'] ?? 'company')] + $r + ['note' => '']);
    $reason = sigma_clean($_POST['reason'] ?? '', 200);
    $strong = array_filter(crm_client_dupes($c, $cls), fn($d) => $d['strong']);
    if ($strong && $reason === '') $msg = 'يوجد عميل بنفس بيانات الشركة: ' . $dupText(reset($strong)) . '. اربط الطلب به بدلاً من إنشاء عميل جديد، أو اكتب سبب إنشاء سجل منفصل.';
    else {
      $cid = bin2hex(random_bytes(5));
      $cls[$cid] = $c + ['id' => $cid, 'level' => 'new', 'owner' => $r['owner'] ?? '', 'reqs' => [$id], 'created' => date('c'), 'by' => $meName] + ($reason !== '' ? ['dup_reason' => $reason] : []);
      crm_clients_put($cls); $meta[$id]['client'] = $cid; crm_req_meta_put($meta);
      sg_audit('إنشاء عميل من طلب', $r['no'] ?? $id, $c['name'] . ($reason !== '' ? ' · رغم التشابه: ' . $reason : '')); $msg = 'أُضيف العميل ' . $c['name'] . ' ورُبط به الطلب. وثّق بياناته من صفحة العملاء.';
    }
  }
}

// commission split between employees (admin only, before the quote is issued); an empty form clears it
if ($act === 'rq_split') {
  $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $r = $findReq($id); $users = sg_users(); $sp = []; $reason = sigma_clean($_POST['reason'] ?? '', 200);
  foreach ((array)($_POST['su'] ?? []) as $k => $u) { $pc = (float)str_replace(',', '.', (string)($_POST['sp'][$k] ?? 0)); if ($u !== '' && $pc > 0) $sp[$u] = ($sp[$u] ?? 0) + $pc; }
  if (!$r) $msg = 'الطلب غير موجود.';
  elseif (crm_quote_at($id) !== '') $msg = 'صدر العرض لهذا الطلب، فلا يُضبط تقسيم العمولة بعده.';
  elseif (array_diff_key($sp, $users)) $msg = 'اختر الموظفين من القائمة.';
  elseif ($sp && count($sp) < 2) $msg = 'التقسيم يكون بين موظفين اثنين أو أكثر. للموظف الواحد غيّر المسؤول عن الطلب.';
  elseif ($sp && abs(array_sum($sp) - 100) > 0.01) $msg = 'مجموع النسب يجب أن يكون 100٪ (الحالي ' . qs_num(array_sum($sp)) . '٪).';
  elseif (mb_strlen($reason) < 3) $msg = 'اكتب سبب التقسيم.';
  else {
    $meta = crm_req_meta();
    if ($sp) { $meta[$id]['split'] = $sp; $meta[$id]['split_at'] = date('c'); } else unset($meta[$id]['split'], $meta[$id]['split_at']);
    $meta[$id]['split_hist'][] = ['split' => $sp, 'why' => $reason, 'by' => $meName, 'at' => date('c')]; crm_req_meta_put($meta);
    $txt = $sp ? implode('، ', array_map(fn($u, $p) => crm_user_name($u) . ' ' . qs_num($p) . '٪', array_keys($sp), $sp)) : 'أُلغي التقسيم';
    sg_audit('تقسيم عمولة الطلب', $r['no'] ?? $id, $txt . ' · ' . $reason); $msg = $sp ? 'حُفظ تقسيم العمولة: ' . $txt . '.' : 'تم إلغاء تقسيم العمولة.';
  }
}

if ($act === 'rq_owner') {
  $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $r = $findReq($id); $users = sg_users();
  $to = $_POST['owner'] ?? ''; $reason = sigma_clean($_POST['reason'] ?? '', 200);
  if (!$r) $msg = 'الطلب غير موجود.';
  elseif ($to !== '' && !isset($users[$to])) $msg = 'اختر موظفاً من القائمة.';
  elseif (mb_strlen($reason) < 3) $msg = 'اكتب سبب تغيير الموظف المسؤول. السبب يُحفظ في سجل النشاط.';
  else {
    $meta = crm_req_meta(); $from = $r['owner'] ?? '';
    $meta[$id]['owner'] = $to; $meta[$id]['owner_by'] = 'غيّره الأدمن: ' . $reason;
    $meta[$id]['owner_hist'][] = ['from' => $from, 'to' => $to, 'why' => $reason, 'by' => $meName, 'at' => date('c')];
    crm_req_meta_put($meta);
    sg_audit('تغيير مسؤول الطلب', $r['no'] ?? $id, ($from ? crm_user_name($from) : 'بدون') . ' ← ' . ($to ? crm_user_name($to) : 'بدون') . ' · ' . $reason);
    $msg = 'تم تغيير المسؤول عن الطلب إلى ' . ($to ? crm_user_name($to) : 'بدون موظف') . '.';
  }
}

if ($act === 'rq_follow') {
  $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $r = $findReq($id);
  if (!$r || !$mayTouch($r)) $msg = 'لا يمكنك تعديل متابعة هذا الطلب.';
  else {
    $meta = crm_req_meta(); $fu = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['fu'] ?? '') ? $_POST['fu'] : '';
    $meta[$id]['fu'] = $fu; $meta[$id]['fnote'] = sigma_clean($_POST['fnote'] ?? '', 400); $meta[$id]['fu_by'] = $meName; crm_req_meta_put($meta);
    sg_audit('متابعة طلب', $r['no'] ?? $id, ($fu ? 'موعد ' . $fu : 'بدون موعد'));
    $msg = 'حُفظت المتابعة' . ($fu ? ' وموعدها ' . $fu : '') . '.';
  }
}

if ($act === 'cl_save') {
  $cls = crm_clients(); $cid = preg_replace('/[^a-f0-9]/', '', $_POST['cid'] ?? ''); $edit = $cid !== '' && isset($cls[$cid]);
  $c = $clFields($_POST); $reason = sigma_clean($_POST['reason'] ?? '', 200);
  $lvl = array_key_exists($_POST['level'] ?? '', CRM_LEVELS) ? $_POST['level'] : ($edit ? $cls[$cid]['level'] : 'new');
  $old = $edit ? $cls[$cid] : [];
  $strong = array_filter(crm_client_dupes($c, $cls, $edit ? $cid : ''), fn($d) => $d['strong']);
  if ($edit && !can('co', 'edit')) $msg = 'ليست لديك صلاحية تعديل العملاء.';
  elseif (mb_strlen($c['name']) < 2) $msg = 'اكتب اسم الشركة كما في السجل التجاري، أو اسم الشخص.';
  elseif ($c['unified'] !== '' && !preg_match('/^7\d{9}$/', $c['unified'])) $msg = 'الرقم الموحد 10 أرقام ويبدأ بـ 7.';
  elseif ($c['vat'] !== '' && !preg_match('/^3\d{13}3$/', $c['vat'])) $msg = 'الرقم الضريبي 15 رقماً، يبدأ وينتهي بـ 3.';
  elseif ($strong && $reason === '') $msg = 'يوجد عميل بنفس بيانات الشركة: ' . $dupText(reset($strong)) . '. افتح السجل الموجود، أو اكتب سبب إنشاء سجل منفصل.';
  elseif ($lvl !== ($old['level'] ?? 'new') && $lvl === 'approved' && !can('co', 'approve')) $msg = 'اعتماد العميل للتعامل يحتاج صلاحية اعتماد.';
  elseif ($lvl !== ($old['level'] ?? 'new') && $lvl === 'verified' && !can('co', 'edit')) $msg = 'توثيق الشركة يحتاج صلاحية تعديل.';
  else {
    if (!$edit) $cid = bin2hex(random_bytes(5));
    $rec = $c + $old + ['id' => $cid, 'reqs' => [], 'created' => date('c'), 'by' => $meName];
    $rec = array_merge($rec, $c, ['level' => $lvl]);
    if (sg_is_admin() && isset($_POST['owner'])) { $ou = $_POST['owner']; $rec['owner'] = isset(sg_users()[$ou]) ? $ou : ''; }
    elseif (!$edit) $rec['owner'] = $isEmpRole ? $meId : '';
    if ($lvl !== ($old['level'] ?? 'new')) {
      if ($lvl === 'verified' || $lvl === 'approved') { $rec['verified_at'] = $rec['verified_at'] ?? date('c'); $rec['verified_by'] = $rec['verified_by'] ?? $meName; }
      if ($lvl === 'approved') { $rec['approved_at'] = date('c'); $rec['approved_by'] = $meName; }
    }
    if (!empty($_POST['wq_num'])) { $cache = sigma_json('wathq-cache.json'); $n = crm_digits($_POST['wq_num'], 10); if (isset($cache[$n])) { $card = $cache[$n]['card']; unset($card['raw']); $rec['wathq'] = $card + ['at' => $cache[$n]['at']]; } }
    if ($reason !== '') $rec['dup_reason'] = $reason;
    $rec['upd'] = date('c'); $rec['upd_by'] = $meName;
    $cls[$cid] = $rec; crm_clients_put($cls);
    sg_audit($edit ? 'تعديل عميل' : 'إضافة عميل', $c['name'], CRM_LEVELS[$lvl] . ($reason !== '' ? ' · رغم التشابه: ' . $reason : ''));
    $msg = ($edit ? 'حُفظت بيانات العميل ' : 'أُضيف العميل ') . $c['name'] . ' · ' . CRM_LEVELS[$lvl] . '.';
    $_GET['c'] = $cid;
  }
}

// deleting a client takes every request and quote of theirs that never became a contract (Ahmed, 16 Dec 2026). No confirm() pop-up:
// in-app browsers block it silently, so the client's name is shown and the word «حذف» is typed instead.
if ($act === 'cl_del') {
  require_once __DIR__ . '/../../api/purge-lib.php'; require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/partners-lib.php'; require_once __DIR__ . '/../../api/cr-lib.php';
  $cid = preg_replace('/[^a-f0-9]/', '', $_POST['cid'] ?? ''); $P = pg_client_plan($cid); $why = sigma_clean($_POST['why'] ?? '', 300);
  if (isset($P['err'])) $msg = $P['err'];
  elseif ($P['subs'] && !sg_is_admin()) $msg = 'حذف عميل عليه طلبات للأدمن الرئيسي فقط.';
  elseif (trim(preg_replace('/\s+/u', '', (string)($_POST['confirm_word'] ?? ''))) !== 'حذف') $msg = 'اكتب كلمة «حذف» في خانة التأكيد.';
  elseif (mb_strlen($why) < 3) $msg = 'اكتب سبب الحذف (مثلاً: عميل تجربة).';
  else {
    $ln = pg_client_lines($P); pg_client_run($P, $meName, $why);
    sg_audit('حذف عميل', $P['name'], 'السبب: ' . $why . ' · حُذف معه: ' . implode('، ', array_slice($ln, 1)));
    $msg = 'حُذف العميل ' . $P['name'] . ($P['subs'] ? ' ومعه ' . count($P['subs']) . ' طلب وعروض أسعارهم.' : '.');
    unset($_GET['c']);
  }
  if (!preg_match('/^حُ/u', $msg)) { $GLOBALS['clDelMsg'] = $msg; $_GET['c'] = $cid; }
}

if ($act === 'cl_wathq') {
  $wq = crm_wathq_lookup($_POST['num'] ?? '', !empty($_POST['force'])) + ['num' => crm_digits($_POST['num'] ?? '', 10)];
  sg_audit('قراءة سجل تجاري', $wq['num'], $wq['ok'] ? ($wq['from'] === 'cache' ? 'من النسخة المحفوظة' : 'من واثق') : 'إدخال يدوي');
  if (!$wq['ok']) $msg = $wq['err'];
}

if ($act === 'wq_set') {
  $cfg = crm_wathq_cfg(); $url = trim((string)($_POST['url'] ?? '')); $key = trim((string)($_POST['key'] ?? ''));
  if ($url !== '' && !preg_match('#^https://[a-z0-9.-]+\.wathq\.sa/[A-Za-z0-9/._-]*$#i', $url)) $msg = 'عنوان خدمة واثق يجب أن يبدأ بـ https وينتهي بنطاق wathq.sa.';
  else {
    $cfg['url'] = $url; if (!empty($_POST['clear'])) $cfg['key'] = ''; elseif ($key !== '') $cfg['key'] = substr(preg_replace('/[^A-Za-z0-9._-]/', '', $key), 0, 200);
    $cfg['on'] = !empty($_POST['on']) && $cfg['key'] !== '' && $url !== '';
    sigma_json_put('wathq.json', $cfg); @chmod(SIGMA_DATA . '/wathq.json', 0600);
    sg_audit('إعدادات واثق', $cfg['on'] ? 'مفعّل' : 'متوقف', $url . ($key !== '' ? ' · تغيّر المفتاح' : '') . (!empty($_POST['clear']) ? ' · حُذف المفتاح' : ''));
    $msg = 'حُفظت إعدادات واثق' . ($cfg['on'] ? '، والربط مفعّل.' : '، والربط متوقف حتى يكتمل العنوان والمفتاح وتفعّله.');
  }
}

if ($act === 'emp_code') {
  $users = sg_users(); $uid = $_POST['uid'] ?? '';
  if (!isset($users[$uid])) $msg = 'المستخدم غير موجود.';
  elseif (!empty($users[$uid]['emp'])) $msg = 'هذا الموظف له كود بالفعل: ' . $users[$uid]['emp'] . '. الكود ثابت ولا يتغير.';
  else { $code = crm_next_emp($users); $users[$uid]['emp'] = $code; sigma_json_put('users.json', $users); sg_audit('كود موظف', $users[$uid]['name'], $code); $msg = 'تم إنشاء الكود ' . $code . ' للموظف ' . $users[$uid]['name'] . '.'; }
}

if ($act === 'emp_rate') {
  $v = trim((string)($_POST['rate'] ?? ''));
  if ($v !== '' && (!is_numeric($v) || $v < 0 || $v > 100)) $msg = 'نسبة العمولة رقم من 0 إلى 100، أو اتركها فارغة حتى تقرر.';
  else {
    $s = sigma_json('commission.json'); $s['rate'] = $v === '' ? '' : round((float)$v, 2); $s['rules'] = sigma_clean($_POST['rules'] ?? '', 600); $s['at'] = date('c'); $s['by'] = $meName;
    sigma_json_put('commission.json', $s); sg_audit('نسبة العمولة', $v === '' ? 'غير محددة' : $v . '%');
    $msg = $v === '' ? 'حُفظت. نسبة العمولة ما زالت غير محددة، فالكشوف تظهر الأساس فقط.' : 'حُفظت نسبة العمولة ' . $s['rate'] . '%.';
  }
}

if ($act === 'emp_req') {
  $src = array_key_exists($_POST['src'] ?? '', CRM_SRC) ? $_POST['src'] : 'phone';
  $in = $_POST + ['items' => [['eqId' => $_POST['eqId'] ?? '', 'crew' => ($_POST['eqId'] ?? '') === 'crew' ? 1 : 0, 'eq' => $_POST['eq'] ?? '', 'qty' => $_POST['qty'] ?? 1, 'dn' => $_POST['dn'] ?? 1, 'du' => $_POST['du'] ?? 'month', 'att' => $_POST['att'] ?? '']]];
  $rec = crm_build_request($in, 'emp');
  if (!$rec) $msg = 'اكتب اسم العميل وجواله (9 أرقام على الأقل) والمدينة.';
  else {
    $all = crm_all_requests(); $hit = crm_active_match($rec, $all);
    $clientOwner = ''; foreach (crm_client_dupes($rec) as $d) if ($d['strong'] && !empty($d['c']['owner'])) { $clientOwner = $d['c']['owner']; break; }
    if ($hit) {
      $msg = 'لم يُسجل الطلب: يوجد طلب نشط لنفس العميل (' . implode('، ', $hit['why']) . ') رقم ' . ($hit['r']['no'] ?? '') . ' بتاريخ ' . substr($hit['r']['ts'] ?? '', 0, 10)
        . (($hit['r']['owner'] ?? '') ? '، مسجل باسم ' . crm_user_name($hit['r']['owner']) : '') . '. إذا كان الطلب مختلفاً فعلاً، تواصل مع الأدمن.';
      sg_audit('رفض طلب مكرر', $rec['name'], $hit['r']['no'] ?? '');
    } elseif ($clientOwner !== '' && $clientOwner !== $meId) {
      $msg = 'لم يُسجل الطلب: هذه الشركة مسجلة باسم ' . crm_user_name($clientOwner) . '. تواصل مع الأدمن إذا لزم نقلها.';
      sg_audit('رفض طلب لعميل موظف آخر', $rec['name'], crm_user_name($clientOwner));
    } else {
      $rec['owner'] = $meId; $rec['owner_by'] = 'أدخله الموظف'; $rec['src2'] = $src; $rec['by'] = $meName;
      $rec['inote'] = sigma_clean($_POST['inote'] ?? '', 400);
      if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['fu'] ?? '')) $rec['fu'] = $_POST['fu'];
      foreach (crm_client_dupes($rec) as $cid => $d) if ($d['strong']) { $rec['client'] = $cid; break; }
      sigma_append('requests.jsonl', $rec);
      sg_audit('طلب من موظف', $rec['no'], $rec['name'] . ' · ' . CRM_SRC[$src]);
      $msg = 'سُجل الطلب ' . $rec['no'] . ' باسمك. أرسل للعميل تأكيد الاستلام من زر واتساب تحت إذا أردت.';
      $GLOBALS['empLast'] = $rec;
    }
  }
}
