<?php
/**
 * ClassMate - Module G: Student Profile, Completeness, Printable ID Card & Marks History
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('students', 'view');

$requestedCode = normalizeStudentCode((string) ($_GET['student_code'] ?? $_GET['code'] ?? ''));
$allStudents = [];
$student = null;
$marksHistory = [];
$assignedFaculty = [];
$loadError = '';

try {
    $allStudents = $pdo->query("SELECT student_code, student_name FROM students ORDER BY id DESC")->fetchAll();
    if ($requestedCode === '' && !empty($allStudents)) {
        $requestedCode = $allStudents[0]['student_code'];
    }

    if ($requestedCode !== '') {
        $stmt = $pdo->prepare(
            "SELECT s.*, c.course_name, c.duration, c.fees,
                    b.batch_name, b.timing, b.start_time, b.end_time, b.room
             FROM students s
             LEFT JOIN courses c ON c.course_code = s.course_code
             LEFT JOIN batches b ON b.batch_code = s.batch_code
             WHERE s.student_code = ?
             LIMIT 1"
        );
        $stmt->execute([$requestedCode]);
        $student = $stmt->fetch();

        if ($student) {
            if (!empty($student['batch_code'])) {
                $fStmt = $pdo->prepare(
                    "SELECT t.teacher_code, t.teacher_name, t.subject, tba.role_type
                     FROM teacher_batch_assignments tba
                     INNER JOIN teachers t ON t.teacher_code = tba.teacher_code
                     WHERE tba.batch_code = ? AND tba.status = 'Active'
                     ORDER BY tba.role_type ASC, t.teacher_name ASC"
                );
                $fStmt->execute([$student['batch_code']]);
                $assignedFaculty = $fStmt->fetchAll();
            }

            $mStmt = $pdo->prepare(
                "SELECT m.*, t.test_name, t.test_date, t.total_marks AS test_total_marks
                 FROM marks m
                 LEFT JOIN tests t ON t.test_code = m.test_code
                 WHERE m.student_code = ?
                 ORDER BY t.test_date DESC, m.updated_at DESC"
            );
            $mStmt->execute([$student['student_code']]);
            foreach ($mStmt->fetchAll() as $rawRow) {
                $marksHistory[] = enrichResultRow($rawRow);
            }
        }
    }
} catch (PDOException $e) {
    error_log('Student profile load error: ' . $e->getMessage());
    $loadError = 'Unable to load student profile right now.';
}

$aggregate = calculateStudentAggregate($marksHistory);

$completenessPct = 0;
$missingFields = [];
if ($student) {
    $checks = [
        'Student ID'      => !empty($student['student_code']),
        'Student Name'    => !empty($student['student_name']),
        'Guardian Name'   => !empty($student['guardian_name']),
        'Guardian Phone'  => !empty($student['guardian_contact']),
        'Course'          => !empty($student['course_code']),
        'Admission Date'  => !empty($student['admission_date']),
        'Batch'           => !empty($student['batch_code']),
        'Date of Birth'   => !empty($student['dob']),
        'Address'         => trim((string) ($student['address'] ?? '')) !== '',
        'Email'           => trim((string) ($student['email'] ?? '')) !== '',
    ];
    $filled = 0;
    foreach ($checks as $lbl => $ok) {
        if ($ok) {
            $filled++;
        } else {
            $missingFields[] = $lbl;
        }
    }
    $completenessPct = (int) round(($filled / count($checks)) * 100);
}

$canManage = canAccess('students', 'manage');
$pageTitle = $student ? ('Profile: ' . $student['student_code']) : 'Student Profile';
$activeNav = 'student_profile';
$breadcrumbs = [
    ['label' => 'Students', 'url' => url('modules/students/index.php')],
    $student ? $student['student_code'] : 'Student Profile',
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header no-print">
  <div>
    <h1 class="page-title">Student Profile &amp; Official ID Card</h1>
    <p class="page-subtitle">Review demographic records, guardian contact, batch allotment, test performance, and printable ClassMate Student ID card.</p>
  </div>
  <div class="header-actions">
    <a href="<?php echo e(url('modules/students/index.php')); ?>" class="btn btn-secondary">All Students</a>
    <?php if ($student): ?>
      <button type="button" class="btn btn-outline" onclick="printProfileMode('id')">Print ID Card</button>
      <button type="button" class="btn btn-primary" onclick="printProfileMode('full')">Print Full Profile</button>
      <?php if ($canManage): ?>
        <a href="<?php echo e(url('modules/students/form.php?student_code=' . urlencode($student['student_code']))); ?>" class="btn btn-primary">Edit Profile</a>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
require __DIR__ . '/../../includes/flash.php';
?>

<section class="card no-print">
  <form method="GET" action="<?php echo e(url('modules/students/profile.php')); ?>" class="filter-bar">
    <div class="filter-item" style="flex:2;">
      <label for="student_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Select Student</label>
      <select id="student_code" name="student_code" onchange="this.form.submit()">
        <?php if (empty($allStudents)): ?>
          <option value="">-- No Students Registered --</option>
        <?php else: ?>
          <?php foreach ($allStudents as $st): ?>
            <option value="<?php echo e($st['student_code']); ?>" <?php echo ($student && $student['student_code'] === $st['student_code']) ? 'selected' : ''; ?>>
              <?php echo e($st['student_code'] . ' - ' . $st['student_name']); ?>
            </option>
          <?php endforeach; ?>
        <?php endif; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-primary">Load Profile</button>
  </form>
</section>

<?php if (!$student): ?>
  <section class="card">
    <div class="empty-state">
      <h3>Student Profile Not Found</h3>
      <p>The selected Student ID does not exist or no students have been registered yet.</p>
      <?php if ($canManage): ?>
        <a href="<?php echo e(url('modules/students/form.php')); ?>" class="btn btn-primary">+ Register First Student</a>
      <?php endif; ?>
    </div>
  </section>
<?php else: ?>
  <?php $age = calculateStudentAge($student['dob']); ?>
  <div class="dashboard-grid-2">
    <section class="card profile-main-card">
      <div class="card-header-flex">
        <div style="display:flex;align-items:center;gap:12px;">
          <div class="user-avatar" style="width:46px;height:46px;font-size:1rem;">
            <?php echo e(getInitials($student['student_name'])); ?>
          </div>
          <div>
            <h2 class="card-title" style="margin-bottom:2px;"><?php echo e($student['student_name']); ?></h2>
            <div style="font-size:0.8rem;color:var(--muted);">Official Student ID: <strong><?php echo e($student['student_code']); ?></strong></div>
          </div>
        </div>
        <span class="badge badge-<?php echo strtolower($student['status']); ?>"><?php echo e($student['status']); ?></span>
      </div>

      <div class="detail-list">
        <div class="detail-label">Course</div>
        <div class="detail-value"><strong><?php echo e(($student['course_code'] ? $student['course_code'] . ' - ' : '') . ($student['course_name'] ?: 'Not Assigned')); ?></strong></div>

        <div class="detail-label">Batch &amp; Room</div>
        <div class="detail-value">
          <?php if (!empty($student['batch_code'])): ?>
            <?php echo e($student['batch_code'] . ' - ' . ($student['batch_name'] ?? '')); ?>
            (<?php echo e(formatTimeRange($student['start_time'], $student['end_time'], $student['timing'])); ?> | <?php echo e($student['room'] ?: '—'); ?>)
          <?php else: ?>
            Not Assigned
          <?php endif; ?>
        </div>

        <div class="detail-label">Faculty</div>
        <div class="detail-value">
          <?php echo empty($assignedFaculty) ? 'Not Assigned' : e(implode(', ', array_map(static fn ($f) => $f['teacher_name'] . ' (' . $f['role_type'] . ')', $assignedFaculty))); ?>
        </div>

        <div class="detail-label">Admission Date</div>
        <div class="detail-value"><?php echo e(formatDateDisplay($student['admission_date'])); ?></div>

        <div class="detail-label">Source Inquiry</div>
        <div class="detail-value"><?php echo !empty($student['inquiry_code']) ? '<span class="badge badge-converted">' . e($student['inquiry_code']) . '</span>' : 'Direct Registration'; ?></div>

        <div class="detail-label">Date of Birth</div>
        <div class="detail-value"><?php echo e(formatDateDisplay($student['dob'])); ?><?php echo $age !== null ? (' (' . $age . ' yrs)') : ''; ?></div>

        <div class="detail-label">Email</div>
        <div class="detail-value"><?php echo e($student['email'] ?: '—'); ?></div>

        <div class="detail-label">Guardian</div>
        <div class="detail-value"><strong><?php echo e($student['guardian_name']); ?></strong> (<?php echo e($student['guardian_relationship'] ?: 'Parent'); ?>) &mdash; <?php echo e($student['guardian_contact']); ?></div>

        <div class="detail-label">Address</div>
        <div class="detail-value"><?php echo e($student['address'] ?: 'Not Provided'); ?></div>
      </div>

      <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--border);">
        <div style="display:flex;justify-content:space-between;font-size:0.8rem;font-weight:600;margin-bottom:5px;">
          <span>Profile Completeness</span>
          <span><?php echo $completenessPct; ?>%</span>
        </div>
        <div class="progress-track"><div class="progress-fill" style="width:<?php echo $completenessPct; ?>%;"></div></div>
        <?php if (!empty($missingFields)): ?>
          <div style="font-size:0.75rem;color:var(--muted);margin-top:5px;">Optional/Missing: <?php echo e(implode(', ', $missingFields)); ?></div>
        <?php endif; ?>
      </div>
    </section>

    <section class="card id-card-wrapper">
      <div class="card-header-flex no-print">
        <h2 class="card-title">Printable ClassMate Student ID Card</h2>
        <span class="badge badge-teal">Official Format</span>
      </div>

      <div class="student-id-card" id="printableIdCard">
        <div class="id-card-header">
          <img src="<?php echo e(url('assets/img/logo-white.svg')); ?>" alt="ClassMate" style="height:28px;width:auto;">
          <span class="id-card-tag">STUDENT ID</span>
        </div>
        <div class="id-card-body">
          <div class="id-avatar-badge"><?php echo e(getInitials($student['student_name'])); ?></div>
          <div class="id-card-meta">
            <div class="id-stu-code"><?php echo e($student['student_code']); ?></div>
            <div class="id-stu-name"><?php echo e($student['student_name']); ?></div>
            <div class="id-row"><strong>Course:</strong> <?php echo e($student['course_name'] ?: '—'); ?></div>
            <div class="id-row"><strong>Batch:</strong> <?php echo e($student['batch_name'] ? ($student['batch_code'] . ' • ' . $student['batch_name']) : 'Unassigned'); ?></div>
            <div class="id-row"><strong>Guardian:</strong> <?php echo e($student['guardian_name'] . ' (' . $student['guardian_contact'] . ')'); ?></div>
          </div>
        </div>
        <div class="id-card-footer">
          <span>Admitted: <?php echo e(formatDateDisplay($student['admission_date'])); ?></span>
          <span>Status: <?php echo e($student['status']); ?></span>
        </div>
      </div>

      <div style="margin-top:16px;" class="no-print">
        <div class="btn-row">
          <a href="<?php echo e(url('modules/admissions/confirmation.php?student_code=' . urlencode($student['student_code']))); ?>" class="btn btn-secondary btn-sm">Admission Slip</a>
          <a href="<?php echo e(url('modules/results/print.php?view=student&student_code=' . urlencode($student['student_code']))); ?>" class="btn btn-outline btn-sm">Printable Marksheet</a>
        </div>
      </div>
    </section>
  </div>

  <section class="card profile-marks-section">
    <div class="card-header-flex">
      <h2 class="card-title">Academic Test &amp; Marks History</h2>
      <div class="btn-row">
        <?php if ($aggregate['overall_pct'] !== null): ?>
          <span class="badge badge-<?php echo strtolower($aggregate['overall_result']); ?>">
            Aggregate: <?php echo $aggregate['sum_obtained'] . '/' . $aggregate['sum_total']; ?> (<?php echo $aggregate['overall_pct']; ?>% &bull; Grade <?php echo e($aggregate['overall_grade']); ?>)
          </span>
        <?php endif; ?>
        <a href="<?php echo e(url('modules/results/index.php?student_code=' . urlencode($student['student_code']))); ?>" class="btn btn-outline btn-sm no-print">Open Full Result Page</a>
      </div>
    </div>

    <?php if (empty($marksHistory)): ?>
      <div class="empty-state" style="padding:24px;">
        <h3>No Assessment Marks Recorded Yet</h3>
        <p>Tests evaluated for this student will appear here automatically.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table>
          <thead>
            <tr>
              <th>Test Code</th>
              <th>Test Name</th>
              <th>Test Date</th>
              <th>Obtained / Total</th>
              <th>Percentage</th>
              <th>Grade</th>
              <th>Result</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($marksHistory as $mr): ?>
              <tr>
                <td><strong><?php echo e($mr['test_code']); ?></strong></td>
                <td><?php echo e($mr['test_name'] ?: $mr['test_code']); ?></td>
                <td><?php echo e(formatDateDisplay($mr['test_date'])); ?></td>
                <td><strong><?php echo $mr['obtained_int'] . ' / ' . $mr['total_int']; ?></strong></td>
                <td><?php echo $mr['percentage'] !== null ? ($mr['percentage'] . '%') : '—'; ?></td>
                <td><strong><?php echo e($mr['grade']); ?></strong></td>
                <td><span class="badge badge-<?php echo strtolower($mr['result_label']); ?>"><?php echo e($mr['result_label']); ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <script>
  function printProfileMode(mode) {
    if (mode === 'id') {
      document.body.classList.add('print-id-only');
    } else {
      document.body.classList.remove('print-id-only');
    }
    window.print();
    setTimeout(function () {
      document.body.classList.remove('print-id-only');
    }, 500);
  }
  </script>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
