<?php
// Old work: the admin types in contracts and collections from before the new system, as they were written.
if (!defined('SIGMA_DATA')) exit;
if (in_array($act, ['lg_ctr_save', 'lg_ctr_del', 'lg_pay_save', 'lg_pay_del'], true) && sg_is_admin()) {
  require_once __DIR__ . '/../../api/legacy-lib.php';
  $lgName = sg_me()['name'] ?? $who; $D = lg_all(); $cls = crm_clients(); $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? '');
  $lgFile = function (&$rec) use (&$msg) { // optional scan of the old paper; replaces the earlier one
    if (($_FILES['file']['error'] ?? 4) === 4) return true;
    $f = files_save($_FILES['file']); if (!is_array($f)) { $msg = $f; return false; }
    $rec['file'] = $f; return true;
  };
  if ($act === 'lg_ctr_save') {
    $edit = $id !== '' && isset($D['ctr'][$id]); $old = $edit ? $D['ctr'][$id] : [];
    $cid = preg_replace('/[^a-f0-9]/', '', $_POST['cid'] ?? ''); $newName = sigma_clean($_POST['nname'] ?? '', 120);
    $c = ['no' => sigma_clean($_POST['no'] ?? '', 40), 'date' => lg_date($_POST['date'] ?? ''), 'from' => lg_date($_POST['from'] ?? ''), 'to' => lg_date($_POST['to'] ?? ''),
      'eq' => sigma_clean($_POST['eq'] ?? '', 300), 'site' => sigma_clean($_POST['site'] ?? '', 160), 'total' => lg_amount($_POST['total'] ?? ''), 'note' => sigma_clean($_POST['note'] ?? '', 400)];
    $nc = null;
    if ($cid === '' && $newName !== '') { // a client who is not in the system yet
      $nc = ['name' => $newName, 'phone' => sigma_phone_wa($_POST['nphone'] ?? ''), 'unified' => crm_digits($_POST['nunified'] ?? '', 10)];
      $dup = crm_client_dupes($nc, $cls);
    }
    if ($id !== '' && !$edit) $msg = 'العقد القديم غير موجود.';
    elseif ($cid === '' && $newName === '') $msg = 'اختر العميل من القائمة، أو اكتب اسم عميل جديد.';
    elseif ($cid !== '' && !isset($cls[$cid])) $msg = 'العميل غير موجود.';
    elseif ($nc && mb_strlen($nc['name']) < 2) $msg = 'اكتب اسم العميل الجديد.';
    elseif ($nc && $nc['unified'] !== '' && !preg_match('/^7\d{9}$/', $nc['unified'])) $msg = 'الرقم الموحد 10 أرقام ويبدأ بـ 7.';
    elseif ($nc && $dup) { $d1 = reset($dup); $msg = 'العميل موجود من قبل: ' . $d1['c']['name'] . ' (' . implode('، ', $d1['why']) . '). اختره من القائمة.'; }
    elseif ($c['total'] === null || $c['total'] < 0) $msg = 'اكتب قيمة العقد بالأرقام.';
    elseif ($c['from'] && $c['to'] && $c['to'] < $c['from']) $msg = 'تاريخ النهاية قبل تاريخ البداية.';
    elseif ($c['no'] === '' && $c['eq'] === '') $msg = 'اكتب رقم العقد أو المعدات على الأقل، حتى يُعرف العقد.';
    elseif ($edit && $c['total'] < lg_paid($D, $id)) $msg = 'قيمة العقد أقل من المحصّل المسجل عليه (' . number_format(lg_paid($D, $id)) . ' ريال).';
    else {
      if ($nc) {
        $cid = bin2hex(random_bytes(5));
        $cls[$cid] = $nc + ['id' => $cid, 'kind' => 'company', 'cr' => '', 'vat' => '', 'nat' => '', 'city' => '', 'address' => '', 'activity' => '', 'cname' => '', 'crole' => '', 'email' => '', 'managers' => [], 'level' => 'new', 'owner' => '', 'reqs' => [], 'src' => 'legacy', 'note' => 'أُضيف من الشغل القديم',
          'created' => date('c'), 'by' => $lgName, 'upd' => date('c'), 'upd_by' => $lgName];
        crm_clients_put($cls); sg_audit('إضافة عميل', $newName, 'من الشغل القديم');
      }
      $rec = array_merge($old, $c, ['cid' => $cid]);
      if ($lgFile($rec)) {
        if (!$edit) { $id = bin2hex(random_bytes(6)); $rec += ['id' => $id, 'at' => date('c'), 'by' => $lgName]; }
        else { $rec['upd'] = date('c'); $rec['upd_by'] = $lgName; }
        foreach ($D['pay'] as &$p) if (($p['lc'] ?? '') === $id) $p['cid'] = $cid; unset($p); // payments follow the contract's client
        $D['ctr'][$id] = $rec; lg_put($D);
        $label = ($c['no'] !== '' ? $c['no'] : $c['eq']) . ' · ' . $cls[$cid]['name'];
        sg_audit($edit ? 'تعديل عقد قديم' : 'إضافة عقد قديم', $label, number_format($c['total'], 2) . ' ريال');
        $msg = ($edit ? 'حُفظ العقد القديم ' : 'أُضيف العقد القديم ') . $label . '.';
        $_GET['c'] = $cid; unset($_GET['lc']);
      } elseif ($nc) $msg .= ' أُضيف العميل ' . $newName . '، اختره من القائمة وأعد إضافة العقد.';
    }
  }
  if ($act === 'lg_pay_save') {
    $edit = $id !== '' && isset($D['pay'][$id]); $old = $edit ? $D['pay'][$id] : [];
    $lc = preg_replace('/[^a-f0-9]/', '', $_POST['lc'] ?? ''); $cid = preg_replace('/[^a-f0-9]/', '', $_POST['cid'] ?? '');
    if ($lc !== '' && isset($D['ctr'][$lc])) $cid = $D['ctr'][$lc]['cid'];
    $m = ['date' => lg_date($_POST['date'] ?? ''), 'amount' => lg_amount($_POST['amount'] ?? ''), 'method' => array_key_exists($_POST['method'] ?? '', LG_METHODS) ? $_POST['method'] : 'other',
      'ref' => sigma_clean($_POST['ref'] ?? '', 80), 'note' => sigma_clean($_POST['note'] ?? '', 300)];
    $over = $lc !== '' && isset($D['ctr'][$lc]) ? lg_paid($D, $lc) - ($edit && ($old['lc'] ?? '') === $lc ? $old['amount'] : 0) + (float)$m['amount'] - $D['ctr'][$lc]['total'] : 0;
    if ($id !== '' && !$edit) $msg = 'الدفعة القديمة غير موجودة.';
    elseif ($lc !== '' && !isset($D['ctr'][$lc])) $msg = 'العقد القديم غير موجود.';
    elseif ($cid === '' || !isset($cls[$cid])) $msg = 'اختر العقد أو العميل الذي دفع.';
    elseif ($m['amount'] === null || $m['amount'] <= 0) $msg = 'اكتب مبلغ الدفعة بالأرقام.';
    elseif (!$m['date']) $msg = 'اكتب تاريخ الدفعة.';
    elseif ($over > 0.009) $msg = 'الدفعة أكبر من المتبقي على العقد بـ ' . number_format($over, 2) . ' ريال. راجع المبلغ أو قيمة العقد.';
    else {
      $rec = array_merge($old, $m, ['lc' => $lc, 'cid' => $cid]);
      if ($lgFile($rec)) {
        if (!$edit) { $id = bin2hex(random_bytes(6)); $rec += ['id' => $id, 'at' => date('c'), 'by' => $lgName]; }
        else { $rec['upd'] = date('c'); $rec['upd_by'] = $lgName; }
        $D['pay'][$id] = $rec; lg_put($D);
        $label = $cls[$cid]['name'] . ($lc !== '' ? ' · عقد ' . ($D['ctr'][$lc]['no'] ?: $D['ctr'][$lc]['eq']) : '');
        sg_audit($edit ? 'تعديل دفعة قديمة' : 'إضافة دفعة قديمة', $label, number_format($m['amount'], 2) . ' ريال · ' . LG_METHODS[$m['method']] . ' · ' . $m['date']);
        $msg = ($edit ? 'حُفظت الدفعة القديمة ' : 'أُضيفت الدفعة القديمة ') . number_format($m['amount'], 2) . ' ريال · ' . $label . '.';
        $_GET['c'] = $cid; unset($_GET['lp']);
      }
    }
  }
  if ($act === 'lg_ctr_del' || $act === 'lg_pay_del') {
    $k = $act === 'lg_ctr_del' ? 'ctr' : 'pay'; $why = sigma_clean($_POST['reason'] ?? '', 200); $r = $D[$k][$id] ?? null;
    if (!$r) $msg = 'السجل غير موجود.';
    elseif (mb_strlen($why) < 3) $msg = 'اكتب سبب الحذف.';
    elseif ($k === 'ctr' && array_filter($D['pay'], fn($p) => ($p['lc'] ?? '') === $id)) $msg = 'على هذا العقد دفعات مسجلة. احذف دفعاته أولاً.';
    else {
      unset($D[$k][$id]); lg_put($D);
      $nm = $cls[$r['cid']]['name'] ?? '';
      sg_audit($k === 'ctr' ? 'حذف عقد قديم' : 'حذف دفعة قديمة', ($k === 'ctr' ? ($r['no'] ?: $r['eq']) : number_format($r['amount'], 2) . ' ريال') . ' · ' . $nm, $why);
      $msg = ($k === 'ctr' ? 'حُذف العقد القديم.' : 'حُذفت الدفعة القديمة.');
      $_GET['c'] = $r['cid'];
    }
  }
}
