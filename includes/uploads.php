<?php
/**
 * Secure file uploads.
 *  - The file TYPE is detected from the file's first bytes (magic numbers), never from the name or the browser's MIME type.
 *  - Files are stored under a random name (32 hex characters + detected extension); the original name is discarded.
 *  - IDs, licences, profile photos and payment proofs go to storage/uploads/* (blocked by .htaccess, served by file.php only).
 *  - Car photos go to images/cars/ because they are public.
 */

function upload_kinds(): array
{
    $img = ['jpg', 'png', 'webp'];
    $doc = ['jpg', 'png', 'webp', 'pdf'];
    return [
        'profile' => ['dir' => 'profiles', 'ext' => $img, 'label' => 'Profile picture'],
        'id'      => ['dir' => 'ids',      'ext' => $doc, 'label' => 'Valid ID'],
        'license' => ['dir' => 'licenses', 'ext' => $doc, 'label' => "Driver's license"],
        'proof'   => ['dir' => 'proofs',   'ext' => $doc, 'label' => 'Payment proof'],
        'car'     => ['dir' => null,       'ext' => $img, 'label' => 'Car image'],
    ];
}

function upload_dir(string $kind): string
{
    $k = upload_kinds()[$kind];
    return $k['dir'] === null
        ? dirname(__DIR__) . '/images/cars'
        : dirname(__DIR__) . '/storage/uploads/' . $k['dir'];
}

function upload_mime(string $ext): string
{
    return ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'][$ext] ?? 'application/octet-stream';
}

/** Detect jpg / png / webp / pdf from the file header. Returns null for anything else. */
function sniff_file_type(string $path): ?string
{
    $fh = @fopen($path, 'rb');
    if (!$fh) {
        return null;
    }
    $h = (string) fread($fh, 16);
    fclose($fh);
    if (strncmp($h, "\xFF\xD8\xFF", 3) === 0) {
        return 'jpg';
    }
    if (strncmp($h, "\x89PNG\r\n\x1a\n", 8) === 0) {
        return 'png';
    }
    if (strlen($h) >= 12 && substr($h, 0, 4) === 'RIFF' && substr($h, 8, 4) === 'WEBP') {
        return 'webp';
    }
    if (strncmp($h, '%PDF-', 5) === 0) {
        return 'pdf';
    }
    return null;
}

function upload_allowed_text(string $kind): string
{
    return in_array('pdf', upload_kinds()[$kind]['ext'], true) ? 'JPG, PNG, WEBP or PDF' : 'JPG, PNG or WEBP';
}

/**
 * Validate an uploaded file (nothing is saved yet).
 * Returns ['ok' => bool, 'empty' => bool, 'error' => string, 'tmp' => string, 'ext' => string, 'name' => string]
 * 'empty' = no file was chosen (ok when the file is optional).
 */
function check_upload(string $field, string $kind, bool $required): array
{
    $res   = ['ok' => false, 'empty' => false, 'error' => '', 'tmp' => '', 'ext' => '', 'name' => ''];
    $k     = upload_kinds()[$kind];
    $label = $k['label'];
    $f     = $_FILES[$field] ?? null;

    if (!is_array($f) || !isset($f['error']) || is_array($f['error'])) {
        $res['empty'] = true;
        if ($required) {
            $res['error'] = $label . ' is required.';
        } else {
            $res['ok'] = true;
        }
        return $res;
    }
    $err = (int) $f['error'];
    if ($err === UPLOAD_ERR_NO_FILE) {
        $res['empty'] = true;
        if ($required) {
            $res['error'] = $label . ' is required.';
        } else {
            $res['ok'] = true;
        }
        return $res;
    }
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        $res['error'] = $label . ' is too large (maximum ' . UPLOAD_MAX_MB . ' MB).';
        return $res;
    }
    if ($err !== UPLOAD_ERR_OK) {
        $res['error'] = $label . ' could not be uploaded. Please try again.';
        return $res;
    }
    $tmp = (string) $f['tmp_name'];
    if (!is_uploaded_file($tmp)) {
        $res['error'] = $label . ' upload was not valid.';
        return $res;
    }
    $size = (int) $f['size'];
    if ($size <= 0 || $size > UPLOAD_MAX_MB * 1048576) {
        $res['error'] = $label . ' must be smaller than ' . UPLOAD_MAX_MB . ' MB.';
        return $res;
    }
    $ext = sniff_file_type($tmp);
    if ($ext === null || !in_array($ext, $k['ext'], true)) {
        $res['error'] = $label . ' must be a ' . upload_allowed_text($kind) . ' file.';
        return $res;
    }
    if ($ext !== 'pdf') {
        $info = @getimagesize($tmp);
        if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] > 12000 || $info[1] > 12000) {
            $res['error'] = $label . ' is not a valid image.';
            return $res;
        }
    }
    $res['ok']   = true;
    $res['tmp']  = $tmp;
    $res['ext']  = $ext;
    $res['name'] = preg_replace('/[^A-Za-z0-9._ -]/', '', basename((string) ($f['name'] ?? ''))) ?: 'file';
    return $res;
}

/** Move a validated upload into place. Returns the stored file name or null on failure. */
function store_upload(array $chk, string $kind): ?string
{
    if (empty($chk['ok']) || !empty($chk['empty'])) {
        return null;
    }
    $dir = upload_dir($kind);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return null;
    }
    $name = bin2hex(random_bytes(16)) . '.' . $chk['ext'];
    return @move_uploaded_file($chk['tmp'], $dir . '/' . $name) ? $name : null;
}

/** Delete a file this system created (random name pattern only, so seeded images such as car1.webp are never removed). */
function delete_upload(string $kind, ?string $name): void
{
    if ($name === null) {
        return;
    }
    $name = basename($name);
    if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $name)) {
        return;
    }
    $path = upload_dir($kind) . '/' . $name;
    if (is_file($path)) {
        @unlink($path);
    }
}

/** True when the request body was bigger than PHP's post_max_size (PHP then empties $_POST and $_FILES). */
function post_too_large(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}
