<?php
// functions.php - ฟังก์ชันช่วยเหลือต่างๆ

/**
 * ฟังก์ชันอัพโหลดไฟล์รูปภาพ
 * @param array $file ไฟล์จาก $_FILES
 * @param string $uploadDir โฟลเดอร์ที่จะเก็บไฟล์
 * @param string $prefix คำนำหน้าชื่อไฟล์
 * @return string|false|null ชื่อไฟล์ที่อัพโหลดหรือ false หากผิดพลาด
 */
function uploadFile($file, $uploadDir, $prefix = '') {
    // ตรวจสอบว่ามีไฟล์และไม่มีข้อผิดพลาด
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    
    // ประเภทไฟล์ที่อนุญาต
    // รับเฉพาะ .jpg .jpeg .png (ตรวจทั้งนามสกุลไฟล์และชนิดไฟล์)
    $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/pjpeg'];
    $allowedExt   = ['jpg', 'jpeg', 'png'];
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($file['type'], $allowedTypes) || !in_array($extension, $allowedExt)) {
        $GLOBALS['upload_error'] = 'รองรับเฉพาะไฟล์ .jpg, .jpeg และ .png เท่านั้น';
        return false;
    }
    
    // สร้างชื่อไฟล์ใหม่
    $filename = $prefix . uniqid() . '.' . $extension;
    $uploadPath = $uploadDir . $filename;
    
    // สร้างโฟลเดอร์ถ้าไม่มี
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }
    
    // ย้ายไฟล์ไปยังโฟลเดอร์ปลายทาง
    if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
        return $filename;
    }
    
    $GLOBALS['upload_error'] = 'บันทึกไฟล์ลงเซิร์ฟเวอร์ไม่ได้ (โฟลเดอร์ ' . $uploadDir . ' ไม่มีสิทธิ์เขียน) กรุณาแจ้งผู้ดูแลระบบ';
    return false;
}

/**
 * แปลงรหัสข้อผิดพลาดการอัปโหลดเป็นข้อความภาษาไทย
 */
function uploadErrorMessage($code) {
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'ไฟล์โลโก้ใหญ่เกินไป (เซิร์ฟเวอร์รับได้ไม่เกิน ' . ini_get('upload_max_filesize') . ') กรุณาเลือกรูปที่เล็กลง';
        case UPLOAD_ERR_PARTIAL:
            return 'อัปโหลดโลโก้ไม่สมบูรณ์ กรุณาลองใหม่อีกครั้ง';
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
        case UPLOAD_ERR_EXTENSION:
            return 'เซิร์ฟเวอร์บันทึกไฟล์ไม่ได้ (รหัส ' . (int)$code . ') กรุณาแจ้งผู้ดูแลระบบ';
        default:
            return 'เกิดข้อผิดพลาดในการอัพโหลดโลโก้ทีม (รหัส ' . (int)$code . ')';
    }
}

/**
 * ฟังก์ชันตรวจสอบว่าข้อมูลจำเป็นครบถ้วนหรือไม่
 * @param array $requiredFields ฟิลด์ที่จำเป็น
 * @param array $data ข้อมูลที่ต้องตรวจสอบ
 * @return array ข้อผิดพลาด
 */
function validateRequiredFields($requiredFields, $data) {
    $errors = [];
    
    foreach ($requiredFields as $field => $fieldName) {
        if (empty($data[$field])) {
            $errors[] = "กรุณากรอก{$fieldName}";
        }
    }
    
    return $errors;
}

/**
 * ฟังก์ชันตรวจสอบอีเมล
 * @param string $email
 * @return bool
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * ฟังก์ชันตรวจสอบเบอร์โทร
 * @param string $phone
 * @return bool
 */
function validatePhone($phone) {
    return preg_match('/^[0-9]{9,11}$/', $phone);
}

/**
 * ฟังก์ชันสร้างข้อความแจ้งเตือน
 * @param string $message
 * @param string $type (success, error, warning)
 * @return string
 */
function createAlert($message, $type = 'success') {
    $class = $type === 'success' ? 'alert-success' : ($type === 'error' ? 'alert-error' : 'alert-warning');
    return "<div class='alert {$class}'>{$message}</div>";
}
?>