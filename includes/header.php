<?php
if (!isset($pageTitle)) {
    $pageTitle = "Dashboard";
}
if (!isset($pageSubtitle)) {
    $pageSubtitle = "Team B • Coaching Class Management System";
}
if (!isset($activePage)) {
    $activePage = "";
}

$roleId = (int)($_SESSION['role_id'] ?? 0);
$roleLabel = $roles[$roleId] ?? ($_SESSION['role_name'] ?? 'User');
$userName = $_SESSION['username'] ?? 'User';

$staffPages = ['teaching_staff', 'office_staff', 'support_staff', 'staff_list', 'designations', 'attendance', 'monthly_attendance'];
$feePages = ['course_fees', 'installment_form', 'fee_collection', 'receipt_list', 'receipt', 'pending_fees', 'dues_followup'];
$expensePages = ['expense_categories', 'add_expense', 'expense_list'];
$salaryPages = ['salary_setup', 'deduction', 'salary_calculation', 'salary_slip', 'salary_payment_record'];
$reportPages = ['collection_report', 'expense_report', 'salary_report', 'profit_loss_report'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($pageTitle); ?> | ClassMate</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo e(BASE_URL); ?>/assets/css/style.css">
</head>
<body>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<aside class="sidebar" id="appSidebar">
    <div class="sidebar-brand">
        <a href="<?php echo e(BASE_URL); ?>/index.php" class="brand-link">
            <span class="brand-icon" aria-hidden="true">CM</span>
            <div class="brand-text">
                <h2>Class<span>Mate</span></h2>
                <small>Team B System</small>
            </div>
        </a>
        <button type="button" class="sidebar-close" id="sidebarClose" aria-label="Close navigation">&times;</button>
    </div>

    <div class="sidebar-section-label">MAIN NAVIGATION</div>

    <ul class="sidebar-nav">
        <li>
            <a href="<?php echo e(BASE_URL); ?>/index.php" class="<?php echo $activePage === 'dashboard' ? 'active' : ''; ?>">
                <span class="nav-icon">&#9638;</span> Dashboard
            </a>
        </li>

        <?php if (hasRole([1, 5])) { ?>
        <li class="nav-group <?php echo in_array($activePage, $staffPages, true) ? 'open' : ''; ?>">
            <button type="button" class="nav-group-toggle">
                <span><span class="nav-icon">&#128101;</span> Staff &amp; Attendance</span>
                <span class="chevron">&#9662;</span>
            </button>
            <ul class="submenu">
                <li><a href="<?php echo e(BASE_URL); ?>/admin/teaching_staff.php" class="<?php echo $activePage === 'teaching_staff' ? 'active' : ''; ?>">Teaching Staff Form</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/office_staff.php" class="<?php echo $activePage === 'office_staff' ? 'active' : ''; ?>">Office Staff Form</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/support_staff.php" class="<?php echo $activePage === 'support_staff' ? 'active' : ''; ?>">Support Staff Form</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/staff_list.php" class="<?php echo $activePage === 'staff_list' ? 'active' : ''; ?>">Staff List &amp; Search</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/designations.php" class="<?php echo $activePage === 'designations' ? 'active' : ''; ?>">Designations</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/attendance.php" class="<?php echo $activePage === 'attendance' ? 'active' : ''; ?>">Staff Attendance</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/monthly_attendance.php" class="<?php echo $activePage === 'monthly_attendance' ? 'active' : ''; ?>">Monthly Attendance</a></li>
            </ul>
        </li>
        <?php } ?>

        <?php if (hasRole([1, 4])) { ?>
        <li class="nav-group <?php echo in_array($activePage, $feePages, true) ? 'open' : ''; ?>">
            <button type="button" class="nav-group-toggle">
                <span><span class="nav-icon">&#8377;</span> Fee Management</span>
                <span class="chevron">&#9662;</span>
            </button>
            <ul class="submenu">
                <li><a href="<?php echo e(BASE_URL); ?>/admin/course_fees.php" class="<?php echo $activePage === 'course_fees' ? 'active' : ''; ?>">Fee Structure</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/fee_collection/installment_form.php" class="<?php echo $activePage === 'installment_form' ? 'active' : ''; ?>">Installments</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/fee_collection/fee_collection.php" class="<?php echo $activePage === 'fee_collection' ? 'active' : ''; ?>">Fee Collection</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/fee_collection/receipt_list.php" class="<?php echo $activePage === 'receipt_list' ? 'active' : ''; ?>">Receipt List &amp; Search</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/fee_collection/receipt.php" class="<?php echo $activePage === 'receipt' ? 'active' : ''; ?>">Printable Receipt</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/fee_collection/pending_fees.php" class="<?php echo $activePage === 'pending_fees' ? 'active' : ''; ?>">Pending Fees</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/fee_collection/dues_followup.php" class="<?php echo $activePage === 'dues_followup' ? 'active' : ''; ?>">Dues Follow-up</a></li>
            </ul>
        </li>

        <li class="nav-group <?php echo in_array($activePage, $expensePages, true) ? 'open' : ''; ?>">
            <button type="button" class="nav-group-toggle">
                <span><span class="nav-icon">&#128179;</span> Expenses</span>
                <span class="chevron">&#9662;</span>
            </button>
            <ul class="submenu">
                <li><a href="<?php echo e(BASE_URL); ?>/expenses/expense_categories.php" class="<?php echo $activePage === 'expense_categories' ? 'active' : ''; ?>">Expense Categories</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/expenses/add_expense.php" class="<?php echo $activePage === 'add_expense' ? 'active' : ''; ?>">Add Expense</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/expenses/expense_list.php" class="<?php echo $activePage === 'expense_list' ? 'active' : ''; ?>">Expense List &amp; Edit</a></li>
            </ul>
        </li>
        <?php } ?>

        <?php if (hasRole([1, 4, 5])) { ?>
        <li class="nav-group <?php echo in_array($activePage, $salaryPages, true) ? 'open' : ''; ?>">
            <button type="button" class="nav-group-toggle">
                <span><span class="nav-icon">&#128188;</span> Salary &amp; Payroll</span>
                <span class="chevron">&#9662;</span>
            </button>
            <ul class="submenu">
                <?php if (hasRole([1, 5])) { ?>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/salary_setup.php" class="<?php echo $activePage === 'salary_setup' ? 'active' : ''; ?>">Salary Setup</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/deduction.php" class="<?php echo $activePage === 'deduction' ? 'active' : ''; ?>">Salary Deductions</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/salary_calculation.php" class="<?php echo $activePage === 'salary_calculation' ? 'active' : ''; ?>">Salary Calculation</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/salary_slip.php" class="<?php echo $activePage === 'salary_slip' ? 'active' : ''; ?>">Salary Slip</a></li>
                <?php } ?>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/salary_payment_record.php" class="<?php echo $activePage === 'salary_payment_record' ? 'active' : ''; ?>">Salary Payment Record</a></li>
            </ul>
        </li>

        <li class="nav-group <?php echo in_array($activePage, $reportPages, true) ? 'open' : ''; ?>">
            <button type="button" class="nav-group-toggle">
                <span><span class="nav-icon">&#128202;</span> Reports</span>
                <span class="chevron">&#9662;</span>
            </button>
            <ul class="submenu">
                <?php if (hasRole([1, 4])) { ?>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/collection_report.php" class="<?php echo $activePage === 'collection_report' ? 'active' : ''; ?>">Collection Report</a></li>
                <li><a href="<?php echo e(BASE_URL); ?>/expenses/expense_report.php" class="<?php echo $activePage === 'expense_report' ? 'active' : ''; ?>">Expense Report</a></li>
                <?php } ?>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/salary_report.php" class="<?php echo $activePage === 'salary_report' ? 'active' : ''; ?>">Salary Report</a></li>
                <?php if (hasRole([1, 4])) { ?>
                <li><a href="<?php echo e(BASE_URL); ?>/admin/profit_loss_report.php" class="<?php echo $activePage === 'profit_loss_report' ? 'active' : ''; ?>">Profit / Loss Report</a></li>
                <?php } ?>
            </ul>
        </li>
        <?php } ?>

        <li class="sidebar-logout">
            <a href="<?php echo e(BASE_URL); ?>/logout.php">
                <span class="nav-icon">&#10162;</span> Logout
            </a>
        </li>
    </ul>
</aside>

<div class="main-content">
    <header class="navbar">
        <div class="navbar-left">
            <button type="button" class="menu-toggle" id="menuToggle" aria-label="Open menu">&#9776;</button>
            <div>
                <h3><?php echo e($pageTitle); ?></h3>
                <span class="navbar-sub"><?php echo e($pageSubtitle); ?></span>
            </div>
        </div>
        <div class="navbar-right">
            <div class="user-pill">
                <span class="user-name"><?php echo e($userName); ?></span>
                <span class="role-badge"><?php echo e($roleLabel); ?></span>
            </div>
            <a href="<?php echo e(BASE_URL); ?>/logout.php" class="btn btn-outline-sm">Logout</a>
        </div>
    </header>

    <main class="page-body">
