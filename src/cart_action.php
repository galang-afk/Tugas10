<?php
session_start();
require 'db.php'; // koneksi PDO

$user_id = $_SESSION['user_id'] ?? 1; // sementara anggap user_id=1
$action  = $_POST['action'] ?? $_GET['action'] ?? null;
$product_id = (int)($_POST['product_id'] ?? $_GET['product_id'] ?? 0);
$qty        = (int)($_POST['qty'] ?? 1);

// --- cari atau buat cart aktif ---
$stmt = $pdo->prepare("SELECT * FROM carts WHERE user_id = ? ORDER BY id DESC LIMIT 1");
$stmt->execute([$user_id]);
$cart = $stmt->fetch();

if (!$cart) {
    $stmt = $pdo->prepare("INSERT INTO carts (user_id, created_at) VALUES (?, NOW())");
    $stmt->execute([$user_id]);
    $cart_id = $pdo->lastInsertId();
} else {
    $cart_id = $cart['id'];
}

// --- eksekusi action ---
switch ($action) {
    case 'add':
        // cek produk ada
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$product_id]);
        $product = $stmt->fetch();

        if ($product) {
            // cek sudah ada di cart?
            $stmt = $pdo->prepare("SELECT * FROM cart_items WHERE cart_id = ? AND product_id = ?");
            $stmt->execute([$cart_id, $product_id]);
            $cart_item = $stmt->fetch();

            if ($cart_item) {
                $stmt = $pdo->prepare("UPDATE cart_items SET qty = qty + ? WHERE id = ?");
                $stmt->execute([$qty, $cart_item['id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO cart_items (cart_id, product_id, qty, price) VALUES (?, ?, ?, ?)");
                $stmt->execute([$cart_id, $product_id, $qty, $product['price']]);

            }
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

if ($action === 'remove' || $action === 'update' || $action === 'clear') {
    header("Location: cart.php");
} else {
    header("Location: index.php#products");
}
exit;
