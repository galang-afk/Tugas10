<?php
session_start();
require 'db.php';

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');

    if ($name && $email && $password && $confirm_password) {
        if ($password !== $confirm_password) {
            $message = "Password dan konfirmasi password tidak cocok.";
        } else {
            // Cek email sudah ada atau belum
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $existing_user = $stmt->fetch();

            if ($existing_user) {
                $message = "Email sudah terdaftar, gunakan email lain.";
            } else {
                // Hash password
                $password_hash = password_hash($password, PASSWORD_DEFAULT);

                // Insert user baru
                $stmt = $pdo->prepare("INSERT INTO users (name, email, password) VALUES (?, ?, ?)");
                $stmt->execute([$name, $email, $password_hash]);

                // Redirect ke login
                header('Location: login.php');
                exit;
            }
        }
    } else {
        $message = "Isi semua kolom!";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign Up - StarCoffee</title>
<link rel="stylesheet" href="assets/css/styles.css">
<style>
.register-container {
    max-width: 400px;
    margin: 5rem auto;
    padding: 2rem;
    background-color: var(--body-white-color);
    border-radius: 1rem;
    box-shadow: 0 0 10px rgba(0,0,0,0.1);
    font-family: var(--body-font);
}
.register-container h2 {
    text-align: center;
    margin-bottom: 1.5rem;
    color: var(--title-color);
}
.register-container form {
    display: flex;
    flex-direction: column;
}
.register-container input {
    padding: 0.75rem 1rem;
    margin-bottom: 1rem;
    border: 1px solid #ccc;
    border-radius: 0.5rem;
    font-size: var(--normal-font-size);
}
.register-container button {
    padding: 0.75rem;
    background-color: var(--first-color);
    color: var(--body-white-color);
    border: none;
    border-radius: 0.5rem;
    font-weight: var(--font-medium);
    cursor: pointer;
    transition: 0.3s;
}
.register-container button:hover {
    background-color: var(--first-color-alt);
}
.register-message {
    color: red;
    text-align: center;
    margin-bottom: 1rem;
}
.register-link {
    text-align: center;
    margin-top: 1rem;
    font-size: 0.9rem;
    color: var(--text-color);
}
.register-link a {
    color: var(--first-color);
    text-decoration: none;
}
</style>
</head>
<body>
<div class="register-container">
    <h2>Sign Up</h2>
    <?php if($message): ?>
        <p class="register-message"><?= htmlspecialchars($message) ?></p>
    <?php endif; ?>
    <form method="post" action="">
        <input type="text" name="name" placeholder="Full Name" required>
        <input type="email" name="email" placeholder="Email" required>
        <input type="password" name="password" placeholder="Password" required>
        <input type="password" name="confirm_password" placeholder="Confirm Password" required>
        <button type="submit">Sign Up</button>
    </form>
    <div class="register-link">
        Sudah punya akun? <a href="login.php">Login</a>
    </div>
</div>
</body>
</html>
