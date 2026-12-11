<?php
/**
 * ClassMate - Module C: Course-wise & Batch-wise Student List
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('batches', 'view');

$courseFilter = strtoupper(trim((string) ($_GET['course_code'] ?? '')));
$selectedBatchCode = strtoupper(trim((string) ($_GET['batch_code'] ?? '')));

$courses = [];
$batches = [];
$selectedBatch = null;
$students = [];
$assignedTeachers = [];
$loadError = '';

try {
    $courses = $pdo->query("SELECT course_code, course_name FROM courses ORDER BY course_code ASC")->fetchAll();

    $bSql = "SELECT b.*, c.course_name
             FROM batches b
             LEFT JOIN courses c ON c.course_code = b.course_code";
    $bParams = [];
    if ($courseFilter !== '') {
        $bSql .= " WHERE b.course_code = ?";
        $bParams[] = $courseFilter;
    }
    $bSql .= " ORDER BY b.batch_code ASC";
    $bStmt = $pdo->prepare($bSql);
    $bStmt->execute($bParams);
    $batches = $bStmt->fetchAll();

    if ($selectedBatchCode === '' && !empty($batches)) {
        $selectedBatchCode = $batches[0]['batch_code'];
    }
    foreach ($batches as $b) {
        if ($b['batch_code'] === $selectedBatchCode) {
            $selectedBatch = $b;
            break;
        }
    }

    if ($selectedBatch) {
        $sStmt = $pdo->prepare(
            "SELECT s.student_code, s.student_name, s.guardian_name, s.guardian_contact,
                    s.admission_date, s.status, c.course_name
             FROM students s
             LEFT JOIN courses c ON c.course_code = s.course_code
             WHERE s.batch_code = ?
             ORDER BY s.student_code ASC"
        );
        $sStmt->execute([$selectedBatch['batch_code']]);
        $students = $sStmt->fetchAll();

        $tStmt = $pdo->prepare(
            "SELECT t.teacher_code, t.teacher_name, t.subject, t.contact, tba.role_type
             FROM teacher_batch_assignments tba
             INNER JOIN teachers t ON t.teacher_code = tba.teacher_code
             WHERE tba.batch_code = ? AND tba.status = 'Active'
             ORDER BY tba.role_type ASC, t.teacher_code ASC"
        );
        $tStmt->execute([$selectedBatch['batch_code']]);
        $assignedTeachers = $tStmt->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Batch-wise student view error: ' . $e->getMessage());
    $loadError = 'Unable to load batch roster right now.';
}

$pageTitle = 'Batch-wise Student List';
$activeNav = 'batch_students';
$breadcrumbs = [
    ['label' => 'Batches', 'url' => url('modules/batches/index.php')],
    'Batch-wise Students',
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Batch-wise Student Roster</h1>
    <p class="page-subtitle">Filter batches by course, review classroom capacity utilization, assigned teachers, and enrolled students.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/batches/index.php')); ?>" class="btn btn-secondary">All Batches</a>
    <button type="button" class="btn btn-primary" onclick="window.print()">Print Roster</button>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
require __DIR__ . '/../../includes/flash.php';
?>

<section class="card no-print">
  <h2 class="card-title">Select Course &amp; Batch</h2>
  <form method="GET" action="<?php echo e(url('modules/batches/students.php')); ?>" class="filter-bar">
    <div class="filter-item">
      <label for="course_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Filter by Course</label>
      <select id="course_code" name="course_code" onchange="this.form.submit()">
        <option value="">All Courses</option>
        <?php foreach ($courses as $c): ?>
          <option value="<?php echo e($c['course_code']); ?>" <?php echo ($courseFilter === $c['course_code']) ? 'selected' : ''; ?>>
            <?php echo e($c['course_code'] . ' - ' . $c['course_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="filter-item" style="flex:2;">
      <label for="batch_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Select Batch</label>
      <select id="batch_code" name="batch_code" onchange="this.form.submit()">
        <?php if (empty($batches)): ?>
          <option value="">-- No Batches Available --</option>
        <?php else: ?>
          <?php foreach ($batches as $b): ?>
            <option value="<?php echo e($b['batch_code']); ?>" <?php echo ($selectedBatch && $selectedBatch['batch_code'] === $b['batch_code']) ? 'selected' : ''; ?>>
              <?php echo e($b['batch_code'] . ' - ' . $b['batch_name'] . ' (' . ($b['course_name'] ?? $b['course_code']) . ' | ' . $b['timing'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        <?php endif; ?>
      </select>
    </div>

    <button type="submit" class="btn btn-primary">Load Students</button>
  </form>
</section>

<?php if ($selectedBatch): ?>
  <?php
    $cap = max(1, (int) $selectedBatch['capacity']);
    $enr = count($students);
    $occ = min(100, round(($enr / $cap) * 100));
  ?>
  <section class="kpi-grid">
    <div class="kpi-card"><div><div class="kpi-label">Batch</div><div class="kpi-value" style="font-size:1.3rem;"><?php echo e($selectedBatch['batch_code']); ?> &bull; <?php echo e($selectedBatch['batch_name']); ?></div><div class="kpi-meta"><?php echo e($selectedBatch['course_name'] ?? $selectedBatch['course_code']); ?></div></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Schedule &amp; Room</div><div class="kpi-value" style="font-size:1.15rem;"><?php echo e(formatTimeRange($selectedBatch['start_time'], $selectedBatch['end_time'], $selectedBatch['timing'])); ?></div><div class="kpi-meta"><?php echo e($selectedBatch['room'] ?: '—'); ?></div></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Seat Occupancy</div><div class="kpi-value" style="font-size:1.35rem;color:var(--primary-dark);"><?php echo $enr . ' / ' . (int) $selectedBatch['capacity']; ?></div><div class="kpi-meta"><?php echo $occ; ?>% occupied</div></div></div>
    <div class="kpi-card">
      <div>
        <div class="kpi-label">Assigned Faculty</div>
        <div style="font-size:0.9rem;font-weight:600;color:var(--sidebar);">
          <?php if (empty($assignedTeachers)): ?>
            Not Assigned
          <?php else: ?>
            <?php echo e(implode(', ', array_map(static fn ($t) => $t['teacher_name'], $assignedTeachers))); ?>
          <?php endif; ?>
        </div>
        <div class="kpi-meta"><?php echo count($assignedTeachers); ?> teacher(s) mapped</div>
      </div>
    </div>
  </section>

  <section class="card">
    <div class="card-header-flex">
      <h2 class="card-title">Enrolled Students in <?php echo e($selectedBatch['batch_code'] . ' (' . $enr . ')'); ?></h2>
      <?php if (canAccess('students', 'manage')): ?>
        <a href="<?php echo e(url('modules/students/form.php?batch_code=' . urlencode($selectedBatch['batch_code']) . '&course_code=' . urlencode($selectedBatch['course_code']))); ?>" class="btn btn-outline btn-sm no-print">+ Add Student to Batch</a>
      <?php endif; ?>
    </div>

    <?php if (empty($students)): ?>
      <div class="empty-state">
        <h3>No Students Assigned Yet</h3>
        <p>No students are currently enrolled in <?php echo e($selectedBatch['batch_code']); ?>.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Student ID</th>
              <th>Student Name</th>
              <th>Guardian</th>
              <th>Contact</th>
              <th>Admission Date</th>
              <th>Status</th>
              <th class="no-print">Profile</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($students as $idx => $s): ?>
              <tr>
                <td><?php echo $idx + 1; ?></td>
                <td><strong><?php echo e($s['student_code']); ?></strong></td>
                <td><?php echo e($s['student_name']); ?></td>
                <td><?php echo e($s['guardian_name']); ?></td>
                <td><?php echo e($s['guardian_contact']); ?></td>
                <td><?php echo e(formatDateDisplay($s['admission_date'])); ?></td>
                <td><span class="badge badge-<?php echo strtolower($s['status']); ?>"><?php echo e($s['status']); ?></span></td>
                <td class="no-print">
                  <a href="<?php echo e(url('modules/students/profile.php?student_code=' . urlencode($s['student_code']))); ?>" class="btn btn-secondary btn-sm">View Profile</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
