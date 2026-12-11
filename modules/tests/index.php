<?php
/**
 * ClassMate - Module I: Test List, Filters & Safe Delete
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('tests', 'view');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    requireAccess('tests', 'manage');
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.');
        redirectTo('modules/tests/index.php');
    }

    $delCode = strtoupper(trim((string) ($_POST['test_code'] ?? '')));
    if ($delCode === '') {
        setFlash('error', 'No test selected for deletion.');
        redirectTo('modules/tests/index.php');
    }

    try {
        $chkMarks = $pdo->prepare("SELECT COUNT(*) FROM marks WHERE test_code = ?");
        $chkMarks->execute([$delCode]);
        $mCnt = (int) $chkMarks->fetchColumn();

        if ($mCnt > 0) {
            setFlash(
                'warning',
                "Cannot delete test {$delCode}: {$mCnt} marks record(s) already exist. Remove or edit marks in Marks Management first."
            );
            redirectTo('modules/tests/index.php');
        }

        $del = $pdo->prepare("DELETE FROM tests WHERE test_code = ? LIMIT 1");
        $del->execute([$delCode]);
        if ($del->rowCount() > 0) {
            setFlash('success', "Test {$delCode} deleted safely.");
        } else {
            setFlash('error', "Test {$delCode} was not found.");
        }
    } catch (PDOException $e) {
        error_log('Test delete error: ' . $e->getMessage());
        setFlash('error', 'Unable to delete test right now.');
    }

    redirectTo('modules/tests/index.php');
}

$search = trim((string) ($_GET['q'] ?? ''));
$courseFilter = strtoupper(trim((string) ($_GET['course_code'] ?? '')));
$batchFilter = strtoupper(trim((string) ($_GET['batch_code'] ?? '')));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$allowedStatuses = ['Scheduled', 'Completed', 'Cancelled'];
if ($statusFilter !== '' && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$courses = [];
$batches = [];
$tests = [];
$stats = ['total' => 0, 'scheduled' => 0, 'completed' => 0, 'marks_entries' => 0];
$loadError = '';

try {
    $courses = $pdo->query("SELECT course_code, course_name FROM courses ORDER BY course_code ASC")->fetchAll();
    $batches = $pdo->query("SELECT batch_code, batch_name FROM batches ORDER BY batch_code ASC")->fetchAll();

    $sRow = $pdo->query(
        "SELECT COUNT(*) AS total_cnt,
                SUM(CASE WHEN status = 'Scheduled' THEN 1 ELSE 0 END) AS sched_cnt,
                SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS comp_cnt
         FROM tests"
    )->fetch();
    $stats['total'] = (int) ($sRow['total_cnt'] ?? 0);
    $stats['scheduled'] = (int) ($sRow['sched_cnt'] ?? 0);
    $stats['completed'] = (int) ($sRow['comp_cnt'] ?? 0);
    $stats['marks_entries'] = (int) $pdo->query("SELECT COUNT(*) FROM marks")->fetchColumn();

    $where = [];
    $params = [];
    if ($search !== '') {
        $where[] = "(t.test_code LIKE ? OR t.test_name LIKE ? OR t.course_name LIKE ? OR t.batch_name LIKE ?)";
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like);
    }
    if ($courseFilter !== '') {
        $where[] = "t.course_code = ?";
        $params[] = $courseFilter;
    }
    if ($batchFilter !== '') {
        $where[] = "t.batch_code = ?";
        $params[] = $batchFilter;
    }
    if ($statusFilter !== '') {
        $where[] = "t.status = ?";
        $params[] = $statusFilter;
    }

    $sql = "SELECT t.*,
                   COUNT(DISTINCT m.id) AS marks_count,
                   (SELECT COUNT(*) FROM students s WHERE s.batch_code = t.batch_code AND s.status = 'Active') AS batch_students
            FROM tests t
            LEFT JOIN marks m ON m.test_code = t.test_code";
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= " GROUP BY t.id, t.test_code, t.test_name, t.course_code, t.course_name, t.batch_code, t.batch_name,
                       t.test_date, t.total_marks, t.passing_marks, t.duration_minutes, t.status, t.description, t.created_at, t.updated_at
              ORDER BY t.test_date DESC, t.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $tests = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Test list error: ' . $e->getMessage());
    $loadError = 'Unable to load tests from database.';
}

$canManageTests = canAccess('tests', 'manage');
$canManageMarks = canAccess('marks', 'manage');
$pageTitle = 'Test Management';
$activeNav = 'tests';
$breadcrumbs = ['Tests'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Assessment &amp; Test Management</h1>
    <p class="page-subtitle">Schedule course &amp; batch assessments, passing thresholds, durations, and jump directly to marks entry.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/marks/report.php')); ?>" class="btn btn-secondary">Marks Analytics</a>
    <?php if ($canManageTests): ?>
      <a href="<?php echo e(url('modules/tests/form.php')); ?>" class="btn btn-primary">+ Schedule Test</a>
    <?php endif; ?>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
require __DIR__ . '/../../includes/flash.php';
?>

<section class="kpi-grid">
  <div class="kpi-card"><div><div class="kpi-label">Total Tests</div><div class="kpi-value"><?php echo $stats['total']; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Scheduled</div><div class="kpi-value" style="color:var(--info);"><?php echo $stats['scheduled']; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Completed</div><div class="kpi-value" style="color:var(--primary-dark);"><?php echo $stats['completed']; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Marks Recorded</div><div class="kpi-value"><?php echo $stats['marks_entries']; ?></div></div></div>
</section>

<section class="card no-print">
  <h2 class="card-title">Search &amp; Filter Tests</h2>
  <form method="GET" action="<?php echo e(url('modules/tests/index.php')); ?>" class="filter-bar">
    <div class="filter-item" style="flex:2;">
      <label for="q" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Keyword</label>
      <input type="text" id="q" name="q" value="<?php echo e($search); ?>" placeholder="Test Code, Name, Course, Batch...">
    </div>
    <div class="filter-item">
      <label for="course_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Course</label>
      <select id="course_code" name="course_code">
        <option value="">All Courses</option>
        <?php foreach ($courses as $c): ?>
          <option value="<?php echo e($c['course_code']); ?>" <?php echo ($courseFilter === $c['course_code']) ? 'selected' : ''; ?>>
            <?php echo e($c['course_code'] . ' - ' . $c['course_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-item">
      <label for="batch_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Batch</label>
      <select id="batch_code" name="batch_code">
        <option value="">All Batches</option>
        <?php foreach ($batches as $b): ?>
          <option value="<?php echo e($b['batch_code']); ?>" <?php echo ($batchFilter === $b['batch_code']) ? 'selected' : ''; ?>>
            <?php echo e($b['batch_code'] . ' - ' . $b['batch_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-item" style="max-width:160px;">
      <label for="status" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Status</label>
      <select id="status" name="status">
        <option value="">All Statuses</option>
        <?php foreach ($allowedStatuses as $st): ?>
          <option value="<?php echo e($st); ?>" <?php echo ($statusFilter === $st) ? 'selected' : ''; ?>><?php echo e($st); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div style="display:flex;gap:8px;">
      <button type="submit" class="btn btn-primary">Filter</button>
      <a href="<?php echo e(url('modules/tests/index.php')); ?>" class="btn btn-secondary">Reset</a>
    </div>
  </form>
</section>

<section class="card">
  <h2 class="card-title">Assessment Schedule (<?php echo count($tests); ?>)</h2>

  <?php if (empty($tests)): ?>
    <div class="empty-state">
      <h3>No Tests Found</h3>
      <p>No tests matched your filter criteria yet.</p>
      <?php if ($canManageTests): ?>
        <a href="<?php echo e(url('modules/tests/form.php')); ?>" class="btn btn-primary">+ Create First Test</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Test</th>
            <th>Course &amp; Batch</th>
            <th>Date &amp; Duration</th>
            <th>Marks (Pass)</th>
            <th>Progress</th>
            <th>Status</th>
            <th class="no-print">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($tests as $t): ?>
            <tr>
              <td>
                <strong><?php echo e($t['test_code']); ?></strong>
                <div style="font-weight:600;color:var(--sidebar);"><?php echo e($t['test_name']); ?></div>
              </td>
              <td>
                <div><?php echo e($t['course_name']); ?></div>
                <div style="font-size:0.76rem;color:var(--muted);"><?php echo e($t['batch_name']); ?></div>
              </td>
              <td>
                <div><?php echo e(formatDateDisplay($t['test_date'])); ?></div>
                <div style="font-size:0.76rem;color:var(--muted);"><?php echo (int) $t['duration_minutes']; ?> mins</div>
              </td>
              <td>
                <strong><?php echo (int) $t['total_marks']; ?></strong>
                <div style="font-size:0.75rem;color:var(--muted);">Pass: <?php echo (int) $t['passing_marks']; ?></div>
              </td>
              <td>
                <span class="badge badge-teal"><?php echo (int) $t['marks_count']; ?> / <?php echo (int) $t['batch_students']; ?> graded</span>
              </td>
              <td><span class="badge badge-<?php echo strtolower($t['status']); ?>"><?php echo e($t['status']); ?></span></td>
              <td class="no-print">
                <div class="btn-row">
                  <a href="<?php echo e(url('modules/tests/students.php?test_code=' . urlencode($t['test_code']))); ?>" class="btn btn-secondary btn-sm">Students</a>
                  <?php if ($canManageMarks): ?>
                    <a href="<?php echo e(url('modules/marks/bulk.php?test_code=' . urlencode($t['test_code']))); ?>" class="btn btn-primary btn-sm">Marks</a>
                  <?php endif; ?>
                  <a href="<?php echo e(url('modules/marks/report.php?test_code=' . urlencode($t['test_code']))); ?>" class="btn btn-outline btn-sm">Report</a>
                  <?php if ($canManageTests): ?>
                    <a href="<?php echo e(url('modules/tests/form.php?code=' . urlencode($t['test_code']))); ?>" class="btn btn-outline btn-sm">Edit</a>
                    <form method="POST" action="<?php echo e(url('modules/tests/index.php')); ?>" style="display:inline;" data-confirm="Delete test <?php echo e($t['test_code'] . ' (' . $t['test_name'] . ')'); ?>? Tests with entered marks cannot be deleted.">
                      <?php echo csrfField(); ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="test_code" value="<?php echo e($t['test_code']); ?>">
                      <button type="submit" class="btn btn-danger-soft btn-sm">Delete</button>
                    </form>
                  <?php endif; ?>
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
