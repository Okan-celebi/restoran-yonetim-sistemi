<?php
/**
 * Oturum Kapatma (Logout)
 */

require_once __DIR__ . '/config/auth.php';

logoutUser();

header('Location: login.php?logout=1');
exit;
