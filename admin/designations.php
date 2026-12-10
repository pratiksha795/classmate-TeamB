<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 5]);
require_once __DIR__ . "/../config/database.php";

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf()) {
        $message = "Invalid form submission.";
        $messageType = "error";
    } elseif (isset($_POST['add_designation'])) {
        $name = trim($_POST['designation_name'] ?? '');
        $staffType = trim($_POST['staff_type'] ?? 'Office');
        $description = trim($_POST['description'] ?? '');

        if ($name === '' || strlen($name) > 100) {
            $message = "Please enter a valid designation name.";
            $messageType = "error";
        } elseif (!in_array($staffType, ['Teaching', 'Office', 'Support'], true)) {
            $message = "Invalid staff category selected.";
            $messageType = "error";
        } else {
            $dup = mysqli_prepare($conn, "SELECT designation_id FROM designations WHERE designation_name = ?");
            mysqli_stmt_bind_param($dup, "s", $name);
            mysqli_stmt_execute($dup);
            if (mysqli_num_rows(mysqli_stmt_get_result($dup)) > 0) {
                $message = "This designation already exists.";
                $messageType = "error";
            } else {
                $stmt = mysqli_prepare($conn, "INSERT INTO designations (designation_name, staff_type, description) VALUES (?, ?, ?)");
                mysqli_stmt_bind_param($stmt, "sss", $name, $staffType, $description);
                if (mysqli_stmt_execute($stmt)) {
                    $message = "Designation added successfully!";
                    $messageType = "success";
                } else {
                    $message = "Error adding designation.";
                    $messageType = "error";
                }
            }
        }
    } elseif (isset($_POST['delete_designation'])) {
        $delId = (int)($_POST['designation_id'] ?? 0);
        if ($delId > 0) {
            $stmt = mysqli_prepare($conn, "DELETE FROM designations WHERE designation_id = ?");
            mysqli_stmt_bind_param($stmt, "i", $delId);
            if (mysqli_stmt_execute($stmt)) {
                $message = "Designation removed.";
                $messageType = "success";
            } else {
                $message = "Unable to delete designation.";
                $messageType = "error";
            }
        }
    }
}

$sql = "SELECT d.designation_id, d.designation_name, d.staff_type, d.description,
               COUNT(s.staff_id) AS staff_count
        FROM designations d
        LEFT JOIN staff s ON LOWER(TRIM(s.designation)) = LOWER(TRIM(d.designation_name))
        GROUP BY d.designation_id, d.designation_name, d.staff_type, d.description
        ORDER BY d.staff_type ASC, d.designation_name ASC";
$result = mysqli_query($conn, $sql);

$pageTitle = "Designations";
$pageSubtitle = "Manage staff designations across Teaching, Office and Support roles";
$activePage = "designations";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>Add Designation</h3>
        </div>

        <?php if ($message !== "") { ?>
            <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'error'; ?>">
                <?php echo e($message); ?>
            </div>
        <?php } ?>

        <form method="POST">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label for="designation_name">Designation Name *</label>
                <input type="text" id="designation_name" name="designation_name" placeholder="e.g. Lab Assistant" required>
            </div>
            <div class="form-group">
                <label for="staff_type">Staff Category *</label>
                <select id="staff_type" name="staff_type" required>
                    <option value="Teaching">Teaching</option>
                    <option value="Office">Office</option>
                    <option value="Support">Support</option>
                </select>
            </div>
            <div class="form-group">
                <label for="description">Description</label>
                <input type="text" id="description" name="description" placeholder="Short role description">
            </div>
            <button type="submit" name="add_designation" class="btn btn-primary">Save Designation</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>All Designations</h3>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Designation</th>
                        <th>Category</th>
                        <th class="text-center">Staff Count</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && mysqli_num_rows($result) > 0) { ?>
                        <?php $i = 1; while ($row = mysqli_fetch_assoc($result)) { ?>
                            <tr>
                                <td><?php echo $i++; ?></td>
                                <td>
                                    <strong><?php echo e($row['designation_name']); ?></strong>
                                    <?php if (!empty($row['description'])) { ?>
                                        <br><small style="color:#6b7b7a;"><?php echo e($row['description']); ?></small>
                                    <?php } ?>
                                </td>
                                <td><span class="badge badge-info"><?php echo e($row['staff_type']); ?></span></td>
                                <td class="text-center"><span class="badge badge-success"><?php echo (int)$row['staff_count']; ?></span></td>
                                <td>
                                    <?php if ((int)$row['staff_count'] === 0) { ?>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this designation?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="designation_id" value="<?php echo (int)$row['designation_id']; ?>">
                                            <button type="submit" name="delete_designation" class="btn btn-danger btn-sm">Delete</button>
                                        </form>
                                    <?php } else { ?>
                                        <span class="badge badge-muted">In Use</span>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr><td colspan="5" class="text-center">No designations found.</td></tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
