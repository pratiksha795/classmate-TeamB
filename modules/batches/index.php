<?php
/**
 * ClassMate - Module C: Batch List, Search, Course Filters & Safe Delete
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('batches', 'view');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    requireAccess('batches', 'manage');
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.');
        redirectTo('modules/batches/index.php');
    }

    $delCode = strtoupper(trim((string) ($_POST['batch_code'] ?? '')));
    if ($delCode === '') {
        setFlash('error', 'No batch selected for deletion.');
        redirectTo('modules/batches/index.php');
    }

    try {
        $chkStu = $pdo->prepare("SELECT COUNT(*) FROM students WHERE batch_code = ?");
        $chkStu->execute([$delCode]);
        $stuCnt = (int) $chkStu->fetchColumn();

        $chkTest = $pdo->prepare("SELECT COUNT(*) FROM tests WHERE batch_code = ?");
        $chkTest->execute([$delCode]);
        $testCnt = (int) $chkTest->fetchColumn();

        if ($stuCnt > 0 || $testCnt > 0) {
            setFlash(
                'warning',
                "Cannot delete batch {$delCode}: {$stuCnt} student(s) and {$testCnt} test(s) are assigned to it. Mark the batch Inactive or reassign students first."
            );
            redirectTo('modules/batches/index.php');
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM teacher_batch_assignments WHERE batch_code = ?")->execute([$delCode]);
            $pdo->prepare("DELETE FROM teacher_batches WHERE batch_code = ?")->execute([$delCode]);
            $del = $pdo->prepare("DELETE FROM batches WHERE batch_code = ? LIMIT 1");
            $del->execute([$delCode]);
            $deleted = $del->rowCount();
            $pdo->commit();
        } catch (Throwable $tx) {
            $pdo->rollBack();
            throw $tx;
        }

        if ($deleted > 0) {
            setFlash('success', "Batch {$delCode} safely deleted.");
        } else {
            setFlash('error', "Batch {$delCode} was not found.");
        }
    } catch (PDOException $e) {
        error_log('Batch delete error: ' . $e->getMessage());
        setFlash('error', 'Unable to delete batch record right now.');
    }
    redirectTo('modules/batches/index.php');
}

$search = trim((string) ($_GET['q'] ?? ''));
$courseFilter = strtoupper(trim((string) ($_GET['course_code'] ?? '')));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$allowedStatuses = ['Active', 'Inactive'];
if ($statusFilter !== '' && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$courses = [];
$batches = [];
$stats = ['total' => 0, 'active' => 0, 'capacity' => 0, 'enrolled' => 0];
$loadError = '';

try {
    $courses = $pdo->query("SELECT course_code, course_name FROM courses ORDER BY course_code ASC")->fetchAll();

    $sRow = $pdo->query(
        "SELECT COUNT(*) AS total_cnt,
                SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) AS active_cnt,
                COALESCE(SUM(capacity), 0) AS cap_sum
         FROM batches"
    )->fetch();
    $stats['total'] = (int) ($sRow['total_cnt'] ?? 0);
    $stats['active'] = (int) ($sRow['active_cnt'] ?? 0);
    $stats['capacity'] = (int) ($sRow['cap_sum'] ?? 0);
    $stats['enrolled'] = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE batch_code IS NOT NULL AND batch_code <> ''")->fetchColumn();

    $where = [];
    $params = [];
    if ($search !== '') {
        $where[] = "(b.batch_code LIKE ? OR b.batch_name LIKE ? OR b.timing LIKE ? OR COALESCE(b.room, '') LIKE ? OR COALESCE(c.course_name, '') LIKE ?)";
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if ($courseFilter !== '') {
        $where[] = "b.course_code = ?";
        $params[] = $courseFilter;
    }
    if ($statusFilter !== '') {
        $where[] = "b.status = ?";
        $params[] = $statusFilter;
    }

    $sql = "SELECT b.id, b.batch_code, b.batch_name, b.course_code, b.capacity, b.timing, b.start_time, b.end_time, b.room, b.status,
                   c.course_name,
                   COUNT(DISTINCT s.id) AS student_count,
                   GROUP_CONCAT(DISTINCT t.teacher_name SEPARATOR ', ') AS assigned_teachers
            FROM batches b
            LEFT JOIN courses c ON c.course_code = b.course_code
            LEFT JOIN students s ON s.batch_code = b.batch_code AND s.status = 'Active'
            LEFT JOIN teacher_batch_assignments tba ON tba.batch_code = b.batch_code AND tba.status = 'Active'
            LEFT JOIN teachers t ON t.teacher_code = tba.teacher_code";
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= " GROUP BY b.id, b.batch_code, b.batch_name, b.course_code, b.capacity, b.timing, b.start_time, b.end_time, b.room, b.status, c.course_name
              ORDER BY b.batch_code ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $batches = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Batch list load error: ' . $e->getMessage());
    $loadError = 'Unable to load batches from database.';
}

$canManage = canAccess('batches', 'manage');
$pageTitle = 'Batch Management';
$activeNav = 'batches';
$breadcrumbs = ['Batches'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Batch Management</h1>
    <p class="page-subtitle">Schedule course batches with start/end timings, seat capacity, classroom allocation, and faculty mapping.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/batches/students.php')); ?>" class="btn btn-secondary">Batch-wise Students</a>
    <?php if ($canManage): ?>
      <a href="<?php echo e(url('modules/batches/form.php')); ?>" class="btn btn-primary">+ Create Batch</a>
    <?php endif; ?>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
require __DIR__ . '/../../includes/flash.php';
?>

<section class="kpi-grid">
  <div class="kpi-card"><div><div class="kpi-label">Total Batches</div><div class="kpi-value"><?php echo $stats['total']; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Active Batches</div><div class="kpi-value" style="color:var(--primary-dark);"><?php echo $stats['active']; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Total Capacity</div><div class="kpi-value"><?php echo $stats['capacity']; ?> seats</div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Enrolled Across Batches</div><div class="kpi-value" style="color:var(--info);"><?php echo $stats['enrolled']; ?></div></div></div>
</section>

<section class="card no-print">
  <h2 class="card-title">Search &amp; Filter Batches</h2>
  <form method="GET" action="<?php echo e(url('modules/batches/index.php')); ?>" class="filter-bar">
    <div class="filter-item" style="flex:2;">
      <label for="q" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Keyword</label>
      <input type="text" id="q" name="q" value="<?php echo e($search); ?>" placeholder="Batch Code, Name, Room, Timing, Course...">
    </div>
    <div class="filter-item">
      <label for="course_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Course</label>
      <select id="course_code" name="course_code">
        <option value="">All Courses</option>
        <?php foreach ($courses as $cr): ?>
          <option value="<?php echo e($cr['course_code']); ?>" <?php echo ($courseFilter === $cr['course_code']) ? 'selected' : ''; ?>>
            <?php echo e($cr['course_code'] . ' - ' . $cr['course_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-item" style="max-width:170px;">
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
      <a href="<?php echo e(url('modules/batches/index.php')); ?>" class="btn btn-secondary">Reset</a>
    </div>
  </form>
</section>

<section class="card">
  <h2 class="card-title">Scheduled Batches (<?php echo count($batches); ?>)</h2>

  <?php if (empty($batches)): ?>
    <div class="empty-state">
      <h3>No Batches Found</h3>
      <p>No batches matched your filters or none have been created yet.</p>
      <?php if ($canManage): ?>
        <a href="<?php echo e(url('modules/batches/form.php')); ?>" class="btn btn-primary">+ Create First Batch</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Batch Code</th>
            <th>Batch Name &amp; Course</th>
            <th>Timing</th>
            <th>Room</th>
            <th>Assigned Teacher</th>
            <th>Occupancy</th>
            <th>Status</th>
            <th class="no-print">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($batches as $b): ?>
            <?php
              $cap = max(1, (int) $b['capacity']);
              $enr = (int) $b['student_count'];
              $pct = min(100, round(($enr / $cap) * 100));
            ?>
            <tr>
              <td><strong><?php echo e($b['batch_code']); ?></strong></td>
              <td>
                <div style="font-weight:600;color:var(--sidebar);"><?php echo e($b['batch_name']); ?></div>
                <div style="font-size:0.77rem;color:var(--muted);"><?php echo e($b['course_code'] . ($b['course_name'] ? (' - ' . $b['course_name']) : '')); ?></div>
              </td>
              <td><?php echo e(formatTimeRange($b['start_time'], $b['end_time'], $b['timing'])); ?></td>
              <td><?php echo e($b['room'] ?: '—'); ?></td>
              <td><?php echo !empty($b['assigned_teachers']) ? e($b['assigned_teachers']) : '<span style="color:var(--muted);">Unassigned</span>'; ?></td>
              <td style="min-width:130px;">
                <div style="font-size:0.78rem;font-weight:600;margin-bottom:3px;"><?php echo $enr . ' / ' . (int) $b['capacity']; ?> (<?php echo $pct; ?>%)</div>
                <div class="progress-track"><div class="progress-fill" style="width:<?php echo $pct; ?>%;"></div></div>
              </td>
              <td><span class="badge badge-<?php echo strtolower($b['status']); ?>"><?php echo e($b['status']); ?></span></td>
              <td class="no-print">
                <div class="btn-row">
                  <a href="<?php echo e(url('modules/batches/students.php?batch_code=' . urlencode($b['batch_code']))); ?>" class="btn btn-secondary btn-sm">Students</a>
                  <?php if ($canManage): ?>
                    <a href="<?php echo e(url('modules/batches/form.php?code=' . urlencode($b['batch_code']))); ?>" class="btn btn-outline btn-sm">Edit</a>
                    <form method="POST" action="<?php echo e(url('modules/batches/index.php')); ?>" style="display:inline;" data-confirm="Delete batch <?php echo e($b['batch_code'] . ' (' . $b['batch_name'] . ')'); ?>?">
                      <?php echo csrfField(); ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="batch_code" value="<?php echo e($b['batch_code']); ?>">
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
