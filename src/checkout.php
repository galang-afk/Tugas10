<?php
session_start();
require 'db.php';

$user_id = $_SESSION['user_id'] ?? null;
$is_guest = !$user_id;
$message = '';
$message_type = '';
$step = $_GET['step'] ?? '1';

// Jika guest, buat user_id temporary untuk cart
if ($is_guest) {
    $user_id = 0; // guest user_id
}

// === Ambil data cart user ===
$stmt = $pdo->prepare("SELECT * FROM carts WHERE user_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1");
$stmt->execute([$user_id]);
$cart = $stmt->fetch();

$items = [];
if ($cart) {
    $stmt = $pdo->prepare("
        SELECT ci.id, ci.qty, ci.price, ci.product_id, p.name, p.image 
        FROM cart_items ci 
        JOIN products p ON ci.product_id = p.id 
        WHERE ci.cart_id = ?
    ");
    $stmt->execute([$cart['id']]);
    $items = $stmt->fetchAll();
}

// Hitung total dan diskon
$subtotal = 0;
foreach ($items as $item) {
    $subtotal += ($item['price'] * $item['qty']);
}

$discount = 0;
$discount_percent = 0;
if (!$is_guest) {
    $discount_percent = 10;
    $discount = ($subtotal * $discount_percent) / 100;
}
$total_amount = $subtotal - $discount;

// === Ambil alamat untuk member ===
$addresses = [];
if (!$is_guest) {
    $stmt = $pdo->prepare("SELECT * FROM addresses WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $addresses = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// === Get user info untuk member ===
$user = null;
if (!$is_guest) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
}

// === Process checkout ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['checkout'])) {
    $address_id = null;
    
    if ($is_guest) {
        // Guest: validate manual address input
        $recipient_name = trim($_POST['recipient_name'] ?? '');
        $street_address = trim($_POST['street_address'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $postal_code = trim($_POST['postal_code'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        
        if (!$recipient_name || !$street_address || !$city || !$postal_code || !$phone) {
            $message = "Semua kolom alamat harus diisi!";
            $message_type = 'error';
        }
        
        if (!$message) {
            // Insert temporary address untuk guest
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO addresses (user_id, recipient_name, street_address, city, postal_code, phone, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([0, $recipient_name, $street_address, $city, $postal_code, $phone]);
                $address_id = $pdo->lastInsertId();
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
        }
    } else {
        // Member: select from saved address
        $address_id = (int)($_POST['address_id'] ?? 0);
        if (!$address_id) {
            $message = "Pilih alamat pengiriman terlebih dahulu!";
            $message_type = 'error';
        }
    }
    
    if (!$message && $address_id && !empty($items)) {
        try {
            // Insert order
            $stmt = $pdo->prepare("
                INSERT INTO orders (user_id, address_id, total, total_amount, status, created_at)
                VALUES (?, ?, ?, ?, 'pending', NOW())
            ");
            $stmt->execute([$_SESSION['user_id'] ?? 0, $address_id, $total_amount, $total_amount]);
            $order_id = $pdo->lastInsertId();

            // Insert order items
            foreach ($items as $item) {
                $stmt = $pdo->prepare("
                    INSERT INTO order_items (order_id, product_id, quantity, unit_price)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([
                    $order_id,
                    $item['product_id'],
                    $item['qty'],
                    $item['price']
                ]);
            }

            // Simpan ke session
            $_SESSION['order_id'] = $order_id;
            $_SESSION['address_id'] = $address_id;
            $_SESSION['total_amount'] = $total_amount;

            header("Location: checkout.php?step=2&order_id=" . $order_id);
            exit;
        } catch (Exception $e) {
            $message = "Terjadi kesalahan: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// === Process payment method ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['select_payment'])) {
    $order_id = (int)($_POST['order_id'] ?? 0);
    $payment_method = $_POST['payment_method'] ?? '';
    
    if ($payment_method === 'cod') {
        $stmt = $pdo->prepare("UPDATE orders SET status = 'paid' WHERE id = ?");
        $stmt->execute([$order_id]);
        
        $_SESSION['payment_method'] = 'cod';
        header("Location: checkout.php?step=3&order_id=" . $order_id);
        exit;
    } elseif ($payment_method === 'ewallet') {
        $_SESSION['payment_method'] = 'ewallet';
        header("Location: checkout.php?step=2b&order_id=" . $order_id);
        exit;
    }
}

// === Process eWallet payment proof ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_proof'])) {
    $order_id = (int)($_POST['order_id'] ?? 0);
    
    if (isset($_FILES['payment_proof']) && $_FILES['payment_proof']['error'] === 0) {
        $file = $_FILES['payment_proof'];
        $allowed = ['jpg', 'jpeg', 'png', 'pdf'];
        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        
        if (!in_array(strtolower($ext), $allowed)) {
            $message = "Format file tidak diizinkan. Gunakan JPG, PNG, atau PDF.";
            $message_type = 'error';
        } else {
            $filename = 'payment_' . $order_id . '_' . time() . '.' . $ext;
            $upload_path = 'uploads/payments/' . $filename;
            
            if (!is_dir('uploads/payments')) {
                mkdir('uploads/payments', 0755, true);
            }
            
            if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                $stmt = $pdo->prepare("UPDATE orders SET status = 'paid' WHERE id = ?");
                $stmt->execute([$order_id]);
                
                $_SESSION['payment_proof'] = $filename;
                header("Location: checkout.php?step=3&order_id=" . $order_id);
                exit;
            } else {
                $message = "Gagal mengupload file. Coba lagi.";
                $message_type = 'error';
            }
        }
    } else {
        $message = "Pilih file bukti pembayaran!";
        $message_type = 'error';
    }
}

// === Ambil order detail ===
$order = null;
$order_items = [];
$address = null;

if (isset($_GET['order_id'])) {
    $order_id = (int)$_GET['order_id'];
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
    $stmt->execute([$order_id]);
    $order = $stmt->fetch();
    
    if ($order) {
        $stmt = $pdo->prepare("
            SELECT oi.*, p.name FROM order_items oi
            JOIN products p ON oi.product_id = p.id
            WHERE oi.order_id = ?
        ");
        $stmt->execute([$order_id]);
        $order_items = $stmt->fetchAll();
        
        $stmt = $pdo->prepare("SELECT * FROM addresses WHERE id = ?");
        $stmt->execute([$order['address_id']]);
        $address = $stmt->fetch();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Checkout - StarCoffee</title>
<link rel="stylesheet" href="assets/css/styles.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css">
<style>
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    body {
        background: #f5f5f5;
        font-family: var(--body-font);
    }

    .container {
        max-width: 900px;
        margin: 3rem auto;
        padding: 0 1rem;
    }

    .header {
        text-align: center;
        margin-bottom: 2rem;
        color: var(--title-color);
    }

    .header h2 {
        font-size: 2rem;
        margin-bottom: 0.5rem;
    }

    .member-badge {
        display: inline-block;
        background: var(--first-color);
        color: white;
        padding: 0.5rem 1rem;
        border-radius: 2rem;
        font-size: 0.85rem;
        margin-top: 0.5rem;
        font-weight: 600;
    }

    .discount-badge {
        background: #28a745;
        color: white;
        padding: 0.3rem 0.8rem;
        border-radius: 0.3rem;
        font-size: 0.75rem;
        font-weight: bold;
        margin-left: 0.5rem;
    }

    .message {
        padding: 1.5rem;
        border-radius: 0.8rem;
        margin-bottom: 2rem;
        font-weight: 500;
        text-align: center;
    }

    .message.success {
        background: #d4edda;
        color: #155724;
        border: 2px solid #c3e6cb;
    }

    .message.error {
        background: #f8d7da;
        color: #721c24;
        border: 2px solid #f5c6cb;
    }

    .checkout-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 2rem;
        margin-bottom: 2rem;
    }

    @media (max-width: 768px) {
        .checkout-grid {
            grid-template-columns: 1fr;
        }
    }

    .card {
        background: white;
        padding: 2rem;
        border-radius: 1rem;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    }

    .card h3 {
        margin-bottom: 1.5rem;
        color: var(--title-color);
        border-bottom: 3px solid var(--first-color);
        padding-bottom: 0.5rem;
        font-size: 1.2rem;
    }

    .address-group {
        margin-bottom: 1rem;
    }

    .address-radio {
        display: none;
    }

    .address-label {
        display: block;
        border: 2px solid #ddd;
        border-radius: 0.8rem;
        padding: 1rem;
        cursor: pointer;
        transition: all 0.3s ease;
        background: white;
    }

    .address-label:hover {
        border-color: var(--first-color);
        background: #fef3e2;
    }

    .address-radio:checked + .address-label {
        border-color: var(--first-color);
        background: #fef3e2;
        box-shadow: 0 0 10px rgba(209, 100, 0, 0.2);
    }

    .address-name {
        font-weight: 600;
        color: var(--title-color);
        margin-bottom: 0.5rem;
    }

    .address-detail {
        color: var(--text-color);
        font-size: 0.9rem;
        line-height: 1.6;
        margin-bottom: 0.5rem;
    }

    .address-phone {
        color: #666;
        font-size: 0.85rem;
    }

    .form-group {
        margin-bottom: 1rem;
    }

    .form-group label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 500;
        color: var(--title-color);
    }

    .form-group input,
    .form-group textarea {
        width: 100%;
        padding: 0.75rem;
        border: 1px solid #ddd;
        border-radius: 0.5rem;
        font-family: var(--body-font);
        font-size: 1rem;
    }

    .form-group textarea {
        resize: vertical;
        min-height: 70px;
    }

    .form-group input:focus,
    .form-group textarea:focus {
        outline: none;
        border-color: var(--first-color);
        box-shadow: 0 0 5px rgba(209, 100, 0, 0.2);
    }

    .order-summary {
        background: #f9f9f9;
        padding: 1.5rem;
        border-radius: 0.8rem;
        border: 1px solid #eee;
    }

    .summary-item {
        display: flex;
        gap: 1rem;
        padding: 1rem 0;
        border-bottom: 1px solid #eee;
    }

    .summary-item:last-child {
        border-bottom: none;
    }

    .product-img {
        width: 70px;
        height: 70px;
        object-fit: contain;
        background: white;
        border-radius: 0.5rem;
        border: 1px solid #ddd;
    }

    .product-info {
        flex: 1;
    }

    .product-name {
        font-weight: 600;
        color: var(--title-color);
        margin-bottom: 0.3rem;
    }

    .product-qty {
        font-size: 0.85rem;
        color: var(--text-color);
    }

    .summary-amount {
        text-align: right;
        font-weight: 600;
        color: var(--first-color);
        min-width: 100px;
    }

    .price-row {
        display: flex;
        justify-content: space-between;
        padding: 0.8rem 0;
        border-bottom: 1px solid #eee;
        font-size: 0.95rem;
    }

    .price-row.total {
        border: none;
        border-top: 3px solid var(--first-color);
        margin-top: 0.5rem;
        padding-top: 0.8rem;
        font-size: 1.2rem;
        font-weight: bold;
        color: var(--title-color);
    }

    .price-row.discount {
        color: #28a745;
        font-weight: 600;
    }

    .payment-methods {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1.5rem;
        margin-bottom: 2rem;
    }

    @media (max-width: 500px) {
        .payment-methods {
            grid-template-columns: 1fr;
        }
    }

    .payment-radio {
        display: none;
    }

    .payment-label {
        display: block;
        border: 3px solid #ddd;
        border-radius: 1rem;
        padding: 2rem;
        text-align: center;
        cursor: pointer;
        transition: all 0.3s ease;
        background: white;
    }

    .payment-label:hover {
        border-color: var(--first-color);
        background: #fef3e2;
        transform: translateY(-5px);
    }

    .payment-radio:checked + .payment-label {
        border-color: var(--first-color);
        background: #fef3e2;
        box-shadow: 0 5px 20px rgba(209, 100, 0, 0.3);
    }

    .payment-icon {
        font-size: 3rem;
        margin-bottom: 0.5rem;
        color: var(--first-color);
    }

    .payment-name {
        font-weight: 600;
        font-size: 1.1rem;
        color: var(--title-color);
        margin-bottom: 0.5rem;
    }

    .payment-desc {
        font-size: 0.85rem;
        color: var(--text-color);
    }

    .upload-section {
        background: white;
        padding: 2rem;
        border-radius: 1rem;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        max-width: 500px;
        margin: 0 auto;
    }

    .upload-area {
        border: 3px dashed var(--first-color);
        border-radius: 1rem;
        padding: 2rem;
        text-align: center;
        cursor: pointer;
        transition: all 0.3s ease;
        background: #fef3e2;
        margin-bottom: 1rem;
    }

    .upload-area:hover {
        background: #ffe6cc;
    }

    .upload-area i {
        font-size: 2rem;
        color: var(--first-color);
        margin-bottom: 0.5rem;
    }

    .upload-area p {
        color: var(--title-color);
        font-weight: 500;
        margin-bottom: 0.3rem;
    }

    #proof_input {
        display: none;
    }

    .file-name {
        font-size: 0.9rem;
        color: var(--first-color);
        margin-top: 0.5rem;
        font-weight: 500;
        text-align: center;
    }

    .receipt {
        background: white;
        padding: 3rem;
        border-radius: 1rem;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        max-width: 600px;
        margin: 0 auto;
    }

    .receipt-header {
        text-align: center;
        margin-bottom: 2rem;
        border-bottom: 2px solid var(--first-color);
        padding-bottom: 1rem;
    }

    .receipt-title {
        font-size: 1.5rem;
        color: var(--first-color);
        font-weight: bold;
        margin-bottom: 0.5rem;
    }

    .receipt-subtitle {
        color: var(--text-color);
        font-size: 0.9rem;
    }

    .receipt-row {
        display: flex;
        justify-content: space-between;
        padding: 0.8rem 0;
        border-bottom: 1px solid #eee;
        color: var(--text-color);
    }

    .receipt-row label {
        font-weight: 500;
    }

    .receipt-row.total {
        border: none;
        border-top: 2px solid var(--first-color);
        margin-top: 1rem;
        padding-top: 1rem;
        font-size: 1.2rem;
        font-weight: bold;
        color: var(--title-color);
    }

    .receipt-items {
        margin: 1.5rem 0;
        padding: 1rem;
        background: #f9f9f9;
        border-radius: 0.5rem;
    }

    .receipt-item {
        display: flex;
        justify-content: space-between;
        padding: 0.5rem 0;
        font-size: 0.9rem;
        color: var(--text-color);
    }

    .receipt-note {
        margin-top: 1.5rem;
        padding: 1rem;
        background: #fef3e2;
        border-left: 4px solid var(--first-color);
        border-radius: 0.5rem;
        color: var(--text-color);
        font-size: 0.9rem;
        line-height: 1.6;
    }

    .success-icon {
        font-size: 4rem;
        color: #28a745;
        margin-bottom: 1rem;
        animation: scaleIn 0.5s ease;
    }

    @keyframes scaleIn {
        from { transform: scale(0); }
        to { transform: scale(1); }
    }

    .buttons {
        display: flex;
        gap: 1rem;
        margin-top: 2rem;
    }

    .btn {
        flex: 1;
        padding: 1rem;
        border: none;
        border-radius: 0.5rem;
        font-size: 1rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        text-decoration: none;
    }

    .btn-primary {
        background: var(--first-color);
        color: white;
    }

    .btn-primary:hover {
        background: var(--first-color-alt);
        transform: translateY(-2px);
    }

    .btn-secondary {
        background: #e9ecef;
        color: var(--title-color);
    }

    .btn-secondary:hover {
        background: #dee2e6;
    }

    .btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .empty-state {
        text-align: center;
        padding: 3rem;
        color: var(--text-color);
    }

    .empty-state i {
        font-size: 3rem;
        color: var(--first-color);
        margin-bottom: 1rem;
    }

    @media print {
        body {
            background: white;
        }
        .btn, .message, .header {
            display: none !important;
        }
        .receipt {
            box-shadow: none;
            max-width: 100%;
            margin: 0;
            padding: 0;
        }
        .container {
            margin: 0;
            padding: 0;
        }
    }
</style>
</head>
<body>

<div class="container">
    <div class="header">
        <h2><i class="ri-shopping-bag-2-line"></i> Checkout StarCoffee</h2>
        <?php if (!$is_guest): ?>
            <div class="member-badge">
                <i class="ri-vip-crown-line"></i> Member
                <span class="discount-badge">DISKON 10%</span>
            </div>
        <?php else: ?>
            <p style="color: var(--text-color); margin-top: 0.5rem;">
                <i class="ri-info-line"></i> 
                <a href="login.php" style="color: var(--first-color); text-decoration: none; font-weight: 600;">Login sekarang</a> 
                untuk mendapatkan diskon 10%
            </p>
        <?php endif; ?>
    </div>

    <?php if($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <!-- STEP 1: ADDRESS & SUMMARY -->
    <?php if($step === '1'): ?>
        <?php if(!empty($items)): ?>
        <form method="POST" action="checkout.php">
            <div class="checkout-grid">
                <!-- Address Selection / Input -->
                <div class="card">
                    <h3><i class="ri-map-pin-line"></i> <?php echo $is_guest ? 'Alamat Pengiriman' : 'Pilih Alamat'; ?></h3>

                    <?php if (!$is_guest && !empty($addresses)): ?>
                        <!-- Member: Select from saved addresses -->
                        <div>
                            <?php foreach($addresses as $i => $addr): ?>
                            <div class="address-group">
                                <input 
                                    type="radio" 
                                    name="address_id" 
                                    value="<?php echo $addr['id']; ?>" 
                                    id="addr_<?php echo $addr['id']; ?>"
                                    class="address-radio"
                                    <?php echo ($i === 0) ? 'checked' : ''; ?>
                                >
                                <label for="addr_<?php echo $addr['id']; ?>" class="address-label">
                                    <div class="address-name">
                                        <i class="ri-user-3-line"></i> <?php echo htmlspecialchars($addr['recipient_name']); ?>
                                    </div>
                                    <div class="address-detail">
                                        <i class="ri-home-2-line"></i> <?php echo htmlspecialchars($addr['street_address']); ?><br>
                                        <i class="ri-map-pin-2-line"></i> <?php echo htmlspecialchars($addr['city']); ?> - <?php echo htmlspecialchars($addr['postal_code']); ?>
                                    </div>
                                    <div class="address-phone">
                                        <i class="ri-phone-line"></i> <?php echo htmlspecialchars($addr['phone']); ?>
                                    </div>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php elseif (!$is_guest): ?>
                        <!-- Member but no saved address -->
                        <div class="empty-state">
                            <i class="ri-map-pin-line"></i>
                            <p>Belum ada alamat tersimpan</p>
                            <a href="profil.php" class="btn btn-primary" style="max-width: 200px; margin: 1rem auto;">
                                <i class="ri-add-line"></i> Tambah Alamat
                            </a>
                        </div>
                    <?php else: ?>
                        <!-- Guest: Manual address input -->
                        <div class="form-group">
                            <label><i class="ri-user-3-line"></i> Nama Penerima</label>
                            <input type="text" name="recipient_name" placeholder="Nama lengkap" required>
                        </div>

                        <div class="form-group">
                            <label><i class="ri-home-2-line"></i> Alamat Rumah</label>
                            <textarea name="street_address" placeholder="Jalan, nomor rumah, RT/RW" required></textarea>
                        </div>

                        <div class="form-group">
                            <label><i class="ri-map-pin-2-line"></i> Kota / Kabupaten</label>
                            <input type="text" name="city" placeholder="Contoh: Jakarta Pusat" required>
                        </div>

                        <div class="form-group">
                            <label><i class="ri-map-pin-2-line"></i> Kode Pos</label>
                            <input type="text" name="postal_code" placeholder="Contoh: 12345" required>
                        </div>

                        <div class="form-group">
                            <label><i class="ri-phone-line"></i> Nomor Telepon</label>
                            <input type="tel" name="phone" placeholder="Contoh: 08123456789" required>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Order Summary -->
                <div class="card">
                    <h3><i class="ri-file-list-line"></i> Ringkasan Pesanan</h3>

                    <div class="order-summary">
                        <?php foreach($items as $item): ?>
                        <div class="summary-item">
                            <img src="<?php echo htmlspecialchars($item['image']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>" class="product-img">
                            <div class="product-info">
                                <div class="product-name"><?php echo htmlspecialchars($item['name']); ?></div>
                                <div class="product-qty"><?php echo $item['qty']; ?> x Rp <?php echo number_format($item['price'], 0, ',', '.'); ?></div>
                            </div>
                            <div class="summary-amount">Rp <?php echo number_format($item['price'] * $item['qty'], 0, ',', '.'); ?></div>
                        </div>
                        <?php endforeach; ?>

                        <div class="price-row">
                            <span>Subtotal</span>
                            <span>Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></span>
                        </div>

                        <?php if ($discount > 0): ?>
                        <div class="price-row discount">
                            <span><i class="ri-gift-line"></i> Diskon Member (10%)</span>
                            <span>- Rp <?php echo number_format($discount, 0, ',', '.'); ?></span>
                        </div>
                        <?php endif; ?>

                        <div class="price-row total">
                            <span>Total Pembayaran</span>
                            <span>Rp <?php echo number_format($total_amount, 0, ',', '.'); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="buttons">
                <a href="cart.php" class="btn btn-secondary">
                    <i class="ri-arrow-left-line"></i> Kembali ke Keranjang
                </a>
                <button type="submit" name="checkout" class="btn btn-primary" <?php echo ((!$is_guest && empty($addresses)) ? 'disabled' : ''); ?>>
                    Lanjut ke Pembayaran <i class="ri-arrow-right-line"></i>
                </button>
            </div>
        </form>
        <?php else: ?>
        <div class="card">
            <div class="empty-state">
                <i class="ri-shopping-cart-line"></i>
                <h3>Keranjang Anda Kosong</h3>
                <p>Tambahkan produk terlebih dahulu sebelum checkout</p>
                <a href="index.php#products" class="btn btn-primary" style="max-width: 200px; margin: 1rem auto;">
                    <i class="ri-shopping-bag-line"></i> Belanja Sekarang
                </a>
            </div>
        </div>
        <?php endif; ?>
    <?php endif; ?>

    <!-- STEP 2: PAYMENT METHOD -->
    <?php if($step === '2' && $order): ?>
        <div class="card">
            <h3><i class="ri-bank-card-line"></i> Pilih Metode Pembayaran</h3>

            <form method="POST" action="checkout.php">
                <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                
                <div class="payment-methods">
                    <div>
                        <input type="radio" name="payment_method" value="cod" id="cod" class="payment-radio" checked>
                        <label for="cod" class="payment-label">
                            <div class="payment-icon">
                                <i class="ri-hand-coin-line"></i>
                            </div>
                            <div class="payment-name">Cash on Delivery</div>
                            <div class="payment-desc">Bayar saat barang sampai</div>
                        </label>
                    </div>

                    <div>
                        <input type="radio" name="payment_method" value="ewallet" id="ewallet" class="payment-radio">
                        <label for="ewallet" class="payment-label">
                            <div class="payment-icon">
                                <i class="ri-wallet-3-line"></i>
                            </div>
                            <div class="payment-name">E-Wallet / Transfer</div>
                            <div class="payment-desc">OVO, GoPay, Dana, Bank</div>
                        </label>
                    </div>
                </div>

                <div class="buttons">
                    <a href="checkout.php?step=1" class="btn btn-secondary">
                        <i class="ri-arrow-left-line"></i> Kembali
                    </a>
                    <button type="submit" name="select_payment" class="btn btn-primary">
                        Konfirmasi Pembayaran <i class="ri-check-line"></i>
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- STEP 2B: UPLOAD PAYMENT PROOF -->
    <?php if($step === '2b' && $order): ?>
        <div class="upload-section">
            <h3 style="text-align: center; margin-bottom: 1.5rem; color: var(--title-color);">
                <i class="ri-upload-cloud-line"></i> Upload Bukti Pembayaran
            </h3>

            <div style="background: #f9f9f9; padding: 1rem; border-radius: 0.5rem; margin-bottom: 1.5rem;">
                <p style="margin-bottom: 0.5rem; font-weight: 600; color: var(--title-color);">
                    <i class="ri-information-line"></i> Informasi Transfer:
                </p>
                <p style="font-size: 0.9rem; color: var(--text-color); line-height: 1.6;">
                    <strong>Bank BCA:</strong> 1234567890 a.n. StarCoffee<br>
                    <strong>OVO/GoPay/Dana:</strong> 081234567890<br>
                    <strong>Total:</strong> Rp <?php echo number_format($order['total_amount'], 0, ',', '.'); ?>
                </p>
            </div>

            <form method="POST" action="checkout.php" enctype="multipart/form-data" id="uploadForm">
                <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                
                <label for="proof_input" class="upload-area" id="uploadArea">
                    <i class="ri-image-add-line"></i>
                    <p>Klik untuk upload bukti transfer</p>
                    <small style="color: #999;">Format: JPG, PNG, atau PDF (Max 5MB)</small>
                </label>
                
                <input type="file" name="payment_proof" id="proof_input" accept=".jpg,.jpeg,.png,.pdf" required>
                <div id="fileName" class="file-name"></div>

                <div class="buttons">
                    <a href="checkout.php?step=2&order_id=<?php echo $order['id']; ?>" class="btn btn-secondary">
                        <i class="ri-arrow-left-line"></i> Kembali
                    </a>
                    <button type="submit" name="upload_proof" class="btn btn-primary" id="submitBtn" disabled>
                        <i class="ri-check-line"></i> Kirim Bukti Pembayaran
                    </button>
                </div>
            </form>
        </div>

        <script>
        const fileInput = document.getElementById('proof_input');
        const uploadArea = document.getElementById('uploadArea');
        const fileName = document.getElementById('fileName');
        const submitBtn = document.getElementById('submitBtn');

        uploadArea.addEventListener('click', () => fileInput.click());

        fileInput.addEventListener('change', function() {
            if (this.files.length > 0) {
                const file = this.files[0];
                fileName.textContent = '📎 ' + file.name;
                submitBtn.disabled = false;
            }
        });
        </script>
    <?php endif; ?>

    <!-- STEP 3: ORDER CONFIRMATION -->
    <?php if($step === '3' && $order && $address): ?>
        <div class="receipt">
            <div style="text-align: center;">
                <i class="ri-checkbox-circle-line success-icon"></i>
            </div>

            <div class="receipt-header">
                <div class="receipt-title">✓ Pesanan Berhasil!</div>
                <div class="receipt-subtitle">Terima kasih telah berbelanja di StarCoffee</div>
            </div>

            <div class="receipt-row">
                <label>Order ID:</label>
                <span>#<?php echo str_pad($order['id'], 6, '0', STR_PAD_LEFT); ?></span>
            </div>

            <div class="receipt-row">
                <label>Tanggal:</label>
                <span><?php echo date('d F Y, H:i', strtotime($order['created_at'])); ?></span>
            </div>

            <div class="receipt-row">
                <label>Status:</label>
                <span style="color: #28a745; font-weight: 600;">
                    <?php echo $order['status'] === 'paid' ? '✓ Paid' : 'Pending'; ?>
                </span>
            </div>

            <div class="receipt-row">
                <label>Metode Pembayaran:</label>
                <span>
                    <?php 
                    $method = $_SESSION['payment_method'] ?? 'cod';
                    echo $method === 'cod' ? 'Cash on Delivery' : 'E-Wallet / Transfer'; 
                    ?>
                </span>
            </div>

            <h4 style="margin-top: 1.5rem; margin-bottom: 0.5rem; color: var(--title-color);">
                <i class="ri-map-pin-line"></i> Alamat Pengiriman:
            </h4>
            <div style="background: #f9f9f9; padding: 1rem; border-radius: 0.5rem; color: var(--text-color); font-size: 0.9rem; line-height: 1.6;">
                <strong><?php echo htmlspecialchars($address['recipient_name']); ?></strong><br>
                <?php echo htmlspecialchars($address['street_address']); ?><br>
                <?php echo htmlspecialchars($address['city']); ?> - <?php echo htmlspecialchars($address['postal_code']); ?><br>
                <i class="ri-phone-line"></i> <?php echo htmlspecialchars($address['phone']); ?>
            </div>

            <div class="receipt-items">
                <h4 style="margin-bottom: 1rem; color: var(--title-color);">
                    <i class="ri-shopping-bag-line"></i> Item Pesanan:
                </h4>
                <?php foreach($order_items as $item): ?>
                <div class="receipt-item">
                    <span><?php echo htmlspecialchars($item['name']); ?> (x<?php echo $item['quantity']; ?>)</span>
                    <span>Rp <?php echo number_format($item['unit_price'] * $item['quantity'], 0, ',', '.'); ?></span>
                </div>
                <?php endforeach; ?>
            </div>

            <?php
            // Hitung ulang untuk receipt
            $receipt_subtotal = 0;
            foreach($order_items as $item) {
                $receipt_subtotal += ($item['unit_price'] * $item['quantity']);
            }
            $receipt_discount = 0;
            if (!$is_guest) {
                $receipt_discount = ($receipt_subtotal * 10) / 100;
            }
            ?>

            <div class="receipt-row">
                <label>Subtotal:</label>
                <span>Rp <?php echo number_format($receipt_subtotal, 0, ',', '.'); ?></span>
            </div>

            <?php if ($receipt_discount > 0): ?>
            <div class="receipt-row" style="color: #28a745;">
                <label>Diskon Member (10%):</label>
                <span>- Rp <?php echo number_format($receipt_discount, 0, ',', '.'); ?></span>
            </div>
            <?php endif; ?>

            <div class="receipt-row total">
                <label>Total Pembayaran:</label>
                <span>Rp <?php echo number_format($order['total_amount'], 0, ',', '.'); ?></span>
            </div>

            <div class="receipt-note">
                <strong><i class="ri-information-line"></i> Catatan:</strong><br>
                <?php if($method === 'cod'): ?>
                Pesanan Anda akan diproses dan dikirim dalam 1-3 hari kerja. Pembayaran dilakukan saat barang sampai ke alamat tujuan.
                <?php else: ?>
                Pesanan Anda akan segera diproses setelah kami memverifikasi pembayaran Anda. Estimasi pengiriman 1-3 hari kerja.
                <?php endif; ?>
            </div>

            <div class="buttons">
                <button onclick="window.print()" class="btn btn-secondary">
                    <i class="ri-printer-line"></i> Cetak Invoice
                </button>
                <a href="index.php" class="btn btn-primary">
                    <i class="ri-home-line"></i> Kembali ke Beranda
                </a>
            </div>
        </div>

        <script>
        // Clear cart after successful order
        <?php
        if ($cart) {
            $clear_stmt = $pdo->prepare("DELETE FROM cart_items WHERE cart_id = ?");
            $clear_stmt->execute([$cart['id']]);
        }
        ?>
        </script>
    <?php endif; ?>

</div>

</body>
</html>