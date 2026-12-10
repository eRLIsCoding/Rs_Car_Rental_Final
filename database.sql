-- =====================================================================
--  RS CAR RENTAL - MySQL / MariaDB database  (version 2: admin, payments, verification)
--  Import with phpMyAdmin:  Import tab -> choose this file -> Go.
--  Safe to re-import: tables are only created if missing and sample data is
--  only inserted if missing (no data is deleted).
--  An OLD database from the first version is upgraded automatically the first
--  time the website runs (see includes/schema.php), or re-import this file.
--  To start completely fresh: DROP DATABASE rs_car_rental; then import again.
--
--  DEFAULT ADMIN LOGIN (created only when the admins table is empty):
--      email:    admin@rscarrental.local
--      password: Admin@12345        <-- change it after the first login (Admin > Settings)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `rs_car_rental`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `rs_car_rental`;

-- ---------------------------------------------------------------------
--  admins  (back-office accounts; passwords are password_hash() values)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admins` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(120) NOT NULL,
  `email`         VARCHAR(190) NOT NULL,
  `password`      VARCHAR(255) NOT NULL,
  `last_login_at` DATETIME NULL,
  `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admins_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  users  (customers)
--  password      password_hash() value, NULL only for Google sign-in accounts
--  valid_id / drivers_license / profile_picture  random file names kept in the private
--                storage/uploads folder (served only by file.php to the owner and admins)
--  verification_status  Unsubmitted | Pending | Verified | Rejected   (Verified is shown to people as "Approved")
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_code`           CHAR(11) NOT NULL,
  `first_name`          VARCHAR(60)  NOT NULL DEFAULT '',
  `full_name`           VARCHAR(120) NOT NULL,
  `birthday`            DATE NULL,
  `email`               VARCHAR(190) NOT NULL,
  `password`            VARCHAR(255) NULL,
  `phone`               VARCHAR(30)  NULL,
  `profile_picture`     VARCHAR(255) NULL,
  `valid_id`            VARCHAR(255) NULL,
  `valid_id_type`       VARCHAR(40)  NULL,
  `drivers_license`     VARCHAR(255) NULL,
  `verification_status` ENUM('Unsubmitted','Pending','Verified','Rejected') NOT NULL DEFAULT 'Unsubmitted',
  `rejection_reason`    VARCHAR(500) NULL,
  `verified_at`         DATETIME NULL,
  `is_active`           TINYINT(1) NOT NULL DEFAULT 1,
  `google_id`           VARCHAR(64)  NULL,
  `created_at`          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_code` (`user_code`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_google` (`google_id`),
  KEY `idx_users_verification` (`verification_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  cars   (managed from Admin > Cars)
--  availability: Available | Reserved | Unavailable  (only "Available" can be booked)
--  featured: 1 = shown in "Featured Cars" on the home page (first 4)
--  image: file name inside the images/ folder (uploads go to images/cars/)
--  rating: average of customer reviews (updated automatically; sample cars start with a seed value)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cars` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `car_name`      VARCHAR(120) NOT NULL,
  `brand`         VARCHAR(60)  NOT NULL,
  `model`         VARCHAR(60)  NOT NULL,
  `category`      VARCHAR(60)  NOT NULL,
  `year`          SMALLINT UNSIGNED NOT NULL,
  `transmission`  VARCHAR(30)  NOT NULL DEFAULT 'Automatic',
  `fuel_type`     VARCHAR(30)  NOT NULL DEFAULT 'Gasoline',
  `seats`         TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `price_per_day` DECIMAL(10,2) NOT NULL,
  `min_price_city` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `min_price_outside` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `rating`        DECIMAL(2,1)  NOT NULL DEFAULT 0.0,
  `description`   TEXT NOT NULL,
  `image`         VARCHAR(255) NOT NULL DEFAULT 'placeholder.svg',
  `availability`  ENUM('Available','Reserved','Unavailable') NOT NULL DEFAULT 'Available',
  `featured`      TINYINT(1) NOT NULL DEFAULT 0,
  `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cars_name` (`car_name`),
  KEY `idx_cars_category` (`category`),
  KEY `idx_cars_availability` (`availability`),
  CONSTRAINT `chk_cars_rating` CHECK (`rating` >= 0 AND `rating` <= 5),
  CONSTRAINT `chk_cars_price`  CHECK (`price_per_day` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  bookings
--  total_days = end_date - start_date (Nov 20 -> Nov 23 = 3 days); the return day may be
--  the next customer's pick-up day. price_per_day is copied at booking time.
--  booking_status: Pending -> Confirmed -> Completed, or Cancelled (customer cancel / admin reject)
--  payment_method: GCash (down payment + proof) | Onsite (pay at the rental location)
--  payment_status: Unpaid | Pending (proof uploaded, waiting for admin) | Approved | Rejected
--  Pending + Confirmed bookings block the car for those dates.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `bookings` (
  `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`             INT UNSIGNED NOT NULL,
  `car_id`              INT UNSIGNED NOT NULL,
  `start_date`          DATE NOT NULL,
  `end_date`            DATE NOT NULL,
  `total_days`          SMALLINT UNSIGNED NOT NULL,
  `price_per_day`       DECIMAL(10,2) NOT NULL,
  `total_price`         DECIMAL(12,2) NOT NULL,
  `payment_method`      ENUM('GCash','Onsite') NOT NULL DEFAULT 'Onsite',
  `trip_area`           ENUM('Within city','Outside city') NOT NULL DEFAULT 'Within city',
  `minimum_charge`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `down_payment_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_status`      ENUM('Unpaid','Pending','Approved','Rejected') NOT NULL DEFAULT 'Unpaid',
  `payment_proof`       VARCHAR(255) NULL,
  `booking_status`      ENUM('Pending','Confirmed','Cancelled','Completed') NOT NULL DEFAULT 'Pending',
  `admin_note`          VARCHAR(500) NULL,
  `created_at`          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bookings_user` (`user_id`),
  KEY `idx_bookings_car_dates` (`car_id`, `start_date`, `end_date`),
  KEY `idx_bookings_status` (`booking_status`),
  CONSTRAINT `fk_bookings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_bookings_car`  FOREIGN KEY (`car_id`)  REFERENCES `cars`  (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_bookings_dates` CHECK (`end_date` > `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  payments  (one row per payment proof submitted; bookings.payment_status mirrors the latest)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payments` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id`  INT UNSIGNED NOT NULL,
  `method`      ENUM('GCash','Onsite') NOT NULL DEFAULT 'GCash',
  `amount`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `proof`       VARCHAR(255) NULL,
  `status`      ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `admin_note`  VARCHAR(500) NULL,
  `reviewed_by` INT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payments_booking` (`booking_id`),
  CONSTRAINT `fk_payments_booking` FOREIGN KEY (`booking_id`)  REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_payments_admin`   FOREIGN KEY (`reviewed_by`) REFERENCES `admins`   (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  reviews  (one review per completed booking; cars.rating = average)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `reviews` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `user_id`    INT UNSIGNED NOT NULL,
  `car_id`     INT UNSIGNED NOT NULL,
  `rating`     TINYINT UNSIGNED NOT NULL,
  `comment`    VARCHAR(500) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reviews_booking` (`booking_id`),
  KEY `idx_reviews_car` (`car_id`),
  CONSTRAINT `fk_reviews_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_reviews_user`    FOREIGN KEY (`user_id`)    REFERENCES `users`    (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_reviews_car`     FOREIGN KEY (`car_id`)     REFERENCES `cars`     (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_reviews_rating` CHECK (`rating` >= 1 AND `rating` <= 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  notifications  (messages shown to a customer on the dashboard)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `message`    VARCHAR(255) NOT NULL,
  `link`       VARCHAR(120) NULL,
  `is_read`    TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user` (`user_id`, `is_read`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  verification_records  (history of every document submission and admin decision)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `verification_records` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `status`     ENUM('Submitted','Verified','Rejected') NOT NULL,
  `reason`     VARCHAR(500) NULL,
  `admin_id`   INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_vr_user` (`user_id`),
  CONSTRAINT `fk_vr_user`  FOREIGN KEY (`user_id`)  REFERENCES `users`  (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_vr_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  settings  (GCash details shown to customers; edit in Admin > Settings)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `setting_key`   VARCHAR(60) NOT NULL,
  `setting_value` TEXT NOT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
  ('gcash_name',          'RS Car Rental'),
  ('gcash_number',        '0900 000 0000'),
  ('gcash_instructions',  'Send the down payment to the GCash account above, then upload a clear screenshot of the receipt. Include your booking number in the GCash message if you can.'),
  ('downpayment_percent', '30');

-- Default admin (only when there is no admin yet). Password: Admin@12345  - change it after logging in.
INSERT INTO `admins` (`name`, `email`, `password`)
SELECT 'Administrator', 'admin@rscarrental.local', '$2y$12$.scdGs86O1IDdMQz/DzzHeMK3/7BrtcE/RNTI1wsa0oy.yEVxrysu' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `admins`);

-- ---------------------------------------------------------------------
--  Sample cars: the 12 cars already in the website gallery, now with
--  prices (PHP per day), ratings, specifications and availability.
-- ---------------------------------------------------------------------
INSERT IGNORE INTO `cars`
  (`car_name`, `brand`, `model`, `category`, `year`, `transmission`, `fuel_type`, `seats`, `price_per_day`, `rating`, `description`, `image`, `availability`, `featured`)
VALUES
  ('RS Apex GT',        'RS', 'Apex GT',     'Sports Cars',       2024, 'Automatic', 'Gasoline', 2,  4800.00, 4.8, 'Razor-sharp handling with a fierce, low stance.',        'car1.webp', 'Available',   1),
  ('Vortex R',          'RS', 'Vortex R',    'Sports Cars',       2023, 'Automatic', 'Gasoline', 2,  4500.00, 4.6, 'Track-bred poise made for open roads.',                  'car2.webp', 'Unavailable', 0),
  ('Meridian S',        'RS', 'Meridian S',  'Luxury Sedans',     2024, 'Automatic', 'Gasoline', 5,  2500.00, 4.7, 'Quiet, plush and effortlessly refined.',                 'car2.webp', 'Available',   1),
  ('Aurelia Executive', 'RS', 'Aurelia',     'Luxury Sedans',     2024, 'Automatic', 'Hybrid',   5,  3500.00, 4.9, 'Arrive in presence, in rear-seat comfort.',              'car3.webp', 'Available',   0),
  ('Summit X',          'RS', 'Summit X',    'SUVs',              2023, 'Automatic', 'Diesel',   7,  3800.00, 4.7, 'Commanding space for every journey.',                    'car3.webp', 'Available',   1),
  ('Nordic Voyager',    'RS', 'Voyager',     'SUVs',              2024, 'Automatic', 'Diesel',   7,  3200.00, 4.5, 'Family-ready luxury with go-anywhere ease.',             'car4.webp', 'Available',   0),
  ('Lumen Coupe',       'RS', 'Lumen',       'Coupes',            2023, 'Automatic', 'Gasoline', 4,  4200.00, 4.6, 'Sculpted lines and a graceful roofline.',                'car4.webp', 'Available',   1),
  ('Eclipse 2+2',       'RS', 'Eclipse',     'Coupes',            2024, 'Automatic', 'Gasoline', 4,  4600.00, 4.7, 'Grand touring style for two or four.',                   'car1.webp', 'Available',   0),
  ('Phantom One',       'RS', 'Phantom One', 'Supercars',         2024, 'Automatic', 'Gasoline', 2, 12000.00, 4.9, 'Pure drama. Pure speed. Pure exclusivity.',               'car1.webp', 'Available',   0),
  ('Zenith V12',        'RS', 'Zenith V12',  'Supercars',         2023, 'Automatic', 'Gasoline', 2, 15000.00, 4.9, 'The pinnacle of the RS collection.',                     'car3.webp', 'Reserved',    0),
  ('City Glide',        'RS', 'City Glide',  'Everyday Vehicles', 2023, 'Automatic', 'Gasoline', 5,  1500.00, 4.4, 'Smart, comfortable and easy on the budget.',              'car2.webp', 'Available',   0),
  ('Easy Trek',         'RS', 'Easy Trek',   'Everyday Vehicles', 2022, 'Manual',    'Gasoline', 5,  1800.00, 4.3, 'Reliable daily comfort for any plan.',                  'car4.webp', 'Available',   0);
