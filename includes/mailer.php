<?php
// ส่งอีเมลผ่าน Gmail SMTP และบันทึกผลลง email_logs
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// $attachments = รายการ path ของไฟล์ที่จะแนบ เช่น รูปหลังซ่อม
function send_mail(string $to, string $subject, string $html, array $attachments = []): bool {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = MAIL_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_USER;
        $mail->Password   = MAIL_PASS;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = MAIL_PORT;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom(MAIL_USER, MAIL_FROM_NAME);
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html;
        foreach ($attachments as $file) {
            if (is_file($file)) {
                $mail->addAttachment($file);
            }
        }
        $mail->AltBody = trim(html_entity_decode(strip_tags(str_replace(['<br>', '</p>', '</tr>'], "\n", $html))));
        $mail->send();

        db()->prepare("INSERT INTO email_logs (to_email, subject, status) VALUES (?, ?, 'sent')")
            ->execute([$to, $subject]);
        return true;
    } catch (Exception $e) {
        db()->prepare("INSERT INTO email_logs (to_email, subject, status, error_msg) VALUES (?, ?, 'failed', ?)")
            ->execute([$to, $subject, $mail->ErrorInfo]);
        return false;
    }
}

// กรอบอีเมล (สไตล์ inline เพราะโปรแกรมอ่านอีเมลส่วนใหญ่ไม่รองรับ CSS แยกไฟล์)
function email_layout(string $heading, string $body): string {
    return '<div style="background:#F4F6F9;padding:24px;font-family:Tahoma,sans-serif;color:#111827">'
        . '<div style="max-width:600px;margin:0 auto;background:#fff;border:1px solid #E3E6EB;border-radius:12px;overflow:hidden">'
        . '<div style="background:#0F1B2D;color:#fff;padding:18px 28px;font-size:18px;font-weight:bold">งานซ่อม</div>'
        . '<div style="padding:28px">'
        . '<h2 style="margin:0 0 16px;font-size:20px">' . e($heading) . '</h2>'
        . $body
        . '</div>'
        . '<div style="background:#F4F6F9;padding:14px 28px;font-size:12px;color:#4B5563">อีเมลนี้ส่งอัตโนมัติจากระบบบริหารจัดการงานซ่อม กรุณาอย่าตอบกลับ</div>'
        . '</div></div>';
}

// ตารางรายละเอียดงานในอีเมล
function email_job_table(array $job): string {
    $rows = [
        'เลขงาน'      => $job['job_no'],
        'อุปกรณ์'      => trim($job['device_type'] . ' ' . ($job['brand_model'] ?? '')),
        'อาการเสีย'    => $job['problem'],
        'ความเร่งด่วน'  => $job['priority'] === 'urgent' ? 'ด่วน' : 'ปกติ',
        'กำหนดเสร็จ'   => $job['due_date'] ? thai_date($job['due_date']) : '-',
    ];
    $html = '<table style="width:100%;border-collapse:collapse;font-size:15px;margin:8px 0 20px">';
    foreach ($rows as $k => $v) {
        $html .= '<tr><td style="padding:8px 0;color:#4B5563;width:120px;vertical-align:top">' . e($k) . '</td>'
               . '<td style="padding:8px 0">' . nl2br(e($v)) . '</td></tr>';
    }
    return $html . '</table>';
}

function email_button(string $url, string $label, bool $primary = true): string {
    $style = $primary
        ? 'background:#1D4ED8;color:#fff;border:1px solid #1D4ED8'
        : 'background:#fff;color:#374151;border:1px solid #C9CED6';
    return '<a href="' . e($url) . '" style="display:inline-block;padding:12px 28px;border-radius:8px;'
         . 'text-decoration:none;font-weight:bold;margin:0 8px 8px 0;' . $style . '">' . e($label) . '</a>';
}

// แจ้งเจ้าของร้านทุกคนที่ยังใช้งานอยู่
function notify_owners(string $subject, string $html, array $attachments = []): void {
    foreach (db()->query("SELECT email FROM users WHERE role = 'owner' AND is_active = 1") as $o) {
        send_mail($o['email'], $subject, $html, $attachments);
    }
}
