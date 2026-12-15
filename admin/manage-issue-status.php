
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

h1 { color: #543678; }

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
</style>
</head>

<body>

<header>
    <strong>Kampung Sentosa — Admin Portal</strong>
    <a href="dashboard.php">Back to Dashboard</a>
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

    <?php foreach ($issues as $issue): ?>
        <section class="issue-card">
            <h2>
                Issue #<?= (int)$issue['id'] ?>
                — <?= escapeHtml($issue['issue_type']) ?>
            </h2>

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
                <form method="POST"
                      onsubmit="return validateDecision(this);">

                    <input type="hidden" name="issue_id"
                           value="<?= (int)$issue['id'] ?>">

                    <input type="hidden" name="csrf"
                           value="<?= escapeHtml($_SESSION['issue_csrf']) ?>">

                    <label for="remarks-<?= (int)$issue['id'] ?>">
                        <strong>Approval Notes / Rejection Reason</strong>
                    </label>

                    <textarea
                        id="remarks-<?= (int)$issue['id'] ?>"
                        name="remarks"
                        maxlength="2000"
                        placeholder="Optional for approval, required for rejection."
                    ></textarea>

                    <button class="approve" type="submit"
                            name="decision" value="Approved">
                        Approve Issue
                    </button>

                    <button class="reject" type="submit"
                            name="decision" value="Rejected">
                        Reject Issue
                    </button>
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

<script>
function validateDecision(form) {
    const button = document.activeElement;
    const decision = button?.value;
    const remarks = form.querySelector('textarea').value.trim();

    if (decision === 'Rejected' && !remarks) {
        alert('Please enter a reason for rejecting this issue.');
        return false;
    }

    return confirm('Are you sure you want to ' +
        decision.toLowerCase() + ' this issue?');
}
</script>

</body>
</html>
