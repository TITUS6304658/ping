<?php
// admin.php - หน้าแอดมิน (Export CSV: 1 แถว = 1 ทีม และแยกคอลัมน์สมาชิกเป็นคนละคอลัมน์)
// PHP 7/8 compatible

session_start();
require_once 'config.php';

// ---------- ฟังก์ชันเล็ก ๆ ----------
function csv_safe($v) {
    $v = (string)$v;
    // ป้องกัน CSV/Excel formula injection
    if (preg_match('/^[=\+\-@]/', $v)) {
        $v = "'".$v;
    }
    return $v;
}

// ---------- Logout ----------
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: admin.php');
    exit;
}

// ---------- Login ----------
if (!isset($_SESSION['admin_logged_in'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_password']) && $_POST['admin_password'] === 'admin123') {
        $_SESSION['admin_logged_in'] = true;
    } else {
        // ฟอร์มล็อกอินอย่างง่าย
        ?>
        <!DOCTYPE html>
        <html lang="th">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Admin Login</title>
            <link rel="stylesheet" href="styles.css">
            <link rel="stylesheet" href="theme-external.css">
</head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>🔐 Admin Login</h1>
                    <p>กรุณาใส่รหัสผ่านเพื่อเข้าสู่ระบบแอดมิน</p>
                </div>
                <div class="form-container">
                    <?php if (!empty($_POST) && (empty($_POST['admin_password']) || $_POST['admin_password'] !== 'admin123')): ?>
                        <div class="alert alert-error">รหัสผ่านไม่ถูกต้อง</div>
                    <?php endif; ?>
                    
                    <form method="POST" style="max-width: 400px; margin: 0 auto;">
                        <div class="form-group">
                            <label>รหัสผ่านแอดมิน:</label>
                            <input type="password" name="admin_password" required>
                        </div>
                        <div style="text-align: center;">
                            <button type="submit" class="submit-btn">🔓 เข้าสู่ระบบ</button>
                        </div>
                    </form>
                    
                    <div style="text-align: center; margin-top: 20px;">
                        <a href="index.php" class="back-btn">← กลับหน้าแรก</a>
                    </div>
                </div>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}

// ---------- Export CSV (Excel เปิดได้) ----------
if (isset($_GET['export']) && $_GET['export'] == '1') {
    // ดึงรายชื่อทีม + นับสมาชิกหลัก/สำรอง + ที่ปรึกษา
    $exportQuery = "
        SELECT t.*, 
               COUNT(tm.id) AS member_count,
               COUNT(CASE WHEN tm.member_type = 'main' THEN 1 END) AS main_members,
               COUNT(CASE WHEN tm.member_type = 'reserve' THEN 1 END) AS reserve_members,
               ta.first_name AS advisor_first_name,
               ta.last_name  AS advisor_last_name
        FROM dfm_ext_teams t 
        LEFT JOIN dfm_ext_team_members tm ON t.id = tm.team_id 
        LEFT JOIN dfm_ext_team_advisors ta ON t.id = ta.team_id
        GROUP BY t.id 
        ORDER BY t.created_at DESC
    ";
    $teams = $pdo->query($exportQuery)->fetchAll(PDO::FETCH_ASSOC);

    // ดึงสมาชิกของทุกทีมในครั้งเดียว (จัดเรียง member_type -> id)
    $membersByTeam = [];
    if (!empty($teams)) {
        $teamIds = array_column($teams, 'id');
        $ph = implode(',', array_fill(0, count($teamIds), '?'));
        $sqlMembers = "
            SELECT team_id, member_type, first_name, last_name, class_level, age, phone, school, game_character, character_image, id
            FROM dfm_ext_team_members
            WHERE team_id IN ($ph)
            ORDER BY member_type, id
        ";
        $st = $pdo->prepare($sqlMembers);
        $st->execute($teamIds);
        $allMembers = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($allMembers as $m) {
            $tid = $m['team_id'];
            if (!isset($membersByTeam[$tid])) $membersByTeam[$tid] = ['main'=>[], 'reserve'=>[]];
            $membersByTeam[$tid][$m['member_type']][] = $m;
        }
    }

    // helper: แปลงสมาชิก “1 คน” เป็น array 7 ช่อง (ชื่อ-สกุล, ห้อง, อายุ, โทร, รหัสนักศึกษา, ชื่อตัวละคร, รูปภาพ)
    $person7 = function($m) {
        if (!$m) return ['', '', '', '', '', '', ''];
        $fullName = trim(($m['first_name'] ?? '').' '.($m['last_name'] ?? ''));
        $class    = (string)($m['class_level'] ?? '');
        $age      = (string)($m['age'] ?? '');
        $phone    = (string)($m['phone'] ?? '');
        $school   = (string)($m['school'] ?? ''); // ใช้เก็บ "รหัสนักศึกษา"
        $char     = (string)($m['game_character'] ?? '');
        $img      = !empty($m['character_image']) ? ('uploads/characters/'.$m['character_image']) : '';
        return [
            csv_safe($fullName),
            csv_safe($class),
            csv_safe($age),
            csv_safe($phone),
            csv_safe($school),
            csv_safe($char),
            csv_safe($img),
        ];
    };

    $filename = 'teams_'.date('Ymd_His').'.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Pragma: no-cache');
    header('Expires: 0');

    // BOM เพื่อให้ Excel อ่านภาษาไทยถูก
    echo "\xEF\xBB\xBF";

    $out = fopen('php://output', 'w');

    // ===== หัวคอลัมน์ =====
    $header = [
        'ID ทีม',
        'ชื่อทีม',
        'ชื่อโรงเรียน',
        'อาจารย์ผู้คุมทีม',
        'เบอร์โทรอาจารย์',
        'อีเมล',
        'เบอร์โทร',
        'โลโก้ทีม(ไฟล์)',
    ];

    // สร้างหัวคอลัมน์สำหรับสมาชิกหลัก 1-5 (คนละ 7 คอลัมน์)
    for ($i = 1; $i <= 5; $i++) {
        $header[] = "สมาชิกหลัก{$i} - ชื่อ-สกุล";
        $header[] = "สมาชิกหลัก{$i} - ระดับชั้น/ห้อง";
        $header[] = "สมาชิกหลัก{$i} - อายุ";
        $header[] = "สมาชิกหลัก{$i} - โทร";
        $header[] = "สมาชิกหลัก{$i} - รหัสนักเรียน/นักศึกษา";
        $header[] = "สมาชิกหลัก{$i} - ชื่อตัวละคร";
        $header[] = "สมาชิกหลัก{$i} - รูปภาพ";
    }

    // สำรอง 1-2
    for ($i = 1; $i <= 2; $i++) {
        $header[] = "สมาชิกสำรอง{$i} - ชื่อ-สกุล";
        $header[] = "สมาชิกสำรอง{$i} - ระดับชั้น/ห้อง";
        $header[] = "สมาชิกสำรอง{$i} - อายุ";
        $header[] = "สมาชิกสำรอง{$i} - โทร";
        $header[] = "สมาชิกสำรอง{$i} - รหัสนักเรียน/นักศึกษา";
        $header[] = "สมาชิกสำรอง{$i} - ชื่อตัวละคร";
        $header[] = "สมาชิกสำรอง{$i} - รูปภาพ";
    }

    // ที่ปรึกษา + สถานะ + วันที่
    $header[] = 'ที่ปรึกษา (ชื่อ-สกุล)';
    $header[] = 'สถานะครบ?';
    $header[] = 'วันที่ลงทะเบียน (d/m/Y H:i)';

    fputcsv($out, $header);

    // ===== เติมข้อมูลทีละทีม =====
    foreach ($teams as $r) {
        $tid = $r['id'];
        $main    = $membersByTeam[$tid]['main']    ?? [];
        $reserve = $membersByTeam[$tid]['reserve'] ?? [];

        // map index ให้ตรงกับ “คนที่ 1..5 / สำรอง 1..2”
        $main1 = isset($main[0]) ? $main[0] : null;
        $main2 = isset($main[1]) ? $main[1] : null;
        $main3 = isset($main[2]) ? $main[2] : null;
        $main4 = isset($main[3]) ? $main[3] : null;
        $main5 = isset($main[4]) ? $main[4] : null;
        $res1  = isset($reserve[0]) ? $reserve[0] : null;
        $res2  = isset($reserve[1]) ? $reserve[1] : null;

        $teamLogoPath = !empty($r['team_logo']) ? ('uploads/logos/'.$r['team_logo']) : '';
        $advisor = !empty($r['advisor_first_name']) ? ($r['advisor_first_name'].' '.$r['advisor_last_name']) : '';

        // สถานะครบ: มีสมาชิกหลักครบ 5 คน (ไม่บังคับต้องมีที่ปรึกษา เหมือน dashboard)
        $status = ((int)$r['main_members'] === 5) ? 'ครบ' : 'ไม่ครบ';

        $row = [
            $r['id'],
            csv_safe($r['team_name']),
            csv_safe($r['school_name'] ?? ''),
            csv_safe(trim(($r['teacher_first_name'] ?? '').' '.($r['teacher_last_name'] ?? ''))),
            csv_safe($r['teacher_phone'] ?? ''),
            csv_safe($r['email']),
            csv_safe($r['phone']),
            csv_safe($teamLogoPath),
        ];

        // เติมสมาชิกหลัก 1-5
        foreach ([$main1, $main2, $main3, $main4, $main5] as $m) {
            $row = array_merge($row, $person7($m));
        }
        // เติมสำรอง 1-2
        foreach ([$res1, $res2] as $m) {
            $row = array_merge($row, $person7($m));
        }

        // ที่ปรึกษา, สถานะ, วันที่
        $row[] = csv_safe($advisor);
        $row[] = $status;
        $row[] = date('d/m/Y H:i', strtotime($r['created_at']));

        fputcsv($out, $row);
    }

    fclose($out);
    exit;
}

// ---------- ลบทีม ----------
$message = '';
if (isset($_GET['delete_team']) && $_GET['delete_team'] !== '') {
    $teamId = (int)$_GET['delete_team'];
    try {
        $pdo->beginTransaction();

        // ลบโลโก้ทีม
        $stmt = $pdo->prepare("SELECT team_logo FROM dfm_ext_teams WHERE id = ?");
        $stmt->execute([$teamId]);
        $teamRow = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($teamRow && !empty($teamRow['team_logo'])) {
            $p = "uploads/logos/".$teamRow['team_logo'];
            if (is_file($p)) @unlink($p);
        }

        // ลบรูปตัวละครทั้งหมดของทีม
        $stmt = $pdo->prepare("SELECT character_image FROM dfm_ext_team_members WHERE team_id = ?");
        $stmt->execute([$teamId]);
        $memImgs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($memImgs as $mi) {
            if (!empty($mi['character_image'])) {
                $p = "uploads/characters/".$mi['character_image'];
                if (is_file($p)) @unlink($p);
            }
        }

        // ลบสมาชิกและโค้ชของทีม (ไม่พึ่ง FOREIGN KEY)
        $pdo->prepare("DELETE FROM dfm_ext_team_members WHERE team_id = ?")->execute([$teamId]);
        $pdo->prepare("DELETE FROM dfm_ext_team_advisors WHERE team_id = ?")->execute([$teamId]);

        // ลบทีม
        $stmt = $pdo->prepare("DELETE FROM dfm_ext_teams WHERE id = ?");
        $stmt->execute([$teamId]);

        $pdo->commit();
        $message = '<div class="alert alert-success">ลบทีมเรียบร้อยแล้ว</div>';
    } catch (Exception $e) {
        $pdo->rollback();
        $message = '<div class="alert alert-error">เกิดข้อผิดพลาด: '.htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8').'</div>';
    }
}

// ---------- ดึงข้อมูลสำหรับหน้า ----------
$teamsQuery = "
    SELECT t.*, 
           COUNT(tm.id) AS member_count,
           COUNT(CASE WHEN tm.member_type = 'main' THEN 1 END) AS main_members,
           COUNT(CASE WHEN tm.member_type = 'reserve' THEN 1 END) AS reserve_members,
           ta.first_name AS advisor_first_name,
           ta.last_name  AS advisor_last_name
    FROM dfm_ext_teams t 
    LEFT JOIN dfm_ext_team_members tm ON t.id = tm.team_id 
    LEFT JOIN dfm_ext_team_advisors ta ON t.id = ta.team_id
    GROUP BY t.id 
    ORDER BY t.created_at DESC
";
$teams = $pdo->query($teamsQuery)->fetchAll(PDO::FETCH_ASSOC);

// สถิติ
$statsQuery = "
    SELECT 
        COUNT(DISTINCT t.id) AS total_teams,
        COUNT(tm.id)         AS total_members,
        COUNT(CASE WHEN tm.member_type = 'main' THEN 1 END)    AS main_members,
        COUNT(CASE WHEN tm.member_type = 'reserve' THEN 1 END) AS reserve_members,
        COUNT(DISTINCT ta.id) AS total_advisors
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - WBB DFM โรงเรียนภายนอก</title>
    <link rel="stylesheet" href="styles.css">
    <style>
        .admin-header { background: linear-gradient(45deg, #e74c3c, #c0392b); color: white; padding: 20px; text-align: center; }
        .admin-actions { background: #ecf0f1; padding: 15px; border-radius: 10px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .logout-btn { background: #e74c3c; color: white; padding: 8px 15px; text-decoration: none; border-radius: 5px; font-size: 0.9em; }
        .delete-btn { background: #e74c3c; color: white; padding: 5px 10px; text-decoration: none; border-radius: 3px; font-size: 0.8em; margin-left: 5px; }
        .delete-btn:hover { background: #c0392b; }
        .admin-table { font-size: 0.9em; }
        .admin-table td { padding: 10px 8px; }
        .stats-admin { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .stat-card-admin { background: #34495e; color: white; padding: 15px; border-radius: 8px; text-align: center; }
        .confirm-delete { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 10px; border-radius: 5px; margin: 10px 0; }
        .team-details-btn { padding: 5px 10px; background: #6c757d; color: #fff; text-decoration: none; border-radius: 4px; font-size: 0.75em; }
        .team-details-btn:hover { background: #5a6268; }
    </style>
    <link rel="stylesheet" href="theme-external.css">
</head>
<body>
    <div class="container">
        <div class="admin-header">
            <h1>⚙️ Admin Panel</h1>
            <p>จัดการข้อมูลทีมแข่งขัน Delta Force Mobile WBB — ประเภทโรงเรียนภายนอก</p>
        </div>

        <div class="form-container">
            <?php echo $message; ?>

            <div class="admin-actions">
                <div><span style="font-weight: bold;">👋 สวัสดี Admin</span></div>
                <div>
                    <a href="admin.php?export=1" class="dashboard-btn" style="margin-right:10px;">⬇️ Export Excel (CSV)</a>
                    <a href="dashboard.php" class="dashboard-btn" style="margin-right:10px;">📊 Dashboard ทั่วไป</a>
                    <a href="index.php" class="dashboard-btn" style="margin-right:10px;">🏠 หน้าแรก</a>
                    <a href="?logout=1" class="logout-btn">🚪 ออกจากระบบ</a>
                </div>
            </div>

            <div class="stats-admin">
                <div class="stat-card-admin"><div style="font-size:2em;font-weight:bold;"><?php echo (int)$stats['total_teams']; ?></div><div>ทีมทั้งหมด</div></div>
                <div class="stat-card-admin"><div style="font-size:2em;font-weight:bold;"><?php echo (int)$stats['main_members']; ?></div><div>สมาชิกหลัก</div></div>
                <div class="stat-card-admin"><div style="font-size:2em;font-weight:bold;"><?php echo (int)$stats['reserve_members']; ?></div><div>สมาชิกสำรอง</div></div>
                <div class="stat-card-admin"><div style="font-size:2em;font-weight:bold;"><?php echo (int)$stats['total_advisors']; ?></div><div>โค้ด</div></div>
            </div>

            <div class="form-section">
                <h3>🗂️ จัดการข้อมูลทีม</h3>

                <?php
                if (empty($teams)): ?>
                    <p style="text-align:center;color:#7f8c8d;font-style:italic;">ยังไม่มีทีมลงทะเบียน</p>
                <?php else: ?>
                    <div class="confirm-delete"><strong>⚠️ คำเตือน:</strong> การลบจะไม่สามารถกู้คืนได้ และจะลบไฟล์รูปภาพที่เกี่ยวข้องด้วย</div>

                    <table class="teams-table admin-table">
                        <thead>
                            <tr>
                                <th>ลำดับ</th>
                                <th>โลโก้</th>
                                <th>ชื่อทีม</th>
                                <th>โรงเรียน</th>
                                <th>อาจารย์ผู้คุมทีม</th>
                                <th>อีเมล</th>
                                <th>เบอร์โทร</th>
                                <th>สมาชิกหลัก</th>
                                <th>สมาชิกสำรอง</th>
                                <th>โค้ด</th>
                                <th>วันที่ลงทะเบียน</th>
                                <th>การจัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($teams as $index => $team): ?>
                            <tr>
                                <td><strong><?php echo $index + 1; ?></strong></td>
                                <td>
                                    <?php if (!empty($team['team_logo'])): ?>
                                        <img src="<?php echo 'uploads/logos/'.htmlspecialchars($team['team_logo'], ENT_QUOTES, 'UTF-8'); ?>" alt="Logo" style="width:40px;height:40px;object-fit:cover;border-radius:50%;">
                                    <?php else: ?>
                                        🏆
                                    <?php endif; ?>
                                </td>
                                <td><strong><?php echo htmlspecialchars($team['team_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                <td><?php echo htmlspecialchars($team['school_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars(trim(($team['teacher_first_name'] ?? '').' '.($team['teacher_last_name'] ?? '')), ENT_QUOTES, 'UTF-8'); ?><br><small><?php echo htmlspecialchars($team['teacher_phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?></small></td>
                                <td><?php echo htmlspecialchars($team['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($team['phone'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td style="text-align:center;">
                                    <span style="color: <?php echo ((int)$team['main_members'] === 5) ? '#27ae60' : '#e74c3c'; ?>">
                                        <?php echo (int)$team['main_members']; ?>/5
                                    </span>
                                </td>
                                <td style="text-align:center;"><?php echo (int)$team['reserve_members']; ?>/2</td>
                                <td>
                                    <?php if (!empty($team['advisor_first_name'])): ?>
                                        <?php echo htmlspecialchars($team['advisor_first_name'].' '.$team['advisor_last_name'], ENT_QUOTES, 'UTF-8'); ?>
                                    <?php else: ?>
                                        <span style="color:#e74c3c;">ไม่มี</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('d/m/Y H:i', strtotime($team['created_at'])); ?></td>
                                <td>
                                    <a href="<?php echo 'team_details.php?id='.(int)$team['id']; ?>" class="team-details-btn" style="font-size:0.8em;">👁️ ดู</a>
                                    <?php
                                        $confirmMsg = 'คุณแน่ใจหรือไม่ที่จะลบทีม '.$team['team_name']."?\n\nการลบจะไม่สามารถกู้คืนได้!";
                                        $confirmJson = json_encode($confirmMsg, JSON_UNESCAPED_UNICODE);
                                    ?>
                                    <a href="<?php echo 'admin.php?delete_team='.(int)$team['id']; ?>"
                                       class="delete-btn"
                                       onclick="return confirm(<?php echo $confirmJson; ?>);">
                                        🗑️ ลบ
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
