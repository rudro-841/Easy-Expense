<?php
session_start();
session_unset();
session_destroy();
header('Location: signin.html?v=2');
exit;
