<?php
session_start();
include 'config.php';

$message = "";
$token = "";

// Validate token on page load
if (isset($_GET['token'])) {
    $token = $_GET['token'];
    
    $token_data = validateResetToken($token);
    
    if (!$token_data) {
        echo "<script>
            alert('Invalid or expired reset link. Please request a new one.');
            window.location.href = 'forgot-password.php';
        </script>";
        exit();
    }
} else {
    echo "<script>
        alert('No reset token provided.');
        window.location.href = 'forgot-password.php';
    </script>";
    exit();
}

// Handle password reset form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $token = $_POST['token'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $token_data = validateResetToken($token);
    if (!$token_data) {
        $message = 'Invalid or expired token.';
    } else if (strlen($new_password) < 8) {
        $message = 'Password must be at least 8 characters long.';
    } else if ($new_password !== $confirm_password) {
        $message = 'Passwords do not match.';
    } else {
        try {
            // Hash the new password
            $hashed_password = password_hash($new_password, PASSWORD_BCRYPT);
            
            // Update user password
            $stmt = $pdo->prepare("
                UPDATE users 
                SET password = ?
                WHERE user_id = ?
            ");
            $stmt->execute([$hashed_password, $token_data['user_id']]);

            markTokenAsUsed($token);

            echo "<script>
                alert('Password has been reset successfully. You can now login with your new password.');
                window.location.href = 'user-login.php';
            </script>";
            exit();
        } catch (Exception $e) {
            $message = 'An error occurred while resetting your password. Please try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="css/reset-password.css">
</head>
<body>
    <div class="reset-container">
        <div class="reset-wrapper">
            <div class="reset-header">
                <div class="lock-icon">
                    <i class="fas fa-lock"></i>
                </div>
                <h1>Reset Your Password</h1>
                <p>Create a new secure password</p>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-<?php echo strpos($message, 'successfully') !== false ? 'success' : 'danger'; ?>">
                    <i class="fas fa-<?php echo strpos($message, 'successfully') !== false ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                    <span><?php echo htmlspecialchars($message); ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="" class="reset-form">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

                <div class="password-info">
                    <p><i class="fas fa-info-circle"></i> Password must be at least 8 characters long</p>
                </div>

                <div class="form-group">
                    <label for="newPassword">New Password</label>
                    <div class="password-input-wrapper">
                        <input 
                            type="password" 
                            name="new_password" 
                            id="newPassword"
                            placeholder="Enter new password" 
                            minlength="8" 
                            maxlength="255" 
                            required
                            autocomplete="new-password">
                        <button type="button" class="toggle-password" id="toggleNewPassword">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="form-group">
                    <label for="confirmPassword">Confirm Password</label>
                    <div class="password-input-wrapper">
                        <input 
                            type="password" 
                            name="confirm_password" 
                            id="confirmPassword"
                            placeholder="Confirm new password" 
                            minlength="8" 
                            maxlength="255" 
                            required
                            autocomplete="new-password">
                        <button type="button" class="toggle-password" id="toggleConfirmPassword">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>

                <div id="password-match-message" class="password-match-error" style="display: none;">
                    <i class="fas fa-times-circle"></i> Passwords do not match!
                </div>

                <button type="submit" class="btn-primary" id="submit-btn">Reset Password</button>
                <a href="forgot-password.php" class="btn-secondary-link">Back to Forgot Password</a>
            </form>
        </div>
    </div>

    <script>
        const newPasswordInput = document.getElementById('newPassword');
        const confirmPasswordInput = document.getElementById('confirmPassword');
        const passwordMatchMessage = document.getElementById('password-match-message');
        const submitBtn = document.getElementById('submit-btn');

        // Toggle password visibility
        document.getElementById('toggleNewPassword').addEventListener('click', function() {
            const input = document.getElementById('newPassword');
            input.type = input.type === 'password' ? 'text' : 'password';
            this.innerHTML = input.type === 'password' ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
        });

        document.getElementById('toggleConfirmPassword').addEventListener('click', function() {
            const input = document.getElementById('confirmPassword');
            input.type = input.type === 'password' ? 'text' : 'password';
            this.innerHTML = input.type === 'password' ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
        });

        // Check if passwords match
        confirmPasswordInput.addEventListener('input', function() {
            if (newPasswordInput.value !== confirmPasswordInput.value) {
                passwordMatchMessage.style.display = 'block';   
                submitBtn.disabled = true;
            } else {
                passwordMatchMessage.style.display = 'none';
                submitBtn.disabled = false;
            }
        });
    </script>
</body>
</html>
