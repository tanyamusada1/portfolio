<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
startAppSession();

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$username = '';
$displayName = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $displayName = trim((string)($_POST['display_name'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if ($username === '' || $displayName === '' || $password === '' || $confirmPassword === '') {
        $error = 'Please complete all fields.';
    } elseif (!preg_match('/^[A-Za-z0-9_]{3,50}$/', $username)) {
        $error = 'Username must be 3-50 characters and contain only letters, numbers, or underscores.';
    } elseif (strlen($password) < 4) {
        $error = 'Password must be at least 4 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        try {
            $pdo = getDb();
            $check = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $check->execute([$username]);

            if ($check->fetch()) {
                $error = 'That username is already taken.';
            } else {
                $pdo->beginTransaction();
                $insert = $pdo->prepare('INSERT INTO users (username, display_name, password_hash) VALUES (?, ?, ?)');
                $insert->execute([$username, $displayName, password_hash($password, PASSWORD_DEFAULT)]);
                $userId = (int)$pdo->lastInsertId();

                $taskInsert = $pdo->prepare('INSERT INTO tasks (user_id, title, completed) VALUES (?, ?, 0)');
                foreach (['Mathematics', 'English', 'Science', 'Review Notes'] as $task) {
                    $taskInsert->execute([$userId, $task]);
                }

                $goalInsert = $pdo->prepare('INSERT INTO goals (user_id, target_hours, completed_hours) VALUES (?, 5.00, 0.00)');
                $goalInsert->execute([$userId]);
                $pdo->commit();

                header('Location: login.php?registered=1');
                exit;
            }
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Registration failed. Check that the database has been imported.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register | StudyTimer</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<header><h2>StudyTimer</h2></header>
<main class="auth-wrapper">
    <section class="card auth-card">
        <h1>Create Account</h1>
        <p class="auth-subtitle">Register to start organizing your study time.</p>
        <?php if ($error !== ''): ?><div class="auth-message error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <form method="POST" action="register.php">
            <div class="form-group">
                <label for="display_name">Display Name</label>
                <input type="text" id="display_name" name="display_name" maxlength="50" value="<?= htmlspecialchars($displayName) ?>" required>
            </div>
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" maxlength="50" value="<?= htmlspecialchars($username) ?>" required>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>
            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <input type="password" id="confirm_password" name="confirm_password" required>
            </div>
            <button type="submit" class="auth-submit">Register</button>
        </form>
        <p class="auth-switch">Already have an account? <a href="login.php">Log in here</a></p>
    </section>
</main>
</body>
</html>