<?php
// Work board (Ahmed, 20 Dec 2026): «العمل لوحة سحب وإفلات: جديد، تسعير، عرض مرسل، معتمد، عقد. نقل فيه اعتماد/فلوس/عقد بتأكيد وتسجيل».
// The board is a view of each request's status; a request with a contract sits in «عقد». Client approval still comes only from the
// client's own link, and a contract is still issued from the request page, so the board never fakes either. Every move is logged.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
// final design file (20 Dec 2026): six stages «جديد ← تسعير ← عرض مرسل ← معتمد/طلب تعديل ← عقد ← تفعيل وتسليم»
const BD_COLS = ['new' => ['جديد', 'جديد'], 'price' => ['تسعير', 'قيد التسعير'], 'sent' => ['عرض مرسل', 'أُرسل العرض'], 'ok' => ['معتمد / طلب تعديل', 'وافق العميل'], 'ctr' => ['عقد', ''], 'live' => ['تفعيل وتسليم', '']];
const BD_GUARD = ['ok', 'ctr', 'live']; // moves into or out of these need a confirmation
const BD_FIXED = ['ctr', 'live']; // filled by issuing, approving and delivering a contract, never by dragging
function bd_contract_of($rid, $ctrs) { foreach ($ctrs as $c) if (($c['qid'] ?? '') === $rid && ($c['state'] ?? '') !== 'void') return $c; return null; }
// column of a request; null = closed (collected or cancelled), not on the board
function bd_col($r, $ctrs) {
  $s = $r['status'] ?? 'جديد';
  if (in_array($s, ['تم التحصيل', 'ملغي'], true)) return null;
  $c = bd_contract_of($r['id'], $ctrs);
  if ($s === 'تم التسليم' || ($c && ($c['state'] ?? '') === 'active')) return 'live';
  if ($c) return 'ctr';
  return ['جديد' => 'new', 'قيد التسعير' => 'price', 'أُرسل العرض' => 'sent', 'طلب تعديل' => 'ok', 'وافق العميل' => 'ok'][$s] ?? 'new';
}
// [ok, message] for moving request $r to column $to
function bd_check($r, $to, $ctrs, $confirmed, $money = false) { // $money: the request already has a paid instalment
  if (!isset(BD_COLS[$to])) return [false, 'عمود غير معروف.'];
  $from = bd_col($r, $ctrs);
  if ($from === $to) return [false, 'الطلب في هذا العمود أصلاً.'];
  if (in_array($from, BD_FIXED, true)) return [false, 'الطلب عليه عقد، فيبقى في «' . BD_COLS[$from][0] . '». إلغاء العقد أو تعديله من صفحة العقد.'];
  if ($to === 'live') return [false, 'يتم التفعيل عند اعتماد نسخة العقد الموقعة من صفحة العقد، والتسليم بمحضر التسليم. ينتقل الطلب إلى «تفعيل وتسليم» تلقائياً.'];
  if ($to === 'ctr') return [false, bd_contract_of($r['id'], $ctrs) ? 'الطلب عليه عقد.' : 'يصدر العقد من صفحة الطلب بعد موافقة العميل على العرض. افتح الطلب وأصدر العقد، وسينتقل إلى «عقد» تلقائياً.'];
  if ($to === 'ok' && ($r['status'] ?? '') === 'طلب تعديل') return [false, 'طلب العميل تعديلاً على العرض. جهّز نسخة جديدة من صفحة الطلب، وسيعود الطلب إلى «عرض مرسل» تلقائياً.'];
  if ($to === 'ok' && !(($sa = sd_state($r['id'])['accepted']) && ($lv = sd_latest($r['id'])) && $sa['v'] === $lv['v'])) return [false, 'ينتقل الطلب إلى «معتمد» بموافقة العميل على آخر نسخة من العرض من رابطه فقط.'];
  if ($to === 'sent' && !sd_latest($r['id'])) return [false, 'لا يوجد عرض سعر محفوظ لهذا الطلب. جهّز العرض أولاً من صفحة الطلب.'];
  if ((in_array($to, BD_GUARD, true) || in_array($from, BD_GUARD, true) || $money) && !$confirmed) return [false, 'confirm'];
  return [true, ''];
}
// money received on the request: receipts on its contract's invoices only (Ahmed, 23 Dec 2026: «لا يدفع شي انا من خلال الادمن اسجل الدفع»)
function bd_has_money($q, $qid = '') { if ($qid === '' || !function_exists('sd_contract_of')) return false; $c = sd_contract_of($qid); return $c && sd_ctr_money($c)['paid'] > 0.009; }
