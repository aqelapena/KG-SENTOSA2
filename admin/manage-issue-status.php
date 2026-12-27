
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Admin authentication
if (empty($_SESSION['username']) || empty($_SESSION['email'])) {
    header('Location: ../auth/admin-login.php');
    exit;
}

$stmt = $conn->prepare(
    "SELECT id FROM myadmin WHERE email = ? LIMIT 1"
);
$stmt->bind_param("s", $_SESSION['email']);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$admin) {
    http_response_code(403);
    exit('Access denied. Admin only.');
}

$adminId = (int)$admin['id'];

function escapeHtml($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['issue_csrf'])) {
    $_SESSION['issue_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$success = isset($_GET['updated']) ? 'Issue status updated successfully.' : '';

// Handle Approve / Reject
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $issueId = filter_var($_POST['issue_id'] ?? null, FILTER_VALIDATE_INT);
    $decision = $_POST['decision'] ?? '';
    $remarks = trim($_POST['remarks'] ?? '');
    $csrf = $_POST['csrf'] ?? '';

    if (!hash_equals($_SESSION['issue_csrf'], $csrf)) {
        $error = 'Invalid request. Please refresh the page.';
    } elseif (!$issueId || $issueId < 1) {
        $error = 'Invalid issue ID.';
    } elseif (!in_array($decision, ['Approved', 'Rejected'], true)) {
        $error = 'Please select Approve or Reject.';
    } elseif ($decision === 'Rejected' && $remarks === '') {
        $error = 'Rejection reason is required.';
    } elseif (mb_strlen($remarks) > 2000) {
        $error = 'Remarks must be 2000 characters or fewer.';
    } else {
        // Only Pending issues can be reviewed.
        $update = $conn->prepare(
            "UPDATE issues
             SET status = ?,
                 decision_date = NOW(),
                 admin_remarks = ?,
                 reviewed_by_admin_id = ?
             WHERE id = ? AND status = 'Pending'"
        );

        $update->bind_param(
            "ssii",
            $decision,
            $remarks,
            $adminId,
            $issueId
        );

        $update->execute();
        $affected = $update->affected_rows;
        $update->close();

        if ($affected === 1) {
            header('Location: manage-issue-status.php?updated=1');
            exit;
        }

        $error = 'Issue not found or already reviewed.';
    }
}

// Retrieve all issues, Pending first
$result = $conn->query(
    "SELECT id, fname, address, issue_type,
            description, photo, status,
            created_at, decision_date, admin_remarks
     FROM issues
     ORDER BY CASE WHEN status = 'Pending' THEN 0 ELSE 1 END,
              created_at DESC"
);

$issues = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Issue Status | Kampung Sentosa</title>

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f7f5fc;
    color: #29243a;
}

header {
    background: #65468b;
    color: white;
    padding: 22px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
}

header a {
    color: white;
    text-decoration: none;
}

main {
    max-width: 1150px;
    margin: 35px auto;
    padding: 0 18px;
}

h1 { color: #896333; }

.subtitle { color: #777; }

.alert {
    padding: 14px;
    border-radius: 8px;
    margin: 20px 0;
}

.success { background: #dcfce7; color: #166534; }
.error { background: #fee2e2; color: #991b1b; }

.issue-card {
    background: white;
    border: 1px solid #e9e2f0;
    padding: 22px;
    margin: 18px 0;
    border-radius: 14px;
    box-shadow: 0 3px 12px #00000009;
}

.issue-card h2 { margin-top: 0; }

.issue-card p { line-height: 1.6; }

.status {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: bold;
}

.Pending { background: #fff2c4; color: #815d00; }
.Approved { background: #dcfce7; color: #166534; }
.Rejected { background: #fee2e2; color: #991b1b; }

textarea {
    display: block;
    width: 100%;
    min-height: 85px;
    padding: 12px;
    margin: 12px 0;
    border: 1px solid #d8cfe3;
    border-radius: 8px;
    font: inherit;
}

button {
    border: none;
    border-radius: 8px;
    padding: 11px 17px;
    cursor: pointer;
    font-weight: bold;
    margin: 4px 6px 4px 0;
}

.approve { background: #d1fae5; color: #166534; }
.reject { background: #fee2e2; color: #991b1b; }

button:hover { filter: brightness(0.96); }

small { color: #777; }
/* Sidebar theme matching Admin Dashboard */

:root {
    --navy: #282C2D;
    --purple: #896333;
    --gold: #B99058;
    --purple-light: #F1E8DD;
    --background: #F8F5EF;
    --text: #282C2D;
    --muted: #756F66;
    --border: #E6DED2;
}


.sidebar * {
    box-sizing: border-box;
}

.brand h2 {
    margin: 0;
}

/* Reserve space for the fixed sidebar */
.admin-content {
    margin-left: 255px;
    min-height: 100vh;
}

/* Prevent existing header from overlapping sidebar */
.admin-content header {
    width: 100%;
}

@media (max-width: 768px) {
    .sidebar {
        width: 210px;
    }

    .admin-content {
        margin-left: 210px;
    }
}

.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    width: 255px;
    height: 100vh;
    background: var(--navy);
    padding: 30px 17px;
    display: flex;
    flex-direction: column;
    z-index: 100;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 5px 12px 35px;
    color: white;
}

.brand-icon {
    width: 42px;
    height: 42px;
    border-radius: 13px;
    background: var(--purple);
    display: grid;
    place-items: center;
    font-size: 20px;
}

.brand h2 {
    margin: 0;
    font-size: 20px;
    font-weight: 800;
}

.brand span {
    display: block;
    font-size: 11px;
    color: #aab4cd;
    font-weight: 400;
    margin-top: 4px;
}

.menu-label {
    color: #77839f;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 2px;
    margin: 15px;
}

.sidebar a {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 15px;
    margin-bottom: 7px;
    border-radius: 11px;
    color: #aeb8cf;
    text-decoration: none;
    font-size: 13px;
    font-weight: 500;
}

.sidebar a i {
    width: 20px;
    text-align: center;
    font-size: 16px;
}

.sidebar a:hover {
    background: #273451;
    color: white;
}

.sidebar a.active {
    background: var(--purple);
    color: white;
    box-shadow: 0 5px 15px #7161ef35;
}

.sidebar-bottom {
    margin-top: auto;
    border-top: 1px solid #34405a;
    padding-top: 15px;
}

.sidebar-bottom a {
    color: #ffb9c3;
}

.admin-content {
    margin-left: 255px;
    min-height: 100vh;
}

/* Issue management header */
.admin-content .issue-topbar {
    background: #ffffff;
    color: #19233e;
    padding: 25px 35px;
    border-bottom: 1px solid #e8eaf2;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.issue-topbar h2 {
    margin: 0;
    font-size: 21px;
    color: #19233e;
}

.issue-topbar p {
    margin: 6px 0 0;
    color: #80889a;
    font-size: 13px;
}

.admin-profile {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 5px;
    font-size: 13px;
}

.admin-profile span {
    color: #8b92a3;
    font-size: 12px;
}

/* Issue Reports Table */
.issue-list-panel {
    background: #fff;
    border: 1px solid #e9e2f0;
    border-radius: 14px;
    padding: 24px;
    margin: 22px 0;
}

.issue-list-panel h2 {
    margin: 0 0 8px;
    color: #25233d;
}

.issue-list-subtitle {
    color: #81869a;
    font-size: 13px;
    margin-bottom: 20px;
}

.issue-table-wrap {
    overflow-x: auto;
}

.issue-list-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

.issue-list-table th {
    background: #f3effc;
    color: #51466e;
    text-align: left;
    padding: 15px;
    font-size: 13px;
}

.issue-list-table td {
    border-bottom: 1px solid #ededf3;
    padding: 15px;
    font-size: 14px;
}

.review-btn,
.review-button,
.action-review {
    background: #4A2F24;
    color: #FFFFFF;
    font-weight: 700;
    border: none;
    border-radius: 10px;
    padding: 10px 18px;
    cursor: pointer;
    transition: 0.2s ease;
}

.review-btn:hover,
.review-button:hover,
.action-review:hover {
    background: #654334;
    color: #FFFFFF;
}

/* Hide issue details until Review is selected */
.issue-review-details[hidden] {
    display: none !important;
}
/* Modern Issue Details Card */
.issue-review-details {
    margin-top: 24px;
    padding: 30px;
    border: 1px solid #e6e3f1;
    border-radius: 16px;
    background: white;
    box-shadow: 0 8px 25px rgba(27, 35, 65, 0.05);
}

.issue-review-details h2 {
    font-size: 22px;
    color: #252640;
    margin-bottom: 22px;
    padding-bottom: 16px;
    border-bottom: 1px solid #ececf4;
}

.issue-review-details p {
    background: #f8f7fc;
    padding: 13px 16px;
    border-radius: 9px;
    margin: 10px 0;
    line-height: 1.6;
}

.issue-review-details p strong {
    display: inline-block;
    min-width: 145px;
    color: #4b456e;
}

.issue-review-details form {
    margin-top: 25px;
    background: #f9f7ff;
    border: 1px solid #e8e2fa;
    padding: 24px;
    border-radius: 12px;
}

.issue-review-details label {
    display: block;
    margin-bottom: 12px;
    color: #34304d;
    font-size: 14px;
}

.issue-review-details textarea {
    background: white;
    border: 1px solid #dcd8ed;
    border-radius: 9px;
    padding: 14px;
    min-height: 110px;
}

.issue-review-details textarea:focus {
    outline: none;
    border-color: #705ce3;
    box-shadow: 0 0 0 3px rgba(112, 92, 227, 0.10);
}

.issue-review-details .approve {
    background: #d6f8e7;
    color: #11643e;
}

.issue-review-details .reject {
    background: #fde4e6;
    color: #9e2937;
}

.issue-review-details .approve,
.issue-review-details .reject {
    padding: 12px 20px;
    font-size: 13px;
    border-radius: 9px;
}

.issue-photo-section {
    background: #f8f7fc;
    padding: 18px;
    border-radius: 10px;
    margin: 15px 0;
}

.issue-photo {
    display: block;
    max-width: 350px;
    width: 100%;
    height: auto;
    margin-top: 12px;
    border-radius: 10px;
    border: 1px solid #e5e1f0;
    object-fit: cover;
}


/* Decision Action */
.decision-form {
    margin-top: 24px;
    padding: 24px;
    background: #faf9ff;
    border: 1px solid #e7e1f7;
    border-radius: 14px;
}

.decision-heading h3 {
    margin: 0 0 7px;
    color: #252640;
    font-size: 20px;
}

.decision-heading p {
    margin: 0 0 20px;
    color: #777f91;
}

.decision-options {
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    margin-bottom: 22px;
}

.decision-option {
    display: flex !important;
    align-items: center;
    gap: 10px;
    padding: 13px 20px;
    border: 1px solid #dedbea;
    background: white;
    border-radius: 10px;
    cursor: pointer;
    font-weight: 600;
}

.decision-option:has(input:checked) {
    border-color: #705ce3;
    background: #f0ecff;
    color: #5140b5;
}

.decision-option input {
    accent-color: #705ce3;
}

.decision-actions {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-top: 18px;
}

.cancel-btn {
    background: #eaecf3;
    color: #4b5563;
}

.confirm-btn {
    background: #705ce3;
    color: white;
}

.confirm-btn:hover {
    background: #5945c8;
}

/* Decision buttons - selected state */
.decision-tabs .decision-btn {
    opacity: 0.8;
    border: 2px solid transparent;
    transition: all 0.2s ease;
}

.decision-tabs .decision-btn.approve.active {
    background: #16a34a;
    color: #ffffff;
    border-color: #15803d;
    opacity: 1;
    box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.18);
}

.decision-tabs .decision-btn.reject.active {
    background: #dc2626;
    color: #ffffff;
    border-color: #b91c1c;
    opacity: 1;
    box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.18);
}

.decision-tabs .decision-btn.active::after {
    content: " ✓";
    font-weight: 800;
}


/* MODAL BACKDROP */
#review-backdrop:not([hidden]) {
    position: fixed;
    inset: 0;
    background: rgba(21, 24, 30, 0.60);
    z-index: 9998;
}

/* ISSUE DETAILS MODAL */
.issue-review-details:not([hidden]) {
    position: fixed;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    z-index: 9999;

    width: min(680px, calc(100vw - 32px));
    max-height: 85vh;
    overflow-y: auto;

    margin: 0;
    padding: 30px;
    background: #ffffff;
    border: 1px solid #e6ded2;
    border-radius: 20px;
    box-shadow: 0 25px 70px rgba(0,0,0,0.20);
}

.issue-review-details[hidden],
#review-backdrop[hidden] {
    display: none !important;
}

/* MODAL TITLE */
.issue-review-details h2 {
    color: #282c2d;
    font-size: 20px;
    padding-right: 45px;
    padding-bottom: 18px;
    border-bottom: 1px solid #eee9e2;
}

/* CLOSE BUTTON */
.modal-close {
    position: absolute;
    top: 20px;
    right: 22px;
    width: 35px;
    height: 35px;
    padding: 0;
    margin: 0;

    display: grid;
    place-items: center;

    background: #f5f3f0;
    color: #555;
    border: none;
    border-radius: 9px;
    font-size: 24px;
    cursor: pointer;
}

.modal-close:hover {
    background: #f1e8dd;
    color: #896333;
}

/* ISSUE DETAILS */
.issue-review-details p {
    background: #f8f7f5;
    border-radius: 9px;
    padding: 12px 15px;
    margin: 10px 0;
    font-size: 13px;
}

/* PHOTO */
.issue-review-details .issue-photo {
    max-width: 100%;
    max-height: 230px;
    object-fit: contain;
}

/* PREVENT BACKGROUND SCROLLING */
body.modal-open {
    overflow: hidden;
}

@media (max-width: 600px) {
    .issue-review-details:not([hidden]) {
        padding: 20px;
        max-height: 90vh;
    }
}

/* Compact Issue Details popup */
.issue-review-details:not([hidden]) {
    width: min(760px, calc(100vw - 32px));
    max-height: 88vh;
    padding: 22px 26px;
    overflow-y: auto;
}

/* Smaller issue information */
.issue-review-details p {
    margin: 7px 0;
    padding: 10px 14px;
    font-size: 13px;
}

/* Reduce photo section spacing */
.issue-review-details .issue-photo-section {
    padding: 12px 15px;
    margin: 10px 0;
}

.issue-review-details .issue-photo {
    max-height: 180px;
}

/* Compact Decision Action */
.issue-review-details .decision-form {
    margin-top: 14px;
    padding: 18px;
}

.issue-review-details .decision-tabs {
    margin: 8px 0 12px;
}

.issue-review-details textarea {
    min-height: 75px;
    margin: 8px 0;
}

/* Align Cancel and Confirm to the right */
.issue-review-details .form-actions,
.issue-review-details .decision-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 12px;
}


.issue-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: end;
    gap: 12px;
    margin: 20px 0;
}

.issue-search-group {
    flex: 1 1 260px;
}

.issue-filter-group {
    flex: 0 1 190px;
}

.issue-toolbar label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #896333;
    margin-bottom: 7px;
}

.issue-toolbar input,
.issue-toolbar select {
    width: 100%;
    height: 42px;
    border: 1px solid #E6DED2;
    background: #FCFAF6;
    border-radius: 8px;
    padding: 0 12px;
    font-size: 13px;
}

.issue-toolbar button {
    height: 42px;
    padding: 0 18px;
    margin: 0;
    border-radius: 8px;
    cursor: pointer;
}

.search-btn {
    background: #4A2F24;
    color: #FFFFFF;
    font-weight: 700;
}

.search-btn:hover {
    background: #654334;
    color: #FFFFFF;
}

.reset-btn {
    background: #F1E8DD;
    color: #896333;
    font-weight: 700;
}

.reset-btn:hover {
    background: #E6D6C2;
}

</style>
</head>

<body>

<!-- ADMIN SIDEBAR -->
<div class="sidebar">

    <div class="brand">
        <div class="brand-icon">
            <i class="fa-solid fa-shield-halved"></i>
        </div>
        <h2>Admin Panel
            <span>Management System</span>
        </h2>
    </div>

    <div class="menu-label">MAIN MENU</div>

    <a href="dashboard.php">
        <i class="fa-solid fa-house"></i>
        <span>Dashboard</span>
    </a>

    <a href="admins.php">
        <i class="fa-solid fa-user-shield"></i>
        <span>Admin Data</span>
    </a>

    <a href="users.php">
        <i class="fa-solid fa-users"></i>
        <span>User Data</span>
    </a>

    <a href="issues.php">
        <i class="fa-solid fa-chart-column"></i>
        <span>Reports Data</span>
    </a>

    <a href="manage-issue-status.php" class="active">
        <i class="fa-solid fa-clipboard-check"></i>
        <span>Manage Issue Status</span>
    </a>

    <div class="sidebar-bottom">
        <a href="../auth/logout.php">
            <i class="fa-solid fa-right-from-bracket"></i>
            <span>Logout</span>
        </a>
    </div>

</div>

<!-- MAIN CONTENT -->
<div class="admin-content">
<header class="issue-topbar">
    <div>
        <h2>Issue Management</h2>
        <p>Review and manage resident issue submissions</p>
    </div>

    <div class="admin-profile">
        <strong>Administrator</strong>
        <span>System Admin</span>
    </div>
</header>

<main>
    <h1>Manage Issue Status</h1>
    <p class="subtitle">
        Review reported issues and approve or reject submissions.
    </p>

    <?php if ($error !== ''): ?>
        <div class="alert error"><?= escapeHtml($error) ?></div>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
        <div class="alert success"><?= escapeHtml($success) ?></div>
    <?php endif; ?>

    <?php if (empty($issues)): ?>
        <div class="issue-card">No reported issues found.</div>
    <?php endif; ?>

    <!-- STEP 1: VIEW ISSUE REPORTS -->
<div class="issue-list-panel">
    <h2>Issue Reports</h2>
    <p class="issue-list-subtitle">
        Select a report to review its details and make a decision.
    </p>


<!-- SEARCH AND FILTER -->
<form class="issue-toolbar" id="issue-search-form">

    <div class="issue-search-group">
        <label for="issue-search">Search Issues</label>
        <input type="search"
               id="issue-search"
               placeholder="Search ID, issue type or resident name...">
    </div>

    <div class="issue-filter-group">
        <label for="issue-status-filter">Filter by Status</label>

        <select id="issue-status-filter">
            <option value="all">All Statuses</option>
            <option value="Pending">Pending</option>
            <option value="Approved">Approved</option>
            <option value="Rejected">Rejected</option>
        </select>

    </div>

    <button type="submit" class="search-btn">
        <i class="fa-solid fa-magnifying-glass"></i> Search
    </button>

    <button type="button" class="reset-btn" id="issue-reset-btn">
        Reset
    </button>

</form>

    <div class="issue-table-wrap">
        <table class="issue-list-table">
            <thead>
                <tr>
                    <th>Issue ID</th>
                    <th>Issue Type</th>
                    <th>Resident</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($issues as $item): ?>
                    <tr>
                        <td>#<?= (int)$item['id'] ?></td>
                        <td><?= escapeHtml($item['issue_type']) ?></td>
                        <td><?= escapeHtml($item['fname']) ?></td>
                        <td>
                            <span class="status <?= escapeHtml($item['status']) ?>">
                                <?= escapeHtml($item['status']) ?>
                            </span>
                        </td>
                        <td>
                            <button type="button"
                                    class="review-btn"
                                    onclick="openIssueReview(<?= (int)$item['id'] ?>)">
                                Review
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

    <!-- Popup dark background -->
<div id="review-backdrop" hidden></div>

    <!-- STEP 2: REVIEW ISSUE DETAILS -->
     <?php foreach ($issues as $issue): ?>
        <section class="issue-card issue-review-details"
         id="review-<?= (int)$issue['id'] ?>"
         hidden>
            <h2>
                Issue #<?= (int)$issue['id'] ?>
                — <?= escapeHtml($issue['issue_type']) ?>
            </h2>

            <button type="button"
        class="modal-close"
        onclick="closeIssueReview()"
        aria-label="Close issue details">
        &times;
    </button>

            <p>
                <strong>Resident:</strong>
                <?= escapeHtml($issue['fname']) ?>
            </p>

            <p>
                <strong>Location:</strong>
                <?= escapeHtml($issue['address']) ?>
            </p>

            <p>
                <strong>Description:</strong>
                <?= escapeHtml($issue['description']) ?>
            </p>

            <?php if (!empty($issue['photo'])): ?>
    <div class="issue-photo-section">
        <strong>Uploaded Photo:</strong>

        <img
            src="../uploads/<?= escapeHtml(basename($issue['photo'])) ?>"
            alt="Issue Report Photo"
            class="issue-photo"
        >
    </div>
<?php else: ?>
    <div class="issue-photo-section">
        <strong>Uploaded Photo:</strong>
        <p>No photo uploaded.</p>
    </div>
<?php endif; ?>

            <p>
                <strong>Submitted:</strong>
                <?= escapeHtml($issue['created_at']) ?>
            </p>

            <p>
                <strong>Current Status:</strong>
                <span class="status <?= escapeHtml($issue['status']) ?>">
                    <?= escapeHtml($issue['status']) ?>
                </span>
            </p>

        <?php if ($issue['status'] === 'Pending'): ?>
    <form method="POST" onsubmit="return validateDecision(this);">

        <input type="hidden" name="issue_id" value="<?= (int)$issue['id'] ?>">
        <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['issue_csrf']) ?>">
        <input type="hidden" name="decision" class="decision-input">

        <div class="decision-action">
            <strong>Decision Action</strong>

            <div class="decision-tabs">
                <button type="button"
                        class="decision-btn approve"
                        onclick="setDecision(this, 'Approved', this.form)">
                    Approve
                </button>

                <button type="button"
                        class="decision-btn reject"
                        onclick="setDecision(this, 'Rejected', this.form)">
                    Reject
                </button>
            </div>
        </div>

        <label for="remarks-<?= (int)$issue['id'] ?>">
            <strong>Approval Notes (Optional)</strong>
        </label>

        <textarea
            id="remarks-<?= (int)$issue['id'] ?>"
            name="remarks"
            maxlength="2000"
            placeholder="Optional for approval, required for rejection."
        ></textarea>

        <div class="reject-note">
            If Reject is selected, rejection reason is required.
        </div>

        <div class="form-actions">
            <button type="reset" class="cancel-btn">Cancel</button>
            <button type="submit" class="confirm-btn">Confirm</button>
        </div>
    </form>
<?php else: ?>
                <p>
                    <strong>Decision Date:</strong>
                    <?= escapeHtml($issue['decision_date'] ?? 'N/A') ?>
                </p>

                <p>
                    <strong>Admin Remarks:</strong>
                    <?= escapeHtml($issue['admin_remarks'] ?: 'None') ?>
                </p>

                <small>This issue has already been reviewed.</small>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</main>
</div> <! -- End of admin-content -->

<script>

function openIssueReview(issueId) {
    const selectedCard = document.getElementById(
        'review-' + issueId
    );

    if (!selectedCard) {
        alert('Issue details not found.');
        return;
    }

    document.querySelectorAll('.issue-review-details')
        .forEach(card => {
            card.hidden = true;
            card.style.display = 'none';
        });

    selectedCard.hidden = false;
    selectedCard.style.display = 'block';

    document.getElementById('review-backdrop').hidden = false;
    document.body.classList.add('modal-open');
}

function closeIssueReview() {
    document.querySelectorAll('.issue-review-details')
        .forEach(card => {
            card.hidden = true;
            card.style.display = 'none';
        });

    document.getElementById('review-backdrop').hidden = true;
    document.body.classList.remove('modal-open');
}

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeIssueReview();
    }
});

function setDecision(button, decision, form) {
    const input = form.querySelector('.decision-input');
    input.value = decision;

    form.querySelectorAll('.decision-btn').forEach(btn => {
        btn.classList.remove('active');
    });

    button.classList.add('active');
}

function validateDecision(form) {
    const decision = form.querySelector('.decision-input').value;
    const remarks = form.querySelector('textarea').value.trim();

    if (!decision) {
        alert('Please select Approve or Reject first.');
        return false;
    }

    if (decision === 'Rejected' && !remarks) {
        alert('Please enter a reason for rejecting this issue.');
        return false;
    }

    return confirm('Are you sure you want to ' + decision.toLowerCase() + ' this issue?');
}


const searchForm = document.getElementById('issue-search-form');
const searchInput = document.getElementById('issue-search');
const statusFilter = document.getElementById('issue-status-filter');
const resetButton = document.getElementById('issue-reset-btn');

function filterIssues() {
    const keyword = searchInput.value.trim().toLowerCase();
    const selectedStatus = statusFilter.value;

    const rows = document.querySelectorAll(
        '.issue-list-table tbody tr'
    );

    rows.forEach(row => {
        const cells = row.querySelectorAll('td');
        if (cells.length !== 5) return;

        const text = (
            cells[0].textContent + ' ' +
            cells[1].textContent + ' ' +
            cells[2].textContent
        ).toLowerCase();

        const status = cells[3].textContent.trim();

        const matchesSearch = text.includes(keyword);
        const matchesStatus =
            selectedStatus === 'all' || status === selectedStatus;

        row.hidden = !(matchesSearch && matchesStatus);
        row.style.display =
            matchesSearch && matchesStatus ? '' : 'none';
    });
}

searchForm.addEventListener('submit', function(event) {
    event.preventDefault();
    filterIssues();
});

searchInput.addEventListener('input', filterIssues);
statusFilter.addEventListener('change', filterIssues);

resetButton.addEventListener('click', function() {
    searchInput.value = '';
    statusFilter.value = 'all';
    filterIssues();
});

</script>

</body>
</html>
