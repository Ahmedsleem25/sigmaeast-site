<?php
// Work board (Ahmed, 20 Dec 2026): «العمل لوحة سحب وإفلات: جديد، تسعير، عرض مرسل، معتمد، عقد. نقل فيه اعتماد/فلوس/عقد بتأكيد وتسجيل».
// The board is a view of each request's status; a request with a contract sits in «عقد». Client approval still comes only from the
// client's own link, and a contract is still issued from the request page, so the board never fakes either. Every move is logged.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
const BD_COLS = ['new' => ['جديد', 'جديد'], 'price' => ['تسعير', 'قيد التسعير'], 'sent' => ['عرض مرسل', 'أُرسل العرض'], 'ok' => ['معتمد', 'وافق العميل'], 'ctr' => ['عقد', '']];
const BD_GUARD = ['ok', 'ctr']; // moves into or out of these need a confirmation
function bd_contract_of($rid, $ctrs) { foreach ($ctrs as $c) if (($c['qid'] ?? '') === $rid && ($c['state'] ?? '') !== 'void') return $c; return null; }
// column of a request; null = closed (collected or cancelled), not on the board
function bd_col($r, $ctrs) {
  $s = $r['status'] ?? 'جديد';
  if (in_array($s, ['تم التحصيل', 'ملغي'], true)) return null;
  if (bd_contract_of($r['id'], $ctrs) || $s === 'تم التسليم') return 'ctr';
  return ['جديد' => 'new', 'قيد التسعير' => 'price', 'أُرسل العرض' => 'sent', 'طلب تعديل' => 'sent', 'وافق العميل' => 'ok'][$s] ?? 'new';
}
// [ok, message] for moving request $r to column $to
function bd_check($r, $to, $ctrs, $confirmed, $money = false) { // $money: the request already has a paid instalment
  if (!isset(BD_COLS[$to])) return [false, 'عمود غير معروف.'];
  $from = bd_col($r, $ctrs);
  if ($from === $to) return [false, 'الطلب في العمود ده أصلاً.'];
  if ($from === 'ctr') return [false, 'الطلب عليه عقد، فبيفضل في «عقد». إلغاء العقد أو تعديله من صفحة العقد.'];
  if ($to === 'ctr') return [false, bd_contract_of($r['id'], $ctrs) ? 'الطلب عليه عقد.' : 'العقد بيصدر من صفحة الطلب بعد موافقة العميل على العرض. افتح الطلب واصدر العقد، وهينتقل لـ«عقد» لوحده.'];
  if ($to === 'ok' && !(($sa = sd_state($r['id'])['accepted']) && ($lv = sd_latest($r['id'])) && $sa['v'] === $lv['v'])) return [false, 'الطلب يتنقل لـ«معتمد» بموافقة العميل على آخر نسخة من العرض من رابطه بس.'];
  if ($to === 'sent' && !sd_latest($r['id'])) return [false, 'مفيش عرض سعر محفوظ للطلب ده. جهّز العرض الأول من صفحة الطلب.'];
  if ((in_array($to, BD_GUARD, true) || in_array($from, BD_GUARD, true) || $money) && !$confirmed) return [false, 'confirm'];
  return [true, ''];
}
function bd_has_money($q) { foreach ((array)($q['inst'] ?? []) as $p) if (($p['paid'] ?? '') !== '') return true; return false; }
