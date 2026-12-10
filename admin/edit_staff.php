<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 5]);
require_once __DIR__ . "/../config/database.php";

$staff_id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : 0;
if ($staff_id <= 0) {
    header("Location: staff_list.php");
    exit;
}

$stmt = mysqli_prepare($conn, "SELECT * FROM staff WHERE staff_id = ?");
mysqli_stmt_bind_param($stmt, "i", $staff_id);
mysqli_stmt_execute($stmt);
$staff = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$staff) {
    $pageTitle = "Staff Not Found";
    $pageSubtitle = "Edit staff record";
    $activePage = "staff_list";
    require_once __DIR__ . "/../includes/header.php";
    echo '<div class="card"><div class="alert alert-error">Staff record not found.</div><a href="staff_list.php" class="btn btn-secondary">Back to Staff List</a></div>';
    require_once __DIR__ . "/../includes/footer.php";
    exit;
}

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $staff_name = trim($_POST['staff_name'] ?? '');
    $staff_type = trim($_POST['staff_type'] ?? 'Office');
    $designation = trim($_POST['designation'] ?? '');
    $contact_number = trim($_POST['contact_number'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $joining_date = trim($_POST['joining_date'] ?? '');
    $status = trim($_POST['status'] ?? 'Active');

    if (!verify_csrf()) {
        $message = "Invalid form token.";
        $messageType = "error";
    } elseif (!preg_match("/^[A-Za-z.\s]{2,100}$/", $staff_name)) {
        $message = "Please enter a valid staff name.";
        $messageType = "error";
    } elseif (!in_array($staff_type, ['Teaching', 'Office', 'Support'], true)) {
        $message = "Please select a valid staff category.";
        $messageType = "error";
    } elseif ($designation === '' || strlen($designation) > 100) {
        $message = "Please enter a valid designation.";
        $messageType = "error";
    } elseif (!preg_match("/^[0-9]{10}$/", $contact_number)) {
        $message = "Contact number must contain exactly 10 digits.";
        $messageType = "error";
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $messageType = "error";
    } elseif ($joining_date !== '' && !is_valid_date($joining_date)) {
        $message = "Please enter a valid joining date.";
        $messageType = "error";
    } elseif (!in_array($status, ["Active", "Inactive"], true)) {
        $message = "Please select a valid status.";
        $messageType = "error";
    } else {
        $emailParam = $email !== '' ? $email : null;
        $joinParam = $joining_date !== '' ? $joining_date : null;
        $update = mysqli_prepare(
            $conn,
            "UPDATE staff
             SET staff_name = ?, designation = ?, staff_type = ?, contact_number = ?, email = ?, joining_date = ?, status = ?
             WHERE staff_id = ?"
        );
        mysqli_stmt_bind_param($update, "sssssssi", $staff_name, $designation, $staff_type, $contact_number, $emailParam, $joinParam, $status, $staff_id);

        if (mysqli_stmt_execute($update)) {
            $insDesig = mysqli_prepare($conn, "INSERT IGNORE INTO designations (designation_name, staff_type) VALUES (?, ?)");
            if ($insDesig) {
                mysqli_stmt_bind_param($insDesig, "ss", $designation, $staff_type);
                mysqli_stmt_execute($insDesig);
            }
            header("Location: staff_list.php");
            exit;
        } else {
            $message = "Unable to update staff details: " . mysqli_error($conn);
            $messageType = "error";
        }
    }

    $staff['staff_name'] = $staff_name;
    $staff['staff_type'] = $staff_type;
    $staff['designation'] = $designation;
    $staff['contact_number'] = $contact_number;
    $staff['email'] = $email;
    $staff['joining_date'] = $joining_date;
    $staff['status'] = $status;
}

$pageTitle = "Edit Staff";
$pageSubtitle = "Update staff profile and status";
$activePage = "staff_list";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card" style="max-width:760px;">
    <div class="card-header">
        <h3>Edit Staff Member #<?php echo (int)$staff['staff_id']; ?></h3>
        <a href="staff_list.php" class="btn btn-secondary btn-sm">&larr; Back to Staff List</a>
    </div>

    <?php if ($message !== "") { ?>
        <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'error'; ?>">
            <?php echo e($message); ?>
        </div>
    <?php } ?>

    <form method="POST" class="form-grid">
        <?php echo csrf_field(); ?>

        <div class="form-group">
            <label for="staff_name">Staff Name *</label>
            <input type="text" id="staff_name" name="staff_name" value="<?php echo e($staff['staff_name']); ?>" required>
        </div>

        <div class="form-group">
            <label for="staff_type">Staff Category *</label>
            <select id="staff_type" name="staff_type" required>
                <option value="Teaching" <?php echo ($staff['staff_type'] ?? '') === 'Teaching' ? 'selected' : ''; ?>>Teaching</option>
                <option value="Office" <?php echo ($staff['staff_type'] ?? '') === 'Office' ? 'selected' : ''; ?>>Office</option>
                <option value="Support" <?php echo ($staff['staff_type'] ?? '') === 'Support' ? 'selected' : ''; ?>>Support</option>
            </select>
        </div>

        <div class="form-group">
            <label for="designation">Designation *</label>
            <input type="text" id="designation" name="designation" value="<?php echo e($staff['designation']); ?>" required>
        </div>

        <div class="form-group">
            <label for="contact_number">Contact Number *</label>
            <input type="text" id="contact_number" name="contact_number" maxlength="10" pattern="[0-9]{10}" value="<?php echo e($staff['contact_number']); ?>" required>
        </div>

        <div class="form-group">
            <label for="email">Email Address</label>
            <input type="email" id="email" name="email" value="<?php echo e($staff['email']); ?>">
        </div>

        <div class="form-group">
            <label for="joining_date">Joining Date</label>
            <input type="date" id="joining_date" name="joining_date" value="<?php echo e($staff['joining_date']); ?>">
        </div>

        <div class="form-group">
            <label for="status">Status *</label>
            <select id="status" name="status" required>
                <option value="Active" <?php echo $staff['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                <option value="Inactive" <?php echo $staff['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
            </select>
        </div>

        <div class="form-group full-width">
            <button type="submit" class="btn btn-primary">Update Staff</button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
