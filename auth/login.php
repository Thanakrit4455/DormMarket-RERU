<?php
require_once '../config/db.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_id = trim($_POST['login_id']); // รับได้ทั้งรหัสนักศึกษาหรืออีเมล
    $password = $_POST['password'];

    $stmt = $pdo->prepare("SELECT * FROM users WHERE student_id = ? OR email = ?");
    $stmt->execute([$login_id, $login_id]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['user_id']    = $user['user_id'];
        $_SESSION['student_id'] = $user['student_id'];
        $_SESSION['full_name']  = $user['full_name'];
        $_SESSION['dorm_zone']  = $user['dorm_zone'];
        $_SESSION['role']       = $user['role'];
        header("Location: ../index.php");
        exit;
    } else {
        $error = 'รหัสนักศึกษา/อีเมล หรือรหัสผ่านไม่ถูกต้อง';
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>เข้าสู่ระบบ - DormMarket RERU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow-sm border-0 rounded-4">
                <div class="card-body p-4 p-md-5">
                    <h3 class="fw-bold mb-1">เข้าสู่ระบบ</h3>
                    <p class="text-muted mb-4">DormMarket ตลาดนัดหอพักนักศึกษา</p>

                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label">รหัสนักศึกษา หรือ อีเมล</label>
                            <input type="text" name="login_id" class="form-control" required>
                        </div>
                        <div class="mb-4">
                            <label class="form-label">รหัสผ่าน</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-dark w-100 py-2 rounded-3 fw-semibold">เข้าสู่ระบบ</button>
                    </form>
                    <div class="text-center mt-3">
                        <span class="text-muted">ยังไม่มีบัญชี?</span> <a href="register.php" class="text-decoration-none">สมัครสมาชิกใหม่</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>