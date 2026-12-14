<?php
session_start();
require_once 'config.php';

$atlet_id = $_POST['atlet_id'];
$kelas_id_baru = $_POST['kelas_id_baru'];

$stmt = $pdo->prepare("UPDATE pendaftaran_atlet SET kelas_id = ? WHERE atlet_id = ?");
$stmt->execute([$kelas_id_baru, $atlet_id]);

$_SESSION['notif_pesan'] = "Atlet berhasil dipindahkan ke kelas baru.";
$_SESSION['notif_tipe'] = "sukses";
header("Location: penimbangan_randori.php");