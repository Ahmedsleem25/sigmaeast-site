<?php
// Commercial register (السجل التجاري) uploaded by the client or the team, one current document per request.
// The fields are read from the PDF in the admin's own browser (admin/cr.js); nothing here calls an outside service,
// and the QR link is only checked by its host (gov.sa), never fetched. The admin reviews and approves before a client record changes.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
require_once __DIR__ . '/files-lib.php';
const CR_MAX = 8 * 1024 * 1024;
const CR_TYPES = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
const CR_STATES = ['pending' => 'بانتظار المراجعة', 'approved' => 'معتمد', 'rejected' => 'مرفوض'];
const CR_STATE_C = ['pending' => 'wr', 'approved' => 'ok', 'rejected' => 'dg'];

const CR_CL = 'crclients.json'; // documents uploaded from the clients page: keyed by the client id, or by a new id until a new client is approved
function cr_all($s = 'crdocs.json') { return sigma_json($s); }
function cr_put($a, $s = 'crdocs.json') { sigma_json_put($s, $a); }
function cr_get($id, $s = 'crdocs.json') { return cr_all($s)[$id] ?? null; }
function cr_pending($s = 'crdocs.json') { return array_filter(cr_all($s), fn($d) => ($d['state'] ?? '') === 'pending'); }
function cr_kind($n) { return strtolower(pathinfo((string)$n, PATHINFO_EXTENSION)) === 'pdf' ? 'pdf' : 'img'; }

// saves an uploaded file for request $id; returns the new record or an Arabic error. $by is 'client' or the employee's name.
function cr_save_upload($id, $up, $by, $s = 'crdocs.json', $extra = []) {
  if (!is_array($up) || ($up['error'] ?? 4) === 4) return 'اختر ملف السجل التجاري أولاً.';
  if (($up['error'] ?? 0) === 0 && ($up['size'] ?? 0) > CR_MAX) return 'الملف أكبر من 8 ميجابايت.';
  if (!in_array(strtolower(pathinfo($up['name'] ?? '', PATHINFO_EXTENSION)), CR_TYPES, true)) return 'ارفع السجل التجاري بصيغة PDF أو صورة (JPG أو PNG).';
  $sha = is_file($up['tmp_name'] ?? '') ? hash_file('sha256', $up['tmp_name']) : '';
  $f = files_save($up); if (!is_array($f)) return $f;
  $all = cr_all($s); $old = $all[$id] ?? null;
  $rec = ['file' => $f + ['sha' => $sha], 'by' => $by, 'at' => date('c'), 'state' => 'pending', 'hist' => $old['hist'] ?? []] + $extra;
  if ($old) $rec['hist'][] = ['file' => $old['file'], 'state' => $old['state'], 'at' => $old['at'], 'by' => $old['by'], 'review' => $old['review'] ?? null];
  $rec['hist'] = array_slice($rec['hist'], -10);
  $all[$id] = $rec; cr_put($all, $s);
  return $rec;
}

// https link on gov.sa or a subdomain of it, default port, no user name; same rule as cr.js
function cr_gov_url($u) {
  $u = trim((string)$u); if ($u === '' || strlen($u) > 600) return '';
  $p = parse_url($u); if (!$p || strtolower($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['pass'])) return '';
  if (isset($p['port']) && (int)$p['port'] !== 443) return '';
  $h = strtolower(rtrim($p['host'] ?? '', '.'));
  return ($h === 'gov.sa' || str_ends_with($h, '.gov.sa')) && preg_match('/^[a-z0-9.-]+$/', $h) ? $h : '';
}

// the reviewed fields the admin approves (already typed or filled by cr.js and edited by hand)
function cr_fields($src) {
  $qr = trim(substr((string)($src['qr'] ?? ''), 0, 600));
  return ['name' => sigma_clean($src['name'] ?? '', 160), 'unified' => crm_digits($src['unified'] ?? '', 10), 'cr' => crm_digits($src['cr'] ?? '', 10),
    'activity' => sigma_clean($src['activity'] ?? '', 300), 'address' => sigma_clean($src['address'] ?? '', 300), 'city' => sigma_clean($src['city'] ?? '', 80),
    'managers' => sigma_clean($src['managers'] ?? '', 300), 'qr' => preg_match('/[\x00-\x1F\x7F]/', $qr) ? '' : $qr];
}
function cr_check($f) {
  if (mb_strlen($f['name']) < 3) return 'اكتب اسم الشركة كما في السجل التجاري.';
  if ($f['unified'] === '' && $f['cr'] === '') return 'اكتب الرقم الموحد (10 أرقام يبدأ بـ 7) أو رقم السجل.';
  if ($f['unified'] !== '' && !preg_match('/^7\d{9}$/', $f['unified'])) return 'الرقم الموحد 10 أرقام ويبدأ بـ 7.';
  if ($f['cr'] !== '' && !preg_match('/^\d{10}$/', $f['cr'])) return 'رقم السجل التجاري 10 أرقام.';
  return '';
}

// why an approval can't go ahead yet ('' when it can): the fields, then a gov.sa QR or a written note of how the admin checked
function cr_approve_err($f, $host, $why) {
  $err = cr_check($f); if ($err) return $err;
  if ($host === '' && mb_strlen($why) < 3) return $f['qr'] === '' ? 'لم يُقرأ رمز QR من الوثيقة. اكتب كيف تحققت من السجل (مثل: طابقته في موقع وزارة التجارة) قبل الاعتماد.' : 'رمز QR لا يشير إلى نطاق حكومي (gov.sa). اكتب كيف تحققت من السجل، أو ارفض الوثيقة.';
  return '';
}
// the client record after an approved commercial register: filled fields replace the old ones, a new company becomes verified
function cr_apply($c, $f, $doc, $host, $why, $by, $from) {
  foreach (['name', 'unified', 'cr', 'city', 'activity', 'address', 'managers'] as $k) if ($f[$k] !== '') $c[$k] = $f[$k];
  if (($c['level'] ?? 'new') === 'new') { $c['level'] = 'verified'; $c['verified_at'] = date('c'); $c['verified_by'] = $by . ' (من السجل التجاري)'; }
  $c['cr_doc'] = $from + ['n' => $doc['file']['n'], 'sha' => $doc['file']['sha'], 'qr_host' => $host, 'at' => date('c'), 'by' => $by] + ($host === '' ? ['why' => $why] : []);
  $c['upd'] = date('c'); $c['upd_by'] = $by;
  return $c;
}
