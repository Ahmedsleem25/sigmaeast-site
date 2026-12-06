<?php
// One-time maintenance: remove Hostinger's placeholder page from the main domain before deployment.
header('Content-Type: text/plain; charset=utf-8');
if (!hash_equals('6676a34e6947a6d6c79f57244121ed4148814c506741ae00fc549a4a5ac983db', hash('sha256', $_GET['key'] ?? ''))) { http_response_code(403); exit("forbidden\n"); }
$f = '/home/u280070076/domains/sigmaeast.com/public_html/default.php';
if (is_file($f)) { echo unlink($f) ? "removed default.php\n" : "could not remove\n"; } else { echo "nothing to remove\n"; }
$d = '/home/u280070076/domains/sigmaeast.com/public_html';
echo "remaining: " . implode(', ', array_diff(scandir($d) ?: [], ['.', '..'])) . "\n";
