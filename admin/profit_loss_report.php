<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$from_date = trim($_GET['from_date'] ?? '');
$to_date = trim($_GET['to_date'] ?? '');
$includeSalary = !isset($_GET['include_salary']) || $_GET['include_salary'] === '1';
$date_error = ($from_date !== '' && $to_date !== '' && $from_date > $to_date);

$total_collection = 0.0;
$total_expense = 0.0;
$total_salary = 0.0;

if (!$date_error) {
    // 1. Fee Collections
    $cSql = "SELECT COALESCE(SUM(payment_amount), 0) AS total FROM fee_collections WHERE 1=1";
    $cParams = [];
    $cTypes = "";
    if (is_valid_date($from_date)) { $cSql .= " AND payment_date >= ?"; $cParams[] = $from_date; $cTypes .= "s"; }
    if (is_valid_date($to_date)) { $cSql .= " AND payment_date <= ?"; $cParams[] = $to_date; $cTypes .= "s"; }
    $cStmt = mysqli_prepare($conn, $cSql);
    if (!empty($cParams)) mysqli_stmt_bind_param($cStmt, $cTypes, ...$cParams);
    mysqli_stmt_execute($cStmt);
    $total_collection = (float)(mysqli_fetch_assoc(mysqli_stmt_get_result($cStmt))['total'] ?? 0);

    // 2. General Expenses
    $eSql = "SELECT COALESCE(SUM(amount), 0) AS total FROM expenses WHERE 1=1";
    $eParams = [];
    $eTypes = "";
    if (is_valid_date($from_date)) { $eSql .= " AND expense_date >= ?"; $eParams[] = $from_date; $eTypes .= "s"; }
    if (is_valid_date($to_date)) { $eSql .= " AND expense_date <= ?"; $eParams[] = $to_date; $eTypes .= "s"; }
    $eStmt = mysqli_prepare($conn, $eSql);
    if (!empty($eParams)) mysqli_stmt_bind_param($eStmt, $eTypes, ...$eParams);
    mysqli_stmt_execute($eStmt);
    $total_expense = (float)(mysqli_fetch_assoc(mysqli_stmt_get_result($eStmt))['total'] ?? 0);

    // 3. Paid Salaries
    if ($includeSalary) {
        $sSql = "SELECT COALESCE(SUM(amount), 0) AS total FROM salary_payments WHERE payment_status = 'Paid'";
        $sParams = [];
        $sTypes = "";
        if (is_valid_date($from_date)) { $sSql .= " AND payment_date >= ?"; $sParams[] = $from_date; $sTypes .= "s"; }
        if (is_valid_date($to_date)) { $sSql .= " AND payment_date <= ?"; $sParams[] = $to_date; $sTypes .= "s"; }
        $sStmt = mysqli_prepare($conn, $sSql);
        if (!empty($sParams)) mysqli_stmt_bind_param($sStmt, $sTypes, ...$sParams);
        mysqli_stmt_execute($sStmt);
        $total_salary = (float)(mysqli_fetch_assoc(mysqli_stmt_get_result($sStmt))['total'] ?? 0);
    }
}

$total_outflow = $total_expense + $total_salary;
$profit_loss = $total_collection - $total_outflow;

if (isset($_GET['export']) && $_GET['export'] === 'csv' && !$date_error) {
    output_csv(
        'profit_loss_report.csv',
        ['Metric', 'Amount (INR)'],
        [
            ['From Date', $from_date ?: 'All Time'],
            ['To Date', $to_date ?: 'All Time'],
            ['Total Fee Collection (Income)', number_format($total_collection, 2, '.', '')],
            ['General Expenses', number_format($total_expense, 2, '.', '')],
            ['Paid Staff Salaries', number_format($total_salary, 2, '.', '')],
            ['Total Outflow', number_format($total_outflow, 2, '.', '')],
            ['Net ' . ($profit_loss >= 0 ? 'Profit' : 'Loss'), number_format($profit_loss, 2, '.', '')]
        ]
    );
}

$pageTitle = "Profit / Loss Report";
$pageSubtitle = "Compare fee collections against operating expenses and paid salaries";
$activePage = "profit_loss_report";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card">
    <div class="card-header">
        <h3>Profit / Loss Analysis</h3>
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
            <label for="include_salary">Include Paid Salaries</label>
            <select id="include_salary" name="include_salary">
                <option value="1" <?php echo $includeSalary ? 'selected' : ''; ?>>Yes (Fees - Expenses - Salaries)</option>
                <option value="0" <?php echo !$includeSalary ? 'selected' : ''; ?>>No (Fees - General Expenses Only)</option>
            </select>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-primary">Apply Filter</button>
            <a href="profit_loss_report.php" class="btn btn-secondary">All Time</a>
        </div>
    </form>

    <div class="dashboard-cards">
        <div class="stat-card">
            <h4>Total Fee Collection</h4>
            <h2>&#8377;<?php echo number_format($total_collection, 2); ?></h2>
            <span class="stat-note">Total Revenue</span>
        </div>
        <div class="stat-card">
            <h4>General Expenses</h4>
            <h2>&#8377;<?php echo number_format($total_expense, 2); ?></h2>
            <span class="stat-note">Operational Outflow</span>
        </div>
        <div class="stat-card">
            <h4>Paid Salaries</h4>
            <h2>&#8377;<?php echo number_format($total_salary, 2); ?></h2>
            <span class="stat-note"><?php echo $includeSalary ? 'Included in P&L' : 'Excluded'; ?></span>
        </div>
        <div class="stat-card">
            <h4>Net <?php echo $profit_loss >= 0 ? 'Profit' : 'Loss'; ?></h4>
            <h2 style="color:<?php echo $profit_loss >= 0 ? '#0F9D91' : '#b91c1c'; ?>;">
                &#8377;<?php echo number_format(abs($profit_loss), 2); ?>
            </h2>
            <span class="badge <?php echo $profit_loss >= 0 ? 'badge-success' : 'badge-danger'; ?>">
                <?php echo $profit_loss >= 0 ? 'PROFIT' : 'LOSS'; ?>
            </span>
        </div>
    </div>

    <div class="table-responsive">
        <table class="kv-table">
            <thead>
                <tr>
                    <th>Financial Component</th>
                    <th class="text-right">Amount (&#8377;)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Period</td>
                    <td class="text-right"><?php echo ($from_date || $to_date) ? e(($from_date ?: 'Start') . ' to ' . ($to_date ?: 'Today')) : 'All Time'; ?></td>
                </tr>
                <tr>
                    <td>Total Fee Collections (Income)</td>
                    <td class="text-right" style="color:#0F9D91;font-weight:600;">+ &#8377;<?php echo number_format($total_collection, 2); ?></td>
                </tr>
                <tr>
                    <td>Total General Expenses</td>
                    <td class="text-right" style="color:#b91c1c;">- &#8377;<?php echo number_format($total_expense, 2); ?></td>
                </tr>
                <?php if ($includeSalary) { ?>
                <tr>
                    <td>Total Paid Staff Salaries</td>
                    <td class="text-right" style="color:#b91c1c;">- &#8377;<?php echo number_format($total_salary, 2); ?></td>
                </tr>
                <?php } ?>
                <tr>
                    <td><strong>Net <?php echo $profit_loss >= 0 ? 'Profit' : 'Loss'; ?></strong></td>
                    <td class="text-right">
                        <strong style="font-size:18px;color:<?php echo $profit_loss >= 0 ? '#0F9D91' : '#b91c1c'; ?>;">
                            &#8377;<?php echo number_format($profit_loss, 2); ?>
                        </strong>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
