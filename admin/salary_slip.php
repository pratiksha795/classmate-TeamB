<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 5]);
require_once __DIR__ . "/../config/database.php";

$salary = null;
$payment = null;
$error = "";

$staff_id = isset($_REQUEST['staff_id']) && is_numeric($_REQUEST['staff_id']) ? (int)$_REQUEST['staff_id'] : 0;
$salary_month = trim($_REQUEST['salary_month'] ?? '');

if ($staff_id > 0 && is_valid_month($salary_month)) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT sr.*, s.staff_name, s.designation, s.staff_type, s.joining_date, s.contact_number
         FROM salary_records sr
         INNER JOIN staff s ON sr.staff_id = s.staff_id
         WHERE sr.staff_id = ? AND sr.salary_month = ?"
    );
    mysqli_stmt_bind_param($stmt, "is", $staff_id, $salary_month);
    mysqli_stmt_execute($stmt);
    $salary = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$salary) {
        $error = "No salary record found for the selected staff and month.";
    } else {
        $pStmt = mysqli_prepare($conn, "SELECT * FROM salary_payments WHERE staff_id = ? AND payment_month = ? ORDER BY salary_payment_id DESC LIMIT 1");
        mysqli_stmt_bind_param($pStmt, "is", $staff_id, $salary_month);
        mysqli_stmt_execute($pStmt);
        $payment = mysqli_fetch_assoc(mysqli_stmt_get_result($pStmt));
    }
}

$staff_query = mysqli_query($conn, "SELECT staff_id, staff_name, designation FROM staff ORDER BY staff_name ASC");

$pageTitle = "Salary Slip";
$pageSubtitle = "Generate and print monthly staff salary slips";
$activePage = "salary_slip";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card no-print" style="max-width:800px;">
    <form method="GET" class="filter-bar" style="margin-bottom:0;">
        <div class="filter-item">
            <label for="staff_id">Staff Name *</label>
            <select id="staff_id" name="staff_id" required>
                <option value="">Select Staff</option>
                <?php while ($st = mysqli_fetch_assoc($staff_query)) { ?>
                    <option value="<?php echo (int)$st['staff_id']; ?>" <?php echo $staff_id === (int)$st['staff_id'] ? 'selected' : ''; ?>>
                        <?php echo e($st['staff_name'] . ' (' . $st['designation'] . ')'); ?>
                    </option>
                <?php } ?>
            </select>
        </div>

        <div class="filter-item">
            <label for="salary_month">Salary Month *</label>
            <input type="month" id="salary_month" name="salary_month" value="<?php echo e($salary_month ?: date('Y-m')); ?>" required>
        </div>

        <div class="btn-row">
            <button type="submit" class="btn btn-primary">Generate Salary Slip</button>
        </div>
    </form>
</div>

<?php if ($error !== "") { ?>
    <div class="alert alert-error" style="max-width:800px;"><?php echo e($error); ?></div>
<?php } ?>

<?php if ($salary) { ?>
    <div class="print-doc" style="max-width:800px;">
        <div class="print-doc-header">
            <h2>ClassMate Coaching Institute</h2>
            <p>Monthly Salary Slip &bull; <?php echo e(date('F Y', strtotime($salary['salary_month'] . '-01'))); ?></p>
        </div>

        <table class="kv-table">
            <tbody>
                <tr><td>Staff ID &amp; Name</td><td><strong>#<?php echo (int)$salary['staff_id'] . ' - ' . e($salary['staff_name']); ?></strong></td></tr>
                <tr><td>Category / Designation</td><td><?php echo e($salary['staff_type'] . ' / ' . $salary['designation']); ?></td></tr>
                <tr><td>Joining Date</td><td><?php echo e($salary['joining_date'] ?: '-'); ?></td></tr>
                <tr><td>Salary Month</td><td><?php echo e($salary['salary_month']); ?></td></tr>
                <tr><td>Basic Salary</td><td>&#8377;<?php echo number_format((float)$salary['basic_salary'], 2); ?></td></tr>
                <tr><td>Allowances</td><td>&#8377;<?php echo number_format((float)$salary['allowances'], 2); ?></td></tr>
                <tr><td>Deductions</td><td style="color:#b91c1c;">&#8377;<?php echo number_format((float)$salary['deductions'], 2); ?></td></tr>
                <tr>
                    <td>Net Payable Salary</td>
                    <td><strong style="color:#0F9D91;font-size:19px;">&#8377;<?php echo number_format((float)$salary['net_salary'], 2); ?></strong></td>
                </tr>
                <tr>
                    <td>Payment Status</td>
                    <td>
                        <?php if ($payment) { ?>
                            <span class="badge <?php echo $payment['payment_status'] === 'Paid' ? 'badge-success' : 'badge-warning'; ?>">
                                <?php echo e($payment['payment_status'] . ' (' . $payment['payment_mode'] . ' on ' . $payment['payment_date'] . ')'); ?>
                            </span>
                        <?php } else { ?>
                            <span class="badge badge-muted">Not Recorded Yet</span>
                        <?php } ?>
                    </td>
                </tr>
            </tbody>
        </table>

        <div style="margin-top:26px;display:flex;justify-content:space-between;color:#6b7b7a;font-size:12.5px;">
            <span>Employee Signature</span>
            <span>Authorized Signatory</span>
        </div>

        <div class="btn-row no-print" style="margin-top:20px;">
            <button type="button" onclick="window.print()" class="btn btn-primary">Print Salary Slip</button>
            <a href="salary_payment_record.php" class="btn btn-secondary">Record Salary Payment</a>
        </div>
    </div>
<?php } ?>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
