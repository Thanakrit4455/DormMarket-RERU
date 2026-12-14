<?php
require_once 'config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: auth/login.php");
    exit;
}

$user_id = intval($_SESSION['user_id']);
$success = '';
$error   = '';

// อัปเดตข้อมูลโปรไฟล์
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    $full_name = trim($_POST['full_name'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $dorm_zone = trim($_POST['dorm_zone'] ?? '');

    if ($full_name === '' || $phone === '' || $dorm_zone === '') {
        $error = 'กรุณากรอกชื่อ เบอร์โทรศัพท์ และโซนหอพักให้ครบถ้วน';
    } else {
        $upd = $pdo->prepare("UPDATE users SET full_name = ?, phone = ?, dorm_zone = ? WHERE user_id = ?");
        $upd->execute([$full_name, $phone, $dorm_zone, $user_id]);

        $_SESSION['full_name'] = $full_name;
        $_SESSION['dorm_zone'] = $dorm_zone;
        $success = 'บันทึกการแก้ไขข้อมูลโปรไฟล์เรียบร้อยแล้ว';
    }
}

// เปลี่ยนรหัสผ่าน
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    $old_pass     = $_POST['old_password'] ?? '';
    $new_pass     = $_POST['new_password'] ?? '';
    $confirm_pass = $_POST['confirm_password'] ?? '';

    $uStmt = $pdo->prepare("SELECT password FROM users WHERE user_id = ?");
    $uStmt->execute([$user_id]);
    $hash = $uStmt->fetchColumn();

    if ($old_pass === '' || $new_pass === '' || $confirm_pass === '') {
        $error = 'กรุณากรอกข้อมูลรหัสผ่านให้ครบทุกช่อง';
    } elseif (!password_verify($old_pass, $hash)) {
        $error = 'รหัสผ่านเดิมไม่ถูกต้อง';
    } elseif (strlen($new_pass) < 6) {
        $error = 'รหัสผ่านใหม่ต้องมีความยาวอย่างน้อย 6 ตัวอักษร';
    } elseif ($new_pass !== $confirm_pass) {
        $error = 'รหัสผ่านใหม่และการยืนยันรหัสผ่านไม่ตรงกัน';
    } else {
        $newHash = password_hash($new_pass, PASSWORD_DEFAULT);
        $updPass = $pdo->prepare("UPDATE users SET password = ? WHERE user_id = ?");
        $updPass->execute([$newHash, $user_id]);
        $success = 'เปลี่ยนรหัสผ่านสำเร็จเรียบร้อยแล้ว';
    }
}

// ดึงข้อมูลผู้ใช้งานปัจจุบัน
$stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// สถิติส่วนตัว
$listedStmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE seller_id = ?");
$listedStmt->execute([$user_id]);
$total_listed = intval($listedStmt->fetchColumn());

$soldStmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE seller_id = ? AND status = 'sold'");
$soldStmt->execute([$user_id]);
$total_sold = intval($soldStmt->fetchColumn());

$boughtStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE buyer_id = ? AND payment_status IN ('paid', 'completed')");
$boughtStmt->execute([$user_id]);
$total_bought = intval($boughtStmt->fetchColumn());
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>โปรไฟล์ของฉัน - DormMarket RERU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <?php include 'includes/theme_assets.php'; ?>
</head>
<body class="d-flex flex-column min-vh-100">
<?php include 'includes/navbar.php'; ?>

<div class="container py-4 flex-grow-1">
    <div class="mb-4">
        <h4 class="fw-bold mb-1"><i class="bi bi-person-gear me-2 text-primary"></i>โปรไฟล์และการตั้งค่าบัญชี</h4>
        <div class="text-muted small">จัดการข้อมูลติดต่อ โซนหอพักปัจจุบัน และความปลอดภัยของบัญชี</div>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success"><i class="bi bi-check-circle me-1"></i><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><i class="bi bi-exclamation-triangle me-1"></i><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- การ์ดข้อมูลสรุปและสถิติ -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4 p-4 text-center mb-4">
                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width: 78px; height: 78px; font-size: 2.2rem;">
                    <i class="bi bi-person-fill"></i>
                </div>
                <h5 class="fw-bold mb-1"><?php echo htmlspecialchars($user['full_name']); ?></h5>
                <div class="text-muted small mb-2">รหัสนักศึกษา: <?php echo htmlspecialchars($user['student_id']); ?></div>
                <span class="badge bg-primary-subtle text-primary mx-auto mb-3">
                    <i class="bi bi-geo-alt me-1"></i><?php echo htmlspecialchars($user['dorm_zone']); ?>
                </span>

                <div class="row g-2 border-top pt-3 text-center">
                    <div class="col-4">
                        <div class="fs-5 fw-bold text-primary"><?php echo $total_listed; ?></div>
                        <div class="small text-muted">ลงขาย</div>
                    </div>
                    <div class="col-4 border-start border-end">
                        <div class="fs-5 fw-bold text-success"><?php echo $total_sold; ?></div>
                        <div class="small text-muted">ขายสำเร็จ</div>
                    </div>
                    <div class="col-4">
                        <div class="fs-5 fw-bold text-warning"><?php echo $total_bought; ?></div>
                        <div class="small text-muted">ซื้อสำเร็จ</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ฟอร์มแก้ไขข้อมูล -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
                <h5 class="fw-bold mb-3"><i class="bi bi-pencil-square me-2 text-primary"></i>แก้ไขข้อมูลส่วนตัวและโซนหอพัก</h5>
                <form method="POST">
                    <input type="hidden" name="action" value="update_profile">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">รหัสนักศึกษา (แก้ไขไม่ได้)</label>
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['student_id']); ?>" disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">ชื่อ-นามสกุล *</label>
                            <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">เบอร์โทรศัพท์ติดต่อ *</label>
                            <input type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($user['phone']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">โซนหอพักปัจจุบัน *</label>
                            <input type="text" name="dorm_zone" class="form-control" value="<?php echo htmlspecialchars($user['dorm_zone']); ?>" placeholder="เช่น โซนหน้า ม.ราชภัฏร้อยเอ็ด, บ้านเกาะแก้ว" required>
                        </div>
                    </div>
                    <div class="mt-3 text-end">
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-save me-1"></i>บันทึกข้อมูลโปรไฟล์
                        </button>
                    </div>
                </form>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4">
                <h5 class="fw-bold mb-3"><i class="bi bi-shield-lock me-2 text-warning"></i>เปลี่ยนรหัสผ่าน</h5>
                <form method="POST">
                    <input type="hidden" name="action" value="change_password">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">รหัสผ่านเดิม *</label>
                            <input type="password" name="old_password" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">รหัสผ่านใหม่ (6 ตัวขึ้นไป) *</label>
                            <input type="password" name="new_password" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">ยืนยันรหัสผ่านใหม่ *</label>
                            <input type="password" name="confirm_password" class="form-control" required>
                        </div>
                    </div>
                    <div class="mt-3 text-end">
                        <button type="submit" class="btn btn-outline-primary px-4 fw-semibold">
                            <i class="bi bi-key me-1"></i>อัปเดตรหัสผ่าน
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>