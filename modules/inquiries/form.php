<?php
/**
 * ClassMate - Module D: Add / Edit Inquiry Form
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('inquiries', 'manage');

$editCode = strtoupper(trim((string) ($_GET['code'] ?? $_POST['original_code'] ?? '')));
$isEdit = false;
$existingInquiry = null;

if ($editCode !== '') {
    $stmt = $pdo->prepare("SELECT * FROM inquiries WHERE inquiry_code = ? LIMIT 1");
    $stmt->execute([$editCode]);
    $existingInquiry = $stmt->fetch();
    if ($existingInquiry) {
        $isEdit = true;
    }
}

$coursesRows = $pdo->query("SELECT course_code, course_name, status FROM courses ORDER BY course_code ASC")->fetchAll();
$courseOptions = [];
$courseCodeMap = [];
foreach ($coursesRows as $cr) {
    if ($cr['status'] === 'Active' || ($isEdit && $existingInquiry['interested_course'] === $cr['course_name'])) {
        $courseOptions[] = $cr['course_name'];
    }
    $courseCodeMap[$cr['course_name']] = $cr['course_code'];
}
// Preserve legacy course string if editing an older inquiry record
if ($isEdit && !empty($existingInquiry['interested_course']) && !in_array($existingInquiry['interested_course'], $courseOptions, true)) {
    array_unshift($courseOptions, $existingInquiry['interested_course']);
}
// Fallback if courses table empty
if (empty($courseOptions)) {
    $courseOptions = ['Full Stack Web Development', 'Data Analytics', 'Python Programming', 'Java & Spring Boot'];
}

$allowedSources = ['Website', 'Referral', 'Walk-in', 'Social Media', 'Phone Call', 'Advertisement'];
$allowedStatuses = ['New', 'Active', 'Pending', 'Converted', 'Closed'];

$flash = getFlash('inquiry_form');
$fieldErrors = $flash['field_errors'] ?? [];
$old = $flash['old'] ?? [];
$pageErrors = $flash['errors'] ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission. Please try again.', [], [], [], 'inquiry_form');
        redirectTo('modules/inquiries/form.php' . ($isEdit ? ('?code=' . urlencode($editCode)) : ''));
    }

    // Preserve legacy future inquiry_date only when unmodified during edit of older record
    $allowFuture = ($isEdit && ($existingInquiry['inquiry_date'] ?? '') === trim((string) ($_POST['inquiry_date'] ?? '')));
    $val = validateInquiryPayload($_POST, $courseOptions, $allowedSources, $allowedStatuses, $allowFuture);
    $input = $val['data'];
    $errors = $val['errors'];
    $fErrors = $val['field_errors'];

    $oldInput = [
        'prospect_name'     => $input['prospect_name'],
        'parent_contact'    => $input['parent_contact'],
        'mobile_number'     => $input['mobile_raw'],
        'email'             => $input['email'],
        'interested_course' => $input['interested_course'],
        'inquiry_date'      => $input['inquiry_date'],
        'inquiry_source'    => $input['inquiry_source'],
        'followup_date'     => $input['followup_date'],
        'inquiry_status'    => $input['inquiry_status'],
        'remarks'           => $input['remarks'],
    ];

    if (empty($errors) && !$isEdit) {
        // Prevent duplicate open inquiry with same mobile + course
        $dupStmt = $pdo->prepare(
            "SELECT inquiry_code FROM inquiries
             WHERE mobile_number = ? AND interested_course = ? AND inquiry_status IN ('New', 'Active', 'Pending')
             LIMIT 1"
        );
        $dupStmt->execute([$input['mobile_number'], $input['interested_course']]);
        $dupCode = $dupStmt->fetchColumn();
        if ($dupCode) {
            $msg = "An open inquiry ({$dupCode}) already exists for mobile {$input['mobile_number']} and {$input['interested_course']}.";
            $errors[] = $msg;
            $fErrors['mobile_number'] = $msg;
        }
    }

    if (empty($errors)) {
        try {
            $linkedCourseCode = $courseCodeMap[$input['interested_course']] ?? null;
            $emailParam = $input['email'] !== '' ? $input['email'] : null;
            $followupParam = $input['followup_date'] !== '' ? $input['followup_date'] : null;
            $remarksParam = $input['remarks'] !== '' ? $input['remarks'] : null;

            if ($isEdit) {
                $upd = $pdo->prepare(
                    "UPDATE inquiries
                     SET prospect_name = ?, parent_contact = ?, mobile_number = ?, email = ?,
                         interested_course = ?, course_code = ?, inquiry_date = ?, inquiry_source = ?,
                         followup_date = ?, inquiry_status = ?, remarks = ?
                     WHERE id = ?"
                );
                $upd->execute([
                    $input['prospect_name'],
                    $input['parent_contact'],
                    $input['mobile_number'],
                    $emailParam,
                    $input['interested_course'],
                    $linkedCourseCode,
                    $input['inquiry_date'],
                    $input['inquiry_source'],
                    $followupParam,
                    $input['inquiry_status'],
                    $remarksParam,
                    $existingInquiry['id'],
                ]);
                setFlash('success', "Inquiry {$existingInquiry['inquiry_code']} updated successfully.");
                redirectTo('modules/inquiries/view.php?code=' . urlencode($existingInquiry['inquiry_code']));
            } else {
                $inqCode = generateSequentialCode($pdo, 'inquiries', 'inquiry_code', 'INQ', 3);
                $ins = $pdo->prepare(
                    "INSERT INTO inquiries (
                        inquiry_code, prospect_name, parent_contact, mobile_number, email,
                        interested_course, course_code, inquiry_date, inquiry_source, followup_date,
                        inquiry_status, remarks
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $ins->execute([
                    $inqCode,
                    $input['prospect_name'],
                    $input['parent_contact'],
                    $input['mobile_number'],
                    $emailParam,
                    $input['interested_course'],
                    $linkedCourseCode,
                    $input['inquiry_date'],
                    $input['inquiry_source'],
                    $followupParam,
                    $input['inquiry_status'],
                    $remarksParam,
                ]);
                setFlash('success', "Inquiry {$inqCode} for {$input['prospect_name']} has been saved.");
                redirectTo('modules/inquiries/index.php');
            }
        } catch (PDOException $e) {
            error_log('Inquiry save error: ' . $e->getMessage());
            $errors[] = 'Unable to save inquiry details right now.';
        }
    }

    setFlash('error', '', $errors, $fErrors, $oldInput, 'inquiry_form');
    redirectTo('modules/inquiries/form.php' . ($isEdit ? ('?code=' . urlencode($editCode)) : ''));
}

$suggestedCode = generateSequentialCode($pdo, 'inquiries', 'inquiry_code', 'INQ', 3);
$values = [
    'inquiry_code'      => $existingInquiry['inquiry_code'] ?? $suggestedCode,
    'prospect_name'     => $old['prospect_name'] ?? ($existingInquiry['prospect_name'] ?? ''),
    'parent_contact'    => $old['parent_contact'] ?? ($existingInquiry['parent_contact'] ?? ''),
    'mobile_number'     => $old['mobile_number'] ?? ($existingInquiry['mobile_number'] ?? ''),
    'email'             => $old['email'] ?? ($existingInquiry['email'] ?? ''),
    'interested_course' => $old['interested_course'] ?? ($existingInquiry['interested_course'] ?? ''),
    'inquiry_date'      => $old['inquiry_date'] ?? ($existingInquiry['inquiry_date'] ?? date('Y-m-d')),
    'inquiry_source'    => $old['inquiry_source'] ?? ($existingInquiry['inquiry_source'] ?? ''),
    'followup_date'     => $old['followup_date'] ?? ($existingInquiry['followup_date'] ?? ''),
    'inquiry_status'    => $old['inquiry_status'] ?? ($existingInquiry['inquiry_status'] ?? 'New'),
    'remarks'           => $old['remarks'] ?? ($existingInquiry['remarks'] ?? ''),
];

$pageTitle = $isEdit ? ('Edit Inquiry ' . $existingInquiry['inquiry_code']) : 'New Inquiry';
$activeNav = 'inquiries';
$breadcrumbs = [
    ['label' => 'Inquiries', 'url' => url('modules/inquiries/index.php')],
    $isEdit ? ('Edit ' . $existingInquiry['inquiry_code']) : 'New Inquiry',
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?php echo $isEdit ? ('Edit Inquiry &mdash; ' . e($existingInquiry['inquiry_code'])) : 'New Student Inquiry'; ?></h1>
    <p class="page-subtitle">Capture prospect, guardian contact, course interest, inquiry source, and next follow-up date.</p>
  </div>
  <div class="header-actions">
    <a href="<?php echo e(url('modules/inquiries/index.php')); ?>" class="btn btn-secondary">All Inquiries</a>
  </div>
</div>

<?php require __DIR__ . '/../../includes/flash.php'; ?>

<section class="card" style="max-width:920px;">
  <h2 class="card-title">Inquiry Form (<?php echo e($values['inquiry_code']); ?>)</h2>
  <form method="POST" action="<?php echo e(url('modules/inquiries/form.php' . ($isEdit ? ('?code=' . urlencode($existingInquiry['inquiry_code'])) : ''))); ?>" novalidate>
    <?php echo csrfField(); ?>
    <?php if ($isEdit): ?>
      <input type="hidden" name="original_code" value="<?php echo e($existingInquiry['inquiry_code']); ?>">
    <?php endif; ?>

    <div class="form-grid">
      <div class="form-group">
        <label for="prospect_name">Prospect / Student Name <span class="required">*</span></label>
        <input type="text" id="prospect_name" name="prospect_name" class="<?php echo fieldErrorClass($fieldErrors, 'prospect_name'); ?>" value="<?php echo e($values['prospect_name']); ?>" placeholder="Enter student full name" maxlength="120" required>
        <?php echo renderFieldError($fieldErrors, 'prospect_name'); ?>
      </div>

      <div class="form-group">
        <label for="parent_contact">Parent / Guardian Name <span class="required">*</span></label>
        <input type="text" id="parent_contact" name="parent_contact" class="<?php echo fieldErrorClass($fieldErrors, 'parent_contact'); ?>" value="<?php echo e($values['parent_contact']); ?>" placeholder="Enter parent or guardian name" maxlength="120" required>
        <?php echo renderFieldError($fieldErrors, 'parent_contact'); ?>
      </div>

      <div class="form-group">
        <label for="mobile_number">Mobile Number <span class="required">*</span></label>
        <input type="tel" id="mobile_number" name="mobile_number" class="<?php echo fieldErrorClass($fieldErrors, 'mobile_number'); ?>" value="<?php echo e($values['mobile_number']); ?>" placeholder="10-digit mobile number" maxlength="15" required>
        <?php echo renderFieldError($fieldErrors, 'mobile_number'); ?>
      </div>

      <div class="form-group">
        <label for="email">Email Address</label>
        <input type="email" id="email" name="email" class="<?php echo fieldErrorClass($fieldErrors, 'email'); ?>" value="<?php echo e($values['email']); ?>" placeholder="student@example.com" maxlength="150">
        <?php echo renderFieldError($fieldErrors, 'email'); ?>
      </div>

      <div class="form-group">
        <label for="interested_course">Interested Course <span class="required">*</span></label>
        <select id="interested_course" name="interested_course" class="<?php echo fieldErrorClass($fieldErrors, 'interested_course'); ?>" required>
          <option value="">-- Select Course --</option>
          <?php foreach ($courseOptions as $courseName): ?>
            <option value="<?php echo e($courseName); ?>" <?php echo ($values['interested_course'] === $courseName) ? 'selected' : ''; ?>>
              <?php echo e($courseName); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'interested_course'); ?>
      </div>

      <div class="form-group">
        <label for="inquiry_date">Inquiry Date <span class="required">*</span></label>
        <input type="date" id="inquiry_date" name="inquiry_date" class="<?php echo fieldErrorClass($fieldErrors, 'inquiry_date'); ?>" value="<?php echo e($values['inquiry_date']); ?>" required>
        <?php echo renderFieldError($fieldErrors, 'inquiry_date'); ?>
      </div>

      <div class="form-group">
        <label for="inquiry_source">Inquiry Source <span class="required">*</span></label>
        <select id="inquiry_source" name="inquiry_source" class="<?php echo fieldErrorClass($fieldErrors, 'inquiry_source'); ?>" required>
          <option value="">-- Select Source --</option>
          <?php foreach ($allowedSources as $src): ?>
            <option value="<?php echo e($src); ?>" <?php echo ($values['inquiry_source'] === $src) ? 'selected' : ''; ?>><?php echo e($src); ?></option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'inquiry_source'); ?>
      </div>

      <div class="form-group">
        <label for="followup_date">Follow-up Date</label>
        <input type="date" id="followup_date" name="followup_date" class="<?php echo fieldErrorClass($fieldErrors, 'followup_date'); ?>" value="<?php echo e($values['followup_date']); ?>">
        <?php echo renderFieldError($fieldErrors, 'followup_date'); ?>
      </div>

      <div class="form-group">
        <label for="inquiry_status">Inquiry Status <span class="required">*</span></label>
        <select id="inquiry_status" name="inquiry_status" class="<?php echo fieldErrorClass($fieldErrors, 'inquiry_status'); ?>" required>
          <?php foreach ($allowedStatuses as $st): ?>
            <option value="<?php echo e($st); ?>" <?php echo ($values['inquiry_status'] === $st) ? 'selected' : ''; ?>><?php echo e($st); ?></option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'inquiry_status'); ?>
      </div>

      <div class="form-group">
        <label for="remarks">Remarks</label>
        <input type="text" id="remarks" name="remarks" class="<?php echo fieldErrorClass($fieldErrors, 'remarks'); ?>" value="<?php echo e($values['remarks']); ?>" placeholder="Preferred timing or inquiry notes" maxlength="500">
        <?php echo renderFieldError($fieldErrors, 'remarks'); ?>
      </div>
    </div>

    <div class="form-actions">
      <a href="<?php echo e(url('modules/inquiries/index.php')); ?>" class="btn btn-secondary">Cancel</a>
      <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Update Inquiry' : 'Save Inquiry'; ?></button>
    </div>
  </form>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
