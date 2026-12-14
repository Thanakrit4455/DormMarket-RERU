<?php
require_once 'config/db.php';

$category     = $_GET['category'] ?? '';
$listing_type = $_GET['listing_type'] ?? '';
$timing_mode  = $_GET['timing_mode'] ?? '';
$dorm_zone    = $_GET['dorm_zone'] ?? '';
$sort_by      = $_GET['sort'] ?? 'newest';
$search       = trim($_GET['search'] ?? '');

$hasActiveFilter = ($category !== '' || $listing_type !== '' || $timing_mode !== '' || $dorm_zone !== '' || $search !== '' || ($sort_by !== '' && $sort_by !== 'newest'));

$zoneStmt = $pdo->query("
    SELECT DISTINCT u.dorm_zone
    FROM products p
    JOIN users u ON p.seller_id = u.user_id
    WHERE p.status = 'available' AND u.dorm_zone IS NOT NULL AND u.dorm_zone != ''
    ORDER BY u.dorm_zone ASC
");
$availableZones = $zoneStmt->fetchAll(PDO::FETCH_COLUMN);

$sql = "SELECT p.*, u.full_name AS seller_name, u.dorm_zone
        FROM products p
        JOIN users u ON p.seller_id = u.user_id
        WHERE p.status = 'available'";
$params = [];

if ($category !== '') {
    $sql .= " AND p.category = ?";
    $params[] = $category;
}
if ($listing_type !== '') {
    $sql .= " AND p.listing_type = ?";
    $params[] = $listing_type;
}
if ($timing_mode !== '') {
    $sql .= " AND p.timing_mode = ?";
    $params[] = $timing_mode;
}
if ($dorm_zone !== '') {
    $sql .= " AND u.dorm_zone = ?";
    $params[] = $dorm_zone;
}
if ($search !== '') {
    $sql .= " AND (p.title LIKE ? OR p.description LIKE ? OR u.dorm_zone LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

switch ($sort_by) {
    case 'ending_soon':
        $sql .= " ORDER BY (p.listing_type = 'auction' AND p.auction_end_time IS NOT NULL) DESC, p.auction_end_time ASC, p.created_at DESC";
        break;
    case 'price_asc':
        $sql .= " ORDER BY p.current_price ASC, p.created_at DESC";
        break;
    case 'price_desc':
        $sql .= " ORDER BY p.current_price DESC, p.created_at DESC";
        break;
    default:
        $sql .= " ORDER BY p.created_at DESC";
        break;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

$totalAvailable = count($products);
$auctionCount   = 0;
$crossTermCount = 0;
foreach ($products as $item) {
    if (($item['listing_type'] ?? '') === 'auction') {
        $auctionCount++;
    }
    if (($item['timing_mode'] ?? '') === 'cross_term') {
        $crossTermCount++;
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DormMarket RERU - ตลาดซื้อขาย-ประมูลของมือสองหอพัก</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <?php include 'includes/theme_assets.php'; ?>
    <style>
        .hero-banner {
            position: relative;
            overflow: hidden;
            background: linear-gradient(125deg, #0f172a 0%, #1e3a8a 52%, #2563eb 100%);
            background-size: 200% 200%;
            animation: heroGradientShift 10s ease infinite;
            color: #ffffff;
            border-radius: 1.35rem;
            box-shadow: 0 16px 36px rgba(15, 23, 42, 0.22);
        }
        @keyframes heroGradientShift {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }
        .hero-glow {
            position: absolute;
            width: 280px;
            height: 280px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(96, 165, 250, 0.35) 0%, rgba(96, 165, 250, 0) 70%);
            top: -80px;
            right: -60px;
            pointer-events: none;
        }
        .hero-pill {
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(6px);
            color: #e0f2fe;
            border: 1px solid rgba(255, 255, 255, 0.24);
            font-size: 0.8rem;
            padding: 0.38rem 0.9rem;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
        }
        .hero-action-btn {
            font-size: 0.88rem;
            padding: 0.55rem 0.95rem;
            border-radius: 0.75rem;
            white-space: nowrap;
        }
        .stat-card {
            border-radius: 1.1rem;
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--dm-shadow-hover) !important;
        }
        .stat-icon-box {
            width: 44px;
            height: 44px;
            border-radius: 0.85rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
        }
        [data-theme="dark"] .stat-icon-box.bg-primary-subtle {
            background-color: rgba(59, 130, 246, 0.2) !important;
            color: #93c5fd !important;
        }
        [data-theme="dark"] .stat-icon-box.bg-warning-subtle {
            background-color: rgba(245, 158, 11, 0.2) !important;
            color: #fcd34d !important;
        }
        [data-theme="dark"] .stat-icon-box.bg-success-subtle {
            background-color: rgba(16, 185, 129, 0.2) !important;
            color: #6ee7b7 !important;
        }
        .quick-chip {
            border-radius: 999px;
            padding: 0.42rem 1rem;
            font-size: 0.85rem;
            font-weight: 500;
            border: 1px solid var(--dm-border);
            background-color: var(--dm-surface);
            color: var(--dm-text);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            transition: all 0.2s ease;
        }
        .quick-chip:hover, .quick-chip.active {
            background-color: var(--dm-primary);
            border-color: var(--dm-primary);
            color: #ffffff;
            transform: translateY(-1px);
        }
        .product-card {
            border-radius: 1.15rem !important;
            overflow: hidden;
        }
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--dm-shadow-hover) !important;
            border-color: var(--dm-primary) !important;
        }
        .product-img-wrap {
            height: 215px;
            background: var(--dm-surface-alt);
            overflow: hidden;
            position: relative;
        }
        .product-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.35s ease;
        }
        .product-card:hover .product-img {
            transform: scale(1.06);
        }
        .auction-timer-overlay {
            position: absolute;
            bottom: 10px;
            left: 10px;
            background: rgba(15, 23, 42, 0.82);
            backdrop-filter: blur(4px);
            color: #fde047;
            font-size: 0.76rem;
            padding: 0.28rem 0.65rem;
            border-radius: 0.55rem;
            font-weight: 600;
        }
        .price-highlight {
            color: var(--dm-primary);
            font-weight: 700;
            font-size: 1.3rem;
        }
        .btn-detail {
            background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
            color: #ffffff !important;
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 0.7rem;
            padding: 0.48rem 1rem;
            font-size: 0.86rem;
            font-weight: 600;
            transition: all 0.2s ease;
        }
        .btn-detail:hover {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            transform: translateY(-1px);
        }
    </style>
</head>
<body class="d-flex flex-column min-vh-100">
<?php include 'includes/navbar.php'; ?>

<div class="container py-4 flex-grow-1">
    <div class="hero-banner p-4 p-md-5 mb-4">
        <div class="hero-glow"></div>
        <div class="row align-items-center g-4 position-relative">
            <div class="col-lg-7">
                <span class="hero-pill mb-3"><i class="bi bi-buildings"></i> ตลาดกลางนักศึกษาหอพัก มหาวิทยาลัยราชภัฏร้อยเอ็ด</span>
                <h2 class="fw-bold mb-2">ส่งต่อของใช้ในหอพักอย่างปลอดภัยและตรงจังหวะเวลา</h2>
                <p class="mb-0 text-white-50 fs-6">
                    รองรับการซื้อขายราคาเดียว การประมูลตั้งเพดานอัตโนมัติ (Proxy Bid) ปกปิดตัวตนผู้ประมูลด้วยโค้ดนามแฝง
                    และการฝากขาย/จองข้ามเทอมสำหรับนักศึกษา
                </p>
            </div>
            <div class="col-lg-5 text-lg-end">
                <div class="d-flex flex-wrap flex-lg-nowrap gap-2 justify-content-lg-end">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <a href="add_product.php" class="btn btn-warning fw-semibold text-dark hero-action-btn shadow-sm">
                            <i class="bi bi-plus-lg me-1"></i>ลงขาย / ประมูล
                        </a>
                    <?php endif; ?>
                    <a href="about.php" class="btn btn-info fw-semibold text-dark hero-action-btn shadow-sm">เกี่ยวกับเรา</a>
                    <a href="contact.php" class="btn btn-outline-light fw-semibold hero-action-btn">ติดต่อเรา</a>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="surface-card stat-card p-3 p-md-4 d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small">สินค้าพร้อมใช้งานที่แสดง</div>
                    <div class="fs-3 fw-bold"><?php echo number_format($totalAvailable); ?> <span class="fs-6 fw-normal text-muted">รายการ</span></div>
                </div>
                <span class="stat-icon-box bg-primary-subtle text-primary"><i class="bi bi-box-seam"></i></span>
            </div>
        </div>
        <div class="col-md-4">
            <div class="surface-card stat-card p-3 p-md-4 d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small">รายการเปิดประมูล</div>
                    <div class="fs-3 fw-bold text-warning"><?php echo number_format($auctionCount); ?> <span class="fs-6 fw-normal text-muted">รายการ</span></div>
                </div>
                <span class="stat-icon-box bg-warning-subtle text-warning"><i class="bi bi-hammer"></i></span>
            </div>
        </div>
        <div class="col-md-4">
            <div class="surface-card stat-card p-3 p-md-4 d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small">โหมดฝากขาย / จองข้ามเทอม</div>
                    <div class="fs-3 fw-bold text-success"><?php echo number_format($crossTermCount); ?> <span class="fs-6 fw-normal text-muted">รายการ</span></div>
                </div>
                <span class="stat-icon-box bg-success-subtle text-success"><i class="bi bi-calendar2-check"></i></span>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div class="d-flex flex-wrap gap-2">
            <a href="index.php" class="quick-chip <?php echo ($listing_type === '' && $timing_mode === '' && $dorm_zone === '') ? 'active' : ''; ?>"><i class="bi bi-grid"></i> ทั้งหมด</a>
            <a href="index.php?listing_type=auction" class="quick-chip <?php echo ($listing_type === 'auction') ? 'active' : ''; ?>"><i class="bi bi-hammer"></i> ประมูลสไตล์ eBay</a>
            <a href="index.php?listing_type=fixed_price" class="quick-chip <?php echo ($listing_type === 'fixed_price') ? 'active' : ''; ?>"><i class="bi bi-tag"></i> ขายราคาเดียว</a>
            <a href="index.php?timing_mode=cross_term" class="quick-chip <?php echo ($timing_mode === 'cross_term') ? 'active' : ''; ?>"><i class="bi bi-calendar-event"></i> ฝากขาย/จองข้ามเทอม</a>
            <?php if (!empty($_SESSION['dorm_zone'])): ?>
                <a href="index.php?dorm_zone=<?php echo urlencode($_SESSION['dorm_zone']); ?>" class="quick-chip <?php echo ($dorm_zone === $_SESSION['dorm_zone']) ? 'active' : ''; ?>">
                    <i class="bi bi-geo-alt-fill text-danger"></i> โซนหอพักของฉัน
                </a>
            <?php endif; ?>
        </div>
        <?php if ($hasActiveFilter): ?>
            <a href="index.php" class="btn btn-outline-danger btn-sm rounded-pill px-3 fw-semibold">
                <i class="bi bi-x-circle me-1"></i>ล้างตัวกรอง
            </a>
        <?php endif; ?>
    </div>

    <div class="surface-card rounded-4 mb-4">
        <div class="card-body p-3 p-md-4">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1"><i class="bi bi-search me-1"></i>ค้นหาสินค้า</label>
                    <input type="text" name="search" class="form-control" value="<?php echo htmlspecialchars($search); ?>" placeholder="เช่น พัดลม, ตู้เย็น, การ์ด...">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">หมวดหมู่</label>
                    <select name="category" class="form-select">
                        <option value="">ทุกหมวดหมู่</option>
                        <option value="เครื่องใช้ไฟฟ้าในหอพัก" <?php if ($category === 'เครื่องใช้ไฟฟ้าในหอพัก') echo 'selected'; ?>>เครื่องใช้ไฟฟ้าในหอพัก</option>
                        <option value="เฟอร์นิเจอร์และของแต่งห้อง" <?php if ($category === 'เฟอร์นิเจอร์และของแต่งห้อง') echo 'selected'; ?>>เฟอร์นิเจอร์และของแต่งห้อง</option>
                        <option value="หนังสือเรียนและอุปกรณ์การเรียน" <?php if ($category === 'หนังสือเรียนและอุปกรณ์การเรียน') echo 'selected'; ?>>หนังสือเรียนและอุปกรณ์การเรียน</option>
                        <option value="อุปกรณ์ไอทีและคอมพิวเตอร์" <?php if ($category === 'อุปกรณ์ไอทีและคอมพิวเตอร์') echo 'selected'; ?>>อุปกรณ์ไอทีและคอมพิวเตอร์</option>
                        <option value="อื่นๆ" <?php if ($category === 'อื่นๆ') echo 'selected'; ?>>อื่นๆ</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">โซนหอพัก</label>
                    <select name="dorm_zone" class="form-select">
                        <option value="">ทุกโซนหอพัก</option>
                        <?php foreach ($availableZones as $z): ?>
                            <option value="<?php echo htmlspecialchars($z); ?>" <?php if ($dorm_zone === $z) echo 'selected'; ?>>
                                <?php echo htmlspecialchars($z); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">รูปแบบ / ช่วงเวลา</label>
                    <select name="listing_type" class="form-select">
                        <option value="">ทุกรูปแบบ</option>
                        <option value="fixed_price" <?php if ($listing_type === 'fixed_price') echo 'selected'; ?>>ขายราคาเดียว</option>
                        <option value="auction" <?php if ($listing_type === 'auction') echo 'selected'; ?>>ประมูล</option>
                    </select>
                    <input type="hidden" name="timing_mode" value="<?php echo htmlspecialchars($timing_mode); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1"><i class="bi bi-sort-down me-1"></i>เรียงตาม</label>
                    <select name="sort" class="form-select">
                        <option value="newest" <?php if ($sort_by === 'newest') echo 'selected'; ?>>ลงขายล่าสุด</option>
                        <option value="ending_soon" <?php if ($sort_by === 'ending_soon') echo 'selected'; ?>>ใกล้ปิดประมูลเร็วสุด</option>
                        <option value="price_asc" <?php if ($sort_by === 'price_asc') echo 'selected'; ?>>ราคา: ต่ำ → สูง</option>
                        <option value="price_desc" <?php if ($sort_by === 'price_desc') echo 'selected'; ?>>ราคา: สูง → ต่ำ</option>
                    </select>
                </div>
                <div class="col-md-1 d-grid">
                    <button type="submit" class="btn btn-primary fw-semibold">กรอง</button>
                </div>
            </form>
        </div>
    </div>

    <?php if (empty($products)): ?>
        <div class="surface-card rounded-4 text-center py-5 px-3 text-muted">
            <i class="bi bi-inbox fs-1 d-block mb-2"></i>
            ยังไม่มีรายการสินค้าที่ตรงกับเงื่อนไขที่ค้นหาครับ
            <div class="mt-3">
                <a href="index.php" class="btn btn-outline-primary btn-sm">ล้างตัวกรองทั้งหมด</a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($products as $p): ?>
                <div class="col-sm-6 col-lg-4">
                    <div class="card h-100 product-card">
                        <div class="product-img-wrap">
                            <img src="<?php echo htmlspecialchars($p['image_path']); ?>" class="product-img" alt="<?php echo htmlspecialchars($p['title']); ?>">
                            <?php if ($p['listing_type'] === 'auction' && !empty($p['auction_end_time'])): ?>
                                <div class="auction-timer-overlay" data-end-time="<?php echo htmlspecialchars($p['auction_end_time']); ?>">
                                    <i class="bi bi-clock me-1"></i>ปิด: <?php echo htmlspecialchars($p['auction_end_time']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="card-body d-flex flex-column p-4">
                            <div class="d-flex flex-wrap gap-1 mb-2">
                                <?php if ($p['listing_type'] === 'auction'): ?>
                                    <span class="badge bg-warning text-dark"><i class="bi bi-hammer me-1"></i>ประมูล</span>
                                <?php else: ?>
                                    <span class="badge bg-success"><i class="bi bi-tag me-1"></i>ขายราคาเดียว</span>
                                <?php endif; ?>

                                <?php if ($p['timing_mode'] === 'cross_term'): ?>
                                    <span class="badge bg-info text-dark">ฝากขาย/จองข้ามเทอม</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">ส่งมอบทันที</span>
                                <?php endif; ?>
                            </div>

                            <div class="small text-muted mb-1"><?php echo htmlspecialchars($p['category']); ?></div>
                            <h5 class="card-title fw-bold mb-1"><?php echo htmlspecialchars($p['title']); ?></h5>
                            <p class="text-muted small mb-2">
                                <i class="bi bi-geo-alt me-1 text-danger"></i><?php echo htmlspecialchars($p['dorm_zone']); ?> • โดย <?php echo htmlspecialchars($p['seller_name']); ?>
                            </p>

                            <?php if ($p['timing_mode'] === 'cross_term'): ?>
                                <div class="small text-primary fw-medium mb-2"><i class="bi bi-calendar-check me-1"></i>นัดรับ: <?php echo htmlspecialchars($p['pickup_schedule']); ?></div>
                            <?php endif; ?>

                            <div class="mt-auto pt-3 border-top d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="text-muted small"><?php echo ($p['listing_type'] === 'auction') ? 'ราคาล่าสุด' : 'ราคาขาย'; ?></div>
                                    <div class="price-highlight"><?php echo number_format($p['current_price'], 0); ?> บาท</div>
                                </div>
                                <a href="product_detail.php?id=<?php echo $p['product_id']; ?>" class="btn btn-detail text-decoration-none">
                                    ดูรายละเอียด <i class="bi bi-arrow-right-short"></i>
                                </a>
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
<script>
function updateCardTimers() {
    document.querySelectorAll('.auction-timer-overlay[data-end-time]').forEach(el => {
        const endStr = el.getAttribute('data-end-time');
        const target = new Date(endStr.replace(' ', 'T')).getTime();
        if (isNaN(target)) return;
        const diff = target - Date.now();
        if (diff <= 0) {
            el.innerHTML = '<i class="bi bi-hourglass-bottom me-1"></i>ครบกำหนดปิดประมูล';
            return;
        }
        const totalSec = Math.floor(diff / 1000);
        const d = Math.floor(totalSec / 86400);
        const h = Math.floor((totalSec % 86400) / 3600);
        const m = Math.floor((totalSec % 3600) / 60);
        const s = totalSec % 60;
        const text = (d > 0 ? `${d}ว. ` : '') + `${String(h).padStart(2,'0')}:${String(m).padStart(2,'0')}:${String(s).padStart(2,'0')}`;
        el.innerHTML = `<i class="bi bi-stopwatch me-1"></i>เหลือ ${text}`;
    });
}
updateCardTimers();
setInterval(updateCardTimers, 1000);
</script>
</body>
</html>