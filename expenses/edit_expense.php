<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$expense_id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : 0;
if ($expense_id <= 0) {
    header("Location: expense_list.php");
    exit;
}

$stmt = mysqli_prepare($conn, "SELECT * FROM expenses WHERE expense_id = ?");
mysqli_stmt_bind_param($stmt, "i", $expense_id);
mysqli_stmt_execute($stmt);
$expense = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$expense) {
    header("Location: expense_list.php");
    exit;
}

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $category_id = (int)($_POST['expense_category_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $amount = (float)($_POST['amount'] ?? 0);
    $expense_date = trim($_POST['expense_date'] ?? '');
    $payment_mode = trim($_POST['payment_mode'] ?? '');

    if (!verify_csrf()) {
        $message = "Invalid form token.";
        $messageType = "error";
    } elseif ($category_id <= 0 || $amount <= 0 || !is_valid_date($expense_date) || !in_array($payment_mode, ['Cash', 'UPI', 'Bank Transfer', 'Cheque'], true)) {
        $message = "Please enter valid category, positive amount, valid date, and payment mode.";
        $messageType = "error";
    } else {
        $upd = mysqli_prepare(
            $conn,
            "UPDATE expenses SET expense_category_id = ?, description = ?, amount = ?, expense_date = ?, payment_mode = ? WHERE expense_id = ?"
        );
        mysqli_stmt_bind_param($upd, "isdssi", $category_id, $description, $amount, $expense_date, $payment_mode, $expense_id);
        if (mysqli_stmt_execute($upd)) {
            header("Location: expense_list.php");
            exit;
        } else {
            $message = "Unable to update expense.";
            $messageType = "error";
        }
    }

    $expense['expense_category_id'] = $category_id;
    $expense['description'] = $description;
    $expense['amount'] = $amount;
    $expense['expense_date'] = $expense_date;
    $expense['payment_mode'] = $payment_mode;
}

$category_result = mysqli_query($conn, "SELECT * FROM expense_categories ORDER BY category_name ASC");

$pageTitle = "Edit Expense";
$pageSubtitle = "Modify recorded expense details";
$activePage = "expense_list";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card" style="max-width:760px;">
    <div class="card-header">
        <h3>Edit Expense #<?php echo (int)$expense['expense_id']; ?></h3>
        <a href="expense_list.php" class="btn btn-secondary btn-sm">&larr; Back to Expense List</a>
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
                <?php while ($cat = mysqli_fetch_assoc($category_result)) { ?>
                    <option value="<?php echo (int)$cat['expense_category_id']; ?>"
                        <?php echo ((int)$expense['expense_category_id'] === (int)$cat['expense_category_id']) ? 'selected' : ''; ?>>
                        <?php echo e($cat['category_name']); ?>
                    </option>
                <?php } ?>
            </select>
        </div>

        <div class="form-group">
            <label for="amount">Expense Amount (&#8377;) *</label>
            <input type="number" id="amount" name="amount" step="0.01" min="0.01" value="<?php echo e($expense['amount']); ?>" required>
        </div>

        <div class="form-group">
            <label for="expense_date">Expense Date *</label>
            <input type="date" id="expense_date" name="expense_date" value="<?php echo e($expense['expense_date']); ?>" required>
        </div>

        <div class="form-group">
            <label for="payment_mode">Payment Mode *</label>
            <select id="payment_mode" name="payment_mode" required>
                <?php foreach (['Cash', 'UPI', 'Bank Transfer', 'Cheque'] as $mode) { ?>
                    <option value="<?php echo $mode; ?>" <?php echo ($expense['payment_mode'] === $mode) ? 'selected' : ''; ?>>
                        <?php echo $mode; ?>
                    </option>
                <?php } ?>
            </select>
        </div>

        <div class="form-group full-width">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="3"><?php echo e($expense['description']); ?></textarea>
        </div>

        <div class="form-group full-width">
            <button type="submit" class="btn btn-primary">Update Expense</button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
