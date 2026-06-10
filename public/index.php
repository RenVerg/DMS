<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

if (!isset($_SESSION['dms_logged_in']) || $_SESSION['dms_logged_in'] !== true) {
    header("Location: /DMS/views/auth/login.php");
    exit;
}

require_once '../config/database.php';
require_once '../helpers/dms.php';

$db   = (new Database())->connect();
$name = dmsName();
$role = dmsRole();
$uid  = dmsUserId();

// ── Stats ──
$onHandSt = $db->prepare("SELECT COUNT(*) FROM documents WHERE created_by=:uid AND status NOT IN ('Archived')");
$onHandSt->execute([':uid' => $uid]);
$onHandCount = (int)$onHandSt->fetchColumn();

$incomingSt = $db->prepare("SELECT COUNT(*) FROM document_routing WHERE to_user_id=:uid AND status='Pending'");
$incomingSt->execute([':uid' => $uid]);
$incomingCount = (int)$incomingSt->fetchColumn();

$sendingSt = $db->prepare("SELECT COUNT(*) FROM document_routing WHERE from_user_id=:uid AND status='Pending'");
$sendingSt->execute([':uid' => $uid]);
$sendingCount = (int)$sendingSt->fetchColumn();

$archivedSt = $db->prepare("SELECT COUNT(*) FROM documents WHERE created_by=:uid AND status='Archived'");
$archivedSt->execute([':uid' => $uid]);
$archivedCount = (int)$archivedSt->fetchColumn();

// ── Recent On Hand ──
$recent = $db->prepare("
    SELECT d.*, o.code as office_code
    FROM documents d
    LEFT JOIN offices o ON d.originating_office_id = o.id
    WHERE d.created_by = :uid AND d.status NOT IN ('Archived')
    ORDER BY d.is_urgent DESC, d.created_at DESC LIMIT 5
");
$recent->execute([':uid' => $uid]);
$recent = $recent->fetchAll();

// ── Recent Incoming ──
$recentIncoming = $db->prepare("
    SELECT r.*, d.tracking_number, d.subject, d.is_urgent, d.document_type,
           fu.name as from_name, fo.code as from_code
    FROM document_routing r
    JOIN documents d ON r.document_id = d.id
    LEFT JOIN users fu   ON r.from_user_id = fu.id
    LEFT JOIN offices fo ON r.from_office_id = fo.id
    WHERE r.to_user_id = :uid AND r.status = 'Pending'
    ORDER BY d.is_urgent DESC, r.created_at DESC LIMIT 5
");
$recentIncoming->execute([':uid' => $uid]);
$recentIncoming = $recentIncoming->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — Document Management System</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'DM Sans', sans-serif; background: #f0f2f5; display: flex; min-height: 100vh; }
        <?= sidebarCss() ?>
        .main { margin-left: 240px; flex: 1; padding: 32px 40px; overflow: hidden; }
        .page-header { margin-bottom: 28px; }
        .page-header h1 { font-family: 'DM Serif Display', serif; font-size: 30px; color: #0d0d0d; letter-spacing: -0.02em; margin-bottom: 4px; }
        .page-header p { font-size: 14px; color: #888; }

        .stat-cards { display: grid; grid-template-columns: repeat(4, 1fr); gap: 18px; margin-bottom: 28px; }
        .stat-card { background: #fff; border-radius: 16px; padding: 22px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); display: flex; align-items: center; gap: 16px; text-decoration: none; transition: transform 0.2s, box-shadow 0.2s; }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 6px 24px rgba(0,0,0,0.1); }
        .stat-icon { width: 48px; height: 48px; border-radius: 13px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .stat-icon svg { width: 22px; height: 22px; }
        .stat-icon.blue   { background: #e8eaf6; color: #3949ab; }
        .stat-icon.orange { background: #fff3e0; color: #F28C1A; }
        .stat-icon.green  { background: #e8f5e9; color: #2e7d32; }
        .stat-icon.grey   { background: #f5f5f7; color: #777; }
        .stat-label { font-size: 12px; color: #aaa; font-weight: 500; margin-bottom: 3px; }
        .stat-value { font-size: 30px; font-weight: 700; color: #0d0d0d; line-height: 1; }
        .stat-badge { margin-left: auto; background: #F28C1A; color: #fff; font-size: 10px; font-weight: 700; padding: 3px 9px; border-radius: 20px; }

        .quick-actions { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 24px; }
        .qa-btn { background: #fff; border-radius: 13px; padding: 18px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); display: flex; flex-direction: column; align-items: center; gap: 8px; text-decoration: none; transition: transform 0.2s, box-shadow 0.2s; border: 1.5px solid transparent; }
        .qa-btn:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.1); border-color: #000055; }
        .qa-icon { width: 40px; height: 40px; border-radius: 12px; display: flex; align-items: center; justify-content: center; }
        .qa-icon svg { width: 20px; height: 20px; }
        .qa-label { font-size: 12.5px; font-weight: 600; color: #333; text-align: center; }

        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .card { background: #fff; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); overflow: hidden; }
        .card-header { padding: 18px 20px 14px; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #f5f5f7; }
        .card-header h3 { font-family: 'DM Serif Display', serif; font-size: 17px; color: #0d0d0d; }
        .card-header a { font-size: 12.5px; color: #3949ab; font-weight: 600; text-decoration: none; }
        .card-header a:hover { text-decoration: underline; }

        .doc-row { display: flex; align-items: flex-start; gap: 12px; padding: 13px 20px; border-bottom: 1px solid #f9f9f9; transition: background 0.15s; text-decoration: none; }
        .doc-row:last-child { border-bottom: none; }
        .doc-row:hover { background: #f8f9ff; }
        .doc-row.urgent { border-left: 3px solid #c62828; }
        .doc-dot { width: 8px; height: 8px; border-radius: 50%; background: #000055; flex-shrink: 0; margin-top: 5px; }
        .doc-dot.urgent { background: #c62828; }
        .doc-info { flex: 1; min-width: 0; }
        .doc-subject { font-size: 13px; font-weight: 600; color: #0d0d0d; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-bottom: 3px; }
        .doc-track { font-family: monospace; font-size: 11px; color: #3949ab; }
        .doc-meta { font-size: 11px; color: #aaa; margin-top: 2px; }
        .doc-lapse { font-size: 11px; color: #bbb; white-space: nowrap; flex-shrink: 0; }
        .urgent-tag { background: #fce4ec; color: #c62828; font-size: 10px; font-weight: 700; padding: 1px 7px; border-radius: 20px; margin-left: 6px; }
        .empty-row { padding: 32px 20px; text-align: center; color: #ccc; font-size: 13px; }

        @media (max-width: 1200px) {
            .stat-cards { grid-template-columns: repeat(2, 1fr); }
            .grid-2 { grid-template-columns: 1fr; }
            .quick-actions { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body>

<?= sidebarHtml('dashboard') ?>

<main class="main">
    <div class="page-header">
        <h1>Dashboard</h1>
        <p>Welcome back, <strong><?= htmlspecialchars($name) ?></strong>. Here's your document overview.</p>
    </div>

    <!-- Stat Cards -->
    <div class="stat-cards">
        <a href="/DMS/views/documents/on_hand.php" class="stat-card">
            <div class="stat-icon blue">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></svg>
            </div>
            <div>
                <div class="stat-label">Documents On Hand</div>
                <div class="stat-value"><?= $onHandCount ?></div>
            </div>
        </a>
        <a href="/DMS/views/documents/incoming.php" class="stat-card">
            <div class="stat-icon orange">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="8 17 12 21 16 17"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.88 18.09A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.29"/></svg>
            </div>
            <div style="flex:1;">
                <div class="stat-label">Incoming Documents</div>
                <div class="stat-value"><?= $incomingCount ?></div>
            </div>
            <?php if ($incomingCount > 0): ?>
            <span class="stat-badge"><?= $incomingCount ?> new</span>
            <?php endif; ?>
        </a>
        <a href="/DMS/views/documents/sending.php" class="stat-card">
            <div class="stat-icon green">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="16 7 12 3 8 7"/><line x1="12" y1="3" x2="12" y2="15"/><path d="M20.88 18.09A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.29"/></svg>
            </div>
            <div>
                <div class="stat-label">Sending Documents</div>
                <div class="stat-value"><?= $sendingCount ?></div>
            </div>
        </a>
        <a href="/DMS/views/documents/archived.php" class="stat-card">
            <div class="stat-icon grey">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/></svg>
            </div>
            <div>
                <div class="stat-label">Archived</div>
                <div class="stat-value"><?= $archivedCount ?></div>
            </div>
        </a>
    </div>

    <!-- Quick Actions -->
    <?php if (in_array($role, ['superadmin','admin','staff'])): ?>
    <div class="quick-actions">
        <a href="/DMS/views/documents/on_hand.php" class="qa-btn">
            <div class="qa-icon" style="background:#e8eaf6;color:#3949ab;">
                <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            </div>
            <span class="qa-label">Create Document</span>
        </a>
        <a href="/DMS/views/documents/incoming.php" class="qa-btn">
            <div class="qa-icon" style="background:#fff3e0;color:#F28C1A;">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="8 17 12 21 16 17"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.88 18.09A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.29"/></svg>
            </div>
            <span class="qa-label">View Incoming</span>
        </a>
        <a href="/DMS/views/documents/on_hand.php" class="qa-btn">
            <div class="qa-icon" style="background:#e8f5e9;color:#2e7d32;">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></svg>
            </div>
            <span class="qa-label">Documents On Hand</span>
        </a>
    </div>
    <?php endif; ?>

    <!-- Recent docs grid -->
    <div class="grid-2">
        <div class="card">
            <div class="card-header">
                <h3>Recent On Hand</h3>
                <a href="/DMS/views/documents/on_hand.php">View all →</a>
            </div>
            <?php if (empty($recent)): ?>
            <div class="empty-row">No documents on hand.</div>
            <?php else: ?>
            <?php foreach ($recent as $d): ?>
            <a href="/DMS/views/documents/on_hand.php" class="doc-row <?= $d['is_urgent'] ? 'urgent' : '' ?>">
                <div class="doc-dot <?= $d['is_urgent'] ? 'urgent' : '' ?>"></div>
                <div class="doc-info">
                    <div class="doc-subject"><?= htmlspecialchars($d['subject']) ?><?php if ($d['is_urgent']): ?><span class="urgent-tag">URGENT</span><?php endif; ?></div>
                    <div class="doc-track"><?= htmlspecialchars($d['tracking_number']) ?></div>
                    <div class="doc-meta"><?= htmlspecialchars($d['document_type']) ?> · <?= htmlspecialchars($d['office_code'] ?? '—') ?></div>
                </div>
                <div class="doc-lapse"><?= formatLapse($d['created_at']) ?></div>
            </a>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-header">
                <h3>Incoming Documents</h3>
                <a href="/DMS/views/documents/incoming.php">View all →</a>
            </div>
            <?php if (empty($recentIncoming)): ?>
            <div class="empty-row">No incoming documents.</div>
            <?php else: ?>
            <?php foreach ($recentIncoming as $d): ?>
            <a href="/DMS/views/documents/incoming.php" class="doc-row <?= $d['is_urgent'] ? 'urgent' : '' ?>">
                <div class="doc-dot <?= $d['is_urgent'] ? 'urgent' : '' ?>"></div>
                <div class="doc-info">
                    <div class="doc-subject"><?= htmlspecialchars($d['subject']) ?><?php if ($d['is_urgent']): ?><span class="urgent-tag">URGENT</span><?php endif; ?></div>
                    <div class="doc-track"><?= htmlspecialchars($d['tracking_number']) ?></div>
                    <div class="doc-meta">From: <?= htmlspecialchars($d['from_name'] ?? '—') ?> (<?= htmlspecialchars($d['from_code'] ?? '') ?>)</div>
                </div>
                <div class="doc-lapse"><?= formatLapse($d['created_at']) ?></div>
            </a>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</main>
</body>
</html>