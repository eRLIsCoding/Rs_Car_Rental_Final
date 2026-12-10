# RS CAR RENTAL (PHP + MySQL) — version 2: admin dashboard, payments, verification

The existing blue/navy design is kept. This version adds a full **Admin Dashboard**, a **simple sign-up** (email and password only), a dedicated **Account Verification** page where customers submit their personal information and identification documents for **administrator approval**, **bookings with GCash or onsite payment**, a **virtual calendar**, **car filters**, and a complete **customer profile**.

## Quick start (XAMPP / WAMP / Laragon)
1. Copy this folder to your web root, e.g. `C:\xampp\htdocs\rs-car-rental`.
2. Start **Apache** and **MySQL**.
3. phpMyAdmin → **Import** → choose `database.sql` → **Go** (creates database `rs_car_rental`, all tables, 12 sample cars, GCash settings and the default admin).
   * **Already imported version 1?** You do not have to do anything: the first time any page loads, `includes/schema.php`
     upgrades the old tables automatically (renames `fullname → full_name`, `pickup_date/return_date/status → start_date/end_date/booking_status`, adds the new columns/tables). Existing users stay; they get status "Not submitted" and can submit their documents from **Verification**. You can also re-import `database.sql` (it never deletes data).
4. Check `config/config.php` (default: user `root`, empty password, database `rs_car_rental`).
5. Open `http://localhost/rs-car-rental/`.

## Default admin login
| | |
|---|---|
| URL | `http://localhost/rs-car-rental/login.php` (same login page as customers) |
| Email | `admin@rscarrental.local` |
| Password | `Admin@12345` |

Admins go to **Admin Dashboard**, customers to the customer dashboard. **Change the password** at *Admin → Settings*.
Forgot it? In phpMyAdmin run: `UPDATE admins SET password='<hash>' WHERE id=1;` where `<hash>` comes from `php -r "echo password_hash('NewPassword1', PASSWORD_DEFAULT);"`.

## Admin pages (`/admin`)
| Page | What it does |
|---|---|
| `index.php` | Counters that need attention, latest bookings, shortcuts |
| `cars.php`, `car-form.php` | List, add, edit, delete, change availability, image upload (saved in `images/cars/`) |
| `calendar.php` | Month calendar: customer, car, dates, booking + payment status (colour coded); click a booking for details; overlap warning |
| `bookings.php`, `booking-view.php` | Search + filter (status, payment, method, car, dates); approve/reject payment, confirm, reject/cancel, complete, mark onsite paid |
| `verification.php` (admin) | Submitted accounts: review the personal information, ID type, ID and driver's license, then **Approve** a pending submission or **Reject** it with a reason (the customer sees the reason and can resubmit). An approved account can be revoked the same way |
| `users.php`, `user-view.php` | User records, search/filter, edit info, documents, deactivate/activate, history |
| `analytics.php` | Totals, revenue, pending payments, bookings by status/month, most booked cars, most active customers (all from MySQL) |
| `settings.php` | GCash name / number / instructions / down-payment %, admin password |

## Customer features
* `signup.php` — asks only for **email and password** (plus the Terms checkbox). The account starts as **Not submitted** and the customer is taken to the dashboard, where a one-time pop-up explains that verification is needed before booking, with **Complete Verification** and **I'll Do This Later** buttons.
* **Account verification** lives only in **Profile** (`profile.php#verification`): personal information (age calculated automatically), ID type, valid ID and driver's license. Statuses: **Not submitted → Pending → Approved**, or **Rejected** (with the admin's reason; the customer updates the details and resubmits). While **Pending** the form is locked. Status changes made by an admin appear automatically without a manual refresh.
* `dashboard.php` — shows the verification status and what it means for booking. The one-time pop-up after sign-up opens the verification section of the profile.
* `booking.php` — calendar date picker (booked dates are blocked) → review (server recalculates the total) → GCash down payment (details from admin + proof upload) or Onsite → submit. Accounts that are not approved see an **Administrator approval required** notice instead of the booking form.
* `booking-confirmation.php` — live status, upload/replace payment proof when rejected or missing, rate the car after completion.
* `calendar.php` — availability calendar per car. `gallery.php` — filters by type, brand, price, transmission, seats, availability, search and sort (all in MySQL).
* `profile.php` — edit info, profile picture, **account verification** (submit details and documents), password, booking history. Log Out asks for confirmation.

## Verification and booking rules
* Only accounts with status **Approved** can create a booking. The rule lives in one function, `user_can_book()` (`includes/functions.php`), and is checked by `booking.php` both when the page is opened and again inside the booking transaction (with the account row locked), so a rejection made at the same moment still blocks the booking.
* Pending, Rejected and Not-submitted accounts cannot book. They see the reason and what to do next.
* Approval only applies to a submission that is **Pending**, and the personal information must be complete. A rejection requires a reason.
* The database keeps the value `Verified`; people see it as **Approved**.

## Booking / payment flow
* Booking submitted → **Pending**. Admin confirms or rejects (reject = status *Cancelled* with a reason shown to the customer).
* **GCash**: payment = *Unpaid* → customer uploads proof → *Pending* → admin **Approve** (booking becomes **Confirmed**) or **Reject** (customer re-uploads).
  A GCash booking cannot be confirmed before its payment is approved. Nothing is ever auto-approved.
* **Onsite**: admin confirms the booking; payment stays *Unpaid* until the admin clicks **Mark Paid Onsite**.
* After the return date, Confirmed bookings become **Completed** automatically (admin can also do it manually).
* Pending + Confirmed bookings block the car for those dates; the return day can be the next customer's pick-up day.

## Security notes
Prepared statements everywhere; `password_hash/verify`; sessions with regenerated IDs; CSRF token on every POST form;
admin pages checked by `includes/admin_check.php`; customer pages by `includes/auth_check.php`; customers can only open their own
bookings/files. Uploads are checked on the server (size limit, file type from the file's real header, valid image), renamed to random
names and stored in `storage/uploads/` — blocked from direct web access, served only by `file.php` to the owner and admins.
The verification status is read from the database on every request, and the booking rule is enforced on the server, not only in the page.

## Configuration (`config/config.php`)
`DB_*` (database), `UPLOAD_MAX_MB` (5), `MIN_AGE` (18), `MAX_RENTAL_DAYS`, `REMEMBER_DAYS`, Google keys, `APP_DEBUG` (set `false` on a live server).
Booking always requires an approved account; there is no setting that turns this off.
If uploads fail on WAMP, raise `upload_max_filesize` / `post_max_size` in php.ini (the included `.htaccess` / `.user.ini` try to do it).

## Limitations
* GCash is manual (screenshot checked by an admin); there is no payment gateway / automatic verification.
* No emails/SMS: notifications appear on the customer dashboard only. "Forgot password" email reset needs an SMTP server.
* Admin accounts are created in the database (one default admin); there is no admin-management page.
* Google sign-in still needs your own OAuth keys.
