<?php
// Approved timesheet of one contract for one month, opened from the official e-mail or printed from the admin. Read-only, key per contract and month.
require __DIR__ . '/../api/config.php';
require __DIR__ . '/../api/quote-lib.php';
require __DIR__ . '/../api/fleet-lib.php'; require __DIR__ . '/../api/docs-lib.php'; require __DIR__ . '/../api/tsdoc-lib.php';
header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: no-store'); header('X-Frame-Options: DENY'); header('Referrer-Policy: no-referrer');
if (!function_exists('e')) { function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); } }
$cid = preg_replace('/[^a-f0-9]/', '', $_GET['c'] ?? ''); $ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)($_GET['m'] ?? '')) ? $_GET['m'] : '';
$c = sd_contracts()[$cid] ?? null;
if (!$c || $ym === '' || $c['state'] === 'void' || !hash_equals(tsd_key($cid, $ym), (string)($_GET['k'] ?? ''))) { http_response_code(404); readfile(__DIR__ . '/../404.html'); exit; }
sd_co_use($c['co'] ?? null); $L = tsd_lines($c, $ym);
?><!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>التايم شيت <?= e(tsd_month_label($ym)) ?> · عقد <?= e($c['no']) ?> | سجما</title>
<link href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@300;400;500;600;700&family=Montserrat:wght@500;600&display=swap" rel="stylesheet">
<style>body{margin:0;background:#f4f6f9}.bar{max-width:1000px;margin:14px auto 0;padding:0 12px;display:flex;gap:8px;justify-content:flex-start}.bar button{font:500 15px "Readex Pro";border:0;border-radius:6px;padding:9px 18px;background:#0f2340;color:#fff;cursor:pointer}<?= tsd_css() ?></style></head><body>
<div class="bar noprint"><button onclick="print()">تنزيل PDF / طباعة</button></div>
<?= tsd_html($c, $ym, $L) ?>
</body></html>
