<?php
session_start();
require_once '../../config/database.php';
require_once '../../helpers/dms.php';
dmsAuth();

$db    = (new Database())->connect();
$role  = dmsRole();
$uid   = dmsUserId();
$docId = (int)($_GET['id'] ?? 0);
if (!$docId) exit;

// Handle action taken save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_taken'])) {
    $routingId   = (int)$_POST['routing_id'];
    $actionTaken = trim($_POST['action_taken']);
    $db->prepare("UPDATE document_routing SET action_taken=:at WHERE id=:id")
       ->execute([':at' => $actionTaken, ':id' => $routingId]);
    echo '<script>window.parent.location.reload();</script>';
    exit;
}

// Fetch document
$doc = $db->prepare("SELECT d.*, o.code as office_code, o.name as office_name,
                     u.name as creator_name
                     FROM documents d
                     LEFT JOIN offices o ON d.originating_office_id = o.id
                     LEFT JOIN users u   ON d.created_by = u.id
                     WHERE d.id = :id");
$doc->execute([':id' => $docId]);
$doc = $doc->fetch();
if (!$doc) exit;

// Files
$files = $db->prepare("SELECT f.*, u.name as uploader FROM document_files f LEFT JOIN users u ON f.uploaded_by=u.id WHERE f.document_id=:id ORDER BY f.created_at DESC");
$files->execute([':id' => $docId]);
$files = $files->fetchAll();

// History
$history = $db->prepare("
    SELECT r.*,
           fu.name as from_name, fo.code as from_office,
           tu.name as to_name,   tof.code as to_office
    FROM document_routing r
    LEFT JOIN users   fu  ON r.from_user_id   = fu.id
    LEFT JOIN offices fo  ON r.from_office_id = fo.id
    LEFT JOIN users   tu  ON r.to_user_id     = tu.id
    LEFT JOIN offices tof ON r.to_office_id   = tof.id
    WHERE r.document_id = :id
    ORDER BY r.created_at ASC
");
$history->execute([':id' => $docId]);
$history = $history->fetchAll();

// My routing entry (for action taken)
$myRouting = $db->prepare("SELECT * FROM document_routing WHERE document_id=:did AND to_user_id=:uid AND status='Received' ORDER BY id DESC LIMIT 1");
$myRouting->execute([':did' => $docId, ':uid' => $uid]);
$myRouting = $myRouting->fetch();

// Offices and users for forward
$offices  = $db->query("SELECT * FROM offices ORDER BY code ASC")->fetchAll();
$allUsers = $db->query("SELECT u.id, u.name, o.code as office_code FROM users u LEFT JOIN offices o ON u.office_id=o.id ORDER BY u.name ASC")->fetchAll();

function fs($bytes) {
    if ($bytes >= 1048576) return round($bytes/1048576, 1).' MB';
    if ($bytes >= 1024)    return round($bytes/1024, 1).' KB';
    return $bytes.' B';
}
?>
<div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:12px;">
    <div>
        <div style="font-family:'DM Serif Display',serif;font-size:20px;color:#0d0d0d;margin-bottom:6px;">
            <?= htmlspecialchars($doc['subject']) ?>
            <?php if (canCreateDoc($role) && $doc['created_by'] == $uid): ?>
            <button onclick="toggleEditSubject()" style="font-size:11px;background:#e8eaf6;color:#3949ab;border:none;padding:3px 10px;border-radius:8px;cursor:pointer;margin-left:8px;">Edit</button>
            <?php endif; ?>
        </div>
        <form id="editSubjectForm" style="display:none;margin-bottom:10px;" method="POST" action="/dms/views/documents/edit_doc.php">
            <input type="hidden" name="doc_id" value="<?= $doc['id'] ?>">
            <input type="text" name="subject" value="<?= htmlspecialchars($doc['subject']) ?>"
                   style="padding:8px 12px;border:1.5px solid #000055;border-radius:8px;font-size:14px;width:400px;outline:none;">
            <button type="submit" style="background:#000055;color:#fff;border:none;padding:8px 16px;border-radius:8px;cursor:pointer;margin-left:6px;">Save</button>
            <button type="button" onclick="toggleEditSubject()" style="background:#f5f5f7;color:#555;border:none;padding:8px 12px;border-radius:8px;cursor:pointer;margin-left:4px;">Cancel</button>
        </form>
        <div style="font-family:monospace;font-size:13px;color:#3949ab;font-weight:700;margin-bottom:6px;">
            <?= htmlspecialchars($doc['tracking_number']) ?>
        </div>
    </div>
    <button onclick="document.getElementById('detailPanel').classList.remove('open')"
            style="background:#f5f5f7;color:#555;border:none;padding:8px 14px;border-radius:10px;cursor:pointer;font-size:13px;font-weight:600;">✕ Close</button>
</div>

<!-- Meta chips -->
<div class="detail-meta">
    <span class="detail-chip">📄 <?= htmlspecialchars($doc['document_type']) ?></span>
    <span class="detail-chip">📍 <?= htmlspecialchars($doc['office_name'] ?? 'Unknown Office') ?></span>
    <span class="detail-chip">👤 Created by <?= htmlspecialchars($doc['creator_name']) ?></span>
    <span class="detail-chip">📅 <?= date('M d, Y g:i A', strtotime($doc['created_at'])) ?></span>
    <?php if ($doc['security_class'] !== 'None'): ?>
    <span class="detail-chip" style="background:#fff3e0;color:#e65100;">🔒 <?= $doc['security_class'] ?></span>
    <?php endif; ?>
    <?php if ($doc['is_urgent']): ?>
    <span class="detail-chip" style="background:#fce4ec;color:#c62828;">🔴 URGENT<?= $doc['target_date'] ? ' — Target: '.date('M d, Y', strtotime($doc['target_date'])) : '' ?></span>
    <?php endif; ?>
    <span class="detail-chip" style="background:#e8f5e9;color:#2e7d32;"><?= $doc['status'] ?></span>
</div>

<hr style="border:none;border-top:1px solid #f0f0f0;margin:0 0 20px;">

<!-- Files Section -->
<div class="section-label">Attached Files</div>
<?php if ($files): ?>
<div class="file-list">
    <?php foreach ($files as $f): ?>
    <div class="file-item">
        <span>📎</span>
        <a href="/dms/views/documents/on_hand.php?download=<?= $f['id'] ?>" target="_blank">
            <?= htmlspecialchars($f['file_name']) ?>
        </a>
        <span class="file-size"><?= fs($f['file_size']) ?></span>
        <span style="font-size:11px;color:#aaa;">by <?= htmlspecialchars($f['uploader']) ?></span>
        <?php if (canCreateDoc($role)): ?>
        <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this file?')">
            <input type="hidden" name="action"  value="delete_file">
            <input type="hidden" name="file_id" value="<?= $f['id'] ?>">
            <button type="submit" style="background:none;border:none;color:#c62828;cursor:pointer;font-size:12px;">🗑</button>
        </form>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php else: ?>
<p style="font-size:13px;color:#aaa;margin-bottom:16px;">No files attached.</p>
<?php endif; ?>

<?php if (canCreateDoc($role)): ?>
<form method="POST" enctype="multipart/form-data" style="margin-bottom:20px;">
    <input type="hidden" name="action"  value="upload_file">
    <input type="hidden" name="doc_id"  value="<?= $doc['id'] ?>">
    <div style="display:flex;gap:8px;align-items:center;">
        <input type="file" name="file" accept=".pdf,.docx,.xlsx,.doc,.xls"
               style="font-size:13px;flex:1;padding:7px 10px;border:1.5px solid #e0e0e0;border-radius:8px;">
        <button type="submit" class="btn btn-blue btn-sm">Upload</button>
    </div>
</form>
<?php endif; ?>

<hr style="border:none;border-top:1px solid #f0f0f0;margin:0 0 20px;">

<!-- Action Taken (for received docs) -->
<?php if ($myRouting): ?>
<div class="section-label">Action Taken</div>
<div class="action-taken-box">
    <form method="POST">
        <input type="hidden" name="routing_id" value="<?= $myRouting['id'] ?>">
        <textarea name="action_taken" placeholder="Type your action taken on this document…"><?= htmlspecialchars($myRouting['action_taken'] ?? '') ?></textarea>
        <div style="display:flex;justify-content:flex-end;margin-top:8px;">
            <button type="submit" class="btn btn-primary btn-sm">Save Action Taken</button>
        </div>
    </form>
</div>
<hr style="border:none;border-top:1px solid #f0f0f0;margin:0 0 20px;">
<?php endif; ?>

<!-- Forward Document -->
<?php if (canForwardDoc($role) && $doc['status'] !== 'Archived'): ?>
<div class="section-label">Forward Document</div>
<div class="forward-form">
    <form method="POST" action="/dms/views/documents/on_hand.php">
        <input type="hidden" name="action" value="forward">
        <input type="hidden" name="doc_id" value="<?= $doc['id'] ?>">
        <div class="form-row">
            <div class="form-group">
                <label>To Office *</label>
                <select name="to_office_id" required onchange="filterUsersByOffice(this.value)">
                    <option value="">— Select Office —</option>
                    <?php foreach ($offices as $o): ?>
                    <option value="<?= $o['id'] ?>"><?= htmlspecialchars($o['code']) ?> — <?= htmlspecialchars($o['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>To User (optional)</label>
                <select name="to_user_id" id="toUserSelect">
                    <option value="">— Select User —</option>
                    <?php foreach ($allUsers as $u): ?>
                    <option value="<?= $u['id'] ?>" data-office="<?= htmlspecialchars($u['office_code'] ?? '') ?>">
                        <?= htmlspecialchars($u['name']) ?> (<?= htmlspecialchars($u['office_code'] ?? '—') ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Notes to Destination</label>
                <input type="text" name="notes" placeholder="e.g. For approval, For information…">
            </div>
            <div class="form-group">
                <label>Total # of Pages</label>
                <input type="number" name="total_pages" min="1" placeholder="e.g. 3">
            </div>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button type="submit" class="btn btn-orange">➡ Forward Document</button>
            <?php if (canArchiveDoc($role)): ?>
            <button type="submit" form="archiveForm" class="btn btn-danger btn-sm">Save to Archive</button>
            <?php endif; ?>
        </div>
    </form>
    <?php if (canArchiveDoc($role)): ?>
    <form id="archiveForm" method="POST" action="/dms/views/documents/on_hand.php" style="display:none;" onsubmit="return confirm('Archive this document?')">
        <input type="hidden" name="action" value="archive">
        <input type="hidden" name="doc_id" value="<?= $doc['id'] ?>">
    </form>
    <?php endif; ?>
</div>

<!-- Barcode / Routing Slip buttons -->
<div style="display:flex;gap:8px;margin-top:12px;">
    <button class="btn btn-blue btn-sm" onclick="printBarcode(<?= $doc['id'] ?>)">🖨 Print Barcode</button>
    <button class="btn btn-blue btn-sm" onclick="printRoutingSlip(<?= $doc['id'] ?>)">🖨 Print Barcode with Routing</button>
</div>
<?php endif; ?>

<hr style="border:none;border-top:1px solid #f0f0f0;margin:20px 0;">

<!-- History -->
<div class="section-label">Document History</div>
<?php if ($history): ?>
<div class="history-list">
    <?php foreach ($history as $h): ?>
    <div class="history-item">
        <div class="history-dot" style="background:<?= match($h['action']) { 'Created'=>'#2e7d32', 'Forwarded'=>'#3949ab', 'Received'=>'#F28C1A', 'Archived'=>'#555', 'Returned'=>'#c62828', default=>'#aaa' } ?>"></div>
        <div class="history-content">
            <div class="history-action">
                <?= $h['action'] ?>
                <?php if ($h['from_name']): ?> by <?= htmlspecialchars($h['from_name']) ?> (<?= htmlspecialchars($h['from_office'] ?? '') ?>)<?php endif; ?>
                <?php if ($h['to_name']): ?> → <?= htmlspecialchars($h['to_name']) ?> (<?= htmlspecialchars($h['to_office'] ?? '') ?>)<?php endif; ?>
            </div>
            <?php if ($h['notes']): ?><div class="history-detail">Note: <?= htmlspecialchars($h['notes']) ?></div><?php endif; ?>
            <?php if ($h['action_taken']): ?><div class="history-detail">Action Taken: <?= htmlspecialchars($h['action_taken']) ?></div><?php endif; ?>
            <div class="history-detail"><?= date('M d, Y g:i A', strtotime($h['created_at'])) ?></div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php else: ?>
<p style="font-size:13px;color:#aaa;">No history available.</p>
<?php endif; ?>

<script>
function toggleEditSubject() {
    const f = document.getElementById('editSubjectForm');
    f.style.display = f.style.display === 'none' ? 'block' : 'none';
}

function filterUsersByOffice(officeId) {
    const sel = document.getElementById('toUserSelect');
    if (!sel) return;
    // Show all if no office selected
    Array.from(sel.options).forEach(opt => {
        if (!opt.value) return;
        opt.style.display = 'block';
    });
}

function printBarcode(docId) {
    window.open('/dms/views/documents/print_barcode.php?id=' + docId, '_blank');
}

function printRoutingSlip(docId) {
    window.open('/dms/views/documents/print_routing.php?id=' + docId, '_blank');
}
</script>
