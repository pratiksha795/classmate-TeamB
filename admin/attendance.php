<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 5]);
require_once __DIR__ . "/../config/database.php";

$message = "";
$messageType = "";

$staff_result = mysqli_query($conn, "SELECT staff_id, staff_name, designation, staff_type FROM staff WHERE status = 'Active' ORDER BY staff_name ASC");
$staff_list = [];
while ($s = mysqli_fetch_assoc($staff_result)) {
    $staff_list[] = $s;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $staff_id = (int)($_POST['staff_id'] ?? 0);
    $attendance_date = trim($_POST['attendance_date'] ?? '');
    $attendance_status = trim($_POST['attendance_status'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');

    if (!verify_csrf()) {
        $message = "Invalid form token.";
        $messageType = "error";
    } elseif ($staff_id <= 0) {
        $message = "Please select a valid staff member.";
        $messageType = "error";
    } elseif (!is_valid_date($attendance_date)) {
        $message = "Please select a valid attendance date.";
        $messageType = "error";
    } elseif (!in_array($attendance_status, ['Present', 'Absent', 'Half Day', 'Leave'], true)) {
        $message = "Please select a valid attendance status.";
        $messageType = "error";
    } else {
        $check = mysqli_prepare($conn, "SELECT attendance_id FROM staff_attendance WHERE staff_id = ? AND attendance_date = ?");
        mysqli_stmt_bind_param($check, "is", $staff_id, $attendance_date);
        mysqli_stmt_execute($check);
        $check_result = mysqli_stmt_get_result($check);

        if (mysqli_num_rows($check_result) > 0) {
            $message = "Attendance already marked for this staff member on " . $attendance_date . ".";
            $messageType = "error";
        } else {
            $stmt = mysqli_prepare($conn, "INSERT INTO staff_attendance (staff_id, attendance_date, attendance_status, remarks) VALUES (?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "isss", $staff_id, $attendance_date, $attendance_status, $remarks);
            if (mysqli_stmt_execute($stmt)) {
                $message = "Staff attendance saved successfully!";
                $messageType = "success";
            } else {
                $message = "Error saving attendance.";
                $messageType = "error";
            }
        }
    }
}

$recentAtt = mysqli_query(
    $conn,
    "SELECT sa.attendance_id, s.staff_name, s.staff_type, sa.attendance_date, sa.attendance_status, sa.remarks
     FROM staff_attendance sa
     INNER JOIN staff s ON sa.staff_id = s.staff_id
     ORDER BY sa.attendance_date DESC, sa.attendance_id DESC
     LIMIT 10"
);

$pageTitle = "Staff Attendance";
$pageSubtitle = "Mark daily attendance for teaching, office and support staff";
$activePage = "attendance";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>Mark Daily Attendance</h3>
            <a href="monthly_attendance.php" class="btn btn-outline-sm">Monthly View</a>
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
                    <?php foreach ($staff_list as $row) { ?>
                        <option value="<?php echo (int)$row['staff_id']; ?>">
                            <?php echo e($row['staff_name'] . ' (' . $row['staff_type'] . ' - ' . $row['designation'] . ')'); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>

            <div class="form-group">
                <label for="attendance_date">Attendance Date *</label>
                <input type="date" id="attendance_date" name="attendance_date" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <div class="form-group">
                <label for="attendance_status">Attendance Status *</label>
                <select id="attendance_status" name="attendance_status" required>
                    <option value="">Select Status</option>
                    <option value="Present">Present</option>
                    <option value="Absent">Absent</option>
                    <option value="Half Day">Half Day</option>
                    <option value="Leave">Leave</option>
                </select>
            </div>

            <div class="form-group">
                <label for="remarks">Remarks</label>
                <textarea id="remarks" name="remarks" rows="3" placeholder="Enter remarks (optional)"></textarea>
            </div>

            <button type="submit" class="btn btn-primary">Save Attendance</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Recent Attendance Entries</h3>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Staff Name</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($recentAtt && mysqli_num_rows($recentAtt) > 0) { ?>
                        <?php while ($r = mysqli_fetch_assoc($recentAtt)) {
                            $badge = 'badge-success';
                            if ($r['attendance_status'] === 'Absent') $badge = 'badge-danger';
                            elseif ($r['attendance_status'] === 'Half Day') $badge = 'badge-warning';
                            elseif ($r['attendance_status'] === 'Leave') $badge = 'badge-info';
                        ?>
                            <tr>
                                <td><strong><?php echo e($r['staff_name']); ?></strong></td>
                                <td><?php echo e($r['attendance_date']); ?></td>
                                <td><span class="badge <?php echo $badge; ?>"><?php echo e($r['attendance_status']); ?></span></td>
                                <td><?php echo e($r['remarks'] ?: '-'); ?></td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr><td colspan="4" class="text-center">No attendance entries yet.</td></tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
