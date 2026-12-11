<?php
/**
 * ClassMate - Non-destructive Database Migration Runner (PDO)
 * Applies classmate_migration.sql, seeds default login users cleanly,
 * and bridges existing `teachers` & `teacher_batches` into `staff` & `teacher_batch_assignments`.
 */

$pdo = new PDO('mysql:host=localhost;dbname=classmate_db;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
]);

$sql = file_get_contents(__DIR__ . '/classmate_migration.sql');
// Strip `--` single-line comments cleanly and split by semicolon
$lines = explode("\n", $sql);
$cleanLines = [];
foreach ($lines as $line) {
    $trimmed = ltrim($line);
    if (strpos($trimmed, '--') === 0) {
        continue;
    }
    $cleanLines[] = $line;
}
$cleanSql = implode("\n", $cleanLines);
$statements = array_filter(array_map('trim', explode(';', $cleanSql)));

foreach ($statements as $stmt) {
    if ($stmt === '' || stripos($stmt, 'USE ') === 0) {
        continue;
    }
    $pdo->exec($stmt);
}
echo "Schema statements executed successfully.\n";

// Seed default users cleanly using INSERT IGNORE (never overwrites existing users)
$seedUsers = [
    [
        'username'     => 'admin',
        'email'        => 'admin@classmate.edu',
        'password'     => 'Admin@123',
        'full_name'    => 'ClassMate Administrator',
        'role'         => 'Administrator',
        'teacher_code' => null,
    ],
    [
        'username'     => 'staff',
        'email'        => 'academic@classmate.edu',
        'password'     => 'Staff@123',
        'full_name'    => 'Academic Coordinator (Team A)',
        'role'         => 'Academic Staff',
        'teacher_code' => null,
    ],
    [
        'username'     => 'amit.shah',
        'email'        => 'amit.shah@classmate.edu',
        'password'     => 'Teacher@123',
        'full_name'    => 'Prof. Amit Shah',
        'role'         => 'Teacher',
        'teacher_code' => 'TCH-001',
    ],
];

$insUser = $pdo->prepare(
    "INSERT IGNORE INTO users (username, email, password_hash, full_name, role, teacher_code, status)
     VALUES (?, ?, ?, ?, ?, ?, 'Active')"
);
foreach ($seedUsers as $u) {
    $insUser->execute([
        $u['username'],
        $u['email'],
        password_hash($u['password'], PASSWORD_DEFAULT),
        $u['full_name'],
        $u['role'],
        $u['teacher_code'],
    ]);
}
echo "Users seeded cleanly.\n";

// Mirror existing `teachers` into `staff` without modifying `teachers`
$teachers = $pdo->query("SELECT * FROM teachers ORDER BY id ASC")->fetchAll();
$insStaff = $pdo->prepare(
    "INSERT IGNORE INTO staff (staff_code, full_name, role, designation, department, phone, email, subject, availability, teacher_code, status)
     VALUES (?, ?, 'Teacher', 'Senior Faculty', 'Academic Department', ?, ?, ?, ?, ?, ?)"
);
foreach ($teachers as $t) {
    $insStaff->execute([
        $t['teacher_code'],
        $t['teacher_name'],
        $t['contact'],
        $t['email'],
        $t['subject'],
        $t['availability'],
        $t['teacher_code'],
        $t['status'],
    ]);
}
echo "Staff mirrored cleanly (" . count($teachers) . " teacher records checked).\n";

// Bridge existing `teacher_batches` into `teacher_batch_assignments`
$tbRows = $pdo->query("SELECT * FROM teacher_batches ORDER BY id ASC")->fetchAll();
$insTba = $pdo->prepare(
    "INSERT IGNORE INTO teacher_batch_assignments (teacher_code, staff_code, batch_code, course_code, assigned_date, role_type, status, notes)
     VALUES (?, ?, ?, ?, CURDATE(), 'Primary', 'Active', ?)"
);
foreach ($tbRows as $tb) {
    $insTba->execute([
        $tb['teacher_code'],
        $tb['teacher_code'],
        $tb['batch_code'],
        $tb['course_code'],
        'Migrated from teacher_batches (' . $tb['batch_name'] . ')',
    ]);
}
echo "Teacher-batch assignments bridged (" . count($tbRows) . " rows checked).\n";

// Print summary table counts to verify nothing was lost
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_NUM);
echo "\n=== POST-MIGRATION TABLE COUNTS ===\n";
foreach ($tables as $t) {
    $cnt = $pdo->query("SELECT COUNT(*) FROM `{$t[0]}`")->fetchColumn();
    echo sprintf("%-28s : %d rows\n", $t[0], $cnt);
}
