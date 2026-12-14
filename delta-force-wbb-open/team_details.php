<?php
// team_details.php - หน้ารายละเอียดทีม
require_once 'config.php';

$teamId = $_GET['id'] ?? 0;

if (!$teamId) {
    header('Location: dashboard.php');
    exit;
}

// ดึงข้อมูลทีม
$teamQuery = "SELECT * FROM dfm_ext_teams WHERE id = ?";
$team = $pdo->prepare($teamQuery);
$team->execute([$teamId]);
$teamData = $team->fetch(PDO::FETCH_ASSOC);

if (!$teamData) {
    header('Location: dashboard.php');
    exit;
}

// ดึงข้อมูลสมาชิก
$membersQuery = "SELECT * FROM dfm_ext_team_members WHERE team_id = ? ORDER BY member_type, id";
$members = $pdo->prepare($membersQuery);
$members->execute([$teamId]);
$membersData = $members->fetchAll(PDO::FETCH_ASSOC);

// ดึงข้อมูลอาจารย์ที่ปรึกษา
$advisorQuery = "SELECT * FROM dfm_ext_team_advisors WHERE team_id = ?";
$advisor = $pdo->prepare($advisorQuery);
$advisor->execute([$teamId]);
$advisorData = $advisor->fetch(PDO::FETCH_ASSOC);

// แยกสมาชิกหลักและสำรอง
$mainMembers = array_filter($membersData, function($member) {
    return $member['member_type'] === 'main';
});

$reserveMembers = array_filter($membersData, function($member) {
    return $member['member_type'] === 'reserve';
});
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รายละเอียดทีม - <?php echo htmlspecialchars($teamData['team_name']); ?></title>
    <link rel="stylesheet" href="styles.css">
    <style>
        .team-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 30px;
            text-align: center;
        }
        
        .team-logo-large {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 50%;
            border: 4px solid white;
            margin-bottom: 15px;
        }
        
        .member-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-left: 4px solid #4ecdc4;
        }
        
        .reserve-member-card {
            border-left-color: #f39c12;
        }
        
        .member-info {
            display: grid;
            grid-template-columns: auto 1fr;
            gap: 20px;
            align-items: start;
        }
        
        .character-image {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 10px;
        }
        
        .member-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 10px;
        }
        
        .detail-item {
            margin-bottom: 8px;
        }
        
        .detail-label {
            font-weight: 600;
            color: #2c3e50;
            display: inline-block;
            min-width: 100px;
        }
        
        .detail-value {
            color: #34495e;
        }
        
        .advisor-card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            border-left: 4px solid #9b59b6;
        }
        
        .back-btn {
            display: inline-block;
            padding: 10px 20px;
            background: #3498db;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            margin-bottom: 20px;
            transition: background 0.3s ease;
        }
        
        .back-btn:hover {
            background: #2980b9;
        }
        
        .no-image {
            width: 80px;
            height: 80px;
            background: #ddd;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2em;
        }
    </style>
    <link rel="stylesheet" href="theme-external.css">
</head>
<body>
    <div class="container">
        <div class="form-container">
            <a href="dashboard.php" class="back-btn">← กลับไปดาชบอร์ด</a>
            
            <!-- ข้อมูลทีม -->
            <div class="team-header">
                <?php if ($teamData['team_logo']): ?>
                    <img src="uploads/logos/<?php echo htmlspecialchars($teamData['team_logo']); ?>" 
                         alt="Logo" class="team-logo-large">
                <?php else: ?>
                    <div style="width: 100px; height: 100px; background: rgba(255,255,255,0.2); border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 3em; margin-bottom: 15px;">🏆</div>
                <?php endif; ?>
                
                <h1><?php echo htmlspecialchars($teamData['team_name']); ?></h1>
                <p>🏫 <?php echo htmlspecialchars($teamData['school_name'] ?? ''); ?></p>
                <p>👩‍🏫 อาจารย์ผู้คุมทีม: <?php echo htmlspecialchars(($teamData['teacher_first_name'] ?? '') . ' ' . ($teamData['teacher_last_name'] ?? '')); ?> (<?php echo htmlspecialchars($teamData['teacher_phone'] ?? ''); ?>)</p>
                <p>📧 <?php echo htmlspecialchars($teamData['email']); ?></p>
                <p>📱 <?php echo htmlspecialchars($teamData['phone']); ?></p>
                <p>📅 ลงทะเบียนเมื่อ: <?php echo date('d/m/Y H:i', strtotime($teamData['created_at'])); ?></p>
            </div>
            
            <!-- สมาชิกหลัก -->
            <div class="form-section">
                <!-- เปลี่ยน /4 คน → /5 คน -->
                <h3>👥 สมาชิกหลัก (<?php echo count($mainMembers); ?>/5 คน)</h3>
                
                <?php if (empty($mainMembers)): ?>
                    <p style="text-align: center; color: #7f8c8d; font-style: italic;">ยังไม่มีสมาชิกหลัก</p>
                <?php else: ?>
                    <?php foreach ($mainMembers as $index => $member): ?>
                    <div class="member-card">
                        <h4>สมาชิกคนที่ <?php echo $index + 1; ?></h4>
                        <div class="member-info">
                            <div>
                                <?php if ($member['character_image']): ?>
                                    <img src="uploads/characters/<?php echo htmlspecialchars($member['character_image']); ?>" 
                                         alt="Character" class="character-image">
                                <?php else: ?>
                                    <div class="no-image">🎮</div>
                                <?php endif; ?>
                            </div>
                            <div class="member-details">
                                <div class="detail-item">
                                    <span class="detail-label">ชื่อ-สกุล:</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?></span>
                                </div>
                                <div class="detail-item">
                                    <!-- เปลี่ยน "ระดับชั้น" → "ห้อง" -->
                                    <span class="detail-label">ระดับชั้น/ห้อง:</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($member['class_level']); ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">อายุ:</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($member['age']); ?> ปี</span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">เบอร์โทร:</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($member['phone']); ?></span>
                                </div>
                                <div class="detail-item">
                                    <!-- เปลี่ยน "สถานศึกษา" → "รหัสนักศึกษา" -->
                                    <span class="detail-label">รหัสนักเรียน/นักศึกษา:</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($member['school']); ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">ID ในเกม:</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($member['game_character']); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <!-- สมาชิกสำรอง -->
            <?php if (!empty($reserveMembers)): ?>
            <div class="form-section">
                <h3>🔄 สมาชิกสำรอง (<?php echo count($reserveMembers); ?>/2 คน)</h3>
                
                <?php foreach ($reserveMembers as $index => $member): ?>
                <div class="member-card reserve-member-card">
                    <h4>สมาชิกสำรองคนที่ <?php echo $index + 1; ?></h4>
                    <div class="member-info">
                        <div>
                            <?php if ($member['character_image']): ?>
                                <img src="uploads/characters/<?php echo htmlspecialchars($member['character_image']); ?>" 
                                     alt="Character" class="character-image">
                            <?php else: ?>
                                <div class="no-image">🎮</div>
                            <?php endif; ?>
                        </div>
                        <div class="member-details">
                            <div class="detail-item">
                                <span class="detail-label">ชื่อ-สกุล:</span>
                                <span class="detail-value"><?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?></span>
                            </div>
                            <div class="detail-item">
                                <!-- เปลี่ยน "ระดับชั้น" → "ห้อง" -->
                                <span class="detail-label">ระดับชั้น/ห้อง:</span>
                                <span class="detail-value"><?php echo htmlspecialchars($member['class_level']); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">อายุ:</span>
                                <span class="detail-value"><?php echo htmlspecialchars($member['age']); ?> ปี</span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">เบอร์โทร:</span>
                                <span class="detail-value"><?php echo htmlspecialchars($member['phone']); ?></span>
                            </div>
                            <div class="detail-item">
                                <!-- เปลี่ยน "สถานศึกษา" → "รหัสนักศึกษา" -->
                                <span class="detail-label">รหัสนักเรียน/นักศึกษา:</span>
                                <span class="detail-value"><?php echo htmlspecialchars($member['school']); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">ID ในเกม:</span>
                                <span class="detail-value"><?php echo htmlspecialchars($member['game_character']); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            
            <!-- อาจารย์ที่ปรึกษา -->
            <div class="form-section">
                <h3>👨‍🏫 โค้ช</h3>
                
                <?php if ($advisorData): ?>
                    <div class="advisor-card">
                        <div class="detail-item">
                            <span class="detail-label">ชื่อ-สกุล:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($advisorData['first_name'] . ' ' . $advisorData['last_name']); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">เบอร์โทร:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($advisorData['phone']); ?></span>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="advisor-card" style="border-left-color: #e74c3c; background: #f8d7da;">
                        <p style="color: #721c24; text-align: center; font-weight: 600;">❌ ยังไม่มีข้อมูลโค้ช</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
