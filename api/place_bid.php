<?php
require_once '../config/db.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบก่อนเสนอราคา']);
    exit;
}

$input      = json_decode(file_get_contents('php://input'), true);
$product_id = isset($input['product_id']) ? intval($input['product_id']) : 0;
$new_max    = isset($input['bid_amount']) ? floatval($input['bid_amount']) : 0;
$bidder_id  = intval($_SESSION['user_id']);

if ($product_id <= 0 || $new_max <= 0) {
    echo json_encode(['success' => false, 'message' => 'ข้อมูลราคาประมูลไม่ถูกต้อง']);
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT * FROM products WHERE product_id = ? FOR UPDATE");
    $stmt->execute([$product_id]);
    $product = $stmt->fetch();

    if (!$product || $product['listing_type'] !== 'auction' || $product['status'] !== 'available') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'สินค้านี้ไม่ได้เปิดประมูลหรือปิดไปแล้ว']);
        exit;
    }

    if (!empty($product['auction_end_time']) && strtotime($product['auction_end_time']) <= time()) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'หมดเวลาการประมูลแล้ว']);
        exit;
    }

    if (intval($product['seller_id']) === $bidder_id) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'ไม่สามารถประมูลสินค้าของตัวเองได้']);
        exit;
    }

    $current_price = floatval($product['current_price']);
    $start_price   = floatval($product['start_price']);
    $increment     = floatval($product['bid_increment']);

    $leaderStmt = $pdo->prepare("
        SELECT * FROM bids
        WHERE product_id = ?
        ORDER BY max_bid DESC, bid_id ASC
        LIMIT 1
    ");
    $leaderStmt->execute([$product_id]);
    $leader = $leaderStmt->fetch();

    // กรณี 1: ยังไม่มีใครประมูลเลย
    if (!$leader) {
        if ($new_max < $start_price) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'ต้องตั้งราคาประมูลสูงสุดอย่างน้อย ' . number_format($start_price, 0) . ' บาท']);
            exit;
        }

        $ins = $pdo->prepare("INSERT INTO bids (product_id, bidder_id, bid_amount, max_bid, is_auto) VALUES (?, ?, ?, ?, 0)");
        $ins->execute([$product_id, $bidder_id, $start_price, $new_max]);

        $upd = $pdo->prepare("UPDATE products SET current_price = ? WHERE product_id = ?");
        $upd->execute([$start_price, $product_id]);

        $pdo->commit();
        echo json_encode([
            'success'   => true,
            'message'   => 'ตั้งราคาประมูลสูงสุด ' . number_format($new_max, 0) . ' บาทสำเร็จ! ระบบเปิดราคาที่ ' . number_format($start_price, 0) . ' บาท',
            'new_price' => $start_price
        ]);
        exit;
    }

    // กรณี 2: ผู้นำคนเดิมเข้ามาเพิ่ม Max Bid ของตัวเอง
    if (intval($leader['bidder_id']) === $bidder_id) {
        if ($new_max <= floatval($leader['max_bid'])) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'คุณเป็นผู้นำอยู่แล้ว (Max Bid ปัจจุบัน ' . number_format($leader['max_bid'], 0) . ' บาท) กรุณาใส่เพดานให้สูงกว่าเดิม']);
            exit;
        }

        $updMax = $pdo->prepare("UPDATE bids SET max_bid = ? WHERE bid_id = ?");
        $updMax->execute([$new_max, $leader['bid_id']]);

        $pdo->commit();
        echo json_encode([
            'success'   => true,
            'message'   => 'อัปเดตเพดานราคาสูงสุดของคุณเป็น ' . number_format($new_max, 0) . ' บาทแล้ว (ราคาปัจจุบัน ' . number_format($current_price, 0) . ' บาท)',
            'new_price' => $current_price
        ]);
        exit;
    }

    // กรณี 3: ผู้ประมูลรายใหม่เข้ามาสู้ราคา
    $min_required = $current_price + $increment;
    if ($new_max < $min_required) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'ต้องตั้งราคาประมูลสูงสุดอย่างน้อย ' . number_format($min_required, 0) . ' บาท']);
        exit;
    }

    $leader_max = floatval($leader['max_bid']);

    if ($new_max <= $leader_max) {
        // ผู้มาใหม่แพ้ Max Bid ของผู้นำเดิม -> บันทึกราคาผู้มาใหม่ และระบบเคาะอัตโนมัติให้ผู้นำเดิม
        $insChallenger = $pdo->prepare("INSERT INTO bids (product_id, bidder_id, bid_amount, max_bid, is_auto) VALUES (?, ?, ?, ?, 0)");
        $insChallenger->execute([$product_id, $bidder_id, $new_max, $new_max]);

        $auto_win_price = min($leader_max, $new_max + $increment);

        $insAuto = $pdo->prepare("INSERT INTO bids (product_id, bidder_id, bid_amount, max_bid, is_auto) VALUES (?, ?, ?, ?, 1)");
        $insAuto->execute([$product_id, $leader['bidder_id'], $auto_win_price, $leader_max]);

        $upd = $pdo->prepare("UPDATE products SET current_price = ? WHERE product_id = ?");
        $upd->execute([$auto_win_price, $product_id]);

        $pdo->commit();
        echo json_encode([
            'success'   => false,
            'message'   => 'ถูกเสนอราคาแซงอัตโนมัติ! ผู้ประมูลรายก่อนหน้าตั้งเพดานไว้สูงกว่า ราคาปัจจุบันขยับเป็น ' . number_format($auto_win_price, 0) . ' บาท',
            'new_price' => $auto_win_price
        ]);
        exit;
    } else {
        // ผู้มาใหม่ชนะ Max Bid ของผู้นำเดิม
        $new_winning_price = min($new_max, $leader_max + $increment);

        $insWinner = $pdo->prepare("INSERT INTO bids (product_id, bidder_id, bid_amount, max_bid, is_auto) VALUES (?, ?, ?, ?, 0)");
        $insWinner->execute([$product_id, $bidder_id, $new_winning_price, $new_max]);

        $upd = $pdo->prepare("UPDATE products SET current_price = ? WHERE product_id = ?");
        $upd->execute([$new_winning_price, $product_id]);

        $pdo->commit();
        echo json_encode([
            'success'   => true,
            'message'   => 'คุณขึ้นเป็นผู้นำสูงสุดที่ ' . number_format($new_winning_price, 0) . ' บาท (ระบบจะประมูลอัตโนมัติให้คุณสูงสุดถึง ' . number_format($new_max, 0) . ' บาท)',
            'new_price' => $new_winning_price
        ]);
        exit;
    }
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในระบบฐานข้อมูล']);
}