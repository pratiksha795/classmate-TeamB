<?php
/**
 * ClassMate - Module I: Create & Edit Test Form
 * Validates course/batch alignment, passing marks <= total marks, and syncs marks.total_marks cleanly on edit.
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('tests', 'manage');

$editCode = strtoupper(trim((string) ($_GET['code'] ?? $_POST['original_code'] ?? '')));
$isEdit = ($editCode !== '');
$existingTest = null;

if ($isEdit) {
    $tStmt = $pdo->prepare("SELECT * FROM tests WHERE test_code = ? LIMIT 1");
    $tStmt->execute([$editCode]);
    $existingTest = $tStmt->fetch();
    if (!$existingTest) {
        setFlash('error', "Test {$editCode} was not found.");
        redirectTo('modules/tests/index.php');
    }
}

$flash = getFlash('test_form');
$fieldErrors = $flash['field_errors'] ?? [];
$old = $flash['old'] ?? [];
$pageErrors = $flash['errors'] ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.');
        redirectTo('modules/tests/index.php');
    }

    $val = validateTestPayload($_POST);
    $input = $val['data'];
    $errors = $val['errors'];
    $fErrors = $val['field_errors'];
    $oldInput = $input;

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            try {
                $cStmt = $pdo->prepare("SELECT course_code, course_name FROM courses WHERE course_code = ? LIMIT 1");
                $cStmt->execute([$input['course_code']]);
                $courseRow = $cStmt->fetch();
                if (!$courseRow) {
                    $msg = 'Selected Course does not exist.';
                    $errors[] = $msg;
                    $fErrors['course_code'] = $msg;
                }

                $bStmt = $pdo->prepare("SELECT batch_code, batch_name, course_code FROM batches WHERE batch_code = ? LIMIT 1");
                $bStmt->execute([$input['batch_code']]);
                $batchRow = $bStmt->fetch();
                if (!$batchRow) {
                    $msg = 'Selected Batch does not exist.';
                    $errors[] = $msg;
                    $fErrors['batch_code'] = $msg;
                } elseif ($courseRow && $batchRow['course_code'] !== $courseRow['course_code']) {
                    $msg = 'Selected Batch does not belong to the chosen Course.';
                    $errors[] = $msg;
                    $fErrors['batch_code'] = $msg;
                }

                $newTotal = (int) $input['total_marks'];
                if ($isEdit) {
                    $maxStmt = $pdo->prepare("SELECT COALESCE(MAX(obtained_marks), 0) FROM marks WHERE test_code = ? AND validation_status = 'Valid'");
                    $maxStmt->execute([$editCode]);
                    $maxObtained = (int) $maxStmt->fetchColumn();
                    if ($newTotal < $maxObtained) {
                        $msg = "Total Marks ({$newTotal}) cannot be lower than the highest already entered valid mark ({$maxObtained}).";
                        $errors[] = $msg;
                        $fErrors['total_marks'] = $msg;
                    }
                }

                if (!empty($errors)) {
                    $pdo->rollBack();
                } else {
                    $canonicalCourseName = $courseRow['course_code'] . ' - ' . $courseRow['course_name'];
                    $canonicalBatchName = $batchRow['batch_code'] . ' - ' . $batchRow['batch_name'];
                    $descParam = $input['description'] !== '' ? $input['description'] : null;

                    if ($isEdit) {
                        $pdo->prepare(
                            "UPDATE tests
                             SET test_name = ?, course_code = ?, course_name = ?, batch_code = ?, batch_name = ?,
                                 test_date = ?, total_marks = ?, passing_marks = ?, duration_minutes = ?, status = ?, description = ?
                             WHERE test_code = ?
                             LIMIT 1"
                        )->execute([
                            $input['test_name'],
                            $courseRow['course_code'],
                            $canonicalCourseName,
                            $batchRow['batch_code'],
                            $canonicalBatchName,
                            $input['test_date'],
                            $newTotal,
                            (int) $input['passing_marks'],
                            (int) $input['duration_minutes'],
                            $input['status'],
                            $descParam,
                            $editCode,
                        ]);

                        $pdo->prepare("UPDATE marks SET total_marks = ? WHERE test_code = ?")
                            ->execute([$newTotal, $editCode]);

                        $pdo->commit();
                        setFlash('success', "Test {$editCode} ({$input['test_name']}) updated.");
                    } else {
                        $newCode = generateSequentialCode($pdo, 'tests', 'test_code', 'TST', 3);
                        $pdo->prepare(
                            "INSERT INTO tests (
                                test_code, test_name, course_code, course_name, batch_code, batch_name,
                                test_date, total_marks, passing_marks, duration_minutes, status, description
                             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                        )->execute([
                            $newCode,
                            $input['test_name'],
                            $courseRow['course_code'],
                            $canonicalCourseName,
                            $batchRow['batch_code'],
                            $canonicalBatchName,
                            $input['test_date'],
                            $newTotal,
                            (int) $input['passing_marks'],
                            (int) $input['duration_minutes'],
                            $input['status'],
                            $descParam,
                        ]);

                        $pdo->commit();
                        setFlash('success', "Test {$newCode} ({$input['test_name']}) created successfully.");
                    }

                    redirectTo('modules/tests/index.php');
                }
            } catch (Throwable $tx) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $tx;
            }
        } catch (PDOException $e) {
            error_log('Test save error: ' . $e->getMessage());
            $errors[] = 'Unable to save test details right now.';
        }
    }

    setFlash('error', '', $errors, $fErrors, $oldInput, 'test_form');
    redirectTo('modules/tests/form.php' . ($isEdit ? '?code=' . urlencode($editCode) : ''));
}

$courses = $pdo->query("SELECT course_code, course_name FROM courses ORDER BY course_code ASC")->fetchAll();
$batches = $pdo->query("SELECT batch_code, batch_name, course_code, timing FROM batches ORDER BY batch_code ASC")->fetchAll();
$nextCode = $isEdit ? $editCode : generateSequentialCode($pdo, 'tests', 'test_code', 'TST', 3);

$values = [
    'test_name'        => $old['test_name'] ?? ($existingTest['test_name'] ?? ''),
    'course_code'      => $old['course_code'] ?? ($existingTest['course_code'] ?? ''),
    'batch_code'       => $old['batch_code'] ?? ($existingTest['batch_code'] ?? ''),
    'test_date'        => $old['test_date'] ?? ($existingTest['test_date'] ?? date('Y-m-d')),
    'total_marks'      => $old['total_marks'] ?? ($existingTest['total_marks'] ?? '100'),
    'passing_marks'    => $old['passing_marks'] ?? ($existingTest['passing_marks'] ?? '40'),
    'duration_minutes' => $old['duration_minutes'] ?? ($existingTest['duration_minutes'] ?? '60'),
    'status'           => $old['status'] ?? ($existingTest['status'] ?? 'Scheduled'),
    'description'      => $old['description'] ?? ($existingTest['description'] ?? ''),
];

$pageTitle = $isEdit ? ('Edit Test - ' . $editCode) : 'Schedule Test';
$activeNav = 'tests';
$breadcrumbs = [
    ['label' => 'Tests', 'url' => url('modules/tests/index.php')],
    $isEdit ? ('Edit ' . $editCode) : 'Schedule Test',
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?php echo $isEdit ? ('Edit Test: ' . e($editCode)) : 'Create / Schedule Test'; ?></h1>
    <p class="page-subtitle">Define test schedule, course/batch target, total marks, passing marks, and test duration.</p>
  </div>
  <div class="header-actions">
    <a href="<?php echo e(url('modules/tests/index.php')); ?>" class="btn btn-secondary">Back to Tests</a>
  </div>
</div>

<?php require __DIR__ . '/../../includes/flash.php'; ?>

<section class="card" style="max-width:860px;">
  <div class="card-header-flex">
    <h2 class="card-title">Assessment Details</h2>
    <span class="badge badge-teal">Test Code: <?php echo e($nextCode); ?></span>
  </div>

  <form method="POST" action="<?php echo e(url('modules/tests/form.php' . ($isEdit ? '?code=' . urlencode($editCode) : ''))); ?>" novalidate>
    <?php echo csrfField(); ?>
    <?php if ($isEdit): ?>
      <input type="hidden" name="original_code" value="<?php echo e($editCode); ?>">
    <?php endif; ?>

    <div class="form-grid">
      <div class="form-group span-2">
        <label for="test_name">Test Title / Subject Assessment Name <span class="required">*</span></label>
        <input type="text" id="test_name" name="test_name" class="<?php echo fieldErrorClass($fieldErrors, 'test_name'); ?>" value="<?php echo e($values['test_name']); ?>" placeholder="e.g. PHP & PDO Unit Test 1" maxlength="120" required>
        <?php echo renderFieldError($fieldErrors, 'test_name'); ?>
      </div>

      <div class="form-group">
        <label for="course_code">Course <span class="required">*</span></label>
        <select id="course_code" name="course_code" data-batch-target="batch_code" class="<?php echo fieldErrorClass($fieldErrors, 'course_code'); ?>" required>
          <option value="">-- Select Course --</option>
          <?php foreach ($courses as $c): ?>
            <option value="<?php echo e($c['course_code']); ?>" <?php echo ($values['course_code'] === $c['course_code']) ? 'selected' : ''; ?>>
              <?php echo e($c['course_code'] . ' - ' . $c['course_name']); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'course_code'); ?>
      </div>

      <div class="form-group">
        <label for="batch_code">Batch <span class="required">*</span></label>
        <select id="batch_code" name="batch_code" class="<?php echo fieldErrorClass($fieldErrors, 'batch_code'); ?>" required>
          <option value="">-- Select Batch --</option>
          <?php foreach ($batches as $b): ?>
            <option value="<?php echo e($b['batch_code']); ?>" data-course="<?php echo e($b['course_code']); ?>" <?php echo ($values['batch_code'] === $b['batch_code']) ? 'selected' : ''; ?>>
              <?php echo e($b['batch_code'] . ' - ' . $b['batch_name'] . ' (' . $b['timing'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'batch_code'); ?>
      </div>

      <div class="form-group">
        <label for="test_date">Test Date <span class="required">*</span></label>
        <input type="date" id="test_date" name="test_date" class="<?php echo fieldErrorClass($fieldErrors, 'test_date'); ?>" value="<?php echo e($values['test_date']); ?>" required>
        <?php echo renderFieldError($fieldErrors, 'test_date'); ?>
      </div>

      <div class="form-group">
        <label for="duration_minutes">Duration (Minutes) <span class="required">*</span></label>
        <input type="number" id="duration_minutes" name="duration_minutes" min="5" max="600" class="<?php echo fieldErrorClass($fieldErrors, 'duration_minutes'); ?>" value="<?php echo e($values['duration_minutes']); ?>" required>
        <?php echo renderFieldError($fieldErrors, 'duration_minutes'); ?>
      </div>

      <div class="form-group">
        <label for="total_marks">Total Marks <span class="required">*</span></label>
        <input type="number" id="total_marks" name="total_marks" min="1" max="1000" class="<?php echo fieldErrorClass($fieldErrors, 'total_marks'); ?>" value="<?php echo e($values['total_marks']); ?>" required>
        <?php echo renderFieldError($fieldErrors, 'total_marks'); ?>
      </div>

      <div class="form-group">
        <label for="passing_marks">Passing Marks <span class="required">*</span></label>
        <input type="number" id="passing_marks" name="passing_marks" min="1" max="1000" class="<?php echo fieldErrorClass($fieldErrors, 'passing_marks'); ?>" value="<?php echo e($values['passing_marks']); ?>" required>
        <?php echo renderFieldError($fieldErrors, 'passing_marks'); ?>
      </div>

      <div class="form-group">
        <label for="status">Test Status <span class="required">*</span></label>
        <select id="status" name="status" class="<?php echo fieldErrorClass($fieldErrors, 'status'); ?>" required>
          <?php foreach (['Scheduled', 'Completed', 'Cancelled'] as $st): ?>
            <option value="<?php echo e($st); ?>" <?php echo ($values['status'] === $st) ? 'selected' : ''; ?>><?php echo e($st); ?></option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'status'); ?>
      </div>

      <div class="form-group span-2">
        <label for="description">Syllabus / Assessment Instructions</label>
        <textarea id="description" name="description" rows="3" maxlength="500" class="<?php echo fieldErrorClass($fieldErrors, 'description'); ?>" placeholder="Topics covered and examination guidelines..."><?php echo e($values['description']); ?></textarea>
        <?php echo renderFieldError($fieldErrors, 'description'); ?>
      </div>
    </div>

    <div class="form-actions">
      <a href="<?php echo e(url('modules/tests/index.php')); ?>" class="btn btn-secondary">Cancel</a>
      <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Save Test Changes' : 'Create Test'; ?></button>
    </div>
  </form>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
