<?php
if (!defined('SIGMA_DATA')) exit;
// legal action on a client: main admin only (Ahmed, 20 Dec 2026)
$SG_EXTRA_ACTS += ['legal_save' => ['admin'], 'legal_ev_del' => ['admin']];
