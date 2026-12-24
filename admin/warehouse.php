<?php
require_once __DIR__.'/../config.php';
hubRequireManager();
$id=(int)($_GET['hub']??(hubScope()?:1));
hubCheckScope($id);
header('Location: dashboard.php?hub='.$id,true,303);
exit;
