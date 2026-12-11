<?php
/**
 * ClassMate - Module D: Inquiry List, Search, Filters & Safe Delete
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('inquiries', 'view');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    requireAccess('inquiries', 'manage');
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.');
        redirectTo('modules/inquiries/index.php');
    }

    $delCode = strtoupper(trim((string) ($_POST['inquiry_code'] ?? '')));
    if ($delCode === '') {
        setFlash('error', 'No inquiry selected for deletion.');
        redirectTo('modules/inquiries/index.php');
    }

    try {
        $chk = $pdo->prepare("SELECT inquiry_status FROM inquiries WHERE inquiry_code = ? LIMIT 1");
        $chk->execute([$delCode]);
        $row = $chk->fetch();

        if (!$row) {
            setFlash('error', "Inquiry {$delCode} was not found.");
            redirectTo('modules/inquiries/index.php');
        }

        $stuChk = $pdo->prepare("SELECT student_code FROM students WHERE inquiry_code = ? LIMIT 1");
        $stuChk->execute([$delCode]);
        $linkedStu = $stuChk->fetchColumn();

        if ($row['inquiry_status'] === 'Converted' || $linkedStu) {
            setFlash('warning', "Cannot delete inquiry {$delCode} because it has already been converted to student admission" . ($linkedStu ? " ({$linkedStu})" : '') . '.');
            redirectTo('modules/inquiries/index.php');
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM inquiry_followups WHERE inquiry_code = ?")->execute([$delCode]);
            $pdo->prepare("DELETE FROM inquiries WHERE inquiry_code = ? LIMIT 1")->execute([$delCode]);
            $pdo->commit();
        } catch (Throwable $tx) {
            $pdo->rollBack();
            throw $tx;
        }

        setFlash('success', "Inquiry {$delCode} and its follow-up logs have been safely removed.");
    } catch (PDOException $e) {
        error_log('Inquiry delete error: ' . $e->getMessage());
        setFlash('error', 'Unable to delete inquiry record right now.');
    }
    redirectTo('modules/inquiries/index.php');
}

$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$courseFilter = trim((string) ($_GET['course'] ?? ''));
$sourceFilter = trim((string) ($_GET['source'] ?? ''));
$fromDate = trim((string) ($_GET['from_date'] ?? ''));
$toDate = trim((string) ($_GET['to_date'] ?? ''));

$allowedStatuses = ['New', 'Active', 'Pending', 'Converted', 'Closed'];
$allowedSources = ['Website', 'Referral', 'Walk-in', 'Social Media', 'Phone Call', 'Advertisement'];

$errors = [];
$fromValid = true;
$toValid = true;
if ($fromDate !== '') {
    $d = DateTime::createFromFormat('Y-m-d', $fromDate);
    if (!$d || $d->format('Y-m-d') !== $fromDate) {
        $errors[] = 'From Date must be a valid YYYY-MM-DD date.';
        $fromValid = false;
    }
}
if ($toDate !== '') {
    $d = DateTime::createFromFormat('Y-m-d', $toDate);
    if (!$d || $d->format('Y-m-d') !== $toDate) {
        $errors[] = 'To Date must be a valid YYYY-MM-DD date.';
        $toValid = false;
    }
}
if ($fromDate !== '' && $toDate !== '' && $fromValid && $toValid && $fromDate > $toDate) {
    $errors[] = 'From Date cannot be later than To Date.';
}

$where = [];
$params = [];
if ($search !== '') {
    $where[] = "(i.inquiry_code LIKE ? OR i.prospect_name LIKE ? OR i.parent_contact LIKE ? OR i.mobile_number LIKE ? OR i.interested_course LIKE ? OR COALESCE(i.email, '') LIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like, $like);
}
if ($statusFilter !== '' && in_array($statusFilter, $allowedStatuses, true)) {
    $where[] = "i.inquiry_status = ?";
    $params[] = $statusFilter;
}
if ($courseFilter !== '') {
    $where[] = "i.interested_course = ?";
    $params[] = $courseFilter;
}
if ($sourceFilter !== '' && in_array($sourceFilter, $allowedSources, true)) {
    $where[] = "i.inquiry_source = ?";
    $params[] = $sourceFilter;
}
if ($fromDate !== '' && $fromValid) {
    $where[] = "i.inquiry_date >= ?";
    $params[] = $fromDate;
}
if ($toDate !== '' && $toValid) {
    $where[] = "i.inquiry_date <= ?";
    $params[] = $toDate;
}

$inquiries = [];
$courseOptions = [];
$counts = ['total' => 0, 'New' => 0, 'Active' => 0, 'Pending' => 0, 'Converted' => 0];

try {
    $statRows = $pdo->query("SELECT inquiry_status, COUNT(*) AS cnt FROM inquiries GROUP BY inquiry_status")->fetchAll();
    foreach ($statRows as $sr) {
        $counts['total'] += (int) $sr['cnt'];
        if (isset($counts[$sr['inquiry_status']])) {
            $counts[$sr['inquiry_status']] = (int) $sr['cnt'];
        }
    }

    $courseOptions = $pdo->query("SELECT DISTINCT interested_course FROM inquiries ORDER BY interested_course ASC")->fetchAll(PDO::FETCH_COLUMN);

    if (empty($errors)) {
        $sql = "SELECT i.*,
                       (SELECT COUNT(*) FROM inquiry_followups f WHERE f.inquiry_code = i.inquiry_code) AS followup_count
                FROM inquiries i";
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY i.inquiry_date DESC, i.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $inquiries = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    error_log('Inquiry list load error: ' . $e->getMessage());
    $errors[] = 'Unable to load inquiry records from database.';
}

$canManage = canAccess('inquiries', 'manage');
$pageTitle = 'Inquiry Management';
$activeNav = 'inquiries';
$breadcrumbs = ['Inquiries'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Inquiry Management</h1>
    <p class="page-subtitle">Capture prospect leads, filter by status/date/source, track follow-ups, and convert to student admissions.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/followups/index.php')); ?>" class="btn btn-secondary">Follow-up Schedule</a>
    <?php if ($canManage): ?>
      <a href="<?php echo e(url('modules/inquiries/form.php')); ?>" class="btn btn-primary">+ New Inquiry</a>
    <?php endif; ?>
  </div>
</div>

<?php
$pageErrors = $errors;
require __DIR__ . '/../../includes/flash.php';
?>

<section class="kpi-grid">
  <div class="kpi-card"><div><div class="kpi-label">Total Inquiries</div><div class="kpi-value"><?php echo $counts['total']; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">New</div><div class="kpi-value" style="color:var(--info);"><?php echo $counts['New']; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Active / Pending</div><div class="kpi-value" style="color:var(--warning);"><?php echo $counts['Active'] + $counts['Pending']; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Converted</div><div class="kpi-value" style="color:var(--success);"><?php echo $counts['Converted']; ?></div></div></div>
</section>

<section class="card no-print">
  <h2 class="card-title">Search &amp; Multi-Criteria Filter</h2>
  <form method="GET" action="<?php echo e(url('modules/inquiries/index.php')); ?>">
    <div class="form-grid-3">
      <div class="form-group">
        <label for="q">Keyword Search</label>
        <input type="text" id="q" name="q" value="<?php echo e($search); ?>" placeholder="ID, prospect, parent, mobile, course...">
      </div>
      <div class="form-group">
        <label for="status">Inquiry Status</label>
        <select id="status" name="status">
          <option value="">All Statuses</option>
          <?php foreach ($allowedStatuses as $st): ?>
            <option value="<?php echo e($st); ?>" <?php echo ($statusFilter === $st) ? 'selected' : ''; ?>><?php echo e($st); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="course">Interested Course</label>
        <select id="course" name="course">
          <option value="">All Courses</option>
          <?php foreach ($courseOptions as $co): ?>
            <option value="<?php echo e($co); ?>" <?php echo ($courseFilter === $co) ? 'selected' : ''; ?>><?php echo e($co); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="source">Inquiry Source</label>
        <select id="source" name="source">
          <option value="">All Sources</option>
          <?php foreach ($allowedSources as $src): ?>
            <option value="<?php echo e($src); ?>" <?php echo ($sourceFilter === $src) ? 'selected' : ''; ?>><?php echo e($src); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="from_date">From Inquiry Date</label>
        <input type="date" id="from_date" name="from_date" value="<?php echo e($fromDate); ?>">
      </div>
      <div class="form-group">
        <label for="to_date">To Inquiry Date</label>
        <input type="date" id="to_date" name="to_date" value="<?php echo e($toDate); ?>">
      </div>
    </div>
    <div class="form-actions">
      <a href="<?php echo e(url('modules/inquiries/index.php')); ?>" class="btn btn-secondary">Reset Filters</a>
      <button type="submit" class="btn btn-primary">Search Inquiries</button>
    </div>
  </form>
</section>

<section class="card">
  <div class="card-header-flex">
    <h2 class="card-title">Inquiry Records (<?php echo count($inquiries); ?>)</h2>
  </div>

  <?php if (empty($inquiries)): ?>
    <div class="empty-state">
      <h3>No Inquiries Found</h3>
      <p>No inquiries match your selected filters or none have been captured yet.</p>
      <?php if ($canManage): ?>
        <a href="<?php echo e(url('modules/inquiries/form.php')); ?>" class="btn btn-primary">+ Create First Inquiry</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Inquiry ID</th>
            <th>Prospect &amp; Parent</th>
            <th>Contact</th>
            <th>Course &amp; Source</th>
            <th>Inquiry Date</th>
            <th>Follow-up</th>
            <th>Status</th>
            <th class="no-print">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($inquiries as $inq): ?>
            <tr>
              <td>
                <strong><a href="<?php echo e(url('modules/inquiries/view.php?code=' . urlencode($inq['inquiry_code']))); ?>" style="text-decoration:none;"><?php echo e($inq['inquiry_code']); ?></a></strong>
              </td>
              <td>
                <div style="font-weight:600;color:var(--sidebar);"><?php echo e($inq['prospect_name']); ?></div>
                <div style="font-size:0.76rem;color:var(--muted);">Parent: <?php echo e($inq['parent_contact']); ?></div>
              </td>
              <td>
                <div><?php echo e($inq['mobile_number']); ?></div>
                <?php if (!empty($inq['email'])): ?>
                  <div style="font-size:0.75rem;color:var(--muted);"><?php echo e($inq['email']); ?></div>
                <?php endif; ?>
              </td>
              <td>
                <div><?php echo e($inq['interested_course']); ?></div>
                <div style="font-size:0.75rem;color:var(--muted);">Via <?php echo e($inq['inquiry_source']); ?> &bull; <?php echo (int) $inq['followup_count']; ?> log(s)</div>
              </td>
              <td><?php echo e(formatDateDisplay($inq['inquiry_date'])); ?></td>
              <td><?php echo e(formatDateDisplay($inq['followup_date'])); ?></td>
              <td><span class="badge badge-<?php echo strtolower($inq['inquiry_status']); ?>"><?php echo e($inq['inquiry_status']); ?></span></td>
              <td class="no-print">
                <div class="btn-row">
                  <a href="<?php echo e(url('modules/inquiries/view.php?code=' . urlencode($inq['inquiry_code']))); ?>" class="btn btn-secondary btn-sm">Details</a>
                  <?php if ($canManage): ?>
                    <a href="<?php echo e(url('modules/inquiries/form.php?code=' . urlencode($inq['inquiry_code']))); ?>" class="btn btn-outline btn-sm">Edit</a>
                    <?php if ($inq['inquiry_status'] !== 'Converted'): ?>
                      <a href="<?php echo e(url('modules/admissions/index.php?inquiry_code=' . urlencode($inq['inquiry_code']))); ?>" class="btn btn-primary btn-sm">Admit</a>
                      <form method="POST" action="<?php echo e(url('modules/inquiries/index.php')); ?>" style="display:inline;" data-confirm="Delete inquiry <?php echo e($inq['inquiry_code'] . ' (' . $inq['prospect_name'] . ')'); ?>? This also removes its follow-up logs.">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="inquiry_code" value="<?php echo e($inq['inquiry_code']); ?>">
                        <button type="submit" class="btn btn-danger-soft btn-sm">Delete</button>
                      </form>
                    <?php endif; ?>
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
