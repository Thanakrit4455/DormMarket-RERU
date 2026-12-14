<?php
require_once 'config/db.php';

$category     = $_GET['category'] ?? '';
$listing_type = $_GET['listing_type'] ?? '';
$timing_mode  = $_GET['timing_mode'] ?? '';
$search       = trim($_GET['search'] ?? '');
$current_role = $_SESSION['role'] ?? 'student';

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
if ($search !== '') {
    $sql .= " AND (p.title LIKE ? OR p.description LIKE ? OR u.dorm_zone LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= " ORDER BY p.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DormMarket - ตลาดซื้อขาย-ประมูลของมือสองหอพัก</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .product-img { height: 200px; object-fit: cover; }
        .product-card { transition: transform 0.15s ease, box-shadow 0.15s ease; }
        .product-card:hover { transform: translateY(-3px); box-shadow: 0 0.5rem 1rem rgba(0,0,0,0.08) !important; }
    </style>
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php">DormMarket RERU</a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if (isset($_SESSION['user_id'])): ?>
                <span class="text-light small me-2 d-none d-md-inline">
                    สวัสดี, <?php echo htmlspecialchars($_SESSION['full_name']); ?> (<?php echo htmlspecialchars($_SESSION['dorm_zone']); ?>)
                </span>
                <?php if ($current_role === 'admin'): ?>
                    <a href="admin_dashboard.php" class="btn btn-info btn-sm fw-semibold text-dark">สรุปยอด Admin</a>
                <?php endif; ?>
                <a href="my_orders.php" class="btn btn-warning btn-sm fw-semibold text-dark">รายการของฉัน / ตรวจสลิป</a>
                <a href="add_product.php" class="btn btn-primary btn-sm">+ ลงขาย / ประมูล</a>
                <a href="auth/logout.php" class="btn btn-outline-light btn-sm">ออกจากระบบ</a>
            <?php else: ?>
                <a href="auth/login.php" class="btn btn-outline-light btn-sm">เข้าสู่ระบบ</a>
                <a href="auth/register.php" class="btn btn-primary btn-sm">สมัครสมาชิก</a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<div class="container py-4">
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-3 p-md-4">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-1">ค้นหาสินค้า / โซนหอพัก</label>
                    <input type="text" name="search" class="form-control" value="<?php echo htmlspecialchars($search); ?>" placeholder="เช่น พัดลม, ตู้เย็น, บ้านเกาะแก้ว...">
                </div>
                <div class="col-md-3">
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
                    <label class="form-label small fw-semibold mb-1">รูปแบบ</label>
                    <select name="listing_type" class="form-select">
                        <option value="">ทั้งหมด</option>
                        <option value="fixed_price" <?php if ($listing_type === 'fixed_price') echo 'selected'; ?>>ขายขาด</option>
                        <option value="auction" <?php if ($listing_type === 'auction') echo 'selected'; ?>>ประมูล</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">ช่วงเวลา</label>
                    <select name="timing_mode" class="form-select">
                        <option value="">ทั้งหมด</option>
                        <option value="immediate" <?php if ($timing_mode === 'immediate') echo 'selected'; ?>>ส่งมอบทันที</option>
                        <option value="cross_term" <?php if ($timing_mode === 'cross_term') echo 'selected'; ?>>ข้ามเทอม</option>
                    </select>
                </div>
                <div class="col-md-1 d-grid">
                    <button type="submit" class="btn btn-dark">กรอง</button>
                </div>
            </form>
        </div>
    </div>

    <?php if (empty($products)): ?>
        <div class="alert alert-info text-center py-4 rounded-4">ยังไม่มีรายการสินค้าที่ตรงกับเงื่อนไขครับ</div>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($products as $p): ?>
                <div class="col-sm-6 col-lg-4">
                    <div class="card h-100 border-0 shadow-sm rounded-4 product-card overflow-hidden">
                        <img src="<?php echo htmlspecialchars($p['image_path']); ?>" class="card-img-top product-img" alt="<?php echo htmlspecialchars($p['title']); ?>">
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex flex-wrap gap-1 mb-2">
                                <?php if ($p['listing_type'] === 'auction'): ?>
                                    <span class="badge bg-warning text-dark">ประมูล</span>
                                <?php else: ?>
                                    <span class="badge bg-success">ขายราคาเดียว</span>
                                <?php endif; ?>

                                <?php if ($p['timing_mode'] === 'cross_term'): ?>
                                    <span class="badge bg-info text-dark">ฝากขาย/จองข้ามเทอม</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">ส่งมอบทันที</span>
                                <?php endif; ?>
                            </div>

                            <h5 class="card-title fw-bold mb-1"><?php echo htmlspecialchars($p['title']); ?></h5>
                            <p class="text-muted small mb-2">โซน: <?php echo htmlspecialchars($p['dorm_zone']); ?> • โดย <?php echo htmlspecialchars($p['seller_name']); ?></p>

                            <?php if ($p['timing_mode'] === 'cross_term'): ?>
                                <div class="small text-primary mb-2">นัดรับ: <?php echo htmlspecialchars($p['pickup_schedule']); ?></div>
                            <?php endif; ?>

                            <div class="mt-auto pt-2 border-top d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="text-muted small"><?php echo ($p['listing_type'] === 'auction') ? 'ราคาล่าสุด' : 'ราคาขาย'; ?></div>
                                    <div class="fs-5 fw-bold text-primary"><?php echo number_format($p['current_price'], 0); ?> บาท</div>
                                </div>
                                <a href="product_detail.php?id=<?php echo $p['product_id']; ?>" class="btn btn-outline-dark btn-sm rounded-3 px-3">ดูรายละเอียด</a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
</body>
</html>