<?php
if (!defined('SIGMA_DATA')) exit;
// meters and oil changes (22 Dec 2026)
$SG_EXTRA_ACTS += ['mt_read' => ['eq', 'add'], 'mt_oil' => ['eq', 'add'], 'mt_every' => ['eq', 'edit'], 'mt_del' => ['eq', 'delete']];
