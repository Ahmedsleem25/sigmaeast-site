<?php
// Visitors turned into requests (final design file, 20 Dec 2026): the funnel visit → contact click → registered request → quote → contract,
// every contact click as a possible client to follow, and making a request from a click in one tap. Visit and click records are never changed:
// which clicks became requests is kept apart in vis-leads.json.
if (!defined('SIGMA_DATA')) exit;
const VIS_CONTACT = ['whatsapp' => 'واتساب', 'call' => 'اتصال', 'email' => 'إيميل', 'profile' => 'تحميل البروفايل'];
const VIS_SRC = ['whatsapp' => 'whatsapp', 'call' => 'phone', 'email' => 'email', 'profile' => 'website'];
// a visitor with more than this many page views in one day is counted as automated and left out (the site itself stops recording at 60)
const VIS_BOT_DAY = 20;
function vis_leads() { return sigma_json('vis-leads.json'); }
function vis_key($c) { return substr(hash('sha256', ($c['ts'] ?? '') . '|' . ($c['v'] ?? '') . '|' . ($c['kind'] ?? '') . '|' . ($c['item'] ?? '')), 0, 16); }
function vis_bots($visits) { $n = []; foreach ($visits as $v) { $k = ($v['v'] ?? '') . '|' . substr($v['ts'] ?? '', 0, 10); $n[$k] = ($n[$k] ?? 0) + 1; } return array_filter($n, fn($c) => $c > VIS_BOT_DAY); }
function vis_is_bot($rec, $bots) { return isset($bots[($rec['v'] ?? '') . '|' . substr($rec['ts'] ?? '', 0, 10)]); }
// the funnel from a day on: unique visitors, unique visitors who clicked to get in touch, requests, requests with an issued quote, requests with a contract
function vis_funnel($visits, $clicks, $reqs, $from) {
  $bots = vis_bots($visits); $u = []; $bv = 0; $cu = [];
  foreach ($visits as $v) { if (substr($v['ts'] ?? '', 0, 10) < $from) continue; if (vis_is_bot($v, $bots)) { $bv++; continue; } $u[$v['v'] ?? ''] = 1; }
  foreach ($clicks as $c) if (substr($c['ts'] ?? '', 0, 10) >= $from && isset(VIS_CONTACT[$c['kind'] ?? '']) && !vis_is_bot($c, $bots)) $cu[$c['v'] ?? ''] = 1;
  $rq = array_filter($reqs, fn($r) => substr($r['ts'] ?? '', 0, 10) >= $from);
  $q = 0; $k = 0; foreach ($rq as $r) { if (function_exists('sd_latest') && sd_latest($r['id'])) $q++; if (function_exists('sd_contract_of') && sd_contract_of($r['id'])) $k++; }
  $S = [['زيارة', count($u), 'زوار مختلفون'], ['نقرة تواصل', count($cu), 'زوار ضغطوا واتساب أو اتصال أو إيميل أو البروفايل'], ['طلب مسجل', count($rq), 'كل الطلبات المسجلة في الفترة'], ['عرض سعر', $q, 'طلبات اتصدر لها عرض'], ['عقد', $k, 'طلبات ليها عقد']];
  foreach ($S as $i => &$s) $s[3] = $i && $S[$i - 1][1] ? round($s[1] / $S[$i - 1][1] * 100) : null; unset($s);
  return ['steps' => $S, 'bots' => $bv];
}
// contact clicks from a day on, newest first, each with the request made from it if any
function vis_contact_clicks($clicks, $visits, $from, $limit = 100) {
  $bots = vis_bots($visits); $L = vis_leads(); $o = [];
  foreach ($clicks as $c) if (substr($c['ts'] ?? '', 0, 10) >= $from && isset(VIS_CONTACT[$c['kind'] ?? '']) && !vis_is_bot($c, $bots)) $o[] = $c + ['key' => vis_key($c), 'lead' => $L[vis_key($c)] ?? null];
  usort($o, fn($a, $b) => strcmp($b['ts'], $a['ts']));
  return array_slice($o, 0, $limit);
}
// model named by a click's item (the site sends the model code when a machine is added to the list)
function vis_item_eq($item) { $item = (string)$item; if (isset(SIGMA_EQ[$item])) return SIGMA_EQ[$item]; foreach (SIGMA_EQ as $k => $n) if ($item !== '' && stripos($item, $k) !== false) return $n; return ''; }
