<?php
require_once '../config/db.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ']);
    exit;
}

$input      = json_decode(file_get_contents('php://input'), true);
$product_id = isset($input['product_id']) ? intval($input['product_id']) : 0;
$user_id    = $_SESSION['user_id'];
$role       = $_SESSION['role'] ?? 'student';

if ($product_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ไม่พบรหัสสินค้า']);
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT * FROM products WHERE product_id = ? FOR UPDATE");
    $stmt->execute([$product_id]);
    $product = $stmt->fetch();

    if (!$product || $product['listing_type'] !== 'auction') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'รายการนี้ไม่ใช่สินค้าประมูล']);
        exit;
    }

    if ($product['status'] !== 'available') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'การประมูลนี้ปิดไปแล้ว']);
        exit;
    }

    // อนุญาตให้ปิดได้เมื่อถึงเวลาปิดประมูลแล้ว หรือเป็นผู้ขาย/แอดมินที่กดปิด
    $time_reached = !empty($product['auction_end_time']) && strtotime($product['auction_end_time']) <= time();
    $can_force_close = ($role === 'admin' || $product['seller_id'] == $user_id);

    if (!$time_reached && !$can_force_close) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'ยังไม่ถึงเวลาปิดประมูล']);
        exit;
    }

    // หาผู้เสนอราคาสูงสุด
    $topBidStmt = $pdo->prepare("
        SELECT b.*, u.full_name, u.student_id
        FROM bids b
        JOIN users u ON b.bidder_id = u.user_id
        WHERE b.product_id = ?
        ORDER BY b.bid_amount DESC, b.bid_id DESC
        LIMIT 1
    ");
    $topBidStmt->execute([$product_id]);
    $topBid = $topBidStmt->fetch();

    if (!$topBid) {
        $upd = $pdo->prepare("UPDATE products SET status = 'closed' WHERE product_id = ?");
        $upd->execute([$product_id]);
        $pdo->commit();
        echo json_encode(['success' => true, 'has_winner' => false, 'message' => 'ปิดประมูลแล้ว (ไม่มีผู้เสนอราคา)']);
        exit;
    }

    // อัปเดตสถานะสินค้าเป็น reserved รอผู้ชนะชำระเงิน และสร้างคำสั่งซื้อรอชำระเงิน
    $updProd = $pdo->prepare("UPDATE products SET status = 'reserved', current_price = ? WHERE product_id = ?");
    $updProd->execute([$topBid['bid_amount'], $product_id]);

    $final_price  = floatval($topBid['bid_amount']);
    $platform_fee = round($final_price * 0.03, 2) + ($product['timing_mode'] === 'cross_term' ? 30.00 : 0.00);
    $total_amount = $final_price + $platform_fee;

    // ป้องกันการสร้าง order ซ้ำ
    $chkOrder = $pdo->prepare("SELECT order_id FROM orders WHERE product_id = ? AND buyer_id = ? AND payment_status != 'cancelled' LIMIT 1");
    $chkOrder->execute([$product_id, $topBid['bidder_id']]);
    if (!$chkOrder->fetch()) {
        $insOrder = $pdo->prepare("
            INSERT INTO orders (product_id, buyer_id, final_price, platform_fee, total_amount, payment_status)
            VALUES (?, ?, ?, ?, ?, 'pending')
        ");
        $insOrder->execute([$product_id, $topBid['bidder_id'], $final_price, $platform_fee, $total_amount]);
    }

    $pdo->commit();
    echo json_encode([
        'success'     => true,
        'has_winner'  => true,
        'winner_id'   => intval($topBid['bidder_id']),
        'winner_name' => $topBid['full_name'],
        'win_price'   => $final_price,
        'message'     => 'ปิดประมูลแล้ว! ผู้ชนะคือ ' . $topBid['full_name'] . ' ราคา ' . number_format($final_price, 0) . ' บาท'
    ]);
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการปิดประมูล']);
}