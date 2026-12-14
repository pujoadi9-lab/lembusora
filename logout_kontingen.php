<?php
// logout_kontingen.php
session_start();
unset($_SESSION['kontingen_logged_in'], $_SESSION['kontingen_id'], $_SESSION['nama_kontingen'], $_SESSION['asal_pengkab'], $_SESSION['user_agent_kontingen']);
header("Location: index.php");
exit;
?>