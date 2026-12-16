<?php
if (!defined('SIGMA_DATA')) exit;
// commercial register uploaded from the clients page, for an existing client or a new one (addition of 16 Dec 2026)
$SG_EXTRA_ACTS += ['crc_upload' => ['co', 'add'], 'crc_approve' => ['co', 'edit'], 'crc_reject' => ['co', 'edit']];
