<?php
session_start();

require_once __DIR__ . '/../config/database.php';

// Verify the identity established by a successful administrator login.
$currentAdminId = filter_var($_SESSION['admin_id'] ?? null, FILTER_VALIDATE_INT);
if (!$currentAdminId || $currentAdminId < 1 || isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit('Access denied. Admin login required.');
}
$identity = $conn->prepare('SELECT id, username, email FROM myadmin WHERE id = ?');
$identity->bind_param('i', $currentAdminId);
$identity->execute();
$currentAdmin = $identity->get_result()->fetch_assoc();
$identity->close();
if (!$currentAdmin) {
    http_response_code(403);
    exit('Access denied. Admin account not found.');
}

$admin = $currentAdmin;
$adminId = $currentAdminId;

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// Date range is inclusive: 00:00 on From through 23:59:59 on To.
function validDateString($date) {
    if ($date === '') return true;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

if (empty($_SESSION['report_csrf'])) {
    $_SESSION['report_csrf'] = bin2hex(random_bytes(32));
}
$isExport = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['export'] ?? '') === 'csv';
if ($isExport && !hash_equals($_SESSION['report_csrf'], (string)($_POST['csrf'] ?? ''))) {
    http_response_code(403);
    exit('Invalid report request.');
}
$input = $isExport ? $_POST : $_GET;
$from = trim((string)($input['from'] ?? ''));
$to = trim((string)($input['to'] ?? ''));
$error = '';
if (!validDateString($from) || !validDateString($to)) {
    $error = 'Please enter valid dates.';
} elseif ($from !== '' && $to !== '' && $from > $to) {
    $error = 'From date cannot be later than To date.';
}

// Use prepared parameters to filter records within the selected period.
$conditions = [];
$params = [];
$types = '';
if ($error === '') {
    if ($from !== '') {
        $conditions[] = 'created_at >= ?';
        $params[] = $from . ' 00:00:00';
        $types .= 's';
    }
    if ($to !== '') {
        $conditions[] = 'created_at < DATE_ADD(?, INTERVAL 1 DAY)';
        $params[] = $to;
        $types .= 's';
    }
}

// CSV export uses the same dates and the current search/category selections.
if ($isExport) {
    $exportType = trim((string)($_POST['type'] ?? ''));
    $exportSearch = trim((string)($_POST['search'] ?? ''));
    $exportStatus = trim((string)($_POST['status'] ?? ''));
    if ($exportStatus !== '') {
        if ($exportStatus === 'Rejected') {
            $conditions[] = "LOWER(TRIM(status)) IN ('reject', 'rejected')";
        } else {
            $conditions[] = 'LOWER(TRIM(status)) = ?';
            $params[] = strtolower($exportStatus);
            $types .= 's';
        }
    }
    if ($exportType !== '') {
        $conditions[] = 'issue_type = ?';
        $params[] = $exportType;
        $types .= 's';
    }
    if ($exportSearch !== '') {
        $conditions[] = "CONCAT_WS(' ', id, fname, address, contact, issue_type, description, status, decision_date, admin_remarks, reviewed_by_admin_id, created_at) LIKE ? ESCAPE '!'";
        $params[] = '%' . strtr($exportSearch, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $types .= 's';
    }
}

$columns = 'id, fname, address, contact, issue_type, description, photo, created_at, status, decision_date, admin_remarks, reviewed_by_admin_id';
$query = "SELECT $columns FROM issues";
if ($conditions) $query .= ' WHERE ' . implode(' AND ', $conditions);
$query .= ' ORDER BY created_at DESC, id DESC';

$issues = [];
$categories = [];
$statuses = [];
if ($error === '') {
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        http_response_code(500);
        exit('Could not prepare report query.');
    }
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $issues[] = $row;
        if (!empty($row['status'])) $statuses[$row['status']] = true;
        if (!empty($row['issue_type'])) $categories[$row['issue_type']] = true;
    }
    $stmt->close();
}

if ($isExport) {
    if ($error !== '') {
        http_response_code(400);
        exit($error);
    }
    // Record CSV generation using the V2 reports table.
    $reportType = 'Issues';
    $outputFormat = 'CSV';
    $startDate = $from === '' ? null : $from;
    $endDate = $to === '' ? null : $to;
    $log = $conn->prepare('INSERT INTO reports (admin_id, report_type, start_date, end_date, output_format) VALUES (?, ?, ?, ?, ?)');
    if (!$log) {
        http_response_code(500);
        exit('Could not prepare report history.');
    }
    $log->bind_param('issss', $adminId, $reportType, $startDate, $endDate, $outputFormat);
    if (!$log->execute()) {
        http_response_code(500);
        exit('Could not save report history.');
    }
    $log->close();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="kg_sentosa_report_' . date('Ymd_His') . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Issue ID','Resident Name','Address','Contact','Issue Type','Description','Status','Decision Date','Admin Remarks','Reviewed By Admin ID','Submitted At']);
    foreach ($issues as $issue) {
        $values = [
            $issue['id'], $issue['fname'], $issue['address'], $issue['contact'],
            $issue['issue_type'], $issue['description'], $issue['status'],
            $issue['decision_date'], $issue['admin_remarks'], $issue['reviewed_by_admin_id'], $issue['created_at']
        ];
        // Prevent spreadsheet formula injection when CSV is opened in Excel.
        $values = array_map(function ($value) {
            $value = (string)$value;
            return preg_match('/^[\x00-\x20]*[=+@\-]/', $value) ? "'" . $value : $value;
        }, $values);
        fputcsv($out, $values);
    }
    fclose($out);
    exit;
}

$totalReports = count($issues);
$categoryNames = array_keys($categories);
sort($categoryNames);
$statusNames = ['Pending', 'Approved', 'Rejected'];
$issuesJson = json_encode($issues, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

// Validate local image path for display.
// Adjust allowed folders if your upload structure differs.
function safePhoto($path) {
    $path = trim((string)$path);

    if ($path === '') return '';

    if (preg_match(
        '~^(https?://|//|data:|javascript:|/|\\\\)~i',
        $path
    )) {
        return '';
    }

    $path = str_replace('\\', '/', $path);

    if (str_contains($path, '..')) {
        return '';
    }

    return '../' . $path;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport"
content="width=device-width, initial-scale=1.0">

<title>Reported Issues Management</title>

<link rel="icon" href="../assets/images/dadmin.png">

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
rel="stylesheet">

<style>
:root {
    --navy: #282C2D;
    --purple: #896333;
    --purple-light: #F1E8DD;
    --background: #F8F5EF;
    --text: #282C2D;
    --muted: #756F66;
    --border: #E6DED2;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', sans-serif;
    background: var(--background);
    color: var(--text);
}

/* NAVBAR */
.navbar {
    height: 78px;
    padding: 0 5%;
    background: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-bottom: 1px solid var(--border);
}

.logo {
    display: flex;
    align-items: center;
    gap: 12px;
    color: var(--navy);
    font-size: 19px;
    font-weight: 800;
}

.logo-icon {
    width: 42px;
    height: 42px;
    background: var(--purple);
    color: white;
    border-radius: 12px;
    display: grid;
    place-items: center;
}

.back-btn {
    background: var(--purple-light);
    color: var(--purple);
    text-decoration: none;
    padding: 11px 19px;
    border-radius: 10px;
    font-weight: 700;
    font-size: 13px;
    display: flex;
    align-items: center;
    gap: 9px;
    transition: .2s;
}

.back-btn:hover {
    background: #E7D7C1;
}

/* MAIN CONTENT */
.container {
    width: 94%;
    max-width: 1450px;
    margin: 40px auto;
}

.page-heading {
    margin-bottom: 28px;
}

.page-heading h1 {
    color: var(--navy);
    font-size: 26px;
    font-weight: 800;
    margin-bottom: 10px;
}

.page-heading p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.7;
}

/* SUMMARY CARD */
.summary-card {
    background: white;
    border: 1px solid var(--border);
    padding: 25px;
    border-radius: 18px;
    box-shadow: 0 5px 20px #282C2D06;
    display: flex;
    align-items: center;
    gap: 20px;
    margin-bottom: 27px;
}

.summary-icon {
    width: 60px;
    height: 60px;
    border-radius: 16px;
    background: var(--purple-light);
    color: var(--purple);
    display: grid;
    place-items: center;
    font-size: 25px;
}

.summary-card p {
    font-size: 12px;
    color: var(--muted);
    margin-bottom: 7px;
}

.summary-card h2 {
    font-size: 29px;
    font-weight: 800;
}

/* TABLE CARD */
.table-card {
    background: white;
    border-radius: 18px;
    border: 1px solid var(--border);
    padding: 28px;
    box-shadow: 0 5px 20px #282C2D06;
}

.table-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;
    margin-bottom: 25px;
}

.table-title h2 {
    font-size: 17px;
    font-weight: 800;
    margin-bottom: 7px;
}

.table-title p {
    font-size: 12px;
    color: var(--muted);
}

/* FILTERS */
.filters {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.search-box {
    position: relative;
}

.search-box i {
    position: absolute;
    left: 15px;
    top: 50%;
    transform: translateY(-50%);
    color: #8B8276;
}

.search-box input,
.filter-select {
    padding: 13px;
    border: 1px solid #E6DED2;
    border-radius: 10px;
    background: #FCFAF6;
    outline: none;
    font-family: inherit;
    font-size: 12px;
    color: var(--text);
}

.search-box input {
    padding-left: 42px;
    width: 250px;
}

.filter-select {
    min-width: 170px;
    max-width: 240px;
}

.search-box input:focus,
.filter-select:focus {
    border-color: var(--purple);
    background: white;
}

/* TABLE */
.table-responsive {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    text-align: left;
}

thead {
    background: #F1E8DD;
}

th {
    padding: 17px 14px;
    font-size: 11px;
    color: #896333;
    font-weight: 700;
    white-space: nowrap;
}

td {
    padding: 17px 14px;
    font-size: 12px;
    border-bottom: 1px solid #EEE8DF;
    vertical-align: middle;
}

tbody tr:hover {
    background: #FCFAF6;
}

tbody tr:last-child td {
    border-bottom: none;
}

.id-badge {
    background: var(--purple-light);
    color: var(--purple);
    padding: 7px 10px;
    border-radius: 8px;
    font-weight: 700;
    font-size: 11px;
}

.name-cell {
    font-weight: 700;
    min-width: 100px;
}

.address-cell {
    color: #756F66;
    max-width: 190px;
    line-height: 1.6;
}

.contact-cell {
    white-space: nowrap;
}

.issue-badge {
    background: #F1E8DD;
    color: #896333;
    border-radius: 8px;
    padding: 8px 11px;
    display: inline-block;
    font-size: 11px;
    font-weight: 700;
    line-height: 1.5;
    max-width: 180px;
}

.description-cell {
    max-width: 190px;
    color: #756F66;
    line-height: 1.6;
}

.truncate {
    max-width: 180px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.photo-preview {
    width: 65px;
    height: 55px;
    object-fit: cover;
    border-radius: 9px;
    border: 1px solid var(--border);
    cursor: pointer;
    transition: .2s;
}

.photo-preview:hover {
    transform: scale(1.06);
}

.no-photo {
    color: #756F66;
    font-size: 11px;
}

.date-cell {
    white-space: nowrap;
    line-height: 1.8;
    font-size: 11px;
    color: #756F66;
}

.date-cell strong {
    color: var(--text);
    font-size: 12px;
}

/* BUTTONS */
.btn {
    border: none;
    cursor: pointer;
    padding: 10px 14px;
    border-radius: 9px;
    font-family: inherit;
    font-weight: 700;
    font-size: 11px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    transition: .2s;
    white-space: nowrap;
}

.btn-view {
    color: var(--purple);
    background: var(--purple-light);
}

.btn-view:hover {
    background: #E7D7C1;
}

.btn-close {
    color: #625C54;
    background: #F1E8DD;
}

.btn-close:hover {
    background: #E7D7C1;
}

/* MODAL */
.modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(40,44,45,.6);
    align-items: center;
    justify-content: center;
    z-index: 999;
    padding: 20px;
}

.modal.show {
    display: flex;
}

.modal-content {
    width: 100%;
    max-width: 650px;
    max-height: 90vh;
    overflow-y: auto;
    background: white;
    border-radius: 20px;
    padding: 30px;
    box-shadow: 0 20px 60px #0002;
}

.modal-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
}

.modal-heading h2 {
    font-size: 19px;
    font-weight: 800;
}

.close-icon {
    width: 34px;
    height: 34px;
    border: none;
    border-radius: 9px;
    background: #F1E8DD;
    color: #756F66;
    font-size: 17px;
    cursor: pointer;
    flex-shrink: 0;
}

.detail-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.detail-item {
    min-width: 0;
}

.detail-item.full {
    grid-column: 1 / -1;
}

.detail-item label {
    display: block;
    font-size: 11px;
    font-weight: 700;
    color: var(--muted);
    margin-bottom: 9px;
}

.detail-value {
    background: #FCFAF6;
    border: 1px solid var(--border);
    padding: 13px;
    border-radius: 10px;
    font-size: 13px;
    line-height: 1.7;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.detail-image {
    max-width: 100%;
    max-height: 300px;
    object-fit: contain;
    border-radius: 12px;
    cursor: pointer;
}

.modal-actions {
    display: flex;
    justify-content: flex-end;
    margin-top: 25px;
}

/* PHOTO VIEWER */
.image-modal-content {
    max-width: 850px;
    text-align: center;
}

.full-image {
    max-width: 100%;
    max-height: 70vh;
    object-fit: contain;
    border-radius: 12px;
}

/* EMPTY STATE */
.empty-message {
    padding: 35px;
    text-align: center;
    color: var(--muted);
    font-size: 13px;
}

.footer {
    text-align: center;
    padding: 30px;
    color: #756F66;
    font-size: 11px;
}

@media(max-width: 900px) {
    .table-header {
        flex-direction: column;
        align-items: stretch;
    }

    .filters {
        width: 100%;
    }

    .search-box {
        flex: 1;
    }

    .search-box input {
        width: 100%;
    }

    table {
        min-width: 1180px;
    }
}

@media(max-width: 600px) {
    .navbar {
        padding: 0 15px;
    }

    .logo {
        font-size: 15px;
    }

    .back-btn {
        padding: 10px;
        font-size: 11px;
    }

    .container {
        margin: 25px auto;
    }

    .page-heading h1 {
        font-size: 21px;
    }

    .table-card {
        padding: 18px;
    }

    .filters {
        flex-direction: column;
    }

    .filter-select {
        max-width: none;
        width: 100%;
    }

    .detail-grid {
        grid-template-columns: 1fr;
    }

    .detail-item.full {
        grid-column: auto;
    }

    .modal-content {
        padding: 20px;
    }
}
/* DATE FILTER CARD */
.date-filter-card {background:#fff;border:1px solid var(--border);border-radius:18px;padding:24px;margin-bottom:22px;box-shadow:0 5px 20px #282C2D06}
.date-filter-heading h2 {font-size:17px;color:var(--navy);margin-bottom:8px}
.date-filter-heading h2 i {color:var(--purple);margin-right:7px}
.date-filter-heading p,.date-results {color:var(--muted);font-size:12px;line-height:1.7}
.date-controls {display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-top:19px}
.date-controls label {display:flex;flex-direction:column;gap:7px;font-size:12px;font-weight:700;color:var(--navy)}
.date-controls input {width:170px;max-width:100%;font:inherit;font-weight:400;padding:11px;border:1px solid #E6DED2;border-radius:9px;background:#FCFAF6;color:var(--text)}
.date-controls button,.date-controls a {min-height:42px;padding:11px 14px;border-radius:9px;font:600 12px Inter,sans-serif;cursor:pointer;text-decoration:none;border:0;display:inline-flex;align-items:center;justify-content:center;gap:7px}
.date-apply {background:var(--purple);color:#fff}
.date-export {background:#16835d;color:#fff}
.date-controls .date-reset {background:#F1E8DD;color:#896333}
.date-error {background:#fff0f0;color:#9f2424;padding:10px;margin-top:12px;border-radius:8px;font-size:13px}
.date-results {margin-top:16px}
@media(max-width:600px){.date-controls label,.date-controls input,.date-controls button,.date-controls a{width:100%}.date-filter-card{padding:18px}}
.status-badge {display:inline-block;padding:8px 11px;border-radius:8px;background:#F1E8DD;color:#896333;font-weight:700;white-space:nowrap}
/* Dashboard-style sidebar */
.sidebar {position:fixed;inset:0 auto 0 0;width:250px;background:#282C2D;color:#fff;display:flex;flex-direction:column;padding:28px 14px 18px;z-index:100;overflow-y:auto}
.sidebar-brand {display:flex;align-items:center;gap:12px;padding:5px 12px 40px}
.sidebar-brand strong {font-size:19px;display:block}
.sidebar-brand small {font-size:11px;color:#D5CEC3}
.sidebar-label {font-size:10px;letter-spacing:1.8px;color:#C2B6A6;font-weight:700;padding:10px 15px}
.sidebar-link {display:flex;align-items:center;gap:14px;padding:15px;border-radius:11px;text-decoration:none;color:#E1D9CE;font-size:13px;margin:5px 0;font-weight:500}
.sidebar-link i {width:20px;text-align:center;font-size:17px}
.sidebar-link:hover,.sidebar-link.active {background:#B99058;color:#282C2D}
.sidebar-bottom {margin-top:auto;border-top:1px solid #494B48;padding-top:14px}
.sidebar-bottom .sidebar-link {color:#ffb8c6}
.page-shell {margin-left:250px;min-width:0;min-height:100vh}
.navbar {padding:0 32px}
.navbar .logo {font-size:19px}
.top-subtitle {font-size:12px;color:var(--muted);font-weight:400;margin-top:5px}
.top-account {display:flex;align-items:center;gap:12px;text-align:right;font-size:13px;font-weight:700;color:var(--navy)}
.top-account small {display:block;color:var(--muted);font-size:11px;font-weight:400;margin-top:4px}
.top-account .logo-icon {background:var(--purple-light);color:var(--purple)}
@media(max-width:850px){.sidebar{width:76px;padding:18px 8px}.sidebar-brand{padding:8px 9px 26px}.sidebar-brand div:last-child,.sidebar-label,.sidebar-link span{display:none}.sidebar-link{justify-content:center;padding:15px 8px}.page-shell{margin-left:76px}.navbar{padding:0 18px}.top-account div:first-child{display:none}.container{width:94%}}
@media(max-width:480px){.sidebar{width:58px;padding:12px 5px}.sidebar-brand{padding:8px 3px 20px}.sidebar-brand .logo-icon{width:40px;height:40px}.page-shell{margin-left:58px}.navbar .logo{font-size:16px}.top-subtitle{font-size:10px}}



/* Shared warm gold branding */
.sidebar-brand .logo-icon {background:#B99058;color:#282C2D;}
</style>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>

<body>

<aside class="sidebar" aria-label="Admin navigation">
    <div class="sidebar-brand">
        <div class="logo-icon"><i class="fa-solid fa-shield-halved"></i></div>
        <div><strong>Admin Panel</strong><small>Management System</small></div>
    </div>
    <div class="sidebar-label">MAIN MENU</div>
    <nav>
        <a class="sidebar-link" href="dashboard.php" title="Dashboard"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
        <a class="sidebar-link" href="admins.php" title="Admin Data"><i class="fa-solid fa-user-shield"></i><span>Admin Data</span></a>
        <a class="sidebar-link" href="users.php" title="User Data"><i class="fa-solid fa-users"></i><span>User Data</span></a>
        <a class="sidebar-link active" href="issues.php" aria-current="page" title="Reports Data"><i class="fa-solid fa-chart-column"></i><span>Reports Data</span></a>
        <a class="sidebar-link" href="manage-issue-status.php" title="Issue Status"><i class="fa-solid fa-clipboard-check"></i><span>Issue Status</span></a>
    </nav>
    <div class="sidebar-bottom"><a class="sidebar-link" href="../auth/logout.php" title="Logout"><i class="fa-solid fa-right-from-bracket"></i><span>Logout</span></a></div>
</aside>
<div class="page-shell">
<header class="navbar">
    <div class="logo"><div>Reports Management<div class="top-subtitle">View community issues and generate reports</div></div></div>
    <div class="top-account"><div><?= e($admin['username']) ?><small>System Admin</small></div><div class="logo-icon"><i class="fa-solid fa-user-tie"></i></div></div>
</header>

<main class="container">

    <!-- HEADING -->
    <div class="page-heading">
        <h1>Reported Issues</h1>
        <p>
            View and monitor community complaints
            submitted through the system.
        </p>
    </div>

    <!-- SUMMARY -->
    <div class="summary-card">
        <div class="summary-icon">
            <i class="fa-solid fa-clipboard-list"></i>
        </div>

        <div>
            <p>Total Reported Issues</p>
            <h2><?= $totalReports ?></h2>
        </div>
    </div>

    <!-- DATE RANGE: Filter reports by submission date -->
    <form class="date-filter-card" method="get" action="issues.php" id="dateFilterForm">
        <div class="date-filter-heading">
            <div>
                <h2><i class="fa-regular fa-calendar"></i> Generate Reports by Date</h2>
                <p>Choose a submission date range. Both selected dates are included.</p>
            </div>
        </div>
        <?php if ($error !== ''): ?>
            <p class="date-error" role="alert"><?= e($error) ?></p>
        <?php endif; ?>
        <div class="date-controls">
            <label>From
                <input type="date" id="fromDate" name="from" value="<?= e($from) ?>">
            </label>
            <label>To
                <input type="date" id="toDate" name="to" value="<?= e($to) ?>">
            </label>
            <button type="submit" class="date-apply"><i class="fa-solid fa-filter"></i> Filter Reports</button>
            <button type="button" class="date-reset" onclick="clearDates()"><i class="fa-solid fa-rotate-left"></i> Clear Dates</button>
            <button type="button" class="date-export" onclick="downloadCsv()"><i class="fa-solid fa-download"></i> Generate CSV Report</button>
        </div>
        <p class="date-results">Showing <strong><?= $totalReports ?></strong> complaint(s)<?= ($from !== '' || $to !== '') ? ' in the selected date range' : ' across all dates' ?>.</p>
    </form>

    <!-- TABLE CARD -->
    <div class="table-card">

        <div class="table-header">

            <div class="table-title">
                <h2>Issue Records</h2>
                <p>
                    Browse and review all submitted complaints.
                </p>
            </div>

            <div class="filters">

                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>

                    <input
                        type="search"
                        id="searchInput"
                        placeholder="Search reports..."
                        oninput="filterReports()"
                    >
                </div>

                <select
                    class="filter-select"
                    id="typeFilter"
                    onchange="filterReports()"
                >
                    <option value="">All Issue Types</option>

                    <?php foreach ($categoryNames as $category): ?>
                        <option value="<?= e($category) ?>">
                            <?= e($category) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select class="filter-select" id="statusFilter" onchange="filterReports()">
                    <option value="">All Statuses</option>
                    <?php foreach ($statusNames as $status): ?>
                        <option value="<?= e($status) ?>"><?= e($status) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

        </div>

        <div class="table-responsive">

            <table id="reportsTable">

                <thead>
                    <tr>
                        <th>ISSUE ID</th>
                        <th>NAME</th>
                        <th>ADDRESS</th>
                        <th>CONTACT</th>
                        <th>ISSUE TYPE</th>
                        <th>DESCRIPTION</th>
                        <th>STATUS</th>
                        <th>PHOTO</th>
                        <th>REPORTED DATE</th>
                        <th>ACTION</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($totalReports > 0): ?>

                <?php foreach ($issues as $index => $issue): ?>

                <?php
                    $photo = safePhoto($issue['photo']);
                    $timestamp = strtotime($issue['created_at']);
                ?>

                <tr class="report-row"
                    data-type="<?= e($issue['issue_type']) ?>"
                    data-status="<?= e($issue['status']) ?>" data-index="<?= (int)$index ?>">

                    <td>
                        <span class="id-badge">
                            #<?= (int)$issue['id'] ?>
                        </span>
                    </td>

                    <td class="name-cell">
                        <?= e($issue['fname']) ?>
                    </td>

                    <td class="address-cell">
                        <div class="truncate"
                             title="<?= e($issue['address']) ?>">
                            <?= e($issue['address']) ?>
                        </div>
                    </td>

                    <td class="contact-cell">
                        <?= e($issue['contact']) ?>
                    </td>

                    <td>
                        <span class="issue-badge">
                            <?= e($issue['issue_type']) ?>
                        </span>
                    </td>

                    <td class="description-cell">
                        <div class="truncate"
                             title="<?= e($issue['description']) ?>">
                            <?= e($issue['description']) ?>
                        </div>
                    </td>

                    <td><span class="status-badge"><?= e($issue['status']) ?></span></td>
                    <td>
                        <?php if ($photo !== ''): ?>

                            <img
                                src="<?= e($photo) ?>"
                                alt="Issue Photo"
                                class="photo-preview"
                                loading="lazy"
                                onclick="openImage(this.src)"
                            >

                        <?php else: ?>

                            <span class="no-photo">
                                <i class="fa-regular fa-image"></i>
                                No photo
                            </span>

                        <?php endif; ?>
                    </td>

                    <td class="date-cell">
                        <?php if ($timestamp): ?>
                            <strong>
                                <?= date('d M Y', $timestamp) ?>
                            </strong>
                            <div>
                                <?= date('h:i A', $timestamp) ?>
                            </div>
                        <?php else: ?>
                            <?= e($issue['created_at']) ?>
                        <?php endif; ?>
                    </td>

                    <td>
                        <button
                            type="button"
                            class="btn btn-view"
                            onclick="openDetails(<?= $index ?>)"
                        >
                            <i class="fa-solid fa-eye"></i>
                            View
                        </button>
                    </td>

                </tr>

                <?php endforeach; ?>

                <?php else: ?>

                <tr>
                    <td colspan="10" class="empty-message">
                        No issues have been reported yet.
                    </td>
                </tr>

                <?php endif; ?>

                </tbody>

            </table>

            <div
                id="noResults"
                class="empty-message"
                style="display:none"
            >
                No matching reports found.
            </div>

        </div>

    </div>

</main>
<div class="footer">
    &copy; <?= date('Y') ?> Community Issues Management System. All rights reserved.
</div>
</div><!-- page-shell -->

<!-- DETAILS MODAL -->
<div class="modal" id="detailsModal" role="dialog"
     aria-modal="true" aria-labelledby="detailsHeading">

    <div class="modal-content">

        <div class="modal-heading">
            <h2 id="detailsHeading">Issue Details</h2>
            <button
                class="close-icon"
                type="button"
                aria-label="Close"
                onclick="closeModals()"
            >&times;</button>
        </div>

        <div class="detail-grid">

            <div class="detail-item">
                <label>Issue ID</label>
                <div class="detail-value" id="detailId"></div>
            </div>

            <div class="detail-item">
                <label>Issue Type</label>
                <div class="detail-value" id="detailType"></div>
            </div>

            <div class="detail-item">
                <label>Reported By</label>
                <div class="detail-value" id="detailName"></div>
            </div>

            <div class="detail-item">
                <label>Contact Number</label>
                <div class="detail-value" id="detailContact"></div>
            </div>

            <div class="detail-item full">
                <label>Address</label>
                <div class="detail-value" id="detailAddress"></div>
            </div>

            <div class="detail-item full">
                <label>Description</label>
                <div class="detail-value" id="detailDescription"></div>
            </div>

            <div class="detail-item full">
                <label>Date Reported</label>
                <div class="detail-value" id="detailDate"></div>
            </div>

            <div class="detail-item"><label>Status</label><div class="detail-value" id="detailStatus"></div></div>
            <div class="detail-item"><label>Decision Date</label><div class="detail-value" id="detailDecision"></div></div>
            <div class="detail-item"><label>Reviewed By Admin ID</label><div class="detail-value" id="detailAdmin"></div></div>
            <div class="detail-item full"><label>Admin Remarks</label><div class="detail-value" id="detailRemarks"></div></div>
            <div class="detail-item full">
                <label>Attached Photo</label>

                <div id="detailPhotoContainer"
                     class="detail-value">
                </div>
            </div>

        </div>

        <div class="modal-actions">
            <button
                type="button"
                class="btn btn-close"
                onclick="closeModals()"
            >
                Close
            </button>
        </div>

    </div>
</div>

<!-- PHOTO MODAL -->
<div class="modal" id="imageModal" role="dialog"
     aria-modal="true" aria-label="Issue photo">

    <div class="modal-content image-modal-content">

        <div class="modal-heading">
            <h2>Issue Photo</h2>

            <button
                type="button"
                class="close-icon"
                aria-label="Close"
                onclick="closeImage()"
            >&times;</button>
        </div>

        <img
            id="fullImage"
            class="full-image"
            alt="Full issue photo"
        >

    </div>
</div>

<script>
const reports = <?= $issuesJson ?: '[]' ?>;

// Text content helper
function setText(elementId, value) {
    document.getElementById(elementId).textContent =
        value == null || value === '' ? 'N/A' : String(value);
}

// MATCH PHP IMAGE PATH VALIDATION
function safeImagePath(value) {
    if (typeof value !== 'string') return '';

    const path = value.trim().replace(/\\/g, '/');

    if (
        !path ||
        path.includes('..') ||
        /^(https?:|\/\/|data:|javascript:|\/)/i.test(path)
    ) {
        return '';
    }

    return '../' + path;
}

// OPEN DETAILS
function openDetails(index) {
    const report = reports[index];

    if (!report) return;

    setText('detailId', '#' + report.id);
    setText('detailType', report.issue_type);
    setText('detailName', report.fname);
    setText('detailContact', report.contact);
    setText('detailAddress', report.address);
    setText('detailDescription', report.description);
    setText('detailDate', report.created_at);
    setText('detailStatus', report.status);
    setText('detailDecision', report.decision_date);
    setText('detailAdmin', report.reviewed_by_admin_id);
    setText('detailRemarks', report.admin_remarks);

    const container =
        document.getElementById('detailPhotoContainer');

    container.replaceChildren();

    const photo = safeImagePath(report.photo);

    if (photo) {
        const img = document.createElement('img');
        img.src = photo;
        img.alt = 'Issue Photo';
        img.className = 'detail-image';
        img.onclick = () => openImage(img.src);
        container.appendChild(img);
    } else {
        container.textContent = 'No photo attached.';
    }

    document.getElementById('detailsModal')
        .classList.add('show');
}

// OPEN PHOTO VIEWER
function openImage(src) {
    document.getElementById('fullImage').src = src;

    document.getElementById('imageModal')
        .classList.add('show');
}

// CLOSE IMAGE
function closeImage() {
    document.getElementById('imageModal')
        .classList.remove('show');

    document.getElementById('fullImage')
        .removeAttribute('src');
}

// CLOSE ALL MODALS
function closeModals() {
    document.getElementById('detailsModal')
        .classList.remove('show');

    closeImage();
}

// CLOSE BY CLICKING OUTSIDE
window.addEventListener('click', function(event) {
    if (event.target.classList.contains('modal')) {
        if (event.target.id === 'imageModal') {
            closeImage();
        } else {
            closeModals();
        }
    }
});

// ESCAPE KEY
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeModals();
    }
});

function downloadCsv() {
    const from = document.getElementById('fromDate').value;
    const to = document.getElementById('toDate').value;
    if (from && to && from > to) {
        alert('From date cannot be later than To date.');
        return;
    }
    const params = new URLSearchParams({export:'csv'});
    if (from) params.set('from', from);
    if (to) params.set('to', to);
    const search = document.getElementById('searchInput').value.trim();
    const type = document.getElementById('typeFilter').value;
    if (search) params.set('search', search);
    if (type) params.set('type', type);
    const status = document.getElementById('statusFilter').value;
    if (status) params.set('status', status);
    params.set('csrf', <?= json_encode($_SESSION['report_csrf']) ?>);
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'issues.php';
    for (const [name, value] of params) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    }
    document.body.appendChild(form);
    form.submit();
    form.remove();
}

// SEARCH AND FILTER
function filterReports() {
    const search = document.getElementById('searchInput')
        .value.toLowerCase().trim();

    const selectedType =
        document.getElementById('typeFilter').value;

    const selectedStatus = document.getElementById('statusFilter').value;
    const rows =
        document.querySelectorAll('.report-row');

    let visible = 0;

    rows.forEach(function(row) {
        const report = reports[Number(row.dataset.index)];
        const searchable = ['id','fname','address','contact','issue_type','description','status','decision_date','admin_remarks','reviewed_by_admin_id','created_at'].map(key => report[key] ?? '').join(' ').toLowerCase();

        const type = row.dataset.type;

        const matchesSearch =
            searchable.includes(search);

        const matchesType =
            selectedType === '' || type === selectedType;

        const normalizeStatus = value => {
            const status = String(value || '').trim().toLowerCase();
            return status === 'reject' ? 'rejected' : status;
        };
        const matchesStatus = selectedStatus === '' || normalizeStatus(row.dataset.status) === normalizeStatus(selectedStatus);
        const match = matchesSearch && matchesType && matchesStatus;

        row.style.display = match ? '' : 'none';

        if (match) visible++;
    });

    document.getElementById('noResults')
        .style.display =
            (visible === 0 && rows.length > 0)
                ? 'block'
                : 'none';
}

function clearDates() {
    const from = document.getElementById('fromDate').value;
    const to = document.getElementById('toDate').value;

    if (!from && !to) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                title: 'No Dates Selected',
                text: 'There are no selected dates to clear.',
                icon: 'warning',
                confirmButtonColor: '#896333',
                confirmButtonText: 'OK'
            });
        } else {
            window.alert('No dates selected.');
        }
        return;
    }

    if (typeof Swal === 'undefined') {
        if (window.confirm('Clear the selected dates and display all reported issues?')) {
            window.location.href = 'issues.php?dates_cleared=1';
        }
        return;
    }
    Swal.fire({
        title: 'Clear Date Filters?',
        text: 'Are you sure you want to clear the selected dates? All reported issues will be displayed.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#896333',
        cancelButtonColor: '#756F66',
        confirmButtonText: 'Yes, clear dates',
        cancelButtonText: 'Cancel',
        background: '#FFFFFF',
        color: '#282C2D'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = 'issues.php?dates_cleared=1';
        }
    });
}

if (new URLSearchParams(window.location.search).get('dates_cleared') === '1') {
    window.history.replaceState(null, '', 'issues.php');
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            title: 'Dates Cleared!',
            text: 'Date filters have been reset.',
            icon: 'success',
            confirmButtonColor: '#896333',
            timer: 1500,
            showConfirmButton: false
        });
    } else {
        window.alert('Date filters have been reset.');
    }
}

</script>

</body>
</html>
