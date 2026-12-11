<?php
/**
 * ClassMate - Module B: Course List, Search & Safe Delete
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('courses', 'view');

// Handle Safe Delete via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    requireAccess('courses', 'manage');
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.');
        redirectTo('modules/courses/index.php');
    }

    $delCode = strtoupper(trim((string) ($_POST['course_code'] ?? '')));
    if ($delCode === '') {
        setFlash('error', 'No course selected for deletion.');
        redirectTo('modules/courses/index.php');
    }

    try {
        $chkBatch = $pdo->prepare("SELECT COUNT(*) FROM batches WHERE course_code = ?");
        $chkBatch->execute([$delCode]);
        $batchCnt = (int) $chkBatch->fetchColumn();

        $chkStu = $pdo->prepare("SELECT COUNT(*) FROM students WHERE course_code = ?");
        $chkStu->execute([$delCode]);
        $stuCnt = (int) $chkStu->fetchColumn();

        $chkTest = $pdo->prepare("SELECT COUNT(*) FROM tests WHERE course_code = ?");
        $chkTest->execute([$delCode]);
        $testCnt = (int) $chkTest->fetchColumn();

        if ($batchCnt > 0 || $stuCnt > 0 || $testCnt > 0) {
            setFlash(
                'warning',
                "Cannot delete course {$delCode}: linked to {$batchCnt} batch(es), {$stuCnt} student(s), and {$testCnt} test(s). Mark it Inactive instead or reassign dependencies first."
            );
            redirectTo('modules/courses/index.php');
        }

        $del = $pdo->prepare("DELETE FROM courses WHERE course_code = ? LIMIT 1");
        $del->execute([$delCode]);
        if ($del->rowCount() > 0) {
            setFlash('success', "Course {$delCode} has been safely deleted.");
        } else {
            setFlash('error', "Course {$delCode} was not found.");
        }
    } catch (PDOException $e) {
        error_log('Course delete error: ' . $e->getMessage());
        setFlash('error', 'Unable to delete course record right now.');
    }
    redirectTo('modules/courses/index.php');
}

$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$allowedStatuses = ['Active', 'Inactive'];
if ($statusFilter !== '' && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$courses = [];
$stats = ['total' => 0, 'active' => 0, 'inactive' => 0, 'total_enrolled' => 0];
$loadError = '';

try {
    $sRow = $pdo->query(
        "SELECT COUNT(*) AS total_cnt,
                SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) AS active_cnt,
                SUM(CASE WHEN status = 'Inactive' THEN 1 ELSE 0 END) AS inactive_cnt
         FROM courses"
    )->fetch();
    $stats['total'] = (int) ($sRow['total_cnt'] ?? 0);
    $stats['active'] = (int) ($sRow['active_cnt'] ?? 0);
    $stats['inactive'] = (int) ($sRow['inactive_cnt'] ?? 0);
    $stats['total_enrolled'] = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE course_code IS NOT NULL AND course_code <> ''")->fetchColumn();

    $where = [];
    $params = [];
    if ($search !== '') {
        $where[] = "(c.course_code LIKE ? OR c.course_name LIKE ? OR COALESCE(c.description, '') LIKE ? OR c.duration LIKE ?)";
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like);
    }
    if ($statusFilter !== '') {
        $where[] = "c.status = ?";
        $params[] = $statusFilter;
    }

    $sql = "SELECT c.id, c.course_code, c.course_name, c.description, c.duration, c.fees, c.status,
                   COUNT(DISTINCT b.id) AS batch_count,
                   COUNT(DISTINCT s.id) AS student_count
            FROM courses c
            LEFT JOIN batches b ON b.course_code = c.course_code
            LEFT JOIN students s ON s.course_code = c.course_code";
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= " GROUP BY c.id, c.course_code, c.course_name, c.description, c.duration, c.fees, c.status
              ORDER BY c.course_code ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $courses = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Course list load error: ' . $e->getMessage());
    $loadError = 'Unable to load courses from database.';
}

$canManage = canAccess('courses', 'manage');
$pageTitle = 'Course Management';
$activeNav = 'courses';
$breadcrumbs = ['Courses'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Course Management</h1>
    <p class="page-subtitle">Manage coaching courses, codes, descriptions, duration, fee structure, and active status.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/batches/index.php')); ?>" class="btn btn-secondary">View Batches</a>
    <?php if ($canManage): ?>
      <a href="<?php echo e(url('modules/courses/form.php')); ?>" class="btn btn-primary">+ Add New Course</a>
    <?php endif; ?>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
require __DIR__ . '/../../includes/flash.php';
?>

<section class="kpi-grid">
  <div class="kpi-card">
    <div><div class="kpi-label">Total Courses</div><div class="kpi-value"><?php echo $stats['total']; ?></div></div>
  </div>
  <div class="kpi-card">
    <div><div class="kpi-label">Active Courses</div><div class="kpi-value" style="color:var(--primary-dark);"><?php echo $stats['active']; ?></div></div>
  </div>
  <div class="kpi-card">
    <div><div class="kpi-label">Inactive Courses</div><div class="kpi-value" style="color:var(--muted);"><?php echo $stats['inactive']; ?></div></div>
  </div>
  <div class="kpi-card">
    <div><div class="kpi-label">Students Enrolled</div><div class="kpi-value" style="color:var(--info);"><?php echo $stats['total_enrolled']; ?></div></div>
  </div>
</section>

<section class="card no-print">
  <h2 class="card-title">Search &amp; Filter Courses</h2>
  <form method="GET" action="<?php echo e(url('modules/courses/index.php')); ?>" class="filter-bar">
    <div class="filter-item" style="flex:2;">
      <label for="q" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Search Courses</label>
      <input type="text" id="q" name="q" value="<?php echo e($search); ?>" placeholder="Search by Course Code, Name, Description, Duration...">
    </div>
    <div class="filter-item" style="max-width:200px;">
      <label for="status" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Status</label>
      <select id="status" name="status">
        <option value="">All Statuses</option>
        <?php foreach ($allowedStatuses as $st): ?>
          <option value="<?php echo e($st); ?>" <?php echo ($statusFilter === $st) ? 'selected' : ''; ?>><?php echo e($st); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div style="display:flex;gap:8px;">
      <button type="submit" class="btn btn-primary">Search</button>
      <a href="<?php echo e(url('modules/courses/index.php')); ?>" class="btn btn-secondary">Reset</a>
    </div>
  </form>
</section>

<section class="card">
  <div class="card-header-flex">
    <h2 class="card-title">Courses Directory (<?php echo count($courses); ?>)</h2>
  </div>

  <?php if (empty($courses)): ?>
    <div class="empty-state">
      <div class="empty-icon">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
      </div>
      <h3>No Courses Found</h3>
      <p>No course records match your search filters, or no courses have been added yet.</p>
      <?php if ($canManage): ?>
        <a href="<?php echo e(url('modules/courses/form.php')); ?>" class="btn btn-primary">+ Create First Course</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Course Code</th>
            <th>Course Name &amp; Description</th>
            <th>Duration</th>
            <th>Fees</th>
            <th>Batches</th>
            <th>Students</th>
            <th>Status</th>
            <th class="no-print">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($courses as $c): ?>
            <tr>
              <td><strong><?php echo e($c['course_code']); ?></strong></td>
              <td>
                <div style="font-weight:600;color:var(--sidebar);"><?php echo e($c['course_name']); ?></div>
                <?php if (!empty($c['description'])): ?>
                  <div style="font-size:0.77rem;color:var(--muted);max-width:340px;"><?php echo e($c['description']); ?></div>
                <?php endif; ?>
              </td>
              <td><?php echo e($c['duration']); ?></td>
              <td><strong><?php echo e(formatCurrency($c['fees'])); ?></strong></td>
              <td><?php echo (int) $c['batch_count']; ?></td>
              <td><?php echo (int) $c['student_count']; ?></td>
              <td><span class="badge badge-<?php echo strtolower($c['status']); ?>"><?php echo e($c['status']); ?></span></td>
              <td class="no-print">
                <div class="btn-row">
                  <a href="<?php echo e(url('modules/courses/view.php?code=' . urlencode($c['course_code']))); ?>" class="btn btn-secondary btn-sm">Details</a>
                  <?php if ($canManage): ?>
                    <a href="<?php echo e(url('modules/courses/form.php?code=' . urlencode($c['course_code']))); ?>" class="btn btn-outline btn-sm">Edit</a>
                    <form method="POST" action="<?php echo e(url('modules/courses/index.php')); ?>" style="display:inline;" data-confirm="Delete course <?php echo e($c['course_code'] . ' (' . $c['course_name'] . ')'); ?>? This cannot be undone.">
                      <?php echo csrfField(); ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="course_code" value="<?php echo e($c['course_code']); ?>">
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
