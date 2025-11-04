<?php
session_start();

header('Content-Type: application/json');

include 'config.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Handle POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL));

    // Validate email
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Invalid email format.']);
        exit;
    }

    try {
        // Check if user exists
        $stmt = $pdo->prepare("SELECT user_id, first_name, last_name, email FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Security: Always show same message whether email exists or not (prevents email enumeration)
        if (!$user) {
            echo json_encode([
                'success' => true,
                'message' => 'If an account exists with this email, you will receive a password reset link shortly.',
                'redirect' => 'forgot-password-handler.php'
            ]);
            exit;
        }

        // Generate reset token using config.php function
        $reset_token = createPasswordResetToken($user['user_id']);
        
        if (!$reset_token) {
            echo json_encode(['success' => false, 'message' => 'Failed to generate reset token. Please try again.']);
            exit;
        }

        // Create reset link
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'];
        $reset_link = "{$protocol}://{$host}/reset-password.php?token=" . urlencode($reset_token);

        error_log("[v0] Sending email to: $email");
        error_log("[v0] Reset link: $reset_link");

        if (sendPasswordResetEmail($email, $user['first_name'], $reset_token, $reset_link)) {
            echo json_encode([
                'success' => true,
                'message' => 'Password reset link sent! Check your email (and spam folder).',
                'redirect' => 'forgot-password-handler.php'
            ]);
            exit;
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to send email. Please try again later.']);
            exit;
        }
    } catch (Exception $e) {
        error_log("[v0] Forgot Password Error: " . $e->getMessage());
        error_log("[v0] Stack Trace: " . $e->getTraceAsString());
        echo json_encode(['success' => false, 'message' => 'An error occurred: ' . $e->getMessage()]);
        exit;
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}
?>
