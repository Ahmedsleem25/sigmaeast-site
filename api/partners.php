<?php
// Public list for the website's «شركاء النجاح» strip: only the clients the admin turned on. Name, kind of work, logo link, optional quote.
require __DIR__ . '/config.php';
require __DIR__ . '/partners-lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=300');
echo json_encode(pt_public(), JSON_UNESCAPED_UNICODE);
