<?php
if (!defined('SIGMA_DATA')) exit;
// commercial register upload and review on the request page (addition of 16 Dec 2026)
$SG_EXTRA_ACTS += ['cr_upload' => ['req', 'add'], 'cr_approve' => ['co', 'edit'], 'cr_reject' => ['co', 'edit']];
