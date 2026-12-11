<?php
/**
 * ClassMate - Module F: Printable Admission Confirmation Receipt
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('admissions', 'view');

$studentCode = normalizeStudentCode((string) ($_GET['student_code'] ?? ''));
if ($studentCode === '') {
    setFlash('error', 'No Student ID provided for confirmation.');
    redirectTo('modules/admissions/index.php');
}

$stmt = $pdo->prepare(
    "SELECT s.*, c.course_name, c.duration, c.fees, b.batch_name, b.timing, b.room
     FROM students s
     LEFT JOIN courses c ON c.course_code = s.course_code
     LEFT JOIN batches b ON b.batch_code = s.batch_code
     WHERE s.student_code = ?
     LIMIT 1"
);
$stmt->execute([$studentCode]);
$student = $stmt->fetch();

if (!$student) {
    setFlash('error', "Student \"{$studentCode}\" not found.");
    redirectTo('modules/admissions/index.php');
}

$pageTitle = 'Admission Confirmation - ' . $student['student_code'];
$activeNav = 'admissions';
$breadcrumbs = [
    ['label' => 'Admission Desk', 'url' => url('modules/admissions/index.php')],
    'Confirmation ' . $student['student_code'],
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header no-print">
  <div>
    <h1 class="page-title">Admission Confirmation Receipt</h1>
    <p class="page-subtitle">Official enrollment slip for Student ID <strong><?php echo e($student['student_code']); ?></strong>.</p>
  </div>
  <div class="header-actions">
    <a href="<?php echo e(url('modules/admissions/index.php')); ?>" class="btn btn-secondary">New Admission</a>
    <a href="<?php echo e(url('modules/students/profile.php?student_code=' . urlencode($student['student_code']))); ?>" class="btn btn-outline">View Profile &amp; ID Card</a>
    <button type="button" class="btn btn-primary" onclick="window.print()">Print Confirmation Slip</button>
  </div>
</div>

<?php require __DIR__ . '/../../includes/flash.php'; ?>

<section class="card" style="max-width:860px;border:2px solid var(--sidebar);">
  <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:2px solid var(--primary);padding-bottom:16px;margin-bottom:20px;flex-wrap:wrap;gap:12px;">
    <img src="<?php echo e(url('assets/img/logo.svg')); ?>" alt="ClassMate Logo" style="height:46px;">
    <div style="text-align:right;">
      <div style="font-size:1.1rem;font-weight:700;color:var(--sidebar);">ADMISSION CONFIRMATION</div>
      <div style="font-size:0.82rem;color:var(--muted);">Student ID: <strong><?php echo e($student['student_code']); ?></strong> &bull; Date: <?php echo e(formatDateDisplay($student['admission_date'])); ?></div>
    </div>
  </div>

  <div class="dashboard-grid-2">
    <div class="detail-list">
      <div class="detail-label">Student Code</div><div class="detail-value"><strong><?php echo e($student['student_code']); ?></strong></div>
      <div class="detail-label">Student Name</div><div class="detail-value"><strong><?php echo e($student['student_name']); ?></strong></div>
      <div class="detail-label">Date of Birth</div><div class="detail-value"><?php echo e(formatDateDisplay($student['dob'])); ?></div>
      <div class="detail-label">Guardian Name</div><div class="detail-value"><?php echo e($student['guardian_name'] . ' (' . ($student['guardian_relationship'] ?: 'Father') . ')'); ?></div>
      <div class="detail-label">Guardian Contact</div><div class="detail-value"><?php echo e($student['guardian_contact']); ?></div>
      <div class="detail-label">Address</div><div class="detail-value"><?php echo e($student['address'] ?: '—'); ?></div>
    </div>

    <div class="detail-list">
      <div class="detail-label">Course Enrolled</div><div class="detail-value"><strong><?php echo e($student['course_code'] . ($student['course_name'] ? (' - ' . $student['course_name']) : '')); ?></strong></div>
      <div class="detail-label">Duration</div><div class="detail-value"><?php echo e($student['duration'] ?: '—'); ?></div>
      <div class="detail-label">Course Fees</div><div class="detail-value"><strong><?php echo isset($student['fees']) ? e(formatCurrency($student['fees'])) : '—'; ?></strong></div>
      <div class="detail-label">Assigned Batch</div><div class="detail-value"><?php echo e($student['batch_code'] ? ($student['batch_code'] . ' - ' . ($student['batch_name'] ?? '')) : 'Not Assigned Yet'); ?></div>
      <div class="detail-label">Timing / Room</div><div class="detail-value"><?php echo e(($student['timing'] ?: '—') . ($student['room'] ? ' (' . $student['room'] . ')' : '')); ?></div>
      <div class="detail-label">Source Inquiry</div><div class="detail-value"><?php echo e($student['inquiry_code'] ?: 'Direct Walk-in / Admission'); ?></div>
    </div>
  </div>

  <div style="display:flex;justify-content:space-between;gap:20px;margin-top:40px;padding-top:14px;border-top:1px dashed var(--border);font-size:0.82rem;color:var(--muted);">
    <div>Parent / Student Signature</div>
    <div>Academic Coordinator</div>
    <div>Authorized Stamp</div>
  </div>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
