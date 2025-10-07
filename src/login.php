<?php
session_start();
require 'db.php';

// Jika user sudah login, redirect ke index
if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_input = trim($_POST['login'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($login_input && $password) {
        // Ambil user berdasarkan email atau username
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? OR name = ?");
        $stmt->execute([$login_input, $login_input]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Login berhasil → regenerate session
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['name'];

            // Redirect ke index.php setelah login
            header('Location: index.php');
            exit;
        } else {
            $message = "Email/Username atau password salah.";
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
<title>Login - StarCoffee</title>
<link rel="stylesheet" href="assets/css/styles.css">
<style>
.login-container {
    max-width: 400px;
    margin: 5rem auto;
    padding: 2rem;
    background-color: var(--body-white-color);
    border-radius: 1rem;
    box-shadow: 0 0 10px rgba(0,0,0,0.1);
    font-family: var(--body-font);
}
.login-container h2 {
    text-align: center;
    margin-bottom: 1.5rem;
    color: var(--title-color);
}
.login-container form {
    display: flex;
    flex-direction: column;
}
.login-container input {
    padding: 0.75rem 1rem;
    margin-bottom: 1rem;
    border: 1px solid #ccc;
    border-radius: 0.5rem;
    font-size: var(--normal-font-size);
}
.login-container button {
    padding: 0.75rem;
    background-color: var(--first-color);
    color: var(--body-white-color);
    border: none;
    border-radius: 0.5rem;
    font-weight: var(--font-medium);
    cursor: pointer;
    transition: 0.3s;
}
.login-container button:hover {
    background-color: var(--first-color-alt);
}
.login-message {
    color: red;
    text-align: center;
    margin-bottom: 1rem;
}
.login-link {
    text-align: center;
    margin-top: 1rem;
    font-size: 0.9rem;
    color: var(--text-color);
}
.login-link a {
    color: var(--first-color);
    text-decoration: none;
}
</style>
</head>
<body>
<div class="login-container">
    <h2>Login</h2>

    <?php if($message): ?>
        <p class="login-message"><?= htmlspecialchars($message) ?></p>
    <?php endif; ?>

    <form method="post" action="">
        <input type="text" name="login" placeholder="Email atau Username" required>
        <input type="password" name="password" placeholder="Password" required>
        <button type="submit">Login</button>
    </form>

    <div class="login-link">
        Belum punya akun? <a href="register.php">Sign Up</a>
    </div>
</div>
</body>
</html>
