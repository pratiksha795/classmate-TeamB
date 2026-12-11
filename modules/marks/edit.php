<?php
/**
 * ClassMate - Module J: Edit & Validate Existing Marks
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('marks', 'manage');

$testFilter = strtoupper(trim((string) ($_GET['test_code'] ?? $_POST['filter_test'] ?? '')));
$stuSearch = trim((string) ($_GET['q'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.');
        redirectTo('modules/marks/edit.php');
    }

    $action = trim((string) ($_POST['action'] ?? 'update'));
    $markId = (int) ($_POST['mark_id'] ?? 0);

    if ($markId <= 0) {
        setFlash('error', 'Invalid marks record ID.');
        redirectTo('modules/marks/edit.php' . ($testFilter !== '' ? ('?test_code=' . urlencode($testFilter)) : ''));
    }

    if ($action === 'delete_mark') {
        try {
            $del = $pdo->prepare("DELETE FROM marks WHERE id = ? LIMIT 1");
            $del->execute([$markId]);
            if ($del->rowCount() > 0) {
                setFlash('success', "Marks record #{$markId} removed cleanly.");
            } else {
                setFlash('error', 'Marks record was not found.');
            }
        } catch (PDOException $e) {
            error_log('Mark delete error: ' . $e->getMessage());
            setFlash('error', 'Unable to remove marks entry.');
        }
        redirectTo('modules/marks/edit.php' . ($testFilter !== '' ? ('?test_code=' . urlencode($testFilter)) : ''));
    }

    // Update marks row
    $rawObt = trim((string) ($_POST['obtained_marks'] ?? ''));
    $valStatus = trim((string) ($_POST['validation_status'] ?? 'Valid'));
    $remarks = trim((string) ($_POST['remarks'] ?? ''));

    if (!in_array($valStatus, ['Valid', 'Invalid'], true)) {
        setFlash('error', 'Invalid validation status submitted.');
        redirectTo('modules/marks/edit.php' . ($testFilter !== '' ? ('?test_code=' . urlencode($testFilter)) : ''));
    }

    try {
        $rowStmt = $pdo->prepare(
            "SELECT m.*, t.total_marks AS test_total_marks, t.test_name
             FROM marks m
             LEFT JOIN tests t ON t.test_code = m.test_code
             WHERE m.id = ?
             LIMIT 1"
        );
        $rowStmt->execute([$markId]);
        $existing = $rowStmt->fetch();

        if (!$existing) {
            setFlash('error', 'Marks record was not found.');
            redirectTo('modules/marks/edit.php' . ($testFilter !== '' ? ('?test_code=' . urlencode($testFilter)) : ''));
        }

        $maxTotal = (int) ($existing['test_total_marks'] ?: $existing['total_marks']);
        if (!preg_match('/^-?\d+$/', $rawObt)) {
            setFlash('error', "Marks for {$existing['student_code']} must be a whole integer.");
            redirectTo('modules/marks/edit.php' . ($testFilter !== '' ? ('?test_code=' . urlencode($testFilter)) : ''));
        }

        $obt = (int) $rawObt;
        if ($valStatus === 'Valid' && ($obt < 0 || $obt > $maxTotal)) {
            setFlash('error', "Valid marks for {$existing['student_code']} must be between 0 and {$maxTotal} (received {$obt}).");
            redirectTo('modules/marks/edit.php' . ($testFilter !== '' ? ('?test_code=' . urlencode($testFilter)) : ''));
        }
        if (mb_strlen($remarks) > 255) {
            setFlash('error', 'Remarks must not exceed 255 characters.');
            redirectTo('modules/marks/edit.php' . ($testFilter !== '' ? ('?test_code=' . urlencode($testFilter)) : ''));
        }

        $upd = $pdo->prepare(
            "UPDATE marks
             SET obtained_marks = ?, total_marks = ?, validation_status = ?, remarks = ?
             WHERE id = ?
             LIMIT 1"
        );
        $upd->execute([
            $obt,
            $maxTotal,
            $valStatus,
            $remarks !== '' ? $remarks : null,
            $markId,
        ]);

        setFlash('success', "Updated marks for {$existing['student_code']} in {$existing['test_code']} ({$obt}/{$maxTotal}, {$valStatus}).");
    } catch (PDOException $e) {
        error_log('Mark update error: ' . $e->getMessage());
        setFlash('error', 'Unable to update marks right now.');
    }

    redirectTo('modules/marks/edit.php' . ($testFilter !== '' ? ('?test_code=' . urlencode($testFilter)) : ''));
}

$tests = $pdo->query("SELECT test_code, test_name, total_marks FROM tests ORDER BY test_date DESC, id DESC")->fetchAll();
$rows = [];
$loadError = '';

try {
    $where = [];
    $params = [];
    if ($testFilter !== '') {
        $where[] = "m.test_code = ?";
        $params[] = $testFilter;
    }
    if ($stuSearch !== '') {
        $where[] = "(m.student_code LIKE ? OR COALESCE(s.student_name, '') LIKE ? OR m.test_code LIKE ?)";
        $like = '%' . $stuSearch . '%';
        array_push($params, $like, $like, $like);
    }

    $sql = "SELECT m.*, s.student_name, t.test_name, t.total_marks AS test_total_marks
            FROM marks m
            LEFT JOIN students s ON s.student_code = m.student_code
            LEFT JOIN tests t ON t.test_code = m.test_code";
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= " ORDER BY m.test_code ASC, m.student_code ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $raw) {
        $rows[] = enrichResultRow($raw);
    }
} catch (PDOException $e) {
    error_log('Marks edit load error: ' . $e->getMessage());
    $loadError = 'Unable to load saved marks.';
}

$pageTitle = 'Edit & Validate Marks';
$activeNav = 'marks_edit';
$breadcrumbs = ['Marks', 'Edit & Validate'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Edit &amp; Validate Saved Marks</h1>
    <p class="page-subtitle">Update recorded student marks, verify score limits against test totals, or clean up invalid entries.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/marks/entry.php')); ?>" class="btn btn-secondary">+ Individual Marks</a>
    <a href="<?php echo e(url('modules/marks/bulk.php')); ?>" class="btn btn-outline">Bulk Entry</a>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
require __DIR__ . '/../../includes/flash.php';
?>

<section class="card no-print">
  <form method="GET" action="<?php echo e(url('modules/marks/edit.php')); ?>" class="filter-bar">
    <div class="filter-item" style="flex:2;">
      <label for="q" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Search Student / Test</label>
      <input type="text" id="q" name="q" value="<?php echo e($stuSearch); ?>" placeholder="Student ID, Name, or Test Code...">
    </div>
    <div class="filter-item">
      <label for="test_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Filter by Test</label>
      <select id="test_code" name="test_code">
        <option value="">All Tests</option>
        <?php foreach ($tests as $t): ?>
          <option value="<?php echo e($t['test_code']); ?>" <?php echo ($testFilter === $t['test_code']) ? 'selected' : ''; ?>>
            <?php echo e($t['test_code'] . ' - ' . $t['test_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div style="display:flex;gap:8px;">
      <button type="submit" class="btn btn-primary">Filter</button>
      <a href="<?php echo e(url('modules/marks/edit.php')); ?>" class="btn btn-secondary">Reset</a>
    </div>
  </form>
</section>

<section class="card">
  <h2 class="card-title">Recorded Marks Entries (<?php echo count($rows); ?>)</h2>

  <?php if (empty($rows)): ?>
    <div class="empty-state">
      <h3>No Marks Entries Found</h3>
      <p>No saved marks matched your filter criteria.</p>
      <a href="<?php echo e(url('modules/marks/entry.php')); ?>" class="btn btn-primary">+ Enter Marks</a>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Test</th>
            <th>Student</th>
            <th>Obtained Marks</th>
            <th>Max</th>
            <th>Status</th>
            <th>Grade / Result</th>
            <th>Remarks</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <?php $formId = 'markForm_' . (int) $r['id']; ?>
            <tr>
              <td>
                <strong><?php echo e($r['test_code']); ?></strong>
                <div style="font-size:0.74rem;color:var(--muted);"><?php echo e($r['test_name']); ?></div>
              </td>
              <td>
                <strong><?php echo e($r['student_code']); ?></strong>
                <div style="font-size:0.75rem;color:var(--muted);"><?php echo e($r['student_name'] ?: 'Unknown'); ?></div>
              </td>
              <td style="width:120px;">
                <input type="number" form="<?php echo e($formId); ?>" name="obtained_marks"
                       min="0" max="<?php echo (int) $r['total_int']; ?>"
                       data-max-marks="<?php echo (int) $r['total_int']; ?>"
                       value="<?php echo (int) $r['obtained_marks']; ?>" required>
              </td>
              <td><strong><?php echo (int) $r['total_int']; ?></strong></td>
              <td style="width:125px;">
                <select form="<?php echo e($formId); ?>" name="validation_status">
                  <option value="Valid" <?php echo ($r['validation_status'] === 'Valid') ? 'selected' : ''; ?>>Valid</option>
                  <option value="Invalid" <?php echo ($r['validation_status'] === 'Invalid') ? 'selected' : ''; ?>>Invalid</option>
                </select>
              </td>
              <td>
                <span class="badge badge-<?php echo strtolower($r['result_label']); ?>">
                  <?php echo e($r['grade'] . ' • ' . $r['result_label']); ?>
                </span>
              </td>
              <td>
                <input type="text" form="<?php echo e($formId); ?>" name="remarks" value="<?php echo e($r['remarks'] ?? ''); ?>" placeholder="Notes" maxlength="255">
              </td>
              <td>
                <div class="btn-row">
                  <form id="<?php echo e($formId); ?>" method="POST" action="<?php echo e(url('modules/marks/edit.php')); ?>" style="display:inline;">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="mark_id" value="<?php echo (int) $r['id']; ?>">
                    <input type="hidden" name="filter_test" value="<?php echo e($testFilter); ?>">
                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                  </form>
                  <form method="POST" action="<?php echo e(url('modules/marks/edit.php')); ?>" style="display:inline;" data-confirm="Delete marks record for <?php echo e($r['student_code'] . ' in ' . $r['test_code']); ?>?">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="delete_mark">
                    <input type="hidden" name="mark_id" value="<?php echo (int) $r['id']; ?>">
                    <input type="hidden" name="filter_test" value="<?php echo e($testFilter); ?>">
                    <button type="submit" class="btn btn-danger-soft btn-sm">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
