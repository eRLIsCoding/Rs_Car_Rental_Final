<?php
/**
 * RS CAR RENTAL - central configuration.
 * Change the values below to match your local MySQL / phpMyAdmin setup.
 * (XAMPP, WAMP and Laragon all default to user "root" with an empty password.)
 */

// ---- Database -------------------------------------------------------------
define('DB_HOST',    'localhost');
define('DB_NAME',    'rs_car_rental');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

// ---- App ------------------------------------------------------------------
define('APP_DEBUG',     true);            // set to false on a live server (hides technical error details)
define('APP_TIMEZONE',  'Asia/Manila');   // used for "today" and booking date checks
define('REMEMBER_DAYS', 7);               // "Remember me" keeps the login for this many days
define('MAX_RENTAL_DAYS', 30);            // longest single booking allowed
define('MIN_AGE', 18);                    // youngest age allowed to register (birthday check)
define('UPLOAD_MAX_MB', 5);               // largest upload (ID, licence, profile photo, payment proof, car photo)
// Booking always requires an administrator-approved account (see user_can_book() in includes/functions.php).

// ---- Google sign-in (optional) -------------------------------------------
// Leave empty to keep the "Continue with Google" button disabled (it will show a notice).
// See README.md -> "Google sign-in" for how to get these two values.
define('GOOGLE_CLIENT_ID',     '');
define('GOOGLE_CLIENT_SECRET', '');
define('GOOGLE_REDIRECT_URI',  '');       // optional override; auto-detected when empty
