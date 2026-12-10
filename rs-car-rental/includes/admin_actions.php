<?php
/**
 * Admin actions on bookings, payments and user verification.
 * Each function returns [bool $ok, string $message] and never trusts the caller:
 * statuses, conflicts and payment rules are all re-checked here, on the server.
 */

function admin_booking_row(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT b.*, c.car_name FROM bookings b JOIN cars c ON c.id = b.car_id WHERE b.id = ? LIMIT 1');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Booking actions: confirm | cancel (reject) | complete */
function admin_booking_action(PDO $pdo, int $id, string $action, string $note = ''): array
{
    $note = mb_substr(trim($note), 0, 500);
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $b = $st->fetch();
        if (!$b) {
            $pdo->rollBack();
            return [false, 'Booking not found.'];
        }
        $label = '#' . $id;

        if ($action === 'confirm') {
            if ($b['booking_status'] !== 'Pending') {
                $pdo->rollBack();
                return [false, "Only a Pending booking can be confirmed (booking $label is {$b['booking_status']})."];
            }
            if ($b['payment_method'] === 'GCash' && $b['payment_status'] !== 'Approved') {
                $pdo->rollBack();
                return [false, 'This is a GCash booking: verify and approve the payment first. Approving the payment confirms the booking.'];
            }
            if (car_has_conflict($pdo, (int) $b['car_id'], $b['start_date'], $b['end_date'], $id)) {
                $pdo->rollBack();
                return [false, 'Cannot confirm: another booking already uses this car on overlapping dates.'];
            }
            $pdo->prepare("UPDATE bookings SET booking_status = 'Confirmed', admin_note = NULL WHERE id = ?")->execute([$id]);
            notify((int) $b['user_id'], "Your booking $label has been confirmed.", 'booking-confirmation.php?id=' . $id);
            $pdo->commit();
            return [true, "Booking $label confirmed."];
        }

        if ($action === 'cancel') {
            if (!in_array($b['booking_status'], ['Pending', 'Confirmed'], true)) {
                $pdo->rollBack();
                return [false, "Booking $label is already {$b['booking_status']}."];
            }
            if ($note === '') {
                $pdo->rollBack();
                return [false, 'Please enter a reason for rejecting / cancelling the booking.'];
            }
            $pdo->prepare("UPDATE bookings SET booking_status = 'Cancelled', admin_note = ? WHERE id = ?")->execute([$note, $id]);
            notify((int) $b['user_id'], "Your booking $label was cancelled by RS Car Rental. Reason: $note", 'booking-confirmation.php?id=' . $id);
            $pdo->commit();
            return [true, "Booking $label cancelled."];
        }

        if ($action === 'complete') {
            if ($b['booking_status'] !== 'Confirmed') {
                $pdo->rollBack();
                return [false, 'Only a Confirmed booking can be marked as completed.'];
            }
            $pdo->prepare("UPDATE bookings SET booking_status = 'Completed' WHERE id = ?")->execute([$id]);
            notify((int) $b['user_id'], "Your rental $label is complete. Thank you! You can now rate the car.", 'booking-confirmation.php?id=' . $id);
            $pdo->commit();
            return [true, "Booking $label marked as completed."];
        }

        $pdo->rollBack();
        return [false, 'Unknown action.'];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return [false, APP_DEBUG ? 'Error: ' . $ex->getMessage() : 'Something went wrong. Please try again.'];
    }
}

/** Payment actions: approve | reject | mark_paid (onsite cash received) | mark_unpaid (undo onsite) */
function admin_payment_action(PDO $pdo, int $id, string $action, int $adminId, string $note = ''): array
{
    $note = mb_substr(trim($note), 0, 500);
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $b = $st->fetch();
        if (!$b) {
            $pdo->rollBack();
            return [false, 'Booking not found.'];
        }
        $label = '#' . $id;
        if (in_array($b['booking_status'], ['Cancelled', 'Completed'], true) && $action !== 'mark_paid') {
            $pdo->rollBack();
            return [false, "Booking $label is {$b['booking_status']}; its payment can no longer be changed."];
        }

        // the latest payment record (if any)
        $pst = $pdo->prepare('SELECT id FROM payments WHERE booking_id = ? ORDER BY id DESC LIMIT 1');
        $pst->execute([$id]);
        $payId = (int) $pst->fetchColumn();

        if ($action === 'approve' || $action === 'reject') {
            if ($b['payment_method'] !== 'GCash') {
                $pdo->rollBack();
                return [false, 'Only GCash payments have proofs to approve. Use "Mark as paid" for onsite payments.'];
            }
            if ($b['payment_status'] !== 'Pending' || !$b['payment_proof']) {
                $pdo->rollBack();
                return [false, 'There is no pending payment proof to review for this booking.'];
            }
            if ($action === 'approve') {
                $conflict = $b['booking_status'] === 'Pending'
                    && car_has_conflict($pdo, (int) $b['car_id'], $b['start_date'], $b['end_date'], $id);
                if ($conflict) {
                    $pdo->rollBack();
                    return [false, 'Cannot approve: another booking uses this car on overlapping dates.'];
                }
                $pdo->prepare("UPDATE bookings SET payment_status = 'Approved' WHERE id = ?")->execute([$id]);
                if ($payId) {
                    $pdo->prepare("UPDATE payments SET status = 'Approved', reviewed_by = ?, reviewed_at = ? WHERE id = ?")
                        ->execute([$adminId, date('Y-m-d H:i:s'), $payId]);
                }
                $msg = "Payment for booking $label approved.";
                if ($b['booking_status'] === 'Pending') {
                    $pdo->prepare("UPDATE bookings SET booking_status = 'Confirmed', admin_note = NULL WHERE id = ?")->execute([$id]);
                    $msg .= ' The booking is now Confirmed.';
                    notify((int) $b['user_id'], "Your GCash payment for booking $label was approved and your booking is confirmed.", 'booking-confirmation.php?id=' . $id);
                } else {
                    notify((int) $b['user_id'], "Your GCash payment for booking $label was approved.", 'booking-confirmation.php?id=' . $id);
                }
                $pdo->commit();
                return [true, $msg];
            }
            if ($note === '') {
                $pdo->rollBack();
                return [false, 'Please enter a reason for rejecting the payment proof.'];
            }
            $pdo->prepare("UPDATE bookings SET payment_status = 'Rejected', admin_note = ? WHERE id = ?")->execute([$note, $id]);
            if ($payId) {
                $pdo->prepare("UPDATE payments SET status = 'Rejected', admin_note = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?")
                    ->execute([$note, $adminId, date('Y-m-d H:i:s'), $payId]);
            }
            notify((int) $b['user_id'], "Your payment proof for booking $label was rejected: $note. Please upload a new proof.", 'booking-confirmation.php?id=' . $id);
            $pdo->commit();
            return [true, "Payment proof for booking $label rejected. The customer can upload a new one."];
        }

        if ($action === 'mark_paid' || $action === 'mark_unpaid') {
            if ($b['payment_method'] !== 'Onsite') {
                $pdo->rollBack();
                return [false, 'This option is only for Onsite payments. GCash payments are approved from the payment proof.'];
            }
            if ($b['booking_status'] === 'Cancelled') {
                $pdo->rollBack();
                return [false, 'A cancelled booking cannot be marked as paid.'];
            }
            $new = $action === 'mark_paid' ? 'Approved' : 'Unpaid';
            $pdo->prepare('UPDATE bookings SET payment_status = ? WHERE id = ?')->execute([$new, $id]);
            if ($action === 'mark_paid') {
                $amount = (float) $b['total_price'];
                $pdo->prepare("INSERT INTO payments (booking_id, method, amount, proof, status, reviewed_by, reviewed_at) VALUES (?, 'Onsite', ?, NULL, 'Approved', ?, ?)")
                    ->execute([$id, $amount, $adminId, date('Y-m-d H:i:s')]);
                notify((int) $b['user_id'], "Your onsite payment for booking $label was recorded. Thank you!", 'booking-confirmation.php?id=' . $id);
            }
            $pdo->commit();
            return [true, $action === 'mark_paid' ? "Booking $label marked as paid onsite." : "Booking $label marked as unpaid."];
        }

        $pdo->rollBack();
        return [false, 'Unknown action.'];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return [false, APP_DEBUG ? 'Error: ' . $ex->getMessage() : 'Something went wrong. Please try again.'];
    }
}

/**
 * Verification actions:
 *   verify -> approve a submission that is waiting for review (status Pending)
 *   reject -> reject a submission that is Pending, or revoke an approval (status Verified); a reason is required
 */
function admin_verification_action(PDO $pdo, int $userId, string $action, int $adminId, string $reason = ''): array
{
    $reason = mb_substr(trim($reason), 0, 500);
    $st = $pdo->prepare('SELECT id, full_name, birthday, phone, valid_id_type, verification_status, valid_id, drivers_license FROM users WHERE id = ? LIMIT 1');
    $st->execute([$userId]);
    $u = $st->fetch();
    if (!$u) {
        return [false, 'User not found.'];
    }
    if ($u['verification_status'] === 'Unsubmitted' || !$u['valid_id'] || !$u['drivers_license']) {
        return [false, $u['full_name'] . ' has not submitted a valid ID and a driver\'s license yet.'];
    }
    if ($action === 'verify') {
        if ($u['verification_status'] !== 'Pending') {
            return [false, 'Only a submission that is waiting for review can be approved.'];
        }
        if (!$u['birthday'] || $u['phone'] === null || $u['phone'] === '' || !$u['valid_id_type']) {
            return [false, $u['full_name'] . ' has not completed the personal information on their verification form.'];
        }
        $pdo->prepare("UPDATE users SET verification_status = 'Verified', rejection_reason = NULL, verified_at = ? WHERE id = ?")
            ->execute([date('Y-m-d H:i:s'), $userId]);
        $pdo->prepare("INSERT INTO verification_records (user_id, status, reason, admin_id) VALUES (?, 'Verified', NULL, ?)")->execute([$userId, $adminId]);
        notify($userId, 'Your account has been approved. You can now book cars!', 'gallery.php');
        return [true, $u['full_name'] . ' is approved.'];
    }
    if ($action === 'reject') {
        if (!in_array($u['verification_status'], ['Pending', 'Verified'], true)) {
            return [false, 'This verification is already rejected. The customer must resubmit first.'];
        }
        if ($reason === '') {
            return [false, 'Please enter the reason for rejecting this verification.'];
        }
        $pdo->prepare("UPDATE users SET verification_status = 'Rejected', rejection_reason = ?, verified_at = NULL WHERE id = ?")->execute([$reason, $userId]);
        $pdo->prepare("INSERT INTO verification_records (user_id, status, reason, admin_id) VALUES (?, 'Rejected', ?, ?)")->execute([$userId, $reason, $adminId]);
        notify($userId, 'Your verification was rejected: ' . $reason . ' Please update your details and resubmit your documents.', 'profile.php#verification');
        return [true, 'Verification rejected for ' . $u['full_name'] . '.'];
    }
    return [false, 'Unknown action.'];
}

/**
 * Shared POST handler for booking buttons (used by bookings.php, booking-view.php and calendar.php).
 * Form fields: action, booking_id, note (optional reason). Redirects back when done.
 */
function admin_handle_booking_post(PDO $pdo, int $adminId, string $backTo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    if (!csrf_check()) {
        flash_set('bad', 'Your session expired. Please try again.');
        redirect($backTo);
    }
    $id     = (int) ($_POST['booking_id'] ?? 0);
    $action = req_str($_POST, 'action');
    $note   = (string) ($_POST['note'] ?? '');
    if (in_array($action, ['confirm', 'cancel', 'complete'], true)) {
        [$ok, $msg] = admin_booking_action($pdo, $id, $action, $note);
    } elseif (in_array($action, ['approve_payment', 'reject_payment', 'mark_paid', 'mark_unpaid'], true)) {
        $map = ['approve_payment' => 'approve', 'reject_payment' => 'reject', 'mark_paid' => 'mark_paid', 'mark_unpaid' => 'mark_unpaid'];
        [$ok, $msg] = admin_payment_action($pdo, $id, $map[$action], $adminId, $note);
    } else {
        return;
    }
    flash_set($ok ? 'good' : 'bad', $msg);
    redirect($backTo);
}

/** Buttons for one booking row/page. $b needs id, booking_status, payment_method, payment_status. */
function admin_booking_buttons(array $b, bool $small = true): string
{
    $cls = $small ? 'btn-xs' : 'btn-sm';
    $id  = (int) $b['id'];
    $f = function (string $action, string $label, string $style, string $extra = '') use ($id, $cls): string {
        return '<form method="post">' . csrf_field() . '<input type="hidden" name="booking_id" value="' . $id . '"><button class="btn ' . $style . ' ' . $cls . '" type="submit" name="action" value="' . $action . '" ' . $extra . '>' . e($label) . '</button></form>';
    };
    $out = '';
    $status = $b['booking_status'];
    if ($b['payment_method'] === 'GCash' && $b['payment_status'] === 'Pending' && in_array($status, ['Pending', 'Confirmed'], true)) {
        $out .= $f('approve_payment', 'Approve Payment', 'btn-chrome', 'data-confirm="Approve the GCash payment for booking #' . $id . '?' . ($status === 'Pending' ? ' The booking will also be confirmed.' : '') . '" data-confirm-title="Approve payment" data-confirm-ok="Approve"');
        $out .= $f('reject_payment', 'Reject Payment', 'btn-ghost btn-danger-o', 'data-danger data-confirm="Reject this payment proof? The customer will be asked to upload a new one." data-confirm-title="Reject payment" data-confirm-ok="Reject" data-prompt="Reason for rejecting the payment proof" data-prompt-name="note"');
    }
    if ($status === 'Pending' && !($b['payment_method'] === 'GCash' && $b['payment_status'] !== 'Approved')) {
        $out .= $f('confirm', 'Confirm Booking', 'btn-chrome', 'data-confirm="Confirm booking #' . $id . '?" data-confirm-title="Confirm booking" data-confirm-ok="Confirm"');
    }
    if ($status === 'Confirmed') {
        $out .= $f('complete', 'Mark Completed', 'btn-ghost', 'data-confirm="Mark booking #' . $id . ' as completed?" data-confirm-title="Complete booking" data-confirm-ok="Mark Completed"');
    }
    if ($b['payment_method'] === 'Onsite' && $status !== 'Cancelled') {
        $out .= $b['payment_status'] === 'Approved'
            ? $f('mark_unpaid', 'Mark Unpaid', 'btn-ghost', 'data-confirm="Mark this onsite booking as unpaid again?" data-confirm-title="Mark unpaid" data-confirm-ok="Mark Unpaid"')
            : $f('mark_paid', 'Mark Paid Onsite', 'btn-ghost', 'data-confirm="Record that the customer paid onsite for booking #' . $id . '?" data-confirm-title="Record payment" data-confirm-ok="Mark Paid"');
    }
    if (in_array($status, ['Pending', 'Confirmed'], true)) {
        $out .= $f('cancel', 'Reject / Cancel', 'btn-ghost btn-danger-o', 'data-danger data-confirm="Reject / cancel booking #' . $id . '? The customer will be notified." data-confirm-title="Cancel booking" data-confirm-ok="Cancel Booking" data-confirm-cancel="Keep" data-prompt="Reason (shown to the customer)" data-prompt-name="note"');
    }
    return $out;
}

/** POST handler for the Verify / Reject buttons (fields: action = verify|reject_verification, user_id, note). */
function admin_handle_verification_post(PDO $pdo, int $adminId, string $backTo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array(req_str($_POST, 'action'), ['verify', 'reject_verification'], true)) {
        return;
    }
    if (!csrf_check()) {
        flash_set('bad', 'Your session expired. Please try again.');
        redirect($backTo);
    }
    $action = req_str($_POST, 'action') === 'verify' ? 'verify' : 'reject';
    [$ok, $msg] = admin_verification_action($pdo, (int) ($_POST['user_id'] ?? 0), $action, $adminId, (string) ($_POST['note'] ?? ''));
    flash_set($ok ? 'good' : 'bad', $msg);
    redirect($backTo);
}

function admin_verification_buttons(array $u): string
{
    if ($u['verification_status'] === 'Unsubmitted' || empty($u['valid_id']) || empty($u['drivers_license'])) {
        return '';
    }
    $id = (int) $u['id'];
    $out = '';
    $form = function (string $action, string $label, string $style, string $attrs) use ($id): string {
        return '<form method="post">' . csrf_field() . '<input type="hidden" name="user_id" value="' . $id . '"><button class="btn ' . $style . ' btn-xs" type="submit" name="action" value="' . $action . '" ' . $attrs . '>' . e($label) . '</button></form>';
    };
    if ($u['verification_status'] === 'Pending') {
        $out .= $form('verify', 'Approve', 'btn-chrome', 'data-confirm="Approve ' . e($u['full_name']) . '? They will be able to book cars." data-confirm-title="Approve verification" data-confirm-ok="Approve"');
    }
    if (in_array($u['verification_status'], ['Pending', 'Verified'], true)) {
        $label = $u['verification_status'] === 'Verified' ? 'Revoke approval' : 'Reject';
        $out .= $form('reject_verification', $label, 'btn-ghost btn-danger-o', 'data-danger data-confirm="' . ($u['verification_status'] === 'Verified' ? 'Revoke the approval of ' : 'Reject the verification of ') . e($u['full_name']) . '? They will not be able to book until they resubmit." data-confirm-title="' . ($u['verification_status'] === 'Verified' ? 'Revoke approval' : 'Reject verification') . '" data-confirm-ok="' . $label . '" data-prompt="Reason (shown to the customer)" data-prompt-name="note"');
    }
    return $out;
}
