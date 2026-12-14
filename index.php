<?php
require_once 'include/session.php';
start_secure_session();
if (isset($_SESSION['id']) && !empty($_SESSION['id'])) {
    header("Location: home.php");
} else {
    header("Location: login.php");
}

exit;