
<?php
/**
 * RS CAR RENTAL - Railway Production Configuration
 */

// Helper for reading environment variables
$env = static function (string $key, string $default = ''): string {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
};

// Database settings
define('DB_HOST', $env('DB_HOST', $env('MYSQLHOST', 'localhost')));
define('DB_PORT', $env('DB_PORT', $env('MYSQLPORT', '3306')));
define('DB_NAME', $env('DB_NAME', $env('MYSQLDATABASE', 'rs_car_rental')));
define('DB_USER', $env('DB_USER', $env('MYSQLUSER', 'root')));
define('DB_PASS', $env('DB_PASS', $env('MYSQLPASSWORD', '')));
define('DB_CHARSET', 'utf8mb4');

// Application settings
define('APP_DEBUG', filter_var(
    $env('APP_DEBUG', 'false'),
    FILTER_VALIDATE_BOOLEAN
));

define('APP_TIMEZONE', 'Asia/Manila');
define('REMEMBER_DAYS', 7);
define('MAX_RENTAL_DAYS', 30);
define('MIN_AGE', 18);
define('UPLOAD_MAX_MB', 5);

// Google OAuth settings
define('GOOGLE_CLIENT_ID', $env('GOOGLE_CLIENT_ID'));
define('GOOGLE_CLIENT_SECRET', $env('GOOGLE_CLIENT_SECRET'));
define('GOOGLE_REDIRECT_URI', $env('GOOGLE_REDIRECT_URI'));
