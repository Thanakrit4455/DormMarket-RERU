<?php
require_once '../config/db.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_id = trim($_POST['student_id']);
    $full_name  = trim($_POST['full_name']);
    $email      = trim($_POST['email']);
    $phone      = trim($_POST['phone']);
    $dorm_zone  = trim($_POST['dorm_zone']);
    $password   = $_POST['password'];

    if (empty($student_id) || empty($full_name) || empty($email) || empty($password)) {
        $error = 'กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน';
    } else {
        // ตรวจสอบว่ารหัสนักศึกษาหรืออีเมลซ้ำหรือไม่
        $stmt = $pdo->prepare("SELECT user_id FROM users WHERE student_id = ? OR email = ?");
        $stmt->execute([$student_id, $email]);
        
        if ($stmt->rowCount() > 0) {
            $error = 'รหัสนักศึกษาหรืออีเมลนี้ถูกใช้งานแล้ว';
        } else {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
            $insert = $pdo->prepare("INSERT INTO users (student_id, full_name, email, password_hash, phone, dorm_zone) VALUES (?, ?, ?, ?, ?, ?)");
            if ($insert->execute([$student_id, $full_name, $email, $password_hash, $phone, $dorm_zone])) {
                $success = 'สมัครสมาชิกสำเร็จ! กำลังพากลับไปหน้าเข้าสู่ระบบ...';
                header("refresh:2;url=login.php");
            } else {
                $error = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล';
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
    <title>สมัครสมาชิก - DormMarket RERU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow-sm border-0 rounded-4">
                <div class="card-body p-4 p-md-5">
                    <h3 class="fw-bold mb-1">สมัครสมาชิก</h3>
                    <p class="text-muted mb-4">ตลาดซื้อขาย-ประมูลของมือสองสำหรับนักศึกษาหอพัก</p>

                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                    <?php endif; ?>
                    <?php if ($success): ?>
                        <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label">รหัสนักศึกษา</label>
                            <input type="text" name="student_id" class="form-control" placeholder="เช่น 68424701037" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">ชื่อ - นามสกุล</label>
                            <input type="text" name="full_name" class="form-control" placeholder="ระบุชื่อและนามสกุล" required>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">อีเมล</label>
                                <input type="email" name="email" class="form-control" placeholder="student@reru.ac.th" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">เบอร์โทรศัพท์ / Line ID</label>
                                <input type="text" name="phone" class="form-control" placeholder="08X-XXX-XXXX" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">หอพัก / โซนที่พักอาศัย</label>
                            <select name="dorm_zone" class="form-select" required>
                                <option value="">-- เลือกโซนหอพัก --</option>
                                <option value="หอพักในมหาวิทยาลัย">หอพักในมหาวิทยาลัย</option>
                                <option value="โซนหน้ามหาวิทยาลัย">โซนหน้ามหาวิทยาลัย</option>
                                <option value="โซนข้างมหาวิทยาลัย / บ้านเกาะแก้ว">โซนข้างมหาวิทยาลัย / บ้านเกาะแก้ว</option>
                                <option value="หอพักเอกชนอื่นๆ ในพื้นที่">หอพักเอกชนอื่นๆ ในพื้นที่</option>
                            </select>
                        </div>
                        <div class="mb-4">
                            <label class="form-label">รหัสผ่าน</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 py-2 rounded-3 fw-semibold">ลงทะเบียนเข้าใช้งาน</button>
                    </form>
                    <div class="text-center mt-3">
                        <span class="text-muted">มีบัญชีอยู่แล้ว?</span> <a href="login.php" class="text-decoration-none">เข้าสู่ระบบ</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>