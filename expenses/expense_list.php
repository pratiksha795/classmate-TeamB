<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['delete_expense'])) {
    if (!verify_csrf()) {
        $message = "Invalid form token.";
        $messageType = "error";
    } else {
        $delId = (int)($_POST['expense_id'] ?? 0);
        if ($delId > 0) {
            $dStmt = mysqli_prepare($conn, "DELETE FROM expenses WHERE expense_id = ?");
            mysqli_stmt_bind_param($dStmt, "i", $delId);
            if (mysqli_stmt_execute($dStmt)) {
                $message = "Expense record #" . $delId . " deleted.";
                $messageType = "success";
            } else {
                $message = "Unable to delete expense record.";
                $messageType = "error";
            }
        }
    }
}

$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');
$catFilter = isset($_GET['category_id']) && is_numeric($_GET['category_id']) ? (int)$_GET['category_id'] : 0;
$search = trim($_GET['search'] ?? '');

if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
    $message = "To Date cannot be earlier than From Date.";
    $messageType = "error";
}

$catRes = mysqli_query($conn, "SELECT * FROM expense_categories ORDER BY category_name ASC");

$sql = "SELECT e.*, ec.category_name
        FROM expenses e
        LEFT JOIN expense_categories ec ON e.expense_category_id = ec.expense_category_id
        WHERE 1=1";
$params = [];
$types = "";

if (is_valid_date($fromDate)) {
    $sql .= " AND e.expense_date >= ?";
    $params[] = $fromDate;
    $types .= "s";
}
if (is_valid_date($toDate)) {
    $sql .= " AND e.expense_date <= ?";
    $params[] = $toDate;
    $types .= "s";
}
if ($catFilter > 0) {
    $sql .= " AND e.expense_category_id = ?";
    $params[] = $catFilter;
    $types .= "i";
}
if ($search !== '') {
    $sql .= " AND (e.description LIKE ? OR ec.category_name LIKE ? OR e.payment_mode LIKE ?)";
    $like = "%" . $search . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "sss";
}

$sql .= " ORDER BY e.expense_date DESC, e.expense_id DESC";
$stmt = mysqli_prepare($conn, $sql);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

$rows = [];
$totalAmt = 0.0;
while ($r = mysqli_fetch_assoc($res)) {
    $rows[] = $r;
    $totalAmt += (float)$r['amount'];
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $csv = [];
    foreach ($rows as $r) {
        $csv[] = [$r['expense_id'], $r['category_name'] ?? 'N/A', $r['description'] ?? '', $r['amount'], $r['expense_date'], $r['payment_mode'] ?? ''];
    }
    output_csv('expense_list.csv', ['Expense ID', 'Category', 'Description', 'Amount', 'Date', 'Payment Mode'], $csv);
}

$pageTitle = "Expense List";
$pageSubtitle = "Search, filter, edit and delete expenses";
$activePage = "expense_list";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card">
    <div class="card-header">
        <h3>Expense Records (<?php echo count($rows); ?>)</h3>
        <div class="btn-row no-print">
            <a href="add_expense.php" class="btn btn-primary btn-sm">+ Add Expense</a>
            <a href="?<?php echo e(http_build_query(array_merge($_GET, ['export' => 'csv']))); ?>" class="btn btn-outline-sm">Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">Print</button>
        </div>
    </div>

    <?php if ($message !== "") { ?>
        <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'error'; ?>">
            <?php echo e($message); ?>
        </div>
    <?php } ?>

    <form method="GET" class="filter-bar no-print">
        <div class="filter-item">
            <label for="from_date">From Date</label>
            <input type="date" id="from_date" name="from_date" value="<?php echo e($fromDate); ?>">
        </div>
        <div class="filter-item">
            <label for="to_date">To Date</label>
            <input type="date" id="to_date" name="to_date" value="<?php echo e($toDate); ?>">
        </div>
        <div class="filter-item">
            <label for="category_id">Category</label>
            <select id="category_id" name="category_id">
                <option value="">All Categories</option>
                <?php while ($c = mysqli_fetch_assoc($catRes)) { ?>
                    <option value="<?php echo (int)$c['expense_category_id']; ?>" <?php echo $catFilter === (int)$c['expense_category_id'] ? 'selected' : ''; ?>>
                        <?php echo e($c['category_name']); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="filter-item">
            <label for="search">Keyword</label>
            <input type="text" id="search" name="search" value="<?php echo e($search); ?>" placeholder="Description or mode...">
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="expense_list.php" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Category</th>
                    <th>Description</th>
                    <th>Expense Date</th>
                    <th>Payment Mode</th>
                    <th class="text-right">Amount</th>
                    <th class="no-print">Actions</th>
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
                            <td class="text-right"><strong>&#8377;<?php echo number_format((float)$row['amount'], 2); ?></strong></td>
                            <td class="no-print">
                                <div class="btn-row">
                                    <a href="edit_expense.php?id=<?php echo (int)$row['expense_id']; ?>" class="btn btn-outline-sm">Edit</a>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this expense record?');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="expense_id" value="<?php echo (int)$row['expense_id']; ?>">
                                        <button type="submit" name="delete_expense" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr><td colspan="7" class="text-center">No expense records found.</td></tr>
                <?php } ?>
            </tbody>
        </table>
    </div>

    <div class="summary-strip">
        <span>Total Records: <?php echo count($rows); ?></span>
        <span>Total Expenses: &#8377;<?php echo number_format($totalAmt, 2); ?></span>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
