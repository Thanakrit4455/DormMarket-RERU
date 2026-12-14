<?php
require_once 'config/db.php';

$product_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

function settleExpiredAuction(PDO $pdo, int $product_id): void {
    $chkStmt = $pdo->prepare("SELECT * FROM products WHERE product_id = ?");
    $chkStmt->execute([$product_id]);
    $prod = $chkStmt->fetch();

    if (
        !$prod ||
        $prod['listing_type'] !== 'auction' ||
        $prod['status'] !== 'available' ||
        empty($prod['auction_end_time']) ||
        strtotime($prod['auction_end_time']) > time()
    ) {
        return;
    }

    try {
        $pdo->beginTransaction();

        $lockStmt = $pdo->prepare("SELECT * FROM products WHERE product_id = ? FOR UPDATE");
        $lockStmt->execute([$product_id]);
        $locked = $lockStmt->fetch();

        if (
            $locked &&
            $locked['listing_type'] === 'auction' &&
            $locked['status'] === 'available' &&
            !empty($locked['auction_end_time']) &&
            strtotime($locked['auction_end_time']) <= time()
        ) {
            $topStmt = $pdo->prepare("
                SELECT * FROM bids
                WHERE product_id = ?
                ORDER BY max_bid DESC, bid_amount DESC, bid_id ASC
                LIMIT 1
            ");
            $topStmt->execute([$product_id]);
            $topBid = $topStmt->fetch();

            if (!$topBid) {
                $upd = $pdo->prepare("UPDATE products SET status = 'closed' WHERE product_id = ?");
                $upd->execute([$product_id]);
            } else {
                $win_price    = floatval($locked['current_price']);
                $platform_fee = round($win_price * 0.03, 2) + ($locked['timing_mode'] === 'cross_term' ? 30.00 : 0.00);

                $updProd = $pdo->prepare("UPDATE products SET status = 'reserved', current_price = ? WHERE product_id = ?");
                $updProd->execute([$win_price, $product_id]);

                $chkOrder = $pdo->prepare("SELECT order_id FROM orders WHERE product_id = ? AND buyer_id = ? AND payment_status != 'cancelled' LIMIT 1");
                $chkOrder->execute([$product_id, $topBid['bidder_id']]);
                if (!$chkOrder->fetch()) {
                    $insOrder = $pdo->prepare("
                        INSERT INTO orders (product_id, buyer_id, final_price, platform_fee, total_amount, payment_status)
                        VALUES (?, ?, ?, ?, ?, 'pending')
                    ");
                    $insOrder->execute([$product_id, $topBid['bidder_id'], $win_price, $platform_fee, $win_price]);
                }
            }
        }

        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
    }
}

settleExpiredAuction($pdo, $product_id);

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

$imgStmt = $pdo->prepare("SELECT image_path FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, image_id ASC");
$imgStmt->execute([$product_id]);
$gallery = $imgStmt->fetchAll(PDO::FETCH_COLUMN);

if (empty($gallery) && !empty($product['image_path'])) {
    $gallery = [$product['image_path']];
}
$has_multiple_images = count($gallery) > 1;

$hasAnyBidStmt = $pdo->prepare("SELECT COUNT(*) FROM bids WHERE product_id = ?");
$hasAnyBidStmt->execute([$product_id]);
$hasAnyBid = intval($hasAnyBidStmt->fetchColumn()) > 0;

$min_next_bid = $hasAnyBid
    ? (floatval($product['current_price']) + floatval($product['bid_increment']))
    : floatval($product['start_price']);

$is_expired      = (!empty($product['auction_end_time']) && strtotime($product['auction_end_time']) <= time());
$is_auction_open = ($product['listing_type'] === 'auction' && $product['status'] === 'available' && !$is_expired);

$current_user_id = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
$current_role    = $_SESSION['role'] ?? 'student';
$is_seller       = ($current_user_id !== null && intval($product['seller_id']) === $current_user_id);
$can_close_bid   = ($current_user_id !== null && $is_auction_open && ($is_seller || $current_role === 'admin'));

$topBidStmt = $pdo->prepare("
    SELECT b.*, u.full_name, u.student_id
    FROM bids b
    JOIN users u ON b.bidder_id = u.user_id
    WHERE b.product_id = ?
    ORDER BY b.max_bid DESC, b.bid_amount DESC, b.bid_id ASC
    LIMIT 1
");
$topBidStmt->execute([$product_id]);
$topBid = $topBidStmt->fetch();

$winnerPendingOrder = null;
if ($current_user_id !== null && $product['listing_type'] === 'auction') {
    $ordStmt = $pdo->prepare("
        SELECT * FROM orders
        WHERE product_id = ? AND buyer_id = ? AND payment_status = 'pending'
        ORDER BY order_id DESC LIMIT 1
    ");
    $ordStmt->execute([$product_id, $current_user_id]);
    $winnerPendingOrder = $ordStmt->fetch();
}

$buyNowPrice = ($product['buy_now_price'] !== null && floatval($product['buy_now_price']) > 0)
    ? floatval($product['buy_now_price'])
    : null;
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($product['title']); ?> - DormMarket RERU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <?php include 'includes/theme_assets.php'; ?>
</head>
<body class="d-flex flex-column min-vh-100">
<?php include 'includes/navbar.php'; ?>

<div class="container py-4 flex-grow-1">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>กลับหน้ารายการสินค้า
        </a>
        <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" onclick="copyProductLink()">
            <i class="bi bi-share me-1"></i>แชร์ / คัดลอกลิงก์สินค้า
        </button>
    </div>

    <div class="row g-4">
        <div class="col-md-5">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden p-2">
                <div class="position-relative d-flex align-items-center justify-content-center bg-light rounded-3 overflow-hidden" style="height: 380px;">
                    <img id="main-product-img"
                         src="<?php echo htmlspecialchars($gallery[0]); ?>"
                         class="img-fluid w-100 h-100"
                         style="object-fit: contain;"
                         alt="<?php echo htmlspecialchars($product['title']); ?>">

                    <?php if ($has_multiple_images): ?>
                        <button type="button"
                                onclick="changeImage(-1)"
                                class="btn btn-dark bg-opacity-75 text-white rounded-circle position-absolute start-0 ms-2 d-flex align-items-center justify-content-center"
                                style="width: 38px; height: 38px;"
                                aria-label="รูปก่อนหน้า">
                            ‹
                        </button>
                        <button type="button"
                                onclick="changeImage(1)"
                                class="btn btn-dark bg-opacity-75 text-white rounded-circle position-absolute end-0 me-2 d-flex align-items-center justify-content-center"
                                style="width: 38px; height: 38px;"
                                aria-label="รูปถัดไป">
                            ›
                        </button>
                        <span id="img-counter" class="badge bg-dark bg-opacity-75 position-absolute bottom-0 end-0 m-2">
                            1 / <?php echo count($gallery); ?>
                        </span>
                    <?php endif; ?>
                </div>

                <?php if ($has_multiple_images): ?>
                    <div id="thumb-list" class="d-flex gap-2 mt-2 overflow-auto pb-1">
                        <?php foreach ($gallery as $idx => $imgPath): ?>
                            <img src="<?php echo htmlspecialchars($imgPath); ?>"
                                 onclick="selectImage(<?php echo $idx; ?>)"
                                 class="thumb-item rounded-3 border <?php echo ($idx === 0) ? 'border-primary border-2' : 'border-light-subtle opacity-75'; ?>"
                                 style="width: 72px; height: 72px; object-fit: cover; cursor: pointer; flex-shrink: 0;"
                                 alt="รูปที่ <?php echo $idx + 1; ?>">
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-md-7">
            <div class="card border-0 shadow-sm rounded-4 p-4">
                <div class="d-flex gap-2 mb-2 flex-wrap">
                    <span class="badge <?php echo ($product['listing_type'] === 'auction') ? 'bg-warning text-dark' : 'bg-success'; ?>">
                        <i class="bi <?php echo ($product['listing_type'] === 'auction') ? 'bi-hammer' : 'bi-tag'; ?> me-1"></i>
                        <?php echo ($product['listing_type'] === 'auction') ? 'ประมูลสไตล์ eBay' : 'ขายราคาตายตัว'; ?>
                    </span>
                    <span class="badge <?php echo ($product['timing_mode'] === 'cross_term') ? 'bg-info text-dark' : 'bg-secondary'; ?>">
                        <?php echo ($product['timing_mode'] === 'cross_term') ? 'ฝากขาย/จองข้ามเทอม' : 'ส่งมอบทันที'; ?>
                    </span>
                    <span class="badge bg-dark">สถานะ: <?php echo htmlspecialchars($product['status']); ?></span>
                </div>

                <h3 class="fw-bold"><?php echo htmlspecialchars($product['title']); ?></h3>
                <p class="text-muted">
                    <i class="bi bi-person me-1"></i>ผู้ขาย: <strong><?php echo htmlspecialchars($product['seller_name']); ?></strong> (<?php echo htmlspecialchars($product['seller_student_id']); ?>)
                    • <i class="bi bi-geo-alt me-1 text-danger"></i>โซนหอพัก: <strong><?php echo htmlspecialchars($product['dorm_zone']); ?></strong>
                </p>

                <div class="alert alert-light border rounded-3 py-2 small">
                    <strong><i class="bi bi-calendar-check me-1 text-primary"></i>ช่วงเวลาส่งมอบ:</strong> <?php echo htmlspecialchars($product['pickup_schedule']); ?>
                </div>

                <p class="mb-4"><?php echo nl2br(htmlspecialchars($product['description'])); ?></p>

                <?php if ($product['listing_type'] === 'auction'): ?>
                    <div class="bg-body-tertiary p-3 rounded-4 border mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="text-muted">ราคาประมูลปัจจุบัน</span>
                            <span id="live-price" class="fs-3 fw-bold text-primary"><?php echo number_format($product['current_price'], 0); ?> บาท</span>
                        </div>

                        <div class="small text-muted mb-2">
                            เคาะเพิ่มขั้นต่ำครั้งละ <strong><?php echo number_format($product['bid_increment'], 0); ?> บาท</strong>
                            <?php if (!empty($product['auction_end_time'])): ?>
                                • ปิดประมูล: <strong><?php echo htmlspecialchars($product['auction_end_time']); ?></strong>
                                <span id="countdown-badge" class="badge <?php echo $is_expired ? 'bg-secondary' : 'bg-danger'; ?> ms-1">
                                    <?php echo $is_expired ? 'ครบกำหนดปิดประมูลแล้ว' : 'กำลังนับเวลา...'; ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="small text-secondary mb-3">
                            <i class="bi bi-incognito me-1"></i>ระบบปกปิดชื่อจริงและรหัสนักศึกษาผู้ประมูลด้วยโค้ดนามแฝง และระบบจะเคาะสู้ราคาอัตโนมัติตามเพดานสูงสุด (Max Bid) ที่คุณตั้งไว้
                            <div id="my-max-bid-info" class="fw-semibold text-primary mt-1"></div>
                        </div>

                        <div id="bid-alert" class="alert d-none py-2 small"></div>

                        <div id="active-bidding-controls" class="<?php echo $is_auction_open ? '' : 'd-none'; ?>">
                            <?php if ($current_user_id !== null): ?>
                                <label class="form-label small fw-semibold mb-1">ตั้งเพดานราคาสูงสุดที่ยอมจ่าย (Max Bid - บาท)</label>
                                <div class="input-group mb-2">
                                    <input type="number" id="bid-amount" class="form-control" value="<?php echo $min_next_bid; ?>" min="<?php echo $min_next_bid; ?>" step="1">
                                    <button type="button" id="btn-bid" class="btn btn-warning fw-semibold px-4" onclick="submitBid()">
                                        <i class="bi bi-hammer me-1"></i>ตั้งราคาประมูลสูงสุด
                                    </button>
                                </div>

                                <?php if ($buyNowPrice !== null && $buyNowPrice > floatval($product['current_price']) && !$is_seller): ?>
                                    <button type="button" id="btn-buy-now" class="btn btn-success w-100 fw-semibold mb-2" data-bs-toggle="modal" data-bs-target="#buyNowModal">
                                        <i class="bi bi-lightning-charge-fill me-1"></i>ซื้อทันที (Buy It Now) ราคา <?php echo number_format($buyNowPrice, 0); ?> บาท
                                    </button>
                                <?php endif; ?>
                            <?php else: ?>
                                <a href="auth/login.php" class="btn btn-outline-primary w-100 mb-2">เข้าสู่ระบบเพื่อร่วมประมูล</a>
                            <?php endif; ?>

                            <?php if ($can_close_bid): ?>
                                <button type="button" id="btn-close-auction" class="btn btn-dark btn-sm w-100" data-bs-toggle="modal" data-bs-target="#closeAuctionModal">
                                    <i class="bi bi-check2-circle me-1"></i>ปิดการประมูลและสรุปผู้ชนะ
                                </button>
                            <?php endif; ?>
                        </div>

                        <div id="ended-auction-box" class="<?php echo !$is_auction_open ? '' : 'd-none'; ?>">
                            <div class="alert alert-info mb-2 small">
                                การประมูลสิ้นสุดแล้ว
                                <?php if ($topBid): ?>
                                    • ผู้ชนะสูงสุด: <strong><?php echo htmlspecialchars($topBid['full_name']); ?></strong> (<?php echo number_format($product['current_price'], 0); ?> บาท)
                                <?php else: ?>
                                    • ไม่มีผู้เสนอราคา
                                <?php endif; ?>
                            </div>
                            <?php if ($winnerPendingOrder): ?>
                                <a href="checkout.php?product_id=<?php echo $product['product_id']; ?>" class="btn btn-success w-100 fw-semibold">
                                    คุณเป็นผู้ชนะประมูล! ไปชำระเงินและแนบสลิป
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <h6 class="fw-bold"><i class="bi bi-list-ol me-1"></i>ประวัติการเสนอราคา (แสดงโค้ดนามแฝงผู้ประมูล)</h6>
                    <ul id="bid-history" class="list-group list-group-flush small">
                        <li class="list-group-item text-muted">กำลังโหลดประวัติการประมูล...</li>
                    </ul>
                <?php else: ?>
                    <div class="bg-body-tertiary p-3 rounded-4 border d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted small">ราคาขาย</div>
                            <div class="fs-3 fw-bold text-success"><?php echo number_format($product['current_price'], 0); ?> บาท</div>
                        </div>
                        <?php if ($product['status'] === 'available'): ?>
                            <a href="checkout.php?product_id=<?php echo $product['product_id']; ?>" class="btn btn-success px-4 py-2 rounded-3 fw-semibold">
                                <i class="bi bi-bag-plus me-1"></i>สั่งซื้อ / จองสินค้า
                            </a>
                        <?php else: ?>
                            <span class="badge bg-secondary fs-6">ไม่พร้อมขาย (<?php echo htmlspecialchars($product['status']); ?>)</span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal ยืนยันซื้อทันที -->
<?php if ($buyNowPrice !== null): ?>
<div class="modal fade" id="buyNowModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-lightning-charge-fill text-success me-2"></i>ยืนยันการซื้อทันที (Buy It Now)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small">
                <p class="mb-2">ตรวจสอบรายละเอียดก่อนยืนยันล็อกสินค้าและเข้าสู่หน้าชำระเงิน:</p>
                <div class="p-3 rounded-3 bg-body-tertiary border">
                    <div class="fw-bold fs-6 mb-1"><?php echo htmlspecialchars($product['title']); ?></div>
                    <div>ราคาซื้อทันที: <strong class="text-success"><?php echo number_format($buyNowPrice, 0); ?> บาท</strong></div>
                    <div>โซนหอพักผู้ขาย: <strong><?php echo htmlspecialchars($product['dorm_zone']); ?></strong></div>
                    <div>ช่วงเวลานัดรับ: <strong><?php echo htmlspecialchars($product['pickup_schedule']); ?></strong></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-success fw-semibold" onclick="confirmBuyNow()">ยืนยันซื้อทันที</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Modal ยืนยันปิดการประมูล -->
<?php if ($can_close_bid): ?>
<div class="modal fade" id="closeAuctionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-check2-circle text-primary me-2"></i>ยืนยันปิดการประมูลและสรุปผู้ชนะ</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small">
                <p class="mb-2">เมื่อยืนยันแล้ว ระบบจะปิดการประมูลรายการ <strong><?php echo htmlspecialchars($product['title']); ?></strong> และสร้างคำสั่งซื้อให้ผู้เสนอราคาสูงสุดทันที</p>
                <div class="text-muted">ไม่สามารถเปิดประมูลซ้ำในรายการเดิมได้หลังจากสรุปผล</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-dark fw-semibold" onclick="confirmCloseAuction()">ยืนยันปิดประมูล</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Toast แจ้งเตือนคัดลอกลิงก์ -->
<div class="toast-container position-fixed bottom-0 end-0 p-3">
    <div id="copyToast" class="toast align-items-center text-bg-success border-0" role="alert">
        <div class="d-flex">
            <div class="toast-body fw-semibold">
                <i class="bi bi-check-circle-fill me-2"></i>คัดลอกลิงก์สินค้าเรียบร้อยแล้ว! พร้อมส่งต่อให้เพื่อนได้เลย
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function copyProductLink() {
    navigator.clipboard.writeText(window.location.href).then(() => {
        const toastEl = document.getElementById('copyToast');
        const toast = new bootstrap.Toast(toastEl, { delay: 2800 });
        toast.show();
    });
}

const productImages = <?php echo json_encode($gallery, JSON_UNESCAPED_UNICODE); ?>;
let currentImgIndex = 0;

function renderGallery() {
    if (!productImages.length) return;
    const mainImg = document.getElementById('main-product-img');
    const counter = document.getElementById('img-counter');
    const thumbs = document.querySelectorAll('.thumb-item');

    mainImg.src = productImages[currentImgIndex];
    if (counter) {
        counter.textContent = `${currentImgIndex + 1} / ${productImages.length}`;
    }

    thumbs.forEach((thumb, idx) => {
        if (idx === currentImgIndex) {
            thumb.classList.remove('border-light-subtle', 'opacity-75');
            thumb.classList.add('border-primary', 'border-2');
            thumb.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
        } else {
            thumb.classList.remove('border-primary', 'border-2');
            thumb.classList.add('border-light-subtle', 'opacity-75');
        }
    });
}

function changeImage(step) {
    if (productImages.length <= 1) return;
    currentImgIndex = (currentImgIndex + step + productImages.length) % productImages.length;
    renderGallery();
}

function selectImage(index) {
    if (index < 0 || index >= productImages.length) return;
    currentImgIndex = index;
    renderGallery();
}
</script>

<?php if ($product['listing_type'] === 'auction'): ?>
<script>
const productId = <?php echo $product['product_id']; ?>;
let currentMinBid = <?php echo $min_next_bid; ?>;
const bidIncrement = <?php echo floatval($product['bid_increment']); ?>;
let endTimeStr = <?php echo json_encode($product['auction_end_time']); ?>;
let auctionStatus = <?php echo json_encode($product['status']); ?>;
let reloadedOnExpire = false;

function lockBiddingUI() {
    const activeBox = document.getElementById('active-bidding-controls');
    const endedBox = document.getElementById('ended-auction-box');
    const bidInput = document.getElementById('bid-amount');
    const bidBtn = document.getElementById('btn-bid');
    const buyBtn = document.getElementById('btn-buy-now');

    if (bidInput) bidInput.disabled = true;
    if (bidBtn) bidBtn.disabled = true;
    if (buyBtn) buyBtn.disabled = true;
    if (activeBox) activeBox.classList.add('d-none');
    if (endedBox) endedBox.classList.remove('d-none');
}

function updateCountdown() {
    const badge = document.getElementById('countdown-badge');
    if (!badge || !endTimeStr) return;

    const targetMs = new Date(endTimeStr.replace(' ', 'T')).getTime();
    if (isNaN(targetMs)) return;

    const diff = targetMs - Date.now();
    if (diff <= 0) {
        badge.className = 'badge bg-secondary ms-1';
        badge.textContent = 'ครบกำหนดปิดประมูลแล้ว';
        lockBiddingUI();
        if (!reloadedOnExpire && auctionStatus === 'available') {
            reloadedOnExpire = true;
            setTimeout(() => {
                refreshAuction().then(() => location.reload());
            }, 800);
        }
        return;
    }

    const totalSec = Math.floor(diff / 1000);
    const days = Math.floor(totalSec / 86400);
    const hours = Math.floor((totalSec % 86400) / 3600);
    const mins = Math.floor((totalSec % 3600) / 60);
    const secs = totalSec % 60;

    const parts = [];
    if (days > 0) parts.push(`${days} วัน`);
    parts.push(`${String(hours).padStart(2, '0')} ชม.`);
    parts.push(`${String(mins).padStart(2, '0')} น.`);
    parts.push(`${String(secs).padStart(2, '0')} วิ.`);
    badge.textContent = `เหลืออีก ${parts.join(' ')}`;
}

async function refreshAuction() {
    try {
        const res = await fetch(`api/get_auction.php?product_id=${productId}`);
        const data = await res.json();
        if (data.error) return;

        if (data.auction_end_time) {
            endTimeStr = data.auction_end_time;
        }
        auctionStatus = data.status;

        if (data.status !== 'available') {
            lockBiddingUI();
        }

        document.getElementById('live-price').innerText = Number(data.current_price).toLocaleString('th-TH') + ' บาท';

        const nextMin = data.has_bids
            ? (Number(data.current_price) + Number(data.bid_increment))
            : Number(data.start_price);

        const inputEl = document.getElementById('bid-amount');
        if (inputEl && document.activeElement !== inputEl) {
            if (nextMin > currentMinBid) {
                inputEl.value = nextMin;
            }
            inputEl.min = nextMin;
        }
        currentMinBid = nextMin;

        const maxInfoEl = document.getElementById('my-max-bid-info');
        if (maxInfoEl) {
            if (data.my_max_bid !== null) {
                maxInfoEl.innerText = `เพดานสูงสุดของคุณในรายการนี้: ${Number(data.my_max_bid).toLocaleString('th-TH')} บาท`;
            } else {
                maxInfoEl.innerText = '';
            }
        }

        const listEl = document.getElementById('bid-history');
        if (!data.bids || data.bids.length === 0) {
            listEl.innerHTML = '<li class="list-group-item text-muted">ยังไม่มีผู้เสนอราคา เป็นคนแรกได้เลย!</li>';
        } else {
            listEl.innerHTML = data.bids.map((b, idx) => `
                <li class="list-group-item d-flex justify-content-between align-items-center ${idx === 0 ? 'fw-bold text-primary' : ''}">
                    <span>
                        ${idx === 0 ? 'ผู้นำสูงสุด: ' : ''}${b.alias_name}
                        ${b.is_auto ? '<span class="badge bg-secondary ms-1">Auto Bid</span>' : ''}
                    </span>
                    <span>${Number(b.bid_amount).toLocaleString('th-TH')} บาท</span>
                </li>
            `).join('');
        }
    } catch (err) {
        console.error(err);
    }
}

async function submitBid() {
    const amount = parseFloat(document.getElementById('bid-amount').value);
    const alertBox = document.getElementById('bid-alert');
    const btn = document.getElementById('btn-bid');

    btn.disabled = true;
    try {
        const res = await fetch('api/place_bid.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ product_id: productId, bid_amount: amount })
        });
        const data = await res.json();

        alertBox.classList.remove('d-none', 'alert-success', 'alert-danger');
        alertBox.classList.add(data.success ? 'alert-success' : 'alert-danger');
        alertBox.innerText = data.message;

        currentMinBid = Number(data.new_price) + bidIncrement;
        const inputEl = document.getElementById('bid-amount');
        if (inputEl) {
            inputEl.value = currentMinBid;
        }
        await refreshAuction();
    } catch (err) {
        alertBox.classList.remove('d-none');
        alertBox.classList.add('alert-danger');
        alertBox.innerText = 'เกิดข้อผิดพลาดในการเชื่อมต่อ';
    } finally {
        btn.disabled = false;
    }
}

async function confirmBuyNow() {
    const modalEl = document.getElementById('buyNowModal');
    const modalInstance = bootstrap.Modal.getInstance(modalEl);
    if (modalInstance) modalInstance.hide();

    const alertBox = document.getElementById('bid-alert');
    const btn = document.getElementById('btn-buy-now');
    if (btn) btn.disabled = true;

    try {
        const res = await fetch('api/buy_now.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ product_id: productId })
        });
        const data = await res.json();
        alertBox.classList.remove('d-none', 'alert-success', 'alert-danger');
        alertBox.classList.add(data.success ? 'alert-success' : 'alert-danger');
        alertBox.innerText = data.message;

        if (data.success && data.redirect) {
            setTimeout(() => { window.location.href = data.redirect; }, 900);
        } else if (btn) {
            btn.disabled = false;
        }
    } catch (err) {
        alertBox.classList.remove('d-none');
        alertBox.classList.add('alert-danger');
        alertBox.innerText = 'เกิดข้อผิดพลาดในการซื้อทันที';
        if (btn) btn.disabled = false;
    }
}

async function confirmCloseAuction() {
    const modalEl = document.getElementById('closeAuctionModal');
    const modalInstance = bootstrap.Modal.getInstance(modalEl);
    if (modalInstance) modalInstance.hide();

    const alertBox = document.getElementById('bid-alert');
    const btn = document.getElementById('btn-close-auction');
    if (btn) btn.disabled = true;

    try {
        const res = await fetch('api/close_auction.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ product_id: productId })
        });
        const data = await res.json();
        alertBox.classList.remove('d-none', 'alert-success', 'alert-danger');
        alertBox.classList.add(data.success ? 'alert-success' : 'alert-danger');
        alertBox.innerText = data.message;

        if (data.success) {
            setTimeout(() => location.reload(), 1200);
        } else if (btn) {
            btn.disabled = false;
        }
    } catch (err) {
        alertBox.classList.remove('d-none');
        alertBox.classList.add('alert-danger');
        alertBox.innerText = 'เกิดข้อผิดพลาดในการปิดประมูล';
        if (btn) btn.disabled = false;
    }
}

updateCountdown();
refreshAuction();
setInterval(updateCountdown, 1000);
setInterval(refreshAuction, 3000);
</script>
<?php endif; ?>
</body>
</html>