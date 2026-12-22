<?php
declare(strict_types=1);
// One-time installer: creates first admin + workspace in the configured database.
// Locks itself once any user exists. Delete this file after install.
require dirname(__DIR__) . '/app/lib.php';
$checks = [
 'PHP >= 8.1 (8.3 recommended)' => PHP_VERSION_ID >= 80100,
 'PDO' => extension_loaded('pdo'),
 'PDO MySQL (production)' => extension_loaded('pdo_mysql'),
 'PDO SQLite (demo only)' => extension_loaded('pdo_sqlite'),
 'mbstring' => extension_loaded('mbstring'),
 'fileinfo' => extension_loaded('fileinfo'),
 'storage/private writable' => is_writable(dirname(__DIR__).'/storage/private') || @mkdir(dirname(__DIR__).'/storage/private',0775,true),
];
$msg = '';
try {
    $existing = (int)one("SELECT COUNT(*) c FROM users")['c'];
} catch (Throwable $e) { $existing = -1; $msg = 'Database not reachable / schema not imported yet. Import database/schema.sql (MySQL) and check config.php. Detail: ' . $e->getMessage(); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $existing === 0) {
    $name = trim($_POST['name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? ''));
    $pass = $_POST['password'] ?? ''; $wsname = trim($_POST['workspace'] ?? '') ?: 'My Workspace';
    if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($pass) < 10) {
        $msg = 'Enter name, valid email and a 10+ character password.';
    } else {
        db()->beginTransaction();
        $uid = insert("INSERT INTO users(name,email,pass_hash,is_admin,created_at) VALUES(?,?,?,1,?)", [$name,$email,password_hash($pass,PASSWORD_DEFAULT),now()]);
        $wid = insert("INSERT INTO workspaces(name,owner_id,created_at) VALUES(?,?,?)", [$wsname,$uid,now()]);
        q("INSERT INTO workspace_members(workspace_id,user_id,role) VALUES(?,?,'owner')", [$wid,$uid]);
        db()->commit();
        $msg = 'Admin created. Now DELETE public/install.php and login.';
        $existing = 1;
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Install</title><link rel="stylesheet" href="assets/app.css"></head><body><main class="wrap">
<h1>Installer</h1>
<div class="card"><h3>Checks</h3><ul>
<?php foreach ($checks as $k=>$ok): ?><li><?= $ok?'✅':'❌' ?> <?= e($k) ?></li><?php endforeach; ?>
</ul><p>Driver: <strong><?= e(config()['driver']) ?></strong><?= config()['driver']==='sqlite'?' (demo fallback — use MySQL in production)':'' ?></p></div>
<?php if ($msg): ?><div class="flash"><?= e($msg) ?></div><?php endif; ?>
<?php if ($existing > 0): ?><div class="card">Users already exist — installer is locked. Delete <code>public/install.php</code>. <a href="index.php?r=login">Go to login</a></div>
<?php elseif ($existing === 0): ?>
<form method="post" class="card form"><h3>Create first administrator</h3>
<label class="fld"><span>Name</span><input name="name" required></label>
<label class="fld"><span>Email</span><input type="email" name="email" required></label>
<label class="fld"><span>Password (10+)</span><input type="password" name="password" required minlength="10"></label>
<label class="fld"><span>Workspace name</span><input name="workspace"></label>
<button class="btn">Create admin</button></form>
<?php endif; ?>
</main></body></html>
