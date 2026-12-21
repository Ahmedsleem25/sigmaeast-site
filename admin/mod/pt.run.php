<?php
// «شركاء النجاح»: the main admin chooses which clients show on the website, with a logo, the kind of work and an optional quote.
// A client shows only after the admin confirms the company agreed to have its name and logo on the site. Every change is logged.
if (!defined('SIGMA_DATA')) exit;
if (in_array($act, ['pt_save', 'pt_logo', 'pt_logo_del'], true)) {
  require_once __DIR__ . '/../../api/partners-lib.php';
  $ptCid = preg_replace('/[^a-f0-9]/', '', $_POST['cid'] ?? ''); $ptCls = crm_clients(); $ptName = sg_me()['name'] ?? $who;
  if (!sg_is_admin()) $msg = 'عرض العملاء في الموقع للأدمن الرئيسي فقط.';
  elseif (!isset($ptCls[$ptCid])) $msg = 'العميل غير موجود.';
  else {
    $ptAll = pt_all(); $p = pt_get($ptCid, $ptCls[$ptCid]); $cn = $ptCls[$ptCid]['name']; $ptOk = true;
    if ($act === 'pt_logo') {
      $r = pt_logo_save($_FILES['logo'] ?? null);
      if (!is_array($r)) { $msg = $r; $ptOk = false; }
      else { if (!empty($p['logo']['n']) && ($old = pt_logo_path($p['logo']['n']))) @unlink($old); $p['logo'] = $r; $msg = 'رُفع اللوجو.'; sg_audit('رفع لوجو شريك نجاح', $cn); }
    } elseif ($act === 'pt_logo_del') {
      if (!empty($p['logo']['n']) && ($old = pt_logo_path($p['logo']['n']))) @unlink($old);
      $p['logo'] = null; $msg = 'حُذف اللوجو.'; sg_audit('حذف لوجو شريك نجاح', $cn);
    } else { // pt_save
      $on = !empty($_POST['on']); $agreed = !empty($_POST['agreed']);
      $f = ['name' => sigma_clean($_POST['name'] ?? '', 80), 'work' => sigma_clean($_POST['work'] ?? '', 80), 'quote' => sigma_clean($_POST['quote'] ?? '', 220),
        'qby' => sigma_clean($_POST['qby'] ?? '', 80), 'ord' => max(0, min(999, (int)($_POST['ord'] ?? 0)))];
      if ($on && !$agreed && empty($p['ok_by'])) { $msg = 'قبل ما تعرضه في الموقع، أكّد إن الشركة وافقت على ظهور اسمها ولوجوها.'; $ptOk = false; }
      elseif ($on && $f['work'] === '') { $msg = 'اكتب نوع العمل الذي يظهر تحت الاسم، مثل «طقم أسفلت، الرياض».'; $ptOk = false; }
      else {
        $was = !empty($p['on']);
        $p = array_merge($p, $f, ['on' => $on, 'by' => $ptName, 'at' => date('c')]);
        if ($on && $agreed && empty($p['ok_by'])) { $p['ok_by'] = $ptName; $p['ok_at'] = date('c'); }
        if (!$on && !empty($_POST['forget_ok'])) { $p['ok_by'] = ''; $p['ok_at'] = ''; }
        sg_audit($on ? ($was ? 'تعديل شريك نجاح في الموقع' : 'عرض عميل في الموقع') : ($was ? 'إخفاء عميل من الموقع' : 'حفظ بيانات شريك نجاح'), $cn, $f['work']);
        $msg = $on ? ($p['logo'] ? 'العميل ظاهر في شركاء النجاح على الموقع.' : 'العميل ظاهر في شركاء النجاح باسمه فقط. ارفع الشعار ليظهر.') : 'العميل غير ظاهر في الموقع.';
      }
    }
    if ($ptOk) { $ptAll[$ptCid] = $p; pt_put($ptAll); }
  }
  $_GET['p'] = 'cl'; $_GET['c'] = $ptCid;
}
