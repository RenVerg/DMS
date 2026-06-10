<?php
session_start();
require_once '../../config/database.php';
require_once '../../helpers/dms.php';
dmsAuth();
$db = (new Database())->connect();
$docId = (int)$_POST['doc_id'];
$subject = trim($_POST['subject'] ?? '');
if ($docId && $subject) {
    $db->prepare("UPDATE documents SET subject=:s WHERE id=:id AND created_by=:uid")
       ->execute([':s'=>$subject, ':id'=>$docId, ':uid'=>dmsUserId()]);
}
header("Location: on_hand.php");
exit;
