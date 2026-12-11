<?php
/**
 * ClassMate - Module C: Add / Edit Batch Form
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('batches', 'manage');

$editCode = strtoupper(trim((string) ($_GET['code'] ?? $_POST['original_code'] ?? '')));
$preselectCourse = strtoupper(trim((string) ($_GET['course_code'] ?? '')));
$isEdit = false;
$existingBatch = null;

if ($editCode !== '') {
    $stmt = $pdo->prepare("SELECT * FROM batches WHERE batch_code = ? LIMIT 1");
    $stmt->execute([$editCode]);
    $existingBatch = $stmt->fetch();
    if ($existingBatch) {
        $isEdit = true;
    }
}

$courses = $pdo->query("SELECT course_code, course_name, status FROM courses ORDER BY course_code ASC")->fetchAll();
$flash = getFlash('batch_form');
$fieldErrors = $flash['field_errors'] ?? [];
$old = $flash['old'] ?? [];
$pageErrors = $flash['errors'] ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form token. Please try again.', [], [], [], 'batch_form');
        redirectTo('modules/batches/form.php' . ($isEdit ? ('?code=' . urlencode($editCode)) : ''));
    }

    $val = validateBatchPayload($_POST);
    $input = $val['data'];
    $errors = $val['errors'];
    $fErrors = $val['field_errors'];

    if (empty($fErrors['course_code'])) {
        $chkCourse = $pdo->prepare("SELECT status FROM courses WHERE course_code = ? LIMIT 1");
        $chkCourse->execute([$input['course_code']]);
        $cRow = $chkCourse->fetch();
        if (!$cRow) {
            $msg = 'Selected Course does not exist.';
            $errors[] = $msg;
            $fErrors['course_code'] = $msg;
        }
    }

    if (empty($errors)) {
        try {
            if ($isEdit) {
                if ($input['batch_code'] !== $existingBatch['batch_code']) {
                    $dup = $pdo->prepare("SELECT 1 FROM batches WHERE batch_code = ? AND id <> ? LIMIT 1");
                    $dup->execute([$input['batch_code'], $existingBatch['id']]);
                    if ($dup->fetch()) {
                        $msg = "Batch Code \"{$input['batch_code']}\" is already used by another batch.";
                        $errors[] = $msg;
                        $fErrors['batch_code'] = $msg;
                    }
                }
            } else {
                $dup = $pdo->prepare("SELECT 1 FROM batches WHERE batch_code = ? LIMIT 1");
                $dup->execute([$input['batch_code']]);
                if ($dup->fetch()) {
                    $msg = "Duplicate Batch Code: \"{$input['batch_code']}\" already exists.";
                    $errors[] = $msg;
                    $fErrors['batch_code'] = $msg;
                }
            }

            if (empty($errors)) {
                if ($isEdit) {
                    $pdo->beginTransaction();
                    try {
                        $upd = $pdo->prepare(
                            "UPDATE batches
                             SET batch_code = ?, batch_name = ?, course_code = ?, capacity = ?, timing = ?, start_time = ?, end_time = ?, room = ?, status = ?
                             WHERE id = ?"
                        );
                        $upd->execute([
                            $input['batch_code'],
                            $input['batch_name'],
                            $input['course_code'],
                            (int) $input['capacity'],
                            $input['timing'],
                            $input['start_time'],
                            $input['end_time'],
                            $input['room'],
                            $input['status'],
                            $existingBatch['id'],
                        ]);

                        // Keep synced references if code or timing changed
                        if ($input['batch_code'] !== $existingBatch['batch_code']) {
                            $pdo->prepare("UPDATE students SET batch_code = ? WHERE batch_code = ?")->execute([$input['batch_code'], $existingBatch['batch_code']]);
                            $pdo->prepare("UPDATE teacher_batch_assignments SET batch_code = ?, course_code = ? WHERE batch_code = ?")->execute([$input['batch_code'], $input['course_code'], $existingBatch['batch_code']]);
                            $pdo->prepare("UPDATE teacher_batches SET batch_code = ?, batch_name = ?, course_code = ?, capacity = ?, timing = ?, room = ? WHERE batch_code = ?")
                                ->execute([$input['batch_code'], $input['batch_name'], $input['course_code'], (int) $input['capacity'], $input['timing'], $input['room'], $existingBatch['batch_code']]);
                            $pdo->prepare("UPDATE tests SET batch_code = ? WHERE batch_code = ?")->execute([$input['batch_code'], $existingBatch['batch_code']]);
                        }
                        $pdo->commit();
                    } catch (Throwable $tx) {
                        $pdo->rollBack();
                        throw $tx;
                    }

                    setFlash('success', "Batch {$input['batch_code']} ({$input['batch_name']}) updated successfully.");
                    redirectTo('modules/batches/index.php');
                } else {
                    $ins = $pdo->prepare(
                        "INSERT INTO batches (batch_code, batch_name, course_code, capacity, timing, start_time, end_time, room, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    $ins->execute([
                        $input['batch_code'],
                        $input['batch_name'],
                        $input['course_code'],
                        (int) $input['capacity'],
                        $input['timing'],
                        $input['start_time'],
                        $input['end_time'],
                        $input['room'],
                        $input['status'],
                    ]);
                    setFlash('success', "Batch {$input['batch_code']} ({$input['batch_name']}) created successfully.");
                    redirectTo('modules/batches/index.php');
                }
            }
        } catch (PDOException $e) {
            error_log('Batch save error: ' . $e->getMessage());
            $errors[] = 'Unable to save batch record right now.';
        }
    }

    setFlash('error', '', $errors, $fErrors, $input, 'batch_form');
    redirectTo('modules/batches/form.php' . ($isEdit ? ('?code=' . urlencode($editCode)) : ''));
}

$suggestedCode = generateSequentialCode($pdo, 'batches', 'batch_code', 'BAT', 3);
$defaultStart = !empty($existingBatch['start_time']) ? substr((string) $existingBatch['start_time'], 0, 5) : '08:00';
$defaultEnd = !empty($existingBatch['end_time']) ? substr((string) $existingBatch['end_time'], 0, 5) : '10:00';

$values = [
    'batch_code'  => $old['batch_code'] ?? ($existingBatch['batch_code'] ?? $suggestedCode),
    'batch_name'  => $old['batch_name'] ?? ($existingBatch['batch_name'] ?? ''),
    'course_code' => $old['course_code'] ?? ($existingBatch['course_code'] ?? $preselectCourse),
    'start_time'  => isset($old['start_time']) ? substr((string) $old['start_time'], 0, 5) : $defaultStart,
    'end_time'    => isset($old['end_time']) ? substr((string) $old['end_time'], 0, 5) : $defaultEnd,
    'capacity'    => $old['capacity'] ?? ($existingBatch['capacity'] ?? '30'),
    'room'        => $old['room'] ?? ($existingBatch['room'] ?? 'Room 101'),
    'status'      => $old['status'] ?? ($existingBatch['status'] ?? 'Active'),
];

$pageTitle = $isEdit ? ('Edit Batch ' . $existingBatch['batch_code']) : 'Create Batch';
$activeNav = 'batches';
$breadcrumbs = [
    ['label' => 'Batches', 'url' => url('modules/batches/index.php')],
    $isEdit ? 'Edit Batch' : 'Create Batch',
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?php echo $isEdit ? ('Edit Batch &mdash; ' . e($existingBatch['batch_code'])) : 'Create New Batch'; ?></h1>
    <p class="page-subtitle">Configure batch timing, start/end schedule, classroom allocation, capacity, and parent course.</p>
  </div>
  <div class="header-actions">
    <a href="<?php echo e(url('modules/batches/index.php')); ?>" class="btn btn-secondary">Back to Batches</a>
  </div>
</div>

<?php require __DIR__ . '/../../includes/flash.php'; ?>

<section class="card" style="max-width:860px;">
  <h2 class="card-title">Batch Schedule &amp; Configuration</h2>
  <form method="POST" action="<?php echo e(url('modules/batches/form.php' . ($isEdit ? ('?code=' . urlencode($existingBatch['batch_code'])) : ''))); ?>" novalidate>
    <?php echo csrfField(); ?>
    <?php if ($isEdit): ?>
      <input type="hidden" name="original_code" value="<?php echo e($existingBatch['batch_code']); ?>">
    <?php endif; ?>

    <div class="form-grid">
      <div class="form-group">
        <label for="batch_code">Batch Code <span class="required">*</span></label>
        <input type="text" id="batch_code" name="batch_code" class="<?php echo fieldErrorClass($fieldErrors, 'batch_code'); ?>" value="<?php echo e($values['batch_code']); ?>" maxlength="20" required>
        <?php echo renderFieldError($fieldErrors, 'batch_code'); ?>
      </div>

      <div class="form-group">
        <label for="batch_name">Batch Name <span class="required">*</span></label>
        <input type="text" id="batch_name" name="batch_name" class="<?php echo fieldErrorClass($fieldErrors, 'batch_name'); ?>" value="<?php echo e($values['batch_name']); ?>" placeholder="e.g. Morning Alpha" maxlength="80" required>
        <?php echo renderFieldError($fieldErrors, 'batch_name'); ?>
      </div>

      <div class="form-group span-2">
        <label for="course_code">Parent Course <span class="required">*</span></label>
        <select id="course_code" name="course_code" class="<?php echo fieldErrorClass($fieldErrors, 'course_code'); ?>" required>
          <option value="">-- Select Course --</option>
          <?php foreach ($courses as $c): ?>
            <?php if (!$isEdit && $c['status'] !== 'Active') continue; ?>
            <option value="<?php echo e($c['course_code']); ?>" <?php echo ($values['course_code'] === $c['course_code']) ? 'selected' : ''; ?>>
              <?php echo e($c['course_code'] . ' - ' . $c['course_name'] . ' (' . $c['status'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'course_code'); ?>
      </div>

      <div class="form-group">
        <label for="start_time">Start Time <span class="required">*</span></label>
        <input type="time" id="start_time" name="start_time" class="<?php echo fieldErrorClass($fieldErrors, 'start_time'); ?>" value="<?php echo e($values['start_time']); ?>" required>
        <?php echo renderFieldError($fieldErrors, 'start_time'); ?>
      </div>

      <div class="form-group">
        <label for="end_time">End Time <span class="required">*</span></label>
        <input type="time" id="end_time" name="end_time" class="<?php echo fieldErrorClass($fieldErrors, 'end_time'); ?>" value="<?php echo e($values['end_time']); ?>" required>
        <?php echo renderFieldError($fieldErrors, 'end_time'); ?>
      </div>

      <div class="form-group">
        <label for="capacity">Seat Capacity <span class="required">*</span></label>
        <input type="number" id="capacity" name="capacity" min="1" max="500" class="<?php echo fieldErrorClass($fieldErrors, 'capacity'); ?>" value="<?php echo e($values['capacity']); ?>" required>
        <?php echo renderFieldError($fieldErrors, 'capacity'); ?>
      </div>

      <div class="form-group">
        <label for="room">Classroom / Room <span class="required">*</span></label>
        <input type="text" id="room" name="room" class="<?php echo fieldErrorClass($fieldErrors, 'room'); ?>" value="<?php echo e($values['room']); ?>" placeholder="e.g. Room 101 / Lab 1" maxlength="40" required>
        <?php echo renderFieldError($fieldErrors, 'room'); ?>
      </div>

      <div class="form-group">
        <label for="status">Batch Status <span class="required">*</span></label>
        <select id="status" name="status" class="<?php echo fieldErrorClass($fieldErrors, 'status'); ?>" required>
          <option value="Active" <?php echo ($values['status'] === 'Active') ? 'selected' : ''; ?>>Active</option>
          <option value="Inactive" <?php echo ($values['status'] === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
        </select>
        <?php echo renderFieldError($fieldErrors, 'status'); ?>
      </div>
    </div>

    <div class="form-actions">
      <a href="<?php echo e(url('modules/batches/index.php')); ?>" class="btn btn-secondary">Cancel</a>
      <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Update Batch' : 'Save Batch'; ?></button>
    </div>
  </form>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
