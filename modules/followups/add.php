<?php
/**
 * ClassMate - Module E: Add Follow-up Log & Auto-Update Inquiry Schedule
 */

require_once __DIR__ . '/../../config/auth.php';
requireAccess('followups', 'manage');

$allowedStatuses = ['New', 'Active', 'Pending', 'Converted', 'Closed'];
$flash = getFlash('followup_form');
$fieldErrors = $flash['field_errors'] ?? [];
$old = $flash['old'] ?? [];
$pageErrors = $flash['errors'] ?? [];

$selectedCode = strtoupper(trim((string) ($_GET['inquiry_code'] ?? $old['inquiry_code'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid or expired form submission.', [], [], [], 'followup_form');
        redirectTo('modules/followups/add.php');
    }

    $postCode = strtoupper(trim((string) ($_POST['inquiry_code'] ?? '')));
    $inqRow = null;
    if ($postCode !== '') {
        $chk = $pdo->prepare("SELECT inquiry_code, inquiry_date, prospect_name, inquiry_status FROM inquiries WHERE inquiry_code = ? LIMIT 1");
        $chk->execute([$postCode]);
        $inqRow = $chk->fetch();
    }

    $val = validateFollowupPayload($_POST, $allowedStatuses, $inqRow['inquiry_date'] ?? null);
    $input = $val['data'];
    $errors = $val['errors'];
    $fErrors = $val['field_errors'];

    if (!$inqRow && empty($fErrors['inquiry_code'])) {
        $msg = 'Selected Inquiry ID does not exist.';
        $errors[] = $msg;
        $fErrors['inquiry_code'] = $msg;
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            try {
                $ins = $pdo->prepare(
                    "INSERT INTO inquiry_followups (inquiry_code, followup_note, next_followup_date, followup_status)
                     VALUES (?, ?, ?, ?)"
                );
                $ins->execute([
                    $input['inquiry_code'],
                    $input['followup_note'],
                    $input['next_followup_date'],
                    $input['followup_status'],
                ]);

                $upd = $pdo->prepare(
                    "UPDATE inquiries
                     SET followup_date = ?, inquiry_status = ?
                     WHERE inquiry_code = ?"
                );
                $upd->execute([
                    $input['next_followup_date'],
                    $input['followup_status'],
                    $input['inquiry_code'],
                ]);
                $pdo->commit();
            } catch (Throwable $tx) {
                $pdo->rollBack();
                throw $tx;
            }

            setFlash('success', "Follow-up logged for {$input['inquiry_code']} ({$inqRow['prospect_name']}) and status updated to {$input['followup_status']}.");
            redirectTo('modules/followups/index.php?inquiry_code=' . urlencode($input['inquiry_code']));
        } catch (PDOException $e) {
            error_log('Follow-up save error: ' . $e->getMessage());
            $errors[] = 'Unable to save follow-up entry right now.';
        }
    }

    setFlash('error', '', $errors, $fErrors, $input, 'followup_form');
    redirectTo('modules/followups/add.php' . ($input['inquiry_code'] !== '' ? ('?inquiry_code=' . urlencode($input['inquiry_code'])) : ''));
}

$inquiries = $pdo->query("SELECT inquiry_code, prospect_name, parent_contact, mobile_number, interested_course, inquiry_date, followup_date, inquiry_status FROM inquiries ORDER BY inquiry_code ASC")->fetchAll();
$selectedInquiry = null;
foreach ($inquiries as $inq) {
    if ($inq['inquiry_code'] === $selectedCode) {
        $selectedInquiry = $inq;
        break;
    }
}

$values = [
    'inquiry_code'       => $old['inquiry_code'] ?? $selectedCode,
    'followup_note'      => $old['followup_note'] ?? '',
    'next_followup_date' => $old['next_followup_date'] ?? date('Y-m-d', strtotime('+2 days')),
    'followup_status'    => $old['followup_status'] ?? ($selectedInquiry['inquiry_status'] ?? 'Active'),
];

$pageTitle = 'Log Follow-up';
$activeNav = 'followups';
$breadcrumbs = [
    ['label' => 'Follow-ups', 'url' => url('modules/followups/index.php')],
    'Add Follow-up',
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Log Inquiry Follow-up</h1>
    <p class="page-subtitle">Record discussion notes, schedule the next follow-up call, and update the inquiry's follow-up status.</p>
  </div>
  <div class="header-actions">
    <a href="<?php echo e(url('modules/followups/index.php')); ?>" class="btn btn-secondary">Follow-up Schedule</a>
  </div>
</div>

<?php require __DIR__ . '/../../includes/flash.php'; ?>

<section class="card" style="max-width:860px;">
  <h2 class="card-title">Follow-up Form</h2>
  <form method="POST" action="<?php echo e(url('modules/followups/add.php')); ?>" novalidate>
    <?php echo csrfField(); ?>

    <div class="form-grid">
      <div class="form-group span-2">
        <label for="inquiry_code">Select Inquiry <span class="required">*</span></label>
        <select id="inquiry_code" name="inquiry_code" class="<?php echo fieldErrorClass($fieldErrors, 'inquiry_code'); ?>" required>
          <option value="">-- Choose Inquiry ID --</option>
          <?php foreach ($inquiries as $inq): ?>
            <option value="<?php echo e($inq['inquiry_code']); ?>" <?php echo ($values['inquiry_code'] === $inq['inquiry_code']) ? 'selected' : ''; ?>>
              <?php echo e($inq['inquiry_code'] . ' - ' . $inq['prospect_name'] . ' (' . $inq['interested_course'] . ' | ' . $inq['inquiry_status'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'inquiry_code'); ?>
      </div>

      <div class="form-group">
        <label for="next_followup_date">Next Follow-up Date <span class="required">*</span></label>
        <input type="date" id="next_followup_date" name="next_followup_date" class="<?php echo fieldErrorClass($fieldErrors, 'next_followup_date'); ?>" value="<?php echo e($values['next_followup_date']); ?>" required>
        <?php echo renderFieldError($fieldErrors, 'next_followup_date'); ?>
      </div>

      <div class="form-group">
        <label for="followup_status">Follow-up Status <span class="required">*</span></label>
        <select id="followup_status" name="followup_status" class="<?php echo fieldErrorClass($fieldErrors, 'followup_status'); ?>" required>
          <?php foreach ($allowedStatuses as $st): ?>
            <option value="<?php echo e($st); ?>" <?php echo ($values['followup_status'] === $st) ? 'selected' : ''; ?>><?php echo e($st); ?></option>
          <?php endforeach; ?>
        </select>
        <?php echo renderFieldError($fieldErrors, 'followup_status'); ?>
      </div>

      <div class="form-group span-2">
        <label for="followup_note">Follow-up Notes <span class="required">*</span></label>
        <textarea id="followup_note" name="followup_note" rows="3" maxlength="1000" class="<?php echo fieldErrorClass($fieldErrors, 'followup_note'); ?>" placeholder="Summarize call outcome, fee discussion, demo confirmation, or parent feedback..." required><?php echo e($values['followup_note']); ?></textarea>
        <?php echo renderFieldError($fieldErrors, 'followup_note'); ?>
      </div>
    </div>

    <div class="form-actions">
      <a href="<?php echo e(url('modules/followups/index.php')); ?>" class="btn btn-secondary">Cancel</a>
      <button type="submit" class="btn btn-primary">Save Follow-up &amp; Update Schedule</button>
    </div>
  </form>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
