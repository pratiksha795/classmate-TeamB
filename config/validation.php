<?php
/**
 * ClassMate - Comprehensive Server-Side Input Validation Engine (Team A)
 * Clean PDO validation helpers for every Team A module.
 */

function validatePersonName(string $value, string $label, string $fieldKey, array &$errors, array &$fieldErrors, int $maxLen = 120): string
{
    $clean = preg_replace('/\s+/', ' ', trim($value));
    if ($clean === '') {
        $msg = "{$label} is required.";
        $errors[] = $msg;
        $fieldErrors[$fieldKey] = $msg;
        return '';
    }
    if (mb_strlen($clean) < 2) {
        $msg = "{$label} must be at least 2 characters.";
        $errors[] = $msg;
        $fieldErrors[$fieldKey] = $msg;
        return $clean;
    }
    if (mb_strlen($clean) > $maxLen) {
        $msg = "{$label} must not exceed {$maxLen} characters.";
        $errors[] = $msg;
        $fieldErrors[$fieldKey] = $msg;
        return $clean;
    }
    if (!preg_match('/^[\p{L}\s.\'-]+$/u', $clean) || !preg_match('/\p{L}/u', $clean)) {
        $msg = "{$label} must contain letters and valid name characters only.";
        $errors[] = $msg;
        $fieldErrors[$fieldKey] = $msg;
    }
    return $clean;
}

function validatePhoneNumber(string $raw, string $label, string $fieldKey, array &$errors, array &$fieldErrors, bool $required = true): string
{
    $trimmed = trim($raw);
    if ($trimmed === '') {
        if ($required) {
            $msg = "{$label} is required.";
            $errors[] = $msg;
            $fieldErrors[$fieldKey] = $msg;
        }
        return '';
    }
    if (!preg_match('/^[0-9+\-\s()]+$/', $trimmed)) {
        $msg = "{$label} contains invalid characters.";
        $errors[] = $msg;
        $fieldErrors[$fieldKey] = $msg;
        return '';
    }
    $digits = preg_replace('/\D+/', '', $trimmed);
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
        $digits = substr($digits, 2);
    } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
        $digits = substr($digits, 1);
    }
    if (strlen($digits) < 10 || strlen($digits) > 15) {
        $msg = "{$label} must contain 10 to 15 digits.";
        $errors[] = $msg;
        $fieldErrors[$fieldKey] = $msg;
        return '';
    }
    if (preg_match('/^0+$/', $digits)) {
        $msg = "{$label} cannot be all zeros.";
        $errors[] = $msg;
        $fieldErrors[$fieldKey] = $msg;
        return '';
    }
    return $digits;
}

function validateStrictDate(string $value, string $label, string $fieldKey, bool $required, array &$errors, array &$fieldErrors): ?DateTime
{
    $clean = trim($value);
    if ($clean === '') {
        if ($required) {
            $msg = "{$label} is required.";
            $errors[] = $msg;
            $fieldErrors[$fieldKey] = $msg;
        }
        return null;
    }
    $d = DateTime::createFromFormat('!Y-m-d', $clean);
    if (!$d || $d->format('Y-m-d') !== $clean) {
        $msg = "Please enter a valid {$label} (YYYY-MM-DD).";
        $errors[] = $msg;
        $fieldErrors[$fieldKey] = $msg;
        return null;
    }
    return $d;
}

function validateOptionalEmail(string $email, string $fieldKey, array &$errors, array &$fieldErrors, bool $required = false): string
{
    $clean = trim($email);
    if ($clean === '') {
        if ($required) {
            $msg = 'Email Address is required.';
            $errors[] = $msg;
            $fieldErrors[$fieldKey] = $msg;
        }
        return '';
    }
    if (mb_strlen($clean) > 150) {
        $msg = 'Email Address must not exceed 150 characters.';
        $errors[] = $msg;
        $fieldErrors[$fieldKey] = $msg;
        return $clean;
    }
    if (!filter_var($clean, FILTER_VALIDATE_EMAIL)) {
        $msg = 'Email Address is not in a valid format.';
        $errors[] = $msg;
        $fieldErrors[$fieldKey] = $msg;
    }
    return $clean;
}

/**
 * Module B: Course Payload Validator
 */
function validateCoursePayload(array $post, bool $isEdit = false): array
{
    $errors = [];
    $fieldErrors = [];
    $allowedStatuses = ['Active', 'Inactive'];

    $data = [
        'course_code' => strtoupper(trim((string) ($post['course_code'] ?? ''))),
        'course_name' => preg_replace('/\s+/', ' ', trim((string) ($post['course_name'] ?? ''))),
        'description' => trim((string) ($post['description'] ?? '')),
        'duration'    => preg_replace('/\s+/', ' ', trim((string) ($post['duration'] ?? ''))),
        'fees'        => trim((string) ($post['fees'] ?? '')),
        'status'      => trim((string) ($post['status'] ?? 'Active')),
    ];

    if ($data['course_code'] === '') {
        $msg = 'Course Code is required (e.g. CRS-005).';
        $errors[] = $msg;
        $fieldErrors['course_code'] = $msg;
    } elseif (!preg_match('/^[A-Z0-9\-]{2,20}$/', $data['course_code'])) {
        $msg = 'Course Code must be 2–20 uppercase letters, numbers, or hyphens.';
        $errors[] = $msg;
        $fieldErrors['course_code'] = $msg;
    }

    if ($data['course_name'] === '') {
        $msg = 'Course Name is required.';
        $errors[] = $msg;
        $fieldErrors['course_name'] = $msg;
    } elseif (mb_strlen($data['course_name']) < 2 || mb_strlen($data['course_name']) > 120) {
        $msg = 'Course Name must be between 2 and 120 characters.';
        $errors[] = $msg;
        $fieldErrors['course_name'] = $msg;
    }

    if ($data['duration'] === '') {
        $msg = 'Course Duration is required (e.g. 6 Months).';
        $errors[] = $msg;
        $fieldErrors['duration'] = $msg;
    } elseif (mb_strlen($data['duration']) > 40) {
        $msg = 'Course Duration must not exceed 40 characters.';
        $errors[] = $msg;
        $fieldErrors['duration'] = $msg;
    }

    if ($data['fees'] === '' || !is_numeric($data['fees']) || (float) $data['fees'] < 0 || (float) $data['fees'] > 9999999.99) {
        $msg = 'Course Fees must be a valid non-negative amount.';
        $errors[] = $msg;
        $fieldErrors['fees'] = $msg;
    }

    if (mb_strlen($data['description']) > 1000) {
        $msg = 'Course Description must not exceed 1000 characters.';
        $errors[] = $msg;
        $fieldErrors['description'] = $msg;
    }

    if (!in_array($data['status'], $allowedStatuses, true)) {
        $msg = 'Invalid Course Status selected.';
        $errors[] = $msg;
        $fieldErrors['status'] = $msg;
    }

    return ['data' => $data, 'errors' => $errors, 'field_errors' => $fieldErrors];
}

/**
 * Module C: Batch Payload Validator
 */
function validateBatchPayload(array $post): array
{
    $errors = [];
    $fieldErrors = [];
    $allowedStatuses = ['Active', 'Inactive'];

    $data = [
        'batch_code'  => strtoupper(trim((string) ($post['batch_code'] ?? ''))),
        'batch_name'  => preg_replace('/\s+/', ' ', trim((string) ($post['batch_name'] ?? ''))),
        'course_code' => strtoupper(trim((string) ($post['course_code'] ?? ''))),
        'start_time'  => trim((string) ($post['start_time'] ?? '')),
        'end_time'    => trim((string) ($post['end_time'] ?? '')),
        'timing'      => trim((string) ($post['timing'] ?? '')),
        'capacity'    => trim((string) ($post['capacity'] ?? '')),
        'room'        => preg_replace('/\s+/', ' ', trim((string) ($post['room'] ?? ''))),
        'status'      => trim((string) ($post['status'] ?? 'Active')),
    ];

    if ($data['batch_code'] === '') {
        $msg = 'Batch Code is required (e.g. BAT-005).';
        $errors[] = $msg;
        $fieldErrors['batch_code'] = $msg;
    } elseif (!preg_match('/^[A-Z0-9\-]{2,20}$/', $data['batch_code'])) {
        $msg = 'Batch Code must be 2–20 uppercase letters, numbers, or hyphens.';
        $errors[] = $msg;
        $fieldErrors['batch_code'] = $msg;
    }

    if ($data['batch_name'] === '') {
        $msg = 'Batch Name is required.';
        $errors[] = $msg;
        $fieldErrors['batch_name'] = $msg;
    } elseif (mb_strlen($data['batch_name']) < 2 || mb_strlen($data['batch_name']) > 80) {
        $msg = 'Batch Name must be between 2 and 80 characters.';
        $errors[] = $msg;
        $fieldErrors['batch_name'] = $msg;
    }

    if ($data['course_code'] === '') {
        $msg = 'Course selection is required.';
        $errors[] = $msg;
        $fieldErrors['course_code'] = $msg;
    }

    $startOk = false;
    $endOk = false;
    if ($data['start_time'] === '') {
        $msg = 'Start Time is required.';
        $errors[] = $msg;
        $fieldErrors['start_time'] = $msg;
    } elseif (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $data['start_time'])) {
        $msg = 'Start Time must be a valid HH:MM time.';
        $errors[] = $msg;
        $fieldErrors['start_time'] = $msg;
    } else {
        $startOk = true;
    }

    if ($data['end_time'] === '') {
        $msg = 'End Time is required.';
        $errors[] = $msg;
        $fieldErrors['end_time'] = $msg;
    } elseif (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $data['end_time'])) {
        $msg = 'End Time must be a valid HH:MM time.';
        $errors[] = $msg;
        $fieldErrors['end_time'] = $msg;
    } else {
        $endOk = true;
    }

    if ($startOk && $endOk) {
        $sSec = strtotime($data['start_time']);
        $eSec = strtotime($data['end_time']);
        if ($eSec <= $sSec) {
            $msg = 'End Time must be later than Start Time.';
            $errors[] = $msg;
            $fieldErrors['end_time'] = $msg;
        } else {
            // Keep canonical readable timing string synchronized
            $data['timing'] = date('h:i A', $sSec) . ' - ' . date('h:i A', $eSec);
            $data['start_time'] = date('H:i:s', $sSec);
            $data['end_time'] = date('H:i:s', $eSec);
        }
    }

    if ($data['capacity'] === '' || filter_var($data['capacity'], FILTER_VALIDATE_INT) === false || (int) $data['capacity'] < 1 || (int) $data['capacity'] > 500) {
        $msg = 'Batch Capacity must be a whole number between 1 and 500.';
        $errors[] = $msg;
        $fieldErrors['capacity'] = $msg;
    }

    if ($data['room'] === '') {
        $msg = 'Classroom / Room is required.';
        $errors[] = $msg;
        $fieldErrors['room'] = $msg;
    } elseif (mb_strlen($data['room']) > 40) {
        $msg = 'Classroom / Room must not exceed 40 characters.';
        $errors[] = $msg;
        $fieldErrors['room'] = $msg;
    }

    if (!in_array($data['status'], $allowedStatuses, true)) {
        $msg = 'Invalid Batch Status selected.';
        $errors[] = $msg;
        $fieldErrors['status'] = $msg;
    }

    return ['data' => $data, 'errors' => $errors, 'field_errors' => $fieldErrors];
}

/**
 * Module D: Inquiry Payload Validator
 */
function validateInquiryPayload(
    array $post,
    array $allowedCourses,
    array $allowedSources,
    array $allowedStatuses,
    bool $allowLegacyFutureDate = false
): array {
    $errors = [];
    $fieldErrors = [];

    $data = [
        'prospect_name'     => '',
        'parent_contact'    => '',
        'mobile_raw'        => trim((string) ($post['mobile_number'] ?? '')),
        'mobile_number'     => '',
        'email'             => '',
        'interested_course' => trim((string) ($post['interested_course'] ?? '')),
        'inquiry_date'      => trim((string) ($post['inquiry_date'] ?? '')),
        'inquiry_source'    => trim((string) ($post['inquiry_source'] ?? '')),
        'followup_date'     => trim((string) ($post['followup_date'] ?? '')),
        'inquiry_status'    => trim((string) ($post['inquiry_status'] ?? 'New')),
        'remarks'           => trim((string) ($post['remarks'] ?? '')),
    ];

    $data['prospect_name'] = validatePersonName((string) ($post['prospect_name'] ?? ''), 'Prospect / Student Name', 'prospect_name', $errors, $fieldErrors);
    $data['parent_contact'] = validatePersonName((string) ($post['parent_contact'] ?? ''), 'Parent / Guardian Name', 'parent_contact', $errors, $fieldErrors);
    $data['mobile_number'] = validatePhoneNumber($data['mobile_raw'], 'Mobile Number', 'mobile_number', $errors, $fieldErrors, true);
    $data['email'] = validateOptionalEmail((string) ($post['email'] ?? ''), 'email', $errors, $fieldErrors, false);

    if ($data['interested_course'] === '') {
        $msg = 'Interested Course is required.';
        $errors[] = $msg;
        $fieldErrors['interested_course'] = $msg;
    } elseif (!empty($allowedCourses) && !in_array($data['interested_course'], $allowedCourses, true)) {
        $msg = 'Please select a valid Interested Course.';
        $errors[] = $msg;
        $fieldErrors['interested_course'] = $msg;
    }

    $todayObj = new DateTime('today');
    $inqDateObj = validateStrictDate($data['inquiry_date'], 'Inquiry Date', 'inquiry_date', true, $errors, $fieldErrors);
    if (!$allowLegacyFutureDate && $inqDateObj && $inqDateObj > $todayObj) {
        $msg = 'Inquiry Date cannot be in the future.';
        $errors[] = $msg;
        $fieldErrors['inquiry_date'] = $msg;
    }

    if ($data['inquiry_source'] === '') {
        $msg = 'Inquiry Source is required.';
        $errors[] = $msg;
        $fieldErrors['inquiry_source'] = $msg;
    } elseif (!in_array($data['inquiry_source'], $allowedSources, true)) {
        $msg = 'Please select a valid Inquiry Source.';
        $errors[] = $msg;
        $fieldErrors['inquiry_source'] = $msg;
    }

    $folDateObj = validateStrictDate($data['followup_date'], 'Follow-up Date', 'followup_date', false, $errors, $fieldErrors);
    if ($inqDateObj && $folDateObj && $folDateObj < $inqDateObj) {
        $msg = 'Follow-up Date cannot be earlier than Inquiry Date.';
        $errors[] = $msg;
        $fieldErrors['followup_date'] = $msg;
    }

    if (!in_array($data['inquiry_status'], $allowedStatuses, true)) {
        $msg = 'Please select a valid Inquiry Status.';
        $errors[] = $msg;
        $fieldErrors['inquiry_status'] = $msg;
    }

    if (mb_strlen($data['remarks']) > 500) {
        $msg = 'Remarks must not exceed 500 characters.';
        $errors[] = $msg;
        $fieldErrors['remarks'] = $msg;
    }

    return ['data' => $data, 'errors' => $errors, 'field_errors' => $fieldErrors];
}

/**
 * Module E: Follow-up Payload Validator
 */
function validateFollowupPayload(array $post, array $allowedStatuses, ?string $inquiryDate = null): array
{
    $errors = [];
    $fieldErrors = [];

    $data = [
        'inquiry_code'       => strtoupper(trim((string) ($post['inquiry_code'] ?? ''))),
        'followup_note'      => trim((string) ($post['followup_note'] ?? '')),
        'next_followup_date' => trim((string) ($post['next_followup_date'] ?? '')),
        'followup_status'    => trim((string) ($post['followup_status'] ?? 'Active')),
    ];

    if ($data['inquiry_code'] === '') {
        $msg = 'Please select an Inquiry ID.';
        $errors[] = $msg;
        $fieldErrors['inquiry_code'] = $msg;
    }

    if ($data['followup_note'] === '') {
        $msg = 'Follow-up Notes are required.';
        $errors[] = $msg;
        $fieldErrors['followup_note'] = $msg;
    } elseif (mb_strlen($data['followup_note']) < 3) {
        $msg = 'Follow-up Notes must be at least 3 characters.';
        $errors[] = $msg;
        $fieldErrors['followup_note'] = $msg;
    } elseif (mb_strlen($data['followup_note']) > 1000) {
        $msg = 'Follow-up Notes must not exceed 1000 characters.';
        $errors[] = $msg;
        $fieldErrors['followup_note'] = $msg;
    }

    $nextDateObj = validateStrictDate($data['next_followup_date'], 'Next Follow-up Date', 'next_followup_date', true, $errors, $fieldErrors);
    if ($nextDateObj && !empty($inquiryDate)) {
        $inqObj = DateTime::createFromFormat('!Y-m-d', $inquiryDate);
        if ($inqObj && $inqObj->format('Y-m-d') === $inquiryDate && $nextDateObj < $inqObj) {
            $msg = "Next Follow-up Date cannot be earlier than the Inquiry Date ({$inquiryDate}).";
            $errors[] = $msg;
            $fieldErrors['next_followup_date'] = $msg;
        }
    }

    if (!in_array($data['followup_status'], $allowedStatuses, true)) {
        $msg = 'Invalid Follow-up Status selected.';
        $errors[] = $msg;
        $fieldErrors['followup_status'] = $msg;
    }

    return ['data' => $data, 'errors' => $errors, 'field_errors' => $fieldErrors];
}

/**
 * Module F: Admission Payload Validator
 */
function validateAdmissionPayload(array $post, array $allowedRelationships): array
{
    $errors = [];
    $fieldErrors = [];

    $data = [
        'inquiry_code'          => strtoupper(trim((string) ($post['inquiry_code'] ?? ''))),
        'student_name'          => '',
        'dob'                   => trim((string) ($post['dob'] ?? '')),
        'address'               => trim((string) ($post['address'] ?? '')),
        'email'                 => '',
        'guardian_name'         => '',
        'guardian_relationship' => trim((string) ($post['guardian_relationship'] ?? 'Father')),
        'guardian_contact_raw'  => trim((string) ($post['guardian_contact'] ?? '')),
        'guardian_contact'      => '',
        'course_code'           => strtoupper(trim((string) ($post['course_code'] ?? ''))),
        'batch_code'            => strtoupper(trim((string) ($post['batch_code'] ?? ''))),
        'admission_date'        => trim((string) ($post['admission_date'] ?? date('Y-m-d'))),
    ];

    $data['student_name'] = validatePersonName((string) ($post['student_name'] ?? ''), 'Student Full Name', 'student_name', $errors, $fieldErrors);
    $data['guardian_name'] = validatePersonName((string) ($post['guardian_name'] ?? ''), 'Guardian / Parent Name', 'guardian_name', $errors, $fieldErrors);
    $data['guardian_contact'] = validatePhoneNumber($data['guardian_contact_raw'], 'Guardian Contact', 'guardian_contact', $errors, $fieldErrors, true);
    $data['email'] = validateOptionalEmail((string) ($post['email'] ?? ''), 'email', $errors, $fieldErrors, false);

    if (!in_array($data['guardian_relationship'], $allowedRelationships, true)) {
        $msg = 'Invalid Guardian Relationship selected.';
        $errors[] = $msg;
        $fieldErrors['guardian_relationship'] = $msg;
    }

    $todayObj = new DateTime('today');
    $dobObj = validateStrictDate($data['dob'], 'Date of Birth', 'dob', false, $errors, $fieldErrors);
    if ($dobObj) {
        $minDob = new DateTime('1920-01-01');
        if ($dobObj > $todayObj) {
            $msg = 'Date of Birth cannot be in the future.';
            $errors[] = $msg;
            $fieldErrors['dob'] = $msg;
        } elseif ($dobObj < $minDob) {
            $msg = 'Date of Birth cannot be earlier than 1920-01-01.';
            $errors[] = $msg;
            $fieldErrors['dob'] = $msg;
        }
    }

    $admObj = validateStrictDate($data['admission_date'], 'Admission Date', 'admission_date', true, $errors, $fieldErrors);
    if ($admObj && $admObj > $todayObj) {
        $msg = 'Admission Date cannot be in the future.';
        $errors[] = $msg;
        $fieldErrors['admission_date'] = $msg;
    }
    if ($dobObj && $admObj && $dobObj > $admObj) {
        $msg = 'Date of Birth cannot be later than Admission Date.';
        $errors[] = $msg;
        $fieldErrors['dob'] = $msg;
    }

    if ($data['course_code'] === '') {
        $msg = 'Please select a Course.';
        $errors[] = $msg;
        $fieldErrors['course_code'] = $msg;
    }

    if (mb_strlen($data['address']) > 255) {
        $msg = 'Residential Address must not exceed 255 characters.';
        $errors[] = $msg;
        $fieldErrors['address'] = $msg;
    }

    return ['data' => $data, 'errors' => $errors, 'field_errors' => $fieldErrors];
}

/**
 * Module G: Student Create / Update Payload Validator (supports CLM-YYYY-NNNN & legacy STU-XXX)
 */
function validateStudentPayload(
    array $post,
    array $allowedRelationships,
    array $allowedStatuses,
    bool $requireStudentCode = false
): array {
    $errors = [];
    $fieldErrors = [];

    $data = [
        'id_mode'               => ($post['id_mode'] ?? 'auto') === 'custom' ? 'custom' : 'auto',
        'student_code'          => normalizeStudentCode((string) ($post['student_code'] ?? '')),
        'student_name'          => '',
        'dob'                   => trim((string) ($post['dob'] ?? '')),
        'address'               => trim((string) ($post['address'] ?? '')),
        'email'                 => '',
        'guardian_name'         => '',
        'guardian_relationship' => trim((string) ($post['guardian_relationship'] ?? 'Father')),
        'guardian_contact_raw'  => trim((string) ($post['guardian_contact'] ?? '')),
        'guardian_contact'      => '',
        'course_code'           => strtoupper(trim((string) ($post['course_code'] ?? ''))),
        'batch_code'            => strtoupper(trim((string) ($post['batch_code'] ?? ''))),
        'admission_date'        => trim((string) ($post['admission_date'] ?? date('Y-m-d'))),
        'status'                => trim((string) ($post['status'] ?? 'Active')),
    ];

    if ($requireStudentCode) {
        if ($data['student_code'] === '') {
            $msg = 'Student ID is required.';
            $errors[] = $msg;
            $fieldErrors['student_code'] = $msg;
        } elseif (!isValidStudentCodeFormat($data['student_code'])) {
            $msg = 'Student ID must follow format CLM-YYYY-NNNN (or existing STU-XXX).';
            $errors[] = $msg;
            $fieldErrors['student_code'] = $msg;
        }
    }

    $data['student_name'] = validatePersonName((string) ($post['student_name'] ?? ''), 'Student Full Name', 'student_name', $errors, $fieldErrors);
    $data['guardian_name'] = validatePersonName((string) ($post['guardian_name'] ?? ''), 'Guardian Name', 'guardian_name', $errors, $fieldErrors);
    $data['guardian_contact'] = validatePhoneNumber($data['guardian_contact_raw'], 'Guardian Contact', 'guardian_contact', $errors, $fieldErrors, true);
    $data['email'] = validateOptionalEmail((string) ($post['email'] ?? ''), 'email', $errors, $fieldErrors, false);

    if (!in_array($data['guardian_relationship'], $allowedRelationships, true)) {
        $msg = 'Invalid Guardian Relationship selected.';
        $errors[] = $msg;
        $fieldErrors['guardian_relationship'] = $msg;
    }

    if (!in_array($data['status'], $allowedStatuses, true)) {
        $msg = 'Invalid Enrollment Status selected.';
        $errors[] = $msg;
        $fieldErrors['status'] = $msg;
    }

    $todayObj = new DateTime('today');
    $dobObj = validateStrictDate($data['dob'], 'Date of Birth', 'dob', false, $errors, $fieldErrors);
    if ($dobObj) {
        $minDob = new DateTime('1920-01-01');
        if ($dobObj > $todayObj) {
            $msg = 'Date of Birth cannot be in the future.';
            $errors[] = $msg;
            $fieldErrors['dob'] = $msg;
        } elseif ($dobObj < $minDob) {
            $msg = 'Date of Birth cannot be earlier than 1920-01-01.';
            $errors[] = $msg;
            $fieldErrors['dob'] = $msg;
        }
    }

    $admObj = validateStrictDate($data['admission_date'], 'Admission Date', 'admission_date', true, $errors, $fieldErrors);
    if ($admObj && $admObj > $todayObj) {
        $msg = 'Admission Date cannot be in the future.';
        $errors[] = $msg;
        $fieldErrors['admission_date'] = $msg;
    }
    if ($dobObj && $admObj && $dobObj > $admObj) {
        $msg = 'Date of Birth cannot be later than Admission Date.';
        $errors[] = $msg;
        $fieldErrors['dob'] = $msg;
    }

    if ($data['course_code'] === '') {
        $msg = 'Please select a Course.';
        $errors[] = $msg;
        $fieldErrors['course_code'] = $msg;
    }

    if (mb_strlen($data['address']) > 255) {
        $msg = 'Address must not exceed 255 characters.';
        $errors[] = $msg;
        $fieldErrors['address'] = $msg;
    }

    return ['data' => $data, 'errors' => $errors, 'field_errors' => $fieldErrors];
}

/**
 * Module H: Teacher & Batch Assignment Validators
 */
function validateTeacherPayload(array $post): array
{
    $errors = [];
    $fieldErrors = [];
    $allowedStatuses = ['Active', 'Inactive'];

    $data = [
        'teacher_code' => strtoupper(trim((string) ($post['teacher_code'] ?? ''))),
        'teacher_name' => '',
        'contact_raw'  => trim((string) ($post['contact'] ?? '')),
        'contact'      => '',
        'email'        => '',
        'subject'      => preg_replace('/\s+/', ' ', trim((string) ($post['subject'] ?? ''))),
        'availability' => preg_replace('/\s+/', ' ', trim((string) ($post['availability'] ?? ''))),
        'status'       => trim((string) ($post['status'] ?? 'Active')),
    ];

    if ($data['teacher_code'] === '') {
        $msg = 'Teacher Code is required.';
        $errors[] = $msg;
        $fieldErrors['teacher_code'] = $msg;
    } elseif (!preg_match('/^[A-Z0-9\-]{2,20}$/', $data['teacher_code'])) {
        $msg = 'Teacher Code must be 2–20 uppercase letters, numbers, or hyphens.';
        $errors[] = $msg;
        $fieldErrors['teacher_code'] = $msg;
    }

    $data['teacher_name'] = validatePersonName((string) ($post['teacher_name'] ?? ''), 'Teacher Full Name', 'teacher_name', $errors, $fieldErrors);
    $data['contact'] = validatePhoneNumber($data['contact_raw'], 'Phone Number', 'contact', $errors, $fieldErrors, true);
    $data['email'] = validateOptionalEmail((string) ($post['email'] ?? ''), 'email', $errors, $fieldErrors, true);

    if ($data['subject'] === '') {
        $msg = 'Primary Subject / Specialization is required.';
        $errors[] = $msg;
        $fieldErrors['subject'] = $msg;
    } elseif (mb_strlen($data['subject']) > 100) {
        $msg = 'Subject must not exceed 100 characters.';
        $errors[] = $msg;
        $fieldErrors['subject'] = $msg;
    }

    if ($data['availability'] === '') {
        $msg = 'Availability Schedule is required.';
        $errors[] = $msg;
        $fieldErrors['availability'] = $msg;
    } elseif (mb_strlen($data['availability']) > 100) {
        $msg = 'Availability must not exceed 100 characters.';
        $errors[] = $msg;
        $fieldErrors['availability'] = $msg;
    }

    if (!in_array($data['status'], $allowedStatuses, true)) {
        $msg = 'Invalid Teacher Status selected.';
        $errors[] = $msg;
        $fieldErrors['status'] = $msg;
    }

    return ['data' => $data, 'errors' => $errors, 'field_errors' => $fieldErrors];
}

/**
 * Module I: Test Payload Validator
 */
function validateTestPayload(array $post): array
{
    $errors = [];
    $fieldErrors = [];
    $allowedStatuses = ['Scheduled', 'Completed', 'Cancelled'];

    $data = [
        'test_name'        => preg_replace('/\s+/', ' ', trim((string) ($post['test_name'] ?? ''))),
        'course_code'      => strtoupper(trim((string) ($post['course_code'] ?? ''))),
        'batch_code'       => strtoupper(trim((string) ($post['batch_code'] ?? ''))),
        'test_date'        => trim((string) ($post['test_date'] ?? '')),
        'total_marks'      => trim((string) ($post['total_marks'] ?? '')),
        'passing_marks'    => trim((string) ($post['passing_marks'] ?? '')),
        'duration_minutes' => trim((string) ($post['duration_minutes'] ?? '60')),
        'status'           => trim((string) ($post['status'] ?? 'Scheduled')),
        'description'      => trim((string) ($post['description'] ?? '')),
    ];

    if ($data['test_name'] === '') {
        $msg = 'Test Name is required.';
        $errors[] = $msg;
        $fieldErrors['test_name'] = $msg;
    } elseif (mb_strlen($data['test_name']) > 120) {
        $msg = 'Test Name must not exceed 120 characters.';
        $errors[] = $msg;
        $fieldErrors['test_name'] = $msg;
    }

    if ($data['course_code'] === '') {
        $msg = 'Course selection is required.';
        $errors[] = $msg;
        $fieldErrors['course_code'] = $msg;
    }

    if ($data['batch_code'] === '') {
        $msg = 'Batch selection is required.';
        $errors[] = $msg;
        $fieldErrors['batch_code'] = $msg;
    }

    validateStrictDate($data['test_date'], 'Test Date', 'test_date', true, $errors, $fieldErrors);

    $totalOk = false;
    $totInt = 0;
    if ($data['total_marks'] === '' || filter_var($data['total_marks'], FILTER_VALIDATE_INT) === false) {
        $msg = 'Total Marks must be a whole number.';
        $errors[] = $msg;
        $fieldErrors['total_marks'] = $msg;
    } else {
        $totInt = (int) $data['total_marks'];
        if ($totInt < 1 || $totInt > 1000) {
            $msg = 'Total Marks must be between 1 and 1000.';
            $errors[] = $msg;
            $fieldErrors['total_marks'] = $msg;
        } else {
            $totalOk = true;
        }
    }

    if ($data['passing_marks'] === '' || filter_var($data['passing_marks'], FILTER_VALIDATE_INT) === false) {
        $msg = 'Passing Marks must be a whole number.';
        $errors[] = $msg;
        $fieldErrors['passing_marks'] = $msg;
    } else {
        $passInt = (int) $data['passing_marks'];
        if ($passInt < 1) {
            $msg = 'Passing Marks must be at least 1.';
            $errors[] = $msg;
            $fieldErrors['passing_marks'] = $msg;
        } elseif ($totalOk && $passInt > $totInt) {
            $msg = "Passing Marks ({$passInt}) cannot exceed Total Marks ({$totInt}).";
            $errors[] = $msg;
            $fieldErrors['passing_marks'] = $msg;
        }
    }

    if ($data['duration_minutes'] === '' || filter_var($data['duration_minutes'], FILTER_VALIDATE_INT) === false || (int) $data['duration_minutes'] < 5 || (int) $data['duration_minutes'] > 600) {
        $msg = 'Test Duration must be between 5 and 600 minutes.';
        $errors[] = $msg;
        $fieldErrors['duration_minutes'] = $msg;
    }

    if (!in_array($data['status'], $allowedStatuses, true)) {
        $msg = 'Invalid Test Status selected.';
        $errors[] = $msg;
        $fieldErrors['status'] = $msg;
    }

    if (mb_strlen($data['description']) > 500) {
        $msg = 'Description must not exceed 500 characters.';
        $errors[] = $msg;
        $fieldErrors['description'] = $msg;
    }

    return ['data' => $data, 'errors' => $errors, 'field_errors' => $fieldErrors];
}
