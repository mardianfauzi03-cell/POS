<?php
session_start();
unset(
    $_SESSION['super_admin_loggedin'],
    $_SESSION['super_admin_id'],
    $_SESSION['super_admin_username'],
    $_SESSION['super_admin_name'],
    $_SESSION['is_super_admin'],
    $_SESSION['csrf_token']
);
session_regenerate_id(true);
header('Location: login.php');
exit;
