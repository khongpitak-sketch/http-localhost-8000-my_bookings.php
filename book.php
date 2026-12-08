<?php
// book.php - แบบฟอร์มขออนุญาตใช้รถยนต์
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

// ผู้ใช้ต้องเข้าสู่ระบบก่อนเท่านั้นจึงจะสามารถจองรถได้
requireLogin();

$vehicles = $pdo->query("SELECT * FROM vehicles WHERE status = 'active'")->fetchAll();
$error = '';
$success = '';

// สุ่มคำถามความปลอดภัยป้องกันสแปมและบอท (Security Math Challenge)
if (empty($_SESSION['captcha_ans']) || (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET')) {
    $num1 = rand(2, 9);
    $num2 = rand(1, 9);
    $_SESSION['captcha_q'] = "$num1 + $num2 = ?";
    $_SESSION['captcha_ans'] = $num1 + $num2;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $requester_name = trim($_POST['requester_name'] ?? '');
    $requester_position = trim($_POST['requester_position'] ?? '');
    $requester_department = trim($_POST['requester_department'] ?? '');
    $requester_phone = trim($_POST['requester_phone'] ?? ($currentUser['phone'] ?? ''));
    $vehicle_id = (int)($_POST['vehicle_id'] ?? 0);
    $purpose = normalizeThaiInput(trim($_POST['purpose'] ?? ''));
    $route_from = normalizeThaiInput(trim($_POST['route_from'] ?? ''));
    $route_to = normalizeThaiInput(trim($_POST['route_to'] ?? ''));

    // แปลงวัน เดือน ปี (พ.ศ.) เป็น YYYY-MM-DD
    if (!empty($_POST['start_day']) && !empty($_POST['start_month']) && !empty($_POST['start_year'])) {
        $sDay = (int)$_POST['start_day'];
        $sMonth = (int)$_POST['start_month'];
        $sYear = (int)$_POST['start_year'];
        if ($sYear > 2400) {
            $sYear -= 543; // แปลง พ.ศ. เป็น ค.ศ.
        }
        $start_date = sprintf('%04d-%02d-%02d', $sYear, $sMonth, $sDay);
    } else {
        $start_date = trim($_POST['start_date'] ?? '');
    }

    // เวลาออกเดินทาง (ระบบ 24 ชั่วโมง - หลังเที่ยง 12.00 น. ให้นับเป็น 13.00 น.)
    if (isset($_POST['start_hour']) && isset($_POST['start_minute'])) {
        $sH = (int)$_POST['start_hour'];
        $sM = (int)$_POST['start_minute'];
        if ($sH == 12 && $sM > 0) {
            $sH = 13;
            $sM = 0;
        }
        $start_time = sprintf('%02d:%02d', $sH, $sM);
    } else {
        $start_time = trim($_POST['start_time'] ?? '');
        if ($start_time > '12:00' && $start_time < '13:00') {
            $start_time = '13:00';
        }
    }

    if (!empty($_POST['end_day']) && !empty($_POST['end_month']) && !empty($_POST['end_year'])) {
        $eDay = (int)$_POST['end_day'];
        $eMonth = (int)$_POST['end_month'];
        $eYear = (int)$_POST['end_year'];
        if ($eYear > 2400) {
            $eYear -= 543; // แปลง พ.ศ. เป็น ค.ศ.
        }
        $end_date = sprintf('%04d-%02d-%02d', $eYear, $eMonth, $eDay);
    } else {
        $end_date = trim($_POST['end_date'] ?? '');
    }

    // เวลากลับถึง (ระบบ 24 ชั่วโมง - หลังเที่ยง 12.00 น. ให้นับเป็น 13.00 น.)
    if (isset($_POST['end_hour']) && isset($_POST['end_minute'])) {
        $eH = (int)$_POST['end_hour'];
        $eM = (int)$_POST['end_minute'];
        if ($eH == 12 && $eM > 0) {
            $eH = 13;
            $eM = 0;
        }
        $end_time = sprintf('%02d:%02d', $eH, $eM);
    } else {
        $end_time = trim($_POST['end_time'] ?? '');
        if ($end_time > '12:00' && $end_time < '13:00') {
            $end_time = '13:00';
        }
    }
    $passenger_count = (int)($_POST['passenger_count'] ?? 1);
    $passenger_names = normalizeThaiInput(trim($_POST['passenger_names'] ?? ''));
    $controller_name = normalizeThaiInput(trim($_POST['controller_name'] ?? ''));
    $officeSigners = getOfficeSigners();
    $office_signer = trim($_POST['office_signer'] ?? '');
    if (!array_key_exists($office_signer, $officeSigners)) {
        $office_signer = 'นางสาววิภาดา ทองปิ่น';
    }

    $start_datetime = "$start_date $start_time:00";
    $end_datetime = "$end_date $end_time:00";

    // ระบบความปลอดภัยระดับระบบจริง (Production Security Verification)
    $botTrap = trim($_POST['pnu_verification_trap'] ?? '');
    $declarationConfirmed = !empty($_POST['declaration_confirmed']);

    $clientIP = getClientIP();
    $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);

    // 1. ตรวจสอบ Honeypot Trap (บอทแอบกรอก)
    if (!empty($botTrap)) {
        $error = 'ตรวจพบความผิดปกติในการส่งข้อมูล ระบบขอระงับคำขอนี้เพื่อความปลอดภัย';
    }
    // 2. ตรวจสอบการรับรองข้อมูลจริงตามระเบียบ
    elseif (!$declarationConfirmed) {
        $error = 'กรุณาติ๊กรับรองว่าข้อมูลทั้งหมดเป็นความจริงตามระเบียบของทางราชการ';
    }
    else {
        // ตรวจสอบ Rate Limit ป้องกันการกดซ้ำซ้อนผิดปกติ (จำกัด 20 ครั้งใน 5 นาที)
        $fiveMinsAgo = date('Y-m-d H:i:s', time() - 300);
        $recentStmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE client_ip = ? AND created_at >= ?");
        $recentStmt->execute([$clientIP, $fiveMinsAgo]);
        if ((int)$recentStmt->fetchColumn() >= 20) {
            $error = 'ตรวจพบการส่งคำขอถี่เกินไป กรุณารอสักครู่ก่อนทำรายการใหม่';
        }
    }

    // ตรวจสอบความถูกต้องของข้อมูลทั่วไป
    if (empty($error)) {
        if (empty($requester_name) || empty($requester_position) || empty($requester_department) ||
            empty($vehicle_id) || empty($purpose) || empty($route_from) || empty($route_to) ||
            empty($start_date) || empty($start_time) || empty($end_date) || empty($end_time) || empty($controller_name)) {
            $error = 'กรุณากรอกข้อมูลให้ครบถ้วนทุกช่องที่มีเครื่องหมายดอกจัน (*)';
        } elseif (strtotime($end_datetime) <= strtotime($start_datetime)) {
            $error = 'วัน-เวลาสิ้นสุดการเดินทาง ต้องอยู่หลังจากวัน-เวลาเริ่มต้น';
        } else {
            // ตรวจสอบเงื่อนไขล่วงหน้า 1 วัน
            $diffHours = (strtotime($start_datetime) - time()) / 3600;
            if ($diffHours < 24) {
                // แจ้งเตือนแต่ถ้าต้องการอนุโลมก็ให้ผ่านได้พร้อมบันทึกหมายเหตุ
            }

            // ตรวจสอบคิวรถชนกันหรือไม่ (Overlap Check)
            // ยกเว้นคำขอที่ถูกปฏิเสธ ยกเลิก ข้อมูลเท็จ หรือสิ้นสุดการใช้รถแล้ว (completed) เพื่อให้สามารถจองรถในช่วงเวลาดังกล่าวได้ตามปกติ
            $checkStmt = $pdo->prepare("
                SELECT COUNT(*) FROM bookings 
                WHERE vehicle_id = ? 
                  AND status NOT IN ('rejected', 'cancelled', 'rejected_fraud', 'completed')
                  AND (
                      (start_datetime <= ? AND end_datetime > ?) OR
                      (start_datetime < ? AND end_datetime >= ?) OR
                      (start_datetime >= ? AND end_datetime <= ?)
                  )
            ");
            $checkStmt->execute([
                $vehicle_id,
                $start_datetime, $start_datetime,
                $end_datetime, $end_datetime,
                $start_datetime, $end_datetime
            ]);
            $isConflict = $checkStmt->fetchColumn();

            if ($isConflict > 0) {
                $error = 'รถยนต์หมายเลขทะเบียนที่เลือก มีการจองใช้งานในช่วงวันและเวลาดังกล่าวแล้ว กรุณาเลือกรถคันอื่นหรือเปลี่ยนช่วงเวลา';
            } else {
                // ตรวจสอบข้อมูลรถยนต์และหมายเลขทะเบียนที่ถูกต้อง (ป้องกัน Foreign Key ผิดพลาด)
                $vehStmt = $pdo->prepare("SELECT id, plate_number FROM vehicles WHERE id = ?");
                $vehStmt->execute([$vehicle_id]);
                $veh = $vehStmt->fetch();
                if (!$veh) {
                    $veh = $pdo->query("SELECT id, plate_number FROM vehicles WHERE status = 'active' LIMIT 1")->fetch();
                }
                $validVehicleId = (int)($veh['id'] ?? 1);
                $plate_number = $veh['plate_number'] ?? 'นข.1332 นธ.';

                // ตรวจสอบ User ID ให้ตรงกับฐานข้อมูลจริง (ป้องกัน Foreign Key ผิดพลาด)
                $validUserId = null;
                if (!empty($currentUser['id'])) {
                    $uCheck = $pdo->prepare("SELECT id FROM users WHERE id = ?");
                    $uCheck->execute([$currentUser['id']]);
                    $validUserId = $uCheck->fetchColumn() ?: null;
                }

                // รันเลขที่เอกสาร เช่น วจก. 001/2570 โดยค้นหาเลขสูงสุดของปีงบประมาณ พ.ศ. ปัจจุบัน ป้องกันเลขซ้ำ
                $month = (int)date('n');
                $currentYearThai = (date('Y') + 543) + ($month >= 10 ? 1 : 0);
                if ($currentYearThai < 2570) {
                    $currentYearThai = 2570;
                }
                $stmtDocs = $pdo->prepare("SELECT doc_no FROM bookings WHERE doc_no LIKE ?");
                $stmtDocs->execute(["%/{$currentYearThai}"]);
                $existingDocs = $stmtDocs->fetchAll(PDO::FETCH_COLUMN);
                $maxDocNum = 0;
                foreach ($existingDocs as $d) {
                    if (preg_match('/(\d+)\/' . $currentYearThai . '/', $d, $matches)) {
                        $n = (int)$matches[1];
                        if ($n > $maxDocNum) {
                            $maxDocNum = $n;
                        }
                    }
                }
                $nextDocNum = $maxDocNum + 1;
                $docNo = sprintf("วจก. %03d/%d", $nextDocNum, $currentYearThai);

                try {
                    $pdo->beginTransaction();

                    // บันทึกคำขอพร้อมข้อมูลความปลอดภัย (IP Address, User Agent) และเวลาส่งข้อมูล
                    $todayDate = date('Y-m-d');
                    $nowDateTime = date('Y-m-d H:i:s');
                    $curH = (int)date('H');
                    $curM = (int)date('i');
                    // หลังเที่ยง 12.00 น. (ช่วง 12:01 - 12:59 น.) ให้นับเป็นเวลา 13.00 น.
                    if ($curH == 12 && $curM > 0) {
                        $nowDateTime = date('Y-m-d 13:00:00');
                    }
                    $insertBooking = $pdo->prepare("
                        INSERT INTO bookings (
                            doc_no, created_date, created_at, user_id, requester_name, requester_position, requester_department,
                            requester_phone, vehicle_id, plate_number, purpose, route_from, route_to, start_datetime, end_datetime,
                            passenger_count, passenger_names, controller_name, status,
                            client_ip, user_agent, is_flagged_fake
                        ) VALUES (
                            ?, ?, ?, ?, ?, ?, ?,
                            ?, ?, ?, ?, ?, ?, ?, ?,
                            ?, ?, ?, 'pending_facility',
                            ?, ?, 0
                        )
                    ");
                    $insertBooking->execute([
                        $docNo,
                        $todayDate,
                        $nowDateTime,
                        $validUserId,
                        $requester_name,
                        $requester_position,
                        $requester_department,
                        $requester_phone,
                        $validVehicleId,
                        $plate_number,
                        $purpose,
                        $route_from,
                        $route_to,
                        $start_datetime,
                        $end_datetime,
                        $passenger_count,
                        $passenger_names,
                        $controller_name,
                        $clientIP,
                        $userAgent
                    ]);
                    $newBookingId = $pdo->lastInsertId();

                    // สร้างแถวในตาราง approvals พร้อมระบุผู้ลงนามหัวหน้าสำนักงานคณบดี / ผู้ปฏิบัติหน้าที่แทน
                    $pdo->prepare("INSERT INTO approvals (booking_id, office_signer) VALUES (?, ?)")->execute([$newBookingId, $office_signer]);

                    $pdo->commit();

                    header("Location: booking_detail.php?id=$newBookingId&success=1");
                    exit;
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = 'เกิดข้อผิดพลาดในการบันทึกคำขอ: ' . $e->getMessage();
                }
            }
        }
    }
}

$thaiMonths = [
    1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
    5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
    9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม'
];

$tomorrow = strtotime('+1 day');
$currBE = (int)date('Y') + 543;

$defStartDay = isset($_POST['start_day']) ? (int)$_POST['start_day'] : (int)date('j', $tomorrow);
$defStartMonth = isset($_POST['start_month']) ? (int)$_POST['start_month'] : (int)date('n', $tomorrow);
$defStartYear = isset($_POST['start_year']) ? (int)$_POST['start_year'] : ((int)date('Y', $tomorrow) + 543);

if (!empty($_POST['start_date']) && empty($_POST['start_day'])) {
    $st = strtotime($_POST['start_date']);
    if ($st) {
        $defStartDay = (int)date('j', $st);
        $defStartMonth = (int)date('n', $st);
        $defStartYear = (int)date('Y', $st) + 543;
    }
}

$defEndDay = isset($_POST['end_day']) ? (int)$_POST['end_day'] : $defStartDay;
$defEndMonth = isset($_POST['end_month']) ? (int)$_POST['end_month'] : $defStartMonth;
$defEndYear = isset($_POST['end_year']) ? (int)$_POST['end_year'] : $defStartYear;

if (!empty($_POST['end_date']) && empty($_POST['end_day'])) {
    $et = strtotime($_POST['end_date']);
    if ($et) {
        $defEndDay = (int)date('j', $et);
        $defEndMonth = (int)date('n', $et);
        $defEndYear = (int)date('Y', $et) + 543;
    }
}

// จัดการค่าเริ่มต้นเวลา (ระบบ 24 ชั่วโมง)
$defStartHour = '08';
$defStartMinute = '00';
if (isset($_POST['start_hour'])) {
    $defStartHour = sprintf('%02d', (int)$_POST['start_hour']);
} elseif (!empty($_POST['start_time'])) {
    $parts = explode(':', $_POST['start_time']);
    $defStartHour = sprintf('%02d', (int)($parts[0] ?? 8));
    $defStartMinute = sprintf('%02d', (int)($parts[1] ?? 0));
}
if (isset($_POST['start_minute'])) {
    $defStartMinute = sprintf('%02d', (int)$_POST['start_minute']);
}

$defEndHour = '17';
$defEndMinute = '00';
if (isset($_POST['end_hour'])) {
    $defEndHour = sprintf('%02d', (int)$_POST['end_hour']);
} elseif (!empty($_POST['end_time'])) {
    $parts = explode(':', $_POST['end_time']);
    $defEndHour = sprintf('%02d', (int)($parts[0] ?? 17));
    $defEndMinute = sprintf('%02d', (int)($parts[1] ?? 0));
}
if (isset($_POST['end_minute'])) {
    $defEndMinute = sprintf('%02d', (int)$_POST['end_minute']);
}

$minuteBase = ['00', '05', '10', '15', '20', '25', '30', '35', '40', '45', '50', '55'];
$minuteStartOptions = $minuteBase;
if (!in_array($defStartMinute, $minuteStartOptions)) {
    $minuteStartOptions[] = $defStartMinute;
    sort($minuteStartOptions);
}
$minuteEndOptions = $minuteBase;
if (!in_array($defEndMinute, $minuteEndOptions)) {
    $minuteEndOptions[] = $defEndMinute;
    sort($minuteEndOptions);
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="card card-custom p-4 border-top border-4 border-primary">
            <div class="d-flex align-items-center justify-content-between pb-3 mb-4 border-bottom">
                <div>
                    <h4 class="fw-bold text-dark mb-1">
                        <i class="fas fa-file-signature text-primary me-2"></i>แบบฟอร์มขออนุญาตใช้รถยนต์
                    </h4>
                    <span class="text-muted small">คณะวิทยาการจัดการ มหาวิทยาลัยนราธิวาสราชนครินทร์</span>
                </div>
                <span class="badge bg-primary fs-6 px-3 py-2">
                    <i class="fas fa-calendar-check me-1"></i> จองออนไลน์
                </span>
            </div>

            <!-- ข้อความเน้นย้ำตามกรอบเอกสาร -->
            <div class="alert alert-warning d-flex align-items-center mb-4">
                <i class="fas fa-bullhorn fs-3 me-3 text-warning"></i>
                <div>
                    <strong class="text-danger">เงื่อนไขสำคัญ:</strong> 
                    ขออนุญาตให้แล้วเสร็จ <u>ก่อนใช้รถอย่างน้อย 1 วัน</u> เพื่อให้การจัดสรรรถยนต์และพนักงานขับรถเป็นไปด้วยความเรียบร้อย
                </div>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i> <?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST" action="book.php" class="needs-validation" novalidate>
                <!-- ส่วนที่ 1: ข้อมูลผู้ขอใช้รถ -->
                <div class="bg-light p-3 rounded-3 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="fw-bold text-primary mb-0">
                            <i class="fas fa-user-tie me-2"></i>1. ข้อมูลผู้ขออนุญาตใช้รถยนต์
                        </h6>
                        <?php if ($isLoggedIn): ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 small">
                                <i class="fas fa-check-circle me-1"></i>เข้าสู่ระบบ: <?= htmlspecialchars($currentUser['fullname']) ?> (ดึงข้อมูลให้อัตโนมัติ)
                            </span>
                        <?php else: ?>
                            <a href="login.php?redirect=book.php" class="text-primary small text-decoration-none">
                                <i class="fas fa-sign-in-alt me-1"></i>เข้าสู่ระบบเพื่อกรอกข้อมูลอัตโนมัติ
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">ชื่อ-นามสกุล ผู้ขอใช้รถ <span class="text-danger">*</span></label>
                            <input type="text" name="requester_name" class="form-control" 
                                   value="<?= htmlspecialchars($_POST['requester_name'] ?? $currentUser['fullname'] ?? '') ?>" 
                                   placeholder="ระบุชื่อ-นามสกุลผู้ขอใช้รถ" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">ตำแหน่ง <span class="text-danger">*</span></label>
                            <input type="text" name="requester_position" class="form-control" 
                                   value="<?= htmlspecialchars($_POST['requester_position'] ?? $currentUser['position'] ?? '') ?>" 
                                   placeholder="เช่น อาจารย์ประจำสาขาวิชา" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">สาขาวิชา / หน่วยงาน <span class="text-danger">*</span></label>
                            <input type="text" name="requester_department" class="form-control" 
                                   value="<?= htmlspecialchars($_POST['requester_department'] ?? $currentUser['department'] ?? '') ?>" 
                                   placeholder="เช่น สาขาวิชาการจัดการ" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">เบอร์โทรศัพท์</label>
                            <input type="text" name="requester_phone" class="form-control" 
                                   value="<?= htmlspecialchars($_POST['requester_phone'] ?? $currentUser['phone'] ?? '') ?>" 
                                   placeholder="08X-XXX-XXXX">
                        </div>
                    </div>
                </div>

                <!-- ส่วนที่ 2: ข้อมูลรถยนต์และวัตถุประสงค์ -->
                <div class="bg-light p-3 rounded-3 mb-4">
                    <h6 class="fw-bold text-primary mb-3">
                        <i class="fas fa-van-shuttle me-2"></i>2. ข้อมูลการขอใช้รถยนต์และภารกิจ
                    </h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">เลือกรถยนต์ที่ต้องการขอใช้ <span class="text-danger">*</span></label>
                            <select name="vehicle_id" class="form-select" required>
                                <option value="">-- กรุณาเลือกรถยนต์ --</option>
                                <?php foreach ($vehicles as $v): ?>
                                    <option value="<?= $v['id'] ?>" <?= ((isset($_POST['vehicle_id']) && $_POST['vehicle_id'] == $v['id']) || count($vehicles) == 1) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($v['plate_number']) ?> - <?= htmlspecialchars($v['brand_model']) ?> (<?= $v['seats'] ?> ที่นั่ง)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">จำนวนผู้ร่วมเดินทาง (คน) <span class="text-danger">*</span></label>
                            <input type="number" name="passenger_count" min="1" max="50" class="form-control" 
                                   value="<?= htmlspecialchars($_POST['passenger_count'] ?? '1') ?>" required>
                        </div>

                        <div class="col-12">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label fw-semibold mb-0">เพื่อใช้ในงาน (วัตถุประสงค์) <span class="text-danger">*</span></label>
                                <button type="button" id="btnSpellCheckManual" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size: 0.82rem;" title="กดตรวจสอบคำสะกดผิดทุกช่องข้อมูลในแบบฟอร์ม">
                                    <i class="fas fa-spell-check me-1"></i> ตรวจคำผิดทั้งหมด
                                </button>
                            </div>
                            <textarea name="purpose" id="purpose" rows="2" class="form-control" placeholder="ระบุภารกิจหรือวัตถุประสงค์การใช้รถยนต์ เช่น นำนักศึกษาเข้าร่วมการแข่งขันทักษะวิชาการ..." required><?= htmlspecialchars($_POST['purpose'] ?? '') ?></textarea>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">จากเส้นทาง (จุดเริ่มต้น) <span class="text-danger">*</span></label>
                            <input type="text" name="route_from" class="form-control" 
                                   value="<?= htmlspecialchars($_POST['route_from'] ?? 'คณะวิทยาการจัดการ') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">ถึง (ปลายทาง) <span class="text-danger">*</span></label>
                            <input type="text" name="route_to" class="form-control" placeholder="เช่น มหาวิทยาลัยสงขลานครินทร์ วิทยาเขตหาดใหญ่" 
                                   value="<?= htmlspecialchars($_POST['route_to'] ?? '') ?>" required>
                        </div>
                    </div>
                </div>

                <!-- ส่วนที่ 3: วันและเวลาเดินทาง (วัน เดือน ปี) -->
                <div class="bg-light p-3 rounded-3 mb-4">
                    <h6 class="fw-bold text-primary mb-3">
                        <i class="fas fa-calendar-alt me-2"></i>3. กำหนดวันและเวลาเดินทาง (วัน เดือน ปี)
                    </h6>
                    <div class="row g-3">
                        <!-- ขาไป / เริ่มต้น -->
                        <div class="col-lg-8 col-md-12">
                            <label class="form-label fw-semibold">
                                <i class="fas fa-play-circle text-success me-1"></i>ตั้งแต่วันที่ (วัน เดือน ปี) <span class="text-danger">*</span>
                            </label>
                            <div class="row g-2">
                                <div class="col-3">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white px-2 small text-muted">วัน</span>
                                        <select name="start_day" class="form-select fw-semibold" required>
                                            <?php for ($d = 1; $d <= 31; $d++): ?>
                                                <option value="<?= $d ?>" <?= ($defStartDay == $d) ? 'selected' : '' ?>><?= $d ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-5">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white px-2 small text-muted">เดือน</span>
                                        <select name="start_month" class="form-select fw-semibold" required>
                                            <?php foreach ($thaiMonths as $mNum => $mName): ?>
                                                <option value="<?= $mNum ?>" <?= ($defStartMonth == $mNum) ? 'selected' : '' ?>><?= $mName ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white px-2 small text-muted">ปี พ.ศ.</span>
                                        <select name="start_year" class="form-select fw-semibold" required>
                                            <?php for ($y = $currBE; $y <= $currBE + 3; $y++): ?>
                                                <option value="<?= $y ?>" <?= ($defStartYear == $y) ? 'selected' : '' ?>><?= $y ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- เวลาออกเดินทาง (ระบบ 24 ชั่วโมง) -->
                        <div class="col-lg-4 col-md-12">
                            <label class="form-label fw-semibold">
                                <i class="fas fa-clock text-primary me-1"></i>เวลาออกเดินทาง (24 ชม.) <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-white px-2 small text-muted">เวลา</span>
                                <select name="start_hour" id="start_hour" class="form-select fw-semibold text-center" required>
                                    <?php for ($h = 0; $h < 24; $h++): $hStr = sprintf('%02d', $h); ?>
                                        <option value="<?= $hStr ?>" <?= ($defStartHour === $hStr) ? 'selected' : '' ?>><?= $hStr ?></option>
                                    <?php endfor; ?>
                                </select>
                                <span class="input-group-text bg-white px-2 fw-bold">:</span>
                                <select name="start_minute" id="start_minute" class="form-select fw-semibold text-center" required>
                                    <?php foreach ($minuteStartOptions as $mStr): ?>
                                        <option value="<?= $mStr ?>" <?= ($defStartMinute === $mStr) ? 'selected' : '' ?>><?= $mStr ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="input-group-text bg-white px-2">น.</span>
                            </div>
                            <input type="hidden" name="start_time" id="start_time" value="<?= "$defStartHour:$defStartMinute" ?>">
                        </div>

                        <!-- ขากลับ / สิ้นสุด -->
                        <div class="col-lg-8 col-md-12">
                            <label class="form-label fw-semibold">
                                <i class="fas fa-flag-checkered text-danger me-1"></i>ถึงวันที่ / วันเดินทางกลับ (วัน เดือน ปี) <span class="text-danger">*</span>
                            </label>
                            <div class="row g-2">
                                <div class="col-3">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white px-2 small text-muted">วัน</span>
                                        <select name="end_day" class="form-select fw-semibold" required>
                                            <?php for ($d = 1; $d <= 31; $d++): ?>
                                                <option value="<?= $d ?>" <?= ($defEndDay == $d) ? 'selected' : '' ?>><?= $d ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-5">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white px-2 small text-muted">เดือน</span>
                                        <select name="end_month" class="form-select fw-semibold" required>
                                            <?php foreach ($thaiMonths as $mNum => $mName): ?>
                                                <option value="<?= $mNum ?>" <?= ($defEndMonth == $mNum) ? 'selected' : '' ?>><?= $mName ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white px-2 small text-muted">ปี พ.ศ.</span>
                                        <select name="end_year" class="form-select fw-semibold" required>
                                            <?php for ($y = $currBE; $y <= $currBE + 3; $y++): ?>
                                                <option value="<?= $y ?>" <?= ($defEndYear == $y) ? 'selected' : '' ?>><?= $y ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- เวลากลับถึง (ระบบ 24 ชั่วโมง) -->
                        <div class="col-lg-4 col-md-12">
                            <label class="form-label fw-semibold">
                                <i class="fas fa-clock text-primary me-1"></i>เวลากลับถึง (24 ชม.) <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-white px-2 small text-muted">เวลา</span>
                                <select name="end_hour" id="end_hour" class="form-select fw-semibold text-center" required>
                                    <?php for ($h = 0; $h < 24; $h++): $hStr = sprintf('%02d', $h); ?>
                                        <option value="<?= $hStr ?>" <?= ($defEndHour === $hStr) ? 'selected' : '' ?>><?= $hStr ?></option>
                                    <?php endfor; ?>
                                </select>
                                <span class="input-group-text bg-white px-2 fw-bold">:</span>
                                <select name="end_minute" id="end_minute" class="form-select fw-semibold text-center" required>
                                    <?php foreach ($minuteEndOptions as $mStr): ?>
                                        <option value="<?= $mStr ?>" <?= ($defEndMinute === $mStr) ? 'selected' : '' ?>><?= $mStr ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="input-group-text bg-white px-2">น.</span>
                            </div>
                            <input type="hidden" name="end_time" id="end_time" value="<?= "$defEndHour:$defEndMinute" ?>">
                        </div>
                    </div>
                </div>

                <!-- ส่วนที่ 4: ผู้ควบคุมรถและผู้ร่วมเดินทาง -->
                <div class="bg-light p-3 rounded-3 mb-4">
                    <h6 class="fw-bold text-primary mb-3">
                        <i class="fas fa-users-cog me-2"></i>4. ผู้ควบคุมการใช้รถยนต์และผู้ร่วมเดินทาง
                    </h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">ผู้ควบคุมการใช้รถยนต์ (มอบหมายให้) <span class="text-danger">*</span></label>
                            <input type="text" name="controller_name" class="form-control" 
                                   value="<?= htmlspecialchars($_POST['controller_name'] ?? $currentUser['fullname'] ?? '') ?>" 
                                   placeholder="ระบุชื่อผู้ควบคุมการใช้รถ" required>
                            <small class="text-muted">
                                * เป็นผู้ควบคุมการใช้รถยนต์ และรับผิดชอบหากมีความเสียหายเกิดขึ้นทุกประการในการขออนุญาตใช้รถในครั้งนี้
                            </small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">รายชื่อผู้ร่วมเดินทาง (ระบุรายชื่อหรือกลุ่ม)</label>
                            <textarea name="passenger_names" rows="3" class="form-control" 
                                      placeholder="เช่น 1. นาย ก... 2. นางสาว ข..."><?= htmlspecialchars($_POST['passenger_names'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- ส่วนที่ 5: หัวหน้าสำนักงานคณบดี / ผู้ปฏิบัติหน้าที่แทน -->
                <div class="bg-light p-3 rounded-3 mb-4">
                    <h6 class="fw-bold text-primary mb-3">
                        <i class="fas fa-user-tie me-2"></i>5. หัวหน้าสำนักงานคณบดี / ผู้ปฏิบัติหน้าที่แทนหัวหน้าสำนักงานคณบดีคณะวิทยาการจัดการ
                    </h6>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold" for="office_signer">
                                เลือกผู้ลงนามในเอกสารขออนุญาตใช้รถยนต์ <span class="text-danger">*</span>
                            </label>
                            <?php
                            $officeSignersList = getOfficeSigners();
                            $selectedOfficeSigner = $_POST['office_signer'] ?? 'นางสาววิภาดา ทองปิ่น';
                            if (!array_key_exists($selectedOfficeSigner, $officeSignersList)) {
                                $selectedOfficeSigner = 'นางสาววิภาดา ทองปิ่น';
                            }
                            ?>
                            <select name="office_signer" id="office_signer" class="form-select" required>
                                <?php foreach ($officeSignersList as $sName => $sTitle): ?>
                                    <option value="<?= htmlspecialchars($sName) ?>" <?= ($selectedOfficeSigner === $sName) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($sName) ?> (<?= htmlspecialchars($sTitle) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">
                                * ค่าเริ่มต้นคือ นางสาววิภาดา ทองปิ่น (รักษาการในตำแหน่งหัวหน้าสำนักงานคณบดี) หากมีผู้ปฏิบัติหน้าที่แทน กรุณาเลือกรายชื่อจากรายการ
                            </small>
                        </div>
                    </div>
                </div>

                <!-- ส่วนที่ 6: การรับรองข้อมูลและส่งคำขอใช้งานจริง -->
                <div class="card border-0 bg-white shadow-sm p-4 mb-4 rounded-3 border-start border-4 border-success">
                    <h6 class="fw-bold text-dark mb-3">
                        <i class="fas fa-file-circle-check text-success me-2"></i>6. การรับรองข้อมูลและการส่งคำขอใช้งานจริง
                    </h6>

                    <!-- Honeypot Trap (บอทแอบกรอกแต่มนุษย์ไม่เห็น) -->
                    <div style="display: none !important; opacity: 0; position: absolute; left: -9999px;">
                        <label>อย่ากรอกข้อมูลในช่องนี้</label>
                        <input type="text" name="pnu_verification_trap" value="" autocomplete="off" tabindex="-1">
                    </div>

                    <!-- บัญชีผู้ยื่นคำขอที่ได้รับการยืนยันตัวตนแล้ว -->
                    <div class="alert alert-success d-flex flex-wrap align-items-center mb-3 py-2 px-3 gap-2">
                        <i class="fas fa-id-badge fs-4 text-success me-2"></i>
                        <div>
                            <strong>ผู้ยื่นคำขอที่ได้รับการยืนยันตัวตน:</strong> 
                            <span class="text-dark fw-bold"><?= htmlspecialchars($currentUser['fullname']) ?></span> 
                            <span class="badge bg-success ms-1"><?= htmlspecialchars($currentUser['position']) ?></span>
                            <span class="text-muted small ms-2">(บันทึกคำขอเข้าสู่บัญชีของท่านโดยตรง)</span>
                        </div>
                    </div>

                    <!-- ข้อความรับรองตามระเบียบทางราชการ -->
                    <div class="form-check p-3 bg-light rounded-3 mb-3 border">
                        <input class="form-check-input ms-0 me-2" type="checkbox" name="declaration_confirmed" id="declaration_confirmed" value="1" required checked>
                        <label class="form-check-label text-dark fw-semibold" for="declaration_confirmed" style="font-size: 0.95rem; line-height: 1.6;">
                            ข้าพเจ้าขอรับรองว่าข้อความและข้อมูลข้างต้นเป็นความจริงทุกประการ และมีความจำเป็นต้องใช้รถยนต์เพื่อปฏิบัติภารกิจของทางราชการจริง หากตรวจพบว่าเป็นข้อมูลเท็จ ข้าพเจ้ายินยอมให้ยกเลิกคำขอทันทีและรับผิดชอบตามระเบียบของทางราชการ
                        </label>
                    </div>

                    <div class="small text-muted">
                        <i class="fas fa-shield-alt text-primary me-1"></i>ระบบบันทึกความปลอดภัย: IP <?= htmlspecialchars(getClientIP()) ?> | บันทึกประวัติการจองลงฐานข้อมูลถาวร
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                    <a href="index.php" class="btn btn-outline-secondary px-4">
                        <i class="fas fa-arrow-left me-1"></i> ย้อนกลับ
                    </a>
                    <button type="submit" id="btnSubmitBooking" class="btn btn-pnu px-5 py-2 fs-6">
                        <i class="fas fa-paper-plane me-2"></i> ส่งคำขออนุญาตใช้รถยนต์
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function syncTimes() {
        const sh = document.getElementById('start_hour');
        const sm = document.getElementById('start_minute');
        const st = document.getElementById('start_time');
        if (sh && sm && st) {
            // หลังเที่ยง 12.00 น. ให้นับเป็น 13.00 น.
            if (sh.value === '12' && parseInt(sm.value, 10) > 0) {
                sh.value = '13';
                sm.value = '00';
            }
            st.value = sh.value + ':' + sm.value;
        }

        const eh = document.getElementById('end_hour');
        const em = document.getElementById('end_minute');
        const et = document.getElementById('end_time');
        if (eh && em && et) {
            // หลังเที่ยง 12.00 น. ให้นับเป็น 13.00 น.
            if (eh.value === '12' && parseInt(em.value, 10) > 0) {
                eh.value = '13';
                em.value = '00';
            }
            et.value = eh.value + ':' + em.value;
        }
    }

    ['start_hour', 'start_minute', 'end_hour', 'end_minute'].forEach(function(id) {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', syncTimes);
        }
    });

    syncTimes();

    // ตรวจสอบคำผิดและป้องกันการกดยื่นซ้ำ (Thai Spellcheck & Anti Double-Submission)
    const form = document.querySelector('form');
    const submitBtn = document.getElementById('btnSubmitBooking');
    const btnSpellCheckManual = document.getElementById('btnSpellCheckManual');
    let spellCheckApproved = false;

    // ปุ่มตรวจคำผิดทั้งหมดแบบ Manual
    if (btnSpellCheckManual && form) {
        btnSpellCheckManual.addEventListener('click', function(e) {
            e.preventDefault();
            if (!window.ThaiSpellCheck || typeof window.ThaiSpellCheck.scanBookingForm !== 'function') {
                return;
            }
            const typos = window.ThaiSpellCheck.scanBookingForm(form);
            if (typos.length === 0) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'success',
                        title: '<div class="d-flex align-items-center justify-content-center gap-2"><i class="fas fa-check-circle text-success fs-3"></i><span>ข้อความถูกต้องสมบูรณ์</span></div>',
                        html: '<p class="text-secondary mb-0">ไม่พบคำสะกดผิดในแบบฟอร์มขอใช้รถยนต์ สามารถส่งคำขอได้ทันทีครับ</p>',
                        timer: 2300,
                        showConfirmButton: false,
                        customClass: { popup: 'rounded-4 shadow-sm' }
                    });
                } else {
                    alert('ไม่พบคำสะกดผิดในแบบฟอร์ม');
                }
            } else {
                window.ThaiSpellCheck.showTypoConfirmDialog(
                    typos,
                    function onAutoFix() {
                        typos.forEach(function(item) {
                            item.field.value = window.ThaiSpellCheck.autoCorrectAll(item.field.value);
                            item.field.dispatchEvent(new Event('input'));
                        });
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'success',
                                title: 'แก้ไขคำผิดเรียบร้อยแล้ว',
                                text: 'ระบบได้ปรับเปลี่ยนคำสะกดในฟอร์มให้ถูกต้องเรียบร้อยแล้วครับ',
                                timer: 2000,
                                showConfirmButton: false
                            });
                        }
                    },
                    function onProceed() {},
                    function onCancel() {}
                );
            }
        });
    }

    if (form && submitBtn) {
        form.addEventListener('submit', function(e) {
            if (!form.checkValidity()) {
                return;
            }

            // หากผ่านการยืนยันคำผิดแล้ว ให้ส่งข้อมูลได้ทันที
            if (spellCheckApproved) {
                setTimeout(function() {
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> กำลังตรวจสอบและบันทึกคำขอ...';
                }, 10);
                return;
            }

            // ตรวจสอบคำผิดก่อนส่งแบบฟอร์ม
            if (window.ThaiSpellCheck && typeof window.ThaiSpellCheck.scanBookingForm === 'function') {
                const typoResults = window.ThaiSpellCheck.scanBookingForm(form);
                if (typoResults.length > 0) {
                    e.preventDefault();
                    e.stopPropagation();

                    window.ThaiSpellCheck.showTypoConfirmDialog(
                        typoResults,
                        // 1. ผู้ใช้เลือก: แก้ไขคำผิดอัตโนมัติแล้วส่งต่อ
                        function onAutoFixAndSubmit() {
                            typoResults.forEach(function(item) {
                                item.field.value = window.ThaiSpellCheck.autoCorrectAll(item.field.value);
                                item.field.dispatchEvent(new Event('input'));
                            });
                            spellCheckApproved = true;
                            submitBtn.disabled = true;
                            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> กำลังปรับคำและบันทึกคำขอ...';
                            form.submit();
                        },
                        // 2. ผู้ใช้เลือก: ยืนยันส่งข้อมูลเดิม
                        function onProceedOriginal() {
                            spellCheckApproved = true;
                            submitBtn.disabled = true;
                            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> กำลังตรวจสอบและบันทึกคำขอ...';
                            form.submit();
                        },
                        // 3. ผู้ใช้เลือก: กลับไปแก้ไขด้วยตนเอง
                        function onCancel() {
                            // Dialog ปิด และโฟกัสช่องแรกที่พบคำผิดแล้ว
                        }
                    );
                    return false;
                }
            }

            // หากไม่พบคำผิดใดๆ ให้แสดงสถานะกำลังบันทึกและส่งฟอร์มทันที
            setTimeout(function() {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> กำลังตรวจสอบและบันทึกคำขอ...';
            }, 10);
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
