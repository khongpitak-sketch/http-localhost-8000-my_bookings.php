<?php
// index.php - หน้าหลัก แดชบอร์ด และปฏิทินการใช้รถ
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/header.php';

// ดึงสถิติ (ไม่รวมคำขอเท็จ/สแปม)
$totalBookings = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status != 'rejected_fraud' AND (is_flagged_fake IS NULL OR is_flagged_fake = 0)")->fetchColumn();
$pendingBookings = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status LIKE 'pending_%' AND (is_flagged_fake IS NULL OR is_flagged_fake = 0)")->fetchColumn();
$approvedBookings = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'approved'")->fetchColumn();
$completedBookings = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'completed'")->fetchColumn();
$totalVehicles = $pdo->query("SELECT COUNT(*) FROM vehicles WHERE status = 'active'")->fetchColumn();

// ดึงรายการคำขอล่าสุด (ไม่รวมคำขอเท็จ/สแปม)
$recentBookings = $pdo->query("
    SELECT b.*, v.brand_model 
    FROM bookings b 
    LEFT JOIN vehicles v ON b.vehicle_id = v.id 
    WHERE b.status != 'rejected_fraud' AND (b.is_flagged_fake IS NULL OR b.is_flagged_fake = 0)
    ORDER BY b.id DESC 
    LIMIT 6
")->fetchAll();

// ดึงรายการคำขอทั้งหมดสำหรับส่งเข้าปฏิทิน FullCalendar (รวมรายการที่ใช้งานเสร็จสิ้นแล้ว ไม่รวมคำขอยกเลิกและคำขอเท็จ)
$calendarEvents = [];
$eventsData = $pdo->query("
    SELECT b.id, b.doc_no, b.purpose, b.plate_number, b.requester_name, b.route_to,
           b.start_datetime, b.end_datetime, b.actual_end_datetime, b.status 
    FROM bookings b 
    WHERE b.status NOT IN ('cancelled', 'rejected', 'rejected_fraud') AND (b.is_flagged_fake IS NULL OR b.is_flagged_fake = 0)
    ORDER BY b.start_datetime ASC
")->fetchAll();

$nowTs = time();
foreach ($eventsData as $ev) {
    $startTs = !empty($ev['start_datetime']) ? strtotime($ev['start_datetime']) : 0;
    $endTs = !empty($ev['end_datetime']) ? strtotime($ev['end_datetime']) : 0;
    $actualEndTs = !empty($ev['actual_end_datetime']) ? strtotime($ev['actual_end_datetime']) : 0;

    $isReturned = ($ev['status'] === 'completed' || !empty($ev['actual_end_datetime']));
    $isApprovedFlow = in_array($ev['status'], ['approved', 'pending_office', 'pending_dean', 'pending_driver']);
    $isPastEnd = ($isApprovedFlow && $endTs > 0 && $endTs <= $nowTs);
    $isInProgress = ($isApprovedFlow && $startTs > 0 && $nowTs >= $startTs && ($endTs == 0 || $nowTs < $endTs));

    $color = '#ffc107'; // pending
    $textColor = '#212529';
    $prefix = '[รออนุมัติ] ';
    $statusText = 'อยู่ระหว่างพิจารณา';

    if ($isReturned) {
        $color = '#0d6efd'; // completed (primary blue)
        $textColor = '#ffffff';
        $prefix = '✓ [สิ้นสุดการใช้รถ] ';
        $statusText = 'สิ้นสุดการใช้รถแล้ว';
    } elseif ($isPastEnd) {
        $color = '#0284c7'; // finished scheduled time (sky blue)
        $textColor = '#ffffff';
        $prefix = '✓ [ใช้งานเสร็จสิ้น] ';
        $statusText = 'ใช้งานรถเสร็จสิ้นแล้ว (ครบกำหนดคืนรถ)';
    } elseif ($isInProgress) {
        $color = '#198754'; // approved & currently active (green)
        $textColor = '#ffffff';
        $prefix = '[กำลังใช้งาน] ';
        $statusText = 'อนุมัติแล้ว (อยู่ระหว่างใช้งาน)';
    } elseif ($isApprovedFlow) {
        $color = '#198754'; // approved (green)
        $textColor = '#ffffff';
        $prefix = '[อนุมัติแล้ว] ';
        $statusText = 'อนุมัติแล้ว';
    }

    // รูปแบบช่วงเวลา 24 ชม. สำหรับแสดงบนแถบปฏิทิน
    $startTimeStr = $startTs ? date('H:i', $startTs) : '';
    $endTimeStr = $endTs ? date('H:i', $endTs) : '';
    $isSameDay = ($startTs && $endTs && date('Y-m-d', $startTs) === date('Y-m-d', $endTs));
    $timeRangeLabel = '';
    if ($isSameDay && $startTimeStr && $endTimeStr) {
        $timeRangeLabel = "{$startTimeStr}-{$endTimeStr} น. ";
    } elseif ($startTimeStr) {
        $timeRangeLabel = "{$startTimeStr} น. ";
    }

    // แปลงวันที่เป็น ISO-8601 และป้องกันกรณีเวลาสิ้นสุดเป็น 00:00:00 ที่ FullCalendar ไม่นับวันสุดท้าย
    $calStart = $startTs ? date('Y-m-d\TH:i:s', $startTs) : $ev['start_datetime'];
    $calEnd = $endTs ? date('Y-m-d\TH:i:s', $endTs) : $ev['end_datetime'];
    if ($endTs && date('H:i:s', $endTs) === '00:00:00' && !$isSameDay) {
        $calEnd = date('Y-m-d\T23:59:59', $endTs);
    }

    // สร้างข้อความ Tooltip แสดงรายละเอียดครบถ้วนเมื่อชี้เมาส์
    $tooltipLines = [
        "สถานะ: {$statusText}",
        "เลขที่: " . ($ev['doc_no'] ?? '-'),
        "รถยนต์: " . ($ev['plate_number'] ?? '-'),
        "ภารกิจ: " . ($ev['purpose'] ?? '-'),
        "ปลายทาง: " . ($ev['route_to'] ?? '-'),
        "ผู้ขอใช้รถ: " . ($ev['requester_name'] ?? '-'),
        "ออกเดินทาง: " . thaiDate($ev['start_datetime']),
        "กำหนดเสร็จสิ้น: " . thaiDate($ev['end_datetime']),
    ];
    if (!empty($ev['actual_end_datetime'])) {
        $tooltipLines[] = "บันทึกคืนรถจริง: " . thaiDate($ev['actual_end_datetime']);
    }

    $calendarEvents[] = [
        'id' => (string)$ev['id'],
        'title' => $prefix . $timeRangeLabel . $ev['plate_number'] . ' - ' . $ev['purpose'] . ' (' . $ev['requester_name'] . ')',
        'start' => $calStart,
        'end' => $calEnd,
        'backgroundColor' => $color,
        'borderColor' => $color,
        'textColor' => $textColor,
        'url' => 'booking_detail.php?id=' . $ev['id'],
        'extendedProps' => [
            'tooltip' => implode("\n", $tooltipLines),
            'isFinished' => ($isReturned || $isPastEnd)
        ]
    ];

    // กรณีมีการบันทึกวันคืนรถจริง (actual_end_datetime) ที่เป็นคนละวันกับวันกำหนดกลับ ให้แสดงหมุดวันเสร็จสิ้นบนปฏิทินด้วย
    if ($actualEndTs > 0 && $endTs > 0 && date('Y-m-d', $actualEndTs) !== date('Y-m-d', $endTs)) {
        $returnTimeStr = date('H:i', $actualEndTs);
        $calendarEvents[] = [
            'id' => $ev['id'] . '_return',
            'title' => "🏁 [คืนรถเสร็จสิ้น {$returnTimeStr} น.] " . $ev['plate_number'] . ' (' . $ev['requester_name'] . ')',
            'start' => date('Y-m-d\TH:i:s', $actualEndTs),
            'end' => date('Y-m-d\TH:i:s', $actualEndTs + 1800),
            'backgroundColor' => '#0b5ed7',
            'borderColor' => '#0a58ca',
            'textColor' => '#ffffff',
            'url' => 'booking_detail.php?id=' . $ev['id'],
            'extendedProps' => [
                'tooltip' => "บันทึกคืนรถและสิ้นสุดการใช้รถจริง\n" . implode("\n", $tooltipLines),
                'isFinished' => true
            ]
        ];
    }
}
?>

<?php if (!$isLoggedIn): ?>
<div class="alert alert-primary border-primary d-flex flex-wrap align-items-center justify-content-between p-3 rounded-3 shadow-sm mb-4 gap-3">
    <div class="d-flex align-items-center">
        <div class="bg-primary text-white p-2 rounded-circle me-3 d-flex align-items-center justify-content-center" style="width: 42px; height: 42px;">
            <i class="fas fa-eye fs-5"></i>
        </div>
        <div>
            <div class="fw-bold text-dark">โหมดดูข้อมูลทั่วไป (ดูได้อย่างเดียว)</div>
            <div class="small text-secondary">คุณสามารถตรวจสอบปฏิทินตารางการใช้รถและรายการคำขอได้ หากต้องการยื่นคำขอจองรถยนต์ กรุณาเข้าสู่ระบบก่อนทำรายการ</div>
        </div>
    </div>
    <div>
        <a href="login.php?redirect=book.php&login_required=1" class="btn btn-primary btn-sm px-3 fw-semibold shadow-sm text-nowrap">
            <i class="fas fa-sign-in-alt me-1"></i> เข้าสู่ระบบก่อนจองรถ
        </a>
    </div>
</div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <!-- กล่องสถิติ -->
    <div class="col-xl col-md-4 col-sm-6">
        <div class="card card-custom p-3 border-start border-4 border-secondary h-100">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small">คำขอทั้งหมด</div>
                    <div class="fs-4 fw-bold text-secondary"><?= $totalBookings ?></div>
                </div>
                <div class="bg-secondary-subtle text-secondary p-3 rounded-circle">
                    <i class="fas fa-file-alt fs-5"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl col-md-4 col-sm-6">
        <div class="card card-custom p-3 border-start border-4 border-warning h-100">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small">อยู่ระหว่างพิจารณา</div>
                    <div class="fs-4 fw-bold text-warning"><?= $pendingBookings ?></div>
                </div>
                <div class="bg-warning-subtle text-warning p-3 rounded-circle">
                    <i class="fas fa-clock fs-5"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl col-md-4 col-sm-6">
        <div class="card card-custom p-3 border-start border-4 border-success h-100">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small">อนุมัติแล้ว</div>
                    <div class="fs-4 fw-bold text-success"><?= $approvedBookings ?></div>
                </div>
                <div class="bg-success-subtle text-success p-3 rounded-circle">
                    <i class="fas fa-check-circle fs-5"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl col-md-6 col-sm-6">
        <div class="card card-custom p-3 border-start border-4 border-primary h-100">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small">สิ้นสุดการใช้รถแล้ว</div>
                    <div class="fs-4 fw-bold text-primary"><?= $completedBookings ?></div>
                </div>
                <div class="bg-primary-subtle text-primary p-3 rounded-circle">
                    <i class="fas fa-flag-checkered fs-5"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl col-md-6 col-sm-6">
        <div class="card card-custom p-3 border-start border-4 border-info h-100">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small">รถยนต์ที่พร้อมบริการ</div>
                    <div class="fs-4 fw-bold text-info"><?= $totalVehicles ?> คัน</div>
                </div>
                <div class="bg-info-subtle text-info p-3 rounded-circle">
                    <i class="fas fa-van-shuttle fs-5"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- กล่องแจ้งเตือนเงื่อนไขตามแบบฟอร์ม -->
<div class="notice-box mb-4 d-flex align-items-center shadow-sm">
    <i class="fas fa-exclamation-triangle fs-3 text-warning me-3"></i>
    <div>
        <strong>ระเบียบการขออนุญาตใช้รถยนต์:</strong> 
        กรุณายื่นขออนุญาตให้แล้วเสร็จ <span class="badge bg-danger">ก่อนใช้รถอย่างน้อย 1 วัน</span> 
        เพื่อให้งานอาคารสถานที่และพนักงานขับรถได้เตรียมความพร้อมของยานพาหนะ
    </div>
</div>

<div class="row g-4">
    <!-- ปฏิทินแสดงตารางการใช้รถ -->
    <div class="col-lg-8">
        <div class="card card-custom p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                <h5 class="fw-bold mb-0 text-dark">
                    <i class="fas fa-calendar-alt text-primary me-2"></i>ปฏิทินตารางการใช้รถยนต์
                </h5>
                <div class="small d-flex flex-wrap gap-1">
                    <span class="badge bg-primary"><i class="fas fa-flag-checkered me-1"></i> สิ้นสุดการใช้รถแล้ว</span>
                    <span class="badge text-white" style="background-color: #0284c7;"><i class="fas fa-check-circle me-1"></i> ใช้งานเสร็จสิ้น</span>
                    <span class="badge bg-success">■ อนุมัติแล้ว</span>
                    <span class="badge bg-warning text-dark">■ อยู่ระหว่างพิจารณา</span>
                </div>
            </div>
            <div id="calendar" style="min-height: 520px;"></div>
        </div>
    </div>

    <!-- รายการคำขอล่าสุด -->
    <div class="col-lg-4">
        <div class="card card-custom p-3 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0 text-dark">
                    <i class="fas fa-history text-secondary me-2"></i>รายการคำขอล่าสุด
                </h6>
                <a href="my_bookings.php" class="small text-decoration-none">ดูทั้งหมด</a>
            </div>

            <div class="list-group list-group-flush">
                <?php if (empty($recentBookings)): ?>
                    <div class="text-center py-4 text-muted">ยังไม่มีรายการคำขอ</div>
                <?php else: ?>
                    <?php foreach ($recentBookings as $b): ?>
                    <a href="booking_detail.php?id=<?= $b['id'] ?>" class="list-group-item list-group-item-action px-2 py-3 border-bottom">
                        <div class="d-flex w-100 justify-content-between align-items-center mb-1">
                            <span class="badge bg-light text-dark border"><?= htmlspecialchars($b['doc_no'] ?? '-') ?></span>
                            <small class="text-muted" style="font-size: 0.75rem;" title="ส่งข้อมูลเมื่อ"><i class="fas fa-clock text-primary me-1"></i><?= thaiDateTimeShort($b['created_at'] ?? $b['created_date']) ?></small>
                            <div><?= getStatusBadge($b['status'], $b) ?></div>
                        </div>
                        <h6 class="mb-1 text-primary fw-bold fs-6"><?= htmlspecialchars($b['plate_number']) ?></h6>
                        <p class="mb-1 text-muted small text-truncate" title="<?= htmlspecialchars($b['purpose']) ?>">
                            <i class="fas fa-bullseye me-1"></i><?= htmlspecialchars($b['purpose']) ?>
                        </p>
                        <div class="d-flex flex-column gap-1 small text-muted">
                            <span><i class="fas fa-user me-1"></i><?= htmlspecialchars($b['requester_name']) ?></span>
                            <div class="d-flex flex-wrap justify-content-between gap-1" style="font-size: 0.78rem;">
                                <span><i class="fas fa-arrow-right text-success me-1"></i>ไป: <?= thaiDateTimeShort($b['start_datetime']) ?></span>
                                <span><i class="fas fa-arrow-left text-danger me-1"></i>กลับ: <?= thaiDateTimeShort($b['end_datetime']) ?></span>
                            </div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="mt-3 text-center">
                <a href="book.php" class="btn btn-pnu w-100 py-2">
                    <i class="fas fa-plus-circle me-1"></i> สร้างคำขอจองรถยนต์
                </a>
            </div>
        </div>
    </div>
</div>

<style>
#calendar .fc-daygrid-event {
    border-radius: 5px;
    padding: 2px 5px;
    font-size: 0.78rem;
    font-weight: 500;
    margin-bottom: 2px;
    box-shadow: 0 1px 2px rgba(0,0,0,0.08);
}
#calendar .fc-daygrid-event.fc-event-finished {
    opacity: 0.92;
}
#calendar .fc-event-title {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var calendarEl = document.getElementById('calendar');
    var calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        locale: 'th',
        eventDisplay: 'block',
        displayEventTime: false,
        nextDayThreshold: '00:00:00',
        dayMaxEvents: 3,
        moreLinkText: function(num) {
            return '+อีก ' + num + ' รายการ';
        },
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,listMonth'
        },
        buttonText: {
            today: 'วันนี้',
            month: 'เดือน',
            week: 'สัปดาห์',
            list: 'รายการ'
        },
        events: <?= json_encode($calendarEvents, JSON_UNESCAPED_UNICODE) ?>,
        eventDidMount: function(info) {
            if (info.event.extendedProps && info.event.extendedProps.tooltip) {
                info.el.setAttribute('title', info.event.extendedProps.tooltip);
            }
            if (info.event.extendedProps && info.event.extendedProps.isFinished) {
                info.el.classList.add('fc-event-finished');
            }
        },
        eventClick: function(info) {
            if (info.event.url) {
                window.location.href = info.event.url;
                info.jsEvent.preventDefault();
            }
        }
    });
    calendar.render();
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
