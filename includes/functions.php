<?php
// ============================================
// Shared helper functions
// ============================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Clean user input before showing it back on a page
function e($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

// Redirect helper
function redirect($path) {
    header("Location: $path");
    exit;
}

// Is a vendor currently logged in?
function is_vendor_logged_in() {
    return isset($_SESSION['vendor_id']);
}

// Block access to vendor pages if not logged in
function require_vendor_login() {
    if (!is_vendor_logged_in()) {
        redirect('login.php');
    }
}

// Is an admin currently logged in?
function is_admin_logged_in() {
    return isset($_SESSION['admin_id']);
}

// Block access to admin pages if not logged in
function require_admin_login() {
    if (!is_admin_logged_in()) {
        redirect('login.php');
    }
}

// Flash message helpers (show a message once, on the next page)
// Optional $link_url / $link_label show a button inside the message (public site only)
function set_flash($type, $message, $link_url = null, $link_label = null) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    if ($link_url) {
        $_SESSION['flash']['link_url']   = $link_url;
        $_SESSION['flash']['link_label'] = $link_label ?: 'Open';
    }
}

function get_flash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// How many items are currently in the customer's request cart
function cart_count() {
    if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        return 0;
    }
    return array_sum($_SESSION['cart']);
}

/**
 * Validate and save a single uploaded image to assets/uploads.
 * Returns ['url' => 'assets/uploads/xyz.jpg', 'error' => null]
 * or      ['url' => null, 'error' => 'message']
 */
function save_uploaded_image(array $file, int $owner_id, string $prefix = 'img'): array {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['url' => null, 'error' => 'Photo could not be uploaded. Please try a smaller photo.'];
    }

    $allowed_types = ['image/jpeg', 'image/png', 'image/webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $max_size = 5 * 1024 * 1024; // 5MB

    if (!in_array($mime, $allowed_types, true)) {
        return ['url' => null, 'error' => 'Please upload photos only (JPG, PNG or WEBP).'];
    }
    if ($file['size'] > $max_size) {
        return ['url' => null, 'error' => 'One of the photos is too large. Please try a smaller photo.'];
    }

    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
    $filename = $prefix . '_' . $owner_id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destination = __DIR__ . '/../assets/uploads/' . $filename;

    if (move_uploaded_file($file['tmp_name'], $destination)) {
        return ['url' => 'assets/uploads/' . $filename, 'error' => null];
    }

    return ['url' => null, 'error' => 'Photo could not be saved. Please try again.'];
}
