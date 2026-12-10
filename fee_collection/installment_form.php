<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$message = "";
$messageType = "";

// Delete installment if not referenced in fee_collections
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['delete_installment'])) {
    if (!verify_csrf()) {
        $message = "Invalid form token.";
        $messageType = "error";
    } else {
        $delId = (int)($_POST['installment_id'] ?? 0);
        $usedStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM fee_collections WHERE installment_id = ?");
        mysqli_stmt_bind_param($usedStmt, "i", $delId);
        mysqli_stmt_execute($usedStmt);
        $usedCnt = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($usedStmt))['cnt'] ?? 0);

        if ($usedCnt > 0) {
            $message = "Cannot delete this installment because fee payments are already linked to it.";
            $messageType = "error";
        } else {
            $dStmt = mysqli_prepare($conn, "DELETE FROM fee_installments WHERE installment_id = ?");
            mysqli_stmt_bind_param($dStmt, "i", $delId);
            if (mysqli_stmt_execute($dStmt)) {
                $message = "Installment deleted successfully.";
                $messageType = "success";
            } else {
                $message = "Unable to delete installment.";
                $messageType = "error";
            }
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['save_installment'])) {
    $fee_structure_id = (int)($_POST['fee_structure_id'] ?? 0);
    $installment_name = trim($_POST['installment_name'] ?? '');
    $amount = (float)($_POST['amount'] ?? 0);
    $due_date = trim($_POST['due_date'] ?? '');

    if (!verify_csrf()) {
        $message = "Invalid form token.";
        $messageType = "error";
    } elseif ($fee_structure_id <= 0 || $installment_name === '' || $amount <= 0 || !is_valid_date($due_date)) {
        $message = "Please select a fee structure and enter a valid installment name, amount (> 0), and due date.";
        $messageType = "error";
    } else {
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO fee_installments (fee_structure_id, installment_name, amount, due_date) VALUES (?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "isds", $fee_structure_id, $installment_name, $amount, $due_date);

        if (mysqli_stmt_execute($stmt)) {
            $message = "Installment added successfully!";
            $messageType = "success";
        } else {
            $message = "Error saving installment: " . mysqli_error($conn);
            $messageType = "error";
        }
    }
}

$structures = mysqli_query(
    $conn,
    "SELECT fs.fee_structure_id, fs.total_fees, c.course_name, c.course_code
     FROM fee_structures fs
     INNER JOIN courses c ON fs.course_id = c.course_id
     ORDER BY c.course_name ASC"
);

$installments = mysqli_query(
    $conn,
    "SELECT fi.installment_id, fi.fee_structure_id, fi.installment_name, fi.amount, fi.due_date,
            c.course_name, fs.total_fees
     FROM fee_installments fi
     INNER JOIN fee_structures fs ON fi.fee_structure_id = fs.fee_structure_id
     INNER JOIN courses c ON fs.course_id = c.course_id
     ORDER BY fi.fee_structure_id ASC, fi.due_date ASC, fi.installment_id ASC"
);

$pageTitle = "Fee Installments";
$pageSubtitle = "Configure and review course fee installment schedules";
$activePage = "installment_form";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>Add Installment Plan</h3>
        </div>

        <?php if ($message !== "") { ?>
            <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'error'; ?>">
                <?php echo e($message); ?>
            </div>
        <?php } ?>

        <form method="POST">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label for="fee_structure_id">Course Fee Structure *</label>
                <select id="fee_structure_id" name="fee_structure_id" required>
                    <option value="">Select Fee Structure</option>
                    <?php while ($fs = mysqli_fetch_assoc($structures)) { ?>
                        <option value="<?php echo (int)$fs['fee_structure_id']; ?>">
                            <?php echo e('#' . $fs['fee_structure_id'] . ' - ' . $fs['course_name'] . ' (₹' . number_format((float)$fs['total_fees'], 2) . ')'); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>

            <div class="form-group">
                <label for="installment_name">Installment Name *</label>
                <input type="text" id="installment_name" name="installment_name" placeholder="e.g. First Installment" required>
            </div>

            <div class="form-group">
                <label for="amount">Installment Amount (&#8377;) *</label>
                <input type="number" id="amount" name="amount" step="0.01" min="1" placeholder="e.g. 2500.00" required>
            </div>

            <div class="form-group">
                <label for="due_date">Due Date *</label>
                <input type="date" id="due_date" name="due_date" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <button type="submit" name="save_installment" class="btn btn-primary">Save Installment</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Configured Installments</h3>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Course</th>
                        <th>Installment</th>
                        <th class="text-right">Amount</th>
                        <th>Due Date</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($installments && mysqli_num_rows($installments) > 0) { ?>
                        <?php while ($row = mysqli_fetch_assoc($installments)) { ?>
                            <tr>
                                <td><?php echo (int)$row['installment_id']; ?></td>
                                <td><?php echo e($row['course_name']); ?></td>
                                <td><strong><?php echo e($row['installment_name']); ?></strong></td>
                                <td class="text-right">&#8377;<?php echo number_format((float)$row['amount'], 2); ?></td>
                                <td><?php echo e($row['due_date'] ?: '-'); ?></td>
                                <td>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this installment?');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="installment_id" value="<?php echo (int)$row['installment_id']; ?>">
                                        <button type="submit" name="delete_installment" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr><td colspan="6" class="text-center">No installments configured yet.</td></tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
