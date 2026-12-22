<?php
// ค่าคงที่และฟังก์ชันเกี่ยวกับงานซ่อม

const JOB_STATUS = [
    'waiting'       => 'รอแจกจ่าย',
    'assigned'      => 'รอพนักงานตอบรับ',
    'in_progress'   => 'กำลังซ่อม',
    'waiting_parts' => 'รออะไหล่',
    'done'          => 'ซ่อมเสร็จ',
    'returned'      => 'ส่งคืนลูกค้าแล้ว',
    'cancelled'     => 'ยกเลิก',
];

const DEVICE_TYPES = ['โน้ตบุ๊ก', 'คอมพิวเตอร์ตั้งโต๊ะ (PC)', 'ปริ้นเตอร์', 'จอภาพ', 'ฮาร์ดดิสก์ / SSD', 'อื่น ๆ'];

const TOKEN_DAYS = 7;          // ลิงก์ในอีเมลใช้ได้กี่วัน
const MAX_PHOTO_MB = 5;
const MAX_PHOTOS = 6;

function status_badge(string $status): string {
    return '<span class="status st-' . e($status) . '">' . e(JOB_STATUS[$status] ?? $status) . '</span>';
}

const THAI_MONTHS = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

// 2026-11-27 → 27 พ.ย. 2569  (ใส่ $withTime = true จะต่อท้ายด้วยเวลา)
function thai_date(?string $date, bool $withTime = false): string {
    if (!$date) {
        return '-';
    }
    $t = strtotime($date);
    $s = date('j', $t) . ' ' . THAI_MONTHS[(int)date('n', $t)] . ' ' . (date('Y', $t) + 543);
    return $withTime ? $s . ' ' . date('H:i', $t) . ' น.' : $s;
}

// เลขงานรูปแบบ JOB-ปปดด-ลำดับ เช่น JOB-6911-0001 (เริ่มนับใหม่ทุกเดือน)
function next_job_no(): string {
    $prefix = 'JOB-' . str_pad((string)((date('Y') + 543) % 100), 2, '0', STR_PAD_LEFT) . date('m') . '-';
    $st = db()->prepare('SELECT MAX(job_no) FROM jobs WHERE job_no LIKE ?');
    $st->execute([$prefix . '%']);
    $last = $st->fetchColumn();
    $seq = $last ? (int)substr($last, -4) + 1 : 1;
    return $prefix . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);
}

function find_job(int $id): ?array {
    $st = db()->prepare(
        'SELECT j.*, c.name AS customer_name, c.phone AS customer_phone, c.address AS customer_address,
                u.name AS staff_name, u.email AS staff_email
           FROM jobs j
           JOIN customers c ON c.id = j.customer_id
           LEFT JOIN users u ON u.id = j.assigned_to
          WHERE j.id = ?'
    );
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function job_photos(int $jobId, string $type): array {
    $st = db()->prepare('SELECT * FROM job_photos WHERE job_id = ? AND photo_type = ? ORDER BY id');
    $st->execute([$jobId, $type]);
    return $st->fetchAll();
}

// รับไฟล์รูปจาก <input type="file" name="photos[]" multiple> แล้วบันทึก
// คืนค่าเป็นรายการข้อผิดพลาด (ว่าง = สำเร็จทั้งหมด)
function save_uploaded_photos(int $jobId, string $type, int $userId, string $field = 'photos'): array {
    $errors = [];
    if (empty($_FILES[$field]['name'][0])) {
        return $errors;                       // ไม่ได้เลือกรูป
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $dir = __DIR__ . '/../uploads/jobs/' . $jobId;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $count = count($_FILES[$field]['name']);

    for ($i = 0; $i < min($count, MAX_PHOTOS); $i++) {
        $name = $_FILES[$field]['name'][$i];
        $tmp  = $_FILES[$field]['tmp_name'][$i];
        if ($_FILES[$field]['error'][$i] !== UPLOAD_ERR_OK) {
            $errors[] = "อัปโหลด $name ไม่สำเร็จ";
            continue;
        }
        if ($_FILES[$field]['size'][$i] > MAX_PHOTO_MB * 1024 * 1024) {
            $errors[] = "$name ใหญ่เกิน " . MAX_PHOTO_MB . ' MB';
            continue;
        }
        $mime = $finfo->file($tmp);           // ตรวจจากเนื้อไฟล์จริง ไม่เชื่อนามสกุล
        if (!isset($allowed[$mime])) {
            $errors[] = "$name ไม่ใช่ไฟล์รูป (รองรับ JPG, PNG, WEBP)";
            continue;
        }
        $file = $type . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
        if (move_uploaded_file($tmp, "$dir/$file")) {
            db()->prepare('INSERT INTO job_photos (job_id, photo_type, file_path, uploaded_by) VALUES (?, ?, ?, ?)')
                ->execute([$jobId, $type, "uploads/jobs/$jobId/$file", $userId]);
        } else {
            $errors[] = "บันทึก $name ไม่สำเร็จ";
        }
    }
    if ($count > MAX_PHOTOS) {
        $errors[] = 'อัปโหลดได้สูงสุด ' . MAX_PHOTOS . ' รูป รูปที่เกินถูกข้ามไป';
    }
    return $errors;
}
