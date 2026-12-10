<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$message = "";
$messageType = "";
$editCat = null;

if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $eStmt = mysqli_prepare($conn, "SELECT * FROM expense_categories WHERE expense_category_id = ?");
    mysqli_stmt_bind_param($eStmt, "i", $eid);
    mysqli_stmt_execute($eStmt);
    $editCat = mysqli_fetch_assoc(mysqli_stmt_get_result($eStmt));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf()) {
        $message = "Invalid form token.";
        $messageType = "error";
    } elseif (isset($_POST['save_category'])) {
        $catId = (int)($_POST['expense_category_id'] ?? 0);
        $catName = trim($_POST['category_name'] ?? '');

        if ($catName === '' || strlen($catName) > 100) {
            $message = "Please enter a valid category name (1-100 characters).";
            $messageType = "error";
        } else {
            $dupStmt = mysqli_prepare($conn, "SELECT expense_category_id FROM expense_categories WHERE LOWER(category_name) = LOWER(?) AND expense_category_id != ?");
            mysqli_stmt_bind_param($dupStmt, "si", $catName, $catId);
            mysqli_stmt_execute($dupStmt);
            if (mysqli_num_rows(mysqli_stmt_get_result($dupStmt)) > 0) {
                $message = "Expense category '" . $catName . "' already exists.";
                $messageType = "error";
            } else {
                if ($catId > 0) {
                    $stmt = mysqli_prepare($conn, "UPDATE expense_categories SET category_name = ? WHERE expense_category_id = ?");
                    mysqli_stmt_bind_param($stmt, "si", $catName, $catId);
                    if (mysqli_stmt_execute($stmt)) {
                        header("Location: expense_categories.php?updated=1");
                        exit;
                    } else {
                        $message = "Error updating category.";
                        $messageType = "error";
                    }
                } else {
                    $stmt = mysqli_prepare($conn, "INSERT INTO expense_categories (category_name) VALUES (?)");
                    mysqli_stmt_bind_param($stmt, "s", $catName);
                    if (mysqli_stmt_execute($stmt)) {
                        $message = "Expense category added successfully!";
                        $messageType = "success";
                    } else {
                        $message = "Error adding category.";
                        $messageType = "error";
                    }
                }
            }
        }
    } elseif (isset($_POST['delete_category'])) {
        $delId = (int)($_POST['expense_category_id'] ?? 0);
        $usedStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM expenses WHERE expense_category_id = ?");
        mysqli_stmt_bind_param($usedStmt, "i", $delId);
        mysqli_stmt_execute($usedStmt);
        $cnt = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($usedStmt))['cnt'] ?? 0);

        if ($cnt > 0) {
            $message = "Cannot delete category because " . $cnt . " expense(s) are linked to it.";
            $messageType = "error";
        } else {
            $dStmt = mysqli_prepare($conn, "DELETE FROM expense_categories WHERE expense_category_id = ?");
            mysqli_stmt_bind_param($dStmt, "i", $delId);
            if (mysqli_stmt_execute($dStmt)) {
                $message = "Category deleted successfully.";
                $messageType = "success";
            } else {
                $message = "Unable to delete category.";
                $messageType = "error";
            }
        }
    }
}

if (isset($_GET['updated'])) {
    $message = "Expense category updated successfully!";
    $messageType = "success";
}

$catsRes = mysqli_query(
    $conn,
    "SELECT ec.expense_category_id, ec.category_name,
            COUNT(e.expense_id) AS expense_count,
            COALESCE(SUM(e.amount), 0) AS total_spent
     FROM expense_categories ec
     LEFT JOIN expenses e ON ec.expense_category_id = e.expense_category_id
     GROUP BY ec.expense_category_id, ec.category_name
     ORDER BY ec.category_name ASC"
);

$pageTitle = "Expense Categories";
$pageSubtitle = "Create and manage coaching center expense categories";
$activePage = "expense_categories";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3><?php echo $editCat ? 'Edit Category #' . (int)$editCat['expense_category_id'] : 'Add Expense Category'; ?></h3>
            <?php if ($editCat) { ?>
                <a href="expense_categories.php" class="btn btn-secondary btn-sm">Cancel</a>
            <?php } ?>
        </div>

        <?php if ($message !== "") { ?>
            <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'error'; ?>">
                <?php echo e($message); ?>
            </div>
        <?php } ?>

        <form method="POST">
            <?php echo csrf_field(); ?>
            <?php if ($editCat) { ?>
                <input type="hidden" name="expense_category_id" value="<?php echo (int)$editCat['expense_category_id']; ?>">
            <?php } ?>
            <div class="form-group">
                <label for="category_name">Category Name *</label>
                <input type="text" id="category_name" name="category_name"
                       value="<?php echo $editCat ? e($editCat['category_name']) : ''; ?>"
                       placeholder="e.g. Electricity, Rent, Stationery" required>
            </div>
            <button type="submit" name="save_category" class="btn btn-primary">
                <?php echo $editCat ? 'Update Category' : 'Add Category'; ?>
            </button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Category List</h3>
            <a href="add_expense.php" class="btn btn-outline-sm">+ Add Expense</a>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Category Name</th>
                        <th class="text-center">Entries</th>
                        <th class="text-right">Total Spent</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($catsRes && mysqli_num_rows($catsRes) > 0) { ?>
                        <?php while ($row = mysqli_fetch_assoc($catsRes)) { ?>
                            <tr>
                                <td><?php echo (int)$row['expense_category_id']; ?></td>
                                <td><strong><?php echo e($row['category_name']); ?></strong></td>
                                <td class="text-center"><span class="badge badge-info"><?php echo (int)$row['expense_count']; ?></span></td>
                                <td class="text-right">&#8377;<?php echo number_format((float)$row['total_spent'], 2); ?></td>
                                <td>
                                    <div class="btn-row">
                                        <a href="expense_categories.php?edit=<?php echo (int)$row['expense_category_id']; ?>" class="btn btn-outline-sm">Edit</a>
                                        <?php if ((int)$row['expense_count'] === 0) { ?>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this category?');">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="expense_category_id" value="<?php echo (int)$row['expense_category_id']; ?>">
                                                <button type="submit" name="delete_category" class="btn btn-danger btn-sm">Delete</button>
                                            </form>
                                        <?php } ?>
                                    </div>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr><td colspan="5" class="text-center">No expense categories found.</td></tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
