<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$courseFilter = isset($_GET['course_id']) && is_numeric($_GET['course_id']) ? (int)$_GET['course_id'] : 0;
$statusFilter = trim($_GET['status'] ?? '');
$search = trim($_GET['search'] ?? '');

$coursesRes = mysqli_query($conn, "SELECT course_id, course_name FROM courses ORDER BY course_name ASC");

$sql = "SELECT s.student_id, s.student_code, s.student_name, s.mobile_number,
               c.course_id, c.course_name,
               COALESCE(fs.total_fees, c.fees, 0) AS total_fees,
               COALESCE(paid.total_paid, 0) AS paid_amount,
               GREATEST(0, COALESCE(fs.total_fees, c.fees, 0) - COALESCE(paid.total_paid, 0)) AS pending_amount
        FROM students s
        INNER JOIN courses c ON s.course_id = c.course_id
        LEFT JOIN (
            SELECT course_id, MAX(fee_structure_id) AS latest_id
            FROM fee_structures
            GROUP BY course_id
        ) fs_latest ON fs_latest.course_id = c.course_id
        LEFT JOIN fee_structures fs ON fs.fee_structure_id = fs_latest.latest_id
        LEFT JOIN (
            SELECT student_id, SUM(payment_amount) AS total_paid
            FROM fee_collections
            GROUP BY student_id
        ) paid ON paid.student_id = s.student_id
        WHERE 1=1";

$params = [];
$types = "";

if ($courseFilter > 0) {
    $sql .= " AND c.course_id = ?";
    $params[] = $courseFilter;
    $types .= "i";
}
if ($search !== '') {
    $sql .= " AND (s.student_name LIKE ? OR s.student_code LIKE ? OR s.mobile_number LIKE ?)";
    $like = "%" . $search . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "sss";
}
$sql .= " ORDER BY pending_amount DESC, s.student_name ASC";

$stmt = mysqli_prepare($conn, $sql);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

$rows = [];
$totalPendingSum = 0.0;
while ($r = mysqli_fetch_assoc($res)) {
    $pending = (float)$r['pending_amount'];
    $paid = (float)$r['paid_amount'];
    $status = $pending <= 0 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid');
    if ($statusFilter !== '' && $status !== $statusFilter) {
        continue;
    }
    $r['fee_status'] = $status;
    $rows[] = $r;
    $totalPendingSum += $pending;
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $csv = [];
    foreach ($rows as $r) {
        $csv[] = [
            $r['student_code'],
            $r['student_name'],
            $r['mobile_number'],
            $r['course_name'],
            $r['total_fees'],
            $r['paid_amount'],
            $r['pending_amount'],
            $r['fee_status']
        ];
    }
    output_csv('pending_fees.csv', ['Student Code', 'Student Name', 'Mobile', 'Course', 'Total Fees', 'Paid Amount', 'Pending Amount', 'Status'], $csv);
}

$pageTitle = "Pending Fees List";
$pageSubtitle = "Track student fee balances, partial payments and dues";
$activePage = "pending_fees";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card">
    <div class="card-header">
        <h3>Student Pending Fees</h3>
        <div class="btn-row no-print">
            <a href="dues_followup.php" class="btn btn-primary btn-sm">Dues Follow-up</a>
            <a href="?<?php echo e(http_build_query(array_merge($_GET, ['export' => 'csv']))); ?>" class="btn btn-outline-sm">Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">Print</button>
        </div>
    </div>

    <form method="GET" class="filter-bar no-print">
        <div class="filter-item">
            <label for="search">Search Student</label>
            <input type="text" id="search" name="search" value="<?php echo e($search); ?>" placeholder="Name, code or mobile...">
        </div>
        <div class="filter-item">
            <label for="course_id">Course</label>
            <select id="course_id" name="course_id">
                <option value="">All Courses</option>
                <?php while ($c = mysqli_fetch_assoc($coursesRes)) { ?>
                    <option value="<?php echo (int)$c['course_id']; ?>" <?php echo $courseFilter === (int)$c['course_id'] ? 'selected' : ''; ?>>
                        <?php echo e($c['course_name']); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="filter-item">
            <label for="status">Fee Status</label>
            <select id="status" name="status">
                <option value="">All Status</option>
                <option value="Unpaid" <?php echo $statusFilter === 'Unpaid' ? 'selected' : ''; ?>>Unpaid</option>
                <option value="Partial" <?php echo $statusFilter === 'Partial' ? 'selected' : ''; ?>>Partial</option>
                <option value="Paid" <?php echo $statusFilter === 'Paid' ? 'selected' : ''; ?>>Paid</option>
            </select>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="pending_fees.php" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Student Name</th>
                    <th>Course</th>
                    <th class="text-right">Total Fees</th>
                    <th class="text-right">Paid Amount</th>
                    <th class="text-right">Pending Amount</th>
                    <th>Status</th>
                    <th class="no-print">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0) { ?>
                    <?php foreach ($rows as $row) {
                        $badge = $row['fee_status'] === 'Paid' ? 'badge-success' : ($row['fee_status'] === 'Partial' ? 'badge-warning' : 'badge-danger');
                    ?>
                        <tr>
                            <td><?php echo e($row['student_code']); ?></td>
                            <td>
                                <strong><?php echo e($row['student_name']); ?></strong><br>
                                <small style="color:#6b7b7a;"><?php echo e($row['mobile_number'] ?: '-'); ?></small>
                            </td>
                            <td><?php echo e($row['course_name']); ?></td>
                            <td class="text-right">&#8377;<?php echo number_format((float)$row['total_fees'], 2); ?></td>
                            <td class="text-right">&#8377;<?php echo number_format((float)$row['paid_amount'], 2); ?></td>
                            <td class="text-right">
                                <strong style="color:<?php echo (float)$row['pending_amount'] > 0 ? '#b91c1c' : '#0F9D91'; ?>;">
                                    &#8377;<?php echo number_format((float)$row['pending_amount'], 2); ?>
                                </strong>
                            </td>
                            <td><span class="badge <?php echo $badge; ?>"><?php echo e($row['fee_status']); ?></span></td>
                            <td class="no-print">
                                <?php if ((float)$row['pending_amount'] > 0) { ?>
                                    <div class="btn-row">
                                        <a href="fee_collection.php?student_id=<?php echo (int)$row['student_id']; ?>" class="btn btn-primary btn-sm">Collect</a>
                                        <a href="dues_followup.php?student_id=<?php echo (int)$row['student_id']; ?>" class="btn btn-outline-sm">Follow-up</a>
                                    </div>
                                <?php } else { ?>
                                    <span class="badge badge-success">Cleared</span>
                                <?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr><td colspan="8" class="text-center">No student fee records found.</td></tr>
                <?php } ?>
            </tbody>
        </table>
    </div>

    <div class="summary-strip">
        <span>Total Records: <?php echo count($rows); ?></span>
        <span>Total Pending Balance: &#8377;<?php echo number_format($totalPendingSum, 2); ?></span>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
