<?php
// «شركاء النجاح»: clients the admin chose to show on the website, each with a logo, the kind of work, and an optional short quote.
// Nothing shows until the admin turns a client on and confirms the company agreed. Logos stay under api/data (closed to the web)
// and are served one by one through api/partner-logo.php only while that client is shown.
if (!defined('SIGMA_DATA')) exit;
define('PT_DIR', SIGMA_DATA . '/partners');
function pt_all() { return sigma_json('partners.json'); }
function pt_put($p) { sigma_json_put('partners.json', $p); }
function pt_blank($c = []) { return ['on' => false, 'name' => $c['name'] ?? '', 'work' => '', 'quote' => '', 'qby' => '', 'logo' => null, 'ok_by' => '', 'ok_at' => '', 'by' => '', 'at' => '', 'ord' => 0]; }
function pt_get($cid, $c = []) { $p = pt_all(); return ($p[$cid] ?? []) + pt_blank($c); }
// a logo: PNG, JPG or WEBP only (no SVG, which can carry scripts), up to 1 MB
function pt_logo_save($up) {
  if (!is_array($up) || ($up['error'] ?? 4) !== 0) return 'اختر صورة اللوجو أولاً.';
  if ($up['size'] > 1024 * 1024) return 'اللوجو أكبر من 1 ميجابايت.';
  $info = @getimagesize($up['tmp_name']); $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
  if (!$info || !isset($types[$info[2]])) return 'المسموح صور PNG أو JPG أو WEBP فقط (PNG بخلفية شفافة أفضل).';
  if (!is_dir(PT_DIR)) mkdir(PT_DIR, 0750, true);
  $n = bin2hex(random_bytes(10)) . '.' . $types[$info[2]];
  if (!(is_uploaded_file($up['tmp_name']) ? move_uploaded_file($up['tmp_name'], PT_DIR . '/' . $n) : copy($up['tmp_name'], PT_DIR . '/' . $n))) return 'تعذّر حفظ اللوجو.';
  return ['n' => $n, 'sha' => substr(hash_file('sha256', PT_DIR . '/' . $n), 0, 16), 'w' => $info[0], 'h' => $info[1], 'at' => date('c')];
}
function pt_logo_path($n) { return preg_match('/^[a-f0-9]{20}\.(png|jpg|webp)$/', (string)$n) && is_file(PT_DIR . '/' . $n) ? PT_DIR . '/' . $n : ''; }
// what the website may see: only clients turned on, with the company's agreement recorded; no ids, phones or other client data
function pt_public() {
  $cls = sigma_json('clients.json'); $out = [];
  foreach (pt_all() as $cid => $p) {
    if (empty($p['on']) || empty($p['ok_by']) || !isset($cls[$cid])) continue;
    $out[] = ['k' => substr(hash('sha256', $cid . '|' . sigma_secret()), 0, 12), 'name' => $p['name'] ?: $cls[$cid]['name'], 'work' => $p['work'], 'quote' => $p['quote'], 'qby' => $p['qby'],
      'logo' => pt_logo_path($p['logo']['n'] ?? '') ? 'api/partner-logo.php?k=' . substr(hash('sha256', $cid . '|' . sigma_secret()), 0, 12) . '&v=' . $p['logo']['sha'] : '', 'ord' => (int)($p['ord'] ?? 0)];
  }
  usort($out, fn($a, $b) => [$a['ord'], $a['name']] <=> [$b['ord'], $b['name']]);
  return array_map(function ($x) { unset($x['ord']); return $x; }, $out);
}
// the logo file behind a public key, only while that client is shown
function pt_logo_for($k) {
  $cls = sigma_json('clients.json');
  foreach (pt_all() as $cid => $p) if (!empty($p['on']) && !empty($p['ok_by']) && isset($cls[$cid]) && hash_equals(substr(hash('sha256', $cid . '|' . sigma_secret()), 0, 12), (string)$k)) return pt_logo_path($p['logo']['n'] ?? '');
  return '';
}
