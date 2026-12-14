<?php
require_once 'config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: auth/login.php");
    exit;
}

function containsRestrictedContact(string $text): bool {
    // ตรวจจับตัวเลขติดต่อกัน 9-10 หลัก (เช่น เบอร์โทรหรือเลขบัญชี)
    if (preg_match('/\b\d{9,10}\b/', preg_replace('/[\s\-]+/', ' ', $text))) {
        return true;
    }
    // ตรวจจับคำชวนโอนตรงหรือติดต่อนอกระบบ
    $patterns = [
        '/พร้อมเพย์/iu',
        '/promptpay/iu',
        '/โอนตรง/iu',
        '/โอนนอก/iu',
        '/แอดไลน์/iu',
        '/\bline\b/iu',
        '/เลขบัญชี/iu',
        '/บัญชีธนาคาร/iu',
        '/กสิกร/iu',
        '/ไทยพาณิชย์/iu',
        '/กรุงไทย/iu',
        '/กรุงเทพ/iu'
    ];
    foreach ($patterns as $pat) {
        if (preg_match($pat, $text)) {
            return true;
        }
    }
    return false;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $seller_id       = $_SESSION['user_id'];
    $title           = trim($_POST['title']);
    $description     = trim($_POST['description']);
    $category        = $_POST['category'];
    $listing_type    = $_POST['listing_type'];
    $timing_mode     = $_POST['timing_mode'];
    $pickup_schedule = ($timing_mode === 'cross_term') ? trim($_POST['pickup_schedule']) : 'นัดรับได้ทันทีหลังตกลงซื้อขาย';
    $start_price     = floatval($_POST['start_price']);
    $bid_increment   = ($listing_type === 'auction') ? floatval($_POST['bid_increment']) : 0.00;
    $buy_now_price   = ($listing_type === 'auction' && !empty($_POST['buy_now_price'])) ? floatval($_POST['buy_now_price']) : null;
    $auction_end     = ($listing_type === 'auction' && !empty($_POST['auction_end_time'])) ? $_POST['auction_end_time'] : null;

    if (containsRestrictedContact($title . ' ' . $description)) {
        $error = 'ไม่อนุญาตให้ใส่เบอร์โทรศัพท์ เลขบัญชี หรือข้อความชักชวนโอน/ติดต่อนอกระบบในชื่อและรายละเอียดสินค้า';
    } elseif ($buy_now_price !== null && $buy_now_price <= $start_price) {
        $error = 'ราคาซื้อทันที (Buy It Now) ควรมากกว่าราคาเริ่มต้นประมูล';
    }

    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    $uploaded_paths = [];

    if ($error === '' && isset($_FILES['product_images']) && is_array($_FILES['product_images']['name'])) {
        $total_files = count($_FILES['product_images']['name']);

        for ($i = 0; $i < $total_files; $i++) {
            $err_code = $_FILES['product_images']['error'][$i];
            if ($err_code === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($err_code !== UPLOAD_ERR_OK) {
                $error = 'เกิดข้อผิดพลาดในการอัปโหลดไฟล์รูปภาพบางไฟล์';
                break;
            }

            $orig_name = $_FILES['product_images']['name'][$i];
            $tmp_name  = $_FILES['product_images']['tmp_name'][$i];
            $ext       = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));

            if (!in_array($ext, $allowed)) {
                $error = 'รองรับเฉพาะไฟล์รูปภาพ JPG, PNG และ WEBP เท่านั้น';
                break;
            }

            $new_filename = 'prod_' . time() . '_' . $i . '_' . rand(1000, 9999) . '.' . $ext;
            $upload_path  = 'uploads/' . $new_filename;

            if (move_uploaded_file($tmp_name, $upload_path)) {
                $uploaded_paths[] = $upload_path;
            } else {
                $error = 'ไม่สามารถอัปโหลดไฟล์รูปภาพได้ (ตรวจสอบโฟลเดอร์ uploads)';
                break;
            }
        }
    }

    if ($error === '' && empty($uploaded_paths)) {
        $error = 'กรุณาเลือกรูปภาพสินค้าอย่างน้อย 1 รูป';
    }

    if ($error === '') {
        try {
            $pdo->beginTransaction();

            $cover_image = $uploaded_paths[0];
            $sql = "INSERT INTO products (seller_id, title, description, category, listing_type, timing_mode, pickup_schedule, start_price, current_price, bid_increment, buy_now_price, auction_end_time, image_path) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $seller_id, $title, $description, $category, $listing_type,
                $timing_mode, $pickup_schedule, $start_price, $start_price,
                $bid_increment, $buy_now_price, $auction_end, $cover_image
            ]);

            $new_product_id = $pdo->lastInsertId();
            $imgStmt = $pdo->prepare("INSERT INTO product_images (product_id, image_path, sort_order) VALUES (?, ?, ?)");
            foreach ($uploaded_paths as $idx => $path) {
                $imgStmt->execute([$new_product_id, $path, $idx]);
            }

            $pdo->commit();
            $success = 'ลงประกาศสินค้าพร้อมรูปภาพ ' . count($uploaded_paths) . ' รูปเรียบร้อยแล้ว! กำลังกลับไปหน้าแรก...';
            header("refresh:2;url=index.php");
        } catch (Exception $e) {
            $pdo->rollBack();
            foreach ($uploaded_paths as $path) {
                if (file_exists($path)) {
                    @unlink($path);
                }
            }
            $error = 'เกิดข้อผิดพลาดในการบันทึกข้อมูลสินค้า';
        }
    } else {
        foreach ($uploaded_paths as $path) {
            if (file_exists($path)) {
                @unlink($path);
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
    <title>ลงประกาศขาย / ประมูลสินค้า - DormMarket</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h4 class="fw-bold mb-0">ลงประกาศขาย / เปิดประมูลสินค้า</h4>
                <a href="index.php" class="btn btn-outline-secondary btn-sm">กลับหน้าหลัก</a>
            </div>

            <div class="card shadow-sm border-0 rounded-4">
                <div class="card-body p-4">
                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                    <?php endif; ?>
                    <?php if ($success): ?>
                        <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">ชื่อสินค้า</label>
                            <input type="text" name="title" class="form-control" placeholder="เช่น พัดลมตั้งโต๊ะ Hatari 16 นิ้ว สภาพดี / ตู้เย็นมินิบาร์" required>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-semibold">หมวดหมู่สินค้า</label>
                                <select name="category" class="form-select" required>
                                    <option value="เครื่องใช้ไฟฟ้าในหอพัก">เครื่องใช้ไฟฟ้าในหอพัก</option>
                                    <option value="เฟอร์นิเจอร์และของแต่งห้อง">เฟอร์นิเจอร์และของแต่งห้อง</option>
                                    <option value="หนังสือเรียนและอุปกรณ์การเรียน">หนังสือเรียนและอุปกรณ์การเรียน</option>
                                    <option value="อุปกรณ์ไอทีและคอมพิวเตอร์">อุปกรณ์ไอทีและคอมพิวเตอร์</option>
                                    <option value="อื่นๆ">อื่นๆ</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-semibold">รูปภาพสินค้า (เลือกได้หลายรูป)</label>
                                <input type="file" name="product_images[]" id="product_images" class="form-control" accept="image/*" multiple required>
                                <div class="form-text">กด Ctrl หรือ Shift เพื่อเลือกหลายรูป รูปแรกจะเป็นรูปปก</div>
                            </div>
                        </div>

                        <div id="preview_area" class="row g-2 mb-3"></div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">รายละเอียดสภาพสินค้าและตำหนิ</label>
                            <textarea name="description" class="form-control" rows="3" placeholder="ระบุอายุการใช้งาน ตำหนิ หรือจุดนัดรับหน้าหอพัก (งดใส่เบอร์โทร เลขบัญชี หรือ Line ID)"></textarea>
                        </div>

                        <hr class="my-4">

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-semibold">รูปแบบการประกาศ</label>
                                <select name="listing_type" id="listing_type" class="form-select" onchange="toggleAuctionFields()">
                                    <option value="fixed_price">ขายราคาตายตัว (ซื้อได้ทันที)</option>
                                    <option value="auction">เปิดประมูล (สไตล์ eBay Max Bid)</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-semibold" id="price_label">ราคาขาย (บาท)</label>
                                <input type="number" name="start_price" class="form-control" min="1" step="1" required>
                            </div>
                        </div>

                        <div id="auction_fields" class="row bg-body-tertiary p-3 rounded-3 mb-3 d-none">
                            <div class="col-md-4 mb-2">
                                <label class="form-label">เคาะเพิ่มขั้นต่ำครั้งละ (บาท)</label>
                                <input type="number" name="bid_increment" class="form-control" value="10" min="1">
                            </div>
                            <div class="col-md-4 mb-2">
                                <label class="form-label">ราคาซื้อทันที (ไม่บังคับ)</label>
                                <input type="number" name="buy_now_price" class="form-control" min="1" placeholder="เช่น 1200">
                            </div>
                            <div class="col-md-4 mb-2">
                                <label class="form-label">วันและเวลาปิดประมูล</label>
                                <input type="datetime-local" name="auction_end_time" class="form-control">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-semibold">ช่วงเวลาส่งมอบสินค้า</label>
                                <select name="timing_mode" id="timing_mode" class="form-select" onchange="toggleTimingFields()">
                                    <option value="immediate">พร้อมส่งมอบทันที (ซื้อขายทั่วไป)</option>
                                    <option value="cross_term">ฝากขาย / จองข้ามเทอม (เทขายสิ้นเทอม รับของเปิดเทอม)</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3 d-none" id="pickup_field">
                                <label class="form-label fw-semibold">กำหนดการนัดรับของ (เปิดเทอม)</label>
                                <input type="text" name="pickup_schedule" class="form-control" placeholder="เช่น ช่วงสัปดาห์แรกเปิดเทอม 2/2569">
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 mt-2 rounded-3 fw-semibold">ลงประกาศสินค้า</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function toggleAuctionFields() {
    const type = document.getElementById('listing_type').value;
    const auctionBox = document.getElementById('auction_fields');
    const priceLabel = document.getElementById('price_label');
    if (type === 'auction') {
        auctionBox.classList.remove('d-none');
        priceLabel.innerText = 'ราคาเริ่มต้นประมูล (บาท)';
    } else {
        auctionBox.classList.add('d-none');
        priceLabel.innerText = 'ราคาขาย (บาท)';
    }
}

function toggleTimingFields() {
    const timing = document.getElementById('timing_mode').value;
    const pickupBox = document.getElementById('pickup_field');
    if (timing === 'cross_term') {
        pickupBox.classList.remove('d-none');
    } else {
        pickupBox.classList.add('d-none');
    }
}

document.getElementById('product_images').addEventListener('change', function (e) {
    const previewArea = document.getElementById('preview_area');
    previewArea.innerHTML = '';

    Array.from(e.target.files).forEach((file, index) => {
        if (!file.type.startsWith('image/')) return;
        const reader = new FileReader();
        reader.onload = function (ev) {
            const col = document.createElement('div');
            col.className = 'col-4 col-sm-3';
            col.innerHTML = `
                <div class="position-relative border rounded-3 overflow-hidden bg-white shadow-sm">
                    <img src="${ev.target.result}" class="w-100" style="height: 90px; object-fit: cover;" alt="">
                    ${index === 0 ? '<span class="badge bg-primary position-absolute top-0 start-0 m-1">รูปปก</span>' : ''}
                </div>
            `;
            previewArea.appendChild(col);
        };
        reader.readAsDataURL(file);
    });
});
</script>
</body>
</html>