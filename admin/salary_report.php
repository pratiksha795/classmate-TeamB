<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4, 5]);
require_once __DIR__ . "/../config/database.php";

$staffFilter = isset($_GET['staff_id']) && is_numeric($_GET['staff_id']) ? (int)$_GET['staff_id'] : 0;
$monthFilter = trim($_GET['salary_month'] ?? '');
$statusFilter = trim($_GET['payment_status'] ?? '');

$staff_query = mysqli_query($conn, "SELECT staff_id, staff_name FROM staff ORDER BY staff_name ASC");

$sql = "SELECT sr.salary_record_id, sr.staff_id, sr.salary_month, sr.basic_salary, sr.allowances, sr.deductions, sr.net_salary,
               s.staff_name, s.designation, s.staff_type,
               COALESCE(sp.payment_status, 'Not Paid') AS payment_status,
               sp.payment_date, sp.payment_mode
        FROM salary_records sr
        INNER JOIN staff s ON sr.staff_id = s.staff_id
        LEFT JOIN (
            SELECT sp1.*
            FROM salary_payments sp1
            INNER JOIN (
                SELECT staff_id, payment_month, MAX(salary_payment_id) AS max_id
                FROM salary_payments
                GROUP BY staff_id, payment_month
            ) sp2 ON sp1.salary_payment_id = sp2.max_id
        ) sp ON sp.staff_id = sr.staff_id AND sp.payment_month = sr.salary_month
        WHERE 1=1";

$params = [];
$types = "";

if ($staffFilter > 0) {
    $sql .= " AND sr.staff_id = ?";
    $params[] = $staffFilter;
    $types .= "i";
}
if (is_valid_month($monthFilter)) {
    $sql .= " AND sr.salary_month = ?";
    $params[] = $monthFilter;
    $types .= "s";
}
if (in_array($statusFilter, ['Paid', 'Pending', 'Not Paid'], true)) {
    $sql .= " AND COALESCE(sp.payment_status, 'Not Paid') = ?";
    $params[] = $statusFilter;
    $types .= "s";
}

$sql .= " ORDER BY sr.salary_month DESC, s.staff_name ASC";
$stmt = mysqli_prepare($conn, $sql);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

$rows = [];
$totBasic = 0.0;
$totAllow = 0.0;
$totDeduct = 0.0;
$totNet = 0.0;

while ($r = mysqli_fetch_assoc($res)) {
    $rows[] = $r;
    $totBasic += (float)$r['basic_salary'];
    $totAllow += (float)$r['allowances'];
    $totDeduct += (float)$r['deductions'];
    $totNet += (float)$r['net_salary'];
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $csv = [];
    foreach ($rows as $r) {
        $csv[] = [
            $r['staff_name'],
            $r['staff_type'],
            $r['designation'],
            $r['salary_month'],
            $r['basic_salary'],
            $r['allowances'],
            $r['deductions'],
            $r['net_salary'],
            $r['payment_status']
        ];
    }
    output_csv('salary_report.csv', ['Staff Name', 'Category', 'Designation', 'Month', 'Basic', 'Allowances', 'Deductions', 'Net Salary', 'Payment Status'], $csv);
}

$pageTitle = "Salary Report";
$pageSubtitle = "Consolidated payroll, deductions and disbursement report";
$activePage = "salary_report";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card">
    <div class="card-header">
        <h3>Staff Salary Report</h3>
        <div class="btn-row no-print">
            <a href="?<?php echo e(http_build_query(array_merge($_GET, ['export' => 'csv']))); ?>" class="btn btn-outline-sm">Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">Print Report</button>
        </div>
    </div>

    <form method="GET" class="filter-bar no-print">
        <div class="filter-item">
            <label for="staff_id">Staff Name</label>
            <select id="staff_id" name="staff_id">
                <option value="">All Staff</option>
                <?php while ($st = mysqli_fetch_assoc($staff_query)) { ?>
                    <option value="<?php echo (int)$st['staff_id']; ?>" <?php echo $staffFilter === (int)$st['staff_id'] ? 'selected' : ''; ?>>
                        <?php echo e($st['staff_name']); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="filter-item">
            <label for="salary_month">Salary Month</label>
            <input type="month" id="salary_month" name="salary_month" value="<?php echo e($monthFilter); ?>">
        </div>
        <div class="filter-item">
            <label for="payment_status">Payment Status</label>
            <select id="payment_status" name="payment_status">
                <option value="">All Status</option>
                <option value="Paid" <?php echo $statusFilter === 'Paid' ? 'selected' : ''; ?>>Paid</option>
                <option value="Pending" <?php echo $statusFilter === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                <option value="Not Paid" <?php echo $statusFilter === 'Not Paid' ? 'selected' : ''; ?>>Not Paid</option>
            </select>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-primary">Generate Report</button>
            <a href="salary_report.php" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Staff Name</th>
                    <th>Designation</th>
                    <th>Month</th>
                    <th class="text-right">Basic</th>
                    <th class="text-right">Allowances</th>
                    <th class="text-right">Deductions</th>
                    <th class="text-right">Net Salary</th>
                    <th>Payment Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0) { ?>
                    <?php foreach ($rows as $r) {
                        $badge = $r['payment_status'] === 'Paid' ? 'badge-success' : ($r['payment_status'] === 'Pending' ? 'badge-warning' : 'badge-muted');
                    ?>
                        <tr>
                            <td><strong><?php echo e($r['staff_name']); ?></strong></td>
                            <td><?php echo e($r['designation']); ?></td>
                            <td><?php echo e($r['salary_month']); ?></td>
                            <td class="text-right">&#8377;<?php echo number_format((float)$r['basic_salary'], 2); ?></td>
                            <td class="text-right">&#8377;<?php echo number_format((float)$r['allowances'], 2); ?></td>
                            <td class="text-right" style="color:#b91c1c;">&#8377;<?php echo number_format((float)$r['deductions'], 2); ?></td>
                            <td class="text-right"><strong>&#8377;<?php echo number_format((float)$r['net_salary'], 2); ?></strong></td>
                            <td><span class="badge <?php echo $badge; ?>"><?php echo e($r['payment_status']); ?></span></td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr><td colspan="8" class="text-center">No salary records found matching selected filters.</td></tr>
                <?php } ?>
            </tbody>
        </table>
    </div>

    <div class="summary-strip">
        <span>Basic: &#8377;<?php echo number_format($totBasic, 2); ?> | Allowances: &#8377;<?php echo number_format($totAllow, 2); ?> | Deductions: &#8377;<?php echo number_format($totDeduct, 2); ?></span>
        <span>Total Net Salary: &#8377;<?php echo number_format($totNet, 2); ?></span>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
