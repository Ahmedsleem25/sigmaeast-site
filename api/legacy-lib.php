<?php
// Old work (الشغل القديم): contracts and collections from before the new system, typed in by the admin as they were.
// Kept apart from the quote → contract → payment workflow: no quotes, approvals, invoices or client links. Admin only.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
const LG_FILE = 'legacy.json';
const LG_METHODS = ['bank' => 'تحويل بنكي', 'cash' => 'نقدي', 'cheque' => 'شيك', 'other' => 'أخرى'];
function lg_all() { $d = sigma_json(LG_FILE); return ['ctr' => (array)($d['ctr'] ?? []), 'pay' => (array)($d['pay'] ?? [])]; }
function lg_put($d) { sigma_json_put(LG_FILE, ['ctr' => $d['ctr'], 'pay' => $d['pay']]); }
function lg_date($v) { $v = (string)$v; return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : ''; }
function lg_amount($v) { $v = str_replace([',', '٬', ' '], '', strtr((string)$v, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','٫'=>'.'])); return is_numeric($v) ? round((float)$v, 2) : null; }
function lg_paid($d, $lc) { $s = 0; foreach ($d['pay'] as $p) if (($p['lc'] ?? '') === $lc) $s += (float)$p['amount']; return $s; }
// totals for all old work, or one client's: contracts, contract total, collected (all old payments), remaining on contracts
function lg_sum($d, $cid = '') {
  $o = ['n' => 0, 'total' => 0.0, 'paid' => 0.0, 'rem' => 0.0, 'np' => 0];
  foreach ($d['ctr'] as $c) if ($cid === '' || $c['cid'] === $cid) { $o['n']++; $o['total'] += $c['total']; $o['rem'] += max(0, $c['total'] - lg_paid($d, $c['id'])); }
  foreach ($d['pay'] as $p) if ($cid === '' || $p['cid'] === $cid) { $o['np']++; $o['paid'] += $p['amount']; }
  return $o;
}
