<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 5]);
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/staff_form_handler.php";

$res = handle_staff_registration($conn, 'Support', ['Cleaner', 'Security', 'Peon', 'Other Support Staff']);
$message = $res['message'];
$messageType = $res['messageType'];
$old = $res['old'];
$designations = $res['designations'];

$pageTitle = "Support Staff Form";
$pageSubtitle = "Register cleaner, security, peon and other support staff";
$activePage = "support_staff";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card" style="max-width:760px;">
    <div class="card-header">
        <h3>Support Staff Registration</h3>
        <a href="<?php echo e(BASE_URL); ?>/admin/staff_list.php?type=Support" class="btn btn-outline-sm">View Support Staff</a>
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
            <input type="text" id="staff_name" name="staff_name" value="<?php echo e($old['staff_name']); ?>" placeholder="Enter full name" required>
        </div>

        <div class="form-group">
            <label for="designation">Designation *</label>
            <select id="designation" name="designation" required>
                <option value="">Select Designation</option>
                <?php foreach ($designations as $des) { ?>
                    <option value="<?php echo e($des); ?>" <?php echo $old['designation'] === $des ? 'selected' : ''; ?>>
                        <?php echo e($des); ?>
                    </option>
                <?php } ?>
            </select>
        </div>

        <div class="form-group">
            <label for="contact_number">Contact Number (10 digits) *</label>
            <input type="text" id="contact_number" name="contact_number" maxlength="10" pattern="[0-9]{10}" value="<?php echo e($old['contact_number']); ?>" placeholder="e.g. 9876543211" required>
        </div>

        <div class="form-group">
            <label for="email">Email Address</label>
            <input type="email" id="email" name="email" value="<?php echo e($old['email']); ?>" placeholder="support@classmate.com">
        </div>

        <div class="form-group">
            <label for="joining_date">Joining Date *</label>
            <input type="date" id="joining_date" name="joining_date" value="<?php echo e($old['joining_date']); ?>" required>
        </div>

        <div class="form-group">
            <label for="status">Status *</label>
            <select id="status" name="status" required>
                <option value="Active" <?php echo $old['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                <option value="Inactive" <?php echo $old['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
            </select>
        </div>

        <div class="form-group full-width">
            <button type="submit" class="btn btn-primary">Add Support Staff</button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
