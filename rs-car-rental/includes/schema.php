<?php
/**
 * Database creation / upgrade helpers.
 *  - rs_run_schema():   runs database.sql (CREATE TABLE IF NOT EXISTS ... + sample data) and then upgrades
 *                       an OLD version-1 database (fullname, pickup_date, status ...) to the new column names.
 *  - rs_schema_current(): quick check used once per session by config/db.php.
 * Everything here is safe to run more than once.
 */

function rs_split_sql(string $sql): array
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);                    // drop comment lines
    $out = [];
    foreach (preg_split('/;\s*[\r\n]+/', $sql) as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            $out[] = $statement;
        }
    }
    return $out;
}

function rs_table_exists(PDO $pdo, string $table): bool
{
    $st = $pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1');
    $st->execute([$table]);
    return (bool) $st->fetchColumn();
}

function rs_col_exists(PDO $pdo, string $table, string $column): bool
{
    $st = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
    $st->execute([$table, $column]);
    return (bool) $st->fetchColumn();
}

function rs_schema_current(PDO $pdo): bool
{
    return rs_table_exists($pdo, 'admins')
        && rs_table_exists($pdo, 'settings')
        && rs_col_exists($pdo, 'users', 'full_name')
        && rs_col_exists($pdo, 'users', 'is_active')
        && rs_col_exists($pdo, 'bookings', 'booking_status')
        && rs_col_exists($pdo, 'bookings', 'payment_status')
        && rs_col_exists($pdo, 'users', 'user_code')
        && rs_col_exists($pdo, 'cars', 'min_price_city')
        && rs_col_exists($pdo, 'bookings', 'trip_area')
        && rs_col_exists($pdo, 'bookings', 'minimum_charge')
        && rs_routines_installed($pdo);
}

/** Run database.sql on an open connection. $skipDbStatements = true skips CREATE DATABASE / USE (already connected). */
function rs_run_sql_file(PDO $pdo, bool $skipDbStatements): void
{
    $file = __DIR__ . '/../database.sql';
    if (!is_readable($file)) {
        throw new PDOException('database.sql was not found next to the website files.');
    }
    $sql = str_replace('rs_car_rental', DB_NAME, (string) file_get_contents($file));   // honour a different DB_NAME
    foreach (rs_split_sql($sql) as $statement) {
        if ($skipDbStatements && preg_match('/^(CREATE\s+DATABASE|USE)\b/i', $statement)) {
            continue;
        }
        $pdo->exec($statement);
    }
}

/** Upgrade a version-1 database (renamed / missing columns). No data is deleted. */
function rs_migrate_legacy(PDO $pdo): void
{
    $try = function (string $sql) use ($pdo): void {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            // ignore: e.g. constraint did not exist
        }
    };
    $addCols = function (string $table, array $cols) use ($pdo): void {
        foreach ($cols as $name => $definition) {
            if (!rs_col_exists($pdo, $table, $name)) {
                $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$name` $definition");
            }
        }
    };

    // ---- users
    if (rs_table_exists($pdo, 'users')) {
        if (rs_col_exists($pdo, 'users', 'fullname') && !rs_col_exists($pdo, 'users', 'full_name')) {
            $pdo->exec('ALTER TABLE `users` CHANGE `fullname` `full_name` VARCHAR(120) NOT NULL');
        }
        $addCols('users', [
            'first_name'          => "VARCHAR(60) NOT NULL DEFAULT ''",
            'birthday'            => 'DATE NULL',
            'profile_picture'     => 'VARCHAR(255) NULL',
            'valid_id'            => 'VARCHAR(255) NULL',
            'valid_id_type'       => 'VARCHAR(40) NULL',
            'drivers_license'     => 'VARCHAR(255) NULL',
            'verification_status' => "ENUM('Unsubmitted','Pending','Verified','Rejected') NOT NULL DEFAULT 'Unsubmitted'",
            'rejection_reason'    => 'VARCHAR(500) NULL',
            'verified_at'         => 'DATETIME NULL',
            'is_active'           => 'TINYINT(1) NOT NULL DEFAULT 1',
            'updated_at'          => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
        ]);
        $pdo->exec("UPDATE `users` SET `first_name` = SUBSTRING_INDEX(`full_name`, ' ', 1) WHERE `first_name` = ''");
        // age is no longer stored (it is calculated from birthday): remove the column from databases created by older versions
        if (rs_col_exists($pdo, 'users', 'age')) {
            $pdo->exec('ALTER TABLE `users` DROP COLUMN `age`');
        }
    }

    // ---- bookings
    if (rs_table_exists($pdo, 'bookings')) {
        // MySQL 8 refuses to rename a column that a CHECK constraint uses, so drop it first and add it back afterwards.
        if (rs_col_exists($pdo, 'bookings', 'pickup_date')) {
            $try('ALTER TABLE `bookings` DROP CONSTRAINT `chk_bookings_dates`');
            $try('ALTER TABLE `bookings` DROP CHECK `chk_bookings_dates`');
            $pdo->exec('ALTER TABLE `bookings` CHANGE `pickup_date` `start_date` DATE NOT NULL');
        }
        if (rs_col_exists($pdo, 'bookings', 'return_date')) {
            $pdo->exec('ALTER TABLE `bookings` CHANGE `return_date` `end_date` DATE NOT NULL');
        }
        if (rs_col_exists($pdo, 'bookings', 'status') && !rs_col_exists($pdo, 'bookings', 'booking_status')) {
            $pdo->exec("ALTER TABLE `bookings` CHANGE `status` `booking_status` ENUM('Pending','Confirmed','Cancelled','Completed') NOT NULL DEFAULT 'Pending'");
        }
        $addCols('bookings', [
            'trip_area'           => "ENUM('Within city','Outside city') NOT NULL DEFAULT 'Within city'",
            'minimum_charge'      => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
            'payment_method'      => "ENUM('GCash','Onsite') NOT NULL DEFAULT 'Onsite'",
            'down_payment_amount' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
            'payment_status'      => "ENUM('Unpaid','Pending','Approved','Rejected') NOT NULL DEFAULT 'Unpaid'",
            'payment_proof'       => 'VARCHAR(255) NULL',
            'admin_note'          => 'VARCHAR(500) NULL',
            'updated_at'          => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
        ]);
        $try('ALTER TABLE `bookings` ADD CONSTRAINT `chk_bookings_dates` CHECK (`end_date` > `start_date`)');
        $try('ALTER TABLE `bookings` ADD KEY `idx_bookings_status` (`booking_status`)');
    }

    // ---- cars
    if (rs_table_exists($pdo, 'cars')) {
        $addCols('cars', ['min_price_city' => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00', 'min_price_outside' => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00', 'updated_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP']);
    }
}

/** A customer code: 8 digits followed by 3 capital letters, for example 48213907KLM. */
function rs_make_user_code(): string
{
    $code = (string) random_int(10000000, 99999999);
    for ($i = 0; $i < 3; $i++) {
        $code .= chr(random_int(65, 90));
    }
    return $code;
}

/**
 * Insert a customer with a new unique user_code. The UNIQUE key on user_code guarantees uniqueness;
 * a (rare) collision just draws another code. Returns the new user id.
 */
function rs_insert_user(PDO $pdo, array $cols, array $vals): int
{
    $sql = 'INSERT INTO users (user_code, ' . implode(', ', $cols) . ') VALUES (?, '
         . implode(', ', array_fill(0, count($cols), '?')) . ')';
    for ($try = 1; ; $try++) {
        try {
            $pdo->prepare($sql)->execute(array_merge([rs_make_user_code()], $vals));
            return (int) $pdo->lastInsertId();
        } catch (PDOException $ex) {
            if ($try >= 10 || strpos($ex->getMessage(), 'uq_users_code') === false) {
                throw $ex;
            }
        }
    }
}

/** Give every existing customer that has no code one, checking each code is unused. */
function rs_assign_user_codes(PDO $pdo): void
{
    $ids = $pdo->query('SELECT id FROM users WHERE user_code IS NULL')->fetchAll(PDO::FETCH_COLUMN);
    if (!$ids) {
        return;
    }
    $taken = $pdo->prepare('SELECT 1 FROM users WHERE user_code = ? LIMIT 1');
    $set   = $pdo->prepare('UPDATE users SET user_code = ? WHERE id = ?');
    foreach ($ids as $id) {
        do {
            $code = rs_make_user_code();
            $taken->execute([$code]);
        } while ($taken->fetchColumn());
        $set->execute([$code, (int) $id]);
    }
}

/** Upgrade: add users.user_code to databases created before it existed, fill it, then enforce it. */
function rs_migrate_user_codes(PDO $pdo): void
{
    if (!rs_col_exists($pdo, 'users', 'user_code')) {
        $pdo->exec('ALTER TABLE `users` ADD COLUMN `user_code` CHAR(11) NULL AFTER `id`');
    }
    rs_assign_user_codes($pdo);
    try { $pdo->exec('ALTER TABLE `users` MODIFY `user_code` CHAR(11) NOT NULL'); } catch (PDOException $ex) { /* already NOT NULL */ }
    try { $pdo->exec('ALTER TABLE `users` ADD UNIQUE KEY `uq_users_code` (`user_code`)'); } catch (PDOException $ex) { /* already present */ }
}

/** Stored functions, procedures and triggers. Each entry is one statement, run on its own. */
function rs_routine_statements(): array
{
    return [
        // ---- functions
        'DROP FUNCTION IF EXISTS fn_rental_days',
        "CREATE FUNCTION fn_rental_days(p_start DATE, p_end DATE) RETURNS INT
         DETERMINISTIC NO SQL
         BEGIN
           RETURN GREATEST(DATEDIFF(p_end, p_start), 0);
         END",
        'DROP FUNCTION IF EXISTS fn_customer_age',
        "CREATE FUNCTION fn_customer_age(p_birthday DATE) RETURNS INT
         READS SQL DATA
         BEGIN
           IF p_birthday IS NULL THEN
             RETURN NULL;
           END IF;
           RETURN TIMESTAMPDIFF(YEAR, p_birthday, CURDATE());
         END",
        // ---- procedures
        'DROP PROCEDURE IF EXISTS sp_complete_finished_bookings',
        "CREATE PROCEDURE sp_complete_finished_bookings()
         BEGIN
           UPDATE bookings SET booking_status = 'Completed'
            WHERE booking_status = 'Confirmed' AND end_date < CURDATE();
         END",
        'DROP PROCEDURE IF EXISTS sp_customer_summary',
        "CREATE PROCEDURE sp_customer_summary(IN p_user_id INT UNSIGNED)
         BEGIN
           SELECT u.user_code, u.full_name,
                  COUNT(b.id) AS bookings,
                  COALESCE(SUM(CASE WHEN b.booking_status <> 'Cancelled' THEN b.total_price END), 0) AS total_spent
             FROM users u
             LEFT JOIN bookings b ON b.user_id = u.id
            WHERE u.id = p_user_id
            GROUP BY u.id, u.user_code, u.full_name;
         END",
        // ---- triggers
        'DROP TRIGGER IF EXISTS trg_bookings_before_insert',
        "CREATE TRIGGER trg_bookings_before_insert BEFORE INSERT ON bookings FOR EACH ROW
         BEGIN
           IF NEW.end_date <= NEW.start_date THEN
             SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Return date must be after the pick-up date';
           END IF;
           SET NEW.total_days = DATEDIFF(NEW.end_date, NEW.start_date);
         END",
        'DROP TRIGGER IF EXISTS trg_reviews_after_insert',
        "CREATE TRIGGER trg_reviews_after_insert AFTER INSERT ON reviews FOR EACH ROW
         BEGIN
           UPDATE cars
              SET rating = (SELECT ROUND(AVG(r.rating), 1) FROM reviews r WHERE r.car_id = NEW.car_id)
            WHERE id = NEW.car_id;
         END",
        'DROP TRIGGER IF EXISTS trg_users_before_update',
        "CREATE TRIGGER trg_users_before_update BEFORE UPDATE ON users FOR EACH ROW
         BEGIN
           IF NEW.verification_status = 'Verified' AND OLD.verification_status <> 'Verified' THEN
             SET NEW.verified_at = COALESCE(NEW.verified_at, NOW());
           ELSEIF NEW.verification_status <> 'Verified' THEN
             SET NEW.verified_at = NULL;
           END IF;
         END",
    ];
}

/** True when all stored routines exist (checked once per session together with the other upgrade checks). */
function rs_routines_installed(PDO $pdo): bool
{
    $fn = $pdo->query("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()
                        AND ROUTINE_NAME IN ('fn_rental_days','fn_customer_age','sp_complete_finished_bookings','sp_customer_summary')")->fetchColumn();
    $tr = $pdo->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()
                        AND TRIGGER_NAME IN ('trg_bookings_before_insert','trg_reviews_after_insert','trg_users_before_update')")->fetchColumn();
    return (int) $fn === 4 && (int) $tr === 3;
}

/** Creates or replaces the stored routines. A failure is logged and does not stop the site from loading. */
function rs_install_routines(PDO $pdo): void
{
    foreach (rs_routine_statements() as $sql) {
        try {
            $pdo->exec($sql);
        } catch (PDOException $ex) {
            error_log('RS routine not installed: ' . $ex->getMessage());
        }
    }
}

function rs_run_schema(PDO $pdo, bool $skipDbStatements = true): void
{
    rs_run_sql_file($pdo, $skipDbStatements);   // creates every missing table, seeds settings / admin / sample cars
    rs_migrate_legacy($pdo);                    // upgrades old column names
    rs_migrate_user_codes($pdo);                // gives every customer a unique 8-digit + 3-letter code
    rs_install_routines($pdo);                  // functions, procedures and triggers
}
