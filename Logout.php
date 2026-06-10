<?php
session_start();
session_destroy();
header("Location: /DMS/views/auth/login.php");
exit;
