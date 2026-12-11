<?php
/**
 * ClassMate - Module H: Add / Edit Teacher (Syncs `teachers` and `staff` tables)
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('teachers', 'manage');

$editCode = strtoupper(trim((string) ($_GET['code'] ?? $_POST['original_code'] ?? '')));
$isEdit = ($editCode !== '');
$existingTeacher = null;

if ($isEdit) {
    $tStmt = $pdo->prepare("SELECT * FROM teachers WHERE teacher_code = ? LIMIT 1");
    $tStmt->execute([$editCode]);
    $existingTeacher = $tStmt->fetch();
    if (!$existingTeacher) {
        setFlash('error', "Teacher {$editCode} was not found.");
        redirectTo('modules/teachers/index.php');
    }
}

$flash = getFlash('teacher_form');
$fieldErrors = $flash['field_errors'] ?? [];
$old = $flash['old'] ?? [];
$pageErrors = $flash['errors'] ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.');
        redirectTo('modules/teachers/index.php');
    }

    $val = validateTeacherPayload($_POST);
    $input = $val['data'];
    $errors = $val['errors'];
    $fErrors = $val['field_errors'];

    $oldInput = [
        'teacher_code' => $isEdit ? $editCode : $input['teacher_code'],
        'teacher_name' => $input['teacher_name'],
        'contact'      => $input['contact_raw'],
        'email'        => $input['email'],
        'subject'      => $input['subject'],
        'availability' => $input['availability'],
        'status'       => $input['status'],
    ];

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            try {
                if (!$isEdit) {
                    $dupStmt = $pdo->prepare("SELECT COUNT(*) FROM teachers WHERE teacher_code = ?");
                    $dupStmt->execute([$input['teacher_code']]);
                    if ((int) $dupStmt->fetchColumn() > 0) {
                        $msg = "Teacher Code '{$input['teacher_code']}' already exists.";
                        $errors[] = $msg;
                        $fErrors['teacher_code'] = $msg;
                    }
                }

                // Check duplicate email across other teachers
                $emailDup = $pdo->prepare("SELECT teacher_code FROM teachers WHERE email = ? AND teacher_code <> ? LIMIT 1");
                $emailDup->execute([$input['email'], $isEdit ? $editCode : '']);
                if ($otherCode = $emailDup->fetchColumn()) {
                    $msg = "Email '{$input['email']}' is already registered for teacher {$otherCode}.";
                    $errors[] = $msg;
                    $fErrors['email'] = $msg;
                }

                if (!empty($errors)) {
                    $pdo->rollBack();
                } else {
                    if ($isEdit) {
                        $pdo->prepare(
                            "UPDATE teachers
                             SET teacher_name = ?, contact = ?, email = ?, subject = ?, availability = ?, status = ?
                             WHERE teacher_code = ?
                             LIMIT 1"
                        )->execute([
                            $input['teacher_name'],
                            $input['contact'],
                            $input['email'],
                            $input['subject'],
                            $input['availability'],
                            $input['status'],
                            $editCode,
                        ]);

                        $stfChk = $pdo->prepare("SELECT id FROM staff WHERE teacher_code = ? LIMIT 1");
                        $stfChk->execute([$editCode]);
                        if ($stfChk->fetchColumn()) {
                            $pdo->prepare(
                                "UPDATE staff
                                 SET full_name = ?, phone = ?, email = ?, subject = ?, availability = ?, status = ?
                                 WHERE teacher_code = ?"
                            )->execute([
                                $input['teacher_name'],
                                $input['contact'],
                                $input['email'],
                                $input['subject'],
                                $input['availability'],
                                $input['status'],
                                $editCode,
                            ]);
                        } else {
                            $staffCode = generateSequentialCode($pdo, 'staff', 'staff_code', 'STF', 3);
                            $pdo->prepare(
                                "INSERT INTO staff (staff_code, full_name, role, designation, department, phone, email, subject, availability, teacher_code, status)
                                 VALUES (?, ?, 'Teacher', 'Faculty', 'Academic Department', ?, ?, ?, ?, ?, ?)"
                            )->execute([
                                $staffCode,
                                $input['teacher_name'],
                                $input['contact'],
                                $input['email'],
                                $input['subject'],
                                $input['availability'],
                                $editCode,
                                $input['status'],
                            ]);
                        }

                        $pdo->commit();
                        setFlash('success', "Teacher {$editCode} ({$input['teacher_name']}) updated across teachers & staff.");
                    } else {
                        $pdo->prepare(
                            "INSERT INTO teachers (teacher_code, teacher_name, contact, email, subject, availability, status)
                             VALUES (?, ?, ?, ?, ?, ?, ?)"
                        )->execute([
                            $input['teacher_code'],
                            $input['teacher_name'],
                            $input['contact'],
                            $input['email'],
                            $input['subject'],
                            $input['availability'],
                            $input['status'],
                        ]);

                        $staffCode = generateSequentialCode($pdo, 'staff', 'staff_code', 'STF', 3);
                        $pdo->prepare(
                            "INSERT INTO staff (staff_code, full_name, role, designation, department, phone, email, subject, availability, teacher_code, status)
                             VALUES (?, ?, 'Teacher', 'Faculty', 'Academic Department', ?, ?, ?, ?, ?, ?)"
                        )->execute([
                            $staffCode,
                            $input['teacher_name'],
                            $input['contact'],
                            $input['email'],
                            $input['subject'],
                            $input['availability'],
                            $input['teacher_code'],
                            $input['status'],
                        ]);

                        $pdo->commit();
                        setFlash('success', "Teacher {$input['teacher_code']} ({$input['teacher_name']}) added successfully.");
                    }

                    redirectTo('modules/teachers/index.php');
                }
            } catch (Throwable $tx) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $tx;
            }
        } catch (PDOException $e) {
            error_log('Teacher save error: ' . $e->getMessage());
            $errors[] = 'Unable to save teacher details right now.';
        }
    }

    setFlash('error', '', $errors, $fErrors, $oldInput, 'teacher_form');
    redirectTo('modules/teachers/form.php' . ($isEdit ? '?code=' . urlencode($editCode) : ''));
}

$suggestedCode = $isEdit ? $editCode : generateSequentialCode($pdo, 'teachers', 'teacher_code', 'TCH', 3);
$values = [
    'teacher_code' => $old['teacher_code'] ?? ($existingTeacher['teacher_code'] ?? $suggestedCode),
    'teacher_name' => $old['teacher_name'] ?? ($existingTeacher['teacher_name'] ?? ''),
    'contact'      => $old['contact'] ?? ($existingTeacher['contact'] ?? ''),
    'email'        => $old['email'] ?? ($existingTeacher['email'] ?? ''),
    'subject'      => $old['subject'] ?? ($existingTeacher['subject'] ?? ''),
    'availability' => $old['availability'] ?? ($existingTeacher['availability'] ?? ''),
    'status'       => $old['status'] ?? ($existingTeacher['status'] ?? 'Active'),
];

$pageTitle = $isEdit ? ('Edit Teacher - ' . $editCode) : 'Add Teacher';
$activeNav = 'teachers';
$breadcrumbs = [
    ['label' => 'Teachers', 'url' => url('modules/teachers/index.php')],
    $isEdit ? ('Edit ' . $editCode) : 'Add Teacher',
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?php echo $isEdit ? ('Edit Teacher: ' . e($editCode)) : 'Add Faculty Member'; ?></h1>
    <p class="page-subtitle">Automatically keeps both <code>teachers</code> and <code>staff</code> tables synchronized.</p>
  </div>
  <div class="header-actions">
    <a href="<?php echo e(url('modules/teachers/index.php')); ?>" class="btn btn-secondary">Back to Teachers</a>
  </div>
</div>

<?php require __DIR__ . '/../../includes/flash.php'; ?>

<section class="card" style="max-width:840px;">
  <form method="POST" action="<?php echo e(url('modules/teachers/form.php' . ($isEdit ? '?code=' . urlencode($editCode) : ''))); ?>" novalidate>
    <?php echo csrfField(); ?>
    <?php if ($isEdit): ?>
      <input type="hidden" name="original_code" value="<?php echo e($editCode); ?>">
    <?php endif; ?>

    <div class="form-grid">
      <div class="form-group">
        <label for="teacher_code">Teacher Code <span class="required">*</span></label>
        <input type="text" id="teacher_code" name="teacher_code" class="<?php echo fieldErrorClass($fieldErrors, 'teacher_code'); ?>" value="<?php echo e($values['teacher_code']); ?>" <?php echo $isEdit ? 'readonly' : ''; ?> maxlength="20" required>
        <?php echo renderFieldError($fieldErrors, 'teacher_code'); ?>
      </div>

      <div class="form-group">
        <label for="teacher_name">Teacher Full Name <span class="required">*</span></label>
        <input type="text" id="teacher_name" name="teacher_name" class="<?php echo fieldErrorClass($fieldErrors, 'teacher_name'); ?>" value="<?php echo e($values['teacher_name']); ?>" maxlength="120" required>
        <?php echo renderFieldError($fieldErrors, 'teacher_name'); ?>
      </div>

      <div class="form-group">
        <label for="contact">Phone Number <span class="required">*</span></label>
        <input type="tel" id="contact" name="contact" class="<?php echo fieldErrorClass($fieldErrors, 'contact'); ?>" value="<?php echo e($values['contact']); ?>" maxlength="15" placeholder="10-digit phone" required>
        <?php echo renderFieldError($fieldErrors, 'contact'); ?>
      </div>

      <div class="form-group">
        <label for="email">Official Email <span class="required">*</span></label>
        <input type="email" id="email" name="email" class="<?php echo fieldErrorClass($fieldErrors, 'email'); ?>" value="<?php echo e($values['email']); ?>" maxlength="150" required>
        <?php echo renderFieldError($fieldErrors, 'email'); ?>
      </div>

      <div class="form-group">
        <label for="subject">Primary Subject / Specialization <span class="required">*</span></label>
        <input type="text" id="subject" name="subject" class="<?php echo fieldErrorClass($fieldErrors, 'subject'); ?>" value="<?php echo e($values['subject']); ?>" placeholder="e.g. Full Stack PHP & MySQL" maxlength="100" required>
        <?php echo renderFieldError($fieldErrors, 'subject'); ?>
      </div>

      <div class="form-group">
        <label for="availability">Availability Schedule <span class="required">*</span></label>
        <input type="text" id="availability" name="availability" class="<?php echo fieldErrorClass($fieldErrors, 'availability'); ?>" value="<?php echo e($values['availability']); ?>" placeholder="e.g. Mon-Sat, Morning & Evening" maxlength="100" required>
        <?php echo renderFieldError($fieldErrors, 'availability'); ?>
      </div>

      <div class="form-group">
        <label for="status">Status <span class="required">*</span></label>
        <select id="status" name="status" class="<?php echo fieldErrorClass($fieldErrors, 'status'); ?>" required>
          <option value="Active" <?php echo ($values['status'] === 'Active') ? 'selected' : ''; ?>>Active</option>
          <option value="Inactive" <?php echo ($values['status'] === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
        </select>
        <?php echo renderFieldError($fieldErrors, 'status'); ?>
      </div>
    </div>

    <div class="form-actions">
      <a href="<?php echo e(url('modules/teachers/index.php')); ?>" class="btn btn-secondary">Cancel</a>
      <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Update Teacher' : 'Save Teacher'; ?></button>
    </div>
  </form>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
