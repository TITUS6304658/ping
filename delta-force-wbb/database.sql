-- database.sql - สร้างฐานข้อมูลและตาราง
CREATE DATABASE IF NOT EXISTS etech_pubg;
USE etech_pubg;

-- ตารางข้อมูลทีม
CREATE TABLE IF NOT EXISTS teams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    team_name VARCHAR(255) NOT NULL UNIQUE,
    team_logo VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ตารางสมาชิกทีม
CREATE TABLE IF NOT EXISTS team_members (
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
    FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
);

-- ตารางอาจารย์ที่ปรึกษา
CREATE TABLE IF NOT EXISTS team_advisors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    team_id INT,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
);