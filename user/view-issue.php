<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
require __DIR__ . '/../includes/user_auth.php';
require_once __DIR__ . '/../config/database.php';

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Validate issue ID
$issueId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$issueId || $issueId < 1) {
    http_response_code(400);
    exit('Invalid issue ID.');
}

// Only fetch issue belonging to logged-in resident
$stmt = $conn->prepare(
    "SELECT id, fname, address, contact, issue_type,
            description, photo, status, created_at,
            decision_date, admin_remarks
     FROM issues
     WHERE id = ? AND user_id = ?
     LIMIT 1"
);

$stmt->bind_param('ii', $issueId, $current_user_id);
$stmt->execute();
$issue = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$issue) {
    http_response_code(404);
    exit('Issue not found or access denied.');
}

$status = $issue['status'] ?? 'Pending';
$isFinal = in_array($status, ['Approved', 'Rejected'], true);

$decisionLabel = $status === 'Approved'
    ? 'Approved Date'
    : ($status === 'Rejected' ? 'Rejected Date' : 'Decision Date');

$submittedAt = strtotime($issue['created_at']);
$decisionAt = !empty($issue['decision_date'])
    ? strtotime($issue['decision_date'])
    : false;

// Format MYT (assuming DB timestamps are stored in MYT)
$submittedText = $submittedAt !== false
    ? date('d/m/Y, h:i A', $submittedAt)
    : 'Date unavailable';

if ($status === 'Pending') {
    $decisionText = 'N/A — Awaiting Admin Review';
} elseif (!$decisionAt) {
    $decisionText = 'Decision date unavailable';
} else {
    $decisionText = date('d/m/Y, h:i A', $decisionAt) . ' (MYT)';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Issue Details | Kampung Sentosa</title>
<style>
* { box-sizing: border-box; }
body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f7f5fc;
    color: #26253a;
}
.topbar {
    background: #65468b;
    color: #fff;
    padding: 22px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
}
.topbar a { color: white; text-decoration: none; }
main {
    max-width: 1000px;
    margin: 35px auto;
    padding: 0 20px;
}
.card {
    background: white;
    border: 1px solid #e8e3f0;
    border-radius: 16px;
    padding: 28px;
    margin-bottom: 20px;
    box-shadow: 0 5px 20px #00000009;
}
h1 { margin: 0 0 8px; color: #513878; }
.subtitle { color: #777; margin-bottom: 25px; }
.details-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
}
.field {
    background: #f8f7fc;
    padding: 18px;
    border-radius: 10px;
}
.field-label {
    color: #6b6680;
    font-size: 13px;
    margin-bottom: 8px;
}
.field-value {
    font-weight: 600;
    line-height: 1.6;
    overflow-wrap: anywhere;
}
.full { grid-column: 1 / -1; }
.status {
    display: inline-block;
    border-radius: 8px;
    padding: 8px 14px;
    font-weight: 700;
    font-size: 13px;
}
.Pending { background: #fff2c7; color: #8a6500; }
.Approved, .Resolved { background: #d9f9e7; color: #166534; }
.Rejected { background: #fee2e2; color: #991b1b; }
.In-Progress { background: #dbeafe; color: #1d4ed8; }
.decision {
    background: #f0ebfc;
    border: 1px solid #e1d8fa;
    padding: 22px;
    border-radius: 12px;
}
.decision.approved {
    background: #e7f8ee;
    border-color: #b9e5ce;
}
.decision.rejected {
    background: #fff0f0;
    border-color: #f3c6cc;
}
.photo {
    max-width: 100%;
    width: 360px;
    border-radius: 12px;
    margin-top: 12px;
    border: 1px solid #e5e1ee;
}
.back {
    display: inline-block;
    padding: 12px 18px;
    background: #705ce3;
    color: white;
    text-decoration: none;
    border-radius: 9px;
    margin-bottom: 20px;
}
@media(max-width: 650px) {
    .details-grid { grid-template-columns: 1fr; }
    .card { padding: 18px; }
}


* {
    box-sizing: border-box;
}

:root {
    --dark: #282C2D;
    --brown: #896333;
    --gold: #B99058;
    --cream: #F8F5EF;
    --soft: #FCFAF6;
    --border: #E6DED2;
    --muted: #756F66;
}

body {
    margin: 0;
    font-family: 'Inter', 'Segoe UI', Arial, sans-serif;
    background: var(--cream);
    color: var(--dark);
}

/* Resident header */
.topbar {
    background: #ffffff;
    color: var(--dark);
    border-bottom: 1px solid var(--border);
    padding: 17px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
}

.topbar a {
    color: var(--brown);
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
}

/* Compact page */
main {
    max-width: 850px;
    margin: 24px auto;
    padding: 0 16px 30px;
}

/* Back button */
.back {
    display: inline-block;
    background: #F1E8DD;
    color: var(--brown);
    border: 1px solid var(--border);
    text-decoration: none;
    border-radius: 9px;
    padding: 10px 15px;
    margin-bottom: 15px;
    font-size: 13px;
    font-weight: 600;
}

/* Content cards */
.card {
    background: #ffffff;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 24px;
    margin-bottom: 18px;
    box-shadow: 0 4px 15px rgba(40,44,45,0.04);
}

.card h1 {
    color: var(--dark);
    font-size: 23px;
    font-weight: 800;
    margin: 0 0 8px;
}

.card h2 {
    color: var(--dark);
    font-size: 18px;
    margin: 0 0 16px;
}

.subtitle {
    color: var(--muted);
    font-size: 13px;
    margin: 0 0 20px;
}

/* Issue details */
.details-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.field {
    background: var(--soft);
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 14px 16px;
}

.field-label {
    color: var(--brown);
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 6px;
}

.field-value {
    color: var(--dark);
    font-size: 13px;
    font-weight: 600;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.full {
    grid-column: 1 / -1;
}

/* Uploaded photo */
.photo {
    display: block;
    width: 100%;
    max-width: 340px;
    height: auto;
    max-height: 250px;
    object-fit: contain;
    margin-top: 12px;
    border: 1px solid var(--border);
    border-radius: 10px;
}

/* Status */
.status {
    display: inline-block;
    border-radius: 8px;
    padding: 7px 12px;
    font-weight: 700;
    font-size: 12px;
    white-space: nowrap;
}

.status.Pending {
    background: #FFF2C7;
    color: #876000;
}

.status.Approved,
.status.Resolved {
    background: #DCFCE7;
    color: #166534;
}

.status.Rejected {
    background: #FEE2E2;
    color: #991B1B;
}

.status.In-Progress {
    background: #DBEAFE;
    color: #1D4ED8;
}

/* Admin decision */
.decision {
    background: #F1E8DD;
    border: 1px solid var(--border);
    border-left: 4px solid var(--gold);
    border-radius: 10px;
    padding: 18px;
}

.decision.approved {
    background: #EAF7EF;
    border-color: #C9E8D2;
    border-left-color: #38A169;
}

.decision.rejected {
    background: #FFF0F0;
    border-color: #F2CACC;
    border-left-color: #D94A56;
}

.decision .field-value {
    font-size: 14px;
}

.decision p {
    border-top: 1px solid rgba(40,44,45,0.10);
    padding-top: 12px;
    margin: 12px 0 0;
    font-size: 13px;
    line-height: 1.5;
}

/* Responsive */
@media (max-width: 650px) {
    .details-grid {
        grid-template-columns: 1fr;
    }

    .card {
        padding: 18px;
    }

    .topbar {
        flex-wrap: wrap;
    }
}

/* Display inside Resident popup only */
body.modal-view {
    background: #ffffff;
}

body.modal-view .topbar,
body.modal-view .back {
    display: none;
}

body.modal-view main {
    max-width: 100%;
    margin: 0;
    padding: 24px;
}

body.modal-view .card {
    border: none;
    box-shadow: none;
    padding: 0;
    margin-bottom: 22px;
}

body.modal-view .card h1 {
    font-size: 21px;
}

</style>
</head>
<body class="<?= isset($_GET['modal']) && $_GET['modal'] === '1' ? 'modal-view' : '' ?>">

<div class="topbar">
    <strong>Kampung Sentosa — Resident Portal</strong>
    <a href="issues.php">Back to Reported Issues</a>
</div>

<main>
    <a href="issues.php" class="back">← Back to My Issues</a>

    <div class="card">
        <h1>Issue #<?= (int)$issue['id'] ?> — Issue Details</h1>
        <p class="subtitle">
            View the current status and details of your submitted report.
        </p>

        <div class="details-grid">
            <div class="field">
                <div class="field-label">Issue ID</div>
                <div class="field-value">#<?= (int)$issue['id'] ?></div>
            </div>

            <div class="field">
                <div class="field-label">Category</div>
                <div class="field-value"><?= e($issue['issue_type']) ?></div>
            </div>

            <div class="field">
                <div class="field-label">Resident</div>
                <div class="field-value"><?= e($issue['fname']) ?></div>
            </div>

            <div class="field">
                <div class="field-label">Submitted Date</div>
                <div class="field-value"><?= e($submittedText) ?></div>
            </div>

            <div class="field full">
                <div class="field-label">Location</div>
                <div class="field-value"><?= e($issue['address']) ?></div>
            </div>

            <div class="field full">
                <div class="field-label">Description</div>
                <div class="field-value"><?= e($issue['description']) ?></div>
            </div>

            <?php if (!empty($issue['photo'])): ?>
            <div class="field full">
                <div class="field-label">Uploaded Photo</div>
                <img class="photo"
                     src="../uploads/<?= e(basename($issue['photo'])) ?>"
                     alt="Uploaded issue photo">
            </div>
            <?php endif; ?>

            <div class="field full">
                <div class="field-label">Current Status</div>
                <span class="status <?= e(str_replace(' ', '-', $status)) ?>">
                    <?= e($status) ?>
                </span>
            </div>
        </div>
    </div>

    <div class="card">
        <h2>Admin Decision</h2>

        <div class="decision <?= $status === 'Approved' ? 'approved' : ($status === 'Rejected' ? 'rejected' : '') ?>">
            <div class="field-label"><?= e($decisionLabel) ?></div>
            <div class="field-value"><?= e($decisionText) ?></div>

            <?php if ($isFinal && !empty($issue['admin_remarks'])): ?>
                <p>
                    <strong><?= $status === 'Rejected' ? 'Rejection Reason' : 'Approval Notes' ?>:</strong>
                    <?= e($issue['admin_remarks']) ?>
                </p>
            <?php endif; ?>
        </div>
    </div>
</main>

</body>
</html>
