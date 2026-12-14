<?php
require_once 'config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: auth/login.php");
    exit;
}

$current_role = $_SESSION['role'] ?? 'student';
if ($current_role !== 'admin') {
    die("หน้านี้สำหรับผู้ดูแลระบบ (Admin) เท่านั้น <a href='index.php'>กลับหน้าหลัก</a>");
}

// 1. นับจำนวนผู้ใช้เพศชายในระบบ
$maleStmt = $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE LOWER(TRIM(COALESCE(gender, ''))) IN ('male', 'm', 'ชาย', 'ผู้ชาย')
");
$male_count = intval($maleStmt->fetchColumn());

$totalUsersStmt = $pdo->query("SELECT COUNT(*) FROM users");
$total_users = intval($totalUsersStmt->fetchColumn());

// 2. นับจำนวนครั้งที่มีการซื้อ
$purchaseCountStmt = $pdo->query("
    SELECT COUNT(*)
    FROM orders
    WHERE payment_status IN ('verifying', 'paid', 'completed')
");
$purchase_count = intval($purchaseCountStmt->fetchColumn());

$completedCountStmt = $pdo->query("
    SELECT COUNT(*)
    FROM orders
    WHERE payment_status = 'completed'
");
$completed_count = intval($completedCountStmt->fetchColumn());

// 3. รายได้รวมทั้งหมด และ 4. ส่วนแบ่ง/ค่าธรรมเนียมจำลองทั้งหมดของแพลตฟอร์ม
$revenueStmt = $pdo->query("
    SELECT
        COALESCE(SUM(CASE WHEN payment_status IN ('paid', 'completed') THEN final_price ELSE 0 END), 0) AS realized_revenue,
        COALESCE(SUM(CASE WHEN payment_status IN ('verifying', 'paid', 'completed') THEN final_price ELSE 0 END), 0) AS active_revenue,
        COALESCE(SUM(CASE WHEN payment_status IN ('paid', 'completed') THEN platform_fee ELSE 0 END), 0) AS realized_platform_share,
        COALESCE(SUM(CASE WHEN payment_status IN ('verifying', 'paid', 'completed') THEN platform_fee ELSE 0 END), 0) AS active_platform_share
    FROM orders
");
$stats = $revenueStmt->fetch();

$realized_revenue        = floatval($stats['realized_revenue'] ?? 0);
$active_revenue          = floatval($stats['active_revenue'] ?? 0);
$realized_platform_share = floatval($stats['realized_platform_share'] ?? 0);
$active_platform_share   = floatval($stats['active_platform_share'] ?? 0);

$recentOrdersStmt = $pdo->query("
    SELECT o.order_id, o.final_price, o.platform_fee, o.total_amount, o.payment_status, o.created_at,
           p.title AS product_title,
           buyer.full_name AS buyer_name,
           seller.full_name AS seller_name
    FROM orders o
    JOIN products p ON o.product_id = p.product_id
    JOIN users buyer ON o.buyer_id = buyer.user_id
    JOIN users seller ON p.seller_id = seller.user_id
    ORDER BY o.created_at DESC
    LIMIT 15
");
$recent_orders = $recentOrdersStmt->fetchAll();

$statusLabels = [
    'pending'   => ['รอชำระเงิน', 'bg-secondary'],
    'verifying' => ['รอตรวจสลิป', 'bg-warning text-dark'],
    'paid'      => ['ชำระแล้ว', 'bg-info text-dark'],
    'completed' => ['สำเร็จ', 'bg-success'],
    'cancelled' => ['ยกเลิก', 'bg-danger']
];
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - สรุปยอดรวม DormMarket</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php">DormMarket RERU • Admin</a>
        <div class="d-flex gap-2 flex-wrap">
            <a href="index.php" class="btn btn-outline-light btn-sm">หน้าร้านค้า</a>
            <a href="my_orders.php" class="btn btn-warning btn-sm fw-semibold text-dark">ตรวจสลิป / คำสั่งซื้อ</a>
            <a href="auth/logout.php" class="btn btn-outline-danger btn-sm">ออกจากระบบ</a>
        </div>
    </div>
</nav>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold mb-0">แดชบอร์ดสรุปภาพรวมและยอดทั้งหมดของระบบ</h4>
            <div class="text-muted small">ระบบต้นแบบเพื่อการศึกษา • ตัวเลขรายได้และส่วนแบ่งของระบบแสดงในรูปแบบข้อมูลจำลองเพื่อวิเคราะห์โมเดลธุรกิจ</div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm rounded-4 p-4 h-100">
                <div class="text-muted small mb-1">จำนวนผู้ชายในระบบ</div>
                <div class="fs-2 fw-bold text-primary"><?php echo number_format($male_count); ?> <span class="fs-6 fw-normal text-muted">คน</span></div>
                <div class="small text-muted mt-1">จากสมาชิกทั้งหมด <?php echo number_format($total_users); ?> คน</div>
            </div>
        </div>

        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm rounded-4 p-4 h-100">
                <div class="text-muted small mb-1">จำนวนครั้งที่มีการซื้อ</div>
                <div class="fs-2 fw-bold text-dark"><?php echo number_format($purchase_count); ?> <span class="fs-6 fw-normal text-muted">ครั้ง</span></div>
                <div class="small text-muted mt-1">เสร็จสมบูรณ์แล้ว <?php echo number_format($completed_count); ?> ครั้ง</div>
            </div>
        </div>

        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm rounded-4 p-4 h-100">
                <div class="text-muted small mb-1">รายได้รวมทั้งหมด (จำลอง)</div>
                <div class="fs-2 fw-bold text-success"><?php echo number_format($realized_revenue, 2); ?> <span class="fs-6 fw-normal text-muted">บ.</span></div>
                <div class="small text-muted mt-1">รวมรอตรวจสลิป: <?php echo number_format($active_revenue, 2); ?> บ.</div>
            </div>
        </div>

        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm rounded-4 p-4 h-100">
                <div class="text-muted small mb-1">ส่วนแบ่งทั้งหมดของระบบ (จำลอง)</div>
                <div class="fs-2 fw-bold text-dark"><?php echo number_format($realized_platform_share, 2); ?> <span class="fs-6 fw-normal text-muted">บ.</span></div>
                <div class="small text-muted mt-1">รวมรอตรวจสลิป: <?php echo number_format($active_platform_share, 2); ?> บ.</div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 p-4">
        <h5 class="fw-bold mb-3">รายการคำสั่งซื้อล่าสุดในระบบ</h5>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#ID</th>
                        <th>สินค้า</th>
                        <th>ผู้ซื้อ</th>
                        <th>ผู้ขาย</th>
                        <th class="text-end">ยอดสินค้า</th>
                        <th class="text-end">ส่วนแบ่งจำลอง</th>
                        <th>สถานะ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_orders)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">ยังไม่มีรายการคำสั่งซื้อ</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recent_orders as $ro): ?>
                            <?php $st = $statusLabels[$ro['payment_status']] ?? [$ro['payment_status'], 'bg-secondary']; ?>
                            <tr>
                                <td>#<?php echo $ro['order_id']; ?></td>
                                <td class="fw-semibold"><?php echo htmlspecialchars($ro['product_title']); ?></td>
                                <td><?php echo htmlspecialchars($ro['buyer_name']); ?></td>
                                <td><?php echo htmlspecialchars($ro['seller_name']); ?></td>
                                <td class="text-end"><?php echo number_format($ro['final_price'], 2); ?> บ.</td>
                                <td class="text-end text-primary fw-semibold"><?php echo number_format($ro['platform_fee'], 2); ?> บ.</td>
                                <td><span class="badge <?php echo $st[1]; ?>"><?php echo $st[0]; ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>