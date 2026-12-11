<?php
/**
 * ClassMate - Module D & E: Inquiry Details & Follow-up Timeline
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('inquiries', 'view');

$code = strtoupper(trim((string) ($_GET['code'] ?? '')));
if ($code === '') {
    setFlash('error', 'No Inquiry ID provided.');
    redirectTo('modules/inquiries/index.php');
}

$stmt = $pdo->prepare("SELECT * FROM inquiries WHERE inquiry_code = ? LIMIT 1");
$stmt->execute([$code]);
$inquiry = $stmt->fetch();
if (!$inquiry) {
    setFlash('error', "Inquiry \"{$code}\" was not found.");
    redirectTo('modules/inquiries/index.php');
}

$fStmt = $pdo->prepare("SELECT * FROM inquiry_followups WHERE inquiry_code = ? ORDER BY created_at DESC, id DESC");
$fStmt->execute([$code]);
$followups = $fStmt->fetchAll();

$stuStmt = $pdo->prepare("SELECT student_code, student_name, admission_date FROM students WHERE inquiry_code = ? LIMIT 1");
$stuStmt->execute([$code]);
$convertedStudent = $stuStmt->fetch();

$canManage = canAccess('inquiries', 'manage');
$pageTitle = 'Inquiry ' . $inquiry['inquiry_code'];
$activeNav = 'inquiries';
$breadcrumbs = [
    ['label' => 'Inquiries', 'url' => url('modules/inquiries/index.php')],
    $inquiry['inquiry_code'],
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?php echo e($inquiry['inquiry_code']); ?> &mdash; <?php echo e($inquiry['prospect_name']); ?></h1>
    <p class="page-subtitle">Detailed inquiry dossier, parent contact, follow-up history, and conversion status.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/inquiries/index.php')); ?>" class="btn btn-secondary">Back to List</a>
    <?php if ($canManage): ?>
      <a href="<?php echo e(url('modules/inquiries/form.php?code=' . urlencode($inquiry['inquiry_code']))); ?>" class="btn btn-outline">Edit Inquiry</a>
      <a href="<?php echo e(url('modules/followups/add.php?inquiry_code=' . urlencode($inquiry['inquiry_code']))); ?>" class="btn btn-secondary">+ Add Follow-up</a>
      <?php if ($inquiry['inquiry_status'] !== 'Converted' && !$convertedStudent): ?>
        <a href="<?php echo e(url('modules/admissions/index.php?inquiry_code=' . urlencode($inquiry['inquiry_code']))); ?>" class="btn btn-primary">Convert to Admission</a>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../../includes/flash.php'; ?>

<?php if ($convertedStudent): ?>
  <div class="alert alert-success">
    <strong>Converted to Student:</strong> <?php echo e($convertedStudent['student_name']); ?> (ID: <a href="<?php echo e(url('modules/students/profile.php?student_code=' . urlencode($convertedStudent['student_code']))); ?>" style="font-weight:700;"><?php echo e($convertedStudent['student_code']); ?></a>) admitted on <?php echo e(formatDateDisplay($convertedStudent['admission_date'])); ?>.
  </div>
<?php endif; ?>

<div class="dashboard-grid-2">
  <section class="card">
    <div class="card-header-flex">
      <h2 class="card-title">Prospect &amp; Course Details</h2>
      <span class="badge badge-<?php echo strtolower($inquiry['inquiry_status']); ?>"><?php echo e($inquiry['inquiry_status']); ?></span>
    </div>
    <div class="detail-list">
      <div class="detail-label">Inquiry ID</div>
      <div class="detail-value"><strong><?php echo e($inquiry['inquiry_code']); ?></strong></div>
      <div class="detail-label">Prospect Name</div>
      <div class="detail-value"><?php echo e($inquiry['prospect_name']); ?></div>
      <div class="detail-label">Parent / Guardian</div>
      <div class="detail-value"><?php echo e($inquiry['parent_contact']); ?></div>
      <div class="detail-label">Mobile Number</div>
      <div class="detail-value"><strong><?php echo e($inquiry['mobile_number']); ?></strong></div>
      <div class="detail-label">Email</div>
      <div class="detail-value"><?php echo e($inquiry['email'] ?: '—'); ?></div>
      <div class="detail-label">Interested Course</div>
      <div class="detail-value"><?php echo e($inquiry['interested_course']); ?></div>
      <div class="detail-label">Inquiry Source</div>
      <div class="detail-value"><?php echo e($inquiry['inquiry_source']); ?></div>
      <div class="detail-label">Inquiry Date</div>
      <div class="detail-value"><?php echo e(formatDateDisplay($inquiry['inquiry_date'])); ?></div>
      <div class="detail-label">Next Follow-up Date</div>
      <div class="detail-value"><?php echo e(formatDateDisplay($inquiry['followup_date'])); ?></div>
      <div class="detail-label">Remarks</div>
      <div class="detail-value"><?php echo e($inquiry['remarks'] ?: '—'); ?></div>
    </div>
  </section>

  <section class="card">
    <div class="card-header-flex">
      <h2 class="card-title">Inquiry-wise Follow-up History (<?php echo count($followups); ?>)</h2>
      <?php if ($canManage): ?>
        <a href="<?php echo e(url('modules/followups/add.php?inquiry_code=' . urlencode($inquiry['inquiry_code']))); ?>" class="btn btn-primary btn-sm">+ Log Follow-up</a>
      <?php endif; ?>
    </div>

    <?php if (empty($followups)): ?>
      <div class="empty-state" style="padding:24px;">
        <h3>No Follow-ups Logged</h3>
        <p>Record the first call or counseling interaction for this inquiry.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table>
          <thead><tr><th>Logged On</th><th>Notes</th><th>Next Date</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($followups as $f): ?>
              <tr>
                <td><?php echo e(formatDateTimeDisplay($f['created_at'])); ?></td>
                <td><?php echo e($f['followup_note']); ?></td>
                <td><?php echo e(formatDateDisplay($f['next_followup_date'])); ?></td>
                <td><span class="badge badge-<?php echo strtolower($f['followup_status']); ?>"><?php echo e($f['followup_status']); ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
