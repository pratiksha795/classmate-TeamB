<?php
require_once __DIR__ . "/../includes/access.php";
checkRole([1, 4]);
require_once __DIR__ . "/../config/database.php";

$success = "";
$error = "";
$savedReceipt = "";

$preselectStudentId = isset($_GET['student_id']) && is_numeric($_GET['student_id']) ? (int)$_GET['student_id'] : 0;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $student_id = (int)($_POST['student_id'] ?? 0);
    $installment_id = (int)($_POST['installment_id'] ?? 0);
    $payment_amount = (float)($_POST['payment_amount'] ?? 0);
    $payment_date = trim($_POST['payment_date'] ?? '');
    $payment_mode = trim($_POST['payment_mode'] ?? '');
    $transaction_reference = trim($_POST['transaction_reference'] ?? '');
    $receipt_number = strtoupper(trim($_POST['receipt_number'] ?? ''));

    if (!verify_csrf()) {
        $error = "Invalid form token. Please reload and try again.";
    } elseif ($student_id <= 0 || $installment_id <= 0) {
        $error = "Please select both a student and an installment.";
    } elseif ($payment_amount <= 0) {
        $error = "Payment amount must be greater than zero.";
    } elseif (!is_valid_date($payment_date)) {
        $error = "Please enter a valid payment date.";
    } elseif (!in_array($payment_mode, ['Cash', 'UPI', 'Bank Transfer', 'Cheque'], true)) {
        $error = "Please select a valid payment mode.";
    } elseif ($receipt_number === '' || !preg_match('/^[A-Za-z0-9\-_]{3,50}$/', $receipt_number)) {
        $error = "Receipt number is required (3-50 alphanumeric characters, hyphen or underscore).";
    } elseif ($payment_mode !== 'Cash' && $transaction_reference === '') {
        $error = "Please enter a transaction / cheque reference number for " . $payment_mode . " payments.";
    } else {
        // Duplicate receipt number check
        $check = mysqli_prepare($conn, "SELECT fee_collection_id FROM fee_collections WHERE receipt_number = ?");
        mysqli_stmt_bind_param($check, "s", $receipt_number);
        mysqli_stmt_execute($check);
        $check_result = mysqli_stmt_get_result($check);

        if (mysqli_num_rows($check_result) > 0) {
            $error = "Receipt Number '" . $receipt_number . "' already exists! Duplicate receipt numbers are not allowed.";
        } else {
            $refParam = $transaction_reference !== '' ? $transaction_reference : null;
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO fee_collections
                 (student_id, installment_id, payment_amount, payment_date, payment_mode, transaction_reference, receipt_number)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            mysqli_stmt_bind_param(
                $stmt,
                "iidssss",
                $student_id,
                $installment_id,
                $payment_amount,
                $payment_date,
                $payment_mode,
                $refParam,
                $receipt_number
            );

            if (mysqli_stmt_execute($stmt)) {
                $success = "Fee payment recorded successfully! Receipt #" . $receipt_number;
                $savedReceipt = $receipt_number;
            } else {
                $error = "Database error: " . mysqli_error($conn);
            }
        }
    }
}

$students = mysqli_query(
    $conn,
    "SELECT s.student_id, s.student_code, s.student_name, c.course_name
     FROM students s
     INNER JOIN courses c ON s.course_id = c.course_id
     ORDER BY s.student_name ASC"
);

$installments = mysqli_query(
    $conn,
    "SELECT fi.installment_id, fi.installment_name, fi.amount, c.course_name
     FROM fee_installments fi
     INNER JOIN fee_structures fs ON fi.fee_structure_id = fs.fee_structure_id
     INNER JOIN courses c ON fs.course_id = c.course_id
     ORDER BY c.course_name ASC, fi.installment_id ASC"
);

$pageTitle = "Fee Collection";
$pageSubtitle = "Record student fee payments with payment mode and manual receipt verification";
$activePage = "fee_collection";
require_once __DIR__ . "/../includes/header.php";
?>

<div class="card" style="max-width:780px;">
    <div class="card-header">
        <h3>Collect Student Fee</h3>
        <a href="receipt_list.php" class="btn btn-outline-sm">View Receipts</a>
    </div>

    <?php if ($success !== "") { ?>
        <div class="alert alert-success">
            <?php echo e($success); ?>
            <?php if ($savedReceipt !== "") { ?>
                &nbsp;<a href="receipt.php?receipt_number=<?php echo urlencode($savedReceipt); ?>" class="btn btn-outline-sm" style="margin-left:8px;">Print Receipt</a>
            <?php } ?>
        </div>
    <?php } ?>

    <?php if ($error !== "") { ?>
        <div class="alert alert-error"><?php echo e($error); ?></div>
    <?php } ?>

    <form method="POST" class="form-grid">
        <?php echo csrf_field(); ?>

        <div class="form-group">
            <label for="student_id">Student *</label>
            <select id="student_id" name="student_id" required>
                <option value="">Select Student</option>
                <?php while ($row = mysqli_fetch_assoc($students)) { ?>
                    <option value="<?php echo (int)$row['student_id']; ?>"
                        <?php echo ($preselectStudentId === (int)$row['student_id']) ? 'selected' : ''; ?>>
                        <?php echo e($row['student_code'] . ' - ' . $row['student_name'] . ' (' . $row['course_name'] . ')'); ?>
                    </option>
                <?php } ?>
            </select>
        </div>

        <div class="form-group">
            <label for="installment_id">Fee Installment *</label>
            <select id="installment_id" name="installment_id" required>
                <option value="">Select Installment</option>
                <?php while ($row = mysqli_fetch_assoc($installments)) { ?>
                    <option value="<?php echo (int)$row['installment_id']; ?>" data-amount="<?php echo e($row['amount']); ?>">
                        <?php echo e($row['course_name'] . ' - ' . $row['installment_name'] . ' (₹' . number_format((float)$row['amount'], 2) . ')'); ?>
                    </option>
                <?php } ?>
            </select>
        </div>

        <div class="form-group">
            <label for="payment_amount">Payment Amount (&#8377;) *</label>
            <input type="number" id="payment_amount" name="payment_amount" step="0.01" min="1" placeholder="Enter payment amount" required>
        </div>

        <div class="form-group">
            <label for="payment_date">Payment Date *</label>
            <input type="date" id="payment_date" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required>
        </div>

        <div class="form-group">
            <label for="payment_mode">Payment Mode *</label>
            <select id="payment_mode" name="payment_mode" required>
                <option value="">Select Payment Mode</option>
                <option value="Cash">Cash</option>
                <option value="UPI">UPI</option>
                <option value="Bank Transfer">Bank Transfer</option>
                <option value="Cheque">Cheque</option>
            </select>
        </div>

        <div class="form-group">
            <label for="transaction_reference">Transaction / Cheque Reference</label>
            <input type="text" id="transaction_reference" name="transaction_reference" placeholder="Required for UPI / Bank / Cheque">
        </div>

        <div class="form-group full-width">
            <label for="receipt_number">Manual Receipt Number *</label>
            <input type="text" id="receipt_number" name="receipt_number" placeholder="e.g. RCP006" required>
        </div>

        <div class="form-group full-width">
            <button type="submit" class="btn btn-primary">Record Fee Payment</button>
        </div>
    </form>
</div>

<script>
document.getElementById("installment_id").addEventListener("change", function () {
    const selected = this.options[this.selectedIndex];
    const amtInput = document.getElementById("payment_amount");
    if (selected && selected.dataset.amount && !amtInput.value) {
        amtInput.value = selected.dataset.amount;
    }
});
</script>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
