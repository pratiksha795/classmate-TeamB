<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 5]);
require_once __DIR__ . "/../config/database.php";

$staff_result = mysqli_query($conn, "SELECT staff_id, staff_name, designation FROM staff ORDER BY staff_name ASC");
$months = mysqli_query($conn, "SELECT DISTINCT salary_month FROM salary_records ORDER BY salary_month DESC");

$salary = null;
$attSummary = ['Present' => 0, 'Half Day' => 0, 'Leave' => 0, 'Absent' => 0];
$message = "";

$selectedStaffId = isset($_REQUEST['staff_id']) ? (int)$_REQUEST['staff_id'] : 0;
$selectedMonth = trim($_REQUEST['salary_month'] ?? '');

if ($selectedStaffId > 0 && is_valid_month($selectedMonth)) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT sr.*, s.staff_name, s.designation, s.staff_type
         FROM salary_records sr
         INNER JOIN staff s ON sr.staff_id = s.staff_id
         WHERE sr.staff_id = ? AND sr.salary_month = ?"
    );
    mysqli_stmt_bind_param($stmt, "is", $selectedStaffId, $selectedMonth);
    mysqli_stmt_execute($stmt);
    $salary = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$salary) {
        $message = "No salary setup found for the selected staff and month.";
    } else {
        // Fetch attendance counts for that month
        $parts = explode('-', $selectedMonth);
        $yr = (int)$parts[0];
        $mo = (int)$parts[1];
        $aStmt = mysqli_prepare(
            $conn,
            "SELECT attendance_status, COUNT(*) AS cnt
             FROM staff_attendance
             WHERE staff_id = ? AND YEAR(attendance_date) = ? AND MONTH(attendance_date) = ?
             GROUP BY attendance_status"
        );
        mysqli_stmt_bind_param($aStmt, "iii", $selectedStaffId, $yr, $mo);
        mysqli_stmt_execute($aStmt);
        $aRes = mysqli_stmt_get_result($aStmt);
        while ($ar = mysqli_fetch_assoc($aRes)) {
            if (isset($attSummary[$ar['attendance_status']])) {
                $attSummary[$ar['attendance_status']] = (int)$ar['cnt'];
            }
        }
    }
}

$pageTitle = "Salary Calculation";
$pageSubtitle = "Calculate net payable salary alongside attendance summary";
$activePage = "salary_calculation";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card" style="max-width:820px;">
    <div class="card-header">
        <h3>Staff Salary Calculation</h3>
        <a href="salary_setup.php" class="btn btn-outline-sm">Salary Setup</a>
    </div>

    <form method="POST" class="filter-bar">
        <?php echo csrf_field(); ?>
        <div class="filter-item">
            <label for="staff_id">Staff Name *</label>
            <select id="staff_id" name="staff_id" required>
                <option value="">Select Staff</option>
                <?php while ($row = mysqli_fetch_assoc($staff_result)) { ?>
                    <option value="<?php echo (int)$row['staff_id']; ?>" <?php echo $selectedStaffId === (int)$row['staff_id'] ? 'selected' : ''; ?>>
                        <?php echo e($row['staff_name'] . ' (' . $row['designation'] . ')'); ?>
                    </option>
                <?php } ?>
            </select>
        </div>

        <div class="filter-item">
            <label for="salary_month">Salary Month *</label>
            <select id="salary_month" name="salary_month" required>
                <option value="">Select Salary Month</option>
                <?php while ($m = mysqli_fetch_assoc($months)) { ?>
                    <option value="<?php echo e($m['salary_month']); ?>" <?php echo $selectedMonth === $m['salary_month'] ? 'selected' : ''; ?>>
                        <?php echo e($m['salary_month']); ?>
                    </option>
                <?php } ?>
            </select>
        </div>

        <div class="btn-row">
            <button type="submit" class="btn btn-primary">Calculate Salary</button>
        </div>
    </form>

    <?php if ($message !== "") { ?>
        <div class="alert alert-error"><?php echo e($message); ?></div>
    <?php } ?>

    <?php if ($salary) {
        $basic = (float)$salary['basic_salary'];
        $allowances = (float)$salary['allowances'];
        $deductions = (float)$salary['deductions'];
        $gross = $basic + $allowances;
        $net = $gross - $deductions;
    ?>
        <div class="print-doc">
            <div class="card-header" style="margin-bottom:14px;">
                <div>
                    <h3 style="margin:0;color:#123B3A;"><?php echo e($salary['staff_name']); ?></h3>
                    <small style="color:#6b7b7a;"><?php echo e($salary['staff_type'] . ' • ' . $salary['designation'] . ' • Month: ' . $salary['salary_month']); ?></small>
                </div>
                <a href="salary_slip.php?staff_id=<?php echo (int)$salary['staff_id']; ?>&salary_month=<?php echo urlencode($salary['salary_month']); ?>" class="btn btn-primary btn-sm">View Salary Slip</a>
            </div>

            <div class="dashboard-cards" style="margin-bottom:18px;">
                <div class="stat-card"><h4>Present Days</h4><h2><?php echo $attSummary['Present']; ?></h2></div>
                <div class="stat-card"><h4>Half Days</h4><h2><?php echo $attSummary['Half Day']; ?></h2></div>
                <div class="stat-card"><h4>Leave Days</h4><h2><?php echo $attSummary['Leave']; ?></h2></div>
                <div class="stat-card"><h4>Absent Days</h4><h2><?php echo $attSummary['Absent']; ?></h2></div>
            </div>

            <table class="kv-table">
                <tbody>
                    <tr><td>Basic Salary</td><td class="text-right">&#8377;<?php echo number_format($basic, 2); ?></td></tr>
                    <tr><td>Allowances</td><td class="text-right">+ &#8377;<?php echo number_format($allowances, 2); ?></td></tr>
                    <tr><td>Gross Salary</td><td class="text-right"><strong>&#8377;<?php echo number_format($gross, 2); ?></strong></td></tr>
                    <tr><td>Total Deductions</td><td class="text-right" style="color:#b91c1c;">- &#8377;<?php echo number_format($deductions, 2); ?></td></tr>
                    <tr>
                        <td>Net Payable Salary</td>
                        <td class="text-right"><strong style="color:#0F9D91;font-size:20px;">&#8377;<?php echo number_format($net, 2); ?></strong></td>
                    </tr>
                </tbody>
            </table>
        </div>
    <?php } ?>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
