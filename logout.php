<?php
require_once __DIR__ . '/includes/functions.php';
if (current_user()) log_activity('LOGOUT', 'Dalje nga sistemi');
logout_now();
redirect('index.php');
