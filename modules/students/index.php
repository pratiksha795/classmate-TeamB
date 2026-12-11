<?php
/**
 * ClassMate - Module G: Student Directory, Search, CSV Export & Safe Delete
 * Supports official CLM-YYYY-NNNN IDs alongside existing legacy STU-XXX records.
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('students', 'view');

$allowedStatuses = ['Active', 'Inactive'];
$allowedRelationships = ['Father', 'Mother', 'Guardian', 'Sibling', 'Other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    requireAccess('students', 'manage');
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.');
        redirectTo('modules/students/index.php');
    }

    $delCode = normalizeStudentCode((string) ($_POST['student_code'] ?? ''));
    if ($delCode === '') {
        setFlash('error', 'No Student ID selected for deletion.');
        redirectTo('modules/students/index.php');
    }

    try {
        $chkMarks = $pdo->prepare("SELECT COUNT(*) FROM marks WHERE student_code = ?");
        $chkMarks->execute([$delCode]);
        $marksCnt = (int) $chkMarks->fetchColumn();

        if ($marksCnt > 0) {
            setFlash(
                'warning',
                "Cannot delete student {$delCode}: {$marksCnt} marks record(s) are linked in academic assessments. Mark the student Inactive instead."
            );
            redirectTo('modules/students/index.php');
        }

        $pdo->beginTransaction();
        try {
            $selStu = $pdo->prepare("SELECT student_name, inquiry_code FROM students WHERE student_code = ? FOR UPDATE");
            $selStu->execute([$delCode]);
            $stuRow = $selStu->fetch();

            if (!$stuRow) {
                $pdo->rollBack();
                setFlash('error', "Student {$delCode} was not found.");
                redirectTo('modules/students/index.php');
            }

            $del = $pdo->prepare("DELETE FROM students WHERE student_code = ? LIMIT 1");
            $del->execute([$delCode]);

            // If converted from an inquiry and no other student references it, revert inquiry back to Active
            if (!empty($stuRow['inquiry_code'])) {
                $otherStu = $pdo->prepare("SELECT COUNT(*) FROM students WHERE inquiry_code = ?");
                $otherStu->execute([$stuRow['inquiry_code']]);
                if ((int) $otherStu->fetchColumn() === 0) {
                    $pdo->prepare("UPDATE inquiries SET inquiry_status = 'Active' WHERE inquiry_code = ? AND inquiry_status = 'Converted'")
                        ->execute([$stuRow['inquiry_code']]);
                }
            }

            $pdo->commit();
            setFlash('success', "Student {$delCode} ({$stuRow['student_name']}) has been safely deleted.");
        } catch (Throwable $tx) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $tx;
        }
    } catch (PDOException $e) {
        error_log('Student delete error: ' . $e->getMessage());
        setFlash('error', 'Unable to delete student record right now.');
    }

    redirectTo('modules/students/index.php');
}

// Search & Multi-filter Parameters
$search = trim((string) ($_GET['q'] ?? ''));
$courseFilter = strtoupper(trim((string) ($_GET['course_code'] ?? '')));
$batchFilter = strtoupper(trim((string) ($_GET['batch_code'] ?? '')));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$relFilter = trim((string) ($_GET['relationship'] ?? ''));
$completeness = trim((string) ($_GET['completeness'] ?? ''));
$fromDate = trim((string) ($_GET['from_date'] ?? ''));
$toDate = trim((string) ($_GET['to_date'] ?? ''));
$sortKey = trim((string) ($_GET['sort'] ?? 'newest'));
$exportCsv = (($_GET['export'] ?? '') === 'csv');

if ($statusFilter !== '' && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
if ($relFilter !== '' && !in_array($relFilter, $allowedRelationships, true)) {
    $relFilter = '';
}
if (!in_array($completeness, ['', 'complete', 'incomplete'], true)) {
    $completeness = '';
}

$sortSqlMap = [
    'newest'   => 's.id DESC',
    'code_asc' => 's.student_code ASC',
    'name_asc' => 's.student_name ASC',
    'adm_desc' => 's.admission_date DESC, s.id DESC',
];
$orderBy = $sortSqlMap[$sortKey] ?? 's.id DESC';

$courses = [];
$batches = [];
$students = [];
$stats = ['total' => 0, 'active' => 0, 'clm_ids' => 0, 'complete' => 0];
$loadError = '';

try {
    $courses = $pdo->query("SELECT course_code, course_name FROM courses ORDER BY course_code ASC")->fetchAll();
    $batches = $pdo->query("SELECT batch_code, batch_name, course_code FROM batches ORDER BY batch_code ASC")->fetchAll();

    $statRow = $pdo->query(
        "SELECT COUNT(*) AS total_cnt,
                SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) AS active_cnt,
                SUM(CASE WHEN student_code LIKE 'CLM-%' THEN 1 ELSE 0 END) AS clm_cnt,
                SUM(CASE WHEN dob IS NOT NULL AND TRIM(COALESCE(address, '')) <> '' THEN 1 ELSE 0 END) AS comp_cnt
         FROM students"
    )->fetch();
    $stats['total'] = (int) ($statRow['total_cnt'] ?? 0);
    $stats['active'] = (int) ($statRow['active_cnt'] ?? 0);
    $stats['clm_ids'] = (int) ($statRow['clm_cnt'] ?? 0);
    $stats['complete'] = (int) ($statRow['comp_cnt'] ?? 0);

    $where = [];
    $params = [];

    if ($search !== '') {
        $where[] = "(s.student_code LIKE ? OR s.student_name LIKE ? OR s.guardian_name LIKE ? OR s.guardian_contact LIKE ? OR COALESCE(s.email, '') LIKE ?)";
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if ($courseFilter !== '') {
        $where[] = "s.course_code = ?";
        $params[] = $courseFilter;
    }
    if ($batchFilter !== '') {
        $where[] = "s.batch_code = ?";
        $params[] = $batchFilter;
    }
    if ($statusFilter !== '') {
        $where[] = "s.status = ?";
        $params[] = $statusFilter;
    }
    if ($relFilter !== '') {
        $where[] = "s.guardian_relationship = ?";
        $params[] = $relFilter;
    }
    if ($completeness === 'complete') {
        $where[] = "s.dob IS NOT NULL AND TRIM(COALESCE(s.address, '')) <> ''";
    } elseif ($completeness === 'incomplete') {
        $where[] = "(s.dob IS NULL OR TRIM(COALESCE(s.address, '')) = '')";
    }
    if ($fromDate !== '') {
        $dFrom = DateTime::createFromFormat('Y-m-d', $fromDate);
        if ($dFrom && $dFrom->format('Y-m-d') === $fromDate) {
            $where[] = "s.admission_date >= ?";
            $params[] = $fromDate;
        }
    }
    if ($toDate !== '') {
        $dTo = DateTime::createFromFormat('Y-m-d', $toDate);
        if ($dTo && $dTo->format('Y-m-d') === $toDate) {
            $where[] = "s.admission_date <= ?";
            $params[] = $toDate;
        }
    }

    $sql = "SELECT s.*, c.course_name, b.batch_name, b.timing,
                   (SELECT COUNT(*) FROM marks m WHERE m.student_code = s.student_code) AS marks_count
            FROM students s
            LEFT JOIN courses c ON c.course_code = s.course_code
            LEFT JOIN batches b ON b.batch_code = s.batch_code";
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= " ORDER BY {$orderBy}";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();

    if ($exportCsv) {
        $safeCsv = static function ($v): string {
            $str = (string) ($v ?? '');
            if ($str !== '' && preg_match('/^[=+\-@]/', $str)) {
                return "'" . $str;
            }
            return $str;
        };
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="classmate_students_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Student ID', 'Student Name', 'DOB', 'Email', 'Address', 'Guardian Name', 'Relationship', 'Guardian Contact', 'Course Code', 'Course Name', 'Batch Code', 'Batch Name', 'Inquiry Source', 'Admission Date', 'Status']);
        foreach ($students as $st) {
            fputcsv($out, [
                $safeCsv($st['student_code']),
                $safeCsv($st['student_name']),
                $safeCsv($st['dob']),
                $safeCsv($st['email']),
                $safeCsv($st['address']),
                $safeCsv($st['guardian_name']),
                $safeCsv($st['guardian_relationship']),
                $safeCsv($st['guardian_contact']),
                $safeCsv($st['course_code']),
                $safeCsv($st['course_name']),
                $safeCsv($st['batch_code']),
                $safeCsv($st['batch_name']),
                $safeCsv($st['inquiry_code'] ?: 'Direct'),
                $safeCsv($st['admission_date']),
                $safeCsv($st['status']),
            ]);
        }
        fclose($out);
        exit;
    }
} catch (PDOException $e) {
    error_log('Student directory error: ' . $e->getMessage());
    $loadError = 'Unable to load student records from database.';
}

$canManage = canAccess('students', 'manage');
$queryForExport = $_GET;
$queryForExport['export'] = 'csv';

$pageTitle = 'Student Management';
$activeNav = 'students';
$breadcrumbs = ['Students'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Student Directory &amp; Enrollment</h1>
    <p class="page-subtitle">Manage registered students (<code>CLM-YYYY-NNNN</code>), guardian contacts, batch allotments, and academic profiles.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/students/index.php?' . http_build_query($queryForExport))); ?>" class="btn btn-secondary">Export CSV</a>
    <?php if ($canManage): ?>
      <a href="<?php echo e(url('modules/admissions/index.php')); ?>" class="btn btn-outline">Admission Desk</a>
      <a href="<?php echo e(url('modules/students/form.php')); ?>" class="btn btn-primary">+ Register Student</a>
    <?php endif; ?>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
require __DIR__ . '/../../includes/flash.php';
?>

<section class="kpi-grid">
  <div class="kpi-card"><div><div class="kpi-label">Total Students</div><div class="kpi-value"><?php echo $stats['total']; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Active Enrollments</div><div class="kpi-value" style="color:var(--primary-dark);"><?php echo $stats['active']; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Official CLM IDs</div><div class="kpi-value" style="color:var(--info);"><?php echo $stats['clm_ids']; ?></div><div class="kpi-meta">Format: CLM-YYYY-NNNN</div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Complete Profiles</div><div class="kpi-value"><?php echo $stats['complete']; ?></div><div class="kpi-meta">DOB &amp; Address filled</div></div></div>
</section>

<section class="card no-print">
  <h2 class="card-title">Search &amp; Multi-Criteria Filter</h2>
  <form method="GET" action="<?php echo e(url('modules/students/index.php')); ?>" class="filter-bar">
    <div class="filter-item" style="flex:2;">
      <label for="q" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Keyword</label>
      <input type="text" id="q" name="q" value="<?php echo e($search); ?>" placeholder="Student ID, Name, Guardian, Mobile, Email...">
    </div>
    <div class="filter-item">
      <label for="course_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Course</label>
      <select id="course_code" name="course_code">
        <option value="">All Courses</option>
        <?php foreach ($courses as $cr): ?>
          <option value="<?php echo e($cr['course_code']); ?>" <?php echo ($courseFilter === $cr['course_code']) ? 'selected' : ''; ?>>
            <?php echo e($cr['course_code'] . ' - ' . $cr['course_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-item">
      <label for="batch_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Batch</label>
      <select id="batch_code" name="batch_code">
        <option value="">All Batches</option>
        <?php foreach ($batches as $bt): ?>
          <option value="<?php echo e($bt['batch_code']); ?>" <?php echo ($batchFilter === $bt['batch_code']) ? 'selected' : ''; ?>>
            <?php echo e($bt['batch_code'] . ' - ' . $bt['batch_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-item" style="max-width:140px;">
      <label for="status" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Status</label>
      <select id="status" name="status">
        <option value="">All</option>
        <?php foreach ($allowedStatuses as $st): ?>
          <option value="<?php echo e($st); ?>" <?php echo ($statusFilter === $st) ? 'selected' : ''; ?>><?php echo e($st); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-item" style="max-width:150px;">
      <label for="completeness" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Profile</label>
      <select id="completeness" name="completeness">
        <option value="">All Profiles</option>
        <option value="complete" <?php echo ($completeness === 'complete') ? 'selected' : ''; ?>>Complete</option>
        <option value="incomplete" <?php echo ($completeness === 'incomplete') ? 'selected' : ''; ?>>Needs Info</option>
      </select>
    </div>
    <div class="filter-item" style="max-width:155px;">
      <label for="sort" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Sort By</label>
      <select id="sort" name="sort">
        <option value="newest" <?php echo ($sortKey === 'newest') ? 'selected' : ''; ?>>Newest First</option>
        <option value="code_asc" <?php echo ($sortKey === 'code_asc') ? 'selected' : ''; ?>>Student ID (A-Z)</option>
        <option value="name_asc" <?php echo ($sortKey === 'name_asc') ? 'selected' : ''; ?>>Name (A-Z)</option>
        <option value="adm_desc" <?php echo ($sortKey === 'adm_desc') ? 'selected' : ''; ?>>Admission Date</option>
      </select>
    </div>
    <div style="display:flex;gap:8px;">
      <button type="submit" class="btn btn-primary">Filter</button>
      <a href="<?php echo e(url('modules/students/index.php')); ?>" class="btn btn-secondary">Reset</a>
    </div>
  </form>
</section>

<section class="card">
  <h2 class="card-title">Registered Students (<?php echo count($students); ?>)</h2>

  <?php if (empty($students)): ?>
    <div class="empty-state">
      <h3>No Student Records Found</h3>
      <p>No students matched your current search criteria or none have been admitted yet.</p>
      <?php if ($canManage): ?>
        <a href="<?php echo e(url('modules/students/form.php')); ?>" class="btn btn-primary">+ Register New Student</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Student ID</th>
            <th>Student Name</th>
            <th>Course &amp; Batch</th>
            <th>Guardian Details</th>
            <th>Admission Date</th>
            <th>Status</th>
            <th class="no-print">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($students as $s): ?>
            <?php
              $hasAll = !empty($s['dob']) && trim((string) $s['address']) !== '';
            ?>
            <tr>
              <td>
                <strong><?php echo e($s['student_code']); ?></strong>
                <?php if (!empty($s['inquiry_code'])): ?>
                  <div style="font-size:0.72rem;color:var(--primary-dark);">From: <?php echo e($s['inquiry_code']); ?></div>
                <?php endif; ?>
              </td>
              <td>
                <div style="font-weight:600;color:var(--sidebar);"><?php echo e($s['student_name']); ?></div>
                <div style="font-size:0.75rem;color:var(--muted);">
                  <?php echo $hasAll ? '<span style="color:var(--success);font-weight:600;">Profile Complete</span>' : '<span style="color:var(--warning);font-weight:600;">Partial Profile</span>'; ?>
                  <?php if (!empty($s['email'])): ?>
                    &bull; <?php echo e($s['email']); ?>
                  <?php endif; ?>
                </div>
              </td>
              <td>
                <div style="font-weight:600;"><?php echo e($s['course_name'] ?: ($s['course_code'] ?: '—')); ?></div>
                <div style="font-size:0.76rem;color:var(--muted);">
                  <?php echo !empty($s['batch_code']) ? e($s['batch_code'] . ($s['batch_name'] ? ' - ' . $s['batch_name'] : '')) : 'Unassigned'; ?>
                </div>
              </td>
              <td>
                <div><?php echo e($s['guardian_name']); ?> <small style="color:var(--muted);">(<?php echo e($s['guardian_relationship'] ?: 'Parent'); ?>)</small></div>
                <div style="font-size:0.76rem;color:var(--muted);"><?php echo e($s['guardian_contact']); ?></div>
              </td>
              <td><?php echo e(formatDateDisplay($s['admission_date'])); ?></td>
              <td><span class="badge badge-<?php echo strtolower($s['status']); ?>"><?php echo e($s['status']); ?></span></td>
              <td class="no-print">
                <div class="btn-row">
                  <a href="<?php echo e(url('modules/students/profile.php?student_code=' . urlencode($s['student_code']))); ?>" class="btn btn-secondary btn-sm">Profile</a>
                  <a href="<?php echo e(url('modules/results/index.php?student_code=' . urlencode($s['student_code']))); ?>" class="btn btn-outline btn-sm">Results</a>
                  <?php if ($canManage): ?>
                    <a href="<?php echo e(url('modules/students/form.php?student_code=' . urlencode($s['student_code']))); ?>" class="btn btn-outline btn-sm">Edit</a>
                    <form method="POST" action="<?php echo e(url('modules/students/index.php')); ?>" style="display:inline;" data-confirm="Delete student <?php echo e($s['student_code'] . ' (' . $s['student_name'] . ')'); ?>? Records with test marks cannot be deleted.">
                      <?php echo csrfField(); ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="student_code" value="<?php echo e($s['student_code']); ?>">
                      <button type="submit" class="btn btn-danger-soft btn-sm">Delete</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
