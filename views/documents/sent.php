<?php
session_start();
require_once '../../config/database.php';
require_once '../../helpers/dms.php';
dmsAuth();
$db = (new Database())->connect();
$uid = dmsUserId();
$docs = $db->prepare("
    SELECT r.*, d.tracking_number, d.subject, d.document_type, d.is_urgent,
           fu.name as from_name, tu.name as to_name, fo.code as from_code, tof.code as to_code
    FROM document_routing r
    JOIN documents d ON r.document_id = d.id
    LEFT JOIN users fu ON r.from_user_id = fu.id
    LEFT JOIN users tu ON r.to_user_id = tu.id
    LEFT JOIN offices fo ON r.from_office_id = fo.id
    LEFT JOIN offices tof ON r.to_office_id = tof.id
    WHERE r.action = 'Forwarded' AND r.from_user_id = :uid
    ORDER BY r.created_at DESC
");
$docs->execute([':uid' => $uid]);
$docs = $docs->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Sent Documents — DMS</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'DM Sans', sans-serif; background: #f0f2f5; display: flex; min-height: 100vh; }
        <?= sidebarCss() ?>
        .main { margin-left: 240px; flex: 1; padding: 30px 36px; }
        .page-header { margin-bottom: 24px; }
        .page-header h1 { font-family: 'DM Serif Display', serif; font-size: 28px; color: #0d0d0d; }
        .page-header p { font-size: 13px; color: #888; margin-top: 3px; }
        .doc-table-wrap { background: #fff; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); overflow: hidden; }
        table { width: 100%; border-collapse: collapse; }
        thead th { background: #000055; color: #fff; padding: 12px 14px; font-size: 10.5px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.07em; text-align: left; }
        tbody tr { border-bottom: 1px solid #f5f5f7; }
        tbody td { padding: 13px 14px; font-size: 13px; color: #333; }
        .tracking-no { font-family: monospace; font-size: 12px; color: #3949ab; font-weight: 700; }
        .empty-state { text-align: center; padding: 60px 20px; color: #ccc; }
    </style>
</head>
<body>
<?= sidebarHtml('sent') ?>
<main class="main">
    <div class="page-header">
        <h1>Sent Documents</h1>
        <p><?= count($docs) ?> document<?= count($docs)!==1?'s':'' ?></p>
    </div>
    <div class="doc-table-wrap">
        <?php if (empty($docs)): ?>
        <div class="empty-state"><p>No documents found.</p></div>
        <?php else: ?>
        <table>
            <thead><tr><th>Tracking #</th><th>Subject</th><th>Type</th><th>From</th><th>To</th><th>Date</th></tr></thead>
            <tbody>
            <?php foreach ($docs as $d): ?>
            <tr>
                <td><div class="tracking-no"><?= htmlspecialchars($d['tracking_number']) ?></div></td>
                <td style="font-weight:600;max-width:280px;"><?= htmlspecialchars($d['subject']) ?></td>
                <td style="font-size:12px;color:#777;"><?= htmlspecialchars($d['document_type']) ?></td>
                <td style="font-size:12px;"><?= htmlspecialchars($d['from_name'] ?? '—') ?> <span style="color:#aaa;">(<?= htmlspecialchars($d['from_code'] ?? '') ?>)</span></td>
                <td style="font-size:12px;"><?= htmlspecialchars($d['to_name'] ?? '—') ?> <span style="color:#aaa;">(<?= htmlspecialchars($d['to_code'] ?? '') ?>)</span></td>
                <td style="font-size:12px;color:#aaa;"><?= date('M d, Y', strtotime($d['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
