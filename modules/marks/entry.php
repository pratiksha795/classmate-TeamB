<?php
/**
 * ClassMate - Module J: Individual Marks Entry & Student-wise Marks Lookup
 * Strictly enforces 0 <= obtained <= total_marks and prevents duplicate student marks for the same test.
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('marks', 'manage');

$flash = getFlash('marks_entry');
$fieldErrors = $flash['field_errors'] ?? [];
$old = $flash['old'] ?? [];
$pageErrors = $flash['errors'] ?? [];

$selectedTestCode = strtoupper(trim((string) ($_GET['test_code'] ?? $old['test_code'] ?? '')));
$selectedStudentCode = normalizeStudentCode((string) ($_GET['student_code'] ?? $old['student_code'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.');
        redirectTo('modules/marks/entry.php');
    }

    $testCode = strtoupper(trim((string) ($_POST['test_code'] ?? '')));
    $studentCode = normalizeStudentCode((string) ($_POST['student_code'] ?? ''));
    $rawMarks = trim((string) ($_POST['obtained_marks'] ?? ''));
    $remarks = trim((string) ($_POST['remarks'] ?? ''));

    $errors = [];
    $fErrors = [];
    $oldInput = [
        'test_code'      => $testCode,
        'student_code'   => $studentCode,
        'obtained_marks' => $rawMarks,
        'remarks'        => $remarks,
    ];

    if ($testCode === '') {
        $msg = 'Please select a Test.';
        $errors[] = $msg;
        $fErrors['test_code'] = $msg;
    }
    if ($studentCode === '') {
        $msg = 'Please select a Student.';
        $errors[] = $msg;
        $fErrors['student_code'] = $msg;
    }
    if ($rawMarks === '') {
        $msg = 'Obtained Marks is required.';
        $errors[] = $msg;
        $fErrors['obtained_marks'] = $msg;
    } elseif (!preg_match('/^-?\d+$/', $rawMarks)) {
        $msg = 'Obtained Marks must be a whole integer number.';
        $errors[] = $msg;
        $fErrors['obtained_marks'] = $msg;
    }
    if (mb_strlen($remarks) > 255) {
        $msg = 'Remarks must not exceed 255 characters.';
        $errors[] = $msg;
        $fErrors['remarks'] = $msg;
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            try {
                $tStmt = $pdo->prepare("SELECT test_code, test_name, total_marks, status FROM tests WHERE test_code = ? LIMIT 1");
                $tStmt->execute([$testCode]);
                $testRow = $tStmt->fetch();
                if (!$testRow) {
                    $msg = "Selected Test '{$testCode}' does not exist.";
                    $errors[] = $msg;
                    $fErrors['test_code'] = $msg;
                } elseif ($testRow['status'] === 'Cancelled') {
                    $msg = "Cannot enter marks for a Cancelled test ({$testCode}).";
                    $errors[] = $msg;
                    $fErrors['test_code'] = $msg;
                }

                $sStmt = $pdo->prepare("SELECT student_code, student_name, status FROM students WHERE student_code = ? LIMIT 1");
                $sStmt->execute([$studentCode]);
                $stuRow = $sStmt->fetch();
                if (!$stuRow) {
                    $msg = "Selected Student '{$studentCode}' does not exist.";
                    $errors[] = $msg;
                    $fErrors['student_code'] = $msg;
                }

                if ($testRow) {
                    $obt = (int) $rawMarks;
                    $tot = (int) $testRow['total_marks'];
                    if ($obt < 0) {
                        $msg = 'Obtained marks cannot be negative.';
                        $errors[] = $msg;
                        $fErrors['obtained_marks'] = $msg;
                    } elseif ($obt > $tot) {
                        $msg = "Obtained marks ({$obt}) cannot exceed Total Marks ({$tot}) for {$testRow['test_name']}.";
                        $errors[] = $msg;
                        $fErrors['obtained_marks'] = $msg;
                    }
                }

                // Prevent duplicate marks for same test + student
                $dupStmt = $pdo->prepare("SELECT id, obtained_marks FROM marks WHERE test_code = ? AND student_code = ? FOR UPDATE");
                $dupStmt->execute([$testCode, $studentCode]);
                if ($dupRow = $dupStmt->fetch()) {
                    $msg = "Duplicate entry blocked: Student {$studentCode} already has marks ({$dupRow['obtained_marks']}) for Test {$testCode}. Please use Edit Marks to modify it.";
                    $errors[] = $msg;
                    $fErrors['student_code'] = $msg;
                }

                if (!empty($errors)) {
                    $pdo->rollBack();
                } else {
                    $ins = $pdo->prepare(
                        "INSERT INTO marks (test_code, student_code, obtained_marks, total_marks, validation_status, remarks)
                         VALUES (?, ?, ?, ?, 'Valid', ?)"
                    );
                    $ins->execute([
                        $testCode,
                        $studentCode,
                        (int) $rawMarks,
                        (int) $testRow['total_marks'],
                        $remarks !== '' ? $remarks : null,
                    ]);

                    $pdo->commit();
                    setFlash(
                        'success',
                        "Marks saved: {$stuRow['student_name']} ({$studentCode}) scored {$rawMarks} / {$testRow['total_marks']} in {$testRow['test_name']} ({$testCode})."
                    );
                    redirectTo('modules/marks/entry.php?test_code=' . urlencode($testCode));
                }
            } catch (Throwable $tx) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $tx;
            }
        } catch (PDOException $e) {
            error_log('Individual marks entry error: ' . $e->getMessage());
            $errors[] = 'Unable to save marks right now.';
        }
    }

    setFlash('error', '', $errors, $fErrors, $oldInput, 'marks_entry');
    redirectTo('modules/marks/entry.php?test_code=' . urlencode($testCode) . '&student_code=' . urlencode($studentCode));
}

$tests = $pdo->query("SELECT * FROM tests ORDER BY test_date DESC, id DESC")->fetchAll();
$students = $pdo->query("SELECT student_code, student_name, batch_code, status FROM students ORDER BY student_code ASC")->fetchAll();

if ($selectedTestCode === '' && !empty($tests)) {
    $selectedTestCode = $tests[0]['test_code'];
}
$activeTest = null;
foreach ($tests as $t) {
    if ($t['test_code'] === $selectedTestCode) {
        $activeTest = $t;
        break;
    }
}

$pendingBatchStudents = [];
if ($activeTest && !empty($activeTest['batch_code'])) {
    $pStmt = $pdo->prepare(
        "SELECT s.student_code, s.student_name, s.guardian_contact
         FROM students s
         WHERE s.batch_code = ?
           AND s.status = 'Active'
           AND NOT EXISTS (
               SELECT 1 FROM marks m WHERE m.test_code = ? AND m.student_code = s.student_code
           )
         ORDER BY s.student_code ASC"
    );
    $pStmt->execute([$activeTest['batch_code'], $activeTest['test_code']]);
    $pendingBatchStudents = $pStmt->fetchAll();
}

$studentFilter = normalizeStudentCode((string) ($_GET['lookup_student'] ?? ''));
$stuMarksRows = [];
$mSql = "SELECT m.*, s.student_name, t.test_name, t.test_date, t.total_marks AS test_total_marks
         FROM marks m
         LEFT JOIN students s ON s.student_code = m.student_code
         LEFT JOIN tests t ON t.test_code = m.test_code";
$mParams = [];
if ($studentFilter !== '') {
    $mSql .= " WHERE m.student_code = ?";
    $mParams[] = $studentFilter;
}
$mSql .= " ORDER BY m.updated_at DESC, m.id DESC LIMIT 20";
$mStmt = $pdo->prepare($mSql);
$mStmt->execute($mParams);
foreach ($mStmt->fetchAll() as $raw) {
    $stuMarksRows[] = enrichResultRow($raw);
}

$values = [
    'test_code'      => $old['test_code'] ?? $selectedTestCode,
    'student_code'   => $old['student_code'] ?? $selectedStudentCode,
    'obtained_marks' => $old['obtained_marks'] ?? '',
    'remarks'        => $old['remarks'] ?? '',
];

$pageTitle = 'Individual Marks Entry';
$activeNav = 'marks_entry';
$breadcrumbs = ['Marks', 'Individual Entry'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Individual Marks Entry</h1>
    <p class="page-subtitle">Record single student assessment marks with strict range (<code>0..Total Marks</code>) and duplicate-entry validation.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/marks/bulk.php' . ($activeTest ? ('?test_code=' . urlencode($activeTest['test_code'])) : ''))); ?>" class="btn btn-outline">Bulk Marks Matrix</a>
    <a href="<?php echo e(url('modules/marks/edit.php')); ?>" class="btn btn-secondary">Edit Saved Marks</a>
  </div>
</div>

<?php require __DIR__ . '/../../includes/flash.php'; ?>

<div class="dashboard-grid-2">
  <section class="card">
    <h2 class="card-title">Enter Marks for Student</h2>
    <form method="POST" action="<?php echo e(url('modules/marks/entry.php')); ?>" novalidate>
      <?php echo csrfField(); ?>

      <div class="form-grid">
        <div class="form-group span-2">
          <label for="test_code">Select Assessment / Test <span class="required">*</span></label>
          <select id="test_code" name="test_code" class="<?php echo fieldErrorClass($fieldErrors, 'test_code'); ?>" required onchange="syncMaxMarksHint(this)">
            <option value="">-- Choose Test --</option>
            <?php foreach ($tests as $t): ?>
              <option value="<?php echo e($t['test_code']); ?>" data-total="<?php echo (int) $t['total_marks']; ?>" <?php echo ($values['test_code'] === $t['test_code']) ? 'selected' : ''; ?>>
                <?php echo e($t['test_code'] . ' - ' . $t['test_name'] . ' (Max: ' . $t['total_marks'] . ' | ' . $t['batch_name'] . ')'); ?>
              </option>
            <?php endforeach; ?>
          </select>
          <?php echo renderFieldError($fieldErrors, 'test_code'); ?>
        </div>

        <div class="form-group span-2">
          <label for="student_code">Select Student <span class="required">*</span></label>
          <select id="student_code" name="student_code" class="<?php echo fieldErrorClass($fieldErrors, 'student_code'); ?>" required>
            <option value="">-- Choose Valid Student --</option>
            <?php foreach ($students as $s): ?>
              <option value="<?php echo e($s['student_code']); ?>" <?php echo ($values['student_code'] === $s['student_code']) ? 'selected' : ''; ?>>
                <?php echo e($s['student_code'] . ' - ' . $s['student_name'] . ($s['batch_code'] ? (' [' . $s['batch_code'] . ']') : '')); ?>
              </option>
            <?php endforeach; ?>
          </select>
          <?php echo renderFieldError($fieldErrors, 'student_code'); ?>
        </div>

        <div class="form-group">
          <label for="obtained_marks">Obtained Marks <span class="required">*</span></label>
          <input type="number" id="obtained_marks" name="obtained_marks"
                 min="0" max="<?php echo $activeTest ? (int) $activeTest['total_marks'] : 1000; ?>"
                 data-max-marks="<?php echo $activeTest ? (int) $activeTest['total_marks'] : 1000; ?>"
                 class="<?php echo fieldErrorClass($fieldErrors, 'obtained_marks'); ?>"
                 value="<?php echo e($values['obtained_marks']); ?>" placeholder="0 to Max Marks" required>
          <span class="form-hint" id="maxMarksHint">
            Allowed range: 0 to <?php echo $activeTest ? (int) $activeTest['total_marks'] : 'Total Marks'; ?>
          </span>
          <?php echo renderFieldError($fieldErrors, 'obtained_marks'); ?>
        </div>

        <div class="form-group">
          <label for="remarks">Remarks (Optional)</label>
          <input type="text" id="remarks" name="remarks" class="<?php echo fieldErrorClass($fieldErrors, 'remarks'); ?>" value="<?php echo e($values['remarks']); ?>" placeholder="e.g. Good conceptual accuracy" maxlength="255">
          <?php echo renderFieldError($fieldErrors, 'remarks'); ?>
        </div>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save Marks Entry</button>
      </div>
    </form>
  </section>

  <section class="card">
    <div class="card-header-flex">
      <h2 class="card-title">Pending Roster <?php echo $activeTest ? ('(' . e($activeTest['test_code']) . ')') : ''; ?></h2>
      <?php if ($activeTest): ?>
        <a href="<?php echo e(url('modules/marks/entry.php?test_code=' . urlencode($activeTest['test_code']))); ?>" class="btn btn-secondary btn-sm">Refresh</a>
      <?php endif; ?>
    </div>
    <?php if (empty($pendingBatchStudents)): ?>
      <div class="empty-state" style="padding:24px;">
        <h3>All Batch Students Graded</h3>
        <p>Every active student in <?php echo e($activeTest['batch_name'] ?? 'this batch'); ?> has marks recorded for this test.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table>
          <thead><tr><th>Student ID</th><th>Student Name</th><th>Guardian Contact</th><th>Quick Pick</th></tr></thead>
          <tbody>
            <?php foreach ($pendingBatchStudents as $ps): ?>
              <tr>
                <td><strong><?php echo e($ps['student_code']); ?></strong></td>
                <td><?php echo e($ps['student_name']); ?></td>
                <td><?php echo e($ps['guardian_contact']); ?></td>
                <td>
                  <button type="button" class="btn btn-outline btn-sm" onclick="pickPendingStudent('<?php echo e($ps['student_code']); ?>')">Select</button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <div class="card-header-flex">
    <h2 class="card-title">Student-wise &amp; Recent Marks Entries</h2>
    <form method="GET" action="<?php echo e(url('modules/marks/entry.php')); ?>" style="display:flex;gap:8px;flex-wrap:wrap;" class="no-print">
      <input type="hidden" name="test_code" value="<?php echo e($selectedTestCode); ?>">
      <select name="lookup_student" style="width:auto;min-width:220px;">
        <option value="">All Recent Students</option>
        <?php foreach ($students as $s): ?>
          <option value="<?php echo e($s['student_code']); ?>" <?php echo ($studentFilter === $s['student_code']) ? 'selected' : ''; ?>>
            <?php echo e($s['student_code'] . ' - ' . $s['student_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-secondary btn-sm">View Student Marks</button>
      <?php if ($studentFilter !== ''): ?>
        <a href="<?php echo e(url('modules/marks/entry.php?test_code=' . urlencode($selectedTestCode))); ?>" class="btn btn-outline btn-sm">Reset</a>
      <?php endif; ?>
    </form>
  </div>

  <?php if (empty($stuMarksRows)): ?>
    <div class="empty-state" style="padding:20px;">No marks recorded yet for this selection.</div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Test</th>
            <th>Student</th>
            <th>Obtained / Total</th>
            <th>Percentage</th>
            <th>Grade / Result</th>
            <th>Remarks</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($stuMarksRows as $mr): ?>
            <tr>
              <td><strong><?php echo e($mr['test_code']); ?></strong><br><small style="color:var(--muted);"><?php echo e($mr['test_name']); ?></small></td>
              <td><strong><?php echo e($mr['student_code']); ?></strong><br><small><?php echo e($mr['student_name']); ?></small></td>
              <td><strong><?php echo $mr['obtained_int'] . ' / ' . $mr['total_int']; ?></strong></td>
              <td><?php echo $mr['percentage'] !== null ? ($mr['percentage'] . '%') : '—'; ?></td>
              <td><span class="badge badge-<?php echo strtolower($mr['result_label']); ?>">Grade <?php echo e($mr['grade'] . ' (' . $mr['result_label'] . ')'); ?></span></td>
              <td><?php echo e($mr['remarks'] ?: '—'); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<script>
function syncMaxMarksHint(sel) {
  var opt = sel.options[sel.selectedIndex];
  var maxVal = opt ? opt.getAttribute('data-total') : '';
  var inp = document.getElementById('obtained_marks');
  var hint = document.getElementById('maxMarksHint');
  if (inp && maxVal) {
    inp.max = maxVal;
    inp.setAttribute('data-max-marks', maxVal);
  }
  if (hint && maxVal) {
    hint.textContent = 'Allowed range: 0 to ' + maxVal;
  }
}
function pickPendingStudent(code) {
  var sel = document.getElementById('student_code');
  var inp = document.getElementById('obtained_marks');
  if (sel) {
    sel.value = code;
  }
  if (inp) {
    inp.focus();
  }
}
</script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
