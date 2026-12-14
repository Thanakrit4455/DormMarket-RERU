<?php
require_once 'config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: auth/login.php");
    exit;
}

$current_user_id = intval($_SESSION['user_id']);
$current_role    = $_SESSION['role'] ?? 'student';
$message = '';
$error   = '';

// จัดการปิดประกาศสินค้าของตนเอง (เฉพาะสินค้าที่ยังว่างและไม่มีออเดอร์ค้างอยู่)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['close_product_id'])) {
    $close_pid = intval($_POST['close_product_id']);
    try {
        $pStmt = $pdo->prepare("SELECT seller_id, status FROM products WHERE product_id = ?");
        $pStmt->execute([$close_pid]);
        $prodRow = $pStmt->fetch();

        if (!$prodRow) {
            throw new Exception("ไม่พบรายการสินค้านี้");
        }
        if (intval($prodRow['seller_id']) !== $current_user_id && $current_role !== 'admin') {
            throw new Exception("คุณไม่มีสิทธิ์ปิดประกาศสินค้านี้");
        }
        if ($prodRow['status'] !== 'available') {
            throw new Exception("สามารถปิดประกาศได้เฉพาะสินค้าที่อยู่ในสถานะพร้อมขายเท่านั้น");
        }

        $updClose = $pdo->prepare("UPDATE products SET status = 'closed' WHERE product_id = ?");
        $updClose->execute([$close_pid]);
        $message = "ปิดประกาศสินค้า #{$close_pid} เรียบร้อยแล้ว";
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_id'], $_POST['action'])) {
    $order_id = intval($_POST['order_id']);
    $action   = $_POST['action'];

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT o.*, p.seller_id, p.product_id
            FROM orders o
            JOIN products p ON o.product_id = p.product_id
            WHERE o.order_id = ? FOR UPDATE
        ");
        $stmt->execute([$order_id]);
        $order = $stmt->fetch();

        if (!$order) {
            throw new Exception("ไม่พบคำสั่งซื้อนี้");
        }

        $is_seller = (isset($order['seller_id']) && intval($order['seller_id']) === $current_user_id);
        $is_buyer  = (isset($order['buyer_id']) && intval($order['buyer_id']) === $current_user_id);
        $is_admin  = ($current_role === 'admin');

        if ($action === 'approve_slip' && ($is_seller || $is_admin)) {
            if ($order['payment_status'] !== 'verifying') {
                throw new Exception("คำสั่งซื้อนี้ไม่ได้อยู่ในสถานะรอตรวจสอบสลิป");
            }
            $upd = $pdo->prepare("UPDATE orders SET payment_status = 'paid' WHERE order_id = ?");
            $upd->execute([$order_id]);
            $message = "ตรวจสอบและอนุมัติสลิปคำสั่งซื้อ #{$order_id} เรียบร้อยแล้ว";

        } elseif ($action === 'complete_order' && ($is_seller || $is_buyer || $is_admin)) {
            if ($order['payment_status'] !== 'paid') {
                throw new Exception("ต้องอนุมัติการชำระเงินก่อนจึงจะยืนยันรับของ/ปิดการขายได้");
            }
            $updOrder = $pdo->prepare("UPDATE orders SET payment_status = 'completed' WHERE order_id = ?");
            $updOrder->execute([$order_id]);

            $updProd = $pdo->prepare("UPDATE products SET status = 'sold' WHERE product_id = ?");
            $updProd->execute([$order['product_id']]);
            $message = "ยืนยันการรับมอบและปิดการขายคำสั่งซื้อ #{$order_id} สำเร็จ";

        } elseif ($action === 'cancel_order' && ($is_seller || $is_buyer || $is_admin)) {
            if ($order['payment_status'] === 'completed') {
                throw new Exception("ไม่สามารถยกเลิกคำสั่งซื้อที่เสร็จสิ้นแล้วได้");
            }

            $updOrder = $pdo->prepare("UPDATE orders SET payment_status = 'cancelled' WHERE order_id = ?");
            $updOrder->execute([$order_id]);

            $updProd = $pdo->prepare("UPDATE products SET status = 'available' WHERE product_id = ?");
            $updProd->execute([$order['product_id']]);
            $message = "ยกเลิกคำสั่งซื้อ #{$order_id} และคืนสถานะสินค้าเป็นพร้อมขายแล้ว";

        } else {
            throw new Exception("ไม่มีสิทธิ์ดำเนินการตามคำสั่งนี้");
        }

        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
}

$sql = "
    SELECT o.*,
           p.seller_id,
           p.title AS product_title,
           p.description AS product_description,
           p.category AS product_category,
           p.image_path,
           p.timing_mode,
           p.pickup_schedule,
           p.status AS product_status,
           buyer.full_name AS buyer_name,
           buyer.student_id AS buyer_student_id,
           buyer.phone AS buyer_phone,
           buyer.dorm_zone AS buyer_dorm,
           seller.full_name AS seller_name,
           seller.student_id AS seller_student_id,
           seller.phone AS seller_phone,
           seller.dorm_zone AS seller_dorm
    FROM orders o
    JOIN products p ON o.product_id = p.product_id
    JOIN users buyer ON o.buyer_id = buyer.user_id
    JOIN users seller ON p.seller_id = seller.user_id
";
$params = [];

if ($current_role !== 'admin') {
    $sql .= " WHERE o.buyer_id = ? OR p.seller_id = ?";
    $params[] = $current_user_id;
    $params[] = $current_user_id;
}

$sql .= " ORDER BY o.created_at DESC";
$orderStmt = $pdo->prepare($sql);
$orderStmt->execute($params);
$orders = $orderStmt->fetchAll();

$myProdStmt = $pdo->prepare("
    SELECT p.*,
           (SELECT COUNT(*) FROM orders o WHERE o.product_id = p.product_id AND o.payment_status != 'cancelled') AS active_order_count
    FROM products p
    WHERE p.seller_id = ?
    ORDER BY p.created_at DESC
");
$myProdStmt->execute([$current_user_id]);
$myProducts = $myProdStmt->fetchAll();

$statusBadges = [
    'pending'   => ['รอชำระเงิน', 'bg-secondary'],
    'verifying' => ['รอตรวจสอบสลิป', 'bg-warning text-dark'],
    'paid'      => ['ชำระเงินแล้ว / รอนัดรับ', 'bg-info text-dark'],
    'completed' => ['เสร็จสมบูรณ์', 'bg-success'],
    'cancelled' => ['ยกเลิกแล้ว', 'bg-danger']
];

$productStatusBadges = [
    'available' => ['พร้อมขาย', 'bg-success'],
    'reserved'  => ['ถูกจองแล้ว', 'bg-warning text-dark'],
    'sold'      => ['ขายแล้ว', 'bg-dark'],
    'closed'    => ['ปิดรายการ', 'bg-secondary']
];
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รายการของฉันและการตรวจสอบ - DormMarket RERU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <?php include 'includes/theme_assets.php'; ?>
</head>
<body class="d-flex flex-column min-vh-100">
<?php include 'includes/navbar.php'; ?>

<div class="container py-4 flex-grow-1">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold mb-0"><i class="bi bi-bag-check me-2 text-primary"></i>รายการคำสั่งซื้อ การตรวจสอบ และสินค้าของฉัน</h4>
            <div class="text-muted small">
                บัญชี: <?php echo htmlspecialchars($_SESSION['full_name']); ?>
                • โซนหอพัก: <?php echo htmlspecialchars($_SESSION['dorm_zone']); ?>
            </div>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <h5 class="fw-bold mb-3"><i class="bi bi-receipt me-2"></i>รายการคำสั่งซื้อและการตรวจสอบสลิป</h5>
    <?php if (empty($orders)): ?>
        <div class="card border-0 shadow-sm rounded-4 p-4 text-center text-muted mb-4">
            ยังไม่มีรายการคำสั่งซื้อที่เกี่ยวข้องกับบัญชีของคุณครับ
        </div>
    <?php else: ?>
        <div class="row g-3 mb-5">
            <?php foreach ($orders as $ord): ?>
                <?php
                $badgeInfo = $statusBadges[$ord['payment_status']] ?? [$ord['payment_status'], 'bg-secondary'];
                $pBadge    = $productStatusBadges[$ord['product_status']] ?? [$ord['product_status'], 'bg-secondary'];
                $isSeller  = (isset($ord['seller_id']) && intval($ord['seller_id']) === $current_user_id);
                $isBuyer   = (isset($ord['buyer_id']) && intval($ord['buyer_id']) === $current_user_id);
                $canSeePhone = in_array($ord['payment_status'], ['paid', 'completed']) || ($current_role === 'admin');
                $simSellerNet = max(0, floatval($ord['final_price']) - floatval($ord['platform_fee']));
                ?>
                <div class="col-12">
                    <div class="card border-0 shadow-sm rounded-4 p-3 p-md-4">
                        <div class="row g-3 align-items-center">
                            <div class="col-md-2">
                                <img src="<?php echo htmlspecialchars($ord['image_path']); ?>" class="img-fluid rounded-3 border w-100" style="height: 110px; object-fit: cover;" alt="">
                            </div>

                            <div class="col-md-5">
                                <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                    <span class="fw-bold text-muted small">#<?php echo $ord['order_id']; ?></span>
                                    <span class="badge <?php echo $badgeInfo[1]; ?>">สถานะสั่งซื้อ: <?php echo $badgeInfo[0]; ?></span>
                                    <span class="badge <?php echo $pBadge[1]; ?>">สถานะสินค้า: <?php echo $pBadge[0]; ?></span>
                                    <?php if ($isSeller): ?>
                                        <span class="badge bg-primary">สินค้าของเรา (ผู้ขาย)</span>
                                    <?php endif; ?>
                                    <?php if ($isBuyer): ?>
                                        <span class="badge bg-dark">รายการที่เราซื้อ</span>
                                    <?php endif; ?>
                                </div>

                                <h5 class="fw-bold mb-1">
                                    <a href="product_detail.php?id=<?php echo $ord['product_id']; ?>" class="text-decoration-none">
                                        <?php echo htmlspecialchars($ord['product_title']); ?>
                                    </a>
                                </h5>

                                <div class="small text-muted">
                                    ผู้ซื้อ: <strong><?php echo htmlspecialchars($ord['buyer_name']); ?></strong> (<?php echo htmlspecialchars($ord['buyer_dorm']); ?>
                                    <?php if ($canSeePhone): ?>
                                        • โทร <?php echo htmlspecialchars($ord['buyer_phone']); ?>
                                    <?php endif; ?>)
                                </div>
                                <div class="small text-muted">
                                    ผู้ขาย: <strong><?php echo htmlspecialchars($ord['seller_name']); ?></strong> (<?php echo htmlspecialchars($ord['seller_dorm']); ?>
                                    <?php if ($canSeePhone): ?>
                                        • โทร <?php echo htmlspecialchars($ord['seller_phone']); ?>
                                    <?php endif; ?>)
                                </div>
                                <?php if (!$canSeePhone): ?>
                                    <div class="small text-secondary fst-italic mt-1">ระบบจะแสดงเบอร์โทรคู่สัญญาหลังอนุมัติการชำระเงินเรียบร้อยแล้ว</div>
                                <?php endif; ?>
                                <div class="small text-primary mt-1">
                                    <i class="bi bi-calendar-check me-1"></i>กำหนดนัดรับ: <?php echo htmlspecialchars($ord['pickup_schedule']); ?>
                                </div>
                            </div>

                            <div class="col-md-2">
                                <div class="fs-5 fw-bold text-primary"><?php echo number_format($ord['final_price'], 2); ?> บาท</div>
                                <div class="small text-muted">ส่วนแบ่งจำลอง <?php echo number_format($ord['platform_fee'], 2); ?> บ.</div>
                                <div class="small text-muted">รับสุทธิจำลอง <?php echo number_format($simSellerNet, 2); ?> บ.</div>
                                <?php if (!empty($ord['slip_image'])): ?>
                                    <a href="<?php echo htmlspecialchars($ord['slip_image']); ?>" target="_blank" class="btn btn-link btn-sm p-0 mt-1">
                                        <i class="bi bi-image me-1"></i>เปิดดูรูปสลิปจำลอง
                                    </a>
                                <?php endif; ?>
                            </div>

                            <div class="col-md-3 text-md-end">
                                <form method="POST" class="d-flex flex-wrap gap-2 justify-content-md-end">
                                    <input type="hidden" name="order_id" value="<?php echo $ord['order_id']; ?>">

                                    <?php if ($isBuyer && $ord['payment_status'] === 'pending'): ?>
                                        <a href="checkout.php?product_id=<?php echo $ord['product_id']; ?>" class="btn btn-success btn-sm fw-semibold">ชำระเงิน / แนบสลิป</a>
                                    <?php endif; ?>

                                    <?php if (($isSeller || $current_role === 'admin') && $ord['payment_status'] === 'verifying'): ?>
                                        <button type="submit" name="action" value="approve_slip" class="btn btn-success btn-sm">ตรวจสอบและอนุมัติสลิป</button>
                                    <?php endif; ?>

                                    <?php if (($isSeller || $isBuyer || $current_role === 'admin') && $ord['payment_status'] === 'paid'): ?>
                                        <button type="submit" name="action" value="complete_order" class="btn btn-primary btn-sm">ยืนยันรับของ/ปิดขาย</button>
                                    <?php endif; ?>

                                    <?php if (($isSeller || $isBuyer || $current_role === 'admin') && in_array($ord['payment_status'], ['pending', 'verifying', 'paid'])): ?>
                                        <button type="submit" name="action" value="cancel_order" class="btn btn-outline-danger btn-sm" onclick="return confirm('ยืนยันยกเลิกคำสั่งซื้อนี้?');">ยกเลิก</button>
                                    <?php endif; ?>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <h5 class="fw-bold mb-3"><i class="bi bi-box-seam me-2"></i>สินค้าทั้งหมดที่ฉันลงขาย (<?php echo count($myProducts); ?> รายการ)</h5>
    <?php if (empty($myProducts)): ?>
        <div class="card border-0 shadow-sm rounded-4 p-4 text-center text-muted">
            คุณยังไม่ได้ลงประกาศขายหรือประมูลสินค้าครับ
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($myProducts as $mp): ?>
                <?php $mpBadge = $productStatusBadges[$mp['status']] ?? [$mp['status'], 'bg-secondary']; ?>
                <div class="col-md-6">
                    <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                        <div class="d-flex gap-3 align-items-center">
                            <img src="<?php echo htmlspecialchars($mp['image_path']); ?>" class="rounded-3 border" style="width: 84px; height: 84px; object-fit: cover; flex-shrink: 0;" alt="">
                            <div class="flex-grow-1">
                                <div class="d-flex gap-1 mb-1 flex-wrap">
                                    <span class="badge <?php echo $mpBadge[1]; ?>"><?php echo $mpBadge[0]; ?></span>
                                    <span class="badge <?php echo ($mp['timing_mode'] === 'cross_term') ? 'bg-info text-dark' : 'bg-secondary'; ?>">
                                        <?php echo ($mp['timing_mode'] === 'cross_term') ? 'ข้ามเทอม' : 'ส่งมอบทันที'; ?>
                                    </span>
                                </div>
                                <div class="fw-bold"><?php echo htmlspecialchars($mp['title']); ?></div>
                                <div class="small text-primary fw-semibold"><?php echo number_format($mp['current_price'], 0); ?> บาท</div>
                                <div class="small text-muted">นัดรับ: <?php echo htmlspecialchars($mp['pickup_schedule']); ?></div>
                            </div>
                            <div class="d-flex flex-column gap-1">
                                <a href="product_detail.php?id=<?php echo $mp['product_id']; ?>" class="btn btn-outline-primary btn-sm">ดูหน้าสินค้า</a>
                                <?php if ($mp['status'] === 'available' && intval($mp['active_order_count']) === 0): ?>
                                    <form method="POST" onsubmit="return confirm('ยืนยันปิดประกาศสินค้านี้?');">
                                        <input type="hidden" name="close_product_id" value="<?php echo $mp['product_id']; ?>">
                                        <button type="submit" class="btn btn-outline-secondary btn-sm w-100">ปิดประกาศ</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>