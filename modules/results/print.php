<?php
/**
 * ClassMate - Module K: Printable Student Result Sheet & Test Result Sheet
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('results', 'view');

$viewMode = ($_GET['view'] ?? 'student') === 'test' ? 'test' : 'student';
$studentCode = normalizeStudentCode((string) ($_GET['student_code'] ?? ''));
$testCode = strtoupper(trim((string) ($_GET['test_code'] ?? '')));

$student = null;
$testInfo = null;
$rows = [];
$aggregate = calculateStudentAggregate([]);
$testStats = calculateTestResultStats([]);
$loadError = '';

try {
    if ($viewMode === 'student') {
        if ($studentCode === '') {
            $first = $pdo->query("SELECT student_code FROM students ORDER BY id ASC LIMIT 1")->fetchColumn();
            $studentCode = $first ? (string) $first : '';
        }
        if ($studentCode !== '') {
            $sStmt = $pdo->prepare(
                "SELECT s.*, c.course_name, b.batch_name, b.timing, b.room
                 FROM students s
                 LEFT JOIN courses c ON c.course_code = s.course_code
                 LEFT JOIN batches b ON b.batch_code = s.batch_code
                 WHERE s.student_code = ?
                 LIMIT 1"
            );
            $sStmt->execute([$studentCode]);
            $student = $sStmt->fetch();

            if ($student) {
                $mStmt = $pdo->prepare(
                    "SELECT m.*, t.test_name, t.test_date, t.total_marks AS test_total_marks, t.passing_marks
                     FROM marks m
                     LEFT JOIN tests t ON t.test_code = m.test_code
                     WHERE m.student_code = ?
                     ORDER BY t.test_date ASC, m.test_code ASC"
                );
                $mStmt->execute([$studentCode]);
                foreach ($mStmt->fetchAll() as $raw) {
                    $rows[] = enrichResultRow($raw);
                }
                $aggregate = calculateStudentAggregate($rows);
            }
        }
    } else {
        if ($testCode === '') {
            $firstT = $pdo->query("SELECT test_code FROM tests ORDER BY test_date DESC, id DESC LIMIT 1")->fetchColumn();
            $testCode = $firstT ? (string) $firstT : '';
        }
        if ($testCode !== '') {
            $tStmt = $pdo->prepare("SELECT * FROM tests WHERE test_code = ? LIMIT 1");
            $tStmt->execute([$testCode]);
            $testInfo = $tStmt->fetch();

            if ($testInfo) {
                $mStmt = $pdo->prepare(
                    "SELECT m.*, s.student_name, t.total_marks AS test_total_marks
                     FROM marks m
                     LEFT JOIN students s ON s.student_code = m.student_code
                     LEFT JOIN tests t ON t.test_code = m.test_code
                     WHERE m.test_code = ?
                     ORDER BY m.validation_status ASC, m.obtained_marks DESC, m.student_code ASC"
                );
                $mStmt->execute([$testCode]);
                foreach ($mStmt->fetchAll() as $raw) {
                    $rows[] = enrichResultRow($raw);
                }
                $testStats = calculateTestResultStats($rows);
            }
        }
    }
} catch (PDOException $e) {
    error_log('Printable result error: ' . $e->getMessage());
    $loadError = 'Unable to load printable result record.';
}

$pageTitle = ($viewMode === 'student')
    ? ('Printable Result - ' . ($student['student_code'] ?? 'Student'))
    : ('Test Result Sheet - ' . ($testInfo['test_code'] ?? 'Test'));
$activeNav = 'results';
$breadcrumbs = [
    ['label' => 'Results', 'url' => url('modules/results/index.php')],
    'Printable Result Sheet',
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header no-print">
  <div>
    <h1 class="page-title">Official Printable Result Sheet</h1>
    <p class="page-subtitle">Verified ClassMate academic report sheet ready for PDF export or institutional printing.</p>
  </div>
  <div class="header-actions">
    <a href="<?php echo e(url('modules/results/index.php' . ($student ? ('?student_code=' . urlencode($student['student_code'])) : ''))); ?>" class="btn btn-secondary">Back to Results</a>
    <button type="button" class="btn btn-primary" onclick="window.print()">Print Official Result</button>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
require __DIR__ . '/../../includes/flash.php';
?>

<?php if (($viewMode === 'student' && !$student) || ($viewMode === 'test' && !$testInfo)): ?>
  <section class="card">
    <div class="empty-state">
      <h3>Result Sheet Unavailable</h3>
      <p>Requested record could not be found in the database.</p>
      <a href="<?php echo e(url('modules/results/index.php')); ?>" class="btn btn-primary">Return to Result Lookup</a>
    </div>
  </section>
<?php else: ?>
  <section class="card print-sheet">
    <div class="print-sheet-header">
      <div style="display:flex;align-items:center;gap:14px;">
        <img src="<?php echo e(url('assets/img/logo.svg')); ?>" alt="ClassMate Logo" style="height:44px;width:auto;">
        <div>
          <div style="font-size:1.15rem;font-weight:700;color:var(--sidebar);">ClassMate Coaching Institute</div>
          <div style="font-size:0.78rem;color:var(--muted);">Team A &bull; Academic Assessment &amp; Examination Division</div>
        </div>
      </div>
      <div style="text-align:right;">
        <span class="badge badge-teal"><?php echo $viewMode === 'student' ? 'STUDENT MARKSHEET' : 'TEST RESULT SHEET'; ?></span>
        <div style="font-size:0.75rem;color:var(--muted);margin-top:4px;">Generated: <?php echo date('d M Y, h:i A'); ?></div>
      </div>
    </div>

    <?php if ($viewMode === 'student'): ?>
      <div class="form-grid" style="margin:18px 0;padding:14px;background:var(--bg);border-radius:10px;border:1px solid var(--border);">
        <div>
          <div style="font-size:0.78rem;color:var(--muted);">Student Name &amp; ID</div>
          <div style="font-weight:700;font-size:1rem;color:var(--sidebar);">
            <?php echo e($student['student_name']); ?> (<?php echo e($student['student_code']); ?>)
          </div>
          <div style="font-size:0.8rem;color:var(--muted);">Guardian: <?php echo e($student['guardian_name'] . ' (' . $student['guardian_contact'] . ')'); ?></div>
        </div>
        <div>
          <div style="font-size:0.78rem;color:var(--muted);">Academic Enrollment</div>
          <div style="font-weight:600;color:var(--text);">Course: <?php echo e($student['course_name'] ?: ($student['course_code'] ?: '—')); ?></div>
          <div style="font-size:0.8rem;color:var(--muted);">Batch: <?php echo e($student['batch_name'] ? ($student['batch_code'] . ' - ' . $student['batch_name']) : '—'); ?></div>
        </div>
      </div>

      <?php if (empty($rows)): ?>
        <div class="empty-state" style="padding:24px;">No evaluated tests recorded for this student yet.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table>
            <thead>
              <tr>
                <th>#</th>
                <th>Test Code</th>
                <th>Test / Subject Name</th>
                <th>Test Date</th>
                <th>Obtained Marks</th>
                <th>Total Marks</th>
                <th>Percentage</th>
                <th>Grade</th>
                <th>Result</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $idx => $r): ?>
                <tr>
                  <td><?php echo $idx + 1; ?></td>
                  <td><strong><?php echo e($r['test_code']); ?></strong></td>
                  <td><?php echo e($r['test_name']); ?></td>
                  <td><?php echo e(formatDateDisplay($r['test_date'])); ?></td>
                  <td><strong><?php echo $r['obtained_int']; ?></strong></td>
                  <td><?php echo $r['total_int']; ?></td>
                  <td><?php echo $r['percentage'] !== null ? ($r['percentage'] . '%') : '—'; ?></td>
                  <td><strong><?php echo e($r['grade']); ?></strong></td>
                  <td><span class="badge badge-<?php echo strtolower($r['result_label']); ?>"><?php echo e($r['result_label']); ?></span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="print-aggregate-box">
          <div>
            <strong>Grand Total (Valid Tests):</strong> <?php echo $aggregate['sum_obtained'] . ' / ' . $aggregate['sum_total']; ?>
          </div>
          <div>
            <strong>Overall Percentage:</strong> <?php echo $aggregate['overall_pct'] !== null ? ($aggregate['overall_pct'] . '%') : '—'; ?>
          </div>
          <div>
            <strong>Final Grade:</strong> <?php echo e($aggregate['overall_grade']); ?>
          </div>
          <div>
            <strong>Final Status:</strong>
            <span class="badge badge-<?php echo strtolower($aggregate['overall_result']); ?>">
              <?php echo e($aggregate['overall_result']); ?>
            </span>
          </div>
        </div>
      <?php endif; ?>
    <?php else: ?>
      <div class="form-grid" style="margin:18px 0;padding:14px;background:var(--bg);border-radius:10px;border:1px solid var(--border);">
        <div>
          <div style="font-size:0.78rem;color:var(--muted);">Assessment Title</div>
          <div style="font-weight:700;font-size:1rem;color:var(--sidebar);">
            <?php echo e($testInfo['test_code']); ?> &mdash; <?php echo e($testInfo['test_name']); ?>
          </div>
          <div style="font-size:0.8rem;color:var(--muted);"><?php echo e($testInfo['course_name'] . ' | ' . $testInfo['batch_name']); ?></div>
        </div>
        <div>
          <div style="font-size:0.78rem;color:var(--muted);">Examination Summary</div>
          <div style="font-weight:600;">Date: <?php echo e(formatDateDisplay($testInfo['test_date'])); ?> &bull; Max: <?php echo (int) $testInfo['total_marks']; ?> Marks</div>
          <div style="font-size:0.8rem;color:var(--muted);">Evaluated: <?php echo $testStats['total_entries']; ?> &bull; Pass Rate: <?php echo $testStats['pass_rate'] !== null ? ($testStats['pass_rate'] . '%') : '—'; ?></div>
        </div>
      </div>

      <div class="table-responsive">
        <table>
          <thead>
            <tr>
              <th>Rank</th>
              <th>Student ID</th>
              <th>Student Name</th>
              <th>Obtained / Total</th>
              <th>Percentage</th>
              <th>Grade</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php $rk = 1; ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td><?php echo $r['effective_validation'] === 'Valid' ? ('#' . $rk++) : '—'; ?></td>
                <td><strong><?php echo e($r['student_code']); ?></strong></td>
                <td><?php echo e($r['student_name'] ?: '—'); ?></td>
                <td><strong><?php echo $r['obtained_int'] . ' / ' . $r['total_int']; ?></strong></td>
                <td><?php echo $r['percentage'] !== null ? ($r['percentage'] . '%') : '—'; ?></td>
                <td><strong><?php echo e($r['grade']); ?></strong></td>
                <td><span class="badge badge-<?php echo strtolower($r['result_label']); ?>"><?php echo e($r['result_label']); ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <div style="margin-top:16px;font-size:0.76rem;color:var(--muted);border-top:1px dashed var(--border);padding-top:10px;">
      <strong>Approved Grading Scale:</strong> Grade A (&ge; 75%, Pass) &bull; Grade B (60% &ndash; 74.9%, Pass) &bull; Grade C (40% &ndash; 59.9%, Pass) &bull; Grade F (&lt; 40%, Fail) &bull; Flagged (Invalid entry).
    </div>

    <div class="print-signatures">
      <div><div class="sig-line">Exam Coordinator</div></div>
      <div><div class="sig-line">Head of Academic Department</div></div>
      <div><div class="sig-line">Guardian Signature</div></div>
    </div>
  </section>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
