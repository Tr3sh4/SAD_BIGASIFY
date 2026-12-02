<?php
/**
 * Validates an uploaded image before it's saved to disk.
 * Checks extension AND real file content (not just the client-supplied name/type,
 * which is trivially spoofable) to block disguised executables (e.g. shell.php.jpg).
 */
function validate_uploaded_image(array $file): array {
    $allowedExt  = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $allowedMime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $maxSize     = 5 * 1024 * 1024; // 5MB

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload failed. Please try again.'];
    }

    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxSize) {
        return ['ok' => false, 'error' => 'Image must be under 5MB.'];
    }

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, GIF, or WEBP images are allowed.'];
    }

    if (!is_uploaded_file($file['tmp_name'] ?? '')) {
        return ['ok' => false, 'error' => 'Invalid upload.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, $allowedMime, true)) {
        return ['ok' => false, 'error' => 'File content is not a valid image.'];
    }

    // Belt-and-suspenders: confirm it actually decodes as an image.
    if (@getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'error' => 'File content is not a valid image.'];
    }

    return ['ok' => true, 'error' => '', 'ext' => $ext];
}

/**
 * Builds a safe, unpredictable filename for a validated upload — never trusts
 * the client-supplied name beyond the (already-validated) extension.
 */
function safe_upload_filename(string $ext): string {
    return bin2hex(random_bytes(16)) . '.' . $ext;
}
