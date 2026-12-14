<?php
$current_page = basename($_SERVER['PHP_SELF']);
$nav_role     = $_SESSION['role'] ?? 'student';
$nav_user_id  = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;

// นับจำนวนรายการที่ต้องดำเนินการ (รอตรวจสลิปสำหรับผู้ขาย + รอชำระเงินสำหรับผู้ซื้อ)
$nav_action_count = 0;
if ($nav_user_id !== null && isset($pdo)) {
    try {
        $badgeStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM orders o
            JOIN products p ON o.product_id = p.product_id
            WHERE (p.seller_id = ? AND o.payment_status = 'verifying')
               OR (o.buyer_id = ? AND o.payment_status = 'pending')
        ");
        $badgeStmt->execute([$nav_user_id, $nav_user_id]);
        $nav_action_count = intval($badgeStmt->fetchColumn());
    } catch (Exception $e) {
        $nav_action_count = 0;
    }
}
?>
<nav class="navbar navbar-expand-lg navbar-dark navbar-custom sticky-top shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="index.php">
            <i class="bi bi-shop-window text-info"></i>
            <span>DormMarket RERU</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?php echo ($current_page === 'index.php') ? 'active fw-semibold' : ''; ?>" href="index.php">
                        <i class="bi bi-house-door me-1"></i>หน้าแรก
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo ($current_page === 'about.php') ? 'active fw-semibold' : ''; ?>" href="about.php">
                        <i class="bi bi-info-circle me-1"></i>เกี่ยวกับเรา
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo ($current_page === 'contact.php') ? 'active fw-semibold' : ''; ?>" href="contact.php">
                        <i class="bi bi-chat-dots me-1"></i>ติดต่อเรา
                    </a>
                </li>
            </ul>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <button type="button" class="theme-toggle-btn" onclick="toggleColorTheme()" title="สลับโหมดสี สว่าง / มืด">
                    <span id="theme-icon">🌙</span>
                    <span id="theme-label">โหมดมืด</span>
                </button>

                <?php if ($nav_user_id !== null): ?>
                    <a href="add_product.php" class="btn btn-primary btn-sm fw-semibold">
                        <i class="bi bi-plus-circle me-1"></i>ลงขาย / ประมูล
                    </a>
                    <div class="dropdown">
                        <button class="btn btn-outline-light btn-sm dropdown-toggle d-flex align-items-center gap-1 position-relative" type="button" data-bs-toggle="dropdown">
                            <i class="bi bi-person-circle"></i>
                            <span><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'ผู้ใช้งาน'); ?></span>
                            <?php if ($nav_action_count > 0): ?>
                                <span class="badge rounded-pill bg-danger ms-1"><?php echo $nav_action_count; ?></span>
                            <?php endif; ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow">
                            <li class="dropdown-header small">โซน: <?php echo htmlspecialchars($_SESSION['dorm_zone'] ?? '-'); ?></li>
                            <?php if ($nav_role === 'admin'): ?>
                                <li>
                                    <a class="dropdown-item fw-semibold text-primary <?php echo ($current_page === 'admin_dashboard.php') ? 'active text-white' : ''; ?>" href="admin_dashboard.php">
                                        <i class="bi bi-speedometer2 me-2"></i>สรุปยอด Admin
                                    </a>
                                </li>
                            <?php endif; ?>
                            <li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center <?php echo ($current_page === 'my_orders.php') ? 'active' : ''; ?>" href="my_orders.php">
                                    <span><i class="bi bi-bag-check me-2"></i>รายการของฉัน / ตรวจสลิป</span>
                                    <?php if ($nav_action_count > 0): ?>
                                        <span class="badge rounded-pill bg-danger ms-2"><?php echo $nav_action_count; ?></span>
                                    <?php endif; ?>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item <?php echo ($current_page === 'profile.php') ? 'active' : ''; ?>" href="profile.php">
                                    <i class="bi bi-person-gear me-2"></i>โปรไฟล์ของฉัน
                                </a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item text-danger" href="auth/logout.php">
                                    <i class="bi bi-box-arrow-right me-2"></i>ออกจากระบบ
                                </a>
                            </li>
                        </ul>
                    </div>
                <?php else: ?>
                    <a href="auth/login.php" class="btn btn-outline-light btn-sm">เข้าสู่ระบบ</a>
                    <a href="auth/register.php" class="btn btn-primary btn-sm fw-semibold">สมัครสมาชิก</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>