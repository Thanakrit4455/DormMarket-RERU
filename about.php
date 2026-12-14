<?php
require_once 'config/db.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>เกี่ยวกับเรา - DormMarket RERU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <?php include 'includes/theme_assets.php'; ?>
</head>
<body class="d-flex flex-column min-vh-100">
<?php include 'includes/navbar.php'; ?>

<div class="container py-5 flex-grow-1">
    <div class="card border-0 shadow-sm rounded-4 p-4 p-md-5 mb-4">
        <span class="badge bg-primary-subtle text-primary mb-2" style="width: fit-content;">
            <i class="bi bi-info-circle me-1"></i>เกี่ยวกับแพลตฟอร์ม
        </span>
        <h2 class="fw-bold mb-3">DormMarket RERU คืออะไร?</h2>
        <p class="text-muted fs-6 lh-lg">
            <strong>DormMarket RERU</strong> คือเว็บแอปพลิเคชันต้นแบบสำหรับซื้อขายและประมูลสินค้ามือสองภายในชุมชนหอพักนักศึกษา
            มหาวิทยาลัยราชภัฏร้อยเอ็ด พัฒนาขึ้นเพื่อแก้ปัญหาของใช้ในหอพักที่ไม่ได้ใช้งานช่วงปิดภาคเรียนหรือสำเร็จการศึกษา
            ให้สามารถส่งต่อถึงรุ่นน้องและเพื่อนนักศึกษาได้อย่างปลอดภัย โปร่งใส และตรงจังหวะเวลา
        </p>

        <div class="row g-4 mt-2">
            <div class="col-md-4">
                <div class="p-4 rounded-4 bg-light h-100 border">
                    <h5 class="fw-bold text-primary mb-2"><i class="bi bi-hammer me-1"></i>1. ระบบประมูลสไตล์ eBay</h5>
                    <p class="small text-muted mb-0">
                        รองรับการตั้งเพดานราคาสูงสุดอัตโนมัติ (Proxy Max Bid) ตัวเลือกซื้อทันที (Buy It Now)
                        และระบบปิดประมูลอัตโนมัติเมื่อครบกำหนดเวลา พร้อมแสดงโค้ดนามแฝง (Bidder Alias) เพื่อปกป้องความเป็นส่วนตัวของผู้ประมูล
                    </p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-4 rounded-4 bg-light h-100 border">
                    <h5 class="fw-bold text-success mb-2"><i class="bi bi-calendar2-check me-1"></i>2. โหมดฝากขาย / จองข้ามเทอม</h5>
                    <p class="small text-muted mb-0">
                        ออกแบบมาเพื่อรองรับจังหวะเวลาของนักศึกษาโดยเฉพาะ ผู้ขายสามารถลงประกาศช่วงสิ้นเทอม
                        และกำหนดวันนัดรับช่วงเปิดเทอมถัดไปได้ ช่วยลดภาระการขนย้ายของกลับภูมิลำเนา
                    </p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-4 rounded-4 bg-light h-100 border">
                    <h5 class="fw-bold mb-2"><i class="bi bi-shield-check text-info me-1"></i>3. ความปลอดภัยและการตรวจสอบ</h5>
                    <p class="small text-muted mb-0">
                        คัดกรองคำต้องห้ามและข้อมูลติดต่อส่วนตัวในประกาศ ซ่อนเบอร์โทรศัพท์คู่สัญญาจนกว่าจะยืนยันการชำระเงิน
                        และจำลองกระบวนการแนบสลิปเพื่อศึกษาการทำงานของระบบอย่างครบวงจร
                    </p>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 p-4">
        <h5 class="fw-bold mb-3"><i class="bi bi-mortarboard me-2 text-primary"></i>ข้อมูลโครงงานและผู้พัฒนา</h5>
        <div class="row g-3 small">
            <div class="col-md-6">
                <div class="text-muted">ผู้พัฒนาโครงงาน</div>
                <div class="fw-semibold fs-6">นายธนกฤต ณ อุบล (รหัสนักศึกษา 68424701037)</div>
                <div class="text-muted mt-1">สาขาวิชาเทคโนโลยีสารสนเทศ มหาวิทยาลัยราชภัฏร้อยเอ็ด</div>
            </div>
            <div class="col-md-6">
                <div class="text-muted">เทคโนโลยีที่ใช้พัฒนา</div>
                <div class="fw-semibold">PHP, MySQL (MariaDB), HTML5, JavaScript, Bootstrap 5 (XAMPP Stack)</div>
                <div class="text-muted mt-1">หมายเหตุ: ระบบนี้เป็นต้นแบบเพื่อการศึกษา จำลองขั้นตอนการชำระเงินและค่าธรรมเนียม</div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>