<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

if (!isset($_SESSION['dms_logged_in']) || $_SESSION['dms_logged_in'] !== true) {
    header("Location: /dms/views/auth/login.php");
    exit;
}

$role = $_SESSION['dms_role'] ?? 'viewer';
if (!in_array($role, ['superadmin', 'admin'])) {
    header("Location: /dms/public/index.php");
    exit;
}

require_once '../../config/database.php';
require_once '../../helpers/dms.php';
$db  = (new Database())->connect();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create' && $role === 'superadmin') {
        $uname    = trim($_POST['name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $newRole  = $_POST['role'] ?? 'viewer';
        if ($newRole === 'superadmin' && $role !== 'superadmin') $newRole = 'viewer';
        if ($uname && $username && $email && $password) {
            $hashed = hash('sha256', $password);
            try {
                $db->prepare("INSERT INTO users (name, username, email, password, role, created_by) VALUES (:name, :username, :email, :password, :role, :created_by)")
                   ->execute([':name'=>$uname,':username'=>$username,':email'=>$email,':password'=>$hashed,':role'=>$newRole,':created_by'=>$_SESSION['dms_user_id']]);
                $msg = '✅ User created successfully.';
            } catch (PDOException $e) {
                $msg = '❌ Username or email already exists.';
            }
        } else {
            $msg = '❌ All fields are required.';
        }
    }

    if ($action === 'update_role') {
        $id      = (int)$_POST['user_id'];
        $newRole = $_POST['role'] ?? 'viewer';
        if ($newRole === 'superadmin' && $role !== 'superadmin') $newRole = 'admin';
        if ($id !== (int)$_SESSION['dms_user_id']) {
            $db->prepare("UPDATE users SET role=:role WHERE id=:id")->execute([':role'=>$newRole,':id'=>$id]);
            $msg = '✅ Role updated.';
        }
    }

    if ($action === 'toggle_active') {
        $id     = (int)$_POST['user_id'];
        $active = (int)$_POST['is_active'];
        if ($id !== (int)$_SESSION['dms_user_id']) {
            $db->prepare("UPDATE users SET is_active=:a WHERE id=:id")->execute([':a'=>$active,':id'=>$id]);
            $msg = $active ? '✅ User activated.' : '⚠️ User deactivated.';
        }
    }

    if ($action === 'reset_password' && $role === 'superadmin') {
        $id       = (int)$_POST['user_id'];
        $password = $_POST['new_password'] ?? '';
        if ($password) {
            $db->prepare("UPDATE users SET password=:p WHERE id=:id")->execute([':p'=>hash('sha256',$password),':id'=>$id]);
            $msg = '✅ Password reset successfully.';
        }
    }

    if ($action === 'delete' && $role === 'superadmin') {
        $id = (int)$_POST['user_id'];
        if ($id !== (int)$_SESSION['dms_user_id']) {
            $db->prepare("DELETE FROM users WHERE id=:id")->execute([':id'=>$id]);
            $msg = '🗑 User deleted.';
        } else {
            $msg = '❌ You cannot delete your own account.';
        }
    }
}

$users    = $db->query("SELECT id, name, username, email, role, is_active, created_at FROM users ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$pageName = dmsName();
$allRoles = ['superadmin'=>'Super Admin','admin'=>'Admin','staff'=>'Staff','viewer'=>'Viewer'];
$roleColors = [
    'superadmin' => ['bg'=>'#fff3e0','color'=>'#e65100'],
    'admin'      => ['bg'=>'#fce4ec','color'=>'#c62828'],
    'staff'      => ['bg'=>'#e8eaf6','color'=>'#3949ab'],
    'viewer'     => ['bg'=>'#e8f5e9','color'=>'#2e7d32'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users — DMS</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'DM Sans', sans-serif; background: #f0f2f5; display: flex; min-height: 100vh; }
        <?= sidebarCss() ?>
        .main { margin-left: 240px; flex: 1; padding: 36px 40px; }
        .page-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 28px; }
        .page-header h1 { font-family: 'DM Serif Display', serif; font-size: 30px; color: #0d0d0d; letter-spacing: -0.02em; margin-bottom: 4px; }
        .page-header p { font-size: 14px; color: #888; }
        .btn { padding: 10px 18px; border-radius: 10px; font-size: 13.5px; font-weight: 600; cursor: pointer; border: none; font-family: 'DM Sans', sans-serif; transition: opacity 0.2s; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
        .btn:hover { opacity: 0.85; }
        .btn-primary { background: #000055; color: #fff; }
        .btn-danger  { background: #fce4ec; color: #c62828; }
        .btn-warning { background: #fff3e0; color: #e65100; }
        .btn-success { background: #e8f5e9; color: #2e7d32; }
        .btn-sm { padding: 6px 12px; font-size: 12px; border-radius: 8px; }
        .table-wrap { background: #fff; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); overflow: hidden; }
        table { width: 100%; border-collapse: collapse; }
        thead th { background: #000055; color: #fff; padding: 13px 16px; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.07em; text-align: left; white-space: nowrap; }
        tbody tr { border-bottom: 1px solid #f5f5f7; transition: background 0.15s; }
        tbody tr:last-child { border-bottom: none; }
        tbody tr:hover { background: #fafafa; }
        tbody td { padding: 14px 16px; font-size: 13.5px; color: #333; vertical-align: middle; }
        .td-actions { display: flex; gap: 6px; flex-wrap: wrap; }
        .role-badge { padding: 4px 12px; border-radius: 20px; font-size: 11.5px; font-weight: 600; display: inline-block; }
        .status-badge { padding: 4px 12px; border-radius: 20px; font-size: 11.5px; font-weight: 600; }
        .status-active   { background: #e8f5e9; color: #2e7d32; }
        .status-inactive { background: #fce4ec; color: #c62828; }
        .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.45); z-index: 200; align-items: center; justify-content: center; }
        .modal-overlay.open { display: flex; }
        .modal { background: #fff; border-radius: 20px; padding: 32px; width: 100%; max-width: 460px; box-shadow: 0 20px 60px rgba(0,0,0,0.2); animation: popIn 0.25s ease; }
        @keyframes popIn { from { opacity:0; transform: scale(0.95); } to { opacity:1; transform: scale(1); } }
        .modal h3 { font-family: 'DM Serif Display', serif; font-size: 22px; color: #0d0d0d; margin-bottom: 6px; }
        .modal p  { font-size: 13px; color: #aaa; margin-bottom: 24px; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 12px; font-weight: 600; color: #888; text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 6px; }
        .form-group input, .form-group select { width: 100%; padding: 11px 14px; border: 1.5px solid #e0e0e0; border-radius: 10px; font-size: 14px; font-family: 'DM Sans', sans-serif; outline: none; color: #0d0d0d; transition: border-color 0.2s; }
        .form-group input:focus, .form-group select:focus { border-color: #000055; }
        .modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 24px; }
        .alert { padding: 12px 18px; border-radius: 10px; font-size: 13.5px; font-weight: 500; margin-bottom: 20px; background: #e8f5e9; color: #2e7d32; border-left: 3px solid #2e7d32; }
        #toast { position: fixed; bottom: 28px; right: 28px; background: #0d0d0d; color: #fff; padding: 12px 22px; border-radius: 12px; font-size: 14px; font-weight: 500; box-shadow: 0 8px 30px rgba(0,0,0,0.2); opacity: 0; transform: translateY(10px); transition: all 0.3s; pointer-events: none; z-index: 999; }
        #toast.show { opacity: 1; transform: translateY(0); }
    </style>
</head>
<body>

<?= sidebarHtml('users') ?>

<main class="main">
    <div class="page-header">
        <div>
            <h1>Manage Users</h1>
            <p><?= count($users) ?> registered user<?= count($users) !== 1 ? 's' : '' ?></p>
        </div>
        <?php if ($role === 'superadmin'): ?>
        <button class="btn btn-primary" onclick="document.getElementById('createModal').classList.add('open')">
            <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Add User
        </button>
        <?php endif; ?>
    </div>

    <?php if ($msg): ?>
    <div class="alert"><?= $msg ?></div>
    <?php endif; ?>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>#</th><th>Name</th><th>Username</th><th>Email</th>
                    <th>Role</th><th>Status</th><th>Created</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $i => $u):
                $isYou = $u['id'] === ($_SESSION['dms_user_id'] ?? null);
                $rc    = $roleColors[$u['role']] ?? ['bg'=>'#f5f5f5','color'=>'#555'];
            ?>
                <tr>
                    <td style="color:#ccc;font-size:12px;"><?= $i + 1 ?></td>
                    <td style="font-weight:600;"><?= htmlspecialchars($u['name']) ?>
                        <?= $isYou ? '<span style="font-size:11px;background:#f0f0f0;color:#999;padding:2px 8px;border-radius:20px;font-weight:400;">You</span>' : '' ?>
                    </td>
                    <td style="font-family:monospace;font-size:13px;"><?= htmlspecialchars($u['username']) ?></td>
                    <td><?= htmlspecialchars($u['email']) ?></td>
                    <td><span class="role-badge" style="background:<?= $rc['bg'] ?>;color:<?= $rc['color'] ?>;"><?= $allRoles[$u['role']] ?? ucfirst($u['role']) ?></span></td>
                    <td><span class="status-badge <?= $u['is_active'] ? 'status-active' : 'status-inactive' ?>"><?= $u['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                    <td style="color:#aaa;font-size:12px;"><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
                    <td>
                        <?php if (!$isYou): ?>
                        <div class="td-actions">
                            <button class="btn btn-sm btn-warning" onclick="openRoleModal(<?= $u['id'] ?>, '<?= $u['role'] ?>', '<?= htmlspecialchars($u['name']) ?>')">Role</button>
                            <?php if ($u['is_active']): ?>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="action" value="toggle_active">
                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <input type="hidden" name="is_active" value="0">
                                <button type="submit" class="btn btn-sm btn-danger">Deactivate</button>
                            </form>
                            <?php else: ?>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="action" value="toggle_active">
                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <input type="hidden" name="is_active" value="1">
                                <button type="submit" class="btn btn-sm btn-success">Activate</button>
                            </form>
                            <?php endif; ?>
                            <?php if ($role === 'superadmin'): ?>
                            <button class="btn btn-sm btn-warning" onclick="openResetModal(<?= $u['id'] ?>, '<?= htmlspecialchars($u['name']) ?>')">Reset PW</button>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete <?= htmlspecialchars($u['name']) ?>?')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php else: ?>
                        <span style="color:#ccc;font-size:12px;">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>

<!-- CREATE MODAL -->
<div class="modal-overlay" id="createModal">
    <div class="modal">
        <h3>Add New User</h3>
        <p>Create a new account. Credentials are shared directly with the user.</p>
        <form method="POST">
            <input type="hidden" name="action" value="create">
            <div class="form-group"><label>Full Name</label><input type="text" name="name" placeholder="Juan dela Cruz" required></div>
            <div class="form-group"><label>Username</label><input type="text" name="username" placeholder="jdelacruz" required></div>
            <div class="form-group"><label>Email</label><input type="email" name="email" placeholder="juan@ocd.gov.ph" required></div>
            <div class="form-group"><label>Password</label><input type="password" name="password" placeholder="Temporary password" required></div>
            <div class="form-group">
                <label>Role</label>
                <select name="role">
                    <?php foreach ($allRoles as $key => $label): if ($key === 'superadmin' && $role !== 'superadmin') continue; ?>
                    <option value="<?= $key ?>"><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn" style="background:#f5f5f7;color:#555;" onclick="document.getElementById('createModal').classList.remove('open')">Cancel</button>
                <button type="submit" class="btn btn-primary">Create User</button>
            </div>
        </form>
    </div>
</div>

<!-- ROLE MODAL -->
<div class="modal-overlay" id="roleModal">
    <div class="modal">
        <h3>Change Role</h3>
        <p id="roleModalSubtitle">Update the role for this user.</p>
        <form method="POST">
            <input type="hidden" name="action" value="update_role">
            <input type="hidden" name="user_id" id="roleUserId">
            <div class="form-group">
                <label>Role</label>
                <select name="role" id="roleSelect">
                    <?php foreach ($allRoles as $key => $label): if ($key === 'superadmin' && $role !== 'superadmin') continue; ?>
                    <option value="<?= $key ?>"><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn" style="background:#f5f5f7;color:#555;" onclick="document.getElementById('roleModal').classList.remove('open')">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

<!-- RESET PASSWORD MODAL -->
<div class="modal-overlay" id="resetModal">
    <div class="modal">
        <h3>Reset Password</h3>
        <p id="resetModalSubtitle">Set a new password for this user.</p>
        <form method="POST">
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="user_id" id="resetUserId">
            <div class="form-group"><label>New Password</label><input type="password" name="new_password" placeholder="New password" required></div>
            <div class="modal-actions">
                <button type="button" class="btn" style="background:#f5f5f7;color:#555;" onclick="document.getElementById('resetModal').classList.remove('open')">Cancel</button>
                <button type="submit" class="btn btn-primary">Reset</button>
            </div>
        </form>
    </div>
</div>

<div id="toast"></div>

<script>
function openRoleModal(id, currentRole, name) {
    document.getElementById('roleUserId').value = id;
    document.getElementById('roleModalSubtitle').textContent = 'Updating role for: ' + name;
    document.getElementById('roleSelect').value = currentRole;
    document.getElementById('roleModal').classList.add('open');
}
function openResetModal(id, name) {
    document.getElementById('resetUserId').value = id;
    document.getElementById('resetModalSubtitle').textContent = 'Resetting password for: ' + name;
    document.getElementById('resetModal').classList.add('open');
}
document.querySelectorAll('.modal-overlay').forEach(o => {
    o.addEventListener('click', e => { if (e.target === o) o.classList.remove('open'); });
});
<?php if ($msg): ?>
window.addEventListener('load', () => {
    const t = document.getElementById('toast');
    t.textContent = <?= json_encode($msg) ?>;
    t.classList.add('show');
    setTimeout(() => t.classList.remove('show'), 3500);
});
<?php endif; ?>
</script>
</body>
</html>