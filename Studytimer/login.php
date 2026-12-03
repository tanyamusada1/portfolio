<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
startAppSession();

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Please enter your username and password.';
    } else {
        try {
            $stmt = getDb()->prepare('SELECT id, username, display_name, password_hash FROM users WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['display_name'] = $user['display_name'];
                header('Location: index.php');
                exit;
            }
            $error = 'Invalid username or password.';
        } catch (Throwable $e) {
            $error = 'Cannot connect to the database. Please import database.sql in phpMyAdmin.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login | StudyTimer</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<header><h2>StudyTimer</h2></header>
<main class="auth-wrapper">
    <section class="card auth-card">
        <h1>Welcome Back</h1>
        <p class="auth-subtitle">Log in to continue your study session.</p>
        <?php if ($error !== ''): ?><div class="auth-message error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if (isset($_GET['registered'])): ?><div class="auth-message success">Account created! You can now log in.</div><?php endif; ?>
        <form method="POST" action="login.php">
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" maxlength="50" required>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button type="submit" class="auth-submit">Log In</button>
        </form>
        <p class="auth-switch">Don't have an account? <a href="register.php">Register here</a></p>
    </section>
</main>
</body>
</html>