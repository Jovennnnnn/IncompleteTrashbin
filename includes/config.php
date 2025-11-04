<?php
require_once 'vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Database Configuration
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'trashbin_management';

// MySQLi Connection (for backward compatibility)
$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($conn->connect_error) {
    die(json_encode(['success' => false, 'message' => 'Database connection failed: ' . $conn->connect_error]));
}
$conn->set_charset("utf8mb4");

// PDO Connection (for newer APIs)
try {
    $pdo = new PDO(
        "mysql:host=$db_host;dbname=$db_name;charset=utf8mb4",
        $db_user,
        $db_pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
} catch (PDOException $e) {
    die(json_encode(['success' => false, 'message' => 'Database connection failed: ' . $e->getMessage()]));
}

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Email Configuration
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', $_ENV['SMTP_USER'] ?? 'nevetsespaldon@gmail.com');  // Replace with your Gmail
define('SMTP_PASS', $_ENV['SMTP_PASS'] ?? 'dgea elbc sedj usgj');      // Replace with Gmail App Password
define('RESET_TOKEN_EXPIRY', 300); // 5 minutes in seconds
define('APP_URL', 'http://localhost/PrinTrashbinPush-main/'); // Change to your domain in production

// ========== AUTHENTICATION FUNCTIONS ==========

function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

function isAdmin() {
    return isLoggedIn() && $_SESSION['role'] === 'admin';
}

function isJanitor() {
    return isLoggedIn() && $_SESSION['role'] === 'janitor';
}

function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

function getCurrentUserRole() {
    return $_SESSION['role'] ?? null;
}

// ========== PASSWORD RESET FUNCTIONS ==========

function generateResetToken() {
    return bin2hex(random_bytes(32));
}

function createPasswordResetToken($user_id) {
    global $pdo;
    try {
        $token = generateResetToken();
        $token_hash = hash('sha256', $token);
        $expires_at = date('Y-m-d H:i:s', strtotime('+' . RESET_TOKEN_EXPIRY . ' seconds'));
        
        $stmt = $pdo->prepare("
            INSERT INTO password_reset_tokens (user_id, token, token_hash, expires_at)
            VALUES (?, ?, ?, ?)
        ");
        
        $stmt->execute([$user_id, $token, $token_hash, $expires_at]);
        
        return $token;
    } catch (Exception $e) {
        return false;
    }
}

function validateResetToken($token) {
    global $pdo;
    try {
        $token_hash = hash('sha256', $token);
        
        $stmt = $pdo->prepare("
            SELECT prt.token_id, prt.user_id, u.email, u.first_name, u.last_name
            FROM password_reset_tokens prt
            JOIN users u ON prt.user_id = u.user_id
            WHERE prt.token_hash = ? 
            AND prt.is_used = FALSE 
            AND prt.expires_at > NOW()
            LIMIT 1
        ");
        
        $stmt->execute([$token_hash]);
        $result = $stmt->fetch();
        
        return $result ? $result : false;
    } catch (Exception $e) {
        return false;
    }
}

function markTokenAsUsed($token) {
    global $pdo;
    try {
        $token_hash = hash('sha256', $token);
        
        $stmt = $pdo->prepare("
            UPDATE password_reset_tokens
            SET is_used = TRUE, used_at = NOW()
            WHERE token_hash = ?
        ");
        
        return $stmt->execute([$token_hash]);
    } catch (Exception $e) {
        return false;
    }
}

function cleanExpiredTokens() {
    global $pdo;
    try {
        $pdo->query("
            DELETE FROM password_reset_tokens
            WHERE expires_at < NOW() OR (is_used = TRUE AND used_at < DATE_SUB(NOW(), INTERVAL 24 HOUR))
        ");
        return true;
    } catch (Exception $e) {
        return false;
    }
}

function sendPasswordResetEmail($email, $first_name, $reset_token, $reset_link) {
    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASS;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = SMTP_PORT;
        
        $mail->setFrom(SMTP_USER, 'Trash Bin Management System');
        $mail->addAddress($email);
        
        $mail->isHTML(true);
        $mail->Subject = 'Password Reset Request - Trash Bin Management';
        $mail->Body = "
            <html>
            <body style='font-family: Arial, sans-serif; color: #333;'>
                <h2>Password Reset Request</h2>
                <p>Hello {$first_name},</p>
                <p>We received a request to reset your password for your Trash Bin Management System account.</p>
                <p>Click the link below to reset your password (valid for 5 minutes):</p>
                <p><a href='{$reset_link}' style='background-color: #4CAF50; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block;'>Reset Password</a></p>
                <p>Or copy this link: {$reset_link}</p>
                <p>If you didn't request this, you can ignore this email.</p>
                <hr>
                <p style='color: #666; font-size: 12px;'>This is an automated message, please do not reply.</p>
            </body>
            </html>
        ";
        $mail->AltBody = "Password Reset Link: {$reset_link}";
        
        return $mail->send();
    } catch (Exception $e) {
        error_log("Mail Error: " . $e->getMessage());
        return false;
    }
}

// ========== USER MANAGEMENT FUNCTIONS ==========

function generateEmployeeId() {
    global $conn;
    do {
        $randomNum = rand(10000, 99999);
        $employee_id = 'JAN-' . $randomNum;
        
        $result = $conn->query("SELECT employee_id FROM users WHERE employee_id = '$employee_id'");
    } while ($result->num_rows > 0);
    
    return $employee_id;
}

// ========== BIN MANAGEMENT FUNCTIONS ==========

function sendJSON($data) {
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function getAllBins() {
    global $conn;
    $query = "SELECT b.bin_id, b.bin_code, b.location, b.type, b.capacity, b.status, 
                     b.assigned_to, CONCAT(u.first_name, ' ', u.last_name) as janitor_name,
                     b.latitude, b.longitude, b.installation_date, b.notes, 
                     b.created_at, b.updated_at
              FROM bins b
              LEFT JOIN users u ON b.assigned_to = u.user_id
              ORDER BY b.created_at DESC";
    
    $result = $conn->query($query);
    if ($result && $result->num_rows > 0) {
        $bins = [];
        while ($row = $result->fetch_assoc()) {
            $bins[] = $row;
        }
        return $bins;
    }
    return [];
}

function getBinById($bin_id) {
    global $conn;
    $bin_id = intval($bin_id);
    $query = "SELECT b.bin_id, b.bin_code, b.location, b.type, b.capacity, b.status, 
                     b.assigned_to, CONCAT(u.first_name, ' ', u.last_name) as janitor_name,
                     b.latitude, b.longitude, b.installation_date, b.notes, 
                     b.created_at, b.updated_at
              FROM bins b
              LEFT JOIN users u ON b.assigned_to = u.user_id
              WHERE b.bin_id = $bin_id";
    
    $result = $conn->query($query);
    if ($result && $result->num_rows > 0) {
        return $result->fetch_assoc();
    }
    return null;
}

function getActiveJanitors() {
    global $conn;
    
    $query = "SELECT u.user_id, 
                     CONCAT(u.first_name, ' ', u.last_name) as full_name,
                     u.first_name, u.last_name,
                     u.email, u.phone, u.employee_id, u.status,
                     COUNT(b.bin_id) as assigned_bins
              FROM users u
              LEFT JOIN bins b ON u.user_id = b.assigned_to
              WHERE u.role = 'janitor' AND u.status = 'active'
              GROUP BY u.user_id
              ORDER BY u.first_name ASC";
    
    $result = $conn->query($query);
    if ($result && $result->num_rows > 0) {
        $janitors = [];
        while ($row = $result->fetch_assoc()) {
            $janitors[] = $row;
        }
        return $janitors;
    }
    return [];
}

function getAllJanitors($filter = 'all') {
    global $pdo;
    
    try {
        $sql = "SELECT u.user_id, u.first_name, u.last_name, u.email, u.phone, u.status, u.employee_id,
                       COUNT(b.bin_id) as assigned_bins
                FROM users u
                LEFT JOIN bins b ON u.user_id = b.assigned_to
                WHERE u.role = 'janitor'";

        $params = [];
        if ($filter !== 'all') {
            $sql .= " AND u.status = ?";
            $params[] = $filter;
        }

        $sql .= " GROUP BY u.user_id ORDER BY u.first_name ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}
?>
