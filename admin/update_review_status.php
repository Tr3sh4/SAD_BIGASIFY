<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();

// ── Auth: admin only ──────────────────────────────────────────────
if (empty($_SESSION['loggedIn']) || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    // Support both AJAX (JSON) and form POST (redirect)
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
    } else {
        header('Location: /auth/login.php');
    }
    exit;
}
enforce_admin_idle_timeout();

require_once __DIR__ . '/../config/db_connect.php';
log_admin_access($conn);

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
          strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// ── Parse input (AJAX sends JSON, form sends POST) ────────────────
if ($isAjax) {
    header('Content-Type: application/json');
    $input     = json_decode(file_get_contents('php://input'), true) ?? [];
    $reviewId  = (int)($input['review_id'] ?? 0);
    $newStatus = trim($input['action']    ?? '');
} else {
    $reviewId  = (int)($_POST['review_id'] ?? 0);
    $newStatus = trim($_POST['action']     ?? '');
    $redirect  = trim($_POST['redirect']   ?? 'reviews.php');
}

// ── Validate ──────────────────────────────────────────────────────
$allowed = ['approved', 'blocked'];
if (!$reviewId || !in_array($newStatus, $allowed, true)) {
    if ($isAjax) {
        echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    } else {
        header('Location: ' . ($redirect ?? 'reviews.php') . '&error=invalid');
    }
    exit;
}

// ── Update ────────────────────────────────────────────────────────
$stmt = $conn->prepare("UPDATE product_reviews SET status = ?, updated_at = NOW() WHERE id = ?");
$stmt->bind_param("si", $newStatus, $reviewId);
$ok = $stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();

// ── Fetch updated row for AJAX response ───────────────────────────
$updatedReview = null;
if ($ok && $isAjax) {
    $sel = $conn->prepare("
        SELECT pr.id, pr.product_id, pr.user_id, pr.rating, pr.comment, pr.status,
               pr.created_at, pr.updated_at,
               p.name  AS product_name,
               CONCAT(u.first_name, ' ', u.last_name) AS user_name,
               u.email
        FROM   product_reviews pr
        JOIN   products p ON pr.product_id = p.id
        JOIN   users    u ON pr.user_id    = u.id
        WHERE  pr.id = ?
        LIMIT  1
    ");
    $sel->bind_param("i", $reviewId);
    $sel->execute();
    $updatedReview = $sel->get_result()->fetch_assoc();
    $sel->close();
}

// ── Summary counts for live badge refresh ─────────────────────────
$counts = ['pending' => 0, 'approved' => 0, 'blocked' => 0, 'total' => 0];
if ($isAjax) {
    $cRes = $conn->query("SELECT status, COUNT(*) AS n FROM product_reviews GROUP BY status");
    while ($row = $cRes->fetch_assoc()) {
        $s = $row['status'];
        if (isset($counts[$s])) $counts[$s] = (int)$row['n'];
        $counts['total'] += (int)$row['n'];
    }
    $cRes->free();
}

$conn->close();

// ── Respond ───────────────────────────────────────────────────────
if ($isAjax) {
    echo json_encode([
        'success' => $ok && $affected > 0,
        'message' => $ok && $affected > 0
            ? 'Review marked as ' . $newStatus . '.'
            : ($ok ? 'No change — review already has that status.' : 'Database error.'),
        'new_status'  => $newStatus,
        'review'      => $updatedReview,
        'counts'      => $counts,
    ]);
} else {
    $msg = $ok ? 'updated' : 'error';
    $loc = preg_replace('/[&?]msg=[^&]*/', '', $redirect ?? 'reviews.php');
    $sep = str_contains($loc, '?') ? '&' : '?';
    header('Location: ' . $loc . $sep . 'msg=' . $msg);
}
exit;