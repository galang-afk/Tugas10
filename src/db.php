<?php
// db.php versi tanpa Composer

$host = getenv('MYSQL_HOST') ;
$port = getenv('MYSQL_PORT') ;
$user = getenv('MYSQL_USER') ;
$pass = getenv('MYSQL_PASSWORD') ;
$db   = getenv('MYSQL_DB') ;
$ssl  = getenv('MYSQL_SSL') ;
$ssl_ca = getenv('MYSQL_SSL_CA') ; 

try {
    $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4";

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ];

    if ($ssl === 'true' && file_exists($ssl_ca)) {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $ssl_ca;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    }

    $pdo = new PDO($dsn, $user, $pass, $options);
    // echo "✅ Koneksi ke database berhasil!";
} catch (PDOException $e) {
    die("❌ Koneksi gagal: " . $e->getMessage());
}
