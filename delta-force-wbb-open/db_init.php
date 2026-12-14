<?php
// db_init.php - สร้างตาราง dfm_ext_ อัตโนมัติถ้ายังไม่มี (ไม่ต้อง Import เอง)
// ถูกเรียกจาก config.php หลังเชื่อมต่อฐานข้อมูลสำเร็จ

function dfm_ensure_tables(PDO $pdo) {
    $sql = [
        "CREATE TABLE IF NOT EXISTS dfm_ext_teams (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(255) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            team_name VARCHAR(255) NOT NULL UNIQUE,
            team_logo VARCHAR(255),
            school_name VARCHAR(255) NOT NULL,
            teacher_first_name VARCHAR(100) NOT NULL,
            teacher_last_name VARCHAR(100) NOT NULL,
            teacher_phone VARCHAR(20) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) DEFAULT CHARSET=utf8",
        "CREATE TABLE IF NOT EXISTS dfm_ext_team_members (
            id INT AUTO_INCREMENT PRIMARY KEY,
            team_id INT,
            member_type ENUM('main', 'reserve') NOT NULL,
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            class_level VARCHAR(50) NOT NULL,
            age INT NOT NULL,
            phone VARCHAR(20) NOT NULL,
            school VARCHAR(255) NOT NULL,
            game_character VARCHAR(100) NOT NULL,
            character_image VARCHAR(255),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (team_id)
        ) DEFAULT CHARSET=utf8",
        "CREATE TABLE IF NOT EXISTS dfm_ext_team_advisors (
            id INT AUTO_INCREMENT PRIMARY KEY,
            team_id INT,
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (team_id)
        ) DEFAULT CHARSET=utf8",
    ];
    foreach ($sql as $q) {
        $pdo->exec($q);
    }
}

try {
    // เช็กว่ามีตารางครบหรือยัง ถ้าไม่ครบค่อยสร้าง
    $have = $pdo->query("SHOW TABLES LIKE 'dfm\\_ext\\_%'")->fetchAll(PDO::FETCH_COLUMN);
    if (count(array_intersect(['dfm_ext_teams', 'dfm_ext_team_members', 'dfm_ext_team_advisors'], $have)) < 3) {
        dfm_ensure_tables($pdo);
    }
} catch (PDOException $e) {
    http_response_code(500);
    die('<meta charset="UTF-8"><div style="font-family:sans-serif;padding:20px;color:#721c24;background:#f8d7da;border:1px solid #f5c6cb;border-radius:8px;max-width:700px;margin:40px auto">'
        . '<b>สร้างตาราง dfm_ext_ ไม่สำเร็จ</b><br>กรุณา Import ไฟล์ database_import.sql ผ่าน phpMyAdmin ในฐานข้อมูลเดียวกับที่ตั้งไว้ใน config.php<br><br>'
        . '<small>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</small></div>');
}
