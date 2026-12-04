<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'db.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$role = $_SESSION['role'] ?? $_SESSION['user_role'] ?? '';
$isAdmin = !empty($_SESSION['admin_logged_in']) || strtolower((string)$role) === 'admin';
$currentUserId = (int)($_SESSION['user_id'] ?? $_SESSION['admin_id'] ?? 0);

// users टेबलबाट खाताहरू तान्ने
// (तपाईंको टेबल/कलमको नाम फरक भए त्यही अनुसार मिलाउनुहोस्)
$sql = "SELECT * FROM `users` ORDER BY `id` DESC";
$result = $conn->query($sql);

$msg = $_GET['msg'] ?? '';
$alertText = '';
if ($msg === 'user_deleted') {
    $alertText = 'खाता सफलतापूर्वक डिलिट गरियो।';
} elseif ($msg === 'cannot_delete_self') {
    $alertText = 'आफ्नै चालु खाता डिलिट गर्न मिल्दैन।';
} elseif ($msg === 'user_not_found') {
    $alertText = 'खाता भेटिएन।';
} elseif ($msg === 'invalid_user') {
    $alertText = 'अमान्य User ID।';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Customer Accounts</title>
    <style>
        body { background:#090d16; color:#e2e8f0; font-family:system-ui, sans-serif; margin:0; padding:24px; }
        .wrap { max-width:1250px; margin:0 auto; }
        .alert { padding:11px 16px; border-radius:10px; background:#111827; border:1px solid #1e293b; color:#6ee7b7; margin-bottom:16px; font-size:14px; }
        .table-card { background:#0b1120; border:1px solid #1e293b; border-radius:14px; overflow:hidden; }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:15px 18px; text-align:left; border-bottom:1px solid #172033; font-size:14px; vertical-align:middle; }
        th { background:#0d1322; color:#94a3b8; font-size:12px; letter-spacing:0.05em; text-transform:uppercase; }
        tr:last-child td { border-bottom:none; }
        .uid { color:#60a5fa; font-weight:700; }
        .phone { color:#38bdf8; }
        .muted { color:#94a3b8; font-size:13px; }
        .btn-del { background:#ef4444; color:#fff; border:none; padding:7px 13px; border-radius:8px; font-size:12px; font-weight:600; cursor:pointer; }
        .btn-del:hover { background:#dc2626; }
    </style>
</head>
<body>
<div class="wrap">
    <?php if ($alertText !== ''): ?>
        <div class="alert"><?= htmlspecialchars($alertText) ?></div>
    <?php endif; ?>

    <div class="table-card">
        <table>
            <thead>
                <tr>
                    <th>USER ID</th>
                    <th>NAME</th>
                    <th>EMAIL ADDRESS</th>
                    <th>PHONE</th>
                    <th>REGISTERED DATE</th>
                    <th>ACTION</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($result && $result->num_rows > 0): ?>
                <?php while ($user = $result->fetch_assoc()): ?>
                    <?php
                    $uid = (int)($user['id'] ?? 0);
                    $name = $user['name'] ?? $user['full_name'] ?? '';
                    $email = $user['email'] ?? '';
                    $phone = !empty($user['phone']) ? $user['phone'] : 'N/A';
                    $rawDate = $user['created_at'] ?? $user['registered_at'] ?? '';
                    $formattedDate = $rawDate ? date('M d, Y', strtotime($rawDate)) : '';
                    $isSelf = ($currentUserId > 0 && $uid === $currentUserId);
                    ?>
                    <tr>
                        <td class="uid">#<?= $uid ?></td>
                        <td><strong><?= htmlspecialchars($name) ?></strong></td>
                        <td><?= htmlspecialchars($email) ?></td>
                        <td class="phone"><?= htmlspecialchars($phone) ?></td>
                        <td><?= htmlspecialchars($formattedDate) ?></td>
                        <td>
                            <?php if ($isAdmin && !$isSelf): ?>
                                <form method="POST" action="delete_user.php"
                                      onsubmit="return confirm('के तपाईं <?= htmlspecialchars($email) ?> (#<?= $uid ?>) खाता स्थायी रूपमा डिलिट गर्न चाहनुहुन्छ?');"
                                      style="display:inline-block; margin:0;">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                                    <button type="submit" class="btn-del">Delete</button>
                                </form>
                            <?php elseif ($isSelf): ?>
                                <span class="muted">Current Account</span>
                            <?php else: ?>
                                <span class="muted">Admin Only</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" class="muted" style="text-align:center; padding:24px;">कुनै खाता भेटिएन।</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>