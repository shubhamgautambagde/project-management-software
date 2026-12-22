<?php
declare(strict_types=1);

function app_root(): string { return dirname(__DIR__); }
function config(): array {
    static $c = null;
    if ($c !== null) return $c;
    $defaults = [
        'app_name' => 'FlowBoard PM', 'driver' => 'sqlite',
        'sqlite_path' => app_root() . '/storage/demo.sqlite',
        'mysql_host' => '127.0.0.1', 'mysql_db' => '', 'mysql_user' => '', 'mysql_pass' => '',
        'demo' => true, 'timezone' => 'Asia/Kolkata', 'currency' => 'INR',
        'upload_max' => 5 * 1024 * 1024,
    ];
    $file = app_root() . '/config.php';
    if (is_file($file)) { $loaded = require $file; if (is_array($loaded)) $defaults = array_merge($defaults, $loaded); }
    if (getenv('PM_DRIVER')) $defaults['driver'] = getenv('PM_DRIVER');
    if (getenv('PM_DB_PATH')) $defaults['sqlite_path'] = getenv('PM_DB_PATH');
    if (getenv('PM_DEMO') !== false) $defaults['demo'] = getenv('PM_DEMO') === '1';
    date_default_timezone_set($defaults['timezone'] ?: 'UTC');
    return $c = $defaults;
}
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = config();
    if ($c['driver'] === 'mysql') {
        $dsn = "mysql:host={$c['mysql_host']};dbname={$c['mysql_db']};charset=utf8mb4";
        $pdo = new PDO($dsn, $c['mysql_user'], $c['mysql_pass']);
    } else {
        $dir = dirname($c['sqlite_path']); if (!is_dir($dir)) mkdir($dir, 0775, true);
        $pdo = new PDO('sqlite:' . $c['sqlite_path']);
        $pdo->exec('PRAGMA foreign_keys=ON');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    if ($c['driver'] !== 'mysql') { create_schema_sqlite($pdo); if ($c['demo']) seed_demo($pdo); }
    return $pdo;
}
function create_schema_sqlite(PDO $pdo): void {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,email TEXT NOT NULL UNIQUE,pass_hash TEXT NOT NULL,is_admin INTEGER NOT NULL DEFAULT 0,is_active INTEGER NOT NULL DEFAULT 1,created_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS workspaces(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,owner_id INTEGER NOT NULL,currency TEXT NOT NULL DEFAULT 'INR',timezone TEXT NOT NULL DEFAULT 'Asia/Kolkata',created_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS workspace_members(workspace_id INTEGER NOT NULL,user_id INTEGER NOT NULL,role TEXT NOT NULL DEFAULT 'member',PRIMARY KEY(workspace_id,user_id));
    CREATE TABLE IF NOT EXISTS projects(id INTEGER PRIMARY KEY AUTOINCREMENT,workspace_id INTEGER NOT NULL,name TEXT NOT NULL,description TEXT NOT NULL DEFAULT '',status TEXT NOT NULL DEFAULT 'active',visibility TEXT NOT NULL DEFAULT 'workspace',color TEXT NOT NULL DEFAULT '#2563eb',start_date TEXT,due_date TEXT,created_by INTEGER NOT NULL,created_at TEXT NOT NULL,archived_at TEXT);
    CREATE TABLE IF NOT EXISTS project_members(project_id INTEGER NOT NULL,user_id INTEGER NOT NULL,role TEXT NOT NULL DEFAULT 'member',PRIMARY KEY(project_id,user_id));
    CREATE TABLE IF NOT EXISTS boards(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER NOT NULL,name TEXT NOT NULL DEFAULT 'Main board');
    CREATE TABLE IF NOT EXISTS board_columns(id INTEGER PRIMARY KEY AUTOINCREMENT,board_id INTEGER NOT NULL,name TEXT NOT NULL,status_key TEXT NOT NULL,sort_order INTEGER NOT NULL DEFAULT 0);
    CREATE TABLE IF NOT EXISTS milestones(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER NOT NULL,title TEXT NOT NULL,due_date TEXT,status TEXT NOT NULL DEFAULT 'open',created_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS tasks(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER NOT NULL,parent_id INTEGER,milestone_id INTEGER,title TEXT NOT NULL,description TEXT NOT NULL DEFAULT '',status TEXT NOT NULL DEFAULT 'todo',priority TEXT NOT NULL DEFAULT 'medium',assignee_id INTEGER,reporter_id INTEGER NOT NULL,due_date TEXT,estimate_minutes INTEGER NOT NULL DEFAULT 0,sort_order INTEGER NOT NULL DEFAULT 0,version INTEGER NOT NULL DEFAULT 1,created_at TEXT NOT NULL,updated_at TEXT NOT NULL,completed_at TEXT);
    CREATE TABLE IF NOT EXISTS task_dependencies(task_id INTEGER NOT NULL,depends_on_id INTEGER NOT NULL,PRIMARY KEY(task_id,depends_on_id));
    CREATE TABLE IF NOT EXISTS comments(id INTEGER PRIMARY KEY AUTOINCREMENT,task_id INTEGER NOT NULL,user_id INTEGER NOT NULL,body TEXT NOT NULL,created_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS attachments(id INTEGER PRIMARY KEY AUTOINCREMENT,task_id INTEGER NOT NULL,user_id INTEGER NOT NULL,original_name TEXT NOT NULL,stored_name TEXT NOT NULL,mime TEXT NOT NULL,size INTEGER NOT NULL,created_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS time_entries(id INTEGER PRIMARY KEY AUTOINCREMENT,task_id INTEGER NOT NULL,user_id INTEGER NOT NULL,minutes INTEGER NOT NULL,note TEXT NOT NULL DEFAULT '',entry_date TEXT NOT NULL,created_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS notifications(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,type TEXT NOT NULL,title TEXT NOT NULL,body TEXT NOT NULL DEFAULT '',link TEXT NOT NULL DEFAULT '',is_read INTEGER NOT NULL DEFAULT 0,dedupe_key TEXT UNIQUE,created_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS audit_logs(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER,action TEXT NOT NULL,entity TEXT NOT NULL DEFAULT '',entity_id INTEGER,detail TEXT NOT NULL DEFAULT '',created_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS password_resets(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,token_hash TEXT NOT NULL,expires_at TEXT NOT NULL,used_at TEXT,created_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY,v TEXT NOT NULL);
    CREATE INDEX IF NOT EXISTS idx_tasks_project ON tasks(project_id,status);
    CREATE INDEX IF NOT EXISTS idx_tasks_assignee ON tasks(assignee_id,due_date);
    CREATE INDEX IF NOT EXISTS idx_projects_ws ON projects(workspace_id,status);
    ");
}
function now(): string { return date('Y-m-d H:i:s'); }
function today(): string { return date('Y-m-d'); }
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function one(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r ?: null; }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function insert(string $sql, array $p = []): int { q($sql, $p); return (int)db()->lastInsertId(); }
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function audit(?int $uid, string $action, string $entity = '', ?int $eid = null, string $detail = ''): void {
    try { q("INSERT INTO audit_logs(user_id,action,entity,entity_id,detail,created_at) VALUES(?,?,?,?,?,?)", [$uid,$action,$entity,$eid,mb_substr($detail,0,500),now()]); } catch (Throwable) {}
}
function notify(?int $uid, string $type, string $title, string $body = '', string $link = '', ?string $dedupe = null): void {
    if (!$uid) return;
    try { q("INSERT INTO notifications(user_id,type,title,body,link,dedupe_key,created_at) VALUES(?,?,?,?,?,?,?)", [$uid,$type,$title,$body,$link,$dedupe,now()]); } catch (Throwable) {}
}

/* ---------- Domain rules (unit-tested) ---------- */
const STATUSES = ['todo'=>'To Do','in_progress'=>'In Progress','review'=>'Review','done'=>'Done'];
const PRIORITIES = ['low'=>'Low','medium'=>'Medium','high'=>'High','urgent'=>'Urgent'];
const WS_ROLES = ['owner','admin','manager','member','viewer'];
function valid_status(string $s): bool { return isset(STATUSES[$s]); }
function can_transition(string $from, string $to): bool {
    if (!valid_status($from) || !valid_status($to)) return false;
    if ($from === $to) return true;
    // Any forward/backward move allowed except done -> todo must reopen via in_progress (explicit reopen path)
    if ($from === 'done' && $to === 'todo') return false;
    return true;
}
function progress_percent(int $done, int $total): int { return $total <= 0 ? 0 : (int)round($done * 100 / $total); }
function minutes_label(int $m): string { $h = intdiv($m,60); $r = $m % 60; return $h ? "{$h}h {$r}m" : "{$r}m"; }
function is_overdue(?string $due, string $status, ?string $today = null): bool {
    return $due !== null && $due !== '' && $status !== 'done' && $due < ($today ?? today());
}
/** Would adding task -> dependsOn create a cycle? DFS over dependency edges. */
function would_create_cycle(int $taskId, int $dependsOnId, ?callable $edges = null): bool {
    if ($taskId === $dependsOnId) return true;
    $edges ??= fn(int $id): array => array_map(fn($r)=>(int)$r['depends_on_id'], all("SELECT depends_on_id FROM task_dependencies WHERE task_id=?",[$id]));
    $stack = [$dependsOnId]; $seen = [];
    while ($stack) {
        $cur = array_pop($stack);
        if ($cur === $taskId) return true;
        if (isset($seen[$cur])) continue; $seen[$cur] = true;
        foreach ($edges($cur) as $n) $stack[] = (int)$n;
    }
    return false;
}
function blocked_by_open_deps(int $taskId): array {
    return all("SELECT t.* FROM task_dependencies d JOIN tasks t ON t.id=d.depends_on_id WHERE d.task_id=? AND t.status<>'done'", [$taskId]);
}

/* ---------- Auth / session ---------- */
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>$https,'path'=>'/']);
    session_start();
    if (empty($_SESSION['created'])) $_SESSION['created'] = time();
    if (time() - $_SESSION['created'] > 8*3600) { session_unset(); session_destroy(); session_start(); $_SESSION['created']=time(); }
}
function csrf(): string { start_session(); return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="'.e(csrf()).'">'; }
function check_csrf(): void {
    start_session();
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (!is_string($t) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) { http_response_code(419); exit('CSRF token mismatch. Go back and retry.'); }
}
function current_user(): ?array {
    start_session();
    if (empty($_SESSION['uid'])) return null;
    $u = one("SELECT * FROM users WHERE id=? AND is_active=1", [(int)$_SESSION['uid']]);
    if (!$u) { unset($_SESSION['uid']); return null; }
    return $u;
}
function require_login(): array { $u = current_user(); if (!$u) { header('Location: ?r=login'); exit; } return $u; }
function flash(string $msg, string $type='ok'): void { start_session(); $_SESSION['flash'] = [$type,$msg]; }
function take_flash(): ?array { start_session(); $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
function redirect(string $r): void { header('Location: ?r=' . $r); exit; }

/* ---------- Workspaces / permissions (IDOR-safe) ---------- */
function user_workspaces(int $uid): array {
    return all("SELECT w.*,wm.role AS my_role FROM workspaces w JOIN workspace_members wm ON wm.workspace_id=w.id WHERE wm.user_id=? ORDER BY w.id", [$uid]);
}
function current_workspace(array $user): ?array {
    start_session();
    $list = user_workspaces((int)$user['id']);
    if (!$list) return null;
    $id = (int)($_SESSION['ws'] ?? $list[0]['id']);
    foreach ($list as $w) if ((int)$w['id'] === $id) return $w;
    return $list[0];
}
function ws_role(int $wsId, int $uid): ?string {
    $r = one("SELECT role FROM workspace_members WHERE workspace_id=? AND user_id=?", [$wsId,$uid]);
    return $r['role'] ?? null;
}
function project_for_user(int $projectId, array $user): ?array {
    $p = one("SELECT * FROM projects WHERE id=?", [$projectId]);
    if (!$p) return null;
    $uid = (int)$user['id'];
    $wr = ws_role((int)$p['workspace_id'], $uid);
    if ($wr === null && empty($user['is_admin'])) return null;
    $pm = one("SELECT role FROM project_members WHERE project_id=? AND user_id=?", [$projectId,$uid]);
    if ($p['visibility'] === 'private' && !$pm && !in_array($wr, ['owner','admin'], true) && empty($user['is_admin'])) return null;
    $p['my_ws_role'] = $wr; $p['my_project_role'] = $pm['role'] ?? null;
    $p['can_edit'] = !empty($user['is_admin']) || in_array($wr,['owner','admin','manager'],true)
        || in_array($p['my_project_role'],['manager','member'],true)
        || ($p['visibility'] !== 'private' && $wr === 'member');
    $p['can_manage'] = !empty($user['is_admin']) || in_array($wr,['owner','admin','manager'],true) || $p['my_project_role'] === 'manager';
    return $p;
}
function task_for_user(int $taskId, array $user): ?array {
    $t = one("SELECT t.*,p.workspace_id,p.name AS project_name,p.visibility FROM tasks t JOIN projects p ON p.id=t.project_id WHERE t.id=?", [$taskId]);
    if (!$t) return null;
    $p = project_for_user((int)$t['project_id'], $user);
    if (!$p) return null;
    $t['project'] = $p;
    return $t;
}
function visible_project_ids(array $user, int $wsId): array {
    $rows = all("SELECT id FROM projects WHERE workspace_id=?", [$wsId]);
    $ids = [];
    foreach ($rows as $r) if (project_for_user((int)$r['id'], $user)) $ids[] = (int)$r['id'];
    return $ids;
}
function create_project_board(int $projectId): void {
    $bid = insert("INSERT INTO boards(project_id,name) VALUES(?,?)", [$projectId,'Main board']);
    $i = 0;
    foreach (STATUSES as $k=>$label) q("INSERT INTO board_columns(board_id,name,status_key,sort_order) VALUES(?,?,?,?)", [$bid,$label,$k,$i++]);
}
function seed_demo(PDO $pdo): void {
    $n = (int)$pdo->query("SELECT COUNT(*) c FROM users")->fetch()['c'];
    if ($n > 0) return;
    $mk = function($name,$email,$pass,$admin=0) use ($pdo) {
        $s=$pdo->prepare("INSERT INTO users(name,email,pass_hash,is_admin,created_at) VALUES(?,?,?,?,?)");
        $s->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT),$admin,now()]); return (int)$pdo->lastInsertId();
    };
    $admin = $mk('Demo Admin','admin@demo.local','DemoAdmin123!',1);
    $mgr = $mk('Demo Manager','manager@demo.local','DemoManager123!');
    $mem = $mk('Demo Member','member@demo.local','DemoMember123!');
    $pdo->prepare("INSERT INTO workspaces(name,owner_id,created_at) VALUES(?,?,?)")->execute(['Demo Agency (sample data)',$admin,now()]);
    $ws = (int)$pdo->lastInsertId();
    foreach ([[$admin,'owner'],[$mgr,'manager'],[$mem,'member']] as [$u,$r])
        $pdo->prepare("INSERT INTO workspace_members(workspace_id,user_id,role) VALUES(?,?,?)")->execute([$ws,$u,$r]);
    $pdo->prepare("INSERT INTO projects(workspace_id,name,description,status,visibility,created_by,created_at,due_date) VALUES(?,?,?,?,?,?,?,?)")
        ->execute([$ws,'Website Redesign (sample)','Fictional sample project. Replace with your real work.','active','workspace',$mgr,now(),date('Y-m-d',strtotime('+21 days'))]);
    $pid = (int)$pdo->lastInsertId();
    foreach ([[$mgr,'manager'],[$mem,'member']] as [$u,$r])
        $pdo->prepare("INSERT INTO project_members(project_id,user_id,role) VALUES(?,?,?)")->execute([$pid,$u,$r]);
    // board
    $pdo->prepare("INSERT INTO boards(project_id,name) VALUES(?,?)")->execute([$pid,'Main board']);
    $bid=(int)$pdo->lastInsertId(); $i=0;
    foreach (STATUSES as $k=>$label) $pdo->prepare("INSERT INTO board_columns(board_id,name,status_key,sort_order) VALUES(?,?,?,?)")->execute([$bid,$label,$k,$i++]);
    $pdo->prepare("INSERT INTO milestones(project_id,title,due_date,status,created_at) VALUES(?,?,?,?,?)")
        ->execute([$pid,'Design sign-off (sample)',date('Y-m-d',strtotime('+7 days')),'open',now()]);
    $mid=(int)$pdo->lastInsertId();
    $tasks=[
        ['Homepage wireframe','todo','high',$mem,date('Y-m-d',strtotime('-2 days')),240],
        ['Build landing page','in_progress','urgent',$mem,date('Y-m-d',strtotime('+3 days')),480],
        ['Review copy deck','review','medium',$mgr,date('Y-m-d',strtotime('+1 day')),120],
        ['Kickoff meeting notes','done','low',$mgr,date('Y-m-d',strtotime('-5 days')),60],
    ];
    $ids=[];
    foreach($tasks as $t){
        $pdo->prepare("INSERT INTO tasks(project_id,milestone_id,title,status,priority,assignee_id,reporter_id,due_date,estimate_minutes,created_at,updated_at,completed_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)")
          ->execute([$pid,$mid,$t[0],$t[1],$t[2],$t[3],$mgr,$t[4],$t[5],now(),now(),$t[1]==='done'?now():null]);
        $ids[]=(int)$pdo->lastInsertId();
    }
    $pdo->prepare("INSERT INTO task_dependencies(task_id,depends_on_id) VALUES(?,?)")->execute([$ids[1],$ids[0]]);
    $pdo->prepare("INSERT INTO comments(task_id,user_id,body,created_at) VALUES(?,?,?,?)")->execute([$ids[1],$mgr,'Sample comment: waiting on wireframe approval.',now()]);
    $pdo->prepare("INSERT INTO time_entries(task_id,user_id,minutes,note,entry_date,created_at) VALUES(?,?,?,?,?,?)")->execute([$ids[1],$mem,90,'Sample time entry',today(),now()]);
    $pdo->prepare("INSERT INTO notifications(user_id,type,title,body,link,created_at) VALUES(?,?,?,?,?,?)")->execute([$mem,'assigned','You were assigned a task (sample)','Build landing page','?r=task&id='.$ids[1],now()]);
}
