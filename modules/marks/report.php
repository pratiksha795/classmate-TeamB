<?php
/**
 * ClassMate - Module J: Test-wise Marks Report & Cohort Analytics
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('marks', 'view');

$allTests = [];
$selectedTestCode = strtoupper(trim((string) ($_GET['test_code'] ?? '')));
$selectedTest = null;
$enrichedMarks = [];
$testSummaries = [];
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
        $mStmt = $pdo->prepare(
            "SELECT m.*, s.student_name, s.batch_code, t.total_marks AS test_total_marks
             FROM marks m
             LEFT JOIN students s ON s.student_code = m.student_code
             LEFT JOIN tests t ON t.test_code = m.test_code
             WHERE m.test_code = ?
             ORDER BY m.validation_status ASC, m.obtained_marks DESC, m.student_code ASC"
        );
        $mStmt->execute([$selectedTest['test_code']]);
        foreach ($mStmt->fetchAll() as $raw) {
            $enrichedMarks[] = enrichResultRow($raw);
        }
    }

    // Build cross-test comparative table
    $allMarksRaw = $pdo->query(
        "SELECT m.*, t.total_marks AS test_total_marks
         FROM marks m
         LEFT JOIN tests t ON t.test_code = m.test_code"
    )->fetchAll();
    $grouped = [];
    foreach ($allMarksRaw as $mr) {
        $grouped[$mr['test_code']][] = enrichResultRow($mr);
    }
    foreach ($allTests as $t) {
        $stats = calculateTestResultStats($grouped[$t['test_code']] ?? []);
        $testSummaries[] = array_merge($t, $stats);
    }
} catch (PDOException $e) {
    error_log('Marks report error: ' . $e->getMessage());
    $loadError = 'Unable to load marks analytics right now.';
}

$stats = calculateTestResultStats($enrichedMarks);
$gradeCounts = ['A' => 0, 'B' => 0, 'C' => 0, 'F' => 0, '—' => 0];
foreach ($enrichedMarks as $er) {
    $g = $er['grade'] ?? '—';
    $gradeCounts[$g] = ($gradeCounts[$g] ?? 0) + 1;
}

$pageTitle = 'Test-wise Marks Analytics';
$activeNav = 'marks_report';
$breadcrumbs = ['Marks', 'Analytics Report'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Test-wise Marks Report &amp; Analytics</h1>
    <p class="page-subtitle">Class averages, pass rates, merit rankings, grade distributions, and cross-test benchmarks.</p>
  </div>
  <div class="header-actions no-print">
    <?php if ($selectedTest): ?>
      <a href="<?php echo e(url('modules/results/print.php?view=test&test_code=' . urlencode($selectedTest['test_code']))); ?>" class="btn btn-outline">Printable Result Sheet</a>
    <?php endif; ?>
    <button type="button" class="btn btn-primary" onclick="window.print()">Print Report</button>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
require __DIR__ . '/../../includes/flash.php';
?>

<section class="card no-print">
  <form method="GET" action="<?php echo e(url('modules/marks/report.php')); ?>" class="filter-bar">
    <div class="filter-item" style="flex:2;">
      <label for="test_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Select Test</label>
      <select id="test_code" name="test_code" onchange="this.form.submit()">
        <?php if (empty($allTests)): ?>
          <option value="">-- No Tests Found --</option>
        <?php else: ?>
          <?php foreach ($allTests as $t): ?>
            <option value="<?php echo e($t['test_code']); ?>" <?php echo ($selectedTest && $selectedTest['test_code'] === $t['test_code']) ? 'selected' : ''; ?>>
              <?php echo e($t['test_code'] . ' - ' . $t['test_name'] . ' (' . $t['batch_name'] . ' | Max ' . $t['total_marks'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        <?php endif; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-primary">View Report</button>
  </form>
</section>

<?php if ($selectedTest): ?>
  <section class="kpi-grid">
    <div class="kpi-card"><div><div class="kpi-label">Evaluated Students</div><div class="kpi-value"><?php echo $stats['total_entries']; ?></div><div class="kpi-meta"><?php echo $stats['valid_count']; ?> valid &bull; <?php echo $stats['flagged_count']; ?> flagged</div></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Weighted Class Average</div><div class="kpi-value" style="color:var(--primary-dark);"><?php echo $stats['avg_pct'] !== null ? ($stats['avg_pct'] . '%') : '—'; ?></div><div class="kpi-meta">Avg score: <?php echo $stats['avg_score'] !== null ? $stats['avg_score'] . ' / ' . $selectedTest['total_marks'] : '—'; ?></div></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Highest / Lowest</div><div class="kpi-value" style="font-size:1.35rem;"><?php echo ($stats['highest_score'] !== null ? $stats['highest_score'] : '—') . ' / ' . ($stats['lowest_score'] !== null ? $stats['lowest_score'] : '—'); ?></div><div class="kpi-meta">Median: <?php echo $stats['median_score'] !== null ? $stats['median_score'] : '—'; ?></div></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Pass Rate</div><div class="kpi-value" style="color:var(--success);"><?php echo $stats['pass_rate'] !== null ? ($stats['pass_rate'] . '%') : '—'; ?></div><div class="kpi-meta"><?php echo $stats['pass_count']; ?> Pass &bull; <?php echo $stats['fail_count']; ?> Fail</div></div></div>
  </section>

  <section class="card">
    <div class="card-header-flex">
      <h2 class="card-title">Student Merit &amp; Marks Breakdown &mdash; <?php echo e($selectedTest['test_code']); ?></h2>
      <div class="btn-row">
        <span class="badge badge-pass">A: <?php echo $gradeCounts['A']; ?></span>
        <span class="badge badge-pass">B: <?php echo $gradeCounts['B']; ?></span>
        <span class="badge badge-pending">C: <?php echo $gradeCounts['C']; ?></span>
        <span class="badge badge-fail">F: <?php echo $gradeCounts['F']; ?></span>
        <?php if ($gradeCounts['—'] > 0): ?>
          <span class="badge badge-flagged">Flagged: <?php echo $gradeCounts['—']; ?></span>
        <?php endif; ?>
      </div>
    </div>

    <?php if (empty($enrichedMarks)): ?>
      <div class="empty-state">
        <h3>No Marks Recorded for This Test</h3>
        <p>Use Marks Entry or Bulk Marks Matrix to record marks for <?php echo e($selectedTest['test_name']); ?>.</p>
      </div>
    <?php else: ?>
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
              <th>Result</th>
              <th>Remarks</th>
            </tr>
          </thead>
          <tbody>
            <?php $rank = 1; ?>
            <?php foreach ($enrichedMarks as $er): ?>
              <tr>
                <td><?php echo ($er['effective_validation'] === 'Valid') ? ('#' . $rank++) : '—'; ?></td>
                <td><strong><?php echo e($er['student_code']); ?></strong></td>
                <td><?php echo e($er['student_name'] ?: '—'); ?></td>
                <td><strong><?php echo $er['obtained_int'] . ' / ' . $er['total_int']; ?></strong></td>
                <td><?php echo $er['percentage'] !== null ? ($er['percentage'] . '%') : '—'; ?></td>
                <td><strong><?php echo e($er['grade']); ?></strong></td>
                <td><span class="badge badge-<?php echo strtolower($er['result_label']); ?>"><?php echo e($er['result_label']); ?></span></td>
                <td><?php echo e($er['remarks'] ?: '—'); ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<section class="card">
  <h2 class="card-title">All Tests Comparison Summary</h2>
  <div class="table-responsive">
    <table>
      <thead>
        <tr>
          <th>Test Code</th>
          <th>Test Name</th>
          <th>Batch</th>
          <th>Date</th>
          <th>Entries (Valid)</th>
          <th>Avg %</th>
          <th>Pass Rate</th>
          <th class="no-print">Inspect</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($testSummaries as $ts): ?>
          <tr>
            <td><strong><?php echo e($ts['test_code']); ?></strong></td>
            <td><?php echo e($ts['test_name']); ?></td>
            <td><?php echo e($ts['batch_name']); ?></td>
            <td><?php echo e(formatDateDisplay($ts['test_date'])); ?></td>
            <td><?php echo $ts['total_entries'] . ' (' . $ts['valid_count'] . ')'; ?></td>
            <td><?php echo $ts['avg_pct'] !== null ? ($ts['avg_pct'] . '%') : '—'; ?></td>
            <td><?php echo $ts['pass_rate'] !== null ? ($ts['pass_rate'] . '%') : '—'; ?></td>
            <td class="no-print">
              <a href="<?php echo e(url('modules/marks/report.php?test_code=' . urlencode($ts['test_code']))); ?>" class="btn btn-outline btn-sm">Open</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
