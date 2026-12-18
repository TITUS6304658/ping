<?php 
// index.php - หน้าฟอร์มลงทะเบียน
require_once 'config.php';
require_once 'functions.php';

$message = '';
$error   = '';
$submissionSuccess = false; // <-- ใช้เปิดป๊อปอัพสำเร็จ

// ประมวลผลเมื่อส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
    // ข้อมูลที่ส่งมาใหญ่เกิน post_max_size ของเซิร์ฟเวอร์ PHP จะทิ้งข้อมูลทั้งหมด
    $error = createAlert('ไฟล์ที่อัปโหลดมีขนาดใหญ่เกินไป (เซิร์ฟเวอร์รับได้ไม่เกิน ' . ini_get('post_max_size') . ') กรุณาเลือกรูปที่เล็กลงแล้วลองใหม่', 'error');
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // กันส่งฟอร์มถ้ายังไม่ยอมรับ PDPA (ต้องมี pdpa_consent = "1")
    if (empty($_POST['pdpa_consent']) || $_POST['pdpa_consent'] !== '1') {
        $error = createAlert('กรุณายอมรับนโยบายคุ้มครองข้อมูลส่วนบุคคล (PDPA) ก่อนลงทะเบียน', 'error');
    } else {
        try {
            $pdo->beginTransaction();
            
            // ตรวจสอบข้อมูลพื้นฐาน
            $requiredTeamFields = [
                'team_email' => 'อีเมลทีม',
                'team_phone' => 'เบอร์โทรทีม',
                'team_name'  => 'ชื่อทีม',
                'school_name'        => 'ชื่อโรงเรียน/สถานศึกษา',
                'teacher_first_name' => 'ชื่ออาจารย์ผู้คุมทีม',
                'teacher_last_name'  => 'นามสกุลอาจารย์ผู้คุมทีม',
                'teacher_phone'      => 'เบอร์โทรอาจารย์ผู้คุมทีม'
            ];
            
            $errors = validateRequiredFields($requiredTeamFields, $_POST);
            
            if (!empty($_POST['team_email']) && !validateEmail($_POST['team_email'])) {
                $errors[] = 'ข้อมูลทีม: รูปแบบอีเมลไม่ถูกต้อง';
            }
            
            if (!empty($_POST['team_phone']) && !validatePhone($_POST['team_phone'])) {
                $errors[] = 'ข้อมูลทีม: เบอร์โทรต้องเป็นตัวเลข 9-11 หลัก';
            }
            
            if (!empty($_POST['teacher_phone']) && !validatePhone($_POST['teacher_phone'])) {
                $errors[] = 'อาจารย์ผู้คุมทีม: เบอร์โทรต้องเป็นตัวเลข 9-11 หลัก';
            }
            
            // ตรวจสอบโลโก้ทีม (บังคับ)
            if (!isset($_FILES['team_logo']) || $_FILES['team_logo']['error'] === UPLOAD_ERR_NO_FILE) {
                $errors[] = 'ข้อมูลทีม: กรุณาอัพโหลดโลโก้ทีม';
            } elseif ($_FILES['team_logo']['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'ข้อมูลทีม: ' . uploadErrorMessage($_FILES['team_logo']['error']);
            }
            
            // ตรวจสอบสมาชิกหลัก 5 คน (ไม่บังคับรูปตัวละครแล้ว)
            for ($i = 1; $i <= 5; $i++) {
                $memberFields = [
                    "member_{$i}_first_name"   => "ชื่อสมาชิกคนที่ {$i}",
                    "member_{$i}_last_name"    => "นามสกุลสมาชิกคนที่ {$i}",
                    "member_{$i}_class_level"  => "ห้องสมาชิกคนที่ {$i}",
                    "member_{$i}_age"          => "อายุสมาชิกคนที่ {$i}",
                    "member_{$i}_phone"        => "เบอร์โทรสมาชิกคนที่ {$i}",
                    "member_{$i}_school"       => "รหัสนักศึกษาสมาชิกคนที่ {$i}",
                    "member_{$i}_game_character" => "ชื่อตัวละครในเกมของสมาชิกคนที่ {$i}"
                ];
                
                $memberErrors = validateRequiredFields($memberFields, $_POST);
                $errors = array_merge($errors, $memberErrors);
                
                // ตรวจสอบรูปแบบข้อมูลสมาชิกหลัก
                if (!empty($_POST["member_{$i}_phone"]) && !validatePhone($_POST["member_{$i}_phone"])) {
                    $errors[] = "สมาชิกคนที่ {$i}: รูปแบบเบอร์โทรไม่ถูกต้อง (ต้องเป็นตัวเลข 9-11 หลัก)";
                }
                
                if (!empty($_POST["member_{$i}_age"])) {
                    $age = intval($_POST["member_{$i}_age"]);
                    if ($age < 10 || $age > 30) {
                        $errors[] = "สมาชิกคนที่ {$i}: อายุต้องอยู่ระหว่าง 10-30 ปี";
                    }
                }

                // *** ไม่ตรวจบังคับอัพโหลดรูปตัวละครแล้ว ***
            }
            
            // ตรวจสอบสมาชิกสำรอง (ถ้ากรอกต้องกรอกให้ครบ แต่ไม่บังคับรูป) -> ใช้ member_6, member_7
            for ($i = 6; $i <= 7; $i++) {
                $reserveNumber = $i - 5; // คนที่ 1,2 ของสำรอง
                $hasAnyReserveField = false;
                $filledFields = [];
                $emptyFields = [];
                
                // ตรวจสอบว่ามีการกรอกข้อมูลสมาชิกสำรองหรือไม่ (ไม่รวมรูป)
                $reserveFieldsToCheck = [
                    "member_{$i}_first_name"  => "ชื่อ",
                    "member_{$i}_last_name"   => "นามสกุล",
                    "member_{$i}_class_level" => "ห้อง",
                    "member_{$i}_age"         => "อายุ",
                    "member_{$i}_phone"       => "เบอร์โทร",
                    "member_{$i}_school"      => "รหัสนักศึกษา",
                    "member_{$i}_game_character" => "ชื่อตัวละครในเกม"
                ];
                
                foreach ($reserveFieldsToCheck as $field => $fieldName) {
                    if (!empty($_POST[$field])) {
                        $hasAnyReserveField = true;
                        $filledFields[] = $fieldName;
                    } else {
                        $emptyFields[] = $fieldName;
                    }
                }
                
                // ถ้าไม่มีการกรอกอะไรเลย -> ข้าม
                if (!$hasAnyReserveField) {
                    continue;
                }
                
                // ถ้ามีการกรอกข้อมูลบางฟิลด์ ต้องกรอกให้ครบทุกช่อง (ยกเว้นรูปไม่บังคับ)
                if (!empty($emptyFields)) {
                    $filledFieldsText = implode(', ', $filledFields);
                    $emptyFieldsText = implode(', ', $emptyFields);
                    $errors[] = "สมาชิกสำรองคนที่ {$reserveNumber}: คุณได้กรอกข้อมูล ({$filledFieldsText}) แล้ว แต่ยังขาดข้อมูล ({$emptyFieldsText}) กรุณากรอกให้ครบถ้วน หรือเว้นว่างทั้งหมดถ้าไม่ต้องการเพิ่มสมาชิกสำรอง";
                }
                
                // ตรวจสอบรูปแบบข้อมูลที่กรอกแล้ว
                if (!empty($_POST["member_{$i}_phone"]) && !validatePhone($_POST["member_{$i}_phone"])) {
                    $errors[] = "สมาชิกสำรองคนที่ {$reserveNumber}: รูปแบบเบอร์โทรไม่ถูกต้อง (ต้องเป็นตัวเลข 9-11 หลัก)";
                }
                
                if (!empty($_POST["member_{$i}_age"])) {
                    $age = intval($_POST["member_{$i}_age"]);
                    if ($age < 10 || $age > 30) {
                        $errors[] = "สมาชิกสำรองคนที่ {$reserveNumber}: อายุต้องอยู่ระหว่าง 10-30 ปี";
                    }
                }
            }
            
            // ===== ตรวจสอบโค้ชทีม (advisor) - ไม่บังคับ =====
            $advisorFirst  = trim($_POST['advisor_first_name'] ?? '');
            $advisorLast   = trim($_POST['advisor_last_name'] ?? '');
            $advisorPhone  = trim($_POST['advisor_phone'] ?? '');
            $advisorHasAny = ($advisorFirst !== '' || $advisorLast !== '' || $advisorPhone !== '');

            if ($advisorHasAny) {
                // ถ้ากรอกบางช่อง ต้องกรอกให้ครบ
                $advisorFields = [
                    'advisor_first_name' => 'ชื่อโค้ช',
                    'advisor_last_name'  => 'นามสกุลโค้ช',
                    'advisor_phone'      => 'เบอร์โทรโค้ช'
                ];
                
                $advisorErrors = validateRequiredFields($advisorFields, $_POST);
                $errors = array_merge($errors, $advisorErrors);
                
                if (!empty($_POST['advisor_phone']) && !validatePhone($_POST['advisor_phone'])) {
                    $errors[] = 'โค้ช: รูปแบบเบอร์โทรไม่ถูกต้อง (ต้องเป็นตัวเลข 9-11 หลัก)';
                }
            }
            // ===== จบส่วนตรวจสอบโค้ชทีม =====
            
            if (!empty($errors)) {
                throw new Exception(implode('<br>', $errors));
            }
            
            // บันทึกข้อมูลทีม
            $stmt = $pdo->prepare("INSERT INTO dfm_ext_teams (email, phone, team_name, team_logo, school_name, teacher_first_name, teacher_last_name, teacher_phone) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            
            // อัพโหลดโลโก้ทีม (บังคับแล้ว)
            $teamLogo = uploadFile($_FILES['team_logo'], 'uploads/logos/', 'logo_');
            if ($teamLogo === false) {
                throw new Exception('ข้อมูลทีม: ' . ($GLOBALS['upload_error'] ?? 'ไฟล์โลโก้ทีมไม่ถูกต้อง'));
            }
            
            $stmt->execute([
                $_POST['team_email'],
                $_POST['team_phone'],
                $_POST['team_name'],
                $teamLogo,
                trim($_POST['school_name']),
                trim($_POST['teacher_first_name']),
                trim($_POST['teacher_last_name']),
                trim($_POST['teacher_phone'])
            ]);
            
            $teamId = $pdo->lastInsertId();
            
            // บันทึกสมาชิกหลัก 5 คน (รูปตัวละคร optional)
            $memberStmt = $pdo->prepare("
                INSERT INTO dfm_ext_team_members 
                    (team_id, member_type, first_name, last_name, class_level, age, phone, school, game_character, character_image) 
                VALUES 
                    (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            for ($i = 1; $i <= 5; $i++) {
                $characterImage = null;
                if (isset($_FILES["member_{$i}_character_image"]) && 
                    $_FILES["member_{$i}_character_image"]['error'] === UPLOAD_ERR_OK) {
                    
                    $characterImage = uploadFile(
                        $_FILES["member_{$i}_character_image"], 
                        'uploads/characters/', 
                        "char_{$i}_"
                    );
                    
                    if ($characterImage === false) {
                        throw new Exception("ไฟล์รูปตัวละครของสมาชิกคนที่ {$i} ไม่ถูกต้อง");
                    }
                }
                
                $memberStmt->execute([
                    $teamId,
                    'main',
                    $_POST["member_{$i}_first_name"],
                    $_POST["member_{$i}_last_name"],
                    $_POST["member_{$i}_class_level"],
                    $_POST["member_{$i}_age"],
                    $_POST["member_{$i}_phone"],
                    $_POST["member_{$i}_school"],
                    $_POST["member_{$i}_game_character"],
                    $characterImage
                ]);
            }
            
            // บันทึกสมาชิกสำรอง (ถ้ามี) -> member_6, member_7 (รูป optional)
            for ($i = 6; $i <= 7; $i++) {
                if (!empty($_POST["member_{$i}_first_name"])) {
                    $characterImage = null;
                    
                    if (isset($_FILES["member_{$i}_character_image"]) && 
                        $_FILES["member_{$i}_character_image"]['error'] === UPLOAD_ERR_OK) {
                        
                        $characterImage = uploadFile(
                            $_FILES["member_{$i}_character_image"], 
                            'uploads/characters/', 
                            "char_{$i}_"
                        );
                        
                        if ($characterImage === false) {
                            $num = $i - 5;
                            throw new Exception("ไฟล์รูปตัวละครของสมาชิกสำรองคนที่ {$num} ไม่ถูกต้อง");
                        }
                    }
                    
                    $memberStmt->execute([
                        $teamId,
                        'reserve',
                        $_POST["member_{$i}_first_name"],
                        $_POST["member_{$i}_last_name"],
                        $_POST["member_{$i}_class_level"],
                        $_POST["member_{$i}_age"],
                        $_POST["member_{$i}_phone"],
                        $_POST["member_{$i}_school"],
                        $_POST["member_{$i}_game_character"],
                        $characterImage
                    ]);
                }
            }
            
            // บันทึกอาจารย์ที่ปรึกษา (ไม่บังคับ ถ้ามีข้อมูลค่อยบันทึก)
            if ($advisorHasAny) {
                $advisorStmt = $pdo->prepare("INSERT INTO dfm_ext_team_advisors (team_id, first_name, last_name, phone) VALUES (?, ?, ?, ?)");
                $advisorStmt->execute([
                    $teamId,
                    $advisorFirst,
                    $advisorLast,
                    $advisorPhone
                ]);
            }
            
            $pdo->commit();

            $submissionSuccess = true; // <-- สำเร็จ
            $teamSafe = htmlspecialchars($_POST['team_name'] ?? '', ENT_QUOTES, 'UTF-8');
            $message = createAlert("ลงทะเบียนทีม {$teamSafe} เรียบร้อยแล้ว!", 'success');
            
            // รีเซ็ตฟอร์ม
            $_POST = [];
            
        } catch (Exception $e) {
            $pdo->rollback();
            $error = createAlert($e->getMessage(), 'error');
        }
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delta Force Mobile WBB Tournament - ลงทะเบียนโรงเรียนภายนอก</title>

    <link rel="stylesheet" href="styles.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- สไตล์เฉพาะ PDPA + inline error + Success Popup -->
    <style>
      .pdpa-overlay{position:fixed;inset:0;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;z-index:9999}
      .pdpa-overlay.hidden{display:none}
      .pdpa-modal{background:#fff;width:min(92vw,740px);max-height:86vh;overflow:auto;border-radius:16px;box-shadow:0 20px 50px rgba(0,0,0,.25);padding:20px 24px}
      .pdpa-modal h2{margin:0 0 8px 0;font-size:1.4rem}
      .pdpa-content{font-size:.95rem;line-height:1.6;color:#333}
      .pdpa-content details{margin-top:8px;border:1px solid #eee;border-radius:12px;padding:10px 12px;background:#fafafa}
      .pdpa-check{display:flex;gap:10px;align-items:flex-start;margin-top:12px}
      .pdpa-check input{margin-top:4px;transform:scale(1.2)}
      .pdpa-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:16px}
      .pdpa-btn{border:0;padding:10px 16px;border-radius:10px;font-weight:600;cursor:pointer;background:#0ea5e9;color:#fff}
      .pdpa-btn[disabled]{opacity:.5;cursor:not-allowed}
      .pdpa-note{background:#eef6ff;border:1px solid #cae1ff;padding:8px 12px;border-radius:8px;margin:8px 0}
      .is-error{border-color:#e74c3c !important;box-shadow:0 0 0 3px rgba(231,76,60,.15)}

      /* Success Popup */
      .success-overlay{position:fixed;inset:0;background:rgba(0,0,0,.6);display:none;align-items:center;justify-content:center;z-index:10000}
      .success-overlay.show{display:flex}
      .success-modal{background:#fff;width:min(92vw,560px);border-radius:16px;box-shadow:0 20px 50px rgba(0,0,0,.25);padding:22px}
      .success-title{display:flex;align-items:center;gap:10px;margin:0 0 10px 0;font-size:1.3rem}
      .success-icon{width:48px;height:48px;border-radius:50%;background:#e6f9f0;border:2px solid #34d399;display:inline-flex;align-items:center;justify-content:center;font-weight:900;color:#059669;font-size:26px}
      .success-actions{display:flex;gap:8px;justify-content:flex-end;margin-top:14px}
      .btn{border:0;padding:10px 16px;border-radius:10px;font-weight:600;cursor:pointer}
      .btn.primary{background:#0ea5e9;color:#fff}
      .btn.ghost{background:#fff;border:1px solid #cbd5e1;color:#0f172a}

      /* โลโก้งาน WBB (Delta Force Mobile) */
      .event-logo{display:block;width:100%;max-width:520px;height:auto;margin:0 auto 12px;border-radius:10px;box-shadow:0 4px 15px rgba(0,0,0,.3)}
    </style>
    <link rel="stylesheet" href="theme-external.css">
</head>
<body>
    <div class="container">
        <div class="header">
            <img src="img/wbb_logo.jpg" alt="Delta Force Mobile - WBB White Blue Blood Tournament" class="event-logo">
            <span class="ext-badge">🏫 สำหรับโรงเรียน / สถานศึกษาภายนอก</span>
            <h1>🎮 Delta Force Mobile White Blue Blood Tournament</h1>
            <p>Tournament by Department of Computer E-TECH</p>
            <p>ลงทะเบียนแข่งขันประเภทโรงเรียนภายนอก (ไม่ใช่นักศึกษาวิทยาลัย E-TECH)</p>
        </div>
        
        <div class="form-container">
            <?php if ($message): ?>
                <?php echo $message; ?>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <?php echo $error; ?>
            <?php endif; ?>
            
            <!-- ใช้ novalidate เพื่อให้เรา control ข้อความเอง -->
            <form method="POST" enctype="multipart/form-data" id="registrationForm" novalidate>
                <!-- ต้องกดยอมรับ PDPA ก่อน: ค่านี้จะถูกตั้งเป็น "1" เมื่อกดยอมรับ -->
                <input type="hidden" name="pdpa_consent" id="pdpa-consent-input" value="0">

                <!-- ข้อมูลทีม -->
                <div class="accordion-section">
                    <div class="accordion-header" onclick="toggleAccordion('team-info')">
                        <h3>📝 ข้อมูลทีม</h3>
                        <span class="accordion-icon">+</span>
                    </div>
                    <div class="accordion-content" id="team-info">
                        <div>
                            <div class="form-group">
                                <label for="team_email">อีเมล: *</label>
                                <input type="email" name="team_email" id="team_email" required value="<?php echo $_POST['team_email'] ?? ''; ?>">
                                <div class="error-text"></div>
                            </div>
                            
                            <div class="form-group">
                                <label for="team_phone">เบอร์โทร: *</label>
                                <input type="tel" name="team_phone" id="team_phone" required pattern="[0-9]{9,11}" placeholder="เช่น 0812345678" value="<?php echo $_POST['team_phone'] ?? ''; ?>">
                                <div class="help-text">กรอกเบอร์โทรศัพท์ 9-11 หลัก (ตัวเลขเท่านั้น)</div>
                                <div class="error-text"></div>
                            </div>
                            
                            <div class="form-group">
                                <label for="team_name">ชื่อทีม: *</label>
                                <input type="text" name="team_name" id="team_name" required value="<?php echo $_POST['team_name'] ?? ''; ?>">
                                <div class="error-text"></div>
                            </div>
                            
                            <div class="form-group">
                                <label for="team_logo">อัพโหลดโลโก้ทีม: *</label>
                                <div class="file-input-wrapper">
                                    <input type="file" name="team_logo" id="team_logo" accept=".jpg,.jpeg,.png,image/jpeg,image/png" required>
                                    <label for="team_logo" class="file-input-display">เลือกไฟล์โลโก้ทีม (.jpg / .jpeg / .png)</label>
                                </div>
                                <div class="help-text">รองรับเฉพาะไฟล์ .jpg, .jpeg และ .png เท่านั้น (บังคับ)</div>
                                <div class="error-text"></div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- ข้อมูลโรงเรียนและอาจารย์ผู้คุมทีม -->
                <div class="accordion-section">
                    <div class="accordion-header" onclick="toggleAccordion('school-info')">
                        <h3>🏫 โรงเรียนและอาจารย์ผู้คุมทีม (บังคับ)</h3>
                        <span class="accordion-icon">+</span>
                    </div>
                    <div class="accordion-content" id="school-info">
                        <div>
                            <div class="form-group">
                                <label for="school_name">ชื่อโรงเรียน / สถานศึกษา: *</label>
                                <input type="text" name="school_name" id="school_name" required placeholder="เช่น โรงเรียนตัวอย่างวิทยา" value="<?php echo htmlspecialchars($_POST['school_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="error-text"></div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="teacher_first_name">ชื่ออาจารย์ผู้คุมทีม: *</label>
                                    <input type="text" name="teacher_first_name" id="teacher_first_name" required value="<?php echo htmlspecialchars($_POST['teacher_first_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                    <div class="error-text"></div>
                                </div>
                                <div class="form-group">
                                    <label for="teacher_last_name">นามสกุลอาจารย์ผู้คุมทีม: *</label>
                                    <input type="text" name="teacher_last_name" id="teacher_last_name" required value="<?php echo htmlspecialchars($_POST['teacher_last_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                    <div class="error-text"></div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="teacher_phone">เบอร์โทรอาจารย์ผู้คุมทีม: *</label>
                                <input type="tel" name="teacher_phone" id="teacher_phone" required pattern="[0-9]{9,11}" placeholder="เช่น 0812345678" value="<?php echo htmlspecialchars($_POST['teacher_phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="help-text">ใช้สำหรับติดต่อยืนยันทีมกับทางโรงเรียน</div>
                                <div class="error-text"></div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- สมาชิกหลัก -->
                <div class="accordion-section">
                    <div class="accordion-header" onclick="toggleAccordion('main-members')">
                        <h3>👥 สมาชิกหลัก (5 คน - บังคับ)</h3>
                        <span class="accordion-icon">+</span>
                    </div>
                    <div class="accordion-content" id="main-members">
                        <div>
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                            <div class="member-section">
                                <h4>สมาชิกคนที่ <?php echo $i; ?></h4>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>ชื่อ: *</label>
                                        <input type="text" name="member_<?php echo $i; ?>_first_name" required value="<?php echo $_POST["member_{$i}_first_name"] ?? ''; ?>">
                                        <div class="error-text"></div>
                                    </div>
                                    <div class="form-group">
                                        <label>สกุล: *</label>
                                        <input type="text" name="member_<?php echo $i; ?>_last_name" required value="<?php echo $_POST["member_{$i}_last_name"] ?? ''; ?>">
                                        <div class="error-text"></div>
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>ระดับชั้น/ห้อง: *</label>
                                        <input type="text" name="member_<?php echo $i; ?>_class_level" required value="<?php echo $_POST["member_{$i}_class_level"] ?? ''; ?>">
                                        <div class="error-text"></div>
                                    </div>
                                    <div class="form-group">
                                        <label>อายุ: *</label>
                                        <input type="number" name="member_<?php echo $i; ?>_age" min="10" max="30" required value="<?php echo $_POST["member_{$i}_age"] ?? ''; ?>">
                                        <div class="error-text"></div>
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>เบอร์โทร: *</label>
                                        <input type="tel" name="member_<?php echo $i; ?>_phone" pattern="[0-9]{9,11}" required placeholder="เช่น 0812345678" value="<?php echo $_POST["member_{$i}_phone"] ?? ''; ?>">
                                        <div class="error-text"></div>
                                    </div>
                                    <div class="form-group">
                                        <label>รหัสนักเรียน/นักศึกษา: *</label>
                                        <input type="text" name="member_<?php echo $i; ?>_school" required value="<?php echo $_POST["member_{$i}_school"] ?? ''; ?>">
                                        <div class="error-text"></div>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label>ID ในเกม Delta Force: *</label>
                                    <input type="text" name="member_<?php echo $i; ?>_game_character" required value="<?php echo $_POST["member_{$i}_game_character"] ?? ''; ?>">
                                    <div class="error-text"></div>
                                </div>
                                
                               
                            </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>
                
                <!-- สมาชิกสำรอง -->
                <div class="accordion-section">
                    <div class="accordion-header" onclick="toggleAccordion('reserve-members')">
                        <h3>🔄 สมาชิกสำรอง (ไม่บังคับ - สูงสุด 2 คน)</h3>
                        <span class="accordion-icon">+</span>
                    </div>
                    <div class="accordion-content" id="reserve-members">
                        <div>
                            <p class="info-text">⚠️ หมายเหตุ: หากต้องการเพิ่มสมาชิกสำรอง กรุณากรอกข้อมูลให้ครบถ้วนทุกช่อง</p>
                            <?php for ($i = 6; $i <= 7; $i++): ?>
                            <div class="member-section reserve-member">
                                <h4>สมาชิกสำรองคนที่ <?php echo $i - 5; ?></h4>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>ชื่อ:</label>
                                        <input type="text" name="member_<?php echo $i; ?>_first_name" value="<?php echo $_POST["member_{$i}_first_name"] ?? ''; ?>">
                                        <div class="error-text"></div>
                                    </div>
                                    <div class="form-group">
                                        <label>สกุล:</label>
                                        <input type="text" name="member_<?php echo $i; ?>_last_name" value="<?php echo $_POST["member_{$i}_last_name"] ?? ''; ?>">
                                        <div class="error-text"></div>
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>ระดับชั้น/ห้อง:</label>
                                        <input type="text" name="member_<?php echo $i; ?>_class_level" value="<?php echo $_POST["member_{$i}_class_level"] ?? ''; ?>">
                                        <div class="error-text"></div>
                                    </div>
                                    <div class="form-group">
                                        <label>อายุ:</label>
                                        <input type="number" name="member_<?php echo $i; ?>_age" min="10" max="30" value="<?php echo $_POST["member_{$i}_age"] ?? ''; ?>">
                                        <div class="error-text"></div>
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>เบอร์โทร:</label>
                                        <input type="tel" name="member_<?php echo $i; ?>_phone" pattern="[0-9]{9,11}" placeholder="เช่น 0812345678" value="<?php echo $_POST["member_{$i}_phone"] ?? ''; ?>">
                                        <div class="error-text"></div>
                                    </div>
                                    <div class="form-group">
                                        <label>รหัสนักเรียน/นักศึกษา:</label>
                                        <input type="text" name="member_<?php echo $i; ?>_school" value="<?php echo $_POST["member_{$i}_school"] ?? ''; ?>">
                                        <div class="error-text"></div>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label>ID ในเกม Delta Force:</label>
                                    <input type="text" name="member_<?php echo $i; ?>_game_character" value="<?php echo $_POST["member_{$i}_game_character"] ?? ''; ?>">
                                    <div class="error-text"></div>
                                </div>
                                
                               
                            </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>
                
                <!-- อาจารย์ที่ปรึกษา -->
                <div class="accordion-section">
                    <div class="accordion-header" onclick="toggleAccordion('advisor')">
                        <h3>👨‍🏫 โค้ช (ไม่บังคับ)</h3>
                        <span class="accordion-icon">+</span>
                    </div>
                    <div class="accordion-content" id="advisor">
                        <div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label>ชื่อ:</label>
                                    <input type="text" name="advisor_first_name" value="<?php echo $_POST['advisor_first_name'] ?? ''; ?>">
                                    <div class="error-text"></div>
                                </div>
                                <div class="form-group">
                                    <label>สกุล:</label>
                                    <input type="text" name="advisor_last_name" value="<?php echo $_POST['advisor_last_name'] ?? ''; ?>">
                                    <div class="error-text"></div>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label>เบอร์โทร:</label>
                                <input type="tel" name="advisor_phone" pattern="[0-9]{9,11}" placeholder="เช่น 0812345678" value="<?php echo $_POST['advisor_phone'] ?? ''; ?>">
                                <div class="error-text"></div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="submit-btn">🏆 ลงทะเบียนทีม</button>
                    <a href="dashboard.php" class="dashboard-btn">📊 ดูข้อมูลทีมที่ลงทะเบียน</a>
                </div>
            </form>
        </div>
    </div>

    <!-- ป๊อปอัพ PDPA -->
    <div id="pdpa-overlay" class="pdpa-overlay" aria-modal="true" role="dialog" aria-labelledby="pdpa-title">
      <div class="pdpa-modal">
        <h2 id="pdpa-title">นโยบายคุ้มครองข้อมูลส่วนบุคคล (PDPA)</h2>
        <div class="pdpa-content">
          <div class="pdpa-note">โปรดอ่านและยินยอมก่อนทำการลงทะเบียน</div>
          <p>
            เพื่อการลงทะเบียนแข่งขัน Delta Force Mobile White Blue Blood Tournament โดยแผนกคอมพิวเตอร์ E-TECH ผู้จัดจะเก็บ ใช้ และประมวลผล
            ข้อมูลส่วนบุคคล เช่น ชื่อ-สกุล เบอร์โทร อีเมล ชื่อโรงเรียน ชื่ออาจารย์ผู้คุมทีม รหัสนักเรียน/นักศึกษา ID ในเกม Delta Force และรูปภาพ
            สำหรับการลงทะเบียน ยืนยันตัวตน การติดต่อ การจัดการแข่งขัน และการประชาสัมพันธ์ผลการแข่งขัน
          </p>
        
          <p><strong>ฐานกฎหมาย:</strong> ความยินยอมของเจ้าของข้อมูล</p>
          <p><strong>การเก็บรักษา:</strong> ไม่เกิน 1 ปีนับจากสิ้นสุดกิจกรรม เว้นแต่กฎหมายกำหนด</p>
          <p><strong>การเปิดเผย:</strong> เฉพาะกับผู้เกี่ยวข้องกับการจัดงาน และสาธารณะในกรณีประกาศผล/ภาพกิจกรรม</p>

          <label class="pdpa-check">
            <input type="checkbox" id="pdpa-checkbox">
            <span>ข้าพเจ้าได้อ่านและยินยอมให้เก็บ ใช้ และประมวลผลข้อมูลส่วนบุคคลตามที่ระบุไว้ข้างต้น</span>
          </label>
        </div>
        <div class="pdpa-actions">
          <button id="pdpa-accept" type="button" class="pdpa-btn" disabled>ยอมรับ</button>
        </div>
      </div>
    </div>

    <!-- ป๊อปอัพ "บันทึกสำเร็จ" -->
    <div id="success-overlay" class="success-overlay" role="dialog" aria-modal="true" aria-labelledby="success-title">
      <div class="success-modal">
        <h2 id="success-title" class="success-title"><span class="success-icon">✓</span> ลงทะเบียนสำเร็จ</h2>
        <div class="success-content">
          <p>ระบบบันทึกข้อมูลทีมของคุณเรียบร้อยแล้ว 🎉</p>
        </div>
        <div class="success-actions">
          <a href="dashboard.php" class="btn ghost">ไปหน้า Dashboard</a>
          <button id="success-close" type="button" class="btn primary">ปิด</button>
        </div>
      </div>
    </div>

    <script src="scripts.js"></script>

    <!-- สคริปต์เฉพาะ PDPA + Inline Validation + Success Popup -->
    <script>
    (function(){
      // ===== PDPA =====
      var overlay   = document.getElementById('pdpa-overlay');
      var acceptBtn = document.getElementById('pdpa-accept');
      var checkbox  = document.getElementById('pdpa-checkbox');
      var form      = document.getElementById('registrationForm');
      var consentIn = document.getElementById('pdpa-consent-input');

      function openOverlay(){
        overlay.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
      }
      function closeOverlay(){
        overlay.classList.add('hidden');
        document.body.style.overflow = '';
      }

      if (overlay && acceptBtn && checkbox && form && consentIn) {
        document.addEventListener('DOMContentLoaded', function(){
          openOverlay(); // แสดงทันที
        });

        checkbox.addEventListener('change', function(){
          acceptBtn.disabled = !checkbox.checked;
        });

        acceptBtn.addEventListener('click', function(){
          consentIn.value = '1';
          closeOverlay();
        });
      }

      // ===== Inline Validation =====
      var firstInvalid = null;

      function getGroup(el){ return el.closest('.form-group') || el.parentElement; }
      function showError(input, msg){
        var group = getGroup(input);
        input.classList.add('is-error');
        input.setAttribute('aria-invalid','true');
        var err = group.querySelector('.error-text');
        if(!err){
          err = document.createElement('div'); err.className='error-text'; group.appendChild(err);
        }
        err.textContent = msg || '';
        ensureSectionOpen(input);
        if(!firstInvalid) firstInvalid = input;
      }
      function clearError(input){
        var group = getGroup(input);
        input.classList.remove('is-error');
        input.removeAttribute('aria-invalid');
        var err = group.querySelector('.error-text');
        if(err) err.textContent = '';
      }
      function ensureSectionOpen(el){
        var section = el.closest('.accordion-section');
        if(section && !section.classList.contains('active')){
          section.classList.add('active');
          var icon = section.querySelector('.accordion-icon'); 
          if(icon) icon.textContent = '−';
        }
      }
      function scrollToFirstInvalid(){
        if(firstInvalid){
          firstInvalid.focus({preventScroll:true});
          setTimeout(function(){
            firstInvalid.scrollIntoView({behavior:'smooth', block:'center'});
          }, 50);
        }
      }

      function validatePhone(v){ return /^[0-9]{9,11}$/.test((v||'').trim()); }
      function validateEmail(v){ return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test((v||'').trim()); }

      function validateTeam(){
        var ok = true;
        var email = document.getElementById('team_email');
        var phone = document.getElementById('team_phone');
        var name  = document.getElementById('team_name');
        var logo  = document.getElementById('team_logo');

        if(email){ clearError(email); if(!validateEmail(email.value)){ showError(email,'อีเมลไม่ถูกต้อง'); ok=false; } }
        if(phone){ clearError(phone); if(!validatePhone(phone.value)){ showError(phone,'เบอร์ 9–11 หลัก'); ok=false; } }
        if(name){  clearError(name);  if(!name.value.trim()){ showError(name,'กรอกชื่อทีม'); ok=false; } }
        if(logo){  clearError(logo);  if(!logo.files.length){ showError(logo,'อัพโหลดโลโก้ทีม'); ok=false; } }

        var school = document.getElementById('school_name');
        var tFirst = document.getElementById('teacher_first_name');
        var tLast  = document.getElementById('teacher_last_name');
        var tPhone = document.getElementById('teacher_phone');
        if(school){ clearError(school); if(!school.value.trim()){ showError(school,'กรอกชื่อโรงเรียน'); ok=false; } }
        if(tFirst){ clearError(tFirst); if(!tFirst.value.trim()){ showError(tFirst,'กรอกชื่ออาจารย์'); ok=false; } }
        if(tLast){  clearError(tLast);  if(!tLast.value.trim()){ showError(tLast,'กรอกนามสกุลอาจารย์'); ok=false; } }
        if(tPhone){ clearError(tPhone); if(!validatePhone(tPhone.value)){ showError(tPhone,'เบอร์ 9–11 หลัก'); ok=false; } }

        return ok;
      }

      function validateMainMember(i){
        var ok = true, q = function(k){ return form.querySelector('[name="member_'+i+'_'+k+'"]'); };
        var rules = [
          ['first_name','จำเป็นต้องกรอก', function(v){return !!v.trim();}],
          ['last_name','จำเป็นต้องกรอก', function(v){return !!v.trim();}],
          ['class_level','จำเป็นต้องกรอก', function(v){return !!v.trim();}],
          ['age','อายุ 10–30 ปี', function(v){ var n=+v; return n>=10 && n<=30; }],
          ['phone','เบอร์ 9–11 หลัก', function(v){return validatePhone(v);} ],
          ['school','จำเป็นต้องกรอก', function(v){return !!v.trim();}],
          ['game_character','จำเป็นต้องกรอก', function(v){return !!v.trim();}]
        ];
        rules.forEach(function(r){
          var el = q(r[0]); if(!el) return;
          clearError(el);
          if(!r[2]((el.value||''))){ showError(el, r[1]); ok=false; }
        });
        // ไม่ตรวจบังคับอัพโหลดรูปแล้ว
        return ok;
      }

      function validateReserveMember(i){
        var ok = true, q = function(k){ return form.querySelector('[name="member_'+i+'_'+k+'"]'); };
        var fields = ['first_name','last_name','class_level','age','phone','school','game_character'];
        var hasAny = false;

        fields.forEach(function(k){
          var el = q(k); 
          if(el && (el.value||'').trim()) hasAny = true;
        });

        if(!hasAny) return true; // ไม่กรอกอะไรเลยก็ผ่าน

        fields.forEach(function(k){
          var el = q(k); if(!el) return;
          clearError(el);
          var v = (el.value||'').trim();
          if(!v){ 
            showError(el,'กรอกให้ครบทุกช่อง'); 
            ok=false; 
          }
          if(k==='age' && v){ 
            var n=+v; 
            if(!(n>=10 && n<=30)){ 
              showError(el,'อายุ 10–30 ปี'); 
              ok=false; 
            } 
          }
          if(k==='phone' && v && !validatePhone(v)){ 
            showError(el,'เบอร์ 9–11 หลัก'); 
            ok=false; 
          }
        });

        // รูปไม่บังคับ
        return ok;
      }

      // validate โค้ช: ไม่บังคับ ถ้าเริ่มกรอกต้องครบ + เบอร์ถูก
      function validateAdvisor(){
        var ok = true;
        var f = form.querySelector('[name="advisor_first_name"]');
        var l = form.querySelector('[name="advisor_last_name"]');
        var p = form.querySelector('[name="advisor_phone"]');

        var fVal = (f && f.value || '').trim();
        var lVal = (l && l.value || '').trim();
        var pVal = (p && p.value || '').trim();

        // ไม่กรอกเลย -> ผ่าน
        var hasAny = !!(fVal || lVal || pVal);
        if (!hasAny) {
          if (f) clearError(f);
          if (l) clearError(l);
          if (p) clearError(p);
          return true;
        }

        // ถ้ากรอกแล้วต้องครบ
        if (f) {
          clearError(f);
          if (!fVal) { showError(f, 'กรอกชื่อ'); ok = false; }
        }
        if (l) {
          clearError(l);
          if (!lVal) { showError(l, 'กรอกสกุล'); ok = false; }
        }
        if (p) {
          clearError(p);
          if (!pVal) {
            showError(p, 'กรอกเบอร์โทร');
            ok = false;
          } else if (!validatePhone(pVal)) {
            showError(p, 'เบอร์ 9–11 หลัก');
            ok = false;
          }
        }

        return ok;
      }

      function clearAllErrors(){
        firstInvalid = null;
        form.querySelectorAll('.is-error').forEach(function(el){ el.classList.remove('is-error'); el.removeAttribute('aria-invalid'); });
        form.querySelectorAll('.error-text').forEach(function(el){ el.textContent=''; });
      }

      // ลบ error เมื่อพิมพ์ใหม่
      form.addEventListener('input', function(e){
        var t = e.target; 
        if(t.matches('input,select,textarea')){ clearError(t); }
      });
      form.addEventListener('change', function(e){
        var t = e.target; 
        if(t.type==='file'){ clearError(t); }
      });

      form.addEventListener('submit', function(e){
        // กันส่งถ้ายังไม่ยอมรับ PDPA
        if(document.getElementById('pdpa-consent-input').value !== '1'){
          e.preventDefault(); 
          openOverlay(); 
          return;
        }

        clearAllErrors();

        var ok = true;
        ok = validateTeam() && ok;

        for(var i=1;i<=5;i++){ ok = validateMainMember(i) && ok; }
        for(var j=6;j<=7;j++){ ok = validateReserveMember(j) && ok; }

        ok = validateAdvisor() && ok;

        if(!ok){
          e.preventDefault();
          scrollToFirstInvalid();
        }
      });

      // ===== ย่อรูปโลโก้ก่อนอัปโหลด (กันไฟล์ใหญ่เกินที่เซิร์ฟเวอร์รับได้ และแปลงไฟล์ที่ไม่รองรับเป็น JPG) =====
      (function(){
        var input = document.getElementById('team_logo');
        if (!input || !window.URL || !window.DataTransfer) return;
        var MAX_BYTES = 1024 * 1024, MAX_SIDE = 1024;
        input.addEventListener('change', function(){
          var f = input.files && input.files[0];
          if (!f) return;
          // รับเฉพาะ .jpg .jpeg .png
          if (!/\.(jpe?g|png)$/i.test(f.name) || !/^image\/(jpeg|png)$/.test(f.type)) {
            alert('รองรับเฉพาะไฟล์รูป .jpg, .jpeg และ .png เท่านั้น\nไฟล์ที่เลือก: ' + f.name);
            input.value = '';
            input.dispatchEvent(new Event('change'));
            return;
          }
          if (f.size <= MAX_BYTES) return; // เล็กพอแล้ว ไม่ต้องย่อ
          var url = URL.createObjectURL(f), img = new Image();
          img.onload = function(){
            var scale = Math.min(1, MAX_SIDE / Math.max(img.width, img.height));
            var c = document.createElement('canvas');
            c.width = Math.round(img.width * scale); c.height = Math.round(img.height * scale);
            var ctx = c.getContext('2d');
            ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
            ctx.drawImage(img, 0, 0, c.width, c.height);
            URL.revokeObjectURL(url);
            c.toBlob(function(blob){
              if (!blob) return;
              var nf = new File([blob], f.name.replace(/\.[^.]+$/, '') + '.jpg', {type: 'image/jpeg'});
              var dt = new DataTransfer(); dt.items.add(nf); input.files = dt.files;
              var label = input.nextElementSibling;
              if (label) label.textContent = '✅ ' + nf.name + ' (ย่อขนาดแล้ว ' + Math.round(nf.size / 1024) + ' KB)';
            }, 'image/jpeg', 0.85);
          };
          img.onerror = function(){
            URL.revokeObjectURL(url);
            alert('เปิดไฟล์รูปนี้ไม่ได้ กรุณาใช้ไฟล์ .jpg, .jpeg หรือ .png');
            input.value = '';
          };
          img.src = url;
        });
      })();

      // ===== Success Popup =====
      var PHP_SUCCESS = <?php echo $submissionSuccess ? 'true' : 'false'; ?>;
      var successOv   = document.getElementById('success-overlay');
      var successClose= document.getElementById('success-close');

      function openSuccess(){ 
        if(successOv){ 
          successOv.classList.add('show'); 
          document.body.style.overflow='hidden'; 
        } 
      }
      function closeSuccess(){ 
        if(successOv){ 
          successOv.classList.remove('show'); 
          document.body.style.overflow=''; 
        } 
      }

      if (PHP_SUCCESS) {
        openSuccess();
        // setTimeout(closeSuccess, 4000);
      }
      if (successClose) {
        successClose.addEventListener('click', closeSuccess);
      }

    })();
    </script>
</body>
</html>
