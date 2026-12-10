<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$message = "";
$messageType = "";
$editRow = null;

if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $eStmt = mysqli_prepare($conn, "SELECT * FROM fee_structures WHERE fee_structure_id = ?");
    mysqli_stmt_bind_param($eStmt, "i", $editId);
    mysqli_stmt_execute($eStmt);
    $editRow = mysqli_fetch_assoc(mysqli_stmt_get_result($eStmt));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf()) {
        $message = "Invalid form token.";
        $messageType = "error";
    } else {
        $fsId = (int)($_POST['fee_structure_id'] ?? 0);
        $courseId = (int)($_POST['course_id'] ?? 0);
        $totalFees = (float)($_POST['total_fees'] ?? -1);
        $feeDetails = trim($_POST['fee_details'] ?? '');
        $effectiveDate = trim($_POST['effective_date'] ?? '');

        if ($courseId <= 0 || $totalFees <= 0 || !is_valid_date($effectiveDate)) {
            $message = "Please select a course, enter a valid fee amount (> 0), and select an effective date.";
            $messageType = "error";
        } else {
            if ($fsId > 0) {
                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE fee_structures SET course_id = ?, total_fees = ?, fee_details = ?, effective_date = ? WHERE fee_structure_id = ?"
                );
                mysqli_stmt_bind_param($stmt, "idssi", $courseId, $totalFees, $feeDetails, $effectiveDate, $fsId);
                if (mysqli_stmt_execute($stmt)) {
                    $cUpd = mysqli_prepare($conn, "UPDATE courses SET fees = ? WHERE course_id = ?");
                    mysqli_stmt_bind_param($cUpd, "di", $totalFees, $courseId);
                    mysqli_stmt_execute($cUpd);
                    header("Location: course_fees.php?updated=1");
                    exit;
                } else {
                    $message = "Error updating fee structure.";
                    $messageType = "error";
                }
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO fee_structures (course_id, total_fees, fee_details, effective_date) VALUES (?, ?, ?, ?)"
                );
                mysqli_stmt_bind_param($stmt, "idss", $courseId, $totalFees, $feeDetails, $effectiveDate);
                if (mysqli_stmt_execute($stmt)) {
                    $cUpd = mysqli_prepare($conn, "UPDATE courses SET fees = ? WHERE course_id = ?");
                    mysqli_stmt_bind_param($cUpd, "di", $totalFees, $courseId);
                    mysqli_stmt_execute($cUpd);
                    $message = "Fee structure added successfully!";
                    $messageType = "success";
                } else {
                    $message = "Error adding fee structure.";
                    $messageType = "error";
                }
            }
        }
    }
}

if (isset($_GET['updated'])) {
    $message = "Fee structure updated successfully!";
    $messageType = "success";
}

$coursesRes = mysqli_query($conn, "SELECT course_id, course_code, course_name, duration, status FROM courses ORDER BY course_name ASC");
$coursesList = [];
while ($c = mysqli_fetch_assoc($coursesRes)) {
    $coursesList[] = $c;
}

$structuresRes = mysqli_query(
    $conn,
    "SELECT fs.fee_structure_id, fs.course_id, fs.total_fees, fs.fee_details, fs.effective_date,
            c.course_code, c.course_name, c.duration, c.status,
            (SELECT COUNT(*) FROM fee_installments fi WHERE fi.fee_structure_id = fs.fee_structure_id) AS installment_count
     FROM fee_structures fs
     INNER JOIN courses c ON fs.course_id = c.course_id
     ORDER BY fs.fee_structure_id DESC"
);

$pageTitle = "Fee Structure";
$pageSubtitle = "Define and edit course-wise fee structures";
$activePage = "course_fees";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3><?php echo $editRow ? 'Edit Fee Structure #' . (int)$editRow['fee_structure_id'] : 'Add Fee Structure per Course'; ?></h3>
            <?php if ($editRow) { ?>
                <a href="course_fees.php" class="btn btn-secondary btn-sm">Cancel Edit</a>
            <?php } ?>
        </div>

        <?php if ($message !== "") { ?>
            <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'error'; ?>">
                <?php echo e($message); ?>
            </div>
        <?php } ?>

        <form method="POST">
            <?php echo csrf_field(); ?>
            <?php if ($editRow) { ?>
                <input type="hidden" name="fee_structure_id" value="<?php echo (int)$editRow['fee_structure_id']; ?>">
            <?php } ?>

            <div class="form-group">
                <label for="course_id">Course *</label>
                <select id="course_id" name="course_id" required>
                    <option value="">Select Course</option>
                    <?php foreach ($coursesList as $c) { ?>
                        <option value="<?php echo (int)$c['course_id']; ?>"
                            <?php echo ($editRow && (int)$editRow['course_id'] === (int)$c['course_id']) ? 'selected' : ''; ?>>
                            <?php echo e(($c['course_code'] ? $c['course_code'] . ' - ' : '') . $c['course_name'] . ' (' . $c['duration'] . ')'); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>

            <div class="form-group">
                <label for="total_fees">Total Course Fees (&#8377;) *</label>
                <input type="number" id="total_fees" name="total_fees" step="0.01" min="1"
                       value="<?php echo $editRow ? e($editRow['total_fees']) : ''; ?>" placeholder="e.g. 12000.00" required>
            </div>

            <div class="form-group">
                <label for="effective_date">Effective Date *</label>
                <input type="date" id="effective_date" name="effective_date"
                       value="<?php echo $editRow ? e($editRow['effective_date']) : date('Y-m-d'); ?>" required>
            </div>

            <div class="form-group">
                <label for="fee_details">Fee Details / Breakdown</label>
                <textarea id="fee_details" name="fee_details" rows="3" placeholder="Tuition fee, lab charges, study material..."><?php echo $editRow ? e($editRow['fee_details']) : ''; ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary">
                <?php echo $editRow ? 'Update Fee Structure' : 'Save Fee Structure'; ?>
            </button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Course Fee Structures</h3>
            <a href="<?php echo e(BASE_URL); ?>/fee_collection/installment_form.php" class="btn btn-outline-sm">Manage Installments</a>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Course</th>
                        <th>Total Fees</th>
                        <th>Effective Date</th>
                        <th>Installments</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($structuresRes && mysqli_num_rows($structuresRes) > 0) { ?>
                        <?php while ($row = mysqli_fetch_assoc($structuresRes)) { ?>
                            <tr>
                                <td><?php echo (int)$row['fee_structure_id']; ?></td>
                                <td>
                                    <strong><?php echo e($row['course_name']); ?></strong><br>
                                    <small style="color:#6b7b7a;"><?php echo e($row['course_code'] . ' • ' . ($row['fee_details'] ?: 'Standard')); ?></small>
                                </td>
                                <td><strong style="color:#0F9D91;">&#8377;<?php echo number_format((float)$row['total_fees'], 2); ?></strong></td>
                                <td><?php echo e($row['effective_date'] ?: '-'); ?></td>
                                <td><span class="badge badge-info"><?php echo (int)$row['installment_count']; ?> Plan(s)</span></td>
                                <td>
                                    <a href="course_fees.php?edit=<?php echo (int)$row['fee_structure_id']; ?>" class="btn btn-outline-sm">Edit</a>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr><td colspan="6" class="text-center">No fee structures configured yet.</td></tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
