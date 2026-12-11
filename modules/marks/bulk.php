<?php
/**
 * ClassMate - Module J: Bulk Marks Entry Matrix (PDO Prepared + Strict Validation + Duplicate Prevention)
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('marks', 'manage');

$flash = getFlash('marks_bulk');
$oldScores = $flash['old']['scores'] ?? [];
$oldRemarks = $flash['old']['remarks'] ?? [];
$fieldErrors = $flash['field_errors'] ?? [];
$pageErrors = $flash['errors'] ?? [];

$selectedTestCode = strtoupper(trim((string) ($_GET['test_code'] ?? $_POST['test_code'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.');
        redirectTo('modules/marks/bulk.php');
    }

    $testCode = strtoupper(trim((string) ($_POST['test_code'] ?? '')));
    $scoresPost = is_array($_POST['scores'] ?? null) ? $_POST['scores'] : [];
    $remarksPost = is_array($_POST['remarks'] ?? null) ? $_POST['remarks'] : [];

    $errors = [];
    $fErrors = [];
    $oldInput = ['scores' => $scoresPost, 'remarks' => $remarksPost];

    $tStmt = $pdo->prepare("SELECT test_code, test_name, batch_code, total_marks, status FROM tests WHERE test_code = ? LIMIT 1");
    $tStmt->execute([$testCode]);
    $testRow = $tStmt->fetch();

    if (!$testRow) {
        $errors[] = 'Selected Test does not exist.';
    } elseif ($testRow['status'] === 'Cancelled') {
        $errors[] = "Cannot submit bulk marks for Cancelled test {$testCode}.";
    } else {
        $tot = (int) $testRow['total_marks'];
        $toInsert = [];

        foreach ($scoresPost as $stuCodeRaw => $rawVal) {
            $stuCode = normalizeStudentCode((string) $stuCodeRaw);
            $valTrim = trim((string) $rawVal);
            if ($valTrim === '') {
                continue;
            }

            if (!preg_match('/^-?\d+$/', $valTrim)) {
                $msg = "Invalid marks '{$valTrim}' for student {$stuCode}: must be a whole integer.";
                $errors[] = $msg;
                $fErrors[$stuCode] = $msg;
                continue;
            }
            $obt = (int) $valTrim;
            if ($obt < 0) {
                $msg = "Marks for {$stuCode} cannot be negative ({$obt}).";
                $errors[] = $msg;
                $fErrors[$stuCode] = $msg;
                continue;
            }
            if ($obt > $tot) {
                $msg = "Marks for {$stuCode} ({$obt}) exceed Total Marks ({$tot}).";
                $errors[] = $msg;
                $fErrors[$stuCode] = $msg;
                continue;
            }

            $rem = trim((string) ($remarksPost[$stuCodeRaw] ?? ''));
            if (mb_strlen($rem) > 255) {
                $msg = "Remarks for {$stuCode} must not exceed 255 characters.";
                $errors[] = $msg;
                $fErrors[$stuCode] = $msg;
                continue;
            }

            $toInsert[] = [
                'student_code' => $stuCode,
                'obtained'     => $obt,
                'remarks'      => $rem !== '' ? $rem : null,
            ];
        }

        if (empty($errors) && empty($toInsert)) {
            $errors[] = 'Please enter at least one student marks score before submitting.';
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                try {
                    $chkStu = $pdo->prepare("SELECT student_code FROM students WHERE student_code = ? LIMIT 1");
                    $chkDup = $pdo->prepare("SELECT id FROM marks WHERE test_code = ? AND student_code = ? FOR UPDATE");
                    $ins = $pdo->prepare(
                        "INSERT INTO marks (test_code, student_code, obtained_marks, total_marks, validation_status, remarks)
                         VALUES (?, ?, ?, ?, 'Valid', ?)"
                    );

                    foreach ($toInsert as $item) {
                        $chkStu->execute([$item['student_code']]);
                        if (!$chkStu->fetchColumn()) {
                            $msg = "Student {$item['student_code']} does not exist in students table.";
                            $errors[] = $msg;
                            $fErrors[$item['student_code']] = $msg;
                            continue;
                        }
                        $chkDup->execute([$testCode, $item['student_code']]);
                        if ($chkDup->fetchColumn()) {
                            $msg = "Duplicate blocked: Student {$item['student_code']} already has marks in {$testCode}. Edit via Edit Marks.";
                            $errors[] = $msg;
                            $fErrors[$item['student_code']] = $msg;
                            continue;
                        }
                        $ins->execute([
                            $testCode,
                            $item['student_code'],
                            $item['obtained'],
                            $tot,
                            $item['remarks'],
                        ]);
                    }

                    if (!empty($errors)) {
                        $pdo->rollBack();
                    } else {
                        $pdo->commit();
                        $countSaved = count($toInsert);
                        setFlash('success', "Bulk marks saved cleanly for {$countSaved} student(s) in {$testRow['test_name']} ({$testCode}).");
                        redirectTo('modules/marks/bulk.php?test_code=' . urlencode($testCode));
                    }
                } catch (Throwable $tx) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $tx;
                }
            } catch (PDOException $e) {
                error_log('Bulk marks error: ' . $e->getMessage());
                $errors[] = 'Unable to save bulk marks right now.';
            }
        }
    }

    setFlash('error', '', $errors, $fErrors, $oldInput, 'marks_bulk');
    redirectTo('modules/marks/bulk.php?test_code=' . urlencode($testCode));
}

$tests = $pdo->query("SELECT * FROM tests ORDER BY test_date DESC, id DESC")->fetchAll();
if ($selectedTestCode === '' && !empty($tests)) {
    $selectedTestCode = $tests[0]['test_code'];
}
$selectedTest = null;
foreach ($tests as $t) {
    if ($t['test_code'] === $selectedTestCode) {
        $selectedTest = $t;
        break;
    }
}

$batchRoster = [];
$pendingCount = 0;
if ($selectedTest) {
    $rStmt = $pdo->prepare(
        "SELECT s.student_code, s.student_name, s.status AS student_status,
                m.id AS mark_id, m.obtained_marks, m.total_marks, m.validation_status, m.remarks
         FROM students s
         LEFT JOIN marks m ON m.student_code = s.student_code AND m.test_code = ?
         WHERE s.batch_code = ? OR m.id IS NOT NULL
         ORDER BY s.student_code ASC"
    );
    $rStmt->execute([$selectedTest['test_code'], $selectedTest['batch_code'] ?? '']);
    $batchRoster = $rStmt->fetchAll();
    foreach ($batchRoster as $br) {
        if ($br['mark_id'] === null) {
            $pendingCount++;
        }
    }
}

$pageTitle = 'Bulk Marks Matrix';
$activeNav = 'marks_bulk';
$breadcrumbs = ['Marks', 'Bulk Entry'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Bulk Marks Entry Matrix</h1>
    <p class="page-subtitle">Enter marks across an entire batch in one validated batch commit while preventing duplicates and out-of-range scores.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/marks/entry.php' . ($selectedTest ? ('?test_code=' . urlencode($selectedTest['test_code'])) : ''))); ?>" class="btn btn-secondary">Individual Entry</a>
    <a href="<?php echo e(url('modules/marks/edit.php' . ($selectedTest ? ('?test_code=' . urlencode($selectedTest['test_code'])) : ''))); ?>" class="btn btn-outline">Edit Saved Marks</a>
  </div>
</div>

<?php require __DIR__ . '/../../includes/flash.php'; ?>

<section class="card no-print">
  <form method="GET" action="<?php echo e(url('modules/marks/bulk.php')); ?>" class="filter-bar">
    <div class="filter-item" style="flex:2;">
      <label for="test_code" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Select Test</label>
      <select id="test_code" name="test_code" onchange="this.form.submit()">
        <?php if (empty($tests)): ?>
          <option value="">-- No Tests Available --</option>
        <?php else: ?>
          <?php foreach ($tests as $t): ?>
            <option value="<?php echo e($t['test_code']); ?>" <?php echo ($selectedTest && $selectedTest['test_code'] === $t['test_code']) ? 'selected' : ''; ?>>
              <?php echo e($t['test_code'] . ' - ' . $t['test_name'] . ' (' . $t['batch_name'] . ' | Max Marks: ' . $t['total_marks'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        <?php endif; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-primary">Load Batch Matrix</button>
  </form>
</section>

<?php if ($selectedTest): ?>
  <section class="card">
    <div class="card-header-flex">
      <div>
        <h2 class="card-title" style="margin-bottom:2px;">
          <?php echo e($selectedTest['test_code']); ?> &mdash; <?php echo e($selectedTest['test_name']); ?>
        </h2>
        <div style="font-size:0.8rem;color:var(--muted);">
          <?php echo e($selectedTest['course_name'] . ' | ' . $selectedTest['batch_name'] . ' | Total Marks: ' . $selectedTest['total_marks'] . ' | Pass: ' . $selectedTest['passing_marks']); ?>
        </div>
      </div>
      <span class="badge badge-teal"><?php echo $pendingCount; ?> pending / <?php echo count($batchRoster); ?> students</span>
    </div>

    <?php if (empty($batchRoster)): ?>
      <div class="empty-state">
        <h3>No Students Found for Batch</h3>
        <p>Enroll students into <?php echo e($selectedTest['batch_name']); ?> before recording marks.</p>
      </div>
    <?php else: ?>
      <form method="POST" action="<?php echo e(url('modules/marks/bulk.php?test_code=' . urlencode($selectedTest['test_code']))); ?>" novalidate>
        <?php echo csrfField(); ?>
        <input type="hidden" name="test_code" value="<?php echo e($selectedTest['test_code']); ?>">

        <div class="table-responsive">
          <table>
            <thead>
              <tr>
                <th>Student ID</th>
                <th>Student Name</th>
                <th>Total Marks</th>
                <th style="width:170px;">Obtained Marks</th>
                <th>Remarks</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($batchRoster as $r): ?>
                <?php
                  $sc = $r['student_code'];
                  $hasMark = $r['mark_id'] !== null;
                  $oldVal = $oldScores[$sc] ?? '';
                  $oldRem = $oldRemarks[$sc] ?? '';
                  $rowErr = $fieldErrors[$sc] ?? '';
                ?>
                <tr>
                  <td><strong><?php echo e($sc); ?></strong></td>
                  <td><?php echo e($r['student_name']); ?></td>
                  <td><?php echo (int) $selectedTest['total_marks']; ?></td>
                  <td>
                    <?php if ($hasMark): ?>
                      <strong><?php echo (int) $r['obtained_marks'] . ' / ' . (int) $selectedTest['total_marks']; ?></strong>
                    <?php else: ?>
                      <input type="text"
                             inputmode="numeric"
                             name="scores[<?php echo e($sc); ?>]"
                             data-max-marks="<?php echo (int) $selectedTest['total_marks']; ?>"
                             class="<?php echo $rowErr !== '' ? 'input-error' : ''; ?>"
                             value="<?php echo e($oldVal); ?>"
                             placeholder="0 - <?php echo (int) $selectedTest['total_marks']; ?>">
                      <?php if ($rowErr !== ''): ?>
                        <span class="field-error"><?php echo e($rowErr); ?></span>
                      <?php endif; ?>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($hasMark): ?>
                      <span style="color:var(--muted);"><?php echo e($r['remarks'] ?: '—'); ?></span>
                    <?php else: ?>
                      <input type="text" name="remarks[<?php echo e($sc); ?>]" value="<?php echo e($oldRem); ?>" placeholder="Optional notes" maxlength="255">
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($hasMark): ?>
                      <span class="badge badge-completed">Recorded</span>
                      <a href="<?php echo e(url('modules/marks/edit.php?test_code=' . urlencode($selectedTest['test_code']))); ?>" class="btn btn-outline btn-sm" style="margin-left:4px;">Edit</a>
                    <?php else: ?>
                      <span class="badge badge-pending">Pending</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php if ($pendingCount > 0): ?>
          <div class="form-actions">
            <a href="<?php echo e(url('modules/marks/report.php?test_code=' . urlencode($selectedTest['test_code']))); ?>" class="btn btn-secondary">View Analytics Report</a>
            <button type="submit" class="btn btn-primary">Save Pending Marks</button>
          </div>
        <?php endif; ?>
      </form>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
