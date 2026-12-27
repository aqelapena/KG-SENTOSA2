<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
require __DIR__ . '/../includes/user_auth.php';
require_once __DIR__ . '/../config/database.php';

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['feedback_csrf'])) {
    $_SESSION['feedback_csrf'] = bin2hex(random_bytes(32));
}

// Retrieve settled/reviewed issues belonging only to the logged-in resident (UC-03 Security)
$eligibleStatuses = ['Approved', 'Resolved', 'Settled'];
$issueStmt = $conn->prepare(
    "SELECT id, fname, address, contact, issue_type, description, status, decision_date, admin_remarks, created_at
     FROM issues
     WHERE user_id = ?
       AND status IN ('Approved', 'Resolved', 'Settled')
     ORDER BY COALESCE(decision_date, created_at) DESC, id DESC"
);
$issueStmt->bind_param('i', $current_user_id);
$issueStmt->execute();
$settledIssues = $issueStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$issueStmt->close();

$settledById = [];
foreach ($settledIssues as $item) {
    $settledById[(int)$item['id']] = $item;
}

$hasSettled = count($settledIssues) > 0;

$errors = [];
$form = [
    'issue_id' => isset($_GET['issue_id']) ? (int)$_GET['issue_id'] : ($hasSettled ? (int)$settledIssues[0]['id'] : 0),
    'submission_type' => '',
    'rating' => 0,
    'comments' => '',
];

if ($form['issue_id'] > 0 && !isset($settledById[$form['issue_id']])) {
    $form['issue_id'] = $hasSettled ? (int)$settledIssues[0]['id'] : 0;
}

$allowedTypes = ['Feedback', 'Follow-up Complaint'];
$successData = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string)($_POST['csrf'] ?? '');
    $form['issue_id'] = filter_var($_POST['issue_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
    $form['submission_type'] = trim((string)($_POST['submission_type'] ?? ''));
    $form['rating'] = filter_var($_POST['rating'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
    $form['comments'] = trim((string)($_POST['comments'] ?? ''));

    if (!hash_equals($_SESSION['feedback_csrf'], $csrf)) {
        $errors['general'] = 'Invalid security token. Please refresh the page and try again.';
    } elseif (!$hasSettled) {
        $errors['general'] = 'No settled complaints available for feedback.';
    } else {
        if ($form['issue_id'] < 1 || !isset($settledById[$form['issue_id']])) {
            $errors['issue_id'] = 'Please select a valid settled issue report from your account.';
        }

        if (!in_array($form['submission_type'], $allowedTypes, true)) {
            $errors['submission_type'] = 'Submission type is required.';
        }

        if ($form['rating'] < 1 || $form['rating'] > 5) {
            $errors['rating'] = 'Rating is required (1 to 5 stars).';
        }

        if ($form['comments'] === '') {
            $errors['comments'] = 'Detailed comments / follow-up details are required.';
        } elseif (mb_strlen($form['comments']) > 3000) {
            $errors['comments'] = 'Comments must be 3,000 characters or fewer.';
        }

        // Optional supporting attachment (max 5 MB: JPG, PNG, WEBP, PDF)
        $attachmentPath = null;
        if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['attachment'];
            $maxBytes = 5 * 1024 * 1024;

            if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
                $errors['attachment'] = 'File exceeds 5MB size limit.';
            } elseif ($file['error'] !== UPLOAD_ERR_OK) {
                $errors['attachment'] = 'Attachment upload failed. Please try again.';
            } elseif ($file['size'] > $maxBytes) {
                $sizeMb = number_format($file['size'] / (1024 * 1024), 1);
                $errors['attachment'] = "File exceeds 5MB size limit ({$sizeMb} MB).";
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);
                $allowedMimes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    'application/pdf' => 'pdf',
                ];

                if (!isset($allowedMimes[$mime])) {
                    $errors['attachment'] = 'Unsupported file format. Please upload JPG, PNG, WEBP, or PDF.';
                } else {
                    $uploadDir = dirname(__DIR__) . '/uploads/feedback';
                    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
                        $errors['attachment'] = 'Unable to prepare upload folder.';
                    } else {
                        $safeName = 'fb_' . bin2hex(random_bytes(8)) . '.' . $allowedMimes[$mime];
                        $targetPath = $uploadDir . '/' . $safeName;
                        if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                            $attachmentPath = 'uploads/feedback/' . $safeName;
                        } else {
                            $errors['attachment'] = 'Unable to save the uploaded attachment.';
                        }
                    }
                }
            }
        }

        if (empty($errors)) {
            $status = 'Open';
            $insert = $conn->prepare(
                "INSERT INTO feedback (issue_id, user_id, submission_type, rating, comments, attachment_path, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $insert->bind_param(
                'iisisss',
                $form['issue_id'],
                $current_user_id,
                $form['submission_type'],
                $form['rating'],
                $form['comments'],
                $attachmentPath,
                $status
            );

            if ($insert->execute()) {
                $newId = (int)$insert->insert_id;
                $insert->close();
                $_SESSION['feedback_success'] = [
                    'feedback_id' => $newId,
                    'issue_id' => $form['issue_id'],
                    'issue_type' => $settledById[$form['issue_id']]['issue_type'],
                    'submission_type' => $form['submission_type'],
                    'status' => 'Open',
                    'submitted_at' => date('d/m/Y, h:i A') . ' (MYT)',
                ];
                header('Location: submit-feedback.php?submitted=1');
                exit;
            }

            $insert->close();
            if ($attachmentPath !== null) {
                @unlink(dirname(__DIR__) . '/' . $attachmentPath);
            }
            $errors['general'] = 'Failed to save your feedback. Please try again.';
        }
    }
}

if (isset($_GET['submitted']) && !empty($_SESSION['feedback_success'])) {
    $successData = $_SESSION['feedback_success'];
    unset($_SESSION['feedback_success']);
}

// Fetch resident's previously submitted feedback (shows UC-07 status & admin responses)
$historyStmt = $conn->prepare(
    "SELECT f.id, f.issue_id, f.submission_type, f.rating, f.comments, f.attachment_path,
            f.status, f.admin_response, f.created_at, f.updated_at,
            i.issue_type
     FROM feedback f
     INNER JOIN issues i ON i.id = f.issue_id
     WHERE f.user_id = ?
     ORDER BY f.created_at DESC, f.id DESC"
);
$historyStmt->bind_param('i', $current_user_id);
$historyStmt->execute();
$feedbackHistory = $historyStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$historyStmt->close();

$issuesJson = [];
foreach ($settledIssues as $row) {
    $decisionFormatted = !empty($row['decision_date'])
        ? date('d/m/Y, h:i A', strtotime($row['decision_date'])) . ' (MYT)'
        : 'Date unavailable';
    $issuesJson[(int)$row['id']] = [
        'id' => (int)$row['id'],
        'issue_type' => (string)$row['issue_type'],
        'description' => (string)$row['description'],
        'status' => (string)($row['status'] ?? 'Resolved'),
        'admin_remarks' => trim((string)($row['admin_remarks'] ?? '')) !== ''
            ? (string)$row['admin_remarks']
            : 'No resolution remarks provided by management.',
        'decision_date' => $decisionFormatted,
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Submit Feedback | Kampung Sentosa</title>
<link rel="icon" href="../assets/images/issue.png">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
:root {
    --gold: #b88b58;
    --gold-deep: #956b3c;
    --gold-light: #f1e3d1;
    --dark: #292d30;
    --cream: #f8f5ef;
    --ink: #343434;
    --border: #e9dfd3;
    --muted: #847e77;
    --error: #b33a3a;
    --error-bg: #fff1f1;
    --error-border: #ecc6c6;
    --success: #246338;
    --success-bg: #edf8f0;
    --success-border: #b7dfc1;
}

* { box-sizing: border-box; }
html { scroll-behavior: smooth; }
body {
    margin: 0;
    background: var(--cream);
    color: var(--ink);
    font-family: 'DM Sans', sans-serif;
}
a { color: inherit; text-decoration: none; }

/* HERO + TOP NAVBAR (matches user/report-issue.php) */
.hero {
    height: 410px;
    position: relative;
    color: #fff;
    background: linear-gradient(rgba(10, 16, 20, .67), rgba(10, 16, 20, .70)),
                url('../assets/images/kampung.jpeg') center center / cover no-repeat;
}
.nav {
    max-width: 1190px;
    margin: auto;
    padding: 28px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    position: relative;
    z-index: 2;
}
.brand {
    font-size: 22px;
    font-weight: 700;
    white-space: nowrap;
}
.brand span { color: #d9b687; }
.navlinks {
    display: flex;
    align-items: center;
    gap: 22px;
    flex-wrap: wrap;
    font-size: 13px;
}
.navlinks a, .welcome { color: #eee; }
.navlinks a:hover, .navlinks .active { color: #d6b283; }
.navlinks .logout { color: #ff9990; }

.hero-content {
    position: absolute;
    inset: 0;
    display: flex;
    justify-content: center;
    align-items: center;
    flex-direction: column;
    text-align: center;
    padding: 85px 18px 0;
    pointer-events: none;
}
.script {
    font-family: 'Great Vibes', cursive;
    color: #d1ad7d;
    font-size: 68px;
    line-height: 1.15;
}
.hero h1 {
    font-size: clamp(27px, 4vw, 48px);
    text-transform: uppercase;
    letter-spacing: 3px;
    margin: 6px 0 12px;
    font-weight: 700;
}
.hero p {
    font-size: 14px;
    color: #e7e0d8;
    margin: 0;
    max-width: 620px;
}

/* MAIN LAYOUT */
.main {
    max-width: 970px;
    margin: 0 auto;
    padding: 50px 22px 80px;
}
.intro {
    text-align: center;
    margin-bottom: 28px;
}
.eyebrow {
    color: var(--gold-deep);
    font-size: 11px;
    letter-spacing: 2px;
    font-weight: 700;
    text-transform: uppercase;
}
.intro h2 { font-size: 29px; margin: 10px 0 8px; }
.intro p { color: var(--muted); font-size: 14px; margin: 0; line-height: 1.7; }

/* CARD */
.form-card {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 16px;
    box-shadow: 0 18px 50px rgba(61, 45, 25, .065);
    overflow: hidden;
    margin-bottom: 34px;
}
.card-header {
    padding: 26px 34px;
    background: linear-gradient(120deg, #fffdf9, #faf5ed);
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
}
.card-header h3 { font-size: 20px; margin: 0 0 6px; }
.card-header p { font-size: 12.5px; color: var(--muted); margin: 0; }
.card-icon {
    height: 46px;
    width: 46px;
    flex-shrink: 0;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: var(--gold-light);
    color: var(--gold-deep);
    font-size: 18px;
}
.form-body { padding: 30px 34px 34px; }

/* ALERTS */
.alert {
    padding: 14px 17px;
    border-radius: 9px;
    margin: 0 0 22px;
    font-size: 13px;
    line-height: 1.6;
    display: flex;
    align-items: flex-start;
    gap: 10px;
}
.alert-error {
    background: var(--error-bg);
    border: 1px solid var(--error-border);
    color: var(--error);
}
.empty-notice {
    background: #fcf7ee;
    border: 1px solid #e6d5bd;
    border-radius: 12px;
    padding: 22px 24px;
    margin-bottom: 26px;
    display: flex;
    align-items: flex-start;
    gap: 14px;
}
.empty-notice i {
    color: var(--gold-deep);
    font-size: 20px;
    margin-top: 2px;
}
.empty-notice strong { display: block; font-size: 15px; margin-bottom: 4px; color: var(--dark); }
.empty-notice p { margin: 0 0 14px; font-size: 13px; color: var(--muted); line-height: 1.6; }

/* FIELDS */
.field { margin-bottom: 22px; }
.field label.field-label {
    display: block;
    font-size: 12.5px;
    font-weight: 700;
    margin-bottom: 9px;
    color: var(--dark);
}
.field label.field-label i {
    color: var(--gold);
    margin-right: 7px;
    width: 14px;
}
.req { color: #c46b66; }

.control {
    width: 100%;
    padding: 12px 14px;
    min-height: 46px;
    border: 1px solid #e3d9cd;
    border-radius: 8px;
    background: #fffdfa;
    font: 13.5px 'DM Sans', sans-serif;
    color: var(--ink);
    outline: none;
    transition: border-color .2s, box-shadow .2s;
}
.control:focus {
    border-color: var(--gold);
    box-shadow: 0 0 0 3px rgba(184, 139, 88, .14);
}
.control:disabled {
    background: #f3efe9;
    color: #9e968b;
    cursor: not-allowed;
}
.control.is-invalid {
    border-color: var(--error);
    background: #fffafa;
}
textarea.control {
    min-height: 112px;
    resize: vertical;
    line-height: 1.7;
}
.field-error {
    color: var(--error);
    font-size: 12px;
    margin-top: 6px;
    display: flex;
    align-items: center;
    gap: 6px;
    font-weight: 500;
}

/* SUMMARY BOX */
.issue-summary {
    background: #faf5ed;
    border: 1px solid var(--border);
    border-left: 4px solid var(--gold);
    border-radius: 10px;
    padding: 16px 18px;
    margin-bottom: 24px;
    font-size: 13px;
    line-height: 1.65;
}
.issue-summary .summary-title {
    font-weight: 700;
    color: var(--gold-deep);
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
}
.summary-row { margin-bottom: 5px; }
.summary-row strong { color: var(--dark); }

/* STATUS BADGES */
.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 700;
    white-space: nowrap;
}
.status-approved, .status-resolved, .status-settled {
    background: var(--success-bg);
    color: var(--success);
    border: 1px solid var(--success-border);
}
.status-open {
    background: #fef3c7;
    color: #92400e;
    border: 1px solid #f5d88b;
}
.status-pending {
    background: #f5efe6;
    color: var(--gold-deep);
    border: 1px solid #e3d3bc;
}

/* RADIO GROUP */
.radio-group {
    display: flex;
    gap: 14px;
    flex-wrap: wrap;
}
.radio-option {
    flex: 1 1 200px;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 13px 16px;
    border: 1px solid #e3d9cd;
    border-radius: 9px;
    background: #fffdfa;
    cursor: pointer;
    font-size: 13.5px;
    font-weight: 500;
    transition: border-color .2s, background .2s;
}
.radio-option:hover { border-color: var(--gold); }
.radio-option input[type="radio"] {
    accent-color: var(--gold-deep);
    width: 16px;
    height: 16px;
    margin: 0;
}
.radio-option.selected {
    border-color: var(--gold);
    background: #faf3e8;
    color: var(--dark);
    font-weight: 600;
}
.radio-group.is-invalid .radio-option { border-color: var(--error-border); background: #fffafa; }
.radio-option.disabled { opacity: .6; cursor: not-allowed; pointer-events: none; }

/* STAR RATING */
.star-rating {
    display: inline-flex;
    flex-direction: row-reverse;
    gap: 6px;
    padding: 6px 2px;
}
.star-rating input { display: none; }
.star-rating label {
    font-size: 30px;
    color: #dfd5c7;
    cursor: pointer;
    transition: color .15s, transform .15s;
    line-height: 1;
}
.star-rating label:hover,
.star-rating label:hover ~ label,
.star-rating input:checked ~ label {
    color: var(--gold);
}
.star-rating label:hover { transform: scale(1.1); }
.star-rating.disabled label { cursor: not-allowed; opacity: .55; }
.star-hint { font-size: 12px; color: var(--muted); margin-top: 4px; }
.star-hint span { font-weight: 600; color: var(--gold-deep); }

/* UPLOAD ZONE */
.upload-zone {
    border: 1.5px dashed #ccb394;
    border-radius: 10px;
    background: #fcf8f2;
    padding: 24px 18px;
    text-align: center;
    transition: border-color .2s, background .2s;
    cursor: pointer;
}
.upload-zone.dragover {
    border-color: var(--gold-deep);
    background: #f5ecde;
}
.upload-zone.is-invalid {
    border-color: var(--error);
    background: #fff8f8;
}
.upload-zone i.upload-icon {
    font-size: 24px;
    color: var(--gold);
    margin-bottom: 8px;
    display: block;
}
.upload-zone strong { display: block; font-size: 13.5px; color: var(--dark); }
.upload-zone p { margin: 5px 0 12px; font-size: 11.5px; color: var(--muted); }
.upload-zone input[type="file"] { font-size: 12.5px; max-width: 100%; }
.file-meta {
    margin-top: 10px;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--gold-deep);
}
.file-meta.invalid { color: var(--error); }

/* BUTTONS & FOOTER BAR */
.form-footer {
    border-top: 1px solid var(--border);
    padding-top: 24px;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 12px;
    flex-wrap: wrap;
}
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border-radius: 8px;
    font: 700 13.5px 'DM Sans', sans-serif;
    padding: 12px 22px;
    cursor: pointer;
    border: 1px solid transparent;
    transition: background .2s, transform .2s, border-color .2s;
}
.btn-primary {
    background: var(--gold);
    color: #fff;
}
.btn-primary:hover:not(:disabled) {
    background: var(--gold-deep);
    transform: translateY(-1px);
}
.btn-primary:disabled {
    background: #cfc3b3;
    cursor: not-allowed;
}
.btn-outline {
    background: #fff;
    color: var(--dark);
    border-color: #d9cbb8;
}
.btn-outline:hover {
    background: #faf5ed;
    border-color: var(--gold);
}

/* HISTORY TABLE */
.table-wrap { overflow-x: auto; }
.history-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.history-table th {
    text-align: left;
    padding: 12px 14px;
    font-size: 11px;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: var(--gold-deep);
    background: #faf5ed;
    border-bottom: 1px solid var(--border);
    white-space: nowrap;
}
.history-table td {
    padding: 14px;
    border-bottom: 1px solid #f0e8dc;
    vertical-align: top;
    line-height: 1.55;
}
.history-table tr:last-child td { border-bottom: none; }
.stars-display { color: var(--gold); white-space: nowrap; font-size: 12px; }
.admin-reply {
    margin-top: 6px;
    padding: 8px 10px;
    border-radius: 7px;
    background: #faf5ed;
    border-left: 3px solid var(--gold);
    font-size: 12px;
    color: var(--ink);
}
.attachment-link {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    color: var(--gold-deep);
    font-weight: 600;
    font-size: 12px;
    margin-top: 4px;
}
.attachment-link:hover { text-decoration: underline; }

/* SUCCESS MODAL (Screen 3) */
.modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(25, 22, 18, .62);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    z-index: 999;
}
.modal-card {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 18px;
    max-width: 460px;
    width: 100%;
    padding: 34px 30px 28px;
    text-align: center;
    position: relative;
    box-shadow: 0 24px 64px rgba(25, 20, 12, .25);
}
.modal-close {
    position: absolute;
    top: 14px;
    right: 16px;
    border: none;
    background: transparent;
    color: var(--muted);
    font-size: 22px;
    cursor: pointer;
    line-height: 1;
}
.modal-check {
    width: 66px;
    height: 66px;
    margin: 0 auto 16px;
    border-radius: 50%;
    background: var(--gold-light);
    color: var(--gold-deep);
    display: grid;
    place-items: center;
    font-size: 30px;
}
.modal-card h3 { margin: 0 0 10px; font-size: 21px; color: var(--dark); }
.modal-card p { margin: 0 0 14px; font-size: 13.5px; color: var(--muted); line-height: 1.65; }
.modal-meta {
    background: #faf5ed;
    border: 1px solid var(--border);
    border-radius: 9px;
    padding: 10px 14px;
    font-size: 12.5px;
    color: var(--dark);
    margin-bottom: 22px;
}
.modal-actions { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }

/* FOOTER */
.footer {
    background: var(--dark);
    color: #dad5cf;
    text-align: center;
    padding: 28px 15px;
    font-size: 12px;
}
.footer strong { color: #d6b283; font-weight: 500; }
.footer small { display: block; color: #a9a8a5; margin-top: 7px; }

@media (max-width: 820px) {
    .nav { align-items: flex-start; }
    .navlinks { gap: 10px 16px; }
    .hero { height: 370px; }
    .script { font-size: 54px; }
}
@media (max-width: 600px) {
    .nav { flex-direction: column; padding: 18px; }
    .navlinks { font-size: 12px; gap: 10px 14px; }
    .hero { height: 380px; }
    .hero-content { padding-top: 105px; }
    .script { font-size: 46px; }
    .main { padding: 34px 14px 54px; }
    .card-header, .form-body { padding: 22px 18px; }
    .form-footer { flex-direction: column-reverse; align-items: stretch; }
    .form-footer .btn { width: 100%; }
}
</style>
</head>
<body>

<section class="hero">
    <nav class="nav" aria-label="Main navigation">
        <a href="home.php" class="brand">Issues <span>Tracker</span></a>
        <div class="navlinks">
            <a href="home.php">About us</a>
            <a href="report-issue.php">Report issue</a>
            <a href="issues.php">View issue</a>
            <a href="submit-feedback.php" class="active" aria-current="page">Submit Feedback</a>
            <a href="edit-profile.php">Edit Profile</a>
            <span class="welcome">Welcome, <?= e($_SESSION['username'] ?? 'Resident') ?></span>
            <a class="logout" href="../auth/logout.php">Logout</a>
        </div>
    </nav>
    <div class="hero-content">
        <div class="script">Kampung Sentosa</div>
        <h1>Submit Feedback</h1>
        <p>Provide post-resolution feedback or file a follow-up complaint on a settled issue.</p>
    </div>
</section>

<main class="main">
    <div class="intro">
        <div class="eyebrow">Resident Feedback</div>
        <h2>Feedback &amp; Follow-up Complaint</h2>
        <p>Share your satisfaction rating or let management know if a settled issue needs further attention.</p>
    </div>

    <div class="form-card">
        <div class="card-header">
            <div>
                <h3>Submit Feedback / Complaint</h3>
                <p>Linked directly to your reviewed issue report and sent to Admin with Open status.</p>
            </div>
            <div class="card-icon" aria-hidden="true">
                <i class="fa-solid fa-comment-dots"></i>
            </div>
        </div>

        <div class="form-body">
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error" role="alert">
                    <i class="fa-solid fa-triangle-exclamation" style="margin-top:3px;"></i>
                    <div>
                        <strong>Error: Please complete all mandatory fields.</strong>
                        <?php if (isset($errors['general'])): ?>
                            <div><?= e($errors['general']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!$hasSettled): ?>
                <!-- Screen 2A: Alternative Flow — No Settled Complaints Available -->
                <div class="empty-notice" role="status">
                    <i class="fa-solid fa-circle-info"></i>
                    <div>
                        <strong>No settled complaints available for feedback</strong>
                        <p>You have no issue reports that have been resolved or approved by management yet.</p>
                        <a href="issues.php" class="btn btn-outline">
                            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <form method="POST" action="submit-feedback.php" enctype="multipart/form-data" id="feedbackForm" novalidate>
                <input type="hidden" name="csrf" value="<?= e($_SESSION['feedback_csrf']) ?>">

                <!-- Settled Issue Selector -->
                <div class="field">
                    <label class="field-label" for="issue_id">
                        <i class="fa-solid fa-file-circle-check"></i>Select Existing Settled Issue Report <span class="req">*</span>
                    </label>
                    <select class="control <?= isset($errors['issue_id']) ? 'is-invalid' : '' ?>"
                            id="issue_id" name="issue_id" <?= !$hasSettled ? 'disabled' : '' ?> required>
                        <?php if (!$hasSettled): ?>
                            <option value="">No settled issues available</option>
                        <?php else: ?>
                            <?php foreach ($settledIssues as $issue): ?>
                                <?php $selected = ((int)$issue['id'] === (int)$form['issue_id']) ? 'selected' : ''; ?>
                                <option value="<?= (int)$issue['id'] ?>" <?= $selected ?>>
                                    #<?= (int)$issue['id'] ?> — <?= e($issue['issue_type']) ?> (Status: <?= e($issue['status']) ?>)
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                    <?php if (isset($errors['issue_id'])): ?>
                        <div class="field-error"><i class="fa-solid fa-triangle-exclamation"></i> <?= e($errors['issue_id']) ?></div>
                    <?php endif; ?>
                </div>

                <!-- Live Resolved Issue Summary -->
                <?php if ($hasSettled): ?>
                    <div class="issue-summary" id="issueSummary">
                        <div class="summary-title">
                            <span id="summaryHeader">Resolved Issue Summary</span>
                            <span class="status-badge status-resolved" id="summaryStatus">Resolved</span>
                        </div>
                        <div class="summary-row"><strong>Details:</strong> <span id="summaryDetails"></span></div>
                        <div class="summary-row"><strong>Resolution note:</strong> <span id="summaryRemarks"></span></div>
                        <div class="summary-row"><strong>Reviewed on:</strong> <span id="summaryDate"></span></div>
                    </div>
                <?php endif; ?>

                <!-- Submission Type -->
                <div class="field">
                    <label class="field-label">
                        <i class="fa-solid fa-tags"></i>Submission Type <span class="req">*</span>
                    </label>
                    <div class="radio-group <?= isset($errors['submission_type']) ? 'is-invalid' : '' ?>" id="typeGroup">
                        <?php foreach ($allowedTypes as $type): ?>
                            <?php
                            $isChecked = ($form['submission_type'] === $type);
                            $cls = 'radio-option' . ($isChecked ? ' selected' : '') . (!$hasSettled ? ' disabled' : '');
                            ?>
                            <label class="<?= $cls ?>">
                                <input type="radio" name="submission_type" value="<?= e($type) ?>"
                                       <?= $isChecked ? 'checked' : '' ?>
                                       <?= !$hasSettled ? 'disabled' : '' ?>>
                                <span><?= e($type) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?php if (isset($errors['submission_type'])): ?>
                        <div class="field-error"><i class="fa-solid fa-triangle-exclamation"></i> <?= e($errors['submission_type']) ?></div>
                    <?php endif; ?>
                </div>

                <!-- Satisfaction Rating (1-5 Stars) -->
                <div class="field">
                    <label class="field-label">
                        <i class="fa-solid fa-star"></i>Rate Your Satisfaction <span class="req">*</span>
                    </label>
                    <div class="star-rating <?= !$hasSettled ? 'disabled' : '' ?>" role="radiogroup" aria-label="Satisfaction rating from 1 to 5 stars">
                        <?php for ($s = 5; $s >= 1; $s--): ?>
                            <input type="radio" id="star<?= $s ?>" name="rating" value="<?= $s ?>"
                                   <?= ((int)$form['rating'] === $s) ? 'checked' : '' ?>
                                   <?= !$hasSettled ? 'disabled' : '' ?>>
                            <label for="star<?= $s ?>" title="<?= $s ?> star<?= $s > 1 ? 's' : '' ?>">
                                <i class="fa-solid fa-star"></i>
                            </label>
                        <?php endfor; ?>
                    </div>
                    <div class="star-hint">1 (Very Dissatisfied) to 5 (Very Satisfied) <span id="ratingText"></span></div>
                    <?php if (isset($errors['rating'])): ?>
                        <div class="field-error"><i class="fa-solid fa-triangle-exclamation"></i> <?= e($errors['rating']) ?></div>
                    <?php endif; ?>
                </div>

                <!-- Detailed Comments -->
                <div class="field">
                    <label class="field-label" for="comments">
                        <i class="fa-solid fa-align-left"></i>Detailed Comments / Follow-up Details <span class="req">*</span>
                    </label>
                    <textarea class="control <?= isset($errors['comments']) ? 'is-invalid' : '' ?>"
                              id="comments" name="comments" maxlength="3000"
                              placeholder="Share how the resolution went or describe any remaining issue..."
                              <?= !$hasSettled ? 'disabled' : '' ?>><?= e($form['comments']) ?></textarea>
                    <?php if (isset($errors['comments'])): ?>
                        <div class="field-error"><i class="fa-solid fa-triangle-exclamation"></i> <?= e($errors['comments']) ?></div>
                    <?php endif; ?>
                </div>

                <!-- Optional Supporting Attachment (Max 5MB) -->
                <div class="field">
                    <label class="field-label" for="attachment">
                        <i class="fa-solid fa-paperclip"></i>Supporting Attachment (Optional, Max 5MB)
                    </label>
                    <div class="upload-zone <?= isset($errors['attachment']) ? 'is-invalid' : '' ?>" id="uploadZone">
                        <i class="fa-solid fa-cloud-arrow-up upload-icon"></i>
                        <strong>Drag &amp; drop or click to upload</strong>
                        <p>Allowed formats: JPG, PNG, WEBP, or PDF (maximum 5 MB)</p>
                        <input type="file" id="attachment" name="attachment"
                               accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
                               <?= !$hasSettled ? 'disabled' : '' ?>>
                        <div class="file-meta" id="fileMeta"></div>
                    </div>
                    <?php if (isset($errors['attachment'])): ?>
                        <div class="field-error"><i class="fa-solid fa-triangle-exclamation"></i> <?= e($errors['attachment']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="form-footer">
                    <a href="issues.php" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary" <?= !$hasSettled ? 'disabled' : '' ?>>
                        <i class="fa-solid fa-paper-plane"></i> Submit Feedback
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Resident's Submitted Feedback History -->
    <div class="form-card">
        <div class="card-header">
            <div>
                <h3>My Submitted Feedback</h3>
                <p>Track the status of your feedback and read official management responses.</p>
            </div>
            <div class="card-icon" aria-hidden="true">
                <i class="fa-solid fa-clock-rotate-left"></i>
            </div>
        </div>
        <div class="form-body" style="padding: 18px 24px 24px;">
            <?php if (empty($feedbackHistory)): ?>
                <p style="color: var(--muted); font-size: 13.5px; margin: 8px 0;">
                    You have not submitted any feedback or follow-up complaints yet.
                </p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="history-table">
                        <thead>
                            <tr>
                                <th>Issue</th>
                                <th>Type</th>
                                <th>Rating</th>
                                <th>Comments &amp; Response</th>
                                <th>Status</th>
                                <th>Submitted</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($feedbackHistory as $fb): ?>
                                <?php
                                $fbStatus = (string)($fb['status'] ?? 'Open');
                                $fbCls = strtolower($fbStatus) === 'resolved' ? 'status-resolved' : 'status-open';
                                ?>
                                <tr>
                                    <td>
                                        <strong>#<?= (int)$fb['issue_id'] ?></strong><br>
                                        <span style="color:var(--muted);font-size:12px;"><?= e($fb['issue_type']) ?></span>
                                    </td>
                                    <td><?= e($fb['submission_type']) ?></td>
                                    <td>
                                        <span class="stars-display" aria-label="<?= (int)$fb['rating'] ?> out of 5 stars">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <i class="fa-<?= $i <= (int)$fb['rating'] ? 'solid' : 'regular' ?> fa-star"></i>
                                            <?php endfor; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div><?= nl2br(e($fb['comments'])) ?></div>
                                        <?php if (!empty($fb['attachment_path'])): ?>
                                            <a class="attachment-link" href="../<?= e($fb['attachment_path']) ?>" target="_blank" rel="noopener noreferrer">
                                                <i class="fa-solid fa-paperclip"></i> View Attachment
                                            </a>
                                        <?php endif; ?>
                                        <?php if (!empty($fb['admin_response'])): ?>
                                            <div class="admin-reply">
                                                <strong>Admin Response:</strong> <?= nl2br(e($fb['admin_response'])) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="status-badge <?= $fbCls ?>"><?= e($fbStatus) ?></span></td>
                                    <td style="white-space:nowrap;font-size:12px;color:var(--muted);">
                                        <?= e(date('d M Y', strtotime($fb['created_at']))) ?><br>
                                        <?= e(date('h:i A', strtotime($fb['created_at']))) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<!-- Screen 3: Success Confirmation Modal -->
<?php if ($successData !== null): ?>
<div class="modal-backdrop" id="successModal" role="dialog" aria-modal="true" aria-labelledby="successTitle">
    <div class="modal-card">
        <button type="button" class="modal-close" aria-label="Close" onclick="document.getElementById('successModal').style.display='none';">&times;</button>
        <div class="modal-check"><i class="fa-solid fa-check"></i></div>
        <h3 id="successTitle">Feedback Submitted Successfully</h3>
        <p>
            Thank you! Your <strong><?= e($successData['submission_type']) ?></strong> has been linked to Issue
            <strong>#<?= (int)$successData['issue_id'] ?></strong> (<?= e($successData['issue_type']) ?>)
            with status <strong><?= e($successData['status']) ?></strong> and recorded for management review.
        </p>
        <div class="modal-meta">
            Submitted on: <strong><?= e($successData['submitted_at']) ?></strong>
        </div>
        <div class="modal-actions">
            <a href="issues.php" class="btn btn-primary">Back to Dashboard</a>
            <button type="button" class="btn btn-outline" onclick="document.getElementById('successModal').style.display='none';">Stay Here</button>
        </div>
    </div>
</div>
<?php endif; ?>

<footer class="footer">
    &copy; <?= date('Y') ?> <strong>Kampung Sentosa</strong> Issues Tracker. All rights reserved.
    <small>Building a safer, cleaner and more connected community.</small>
</footer>

<script>
const settledData = <?= json_encode($issuesJson, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
const issueSelect = document.getElementById('issue_id');

function updateIssueSummary() {
    if (!issueSelect || !document.getElementById('issueSummary')) return;
    const item = settledData[issueSelect.value];
    if (!item) return;

    document.getElementById('summaryHeader').textContent = 'Resolved Issue Summary (#' + item.id + ')';
    document.getElementById('summaryDetails').textContent = item.description;
    document.getElementById('summaryRemarks').textContent = item.admin_remarks;
    document.getElementById('summaryDate').textContent = item.decision_date;

    const statusBadge = document.getElementById('summaryStatus');
    statusBadge.textContent = item.status;
    statusBadge.className = 'status-badge status-' + item.status.toLowerCase();
}

if (issueSelect) {
    issueSelect.addEventListener('change', updateIssueSummary);
    updateIssueSummary();
}

// Radio card highlight
document.querySelectorAll('.radio-option input[type="radio"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
        document.querySelectorAll('.radio-option').forEach(function (opt) {
            opt.classList.remove('selected');
        });
        if (radio.checked) {
            radio.closest('.radio-option').classList.add('selected');
        }
    });
});

// Star rating label feedback
const ratingLabels = {
    1: '— Very Dissatisfied',
    2: '— Dissatisfied',
    3: '— Neutral',
    4: '— Satisfied',
    5: '— Very Satisfied'
};
function updateRatingText() {
    const checked = document.querySelector('input[name="rating"]:checked');
    const out = document.getElementById('ratingText');
    if (out) out.textContent = checked ? ratingLabels[checked.value] : '';
}
document.querySelectorAll('input[name="rating"]').forEach(function (r) {
    r.addEventListener('change', updateRatingText);
});
updateRatingText();

// File upload drag-and-drop + size feedback
const uploadZone = document.getElementById('uploadZone');
const fileInput = document.getElementById('attachment');
const fileMeta = document.getElementById('fileMeta');

function showFileMeta(file) {
    if (!fileMeta) return;
    if (!file) {
        fileMeta.textContent = '';
        fileMeta.className = 'file-meta';
        return;
    }
    const mb = (file.size / (1024 * 1024)).toFixed(2);
    if (file.size > 5 * 1024 * 1024) {
        fileMeta.textContent = file.name + ' (' + mb + ' MB) — Exceeds 5MB limit!';
        fileMeta.className = 'file-meta invalid';
    } else {
        fileMeta.textContent = file.name + ' (' + mb + ' MB) ✓';
        fileMeta.className = 'file-meta';
    }
}

if (fileInput && uploadZone && !fileInput.disabled) {
    fileInput.addEventListener('change', function () {
        showFileMeta(this.files[0]);
    });
    uploadZone.addEventListener('dragover', function (e) {
        e.preventDefault();
        uploadZone.classList.add('dragover');
    });
    uploadZone.addEventListener('dragleave', function () {
        uploadZone.classList.remove('dragover');
    });
    uploadZone.addEventListener('drop', function (e) {
        e.preventDefault();
        uploadZone.classList.remove('dragover');
        if (e.dataTransfer.files.length > 0) {
            fileInput.files = e.dataTransfer.files;
            showFileMeta(fileInput.files[0]);
        }
    });
}
</script>
</body>
</html>
