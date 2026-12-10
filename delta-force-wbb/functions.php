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
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
    if (!in_array($file['type'], $allowedTypes)) {
        return false;
    }
    
    // สร้างชื่อไฟล์ใหม่
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = $prefix . uniqid() . '.' . $extension;
    $uploadPath = $uploadDir . $filename;
    
    // สร้างโฟลเดอร์ถ้าไม่มี
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    // ย้ายไฟล์ไปยังโฟลเดอร์ปลายทาง
    if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
        return $filename;
    }
    
    return false;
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