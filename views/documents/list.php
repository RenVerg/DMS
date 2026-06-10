<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

if (!isset($_SESSION['dms_logged_in']) || $_SESSION['dms_logged_in'] !== true) {
    header("Location: /dms/views/auth/login.php");
    exit;
}

require_once '../../config/database.php';
$db   = (new Database())->connect();
$role = $_SESSION['dms_role']    ?? 'viewer';
$uid  = $_SESSION['dms_user_id'] ?? 0;
$name = $_SESSION['dms_name']    ?? 'User';

// ── Permission helpers ──
function canUpload($role)  { return in_array($role, ['superadmin','admin','staff']); }
function canEdit($role)    { return in_array($role, ['superadmin','admin','staff']); }
function canDelete($role)  { return in_array($role, ['superadmin','admin']); }

$msg     = '';
$msgType = 'success';

$uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/dms/uploads/documents/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

// ══════════════════════════════════════════
// HANDLE ACTIONS
// ══════════════════════════════════════════
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ── UPLOAD / CREATE ──
if ($action === 'upload' && canUpload($role)) {
    $title       = trim($_POST['title']       ?? '');
    $category    = trim($_POST['category']    ?? 'General');
    $description = trim($_POST['description'] ?? '');
    $file        = $_FILES['document'] ?? null;

    if (!$title) {
        $msg = '❌ Title is required.'; $msgType = 'error';
    } elseif (!$file || $file['error'] !== UPLOAD_ERR_OK) {
        $msg = '❌ Please select a file to upload.'; $msgType = 'error';
    } else {
        $allowed   = ['pdf','docx','xlsx'];
        $ext       = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $mimeAllow = ['application/pdf','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];

        if (!in_array($ext, $allowed)) {
            $msg = '❌ Only PDF, DOCX, and XLSX files are allowed.'; $msgType = 'error';
        } elseif ($file['size'] > 20 * 1024 * 1024) {
            $msg = '❌ File size must not exceed 20MB.'; $msgType = 'error';
        } else {
            $safeName  = preg_replace('/[^a-zA-Z0-9_\-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
            $fileName  = time() . '_' . $safeName . '.' . $ext;
            $filePath  = $uploadDir . $fileName;

            if (move_uploaded_file($file['tmp_name'], $filePath)) {
                $fileType = match($ext) {
                    'pdf'  => 'PDF',
                    'docx' => 'Word',
                    'xlsx' => 'Excel',
                    default => strtoupper($ext)
                };
                $db->prepare("INSERT INTO documents (title, category, description, file_name, file_path, file_type, file_size, uploaded_by)
                              VALUES (:title, :category, :description, :file_name, :file_path, :file_type, :file_size, :uploaded_by)")
                   ->execute([
                       ':title'       => $title,
                       ':category'    => $category,
                       ':description' => $description ?: null,
                       ':file_name'   => $file['name'],
                       ':file_path'   => 'uploads/documents/' . $fileName,
                       ':file_type'   => $fileType,
                       ':file_size'   => $file['size'],
                       ':uploaded_by' => $uid,
                   ]);
                $msg = '✅ Document uploaded successfully.';
            } else {
                $msg = '❌ Failed to save file. Check folder permissions.'; $msgType = 'error';
            }
        }
    }
}

// ── EDIT ──
if ($action === 'edit' && canEdit($role)) {
    $id          = (int)($_POST['doc_id'] ?? 0);
    $title       = trim($_POST['title']       ?? '');
    $category    = trim($_POST['category']    ?? '');
    $description = trim($_POST['description'] ?? '');

    if ($id && $title) {
        $db->prepare("UPDATE documents SET title=:t, category=:c, description=:d WHERE id=:id")
           ->execute([':t' => $title, ':c' => $category, ':d' => $description ?: null, ':id' => $id]);
        $msg = '✅ Document updated.';
    }
}

// ── DELETE ──
if ($action === 'delete' && canDelete($role)) {
    $id = (int)($_POST['doc_id'] ?? 0);
    if ($id) {
        $doc = $db->prepare("SELECT file_path FROM documents WHERE id=:id");
        $doc->execute([':id' => $id]);
        $row = $doc->fetch();
        if ($row) {
            $fullPath = $_SERVER['DOCUMENT_ROOT'] . '/dms/' . $row['file_path'];
            if (file_exists($fullPath)) unlink($fullPath);
            $db->prepare("DELETE FROM documents WHERE id=:id")->execute([':id' => $id]);
            $msg = '🗑 Document deleted.';
        }
    }
}

// ── DOWNLOAD ──
if ($action === 'download' && isset($_GET['id'])) {
    $id  = (int)$_GET['id'];
    $doc = $db->prepare("SELECT * FROM documents WHERE id=:id");
    $doc->execute([':id' => $id]);
    $row = $doc->fetch();
    if ($row) {
        $fullPath = $_SERVER['DOCUMENT_ROOT'] . '/dms/' . $row['file_path'];
        if (file_exists($fullPath)) {
            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . basename($row['file_name']) . '"');
            header('Content-Length: ' . filesize($fullPath));
            readfile($fullPath);
            exit;
        }
    }
    $msg = '❌ File not found.'; $msgType = 'error';
}

// ── FETCH DOCUMENTS ──
$search   = trim($_GET['search']   ?? '');
$catFilter = trim($_GET['category'] ?? '');

$query  = "SELECT d.*, u.name as uploader_name FROM documents d
           LEFT JOIN users u ON d.uploaded_by = u.id
           WHERE 1=1";
$params = [];

if ($search) {
    $query   .= " AND (d.title LIKE :s OR d.description LIKE :s2 OR d.category LIKE :s3)";
    $params[':s']  = "%$search%";
    $params[':s2'] = "%$search%";
    $params[':s3'] = "%$search%";
}
if ($catFilter) {
    $query   .= " AND d.category = :cat";
    $params[':cat'] = $catFilter;
}
$query .= " ORDER BY d.created_at DESC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$docs = $stmt->fetchAll();

// Categories for filter/form
$categories = $db->query("SELECT DISTINCT category FROM documents ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);
$defaultCats = ['General','Memo','Circular','Report','Order','Resolution','Letter'];
$allCats     = array_unique(array_merge($defaultCats, $categories));
sort($allCats);

function formatSize($bytes) {
    if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
    if ($bytes >= 1024)    return round($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
}

function fileIcon($type) {
    return match($type) {
        'PDF'   => '📄',
        'Word'  => '📝',
        'Excel' => '📊',
        default => '📁',
    };
}

function fileColor($type) {
    return match($type) {
        'PDF'   => ['bg'=>'#fce4ec','color'=>'#c62828'],
        'Word'  => ['bg'=>'#e8eaf6','color'=>'#3949ab'],
        'Excel' => ['bg'=>'#e8f5e9','color'=>'#2e7d32'],
        default => ['bg'=>'#f5f5f7','color'=>'#555'],
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Documents — DMS</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'DM Sans', sans-serif; background: #f0f2f5; display: flex; min-height: 100vh; }

        /* SIDEBAR */
        .sidebar { width: 240px; background: #000055; display: flex; flex-direction: column; position: fixed; top: 0; left: 0; bottom: 0; z-index: 100; }
        .sidebar-logo { padding: 28px 24px 20px; border-bottom: 1px solid rgba(255,255,255,0.08); display: flex; align-items: center; gap: 12px; }
        .sidebar-logo img { width: 36px; height: 36px; border-radius: 8px; object-fit: cover; }
        .sidebar-logo span { font-family: 'DM Serif Display', serif; font-size: 17px; color: #fff; }
        .sidebar-nav { flex: 1; padding: 16px 12px; display: flex; flex-direction: column; gap: 4px; }
        .nav-label { font-size: 10px; font-weight: 600; letter-spacing: 0.12em; color: rgba(255,255,255,0.35); text-transform: uppercase; padding: 12px 12px 6px; }
        .nav-item { display: flex; align-items: center; gap: 12px; padding: 10px 14px; border-radius: 10px; color: rgba(255,255,255,0.65); text-decoration: none; font-size: 14px; font-weight: 500; transition: background 0.2s, color 0.2s; }
        .nav-item:hover { background: rgba(255,255,255,0.08); color: #fff; }
        .nav-item.active { background: rgba(255,255,255,0.12); color: #fff; }
        .nav-item svg { width: 18px; height: 18px; flex-shrink: 0; }
        .sidebar-footer { padding: 16px 12px; border-top: 1px solid rgba(255,255,255,0.08); }
        .sidebar-user { display: flex; align-items: center; gap: 10px; padding: 10px 12px; }
        .avatar { width: 34px; height: 34px; border-radius: 50%; background: rgba(255,255,255,0.15); display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 600; color: #fff; flex-shrink: 0; }
        .sidebar-user-name { font-size: 13px; font-weight: 600; color: #fff; }
        .sidebar-user-role { font-size: 11px; color: rgba(255,255,255,0.45); }
        .logout-btn { display: flex; align-items: center; gap: 12px; padding: 10px 14px; border-radius: 10px; color: rgba(255,255,255,0.55); text-decoration: none; font-size: 14px; font-weight: 500; margin-top: 4px; transition: background 0.2s, color 0.2s; }
        .logout-btn:hover { background: rgba(220,53,69,0.18); color: #ff6b6b; }
        .logout-btn svg { width: 18px; height: 18px; }

        /* MAIN */
        .main { margin-left: 240px; flex: 1; padding: 36px 40px; overflow: hidden; }
        .page-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 28px; flex-wrap: wrap; gap: 12px; }
        .page-header h1 { font-family: 'DM Serif Display', serif; font-size: 30px; color: #0d0d0d; letter-spacing: -0.02em; margin-bottom: 4px; }
        .page-header p { font-size: 14px; color: #888; }

        /* TOOLBAR */
        .toolbar { display: flex; align-items: center; gap: 12px; margin-bottom: 24px; flex-wrap: wrap; }
        .search-wrap { position: relative; flex: 1; min-width: 220px; }
        .search-wrap input { width: 100%; padding: 10px 14px 10px 40px; border: 1.5px solid #e0e0e0; border-radius: 10px; font-size: 14px; font-family: 'DM Sans', sans-serif; outline: none; background: #fff; transition: border-color 0.2s; }
        .search-wrap input:focus { border-color: #000055; }
        .search-wrap svg { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); width: 16px; height: 16px; color: #bbb; }
        .filter-select { padding: 10px 14px; border: 1.5px solid #e0e0e0; border-radius: 10px; font-size: 14px; font-family: 'DM Sans', sans-serif; outline: none; background: #fff; color: #333; cursor: pointer; }
        .filter-select:focus { border-color: #000055; }

        .btn { padding: 10px 18px; border-radius: 10px; font-size: 13.5px; font-weight: 600; cursor: pointer; border: none; font-family: 'DM Sans', sans-serif; transition: opacity 0.2s; display: inline-flex; align-items: center; gap: 8px; text-decoration: none; }
        .btn:hover { opacity: 0.85; }
        .btn-primary { background: #000055; color: #fff; }
        .btn-danger  { background: #fce4ec; color: #c62828; }
        .btn-edit    { background: #e8eaf6; color: #3949ab; }
        .btn-download{ background: #e8f5e9; color: #2e7d32; }
        .btn-sm { padding: 7px 13px; font-size: 12.5px; border-radius: 8px; }

        /* STATS ROW */
        .stats-row { display: flex; gap: 16px; margin-bottom: 24px; flex-wrap: wrap; }
        .stat-chip { background: #fff; border-radius: 12px; padding: 14px 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); display: flex; align-items: center; gap: 12px; flex: 1; min-width: 140px; }
        .stat-chip-icon { width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; }
        .stat-chip-val { font-size: 22px; font-weight: 700; color: #0d0d0d; line-height: 1; }
        .stat-chip-lbl { font-size: 12px; color: #aaa; margin-top: 2px; }

        /* DOCUMENT GRID */
        .doc-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 18px; }

        .doc-card { background: #fff; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); padding: 22px; display: flex; flex-direction: column; gap: 14px; transition: transform 0.2s, box-shadow 0.2s; }
        .doc-card:hover { transform: translateY(-2px); box-shadow: 0 8px 28px rgba(0,0,0,0.1); }

        .doc-card-header { display: flex; align-items: flex-start; gap: 14px; }
        .doc-icon { width: 46px; height: 46px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 22px; flex-shrink: 0; }
        .doc-title { font-size: 15px; font-weight: 700; color: #0d0d0d; line-height: 1.3; margin-bottom: 4px; }
        .doc-category { font-size: 12px; color: #aaa; font-weight: 500; }

        .doc-desc { font-size: 13px; color: #777; line-height: 1.6; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }

        .doc-meta { display: flex; flex-wrap: wrap; gap: 6px; }
        .meta-chip { font-size: 11.5px; padding: 3px 10px; border-radius: 20px; background: #f5f5f7; color: #777; }

        .doc-card-footer { display: flex; align-items: center; justify-content: space-between; border-top: 1px solid #f5f5f7; padding-top: 14px; }
        .doc-uploader { font-size: 12px; color: #aaa; }
        .doc-uploader strong { color: #555; }
        .doc-actions { display: flex; gap: 6px; }

        /* EMPTY STATE */
        .empty-state { text-align: center; padding: 80px 20px; color: #ccc; }
        .empty-state svg { width: 56px; height: 56px; margin: 0 auto 16px; display: block; opacity: 0.3; }
        .empty-state h3 { font-size: 18px; color: #bbb; margin-bottom: 8px; }
        .empty-state p  { font-size: 14px; }

        /* MODAL */
        .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.45); z-index: 200; align-items: center; justify-content: center; padding: 20px; }
        .modal-overlay.open { display: flex; }
        .modal { background: #fff; border-radius: 20px; padding: 32px; width: 100%; max-width: 500px; box-shadow: 0 20px 60px rgba(0,0,0,0.2); animation: popIn 0.25s ease; max-height: 90vh; overflow-y: auto; }
        @keyframes popIn { from { opacity:0; transform: scale(0.95); } to { opacity:1; transform: scale(1); } }
        .modal h3 { font-family: 'DM Serif Display', serif; font-size: 22px; color: #0d0d0d; margin-bottom: 6px; }
        .modal-sub { font-size: 13px; color: #aaa; margin-bottom: 24px; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 12px; font-weight: 600; color: #888; text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 6px; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%; padding: 11px 14px; border: 1.5px solid #e0e0e0; border-radius: 10px;
            font-size: 14px; font-family: 'DM Sans', sans-serif; outline: none; color: #0d0d0d;
            transition: border-color 0.2s; background: #fff;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: #000055; }
        .form-group textarea { resize: vertical; min-height: 80px; }

        /* File drop zone */
        .drop-zone { border: 2px dashed #e0e0e0; border-radius: 12px; padding: 28px; text-align: center; cursor: pointer; transition: border-color 0.2s, background 0.2s; }
        .drop-zone:hover, .drop-zone.dragover { border-color: #000055; background: #f0f2ff; }
        .drop-zone svg { width: 32px; height: 32px; color: #ccc; margin: 0 auto 10px; display: block; }
        .drop-zone p { font-size: 13px; color: #aaa; }
        .drop-zone strong { color: #000055; }
        .drop-zone input[type=file] { display: none; }
        .file-chosen { font-size: 13px; color: #2e7d32; margin-top: 8px; font-weight: 600; }

        .modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 24px; }

        /* Alert */
        .alert { padding: 12px 18px; border-radius: 10px; font-size: 13.5px; font-weight: 500; margin-bottom: 20px; }
        .alert-success { background: #e8f5e9; color: #2e7d32; border-left: 3px solid #2e7d32; }
        .alert-error   { background: #fce4ec; color: #c62828; border-left: 3px solid #c62828; }

        #toast { position: fixed; bottom: 28px; right: 28px; background: #0d0d0d; color: #fff; padding: 12px 22px; border-radius: 12px; font-size: 14px; font-weight: 500; box-shadow: 0 8px 30px rgba(0,0,0,0.2); opacity: 0; transform: translateY(10px); transition: all 0.3s; pointer-events: none; z-index: 999; }
        #toast.show { opacity: 1; transform: translateY(0); }
    </style>
</head>
<body>

<!-- SIDEBAR -->
<aside class="sidebar">
    <div class="sidebar-logo">
        <img src="/dms/images/logo.jpg" alt="Logo">
        <span>DMS</span>
    </div>
    <nav class="sidebar-nav">
        <div class="nav-label">Main</div>
        <a href="/dms/public/index.php" class="nav-item">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
            Dashboard
        </a>
        <a href="/dms/views/documents/list.php" class="nav-item active">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
            Documents
        </a>
        <?php if (in_array($role, ['superadmin','admin'])): ?>
        <div class="nav-label">Admin</div>
        <a href="/dms/views/users/manage.php" class="nav-item">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            Manage Users
        </a>
        <?php endif; ?>
    </nav>
    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="avatar"><?= strtoupper(substr($name, 0, 1)) ?></div>
            <div>
                <div class="sidebar-user-name"><?= htmlspecialchars($name) ?></div>
                <div class="sidebar-user-role"><?= ucfirst($role) ?></div>
            </div>
        </div>
        <a href="/dms/Logout.php" class="logout-btn">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            Logout
        </a>
    </div>
</aside>

<!-- MAIN -->
<main class="main">
    <div class="page-header">
        <div>
            <h1>Documents</h1>
            <p><?= count($docs) ?> document<?= count($docs) !== 1 ? 's' : '' ?><?= $search || $catFilter ? ' (filtered)' : '' ?></p>
        </div>
        <?php if (canUpload($role)): ?>
        <button class="btn btn-primary" onclick="document.getElementById('uploadModal').classList.add('open')">
            <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Upload Document
        </button>
        <?php endif; ?>
    </div>

    <?php if ($msg): ?>
    <div class="alert alert-<?= $msgType === 'error' ? 'error' : 'success' ?>"><?= $msg ?></div>
    <?php endif; ?>

    <!-- Stats -->
    <?php
    $totalDocs = $db->query("SELECT COUNT(*) FROM documents")->fetchColumn();
    $totalPDF  = $db->query("SELECT COUNT(*) FROM documents WHERE file_type='PDF'")->fetchColumn();
    $totalWord = $db->query("SELECT COUNT(*) FROM documents WHERE file_type='Word'")->fetchColumn();
    $totalXLS  = $db->query("SELECT COUNT(*) FROM documents WHERE file_type='Excel'")->fetchColumn();
    ?>
    <div class="stats-row">
        <div class="stat-chip">
            <div class="stat-chip-icon" style="background:#e8eaf6;">📁</div>
            <div><div class="stat-chip-val"><?= $totalDocs ?></div><div class="stat-chip-lbl">Total</div></div>
        </div>
        <div class="stat-chip">
            <div class="stat-chip-icon" style="background:#fce4ec;">📄</div>
            <div><div class="stat-chip-val"><?= $totalPDF ?></div><div class="stat-chip-lbl">PDF</div></div>
        </div>
        <div class="stat-chip">
            <div class="stat-chip-icon" style="background:#e8eaf6;">📝</div>
            <div><div class="stat-chip-val"><?= $totalWord ?></div><div class="stat-chip-lbl">Word</div></div>
        </div>
        <div class="stat-chip">
            <div class="stat-chip-icon" style="background:#e8f5e9;">📊</div>
            <div><div class="stat-chip-val"><?= $totalXLS ?></div><div class="stat-chip-lbl">Excel</div></div>
        </div>
    </div>

    <!-- Toolbar -->
    <form method="GET" class="toolbar">
        <div class="search-wrap">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="text" name="search" placeholder="Search documents…" value="<?= htmlspecialchars($search) ?>">
        </div>
        <select name="category" class="filter-select" onchange="this.form.submit()">
            <option value="">All Categories</option>
            <?php foreach ($allCats as $cat): ?>
            <option value="<?= htmlspecialchars($cat) ?>" <?= $catFilter === $cat ? 'selected' : '' ?>>
                <?= htmlspecialchars($cat) ?>
            </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Search</button>
        <?php if ($search || $catFilter): ?>
        <a href="/dms/views/documents/list.php" class="btn btn-sm" style="background:#f5f5f7;color:#555;">Clear</a>
        <?php endif; ?>
    </form>

    <!-- Document Grid -->
    <?php if (empty($docs)): ?>
    <div class="empty-state">
        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        <h3>No documents found</h3>
        <p><?= canUpload($role) ? 'Click "Upload Document" to add the first one.' : 'No documents have been uploaded yet.' ?></p>
    </div>
    <?php else: ?>
    <div class="doc-grid">
        <?php foreach ($docs as $doc):
            $fc = fileColor($doc['file_type']);
        ?>
        <div class="doc-card">
            <div class="doc-card-header">
                <div class="doc-icon" style="background:<?= $fc['bg'] ?>;color:<?= $fc['color'] ?>;">
                    <?= fileIcon($doc['file_type']) ?>
                </div>
                <div style="flex:1;min-width:0;">
                    <div class="doc-title"><?= htmlspecialchars($doc['title']) ?></div>
                    <div class="doc-category"><?= htmlspecialchars($doc['category']) ?></div>
                </div>
            </div>

            <?php if ($doc['description']): ?>
            <div class="doc-desc"><?= htmlspecialchars($doc['description']) ?></div>
            <?php endif; ?>

            <div class="doc-meta">
                <span class="meta-chip" style="background:<?= $fc['bg'] ?>;color:<?= $fc['color'] ?>;"><?= $doc['file_type'] ?></span>
                <span class="meta-chip"><?= formatSize($doc['file_size']) ?></span>
                <span class="meta-chip"><?= date('M d, Y', strtotime($doc['created_at'])) ?></span>
            </div>

            <div class="doc-card-footer">
                <div class="doc-uploader">
                    By <strong><?= htmlspecialchars($doc['uploader_name'] ?? 'Unknown') ?></strong>
                </div>
                <div class="doc-actions">
                    <a href="?action=download&id=<?= $doc['id'] ?>" class="btn btn-sm btn-download">⬇ Download</a>
                    <?php if (canEdit($role)): ?>
                    <button class="btn btn-sm btn-edit"
                        onclick="openEdit(<?= htmlspecialchars(json_encode($doc)) ?>)">✏️</button>
                    <?php endif; ?>
                    <?php if (canDelete($role)): ?>
                    <form method="POST" style="display:inline;"
                          onsubmit="return confirm('Delete this document?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="doc_id" value="<?= $doc['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger">🗑</button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</main>

<!-- UPLOAD MODAL -->
<div class="modal-overlay" id="uploadModal">
    <div class="modal">
        <h3>Upload Document</h3>
        <p class="modal-sub">Accepted formats: PDF, DOCX, XLSX — Max 20MB</p>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="upload">
            <div class="form-group">
                <label>Title *</label>
                <input type="text" name="title" placeholder="e.g. Office Circular No. 2025-01" required>
            </div>
            <div class="form-group">
                <label>Category</label>
                <select name="category">
                    <?php foreach ($allCats as $cat): ?>
                    <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Description</label>
                <textarea name="description" placeholder="Brief description of this document…"></textarea>
            </div>
            <div class="form-group">
                <label>File *</label>
                <div class="drop-zone" id="dropZone" onclick="document.getElementById('fileInput').click()">
                    <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                    <p>Drag & drop or <strong>click to browse</strong></p>
                    <p style="font-size:12px;margin-top:4px;">PDF, DOCX, XLSX up to 20MB</p>
                    <div class="file-chosen" id="fileChosen" style="display:none;"></div>
                    <input type="file" id="fileInput" name="document" accept=".pdf,.docx,.xlsx" required>
                </div>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn" style="background:#f5f5f7;color:#555;"
                        onclick="document.getElementById('uploadModal').classList.remove('open')">Cancel</button>
                <button type="submit" class="btn btn-primary">Upload</button>
            </div>
        </form>
    </div>
</div>

<!-- EDIT MODAL -->
<div class="modal-overlay" id="editModal">
    <div class="modal">
        <h3>Edit Document</h3>
        <p class="modal-sub">Update the document details. The file itself cannot be replaced — delete and re-upload instead.</p>
        <form method="POST">
            <input type="hidden" name="action"  value="edit">
            <input type="hidden" name="doc_id"  id="editDocId">
            <div class="form-group">
                <label>Title *</label>
                <input type="text" name="title" id="editTitle" required>
            </div>
            <div class="form-group">
                <label>Category</label>
                <select name="category" id="editCategory">
                    <?php foreach ($allCats as $cat): ?>
                    <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Description</label>
                <textarea name="description" id="editDescription"></textarea>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn" style="background:#f5f5f7;color:#555;"
                        onclick="document.getElementById('editModal').classList.remove('open')">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<div id="toast"></div>

<script>
// File drop zone
const dropZone  = document.getElementById('dropZone');
const fileInput = document.getElementById('fileInput');
const fileChosen = document.getElementById('fileChosen');

fileInput.addEventListener('change', () => {
    if (fileInput.files.length > 0) {
        fileChosen.textContent = '✅ ' + fileInput.files[0].name;
        fileChosen.style.display = 'block';
    }
});

dropZone.addEventListener('dragover', e => { e.preventDefault(); dropZone.classList.add('dragover'); });
dropZone.addEventListener('dragleave', () => dropZone.classList.remove('dragover'));
dropZone.addEventListener('drop', e => {
    e.preventDefault();
    dropZone.classList.remove('dragover');
    const files = e.dataTransfer.files;
    if (files.length > 0) {
        const dt = new DataTransfer();
        dt.items.add(files[0]);
        fileInput.files = dt.files;
        fileChosen.textContent = '✅ ' + files[0].name;
        fileChosen.style.display = 'block';
    }
});

// Edit modal
function openEdit(doc) {
    document.getElementById('editDocId').value        = doc.id;
    document.getElementById('editTitle').value        = doc.title;
    document.getElementById('editDescription').value  = doc.description || '';
    const sel = document.getElementById('editCategory');
    for (let o of sel.options) { if (o.value === doc.category) { o.selected = true; break; } }
    document.getElementById('editModal').classList.add('open');
}

// Close modals on overlay click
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
