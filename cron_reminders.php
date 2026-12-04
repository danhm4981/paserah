<?php
// cron_reminders.php — يرسل التذكيرات (إشعار + بريد) حتى لو كان الموقع مغلقاً.
// Windows (XAMPP): Task Scheduler كل دقيقة:
<<<<<<< HEAD
//   C:\xampp\php\php.exe C:\xampp\htdocs\cron_reminders.php
=======
//   C:\xampp\php\php.exe C:\xampp\htdocs\danah\GProject\paserah\cron_reminders.php
>>>>>>> 921d02e5300efa84e12b216ec6dd0a4eff10cf1f
// Linux: * * * * * php /path/to/paserah/cron_reminders.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/includes/notify.php';
$n = generate_due_reminders($pdo);
echo date('Y-m-d H:i:s') . " — reminders created: $n\n";
