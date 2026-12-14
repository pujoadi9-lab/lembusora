<?php
if(session_status()===PHP_SESSION_NONE)session_start();
require_once __DIR__.'/auth_check.php';
if(empty($_SESSION['admin_logged_in'])){header('Location: login_admin.php');exit;}
$type=(($_GET['type']??'empty')==='example')?'example':'empty';
$file=__DIR__.'/'.($type==='example'?'TEMPLATE_IMPORT_DATA_PERTANDINGAN_CONTOH.csv':'TEMPLATE_IMPORT_DATA_PERTANDINGAN.csv');
if(!is_file($file)){http_response_code(404);exit('Template tidak ditemukan.');}
header('Content-Type:text/csv; charset=UTF-8');header('Content-Disposition:attachment; filename="'.basename($file).'"');header('Content-Length:'.filesize($file));readfile($file);exit;
