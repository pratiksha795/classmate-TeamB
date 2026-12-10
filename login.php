<?php
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/access.php";

if (isset($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "/index.php");
    exit;
}

$error = "";
$emailValue = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $emailValue = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!filter_var($emailValue, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = "Please enter a valid email address and password.";
    } else {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT u.user_id, u.role_id, u.username, u.password_hash, u.is_active, r.role_name
             FROM users u
             INNER JOIN roles r ON u.role_id = r.role_id
             WHERE u.email = ? LIMIT 1"
        );
        mysqli_stmt_bind_param($stmt, "s", $emailValue);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        if ($user && (int)$user['is_active'] === 1 && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['user_id'];
            $_SESSION['role_id'] = (int)$user['role_id'];
            $_SESSION['role_name'] = $user['role_name'];
            $_SESSION['username'] = $user['username'];

            header("Location: " . BASE_URL . "/index.php");
            exit;
        } else {
            $error = "Invalid email or password, or account is inactive.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | ClassMate Team B</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo e(BASE_URL); ?>/assets/css/style.css">
</head>
<body class="login-page">

<div class="login-box">
    <div class="login-brand">
        <h1>Class<span>Mate</span></h1>
        <p>Coaching Class Management System • Team B</p>
    </div>

    <h2>Welcome Back</h2>
    <p class="login-sub">Sign in with your role credentials to continue</p>

    <?php if ($error !== "") { ?>
        <div class="alert alert-error"><?php echo e($error); ?></div>
    <?php } ?>

    <form method="POST" action="">
        <div class="form-group">
            <label for="email">Email Address</label>
            <input type="email" id="email" name="email" value="<?php echo e($emailValue); ?>" placeholder="Enter your email" required>
        </div>

        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" placeholder="Enter your password" required>
        </div>

        <button type="submit" class="btn btn-primary">Login</button>
    </form>

    <div class="demo-box">
        <strong>System Accounts:</strong><br>
        Admin: <code>admin@gmail.com</code> / <code>Admin123</code><br>
        Accountant: <code>accountant@classmate.com</code> / <code>Account123</code><br>
        Staff Manager: <code>staffmanager@classmate.com</code> / <code>Staff123</code>
    </div>
</div>

</body>
</html>
