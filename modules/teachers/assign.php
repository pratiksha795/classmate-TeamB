<?php
/**
 * ClassMate - Module H: Assign Teacher to Batch & Assignment Management
 * Uses normalized `teacher_batch_assignments` + `staff` + `teachers` and prevents duplicate (teacher_code, batch_code).
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('teachers', 'view');

$canManage = canAccess('teachers', 'manage');
$allowedRoleTypes = ['Primary', 'Assistant'];
$allowedStatuses = ['Active', 'Inactive'];

$flash = getFlash('assign_form');
$fieldErrors = $flash['field_errors'] ?? [];
$old = $flash['old'] ?? [];
$pageErrors = $flash['errors'] ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAccess('teachers', 'manage');
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.');
        redirectTo('modules/teachers/assign.php');
    }

    $action = trim((string) ($_POST['action'] ?? 'assign'));

    if ($action === 'toggle_status') {
        $id = (int) ($_POST['assignment_id'] ?? 0);
        $newStatus = trim((string) ($_POST['new_status'] ?? ''));
        if ($id <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
            setFlash('error', 'Invalid assignment status request.');
            redirectTo('modules/teachers/assign.php');
        }
        try {
            $upd = $pdo->prepare("UPDATE teacher_batch_assignments SET status = ? WHERE id = ? LIMIT 1");
            $upd->execute([$newStatus, $id]);
            setFlash('success', "Batch assignment updated to {$newStatus}.");
        } catch (PDOException $e) {
            error_log('Assignment toggle error: ' . $e->getMessage());
            setFlash('error', 'Unable to update assignment status.');
        }
        redirectTo('modules/teachers/assign.php');
    }

    if ($action === 'delete_assignment') {
        $id = (int) ($_POST['assignment_id'] ?? 0);
        if ($id <= 0) {
            setFlash('error', 'Invalid assignment ID.');
            redirectTo('modules/teachers/assign.php');
        }
        try {
            $pdo->beginTransaction();
            try {
                $sel = $pdo->prepare("SELECT teacher_code, batch_code, role_type FROM teacher_batch_assignments WHERE id = ? FOR UPDATE");
                $sel->execute([$id]);
                $row = $sel->fetch();
                if (!$row) {
                    $pdo->rollBack();
                    setFlash('error', 'Assignment record was not found.');
                    redirectTo('modules/teachers/assign.php');
                }

                $pdo->prepare("DELETE FROM teacher_batch_assignments WHERE id = ? LIMIT 1")->execute([$id]);

                // Synchronize legacy `teacher_batches` cleanly if this teacher owned the row there
                $nextPrimary = $pdo->prepare(
                    "SELECT teacher_code FROM teacher_batch_assignments
                     WHERE batch_code = ? AND status = 'Active'
                     ORDER BY FIELD(role_type, 'Primary', 'Assistant'), id ASC LIMIT 1"
                );
                $nextPrimary->execute([$row['batch_code']]);
                $fallbackTeacher = $nextPrimary->fetchColumn();

                if ($fallbackTeacher) {
                    $pdo->prepare("UPDATE teacher_batches SET teacher_code = ? WHERE batch_code = ?")
                        ->execute([$fallbackTeacher, $row['batch_code']]);
                } else {
                    $pdo->prepare("DELETE FROM teacher_batches WHERE batch_code = ? AND teacher_code = ?")
                        ->execute([$row['batch_code'], $row['teacher_code']]);
                }

                $pdo->commit();
                setFlash('success', "Removed assignment of {$row['teacher_code']} from batch {$row['batch_code']}.");
            } catch (Throwable $tx) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $tx;
            }
        } catch (PDOException $e) {
            error_log('Assignment remove error: ' . $e->getMessage());
            setFlash('error', 'Unable to remove assignment right now.');
        }
        redirectTo('modules/teachers/assign.php');
    }

    // Create new assignment
    $teacherCode = strtoupper(trim((string) ($_POST['teacher_code'] ?? '')));
    $batchCode = strtoupper(trim((string) ($_POST['batch_code'] ?? '')));
    $roleType = trim((string) ($_POST['role_type'] ?? 'Primary'));
    $assignedDate = trim((string) ($_POST['assigned_date'] ?? date('Y-m-d')));
    $notes = trim((string) ($_POST['notes'] ?? ''));

    $errors = [];
    $fErrors = [];
    $oldInput = [
        'teacher_code'  => $teacherCode,
        'batch_code'    => $batchCode,
        'role_type'     => $roleType,
        'assigned_date' => $assignedDate,
        'notes'         => $notes,
    ];

    if ($teacherCode === '') {
        $msg = 'Please select a Teacher.';
        $errors[] = $msg;
        $fErrors['teacher_code'] = $msg;
    }
    if ($batchCode === '') {
        $msg = 'Please select a Batch.';
        $errors[] = $msg;
        $fErrors['batch_code'] = $msg;
    }
    if (!in_array($roleType, $allowedRoleTypes, true)) {
        $msg = 'Invalid Role Type selected.';
        $errors[] = $msg;
        $fErrors['role_type'] = $msg;
    }
    validateStrictDate($assignedDate, 'Assigned Date', 'assigned_date', true, $errors, $fErrors);
    if (mb_strlen($notes) > 255) {
        $msg = 'Notes must not exceed 255 characters.';
        $errors[] = $msg;
        $fErrors['notes'] = $msg;
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            try {
                $tStmt = $pdo->prepare(
                    "SELECT t.teacher_code, t.teacher_name, t.status, s.staff_code
                     FROM teachers t
                     LEFT JOIN staff s ON s.teacher_code = t.teacher_code
                     WHERE t.teacher_code = ?
                     LIMIT 1"
                );
                $tStmt->execute([$teacherCode]);
                $tRow = $tStmt->fetch();
                if (!$tRow || $tRow['status'] !== 'Active') {
                    $msg = 'Selected Teacher does not exist or is Inactive.';
                    $errors[] = $msg;
                    $fErrors['teacher_code'] = $msg;
                }

                $bStmt = $pdo->prepare("SELECT batch_code, batch_name, course_code, capacity, timing, room, status FROM batches WHERE batch_code = ? LIMIT 1");
                $bStmt->execute([$batchCode]);
                $bRow = $bStmt->fetch();
                if (!$bRow || $bRow['status'] !== 'Active') {
                    $msg = 'Selected Batch does not exist or is Inactive.';
                    $errors[] = $msg;
                    $fErrors['batch_code'] = $msg;
                }

                $dupChk = $pdo->prepare("SELECT id, status FROM teacher_batch_assignments WHERE teacher_code = ? AND batch_code = ? LIMIT 1");
                $dupChk->execute([$teacherCode, $batchCode]);
                if ($dupChk->fetch()) {
                    $msg = "Duplicate assignment blocked: Teacher {$teacherCode} is already assigned to Batch {$batchCode}.";
                    $errors[] = $msg;
                    $fErrors['batch_code'] = $msg;
                }

                if (!empty($errors)) {
                    $pdo->rollBack();
                } else {
                    $ins = $pdo->prepare(
                        "INSERT INTO teacher_batch_assignments (
                            teacher_code, staff_code, batch_code, course_code, assigned_date, role_type, status, notes
                         ) VALUES (?, ?, ?, ?, ?, ?, 'Active', ?)"
                    );
                    $ins->execute([
                        $teacherCode,
                        $tRow['staff_code'] ?: null,
                        $batchCode,
                        $bRow['course_code'],
                        $assignedDate,
                        $roleType,
                        $notes !== '' ? $notes : null,
                    ]);

                    // Keep compatibility bridge `teacher_batches` synchronized for Primary faculty
                    $tbChk = $pdo->prepare("SELECT COUNT(*) FROM teacher_batches WHERE batch_code = ?");
                    $tbChk->execute([$batchCode]);
                    $hasLegacy = (int) $tbChk->fetchColumn() > 0;
                    if ($roleType === 'Primary' || !$hasLegacy) {
                        $pdo->prepare(
                            "INSERT INTO teacher_batches (batch_code, batch_name, course_code, teacher_code, capacity, timing, room)
                             VALUES (?, ?, ?, ?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE
                               batch_name = VALUES(batch_name),
                               course_code = VALUES(course_code),
                               teacher_code = VALUES(teacher_code),
                               capacity = VALUES(capacity),
                               timing = VALUES(timing),
                               room = VALUES(room)"
                        )->execute([
                            $bRow['batch_code'],
                            $bRow['batch_name'],
                            $bRow['course_code'],
                            $teacherCode,
                            $bRow['capacity'],
                            $bRow['timing'],
                            $bRow['room'],
                        ]);
                    }

                    $pdo->commit();
                    setFlash('success', "Assigned {$tRow['teacher_name']} ({$teacherCode}) to batch {$batchCode} ({$bRow['batch_name']}) as {$roleType}.");
                    redirectTo('modules/teachers/assign.php');
                }
            } catch (Throwable $tx) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $tx;
            }
        } catch (PDOException $e) {
            error_log('Teacher batch assign error: ' . $e->getMessage());
            $errors[] = 'Unable to save teacher-batch assignment right now.';
        }
    }

    setFlash('error', '', $errors, $fErrors, $oldInput, 'assign_form');
    redirectTo('modules/teachers/assign.php');
}

$filterTeacher = strtoupper(trim((string) ($_GET['teacher_code'] ?? '')));
$filterBatch = strtoupper(trim((string) ($_GET['batch_code'] ?? '')));

$activeTeachers = [];
$activeBatches = [];
$assignments = [];
$loadError = '';

try {
    $activeTeachers = $pdo->query("SELECT teacher_code, teacher_name, subject FROM teachers WHERE status = 'Active' ORDER BY teacher_name ASC")->fetchAll();
    $activeBatches = $pdo->query(
        "SELECT b.batch_code, b.batch_name, b.course_code, b.timing, b.room, c.course_name
         FROM batches b
         LEFT JOIN courses c ON c.course_code = b.course_code
         WHERE b.status = 'Active'
         ORDER BY b.batch_code ASC"
    )->fetchAll();

    $where = [];
    $params = [];
    if ($filterTeacher !== '') {
        $where[] = "tba.teacher_code = ?";
        $params[] = $filterTeacher;
    }
    if ($filterBatch !== '') {
        $where[] = "tba.batch_code = ?";
        $params[] = $filterBatch;
    }

    $sql = "SELECT tba.*, t.teacher_name, t.subject, t.contact,
                   COALESCE(b.batch_name, tb.batch_name) AS batch_name,
                   COALESCE(b.timing, tb.timing) AS timing,
                   COALESCE(b.room, tb.room) AS room,
                   c.course_name
            FROM teacher_batch_assignments tba
            INNER JOIN teachers t ON t.teacher_code = tba.teacher_code
            LEFT JOIN batches b ON b.batch_code = tba.batch_code
            LEFT JOIN teacher_batches tb ON tb.batch_code = tba.batch_code
            LEFT JOIN courses c ON c.course_code = COALESCE(tba.course_code, b.course_code)";
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= " ORDER BY tba.batch_code ASC, tba.role_type ASC, t.teacher_name ASC";

    $aStmt = $pdo->prepare($sql);
    $aStmt->execute($params);
    $assignments = $aStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Assignment load error: ' . $e->getMessage());
    $loadError = 'Unable to load batch assignments right now.';
}

$values = [
    'teacher_code'  => $old['teacher_code'] ?? $filterTeacher,
    'batch_code'    => $old['batch_code'] ?? $filterBatch,
    'role_type'     => $old['role_type'] ?? 'Primary',
    'assigned_date' => $old['assigned_date'] ?? date('Y-m-d'),
    'notes'         => $old['notes'] ?? '',
];

$pageTitle = 'Teacher & Batch Assignment';
$activeNav = 'teacher_assign';
$breadcrumbs = [
    ['label' => 'Teachers', 'url' => url('modules/teachers/index.php')],
    'Batch Assignments',
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Teacher &amp; Batch Assignment</h1>
    <p class="page-subtitle">Map faculty from <code>teachers</code> / <code>staff</code> to batches with duplicate-pair protection and role tracking.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/teachers/index.php')); ?>" class="btn btn-secondary">All Faculty</a>
    <a href="<?php echo e(url('modules/batches/index.php')); ?>" class="btn btn-outline">All Batches</a>
  </div>
</div>

<?php
if ($loadError !== '') {
    $pageErrors[] = $loadError;
}
require __DIR__ . '/../../includes/flash.php';
?>

<?php if ($canManage): ?>
<section class="card no-print">
  <h2 class="card-title">Assign Teacher to Batch</h2>
  <form method="POST" action="<?php echo e(url('modules/teachers/assign.php')); ?>" novalidate>
    <?php echo csrfField(); ?>
    <input type="hidden" name="action" value="assign">

    <div class="form-grid-3">
      <div class="form-group">
        <label for="teacher_code">Select Teacher <span class="required">*</span></label>
        <select id="teacher_code" name="teacher_code" class="<?php echo fieldErrorClass($fieldErrors, 'teacher_code'); ?>" required>
          <option value="">-- Choose Active Teacher --</option>
          <?php foreach ($activeTeachers as $t): ?>
            <option value="<?php echo e($t['teacher_code']); ?>" <?php echo ($values['teacher_code'] === $t['teacher_code']) ? 'selected' : ''; ?>>
              <?php echo e($t['teacher_code'] . ' - ' . $t['teacher_name'] . ' (' . $t['subject'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'teacher_code'); ?>
      </div>

      <div class="form-group">
        <label for="batch_code">Select Batch <span class="required">*</span></label>
        <select id="batch_code" name="batch_code" class="<?php echo fieldErrorClass($fieldErrors, 'batch_code'); ?>" required>
          <option value="">-- Choose Active Batch --</option>
          <?php foreach ($activeBatches as $b): ?>
            <option value="<?php echo e($b['batch_code']); ?>" <?php echo ($values['batch_code'] === $b['batch_code']) ? 'selected' : ''; ?>>
              <?php echo e($b['batch_code'] . ' - ' . $b['batch_name'] . ' (' . ($b['course_name'] ?? $b['course_code']) . ' | ' . $b['timing'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'batch_code'); ?>
      </div>

      <div class="form-group">
        <label for="role_type">Assignment Role <span class="required">*</span></label>
        <select id="role_type" name="role_type" class="<?php echo fieldErrorClass($fieldErrors, 'role_type'); ?>" required>
          <?php foreach ($allowedRoleTypes as $rt): ?>
            <option value="<?php echo e($rt); ?>" <?php echo ($values['role_type'] === $rt) ? 'selected' : ''; ?>><?php echo e($rt); ?></option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'role_type'); ?>
      </div>

      <div class="form-group">
        <label for="assigned_date">Assigned Date <span class="required">*</span></label>
        <input type="date" id="assigned_date" name="assigned_date" class="<?php echo fieldErrorClass($fieldErrors, 'assigned_date'); ?>" value="<?php echo e($values['assigned_date']); ?>" required>
        <?php echo renderFieldError($fieldErrors, 'assigned_date'); ?>
      </div>

      <div class="form-group span-2">
        <label for="notes">Schedule / Assignment Notes</label>
        <input type="text" id="notes" name="notes" class="<?php echo fieldErrorClass($fieldErrors, 'notes'); ?>" value="<?php echo e($values['notes']); ?>" placeholder="Optional notes e.g. Lab practical lead or substitute coverage" maxlength="255">
        <?php echo renderFieldError($fieldErrors, 'notes'); ?>
      </div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Assign Teacher to Batch</button>
    </div>
  </form>
</section>
<?php endif; ?>

<section class="card no-print">
  <h2 class="card-title">Filter Assignment List</h2>
  <form method="GET" action="<?php echo e(url('modules/teachers/assign.php')); ?>" class="filter-bar">
    <div class="filter-item">
      <select name="teacher_code">
        <option value="">All Teachers</option>
        <?php foreach ($activeTeachers as $t): ?>
          <option value="<?php echo e($t['teacher_code']); ?>" <?php echo ($filterTeacher === $t['teacher_code']) ? 'selected' : ''; ?>>
            <?php echo e($t['teacher_code'] . ' - ' . $t['teacher_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-item">
      <select name="batch_code">
        <option value="">All Batches</option>
        <?php foreach ($activeBatches as $b): ?>
          <option value="<?php echo e($b['batch_code']); ?>" <?php echo ($filterBatch === $b['batch_code']) ? 'selected' : ''; ?>>
            <?php echo e($b['batch_code'] . ' - ' . $b['batch_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div style="display:flex;gap:8px;">
      <button type="submit" class="btn btn-primary">Filter</button>
      <a href="<?php echo e(url('modules/teachers/assign.php')); ?>" class="btn btn-secondary">Reset</a>
    </div>
  </form>
</section>

<section class="card">
  <h2 class="card-title">Batch-wise Teacher Assignment List (<?php echo count($assignments); ?>)</h2>

  <?php if (empty($assignments)): ?>
    <div class="empty-state">
      <h3>No Assignments Found</h3>
      <p>No teacher-to-batch mappings match the current filters.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Batch</th>
            <th>Course</th>
            <th>Teacher</th>
            <th>Role</th>
            <th>Timing &amp; Room</th>
            <th>Assigned Date</th>
            <th>Status</th>
            <?php if ($canManage): ?>
              <th class="no-print">Manage</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($assignments as $a): ?>
            <tr>
              <td>
                <strong><?php echo e($a['batch_code']); ?></strong>
                <div style="font-size:0.76rem;color:var(--muted);"><?php echo e($a['batch_name'] ?? '—'); ?></div>
              </td>
              <td><?php echo e($a['course_name'] ?: ($a['course_code'] ?: '—')); ?></td>
              <td>
                <strong><?php echo e($a['teacher_name']); ?></strong>
                <div style="font-size:0.75rem;color:var(--muted);"><?php echo e($a['teacher_code'] . ' • ' . $a['subject']); ?></div>
              </td>
              <td><span class="badge <?php echo $a['role_type'] === 'Primary' ? 'badge-teal' : 'badge-info'; ?>"><?php echo e($a['role_type']); ?></span></td>
              <td><?php echo e(($a['timing'] ?: '—') . ' | ' . ($a['room'] ?: '—')); ?></td>
              <td><?php echo e(formatDateDisplay($a['assigned_date'])); ?></td>
              <td><span class="badge badge-<?php echo strtolower($a['status']); ?>"><?php echo e($a['status']); ?></span></td>
              <?php if ($canManage): ?>
                <td class="no-print">
                  <div class="btn-row">
                    <form method="POST" action="<?php echo e(url('modules/teachers/assign.php')); ?>" style="display:inline;">
                      <?php echo csrfField(); ?>
                      <input type="hidden" name="action" value="toggle_status">
                      <input type="hidden" name="assignment_id" value="<?php echo (int) $a['id']; ?>">
                      <input type="hidden" name="new_status" value="<?php echo $a['status'] === 'Active' ? 'Inactive' : 'Active'; ?>">
                      <button type="submit" class="btn btn-outline btn-sm">
                        <?php echo $a['status'] === 'Active' ? 'Deactivate' : 'Activate'; ?>
                      </button>
                    </form>
                    <form method="POST" action="<?php echo e(url('modules/teachers/assign.php')); ?>" style="display:inline;" data-confirm="Unassign <?php echo e($a['teacher_name'] . ' from ' . $a['batch_code']); ?>?">
                      <?php echo csrfField(); ?>
                      <input type="hidden" name="action" value="delete_assignment">
                      <input type="hidden" name="assignment_id" value="<?php echo (int) $a['id']; ?>">
                      <button type="submit" class="btn btn-danger-soft btn-sm">Unassign</button>
                    </form>
                  </div>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
