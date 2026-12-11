<?php
/**
 * ClassMate - Module L: Unified Academic Reports Hub
 * Real-time PDO reports: Inquiries, Students, Batches, Tests, Student Results, Course-wise Analytics
 * with Search, Date, Course, Status filters, CSV Export, and Print Support.
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('reports', 'view');

$canViewInquiries = canAccess('inquiries', 'view');

$allTabs = [
    'students'  => 'Student Report',
    'batches'   => 'Batch Report',
    'tests'     => 'Test Report',
    'results'   => 'Student Result Report',
    'courses'   => 'Course-wise Report',
];
if ($canViewInquiries) {
    $allTabs = ['inquiries' => 'Inquiry Report'] + $allTabs;
}

$tab = trim((string) ($_GET['tab'] ?? ($canViewInquiries ? 'inquiries' : 'students')));
$tabWarning = '';
if (!array_key_exists($tab, $allTabs)) {
    if ($tab === 'inquiries' && !$canViewInquiries) {
        $tabWarning = 'Inquiry report contains prospect contact records and is restricted to Academic Staff / Administrators.';
    }
    $tab = array_key_first($allTabs);
}

$q = trim((string) ($_GET['q'] ?? ''));
$fromDate = trim((string) ($_GET['from_date'] ?? ''));
$toDate = trim((string) ($_GET['to_date'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$courseFilter = strtoupper(trim((string) ($_GET['course_code'] ?? '')));
$exportCsv = (($_GET['export'] ?? '') === 'csv');

$dFromOk = ($fromDate !== '' && ($d = DateTime::createFromFormat('Y-m-d', $fromDate)) && $d->format('Y-m-d') === $fromDate) ? $fromDate : '';
$dToOk = ($toDate !== '' && ($d = DateTime::createFromFormat('Y-m-d', $toDate)) && $d->format('Y-m-d') === $toDate) ? $toDate : '';

$coursesList = $pdo->query("SELECT course_code, course_name FROM courses ORDER BY course_code ASC")->fetchAll();
$rows = [];
$kpis = [];
$columns = [];
$loadError = '';

$safeCsv = static function ($v): string {
    $str = (string) ($v ?? '');
    if ($str !== '' && preg_match('/^[=+\-@]/', $str)) {
        return "'" . $str;
    }
    return $str;
};

try {
    if ($tab === 'inquiries' && $canViewInquiries) {
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = "(i.inquiry_code LIKE ? OR i.prospect_name LIKE ? OR i.parent_contact LIKE ? OR i.mobile_number LIKE ? OR i.interested_course LIKE ?)";
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        if ($dFromOk !== '') {
            $where[] = "i.inquiry_date >= ?";
            $params[] = $dFromOk;
        }
        if ($dToOk !== '') {
            $where[] = "i.inquiry_date <= ?";
            $params[] = $dToOk;
        }
        if ($statusFilter !== '') {
            $where[] = "i.inquiry_status = ?";
            $params[] = $statusFilter;
        }
        if ($courseFilter !== '') {
            $where[] = "i.course_code = ?";
            $params[] = $courseFilter;
        }
        $sql = "SELECT i.*,
                       (SELECT COUNT(*) FROM inquiry_followups f WHERE f.inquiry_code = i.inquiry_code) AS followup_count
                FROM inquiries i";
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY i.inquiry_date DESC, i.id DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        $convCnt = 0;
        $openCnt = 0;
        foreach ($data as $r) {
            if ($r['inquiry_status'] === 'Converted') {
                $convCnt++;
            } elseif ($r['inquiry_status'] !== 'Closed') {
                $openCnt++;
            }
            $rows[] = [
                $r['inquiry_code'],
                $r['prospect_name'],
                $r['parent_contact'] . ' (' . $r['mobile_number'] . ')',
                $r['interested_course'],
                $r['inquiry_source'],
                formatDateDisplay($r['inquiry_date']),
                formatDateDisplay($r['followup_date']),
                (int) $r['followup_count'],
                $r['inquiry_status'],
            ];
        }
        $columns = ['Inquiry ID', 'Prospect', 'Parent / Mobile', 'Course', 'Source', 'Inquiry Date', 'Follow-up Date', 'Logs', 'Status'];
        $convRate = count($data) > 0 ? round(($convCnt / count($data)) * 100, 1) . '%' : '0%';
        $kpis = [
            ['Total Inquiries', count($data)],
            ['Open Pipeline', $openCnt],
            ['Converted Admissions', $convCnt],
            ['Conversion Rate', $convRate],
        ];
    } elseif ($tab === 'students') {
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = "(s.student_code LIKE ? OR s.student_name LIKE ? OR s.guardian_name LIKE ? OR s.guardian_contact LIKE ?)";
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($dFromOk !== '') {
            $where[] = "s.admission_date >= ?";
            $params[] = $dFromOk;
        }
        if ($dToOk !== '') {
            $where[] = "s.admission_date <= ?";
            $params[] = $dToOk;
        }
        if ($statusFilter !== '') {
            $where[] = "s.status = ?";
            $params[] = $statusFilter;
        }
        if ($courseFilter !== '') {
            $where[] = "s.course_code = ?";
            $params[] = $courseFilter;
        }
        $sql = "SELECT s.*, c.course_name, b.batch_name
                FROM students s
                LEFT JOIN courses c ON c.course_code = s.course_code
                LEFT JOIN batches b ON b.batch_code = s.batch_code";
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY s.admission_date DESC, s.id DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        $activeCnt = 0;
        $convSrcCnt = 0;
        foreach ($data as $r) {
            if ($r['status'] === 'Active') {
                $activeCnt++;
            }
            if (!empty($r['inquiry_code'])) {
                $convSrcCnt++;
            }
            $rows[] = [
                $r['student_code'],
                $r['student_name'],
                $r['course_name'] ?: ($r['course_code'] ?: '—'),
                $r['batch_name'] ? ($r['batch_code'] . ' - ' . $r['batch_name']) : 'Unassigned',
                $r['guardian_name'] . ' (' . ($r['guardian_relationship'] ?: 'Parent') . ')',
                $r['guardian_contact'],
                $r['inquiry_code'] ?: 'Direct',
                formatDateDisplay($r['admission_date']),
                $r['status'],
            ];
        }
        $columns = ['Student ID', 'Student Name', 'Course', 'Batch', 'Guardian', 'Phone', 'Source', 'Admission Date', 'Status'];
        $kpis = [
            ['Matched Students', count($data)],
            ['Active Students', $activeCnt],
            ['Converted from Inquiry', $convSrcCnt],
            ['Direct Admissions', count($data) - $convSrcCnt],
        ];
    } elseif ($tab === 'batches') {
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = "(b.batch_code LIKE ? OR b.batch_name LIKE ? OR COALESCE(b.room, '') LIKE ? OR b.timing LIKE ?)";
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($statusFilter !== '') {
            $where[] = "b.status = ?";
            $params[] = $statusFilter;
        }
        if ($courseFilter !== '') {
            $where[] = "b.course_code = ?";
            $params[] = $courseFilter;
        }
        $sql = "SELECT b.*, c.course_name,
                       (SELECT COUNT(*) FROM students s WHERE s.batch_code = b.batch_code AND s.status = 'Active') AS enrolled_cnt,
                       (SELECT GROUP_CONCAT(DISTINCT t.teacher_name SEPARATOR ', ')
                        FROM teacher_batch_assignments tba
                        INNER JOIN teachers t ON t.teacher_code = tba.teacher_code
                        WHERE tba.batch_code = b.batch_code AND tba.status = 'Active') AS faculty_names
                FROM batches b
                LEFT JOIN courses c ON c.course_code = b.course_code";
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY b.batch_code ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        $capSum = 0;
        $enrSum = 0;
        foreach ($data as $r) {
            $cap = (int) $r['capacity'];
            $enr = (int) $r['enrolled_cnt'];
            $capSum += $cap;
            $enrSum += $enr;
            $occ = $cap > 0 ? round(($enr / $cap) * 100) . '%' : '0%';
            $rows[] = [
                $r['batch_code'],
                $r['batch_name'],
                $r['course_name'] ?: $r['course_code'],
                formatTimeRange($r['start_time'], $r['end_time'], $r['timing']),
                $r['room'] ?: '—',
                $r['faculty_names'] ?: 'Unassigned',
                $enr . ' / ' . $cap . ' (' . $occ . ')',
                $r['status'],
            ];
        }
        $columns = ['Batch Code', 'Batch Name', 'Course', 'Timing', 'Room', 'Assigned Teachers', 'Seats Occupied', 'Status'];
        $utilPct = $capSum > 0 ? round(($enrSum / $capSum) * 100, 1) . '%' : '0%';
        $kpis = [
            ['Total Batches', count($data)],
            ['Enrolled Students', $enrSum],
            ['Total Seat Capacity', $capSum],
            ['Overall Utilization', $utilPct],
        ];
    } elseif ($tab === 'tests') {
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = "(t.test_code LIKE ? OR t.test_name LIKE ? OR t.course_name LIKE ? OR t.batch_name LIKE ?)";
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($dFromOk !== '') {
            $where[] = "t.test_date >= ?";
            $params[] = $dFromOk;
        }
        if ($dToOk !== '') {
            $where[] = "t.test_date <= ?";
            $params[] = $dToOk;
        }
        if ($statusFilter !== '') {
            $where[] = "t.status = ?";
            $params[] = $statusFilter;
        }
        if ($courseFilter !== '') {
            $where[] = "t.course_code = ?";
            $params[] = $courseFilter;
        }
        $sql = "SELECT t.* FROM tests t";
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY t.test_date DESC, t.id DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $tests = $stmt->fetchAll();

        $allMarks = $pdo->query("SELECT m.*, t.total_marks AS test_total_marks FROM marks m LEFT JOIN tests t ON t.test_code = m.test_code")->fetchAll();
        $marksByTest = [];
        foreach ($allMarks as $mr) {
            $marksByTest[$mr['test_code']][] = enrichResultRow($mr);
        }

        $totalMarksCount = 0;
        foreach ($tests as $t) {
            $st = calculateTestResultStats($marksByTest[$t['test_code']] ?? []);
            $totalMarksCount += $st['total_entries'];
            $rows[] = [
                $t['test_code'],
                $t['test_name'],
                $t['course_name'],
                $t['batch_name'],
                formatDateDisplay($t['test_date']),
                (int) $t['total_marks'] . ' (Pass ' . (int) $t['passing_marks'] . ')',
                $st['total_entries'] . ' (' . $st['valid_count'] . ' valid)',
                $st['avg_pct'] !== null ? ($st['avg_pct'] . '%') : '—',
                $st['pass_rate'] !== null ? ($st['pass_rate'] . '%') : '—',
                $t['status'],
            ];
        }
        $columns = ['Test Code', 'Test Name', 'Course', 'Batch', 'Test Date', 'Marks', 'Evaluated', 'Avg %', 'Pass Rate', 'Status'];
        $kpis = [
            ['Tests Listed', count($tests)],
            ['Total Marks Entries', $totalMarksCount],
            ['Completed Tests', count(array_filter($tests, static fn ($x) => $x['status'] === 'Completed'))],
            ['Scheduled Tests', count(array_filter($tests, static fn ($x) => $x['status'] === 'Scheduled'))],
        ];
    } elseif ($tab === 'results') {
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = "(s.student_code LIKE ? OR s.student_name LIKE ? OR t.test_code LIKE ? OR t.test_name LIKE ?)";
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($dFromOk !== '') {
            $where[] = "t.test_date >= ?";
            $params[] = $dFromOk;
        }
        if ($dToOk !== '') {
            $where[] = "t.test_date <= ?";
            $params[] = $dToOk;
        }
        if ($courseFilter !== '') {
            $where[] = "(t.course_code = ? OR s.course_code = ?)";
            $params[] = $courseFilter;
            $params[] = $courseFilter;
        }
        $sql = "SELECT m.*, s.student_name, c.course_name, t.test_name, t.test_date, t.total_marks AS test_total_marks
                FROM marks m
                LEFT JOIN students s ON s.student_code = m.student_code
                LEFT JOIN courses c ON c.course_code = s.course_code
                LEFT JOIN tests t ON t.test_code = m.test_code";
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY t.test_date DESC, m.student_code ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $enriched = [];
        foreach ($stmt->fetchAll() as $raw) {
            $er = enrichResultRow($raw);
            if ($statusFilter !== '' && strcasecmp($er['result_label'], $statusFilter) !== 0) {
                continue;
            }
            $enriched[] = $er;
            $rows[] = [
                $er['student_code'],
                $er['student_name'] ?: '—',
                $er['course_name'] ?: '—',
                $er['test_code'] . ' - ' . $er['test_name'],
                formatDateDisplay($er['test_date']),
                $er['obtained_int'] . ' / ' . $er['total_int'],
                $er['percentage'] !== null ? ($er['percentage'] . '%') : '—',
                $er['grade'],
                $er['result_label'],
            ];
        }
        $st = calculateTestResultStats($enriched);
        $columns = ['Student ID', 'Student Name', 'Course', 'Test', 'Test Date', 'Score', 'Percentage', 'Grade', 'Result'];
        $kpis = [
            ['Result Rows', $st['total_entries']],
            ['Average %', $st['avg_pct'] !== null ? ($st['avg_pct'] . '%') : '—'],
            ['Pass Count', $st['pass_count']],
            ['Pass Rate', $st['pass_rate'] !== null ? ($st['pass_rate'] . '%') : '—'],
        ];
    } else {
        // Course-wise Analytics Report
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = "(c.course_code LIKE ? OR c.course_name LIKE ?)";
            $like = '%' . $q . '%';
            array_push($params, $like, $like);
        }
        if ($statusFilter !== '') {
            $where[] = "c.status = ?";
            $params[] = $statusFilter;
        }
        if ($courseFilter !== '') {
            $where[] = "c.course_code = ?";
            $params[] = $courseFilter;
        }
        $sql = "SELECT c.*,
                       (SELECT COUNT(*) FROM batches b WHERE b.course_code = c.course_code) AS batch_cnt,
                       (SELECT COUNT(*) FROM students s WHERE s.course_code = c.course_code AND s.status = 'Active') AS active_students,
                       (SELECT COUNT(*) FROM inquiries i WHERE i.course_code = c.course_code) AS inquiry_cnt,
                       (SELECT COUNT(*) FROM tests t WHERE t.course_code = c.course_code) AS test_cnt
                FROM courses c";
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY c.course_code ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        $sumStu = 0;
        $sumFeeProj = 0.0;
        foreach ($data as $r) {
            $acStu = (int) $r['active_students'];
            $sumStu += $acStu;
            $sumFeeProj += $acStu * (float) $r['fees'];
            $rows[] = [
                $r['course_code'],
                $r['course_name'],
                $r['duration'],
                formatCurrency($r['fees']),
                (int) $r['batch_cnt'],
                $acStu,
                (int) $r['inquiry_cnt'],
                (int) $r['test_cnt'],
                $r['status'],
            ];
        }
        $columns = ['Code', 'Course Name', 'Duration', 'Course Fee', 'Batches', 'Active Students', 'Inquiries', 'Tests', 'Status'];
        $kpis = [
            ['Courses Listed', count($data)],
            ['Active Courses', count(array_filter($data, static fn ($x) => $x['status'] === 'Active'))],
            ['Total Enrolled Students', $sumStu],
            ['Active Tuition Value', formatCurrency($sumFeeProj)],
        ];
    }

    if ($exportCsv) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="classmate_report_' . $tab . '_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, $columns);
        foreach ($rows as $row) {
            fputcsv($out, array_map($safeCsv, $row));
        }
        fclose($out);
        exit;
    }
} catch (PDOException $e) {
    error_log('Unified reports error: ' . $e->getMessage());
    $loadError = 'Unable to generate report data right now.';
}

$statusOptions = [
    'inquiries' => ['New', 'Active', 'Pending', 'Converted', 'Closed'],
    'students'  => ['Active', 'Inactive'],
    'batches'   => ['Active', 'Inactive'],
    'tests'     => ['Scheduled', 'Completed', 'Cancelled'],
    'results'   => ['Pass', 'Fail', 'Flagged'],
    'courses'   => ['Active', 'Inactive'],
];

$exportQuery = $_GET;
$exportQuery['tab'] = $tab;
$exportQuery['export'] = 'csv';

$pageTitle = 'Academic Reports Hub';
$activeNav = 'reports';
$breadcrumbs = ['Reports', $allTabs[$tab]];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Academic Reports Hub &mdash; <?php echo e($allTabs[$tab]); ?></h1>
    <p class="page-subtitle">Real-time database reporting across inquiries, students, batches, tests, results, and courses with CSV export and print formatting.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/reports/index.php?' . http_build_query($exportQuery))); ?>" class="btn btn-secondary">Export CSV</a>
    <button type="button" class="btn btn-primary" onclick="window.print()">Print Report</button>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
$pageWarning = $tabWarning;
require __DIR__ . '/../../includes/flash.php';
?>

<nav class="tab-strip no-print" aria-label="Report Categories">
  <?php foreach ($allTabs as $tKey => $tLabel): ?>
    <a href="<?php echo e(url('modules/reports/index.php?tab=' . urlencode($tKey))); ?>"
       class="tab-pill <?php echo ($tab === $tKey) ? 'active' : ''; ?>">
      <?php echo e($tLabel); ?>
    </a>
  <?php endforeach; ?>
</nav>

<section class="card no-print">
  <h2 class="card-title">Report Filters</h2>
  <form method="GET" action="<?php echo e(url('modules/reports/index.php')); ?>" class="filter-bar">
    <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
    <div class="filter-item" style="flex:2;">
      <label for="q" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Search Keyword</label>
      <input type="text" id="q" name="q" value="<?php echo e($q); ?>" placeholder="ID, Name, Code, Course, Keyword...">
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
    <div class="filter-item" style="max-width:155px;">
      <label for="status" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Status</label>
      <select id="status" name="status">
        <option value="">All Statuses</option>
        <?php foreach (($statusOptions[$tab] ?? []) as $stOpt): ?>
          <option value="<?php echo e($stOpt); ?>" <?php echo ($statusFilter === $stOpt) ? 'selected' : ''; ?>><?php echo e($stOpt); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if (in_array($tab, ['inquiries', 'students', 'tests', 'results'], true)): ?>
      <div class="filter-item" style="max-width:160px;">
        <label for="from_date" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">From Date</label>
        <input type="date" id="from_date" name="from_date" value="<?php echo e($fromDate); ?>">
      </div>
      <div class="filter-item" style="max-width:160px;">
        <label for="to_date" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">To Date</label>
        <input type="date" id="to_date" name="to_date" value="<?php echo e($toDate); ?>">
      </div>
    <?php endif; ?>
    <div style="display:flex;gap:8px;">
      <button type="submit" class="btn btn-primary">Apply</button>
      <a href="<?php echo e(url('modules/reports/index.php?tab=' . urlencode($tab))); ?>" class="btn btn-secondary">Reset</a>
    </div>
  </form>
</section>

<section class="kpi-grid">
  <?php foreach ($kpis as $kpi): ?>
    <div class="kpi-card">
      <div>
        <div class="kpi-label"><?php echo e($kpi[0]); ?></div>
        <div class="kpi-value" style="font-size:1.35rem;"><?php echo e((string) $kpi[1]); ?></div>
      </div>
    </div>
  <?php endforeach; ?>
</section>

<section class="card">
  <div class="card-header-flex">
    <h2 class="card-title"><?php echo e($allTabs[$tab]); ?> Data (<?php echo count($rows); ?> records)</h2>
    <span style="font-size:0.78rem;color:var(--muted);">Generated: <?php echo date('d M Y, h:i A'); ?></span>
  </div>

  <?php if (empty($rows)): ?>
    <div class="empty-state">
      <h3>No Records Found</h3>
      <p>No report records matched your selected date, status, or keyword filters.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <?php foreach ($columns as $col): ?>
              <th><?php echo e($col); ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php $lastIdx = count($columns) - 1; ?>
          <?php foreach ($rows as $row): ?>
            <tr>
              <?php foreach ($row as $idx => $cell): ?>
                <td>
                  <?php if ($idx === 0): ?>
                    <strong><?php echo e((string) $cell); ?></strong>
                  <?php elseif ($idx === $lastIdx): ?>
                    <span class="badge badge-<?php echo strtolower((string) $cell); ?>"><?php echo e((string) $cell); ?></span>
                  <?php else: ?>
                    <?php echo e((string) $cell); ?>
                  <?php endif; ?>
                </td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
