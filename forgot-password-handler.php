<?php
session_start();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password Reset Link</title>
    <link rel="stylesheet" href="css/forgot-password.css">
</head>
<body>
    <div class="container">
        <div class="warning-box">
            <div class="warning-icon">📧</div>
            <h2 class="notice-text">Password Reset Link Sent</h2>
            <p class="message">Please check your email account (including spam folder) for the password reset link. The link expires in 5 minutes.</p>
            <div class="button-group">
                <a href="index.php" class="proceed-btn">Back to Login</a>
            </div>
        </div>
    </div>
</body>
</html>
