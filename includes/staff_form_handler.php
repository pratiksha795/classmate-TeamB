<?php
/**
 * Shared handler for Teaching, Office, and Support Staff registration forms.
 */
function handle_staff_registration(mysqli $conn, string $staffType, array $defaultDesignations): array
{
    $message = "";
    $messageType = "";
    $old = [
        'staff_name' => '',
        'designation' => '',
        'contact_number' => '',
        'email' => '',
        'joining_date' => date('Y-m-d'),
        'status' => 'Active'
    ];

    // Fetch designations matching this staff type from DB
    $designations = $defaultDesignations;
    $dStmt = mysqli_prepare($conn, "SELECT designation_name FROM designations WHERE staff_type = ? ORDER BY designation_name ASC");
    if ($dStmt) {
        mysqli_stmt_bind_param($dStmt, "s", $staffType);
        mysqli_stmt_execute($dStmt);
        $dRes = mysqli_stmt_get_result($dStmt);
        $dbList = [];
        while ($dRow = mysqli_fetch_assoc($dRes)) {
            $dbList[] = $dRow['designation_name'];
        }
        if (!empty($dbList)) {
            $designations = $dbList;
        }
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $old['staff_name'] = trim($_POST['staff_name'] ?? '');
        $old['designation'] = trim($_POST['designation'] ?? '');
        $old['contact_number'] = trim($_POST['contact_number'] ?? '');
        $old['email'] = trim($_POST['email'] ?? '');
        $old['joining_date'] = trim($_POST['joining_date'] ?? '');
        $old['status'] = trim($_POST['status'] ?? 'Active');

        if (!verify_csrf()) {
            $message = "Invalid form submission. Please try again.";
            $messageType = "error";
        } elseif (!preg_match("/^[A-Za-z.\s]{2,100}$/", $old['staff_name'])) {
            $message = "Please enter a valid staff name (2-100 letters, spaces, or dots).";
            $messageType = "error";
        } elseif ($old['designation'] === '' || strlen($old['designation']) > 100) {
            $message = "Please select or enter a valid designation.";
            $messageType = "error";
        } elseif (!preg_match("/^[0-9]{10}$/", $old['contact_number'])) {
            $message = "Contact number must be exactly 10 digits.";
            $messageType = "error";
        } elseif ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
            $message = "Please enter a valid email address.";
            $messageType = "error";
        } elseif (!is_valid_date($old['joining_date'])) {
            $message = "Please select a valid joining date.";
            $messageType = "error";
        } elseif (!in_array($old['status'], ["Active", "Inactive"], true)) {
            $message = "Invalid staff status selected.";
            $messageType = "error";
        } else {
            // Check duplicate contact number
            $dupStmt = mysqli_prepare($conn, "SELECT staff_id FROM staff WHERE contact_number = ? LIMIT 1");
            mysqli_stmt_bind_param($dupStmt, "s", $old['contact_number']);
            mysqli_stmt_execute($dupStmt);
            $dupRes = mysqli_stmt_get_result($dupStmt);

            if (mysqli_num_rows($dupRes) > 0) {
                $message = "A staff member with this contact number already exists.";
                $messageType = "error";
            } else {
                $emailParam = $old['email'] !== '' ? $old['email'] : null;
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO staff (staff_name, designation, staff_type, contact_number, email, joining_date, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                mysqli_stmt_bind_param(
                    $stmt,
                    "sssssss",
                    $old['staff_name'],
                    $old['designation'],
                    $staffType,
                    $old['contact_number'],
                    $emailParam,
                    $old['joining_date'],
                    $old['status']
                );

                if (mysqli_stmt_execute($stmt)) {
                    // Ensure designation exists in designations master table
                    $insDesig = mysqli_prepare($conn, "INSERT IGNORE INTO designations (designation_name, staff_type) VALUES (?, ?)");
                    if ($insDesig) {
                        mysqli_stmt_bind_param($insDesig, "ss", $old['designation'], $staffType);
                        mysqli_stmt_execute($insDesig);
                    }
                    $message = $staffType . " Staff added successfully!";
                    $messageType = "success";
                    $old = [
                        'staff_name' => '',
                        'designation' => '',
                        'contact_number' => '',
                        'email' => '',
                        'joining_date' => date('Y-m-d'),
                        'status' => 'Active'
                    ];
                } else {
                    $message = "Error saving staff details: " . mysqli_error($conn);
                    $messageType = "error";
                }
            }
        }
    }

    return [
        'message' => $message,
        'messageType' => $messageType,
        'old' => $old,
        'designations' => $designations
    ];
}
?>
