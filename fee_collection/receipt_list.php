<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$search = trim($_GET['search'] ?? '');
$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');
$modeFilter = trim($_GET['payment_mode'] ?? '');

$sql = "SELECT fc.receipt_number, fc.payment_amount, fc.payment_date, fc.payment_mode, fc.transaction_reference,
               s.student_name, s.student_code,
               c.course_name,
               fi.installment_name
        FROM fee_collections fc
        INNER JOIN students s ON fc.student_id = s.student_id
        INNER JOIN courses c ON s.course_id = c.course_id
        INNER JOIN fee_installments fi ON fc.installment_id = fi.installment_id
        WHERE 1=1";
$params = [];
$types = "";

if ($search !== '') {
    $sql .= " AND (fc.receipt_number LIKE ? OR s.student_name LIKE ? OR s.student_code LIKE ?)";
    $like = "%" . $search . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "sss";
}
if (is_valid_date($fromDate)) {
    $sql .= " AND fc.payment_date >= ?";
    $params[] = $fromDate;
    $types .= "s";
}
if (is_valid_date($toDate)) {
    $sql .= " AND fc.payment_date <= ?";
    $params[] = $toDate;
    $types .= "s";
}
if (in_array($modeFilter, ['Cash', 'UPI', 'Bank Transfer', 'Cheque'], true)) {
    $sql .= " AND fc.payment_mode = ?";
    $params[] = $modeFilter;
    $types .= "s";
}

$sql .= " ORDER BY fc.fee_collection_id DESC";
$stmt = mysqli_prepare($conn, $sql);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

$rows = [];
$totalAmount = 0.0;
while ($r = mysqli_fetch_assoc($res)) {
    $rows[] = $r;
    $totalAmount += (float)$r['payment_amount'];
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $csv = [];
    foreach ($rows as $r) {
        $csv[] = [
            $r['receipt_number'],
            $r['student_code'],
            $r['student_name'],
            $r['course_name'],
            $r['installment_name'],
            $r['payment_amount'],
            $r['payment_date'],
            $r['payment_mode'],
            $r['transaction_reference'] ?? ''
        ];
    }
    output_csv('receipt_list.csv', ['Receipt No', 'Student Code', 'Student Name', 'Course', 'Installment', 'Amount', 'Date', 'Mode', 'Reference'], $csv);
}

$pageTitle = "Receipt List & Search";
$pageSubtitle = "Search and filter all fee payment receipts";
$activePage = "receipt_list";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card">
    <div class="card-header">
        <h3>All Fee Receipts (<?php echo count($rows); ?>)</h3>
        <div class="btn-row no-print">
            <a href="fee_collection.php" class="btn btn-primary btn-sm">+ Collect Fee</a>
            <a href="?<?php echo e(http_build_query(array_merge($_GET, ['export' => 'csv']))); ?>" class="btn btn-outline-sm">Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">Print</button>
        </div>
    </div>

    <form method="GET" class="filter-bar no-print">
        <div class="filter-item" style="flex:1.5;">
            <label for="search">Search Receipt / Student</label>
            <input type="text" id="search" name="search" value="<?php echo e($search); ?>" placeholder="Receipt no, student name or code...">
        </div>
        <div class="filter-item">
            <label for="from_date">From Date</label>
            <input type="date" id="from_date" name="from_date" value="<?php echo e($fromDate); ?>">
        </div>
        <div class="filter-item">
            <label for="to_date">To Date</label>
            <input type="date" id="to_date" name="to_date" value="<?php echo e($toDate); ?>">
        </div>
        <div class="filter-item">
            <label for="payment_mode">Mode</label>
            <select id="payment_mode" name="payment_mode">
                <option value="">All Modes</option>
                <?php foreach (['Cash', 'UPI', 'Bank Transfer', 'Cheque'] as $m) { ?>
                    <option value="<?php echo $m; ?>" <?php echo $modeFilter === $m ? 'selected' : ''; ?>><?php echo $m; ?></option>
                <?php } ?>
            </select>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-primary">Search</button>
            <a href="receipt_list.php" class="btn btn-secondary">Clear</a>
        </div>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Receipt No</th>
                    <th>Student</th>
                    <th>Course</th>
                    <th>Installment</th>
                    <th>Date</th>
                    <th>Mode</th>
                    <th class="text-right">Amount</th>
                    <th class="no-print">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0) { ?>
                    <?php foreach ($rows as $row) { ?>
                        <tr>
                            <td><strong><?php echo e($row['receipt_number']); ?></strong></td>
                            <td><?php echo e($row['student_name']); ?><br><small style="color:#6b7b7a;"><?php echo e($row['student_code']); ?></small></td>
                            <td><?php echo e($row['course_name']); ?></td>
                            <td><?php echo e($row['installment_name']); ?></td>
                            <td><?php echo e($row['payment_date']); ?></td>
                            <td><span class="badge badge-info"><?php echo e($row['payment_mode']); ?></span></td>
                            <td class="text-right"><strong>&#8377;<?php echo number_format((float)$row['payment_amount'], 2); ?></strong></td>
                            <td class="no-print">
                                <a href="receipt.php?receipt_number=<?php echo urlencode($row['receipt_number']); ?>" class="btn btn-outline-sm">View / Print</a>
                            </td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr><td colspan="8" class="text-center">No receipts found.</td></tr>
                <?php } ?>
            </tbody>
        </table>
    </div>

    <div class="summary-strip">
        <span>Receipts Shown: <?php echo count($rows); ?></span>
        <span>Total Amount: &#8377;<?php echo number_format($totalAmount, 2); ?></span>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
