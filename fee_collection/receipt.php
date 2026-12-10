<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$receipt = null;
$receipt_number = trim($_GET['receipt_number'] ?? '');

if ($receipt_number !== '') {
    $sql = "SELECT fc.receipt_number, fc.payment_amount, fc.payment_date, fc.payment_mode, fc.transaction_reference,
                   s.student_name, s.student_code, s.mobile_number,
                   c.course_name,
                   fi.installment_name
            FROM fee_collections fc
            INNER JOIN students s ON fc.student_id = s.student_id
            INNER JOIN courses c ON s.course_id = c.course_id
            INNER JOIN fee_installments fi ON fc.installment_id = fi.installment_id
            WHERE fc.receipt_number = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "s", $receipt_number);
    mysqli_stmt_execute($stmt);
    $receipt = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

$allReceipts = mysqli_query($conn, "SELECT receipt_number FROM fee_collections ORDER BY fee_collection_id DESC LIMIT 30");

$pageTitle = "Printable Receipt";
$pageSubtitle = "Official student fee payment receipt";
$activePage = "receipt";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card no-print" style="max-width:780px;">
    <form method="GET" class="filter-bar" style="margin-bottom:0;">
        <div class="filter-item">
            <label for="receipt_number">Select or Enter Receipt Number</label>
            <select id="receipt_number" name="receipt_number">
                <option value="">-- Choose Receipt --</option>
                <?php while ($r = mysqli_fetch_assoc($allReceipts)) { ?>
                    <option value="<?php echo e($r['receipt_number']); ?>" <?php echo $receipt_number === $r['receipt_number'] ? 'selected' : ''; ?>>
                        <?php echo e($r['receipt_number']); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-primary">Load Receipt</button>
            <a href="receipt_list.php" class="btn btn-secondary">All Receipts</a>
        </div>
    </form>
</div>

<div class="print-doc" style="max-width:780px;">
    <?php if ($receipt) { ?>
        <div class="print-doc-header">
            <h2>ClassMate Coaching Institute</h2>
            <p>Official Fee Payment Receipt</p>
        </div>

        <table class="kv-table">
            <tbody>
                <tr><td>Receipt Number</td><td><strong><?php echo e($receipt['receipt_number']); ?></strong></td></tr>
                <tr><td>Payment Date</td><td><?php echo e($receipt['payment_date']); ?></td></tr>
                <tr><td>Student Code</td><td><?php echo e($receipt['student_code']); ?></td></tr>
                <tr><td>Student Name</td><td><?php echo e($receipt['student_name']); ?></td></tr>
                <tr><td>Course</td><td><?php echo e($receipt['course_name']); ?></td></tr>
                <tr><td>Installment</td><td><?php echo e($receipt['installment_name']); ?></td></tr>
                <tr><td>Payment Mode</td><td><?php echo e($receipt['payment_mode']); ?></td></tr>
                <?php if (!empty($receipt['transaction_reference'])) { ?>
                    <tr><td>Transaction Reference</td><td><?php echo e($receipt['transaction_reference']); ?></td></tr>
                <?php } ?>
                <tr>
                    <td>Amount Paid</td>
                    <td><strong style="color:#0F9D91;font-size:18px;">&#8377;<?php echo number_format((float)$receipt['payment_amount'], 2); ?></strong></td>
                </tr>
            </tbody>
        </table>

        <div style="margin-top:24px;display:flex;justify-content:space-between;color:#6b7b7a;font-size:12.5px;">
            <span>Generated on: <?php echo date('Y-m-d H:i'); ?></span>
            <span>Authorized Signatory</span>
        </div>

        <div class="btn-row no-print" style="margin-top:20px;">
            <button type="button" onclick="window.print()" class="btn btn-primary">Print Receipt</button>
            <a href="fee_collection.php" class="btn btn-secondary">New Fee Collection</a>
        </div>
    <?php } elseif ($receipt_number !== '') { ?>
        <div class="alert alert-error">Receipt "<?php echo e($receipt_number); ?>" was not found.</div>
    <?php } else { ?>
        <div class="alert alert-info">Please select a receipt number above to view and print the receipt.</div>
    <?php } ?>
</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
