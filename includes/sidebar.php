<?php
/**
 * ClassMate - Unified Sidebar Navigation (Academic + Finance & Staff)
 */

$activeNav = $activeNav ?? ($activePage ?? '');

$navGroups = [
    [
        'id'    => 'course_batch',
        'label' => 'Courses & Batches',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
        'items' => [
            ['key' => 'courses',        'module' => 'courses', 'action' => 'view', 'label' => 'Course Management',   'href' => url('modules/courses/index.php')],
            ['key' => 'batches',        'module' => 'batches', 'action' => 'view', 'label' => 'Batch Management',    'href' => url('modules/batches/index.php')],
            ['key' => 'batch_students', 'module' => 'batches', 'action' => 'view', 'label' => 'Batch-wise Students', 'href' => url('modules/batches/students.php')],
        ],
    ],
    [
        'id'    => 'inquiry_admission',
        'label' => 'Inquiries & Admissions',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
        'items' => [
            ['key' => 'inquiries',  'module' => 'inquiries',  'action' => 'view', 'label' => 'Inquiry Management', 'href' => url('modules/inquiries/index.php')],
            ['key' => 'followups',  'module' => 'followups',  'action' => 'view', 'label' => 'Follow-up Schedule', 'href' => url('modules/followups/index.php')],
            ['key' => 'admissions', 'module' => 'admissions', 'action' => 'view', 'label' => 'Admission Desk',     'href' => url('modules/admissions/index.php')],
        ],
    ],
    [
        'id'    => 'students_faculty',
        'label' => 'Students & Faculty',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>',
        'items' => [
            ['key' => 'students',        'module' => 'students', 'action' => 'view', 'label' => 'Student Directory',   'href' => url('modules/students/index.php')],
            ['key' => 'student_profile', 'module' => 'students', 'action' => 'view', 'label' => 'Student Profile & ID','href' => url('modules/students/profile.php')],
            ['key' => 'teachers',        'module' => 'teachers', 'action' => 'view', 'label' => 'Teachers & Faculty',  'href' => url('modules/teachers/index.php')],
            ['key' => 'teacher_assign',  'module' => 'teachers', 'action' => 'view', 'label' => 'Batch Assignments',   'href' => url('modules/teachers/assign.php')],
        ],
    ],
    [
        'id'    => 'exams_results',
        'label' => 'Tests, Marks & Results',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
        'items' => [
            ['key' => 'tests',        'module' => 'tests',   'action' => 'view',   'label' => 'Test Management',       'href' => url('modules/tests/index.php')],
            ['key' => 'marks_entry',  'module' => 'marks',   'action' => 'manage', 'label' => 'Marks Entry',           'href' => url('modules/marks/entry.php')],
            ['key' => 'marks_bulk',   'module' => 'marks',   'action' => 'manage', 'label' => 'Bulk Marks Matrix',     'href' => url('modules/marks/bulk.php')],
            ['key' => 'marks_edit',   'module' => 'marks',   'action' => 'manage', 'label' => 'Edit & Validate Marks', 'href' => url('modules/marks/edit.php')],
            ['key' => 'results',      'module' => 'results', 'action' => 'view',   'label' => 'Result Management',     'href' => url('modules/results/index.php')],
            ['key' => 'marks_report', 'module' => 'marks',   'action' => 'view',   'label' => 'Test Marks Analytics',  'href' => url('modules/marks/report.php')],
            ['key' => 'reports',      'module' => 'reports', 'action' => 'view',   'label' => 'Academic Reports Hub',  'href' => url('modules/reports/index.php')],
        ],
    ],
    [
        'id'    => 'fee_mgmt',
        'label' => 'Fee Management',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>',
        'items' => [
            ['key' => 'course_fees',      'module' => 'fee_structures', 'action' => 'view', 'label' => 'Fee Structure',         'href' => url('admin/course_fees.php')],
            ['key' => 'installment_form', 'module' => 'installments',   'action' => 'view', 'label' => 'Installments',          'href' => url('fee_collection/installment_form.php')],
            ['key' => 'fee_collection',   'module' => 'fee_collection', 'action' => 'view', 'label' => 'Fee Collection',        'href' => url('fee_collection/fee_collection.php')],
            ['key' => 'receipt_list',     'module' => 'receipts',       'action' => 'view', 'label' => 'Receipt List & Search', 'href' => url('fee_collection/receipt_list.php')],
            ['key' => 'receipt',          'module' => 'receipts',       'action' => 'view', 'label' => 'Printable Receipt',     'href' => url('fee_collection/receipt.php')],
            ['key' => 'pending_fees',     'module' => 'pending_fees',   'action' => 'view', 'label' => 'Pending Fees',          'href' => url('fee_collection/pending_fees.php')],
            ['key' => 'dues_followup',    'module' => 'dues_followup',  'action' => 'view', 'label' => 'Dues Follow-up',        'href' => url('fee_collection/dues_followup.php')],
        ],
    ],
    [
        'id'    => 'expenses_mgmt',
        'label' => 'Expenses',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>',
        'items' => [
            ['key' => 'expense_categories', 'module' => 'expense_categories', 'action' => 'view', 'label' => 'Expense Categories',  'href' => url('expenses/expense_categories.php')],
            ['key' => 'add_expense',        'module' => 'expenses',           'action' => 'view', 'label' => 'Add Expense',         'href' => url('expenses/add_expense.php')],
            ['key' => 'expense_list',       'module' => 'expenses',           'action' => 'view', 'label' => 'Expense List & Edit', 'href' => url('expenses/expense_list.php')],
        ],
    ],
    [
        'id'    => 'staff_att',
        'label' => 'Staff & Attendance',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'items' => [
            ['key' => 'teaching_staff',     'module' => 'staff',        'action' => 'manage', 'label' => 'Teaching Staff Form', 'href' => url('admin/teaching_staff.php')],
            ['key' => 'office_staff',       'module' => 'staff',        'action' => 'manage', 'label' => 'Office Staff Form',   'href' => url('admin/office_staff.php')],
            ['key' => 'support_staff',      'module' => 'staff',        'action' => 'manage', 'label' => 'Support Staff Form',  'href' => url('admin/support_staff.php')],
            ['key' => 'staff_list',         'module' => 'staff',        'action' => 'view',   'label' => 'Staff List & Search', 'href' => url('admin/staff_list.php')],
            ['key' => 'designations',       'module' => 'designations', 'action' => 'manage', 'label' => 'Designations',        'href' => url('admin/designations.php')],
            ['key' => 'attendance',         'module' => 'attendance',   'action' => 'manage', 'label' => 'Staff Attendance',    'href' => url('admin/attendance.php')],
            ['key' => 'monthly_attendance', 'module' => 'attendance',   'action' => 'view',   'label' => 'Monthly Attendance',  'href' => url('admin/monthly_attendance.php')],
        ],
    ],
    [
        'id'    => 'salary_payroll',
        'label' => 'Salary & Payroll',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>',
        'items' => [
            ['key' => 'salary_setup',          'module' => 'salary_setup',          'action' => 'manage', 'label' => 'Salary Setup',          'href' => url('admin/salary_setup.php')],
            ['key' => 'deduction',             'module' => 'salary_deduction',      'action' => 'manage', 'label' => 'Salary Deductions',     'href' => url('admin/deduction.php')],
            ['key' => 'salary_calculation',    'module' => 'salary_calculation',    'action' => 'manage', 'label' => 'Salary Calculation',    'href' => url('admin/salary_calculation.php')],
            ['key' => 'salary_slip',           'module' => 'salary_slip',           'action' => 'view',   'label' => 'Salary Slip',           'href' => url('admin/salary_slip.php')],
            ['key' => 'salary_payment_record', 'module' => 'salary_payment_record', 'action' => 'view',   'label' => 'Salary Payment Record', 'href' => url('admin/salary_payment_record.php')],
        ],
    ],
    [
        'id'    => 'finance_reports',
        'label' => 'Financial Reports',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
        'items' => [
            ['key' => 'collection_report',  'module' => 'finance_reports', 'action' => 'view', 'label' => 'Collection Report',    'href' => url('admin/collection_report.php')],
            ['key' => 'expense_report',     'module' => 'finance_reports', 'action' => 'view', 'label' => 'Expense Report',       'href' => url('expenses/expense_report.php')],
            ['key' => 'salary_report',      'module' => 'salary_report',   'action' => 'view', 'label' => 'Salary Report',        'href' => url('admin/salary_report.php')],
            ['key' => 'profit_loss_report', 'module' => 'finance_reports', 'action' => 'view', 'label' => 'Profit / Loss Report', 'href' => url('admin/profit_loss_report.php')],
        ],
    ],
];
?>
<aside class="sidebar" id="sidebar" aria-label="Primary Navigation">
  <div class="sidebar-brand">
    <a href="<?php echo e(url('dashboard.php')); ?>" style="display:block;">
      <img src="<?php echo e(url('assets/img/logo-white.svg')); ?>" alt="ClassMate Logo">
    </a>
    <button type="button" class="sidebar-close" id="sidebarClose" aria-label="Close Menu">&times;</button>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section-label">Overview</div>
    <ul class="nav-menu">
      <li>
        <a href="<?php echo e(url('dashboard.php')); ?>" class="nav-link <?php echo ($activeNav === 'dashboard') ? 'active' : ''; ?>">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
          <span>Common Dashboard</span>
        </a>
      </li>
    </ul>

    <div class="nav-section-label">Modules</div>
    <?php foreach ($navGroups as $group): ?>
      <?php
        $visibleItems = array_filter($group['items'], static function ($item) {
            return canAccess($item['module'], $item['action']);
        });
        if (empty($visibleItems)) {
            continue;
        }
        $isGroupActive = false;
        foreach ($visibleItems as $vi) {
            if ($activeNav === $vi['key']) {
                $isGroupActive = true;
                break;
            }
        }
      ?>
      <div class="nav-group <?php echo $isGroupActive ? 'open' : ''; ?>">
        <button type="button" class="nav-group-toggle">
          <span class="nav-left">
            <?php echo $group['icon']; ?>
            <span><?php echo e($group['label']); ?></span>
          </span>
          <span class="chevron">&#9662;</span>
        </button>
        <ul class="submenu">
          <?php foreach ($visibleItems as $item): ?>
            <li>
              <a href="<?php echo e($item['href']); ?>" class="nav-link <?php echo ($activeNav === $item['key']) ? 'active' : ''; ?>">
                <span><?php echo e($item['label']); ?></span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  </nav>

  <div class="sidebar-footer">
    <div><strong>ClassMate Integrated</strong></div>
    <div>Academic, Finance &amp; Staff Suite</div>
  </div>
</aside>
