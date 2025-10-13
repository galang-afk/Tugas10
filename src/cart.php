<?php
session_start();

// Enable error reporting untuk debugging
ini_set('display_errors', 1);
error_reporting(E_ALL);

require 'db.php';

// Cek apakah user login atau guest
$user_id = $_SESSION['user_id'] ?? null;
$is_guest = ($user_id === null);

// Untuk guest, gunakan user_id = 0
if ($is_guest) {
    $user_id = 0;
}

// Ambil cart aktif
$cart = null;

// Untuk guest, coba ambil dari session terlebih dahulu
if ($is_guest && isset($_SESSION['guest_cart_id'])) {
    $stmt = $pdo->prepare("SELECT * FROM carts WHERE id = ? AND user_id = 0 AND STATUS = 'active'");
    $stmt->execute([$_SESSION['guest_cart_id']]);
    $cart = $stmt->fetch();
}

// Jika tidak ada di session atau user login, cari berdasarkan user_id
if (!$cart) {
    $stmt = $pdo->prepare("SELECT * FROM carts WHERE user_id = ? AND STATUS = 'active' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$user_id]);
    $cart = $stmt->fetch();
    
    // Update session untuk guest
    if ($cart && $is_guest) {
        $_SESSION['guest_cart_id'] = $cart['id'];
    }
}

$items = [];
if ($cart) {
    $stmt = $pdo->prepare("
        SELECT ci.id, ci.qty, ci.price, p.name, p.image 
        FROM cart_items ci 
        JOIN products p ON ci.product_id = p.id 
        WHERE ci.cart_id = ?
    ");
    $stmt->execute([$cart['id']]);
    $items = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
   <meta charset="UTF-8">
   <meta name="viewport" content="width=device-width, initial-scale=1.0">
   <title>Your Cart - StarCoffee</title>
   <link rel="stylesheet" href="assets/css/styles.css">
   <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css">
   <style>
      body {
         background: #f5f5f5;
         font-family: var(--body-font);
         padding: 2rem 0;
      }

      .cart-container {
         max-width: 1000px;
         margin: 0 auto;
         padding: 0 1rem;
      }

      .cart-header {
         text-align: center;
         margin-bottom: 2rem;
      }

      .cart-header h2 {
         color: var(--title-color);
         font-size: 2rem;
         margin-bottom: 0.5rem;
      }

      .guest-notice {
         background: #fff3cd;
         border: 2px solid #ffc107;
         border-radius: 0.8rem;
         padding: 1rem;
         margin-bottom: 2rem;
         text-align: center;
         color: #856404;
      }

      .guest-notice i {
         font-size: 1.5rem;
         margin-bottom: 0.5rem;
         display: block;
      }

      .guest-notice a {
         color: var(--first-color);
         text-decoration: none;
         font-weight: 600;
      }

      .cart-table {
         width: 100%;
         border-collapse: collapse;
         margin-top: 2rem;
         background: white;
         border-radius: 12px;
         overflow: hidden;
         box-shadow: 0 2px 10px rgba(0,0,0,0.1);
      }

      .cart-table th {
         background: var(--first-color);
         color: white;
         padding: 1.2rem;
         text-align: left;
         font-size: 0.95rem;
         font-weight: 600;
      }

      .cart-table td {
         padding: 1.2rem;
         border-bottom: 1px solid #eee;
         vertical-align: middle;
         color: var(--text-color);
      }

      .cart-table tr:last-child td {
         border-bottom: none;
      }

      .cart-table img {
         width: 80px;
         height: 80px;
         object-fit: contain;
         background: #f9f9f9;
         padding: 5px;
         border-radius: 8px;
         border: 1px solid #eee;
      }

      .cart-qty input {
         width: 70px;
         text-align: center;
         padding: 0.5rem;
         border: 2px solid #ddd;
         border-radius: 6px;
         font-size: 1rem;
         font-weight: 600;
      }

      .cart-qty input:focus {
         outline: none;
         border-color: var(--first-color);
      }

      .cart-remove {
         color: #dc3545;
         text-decoration: none;
         font-size: 1.5rem;
         transition: 0.3s;
         display: inline-block;
      }

      .cart-remove:hover {
         color: #c82333;
         transform: scale(1.2);
      }

      .cart-summary {
         background: white;
         padding: 2rem;
         border-radius: 12px;
         margin-top: 2rem;
         box-shadow: 0 2px 10px rgba(0,0,0,0.1);
      }

      .cart-total {
         text-align: right;
         font-size: 1.5rem;
         font-weight: bold;
         color: var(--title-color);
         padding: 1rem 0;
         border-top: 3px solid var(--first-color);
      }

      .cart-actions {
         display: flex;
         justify-content: space-between;
         align-items: center;
         gap: 1rem;
         flex-wrap: wrap;
      }

      .cart-btn {
         background: var(--first-color);
         color: white;
         padding: 1rem 2rem;
         border-radius: 8px;
         text-decoration: none;
         transition: 0.3s;
         font-weight: 600;
         display: inline-flex;
         align-items: center;
         gap: 0.5rem;
         border: none;
         cursor: pointer;
         font-size: 1rem;
      }

      .cart-btn:hover {
         background: var(--first-color-alt);
         transform: translateY(-2px);
         box-shadow: 0 5px 15px rgba(209, 100, 0, 0.3);
      }

      .cart-btn.secondary {
         background: #6c757d;
      }

      .cart-btn.secondary:hover {
         background: #5a6268;
      }

      .cart-btn.danger {
         background: #dc3545;
      }

      .cart-btn.danger:hover {
         background: #c82333;
      }

      .empty-cart {
         text-align: center;
         padding: 4rem 2rem;
         background: white;
         border-radius: 12px;
         box-shadow: 0 2px 10px rgba(0,0,0,0.1);
      }

      .empty-cart i {
         font-size: 5rem;
         color: var(--first-color);
         margin-bottom: 1rem;
         opacity: 0.5;
      }

      .empty-cart h3 {
         color: var(--title-color);
         margin-bottom: 0.5rem;
      }

      .empty-cart p {
         color: var(--text-color);
         margin-bottom: 2rem;
      }

      @media (max-width: 768px) {
         .cart-table {
            font-size: 0.85rem;
         }
         
         .cart-table img {
            width: 60px;
            height: 60px;
         }

         .cart-actions {
            flex-direction: column;
         }

         .cart-btn {
            width: 100%;
            justify-content: center;
         }
      }
   </style>
</head>
<body>
   <div class="cart-container">
      <div class="cart-header">
         <h2><i class="ri-shopping-cart-line"></i> Keranjang Belanja</h2>
      </div>

      <!-- DEBUG INFO (hapus setelah selesai debug) -->
      <?php if (isset($_GET['debug'])): ?>
      <div style="background: #f8f9fa; border: 2px solid #007bff; padding: 1rem; margin-bottom: 1rem; border-radius: 0.5rem; font-family: monospace; font-size: 0.85rem;">
         <strong>🐛 DEBUG INFO:</strong><br>
         User ID: <?= $user_id ?><br>
         Is Guest: <?= $is_guest ? 'YES' : 'NO' ?><br>
         Session User ID: <?= $_SESSION['user_id'] ?? 'Not Set' ?><br>
         Guest Cart ID (Session): <?= $_SESSION['guest_cart_id'] ?? 'Not Set' ?><br>
         Cart Found: <?= $cart ? 'YES (ID: ' . $cart['id'] . ')' : 'NO' ?><br>
         Items Count: <?= count($items) ?><br>
         <br>
         <strong>All Carts for user_id=<?= $user_id ?>:</strong><br>
         <?php
         $debug_stmt = $pdo->prepare("SELECT * FROM carts WHERE user_id = ?");
         $debug_stmt->execute([$user_id]);
         $debug_carts = $debug_stmt->fetchAll();
         if ($debug_carts) {
            foreach ($debug_carts as $dc) {
               echo "Cart #{$dc['id']}: Status={$dc['STATUS']}, Created={$dc['created_at']}<br>";
            }
         } else {
            echo "(No carts found)<br>";
         }
         ?>
         <br>
         <a href="cart.php" style="color: #007bff;">Hide Debug</a>
      </div>
      <?php endif; ?>

      <?php if ($is_guest): ?>
      <div class="guest-notice">
         <i class="ri-information-line"></i>
         <strong>Belanja sebagai Guest</strong><br>
         <a href="login.php">Login sekarang</a> untuk mendapatkan diskon 10% dan kemudahan checkout!
         <?php if (!isset($_GET['debug'])): ?>
         <br><small><a href="cart.php?debug=1" style="color: #666; text-decoration: underline;">Show Debug Info</a></small>
         <?php endif; ?>
      </div>
      <?php endif; ?>

      <?php if (!empty($items)): ?>
      <table class="cart-table">
         <thead>
            <tr>
               <th>Gambar</th>
               <th>Item</th>
               <th>Harga</th>
               <th>Kuantitas</th>
               <th>Sub Total</th>
               <th>Aksi</th>
            </tr>
         </thead>
         <tbody>
            <?php 
            $grand_total = 0;
            foreach ($items as $item): 
               $subtotal = $item['price'] * $item['qty'];
               $grand_total += $subtotal;
            ?>
            <tr>
               <td><img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['name']) ?>"></td>
               <td><strong><?= htmlspecialchars($item['name']) ?></strong></td>
               <td>Rp <?= number_format($item['price'], 0, ',', '.') ?></td>
               <td class="cart-qty">
                  <input type="number" 
                        name="qty[<?= $item['id'] ?>]" 
                        value="<?= $item['qty'] ?>" 
                        min="1"
                        data-item-id="<?= $item['id'] ?>">
               </td>
               <td><strong>Rp <?= number_format($subtotal, 0, ',', '.') ?></strong></td>
               <td>
                  <a href="cart_action.php?action=remove&id=<?= $item['id'] ?>" 
                     class="cart-remove" 
                     onclick="return confirm('Hapus item ini dari keranjang?')">
                     <i class="ri-delete-bin-line"></i>
                  </a>
               </td>
            </tr>
            <?php endforeach; ?>
         </tbody>
      </table>

      <div class="cart-summary">
         <div class="cart-total">
            Total Pesanan: Rp <?= number_format($grand_total, 0, ',', '.') ?>
         </div>

         <div class="cart-actions">
            <div style="display: flex; gap: 1rem;">
               <a href="index.php#products" class="cart-btn secondary">
                  <i class="ri-arrow-left-line"></i> Lanjut Belanja
               </a>
               <a href="cart_action.php?action=clear" 
                  class="cart-btn danger" 
                  onclick="return confirm('Kosongkan semua item di keranjang?')">
                  <i class="ri-delete-bin-line"></i> Kosongkan
               </a>
            </div>
            <a href="checkout.php" class="cart-btn">
               Checkout <i class="ri-arrow-right-line"></i>
            </a>
         </div>
      </div>

      <?php else: ?>
      <div class="empty-cart">
         <i class="ri-shopping-cart-line"></i>
         <h3>Keranjang Anda Kosong</h3>
         <p>Yuk, mulai belanja dan temukan kopi favoritmu!</p>
         <a href="index.php#products" class="cart-btn">
            <i class="ri-shopping-bag-line"></i> Mulai Belanja
         </a>
      </div>
      <?php endif; ?>
   </div>

   <script>
   // Auto update quantity
   document.querySelectorAll('input[type="number"]').forEach(input => {
       input.addEventListener('change', function() {
           const itemId = this.getAttribute('data-item-id');
           const newQty = this.value;
           
           let formData = new FormData();
           formData.append('action', 'update');
           formData.append('qty[' + itemId + ']', newQty);

           fetch('cart_action.php?action=update', {
               method: 'POST',
               body: formData
           }).then(() => {
               location.reload();
           });
       });
   });
   </script>
</body>
</html>