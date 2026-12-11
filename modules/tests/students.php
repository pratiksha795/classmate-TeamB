<?php
/**
 * ClassMate - Module I: Test-wise Student Information & Grading Status
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('tests', 'view');

$allTests = [];
$selectedTestCode = strtoupper(trim((string) ($_GET['test_code'] ?? '')));
$selectedTest = null;
$roster = [];
$loadError = '';

try {
    $allTests = $pdo->query("SELECT * FROM tests ORDER BY test_date DESC, id DESC")->fetchAll();
    if ($selectedTestCode === '' && !empty($allTests)) {
        $selectedTestCode = $allTests[0]['test_code'];
    }
    foreach ($allTests as $t) {
        if ($t['test_code'] === $selectedTestCode) {
            $selectedTest = $t;
            break;
        }
    }

    if ($selectedTest) {
        // Pull students in the test's batch OR anyone who already has marks on this test
        $stmt = $pdo->prepare(
            "SELECT s.student_code, s.student_name, s.guardian_contact, s.batch_code, s.status AS student_status,
                    m.id AS mark_id, m.obtained_marks, m.total_marks, m.validation_status, m.remarks
             FROM students s
             LEFT JOIN marks m ON m.student_code = s.student_code AND m.test_code = ?
             WHERE s.batch_code = ?
                OR m.id IS NOT NULL
             ORDER BY s.student_code ASC"
        );
        $stmt->execute([$selectedTest['test_code'], $selectedTest['batch_code'] ?? '']);
        foreach ($stmt->fetchAll() as $row) {
            if ($row['mark_id'] !== null) {
                $row['test_total_marks'] = $selectedTest['total_marks'];
                $row = enrichResultRow($row);
                $row['graded'] = true;
            } else {
                $row['graded'] = false;
            }
            $roster[] = $row;
        }
    }
} catch (PDOException $e) {
    error_log('Test students roster error: ' . $e->getMessage());
    $loadError = 'Unable to load test student roster.';
}

$gradedCount = count(array_filter($roster, static fn ($r) => !empty($r['graded'])));
$pendingCount = count($roster) - $gradedCount;
$canManageMarks = canAccess('marks', 'manage');

$pageTitle = 'Test-wise Student Information';
$activeNav = 'tests';
$breadcrumbs = [
    ['label' => 'Tests', 'url' => url('modules/tests/index.php')],
    'Test-wise Students',
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Test-wise Student Roster</h1>
    <p class="page-subtitle">View eligible batch students for any scheduled test, check evaluation coverage, and open marks or result sheets.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/tests/index.php')); ?>" class="btn btn-secondary">All Tests</a>
    <?php if ($selectedTest && $canManageMarks): ?>
      <a href="<?php echo e(url('modules/marks/bulk.php?test_code=' . urlencode($selectedTest['test_code']))); ?>" class="btn btn-primary">Bulk Enter Marks</a>
    <?php endif; ?>
    <?php if ($selectedTest): ?>
      <a href="<?php echo e(url('modules/results/print.php?view=test&test_code=' . urlencode($selectedTest['test_code']))); ?>" class="btn btn-outline">Print Result Sheet</a>
    <?php endif; ?>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
require __DIR__ . '/../../includes/flash.php';
?>

<section class="card no-print">
  <form method="GET" action="<?php echo e(url('modules/tests/students.php')); ?>" class="filter-bar">
    <div class="filter-item" style="flex:2;">
      <label for="test_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Select Test</label>
      <select id="test_code" name="test_code" onchange="this.form.submit()">
        <?php if (empty($allTests)): ?>
          <option value="">-- No Tests Created --</option>
        <?php else: ?>
          <?php foreach ($allTests as $t): ?>
            <option value="<?php echo e($t['test_code']); ?>" <?php echo ($selectedTest && $selectedTest['test_code'] === $t['test_code']) ? 'selected' : ''; ?>>
              <?php echo e($t['test_code'] . ' - ' . $t['test_name'] . ' (' . $t['batch_name'] . ' | ' . formatDateDisplay($t['test_date']) . ')'); ?>
            </option>
          <?php endforeach; ?>
        <?php endif; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-primary">Load Test Roster</button>
  </form>
</section>

<?php if ($selectedTest): ?>
  <section class="kpi-grid">
    <div class="kpi-card"><div><div class="kpi-label">Test</div><div class="kpi-value" style="font-size:1.15rem;"><?php echo e($selectedTest['test_code'] . ' • ' . $selectedTest['test_name']); ?></div><div class="kpi-meta"><?php echo e($selectedTest['course_name']); ?></div></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Batch &amp; Schedule</div><div class="kpi-value" style="font-size:1.15rem;"><?php echo e($selectedTest['batch_name']); ?></div><div class="kpi-meta"><?php echo e(formatDateDisplay($selectedTest['test_date']) . ' • ' . $selectedTest['duration_minutes'] . ' mins'); ?></div></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Max / Pass Marks</div><div class="kpi-value" style="font-size:1.35rem;"><?php echo (int) $selectedTest['total_marks']; ?> <small style="font-size:0.8rem;color:var(--muted);">(Pass <?php echo (int) $selectedTest['passing_marks']; ?>)</small></div></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Evaluation Coverage</div><div class="kpi-value" style="font-size:1.35rem;color:var(--primary-dark);"><?php echo $gradedCount . ' / ' . count($roster); ?></div><div class="kpi-meta"><?php echo $pendingCount; ?> pending entry</div></div></div>
  </section>

  <section class="card">
    <h2 class="card-title">Test Student Roster (<?php echo count($roster); ?>)</h2>

    <?php if (empty($roster)): ?>
      <div class="empty-state">
        <h3>No Students Found for Batch</h3>
        <p>No active students are currently allotted to <?php echo e($selectedTest['batch_name']); ?>.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table>
          <thead>
            <tr>
              <th>Student ID</th>
              <th>Student Name</th>
              <th>Guardian Contact</th>
              <th>Evaluation Status</th>
              <th>Marks</th>
              <th>Percentage &amp; Grade</th>
              <th class="no-print">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($roster as $r): ?>
              <tr>
                <td><strong><?php echo e($r['student_code']); ?></strong></td>
                <td>
                  <a href="<?php echo e(url('modules/students/profile.php?student_code=' . urlencode($r['student_code']))); ?>" style="font-weight:600;text-decoration:none;"><?php echo e($r['student_name']); ?></a>
                </td>
                <td><?php echo e($r['guardian_contact']); ?></td>
                <td>
                  <?php if ($r['graded']): ?>
                    <span class="badge badge-completed">Evaluated</span>
                  <?php else: ?>
                    <span class="badge badge-pending">Pending Marks</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php echo $r['graded'] ? ('<strong>' . $r['obtained_int'] . ' / ' . $r['total_int'] . '</strong>') : '—'; ?>
                </td>
                <td>
                  <?php if ($r['graded']): ?>
                    <?php echo $r['percentage'] !== null ? ($r['percentage'] . '% ') : ''; ?>
                    <span class="badge badge-<?php echo strtolower($r['result_label']); ?>">Grade <?php echo e($r['grade'] . ' (' . $r['result_label'] . ')'); ?></span>
                  <?php else: ?>
                    <span style="color:var(--muted);">Awaiting Entry</span>
                  <?php endif; ?>
                </td>
                <td class="no-print">
                  <?php if ($r['graded']): ?>
                    <a href="<?php echo e(url('modules/results/index.php?student_code=' . urlencode($r['student_code']))); ?>" class="btn btn-secondary btn-sm">Result</a>
                  <?php elseif ($canManageMarks): ?>
                    <a href="<?php echo e(url('modules/marks/entry.php?test_code=' . urlencode($selectedTest['test_code']) . '&student_code=' . urlencode($r['student_code']))); ?>" class="btn btn-primary btn-sm">Enter Marks</a>
                  <?php else: ?>
                    —
                  <?php endif; ?>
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
