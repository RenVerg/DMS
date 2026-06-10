<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

require_once '../../config/database.php';
require_once '../../helpers/dms.php';
dmsAuth();

$db   = (new Database())->connect();
$role = dmsRole();
$uid  = dmsUserId();
$msg  = '';

// ── Handle Create ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && canCreateDoc($role)) {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $docType    = trim($_POST['document_type'] ?? '');
        $subject    = trim($_POST['subject']        ?? '');
        $secClass   = $_POST['security_class']      ?? 'None';
        $isUrgent   = !empty($_POST['is_urgent'])   ? 1 : 0;
        $targetDate = $isUrgent && !empty($_POST['target_date']) ? $_POST['target_date'] : null;
        $sendMany   = !empty($_POST['send_to_many']) ? 1 : 0;

        // Get user's office code
        $officeRow = $db->prepare("SELECT o.code FROM users u LEFT JOIN offices o ON u.office_id=o.id WHERE u.id=:uid");
        $officeRow->execute([':uid' => $uid]);
        $officeCode = $officeRow->fetchColumn() ?: 'OCD';

        $trackingNo = generateTrackingNumber($db, $officeCode);
        $officeId   = dmsOfficeId();

        $db->prepare("INSERT INTO documents (tracking_number, document_type, subject, security_class, is_urgent, target_date, send_to_many, status, originating_office_id, created_by)
                      VALUES (:tn, :dt, :sub, :sc, :urg, :td, :sm, 'Created', :oid, :uid)")
           ->execute([
               ':tn'  => $trackingNo,
               ':dt'  => $docType,
               ':sub' => $subject,
               ':sc'  => $secClass,
               ':urg' => $isUrgent,
               ':td'  => $targetDate,
               ':sm'  => $sendMany,
               ':oid' => $officeId ?: null,
               ':uid' => $uid,
           ]);

        $docId = $db->lastInsertId();

        // Log creation in routing
        $db->prepare("INSERT INTO document_routing (document_id, from_user_id, from_office_id, action, status)
                      VALUES (:did, :uid, :oid, 'Created', 'Received')")
           ->execute([':did' => $docId, ':uid' => $uid, ':oid' => $officeId ?: null]);

        // Handle file upload
        if (!empty($_FILES['file']['name'])) {
            $uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/dms/uploads/documents/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            $ext      = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
            $allowed  = ['pdf','docx','xlsx','doc','xls'];
            if (in_array($ext, $allowed) && $_FILES['file']['error'] === 0) {
                $safeName = time() . '_' . preg_replace('/[^a-zA-Z0-9_\-.]/', '_', $_FILES['file']['name']);
                if (move_uploaded_file($_FILES['file']['tmp_name'], $uploadDir . $safeName)) {
                    $db->prepare("INSERT INTO document_files (document_id, file_name, file_path, file_size, uploaded_by)
                                  VALUES (:did, :fn, :fp, :fs, :uid)")
                       ->execute([':did'=>$docId, ':fn'=>$_FILES['file']['name'], ':fp'=>'uploads/documents/'.$safeName, ':fs'=>$_FILES['file']['size'], ':uid'=>$uid]);
                }
            }
        }
        $msg = '✅ Document created. Tracking #: <strong>' . $trackingNo . '</strong>';
    }

    if ($action === 'forward') {
        $docId     = (int)$_POST['doc_id'];
        $toOffice  = (int)$_POST['to_office_id'];
        $toUser    = !empty($_POST['to_user_id']) ? (int)$_POST['to_user_id'] : null;
        $notes     = trim($_POST['notes'] ?? '');
        $pages     = !empty($_POST['total_pages']) ? (int)$_POST['total_pages'] : null;
        $officeId  = dmsOfficeId();

        $db->prepare("INSERT INTO document_routing (document_id, from_user_id, from_office_id, to_user_id, to_office_id, notes, total_pages, action, status)
                      VALUES (:did, :fuid, :foid, :tuid, :toid, :notes, :pages, 'Forwarded', 'Pending')")
           ->execute([':did'=>$docId, ':fuid'=>$uid, ':foid'=>$officeId ?: null, ':tuid'=>$toUser, ':toid'=>$toOffice, ':notes'=>$notes, ':pages'=>$pages]);

        $db->prepare("UPDATE documents SET status='In Transit' WHERE id=:id")
           ->execute([':id' => $docId]);

        $msg = '✅ Document forwarded successfully.';
    }

    if ($action === 'archive') {
        $docId = (int)$_POST['doc_id'];
        $db->prepare("UPDATE documents SET status='Archived', archived_at=NOW() WHERE id=:id AND created_by=:uid")
           ->execute([':id'=>$docId, ':uid'=>$uid]);
        $db->prepare("INSERT INTO document_routing (document_id, from_user_id, action, status)
                      VALUES (:did, :uid, 'Archived', 'Received')")
           ->execute([':did'=>$docId, ':uid'=>$uid]);
        $msg = '✅ Document archived.';
    }

    if ($action === 'upload_file') {
        $docId    = (int)$_POST['doc_id'];
        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/dms/uploads/documents/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        if (!empty($_FILES['file']['name']) && $_FILES['file']['error'] === 0) {
            $ext     = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
            $allowed = ['pdf','docx','xlsx','doc','xls'];
            if (in_array($ext, $allowed)) {
                $safeName = time() . '_' . preg_replace('/[^a-zA-Z0-9_\-.]/', '_', $_FILES['file']['name']);
                if (move_uploaded_file($_FILES['file']['tmp_name'], $uploadDir . $safeName)) {
                    $db->prepare("INSERT INTO document_files (document_id, file_name, file_path, file_size, uploaded_by)
                                  VALUES (:did, :fn, :fp, :fs, :uid)")
                       ->execute([':did'=>$docId, ':fn'=>$_FILES['file']['name'], ':fp'=>'uploads/documents/'.$safeName, ':fs'=>$_FILES['file']['size'], ':uid'=>$uid]);
                    $msg = '✅ File uploaded.';
                }
            }
        }
    }

    if ($action === 'delete_file') {
        $fileId = (int)$_POST['file_id'];
        $row    = $db->prepare("SELECT * FROM document_files WHERE id=:id");
        $row->execute([':id' => $fileId]);
        $file   = $row->fetch();
        if ($file) {
            $fp = $_SERVER['DOCUMENT_ROOT'] . '/dms/' . $file['file_path'];
            if (file_exists($fp)) unlink($fp);
            $db->prepare("DELETE FROM document_files WHERE id=:id")->execute([':id'=>$fileId]);
            $msg = '🗑 File deleted.';
        }
    }
}

// Download file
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

// ── Fetch Documents On Hand ──
// 1. Created by me (not yet archived)
// 2. Received by me (routing status=Received)
$docsCreated = $db->prepare("
    SELECT d.*, o.code as office_code, o.name as office_name,
           'created' as hand_type
    FROM documents d
    LEFT JOIN offices o ON d.originating_office_id = o.id
    WHERE d.created_by = :uid AND d.status NOT IN ('Archived')
    ORDER BY d.is_urgent DESC, d.target_date ASC, d.created_at DESC
");
$docsCreated->execute([':uid' => $uid]);
$docsCreated = $docsCreated->fetchAll();

$docsReceived = $db->prepare("
    SELECT d.*, o.code as office_code, o.name as office_name,
           r.id as routing_id, r.notes as routing_notes,
           fu.name as from_name, fo.code as from_office_code,
           r.created_at as received_at,
           'received' as hand_type
    FROM document_routing r
    JOIN documents d ON r.document_id = d.id
    LEFT JOIN offices o  ON d.originating_office_id = o.id
    LEFT JOIN users fu   ON r.from_user_id = fu.id
    LEFT JOIN offices fo ON r.from_office_id = fo.id
    WHERE r.to_user_id = :uid AND r.status = 'Received'
    AND d.status NOT IN ('Archived')
    ORDER BY d.is_urgent DESC, d.target_date ASC, r.created_at DESC
");
$docsReceived->execute([':uid' => $uid]);
$docsReceived = $docsReceived->fetchAll();

$allDocs = array_merge($docsCreated, $docsReceived);

// Fetch offices and users for forward form
$offices = $db->query("SELECT * FROM offices ORDER BY code ASC")->fetchAll();
$docTypes = $db->query("SELECT * FROM document_types ORDER BY name ASC")->fetchAll();
$allUsers = $db->query("SELECT u.id, u.name, o.code as office_code FROM users u LEFT JOIN offices o ON u.office_id=o.id ORDER BY u.name ASC")->fetchAll();

$name = dmsName();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Documents On Hand — DMS</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'DM Sans', sans-serif; background: #f0f2f5; display: flex; min-height: 100vh; }
        <?= sidebarCss() ?>
        .main { margin-left: 240px; flex: 1; padding: 30px 36px; overflow: hidden; }
        .page-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; flex-wrap: wrap; gap: 12px; }
        .page-header h1 { font-family: 'DM Serif Display', serif; font-size: 28px; color: #0d0d0d; letter-spacing: -0.02em; margin-bottom: 3px; }
        .page-header p { font-size: 13px; color: #888; }

        .btn { padding: 9px 16px; border-radius: 10px; font-size: 13px; font-weight: 600; cursor: pointer; border: none; font-family: 'DM Sans', sans-serif; transition: opacity 0.2s; display: inline-flex; align-items: center; gap: 7px; text-decoration: none; }
        .btn:hover { opacity: 0.85; }
        .btn-primary { background: #000055; color: #fff; }
        .btn-orange  { background: #F28C1A; color: #fff; }
        .btn-danger  { background: #fce4ec; color: #c62828; }
        .btn-green   { background: #e8f5e9; color: #2e7d32; }
        .btn-blue    { background: #e8eaf6; color: #3949ab; }
        .btn-sm { padding: 6px 12px; font-size: 12px; border-radius: 8px; }

        /* Alert */
        .alert { padding: 12px 18px; border-radius: 10px; font-size: 13.5px; font-weight: 500; margin-bottom: 20px; border-left: 3px solid #2e7d32; background: #e8f5e9; color: #2e7d32; }

        /* Tabs */
        .tabs { display: flex; gap: 4px; margin-bottom: 20px; border-bottom: 2px solid #e8e8e8; }
        .tab { padding: 10px 20px; font-size: 13.5px; font-weight: 600; cursor: pointer; border: none; background: none; color: #aaa; font-family: 'DM Sans', sans-serif; border-bottom: 3px solid transparent; margin-bottom: -2px; transition: color 0.2s, border-color 0.2s; }
        .tab.active { color: #000055; border-bottom-color: #000055; }
        .tab-content { display: none; }
        .tab-content.active { display: block; }

        /* Document table */
        .doc-table-wrap { background: #fff; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); overflow: hidden; }
        table { width: 100%; border-collapse: collapse; }
        thead th { background: #000055; color: #fff; padding: 12px 14px; font-size: 10.5px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.07em; text-align: left; white-space: nowrap; }
        tbody tr { border-bottom: 1px solid #f5f5f7; transition: background 0.15s; cursor: pointer; }
        tbody tr:last-child { border-bottom: none; }
        tbody tr:hover { background: #f8f9ff; }
        tbody tr.urgent { border-left: 3px solid #c62828; }
        tbody td { padding: 12px 14px; font-size: 13px; color: #333; vertical-align: middle; }
        .tracking-no { font-family: monospace; font-size: 12px; color: #3949ab; font-weight: 700; }
        .lapse { font-size: 11.5px; color: #aaa; white-space: nowrap; }
        .created-badge { background: #e8f5e9; color: #2e7d32; padding: 2px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; }
        .urgent-badge  { background: #fce4ec; color: #c62828; padding: 2px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; }
        .sec-badge     { background: #fff3e0; color: #e65100; padding: 2px 8px; border-radius: 20px; font-size: 10.5px; font-weight: 600; }

        /* Document Detail Panel */
        .detail-panel { display: none; background: #fff; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); padding: 28px; margin-top: 20px; }
        .detail-panel.open { display: block; }
        .detail-header { display: flex; align-items: flex-start; justify-content: space-between; margin-bottom: 20px; }
        .detail-title { font-family: 'DM Serif Display', serif; font-size: 20px; color: #0d0d0d; margin-bottom: 6px; }
        .detail-meta { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
        .detail-chip { font-size: 12px; padding: 4px 12px; border-radius: 20px; background: #f5f5f7; color: #555; }

        .section-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: #aaa; margin-bottom: 10px; }

        /* Files */
        .file-list { display: flex; flex-direction: column; gap: 8px; margin-bottom: 16px; }
        .file-item { display: flex; align-items: center; gap: 10px; padding: 10px 14px; background: #f8f9ff; border-radius: 10px; font-size: 13px; }
        .file-item a { color: #3949ab; font-weight: 600; text-decoration: none; flex: 1; }
        .file-item a:hover { text-decoration: underline; }
        .file-size { color: #aaa; font-size: 12px; }

        /* Action taken */
        .action-taken-box { background: #f8f9ff; border-radius: 10px; padding: 16px; margin-bottom: 16px; }
        .action-taken-box textarea { width: 100%; border: 1.5px solid #e0e0e0; border-radius: 8px; padding: 10px 12px; font-size: 13px; font-family: 'DM Sans', sans-serif; outline: none; resize: vertical; min-height: 70px; }
        .action-taken-box textarea:focus { border-color: #000055; }

        /* History */
        .history-list { display: flex; flex-direction: column; gap: 0; }
        .history-item { display: flex; gap: 14px; padding: 12px 0; border-bottom: 1px solid #f5f5f7; }
        .history-item:last-child { border-bottom: none; }
        .history-dot { width: 10px; height: 10px; border-radius: 50%; background: #000055; flex-shrink: 0; margin-top: 4px; }
        .history-content { flex: 1; }
        .history-action { font-size: 13px; font-weight: 600; color: #0d0d0d; }
        .history-detail { font-size: 12px; color: #aaa; margin-top: 2px; }

        /* Forward form */
        .forward-form { background: #f8f9ff; border-radius: 12px; padding: 20px; margin-top: 16px; }
        .forward-form h4 { font-size: 14px; font-weight: 700; color: #0d0d0d; margin-bottom: 14px; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px; }
        .form-group label { display: block; font-size: 11px; font-weight: 600; color: #888; text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 5px; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%; padding: 9px 12px; border: 1.5px solid #e0e0e0; border-radius: 9px;
            font-size: 13.5px; font-family: 'DM Sans', sans-serif; outline: none; color: #0d0d0d; background: #fff;
            transition: border-color 0.2s;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: #000055; }

        /* Modal */
        .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.45); z-index: 200; align-items: center; justify-content: center; padding: 20px; }
        .modal-overlay.open { display: flex; }
        .modal { background: #fff; border-radius: 20px; padding: 32px; width: 100%; max-width: 560px; box-shadow: 0 20px 60px rgba(0,0,0,0.2); animation: popIn 0.25s ease; max-height: 90vh; overflow-y: auto; }
        @keyframes popIn { from { opacity:0; transform: scale(0.95); } to { opacity:1; transform: scale(1); } }
        .modal h3 { font-family: 'DM Serif Display', serif; font-size: 22px; color: #0d0d0d; margin-bottom: 6px; }
        .modal-sub { font-size: 13px; color: #aaa; margin-bottom: 24px; }
        .modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px; }

        /* Barcode/routing slip print */
        @media print {
            .no-print { display: none !important; }
            .print-only { display: block !important; }
            body { background: white; }
            .routing-slip { font-family: Arial, sans-serif; max-width: 700px; margin: 0 auto; }
        }
        .print-only { display: none; }

        #toast { position: fixed; bottom: 28px; right: 28px; background: #0d0d0d; color: #fff; padding: 12px 22px; border-radius: 12px; font-size: 14px; font-weight: 500; box-shadow: 0 8px 30px rgba(0,0,0,0.2); opacity: 0; transform: translateY(10px); transition: all 0.3s; pointer-events: none; z-index: 999; }
        #toast.show { opacity: 1; transform: translateY(0); }

        .empty-state { text-align: center; padding: 60px 20px; color: #ccc; }
        .empty-state svg { width: 48px; height: 48px; margin: 0 auto 14px; display: block; opacity: 0.3; }
        .empty-state p { font-size: 14px; }
    </style>
</head>
<body>
<?= sidebarHtml('on_hand') ?>

<main class="main no-print">
    <div class="page-header">
        <div>
            <h1>Documents On Hand</h1>
            <p><?= count($allDocs) ?> document<?= count($allDocs)!==1?'s':'' ?> currently on hand</p>
        </div>
        <?php if (canCreateDoc($role)): ?>
        <button class="btn btn-primary" onclick="document.getElementById('createModal').classList.add('open')">
            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Create New Document
        </button>
        <?php endif; ?>
    </div>

    <?php if ($msg): ?>
    <div class="alert"><?= $msg ?></div>
    <?php endif; ?>

    <!-- Tabs -->
    <div class="tabs">
        <button class="tab active" onclick="switchTab('created')">
            Created by Me (<?= count($docsCreated) ?>)
        </button>
        <button class="tab" onclick="switchTab('received')">
            Received (<?= count($docsReceived) ?>)
        </button>
    </div>

    <!-- Created Tab -->
    <div class="tab-content active" id="tab-created">
        <div class="doc-table-wrap">
            <?php if (empty($docsCreated)): ?>
            <div class="empty-state">
                <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                <p>No documents created yet.</p>
            </div>
            <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Tracking #</th>
                        <th>Subject</th>
                        <th>Type</th>
                        <th>From</th>
                        <th>Status</th>
                        <th>Lapse</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($docsCreated as $doc): ?>
                <tr class="<?= $doc['is_urgent'] ? 'urgent' : '' ?>"
                    onclick="openDetail(<?= $doc['id'] ?>)">
                    <td>
                        <div class="tracking-no"><?= htmlspecialchars($doc['tracking_number']) ?></div>
                        <div style="font-size:11px;color:#bbb;"><?= date('m-d-Y g:i A', strtotime($doc['created_at'])) ?></div>
                    </td>
                    <td>
                        <div style="font-weight:600;max-width:320px;"><?= htmlspecialchars($doc['subject']) ?></div>
                        <?php if ($doc['is_urgent']): ?>
                        <span class="urgent-badge">URGENT</span>
                        <?php if ($doc['target_date']): ?>
                        <span style="font-size:11px;color:#c62828;"> Target: <?= date('M d, Y', strtotime($doc['target_date'])) ?></span>
                        <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:12px;color:#777;"><?= htmlspecialchars($doc['document_type']) ?></td>
                    <td>
                        <span class="created-badge">Created</span>
                        <div style="font-size:11px;color:#aaa;margin-top:3px;">Not yet sent</div>
                    </td>
                    <td>
                        <?php if ($doc['security_class'] !== 'None'): ?>
                        <span class="sec-badge"><?= $doc['security_class'] ?></span>
                        <?php endif; ?>
                        <span style="font-size:12px;color:#555;"><?= $doc['status'] ?></span>
                    </td>
                    <td class="lapse"><?= formatLapse($doc['created_at']) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Received Tab -->
    <div class="tab-content" id="tab-received">
        <div class="doc-table-wrap">
            <?php if (empty($docsReceived)): ?>
            <div class="empty-state">
                <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><polyline points="8 17 12 21 16 17"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.88 18.09A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.29"/></svg>
                <p>No received documents on hand.</p>
            </div>
            <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Tracking #</th>
                        <th>Subject</th>
                        <th>Type</th>
                        <th>From</th>
                        <th>Status</th>
                        <th>Lapse</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($docsReceived as $doc): ?>
                <tr class="<?= $doc['is_urgent'] ? 'urgent' : '' ?>"
                    onclick="openDetail(<?= $doc['id'] ?>)">
                    <td>
                        <div class="tracking-no"><?= htmlspecialchars($doc['tracking_number']) ?></div>
                        <div style="font-size:11px;color:#bbb;"><?= date('m-d-Y g:i A', strtotime($doc['created_at'])) ?></div>
                    </td>
                    <td>
                        <div style="font-weight:600;max-width:320px;"><?= htmlspecialchars($doc['subject']) ?></div>
                        <?php if ($doc['is_urgent']): ?>
                        <span class="urgent-badge">URGENT</span>
                        <?php if ($doc['target_date']): ?>
                        <span style="font-size:11px;color:#c62828;"> Target: <?= date('M d, Y', strtotime($doc['target_date'])) ?></span>
                        <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:12px;color:#777;"><?= htmlspecialchars($doc['document_type']) ?></td>
                    <td style="font-size:12.5px;">
                        <?= htmlspecialchars($doc['from_name'] ?? '—') ?>
                        <?php if ($doc['from_office_code']): ?>
                        <div style="font-size:11px;color:#aaa;"><?= $doc['from_office_code'] ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($doc['security_class'] !== 'None'): ?>
                        <span class="sec-badge"><?= $doc['security_class'] ?></span>
                        <?php endif; ?>
                        <span style="font-size:12px;color:#555;"><?= $doc['status'] ?></span>
                    </td>
                    <td class="lapse"><?= formatLapse($doc['created_at']) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Detail Panel (loads via AJAX) -->
    <div class="detail-panel" id="detailPanel"></div>
</main>

<!-- CREATE DOCUMENT MODAL -->
<div class="modal-overlay no-print" id="createModal">
    <div class="modal">
        <h3>Create New Document</h3>
        <p class="modal-sub">Fields marked * are required. Tracking number is auto-generated.</p>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="create">
            <div class="form-group" style="margin-bottom:14px;">
                <label>Document Type *</label>
                <select name="document_type" required>
                    <option value="">— Select Type —</option>
                    <?php foreach ($docTypes as $dt): ?>
                    <option value="<?= htmlspecialchars($dt['name']) ?>"><?= htmlspecialchars($dt['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:14px;">
                <label>Security Classification</label>
                <select name="security_class">
                    <option value="None">None</option>
                    <option value="Restricted">Restricted</option>
                    <option value="Confidential">Confidential</option>
                    <option value="Secret">Secret</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:14px;">
                <label style="display:flex;align-items:center;gap:8px;text-transform:none;font-size:13px;cursor:pointer;">
                    <input type="checkbox" name="is_urgent" id="isUrgentCb" onchange="toggleTargetDate(this)">
                    <span>Urgent / Green Lane</span>
                </label>
            </div>
            <div class="form-group" id="targetDateGroup" style="display:none;margin-bottom:14px;">
                <label>Target Date *</label>
                <input type="date" name="target_date" id="targetDateInput">
            </div>
            <div class="form-group" style="margin-bottom:14px;">
                <label>Subject *</label>
                <textarea name="subject" rows="3" placeholder="Enter document subject…" required></textarea>
            </div>
            <div class="form-group" style="margin-bottom:14px;">
                <label>Attach File (optional)</label>
                <input type="file" name="file" accept=".pdf,.docx,.xlsx,.doc,.xls">
            </div>
            <div class="modal-actions">
                <button type="button" class="btn" style="background:#f5f5f7;color:#555;"
                        onclick="document.getElementById('createModal').classList.remove('open')">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Document</button>
            </div>
        </form>
    </div>
</div>

<div id="toast" class="no-print"></div>

<script>
function switchTab(tab) {
    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(t => t.classList.remove('active'));
    document.getElementById('tab-' + tab).classList.add('active');
    event.target.classList.add('active');
    document.getElementById('detailPanel').classList.remove('open');
    document.getElementById('detailPanel').innerHTML = '';
}

function toggleTargetDate(cb) {
    document.getElementById('targetDateGroup').style.display = cb.checked ? 'block' : 'none';
    document.getElementById('targetDateInput').required = cb.checked;
}

function openDetail(docId) {
    fetch('/dms/views/documents/detail.php?id=' + docId)
        .then(r => r.text())
        .then(html => {
            const panel = document.getElementById('detailPanel');
            panel.innerHTML = html;
            panel.classList.add('open');
            panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
}

document.querySelectorAll('.modal-overlay').forEach(o => {
    o.addEventListener('click', e => { if (e.target === o) o.classList.remove('open'); });
});

<?php if ($msg): ?>
window.addEventListener('load', () => {
    const t = document.getElementById('toast');
    t.textContent = "Document action completed.";
    t.classList.add('show');
    setTimeout(() => t.classList.remove('show'), 3500);
});
<?php endif; ?>
</script>
</body>
</html>
