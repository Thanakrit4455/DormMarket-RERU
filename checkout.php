<?php
require_once 'config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: auth/login.php");
    exit;
}

$buyer_id   = $_SESSION['user_id'];
$product_id = isset($_GET['product_id']) ? intval($_GET['product_id']) : 0;

$stmt = $pdo->prepare("
    SELECT p.*, u.full_name AS seller_name, u.phone AS seller_phone, u.dorm_zone, u.student_id AS seller_student_id
    FROM products p
    JOIN users u ON p.seller_id = u.user_id
    WHERE p.product_id = ?
");
$stmt->execute([$product_id]);
$product = $stmt->fetch();

if (!$product) {
    die("ไม่พบข้อมูลสินค้า <a href='index.php'>กลับหน้าหลัก</a>");
}

if ($product['seller_id'] == $buyer_id) {
    die("ไม่สามารถสั่งซื้อสินค้าของตัวเองได้ <a href='product_detail.php?id={$product_id}'>กลับไปหน้าสินค้า</a>");
}

// ตรวจสอบว่ามีคำสั่งซื้อสถานะ pending ของผู้ซื้อคนนี้สำหรับสินค้านี้หรือไม่ (เช่น กรณีชนะประมูล)
$pendingStmt = $pdo->prepare("
    SELECT * FROM orders
    WHERE product_id = ? AND buyer_id = ? AND payment_status = 'pending'
    ORDER BY order_id DESC LIMIT 1
");
$pendingStmt->execute([$product_id, $buyer_id]);
$existingOrder = $pendingStmt->fetch();

if ($existingOrder) {
    $final_price  = floatval($existingOrder['final_price']);
    $platform_fee = floatval($existingOrder['platform_fee']);
} else {
    $final_price  = floatval($product['current_price']);
    // ค่าธรรมเนียมจำลองเพื่อการศึกษาและวิเคราะห์โมเดลรายได้
    $platform_fee = round($final_price * 0.03, 2) + ($product['timing_mode'] === 'cross_term' ? 30.00 : 0.00);
}

// ระบบต้นแบบจำลองเพื่อการศึกษา: ยอดโอนอ้างอิงตามราคาสินค้าจริงที่ตกลง/ชนะประมูล
$transfer_amount = $final_price;
$seller_sim_net  = max(0, $final_price - $platform_fee);

$can_checkout = ($product['status'] === 'available') || (!empty($existingOrder));

$error = '';
$success = '';
$created_order_id = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$can_checkout) {
        $error = 'สินค้านี้ถูกจองหรือขายไปแล้ว';
    } elseif (!isset($_FILES['slip_image']) || $_FILES['slip_image']['error'] !== UPLOAD_ERR_OK) {
        $error = 'กรุณาแนบรูปสลิปจำลองหลักฐานการโอนเงิน';
    } else {
        $ext = strtolower(pathinfo($_FILES['slip_image']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];

        if (!in_array($ext, $allowed)) {
            $error = 'รองรับเฉพาะไฟล์รูปภาพ JPG, PNG และ WEBP เท่านั้น';
        } else {
            $slip_dir = 'uploads/slips/';
            if (!is_dir($slip_dir)) {
                mkdir($slip_dir, 0777, true);
            }

            $slip_name = 'slip_' . $product_id . '_' . $buyer_id . '_' . time() . '.' . $ext;
            $slip_path = $slip_dir . $slip_name;

            if (move_uploaded_file($_FILES['slip_image']['tmp_name'], $slip_path)) {
                try {
                    $pdo->beginTransaction();

                    $lockStmt = $pdo->prepare("SELECT status, current_price FROM products WHERE product_id = ? FOR UPDATE");
                    $lockStmt->execute([$product_id]);
                    $lockedProd = $lockStmt->fetch();

                    $rePendingStmt = $pdo->prepare("
                        SELECT * FROM orders
                        WHERE product_id = ? AND buyer_id = ? AND payment_status = 'pending'
                        ORDER BY order_id DESC LIMIT 1 FOR UPDATE
                    ");
                    $rePendingStmt->execute([$product_id, $buyer_id]);
                    $lockedPending = $rePendingStmt->fetch();

                    if ($lockedPending) {
                        $updOrder = $pdo->prepare("
                            UPDATE orders
                            SET slip_image = ?, payment_status = 'verifying'
                            WHERE order_id = ?
                        ");
                        $updOrder->execute([$slip_path, $lockedPending['order_id']]);

                        $updProd = $pdo->prepare("UPDATE products SET status = 'reserved' WHERE product_id = ?");
                        $updProd->execute([$product_id]);

                        $created_order_id = $lockedPending['order_id'];
                        $pdo->commit();
                        $success = 'แนบสลิปจำลองคำสั่งซื้อผู้ชนะประมูลเรียบร้อยแล้ว! เลขที่คำสั่งซื้อ #' . $created_order_id;
                        $product['status'] = 'reserved';
                        $existingOrder = null;
                    } elseif ($lockedProd && $lockedProd['status'] === 'available') {
                        $calc_final = floatval($lockedProd['current_price']);
                        $calc_fee   = round($calc_final * 0.03, 2) + ($product['timing_mode'] === 'cross_term' ? 30.00 : 0.00);
                        $calc_total = $calc_final;

                        $insOrder = $pdo->prepare("
                            INSERT INTO orders (product_id, buyer_id, final_price, platform_fee, total_amount, slip_image, payment_status)
                            VALUES (?, ?, ?, ?, ?, ?, 'verifying')
                        ");
                        $insOrder->execute([
                            $product_id, $buyer_id, $calc_final, $calc_fee, $calc_total, $slip_path
                        ]);
                        $created_order_id = $pdo->lastInsertId();

                        $updProd = $pdo->prepare("UPDATE products SET status = 'reserved' WHERE product_id = ?");
                        $updProd->execute([$product_id]);

                        $pdo->commit();
                        $success = 'ส่งคำสั่งซื้อและแนบสลิปจำลองเรียบร้อยแล้ว! เลขที่คำสั่งซื้อ #' . $created_order_id;
                        $product['status'] = 'reserved';
                    } else {
                        $pdo->rollBack();
                        @unlink($slip_path);
                        $error = 'ขออภัย สินค้านี้เพิ่งถูกผู้ใช้อื่นจองไปแล้ว';
                    }
                } catch (Exception $e) {
                    $pdo->rollBack();
                    @unlink($slip_path);
                    $error = 'เกิดข้อผิดพลาดในการบันทึกคำสั่งซื้อ';
                }
            } else {
                $error = 'ไม่สามารถอัปโหลดไฟล์สลิปได้';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>สั่งซื้อและจำลองการชำระเงิน - DormMarket</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php">DormMarket RERU</a>
        <div class="d-flex gap-2">
            <a href="index.php" class="btn btn-outline-light btn-sm">หน้าร้านค้า</a>
            <a href="my_orders.php" class="btn btn-warning btn-sm fw-semibold text-dark">รายการของฉัน / ตรวจสลิป</a>
        </div>
    </div>
</nav>

<div class="container py-4">
    <a href="product_detail.php?id=<?php echo $product_id; ?>" class="btn btn-outline-secondary btn-sm mb-3">← กลับหน้ารายละเอียดสินค้า</a>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 p-4">
                <h4 class="fw-bold mb-2">
                    <?php echo $existingOrder ? 'จำลองการชำระเงินสำหรับผู้ชนะประมูล' : 'ยืนยันการสั่งซื้อและแนบสลิปจำลอง'; ?>
                </h4>
                <div class="alert alert-info py-2 small mb-3">
                    <strong>หมายเหตุระบบต้นแบบเพื่อการศึกษา:</strong> ขั้นตอนการโอนเงินและค่าธรรมเนียมเป็นการจำลองเพื่อทดสอบระบบและวิเคราะห์โมเดลธุรกิจ ไม่ใช่การรับฝากเงินหรือทำธุรกรรมทางการเงินจริง
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success">
                        <div class="fw-bold mb-1"><?php echo htmlspecialchars($success); ?></div>
                        <div>สถานะ: รอตรวจสอบสลิป • กำหนดนัดรับ: <?php echo htmlspecialchars($product['pickup_schedule']); ?></div>
                        <div class="d-flex gap-2 mt-2">
                            <a href="my_orders.php" class="btn btn-primary btn-sm">ไปหน้าตรวจสอบสถานะ</a>
                            <a href="index.php" class="btn btn-outline-success btn-sm">กลับหน้าหลัก</a>
                        </div>
                    </div>
                <?php elseif (!$can_checkout): ?>
                    <div class="alert alert-warning">สินค้านี้ไม่อยู่ในสถานะพร้อมขายแล้ว (สถานะปัจจุบัน: <?php echo htmlspecialchars($product['status']); ?>)</div>
                <?php else: ?>
                    <div class="alert alert-light border rounded-3 mb-4">
                        <div class="fw-semibold mb-1">ข้อมูลอ้างอิงสำหรับทดสอบโอนเงิน (Simulation)</div>
                        <div class="small text-muted">โซนผู้ขาย: <strong><?php echo htmlspecialchars($product['dorm_zone']); ?></strong> • ช่วงเวลา: <strong><?php echo htmlspecialchars($product['pickup_schedule']); ?></strong></div>
                    </div>

                    <form method="POST" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">แนบรูปสลิปจำลอง (ยอดอ้างอิง <?php echo number_format($transfer_amount, 2); ?> บาท)</label>
                            <input type="file" name="slip_image" id="slip_image" class="form-control" accept="image/*" required>
                        </div>

                        <div id="slip_preview_box" class="mb-3 d-none">
                            <div class="small text-muted mb-1">ตัวอย่างสลิปที่เลือก:</div>
                            <img id="slip_preview_img" src="" class="img-thumbnail rounded-3" style="max-height: 220px;" alt="ตัวอย่างสลิป">
                        </div>

                        <button type="submit" class="btn btn-success w-100 py-2 rounded-3 fw-semibold">ยืนยันคำสั่งซื้อและส่งสลิปจำลอง</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 p-4">
                <h5 class="fw-bold mb-3">สรุปรายการและตัวเลขจำลอง</h5>
                <div class="d-flex gap-3 mb-3">
                    <img src="<?php echo htmlspecialchars($product['image_path']); ?>" class="rounded-3 border" style="width: 76px; height: 76px; object-fit: cover;" alt="">
                    <div>
                        <div class="fw-bold"><?php echo htmlspecialchars($product['title']); ?></div>
                        <div class="small text-muted">ผู้ขาย: <?php echo htmlspecialchars($product['seller_name']); ?></div>
                        <span class="badge bg-info text-dark mt-1">
                            <?php echo ($product['timing_mode'] === 'cross_term') ? 'ฝากขาย/จองข้ามเทอม' : 'ส่งมอบทันที'; ?>
                        </span>
                    </div>
                </div>

                <hr>
                <div class="d-flex justify-content-between mb-2">
                    <span><?php echo ($product['listing_type'] === 'auction') ? 'ราคาประมูลที่ชนะ' : 'ราคาสินค้า'; ?></span>
                    <span class="fw-semibold"><?php echo number_format($final_price, 2); ?> บาท</span>
                </div>
                <div class="d-flex justify-content-between mb-2 text-muted small">
                    <span>ส่วนแบ่ง/ค่าธรรมเนียมจำลอง<?php echo ($product['timing_mode'] === 'cross_term') ? ' (3% + ค่าฝากข้ามเทอม 30 บ.)' : ' (3%)'; ?></span>
                    <span><?php echo number_format($platform_fee, 2); ?> บาท</span>
                </div>
                <div class="d-flex justify-content-between mb-2 text-muted small">
                    <span>ยอดรับสุทธิจำลองของผู้ขาย</span>
                    <span><?php echo number_format($seller_sim_net, 2); ?> บาท</span>
                </div>
                <hr>
                <div class="d-flex justify-content-between fs-5 fw-bold text-primary">
                    <span>ยอดโอนอ้างอิง</span>
                    <span><?php echo number_format($transfer_amount, 2); ?> บาท</span>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const slipInput = document.getElementById('slip_image');
if (slipInput) {
    slipInput.addEventListener('change', function (e) {
        const file = e.target.files[0];
        const box = document.getElementById('slip_preview_box');
        const img = document.getElementById('slip_preview_img');
        if (!file || !file.type.startsWith('image/')) {
            box.classList.add('d-none');
            return;
        }
        const reader = new FileReader();
        reader.onload = function (ev) {
            img.src = ev.target.result;
            box.classList.remove('d-none');
        };
        reader.readAsDataURL(file);
    });
}
</script>
</body>
</html>