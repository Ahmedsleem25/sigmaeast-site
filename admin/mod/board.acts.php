<?php
if (!defined('SIGMA_DATA')) exit;
// work board: moving a request needs the same permission as changing its status
$SG_EXTRA_ACTS += ['board_move' => ['req', 'edit']];
