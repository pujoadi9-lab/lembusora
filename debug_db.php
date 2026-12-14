<?php
require_once 'config.php';
$stmt = $pdo->query("SHOW TABLES");
$tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
echo "Daftar Tabel di Database:<br>";
foreach($tables as $table) {
    echo "<b>$table</b>: ";
    $cols = $pdo->query("DESCRIBE $table")->fetchAll(PDO::FETCH_COLUMN);
    echo implode(", ", $cols) . "<br>";
}
?>