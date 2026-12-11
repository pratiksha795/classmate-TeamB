<?php
/**
 * ClassMate - Module K: Result Management & Student Result Lookup
 * Uses official ClassMate Grading Rules: A >= 75%, B >= 60%, C >= 40%, F < 40%, Invalid -> Flagged.
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('results', 'view');

$studentQuery = normalizeStudentCode((string) ($_GET['student_code'] ?? ''));
$testFilter = strtoupper(trim((string) ($_GET['test_code'] ?? '')));
$courseFilter = strtoupper(trim((string) ($_GET['course_code'] ?? '')));
$resultFilter = trim((string) ($_GET['result_status'] ?? ''));
if (!in_array($resultFilter, ['', 'Pass', 'Fail', 'Flagged'], true)) {
    $resultFilter = '';
}

$studentsList = [];
$coursesList = [];
$testsList = [];
$selectedStudent = null;
$studentNotFound = false;
$enrichedResults = [];
$studentAggregate = calculateStudentAggregate([]);
$loadError = '';

try {
    $studentsList = $pdo->query("SELECT student_code, student_name FROM students ORDER BY student_code ASC")->fetchAll();
    $coursesList = $pdo->query("SELECT course_code, course_name FROM courses ORDER BY course_code ASC")->fetchAll();
    $testsList = $pdo->query("SELECT test_code, test_name FROM tests ORDER BY test_date DESC, id DESC")->fetchAll();

    if ($studentQuery !== '') {
        $sStmt = $pdo->prepare(
            "SELECT s.*, c.course_name, b.batch_name, b.timing
             FROM students s
             LEFT JOIN courses c ON c.course_code = s.course_code
             LEFT JOIN batches b ON b.batch_code = s.batch_code
             WHERE s.student_code = ?
             LIMIT 1"
        );
        $sStmt->execute([$studentQuery]);
        $selectedStudent = $sStmt->fetch();
        if (!$selectedStudent) {
            $studentNotFound = true;
        }
    }

    $where = [];
    $params = [];
    if ($studentQuery !== '') {
        $where[] = "m.student_code = ?";
        $params[] = $studentQuery;
    }
    if ($testFilter !== '') {
        $where[] = "m.test_code = ?";
        $params[] = $testFilter;
    }
    if ($courseFilter !== '') {
        $where[] = "(t.course_code = ? OR s.course_code = ?)";
        $params[] = $courseFilter;
        $params[] = $courseFilter;
    }

    $sql = "SELECT m.*, s.student_name, s.course_code AS stu_course_code, s.batch_code AS stu_batch_code,
                   t.test_name, t.course_code, t.course_name, t.batch_code, t.batch_name,
                   t.test_date, t.total_marks AS test_total_marks, t.passing_marks
            FROM marks m
            LEFT JOIN students s ON s.student_code = m.student_code
            LEFT JOIN tests t ON t.test_code = m.test_code";
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= " ORDER BY t.test_date DESC, m.student_code ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rawRows = $stmt->fetchAll();

    foreach ($rawRows as $raw) {
        $enriched = enrichResultRow($raw);
        if ($resultFilter !== '' && $enriched['result_label'] !== $resultFilter) {
            continue;
        }
        $enrichedResults[] = $enriched;
    }

    if ($selectedStudent) {
        $studentAggregate = calculateStudentAggregate($enrichedResults);
    }
} catch (PDOException $e) {
    error_log('Result lookup error: ' . $e->getMessage());
    $loadError = 'Unable to load academic results right now.';
}

$summaryStats = calculateTestResultStats($enrichedResults);
$pageTitle = $selectedStudent ? ('Result: ' . $selectedStudent['student_code']) : 'Result Management';
$activeNav = 'results';
$breadcrumbs = ['Results'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Academic Result Management</h1>
    <p class="page-subtitle">Search student results by Student ID (<code>CLM-YYYY-NNNN</code> or <code>STU-XXX</code>), verify grading calculations, and print marksheets.</p>
  </div>
  <div class="header-actions no-print">
    <?php if ($selectedStudent): ?>
      <a href="<?php echo e(url('modules/results/print.php?view=student&student_code=' . urlencode($selectedStudent['student_code']))); ?>" class="btn btn-primary">Printable Result Sheet</a>
    <?php elseif ($testFilter !== ''): ?>
      <a href="<?php echo e(url('modules/results/print.php?view=test&test_code=' . urlencode($testFilter))); ?>" class="btn btn-primary">Print Test Result Sheet</a>
    <?php endif; ?>
    <button type="button" class="btn btn-secondary" onclick="window.print()">Print Page</button>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
$pageWarning = $studentNotFound ? "No student record found matching Student ID '{$studentQuery}'." : '';
require __DIR__ . '/../../includes/flash.php';
?>

<section class="card no-print">
  <h2 class="card-title">Search Result by Student ID &amp; Filters</h2>
  <form method="GET" action="<?php echo e(url('modules/results/index.php')); ?>" class="filter-bar">
    <div class="filter-item" style="flex:1.5;">
      <label for="student_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Student ID (Type or Pick)</label>
      <input type="text" id="student_code" name="student_code" list="studentCodeSuggestions" value="<?php echo e($studentQuery); ?>" placeholder="e.g. CLM-2026-0001 or STU-001">
      <datalist id="studentCodeSuggestions">
        <?php foreach ($studentsList as $st): ?>
          <option value="<?php echo e($st['student_code']); ?>"><?php echo e($st['student_code'] . ' - ' . $st['student_name']); ?></option>
        <?php endforeach; ?>
      </datalist>
    </div>

    <div class="filter-item">
      <label for="course_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Course</label>
      <select id="course_code" name="course_code">
        <option value="">All Courses</option>
        <?php foreach ($coursesList as $cr): ?>
          <option value="<?php echo e($cr['course_code']); ?>" <?php echo ($courseFilter === $cr['course_code']) ? 'selected' : ''; ?>>
            <?php echo e($cr['course_code'] . ' - ' . $cr['course_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="filter-item">
      <label for="test_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Test</label>
      <select id="test_code" name="test_code">
        <option value="">All Tests</option>
        <?php foreach ($testsList as $ts): ?>
          <option value="<?php echo e($ts['test_code']); ?>" <?php echo ($testFilter === $ts['test_code']) ? 'selected' : ''; ?>>
            <?php echo e($ts['test_code'] . ' - ' . $ts['test_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="filter-item" style="max-width:150px;">
      <label for="result_status" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Result</label>
      <select id="result_status" name="result_status">
        <option value="">All</option>
        <option value="Pass" <?php echo ($resultFilter === 'Pass') ? 'selected' : ''; ?>>Pass</option>
        <option value="Fail" <?php echo ($resultFilter === 'Fail') ? 'selected' : ''; ?>>Fail</option>
        <option value="Flagged" <?php echo ($resultFilter === 'Flagged') ? 'selected' : ''; ?>>Flagged</option>
      </select>
    </div>

    <div style="display:flex;gap:8px;">
      <button type="submit" class="btn btn-primary">Search Result</button>
      <a href="<?php echo e(url('modules/results/index.php')); ?>" class="btn btn-secondary">Reset</a>
    </div>
  </form>
</section>

<?php if ($selectedStudent): ?>
  <section class="card" style="border-left:4px solid var(--primary);">
    <div class="card-header-flex">
      <div>
        <h2 class="card-title" style="margin-bottom:2px;">
          Student Result Summary: <?php echo e($selectedStudent['student_name']); ?> (<?php echo e($selectedStudent['student_code']); ?>)
        </h2>
        <div style="font-size:0.82rem;color:var(--muted);">
          Course: <strong><?php echo e($selectedStudent['course_name'] ?: ($selectedStudent['course_code'] ?: '—')); ?></strong>
          &bull; Batch: <strong><?php echo e($selectedStudent['batch_name'] ? ($selectedStudent['batch_code'] . ' - ' . $selectedStudent['batch_name']) : '—'); ?></strong>
        </div>
      </div>
      <div class="btn-row no-print">
        <a href="<?php echo e(url('modules/students/profile.php?student_code=' . urlencode($selectedStudent['student_code']))); ?>" class="btn btn-secondary btn-sm">Student Profile</a>
        <a href="<?php echo e(url('modules/results/print.php?view=student&student_code=' . urlencode($selectedStudent['student_code']))); ?>" class="btn btn-primary btn-sm">Open Printable Marksheet</a>
      </div>
    </div>

    <div class="kpi-grid" style="margin-bottom:0;">
      <div class="kpi-card">
        <div>
          <div class="kpi-label">Tests Evaluated</div>
          <div class="kpi-value"><?php echo $studentAggregate['total_entries']; ?></div>
          <div class="kpi-meta"><?php echo $studentAggregate['valid_count']; ?> valid &bull; <?php echo $studentAggregate['flagged_count']; ?> flagged</div>
        </div>
      </div>
      <div class="kpi-card">
        <div>
          <div class="kpi-label">Total Aggregate Score</div>
          <div class="kpi-value"><?php echo $studentAggregate['sum_obtained'] . ' / ' . $studentAggregate['sum_total']; ?></div>
          <div class="kpi-meta">Across valid tests</div>
        </div>
      </div>
      <div class="kpi-card">
        <div>
          <div class="kpi-label">Overall Percentage</div>
          <div class="kpi-value" style="color:var(--primary-dark);">
            <?php echo $studentAggregate['overall_pct'] !== null ? ($studentAggregate['overall_pct'] . '%') : '—'; ?>
          </div>
          <div class="kpi-meta">Grade: <strong><?php echo e($studentAggregate['overall_grade']); ?></strong></div>
        </div>
      </div>
      <div class="kpi-card">
        <div>
          <div class="kpi-label">Overall Result Status</div>
          <div style="margin-top:6px;">
            <?php if ($studentAggregate['overall_result'] === '—'): ?>
              <span class="badge badge-info" style="font-size:0.95rem;padding:6px 14px;">No Marks Yet</span>
            <?php else: ?>
              <span class="badge badge-<?php echo strtolower($studentAggregate['overall_result']); ?>" style="font-size:1rem;padding:6px 16px;">
                <?php echo e($studentAggregate['overall_result']); ?>
              </span>
            <?php endif; ?>
          </div>
          <div class="kpi-meta"><?php echo $studentAggregate['pass_count']; ?> Pass &bull; <?php echo $studentAggregate['fail_count']; ?> Fail</div>
        </div>
      </div>
    </div>
  </section>
<?php else: ?>
  <section class="kpi-grid">
    <div class="kpi-card"><div><div class="kpi-label">Matched Results</div><div class="kpi-value"><?php echo $summaryStats['total_entries']; ?></div><div class="kpi-meta"><?php echo $summaryStats['valid_count']; ?> valid entries</div></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Weighted Average</div><div class="kpi-value" style="color:var(--primary-dark);"><?php echo $summaryStats['avg_pct'] !== null ? ($summaryStats['avg_pct'] . '%') : '—'; ?></div><div class="kpi-meta">Pass rate: <?php echo $summaryStats['pass_rate'] !== null ? ($summaryStats['pass_rate'] . '%') : '—'; ?></div></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Passed</div><div class="kpi-value" style="color:var(--success);"><?php echo $summaryStats['pass_count']; ?></div></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Failed / Flagged</div><div class="kpi-value" style="color:var(--danger);"><?php echo $summaryStats['fail_count']; ?> <small style="font-size:0.78rem;color:var(--warning);">(<?php echo $summaryStats['flagged_count']; ?> flagged)</small></div></div></div>
  </section>
<?php endif; ?>

<section class="card">
  <div class="card-header-flex">
    <h2 class="card-title">Subject / Test-wise Result Breakdown (<?php echo count($enrichedResults); ?>)</h2>
    <span style="font-size:0.78rem;color:var(--muted);">Approved ClassMate Grading Rules Applied</span>
  </div>

  <?php if (empty($enrichedResults)): ?>
    <div class="empty-state">
      <h3>No Result Records Found</h3>
      <p>No assessment marks match your current search query or filters.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Student</th>
            <th>Test</th>
            <th>Test Date</th>
            <th>Obtained Marks</th>
            <th>Total Marks</th>
            <th>Percentage</th>
            <th>Grade</th>
            <th>Result Status</th>
            <th class="no-print">Print</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($enrichedResults as $er): ?>
            <tr>
              <td>
                <a href="<?php echo e(url('modules/results/index.php?student_code=' . urlencode($er['student_code']))); ?>" style="font-weight:700;text-decoration:none;">
                  <?php echo e($er['student_code']); ?>
                </a>
                <div style="font-size:0.76rem;color:var(--muted);"><?php echo e($er['student_name'] ?: 'Unknown'); ?></div>
              </td>
              <td>
                <strong><?php echo e($er['test_code']); ?></strong>
                <div style="font-size:0.76rem;color:var(--muted);"><?php echo e($er['test_name'] ?: '—'); ?></div>
              </td>
              <td><?php echo e(formatDateDisplay($er['test_date'])); ?></td>
              <td><strong><?php echo $er['obtained_int']; ?></strong></td>
              <td><?php echo $er['total_int']; ?></td>
              <td><strong><?php echo $er['percentage'] !== null ? ($er['percentage'] . '%') : '—'; ?></strong></td>
              <td><strong><?php echo e($er['grade']); ?></strong></td>
              <td><span class="badge badge-<?php echo strtolower($er['result_label']); ?>"><?php echo e($er['result_label']); ?></span></td>
              <td class="no-print">
                <a href="<?php echo e(url('modules/results/print.php?view=student&student_code=' . urlencode($er['student_code']))); ?>" class="btn btn-outline btn-sm">Marksheet</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="card">
  <h2 class="card-title">Approved ClassMate Grading Policy Reference</h2>
  <div style="display:flex;gap:12px;flex-wrap:wrap;font-size:0.84rem;">
    <div style="padding:8px 14px;background:var(--bg);border:1px solid var(--border);border-radius:8px;">
      <span class="badge badge-pass">Grade A</span> <strong>75.0% &ndash; 100%</strong> &mdash; Pass (Distinction)
    </div>
    <div style="padding:8px 14px;background:var(--bg);border:1px solid var(--border);border-radius:8px;">
      <span class="badge badge-pass">Grade B</span> <strong>60.0% &ndash; 74.9%</strong> &mdash; Pass (First Class)
    </div>
    <div style="padding:8px 14px;background:var(--bg);border:1px solid var(--border);border-radius:8px;">
      <span class="badge badge-pending">Grade C</span> <strong>40.0% &ndash; 59.9%</strong> &mdash; Pass
    </div>
    <div style="padding:8px 14px;background:var(--bg);border:1px solid var(--border);border-radius:8px;">
      <span class="badge badge-fail">Grade F</span> <strong>Below 40.0%</strong> &mdash; Fail
    </div>
    <div style="padding:8px 14px;background:var(--bg);border:1px solid var(--border);border-radius:8px;">
      <span class="badge badge-flagged">Flagged</span> Invalid / out-of-range marks excluded from aggregates
    </div>
  </div>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
