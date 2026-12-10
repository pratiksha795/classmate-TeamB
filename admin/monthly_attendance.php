<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 5]);
require_once __DIR__ . "/../config/database.php";

$month = isset($_GET['month']) && is_numeric($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$year = isset($_GET['year']) && is_numeric($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$staffFilter = isset($_GET['staff_id']) && is_numeric($_GET['staff_id']) ? (int)$_GET['staff_id'] : 0;

if ($month < 1 || $month > 12) $month = (int)date('m');
if ($year < 2020 || $year > 2035) $year = (int)date('Y');

$staff_list = mysqli_query($conn, "SELECT staff_id, staff_name FROM staff ORDER BY staff_name ASC");

$sql = "SELECT sa.attendance_id, s.staff_id, s.staff_name, s.staff_type, s.designation,
               sa.attendance_date, sa.attendance_status, sa.remarks
        FROM staff_attendance sa
        INNER JOIN staff s ON sa.staff_id = s.staff_id
        WHERE MONTH(sa.attendance_date) = ? AND YEAR(sa.attendance_date) = ?";
$params = [$month, $year];
$types = "ii";

if ($staffFilter > 0) {
    $sql .= " AND sa.staff_id = ?";
    $params[] = $staffFilter;
    $types .= "i";
}
$sql .= " ORDER BY sa.attendance_date DESC, s.staff_name ASC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$rows = [];
$summary = [];
while ($r = mysqli_fetch_assoc($result)) {
    $rows[] = $r;
    $sid = $r['staff_id'];
    if (!isset($summary[$sid])) {
        $summary[$sid] = ['staff_name' => $r['staff_name'], 'Present' => 0, 'Absent' => 0, 'Half Day' => 0, 'Leave' => 0];
    }
    $st = $r['attendance_status'];
    if (isset($summary[$sid][$st])) {
        $summary[$sid][$st]++;
    }
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $csv = [];
    foreach ($rows as $r) {
        $csv[] = [$r['attendance_id'], $r['staff_name'], $r['staff_type'], $r['attendance_date'], $r['attendance_status'], $r['remarks'] ?? ''];
    }
    output_csv("monthly_attendance_{$year}_{$month}.csv", ['ID', 'Staff Name', 'Category', 'Date', 'Status', 'Remarks'], $csv);
}

$pageTitle = "Monthly Attendance";
$pageSubtitle = "Month-wise staff attendance records and summary";
$activePage = "monthly_attendance";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card">
    <div class="card-header">
        <h3>Monthly Attendance (<?php echo e(date('F', mktime(0, 0, 0, $month, 1)) . ' ' . $year); ?>)</h3>
        <div class="btn-row no-print">
            <a href="attendance.php" class="btn btn-primary btn-sm">+ Mark Attendance</a>
            <a href="?<?php echo e(http_build_query(array_merge($_GET, ['export' => 'csv']))); ?>" class="btn btn-outline-sm">Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">Print</button>
        </div>
    </div>

    <form method="GET" class="filter-bar no-print">
        <div class="filter-item">
            <label for="month">Month</label>
            <select id="month" name="month">
                <?php for ($m = 1; $m <= 12; $m++) { ?>
                    <option value="<?php echo $m; ?>" <?php echo $month === $m ? 'selected' : ''; ?>>
                        <?php echo date('F', mktime(0, 0, 0, $m, 1)); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="filter-item">
            <label for="year">Year</label>
            <select id="year" name="year">
                <?php $cy = (int)date('Y'); for ($y = $cy - 2; $y <= $cy + 1; $y++) { ?>
                    <option value="<?php echo $y; ?>" <?php echo $year === $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                <?php } ?>
            </select>
        </div>
        <div class="filter-item">
            <label for="staff_id">Staff Member</label>
            <select id="staff_id" name="staff_id">
                <option value="">All Staff</option>
                <?php while ($st = mysqli_fetch_assoc($staff_list)) { ?>
                    <option value="<?php echo (int)$st['staff_id']; ?>" <?php echo $staffFilter === (int)$st['staff_id'] ? 'selected' : ''; ?>>
                        <?php echo e($st['staff_name']); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="monthly_attendance.php" class="btn btn-secondary">Current Month</a>
        </div>
    </form>

    <?php if (!empty($summary)) { ?>
        <h4 style="color:#123B3A;margin-top:6px;">Monthly Summary by Staff</h4>
        <div class="table-responsive" style="margin-bottom:22px;">
            <table>
                <thead>
                    <tr>
                        <th>Staff Name</th>
                        <th class="text-center">Present</th>
                        <th class="text-center">Half Day</th>
                        <th class="text-center">Leave</th>
                        <th class="text-center">Absent</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($summary as $sum) { ?>
                        <tr>
                            <td><strong><?php echo e($sum['staff_name']); ?></strong></td>
                            <td class="text-center"><span class="badge badge-success"><?php echo $sum['Present']; ?></span></td>
                            <td class="text-center"><span class="badge badge-warning"><?php echo $sum['Half Day']; ?></span></td>
                            <td class="text-center"><span class="badge badge-info"><?php echo $sum['Leave']; ?></span></td>
                            <td class="text-center"><span class="badge badge-danger"><?php echo $sum['Absent']; ?></span></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>

    <h4 style="color:#123B3A;">Detailed Attendance Log</h4>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Staff Name</th>
                    <th>Category</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0) { ?>
                    <?php foreach ($rows as $row) {
                        $badge = 'badge-success';
                        if ($row['attendance_status'] === 'Absent') $badge = 'badge-danger';
                        elseif ($row['attendance_status'] === 'Half Day') $badge = 'badge-warning';
                        elseif ($row['attendance_status'] === 'Leave') $badge = 'badge-info';
                    ?>
                        <tr>
                            <td><?php echo (int)$row['attendance_id']; ?></td>
                            <td><strong><?php echo e($row['staff_name']); ?></strong></td>
                            <td><?php echo e($row['staff_type']); ?></td>
                            <td><?php echo e($row['attendance_date']); ?></td>
                            <td><span class="badge <?php echo $badge; ?>"><?php echo e($row['attendance_status']); ?></span></td>
                            <td><?php echo e($row['remarks'] ?: '-'); ?></td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr><td colspan="6" class="text-center">No attendance records found for this month.</td></tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
