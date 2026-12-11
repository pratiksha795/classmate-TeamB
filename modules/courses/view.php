<?php
/**
 * ClassMate - Module B: Course Details View
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('courses', 'view');

$code = strtoupper(trim((string) ($_GET['code'] ?? '')));
if ($code === '') {
    setFlash('error', 'No Course Code specified.');
    redirectTo('modules/courses/index.php');
}

$stmt = $pdo->prepare("SELECT * FROM courses WHERE course_code = ? LIMIT 1");
$stmt->execute([$code]);
$course = $stmt->fetch();

if (!$course) {
    setFlash('error', "Course \"{$code}\" was not found.");
    redirectTo('modules/courses/index.php');
}

$bStmt = $pdo->prepare(
    "SELECT b.*,
            (SELECT COUNT(*) FROM students s WHERE s.batch_code = b.batch_code AND s.status = 'Active') AS active_students
     FROM batches b
     WHERE b.course_code = ?
     ORDER BY b.batch_code ASC"
);
$bStmt->execute([$code]);
$batches = $bStmt->fetchAll();

$sStmt = $pdo->prepare(
    "SELECT s.student_code, s.student_name, s.guardian_contact, s.batch_code, s.admission_date, s.status, b.batch_name
     FROM students s
     LEFT JOIN batches b ON b.batch_code = s.batch_code
     WHERE s.course_code = ?
     ORDER BY s.student_code ASC"
);
$sStmt->execute([$code]);
$students = $sStmt->fetchAll();

$pageTitle = 'Course Details - ' . $course['course_code'];
$activeNav = 'courses';
$breadcrumbs = [
    ['label' => 'Courses', 'url' => url('modules/courses/index.php')],
    $course['course_code'],
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?php echo e($course['course_code']); ?> &mdash; <?php echo e($course['course_name']); ?></h1>
    <p class="page-subtitle">Course syllabus summary, associated batches, and enrolled students.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/courses/index.php')); ?>" class="btn btn-secondary">All Courses</a>
    <?php if (canAccess('courses', 'manage')): ?>
      <a href="<?php echo e(url('modules/courses/form.php?code=' . urlencode($course['course_code']))); ?>" class="btn btn-primary">Edit Course</a>
    <?php endif; ?>
  </div>
</div>

<section class="card">
  <div class="card-header-flex">
    <h2 class="card-title">Course Information</h2>
    <span class="badge badge-<?php echo strtolower($course['status']); ?>"><?php echo e($course['status']); ?></span>
  </div>
  <div class="detail-list">
    <div class="detail-label">Course Code</div>
    <div class="detail-value"><strong><?php echo e($course['course_code']); ?></strong></div>

    <div class="detail-label">Course Name</div>
    <div class="detail-value"><?php echo e($course['course_name']); ?></div>

    <div class="detail-label">Duration</div>
    <div class="detail-value"><?php echo e($course['duration']); ?></div>

    <div class="detail-label">Course Fees</div>
    <div class="detail-value"><strong><?php echo e(formatCurrency($course['fees'])); ?></strong></div>

    <div class="detail-label">Description</div>
    <div class="detail-value"><?php echo !empty($course['description']) ? e($course['description']) : 'No description provided yet.'; ?></div>
  </div>
</section>

<div class="dashboard-grid-2">
  <section class="card">
    <div class="card-header-flex">
      <h2 class="card-title">Associated Batches (<?php echo count($batches); ?>)</h2>
      <?php if (canAccess('batches', 'manage')): ?>
        <a href="<?php echo e(url('modules/batches/form.php?course_code=' . urlencode($course['course_code']))); ?>" class="btn btn-outline btn-sm">+ Add Batch</a>
      <?php endif; ?>
    </div>
    <?php if (empty($batches)): ?>
      <div class="empty-state" style="padding:20px;">No batches created for this course yet.</div>
    <?php else: ?>
      <div class="table-responsive">
        <table>
          <thead><tr><th>Batch</th><th>Timing</th><th>Room</th><th>Enrolled</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($batches as $b): ?>
              <tr>
                <td><a href="<?php echo e(url('modules/batches/students.php?batch_code=' . urlencode($b['batch_code']))); ?>" style="font-weight:600;text-decoration:none;"><?php echo e($b['batch_code'] . ' - ' . $b['batch_name']); ?></a></td>
                <td><?php echo e($b['timing']); ?></td>
                <td><?php echo e($b['room']); ?></td>
                <td><?php echo (int) $b['active_students'] . ' / ' . (int) $b['capacity']; ?></td>
                <td><span class="badge badge-<?php echo strtolower($b['status']); ?>"><?php echo e($b['status']); ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-header-flex">
      <h2 class="card-title">Enrolled Students (<?php echo count($students); ?>)</h2>
    </div>
    <?php if (empty($students)): ?>
      <div class="empty-state" style="padding:20px;">No students enrolled in this course yet.</div>
    <?php else: ?>
      <div class="table-responsive">
        <table>
          <thead><tr><th>Student ID</th><th>Name</th><th>Batch</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($students as $st): ?>
              <tr>
                <td><a href="<?php echo e(url('modules/students/profile.php?student_code=' . urlencode($st['student_code']))); ?>" style="font-weight:600;text-decoration:none;"><?php echo e($st['student_code']); ?></a></td>
                <td><?php echo e($st['student_name']); ?></td>
                <td><?php echo e($st['batch_code'] ? ($st['batch_code'] . ' - ' . ($st['batch_name'] ?? '')) : 'Not Assigned'); ?></td>
                <td><span class="badge badge-<?php echo strtolower($st['status']); ?>"><?php echo e($st['status']); ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
