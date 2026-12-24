<?php
if (!defined('SIGMA_DATA')) exit;
// the report as a PDF (main admin only): ?file=rep&k=day|month|range&a=…&b=…
if ($_GET['file'] === 'rep' && sg_sees_money()) {
  require_once __DIR__ . '/../../api/rep-lib.php';
  $R = rep_data(rep_period((string)($_GET['k'] ?? 'month'), (string)($_GET['a'] ?? ''), (string)($_GET['b'] ?? '')));
  $pdf = rep_pdf($R); sg_audit('تنزيل تقرير التحصيل', rep_subject($R));
  header('Content-Type: application/pdf'); header('Content-Disposition: ' . (!empty($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . rep_name($R) . '"');
  header('Content-Length: ' . strlen($pdf)); header('Cache-Control: private, no-store'); echo $pdf; exit;
}
