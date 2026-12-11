<?php
/**
 * ClassMate - Module G: Student Registration (CLM-YYYY-NNNN) & Edit Form
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('students', 'manage');

$allowedRelationships = ['Father', 'Mother', 'Guardian', 'Sibling', 'Other'];
$allowedStatuses = ['Active', 'Inactive'];

$editCode = normalizeStudentCode((string) ($_GET['student_code'] ?? $_POST['original_student_code'] ?? ''));
$isEdit = ($editCode !== '');
$existingStudent = null;

if ($isEdit) {
    $sStmt = $pdo->prepare("SELECT * FROM students WHERE student_code = ? LIMIT 1");
    $sStmt->execute([$editCode]);
    $existingStudent = $sStmt->fetch();
    if (!$existingStudent) {
        setFlash('error', "Student ID {$editCode} was not found.");
        redirectTo('modules/students/index.php');
    }
}

$flash = getFlash('student_form');
$fieldErrors = $flash['field_errors'] ?? [];
$old = $flash['old'] ?? [];
$pageErrors = $flash['errors'] ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.');
        redirectTo('modules/students/index.php');
    }

    $requireCode = $isEdit || (($_POST['id_mode'] ?? 'auto') === 'custom');
    $val = validateStudentPayload($_POST, $allowedRelationships, $allowedStatuses, $requireCode);
    $input = $val['data'];
    $errors = $val['errors'];
    $fErrors = $val['field_errors'];

    $oldInput = [
        'id_mode'               => $input['id_mode'],
        'student_code'          => $isEdit ? $editCode : $input['student_code'],
        'student_name'          => $input['student_name'],
        'dob'                   => $input['dob'],
        'address'               => $input['address'],
        'email'                 => $input['email'],
        'guardian_name'         => $input['guardian_name'],
        'guardian_relationship' => $input['guardian_relationship'],
        'guardian_contact'      => $input['guardian_contact_raw'],
        'course_code'           => $input['course_code'],
        'batch_code'            => $input['batch_code'],
        'admission_date'        => $input['admission_date'],
        'status'                => $input['status'],
    ];

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            try {
                // Verify Course exists
                $cStmt = $pdo->prepare("SELECT course_code, status FROM courses WHERE course_code = ? LIMIT 1");
                $cStmt->execute([$input['course_code']]);
                $courseRow = $cStmt->fetch();
                if (!$courseRow) {
                    $msg = 'Selected Course was not found.';
                    $errors[] = $msg;
                    $fErrors['course_code'] = $msg;
                } elseif (!$isEdit && $courseRow['status'] !== 'Active') {
                    $msg = 'Cannot enroll a new student into an Inactive Course.';
                    $errors[] = $msg;
                    $fErrors['course_code'] = $msg;
                }

                // Verify Batch belongs to Course & respects capacity
                if ($input['batch_code'] !== '') {
                    $bStmt = $pdo->prepare(
                        "SELECT b.batch_code, b.batch_name, b.course_code, b.capacity, b.status,
                                (SELECT COUNT(*) FROM students s WHERE s.batch_code = b.batch_code AND s.status = 'Active' AND s.student_code <> ?) AS active_other
                         FROM batches b
                         WHERE b.batch_code = ?
                         LIMIT 1"
                    );
                    $bStmt->execute([$isEdit ? $editCode : '', $input['batch_code']]);
                    $bRow = $bStmt->fetch();

                    if (!$bRow) {
                        $msg = 'Selected Batch was not found.';
                        $errors[] = $msg;
                        $fErrors['batch_code'] = $msg;
                    } elseif ($bRow['course_code'] !== $input['course_code']) {
                        $msg = 'Selected Batch does not belong to the chosen Course.';
                        $errors[] = $msg;
                        $fErrors['batch_code'] = $msg;
                    } elseif ($input['status'] === 'Active' && (int) $bRow['active_other'] >= (int) $bRow['capacity']) {
                        $msg = "Batch {$bRow['batch_code']} ({$bRow['batch_name']}) is already at full capacity ({$bRow['capacity']} seats).";
                        $errors[] = $msg;
                        $fErrors['batch_code'] = $msg;
                    }
                }

                $finalCode = $isEdit ? $editCode : ($input['id_mode'] === 'custom'
                    ? $input['student_code']
                    : generateNextStudentCode($pdo, $input['admission_date']));

                if (!$isEdit) {
                    $dupChk = $pdo->prepare("SELECT COUNT(*) FROM students WHERE student_code = ?");
                    $dupChk->execute([$finalCode]);
                    if ((int) $dupChk->fetchColumn() > 0) {
                        $msg = "Student ID '{$finalCode}' already exists. Use Auto-generate or enter a unique Student ID.";
                        $errors[] = $msg;
                        $fErrors['student_code'] = $msg;
                    }
                }

                if (!empty($errors)) {
                    $pdo->rollBack();
                } else {
                    $dobParam = $input['dob'] !== '' ? $input['dob'] : null;
                    $addrParam = $input['address'] !== '' ? $input['address'] : null;
                    $emailParam = $input['email'] !== '' ? $input['email'] : null;
                    $batchParam = $input['batch_code'] !== '' ? $input['batch_code'] : null;

                    if ($isEdit) {
                        $upd = $pdo->prepare(
                            "UPDATE students
                             SET student_name = ?, dob = ?, address = ?,
                                 guardian_name = ?, guardian_relationship = ?, guardian_contact = ?,
                                 email = ?, course_code = ?, batch_code = ?, admission_date = ?, status = ?
                             WHERE student_code = ?
                             LIMIT 1"
                        );
                        $upd->execute([
                            $input['student_name'],
                            $dobParam,
                            $addrParam,
                            $input['guardian_name'],
                            $input['guardian_relationship'],
                            $input['guardian_contact'],
                            $emailParam,
                            $input['course_code'],
                            $batchParam,
                            $input['admission_date'],
                            $input['status'],
                            $editCode,
                        ]);
                        $pdo->commit();
                        setFlash('success', "Student profile {$editCode} ({$input['student_name']}) updated.");
                        redirectTo('modules/students/profile.php?student_code=' . urlencode($editCode));
                    } else {
                        $ins = $pdo->prepare(
                            "INSERT INTO students (
                                student_code, student_name, dob, address,
                                guardian_name, guardian_relationship, guardian_contact, email,
                                course_code, batch_code, admission_date, status
                             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                        );
                        $ins->execute([
                            $finalCode,
                            $input['student_name'],
                            $dobParam,
                            $addrParam,
                            $input['guardian_name'],
                            $input['guardian_relationship'],
                            $input['guardian_contact'],
                            $emailParam,
                            $input['course_code'],
                            $batchParam,
                            $input['admission_date'],
                            $input['status'],
                        ]);
                        $pdo->commit();
                        setFlash('success', "Student {$finalCode} ({$input['student_name']}) registered successfully.");
                        redirectTo('modules/students/profile.php?student_code=' . urlencode($finalCode));
                    }
                }
            } catch (Throwable $tx) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $tx;
            }
        } catch (PDOException $e) {
            error_log('Student save error: ' . $e->getMessage());
            $errors[] = 'Unable to save student details right now.';
        }
    }

    setFlash('error', '', $errors, $fErrors, $oldInput, 'student_form');
    redirectTo('modules/students/form.php' . ($isEdit ? '?student_code=' . urlencode($editCode) : ''));
}

$courses = $pdo->query("SELECT course_code, course_name, status FROM courses ORDER BY course_code ASC")->fetchAll();
$batches = $pdo->query(
    "SELECT b.batch_code, b.batch_name, b.course_code, b.timing, b.capacity, b.status,
            (SELECT COUNT(*) FROM students s WHERE s.batch_code = b.batch_code AND s.status = 'Active') AS active_enrolled
     FROM batches b
     ORDER BY b.batch_code ASC"
)->fetchAll();

$defaultAdmDate = $old['admission_date'] ?? ($existingStudent['admission_date'] ?? date('Y-m-d'));
$suggestedCode = generateNextStudentCode($pdo, $defaultAdmDate);

$values = [
    'id_mode'               => $old['id_mode'] ?? 'auto',
    'student_code'          => $isEdit ? $existingStudent['student_code'] : ($old['student_code'] ?? $suggestedCode),
    'student_name'          => $old['student_name'] ?? ($existingStudent['student_name'] ?? ''),
    'dob'                   => $old['dob'] ?? ($existingStudent['dob'] ?? ''),
    'address'               => $old['address'] ?? ($existingStudent['address'] ?? ''),
    'email'                 => $old['email'] ?? ($existingStudent['email'] ?? ''),
    'guardian_name'         => $old['guardian_name'] ?? ($existingStudent['guardian_name'] ?? ''),
    'guardian_relationship' => $old['guardian_relationship'] ?? ($existingStudent['guardian_relationship'] ?? 'Father'),
    'guardian_contact'      => $old['guardian_contact'] ?? ($existingStudent['guardian_contact'] ?? ''),
    'course_code'           => $old['course_code'] ?? ($existingStudent['course_code'] ?? ($_GET['course_code'] ?? '')),
    'batch_code'            => $old['batch_code'] ?? ($existingStudent['batch_code'] ?? ($_GET['batch_code'] ?? '')),
    'admission_date'        => $defaultAdmDate,
    'status'                => $old['status'] ?? ($existingStudent['status'] ?? 'Active'),
];

$pageTitle = $isEdit ? ('Edit Student - ' . $editCode) : 'Register Student';
$activeNav = 'students';
$breadcrumbs = [
    ['label' => 'Students', 'url' => url('modules/students/index.php')],
    $isEdit ? ('Edit ' . $editCode) : 'Register Student',
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?php echo $isEdit ? ('Edit Student: ' . e($editCode)) : 'Register New Student'; ?></h1>
    <p class="page-subtitle">Maintain complete student identity (<code>CLM-YYYY-NNNN</code>), guardian details, course, and batch allotment.</p>
  </div>
  <div class="header-actions">
    <?php if ($isEdit): ?>
      <a href="<?php echo e(url('modules/students/profile.php?student_code=' . urlencode($editCode))); ?>" class="btn btn-outline">View Profile</a>
    <?php endif; ?>
    <a href="<?php echo e(url('modules/students/index.php')); ?>" class="btn btn-secondary">Back to Directory</a>
  </div>
</div>

<?php require __DIR__ . '/../../includes/flash.php'; ?>

<section class="card" style="max-width:960px;">
  <form method="POST" action="<?php echo e(url('modules/students/form.php' . ($isEdit ? '?student_code=' . urlencode($editCode) : ''))); ?>" novalidate>
    <?php echo csrfField(); ?>
    <?php if ($isEdit): ?>
      <input type="hidden" name="original_student_code" value="<?php echo e($editCode); ?>">
    <?php endif; ?>

    <div class="form-grid">
      <?php if (!$isEdit): ?>
        <div class="form-group">
          <label>Student ID Generation Mode</label>
          <div style="display:flex;gap:14px;padding:8px 0;flex-wrap:wrap;">
            <label style="display:flex;align-items:center;gap:6px;font-weight:500;cursor:pointer;">
              <input type="radio" name="id_mode" value="auto" <?php echo ($values['id_mode'] === 'auto') ? 'checked' : ''; ?> onchange="toggleStuIdMode(this.value)">
              Auto-Generate (<?php echo e($suggestedCode); ?>)
            </label>
            <label style="display:flex;align-items:center;gap:6px;font-weight:500;cursor:pointer;">
              <input type="radio" name="id_mode" value="custom" <?php echo ($values['id_mode'] === 'custom') ? 'checked' : ''; ?> onchange="toggleStuIdMode(this.value)">
              Custom Format (CLM-YYYY-NNNN)
            </label>
          </div>
        </div>
      <?php endif; ?>

      <div class="form-group">
        <label for="student_code">Student ID <span class="required">*</span></label>
        <input type="text" id="student_code" name="student_code"
               class="<?php echo fieldErrorClass($fieldErrors, 'student_code'); ?>"
               value="<?php echo e($values['student_code']); ?>"
               <?php echo ($isEdit || $values['id_mode'] === 'auto') ? 'readonly' : ''; ?>
               placeholder="CLM-2026-0001" maxlength="20">
        <span class="form-hint"><?php echo $isEdit ? 'Student ID cannot be altered once assigned.' : 'Standard format: CLM-YYYY-NNNN (e.g. ' . e($suggestedCode) . ').'; ?></span>
        <?php echo renderFieldError($fieldErrors, 'student_code'); ?>
      </div>

      <div class="form-group">
        <label for="student_name">Student Full Name <span class="required">*</span></label>
        <input type="text" id="student_name" name="student_name" class="<?php echo fieldErrorClass($fieldErrors, 'student_name'); ?>" value="<?php echo e($values['student_name']); ?>" maxlength="120" required>
        <?php echo renderFieldError($fieldErrors, 'student_name'); ?>
      </div>

      <div class="form-group">
        <label for="admission_date">Admission Date <span class="required">*</span></label>
        <input type="date" id="admission_date" name="admission_date" class="<?php echo fieldErrorClass($fieldErrors, 'admission_date'); ?>" value="<?php echo e($values['admission_date']); ?>" required>
        <?php echo renderFieldError($fieldErrors, 'admission_date'); ?>
      </div>

      <div class="form-group">
        <label for="dob">Date of Birth</label>
        <input type="date" id="dob" name="dob" class="<?php echo fieldErrorClass($fieldErrors, 'dob'); ?>" value="<?php echo e($values['dob']); ?>">
        <?php echo renderFieldError($fieldErrors, 'dob'); ?>
      </div>

      <div class="form-group">
        <label for="email">Student Email Address</label>
        <input type="email" id="email" name="email" class="<?php echo fieldErrorClass($fieldErrors, 'email'); ?>" value="<?php echo e($values['email']); ?>" maxlength="150" placeholder="student@example.com">
        <?php echo renderFieldError($fieldErrors, 'email'); ?>
      </div>

      <div class="form-group">
        <label for="guardian_name">Guardian Name <span class="required">*</span></label>
        <input type="text" id="guardian_name" name="guardian_name" class="<?php echo fieldErrorClass($fieldErrors, 'guardian_name'); ?>" value="<?php echo e($values['guardian_name']); ?>" maxlength="120" required>
        <?php echo renderFieldError($fieldErrors, 'guardian_name'); ?>
      </div>

      <div class="form-group">
        <label for="guardian_relationship">Guardian Relationship <span class="required">*</span></label>
        <select id="guardian_relationship" name="guardian_relationship" class="<?php echo fieldErrorClass($fieldErrors, 'guardian_relationship'); ?>" required>
          <?php foreach ($allowedRelationships as $rel): ?>
            <option value="<?php echo e($rel); ?>" <?php echo ($values['guardian_relationship'] === $rel) ? 'selected' : ''; ?>><?php echo e($rel); ?></option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'guardian_relationship'); ?>
      </div>

      <div class="form-group">
        <label for="guardian_contact">Guardian Phone Number <span class="required">*</span></label>
        <input type="tel" id="guardian_contact" name="guardian_contact" class="<?php echo fieldErrorClass($fieldErrors, 'guardian_contact'); ?>" value="<?php echo e($values['guardian_contact']); ?>" maxlength="15" placeholder="10-digit mobile" required>
        <?php echo renderFieldError($fieldErrors, 'guardian_contact'); ?>
      </div>

      <div class="form-group">
        <label for="course_code">Enrolled Course <span class="required">*</span></label>
        <select id="course_code" name="course_code" data-batch-target="batch_code" class="<?php echo fieldErrorClass($fieldErrors, 'course_code'); ?>" required>
          <option value="">-- Select Course --</option>
          <?php foreach ($courses as $c): ?>
            <option value="<?php echo e($c['course_code']); ?>" <?php echo ($values['course_code'] === $c['course_code']) ? 'selected' : ''; ?>>
              <?php echo e($c['course_code'] . ' - ' . $c['course_name'] . ($c['status'] !== 'Active' ? ' [Inactive]' : '')); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'course_code'); ?>
      </div>

      <div class="form-group">
        <label for="batch_code">Allotted Batch (Course-Matched)</label>
        <select id="batch_code" name="batch_code" class="<?php echo fieldErrorClass($fieldErrors, 'batch_code'); ?>">
          <option value="">-- Optional / Unassigned --</option>
          <?php foreach ($batches as $b): ?>
            <option value="<?php echo e($b['batch_code']); ?>" data-course="<?php echo e($b['course_code']); ?>" <?php echo ($values['batch_code'] === $b['batch_code']) ? 'selected' : ''; ?>>
              <?php echo e($b['batch_code'] . ' - ' . $b['batch_name'] . ' (' . $b['timing'] . ' | Seats: ' . $b['active_enrolled'] . '/' . $b['capacity'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'batch_code'); ?>
      </div>

      <div class="form-group">
        <label for="status">Enrollment Status <span class="required">*</span></label>
        <select id="status" name="status" class="<?php echo fieldErrorClass($fieldErrors, 'status'); ?>" required>
          <?php foreach ($allowedStatuses as $st): ?>
            <option value="<?php echo e($st); ?>" <?php echo ($values['status'] === $st) ? 'selected' : ''; ?>><?php echo e($st); ?></option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'status'); ?>
      </div>

      <div class="form-group span-2">
        <label for="address">Residential Address</label>
        <textarea id="address" name="address" rows="2" maxlength="255" class="<?php echo fieldErrorClass($fieldErrors, 'address'); ?>"><?php echo e($values['address']); ?></textarea>
        <?php echo renderFieldError($fieldErrors, 'address'); ?>
      </div>
    </div>

    <div class="form-actions">
      <a href="<?php echo e(url('modules/students/index.php')); ?>" class="btn btn-secondary">Cancel</a>
      <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Save Student Changes' : 'Register Student'; ?></button>
    </div>
  </form>
</section>

<?php if (!$isEdit): ?>
<script>
function toggleStuIdMode(mode) {
  var inp = document.getElementById('student_code');
  if (!inp) return;
  if (mode === 'custom') {
    inp.readOnly = false;
    inp.focus();
  } else {
    inp.readOnly = true;
    inp.value = <?php echo json_encode($suggestedCode); ?>;
  }
}
</script>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
