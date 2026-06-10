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

// Handle receive / return
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action    = $_POST['action']     ?? '';
    $routingId = (int)$_POST['routing_id'];
    $docId     = (int)$_POST['doc_id'];

    if ($action === 'receive') {
        $db->prepare("UPDATE document_routing SET status='Received', action='Received' WHERE id=:id")
           ->execute([':id' => $routingId]);
        $db->prepare("UPDATE documents SET status='On Hand' WHERE id=:id")
           ->execute([':id' => $docId]);
        $msg = '✅ Document received and moved to Documents On Hand.';
    }

    if ($action === 'return') {
        $db->prepare("UPDATE document_routing SET status='Returned', action='Returned' WHERE id=:id")
           ->execute([':id' => $routingId]);
        $db->prepare("UPDATE documents SET status='In Transit' WHERE id=:id")
           ->execute([':id' => $docId]);
        $msg = '⚠️ Document returned.';
    }
}

// Fetch incoming (Pending routing to me)
$incoming = $db->prepare("
    SELECT r.*, d.tracking_number, d.subject, d.document_type, d.is_urgent, d.target_date,
           d.security_class, d.status as doc_status, d.id as doc_id,
           fu.name as from_name, fo.code as from_office_code,
           oo.code as orig_office_code, oo.name as orig_office_name
    FROM document_routing r
    JOIN documents d   ON r.document_id = d.id
    LEFT JOIN users   fu  ON r.from_user_id = fu.id
    LEFT JOIN offices fo  ON r.from_office_id = fo.id
    LEFT JOIN offices oo  ON d.originating_office_id = oo.id
    WHERE r.to_user_id = :uid AND r.status = 'Pending'
    ORDER BY d.is_urgent DESC, r.created_at ASC
");
$incoming->execute([':uid' => $uid]);
$incoming = $incoming->fetchAll();

$name = dmsName();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Incoming Documents — DMS</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'DM Sans', sans-serif; background: #f0f2f5; display: flex; min-height: 100vh; }
        <?= sidebarCss() ?>
        .main { margin-left: 240px; flex: 1; padding: 30px 36px; }
        .page-header { margin-bottom: 24px; }
        .page-header h1 { font-family: 'DM Serif Display', serif; font-size: 28px; color: #0d0d0d; letter-spacing: -0.02em; margin-bottom: 3px; }
        .page-header p { font-size: 13px; color: #888; }
        .alert { padding: 12px 18px; border-radius: 10px; font-size: 13.5px; font-weight: 500; margin-bottom: 20px; background: #e8f5e9; color: #2e7d32; border-left: 3px solid #2e7d32; }
        .btn { padding: 8px 16px; border-radius: 9px; font-size: 12.5px; font-weight: 600; cursor: pointer; border: none; font-family: 'DM Sans', sans-serif; transition: opacity 0.2s; }
        .btn:hover { opacity: 0.85; }
        .btn-primary { background: #000055; color: #fff; }
        .btn-danger  { background: #fce4ec; color: #c62828; }
        .btn-green   { background: #e8f5e9; color: #2e7d32; }
        .doc-table-wrap { background: #fff; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); overflow: hidden; }
        table { width: 100%; border-collapse: collapse; }
        thead th { background: #000055; color: #fff; padding: 12px 14px; font-size: 10.5px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.07em; text-align: left; white-space: nowrap; }
        tbody tr { border-bottom: 1px solid #f5f5f7; }
        tbody tr.urgent { border-left: 3px solid #c62828; }
        tbody tr:last-child { border-bottom: none; }
        tbody td { padding: 14px; font-size: 13px; color: #333; vertical-align: middle; }
        .tracking-no { font-family: monospace; font-size: 12px; color: #3949ab; font-weight: 700; }
        .urgent-badge  { background: #fce4ec; color: #c62828; padding: 2px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; }
        .sec-badge { background: #fff3e0; color: #e65100; padding: 2px 8px; border-radius: 20px; font-size: 10.5px; font-weight: 600; }
        .empty-state { text-align: center; padding: 60px 20px; color: #ccc; }
        .empty-state svg { width: 48px; height: 48px; margin: 0 auto 14px; display: block; opacity: 0.3; }

        /* Confirm modal */
        .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.45); z-index: 200; align-items: center; justify-content: center; }
        .modal-overlay.open { display: flex; }
        .modal { background: #fff; border-radius: 20px; padding: 32px; width: 100%; max-width: 420px; box-shadow: 0 20px 60px rgba(0,0,0,0.2); animation: popIn 0.25s ease; }
        @keyframes popIn { from { opacity:0; transform: scale(0.95); } to { opacity:1; transform: scale(1); } }
        .modal h3 { font-family: 'DM Serif Display', serif; font-size: 20px; color: #0d0d0d; margin-bottom: 8px; }
        .modal p { font-size: 13.5px; color: #777; margin-bottom: 20px; line-height: 1.6; }
        .modal-actions { display: flex; gap: 10px; justify-content: flex-end; }
        .warning-box { background: #fff3e0; color: #e65100; padding: 10px 14px; border-radius: 8px; font-size: 12.5px; margin-bottom: 16px; border-left: 3px solid #F28C1A; }
    </style>
</head>
<body>
<?= sidebarHtml('incoming') ?>

<main class="main">
    <div class="page-header">
        <h1>Incoming Documents</h1>
        <p><?= count($incoming) ?> document<?= count($incoming)!==1?'s':'' ?> awaiting your receipt</p>
    </div>

    <?php if ($msg): ?>
    <div class="alert"><?= $msg ?></div>
    <?php endif; ?>

    <div class="doc-table-wrap">
        <?php if (empty($incoming)): ?>
        <div class="empty-state">
            <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><polyline points="8 17 12 21 16 17"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.88 18.09A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.29"/></svg>
            <p>No incoming documents.</p>
        </div>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Tracking #</th>
                    <th>Subject</th>
                    <th>Type</th>
                    <th>From</th>
                    <th>Originating Office</th>
                    <th>Lapse</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($incoming as $doc): ?>
            <tr class="<?= $doc['is_urgent'] ? 'urgent' : '' ?>">
                <td>
                    <div class="tracking-no"><?= htmlspecialchars($doc['tracking_number']) ?></div>
                    <div style="font-size:11px;color:#bbb;"><?= date('m-d-Y g:i A', strtotime($doc['created_at'])) ?></div>
                </td>
                <td>
                    <div style="font-weight:600;max-width:280px;"><?= htmlspecialchars($doc['subject']) ?></div>
                    <?php if ($doc['is_urgent']): ?>
                    <span class="urgent-badge">URGENT</span>
                    <?php if ($doc['target_date']): ?><span style="font-size:11px;color:#c62828;"> Target: <?= date('M d, Y', strtotime($doc['target_date'])) ?></span><?php endif; ?>
                    <?php endif; ?>
                    <?php if ($doc['security_class'] !== 'None'): ?>
                    <span class="sec-badge"><?= $doc['security_class'] ?></span>
                    <?php endif; ?>
                </td>
                <td style="font-size:12px;color:#777;"><?= htmlspecialchars($doc['document_type']) ?></td>
                <td>
                    <div style="font-weight:500;"><?= htmlspecialchars($doc['from_name'] ?? '—') ?></div>
                    <div style="font-size:11px;color:#aaa;"><?= htmlspecialchars($doc['from_office_code'] ?? '') ?></div>
                </td>
                <td style="font-size:12px;color:#777;"><?= htmlspecialchars($doc['orig_office_code'] ?? '—') ?></td>
                <td style="font-size:12px;color:#aaa;white-space:nowrap;"><?= formatLapse($doc['created_at']) ?></td>
                <td>
                    <div style="display:flex;gap:6px;">
                        <button class="btn btn-green"
                            onclick="confirmReceive(<?= $doc['id'] ?>, <?= $doc['doc_id'] ?>, '<?= htmlspecialchars(addslashes($doc['tracking_number'])) ?>')">
                            ✅ Receive
                        </button>
                        <button class="btn btn-danger"
                            onclick="confirmReturn(<?= $doc['id'] ?>, <?= $doc['doc_id'] ?>)">
                            ↩ Return
                        </button>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</main>

<!-- Receive Confirm Modal -->
<div class="modal-overlay" id="receiveModal">
    <div class="modal">
        <h3>Confirm Receipt</h3>
        <div class="warning-box">⚠️ Before clicking Receive, make sure you have checked the document details and have the actual document with you.</div>
        <p>You are about to receive tracking # <strong id="receiveTrackNo"></strong>. This will move it to your Documents On Hand.</p>
        <form method="POST" id="receiveForm">
            <input type="hidden" name="action"     value="receive">
            <input type="hidden" name="routing_id" id="receiveRoutingId">
            <input type="hidden" name="doc_id"     id="receiveDocId">
            <div class="modal-actions">
                <button type="button" class="btn" style="background:#f5f5f7;color:#555;"
                        onclick="document.getElementById('receiveModal').classList.remove('open')">Cancel</button>
                <button type="submit" class="btn btn-primary">Receive</button>
            </div>
        </form>
    </div>
</div>

<!-- Return Confirm Modal -->
<div class="modal-overlay" id="returnModal">
    <div class="modal">
        <h3>Return Document</h3>
        <p>Are you sure you want to return this document? Use this only if the document was misrouted to you.</p>
        <form method="POST" id="returnForm">
            <input type="hidden" name="action"     value="return">
            <input type="hidden" name="routing_id" id="returnRoutingId">
            <input type="hidden" name="doc_id"     id="returnDocId">
            <div class="modal-actions">
                <button type="button" class="btn" style="background:#f5f5f7;color:#555;"
                        onclick="document.getElementById('returnModal').classList.remove('open')">Cancel</button>
                <button type="submit" class="btn btn-danger">Return</button>
            </div>
        </form>
    </div>
</div>

<script>
function confirmReceive(routingId, docId, trackNo) {
    document.getElementById('receiveRoutingId').value = routingId;
    document.getElementById('receiveDocId').value     = docId;
    document.getElementById('receiveTrackNo').textContent = trackNo;
    document.getElementById('receiveModal').classList.add('open');
}
function confirmReturn(routingId, docId) {
    document.getElementById('returnRoutingId').value = routingId;
    document.getElementById('returnDocId').value     = docId;
    document.getElementById('returnModal').classList.add('open');
}
document.querySelectorAll('.modal-overlay').forEach(o => {
    o.addEventListener('click', e => { if (e.target === o) o.classList.remove('open'); });
});
</script>
</body>
</html>
