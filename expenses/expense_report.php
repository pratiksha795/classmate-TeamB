<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$from_date = trim($_GET['from_date'] ?? '');
$to_date = trim($_GET['to_date'] ?? '');
$category_id = isset($_GET['category_id']) && is_numeric($_GET['category_id']) ? (int)$_GET['category_id'] : 0;
$payment_mode = trim($_GET['payment_mode'] ?? '');
$dateError = ($from_date !== '' && $to_date !== '' && $from_date > $to_date);

$category_result = mysqli_query($conn, "SELECT * FROM expense_categories ORDER BY category_name ASC");

$rows = [];
$total_expense = 0.0;

if (!$dateError) {
    $sql = "SELECT e.*, c.category_name
            FROM expenses e
            LEFT JOIN expense_categories c ON e.expense_category_id = c.expense_category_id
            WHERE 1=1";
    $params = [];
    $types = "";

    if (is_valid_date($from_date)) {
        $sql .= " AND e.expense_date >= ?";
        $params[] = $from_date;
        $types .= "s";
    }
    if (is_valid_date($to_date)) {
        $sql .= " AND e.expense_date <= ?";
        $params[] = $to_date;
        $types .= "s";
    }
    if ($category_id > 0) {
        $sql .= " AND e.expense_category_id = ?";
        $params[] = $category_id;
        $types .= "i";
    }
    if (in_array($payment_mode, ['Cash', 'UPI', 'Bank Transfer', 'Cheque'], true)) {
        $sql .= " AND e.payment_mode = ?";
        $params[] = $payment_mode;
        $types .= "s";
    }

    $sql .= " ORDER BY e.expense_date DESC, e.expense_id DESC";
    $stmt = mysqli_prepare($conn, $sql);
    if (!empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $rows[] = $r;
        $total_expense += (float)$r['amount'];
    }
}

if (isset($_GET['export']) && $_GET['export'] === 'csv' && !$dateError) {
    $csv = [];
    foreach ($rows as $r) {
        $csv[] = [$r['expense_id'], $r['category_name'] ?? 'N/A', $r['description'] ?? '', $r['expense_date'], $r['payment_mode'] ?? '', $r['amount']];
    }
    output_csv('expense_report.csv', ['Expense ID', 'Category', 'Description', 'Date', 'Payment Mode', 'Amount'], $csv);
}

$pageTitle = "Expense Report";
$pageSubtitle = "Analyze coaching class expenses by date, category and payment mode";
$activePage = "expense_report";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card">
    <div class="card-header">
        <h3>Expense Report</h3>
        <div class="btn-row no-print">
            <a href="?<?php echo e(http_build_query(array_merge($_GET, ['export' => 'csv']))); ?>" class="btn btn-outline-sm">Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">Print Report</button>
        </div>
    </div>

    <?php if ($dateError) { ?>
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
            <label for="category_id">Category</label>
            <select id="category_id" name="category_id">
                <option value="">All Categories</option>
                <?php while ($cat = mysqli_fetch_assoc($category_result)) { ?>
                    <option value="<?php echo (int)$cat['expense_category_id']; ?>" <?php echo $category_id === (int)$cat['expense_category_id'] ? 'selected' : ''; ?>>
                        <?php echo e($cat['category_name']); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="filter-item">
            <label for="payment_mode">Payment Mode</label>
            <select id="payment_mode" name="payment_mode">
                <option value="">All Modes</option>
                <?php foreach (['Cash', 'UPI', 'Bank Transfer', 'Cheque'] as $mode) { ?>
                    <option value="<?php echo $mode; ?>" <?php echo $payment_mode === $mode ? 'selected' : ''; ?>><?php echo $mode; ?></option>
                <?php } ?>
            </select>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-primary">Generate Report</button>
            <a href="expense_report.php" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Category</th>
                    <th>Description</th>
                    <th>Date</th>
                    <th>Payment Mode</th>
                    <th class="text-right">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0) { ?>
                    <?php foreach ($rows as $row) { ?>
                        <tr>
                            <td><?php echo (int)$row['expense_id']; ?></td>
                            <td><span class="badge badge-info"><?php echo e($row['category_name'] ?? 'N/A'); ?></span></td>
                            <td><?php echo e($row['description'] ?: '-'); ?></td>
                            <td><?php echo e($row['expense_date']); ?></td>
                            <td><?php echo e($row['payment_mode'] ?: '-'); ?></td>
                            <td class="text-right">&#8377;<?php echo number_format((float)$row['amount'], 2); ?></td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr><td colspan="6" class="text-center">No expense records found.</td></tr>
                <?php } ?>
            </tbody>
        </table>
    </div>

    <div class="summary-strip">
        <span>Total Entries: <?php echo count($rows); ?></span>
        <span>Total Expense: &#8377;<?php echo number_format($total_expense, 2); ?></span>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
