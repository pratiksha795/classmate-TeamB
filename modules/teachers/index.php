<?php
/**
 * ClassMate - Module H: Teachers Directory & Teacher-wise Batch Overview
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('teachers', 'view');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    requireAccess('teachers', 'manage');
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.');
        redirectTo('modules/teachers/index.php');
    }

    $delCode = strtoupper(trim((string) ($_POST['teacher_code'] ?? '')));
    if ($delCode === '') {
        setFlash('error', 'No teacher selected for deletion.');
        redirectTo('modules/teachers/index.php');
    }

    try {
        $chkAssign = $pdo->prepare("SELECT COUNT(*) FROM teacher_batch_assignments WHERE teacher_code = ?");
        $chkAssign->execute([$delCode]);
        $assignCnt = (int) $chkAssign->fetchColumn();

        $chkLegacy = $pdo->prepare("SELECT COUNT(*) FROM teacher_batches WHERE teacher_code = ?");
        $chkLegacy->execute([$delCode]);
        $legacyCnt = (int) $chkLegacy->fetchColumn();

        if ($assignCnt > 0 || $legacyCnt > 0) {
            setFlash(
                'warning',
                "Cannot delete teacher {$delCode}: currently mapped to {$assignCnt} batch assignment(s). Unassign batches or mark the teacher Inactive first."
            );
            redirectTo('modules/teachers/index.php');
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM staff WHERE teacher_code = ?")->execute([$delCode]);
            $delT = $pdo->prepare("DELETE FROM teachers WHERE teacher_code = ? LIMIT 1");
            $delT->execute([$delCode]);
            $deleted = $delT->rowCount();
            $pdo->commit();
        } catch (Throwable $tx) {
            $pdo->rollBack();
            throw $tx;
        }

        if ($deleted > 0) {
            setFlash('success', "Teacher {$delCode} removed safely from faculty records.");
        } else {
            setFlash('error', "Teacher {$delCode} was not found.");
        }
    } catch (PDOException $e) {
        error_log('Teacher delete error: ' . $e->getMessage());
        setFlash('error', 'Unable to delete teacher record right now.');
    }
    redirectTo('modules/teachers/index.php');
}

$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
if ($statusFilter !== '' && !in_array($statusFilter, ['Active', 'Inactive'], true)) {
    $statusFilter = '';
}

$teachers = [];
$teacherBatches = [];
$stats = ['total' => 0, 'active' => 0, 'assignments' => 0, 'unassigned_batches' => 0];
$loadError = '';

try {
    $tStat = $pdo->query(
        "SELECT COUNT(*) AS total_cnt,
                SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) AS active_cnt
         FROM teachers"
    )->fetch();
    $stats['total'] = (int) ($tStat['total_cnt'] ?? 0);
    $stats['active'] = (int) ($tStat['active_cnt'] ?? 0);
    $stats['assignments'] = (int) $pdo->query("SELECT COUNT(*) FROM teacher_batch_assignments WHERE status = 'Active'")->fetchColumn();
    $stats['unassigned_batches'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM batches b
         WHERE b.status = 'Active'
           AND NOT EXISTS (SELECT 1 FROM teacher_batch_assignments tba WHERE tba.batch_code = b.batch_code AND tba.status = 'Active')"
    )->fetchColumn();

    $where = [];
    $params = [];
    if ($search !== '') {
        $where[] = "(t.teacher_code LIKE ? OR t.teacher_name LIKE ? OR t.subject LIKE ? OR t.email LIKE ?)";
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like);
    }
    if ($statusFilter !== '') {
        $where[] = "t.status = ?";
        $params[] = $statusFilter;
    }

    $sql = "SELECT t.*, s.staff_code,
                   COUNT(DISTINCT CASE WHEN tba.status = 'Active' THEN tba.batch_code END) AS active_batches,
                   GROUP_CONCAT(DISTINCT CONCAT(tba.batch_code, ' (', COALESCE(b.batch_name, tb.batch_name, tba.batch_code), ')') ORDER BY tba.batch_code SEPARATOR ', ') AS batch_list
            FROM teachers t
            LEFT JOIN staff s ON s.teacher_code = t.teacher_code
            LEFT JOIN teacher_batch_assignments tba ON tba.teacher_code = t.teacher_code
            LEFT JOIN batches b ON b.batch_code = tba.batch_code
            LEFT JOIN teacher_batches tb ON tb.batch_code = tba.batch_code";
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= " GROUP BY t.id, t.teacher_code, t.teacher_name, t.contact, t.email, t.subject, t.availability, t.status, t.created_at, s.staff_code
              ORDER BY t.teacher_code ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $teachers = $stmt->fetchAll();

    // Teacher-wise Detailed Assignment View
    $teacherBatches = $pdo->query(
        "SELECT tba.*, t.teacher_name, t.subject,
                COALESCE(b.batch_name, tb.batch_name) AS batch_name,
                COALESCE(b.timing, tb.timing) AS timing,
                COALESCE(b.room, tb.room) AS room,
                c.course_name
         FROM teacher_batch_assignments tba
         INNER JOIN teachers t ON t.teacher_code = tba.teacher_code
         LEFT JOIN batches b ON b.batch_code = tba.batch_code
         LEFT JOIN teacher_batches tb ON tb.batch_code = tba.batch_code
         LEFT JOIN courses c ON c.course_code = COALESCE(tba.course_code, b.course_code)
         ORDER BY t.teacher_name ASC, tba.batch_code ASC"
    )->fetchAll();
} catch (PDOException $e) {
    error_log('Teacher directory error: ' . $e->getMessage());
    $loadError = 'Unable to load faculty directory right now.';
}

$canManage = canAccess('teachers', 'manage');
$pageTitle = 'Teachers & Faculty';
$activeNav = 'teachers';
$breadcrumbs = ['Teachers'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Teachers &amp; Faculty Directory</h1>
    <p class="page-subtitle">Manage faculty members synced across <code>teachers</code> and <code>staff</code> tables and track teacher-wise batch schedules.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/teachers/assign.php')); ?>" class="btn btn-outline">Assign Teacher to Batch</a>
    <?php if ($canManage): ?>
      <a href="<?php echo e(url('modules/teachers/form.php')); ?>" class="btn btn-primary">+ Add Teacher</a>
    <?php endif; ?>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
require __DIR__ . '/../../includes/flash.php';
?>

<section class="kpi-grid">
  <div class="kpi-card"><div><div class="kpi-label">Total Faculty</div><div class="kpi-value"><?php echo $stats['total']; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Active Teachers</div><div class="kpi-value" style="color:var(--primary-dark);"><?php echo $stats['active']; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Active Batch Mappings</div><div class="kpi-value" style="color:var(--info);"><?php echo $stats['assignments']; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Batches Without Faculty</div><div class="kpi-value" style="color:<?php echo $stats['unassigned_batches'] > 0 ? '#D97706' : 'var(--sidebar)'; ?>;"><?php echo $stats['unassigned_batches']; ?></div></div></div>
</section>

<section class="card no-print">
  <form method="GET" action="<?php echo e(url('modules/teachers/index.php')); ?>" class="filter-bar">
    <div class="filter-item" style="flex:2;">
      <label for="q" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Search Faculty</label>
      <input type="text" id="q" name="q" value="<?php echo e($search); ?>" placeholder="Teacher Code, Name, Subject, Email...">
    </div>
    <div class="filter-item" style="max-width:170px;">
      <label for="status" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Status</label>
      <select id="status" name="status">
        <option value="">All Statuses</option>
        <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
        <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
      </select>
    </div>
    <div style="display:flex;gap:8px;">
      <button type="submit" class="btn btn-primary">Search</button>
      <a href="<?php echo e(url('modules/teachers/index.php')); ?>" class="btn btn-secondary">Reset</a>
    </div>
  </form>
</section>

<section class="card">
  <h2 class="card-title">Faculty Roster (<?php echo count($teachers); ?>)</h2>

  <?php if (empty($teachers)): ?>
    <div class="empty-state">
      <h3>No Faculty Records Found</h3>
      <p>No teachers match your search criteria yet.</p>
      <?php if ($canManage): ?>
        <a href="<?php echo e(url('modules/teachers/form.php')); ?>" class="btn btn-primary">+ Add First Teacher</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Teacher / Staff Code</th>
            <th>Teacher Name</th>
            <th>Subject &amp; Availability</th>
            <th>Contact &amp; Email</th>
            <th>Assigned Batches</th>
            <th>Status</th>
            <th class="no-print">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($teachers as $t): ?>
            <tr>
              <td>
                <strong><?php echo e($t['teacher_code']); ?></strong>
                <?php if (!empty($t['staff_code'])): ?>
                  <div style="font-size:0.72rem;color:var(--muted);">Staff: <?php echo e($t['staff_code']); ?></div>
                <?php endif; ?>
              </td>
              <td><strong><?php echo e($t['teacher_name']); ?></strong></td>
              <td>
                <div><?php echo e($t['subject']); ?></div>
                <div style="font-size:0.76rem;color:var(--muted);"><?php echo e($t['availability']); ?></div>
              </td>
              <td>
                <div><?php echo e($t['contact']); ?></div>
                <div style="font-size:0.76rem;color:var(--muted);"><?php echo e($t['email']); ?></div>
              </td>
              <td>
                <?php if ((int) $t['active_batches'] > 0): ?>
                  <span class="badge badge-teal"><?php echo (int) $t['active_batches']; ?> Batch(es)</span>
                  <div style="font-size:0.75rem;color:var(--muted);margin-top:3px;"><?php echo e($t['batch_list']); ?></div>
                <?php else: ?>
                  <span style="color:var(--muted);">No batches assigned</span>
                <?php endif; ?>
              </td>
              <td><span class="badge badge-<?php echo strtolower($t['status']); ?>"><?php echo e($t['status']); ?></span></td>
              <td class="no-print">
                <div class="btn-row">
                  <a href="<?php echo e(url('modules/teachers/assign.php?teacher_code=' . urlencode($t['teacher_code']))); ?>" class="btn btn-secondary btn-sm">Assignments</a>
                  <?php if ($canManage): ?>
                    <a href="<?php echo e(url('modules/teachers/form.php?code=' . urlencode($t['teacher_code']))); ?>" class="btn btn-outline btn-sm">Edit</a>
                    <form method="POST" action="<?php echo e(url('modules/teachers/index.php')); ?>" style="display:inline;" data-confirm="Delete teacher <?php echo e($t['teacher_code'] . ' (' . $t['teacher_name'] . ')'); ?>? Teachers with batch assignments cannot be deleted.">
                      <?php echo csrfField(); ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="teacher_code" value="<?php echo e($t['teacher_code']); ?>">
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

<section class="card">
  <div class="card-header-flex">
    <h2 class="card-title">Teacher-wise Batch Schedule</h2>
    <a href="<?php echo e(url('modules/teachers/assign.php')); ?>" class="btn btn-outline btn-sm no-print">Manage Batch Assignments</a>
  </div>
  <?php if (empty($teacherBatches)): ?>
    <div class="empty-state" style="padding:20px;">No teacher-batch assignments recorded yet.</div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Teacher</th>
            <th>Subject</th>
            <th>Batch &amp; Course</th>
            <th>Timing &amp; Room</th>
            <th>Role</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($teacherBatches as $tb): ?>
            <tr>
              <td><strong><?php echo e($tb['teacher_code']); ?></strong> &mdash; <?php echo e($tb['teacher_name']); ?></td>
              <td><?php echo e($tb['subject']); ?></td>
              <td>
                <strong><?php echo e($tb['batch_code'] . ' - ' . ($tb['batch_name'] ?? '')); ?></strong>
                <div style="font-size:0.75rem;color:var(--muted);"><?php echo e($tb['course_name'] ?: ($tb['course_code'] ?: '—')); ?></div>
              </td>
              <td><?php echo e(($tb['timing'] ?: '—') . ' | ' . ($tb['room'] ?: '—')); ?></td>
              <td><span class="badge <?php echo $tb['role_type'] === 'Primary' ? 'badge-teal' : 'badge-info'; ?>"><?php echo e($tb['role_type']); ?></span></td>
              <td><span class="badge badge-<?php echo strtolower($tb['status']); ?>"><?php echo e($tb['status']); ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
