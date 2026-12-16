<?php
// Public company details for the verification block on the website. Only the unified number, which is printed on every quote.
require __DIR__ . '/config.php';
require __DIR__ . '/docs-lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=600');
$u = preg_replace('/\D/', '', (string)(sd_settings()['unified'] ?? ''));
echo json_encode(['unified' => preg_match('/^\d{10}$/', $u) ? $u : '']);
