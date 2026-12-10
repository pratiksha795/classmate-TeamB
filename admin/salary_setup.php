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
        $basic_salary = (float)($_POST['basic_salary'] ?? -1);
        $allowances = (float)($_POST['allowances'] ?? 0);
        $deductions = (float)($_POST['deductions'] ?? 0);
        $net_salary = $basic_salary + $allowances - $deductions;

        if ($staff_id <= 0 || !is_valid_month($salary_month) || $basic_salary < 0 || $allowances < 0 || $deductions < 0 || $net_salary < 0) {
            $message = "Please enter valid salary details (Net salary cannot be negative).";
            $messageType = "error";
        } else {
            $check = mysqli_prepare($conn, "SELECT salary_record_id FROM salary_records WHERE staff_id = ? AND salary_month = ?");
            mysqli_stmt_bind_param($check, "is", $staff_id, $salary_month);
            mysqli_stmt_execute($check);
            $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($check));

            if ($existing) {
                $upd = mysqli_prepare(
                    $conn,
                    "UPDATE salary_records SET basic_salary = ?, allowances = ?, deductions = ?, net_salary = ? WHERE salary_record_id = ?"
                );
                $recId = (int)$existing['salary_record_id'];
                mysqli_stmt_bind_param($upd, "ddddi", $basic_salary, $allowances, $deductions, $net_salary, $recId);
                if (mysqli_stmt_execute($upd)) {
                    $message = "Existing salary setup updated for " . $salary_month . ".";
                    $messageType = "success";
                } else {
                    $message = "Error updating salary setup.";
                    $messageType = "error";
                }
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO salary_records (staff_id, salary_month, basic_salary, allowances, deductions, net_salary)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                mysqli_stmt_bind_param($stmt, "isdddd", $staff_id, $salary_month, $basic_salary, $allowances, $deductions, $net_salary);
                if (mysqli_stmt_execute($stmt)) {
                    $message = "Salary details saved successfully!";
                    $messageType = "success";
                } else {
                    $message = "Error saving salary details.";
                    $messageType = "error";
                }
            }
        }
    }
}

$staff_result = mysqli_query($conn, "SELECT staff_id, staff_name, designation, staff_type FROM staff ORDER BY staff_name ASC");
$recordsRes = mysqli_query(
    $conn,
    "SELECT sr.*, s.staff_name, s.designation
     FROM salary_records sr
     INNER JOIN staff s ON sr.staff_id = s.staff_id
     ORDER BY sr.salary_month DESC, s.staff_name ASC"
);

$pageTitle = "Salary Setup";
$pageSubtitle = "Configure monthly basic salary, allowances and deductions";
$activePage = "salary_setup";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>Staff Salary Setup</h3>
            <a href="deduction.php" class="btn btn-outline-sm">Add Deduction</a>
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
                    <?php while ($row = mysqli_fetch_assoc($staff_result)) { ?>
                        <option value="<?php echo (int)$row['staff_id']; ?>">
                            <?php echo e($row['staff_name'] . ' (' . $row['staff_type'] . ' - ' . $row['designation'] . ')'); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>

            <div class="form-group">
                <label for="salary_month">Salary Month *</label>
                <input type="month" id="salary_month" name="salary_month" value="<?php echo date('Y-m'); ?>" required>
            </div>

            <div class="form-group">
                <label for="basic_salary">Basic Salary (&#8377;) *</label>
                <input type="number" id="basic_salary" name="basic_salary" min="0" step="0.01" required oninput="calculateSalary()">
            </div>

            <div class="form-group">
                <label for="allowances">Allowances (&#8377;) *</label>
                <input type="number" id="allowances" name="allowances" min="0" step="0.01" value="0" required oninput="calculateSalary()">
            </div>

            <div class="form-group">
                <label for="deductions">Initial Deductions (&#8377;) *</label>
                <input type="number" id="deductions" name="deductions" min="0" step="0.01" value="0" required oninput="calculateSalary()">
            </div>

            <div class="form-group">
                <label for="net_salary">Net Salary (&#8377;)</label>
                <input type="number" id="net_salary" readonly>
            </div>

            <button type="submit" class="btn btn-primary">Save / Update Salary Setup</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Configured Salary Records</h3>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Staff</th>
                        <th>Month</th>
                        <th class="text-right">Basic</th>
                        <th class="text-right">Allow.</th>
                        <th class="text-right">Deduct.</th>
                        <th class="text-right">Net</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($recordsRes && mysqli_num_rows($recordsRes) > 0) { ?>
                        <?php while ($r = mysqli_fetch_assoc($recordsRes)) { ?>
                            <tr>
                                <td><strong><?php echo e($r['staff_name']); ?></strong><br><small style="color:#6b7b7a;"><?php echo e($r['designation']); ?></small></td>
                                <td><?php echo e($r['salary_month']); ?></td>
                                <td class="text-right">&#8377;<?php echo number_format((float)$r['basic_salary'], 2); ?></td>
                                <td class="text-right">&#8377;<?php echo number_format((float)$r['allowances'], 2); ?></td>
                                <td class="text-right">&#8377;<?php echo number_format((float)$r['deductions'], 2); ?></td>
                                <td class="text-right"><strong style="color:#0F9D91;">&#8377;<?php echo number_format((float)$r['net_salary'], 2); ?></strong></td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr><td colspan="6" class="text-center">No salary records configured yet.</td></tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function calculateSalary() {
    const basic = parseFloat(document.getElementById("basic_salary").value) || 0;
    const allowances = parseFloat(document.getElementById("allowances").value) || 0;
    const deductions = parseFloat(document.getElementById("deductions").value) || 0;
    const net = basic + allowances - deductions;
    document.getElementById("net_salary").value = (net >= 0 ? net : 0).toFixed(2);
}
</script>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
