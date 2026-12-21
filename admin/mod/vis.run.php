<?php
// Makes a request from a contact click on the website: source and equipment filled in from the click. The click itself is not changed.
if (!defined('SIGMA_DATA')) exit;
if ($act === 'vis_lead') {
  require_once __DIR__ . '/../../api/vis-lib.php';
  $k = preg_replace('/[^a-f0-9]/', '', (string)($_POST['k'] ?? '')); $L = vis_leads(); $hit = null;
  foreach (sigma_read('clicks.jsonl') as $c) if (vis_key($c) === $k && isset(VIS_CONTACT[$c['kind'] ?? ''])) { $hit = $c; break; }
  if (!$hit) $msg = 'هذه النقرة غير موجودة.';
  elseif (isset($L[$k])) $msg = 'سُجّلت هذه النقرة طلباً من قبل.';
  else {
    $rid = bin2hex(random_bytes(5)); $eqn = vis_item_eq($hit['item'] ?? ''); $when = substr($hit['ts'], 0, 16);
    sigma_append('requests.jsonl', ['ts' => date('c'), 'v' => $hit['v'] ?? '', 'lang' => $hit['lang'] ?? '', 'id' => $rid, 'source' => VIS_SRC[$hit['kind']] ?? 'website',
      'equipment' => $eqn, 'city' => '', 'period' => '', 'operator' => '', 'name' => '', 'phone' => '', 'click' => $k,
      'note' => 'عميل محتمل من نقرة «' . VIS_CONTACT[$hit['kind']] . '» على الموقع' . (($hit['item'] ?? '') !== '' ? ' (' . sigma_clean($hit['item'], 80) . ')' : '') . ' يوم ' . str_replace('T', ' ', $when) . '. كمّل الاسم والجوال لما يتواصل.']
      + ((sg_me()['role'] ?? '') === 'employee' ? ['owner' => sg_me()['id'], 'owner_by' => 'أدخله الموظف'] : []));
    $L[$k] = ['rid' => $rid, 'by' => sg_me()['name'] ?? $who, 'at' => date('c')]; sigma_json_put('vis-leads.json', $L);
    sg_audit('طلب من نقرة على الموقع', VIS_CONTACT[$hit['kind']], $when . ($eqn ? ' · ' . $eqn : ''));
    $msg = 'تم تسجيل طلب من النقرة' . ($eqn ? ' على ' . $eqn : '') . '. افتحه وكمّل الاسم والجوال.';
  }
}
