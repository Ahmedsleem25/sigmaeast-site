<?php
// Public order hint for the website: which equipment models are free now (counts only), so free machines show first.
require __DIR__ . '/config.php';
require __DIR__ . '/fleet-lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=300');
echo json_encode(fl_avail_public());
