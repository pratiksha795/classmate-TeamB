<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$message = "";
$messageType = "";
$preselectStudentId = isset($_GET['student_id']) && is_numeric($_GET['student_id']) ? (int)$_GET['student_id'] : 0;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf()) {
        $message = "Invalid form token.";
        $messageType = "error";
    } elseif (isset($_POST['save_followup'])) {
        $studentId = (int)($_POST['student_id'] ?? 0);
        $pendingAmount = (float)($_POST['pending_amount'] ?? 0);
        $followupDate = trim($_POST['follow_up_date'] ?? '');
        $followupStatus = trim($_POST['followup_status'] ?? '');
        $remarks = trim($_POST['remarks'] ?? '');

        if ($studentId <= 0 || $pendingAmount < 0 || !is_valid_date($followupDate) || !in_array($followupStatus, ['Pending', 'Contacted', 'Promised', 'Paid'], true)) {
            $message = "Please fill in valid student, amount (>= 0), follow-up date, and status.";
            $messageType = "error";
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO dues_followups (student_id, pending_amount, follow_up_date, followup_status, remarks) VALUES (?, ?, ?, ?, ?)"
            );
            mysqli_stmt_bind_param($stmt, "idsss", $studentId, $pendingAmount, $followupDate, $followupStatus, $remarks);
            if (mysqli_stmt_execute($stmt)) {
                $message = "Dues follow-up saved successfully!";
                $messageType = "success";
            } else {
                $message = "Error saving follow-up.";
                $messageType = "error";
            }
        }
    } elseif (isset($_POST['update_status'])) {
        $fid = (int)($_POST['dues_followup_id'] ?? 0);
        $newStatus = trim($_POST['new_status'] ?? '');
        if ($fid > 0 && in_array($newStatus, ['Pending', 'Contacted', 'Promised', 'Paid'], true)) {
            $uStmt = mysqli_prepare($conn, "UPDATE dues_followups SET followup_status = ? WHERE dues_followup_id = ?");
            mysqli_stmt_bind_param($uStmt, "si", $newStatus, $fid);
            if (mysqli_stmt_execute($uStmt)) {
                $message = "Follow-up status updated.";
                $messageType = "success";
            }
        }
    }
}

// Fetch students with computed pending amounts
$studentsRes = mysqli_query(
    $conn,
    "SELECT s.student_id, s.student_code, s.student_name, s.mobile_number,
            GREATEST(0, COALESCE(fs.total_fees, c.fees, 0) - COALESCE(paid.total_paid, 0)) AS pending_amount
     FROM students s
     INNER JOIN courses c ON s.course_id = c.course_id
     LEFT JOIN (
         SELECT course_id, MAX(fee_structure_id) AS latest_id
         FROM fee_structures GROUP BY course_id
     ) fs_latest ON fs_latest.course_id = c.course_id
     LEFT JOIN fee_structures fs ON fs.fee_structure_id = fs_latest.latest_id
     LEFT JOIN (
         SELECT student_id, SUM(payment_amount) AS total_paid
         FROM fee_collections GROUP BY student_id
     ) paid ON paid.student_id = s.student_id
     ORDER BY s.student_name ASC"
);
$studentsList = [];
while ($st = mysqli_fetch_assoc($studentsRes)) {
    $studentsList[] = $st;
}

$followupsRes = mysqli_query(
    $conn,
    "SELECT df.*, s.student_code, s.student_name, s.mobile_number
     FROM dues_followups df
     INNER JOIN students s ON df.student_id = s.student_id
     ORDER BY df.follow_up_date DESC, df.dues_followup_id DESC"
);

$pageTitle = "Dues Follow-up";
$pageSubtitle = "Schedule and track fee due reminders with students and parents";
$activePage = "dues_followup";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>Record Dues Follow-up</h3>
            <a href="pending_fees.php" class="btn btn-outline-sm">Pending Fees</a>
        </div>

        <?php if ($message !== "") { ?>
            <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'error'; ?>">
                <?php echo e($message); ?>
            </div>
        <?php } ?>

        <form method="POST">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label for="student_id">Student *</label>
                <select id="student_id" name="student_id" required>
                    <option value="">Select Student</option>
                    <?php foreach ($studentsList as $st) { ?>
                        <option value="<?php echo (int)$st['student_id']; ?>"
                                data-pending="<?php echo e(number_format((float)$st['pending_amount'], 2, '.', '')); ?>"
                                <?php echo $preselectStudentId === (int)$st['student_id'] ? 'selected' : ''; ?>>
                            <?php echo e($st['student_code'] . ' - ' . $st['student_name'] . ' (Due: ₹' . number_format((float)$st['pending_amount'], 2) . ')'); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>

            <div class="form-group">
                <label for="pending_amount">Pending Amount (&#8377;) *</label>
                <input type="number" id="pending_amount" name="pending_amount" step="0.01" min="0" placeholder="Enter pending amount" required>
            </div>

            <div class="form-group">
                <label for="follow_up_date">Follow-up Date *</label>
                <input type="date" id="follow_up_date" name="follow_up_date" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <div class="form-group">
                <label for="followup_status">Follow-up Status *</label>
                <select id="followup_status" name="followup_status" required>
                    <option value="Pending">Pending</option>
                    <option value="Contacted">Contacted</option>
                    <option value="Promised">Promised</option>
                    <option value="Paid">Paid</option>
                </select>
            </div>

            <div class="form-group">
                <label for="remarks">Remarks / Notes</label>
                <textarea id="remarks" name="remarks" rows="3" placeholder="Enter call notes or payment commitment..."></textarea>
            </div>

            <button type="submit" name="save_followup" class="btn btn-primary">Save Follow-up</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Follow-up History</h3>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Student</th>
                        <th class="text-right">Pending</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($followupsRes && mysqli_num_rows($followupsRes) > 0) { ?>
                        <?php while ($row = mysqli_fetch_assoc($followupsRes)) { ?>
                            <tr>
                                <td>
                                    <strong><?php echo e($row['student_name']); ?></strong><br>
                                    <small style="color:#6b7b7a;"><?php echo e($row['student_code'] . ' • ' . $row['mobile_number']); ?></small>
                                </td>
                                <td class="text-right">&#8377;<?php echo number_format((float)$row['pending_amount'], 2); ?></td>
                                <td><?php echo e($row['follow_up_date']); ?></td>
                                <td>
                                    <form method="POST" style="display:flex;gap:6px;align-items:center;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="dues_followup_id" value="<?php echo (int)$row['dues_followup_id']; ?>">
                                        <select name="new_status" style="padding:4px 8px;font-size:12px;width:auto;" onchange="this.form.submit()">
                                            <?php foreach (['Pending', 'Contacted', 'Promised', 'Paid'] as $stOpt) { ?>
                                                <option value="<?php echo $stOpt; ?>" <?php echo $row['followup_status'] === $stOpt ? 'selected' : ''; ?>><?php echo $stOpt; ?></option>
                                            <?php } ?>
                                        </select>
                                        <input type="hidden" name="update_status" value="1">
                                    </form>
                                </td>
                                <td><?php echo e($row['remarks'] ?: '-'); ?></td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr><td colspan="5" class="text-center">No follow-ups recorded yet.</td></tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const sel = document.getElementById("student_id");
    const amt = document.getElementById("pending_amount");
    function syncDue() {
        const opt = sel.options[sel.selectedIndex];
        if (opt && opt.dataset.pending !== undefined) {
            amt.value = opt.dataset.pending;
        }
    }
    sel.addEventListener("change", syncDue);
    if (sel.value) syncDue();
});
</script>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
