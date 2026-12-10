<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4, 5]);
require_once __DIR__ . "/../config/database.php";

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf()) {
        $message = "Invalid form token.";
        $messageType = "error";
    } elseif (isset($_POST['save_payment'])) {
        $staff_id = (int)($_POST['staff_id'] ?? 0);
        $payment_date = trim($_POST['payment_date'] ?? '');
        $payment_month = trim($_POST['payment_month'] ?? '');
        $amount = (float)($_POST['amount'] ?? 0);
        $payment_mode = trim($_POST['payment_mode'] ?? '');
        $payment_status = trim($_POST['payment_status'] ?? '');
        $approval_status = trim($_POST['approval_status'] ?? '');

        if (
            $staff_id <= 0 ||
            !is_valid_date($payment_date) ||
            !is_valid_month($payment_month) ||
            $amount <= 0 ||
            !in_array($payment_mode, ['Cash', 'Bank Transfer', 'UPI', 'Cheque'], true) ||
            !in_array($payment_status, ['Paid', 'Pending'], true) ||
            !in_array($approval_status, ['Approved', 'Pending', 'Rejected'], true)
        ) {
            $message = "Please fill in all salary payment fields with valid values.";
            $messageType = "error";
        } else {
            // Prevent duplicate paid salary record for same staff & month
            $dup = mysqli_prepare(
                $conn,
                "SELECT salary_payment_id FROM salary_payments WHERE staff_id = ? AND payment_month = ? AND payment_status = 'Paid'"
            );
            mysqli_stmt_bind_param($dup, "is", $staff_id, $payment_month);
            mysqli_stmt_execute($dup);
            if ($payment_status === 'Paid' && mysqli_num_rows(mysqli_stmt_get_result($dup)) > 0) {
                $message = "A Paid salary payment already exists for this staff member in " . $payment_month . ".";
                $messageType = "error";
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO salary_payments
                     (staff_id, payment_date, amount, payment_month, payment_mode, payment_status, approval_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                mysqli_stmt_bind_param($stmt, "isdssss", $staff_id, $payment_date, $amount, $payment_month, $payment_mode, $payment_status, $approval_status);
                if (mysqli_stmt_execute($stmt)) {
                    $message = "Salary payment record saved successfully!";
                    $messageType = "success";
                } else {
                    $message = "Error saving salary payment: " . mysqli_error($conn);
                    $messageType = "error";
                }
            }
        }
    } elseif (isset($_POST['mark_paid'])) {
        $pid = (int)($_POST['salary_payment_id'] ?? 0);
        if ($pid > 0) {
            $uStmt = mysqli_prepare($conn, "UPDATE salary_payments SET payment_status = 'Paid', approval_status = 'Approved' WHERE salary_payment_id = ?");
            mysqli_stmt_bind_param($uStmt, "i", $pid);
            if (mysqli_stmt_execute($uStmt)) {
                $message = "Salary payment #" . $pid . " marked as Paid & Approved.";
                $messageType = "success";
            }
        }
    }
}

$staff_query = mysqli_query($conn, "SELECT staff_id, staff_name, designation FROM staff ORDER BY staff_name ASC");
$salaryLookupRes = mysqli_query($conn, "SELECT staff_id, salary_month, net_salary FROM salary_records");
$salaryLookup = [];
while ($sr = mysqli_fetch_assoc($salaryLookupRes)) {
    $salaryLookup[$sr['staff_id'] . '_' . $sr['salary_month']] = (float)$sr['net_salary'];
}

$paymentsRes = mysqli_query(
    $conn,
    "SELECT sp.*, s.staff_name, s.designation
     FROM salary_payments sp
     INNER JOIN staff s ON sp.staff_id = s.staff_id
     ORDER BY sp.payment_date DESC, sp.salary_payment_id DESC"
);

$pageTitle = "Salary Payment Record";
$pageSubtitle = "Record, approve and track staff salary disbursements";
$activePage = "salary_payment_record";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>Record Salary Payment</h3>
            <a href="salary_report.php" class="btn btn-outline-sm">Salary Report</a>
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
                    <option value="">Select Staff</option>
                    <?php while ($staff = mysqli_fetch_assoc($staff_query)) { ?>
                        <option value="<?php echo (int)$staff['staff_id']; ?>">
                            <?php echo e($staff['staff_name'] . ' (' . $staff['designation'] . ')'); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>

            <div class="form-group">
                <label for="payment_month">Payment Month *</label>
                <input type="month" id="payment_month" name="payment_month" value="<?php echo date('Y-m'); ?>" required>
            </div>

            <div class="form-group">
                <label for="payment_date">Payment Date *</label>
                <input type="date" id="payment_date" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <div class="form-group">
                <label for="amount">Payment Amount (&#8377;) *</label>
                <input type="number" id="amount" name="amount" step="0.01" min="0.01" placeholder="Enter amount" required>
            </div>

            <div class="form-group">
                <label for="payment_mode">Payment Mode *</label>
                <select id="payment_mode" name="payment_mode" required>
                    <option value="">Select Payment Mode</option>
                    <option value="Cash">Cash</option>
                    <option value="Bank Transfer">Bank Transfer</option>
                    <option value="UPI">UPI</option>
                    <option value="Cheque">Cheque</option>
                </select>
            </div>

            <div class="form-group">
                <label for="payment_status">Payment Status *</label>
                <select id="payment_status" name="payment_status" required>
                    <option value="Paid">Paid</option>
                    <option value="Pending">Pending</option>
                </select>
            </div>

            <div class="form-group">
                <label for="approval_status">Approval Status *</label>
                <select id="approval_status" name="approval_status" required>
                    <option value="Approved">Approved</option>
                    <option value="Pending">Pending</option>
                    <option value="Rejected">Rejected</option>
                </select>
            </div>

            <button type="submit" name="save_payment" class="btn btn-primary">Save Payment</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Salary Payment History</h3>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Staff</th>
                        <th>Month / Date</th>
                        <th>Mode</th>
                        <th class="text-right">Amount</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($paymentsRes && mysqli_num_rows($paymentsRes) > 0) { ?>
                        <?php while ($p = mysqli_fetch_assoc($paymentsRes)) { ?>
                            <tr>
                                <td><strong><?php echo e($p['staff_name']); ?></strong><br><small style="color:#6b7b7a;"><?php echo e($p['designation']); ?></small></td>
                                <td><?php echo e($p['payment_month']); ?><br><small><?php echo e($p['payment_date']); ?></small></td>
                                <td><?php echo e($p['payment_mode']); ?></td>
                                <td class="text-right"><strong>&#8377;<?php echo number_format((float)$p['amount'], 2); ?></strong></td>
                                <td>
                                    <span class="badge <?php echo $p['payment_status'] === 'Paid' ? 'badge-success' : 'badge-warning'; ?>">
                                        <?php echo e($p['payment_status']); ?>
                                    </span>
                                    <br>
                                    <small style="color:#6b7b7a;"><?php echo e($p['approval_status']); ?></small>
                                </td>
                                <td>
                                    <?php if ($p['payment_status'] !== 'Paid') { ?>
                                        <form method="POST" style="display:inline;">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="salary_payment_id" value="<?php echo (int)$p['salary_payment_id']; ?>">
                                            <button type="submit" name="mark_paid" class="btn btn-primary btn-sm">Mark Paid</button>
                                        </form>
                                    <?php } else { ?>
                                        <span class="badge badge-success">Completed</span>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr><td colspan="6" class="text-center">No salary payments recorded yet.</td></tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
const salaryMap = <?php echo json_encode($salaryLookup, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
function autoFillSalaryAmount() {
    const sid = document.getElementById("staff_id").value;
    const mo = document.getElementById("payment_month").value;
    const key = sid + "_" + mo;
    if (salaryMap[key] !== undefined) {
        document.getElementById("amount").value = salaryMap[key].toFixed(2);
    }
}
document.getElementById("staff_id").addEventListener("change", autoFillSalaryAmount);
document.getElementById("payment_month").addEventListener("change", autoFillSalaryAmount);
</script>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
