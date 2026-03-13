<?php
// config_mysqli.php - Using your existing MySQLi connection

// Include your database connection
require_once 'db_connect.php';

// Generate session ID for cart if not exists
if (!isset($_SESSION['cart_session'])) {
    $_SESSION['cart_session'] = session_id();
}
?>