<?php
session_start();
require 'db.php';

// Cek login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$message = '';
$edit_id = $_GET['edit_id'] ?? null;

// === Hapus alamat ===
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    $del = $pdo->prepare("DELETE FROM addresses WHERE id = ? AND user_id = ?");
    $del->execute([$delete_id, $user_id]);
    $message = "Alamat berhasil dihapus!";
    header("Location: profile.php"); // reload halaman supaya update tabel
    exit;
}

// === Tambah / Update alamat ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $recipient_name = trim($_POST['recipient_name']);
    $street_address = trim($_POST['street_address']);
    $city = trim($_POST['city']);
    $postal_code = trim($_POST['postal_code']);
    $phone = trim($_POST['phone']);
    $action = $_POST['action'] ?? '';

    if ($recipient_name && $street_address && $city && $postal_code && $phone) {
        if ($action === 'update' && isset($_POST['id'])) {
            // Update alamat tertentu
            $id = $_POST['id'];
            $update = $pdo->prepare("UPDATE addresses 
                SET recipient_name = ?, street_address = ?, city = ?, postal_code = ?, phone = ? 
                WHERE id = ? AND user_id = ?");
            $update->execute([$recipient_name, $street_address, $city, $postal_code, $phone, $id, $user_id]);
            $message = "Alamat berhasil diperbarui!";
        } elseif ($action === 'add') {
            // Tambah alamat baru
            $insert = $pdo->prepare("INSERT INTO addresses 
                (user_id, recipient_name, street_address, city, postal_code, phone) 
                VALUES (?, ?, ?, ?, ?, ?)");
            $insert->execute([$user_id, $recipient_name, $street_address, $city, $postal_code, $phone]);
            $message = "Alamat baru berhasil ditambahkan!";
        }
    } else {
        $message = "Semua kolom harus diisi!";
    }
}

// Ambil semua alamat user
$stmt = $pdo->prepare("SELECT * FROM addresses WHERE user_id = ?");
$stmt->execute([$user_id]);
$addresses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Jika edit_id ada, ambil data untuk form edit
$edit_address = null;
if ($edit_id) {
    $stmt2 = $pdo->prepare("SELECT * FROM addresses WHERE id = ? AND user_id = ?");
    $stmt2->execute([$edit_id, $user_id]);
    $edit_address = $stmt2->fetch(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Profil Saya - StarCoffee</title>
<link rel="stylesheet" href="assets/css/styles.css">
<style>
.profile-container {
    max-width: 900px;
    margin: 5rem auto;
    padding: 2rem;
    background: var(--body-white-color);
    border-radius: 1rem;
    box-shadow: 0 0 10px rgba(0,0,0,0.1);
    font-family: var(--body-font);
}
h2, h3 { text-align: center; color: var(--title-color); margin-bottom: 1rem; }
.profile-message { text-align: center; color: green; margin-bottom: 1rem; }
table { width: 100%; border-collapse: collapse; margin-bottom: 2rem; }
table, th, td { border: 1px solid #ddd; }
th, td { padding: 0.75rem; text-align: left; }
th { background-color: var(--first-color); color: white; }
form input { width: 100%; padding: 0.6rem; margin-bottom: 1rem; border: 1px solid #ccc; border-radius: 0.5rem; }
button { padding: 0.5rem 1rem; border: none; border-radius: 0.5rem; background: var(--first-color); color: white; font-weight: var(--font-medium); cursor: pointer; transition:0.3s; }
button:hover { background: var(--first-color-alt); }
.back-link { text-align: center; margin-top: 1rem; }
.back-link a { color: var(--first-color); text-decoration: none; }
.action-link { margin-right: 0.5rem; text-decoration: none; cursor: pointer; color: var(--text-color); }
.action-link:hover { text-decoration: underline; }
</style>
</head>
<body>

<div class="profile-container">
    <h2>Profil & Alamat Pengiriman</h2>

    <?php if($message): ?>
        <p class="profile-message"><?= htmlspecialchars($message) ?></p>
    <?php endif; ?>

    <?php if($addresses): ?>
        <table>
            <thead>
                <tr>
                    <th>Atas Nama</th>
                    <th>Alamat Rumah</th>
                    <th>Kota</th>
                    <th>Kode Pos</th>
                    <th>No. Telepon</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($addresses as $addr): ?>
                <tr>
                    <td><?= htmlspecialchars($addr['recipient_name']) ?></td>
                    <td><?= htmlspecialchars($addr['street_address']) ?></td>
                    <td><?= htmlspecialchars($addr['city']) ?></td>
                    <td><?= htmlspecialchars($addr['postal_code']) ?></td>
                    <td><?= htmlspecialchars($addr['phone']) ?></td>
                    <td>
                        <a href="?edit_id=<?= $addr['id'] ?>" class="action-link">Edit</a>
                        <a href="?delete_id=<?= $addr['id'] ?>" class="action-link" onclick="return confirm('Yakin ingin menghapus alamat ini?')">Delete</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p style="text-align:center;">Belum ada alamat tersimpan.</p>
    <?php endif; ?>

    <?php if($edit_address): ?>
        <h3>Edit Alamat</h3>
        <form method="post" action="">
            <input type="hidden" name="id" value="<?= $edit_address['id'] ?>">
            <input type="text" name="recipient_name" placeholder="Atas Nama" value="<?= htmlspecialchars($edit_address['recipient_name']) ?>" required>
            <input type="text" name="street_address" placeholder="Alamat Rumah" value="<?= htmlspecialchars($edit_address['street_address']) ?>" required>
            <input type="text" name="city" placeholder="Kota" value="<?= htmlspecialchars($edit_address['city']) ?>" required>
            <input type="text" name="postal_code" placeholder="Kode Pos" value="<?= htmlspecialchars($edit_address['postal_code']) ?>" required>
            <input type="text" name="phone" placeholder="No. Telepon" value="<?= htmlspecialchars($edit_address['phone']) ?>" required>
            <button type="submit" name="action" value="update">Perbarui Alamat</button>
        </form>
    <?php endif; ?>

    <h3>Tambah Alamat Baru</h3>
    <form method="post" action="">
        <input type="text" name="recipient_name" placeholder="Atas Nama" required>
        <input type="text" name="street_address" placeholder="Alamat Rumah" required>
        <input type="text" name="city" placeholder="Kota" required>
        <input type="text" name="postal_code" placeholder="Kode Pos" required>
        <input type="text" name="phone" placeholder="No. Telepon" required>
        <button type="submit" name="action" value="add">Tambah Alamat</button>
    </form>

    <div class="back-link">
        <a href="index.php">← Kembali ke Beranda</a>
    </div>
</div>

</body>
</html>
