<?php
session_start();
require 'db.php';

$user_id = $_SESSION['user_id'] ?? 1;

$stmt = $pdo->prepare("SELECT * FROM carts WHERE user_id = ? ORDER BY id DESC LIMIT 1");
$stmt->execute([$user_id]);
$cart = $stmt->fetch();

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
   <title>Your Cart</title>
   <link rel="stylesheet" href="assets/css/styles.css">
   <style>
      .cart-table {
         width: 100%;
         border-collapse: collapse;
         margin-top: 2rem;
         font-family: var(--body-font);
         background: var(--body-white-color);
         border-radius: 12px;
         overflow: hidden;
      }
      .cart-table th {
         background: var(--first-color);
         color: var(--white-color);
         padding: 1rem;
         text-align: left;
         font-size: var(--normal-font-size);
      }
      .cart-table td {
         padding: 1rem;
         border-bottom: 1px solid #eee;
         vertical-align: middle;
         color: var(--text-color);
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
         width: 60px;
         text-align: center;
         padding: .3rem;
         border: 1px solid #ccc;
         border-radius: 6px;
      }
      .cart-remove {
         color: red;
         text-decoration: none;
         font-size: 1.2rem;
      }
      .cart-total {
         text-align: right;
         margin-top: 1.5rem;
         font-size: var(--h2-font-size);
         font-weight: bold;
         color: var(--title-color);
      }
      .cart-actions {
         margin-top: 1.5rem;
         display: flex;
         justify-content: space-between;
         align-items: center;
      }
      .cart-btn {
         background: var(--first-color);
         color: var(--white-color);
         padding: .7rem 1.5rem;
         border-radius: 8px;
         text-decoration: none;
         transition: 0.3s;
         font-weight: 500;
      }
      .cart-btn:hover {
         background: var(--first-color-alt);
      }
   </style>
</head>
<body>
   <section class="section" id="cart">
      <h2 class="section__title">Keranjang Belanja</h2>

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
            if (!empty($items)):
               foreach ($items as $item): 
                  $subtotal = $item['price'] * $item['qty'];
                  $grand_total += $subtotal;
            ?>
            <tr>
               <td><img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['name']) ?>"></td>
               <td><?= htmlspecialchars($item['name']) ?></td>
               <td>Rp <?= number_format($item['price'], 0, ',', '.') ?></td>
               <td class="cart-qty">
                  <input type="number" 
                        name="qty[<?= $item['id'] ?>]" 
                        value="<?= $item['qty'] ?>" 
                        min="1">
               </td>
               <td>Rp <?= number_format($subtotal, 0, ',', '.') ?></td>
               <td>
                  <a href="cart_action.php?action=remove&id=<?= $item['id'] ?>" class="cart-remove">✖</a>
               </td>
            </tr>
            <?php endforeach; ?>
            <?php else: ?>
            <tr>
               <td colspan="6" style="text-align:center; padding:1rem;">
                  Keranjang Anda kosong.
               </td>
            </tr>
            <?php endif; ?>
         </tbody>
      </table>

      <?php if (!empty($items)): ?>
         <div class="cart-total">
            Jumlah Pesanan Akhir: Rp <?= number_format($grand_total, 0, ',', '.') ?>
         </div>

         <div class="cart-actions">
            <a href="cart_action.php?action=clear" class="cart-btn">Kosongkan</a>
            <a href="checkout.php" class="cart-btn">Checkout</a>
         </div>
      <?php endif; ?>

      <!-- Tombol kembali selalu ada -->
      <div style="margin-top: 1rem; text-align:center;">
         <a href="index.php#products" class="cart-btn">← Kembali Belanja</a>
      </div>
   </section>

   <script>
   document.querySelectorAll('input[type="number"]').forEach(input => {
       input.addEventListener('change', function() {
           let formData = new FormData();
           formData.append('action', 'update');
           formData.append('qty['+this.name.match(/\d+/)[0]+']', this.value);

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
