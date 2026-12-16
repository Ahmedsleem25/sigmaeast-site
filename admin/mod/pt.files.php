<?php
if (!defined('SIGMA_DATA')) exit;
// the partner logo as the admin uploaded it (preview on the client page)
if ($_GET['file'] === 'ptlogo' && sg_is_admin()) {
  require_once __DIR__ . '/../../api/partners-lib.php';
  $ptC = preg_replace('/[^a-f0-9]/', '', $_GET['c'] ?? ''); $ptP = pt_logo_path(pt_all()[$ptC]['logo']['n'] ?? '');
  if ($ptP) { header('Content-Type: ' . ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($ptP, PATHINFO_EXTENSION)]); header('X-Content-Type-Options: nosniff'); header('Content-Length: ' . filesize($ptP)); readfile($ptP); exit; }
}
