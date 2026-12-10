<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 5]);
require_once __DIR__ . "/../config/database.php";

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf()) {
        $message = "Invalid form token.";
        $messageType = "error";
    } else {
        $staff_id = (int)($_POST['staff_id'] ?? 0);
        $salary_month = trim($_POST['salary_month'] ?? '');
        $deduction_type = trim($_POST['deduction_type'] ?? '');
        $deduction_amount = (float)($_POST['deduction_amount'] ?? 0);
        $remarks = trim($_POST['remarks'] ?? '');

        if ($staff_id <= 0 || !is_valid_month($salary_month) || $deduction_type === '' || $deduction_amount <= 0) {
            $message = "Please select valid staff, salary month, deduction type, and positive deduction amount.";
            $messageType = "error";
        } else {
            // Check salary record and prevent negative net salary
            $chk = mysqli_prepare($conn, "SELECT salary_record_id, basic_salary, allowances, deductions FROM salary_records WHERE staff_id = ? AND salary_month = ?");
            mysqli_stmt_bind_param($chk, "is", $staff_id, $salary_month);
            mysqli_stmt_execute($chk);
            $sal = mysqli_fetch_assoc(mysqli_stmt_get_result($chk));

            if (!$sal) {
                $message = "Salary setup not found for this staff and month. Please configure Salary Setup first.";
                $messageType = "error";
            } else {
                $newDeductions = (float)$sal['deductions'] + $deduction_amount;
                $newNet = (float)$sal['basic_salary'] + (float)$sal['allowances'] - $newDeductions;

                if ($newNet < 0) {
                    $message = "Deduction exceeds remaining payable salary! Net salary cannot become negative.";
                    $messageType = "error";
                } else {
                    mysqli_begin_transaction($conn);
                    try {
                        $upd = mysqli_prepare($conn, "UPDATE salary_records SET deductions = ?, net_salary = ? WHERE salary_record_id = ?");
                        $recId = (int)$sal['salary_record_id'];
                        mysqli_stmt_bind_param($upd, "ddi", $newDeductions, $newNet, $recId);
                        mysqli_stmt_execute($upd);

                        $ins = mysqli_prepare(
                            $conn,
                            "INSERT INTO salary_deductions (staff_id, salary_month, deduction_type, deduction_amount, remarks) VALUES (?, ?, ?, ?, ?)"
                        );
                        mysqli_stmt_bind_param($ins, "issds", $staff_id, $salary_month, $deduction_type, $deduction_amount, $remarks);
                        mysqli_stmt_execute($ins);

                        mysqli_commit($conn);
                        $message = "Deduction of ₹" . number_format($deduction_amount, 2) . " applied successfully!";
                        $messageType = "success";
                    } catch (Throwable $ex) {
                        mysqli_rollback($conn);
                        $message = "Failed to save deduction.";
                        $messageType = "error";
                    }
                }
            }
        }
    }
}

$salaryRows = mysqli_query(
    $conn,
    "SELECT sr.staff_id, sr.salary_month, sr.net_salary, s.staff_name
     FROM salary_records sr
     INNER JOIN staff s ON sr.staff_id = s.staff_id
     ORDER BY sr.salary_month DESC, s.staff_name ASC"
);
$staffMonths = [];
$staffOptions = [];
while ($r = mysqli_fetch_assoc($salaryRows)) {
    $sid = (int)$r['staff_id'];
    $staffOptions[$sid] = $r['staff_name'];
    $staffMonths[$sid][] = [
        'month' => $r['salary_month'],
        'net' => number_format((float)$r['net_salary'], 2)
    ];
}

$deductionHistory = mysqli_query(
    $conn,
    "SELECT sd.*, s.staff_name
     FROM salary_deductions sd
     INNER JOIN staff s ON sd.staff_id = s.staff_id
     ORDER BY sd.deduction_id DESC
     LIMIT 20"
);

$pageTitle = "Salary Deductions";
$pageSubtitle = "Apply monthly salary deductions and track deduction history";
$activePage = "deduction";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>Add Salary Deduction</h3>
            <a href="salary_setup.php" class="btn btn-outline-sm">Salary Setup</a>
        </div>

        <?php if ($message !== "") { ?>
            <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'error'; ?>">
                <?php echo e($message); ?>
            </div>
        <?php } ?>

        <form method="POST">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label for="staff_id">Staff Name *</label>
                <select id="staff_id" name="staff_id" required>
                    <option value="">Select Staff (with Salary Setup)</option>
                    <?php foreach ($staffOptions as $sid => $sname) { ?>
                        <option value="<?php echo $sid; ?>"><?php echo e($sname); ?></option>
                    <?php } ?>
                </select>
            </div>

            <div class="form-group">
                <label for="salary_month">Salary Month *</label>
                <select id="salary_month" name="salary_month" required>
                    <option value="">Select Salary Month</option>
                </select>
            </div>

            <div class="form-group">
                <label for="deduction_type">Deduction Type *</label>
                <select id="deduction_type" name="deduction_type" required>
                    <option value="">Select Deduction Type</option>
                    <option value="Late Coming">Late Coming</option>
                    <option value="Leave Deduction">Leave Deduction</option>
                    <option value="Advance Salary">Advance Salary</option>
                    <option value="Tax / PF">Tax / PF</option>
                    <option value="Other">Other</option>
                </select>
            </div>

            <div class="form-group">
                <label for="deduction_amount">Deduction Amount (&#8377;) *</label>
                <input type="number" id="deduction_amount" name="deduction_amount" min="0.01" step="0.01" placeholder="e.g. 500.00" required>
            </div>

            <div class="form-group">
                <label for="remarks">Remarks</label>
                <textarea id="remarks" name="remarks" rows="3" placeholder="Enter reason for deduction"></textarea>
            </div>

            <button type="submit" class="btn btn-primary">Save Deduction</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Deduction History</h3>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Staff</th>
                        <th>Month</th>
                        <th>Type</th>
                        <th class="text-right">Amount</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($deductionHistory && mysqli_num_rows($deductionHistory) > 0) { ?>
                        <?php while ($d = mysqli_fetch_assoc($deductionHistory)) { ?>
                            <tr>
                                <td><strong><?php echo e($d['staff_name']); ?></strong></td>
                                <td><?php echo e($d['salary_month']); ?></td>
                                <td><span class="badge badge-warning"><?php echo e($d['deduction_type']); ?></span></td>
                                <td class="text-right">&#8377;<?php echo number_format((float)$d['deduction_amount'], 2); ?></td>
                                <td><?php echo e($d['remarks'] ?: '-'); ?></td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr><td colspan="5" class="text-center">No deduction records found.</td></tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
const staffMonthsMap = <?php echo json_encode($staffMonths, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
const staffSel = document.getElementById("staff_id");
const monthSel = document.getElementById("salary_month");

staffSel.addEventListener("change", function () {
    monthSel.innerHTML = '<option value="">Select Salary Month</option>';
    const list = staffMonthsMap[this.value] || [];
    list.forEach(function (item) {
        const opt = document.createElement("option");
        opt.value = item.month;
        opt.textContent = item.month + " (Current Net: ₹" + item.net + ")";
        monthSel.appendChild(opt);
    });
});
</script>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
