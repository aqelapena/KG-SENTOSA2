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

if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = 'success';

if (isset($_SESSION['admin_flash'])) {
    $message = $_SESSION['admin_flash']['message'];
    $messageType = $_SESSION['admin_flash']['type'];
    unset($_SESSION['admin_flash']);
}

function redirectWithMessage($message, $type = 'success') {
    $_SESSION['admin_flash'] = [
        'message' => $message,
        'type' => $type
    ];
    header('Location: admins.php');
    exit;
}

// HANDLE EDIT AND DELETE
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['admin_csrf'], (string)($_POST['csrf_token'] ?? ''))
    ) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    $action = $_POST['action'] ?? '';
    $id = filter_var(
        $_POST['id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$id || $id < 1) {
        redirectWithMessage('Invalid admin ID.', 'error');
    }

    if ($action !== 'edit' || $id !== $currentAdminId) {
        http_response_code(403);
        exit('You may only edit your own administrator account.');
    }

    if ($action === 'edit') {

        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if ($username === '' || $email === '') {
            redirectWithMessage(
                'Username and email are required.',
                'error'
            );
        }

        if (strlen($username) > 100 ||
            strlen($email) > 254) {
            redirectWithMessage(
                'Username or email is too long.',
                'error'
            );
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            redirectWithMessage(
                'Please enter a valid email address.',
                'error'
            );
        }

        // Check existing email
        $check = $conn->prepare(
            "SELECT id FROM myadmin
             WHERE email = ? AND id != ?"
        );
        $check->bind_param("si", $email, $id);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $check->close();
            redirectWithMessage(
                'Email already belongs to another admin.',
                'error'
            );
        }
        $check->close();

        // Update admin information
        $stmt = $conn->prepare(
            "UPDATE myadmin
             SET username = ?, email = ?
             WHERE id = ?"
        );

        $stmt->bind_param(
            "ssi",
            $username,
            $email,
            $id
        );

        if ($stmt->execute()) {
            $_SESSION['username'] = $username;
            $_SESSION['email'] = $email;
            redirectWithMessage(
                'Admin information updated successfully.'
            );
        } else {
            redirectWithMessage(
                'Unable to update admin information.',
                'error'
            );
        }

    }
}

// FETCH ADMIN RECORDS
$sql = "SELECT id, username, email
        FROM myadmin ORDER BY id ASC";

$result = $conn->query($sql);

$admins = [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $admins[] = $row;
    }
}

$totalAdmins = count($admins);

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Admin Management</title>

<link rel="icon" href="../assets/images/dadmin.png">

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
rel="stylesheet">

<style>
:root {
    --navy: #282C2D;
    --purple: #896333;
    --light-purple: #F1E8DD;
    --bg: #F8F5EF;
    --text: #282C2D;
    --muted: #756F66;
    --border: #E6DED2;
}

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: 'Inter', sans-serif;
    background: var(--bg);
    color: var(--text);
}

/* HEADER */
.navbar {
    height: 78px;
    background: white;
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 7%;
}

.logo {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 19px;
    font-weight: 800;
    color: var(--navy);
}

.logo-icon {
    width: 42px;
    height: 42px;
    background: var(--purple);
    color: white;
    display: grid;
    place-items: center;
    border-radius: 12px;
}

.back-btn {
    background: #F1E8DD;
    color: var(--purple);
    padding: 11px 19px;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 9px;
    transition: .2s;
}

.back-btn:hover {
    background: #E9DCCB;
}

/* CONTENT */
.container {
    width: 90%;
    max-width: 1250px;
    margin: 45px auto;
}

.page-heading {
    margin-bottom: 28px;
}

.page-heading h1 {
    font-size: 26px;
    font-weight: 800;
    color: var(--navy);
    margin-bottom: 10px;
}

.page-heading p {
    font-size: 13px;
    color: var(--muted);
    line-height: 1.7;
}

/* SUMMARY */
.summary-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 18px;
    padding: 25px;
    display: flex;
    align-items: center;
    gap: 20px;
    margin-bottom: 27px;
    box-shadow: 0 5px 20px #282C2D06;
}

.summary-icon {
    width: 60px;
    height: 60px;
    border-radius: 16px;
    background: var(--light-purple);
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
    box-shadow: 0 5px 20px #282C2D06;
    padding: 28px;
}

.table-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 18px;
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

.search-box {
    position: relative;
}

.search-box i {
    position: absolute;
    top: 50%;
    left: 15px;
    transform: translateY(-50%);
    color: #9B9387;
}

.search-box input {
    border: 1px solid #E6DED2;
    outline: none;
    background: #FCFAF6;
    border-radius: 10px;
    width: 280px;
    padding: 13px 15px 13px 42px;
    font-family: inherit;
    font-size: 12px;
    transition: .2s;
}

.search-box input:focus {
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
    padding: 18px;
    font-size: 12px;
    color: #896333;
    font-weight: 700;
    white-space: nowrap;
}

td {
    padding: 18px;
    font-size: 13px;
    border-bottom: 1px solid #EEE8DF;
}

tbody tr:hover {
    background: #FCFAF6;
}

tbody tr:last-child td {
    border-bottom: none;
}

.id-badge {
    background: #F1E8DD;
    color: var(--purple);
    padding: 7px 11px;
    border-radius: 8px;
    font-weight: 700;
    font-size: 12px;
}

.user-cell {
    display: flex;
    align-items: center;
    gap: 12px;
}

.user-avatar {
    width: 35px;
    height: 35px;
    background: #F1E8DD;
    color: var(--purple);
    display: grid;
    place-items: center;
    border-radius: 10px;
    font-weight: 700;
    flex-shrink: 0;
}

.username {
    font-weight: 600;
}

.email {
    color: #756F66;
}

.actions {
    display: flex;
    align-items: center;
    gap: 9px;
}

/* ACTION BUTTONS */
.btn {
    border: none;
    cursor: pointer;
    border-radius: 9px;
    padding: 10px 14px;
    font-size: 12px;
    font-weight: 700;
    font-family: inherit;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    transition: .2s;
}

.btn-edit {
    color: #896333;
    background: #F1E8DD;
}

.btn-edit:hover {
    background: #E9DCCB;
}

.btn-delete {
    color: #e14e65;
    background: #fff0f2;
}

.btn-delete:hover {
    background: #ffdde3;
}

/* ALERT */
.alert {
    padding: 16px 20px;
    border-radius: 11px;
    margin-bottom: 24px;
    font-size: 13px;
}

.alert-success {
    color: #147c54;
    background: #e7f8ef;
}

.alert-error {
    color: #b5324c;
    background: #fff0f2;
}

/* MODAL */
.modal {
    position: fixed;
    inset: 0;
    background: rgba(40, 44, 45, .55);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 999;
    padding: 20px;
}

.modal.show {
    display: flex;
}

.modal-content {
    background: white;
    border-radius: 20px;
    padding: 30px;
    width: 100%;
    max-width: 460px;
    box-shadow: 0 20px 60px #0002;
}

.modal-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
}

.modal-heading h2 {
    font-size: 19px;
    font-weight: 800;
}

.close-btn {
    border: none;
    background: #F1EDE6;
    color: #756F66;
    width: 33px;
    height: 33px;
    border-radius: 9px;
    cursor: pointer;
    font-size: 17px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 9px;
}

.form-group input {
    width: 100%;
    padding: 14px;
    background: #FCFAF6;
    border: 1px solid #E6DED2;
    border-radius: 10px;
    outline: none;
    font-family: inherit;
    font-size: 13px;
}

.form-group input:focus {
    border-color: var(--purple);
}

.modal-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 25px;
}

.btn-cancel {
    background: #F1EDE6;
    color: #625B52;
}

.btn-save {
    background: var(--purple);
    color: white;
}

.btn-save:hover {
    background: #725027;
}

.delete-icon {
    width: 65px;
    height: 65px;
    border-radius: 50%;
    background: #fff0f2;
    color: #e14e65;
    display: grid;
    place-items: center;
    margin: 0 auto 18px;
    font-size: 26px;
}

.delete-content {
    text-align: center;
}

.delete-content h2 {
    font-size: 20px;
    margin-bottom: 12px;
}

.delete-content p {
    font-size: 13px;
    color: var(--muted);
    line-height: 1.8;
}

.btn-confirm-delete {
    background: #e14e65;
    color: white;
}

.btn-confirm-delete:hover {
    background: #c83d54;
}

.empty-message {
    text-align: center;
    padding: 35px;
    color: var(--muted);
    font-size: 13px;
}

/* RESPONSIVE */
@media(max-width: 700px) {
    .navbar {
        padding: 0 20px;
    }

    .container {
        width: 94%;
        margin: 25px auto;
    }

    .page-heading h1 {
        font-size: 21px;
    }

    .table-card {
        padding: 18px;
    }

    .search-box,
    .search-box input {
        width: 100%;
    }

    .table-header {
        align-items: stretch;
    }

    table {
        min-width: 750px;
    }

    .modal-content {
        padding: 23px;
    }
}

/* Dashboard-style sidebar */
.sidebar {position:fixed;inset:0 auto 0 0;width:250px;background:#282C2D;color:#fff;display:flex;flex-direction:column;padding:28px 14px 18px;z-index:100;overflow-y:auto}
.sidebar-brand {display:flex;align-items:center;gap:12px;padding:5px 12px 40px}
.sidebar-brand strong {font-size:19px;display:block}
.sidebar-brand small {font-size:11px;color:#D5CEC3}
.sidebar-label {font-size:10px;letter-spacing:1.8px;color:#C2B6A6;font-weight:700;padding:10px 15px}
.sidebar-link {display:flex;align-items:center;gap:14px;padding:15px;border-radius:11px;text-decoration:none;color:#E1D9CE;font-size:13px;margin:5px 0;font-weight:500}
.sidebar-link i {width:20px;text-align:center;font-size:17px}
.sidebar-link:hover {background:#41413E;color:white}
.sidebar-link.active {background:#B99058;color:#282C2D}
.sidebar-bottom {margin-top:auto;border-top:1px solid #494B48;padding-top:14px}
.sidebar-bottom .sidebar-link {color:#ffb8c6}
.page-shell {margin-left:250px;min-width:0;min-height:100vh}
.navbar {padding:0 32px}
.navbar .logo {font-size:19px}
.top-subtitle {font-size:12px;color:var(--muted);font-weight:400;margin-top:5px}
.top-account {display:flex;align-items:center;gap:12px;text-align:right;font-size:13px;font-weight:700;color:var(--navy)}
.top-account small {display:block;color:var(--muted);font-size:11px;font-weight:400;margin-top:4px}
.top-account .logo-icon {background:var(--light-purple);color:var(--purple)}
@media(max-width:850px){.sidebar{width:76px;padding:18px 8px}.sidebar-brand{padding:8px 9px 26px}.sidebar-brand div:last-child,.sidebar-label,.sidebar-link span{display:none}.sidebar-link{justify-content:center;padding:15px 8px}.page-shell{margin-left:76px}.navbar{padding:0 18px}.top-account div:first-child{display:none}.container{width:94%}}
@media(max-width:480px){.sidebar{width:58px;padding:12px 5px}.sidebar-brand{padding:8px 3px 20px}.sidebar-brand .logo-icon{width:40px;height:40px}.page-shell{margin-left:58px}.navbar .logo{font-size:16px}.top-subtitle{font-size:10px}}


/* Shared Kampung Sentosa theme accents */
.sidebar-brand .logo-icon {background:#B99058;color:#282C2D}
.search-box input:focus,.form-group input:focus {box-shadow:0 0 0 3px #B9905826}
.own-label {background:#F1E8DD;color:#896333;border-radius:6px;padding:4px 7px;font-size:10px;font-weight:700;white-space:nowrap}
.view-only {color:#756F66;font-size:12px;white-space:nowrap}
.view-only i {margin-right:5px}
</style>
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
        <a class="sidebar-link active" href="admins.php" aria-current="page" title="Admin Data"><i class="fa-solid fa-user-shield"></i><span>Admin Data</span></a>
        <a class="sidebar-link" href="users.php" title="User Data"><i class="fa-solid fa-users"></i><span>User Data</span></a>
        <a class="sidebar-link" href="issues.php" title="Reports Data"><i class="fa-solid fa-chart-column"></i><span>Reports Data</span></a>
        <a class="sidebar-link" href="manage-issue-status.php" title="Issue Status"><i class="fa-solid fa-clipboard-check"></i><span>Issue Status</span></a>
    </nav>
    <div class="sidebar-bottom"><a class="sidebar-link" href="../auth/logout.php" title="Logout"><i class="fa-solid fa-right-from-bracket"></i><span>Logout</span></a></div>
</aside>
<div class="page-shell">
<header class="navbar">
    <div class="logo"><div>Admin Management<div class="top-subtitle">Manage administrator accounts</div></div></div>
    <div class="top-account"><div><?= e($currentAdmin['username']) ?><small>System Admin</small></div><div class="logo-icon"><i class="fa-solid fa-user-tie"></i></div></div>
</header>

<div class="container">

    <!-- PAGE HEADING -->
    <div class="page-heading">
        <h1>Admin Management</h1>
        <p>
            View administrator accounts and edit your own information.
        </p>
    </div>

    <!-- ALERT MESSAGE -->
    <?php if ($message !== ''): ?>
        <div class="alert <?= $messageType === 'error' ? 'alert-error' : 'alert-success' ?>">
            <i class="fa-solid fa-circle-info"></i>
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <!-- TOTAL ADMIN CARD -->
    <div class="summary-card">
        <div class="summary-icon">
            <i class="fa-solid fa-users-gear"></i>
        </div>

        <div>
            <p>Total Administrators</p>
            <h2><?= $totalAdmins ?></h2>
        </div>
    </div>

    <!-- ADMIN RECORDS -->
    <div class="table-card">

        <div class="table-header">

            <div class="table-title">
                <h2>Administrator Records</h2>
                <p>
                    View registered administrators and manage your own account
                </p>
            </div>

            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input
                    type="text"
                    id="searchInput"
                    placeholder="Search username or email..."
                    oninput="searchAdmins()"
                >
            </div>

        </div>

        <div class="table-responsive">

            <table id="adminTable">

                <thead>
                    <tr>
                        <th>ADMIN ID</th>
                        <th>USERNAME</th>
                        <th>EMAIL ADDRESS</th>
                        <th>ACTIONS</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($totalAdmins > 0): ?>

                    <?php foreach ($admins as $admin): ?>

                    <tr class="admin-row">

                        <td>
                            <span class="id-badge">
                                #<?= (int)$admin['id'] ?>
                            </span>
                        </td>

                        <td>
                            <div class="user-cell">
                                <div class="user-avatar">
                                    <?= e(strtoupper(
                                        substr($admin['username'], 0, 1)
                                    )) ?>
                                </div>

                                <span class="username">
                                    <?= e($admin['username']) ?>
                                </span>
                                <?php if ((int)$admin['id'] === $currentAdminId): ?>
                                    <span class="own-label">Your Account</span>
                                <?php endif; ?>
                            </div>
                        </td>

                        <td>
                            <span class="email">
                                <?= e($admin['email']) ?>
                            </span>
                        </td>

                        <td>
                            <div class="actions">
                                <?php if ((int)$admin['id'] === $currentAdminId): ?>

                                <button
                                    type="button"
                                    class="btn btn-edit"
                                    data-id="<?= (int)$admin['id'] ?>"
                                    data-username="<?= e($admin['username']) ?>"
                                    data-email="<?= e($admin['email']) ?>"
                                    onclick="openEdit(this)"
                                >
                                    <i class="fa-solid fa-pen"></i>
                                    Edit
                                </button>

                                <?php else: ?>
                                    <span class="view-only"><i class="fa-solid fa-lock"></i> View Only</span>
                                <?php endif; ?>
                            </div>
                        </td>

                    </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="4" class="empty-message">
                            No administrator records found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

            <div
                id="noSearchResults"
                class="empty-message"
                style="display:none"
            >
                No matching administrators found.
            </div>

        </div>

    </div>

</div>

</div><!-- page-shell -->

<!-- EDIT MODAL -->
<div class="modal" id="editModal">

    <div class="modal-content">

        <div class="modal-heading">
            <h2>Edit Administrator</h2>
            <button
                type="button"
                class="close-btn"
                onclick="closeModals()"
            >
                &times;
            </button>
        </div>

        <form method="POST" action="admins.php">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION['admin_csrf']) ?>">

            <input type="hidden"
                   name="action"
                   value="edit">

            <input type="hidden"
                   name="id"
                   id="editId">

            <div class="form-group">
                <label>Username</label>
                <input
                    type="text"
                    name="username"
                    id="editUsername"
                    maxlength="100"
                    required
                >
            </div>

            <div class="form-group">
                <label>Email Address</label>
                <input
                    type="email"
                    name="email"
                    id="editEmail"
                    maxlength="254"
                    required
                >
            </div>

            <div class="modal-actions">

                <button
                    type="button"
                    class="btn btn-cancel"
                    onclick="closeModals()"
                >
                    Cancel
                </button>

                <button
                    type="submit"
                    class="btn btn-save"
                >
                    <i class="fa-solid fa-floppy-disk"></i>
                    Save Changes
                </button>

            </div>

        </form>

    </div>
</div>

<script>
// OPEN EDIT MODAL
function openEdit(button) {
    document.getElementById('editId').value =
        button.dataset.id;

    document.getElementById('editUsername').value =
        button.dataset.username;

    document.getElementById('editEmail').value =
        button.dataset.email;

    document.getElementById('editModal')
        .classList.add('show');
}

// CLOSE MODALS
function closeModals() {
    document.getElementById('editModal')
        .classList.remove('show');

}

// CLOSE WHEN CLICKING OUTSIDE
window.addEventListener('click', function(event) {
    if (event.target.classList.contains('modal')) {
        closeModals();
    }
});

// CLOSE WITH ESCAPE
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeModals();
    }
});

// SEARCH ADMINS
function searchAdmins() {
    const input = document.getElementById('searchInput')
        .value.toLowerCase().trim();

    const rows = document.querySelectorAll('.admin-row');
    let visible = 0;

    rows.forEach(function(row) {
        const username = row.querySelector('.username')
            .textContent.toLowerCase();

        const email = row.querySelector('.email')
            .textContent.toLowerCase();

        const match =
            username.includes(input) ||
            email.includes(input);

        row.style.display = match ? '' : 'none';

        if (match) {
            visible++;
        }
    });

    document.getElementById('noSearchResults')
        .style.display =
            (visible === 0 && rows.length > 0)
                ? 'block'
                : 'none';
}
</script>

</body>
</html>
