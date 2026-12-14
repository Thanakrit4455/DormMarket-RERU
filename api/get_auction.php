<?php
require_once '../config/db.php';
header('Content-Type: application/json; charset=utf-8');

$product_id = isset($_GET['product_id']) ? intval($_GET['product_id']) : 0;
if ($product_id <= 0) {
    echo json_encode(['error' => 'ไม่พบรหัสสินค้า']);
    exit;
}

// ตรวจสอบและปิดประมูลอัตโนมัติหากหมดเวลา auction_end_time แล้ว
$checkStmt =$pdo->prepare("SELECT * FROM products WHERE product_id = ?");
$checkStmt->execute([$product_id]);
$checkProd =$checkStmt->fetch();

if (
    $checkProd &&
    $checkProd['listing_type'] === 'auction' &&$checkProd['status'] === 'available' &&
    !empty($checkProd['auction_end_time']) &&
    strtotime($checkProd['auction_end_time']) <= time()
) {
    try {
        $pdo->beginTransaction();

        $lockStmt =$pdo->prepare("SELECT * FROM products WHERE product_id = ? FOR UPDATE");
        $lockStmt->execute([$product_id]);
        $locked =$lockStmt->fetch();

        if ($locked && $locked['status'] === 'available' && strtotime($locked['auction_end_time']) <= time()) {
            $topStmt =$pdo->prepare("
                SELECT * FROM bids
                WHERE product_id = ?
                ORDER BY bid_amount DESC, bid_id DESC
                LIMIT 1
            ");
            $topStmt->execute([$product_id]);
            $topBid =$topStmt->fetch();

            if (!$topBid) {
                $upd =$pdo->prepare("UPDATE products SET status = 'closed' WHERE product_id = ?");
                $upd->execute([$product_id]);
            } else {
                $final_price  = floatval($topBid['bid_amount']);$platform_fee = round($final_price * 0.03, 2) + ($locked['timing_mode'] === 'cross_term' ? 30.00 : 0.00);

                $updProd =$pdo->prepare("UPDATE products SET status = 'reserved', current_price = ? WHERE product_id = ?");
                $updProd->execute([$final_price,$product_id]);

                $chkOrder =$pdo->prepare("SELECT order_id FROM orders WHERE product_id = ? AND buyer_id = ? AND payment_status != 'cancelled' LIMIT 1");
                $chkOrder->execute([$product_id,$topBid['bidder_id']]);
                if (!$chkOrder->fetch()) {
                    $insOrder =$pdo->prepare("
                        INSERT INTO orders (product_id, buyer_id, final_price, platform_fee, total_amount, payment_status)
                        VALUES (?, ?, ?, ?, ?, 'pending')
                    ");
                    $insOrder->execute([$product_id, $topBid['bidder_id'],$final_price, $platform_fee,$final_price]);
                }
            }
        }

        $pdo->commit();
    } catch (Exception $e) {$pdo->rollBack();
    }
}

$stmt =$pdo->prepare("SELECT start_price, current_price, bid_increment, buy_now_price, auction_end_time, status FROM products WHERE product_id = ?");
$stmt->execute([$product_id]);
$product =$stmt->fetch();

if (!$product) {
    echo json_encode(['error' => 'ไม่พบสินค้า']);
    exit;
}

$bidStmt =$pdo->prepare("
    SELECT b.bid_amount, b.is_auto, b.bid_time, b.bidder_id
    FROM bids b
    WHERE b.product_id = ?
    ORDER BY b.bid_amount DESC, b.bid_id DESC
    LIMIT 15
");
$bidStmt->execute([$product_id]);
$rawBids =$bidStmt->fetchAll();

$current_user_id = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
$aliasMap = [];$aliasCounter = 1;
$bids = [];

foreach ($rawBids as$b) {
    $bidderId = intval($b['bidder_id']);
    if (!isset($aliasMap[$bidderId])) {$codeSuffix = strtoupper(substr(hash('sha256', $product_id . '_' .$bidderId . '_dorm_alias'), 0, 3));
        $aliasMap[$bidderId] = 'ผู้ประมูล #' . $aliasCounter . '-' .$codeSuffix;
        $aliasCounter++;
    }

    $isMe = ($current_user_id !== null &&$current_user_id === $bidderId);$bids[] = [
        'bid_amount' => floatval($b['bid_amount']),
        'is_auto'    => intval($b['is_auto']),
        'bid_time'   => $b['bid_time'],
        'is_me'      => $isMe,
        'alias_name' => $aliasMap[$bidderId] . ($isMe ? ' (คุณ)' : '')
    ];
}

$my_max_bid = null;
if ($current_user_id !== null) {
    $myStmt =$pdo->prepare("SELECT MAX(max_bid) FROM bids WHERE product_id = ? AND bidder_id = ?");
    $myStmt->execute([$product_id,$current_user_id]);
    $val =$myStmt->fetchColumn();
    if ($val !== false &&$val !== null) {
        $my_max_bid = floatval($val);
    }
}

echo json_encode([
    'start_price'      => floatval($product['start_price']),
    'current_price'    => floatval($product['current_price']),
    'bid_increment'    => floatval($product['bid_increment']),
    'buy_now_price'    => $product['buy_now_price'] !== null ? floatval($product['buy_now_price']) : null,
    'auction_end_time' => $product['auction_end_time'],
    'status'           => $product['status'],
    'has_bids'         => count($bids) > 0, 'my_max_bid'       =>$my_max_bid,
    'bids'             => $bids
]);