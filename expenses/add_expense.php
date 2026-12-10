<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['save_expense'])) {
    $category_id = (int)($_POST['expense_category_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $amount = (float)($_POST['amount'] ?? 0);
    $expense_date = trim($_POST['expense_date'] ?? '');
    $payment_mode = trim($_POST['payment_mode'] ?? '');

    if (!verify_csrf()) {
        $message = "Invalid form token.";
        $messageType = "error";
    } elseif ($category_id <= 0 || $amount <= 0 || !is_valid_date($expense_date) || !in_array($payment_mode, ['Cash', 'UPI', 'Bank Transfer', 'Cheque'], true)) {
        $message = "Please select a valid category, positive amount, valid date, and payment mode.";
        $messageType = "error";
    } else {
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO expenses (expense_category_id, description, amount, expense_date, payment_mode) VALUES (?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "isdss", $category_id, $description, $amount, $expense_date, $payment_mode);
        if (mysqli_stmt_execute($stmt)) {
            $message = "Expense saved successfully!";
            $messageType = "success";
        } else {
            $message = "Error saving expense: " . mysqli_error($conn);
            $messageType = "error";
        }
    }
}

$category_result = mysqli_query($conn, "SELECT * FROM expense_categories ORDER BY category_name ASC");

$pageTitle = "Add Expense";
$pageSubtitle = "Record operational expenses for the coaching center";
$activePage = "add_expense";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card" style="max-width:760px;">
    <div class="card-header">
        <h3>Add New Expense</h3>
        <a href="expense_list.php" class="btn btn-outline-sm">View Expense List</a>
    </div>

    <?php if ($message !== "") { ?>
        <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'error'; ?>">
            <?php echo e($message); ?>
        </div>
    <?php } ?>

    <form method="POST" class="form-grid">
        <?php echo csrf_field(); ?>

        <div class="form-group">
            <label for="expense_category_id">Expense Category *</label>
            <select id="expense_category_id" name="expense_category_id" required>
                <option value="">Select Category</option>
                <?php if ($category_result) { while ($cat = mysqli_fetch_assoc($category_result)) { ?>
                    <option value="<?php echo (int)$cat['expense_category_id']; ?>">
                        <?php echo e($cat['category_name']); ?>
                    </option>
                <?php } } ?>
            </select>
        </div>

        <div class="form-group">
            <label for="amount">Expense Amount (&#8377;) *</label>
            <input type="number" id="amount" name="amount" step="0.01" min="0.01" placeholder="Enter amount" required>
        </div>

        <div class="form-group">
            <label for="expense_date">Expense Date *</label>
            <input type="date" id="expense_date" name="expense_date" value="<?php echo date('Y-m-d'); ?>" required>
        </div>

        <div class="form-group">
            <label for="payment_mode">Payment Mode *</label>
            <select id="payment_mode" name="payment_mode" required>
                <option value="">Select Payment Mode</option>
                <option value="Cash">Cash</option>
                <option value="UPI">UPI</option>
                <option value="Bank Transfer">Bank Transfer</option>
                <option value="Cheque">Cheque</option>
            </select>
        </div>

        <div class="form-group full-width">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="3" placeholder="Enter expense description"></textarea>
        </div>

        <div class="form-group full-width">
            <button type="submit" name="save_expense" class="btn btn-primary">Save Expense</button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
