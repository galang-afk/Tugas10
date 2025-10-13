<?php
session_start();

// Enable error reporting untuk debugging
ini_set('display_errors', 1);
error_reporting(E_ALL);

require 'db.php';

// Cek apakah user login atau guest
$user_id = $_SESSION['user_id'] ?? null;
$is_guest = ($user_id === null);

// Untuk guest, gunakan user_id = 0 di database
if ($is_guest) {
    $user_id = 0;
}

$action = $_POST['action'] ?? $_GET['action'] ?? null;
$product_id = (int)($_POST['product_id'] ?? $_GET['product_id'] ?? 0);
$qty = (int)($_POST['qty'] ?? 1);

// === Cari atau buat cart aktif ===
$cart = null;
$cart_id = null;

if ($is_guest && isset($_SESSION['guest_cart_id'])) {
    // Coba ambil cart berdasarkan session
    $stmt = $pdo->prepare("SELECT * FROM carts WHERE id = ? AND user_id = 0 AND STATUS = 'active'");
    $stmt->execute([$_SESSION['guest_cart_id']]);
    $cart = $stmt->fetch();
}

if (!$cart) {
    // Cari cart aktif berdasarkan user_id
    $stmt = $pdo->prepare("SELECT * FROM carts WHERE user_id = ? AND STATUS = 'active' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$user_id]);
    $cart = $stmt->fetch();
}

if (!$cart) {
    // Buat cart baru
    $stmt = $pdo->prepare("INSERT INTO carts (user_id, STATUS, created_at) VALUES (?, 'active', NOW())");
    $stmt->execute([$user_id]);
    $cart_id = $pdo->lastInsertId();
    
    // Simpan cart_id di session untuk guest
    if ($is_guest) {
        $_SESSION['guest_cart_id'] = $cart_id;
    }
} else {
    $cart_id = $cart['id'];
    
    // Update session untuk guest
    if ($is_guest) {
        $_SESSION['guest_cart_id'] = $cart_id;
    }
}

// === Eksekusi action ===
switch ($action) {
    case 'add':
        // Cek produk ada
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$product_id]);
        $product = $stmt->fetch();

        if ($product) {
            // Cek sudah ada di cart?
            $stmt = $pdo->prepare("SELECT * FROM cart_items WHERE cart_id = ? AND product_id = ?");
            $stmt->execute([$cart_id, $product_id]);
            $cart_item = $stmt->fetch();

            if ($cart_item) {
                // Update quantity jika sudah ada
                $stmt = $pdo->prepare("UPDATE cart_items SET qty = qty + ? WHERE id = ?");
                $stmt->execute([$qty, $cart_item['id']]);
            } else {
                // Insert item baru
                $stmt = $pdo->prepare("INSERT INTO cart_items (cart_id, product_id, qty, price) VALUES (?, ?, ?, ?)");
                $stmt->execute([$cart_id, $product_id, $qty, $product['price']]);
            }
            
            // Set success message
            $_SESSION['cart_message'] = "✓ Produk berhasil ditambahkan ke keranjang!";
        } else {
            $_SESSION['cart_message'] = "✗ Produk tidak ditemukan!";
        }
        break;

    case 'remove':
        $item_id = (int)($_GET['id'] ?? 0);
        if ($item_id) {
            $stmt = $pdo->prepare("DELETE FROM cart_items WHERE id = ? AND cart_id = ?");
            $stmt->execute([$item_id, $cart_id]);
        }
        break;

    case 'update':
        if (isset($_POST['qty']) && is_array($_POST['qty'])) {
            foreach ($_POST['qty'] as $item_id => $newQty) {
                $newQty = (int)$newQty;
                if ($newQty > 0) {
                    $stmt = $pdo->prepare("UPDATE cart_items SET qty = ? WHERE id = ? AND cart_id = ?");
                    $stmt->execute([$newQty, $item_id, $cart_id]);
                } else {
                    $stmt = $pdo->prepare("DELETE FROM cart_items WHERE id = ? AND cart_id = ?");
                    $stmt->execute([$item_id, $cart_id]);
                }
            }
        }
        break;

    case 'clear':
        $stmt = $pdo->prepare("DELETE FROM cart_items WHERE cart_id = ?");
        $stmt->execute([$cart_id]);
        break;
}

// Redirect sesuai action
if ($action === 'remove' || $action === 'update' || $action === 'clear') {
    header("Location: cart.php");
} else {
    header("Location: index.php#products");
}
exit;