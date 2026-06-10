<?php
// helpers/dms.php — shared helpers for DMS

function dmsAuth() {
    if (!isset($_SESSION['dms_logged_in']) || !$_SESSION['dms_logged_in']) {
        header("Location: /dms/views/auth/login.php");
        exit;
    }
}

function dmsRole() {
    return $_SESSION['dms_role'] ?? 'viewer';
}

function dmsUserId() {
    return (int)($_SESSION['dms_user_id'] ?? 0);
}

function dmsOfficeId() {
    return (int)($_SESSION['dms_office_id'] ?? 0);
}

function dmsName() {
    return $_SESSION['dms_name'] ?? 'User';
}

// Generate tracking number: DTS-{OFFICE}-{MMYY}-{NNNN}
function generateTrackingNumber($db, $officeCode) {
    $ym = date('my'); // e.g. 0325
    $db->prepare("INSERT INTO tracking_counter (office_code, `year_month`, counter)
              VALUES (:oc, :ym, 1)
              ON DUPLICATE KEY UPDATE counter = counter + 1")
   ->execute([':oc' => $officeCode, ':ym' => $ym]);

$row = $db->prepare("SELECT counter FROM tracking_counter WHERE office_code=:oc AND `year_month`=:ym");
    $row->execute([':oc' => $officeCode, ':ym' => $ym]);
    $num = (int)$row->fetchColumn();

    return 'DTS-' . strtoupper($officeCode) . '-' . $ym . '-' . str_pad($num, 4, '0', STR_PAD_LEFT);
}

function canCreateDoc($role)  { return in_array($role, ['superadmin','admin','staff']); }
function canForwardDoc($role) { return in_array($role, ['superadmin','admin','staff']); }
function canArchiveDoc($role) { return in_array($role, ['superadmin','admin','staff']); }
function canDeleteDoc($role)  { return in_array($role, ['superadmin','admin']); }

function formatLapse($datetime) {
    $diff = time() - strtotime($datetime);
    if ($diff < 60)       return $diff . ' sec';
    if ($diff < 3600)     return round($diff/60) . ' min';
    if ($diff < 86400)    return round($diff/3600) . ' hour' . (round($diff/3600)>1?'s':'');
    if ($diff < 604800)   return round($diff/86400) . ' day' . (round($diff/86400)>1?'s':'');
    return round($diff/604800) . ' week' . (round($diff/604800)>1?'s':'');
}

function sidebarHtml($activePage = '') {
    $role     = dmsRole();
    $name     = dmsName();
    $officeId = dmsOfficeId();

    // Counts for badges
    global $db;
    $uid = dmsUserId();
    $incomingCount = 0;
    $onHandCount   = 0;
    if ($db) {
        $incomingCount = $db->prepare("SELECT COUNT(*) FROM document_routing WHERE to_user_id=:uid AND status='Pending'");
        $incomingCount->execute([':uid' => $uid]);
        $incomingCount = (int)$incomingCount->fetchColumn();

        $onHandCount = $db->prepare("SELECT COUNT(*) FROM documents WHERE created_by=:uid AND status NOT IN ('Archived') UNION ALL SELECT COUNT(*) FROM document_routing WHERE to_user_id=:uid2 AND status='Received'");
    }

    $nav = [
        ['href' => '/dms/public/index.php',                'icon' => 'dashboard', 'label' => 'Dashboard',           'key' => 'dashboard'],
        ['href' => '/dms/views/documents/on_hand.php',     'icon' => 'inbox',     'label' => 'Documents On Hand',   'key' => 'on_hand'],
        ['href' => '/dms/views/documents/incoming.php',    'icon' => 'incoming',  'label' => 'Incoming Documents',  'key' => 'incoming', 'badge' => $incomingCount],
        ['href' => '/dms/views/documents/sending.php',     'icon' => 'sending',   'label' => 'Sending Documents',   'key' => 'sending'],
        ['href' => '/dms/views/documents/sent.php',        'icon' => 'sent',      'label' => 'Sent Documents',      'key' => 'sent'],
        ['href' => '/dms/views/documents/received.php',    'icon' => 'received',  'label' => 'Received Documents',  'key' => 'received'],
        ['href' => '/dms/views/documents/archived.php',    'icon' => 'archive',   'label' => 'Archived Documents',  'key' => 'archived'],
    ];

    $icons = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>',
        'inbox'     => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
        'incoming'  => '<polyline points="8 17 12 21 16 17"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.88 18.09A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.29"/>',
        'sending'   => '<polyline points="16 7 12 3 8 7"/><line x1="12" y1="3" x2="12" y2="15"/><path d="M20.88 18.09A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.29"/>',
        'sent'      => '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
        'received'  => '<polyline points="20 6 9 17 4 12"/>',
        'archive'   => '<polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/>',
    ];

    $html = '<aside class="sidebar">';
    $html .= '<div class="sidebar-logo"><img src="/dms/images/logo.jpg" alt="Logo"><span>DMS</span></div>';
    $html .= '<nav class="sidebar-nav">';
    $html .= '<div class="nav-label">Documents</div>';

    foreach ($nav as $item) {
        $active = $activePage === $item['key'] ? ' active' : '';
        $badge  = !empty($item['badge']) && $item['badge'] > 0
                  ? '<span class="nav-badge">' . $item['badge'] . '</span>' : '';
        $icon   = $icons[$item['icon']] ?? '';
        $html  .= '<a href="' . $item['href'] . '" class="nav-item' . $active . '">';
        $html  .= '<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">' . $icon . '</svg>';
        $html  .= $item['label'] . $badge;
        $html  .= '</a>';
    }

    if (in_array($role, ['superadmin','admin'])) {
        $html .= '<div class="nav-label">Admin</div>';
        $html .= '<a href="/dms/views/users/manage.php" class="nav-item' . ($activePage==='users'?' active':'') . '">';
        $html .= '<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>';
        $html .= 'Manage Users</a>';
    }

    $html .= '</nav>';
    $html .= '<div class="sidebar-footer">';
    $html .= '<div class="sidebar-user">';
    $html .= '<div class="avatar">' . strtoupper(substr($name, 0, 1)) . '</div>';
    $html .= '<div><div class="sidebar-user-name">' . htmlspecialchars($name) . '</div>';
    $html .= '<div class="sidebar-user-role">' . ucfirst($role) . '</div></div>';
    $html .= '</div>';
    $html .= '<a href="/dms/Logout.php" class="logout-btn">';
    $html .= '<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>';
    $html .= 'Logout</a>';
    $html .= '</div></aside>';
    return $html;
}

function sidebarCss() {
    return '
        .sidebar { width: 240px; background: #000055; display: flex; flex-direction: column; position: fixed; top: 0; left: 0; bottom: 0; z-index: 100; }
        .sidebar-logo { padding: 28px 24px 20px; border-bottom: 1px solid rgba(255,255,255,0.08); display: flex; align-items: center; gap: 12px; }
        .sidebar-logo img { width: 36px; height: 36px; border-radius: 8px; object-fit: cover; }
        .sidebar-logo span { font-family: "DM Serif Display", serif; font-size: 17px; color: #fff; }
        .sidebar-nav { flex: 1; padding: 16px 12px; display: flex; flex-direction: column; gap: 2px; overflow-y: auto; }
        .nav-label { font-size: 10px; font-weight: 600; letter-spacing: 0.12em; color: rgba(255,255,255,0.35); text-transform: uppercase; padding: 10px 12px 4px; }
        .nav-item { display: flex; align-items: center; gap: 10px; padding: 9px 12px; border-radius: 10px; color: rgba(255,255,255,0.65); text-decoration: none; font-size: 13.5px; font-weight: 500; transition: background 0.2s, color 0.2s; position: relative; }
        .nav-item:hover { background: rgba(255,255,255,0.08); color: #fff; }
        .nav-item.active { background: rgba(255,255,255,0.12); color: #fff; }
        .nav-item svg { width: 16px; height: 16px; flex-shrink: 0; }
        .nav-badge { margin-left: auto; background: #F28C1A; color: #fff; font-size: 10px; font-weight: 700; padding: 2px 7px; border-radius: 20px; }
        .sidebar-footer { padding: 14px 12px; border-top: 1px solid rgba(255,255,255,0.08); }
        .sidebar-user { display: flex; align-items: center; gap: 10px; padding: 8px 12px; }
        .avatar { width: 32px; height: 32px; border-radius: 50%; background: rgba(255,255,255,0.15); display: flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 600; color: #fff; flex-shrink: 0; }
        .sidebar-user-name { font-size: 12.5px; font-weight: 600; color: #fff; }
        .sidebar-user-role { font-size: 11px; color: rgba(255,255,255,0.45); }
        .logout-btn { display: flex; align-items: center; gap: 10px; padding: 9px 12px; border-radius: 10px; color: rgba(255,255,255,0.55); text-decoration: none; font-size: 13.5px; font-weight: 500; margin-top: 2px; transition: background 0.2s, color 0.2s; }
        .logout-btn:hover { background: rgba(220,53,69,0.18); color: #ff6b6b; }
        .logout-btn svg { width: 16px; height: 16px; }
    ';
}
