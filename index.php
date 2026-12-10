<?php
require_once __DIR__ . "/includes/access.php";
checkLogin();
require_once __DIR__ . "/config/database.php";

// Live KPI Queries for Team B Dashboard
$staffStats = mysqli_fetch_assoc(mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total_staff,
            SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) AS active_staff
     FROM staff"
));

$collectionStats = mysqli_fetch_assoc(mysqli_query(
    $conn,
    "SELECT COALESCE(SUM(payment_amount), 0) AS total_collection, COUNT(*) AS receipt_count
     FROM fee_collections"
));

$expenseStats = mysqli_fetch_assoc(mysqli_query(
    $conn,
    "SELECT COALESCE(SUM(amount), 0) AS total_expense, COUNT(*) AS expense_count
     FROM expenses"
));

$salaryPaidStats = mysqli_fetch_assoc(mysqli_query(
    $conn,
    "SELECT COALESCE(SUM(amount), 0) AS total_salary_paid
     FROM salary_payments
     WHERE payment_status = 'Paid'"
));

$pendingStats = mysqli_fetch_assoc(mysqli_query(
    $conn,
    "SELECT COALESCE(SUM(GREATEST(0, COALESCE(fs.total_fees, c.fees, 0) - COALESCE(paid.total_paid, 0))), 0) AS total_pending,
            SUM(CASE WHEN COALESCE(fs.total_fees, c.fees, 0) - COALESCE(paid.total_paid, 0) > 0 THEN 1 ELSE 0 END) AS pending_students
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
     ) paid ON paid.student_id = s.student_id"
));

$totalCollection = (float)($collectionStats['total_collection'] ?? 0);
$totalExpense = (float)($expenseStats['total_expense'] ?? 0);
$totalSalaryPaid = (float)($salaryPaidStats['total_salary_paid'] ?? 0);
$netBalance = $totalCollection - ($totalExpense + $totalSalaryPaid);

// Recent Fee Collections
$recentFees = mysqli_query(
    $conn,
    "SELECT fc.receipt_number, fc.payment_amount, fc.payment_date, fc.payment_mode, s.student_name
     FROM fee_collections fc
     INNER JOIN students s ON fc.student_id = s.student_id
     ORDER BY fc.fee_collection_id DESC
     LIMIT 5"
);

// Recent Expenses
$recentExpenses = mysqli_query(
    $conn,
    "SELECT e.expense_id, e.description, e.amount, e.expense_date, ec.category_name
     FROM expenses e
     LEFT JOIN expense_categories ec ON e.expense_category_id = ec.expense_category_id
     ORDER BY e.expense_id DESC
     LIMIT 5"
);

$pageTitle = "Dashboard";
$pageSubtitle = "Team B Financial, Staff & Payroll Overview";
$activePage = "dashboard";
require_once __DIR__ . "/includes/header.php";
?>

<div class="dashboard-cards">
    <div class="stat-card">
        <h4>Total Staff</h4>
        <h2><?php echo (int)($staffStats['total_staff'] ?? 0); ?></h2>
        <span class="stat-note"><?php echo (int)($staffStats['active_staff'] ?? 0); ?> Active members</span>
    </div>

    <div class="stat-card">
        <h4>Fee Collections</h4>
        <h2>&#8377;<?php echo number_format($totalCollection, 2); ?></h2>
        <span class="stat-note"><?php echo (int)($collectionStats['receipt_count'] ?? 0); ?> Receipts issued</span>
    </div>

    <div class="stat-card">
        <h4>Pending Student Fees</h4>
        <h2>&#8377;<?php echo number_format((float)($pendingStats['total_pending'] ?? 0), 2); ?></h2>
        <span class="stat-note"><?php echo (int)($pendingStats['pending_students'] ?? 0); ?> Students with dues</span>
    </div>

    <div class="stat-card">
        <h4>Expenses + Paid Salaries</h4>
        <h2>&#8377;<?php echo number_format($totalExpense + $totalSalaryPaid, 2); ?></h2>
        <span class="stat-note">
            Net Balance:
            <strong style="color:<?php echo $netBalance >= 0 ? '#0F9D91' : '#c0392b'; ?>;">
                &#8377;<?php echo number_format($netBalance, 2); ?>
            </strong>
        </span>
    </div>
</div>

<div class="card no-print">
    <div class="card-header">
        <h3>Quick Actions</h3>
        <span class="badge badge-success">Role: <?php echo e($roleLabel); ?></span>
    </div>
    <div class="btn-row">
        <?php if (hasRole([1, 4])) { ?>
            <a href="<?php echo e(BASE_URL); ?>/fee_collection/fee_collection.php" class="btn btn-primary">+ Collect Fee</a>
            <a href="<?php echo e(BASE_URL); ?>/fee_collection/pending_fees.php" class="btn btn-secondary">Pending Fees</a>
            <a href="<?php echo e(BASE_URL); ?>/expenses/add_expense.php" class="btn btn-secondary">+ Add Expense</a>
            <a href="<?php echo e(BASE_URL); ?>/admin/profit_loss_report.php" class="btn btn-secondary">Profit / Loss Report</a>
        <?php } ?>
        <?php if (hasRole([1, 5])) { ?>
            <a href="<?php echo e(BASE_URL); ?>/admin/teaching_staff.php" class="btn btn-secondary">+ Add Teaching Staff</a>
            <a href="<?php echo e(BASE_URL); ?>/admin/attendance.php" class="btn btn-secondary">Mark Attendance</a>
            <a href="<?php echo e(BASE_URL); ?>/admin/salary_setup.php" class="btn btn-secondary">Salary Setup</a>
        <?php } ?>
        <?php if (hasRole([1, 4, 5])) { ?>
            <a href="<?php echo e(BASE_URL); ?>/admin/salary_payment_record.php" class="btn btn-secondary">Salary Payment</a>
        <?php } ?>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>Recent Fee Collections</h3>
            <?php if (hasRole([1, 4])) { ?>
                <a href="<?php echo e(BASE_URL); ?>/fee_collection/receipt_list.php" class="btn btn-outline-sm">View All</a>
            <?php } ?>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Receipt</th>
                        <th>Student</th>
                        <th>Date</th>
                        <th>Mode</th>
                        <th class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($recentFees && mysqli_num_rows($recentFees) > 0) { ?>
                        <?php while ($fee = mysqli_fetch_assoc($recentFees)) { ?>
                            <tr>
                                <td><strong><?php echo e($fee['receipt_number']); ?></strong></td>
                                <td><?php echo e($fee['student_name']); ?></td>
                                <td><?php echo e($fee['payment_date']); ?></td>
                                <td><span class="badge badge-info"><?php echo e($fee['payment_mode']); ?></span></td>
                                <td class="text-right">&#8377;<?php echo number_format((float)$fee['payment_amount'], 2); ?></td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr><td colspan="5" class="text-center">No fee collections recorded yet.</td></tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Recent Expenses</h3>
            <?php if (hasRole([1, 4])) { ?>
                <a href="<?php echo e(BASE_URL); ?>/expenses/expense_list.php" class="btn btn-outline-sm">View All</a>
            <?php } ?>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Description</th>
                        <th>Date</th>
                        <th class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($recentExpenses && mysqli_num_rows($recentExpenses) > 0) { ?>
                        <?php while ($exp = mysqli_fetch_assoc($recentExpenses)) { ?>
                            <tr>
                                <td><span class="badge badge-muted"><?php echo e($exp['category_name'] ?? 'General'); ?></span></td>
                                <td><?php echo e($exp['description'] ?: '-'); ?></td>
                                <td><?php echo e($exp['expense_date']); ?></td>
                                <td class="text-right">&#8377;<?php echo number_format((float)$exp['amount'], 2); ?></td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr><td colspan="4" class="text-center">No expenses recorded yet.</td></tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . "/includes/footer.php"; ?>
