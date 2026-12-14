<?php
require_once 'config/db.php';

$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sender_name  = trim($_POST['sender_name'] ?? '');
    $student_id   = trim($_POST['student_id'] ?? '');
    $contact_info = trim($_POST['contact_info'] ?? '');
    $subject      = trim($_POST['subject'] ?? '');
    $message_body = trim($_POST['message_body'] ?? '');

    if ($sender_name === '' || $contact_info === '' || $subject === '' || $message_body === '') {
        $error = 'กรุณากรอกข้อมูลที่มีเครื่องหมาย * ให้ครบถ้วน';
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO contact_messages (sender_name, student_id, contact_info, subject, message_body)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$sender_name, $student_id, $contact_info, $subject, $message_body]);
            $success = 'ส่งข้อความถึงผู้ดูแลระบบเรียบร้อยแล้ว ขอบคุณที่ติดต่อเราครับ';
        } catch (Exception $e) {
            $error = 'ไม่สามารถบันทึกข้อความได้ กรุณาลองใหม่อีกครั้ง';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ติดต่อเรา - DormMarket RERU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <?php include 'includes/theme_assets.php'; ?>
</head>
<body class="d-flex flex-column min-vh-100">
<?php include 'includes/navbar.php'; ?>

<div class="container py-5 flex-grow-1">
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 p-4 h-100">
                <h4 class="fw-bold mb-3"><i class="bi bi-headset me-2 text-primary"></i>ช่องทางติดต่อผู้ดูแลระบบ</h4>
                <p class="text-muted small mb-4">
                    หากพบปัญหาการใช้งาน การประมูล การนัดรับสินค้า หรือต้องการแจ้งรายงานความผิดปกติ
                    สามารถติดต่อทีมผู้ดูแลระบบได้ตามข้อมูลด้านล่างหรือส่งข้อความผ่านแบบฟอร์ม
                </p>

                <div class="mb-3">
                    <div class="fw-semibold"><i class="bi bi-person-badge me-1 text-primary"></i> ผู้ดูแลระบบหลัก</div>
                    <div class="text-muted small">นายธนกฤต ณ อุบล (สาขาเทคโนโลยีสารสนเทศ)</div>
                </div>
                <div class="mb-3">
                    <div class="fw-semibold"><i class="bi bi-telephone me-1 text-success"></i> เบอร์โทรศัพท์ติดต่อ</div>
                    <div class="text-muted small">098-728-7100 (เวลาทำการ 09:00 – 20:00 น.)</div>
                </div>
                <div class="mb-3">
                    <div class="fw-semibold"><i class="bi bi-geo-alt me-1 text-danger"></i> พื้นที่ให้บริการและจุดนัดรับแนะนำ</div>
                    <div class="text-muted small">โซนหน้ามหาวิทยาลัยราชภัฏร้อยเอ็ด, บ้านเกาะแก้ว, และหอพักเครือข่ายรอบมหาวิทยาลัย</div>
                </div>
                <div class="alert alert-info border small mb-0 mt-auto">
                    <strong><i class="bi bi-shield-exclamation me-1"></i>คำแนะนำความปลอดภัย:</strong> แนะนำให้นัดรับสินค้าในพื้นที่สาธารณะที่มีแสงสว่างและผู้คนพลุกพล่านบริเวณหน้าหอพักหรือหน้ามหาวิทยาลัย
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 p-4">
                <h4 class="fw-bold mb-3"><i class="bi bi-envelope-paper me-2 text-primary"></i>ส่งข้อความ / แจ้งปัญหาการใช้งาน</h4>

                <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <form method="POST">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">ชื่อ-นามสกุล *</label>
                            <input type="text" name="sender_name" class="form-control"
                                   value="<?php echo htmlspecialchars($_SESSION['full_name'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">รหัสนักศึกษา (ถ้ามี)</label>
                            <input type="text" name="student_id" class="form-control" placeholder="เช่น 68424701037">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">เบอร์โทรศัพท์หรืออีเมลติดต่อกลับ *</label>
                        <input type="text" name="contact_info" class="form-control" placeholder="เช่น 098-xxx-xxxx หรืออีเมล" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">หัวข้อที่ติดต่อ *</label>
                        <select name="subject" class="form-select" required>
                            <option value="สอบถามการใช้งานระบบ">สอบถามการใช้งานระบบ</option>
                            <option value="แจ้งปัญหาการประมูล / คำสั่งซื้อ">แจ้งปัญหาการประมูล / คำสั่งซื้อ</option>
                            <option value="รายงานพฤติกรรมไม่เหมาะสม">รายงานพฤติกรรมไม่เหมาะสม</option>
                            <option value="ข้อเสนอแนะเพิ่มเติม">ข้อเสนอแนะเพิ่มเติม</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">รายละเอียดข้อความ *</label>
                        <textarea name="message_body" class="form-control" rows="4" placeholder="พิมพ์รายละเอียดที่ต้องการติดต่อหรือแจ้งปัญหา..." required></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 rounded-3 fw-semibold">
                        <i class="bi bi-send me-1"></i>ส่งข้อความถึงผู้ดูแลระบบ
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>