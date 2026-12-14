<?php
// Files uploaded from the dashboard (company documents, payment receipts). Kept in api/data/files, which the web server never serves;
// they are opened only through the signed-in dashboard.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
const FILES_DIR = SIGMA_DATA . '/files';
const FILES_MAX = 15 * 1024 * 1024;
const FILES_TYPES = ['pdf' => ['application/pdf'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'webp' => ['image/webp'],
  'doc' => ['application/msword', 'application/vnd.ms-office', 'application/octet-stream'], 'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
  'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/octet-stream'], 'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream']];

// returns [stored name, original name, size] or an Arabic error message
function files_save($up) {
  if (!is_array($up) || ($up['error'] ?? 4) === 4) return 'اختر ملفاً أولاً.';
  if ($up['error'] !== 0) return $up['error'] <= 2 ? 'الملف أكبر من المسموح (15 ميجابايت).' : 'تعذّر رفع الملف. حاول مرة أخرى.';
  if ($up['size'] > FILES_MAX) return 'الملف أكبر من المسموح (15 ميجابايت).';
  $ext = strtolower(pathinfo($up['name'], PATHINFO_EXTENSION));
  if (!isset(FILES_TYPES[$ext])) return 'نوع الملف غير مسموح. المسموح: PDF وصور وملفات Word وExcel.';
  $mime = function_exists('finfo_open') ? finfo_file(finfo_open(FILEINFO_MIME_TYPE), $up['tmp_name']) : '';
  if ($mime && !in_array($mime, FILES_TYPES[$ext], true)) return 'محتوى الملف لا يطابق امتداده.';
  if (!is_dir(FILES_DIR)) mkdir(FILES_DIR, 0755, true);
  $n = bin2hex(random_bytes(10)) . '.' . $ext;
  if (!move_uploaded_file($up['tmp_name'], FILES_DIR . '/' . $n)) return 'تعذّر حفظ الملف على الخادم.';
  return ['n' => $n, 'o' => sigma_clean(basename($up['name']), 120), 'size' => (int)$up['size'], 'at' => date('c')];
}
function files_path($n) { return preg_match('/^[a-f0-9]{20}\.[a-z]{3,4}$/', (string)$n) && is_file(FILES_DIR . '/' . $n) ? FILES_DIR . '/' . $n : ''; }
function files_send($n, $orig) {
  $p = files_path($n); if (!$p) { http_response_code(404); exit('الملف غير موجود.'); }
  $ext = pathinfo($n, PATHINFO_EXTENSION); $inline = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true);
  header('Content-Type: ' . (FILES_TYPES[$ext][0] ?? 'application/octet-stream'));
  header('Content-Length: ' . filesize($p)); header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
  header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($orig ?: $n));
  readfile($p); exit;
}
function files_delete($n) { $p = files_path($n); if ($p) @unlink($p); }
function files_size($b) { return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB'; }
