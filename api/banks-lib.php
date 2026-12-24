<?php
// Banks in Saudi Arabia to pick from (Ahmed, 24 Dec 2026: «اسم البنك ويفضل لو تضيف البنوك المتاحه من السعوديه مع حساب stc»), for the company's
// account and each driver's account. A bank that is not in the list can still be typed under «بنك آخر»; the name is saved as text.
if (!defined('SIGMA_DATA')) exit;
const SIGMA_BANKS = ['البنك الأهلي السعودي', 'مصرف الراجحي', 'بنك الرياض', 'البنك السعودي الأول (ساب)', 'البنك السعودي الفرنسي', 'البنك العربي الوطني',
  'بنك البلاد', 'بنك الجزيرة', 'مصرف الإنماء', 'البنك السعودي للاستثمار', 'بنك الخليج الدولي (ميم)', 'بنك STC', 'STC Pay', 'بنك D360', 'بنك فيجن'];
// a select with the list and «بنك آخر» with its own text box; a saved name not in the list shows as «بنك آخر» with its text
function bank_select($name, $cur, $req = false) {
  $cur = trim((string)$cur); $in = $cur === '' || in_array($cur, SIGMA_BANKS, true); $id = 'bk' . substr(md5($name . mt_rand()), 0, 6);
  $o = '<select name="' . $name . '_pick" data-bk="' . $id . '"' . ($req ? ' required' : '') . '><option value="">اختر البنك</option>';
  foreach (SIGMA_BANKS as $b) $o .= '<option' . ($b === $cur ? ' selected' : '') . '>' . htmlspecialchars($b) . '</option>';
  $o .= '<option value="x"' . (!$in ? ' selected' : '') . '>بنك آخر</option></select>';
  $o .= '<input name="' . $name . '_other" id="' . $id . '" maxlength="80" placeholder="اكتب اسم البنك" value="' . htmlspecialchars($in ? '' : $cur) . '"' . ($in ? ' style="display:none"' : '') . '>';
  return $o . '<script>(s=>{const i=document.getElementById(s.dataset.bk);s.addEventListener("change",()=>{i.style.display=s.value==="x"?"":"none"})})(document.currentScript.previousElementSibling.previousElementSibling)</script>';
}
// the bank name from a posted bank_select
function bank_posted($name) { $p = (string)($_POST[$name . '_pick'] ?? ''); return $p === 'x' ? sigma_clean($_POST[$name . '_other'] ?? '', 80) : (in_array($p, SIGMA_BANKS, true) ? $p : ''); }
function bank_iban($v) { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', strtr((string)$v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']))); }
function bank_acct($v) { return preg_replace('/[^0-9]/', '', strtr((string)$v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])); }
