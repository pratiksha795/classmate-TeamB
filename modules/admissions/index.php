<?php
/**
 * ClassMate - Module F: Admission Management & Inquiry Conversion
 * Creates Student directly inside `students` table with `CLM-YYYY-NNNN` ID and prevents duplicate conversion.
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('admissions', 'manage');

$allowedRelationships = ['Father', 'Mother', 'Guardian', 'Sibling', 'Other'];
$flash = getFlash('admission_form');
$fieldErrors = $flash['field_errors'] ?? [];
$old = $flash['old'] ?? [];
$pageErrors = $flash['errors'] ?? [];

$selectedInquiryCode = strtoupper(trim((string) ($_GET['inquiry_code'] ?? $old['inquiry_code'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.', [], [], [], 'admission_form');
        redirectTo('modules/admissions/index.php');
    }

    $val = validateAdmissionPayload($_POST, $allowedRelationships);
    $input = $val['data'];
    $errors = $val['errors'];
    $fErrors = $val['field_errors'];

    $oldInput = [
        'inquiry_code'          => $input['inquiry_code'],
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
    ];

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            try {
                // Verify Course
                $cStmt = $pdo->prepare("SELECT course_code, course_name, status FROM courses WHERE course_code = ? LIMIT 1");
                $cStmt->execute([$input['course_code']]);
                $courseRow = $cStmt->fetch();
                if (!$courseRow || $courseRow['status'] !== 'Active') {
                    $msg = 'Selected Course does not exist or is inactive.';
                    $errors[] = $msg;
                    $fErrors['course_code'] = $msg;
                }

                // Verify Batch belongs to Course & check capacity
                if ($input['batch_code'] !== '') {
                    $bStmt = $pdo->prepare(
                        "SELECT b.batch_code, b.batch_name, b.course_code, b.capacity, b.status,
                                (SELECT COUNT(*) FROM students s WHERE s.batch_code = b.batch_code AND s.status = 'Active') AS active_enrolled
                         FROM batches b
                         WHERE b.batch_code = ?
                         LIMIT 1"
                    );
                    $bStmt->execute([$input['batch_code']]);
                    $bRow = $bStmt->fetch();
                    if (!$bRow || $bRow['status'] !== 'Active') {
                        $msg = 'Selected Batch does not exist or is inactive.';
                        $errors[] = $msg;
                        $fErrors['batch_code'] = $msg;
                    } elseif ($bRow['course_code'] !== $input['course_code']) {
                        $msg = 'Selected Batch does not belong to the chosen Course.';
                        $errors[] = $msg;
                        $fErrors['batch_code'] = $msg;
                    } elseif ((int) $bRow['active_enrolled'] >= (int) $bRow['capacity']) {
                        $msg = "Batch {$bRow['batch_code']} ({$bRow['batch_name']}) has reached its maximum seat capacity ({$bRow['capacity']}).";
                        $errors[] = $msg;
                        $fErrors['batch_code'] = $msg;
                    }
                }

                // Strictly prevent duplicate conversion of the same inquiry
                if ($input['inquiry_code'] !== '') {
                    $iStmt = $pdo->prepare("SELECT inquiry_code, inquiry_status FROM inquiries WHERE inquiry_code = ? FOR UPDATE");
                    $iStmt->execute([$input['inquiry_code']]);
                    $inqRow = $iStmt->fetch();
                    if (!$inqRow) {
                        $msg = "Inquiry {$input['inquiry_code']} was not found.";
                        $errors[] = $msg;
                        $fErrors['inquiry_code'] = $msg;
                    } else {
                        $stuDupStmt = $pdo->prepare("SELECT student_code FROM students WHERE inquiry_code = ? LIMIT 1");
                        $stuDupStmt->execute([$input['inquiry_code']]);
                        $alreadyStudentCode = $stuDupStmt->fetchColumn();
                        if ($inqRow['inquiry_status'] === 'Converted' || $alreadyStudentCode) {
                            $msg = "Duplicate conversion blocked: Inquiry {$input['inquiry_code']} is already converted" . ($alreadyStudentCode ? " ({$alreadyStudentCode})" : '') . '.';
                            $errors[] = $msg;
                            $fErrors['inquiry_code'] = $msg;
                        }
                    }
                }

                if (!empty($errors)) {
                    $pdo->rollBack();
                } else {
                    $studentCode = generateNextStudentCode($pdo, $input['admission_date']);
                    $dobParam = $input['dob'] !== '' ? $input['dob'] : null;
                    $addrParam = $input['address'] !== '' ? $input['address'] : null;
                    $emailParam = $input['email'] !== '' ? $input['email'] : null;
                    $batchParam = $input['batch_code'] !== '' ? $input['batch_code'] : null;
                    $inqParam = $input['inquiry_code'] !== '' ? $input['inquiry_code'] : null;

                    $insStu = $pdo->prepare(
                        "INSERT INTO students (
                            student_code, student_name, dob, address,
                            guardian_name, guardian_relationship, guardian_contact, email, inquiry_code,
                            course_code, batch_code, admission_date, status
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')"
                    );
                    $insStu->execute([
                        $studentCode,
                        $input['student_name'],
                        $dobParam,
                        $addrParam,
                        $input['guardian_name'],
                        $input['guardian_relationship'],
                        $input['guardian_contact'],
                        $emailParam,
                        $inqParam,
                        $input['course_code'],
                        $batchParam,
                        $input['admission_date'],
                    ]);

                    if ($inqParam !== null) {
                        $pdo->prepare("UPDATE inquiries SET inquiry_status = 'Converted' WHERE inquiry_code = ?")
                            ->execute([$inqParam]);

                        $pdo->prepare(
                            "INSERT INTO inquiry_followups (inquiry_code, followup_note, next_followup_date, followup_status)
                             VALUES (?, ?, ?, 'Converted')"
                        )->execute([
                            $inqParam,
                            "Admitted as Official Student ID {$studentCode}.",
                            $input['admission_date'],
                        ]);
                    }

                    $pdo->commit();
                    setFlash('success', "Admission confirmed! Official Student ID {$studentCode} created for {$input['student_name']}.");
                    redirectTo('modules/admissions/confirmation.php?student_code=' . urlencode($studentCode));
                }
            } catch (Throwable $tx) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $tx;
            }
        } catch (PDOException $e) {
            error_log('Admission conversion error: ' . $e->getMessage());
            $errors[] = 'Unable to complete admission right now.';
        }
    }

    setFlash('error', '', $errors, $fErrors, $oldInput, 'admission_form');
    redirectTo('modules/admissions/index.php' . ($input['inquiry_code'] !== '' ? ('?inquiry_code=' . urlencode($input['inquiry_code'])) : ''));
}

// Fetch convertible (not-yet-converted) inquiries + courses + active batches + recent admissions
$convertibleInquiries = $pdo->query(
    "SELECT i.inquiry_code, i.prospect_name, i.parent_contact, i.mobile_number, i.email,
            i.interested_course, i.course_code, i.inquiry_status
     FROM inquiries i
     WHERE i.inquiry_status <> 'Converted'
       AND NOT EXISTS (SELECT 1 FROM students s WHERE s.inquiry_code = i.inquiry_code)
     ORDER BY i.inquiry_code DESC"
)->fetchAll();

$prefillInquiry = null;
$blockedConvertedMsg = '';
if ($selectedInquiryCode !== '') {
    foreach ($convertibleInquiries as $ci) {
        if ($ci['inquiry_code'] === $selectedInquiryCode) {
            $prefillInquiry = $ci;
            break;
        }
    }
    if (!$prefillInquiry) {
        $chkInq = $pdo->prepare("SELECT inquiry_code, prospect_name, inquiry_status FROM inquiries WHERE inquiry_code = ? LIMIT 1");
        $chkInq->execute([$selectedInquiryCode]);
        $found = $chkInq->fetch();
        if ($found && $found['inquiry_status'] === 'Converted') {
            $blockedConvertedMsg = "Inquiry {$found['inquiry_code']} ({$found['prospect_name']}) has already been converted to a Student record. Duplicate conversion is blocked.";
        }
    }
}

$courses = $pdo->query("SELECT course_code, course_name, duration, fees FROM courses WHERE status = 'Active' ORDER BY course_code ASC")->fetchAll();
$batches = $pdo->query(
    "SELECT b.batch_code, b.batch_name, b.course_code, b.timing, b.capacity,
            (SELECT COUNT(*) FROM students s WHERE s.batch_code = b.batch_code AND s.status = 'Active') AS active_enrolled
     FROM batches b
     WHERE b.status = 'Active'
     ORDER BY b.batch_code ASC"
)->fetchAll();

// Smart course pre-match when converting from inquiry
$matchedCourseCode = $prefillInquiry['course_code'] ?? '';
if ($matchedCourseCode === '' && $prefillInquiry && !empty($prefillInquiry['interested_course'])) {
    foreach ($courses as $cr) {
        if (
            strcasecmp($prefillInquiry['interested_course'], $cr['course_name']) === 0
            || stripos($prefillInquiry['interested_course'], $cr['course_name']) !== false
            || stripos($cr['course_name'], str_replace(['Course A - ', 'Course B - ', 'Course C - ', 'Course D - ', 'Course E - '], '', $prefillInquiry['interested_course'])) !== false
        ) {
            $matchedCourseCode = $cr['course_code'];
            break;
        }
    }
}

$recentAdmissions = $pdo->query(
    "SELECT s.student_code, s.student_name, s.inquiry_code, s.guardian_name, s.guardian_contact,
            s.admission_date, c.course_name, b.batch_name
     FROM students s
     LEFT JOIN courses c ON c.course_code = s.course_code
     LEFT JOIN batches b ON b.batch_code = s.batch_code
     ORDER BY s.id DESC
     LIMIT 10"
)->fetchAll();

$previewStudentCode = generateNextStudentCode($pdo, $old['admission_date'] ?? date('Y-m-d'));

$values = [
    'inquiry_code'          => $old['inquiry_code'] ?? ($prefillInquiry['inquiry_code'] ?? ''),
    'student_name'          => $old['student_name'] ?? ($prefillInquiry['prospect_name'] ?? ''),
    'dob'                   => $old['dob'] ?? '',
    'address'               => $old['address'] ?? '',
    'email'                 => $old['email'] ?? ($prefillInquiry['email'] ?? ''),
    'guardian_name'         => $old['guardian_name'] ?? ($prefillInquiry['parent_contact'] ?? ''),
    'guardian_relationship' => $old['guardian_relationship'] ?? 'Father',
    'guardian_contact'      => $old['guardian_contact'] ?? ($prefillInquiry['mobile_number'] ?? ''),
    'course_code'           => $old['course_code'] ?? $matchedCourseCode,
    'batch_code'            => $old['batch_code'] ?? '',
    'admission_date'        => $old['admission_date'] ?? date('Y-m-d'),
];

$pageTitle = 'Admission Management';
$activeNav = 'admissions';
$breadcrumbs = ['Admission Desk'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Admission Desk &amp; Inquiry Conversion</h1>
    <p class="page-subtitle">Convert an existing inquiry or directly admit a new student directly into the <code>students</code> directory (<code>CLM-YYYY-NNNN</code>).</p>
  </div>
  <div class="header-actions">
    <a href="<?php echo e(url('modules/students/index.php')); ?>" class="btn btn-secondary">Student Directory</a>
  </div>
</div>

<?php
$pageWarning = $blockedConvertedMsg;
require __DIR__ . '/../../includes/flash.php';
?>

<section class="card">
  <h2 class="card-title">Step 1 (Optional): Convert Existing Inquiry</h2>
  <form method="GET" action="<?php echo e(url('modules/admissions/index.php')); ?>" class="filter-bar">
    <div class="filter-item" style="flex:2;">
      <select name="inquiry_code" onchange="this.form.submit()">
        <option value="">-- Direct Admission (No Inquiry Selected) --</option>
        <?php foreach ($convertibleInquiries as $ci): ?>
          <option value="<?php echo e($ci['inquiry_code']); ?>" <?php echo ($values['inquiry_code'] === $ci['inquiry_code']) ? 'selected' : ''; ?>>
            <?php echo e($ci['inquiry_code'] . ' - ' . $ci['prospect_name'] . ' (' . $ci['interested_course'] . ' | ' . $ci['inquiry_status'] . ')'); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-secondary">Load Inquiry Details</button>
    <?php if ($values['inquiry_code'] !== ''): ?>
      <a href="<?php echo e(url('modules/admissions/index.php')); ?>" class="btn btn-outline">Clear Selection</a>
    <?php endif; ?>
  </form>
</section>

<section class="card">
  <div class="card-header-flex">
    <h2 class="card-title">Step 2: Student Registration &amp; Course / Batch Allotment</h2>
    <span class="badge badge-teal">Next Student ID: <?php echo e($previewStudentCode); ?></span>
  </div>

  <form method="POST" action="<?php echo e(url('modules/admissions/index.php')); ?>" novalidate>
    <?php echo csrfField(); ?>
    <input type="hidden" name="inquiry_code" value="<?php echo e($values['inquiry_code']); ?>">

    <div class="form-grid">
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
        <label for="email">Student Email</label>
        <input type="email" id="email" name="email" class="<?php echo fieldErrorClass($fieldErrors, 'email'); ?>" value="<?php echo e($values['email']); ?>" maxlength="150">
        <?php echo renderFieldError($fieldErrors, 'email'); ?>
      </div>

      <div class="form-group">
        <label for="guardian_name">Guardian / Parent Name <span class="required">*</span></label>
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
        <label for="guardian_contact">Guardian Contact Number <span class="required">*</span></label>
        <input type="tel" id="guardian_contact" name="guardian_contact" class="<?php echo fieldErrorClass($fieldErrors, 'guardian_contact'); ?>" value="<?php echo e($values['guardian_contact']); ?>" placeholder="10-digit mobile" maxlength="15" required>
        <?php echo renderFieldError($fieldErrors, 'guardian_contact'); ?>
      </div>

      <div class="form-group">
        <label for="address">Residential Address</label>
        <input type="text" id="address" name="address" class="<?php echo fieldErrorClass($fieldErrors, 'address'); ?>" value="<?php echo e($values['address']); ?>" maxlength="255">
        <?php echo renderFieldError($fieldErrors, 'address'); ?>
      </div>

      <div class="form-group">
        <label for="course_code">Select Course <span class="required">*</span></label>
        <select id="course_code" name="course_code" data-batch-target="batch_code" class="<?php echo fieldErrorClass($fieldErrors, 'course_code'); ?>" required>
          <option value="">-- Choose Active Course --</option>
          <?php foreach ($courses as $c): ?>
            <option value="<?php echo e($c['course_code']); ?>" <?php echo ($values['course_code'] === $c['course_code']) ? 'selected' : ''; ?>>
              <?php echo e($c['course_code'] . ' - ' . $c['course_name'] . ' (' . $c['duration'] . ' | ₹' . number_format((float) $c['fees'], 0) . ')'); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'course_code'); ?>
      </div>

      <div class="form-group">
        <label for="batch_code">Allot Batch (Filtered by Course)</label>
        <select id="batch_code" name="batch_code" class="<?php echo fieldErrorClass($fieldErrors, 'batch_code'); ?>">
          <option value="">-- Optional / Assign Later --</option>
          <?php foreach ($batches as $b): ?>
            <option value="<?php echo e($b['batch_code']); ?>" data-course="<?php echo e($b['course_code']); ?>" <?php echo ($values['batch_code'] === $b['batch_code']) ? 'selected' : ''; ?>>
              <?php echo e($b['batch_code'] . ' - ' . $b['batch_name'] . ' (' . $b['timing'] . ' | Seats: ' . $b['active_enrolled'] . '/' . $b['capacity'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'batch_code'); ?>
      </div>
    </div>

    <div class="form-actions">
      <a href="<?php echo e(url('modules/admissions/index.php')); ?>" class="btn btn-secondary">Reset</a>
      <button type="submit" class="btn btn-primary">Confirm Admission &amp; Generate <?php echo e($previewStudentCode); ?></button>
    </div>
  </form>
</section>

<section class="card">
  <h2 class="card-title">Recent Admissions &amp; Student Registrations</h2>
  <div class="table-responsive">
    <table>
      <thead>
        <tr>
          <th>Student ID</th>
          <th>Student Name</th>
          <th>Course</th>
          <th>Batch</th>
          <th>Guardian</th>
          <th>Source Inquiry</th>
          <th>Admission Date</th>
          <th>Receipt</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($recentAdmissions)): ?>
          <tr><td colspan="8" style="text-align:center;padding:18px;">No student admissions recorded yet.</td></tr>
        <?php else: ?>
          <?php foreach ($recentAdmissions as $ra): ?>
            <tr>
              <td><strong><?php echo e($ra['student_code']); ?></strong></td>
              <td><?php echo e($ra['student_name']); ?></td>
              <td><?php echo e($ra['course_name'] ?: '—'); ?></td>
              <td><?php echo e($ra['batch_name'] ?: 'Not Assigned'); ?></td>
              <td><?php echo e($ra['guardian_name'] . ' (' . $ra['guardian_contact'] . ')'); ?></td>
              <td><?php echo !empty($ra['inquiry_code']) ? '<span class="badge badge-converted">' . e($ra['inquiry_code']) . '</span>' : 'Direct'; ?></td>
              <td><?php echo e(formatDateDisplay($ra['admission_date'])); ?></td>
              <td><a href="<?php echo e(url('modules/admissions/confirmation.php?student_code=' . urlencode($ra['student_code']))); ?>" class="btn btn-outline btn-sm">Slip</a></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
