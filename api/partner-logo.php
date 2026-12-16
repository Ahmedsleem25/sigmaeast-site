<?php
// One partner logo, served only while the admin shows that client on the website.
require __DIR__ . '/config.php';
require __DIR__ . '/partners-lib.php';
$p = pt_logo_for(preg_replace('/[^a-f0-9]/', '', $_GET['k'] ?? ''));
if (!$p) { http_response_code(404); exit; }
header('Content-Type: ' . ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($p, PATHINFO_EXTENSION)]);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');
header('Content-Length: ' . filesize($p));
readfile($p);
