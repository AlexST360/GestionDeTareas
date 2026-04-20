<?php
session_start();
session_unset();
session_destroy();
header('Location: /taskflow/views/login.php');
exit;
