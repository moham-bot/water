<?php
/**
 * Configuration and Core Helpers for Water Bill Management System
 * "نظام إدارة فواتير مياه غيل الضياء"
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database Connection Settings
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'water_ghail_management');
define('DB_CHARSET', 'utf8mb4');

// System Constants
define('SYS_NAME', 'نظام إدارة فواتير مياه غيل الضياء');
define('ORG_NAME', 'مشروع مياه غيل الضياء للماء النقي');
define('CURRENCY', 'ر.ي.');

// Establish PDO Connection
try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    die("خطأ في الاتصال بقاعدة البيانات: " . $e->getMessage());
}

/**
 * Clean user input to prevent XSS
 */
function sanitize($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Format Currency in Arabic
 */
function format_money($amount) {
    return number_format($amount, 2, '.', ',') . ' ' . CURRENCY;
}

/**
 * Format Arabic Date
 */
function format_date($date_str) {
    if (!$date_str) return '';
    $timestamp = strtotime($date_str);
    return date('Y/m/d', $timestamp);
}

/**
 * Format Arabic Datetime
 */
function format_datetime($datetime_str) {
    if (!$datetime_str) return '';
    $timestamp = strtotime($datetime_str);
    return date('Y/m/d H:i', $timestamp);
}

/**
 * Set Session Flash Message
 */
function set_flash_message($type, $message) {
    $_SESSION['flash'] = [
        'type' => $type, // success, error, info, warning
        'message' => $message
    ];
}

/**
 * Get and Clear Session Flash Message
 */
function get_flash_message() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Generate Next Subscriber Account Number
 * Format: ACC-0001, ACC-0002, etc.
 */
function generate_account_number($pdo) {
    $stmt = $pdo->query("SELECT account_number FROM subscribers ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetch();
    if (!$last) {
        return 'ACC-0001';
    }
    $last_num = (int)str_replace('ACC-', '', $last['account_number']);
    $next_num = $last_num + 1;
    return 'ACC-' . str_pad($next_num, 4, '0', STR_PAD_LEFT);
}

/**
 * Generate Next Invoice Number
 * Format: INV-YYYY-0001, etc.
 */
function generate_invoice_number($pdo) {
    $year = date('Y');
    $stmt = $pdo->prepare("SELECT invoice_number FROM invoices WHERE invoice_number LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute(["INV-{$year}-%"]);
    $last = $stmt->fetch();
    if (!$last) {
        return "INV-{$year}-0001";
    }
    $parts = explode('-', $last['invoice_number']);
    $last_num = (int)end($parts);
    $next_num = $last_num + 1;
    return "INV-{$year}-" . str_pad($next_num, 4, '0', STR_PAD_LEFT);
}

/**
 * Generate Next Payment Number
 * Format: PAY-YYYY-0001, etc.
 */
function generate_payment_number($pdo) {
    $year = date('Y');
    $stmt = $pdo->prepare("SELECT payment_number FROM payments WHERE payment_number LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute(["PAY-{$year}-%"]);
    $last = $stmt->fetch();
    if (!$last) {
        return "PAY-{$year}-0001";
    }
    $parts = explode('-', $last['payment_number']);
    $last_num = (int)end($parts);
    $next_num = $last_num + 1;
    return "PAY-{$year}-" . str_pad($next_num, 4, '0', STR_PAD_LEFT);
}

// Rates configuration for Ghail Al-Diya Project
define('WATER_RATE_TIER_1', 700.00); // For 0 to 4 units
define('WATER_RATE_TIER_2', 1000.00); // For 5 units and above
define('WORK_UNIT_RATE', 2000.00); // Per work unit

/**
 * Convert numbers to Arabic words
 */
function number_to_arabic_words($number) {
    if ($number == 0) return 'صفر';
    
    $number_str = number_format($number, 2, '.', '');
    $parts = explode('.', $number_str);
    $integer = (int)$parts[0];
    $decimal = (int)$parts[1];
    
    $words = number_to_arabic_words_int($integer) . ' ريال يمني';
    
    if ($decimal > 0) {
        $words .= ' و ' . number_to_arabic_words_int($decimal) . ' فلس';
    }
    
    return $words;
}

function number_to_arabic_words_int($number) {
    if ($number == 0) return '';
    if ($number < 0) return 'سالب ' . number_to_arabic_words_int(abs($number));
    
    $units = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة'];
    $teen = ['عشرة', 'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];
    $tens = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];
    $hundreds = ['', 'مائة', 'مائتان', 'ثلاثمائة', 'أربعمائة', 'خمسمائة', 'ستمائة', 'سبعمائة', 'ثمانمائة', 'تسعمائة'];
    
    if ($number <= 10) return $units[$number];
    if ($number < 20) return $teen[$number - 10];
    
    if ($number < 100) {
        $unit = $number % 10;
        $ten = floor($number / 10);
        return ($unit > 0 ? $units[$unit] . ' و' : '') . $tens[$ten];
    }
    
    if ($number < 1000) {
        $hundred = floor($number / 100);
        $remainder = $number % 100;
        return $hundreds[$hundred] . ($remainder > 0 ? ' و' . number_to_arabic_words_int($remainder) : '');
    }
    
    if ($number < 1000000) {
        $thousand = floor($number / 1000);
        $remainder = $number % 1000;
        
        $thousand_word = 'ألف';
        if ($thousand == 2) {
            $thousand_word = 'ألفان';
        } elseif ($thousand >= 3 && $thousand <= 10) {
            $thousand_word = number_to_arabic_words_int($thousand) . ' آلاف';
        } else {
            $thousand_word = number_to_arabic_words_int($thousand) . ' ألف';
        }
        
        return $thousand_word . ($remainder > 0 ? ' و' . number_to_arabic_words_int($remainder) : '');
    }
    
    if ($number < 1000000000) {
        $million = floor($number / 1000000);
        $remainder = $number % 1000000;
        
        $million_word = 'مليون';
        if ($million == 2) {
            $million_word = 'مليونان';
        } elseif ($million >= 3 && $million <= 10) {
            $million_word = number_to_arabic_words_int($million) . ' ملايين';
        } else {
            $million_word = number_to_arabic_words_int($million) . ' مليون';
        }
        
        return $million_word . ($remainder > 0 ? ' و' . number_to_arabic_words_int($remainder) : '');
    }
    
    return (string)$number;
}

/**
 * Progressive water billing consumption cost calculation
 */
function calculate_water_consumption_cost($consumption) {
    if ($consumption <= 0) return 0.00;
    if ($consumption <= 4) {
        return $consumption * WATER_RATE_TIER_1;
    } else {
        return (4 * WATER_RATE_TIER_1) + (($consumption - 4) * WATER_RATE_TIER_2);
    }
}

// Authentication configuration
define('ADMIN_USER', 'admin');
define('ADMIN_PASS', '123456');

/**
 * Check if user is authenticated
 */
function is_logged_in() {
    return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
}

/**
 * Force login for secure pages
 */
function require_login() {
    if (!is_logged_in()) {
        header("Location: login.php");
        exit;
    }
}
?>
