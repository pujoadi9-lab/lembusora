<?php
session_start();
unset($_SESSION['koordinator_wasit_auth'], $_SESSION['audit_access_mode']);
header('Location: koordinator_wasit_auth.php');
exit;
