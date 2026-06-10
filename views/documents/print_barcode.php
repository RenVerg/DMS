<?php
session_start();
require_once '../../config/database.php';
require_once '../../helpers/dms.php';
dmsAuth();

$db    = (new Database())->connect();
$docId = (int)($_GET['id'] ?? 0);
$mode  = $_GET['mode'] ?? 'barcode'; // 'barcode' or 'routing'

$doc = $db->prepare("SELECT d.*, o.code as office_code, o.name as office_name, u.name as creator_name
                     FROM documents d
                     LEFT JOIN offices o ON d.originating_office_id = o.id
                     LEFT JOIN users u   ON d.created_by = u.id
                     WHERE d.id = :id");
$doc->execute([':id' => $docId]);
$doc = $doc->fetch();
if (!$doc) die('Document not found.');

// Get latest routing for history
$routing = $db->prepare("SELECT r.*, fu.name as from_name, fo.code as from_office, tu.name as to_name, tof.code as to_office
                         FROM document_routing r
                         LEFT JOIN users fu   ON r.from_user_id = fu.id
                         LEFT JOIN offices fo ON r.from_office_id = fo.id
                         LEFT JOIN users tu   ON r.to_user_id = tu.id
                         LEFT JOIN offices tof ON r.to_office_id = tof.id
                         WHERE r.document_id = :id ORDER BY r.created_at ASC");
$routing->execute([':id' => $docId]);
$routing = $routing->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Print — <?= htmlspecialchars($doc['tracking_number']) ?></title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jsbarcode/3.11.5/JsBarcode.all.min.js"></script>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, sans-serif; background: #fff; padding: 20px; }
        .controls { text-align: center; margin-bottom: 20px; }
        .controls button { padding: 10px 24px; background: #000055; color: #fff; border: none; border-radius: 8px; font-size: 14px; cursor: pointer; margin: 0 6px; }
        .controls a { padding: 10px 24px; background: #f5f5f7; color: #555; border: none; border-radius: 8px; font-size: 14px; cursor: pointer; text-decoration: none; display: inline-block; }
        @media print { .controls { display: none; } }

        /* Routing Slip */
        .routing-slip { max-width: 720px; margin: 0 auto; border: 2px solid #000; }
        .slip-header { display: grid; grid-template-columns: 80px 1fr 180px; border-bottom: 2px solid #000; }
        .slip-logo { border-right: 1px solid #000; display: flex; align-items: center; justify-content: center; padding: 8px; }
        .slip-logo img { width: 60px; height: 60px; object-fit: contain; }
        .slip-title-block { text-align: center; padding: 8px; border-right: 1px solid #000; }
        .slip-title-block h2 { font-size: 13px; font-weight: 700; text-transform: uppercase; }
        .slip-title-block h1 { font-size: 20px; font-weight: 900; text-transform: uppercase; margin-top: 4px; }
        .slip-meta { font-size: 10px; padding: 6px; }
        .slip-meta table { width: 100%; border-collapse: collapse; }
        .slip-meta td { padding: 2px 4px; border: 1px solid #ccc; }

        .slip-barcode { text-align: center; padding: 14px; border-bottom: 2px solid #000; }
        .slip-barcode h3 { font-size: 14px; font-weight: 700; text-transform: uppercase; margin-bottom: 8px; }
        .slip-barcode svg { max-width: 340px; }
        .slip-barcode .track-no { font-size: 13px; font-weight: 700; margin-top: 4px; letter-spacing: 2px; }

        .slip-info { display: grid; grid-template-columns: 1fr 1fr; border-bottom: 1px solid #000; }
        .slip-info-row { padding: 6px 10px; font-size: 11px; border-right: 1px solid #ccc; }
        .slip-info-row:last-child { border-right: none; }
        .slip-info-row label { font-weight: 700; display: block; margin-bottom: 2px; }

        .slip-subject { padding: 8px 10px; border-bottom: 1px solid #000; font-size: 12px; }
        .slip-subject label { font-weight: 700; display: block; margin-bottom: 4px; }

        <?php if ($mode === 'routing'): ?>
        .routing-table { width: 100%; border-collapse: collapse; font-size: 10.5px; }
        .routing-table th { background: #000055; color: #fff; padding: 5px 8px; text-align: left; border: 1px solid #000; }
        .routing-table td { padding: 5px 8px; border: 1px solid #ccc; vertical-align: top; }
        .routing-table .action-options { font-size: 9px; line-height: 1.6; }
        <?php endif; ?>
    </style>
</head>
<body>
<div class="controls">
    <button onclick="window.print()">🖨 Print</button>
    <a href="javascript:window.close()">✕ Close</a>
</div>

<div class="routing-slip">
    <!-- Header -->
    <div class="slip-header">
        <div class="slip-logo">
            <img src="/dms/images/logo.jpg" alt="OCD">
        </div>
        <div class="slip-title-block">
            <h2>Office of Civil Defense — Quality Form</h2>
            <h1>Routing Slip</h1>
        </div>
        <div class="slip-meta">
            <table>
                <tr><td><strong>Document Code</strong></td><td>QF-CDA-01</td></tr>
                <tr><td><strong>Revision No.</strong></td><td>0</td></tr>
                <tr><td><strong>Effectivity Date</strong></td><td>2019.08.15</td></tr>
                <tr><td><strong>Page No.</strong></td><td>1 of 1</td></tr>
                <tr><td><strong>DF No.</strong></td><td></td></tr>
            </table>
            <div style="text-align:right;font-size:10px;margin-top:4px;"><?= date('F d, Y') ?></div>
        </div>
    </div>

    <!-- Barcode -->
    <div class="slip-barcode">
        <h3>Document Tracking System</h3>
        <svg id="barcode"></svg>
        <div class="track-no"><?= htmlspecialchars($doc['tracking_number']) ?></div>
    </div>

    <!-- Doc Info -->
    <div class="slip-info">
        <div class="slip-info-row">
            <label>Originating Office:</label>
            <?= htmlspecialchars($doc['office_name'] ?? 'N/A') ?>
        </div>
        <div class="slip-info-row">
            <label>Document Type:</label>
            <?= htmlspecialchars($doc['document_type']) ?>
        </div>
    </div>
    <div class="slip-info">
        <div class="slip-info-row">
            <label>Signatory:</label>
            &nbsp;
        </div>
        <div class="slip-info-row">
            <?php if ($doc['is_urgent']): ?>
            <label style="color:red;font-size:14px;">URGENT!</label>
            Target date on <strong><?= $doc['target_date'] ? date('F d, Y', strtotime($doc['target_date'])) : 'N/A' ?></strong>
            <?php else: ?>
            &nbsp;
            <?php endif; ?>
        </div>
    </div>

    <!-- Subject -->
    <div class="slip-subject">
        <label>Subject:</label>
        <?= htmlspecialchars($doc['subject']) ?>
    </div>

    <?php if ($mode === 'routing'): ?>
    <!-- Routing Table -->
    <table class="routing-table">
        <thead>
            <tr>
                <th>FOR</th>
                <th>FROM</th>
                <th>DATE</th>
                <th>SENDER'S LAST NAME</th>
                <th>INITIAL</th>
                <th>ACTION TAKEN</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($routing as $r): ?>
            <?php if ($r['action'] === 'Forwarded' || $r['action'] === 'Created'): ?>
            <tr>
                <td><?= htmlspecialchars($r['to_office'] ?? '') ?></td>
                <td><?= htmlspecialchars($r['from_office'] ?? '') ?></td>
                <td><?= date('m/d/Y', strtotime($r['created_at'])) ?></td>
                <td><?= htmlspecialchars($r['from_name'] ?? '') ?></td>
                <td></td>
                <td class="action-options">
                    1. Approval<br>2. Concurrence<br>3. CSW/ Appropriate Action<br>
                    4. Comment/ Recommendation<br>5. Study/ Investigation<br>
                    6. Rewrite/ Redraft<br>7. For Information<br>8. Dispatch<br>9. File
                </td>
            </tr>
            <?php endif; ?>
            <?php endforeach; ?>
            <!-- Extra blank rows -->
            <?php for ($i = 0; $i < max(0, 4 - count($routing)); $i++): ?>
            <tr><td style="height:30px;"></td><td></td><td></td><td></td><td></td><td class="action-options">1. Approval<br>2. Concurrence<br>3. CSW/ Appropriate Action<br>4. Comment/ Recommendation<br>5. Study/ Investigation<br>6. Rewrite/ Redraft<br>7. For Information<br>8. Dispatch<br>9. File</td></tr>
            <?php endfor; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<script>
JsBarcode("#barcode", "<?= $doc['tracking_number'] ?>", {
    format: "CODE128",
    width: 2,
    height: 60,
    displayValue: false,
    margin: 4
});
window.onload = function() {
    // Auto-print if desired
    // window.print();
};
</script>
</body>
</html>
