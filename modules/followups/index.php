<?php
/**
 * ClassMate - Module E: Follow-up List, Upcoming/Overdue Display & History Timeline
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('followups', 'view');

$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$dueFilter = trim((string) ($_GET['due'] ?? ''));
$historyInquiry = strtoupper(trim((string) ($_GET['inquiry_code'] ?? '')));

$allowedStatuses = ['New', 'Active', 'Pending', 'Converted', 'Closed'];
$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(i.inquiry_code LIKE ? OR i.prospect_name LIKE ? OR i.mobile_number LIKE ? OR i.interested_course LIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($statusFilter !== '' && in_array($statusFilter, $allowedStatuses, true)) {
    $where[] = "i.inquiry_status = ?";
    $params[] = $statusFilter;
}
if ($dueFilter === 'overdue') {
    $where[] = "i.followup_date IS NOT NULL AND i.followup_date < CURDATE() AND i.inquiry_status NOT IN ('Converted', 'Closed')";
} elseif ($dueFilter === 'today') {
    $where[] = "i.followup_date = CURDATE() AND i.inquiry_status NOT IN ('Converted', 'Closed')";
} elseif ($dueFilter === 'upcoming') {
    $where[] = "i.followup_date > CURDATE() AND i.inquiry_status NOT IN ('Converted', 'Closed')";
}

$nextList = [];
$historyRows = [];
$inquiryOptions = [];
$overdueCount = 0;
$todayCount = 0;
$upcomingCount = 0;
$loadError = '';

try {
    $sqlNext = "SELECT i.inquiry_code, i.prospect_name, i.parent_contact, i.mobile_number,
                       i.interested_course, i.followup_date, i.inquiry_status,
                       (SELECT COUNT(*) FROM inquiry_followups f WHERE f.inquiry_code = i.inquiry_code) AS followup_count
                FROM inquiries i";
    if (!empty($where)) {
        $sqlNext .= ' WHERE ' . implode(' AND ', $where);
    }
    $sqlNext .= " ORDER BY (i.followup_date IS NULL) ASC, i.followup_date ASC, i.inquiry_code ASC";
    $stmtNext = $pdo->prepare($sqlNext);
    $stmtNext->execute($params);
    $nextList = $stmtNext->fetchAll();

    $today = date('Y-m-d');
    foreach ($nextList as $row) {
        if (!empty($row['followup_date']) && !in_array($row['inquiry_status'], ['Converted', 'Closed'], true)) {
            if ($row['followup_date'] < $today) {
                $overdueCount++;
            } elseif ($row['followup_date'] === $today) {
                $todayCount++;
            } else {
                $upcomingCount++;
            }
        }
    }

    $histSql = "SELECT f.id, f.inquiry_code, f.followup_note, f.next_followup_date, f.followup_status, f.created_at,
                       i.prospect_name, i.mobile_number
                FROM inquiry_followups f
                LEFT JOIN inquiries i ON i.inquiry_code = f.inquiry_code";
    $histParams = [];
    if ($historyInquiry !== '') {
        $histSql .= " WHERE f.inquiry_code = ?";
        $histParams[] = $historyInquiry;
    }
    $histSql .= " ORDER BY f.created_at DESC, f.id DESC";
    $stmtHist = $pdo->prepare($histSql);
    $stmtHist->execute($histParams);
    $historyRows = $stmtHist->fetchAll();

    $inquiryOptions = $pdo->query("SELECT inquiry_code, prospect_name FROM inquiries ORDER BY inquiry_code ASC")->fetchAll();
} catch (PDOException $e) {
    error_log('Follow-up schedule load error: ' . $e->getMessage());
    $loadError = 'Unable to load follow-up schedule right now.';
}

$pageTitle = 'Follow-up Schedule & History';
$activeNav = 'followups';
$breadcrumbs = ['Follow-ups'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Follow-up Schedule &amp; History</h1>
    <p class="page-subtitle">Track overdue, due-today, and upcoming prospect calls along with complete communication logs.</p>
  </div>
  <div class="header-actions no-print">
    <a href="<?php echo e(url('modules/inquiries/index.php')); ?>" class="btn btn-secondary">All Inquiries</a>
    <a href="<?php echo e(url('modules/followups/add.php')); ?>" class="btn btn-primary">+ Log Follow-up</a>
  </div>
</div>

<?php
$pageErrors = $loadError !== '' ? [$loadError] : [];
require __DIR__ . '/../../includes/flash.php';
?>

<section class="kpi-grid">
  <div class="kpi-card"><div><div class="kpi-label">Overdue Follow-ups</div><div class="kpi-value" style="color:var(--danger);"><?php echo $overdueCount; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Due Today</div><div class="kpi-value" style="color:var(--warning);"><?php echo $todayCount; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Upcoming Scheduled</div><div class="kpi-value" style="color:var(--primary-dark);"><?php echo $upcomingCount; ?></div></div></div>
  <div class="kpi-card"><div><div class="kpi-label">Total History Entries</div><div class="kpi-value"><?php echo count($historyRows); ?></div></div></div>
</section>

<section class="card no-print">
  <h2 class="card-title">Filter Follow-up Queue</h2>
  <form method="GET" action="<?php echo e(url('modules/followups/index.php')); ?>" class="filter-bar">
    <div class="filter-item" style="flex:2;">
      <label for="q" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Keyword</label>
      <input type="text" id="q" name="q" value="<?php echo e($search); ?>" placeholder="Inquiry ID, prospect, mobile, course...">
    </div>
    <div class="filter-item">
      <label for="status" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Status</label>
      <select id="status" name="status">
        <option value="">All Statuses</option>
        <?php foreach ($allowedStatuses as $st): ?>
          <option value="<?php echo e($st); ?>" <?php echo ($statusFilter === $st) ? 'selected' : ''; ?>><?php echo e($st); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-item">
      <label for="due" style="font-size:0.78rem;font-weight:600;color:var(--muted);display:block;margin-bottom:4px;">Schedule Window</label>
      <select id="due" name="due">
        <option value="">All Dates</option>
        <option value="overdue" <?php echo ($dueFilter === 'overdue') ? 'selected' : ''; ?>>Overdue</option>
        <option value="today" <?php echo ($dueFilter === 'today') ? 'selected' : ''; ?>>Due Today</option>
        <option value="upcoming" <?php echo ($dueFilter === 'upcoming') ? 'selected' : ''; ?>>Upcoming</option>
      </select>
    </div>
    <?php if ($historyInquiry !== ''): ?>
      <input type="hidden" name="inquiry_code" value="<?php echo e($historyInquiry); ?>">
    <?php endif; ?>
    <div style="display:flex;gap:8px;">
      <button type="submit" class="btn btn-primary">Apply</button>
      <a href="<?php echo e(url('modules/followups/index.php')); ?>" class="btn btn-secondary">Reset</a>
    </div>
  </form>
</section>

<section class="card">
  <h2 class="card-title">Next Follow-up List (<?php echo count($nextList); ?>)</h2>
  <?php if (empty($nextList)): ?>
    <div class="empty-state"><h3>No Scheduled Follow-ups Match</h3><p>Adjust your search filters or log a new inquiry.</p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Inquiry ID</th>
            <th>Prospect Name</th>
            <th>Mobile</th>
            <th>Interested Course</th>
            <th>Next Follow-up</th>
            <th>Logs</th>
            <th>Status</th>
            <th class="no-print">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php $todayStr = date('Y-m-d'); ?>
          <?php foreach ($nextList as $row): ?>
            <?php
              $fd = $row['followup_date'];
              $badgeTag = '';
              if ($fd && !in_array($row['inquiry_status'], ['Converted', 'Closed'], true)) {
                  if ($fd < $todayStr) {
                      $badgeTag = '<span class="badge badge-overdue">Overdue</span>';
                  } elseif ($fd === $todayStr) {
                      $badgeTag = '<span class="badge badge-today">Today</span>';
                  } else {
                      $badgeTag = '<span class="badge badge-upcoming">Upcoming</span>';
                  }
              }
            ?>
            <tr>
              <td><strong><a href="<?php echo e(url('modules/inquiries/view.php?code=' . urlencode($row['inquiry_code']))); ?>" style="text-decoration:none;"><?php echo e($row['inquiry_code']); ?></a></strong></td>
              <td><?php echo e($row['prospect_name']); ?></td>
              <td><?php echo e($row['mobile_number']); ?></td>
              <td><?php echo e($row['interested_course']); ?></td>
              <td><?php echo e(formatDateDisplay($fd)); ?> <?php echo $badgeTag; ?></td>
              <td><?php echo (int) $row['followup_count']; ?></td>
              <td><span class="badge badge-<?php echo strtolower($row['inquiry_status']); ?>"><?php echo e($row['inquiry_status']); ?></span></td>
              <td class="no-print">
                <div class="btn-row">
                  <a href="<?php echo e(url('modules/followups/add.php?inquiry_code=' . urlencode($row['inquiry_code']))); ?>" class="btn btn-primary btn-sm">+ Follow-up</a>
                  <a href="<?php echo e(url('modules/followups/index.php?inquiry_code=' . urlencode($row['inquiry_code']))); ?>#history-section" class="btn btn-secondary btn-sm">History</a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="card" id="history-section">
  <div class="card-header-flex">
    <h2 class="card-title">Complete Follow-up History Timeline (<?php echo count($historyRows); ?>)</h2>
    <form method="GET" action="<?php echo e(url('modules/followups/index.php')); ?>" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;" class="no-print">
      <select name="inquiry_code" style="min-width:220px;" onchange="this.form.submit()">
        <option value="">All Inquiries</option>
        <?php foreach ($inquiryOptions as $opt): ?>
          <option value="<?php echo e($opt['inquiry_code']); ?>" <?php echo ($historyInquiry === $opt['inquiry_code']) ? 'selected' : ''; ?>>
            <?php echo e($opt['inquiry_code'] . ' - ' . $opt['prospect_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
    </form>
  </div>

  <?php if (empty($historyRows)): ?>
    <div class="empty-state"><h3>No Follow-up History Found</h3><p>Add a follow-up entry to start building the timeline.</p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Inquiry ID</th>
            <th>Prospect Name</th>
            <th>Mobile</th>
            <th>Follow-up Notes</th>
            <th>Next Follow-up</th>
            <th>Status</th>
            <th>Logged On</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($historyRows as $hr): ?>
            <tr>
              <td><strong><?php echo e($hr['inquiry_code']); ?></strong></td>
              <td><?php echo e($hr['prospect_name'] ?: '—'); ?></td>
              <td><?php echo e($hr['mobile_number'] ?: '—'); ?></td>
              <td><?php echo e($hr['followup_note']); ?></td>
              <td><?php echo e(formatDateDisplay($hr['next_followup_date'])); ?></td>
              <td><span class="badge badge-<?php echo strtolower($hr['followup_status']); ?>"><?php echo e($hr['followup_status']); ?></span></td>
              <td><?php echo e(formatDateTimeDisplay($hr['created_at'])); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
