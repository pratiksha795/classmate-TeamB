<?php
/**
 * ClassMate - Reusable Flash & Error Alert Renderer
 */

$globalFlash = getFlash('global');
$scopedFlash = $flashData ?? ($flash ?? [
    'type'         => '',
    'message'      => '',
    'errors'       => [],
    'field_errors' => [],
    'old'          => [],
]);
$pageErrors = $pageErrors ?? [];
$pageSuccess = $pageSuccess ?? '';
$pageWarning = $pageWarning ?? '';

$renderBanner = static function (string $ftype, string $msg): void {
    $cls = 'alert-info';
    $prefix = 'Notice:';
    if ($ftype === 'success') {
        $cls = 'alert-success';
        $prefix = 'Success:';
    } elseif ($ftype === 'warning') {
        $cls = 'alert-warning';
        $prefix = 'Warning:';
    } elseif ($ftype === 'error') {
        $cls = 'alert-error';
        $prefix = 'Error:';
    }
    echo '<div class="alert ' . $cls . '" role="status"><strong>' . $prefix . '</strong> ' . e($msg) . '</div>';
};

if (!empty($globalFlash['message'])) {
    $renderBanner((string) ($globalFlash['type'] ?: 'info'), (string) $globalFlash['message']);
}
if (!empty($scopedFlash['message']) && $scopedFlash['message'] !== ($globalFlash['message'] ?? '')) {
    $renderBanner((string) ($scopedFlash['type'] ?: 'info'), (string) $scopedFlash['message']);
}

if ($pageSuccess !== '') {
    $renderBanner('success', $pageSuccess);
}

if ($pageWarning !== '') {
    $renderBanner('warning', $pageWarning);
}

$combinedErrors = array_values(array_unique(array_merge($globalFlash['errors'] ?? [], $scopedFlash['errors'] ?? [], $pageErrors)));
if (!empty($combinedErrors)) {
    echo '<div class="alert alert-error" role="alert">';
    echo '<strong>Please resolve the following issue(s):</strong>';
    echo '<ul>';
    foreach ($combinedErrors as $errMsg) {
        echo '<li>' . e($errMsg) . '</li>';
    }
    echo '</ul></div>';
}
