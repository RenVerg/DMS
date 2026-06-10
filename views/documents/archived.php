<?php
session_start();
require_once '../../config/database.php';
require_once '../../helpers/dms.php';
dmsAuth();
$db   = (new Database())->connect();
$uid  = dmsUserId();
$role = dmsRole();
$msg  = '';

// ── Delete file ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_file'])) {
    $fileId = (int)$_POST['file_id'];
    $row    = $db->prepare("SELECT * FROM document_files WHERE id=:id");
    $row->execute([':id' => $fileId]);
    $file   = $row->fetch();
    if ($file) {
        $fp = $_SERVER['DOCUMENT_ROOT'] . '/dms/' . $file['file_path'];
        if (file_exists($fp)) unlink($fp);
        $db->prepare("DELETE FROM document_files WHERE id=:id")->execute([':id' => $fileId]);
        $msg = '🗑 File deleted.';
    }
}

// ── Download file ──
if (isset($_GET['download'])) {
    $fileId = (int)$_GET['download'];
    $row    = $db->prepare("SELECT * FROM document_files WHERE id=:id");
    $row->execute([':id' => $fileId]);
    $file   = $row->fetch();
    if ($file) {
        $fp = $_SERVER['DOCUMENT_ROOT'] . '/dms/' . $file['file_path'];
        if (file_exists($fp)) {
            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $file['file_name'] . '"');
            header('Content-Length: ' . filesize($fp));
            readfile($fp); exit;
        }
    }
}

// ── Delete document (superadmin/admin only) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_doc']) && canDeleteDoc($role)) {
    $docId = (int)$_POST['doc_id'];
    // Delete physical files first
    $fRows = $db->prepare("SELECT file_path FROM document_files WHERE document_id=:id");
    $fRows->execute([':id' => $docId]);
    foreach ($fRows->fetchAll() as $f) {
        $fp = $_SERVER['DOCUMENT_ROOT'] . '/dms/' . $f['file_path'];
        if (file_exists($fp)) unlink($fp);
    }
    $db->prepare("DELETE FROM document_files WHERE document_id=:id")->execute([':id' => $docId]);
    $db->prepare("DELETE FROM document_routing WHERE document_id=:id")->execute([':id' => $docId]);
    $db->prepare("DELETE FROM documents WHERE id=:id AND created_by=:uid")->execute([':id'=>$docId,':uid'=>$uid]);
    $msg = '🗑 Document deleted.';
}

$docs = $db->prepare("
    SELECT d.*, o.code as office_code, o.name as office_name
    FROM documents d
    LEFT JOIN offices o ON d.originating_office_id = o.id
    WHERE d.created_by = :uid AND d.status = 'Archived'
    ORDER BY d.archived_at DESC
");
$docs->execute([':uid' => $uid]);
$docs = $docs->fetchAll();

$docIds   = array_column($docs, 'id');
$filesMap = [];
if (!empty($docIds)) {
    $ph    = implode(',', array_fill(0, count($docIds), '?'));
    $fStmt = $db->prepare("SELECT * FROM document_files WHERE document_id IN ($ph) ORDER BY created_at DESC");
    $fStmt->execute($docIds);
    foreach ($fStmt->fetchAll() as $f) $filesMap[$f['document_id']][] = $f;
}

function fs($b) {
    if ($b >= 1048576) return round($b/1048576,1).' MB';
    if ($b >= 1024)    return round($b/1024,1).' KB';
    return $b.' B';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Archived Documents — DMS</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'DM Sans', sans-serif; background: #f0f2f5; display: flex; min-height: 100vh; }
        <?= sidebarCss() ?>
        .main { margin-left: 240px; flex: 1; padding: 30px 36px; }
        .page-header { margin-bottom: 24px; }
        .page-header h1 { font-family: 'DM Serif Display', serif; font-size: 28px; color: #0d0d0d; }
        .page-header p { font-size: 13px; color: #888; margin-top: 3px; }
        .alert { padding: 12px 18px; border-radius: 10px; font-size: 13px; font-weight: 500; margin-bottom: 18px; background: #e8f5e9; color: #2e7d32; border-left: 3px solid #2e7d32; }
        .doc-table-wrap { background: #fff; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); overflow: hidden; }
        table { width: 100%; border-collapse: collapse; }
        thead th { background: #555; color: #fff; padding: 12px 14px; font-size: 10.5px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.07em; text-align: left; white-space: nowrap; }
        tbody tr.doc-row { border-bottom: 1px solid #f0f0f0; cursor: pointer; transition: background 0.15s; }
        tbody tr.doc-row:hover { background: #fafafa; }
        tbody tr.files-row { border-bottom: 1px solid #f0f0f0; display: none; }
        tbody tr.files-row.open { display: table-row; }
        tbody td { padding: 13px 14px; font-size: 13px; color: #555; vertical-align: middle; }
        .tracking-no { font-family: monospace; font-size: 12px; color: #aaa; font-weight: 700; }
        .has-files { color: #3949ab; font-size: 11.5px; font-weight: 600; }
        .expand-icon { font-size: 10px; color: #ccc; margin-left: 6px; }
        .files-panel { background: #f8f8f8; padding: 14px 18px; border-radius: 10px; }
        .files-panel-title { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.07em; color: #aaa; margin-bottom: 10px; }
        .file-item { display: flex; align-items: center; gap: 10px; padding: 8px 12px; background: #fff; border-radius: 8px; margin-bottom: 6px; font-size: 13px; border: 1px solid #eee; }
        .file-item:last-child { margin-bottom: 0; }
        .file-item a { color: #3949ab; font-weight: 600; text-decoration: none; flex: 1; }
        .file-item a:hover { text-decoration: underline; }
        .file-size { font-size: 11px; color: #aaa; white-space: nowrap; }
        .no-files { font-size: 13px; color: #bbb; }
        .btn-del { background: #fce4ec; color: #c62828; border: none; padding: 5px 10px; border-radius: 7px; font-size: 11.5px; font-weight: 600; cursor: pointer; font-family: 'DM Sans', sans-serif; white-space: nowrap; }
        .btn-del:hover { background: #f8bbd0; }
        .btn-del-doc { background: #fce4ec; color: #c62828; border: none; padding: 5px 12px; border-radius: 7px; font-size: 12px; font-weight: 600; cursor: pointer; font-family: 'DM Sans', sans-serif; }
        .btn-del-doc:hover { background: #f8bbd0; }
        .empty-state { text-align: center; padding: 60px 20px; color: #ccc; }
    </style>
</head>
<body>
<?= sidebarHtml('archived') ?>
<main class="main">
    <div class="page-header">
        <h1>Archived Documents</h1>
        <p><?= count($docs) ?> archived — click a row to view attached files</p>
    </div>

    <?php if ($msg): ?><div class="alert"><?= $msg ?></div><?php endif; ?>

    <div class="doc-table-wrap">
        <?php if (empty($docs)): ?>
        <div class="empty-state"><p>No archived documents.</p></div>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Tracking #</th><th>Subject</th><th>Type</th>
                    <th>Office</th><th>Files</th><th>Archived On</th>
                    <?php if (canDeleteDoc($role)): ?><th>Actions</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($docs as $i => $d):
                $docFiles = $filesMap[$d['id']] ?? [];
                $hasFiles = !empty($docFiles);
            ?>
            <tr class="doc-row" onclick="toggleFiles(<?= $i ?>)">
                <td><div class="tracking-no"><?= htmlspecialchars($d['tracking_number']) ?></div></td>
                <td style="max-width:260px;font-weight:500;"><?= htmlspecialchars($d['subject']) ?></td>
                <td style="font-size:12px;color:#888;"><?= htmlspecialchars($d['document_type']) ?></td>
                <td style="font-size:12px;color:#888;"><?= htmlspecialchars($d['office_code'] ?? '—') ?></td>
                <td>
                    <?php if ($hasFiles): ?>
                    <span class="has-files">📎 <?= count($docFiles) ?> file<?= count($docFiles)>1?'s':'' ?></span>
                    <?php else: ?>
                    <span style="font-size:12px;color:#ddd;">—</span>
                    <?php endif; ?>
                </td>
                <td style="font-size:12px;color:#aaa;">
                    <?= $d['archived_at'] ? date('M d, Y', strtotime($d['archived_at'])) : '—' ?>
                    <span class="expand-icon" id="icon-<?= $i ?>">▼</span>
                </td>
                <?php if (canDeleteDoc($role)): ?>
                <td onclick="event.stopPropagation()">
                    <form method="POST" onsubmit="return confirm('Permanently delete this document and all its files?')">
                        <input type="hidden" name="delete_doc" value="1">
                        <input type="hidden" name="doc_id" value="<?= $d['id'] ?>">
                        <button type="submit" class="btn-del-doc">🗑 Delete</button>
                    </form>
                </td>
                <?php endif; ?>
            </tr>
            <tr class="files-row" id="files-row-<?= $i ?>">
                <td colspan="<?= canDeleteDoc($role) ? 7 : 6 ?>" style="padding:0 14px 14px;">
                    <div class="files-panel">
                        <div class="files-panel-title">Attached Files</div>
                        <?php if ($hasFiles): ?>
                        <?php foreach ($docFiles as $f): ?>
                        <div class="file-item">
                            <span>📎</span>
                            <a href="?download=<?= $f['id'] ?>">⬇ <?= htmlspecialchars($f['file_name']) ?></a>
                            <span class="file-size"><?= fs($f['file_size']) ?></span>
                            <?php if (canDeleteDoc($role)): ?>
                            <form method="POST" onsubmit="return confirm('Delete this file?')" style="display:inline;">
                                <input type="hidden" name="delete_file" value="1">
                                <input type="hidden" name="file_id" value="<?= $f['id'] ?>">
                                <button type="submit" class="btn-del">🗑 Delete</button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                        <?php else: ?>
                        <p class="no-files">No files attached to this document.</p>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</main>
<script>
function toggleFiles(i) {
    const row  = document.getElementById('files-row-' + i);
    const icon = document.getElementById('icon-' + i);
    const open = row.classList.toggle('open');
    icon.textContent = open ? '▲' : '▼';
}
</script>
</body>
</html>