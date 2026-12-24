<?php
// Renders an issued quote version or a contract as one printable page (A4, max two pages for a normal quote).
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
if (!function_exists('e')) { function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); } }

function sd_head($T, $l, $sec = '', $kick = '', $title = '', $sub = '') {
  $en = $l === 'en';
  ob_start(); ?>
<div class="hd"><span class="sec"><?= e($sec) ?></span><img src="/logo-lg.webp" alt="<?= $en ? 'Sigma' : 'سجما' ?>"></div>
<div class="idn"><div><?php if ($kick !== '') echo '<div class="kick">' . $kick . '</div>'; ?><h1><?= e($title) ?></h1><?php if ($sub !== '') echo '<p class="sub en">' . e($sub) . '</p>'; ?></div>
<div class="co en" style="text-align:<?= $en ? 'right' : 'left' ?>"><b><?= e(sd_co('co_en') === SD_CO_EN ? 'SIGMA ALMIMARIYA CONTRACTING CO.' : mb_strtoupper(sd_co('co_en'))) ?></b><?= $en ? '' : '<span style="font-family:\'Readex Pro\'">' . e(sd_co('co_ar')) . '</span>' ?><span>CR <?= e(sd_co('cr')) ?> · VAT <?= e(sd_co('tax')) ?></span></div></div>
<div class="cts"><span><?= $en ? 'WhatsApp' : 'واتساب' ?> <b class="en"><?= e(sd_co('phone')) ?></b></span><span><?= $en ? 'Phone' : 'هاتف' ?> <b class="en"><?= e(sd_co('tel')) ?></b></span><span><b class="en"><?= e(sd_co('mail')) ?></b></span><span><b class="en">www.sigmaeast.com</b></span><span><?= e(sd_co($en ? 'addr_en' : 'addr_ar')) ?> · <span class="en"><?= e(sd_co('na')) ?></span></span></div>
<?php return ob_get_clean(); }

// Arabic documents show dates with the month's Arabic name (20 ديسمبر 2026); display only, stored dates and numbers stay as issued
function sd_ar_dates($html) {
  $M = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
  $html = preg_replace('#<(span|b) class="en">(\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2})?)</\1>#', '<$1>$2</$1>', $html);
  return preg_replace_callback('#>([^<]+)<#u', fn($m) => '>' . preg_replace_callback('/(?<![\d\-])(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}:\d{2}))?(?![\d\-])/',
    fn($d) => ((int)$d[2] >= 1 && (int)$d[2] <= 12) ? (int)$d[3] . ' ' . $M[(int)$d[2] - 1] . ' ' . $d[1] . (!empty($d[4]) ? ' · ' . $d[4] : '') : $d[0], $m[1]) . '<', $html);
}

function sd_vblock($T, $no, $hash, $v, $l) {
  $vu = SIGMA_SITE . '/verify/?n=' . rawurlencode($no);
  ob_start(); ?>
<div class="vb"><div><b><?= $T['v_t'] ?></b><br><?= $T['v_co'] ?>: <b><?= e(sd_co($l === 'en' ? 'co_en' : 'co_ar')) ?></b>
<?php if (sd_co('unified') !== '') echo ' · ' . $T['v_uni'] . ': <b class="en">' . e(sd_co('unified')) . '</b>'; ?> · <?= $T['v_tax'] ?>: <b class="en"><?= e(sd_co('tax')) ?></b> · <?= $T['v_cr'] ?>: <b class="en"><?= e(sd_co('cr')) ?></b> · <?= $T['v_na'] ?>: <b class="en"><?= e(sd_co('na')) ?></b>
<div class="w"><?= $T['v_warn'] ?></div><div><?= $T['v_scan'] ?> <span class="en">sigmaeast.com/verify</span> · <?= $T['v_hash'] ?>: <span class="en"><?= e(substr($hash, 0, 16)) ?></span><?= $v ? ' · ' . $T['v_ver'] . ' <span class="en">' . (int)$v . '</span>' : '' ?></div></div>
<div class="qr" data-qr="<?= e($vu) ?>" aria-label="QR"></div></div>
<?php return ob_get_clean(); }

function sd_items($items, $T, $l) {
  $h = '<table><tr><th>' . $T['item'] . '</th><th>' . $T['qty'] . '</th><th>' . $T['dur'] . '</th><th>' . $T['unit'] . '</th><th>' . $T['who'] . '</th><th>' . $T['line'] . '</th></tr>';
  foreach ($items as $it) {
    $who = $it['who'] ?? 'sigma';
    if ($who === 'sigma' && (float)$it['price'] <= 0) continue; // no misleading zero lines for the client
    $sub = $who === 'in';
    $h .= '<tr class="' . ($sub ? 'subi' : ($who === 'renter' ? 'rt' : '')) . '"><td>' . ($sub ? '└ ' : '') . e($it['label']) . ($it['detail'] ? '<br><small style="color:var(--mu)">' . e($it['detail']) . '</small>' : '') . '</td><td class="n">' . e(qs_num($it['qty'])) . '</td><td>' . e(qs_num($it['units']) . ' ' . $it['unit']) . '</td>';
    if ($who === 'renter') $h .= '<td>—</td><td>' . $T['renter'] . '</td><td>' . ($l === 'en' ? 'On the renter' : 'على المستأجر') . '</td>';
    elseif ($sub) $h .= '<td>—</td><td>' . $T['sigma'] . '</td><td>' . $T['incl'] . '</td>';
    else $h .= '<td class="n">' . qs_money($it['price']) . '</td><td>' . $T['sigma'] . '</td><td class="n">' . qs_money(qs_line($it)) . '</td>';
    $h .= '</tr>';
  }
  return $h . '</table>';
}
function sd_totals_html($Tt, $vat, $T) {
  return '<div class="tot"><div><span>' . $T['sub'] . '</span><b class="en">' . qs_money($Tt['sub']) . '</b></div>' . ($Tt['disc'] > 0 ? '<div><span>' . $T['disc'] . '</span><b class="en">-' . qs_money($Tt['disc']) . '</b></div>' : '')
    . '<div><span>' . $T['vat'] . ' ' . e(qs_num($vat)) . '%</span><b class="en">' . qs_money($Tt['vat']) . '</b></div><div class="g"><span>' . $T['total'] . '</span><b class="en">' . qs_money($Tt['total']) . '</b></div></div>';
}
function sd_pay_html($q, $Tt, $T, $l) {
  $s = ['acct' => sd_co('acct'), 'bank' => sd_co('bank'), 'iban' => sd_co('iban')];
  $h = '<h2>' . $T['paytitle'] . '</h2><p style="margin:0 0 6px">' . e($q['pay']) . '</p><table><tr><th>' . $T['inst'] . '</th><th>' . $T['pct'] . '</th><th>' . $T['amt'] . '</th><th>' . $T['due'] . '</th></tr>';
  // the due date of each instalment as it was when this version was issued (Ahmed, 21 Dec 2026: dates show on the printed quote and contract)
  foreach ($q['inst'] as $p) $h .= '<tr><td>' . e($p[0]) . '</td><td class="n">' . e(qs_num($p[1])) . '%</td><td class="n">' . qs_money($Tt['total'] * $p[1] / 100) . '</td><td class="n">'
    . (qs_date($p['due'] ?? '') !== '' ? '<span class="en">' . e($p['due']) . '</span>' : '<span style="color:var(--tx);font-size:12px">' . $T['due_tbd'] . '</span>') . '</td></tr>';
  $h .= '</table><p class="h72">' . $T['72'] . '</p><p style="margin:4px 0;color:var(--tx)">' . $T['bank'] . ': ' . $T['acct'] . ' <b>' . e($l === 'en' ? sd_co('co_en') : $s['acct']) . '</b>'
    . ($s['bank'] !== '' ? ' · ' . $T['bankn'] . ' <b>' . e($s['bank']) . '</b>' : '') . ($s['iban'] !== '' ? ' · ' . $T['iban'] . ' <b class="en">' . e($s['iban']) . '</b>' : '') . '</p>';
  return $h;
}
function sd_docs_html($rows, $dst, $withOp, $T, $l) {
  $i = $l === 'en' ? 1 : 0; $st = fn($k) => SD_DOC_ST[$dst[$k] ?? 'del'][$i];
  $h = '<h2>' . $T['docs'] . '</h2><table><tr><th>' . $T['doc'] . '</th><th>' . $T['for'] . '</th><th>' . $T['state'] . '</th></tr>';
  $targets = $rows ?: [['eq' => '', 'name' => $T['eq_g'], 'crew' => '', 'op' => $withOp]];
  foreach ($targets as $r) {
    $who = trim(($r['eq'] ? $r['eq'] . ' · ' : '') . $r['name'] . ($r['crew'] ? ' (' . $T['crew_of'] . ' ' . $r['crew'] . ')' : ''));
    $veh = in_array($r['kind'] ?? '', FL_VEH_KINDS, true); // a vehicle (tanker or وايت): vehicle papers, and its driver's
    foreach ($veh ? SD_CHK_VEH : SD_CHK_EQ as $k => $n) $h .= '<tr><td>' . $n[$i] . '</td><td>' . e($who) . '</td><td>' . $st($k) . '</td></tr>';
    if ($veh) foreach (SD_CHK_VDR as $k => $n) $h .= '<tr><td>' . $n[$i] . '</td><td>' . $T['op_of'] . ' ' . e(($r['tag'] ?? $r['eq']) ?: $r['name']) . '</td><td>' . $st($k) . '</td></tr>';
    elseif ($r['op']) foreach (SD_CHK_OP as $k => $n) $h .= '<tr><td>' . $n[$i] . '</td><td>' . $T['op_of'] . ' ' . e(($r['tag'] ?? $r['eq']) ?: $r['name']) . '</td><td>' . $st($k) . '</td></tr>';
  }
  return $h . '<tr><td>' . $T['permits_client'] . '</td><td>' . $T['client'] . '</td><td><b>' . $T['on_client'] . '</b></td></tr></table>';
}
// Ahmed, 24 Dec 2026: «الفلاتر والزيوت على المستأجر» removed from new quotes (template 3) and new contracts (template 5).
// The oil/filter term is the first fixed term in both languages; documents issued before keep it exactly as they were issued.
function sd_fixed_terms($T, $noOil) { return $noOil ? array_slice($T['terms'], 1) : $T['terms']; }
function sd_terms_html($T, $extra, $own, $tv = 1) {
  $li = fn($a) => '<ul class="l"><li>' . implode('</li><li>', $a) . '</li></ul>';
  $h = '<div class="two"><div><h2>' . $T['inc_t'] . '</h2>' . $li($T['inc']) . '</div><div><h2>' . $T['exc_t'] . '</h2>' . $li($T['exc']) . '</div></div><h2>' . $T['terms_t'] . '</h2>' . $li(array_merge(sd_fixed_terms($T, $tv >= 3), [$T['72']]));
  $more = trim($own . ($extra ? "\n" . $extra : ''));
  if ($more !== '') $h .= '<h2>' . $T['more'] . '</h2><div class="terms">' . e($more) . '</div>';
  return $h;
}
function sd_sig_html($seal, $sig, $T, $acc) {
  $imgs = ''; foreach ([$seal, $sig] as $x) if ($x && ($u = sd_img_inline($x))) $imgs .= '<img src="' . $u . '" alt="">';
  return '<div class="sig"><div>' . $T['for_sigma'] . ($imgs ? '<div class="imgs">' . $imgs . '</div>' : '') . '</div><div>' . $T['client_ok'] . ($acc ? '<div style="color:var(--ink);margin-top:8px">' . $acc . '</div>' : '') . '</div></div>';
}
function sd_ft($T, $l = 'ar') { return '<div class="ft"><b>' . e(sd_co($l === 'en' ? 'co_en' : 'co_ar')) . '</b><span>' . implode(' · ', array_map('e', $T['ft'])) . '</span></div><div class="edge"></div>'; }

function sd_render_quote($ver, $st, $lo = null) {
  sd_co_use($ver['co'] ?? null); $l = in_array($lo, ['ar', 'en'], true) ? $lo : ($ver['lang'] ?? 'ar'); $T = sd_txt($l); $q = $ver['q']; $R = $ver['req']; $Tt = $ver['T']; $no = $R['no'];
  $deliv = $st['delivery'] ?? '';
  $acc = (!empty($st['accepted']) && $st['accepted']['v'] === $ver['v']) ? $T['accepted_by'] . ': ' . e($st['accepted']['name']) . (!empty($st['accepted']['email']) ? ' · <span class="en">' . e($st['accepted']['email']) . '</span>' : '') . ' · <span class="en">' . e(substr($st['accepted']['at'], 0, 16)) . '</span>' : '';
  ob_start(); ?>
<div class="doc" lang="<?= $l ?>" dir="<?= $l === 'en' ? 'ltr' : 'rtl' ?>"<?= $l === 'en' ? ' style="text-align:left"' : '' ?>>
<?= sd_head($T, $l, $T['quote'], $T['kq'] . ' · <span class="en">' . e($no) . '</span>', $T['quote'], $T['sub_q']) ?>
<div class="meta">
 <div><span><?= $T['no'] ?></span><b class="en"><?= e($no) ?></b></div><div><span><?= $T['req'] ?></span><b class="en"><?= e($R['no']) ?></b><br><small style="color:var(--tx)"><?= $T['reqd'] ?> <span class="en"><?= e(substr($R['ts'] ?? '', 0, 10)) ?></span></small></div>
 <div><span><?= $T['date'] ?></span><b class="en"><?= e($q['date']) ?></b><br><small style="color:var(--tx)"><?= $T['valid'] ?> <span class="en"><?= e(sd_exp($ver)) ?></span></small></div>
 <div><span><?= $T['wa'] ?></span><b class="en"><?= e(sd_co('phone')) ?></b></div>
 <div><span><?= $T['client'] ?></span><b><?= e($R['name'] ?? '') ?></b><?= !empty($R['email']) ? '<br><small class="en" style="color:var(--tx)">' . e($R['email']) . '</small>' : '' ?></div>
 <div><span><?= $T['site'] ?></span><b><?= e($R['city'] ?? '') ?></b><?= !empty($R['site']) ? '<br><small style="color:var(--tx)">' . e($R['site']) . '</small>' : '' ?><?= !empty($R['map']) && preg_match('#^https://#', $R['map']) ? '<br><a href="' . e($R['map']) . '" target="_blank" rel="noopener nofollow">' . $T['map'] . '</a>' : '' ?></div>
 <div><span><?= $T['start'] ?></span><b class="en"><?= e($R['start'] ?: '—') ?></b></div>
 <div><span><?= $T['deliv'] ?></span><b<?= $deliv ? ' class="en"' : ' style="font-weight:400;color:var(--tx);font-size:12px"' ?>><?= $deliv ? e($deliv) : $T['deliv_tbd'] ?></b></div>
</div>
<?= sd_vblock($T, $no, $ver['hash'], $ver['v'], $l) ?>
<?= sd_items($q['items'], $T, $l) ?>
<?= sd_totals_html($Tt, $q['vat'], $T) ?>
<?= sd_pay_html($q, $Tt, $T, $l) ?>
<?= ($ver['tv'] ?? 1) >= 2 ? '<p class="indep">' . $T['indep_q'] . '</p>' : '' ?>
<?= sd_docs_html($ver['docs'] ?? [], $ver['dst'] ?? [], !empty($ver['op']), $T, $l) ?>
<?= sd_terms_html($T, sd_settings()['extra_terms'], $q['terms'] ?? '', (int)($ver['tv'] ?? 1)) ?>
<p style="color:var(--tx);margin-top:12px"><?= $T['until'] ?> <span class="en"><?= e(sd_exp($ver)) ?></span>.</p>
<?= $l === 'en' ? '<p style="font-weight:600">' . $T['prevail_q'] . '</p>' : '' ?>
<?= sd_sig_html($ver['seal'], $ver['sig'], $T, $acc) ?>
<?= sd_ft($T, $l) ?>
</div>
<?php $o = ob_get_clean(); return $l === 'en' ? $o : sd_ar_dates($o); }

function sd_render_contract($c, $l) {
  sd_co_use($c['co'] ?? null); $T = sd_txt($l); $R = $c['req']; $q = $c['q']; $Tt = $c['T'];
  $acc = $c['state'] === 'active' ? (!empty($c['eacc']) ? ($l === 'en' ? 'Approved by ' : 'وافق عليه ') . e($c['eacc']['name']) . ($l === 'en' ? ' from ' : ' من البريد ') . '<span class="en">' . e($c['eacc']['email']) . '</span> · <span class="en">' . e(substr($c['eacc']['at'], 0, 16)) . '</span>'
    : ($l === 'en' ? 'Signed copy approved on ' : 'اعتُمدت النسخة الموقعة بتاريخ ') . '<span class="en">' . e(substr($c['active_at'] ?? '', 0, 10)) . '</span>') : '';
  ob_start(); ?>
<div class="doc ctr" lang="<?= $l ?>" dir="<?= $l === 'en' ? 'ltr' : 'rtl' ?>"<?= $l === 'en' ? ' style="text-align:left"' : '' ?>>
<?= sd_head($T, $l, $T['contract'], $T['kc'] . ' · <span class="en">' . e($c['no']) . '</span>', $T['contract'], $T['sub_c']) ?>
<div class="meta">
 <div><span><?= $T['cno'] ?></span><b class="en"><?= e($c['no']) ?></b></div><div><span><?= $T['qref'] ?></span><b class="en"><?= e($c['qno']) ?></b><br><small style="color:var(--tx)"><?= $T['v_ver'] ?> <span class="en"><?= (int)$c['qv'] ?></span></small></div>
 <div><span><?= $T['date'] ?></span><b class="en"><?= e(substr($c['at'], 0, 10)) ?></b></div><div><span><?= $T['deliv'] ?></span><b class="en"><?= e($c['delivery'] ?: '—') ?></b></div>
 <div><span><?= $T['party1'] ?></span><b><?= e(sd_co($l === 'en' ? 'co_en' : 'co_ar')) ?></b><br><small class="en" style="color:var(--tx)">CR <?= e(sd_co('cr')) ?> · VAT <?= e(sd_co('tax')) ?></small></div>
 <div><span><?= $T['party2'] ?></span><b><?= e($R['name'] ?? '') ?></b><?= !empty($R['email']) ? '<br><small style="color:var(--tx)">' . $T['email'] . ' <span class="en">' . e($R['email']) . '</span></small>' : '' ?></div>
 <div><span><?= $T['site'] ?></span><b><?= e($R['city'] ?? '') ?></b><?= !empty($R['site']) ? '<br><small style="color:var(--tx)">' . e($R['site']) . '</small>' : '' ?></div>
 <div><span><?= $T['period'] ?></span><b><?= e($R['period'] ?? '') ?></b><br><small style="color:var(--tx)"><?= $T['start'] ?> <span class="en"><?= e($R['start'] ?: '—') ?></span></small></div>
</div>
<?= sd_vblock($T, $c['no'], $c['hash'], 0, $l) ?>
<p style="font-weight:500"><?= sprintf($T['pre'], '<span class="en">' . e($c['qno']) . '</span>', '<span class="en">' . e(substr($c['acc_at'], 0, 10)) . '</span>') ?></p>
<?php if ($c['eqs']): ?><h2><?= $T['eqlist'] ?></h2><table><tr><th><?= $T['code'] ?></th><th><?= $T['eq_g'] ?></th><th><?= $T['chassis'] ?></th><th><?= $T['crew_of'] ?></th></tr>
<?php foreach ($c['eqs'] as $r) echo '<tr><td class="n">' . e($r['tag'] ?? $r['eq']) . '</td><td>' . e($r['name']) . '</td><td class="n">' . e($r['chassis']) . '</td><td>' . e($r['crew'] ?: '—') . '</td></tr>'; ?></table><?php endif; ?>
<h2><?= $T['item'] ?></h2><?= sd_items($q['items'], $T, $l) ?>
<div class="pt"><div><?= sd_pay_html($q, $Tt, $T, $l) ?></div><div><?= sd_totals_html($Tt, $q['vat'], $T) ?></div></div>
<?php if (($c['tv'] ?? 1) >= 2) echo '<h2>' . $T['indep_t'] . '</h2><p class="indep">' . $T['indep'] . '</p>'; ?>
<?php if (!empty($c['endn'])) echo '<h2>' . $T['end_t'] . '</h2><p class="indep">' . sprintf($l === 'en' ? SD_END_EN : SD_END_AR, (int)$c['endn']) . '</p>'; // Ahmed, 21 Dec 2026: ending on breach, notice period from Settings ?>
<?php if (($c['tv'] ?? 1) >= 3) echo '<h2>' . $T['ts_t'] . '</h2><p class="indep">' . $T['ts'] . '</p>'; // Ahmed, 20 Dec 2026: approved timesheet clause, contracts issued from now on ?>
<?php if (($c['tv'] ?? 1) >= 4 && ($c['req']['email'] ?? '') !== '') echo '<h2>' . $T['corr_t'] . '</h2><p class="indep">' . sprintf($T['corr'], '<span dir="ltr">' . e($c['req']['email']) . '</span>', '<span dir="ltr">' . e(sd_co('mail') ?: SD_MAIL) . '</span>') . '</p>'; // Ahmed, 21 Dec 2026: correspondence through the official e-mail, contracts issued from now on ?>
<h2><?= $T['c_terms'] ?></h2>
<ul class="l cols"><li><?= $T['exc'][0] ?></li><li><?= $T['exc'][1] ?></li><li><?= $T['housing'] ?>: <?= e(is_array($c['housing']) ? $c['housing'][$l === 'en' ? 1 : 0] : $c['housing']) ?></li><li><?= $T['exc'][2] ?></li><?php foreach (sd_fixed_terms($T, ($c['tv'] ?? 1) >= 5) as $t) echo "<li>$t</li>"; ?><li><?= $T['72'] ?></li><?php foreach ($T['inc'] as $t) echo "<li>$t</li>"; ?></ul>
<?php $more = trim(($q['terms'] ?? '') . "\n" . sd_settings()['extra_terms']); if ($more !== '') echo '<h2>' . $T['more'] . '</h2><div class="terms">' . e($more) . '</div>'; ?>
<?= $c['lang'] === 'both' || $l === 'en' ? '<p style="font-weight:600">' . $T['prevail'] . '</p>' : '' ?>
<?= sd_sig_html($c['seal'], $c['sig'], $T, $acc) ?>
<?= sd_ft($T, $l) ?>
</div>
<?php $o = ob_get_clean(); return $l === 'en' ? $o : sd_ar_dates($o); }
// the Arabic and English versions are two separate pages; the Arabic one is the authoritative text (final design file, 20 Dec 2026)
function sd_lang_switch($cur) {
  $u = fn($l) => '?' . http_build_query(array_merge(array_intersect_key($_GET, ['id' => 1, 'k' => 1]), ['l' => $l]));
  return '<a class="gh" href="' . e($u('ar')) . '"' . ($cur === 'ar' ? ' aria-current="page"' : '') . '>النسخة العربية (المعتمدة)</a><a class="gh" href="' . e($u('en')) . '"' . ($cur === 'en' ? ' aria-current="page"' : '') . ' lang="en">English version</a>';
}
function sd_qr_js() { return '<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script><script>document.querySelectorAll("[data-qr]").forEach(function(d){new QRCode(d,{text:d.dataset.qr,width:172,height:172,correctLevel:QRCode.CorrectLevel.M})});</script>'; }
