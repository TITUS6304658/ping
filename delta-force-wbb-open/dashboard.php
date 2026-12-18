<?php
// dashboard.php - หน้าแสดงข้อมูลทีมที่ลงทะเบียน
require_once 'config.php';

// ดึงข้อมูลทีมทั้งหมด
$teamsQuery = "
    SELECT t.*, 
           COUNT(tm.id) as member_count,
           COUNT(CASE WHEN tm.member_type = 'main' THEN 1 END) as main_members,
           COUNT(CASE WHEN tm.member_type = 'reserve' THEN 1 END) as reserve_members,
           ta.first_name as advisor_first_name,
           ta.last_name as advisor_last_name
    FROM dfm_ext_teams t 
    LEFT JOIN dfm_ext_team_members tm ON t.id = tm.team_id 
    LEFT JOIN dfm_ext_team_advisors ta ON t.id = ta.team_id
    GROUP BY t.id 
    ORDER BY t.created_at DESC
";

$teams = $pdo->query($teamsQuery)->fetchAll(PDO::FETCH_ASSOC);

// ดึงสถิติ
$statsQuery = "
    SELECT 
        COUNT(DISTINCT t.id) as total_teams,
        COUNT(tm.id) as total_members,
        COUNT(CASE WHEN tm.member_type = 'main' THEN 1 END) as main_members,
        COUNT(CASE WHEN tm.member_type = 'reserve' THEN 1 END) as reserve_members,
        COUNT(DISTINCT ta.id) as total_advisors
    FROM dfm_ext_teams t 
    LEFT JOIN dfm_ext_team_members tm ON t.id = tm.team_id 
    LEFT JOIN dfm_ext_team_advisors ta ON t.id = ta.team_id
";

$stats = $pdo->query($statsQuery)->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes, minimum-scale=0.5, maximum-scale=2.0">
    <title>Dashboard - WBB DFM โรงเรียนภายนอก</title>
    <link rel="stylesheet" href="styles.css">
    <style>
        .container {
            max-width: 100%;
            margin: 0;
            padding: 10px;
            box-sizing: border-box;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
            max-width: 800px;
            margin-left: auto;
            margin-right: auto;
        }
        
        .stat-card {
            background: #f8f9fa;
            color: #333;
            padding: 15px;
            border-radius: 6px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            border: 1px solid #dee2e6;
        }
        
        .stat-card:hover {
            background: #e9ecef;
        }
        
        .stat-number {
            font-size: 1.8em;
            font-weight: bold;
            display: block;
            margin-bottom: 5px;
        }
        
        .stat-label {
            font-size: 0.8em;
            opacity: 0.9;
        }
        
        .nav-buttons {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .back-btn, .admin-btn {
            display: inline-block;
            padding: 8px 15px;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            margin: 0 5px;
            transition: background 0.2s ease;
            font-size: 0.9em;
            font-weight: 500;
        }
        
        .back-btn {
            background: #6c757d;
        }
        
        .back-btn:hover {
            background: #5a6268;
        }
        
        .admin-btn {
            background: #dc3545;
        }
        
        .admin-btn:hover {
            background: #c82333;
        }
        
        .competition-info {
            text-align: center;
            margin: 20px auto;
            max-width: 500px;
        }
        
        .competition-image {
            max-width: 180px;
            width: 100%;
            height: auto;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            margin-bottom: 15px;
        }
        
        .password-box {
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid #4ecdc4;
            padding: 15px;
            margin-top: 10px;
        }
        
        .password-box h4 {
            color: #2c3e50;
            margin-bottom: 10px;
            font-size: 1em;
        }
        
        .password-display {
            background: #fff;
            color: #e74c3c;
            font-weight: bold;
            padding: 8px 15px;
            border-radius: 5px;
            border: 2px solid #e74c3c;
            display: inline-block;
            font-size: 1.1em;
            letter-spacing: 1px;
        }
        
        .password-note {
            font-size: 0.85em;
            color: #7f8c8d;
            margin-top: 8px;
        }
        
        .teams-section {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            margin-top: 25px;
        }
        
        .teams-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            font-size: 1.1em;
            table-layout: auto;
        }
        
        .teams-table th {
            background: #f8f9fa;
            color: #333;
            font-weight: 600;
            font-size: 0.9em;
            text-align: center;
            padding: 12px 6px;
            border-bottom: 1px solid #dee2e6;
            white-space: nowrap;
        }
        
        .teams-table th,
        .teams-table td {
            padding: 10px 6px;
            text-align: center;
            border-bottom: 1px solid #f1f1f1;
            vertical-align: middle;
            word-wrap: break-word;
            font-size: 1em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .col-no { width: 8%; }
        .col-logo { width: 8%; }
        .col-name { width: 16%; }
        .col-school { width: 16%; }
        .school-text { font-size: 0.8em; color: #1e3a8a; text-align: left; }
        .col-members { width: 15%; }
        .col-advisor { width: 18%; }
        .col-date { width: 15%; }
        .col-status { width: 8%; }
        .col-action { width: 8%; }
        
        .teams-table tr:nth-child(even) {
            background: #ffffff;
        }
        
        .teams-table tr:hover {
            background: #f5f5f5;
        }
        
        .team-logo {
            width: 30px;
            height: 30px;
            object-fit: cover;
            border-radius: 50%;
            display: block;
            margin: 0 auto;
        }
        
        .no-logo {
            width: 30px;
            height: 30px;
            background: #e9ecef;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1em;
            margin: 0 auto;
            color: #666;
        }
        
        .team-name {
            font-weight: bold;
            color: #2c3e50;
            font-size: 0.8em;
            text-align: left;
            padding-left: 6px;
        }
        
        .email-text {
            font-size: 0.7em;
            word-break: break-all;
            color: #555;
            text-align: left;
            padding-left: 4px;
        }
        
        .phone-text {
            font-size: 0.85em;
            color: #555;
        }
        
        .member-count {
            font-size: 0.7em;
        }
        
        .member-main {
            color: #27ae60;
            font-weight: bold;
        }
        
        .member-reserve {
            color: #f39c12;
        }
        
        .advisor-info {
            font-size: 0.8em;
        }
        
        .advisor-yes {
            color: #27ae60;
            font-weight: bold;
        }
        
        .advisor-no {
            color: #e74c3c;
            font-weight: bold;
        }
        
        .advisor-name {
            font-size: 0.75em;
            color: #666;
            margin-top: 2px;
        }
        
        .date-text {
            font-size: 0.8em;
        }
        
        .date-main {
            font-weight: bold;
            color: #2c3e50;
        }
        
        .date-time {
            font-size: 0.7em;
            color: #7f8c8d;
        }
        
        .status-complete {
            color: #27ae60;
            font-weight: bold;
            font-size: 0.8em;
        }
        
        .status-incomplete {
            color: #e74c3c;
            font-weight: bold;
            font-size: 0.8em;
        }
        
        .team-details-btn {
            padding: 5px 10px;
            background: #6c757d;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            font-size: 0.75em;
            transition: background 0.2s ease;
            display: inline-block;
        }
        
        .team-details-btn:hover {
            background: #5a6268;
        }
        
        .no-teams {
            text-align: center;
            color: #7f8c8d;
            font-style: italic;
            padding: 40px;
            font-size: 1.1em;
        }
        
        .order-number {
            font-weight: bold;
            background: #f8f9fa;
            color: #495057;
            width: 25px;
            height: 25px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto;
            font-size: 0.8em;
            border: 1px solid #dee2e6;
        }
        
        @media (max-width: 1200px) {
            .container {
                padding: 8px;
            }
        }
        
        @media (max-width: 768px) {
            .container {
                padding: 5px;
            }
            
            .teams-table {
                font-size: 0.65em;
            }
            
            .teams-table th,
            .teams-table td {
                padding: 4px 2px;
                font-size: 0.8em;
            }
            
            .teams-table th {
                font-size: 0.65em;
                padding: 6px 2px;
            }
            
            .team-name {
                font-size: 0.7em;
                max-width: 80px;
            }
            
            .email-text {
                font-size: 0.6em;
                max-width: 100px;
            }
            
            .member-count {
                font-size: 0.6em;
            }
            
            .advisor-info {
                font-size: 0.6em;
                max-width: 60px;
            }
            
            .advisor-name {
                font-size: 0.55em;
            }
            
            .date-text {
                font-size: 0.6em;
            }
            
            .team-details-btn {
                padding: 2px 4px;
                font-size: 0.55em;
            }
            
            .order-number {
                width: 18px;
                height: 18px;
                font-size: 0.6em;
            }
            
            .team-logo,
            .no-logo {
                width: 20px;
                height: 20px;
            }
            
            .no-logo {
                font-size: 0.7em;
            }
        }
        
        @media (max-width: 480px) {
            .teams-table {
                font-size: 0.6em;
            }
            
            .teams-table th,
            .teams-table td {
                padding: 3px 1px;
            }
            
            .team-name {
                max-width: 60px;
                font-size: 0.65em;
            }
            
            .email-text {
                max-width: 80px;
                font-size: 0.55em;
            }
            
            .advisor-info {
                max-width: 50px;
            }
        }
    </style>
    <link rel="stylesheet" href="theme-external.css">
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📊 Dashboard</h1>
            <p>Delta Force Mobile White Blue Blood Tournament (WBB | DFM Detonation)</p>
            <p>🏫 ประเภทโรงเรียนภายนอก</p>
            <p>สรุปข้อมูลทีมที่ลงทะเบียน</p>
        </div>
        
        <div class="form-container">
            <!-- ปุ่มนำทาง -->
            <div class="nav-buttons">
                <a href="index.php" class="back-btn">← กลับไปหน้าลงทะเบียน</a>
            </div>
            
            <!-- ข้อมูลการแข่งขันและรหัสผ่าน -->
            <div class="competition-info">
                <a href="https://line.me/ti/g2/rQOBHaVE4Y0PdbHp2G07e1dCcPvbxpmvq3jGQg?utm_source=invitation&amp;utm_medium=link_copy&amp;utm_campaign=default" target="_blank" rel="noopener">
                    <img src="img/line_openchat_qr.png" alt="QR Code LINE OpenChat WBB | DFM Detonation" class="competition-image">
                </a>
                <div class="password-box">
                    <h4>🔑 ข้อมูลการเข้าร่วมการแข่งขัน</h4>
                    <p>
                        LINE OpenChat: <strong>WBB | DFM Detonation</strong>
                    </p>
                    <p>
                        รหัสผ่านเข้า OpenChat: <span class="password-display">WBB26</span>
                    </p>
                    <p>
                        Discord: <strong>WBB | DFM Detonation</strong>
                    </p>
                    <p class="password-note">
                        สแกน QR Code หรือกดที่ QR Code เพื่อเข้ากลุ่ม LINE OpenChat
                    </p>
                </div>
            </div>
            
            <!-- ตารางข้อมูลทีม -->
            <div class="teams-section">
                <h3 style="margin-bottom: 20px; color: #2c3e50;">📋 รายชื่อทีมที่ลงทะเบียน</h3>
                
                <?php if (empty($teams)): ?>
                    <div class="no-teams">ยังไม่มีทีมลงทะเบียน</div>
                <?php else: ?>
                    <div style="overflow-x: auto; width: 100%;">
                        <table class="teams-table">
                            <thead>
                                <tr>
                                    <th class="col-no">ลำดับ</th>
                                    <th class="col-logo">โลโก้</th>
                                    <th class="col-name">ชื่อทีม</th>
                                    <th class="col-school">โรงเรียน</th>
                                    <th class="col-members">สมาชิก</th>
                                    <th class="col-advisor">โค้ช</th>
                                    <th class="col-date">วันที่ลงทะเบียน</th>
                                    <th class="col-status">สถานะ</th>
                                    <th class="col-action">จัดการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($teams as $index => $team): ?>
                                <tr>
                                    <td>
                                        <div class="order-number"><?php echo $index + 1; ?></div>
                                    </td>
                                    <td>
                                        <?php if ($team['team_logo']): ?>
                                            <img src="uploads/logos/<?php echo htmlspecialchars($team['team_logo']); ?>" 
                                                 alt="Logo" class="team-logo">
                                        <?php else: ?>
                                            <div class="no-logo">🏆</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="team-name"><?php echo htmlspecialchars($team['team_name']); ?></td>
                                    <td class="school-text"><?php echo htmlspecialchars($team['school_name'] ?? ''); ?></td>
                                    <td class="member-count">
                                        <!-- เปลี่ยน /4 เป็น /5 -->
                                        <div class="member-main">หลัก: <?php echo $team['main_members']; ?>/5</div>
                                        <div class="member-reserve">สำรอง: <?php echo $team['reserve_members']; ?>/2</div>
                                    </td>
                                    <td class="advisor-info">
                                        <?php if ($team['advisor_first_name']): ?>
                                            <div class="advisor-yes">✅ มี</div>
                                            <div class="advisor-name"><?php echo htmlspecialchars($team['advisor_first_name'] . ' ' . $team['advisor_last_name']); ?></div>
                                        <?php else: ?>
                                            <div class="advisor-no">❌ ไม่มี</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="date-text">
                                        <div class="date-main"><?php echo date('d/m/Y', strtotime($team['created_at'])); ?></div>
                                        <div class="date-time"><?php echo date('H:i', strtotime($team['created_at'])); ?></div>
                                    </td>
                                    <td>
                                        <?php if ($team['main_members'] == 5): ?>
                                            <span class="status-complete">✅ ครบ</span>
                                        <?php else: ?>
                                            <span class="status-incomplete">❌ ไม่ครบ</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="team_details.php?id=<?php echo $team['id']; ?>" class="team-details-btn">ดูรายละเอียด</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
