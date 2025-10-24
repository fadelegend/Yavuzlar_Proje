<?php
$db_file = '/var/www/html/data/bus_reservation_system.db';          

$pdo = null;

try {
    $pdo = new PDO("sqlite:" . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA foreign_keys = ON;');
    
} catch (PDOException $e) {
    die("<h3>HATA: Veritabanı Bağlantı Hatası!</h3>" . 
        "Lütfen <b>'$db_file'</b> dosya yolunu ve dosyanın varlığını kontrol edin. Hata: " . $e->getMessage());
}
