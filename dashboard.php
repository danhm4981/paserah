<?php
date_default_timezone_set('Asia/Riyadh');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

// يجب أن يكون المستخدم مسجل دخول وحسابه مريض
if (!isset($_SESSION['user_id']) || ($_SESSION['account_type'] ?? '') !== 'patient') {
    header('Location: login.php');
    exit;
}

$patient_id = (int) $_SESSION['user_id'];
$today = date('Y-m-d');

// رسالة نتيجة قبول/رفض الطلب (تُخزَّن في الجلسة وتظهر مرة واحدة بعد التحويل)
$link_message = $_SESSION['link_message'] ?? '';
unset($_SESSION['link_message']);

$link_requests = [];
$total_meds = 0;
$doses = [];
$error = '';

try {
    // قبول أو رفض طلب ربط تابع
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['link_action'])) {
        $request_id = (int) ($_POST['request_id'] ?? 0);
        $action = $_POST['link_action'];

        if (in_array($action, ['active', 'rejected'], true)) {
            $stmt = $pdo->prepare("
                UPDATE patient_dependents
                SET status = ?
                WHERE id = ?
                  AND patient_user_id = ?
                  AND status = 'pending'
            ");
            $stmt->execute([$action, $request_id, $patient_id]);

            $_SESSION['link_message'] = $stmt->rowCount() > 0
                ? 'تم تحديث طلب الربط.'
                : 'تعذر تحديث الطلب.';
        }

        // تحويل بعد المعالجة حتى لا يُعاد إرسال النموذج عند تحديث الصفحة
        header('Location: dashboard.php');
        exit;
    }

    // طلبات الربط المعلقة
    $stmt = $pdo->prepare("
        SELECT pd.id, pd.relationship, u.username, u.email
        FROM patient_dependents pd
        JOIN users u ON u.user_id = pd.dependent_user_id
        WHERE pd.patient_user_id = ?
          AND pd.status = 'pending'
    ");
    $stmt->execute([$patient_id]);
    $link_requests = $stmt->fetchAll();

    // عدد أدويتي
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM medications WHERE user_id = ?");
    $stmt->execute([$patient_id]);
    $total_meds = (int) $stmt->fetchColumn();

    // جرعات اليوم
    $stmt = $pdo->prepare("
        SELECT ds.schedule_id, m.medication_name,
               ds.dose_amount, ds.dose_unit, ds.dosage_time, ds.status,
               ds.start_date, ds.end_date
        FROM dosage_schedules ds
        JOIN medications m ON ds.medication_id = m.medication_id
        WHERE m.user_id = ?
          AND ds.start_date <= ?
          AND (ds.end_date IS NULL
               OR CAST(ds.end_date AS CHAR) = '0000-00-00'
               OR ds.end_date >= ?)
        ORDER BY ds.dosage_time ASC
    ");
    $stmt->execute([$patient_id, $today, $today]);
    $doses = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = 'تعذر تحميل البيانات، حاول مرة أخرى.';
}

// الإحصائيات تُحسب من قائمة جرعات اليوم
$today_doses   = count($doses);
$taken_doses   = count(array_filter($doses, fn($d) => $d['status'] === 'taken'));
$pending_doses = $today_doses - $taken_doses;

include __DIR__ . '/includes/header.php';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>بصيرة - لوحة المريض</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">

    <style>
        .dashboard-layout {
            display: flex;
            flex-direction: row;
            justify-content: flex-start;
            align-items: flex-start;
            min-height: calc(100vh - 140px);
            width: 100%;
            max-width: 100%;
            margin: 0;
        }

        .welcome-header {
            margin-bottom: 25px;
        }
        .welcome-header h1 {
            font-size: 24px;
            color: var(--text-color);
        }
        .welcome-header p {
            color: var(--text-muted);
        }

        .section-title {
            font-size: 20px;
            color: var(--text-color);
            margin-bottom: 20px;
        }

        /* طلبات الربط */
        .requests-box {
            background: var(--white);
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 25px;
        }
        .requests-box h2 {
            color: var(--primary-color);
            margin-bottom: 15px;
        }
        .request-item {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }
        .request-actions {
            display: flex;
            gap: 10px;
            margin-top: 10px;
        }
        .request-actions button {
            color: white;
            padding: 9px 18px;
            border: 0;
            border-radius: 8px;
            cursor: pointer;
        }
        .btn-accept { background: var(--primary-color); }
        .btn-reject { background: #b42318; }

        /* الإحصائيات */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }
        .stat-card {
            background: var(--white);
            padding: 20px;
            border-radius: 15px;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03);
        }
        .stat-card h2 {
            color: var(--primary-color);
            font-size: 28px;
        }
        .stat-card p {
            color: var(--text-muted);
            font-size: 14px;
        }

        /* الجرعات */
        .doses-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        .dose-card {
            background: var(--white);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03);
        }
        .dose-card h3 {
            color: var(--text-color);
            margin-bottom: 10px;
        }
        .dose-info,
        .dose-time {
            color: var(--text-muted);
            font-size: 14px;
            margin-bottom: 5px;
        }

        .status-btn {
            width: 100%;
            padding: 10px;
            border-radius: 20px;
            cursor: pointer;
            margin-top: 15px;
            font-weight: 600;
        }
        .status-btn.taken {
            background-color: var(--primary-color);
            color: white;
            border: none;
        }
        .status-btn.pending {
            background-color: transparent;
            border: 1.5px solid var(--primary-color);
            color: var(--primary-color);
        }

        .empty-notice {
            background: var(--white);
            padding: 30px;
            border-radius: 15px;
            text-align: center;
            color: var(--text-muted);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03);
            grid-column: 1 / -1;
        }
    </style>
</head>
<body>
    <div class="dashboard-layout">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <main class="main-content">

            <div class="welcome-header">
                <h1>مرحبًا بك في بصيرة 👋</h1>
                <p>تابع أدويتك وجرعاتك بسهولة</p>
            </div>

            <section class="requests-box">
                <h2>طلبات ربط التابعين</h2>

                <?php if ($link_message): ?>
                    <p><?= htmlspecialchars($link_message, ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>

                <?php if (empty($link_requests)): ?>
                    <p>لا توجد طلبات ربط جديدة.</p>
                <?php else: ?>
                    <?php foreach ($link_requests as $request): ?>
                        <div class="request-item">
                            <p>التابع: <?= htmlspecialchars($request['username'], ENT_QUOTES, 'UTF-8') ?></p>
                            <p>البريد الإلكتروني: <?= htmlspecialchars($request['email'], ENT_QUOTES, 'UTF-8') ?></p>

                            <form method="POST" class="request-actions">
                                <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                                <button type="submit" name="link_action" value="active" class="btn-accept">قبول</button>
                                <button type="submit" name="link_action" value="rejected" class="btn-reject">رفض</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

            <section class="stats-grid">
                <div class="stat-card">
                    <h2><?= $total_meds ?></h2>
                    <p>عدد الأدوية</p>
                </div>
                <div class="stat-card">
                    <h2><?= $today_doses ?></h2>
                    <p>جرعات اليوم</p>
                </div>
                <div class="stat-card">
                    <h2><?= $taken_doses ?></h2>
                    <p>تم تناولها</p>
                </div>
                <div class="stat-card">
                    <h2><?= $pending_doses ?></h2>
                    <p>المتبقية</p>
                </div>
            </section>

            <section class="doses-section">
                <h2 class="section-title">جرعات اليوم</h2>

                <div class="doses-grid">
                    <?php if ($error): ?>
                        <div class="empty-notice">
                            <p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                    <?php elseif (!empty($doses)): ?>
                        <?php foreach ($doses as $row): ?>
                            <div class="dose-card">
                                <h3><?= htmlspecialchars($row['medication_name'], ENT_QUOTES, 'UTF-8') ?></h3>
                                <p class="dose-info">
                                    الجرعة: <?= htmlspecialchars($row['dose_amount'] . ' ' . $row['dose_unit'], ENT_QUOTES, 'UTF-8') ?>
                                </p>
                                <p class="dose-time">
                                    الوقت: <?= date('h:i A', strtotime($row['dosage_time'])) ?>
                                </p>
                                <p class="dose-info">
                                    من: <?= htmlspecialchars($row['start_date'], ENT_QUOTES, 'UTF-8') ?>
                                </p>
                                <p class="dose-info">
                                    إلى: <?= htmlspecialchars(
                                        (empty($row['end_date']) || $row['end_date'] === '0000-00-00') ? 'مفتوح' : $row['end_date'],
                                        ENT_QUOTES, 'UTF-8'
                                    ) ?>
                                </p>

                                <?php if ($row['status'] === 'taken'): ?>
                                    <button class="status-btn taken">تم تناول الجرعة</button>
                                <?php else: ?>
                                    <button class="status-btn pending">بانتظار الموعد</button>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-notice">
                            <p>لا توجد جرعات مجدولة لهذا اليوم.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

        </main>
    </div>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
