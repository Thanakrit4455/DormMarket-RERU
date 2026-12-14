<?php
require_once '../config/db.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบก่อนซื้อสินค้า']);
    exit;
}

$input      = json_decode(file_get_contents('php://input'), true);
$product_id = isset($input['product_id']) ? intval($input['product_id']) : 0;
$buyer_id   = intval($_SESSION['user_id']);

if ($product_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ไม่พบรหัสสินค้า']);
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT * FROM products WHERE product_id = ? FOR UPDATE");
    $stmt->execute([$product_id]);
    $product = $stmt->fetch();

    if (!$product || $product['status'] !== 'available') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'สินค้านี้ไม่พร้อมสำหรับการซื้อทันที']);
        exit;
    }

    if (intval($product['seller_id']) === $buyer_id) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'ไม่สามารถซื้อสินค้าของตัวเองได้']);
        exit;
    }

    if (empty($product['buy_now_price']) || floatval($product['buy_now_price']) <= 0) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'รายการนี้ไม่ได้เปิดใช้งานราคาซื้อทันที']);
        exit;
    }

    $buy_price = floatval($product['buy_now_price']);
    if ($buy_price <= floatval($product['current_price'])) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'ราคาประมูลปัจจุบันเกินราคาซื้อทันทีแล้ว']);
        exit;
    }

    $updProd = $pdo->prepare("UPDATE products SET status = 'reserved', current_price = ? WHERE product_id = ?");
    $updProd->execute([$buy_price, $product_id]);

    $platform_fee = round($buy_price * 0.03, 2) + ($product['timing_mode'] === 'cross_term' ? 30.00 : 0.00);
    $total_amount = $buy_price + $platform_fee;

    $insOrder = $pdo->prepare("
        INSERT INTO orders (product_id, buyer_id, final_price, platform_fee, total_amount, payment_status)
        VALUES (?, ?, ?, ?, ?, 'pending')
    ");
    $insOrder->execute([$product_id, $buyer_id, $buy_price, $platform_fee, $total_amount]);

    $pdo->commit();
    echo json_encode([
        'success'  => true,
        'message'  => 'ซื้อทันทีสำเร็จ! กำลังพาไปหน้าชำระเงินและแนบสลิป...',
        'redirect' => 'checkout.php?product_id=' . $product_id
    ]);
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการทำรายการซื้อทันที']);
}