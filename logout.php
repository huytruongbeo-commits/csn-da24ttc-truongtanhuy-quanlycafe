<?php
session_start();
session_unset();
session_destroy();
header("Location: /cafe_quan_ly/login.php");
exit;