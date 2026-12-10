<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 5]);
require_once __DIR__ . "/../config/database.php";

$message = "";
$messageType = "";

// Handle quick status toggle (Active <-> Inactive)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['toggle_status'])) {
    if (!verify_csrf()) {
        $message = "Invalid CSRF token.";
        $messageType = "error";
    } else {
        $toggleId = (int)($_POST['staff_id'] ?? 0);
        $newStatus = ($_POST['new_status'] ?? '') === 'Active' ? 'Active' : 'Inactive';
        if ($toggleId > 0) {
            $uStmt = mysqli_prepare($conn, "UPDATE staff SET status = ? WHERE staff_id = ?");
            mysqli_stmt_bind_param($uStmt, "si", $newStatus, $toggleId);
            if (mysqli_stmt_execute($uStmt)) {
                $message = "Staff status updated to " . $newStatus . ".";
                $messageType = "success";
            } else {
                $message = "Unable to update status.";
                $messageType = "error";
            }
        }
    }
}

$search = trim($_GET['search'] ?? '');
$typeFilter = trim($_GET['type'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$sql = "SELECT staff_id, staff_name, designation, staff_type, contact_number, email, joining_date, status
        FROM staff WHERE 1=1";
$params = [];
$types = "";

if ($search !== '') {
    $sql .= " AND (staff_name LIKE ? OR designation LIKE ? OR contact_number LIKE ? OR email LIKE ?)";
    $like = "%" . $search . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "ssss";
}

if (in_array($typeFilter, ['Teaching', 'Office', 'Support'], true)) {
    $sql .= " AND staff_type = ?";
    $params[] = $typeFilter;
    $types .= "s";
}

if (in_array($statusFilter, ['Active', 'Inactive'], true)) {
    $sql .= " AND status = ?";
    $params[] = $statusFilter;
    $types .= "s";
}

$sql .= " ORDER BY staff_id DESC";
$stmt = mysqli_prepare($conn, $sql);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$rows = [];
while ($r = mysqli_fetch_assoc($result)) {
    $rows[] = $r;
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $csvRows = [];
    foreach ($rows as $r) {
        $csvRows[] = [
            $r['staff_id'],
            $r['staff_name'],
            $r['staff_type'],
            $r['designation'],
            $r['contact_number'],
            $r['email'] ?? '',
            $r['joining_date'] ?? '',
            $r['status']
        ];
    }
    output_csv('staff_list.csv', ['ID', 'Staff Name', 'Category', 'Designation', 'Contact', 'Email', 'Joining Date', 'Status'], $csvRows);
}

$pageTitle = "Staff List & Search";
$pageSubtitle = "Search, filter, update status and edit all staff records";
$activePage = "staff_list";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card">
    <div class="card-header">
        <h3>Staff Directory (<?php echo count($rows); ?>)</h3>
        <div class="btn-row no-print">
            <a href="<?php echo e(BASE_URL); ?>/admin/teaching_staff.php" class="btn btn-primary btn-sm">+ Teaching</a>
            <a href="<?php echo e(BASE_URL); ?>/admin/office_staff.php" class="btn btn-secondary btn-sm">+ Office</a>
            <a href="<?php echo e(BASE_URL); ?>/admin/support_staff.php" class="btn btn-secondary btn-sm">+ Support</a>
            <a href="?<?php echo e(http_build_query(array_merge($_GET, ['export' => 'csv']))); ?>" class="btn btn-outline-sm">Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">Print</button>
        </div>
    </div>

    <?php if ($message !== "") { ?>
        <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'error'; ?>">
            <?php echo e($message); ?>
        </div>
    <?php } ?>

    <form method="GET" class="filter-bar no-print">
        <div class="filter-item" style="flex:2;">
            <label for="search">Search Staff</label>
            <input type="text" id="search" name="search" value="<?php echo e($search); ?>" placeholder="Name, designation, contact or email...">
        </div>
        <div class="filter-item">
            <label for="type">Staff Category</label>
            <select id="type" name="type">
                <option value="">All Categories</option>
                <option value="Teaching" <?php echo $typeFilter === 'Teaching' ? 'selected' : ''; ?>>Teaching</option>
                <option value="Office" <?php echo $typeFilter === 'Office' ? 'selected' : ''; ?>>Office</option>
                <option value="Support" <?php echo $typeFilter === 'Support' ? 'selected' : ''; ?>>Support</option>
            </select>
        </div>
        <div class="filter-item">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All Status</option>
                <option value="Active" <?php echo $statusFilter === 'Active' ? 'selected' : ''; ?>>Active</option>
                <option value="Inactive" <?php echo $statusFilter === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
            </select>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="staff_list.php" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Staff Name</th>
                    <th>Category</th>
                    <th>Designation</th>
                    <th>Contact &amp; Email</th>
                    <th>Joining Date</th>
                    <th>Status</th>
                    <th class="no-print">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0) { ?>
                    <?php foreach ($rows as $row) { ?>
                        <tr>
                            <td><?php echo (int)$row['staff_id']; ?></td>
                            <td><strong><?php echo e($row['staff_name']); ?></strong></td>
                            <td><span class="badge badge-info"><?php echo e($row['staff_type']); ?></span></td>
                            <td><?php echo e($row['designation']); ?></td>
                            <td>
                                <?php echo e($row['contact_number']); ?>
                                <?php if (!empty($row['email'])) { ?>
                                    <br><small style="color:#6b7b7a;"><?php echo e($row['email']); ?></small>
                                <?php } ?>
                            </td>
                            <td><?php echo e($row['joining_date'] ?: '-'); ?></td>
                            <td>
                                <span class="badge <?php echo $row['status'] === 'Active' ? 'badge-success' : 'badge-danger'; ?>">
                                    <?php echo e($row['status']); ?>
                                </span>
                            </td>
                            <td class="no-print">
                                <div class="btn-row">
                                    <a href="edit_staff.php?id=<?php echo (int)$row['staff_id']; ?>" class="btn btn-outline-sm">Edit</a>
                                    <form method="POST" style="display:inline;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="staff_id" value="<?php echo (int)$row['staff_id']; ?>">
                                        <input type="hidden" name="new_status" value="<?php echo $row['status'] === 'Active' ? 'Inactive' : 'Active'; ?>">
                                        <button type="submit" name="toggle_status" class="btn btn-secondary btn-sm">
                                            <?php echo $row['status'] === 'Active' ? 'Deactivate' : 'Activate'; ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr>
                        <td colspan="8" class="text-center">No staff records found matching your criteria.</td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
