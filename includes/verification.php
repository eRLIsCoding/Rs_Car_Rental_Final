<?php
/**
 * Account verification helpers. Used only by profile.php (the verification process lives in the customer profile).
 *   Status flow:  Not submitted -> Pending (locked while under review) -> Approved (Verified) | Rejected (resubmit).
 *   Only an administrator changes Pending to Approved or Rejected (includes/admin_actions.php).
 */

/** Form values: the names are only pre-filled once the customer has submitted details (sign-up creates a temporary name). */
function verification_defaults(array $u): array
{
    $hasDetails = !empty($u['birthday']);
    return [
        'first_name' => $hasDetails ? (string) $u['first_name'] : '',
        'full_name'  => $hasDetails ? (string) $u['full_name'] : '',
        'birthday'   => (string) ($u['birthday'] ?? ''),
        'phone'      => (string) ($u['phone'] ?? ''),
        'id_type'    => (string) ($u['valid_id_type'] ?? ''),
    ];
}

/**
 * Handles the verification form POST. Fills $v (values) and $errs (field errors) by reference.
 * Returns ['ok' => bool, 'error' => string]. On success the caller redirects.
 */
function verification_handle_post(PDO $pdo, array $u, array &$v, array &$errs): array
{
    $uid    = (int) $u['id'];
    $nameRe = '/^[\p{L}][\p{L}\p{M}\s.\'-]*$/u';

    $v['first_name'] = trim(preg_replace('/\s+/', ' ', req_str($_POST, 'first_name')));
    $v['full_name']  = trim(preg_replace('/\s+/', ' ', req_str($_POST, 'full_name')));
    $v['birthday']   = req_str($_POST, 'birthday');
    $v['phone']      = req_str($_POST, 'phone');
    $v['id_type']    = req_str($_POST, 'id_type');

    if (mb_strlen($v['first_name']) < 2 || mb_strlen($v['first_name']) > 60 || !preg_match($nameRe, $v['first_name'])) {
        $errs['first_name'] = 'Enter your first name (letters only, at least 2 characters).';
    }
    if (mb_strlen($v['full_name']) < 3 || mb_strlen($v['full_name']) > 120 || !preg_match($nameRe, $v['full_name'])) {
        $errs['full_name'] = 'Enter your full name exactly as it appears on your ID.';
    }
    $bd  = parse_ymd($v['birthday']);
    $age = null;
    if (!$bd) {
        $errs['birthday'] = 'Choose your birthday.';
    } else {
        $age = calc_age($v['birthday']);
        if ($bd > new DateTimeImmutable('today')) {
            $errs['birthday'] = 'Your birthday cannot be in the future.';
        } elseif ($age < MIN_AGE) {
            $errs['birthday'] = 'You must be at least ' . MIN_AGE . ' years old to rent a car.';
        } elseif ($age > 100) {
            $errs['birthday'] = 'Please check your birthday.';
        }
    }
    if (!preg_match('/^[0-9+()\-\s]{7,30}$/', $v['phone']) || preg_match_all('/\d/', $v['phone']) < 7) {
        $errs['phone'] = 'Enter a valid contact number.';
    }
    if (!in_array($v['id_type'], ID_TYPES, true)) {
        $errs['id_type'] = 'Choose the type of ID you are uploading.';
    }

    // A document already on file is kept; a new file is only needed when there is none.
    $chkId  = check_upload('valid_id', 'id', empty($u['valid_id']));
    $chkLic = check_upload('drivers_license', 'license', empty($u['drivers_license']));
    if (!$chkId['ok'])  { $errs['valid_id'] = $chkId['error']; }
    if (!$chkLic['ok']) { $errs['drivers_license'] = $chkLic['error']; }

    if ($errs) {
        return ['ok' => false, 'error' => 'Please fix the highlighted fields.'];
    }

    $newId = $newLic = null;
    try {
        if (!$chkId['empty']) {
            $newId = store_upload($chkId, 'id');
            if (!$newId) { throw new RuntimeException('Could not save your valid ID. Please try again.'); }
        }
        if (!$chkLic['empty']) {
            $newLic = store_upload($chkLic, 'license');
            if (!$newLic) { throw new RuntimeException('Could not save your driver\'s license. Please try again.'); }
        }
        $pdo->beginTransaction();
        $pdo->prepare(
            "UPDATE users SET first_name = ?, full_name = ?, birthday = ?, phone = ?, valid_id_type = ?,
                    valid_id = ?, drivers_license = ?, verification_status = 'Pending',
                    rejection_reason = NULL, verified_at = NULL
              WHERE id = ?"
        )->execute([
            $v['first_name'], $v['full_name'], $v['birthday'], $v['phone'], $v['id_type'],
            $newId ?: $u['valid_id'], $newLic ?: $u['drivers_license'], $uid,
        ]);
        $pdo->prepare("INSERT INTO verification_records (user_id, status) VALUES (?, 'Submitted')")->execute([$uid]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        delete_upload('id', $newId);
        delete_upload('license', $newLic);
        $msg = $ex instanceof RuntimeException ? $ex->getMessage()
             : (APP_DEBUG ? 'Could not submit: ' . $ex->getMessage() : 'Could not submit your verification. Please try again.');
        return ['ok' => false, 'error' => $msg];
    }

    // the replaced files are no longer needed
    if ($newId)  { delete_upload('id', $u['valid_id']); }
    if ($newLic) { delete_upload('license', $u['drivers_license']); }
    return ['ok' => true, 'error' => ''];
}

/** Read-only view of what was submitted. */
function vf_summary(array $u): string
{
    $uid     = (int) $u['id'];
    $idLink  = $u['valid_id']        ? '<a class="lnk" target="_blank" rel="noopener" href="file.php?t=id&amp;u=' . $uid . '">View</a>' : '—';
    $licLink = $u['drivers_license'] ? '<a class="lnk" target="_blank" rel="noopener" href="file.php?t=license&amp;u=' . $uid . '">View</a>' : '—';
    $age     = $u['birthday'] ? ' (' . (int) calc_age($u['birthday']) . ' years old)' : '';
    return '<dl class="summary">'
        . '<div><dt>Full name</dt><dd>' . e($u['full_name']) . '</dd></div>'
        . '<div><dt>Birthday</dt><dd>' . ($u['birthday'] ? e(fmt_date($u['birthday'])) . e($age) : '—') . '</dd></div>'
        . '<div><dt>Contact number</dt><dd>' . ($u['phone'] ? e($u['phone']) : '—') . '</dd></div>'
        . '<div><dt>ID type</dt><dd>' . ($u['valid_id_type'] ? e($u['valid_id_type']) : '—') . '</dd></div>'
        . '<div><dt>Valid ID</dt><dd>' . $idLink . '</dd></div>'
        . '<div><dt>Driver\'s license</dt><dd>' . $licLink . '</dd></div>'
        . '</dl>';
}

/** The verification form: personal information and documents. */
function vf_form(array $v, array $errs, array $u, string $maxBirth): string
{
    $bad = fn(string $k): string => isset($errs[$k]) ? ' bad' : '';
    $err = fn(string $k): string => '<span class="err">' . e($errs[$k] ?? '') . '</span>';
    $needId  = empty($u['valid_id']);
    $needLic = empty($u['drivers_license']);
    $ageText = ($v['birthday'] !== '' && parse_ymd($v['birthday'])) ? (string) calc_age($v['birthday']) . ' years old' : '';

    $html  = '<form class="verify-form" method="post" action="profile.php#verification" enctype="multipart/form-data" id="verify-form" novalidate data-max-mb="' . (int) UPLOAD_MAX_MB . '">';
    $html .= csrf_field() . '<input type="hidden" name="action" value="verification">';
    $html .= '<h3>Personal information</h3><p class="muted small">Enter your details exactly as they appear on your ID.</p>';
    $html .= '<div class="two">'
           . '<div class="field' . $bad('first_name') . '"><label for="v_first_name">First name</label><input id="v_first_name" name="first_name" type="text" value="' . e($v['first_name']) . '" maxlength="60" autocomplete="given-name">' . $err('first_name') . '</div>'
           . '<div class="field' . $bad('full_name') . '"><label for="v_full_name">Full name</label><input id="v_full_name" name="full_name" type="text" value="' . e($v['full_name']) . '" maxlength="120" autocomplete="name" placeholder="First Middle Last">' . $err('full_name') . '</div>'
           . '</div>';
    $html .= '<div class="two">'
           . '<div class="field' . $bad('birthday') . '"><label for="v_birthday">Birthday</label><input id="v_birthday" name="birthday" type="date" max="' . e($maxBirth) . '" value="' . e($v['birthday']) . '" autocomplete="bday">' . $err('birthday') . '</div>'
           . '<div class="field"><label for="v_age">Age (automatic)</label><input id="v_age" type="text" value="' . e($ageText) . '" readonly tabindex="-1"></div>'
           . '</div>';
    $html .= '<div class="field' . $bad('phone') . '"><label for="v_phone">Contact number</label><input id="v_phone" name="phone" type="tel" value="' . e($v['phone']) . '" maxlength="30" autocomplete="tel" placeholder="09XX XXX XXXX">' . $err('phone') . '</div>';

    $html .= '<h3 style="margin-top:1.6rem">Identification documents</h3>';
    $html .= '<div class="field' . $bad('id_type') . '"><label for="v_id_type">ID type</label><select id="v_id_type" name="id_type"><option value="">Choose an ID type…</option>';
    foreach (ID_TYPES as $t) {
        $html .= '<option value="' . e($t) . '"' . ($v['id_type'] === $t ? ' selected' : '') . '>' . e($t) . '</option>';
    }
    $html .= '</select>' . $err('id_type') . '</div>';

    $html .= '<div class="doc-row">'
           . '<div class="field' . $bad('valid_id') . '"><label for="v_valid_id">Valid ID (' . e(upload_allowed_text('id')) . ')' . ($needId ? '' : ' — optional, to replace') . '</label><input id="v_valid_id" name="valid_id" type="file" accept="image/jpeg,image/png,image/webp,application/pdf">' . $err('valid_id')
           . '<p class="doc-cur">' . ($u['valid_id'] ? 'On file · <a target="_blank" rel="noopener" href="file.php?t=id&amp;u=' . (int) $u['id'] . '">view</a>' : 'Not uploaded yet') . '</p></div>'
           . '<div class="field' . $bad('drivers_license') . '"><label for="v_drivers_license">Driver\'s license (' . e(upload_allowed_text('license')) . ')' . ($needLic ? '' : ' — optional, to replace') . '</label><input id="v_drivers_license" name="drivers_license" type="file" accept="image/jpeg,image/png,image/webp,application/pdf">' . $err('drivers_license')
           . '<p class="doc-cur">' . ($u['drivers_license'] ? 'On file · <a target="_blank" rel="noopener" href="file.php?t=license&amp;u=' . (int) $u['id'] . '">view</a>' : 'Not uploaded yet') . '</p></div>'
           . '</div>';
    $html .= '<p class="muted small">Clear photos or scans, maximum ' . (int) UPLOAD_MAX_MB . ' MB per file. Documents are stored privately; only you and RS Car Rental staff can open them.</p>';
    return $html;
}
