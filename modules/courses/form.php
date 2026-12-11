<?php
/**
 * ClassMate - Module B: Add / Edit Course Form
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('courses', 'manage');

$editCode = strtoupper(trim((string) ($_GET['code'] ?? $_POST['original_code'] ?? '')));
$isEdit = false;
$existingCourse = null;

if ($editCode !== '') {
    $stmt = $pdo->prepare("SELECT * FROM courses WHERE course_code = ? LIMIT 1");
    $stmt->execute([$editCode]);
    $existingCourse = $stmt->fetch();
    if ($existingCourse) {
        $isEdit = true;
    }
}

$flash = getFlash('course_form');
$fieldErrors = $flash['field_errors'] ?? [];
$old = $flash['old'] ?? [];
$pageErrors = $flash['errors'] ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form token. Please try again.', [], [], [], 'course_form');
        redirectTo('modules/courses/form.php' . ($isEdit ? ('?code=' . urlencode($editCode)) : ''));
    }

    $val = validateCoursePayload($_POST, $isEdit);
    $input = $val['data'];
    $errors = $val['errors'];
    $fErrors = $val['field_errors'];

    if (empty($errors)) {
        try {
            if ($isEdit) {
                if ($input['course_code'] !== $existingCourse['course_code']) {
                    $dup = $pdo->prepare("SELECT 1 FROM courses WHERE course_code = ? AND id <> ? LIMIT 1");
                    $dup->execute([$input['course_code'], $existingCourse['id']]);
                    if ($dup->fetch()) {
                        $msg = "Course Code \"{$input['course_code']}\" is already assigned to another course.";
                        $errors[] = $msg;
                        $fErrors['course_code'] = $msg;
                    }
                }
            } else {
                $dup = $pdo->prepare("SELECT 1 FROM courses WHERE course_code = ? LIMIT 1");
                $dup->execute([$input['course_code']]);
                if ($dup->fetch()) {
                    $msg = "Duplicate Course Code: \"{$input['course_code']}\" already exists.";
                    $errors[] = $msg;
                    $fErrors['course_code'] = $msg;
                }
            }

            if (empty($errors)) {
                if ($isEdit) {
                    $pdo->beginTransaction();
                    try {
                        $upd = $pdo->prepare(
                            "UPDATE courses
                             SET course_code = ?, course_name = ?, description = ?, duration = ?, fees = ?, status = ?
                             WHERE id = ?"
                        );
                        $upd->execute([
                            $input['course_code'],
                            $input['course_name'],
                            $input['description'] !== '' ? $input['description'] : null,
                            $input['duration'],
                            number_format((float) $input['fees'], 2, '.', ''),
                            $input['status'],
                            $existingCourse['id'],
                        ]);

                        // If course_code changed cleanly update dependent batch/student references
                        if ($input['course_code'] !== $existingCourse['course_code']) {
                            $pdo->prepare("UPDATE batches SET course_code = ? WHERE course_code = ?")->execute([$input['course_code'], $existingCourse['course_code']]);
                            $pdo->prepare("UPDATE students SET course_code = ? WHERE course_code = ?")->execute([$input['course_code'], $existingCourse['course_code']]);
                            $pdo->prepare("UPDATE teacher_batches SET course_code = ? WHERE course_code = ?")->execute([$input['course_code'], $existingCourse['course_code']]);
                            $pdo->prepare("UPDATE teacher_batch_assignments SET course_code = ? WHERE course_code = ?")->execute([$input['course_code'], $existingCourse['course_code']]);
                            $pdo->prepare("UPDATE tests SET course_code = ? WHERE course_code = ?")->execute([$input['course_code'], $existingCourse['course_code']]);
                        }
                        $pdo->commit();
                    } catch (Throwable $tx) {
                        $pdo->rollBack();
                        throw $tx;
                    }

                    setFlash('success', "Course {$input['course_code']} ({$input['course_name']}) updated successfully.");
                    redirectTo('modules/courses/index.php');
                } else {
                    $ins = $pdo->prepare(
                        "INSERT INTO courses (course_code, course_name, description, duration, fees, status)
                         VALUES (?, ?, ?, ?, ?, ?)"
                    );
                    $ins->execute([
                        $input['course_code'],
                        $input['course_name'],
                        $input['description'] !== '' ? $input['description'] : null,
                        $input['duration'],
                        number_format((float) $input['fees'], 2, '.', ''),
                        $input['status'],
                    ]);
                    setFlash('success', "Course {$input['course_code']} ({$input['course_name']}) added successfully.");
                    redirectTo('modules/courses/index.php');
                }
            }
        } catch (PDOException $e) {
            error_log('Course save error: ' . $e->getMessage());
            $errors[] = 'Unable to save course details right now.';
        }
    }

    setFlash('error', '', $errors, $fErrors, $input, 'course_form');
    redirectTo('modules/courses/form.php' . ($isEdit ? ('?code=' . urlencode($editCode)) : ''));
}

$suggestedCode = generateSequentialCode($pdo, 'courses', 'course_code', 'CRS', 3);
$values = [
    'course_code' => $old['course_code'] ?? ($existingCourse['course_code'] ?? $suggestedCode),
    'course_name' => $old['course_name'] ?? ($existingCourse['course_name'] ?? ''),
    'description' => $old['description'] ?? ($existingCourse['description'] ?? ''),
    'duration'    => $old['duration'] ?? ($existingCourse['duration'] ?? ''),
    'fees'        => $old['fees'] ?? ($existingCourse['fees'] ?? ''),
    'status'      => $old['status'] ?? ($existingCourse['status'] ?? 'Active'),
];

$pageTitle = $isEdit ? ('Edit Course ' . $existingCourse['course_code']) : 'Add Course';
$activeNav = 'courses';
$breadcrumbs = [
    ['label' => 'Courses', 'url' => url('modules/courses/index.php')],
    $isEdit ? 'Edit Course' : 'Add Course',
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?php echo $isEdit ? ('Edit Course &mdash; ' . e($existingCourse['course_code'])) : 'Add New Course'; ?></h1>
    <p class="page-subtitle">Define course code, title, description, fee structure, duration, and active enrollment status.</p>
  </div>
  <div class="header-actions">
    <a href="<?php echo e(url('modules/courses/index.php')); ?>" class="btn btn-secondary">Back to Courses</a>
  </div>
</div>

<?php require __DIR__ . '/../../includes/flash.php'; ?>

<section class="card" style="max-width:860px;">
  <h2 class="card-title">Course Details</h2>
  <form method="POST" action="<?php echo e(url('modules/courses/form.php' . ($isEdit ? ('?code=' . urlencode($existingCourse['course_code'])) : ''))); ?>" novalidate>
    <?php echo csrfField(); ?>
    <?php if ($isEdit): ?>
      <input type="hidden" name="original_code" value="<?php echo e($existingCourse['course_code']); ?>">
    <?php endif; ?>

    <div class="form-grid">
      <div class="form-group">
        <label for="course_code">Course Code <span class="required">*</span></label>
        <input
          type="text"
          id="course_code"
          name="course_code"
          class="<?php echo fieldErrorClass($fieldErrors, 'course_code'); ?>"
          value="<?php echo e($values['course_code']); ?>"
          placeholder="e.g. CRS-005"
          maxlength="20"
          required
        >
        <span class="form-hint">Unique identifier (e.g. CRS-005). Duplicate codes are automatically blocked.</span>
        <?php echo renderFieldError($fieldErrors, 'course_code'); ?>
      </div>

      <div class="form-group">
        <label for="course_name">Course Name <span class="required">*</span></label>
        <input
          type="text"
          id="course_name"
          name="course_name"
          class="<?php echo fieldErrorClass($fieldErrors, 'course_name'); ?>"
          value="<?php echo e($values['course_name']); ?>"
          placeholder="e.g. Full Stack Web Development"
          maxlength="120"
          required
        >
        <?php echo renderFieldError($fieldErrors, 'course_name'); ?>
      </div>

      <div class="form-group">
        <label for="duration">Course Duration <span class="required">*</span></label>
        <input
          type="text"
          id="duration"
          name="duration"
          class="<?php echo fieldErrorClass($fieldErrors, 'duration'); ?>"
          value="<?php echo e($values['duration']); ?>"
          placeholder="e.g. 6 Months"
          maxlength="40"
          required
        >
        <?php echo renderFieldError($fieldErrors, 'duration'); ?>
      </div>

      <div class="form-group">
        <label for="fees">Course Fees (₹) <span class="required">*</span></label>
        <input
          type="number"
          id="fees"
          name="fees"
          step="0.01"
          min="0"
          class="<?php echo fieldErrorClass($fieldErrors, 'fees'); ?>"
          value="<?php echo e($values['fees']); ?>"
          placeholder="e.g. 24000"
          required
        >
        <?php echo renderFieldError($fieldErrors, 'fees'); ?>
      </div>

      <div class="form-group">
        <label for="status">Course Status <span class="required">*</span></label>
        <select id="status" name="status" class="<?php echo fieldErrorClass($fieldErrors, 'status'); ?>" required>
          <option value="Active" <?php echo ($values['status'] === 'Active') ? 'selected' : ''; ?>>Active</option>
          <option value="Inactive" <?php echo ($values['status'] === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
        </select>
        <?php echo renderFieldError($fieldErrors, 'status'); ?>
      </div>

      <div class="form-group span-2">
        <label for="description">Course Description</label>
        <textarea
          id="description"
          name="description"
          rows="3"
          maxlength="1000"
          class="<?php echo fieldErrorClass($fieldErrors, 'description'); ?>"
          placeholder="Syllabus summary, prerequisites, or key highlights (optional)"
        ><?php echo e($values['description']); ?></textarea>
        <?php echo renderFieldError($fieldErrors, 'description'); ?>
      </div>
    </div>

    <div class="form-actions">
      <a href="<?php echo e(url('modules/courses/index.php')); ?>" class="btn btn-secondary">Cancel</a>
      <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Update Course' : 'Save Course'; ?></button>
    </div>
  </form>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
