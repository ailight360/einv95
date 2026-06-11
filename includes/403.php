<?php
// 403 Forbidden page - shown when a user lacks permission
$appName = defined('APP_NAME') ? APP_NAME : 'ERP';
$base    = defined('APP_BASE') ? APP_BASE : '';
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Access Denied</title>
<link rel="stylesheet" href="<?= $base ?>/assets/css/app.css">
<link rel="stylesheet" href="<?= $base ?>/assets/css/error.css">
</head>
<body>
<div class="err-card">
  <div class="err-icon">🔒</div>
  <h1>Access Denied</h1>
  <p>You don't have permission to perform this action.<br>Contact your administrator if you need access.</p>
  <a href="<?= $base ?>/index.php" class="btn btn-primary">Go to Dashboard</a>
</div>
</body>
</html>
