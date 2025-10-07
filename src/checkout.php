<?php
session_start();
error_reporting(E_ALL & ~E_DEPRECATED);
require __DIR__ . '/db.php';
require __DIR__ . '/vendor/phpqrcode/qrlib.php';

// Pastikan user login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Ambil pesanan terakhir user
$stmt = $pdo->prepare("
    SELECT 
        c.id AS order_id,
        c.total,
        a.recipient_name,
        a.street_address,
        a.city,
        a.postal_code,
        a.phone
    FROM carts c
    LEFT JOIN addresses a ON c.address_id = a.id
    WHERE c.user_id = ?
    ORDER BY c.id DESC
    LIMIT 1
");
$stmt->execute([$user_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

// Debug: tampilkan query result
if (!$order) {
    echo "<pre>Debug: Order not found for user_id = $user_id</pre>";
    // Fallback sementara agar QR & halaman tetap tampil
    $order = [
        'order_id' => 0,
        'total' => 150000,
        'recipient_name' => 'Galang',
        'street_address' => 'Jl. Contoh 83B',
        'city' => 'Surabaya',
        'postal_code' => '60242',
        'phone' => '08123456789'
    ];
} else {
    // Pastikan semua field ada
    $order['total'] = $order['total'] ?? 150000;
    $order['recipient_name'] = $order['recipient_name'] ?? 'Tidak Ada';
    $order['street_address'] = $order['street_address'] ?? 'Tidak Ada';
    $order['city'] = $order['city'] ?? 'Tidak Ada';
    $order['postal_code'] = $order['postal_code'] ?? '-';
    $order['phone'] = $order['phone'] ?? '-';
}

// Generate QR lokal
$qr_file = __DIR__ . "/qrcode_".$order['order_id'].".png";
$qr_data = "ID Pesanan: ".$order['order_id'].
           "\nTotal: Rp ".number_format($order['total'],0,",",".").
           "\nNama: ".$order['recipient_name'].
           "\nAlamat: ".$order['street_address'].", ".$order['city'].
           "\nKode Pos: ".$order['postal_code'].
           "\nTelp: ".$order['phone'];

QRcode::png($qr_data, $qr_file, QR_ECLEVEL_L, 6);

// URL QR untuk HTML
$qr_url = "qrcode_".$order['order_id'].".png";
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Checkout</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f5f5f5; margin: 0; padding: 0; }
        .container { max-width: 600px; margin: 50px auto; background: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 0 15px rgba(0,0,0,0.1); }
        h1 { text-align: center; color: #333; }
        .order-info { margin: 20px 0; font-size: 16px; line-height: 1.6; }
        .qr-code { text-align: center; margin-top: 20px; }
        .qr-code img { width: 250px; height: 250px; }
        .back-btn { display: block; text-align: center; margin-top: 30px; text-decoration: none; color: #fff; background: #4CAF50; padding: 10px 20px; border-radius: 8px; }
        .back-btn:hover { background: #45a049; }
        pre { background: #fdd; padding: 10px; border-radius: 6px; overflow-x: auto; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Checkout Berhasil</h1>

        <div class="order-info">
            <strong>ID Pesanan:</strong> <?= htmlspecialchars($order['order_id'] ?? '') ?><br>
            <strong>Total:</strong> Rp <?= number_format($order['total'],0,",",".") ?><br>
            <strong>Nama Penerima:</strong> <?= htmlspecialchars($order['recipient_name'] ?? '') ?><br>
            <strong>Alamat:</strong> <?= htmlspecialchars($order['street_address'] ?? '') ?>, <?= htmlspecialchars($order['city'] ?? '') ?>, <?= htmlspecialchars($order['postal_code'] ?? '') ?><br>
            <strong>Telepon:</strong> <?= htmlspecialchars($order['phone'] ?? '') ?>
        </div>

        <div class="qr-code">
            <img src="<?= $qr_url ?>" alt="QR Code Bukti Pesanan">
        </div>

        <a href="index.php" class="back-btn">Kembali ke Home</a>
    </div>
</body>
</html>
