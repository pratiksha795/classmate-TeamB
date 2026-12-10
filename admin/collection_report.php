<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$from_date = trim($_GET['from_date'] ?? '');
$to_date = trim($_GET['to_date'] ?? '');
$course_id = isset($_GET['course_id']) && is_numeric($_GET['course_id']) ? (int)$_GET['course_id'] : 0;
$collection_type = trim($_GET['collection_type'] ?? '');
$date_error = ($from_date !== '' && $to_date !== '' && $from_date > $to_date);

$course_query = mysqli_query($conn, "SELECT course_id, course_name FROM courses ORDER BY course_name ASC");

$rows = [];
$total_collected = 0.0;

if (!$date_error) {
    $sql = "SELECT fc.receipt_number, s.student_name, c.course_name, fc.payment_date, fc.payment_mode, fc.payment_amount
            FROM fee_collections fc
            INNER JOIN students s ON fc.student_id = s.student_id
            INNER JOIN courses c ON s.course_id = c.course_id
            WHERE 1=1";
    $params = [];
    $types = "";

    if (is_valid_date($from_date)) {
        $sql .= " AND fc.payment_date >= ?";
        $params[] = $from_date;
        $types .= "s";
    }
    if (is_valid_date($to_date)) {
        $sql .= " AND fc.payment_date <= ?";
        $params[] = $to_date;
        $types .= "s";
    }
    if ($course_id > 0) {
        $sql .= " AND s.course_id = ?";
        $params[] = $course_id;
        $types .= "i";
    }
    if (in_array($collection_type, ['Cash', 'UPI', 'Bank Transfer', 'Cheque'], true)) {
        $sql .= " AND fc.payment_mode = ?";
        $params[] = $collection_type;
        $types .= "s";
    }

    $sql .= " ORDER BY fc.payment_date DESC, fc.fee_collection_id DESC";
    $stmt = mysqli_prepare($conn, $sql);
    if (!empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $rows[] = $r;
        $total_collected += (float)$r['payment_amount'];
    }
}

if (isset($_GET['export']) && $_GET['export'] === 'csv' && !$date_error) {
    $csv = [];
    foreach ($rows as $r) {
        $csv[] = [$r['receipt_number'], $r['student_name'], $r['course_name'], $r['payment_date'], $r['payment_mode'], $r['payment_amount']];
    }
    output_csv('collection_report.csv', ['Receipt No', 'Student Name', 'Course', 'Collection Date', 'Payment Mode', 'Amount'], $csv);
}

$pageTitle = "Collection Report";
$pageSubtitle = "Student fee collection summary with date, course and mode filters";
$activePage = "collection_report";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card">
    <div class="card-header">
        <h3>Fee Collection Report</h3>
        <div class="btn-row no-print">
            <a href="?<?php echo e(http_build_query(array_merge($_GET, ['export' => 'csv']))); ?>" class="btn btn-outline-sm">Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">Print Report</button>
        </div>
    </div>

    <?php if ($date_error) { ?>
        <div class="alert alert-error">To Date cannot be earlier than From Date.</div>
    <?php } ?>

    <form method="GET" class="filter-bar no-print">
        <div class="filter-item">
            <label for="from_date">From Date</label>
            <input type="date" id="from_date" name="from_date" value="<?php echo e($from_date); ?>">
        </div>
        <div class="filter-item">
            <label for="to_date">To Date</label>
            <input type="date" id="to_date" name="to_date" value="<?php echo e($to_date); ?>">
        </div>
        <div class="filter-item">
            <label for="course_id">Course</label>
            <select id="course_id" name="course_id">
                <option value="">All Courses</option>
                <?php while ($c = mysqli_fetch_assoc($course_query)) { ?>
                    <option value="<?php echo (int)$c['course_id']; ?>" <?php echo $course_id === (int)$c['course_id'] ? 'selected' : ''; ?>>
                        <?php echo e($c['course_name']); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="filter-item">
            <label for="collection_type">Payment Mode</label>
            <select id="collection_type" name="collection_type">
                <option value="">All Modes</option>
                <?php foreach (['Cash', 'UPI', 'Bank Transfer', 'Cheque'] as $m) { ?>
                    <option value="<?php echo $m; ?>" <?php echo $collection_type === $m ? 'selected' : ''; ?>><?php echo $m; ?></option>
                <?php } ?>
            </select>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-primary">Generate Report</button>
            <a href="collection_report.php" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Receipt No</th>
                    <th>Student Name</th>
                    <th>Course</th>
                    <th>Collection Date</th>
                    <th>Payment Mode</th>
                    <th class="text-right">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0) { ?>
                    <?php foreach ($rows as $row) { ?>
                        <tr>
                            <td><strong><?php echo e($row['receipt_number']); ?></strong></td>
                            <td><?php echo e($row['student_name']); ?></td>
                            <td><?php echo e($row['course_name']); ?></td>
                            <td><?php echo e($row['payment_date']); ?></td>
                            <td><span class="badge badge-info"><?php echo e($row['payment_mode']); ?></span></td>
                            <td class="text-right"><strong>&#8377;<?php echo number_format((float)$row['payment_amount'], 2); ?></strong></td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr><td colspan="6" class="text-center">No collection records found.</td></tr>
                <?php } ?>
            </tbody>
        </table>
    </div>

    <div class="summary-strip">
        <span>Total Receipts: <?php echo count($rows); ?></span>
        <span>Total Collection: &#8377;<?php echo number_format($total_collected, 2); ?></span>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
