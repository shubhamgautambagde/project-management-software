<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/lib.php';
start_session();
$cfg = config();
$r = preg_replace('/[^a-z_]/','', $_GET['r'] ?? 'home');
$user = current_user();
$ws = $user ? current_workspace($user) : null;

function layout(string $title, string $body, ?array $user, ?array $ws, string $desc=''): void {
    $cfg = config(); $f = take_flash();
    $unread = $user ? (int)(one("SELECT COUNT(*) c FROM notifications WHERE user_id=? AND is_read=0",[(int)$user['id']])['c'] ?? 0) : 0;
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>'.e($title).' · '.e($cfg['app_name']).'</title>';
    if ($desc) echo '<meta name="description" content="'.e($desc).'">';
    if ($user) echo '<meta name="robots" content="noindex">';
    echo '<link rel="stylesheet" href="assets/app.css"></head><body>';
    echo '<header class="top"><a class="brand" href="?r=home">'.e($cfg['app_name']).'</a><nav>';
    if ($user) {
        echo '<a href="?r=dashboard">Dashboard</a><a href="?r=projects">Projects</a><a href="?r=tasks">Tasks</a><a href="?r=reports">Reports</a><a href="?r=members">Members</a>';
        echo '<a href="?r=notifications">Notifications'.($unread?" ($unread)":'').'</a>';
        if (!empty($user['is_admin'])) echo '<a href="?r=admin">Admin</a>';
        echo '<a href="?r=profile">'.e($user['name']).'</a>';
        echo '<form method="post" action="?r=logout" class="inline">'.csrf_field().'<button class="linkbtn">Logout</button></form>';
    } else {
        echo '<a href="?r=pricing">Pricing</a><a href="?r=faq">FAQ</a><a href="?r=login">Login</a><a class="btn small" href="?r=register">Start free</a>';
    }
    echo '</nav></header><main class="wrap">';
    if (!empty($cfg['demo'])) echo '<div class="banner">Demo mode (SQLite, sample data). Production uses MySQL — see README. Email/SMS notifications &amp; payments are <strong>not connected</strong>; in-app notifications only.</div>';
    if ($ws && $user) echo '<p class="muted">Workspace: <strong>'.e($ws['name']).'</strong> · your role: '.e($ws['my_role']).'</p>';
    if ($f) echo '<div class="flash '.e($f[0]).'">'.e($f[1]).'</div>';
    echo $body;
    echo '</main><footer class="foot"><a href="?r=privacy">Privacy</a> · <a href="?r=terms">Terms</a> · <a href="?r=faq">Help</a> · '.e($cfg['app_name']).'</footer>';
    echo '<script>window.CSRF='.json_encode(csrf()).';</script><script src="assets/app.js" defer></script></body></html>';
}
function field(string $label, string $html): string { return '<label class="fld"><span>'.e($label).'</span>'.$html.'</label>'; }
function sel(string $name, array $opts, $cur, bool $required=false): string {
    $h='<select name="'.e($name).'"'.($required?' required':'').'>';
    foreach($opts as $k=>$v) $h.='<option value="'.e($k).'"'.((string)$k===(string)$cur?' selected':'').'>'.e($v).'</option>';
    return $h.'</select>';
}
function pagination(int $page,int $total,int $per,string $base): string {
    $pages=max(1,(int)ceil($total/$per)); if($pages<2) return '';
    $h='<nav class="pages">';
    for($i=1;$i<=$pages;$i++) $h.='<a class="'.($i===$page?'cur':'').'" href="'.e($base.'&page='.$i).'">'.$i.'</a>';
    return $h.'</nav>';
}
function require_ws(array $user): array { $w=current_workspace($user); if(!$w){ flash('No workspace yet.','err'); redirect('dashboard'); } return $w; }

/* ---------------- Public pages ---------------- */
if ($r==='home' && !$user) {
    $b='<section class="hero"><h1>Plan projects. Assign tasks. Ship on time.</h1><p>Kanban boards, milestones, dependencies, time tracking and workload reports for agencies and distributed teams.</p><p><a class="btn" href="?r=register">Create free workspace</a> <a class="btn ghost" href="?r=pricing">See pricing</a></p></section>'
      .'<section class="grid3">'
      .'<div class="card"><h3>Projects &amp; boards</h3><p>Private or workspace-visible projects with drag-and-drop Kanban and a keyboard-friendly move control.</p></div>'
      .'<div class="card"><h3>Tasks &amp; dependencies</h3><p>Subtasks, priorities, due dates, circular-dependency protection and overdue alerts.</p></div>'
      .'<div class="card"><h3>Time &amp; workload</h3><p>Log time per task and see who is overloaded before deadlines slip.</p></div></section>';
    layout('Project management for teams',$b,null,null,'Kanban project management with milestones, dependencies, time tracking and workload reporting.');
    exit;
}
if ($r==='pricing') {
    $plans=[['Starter','₹0','per month · up to 5 members · 3 projects (sample limits)'],['Team','₹999','per month · unlimited projects (sample price)'],['Business','₹2,499','per month · priority support (sample price)']];
    $b='<h1>Pricing</h1><p class="muted">Sample pricing for demonstration — owner must set real prices. Payment gateway is <strong>not connected</strong>; no checkout is performed.</p><div class="grid3">';
    foreach($plans as $p) $b.='<div class="card"><h3>'.e($p[0]).'</h3><p class="price">'.e($p[1]).'</p><p>'.e($p[2]).'</p><a class="btn" href="?r=register">Start</a></div>';
    layout('Pricing',$b.'</div>',$user,$ws); exit;
}
if ($r==='faq') { layout('FAQ','<h1>FAQ &amp; help</h1><div class="card"><h3>How do I invite teammates?</h3><p>They register first, then a workspace owner/admin/manager adds them by email under Members.</p><h3>Are email notifications sent?</h3><p>No — email/SMS are not connected in this build. Assignees get in-app notifications.</p><h3>Private projects?</h3><p>Private projects are visible only to project members (and workspace owner/admin).</p></div>',$user,$ws); exit; }
if ($r==='privacy'||$r==='terms') { layout(ucfirst($r),'<h1>'.ucfirst($r).'</h1><div class="card"><p><strong>Placeholder for owner/legal review.</strong> Replace with your reviewed '.e($r).' policy before going live. No legal compliance is claimed.</p></div>',$user,$ws); exit; }

/* ---------------- Auth ---------------- */
if ($r==='register') {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        check_csrf();
        $name=trim($_POST['name']??''); $email=strtolower(trim($_POST['email']??'')); $pass=$_POST['password']??''; $wsname=trim($_POST['workspace']??'');
        if (mb_strlen($name)<2||!filter_var($email,FILTER_VALIDATE_EMAIL)||mb_strlen($pass)<10) { flash('Enter a name, valid email and a password of 10+ characters.','err'); redirect('register'); }
        if (one("SELECT id FROM users WHERE email=?",[$email])) { flash('That email is already registered. Login instead.','err'); redirect('register'); }
        db()->beginTransaction();
        try {
            $uid=insert("INSERT INTO users(name,email,pass_hash,created_at) VALUES(?,?,?,?)",[$name,$email,password_hash($pass,PASSWORD_DEFAULT),now()]);
            $wid=insert("INSERT INTO workspaces(name,owner_id,created_at) VALUES(?,?,?)",[$wsname?:($name."'s workspace"),$uid,now()]);
            q("INSERT INTO workspace_members(workspace_id,user_id,role) VALUES(?,?,'owner')",[$wid,$uid]);
            db()->commit();
        } catch(Throwable $ex){ db()->rollBack(); flash('Registration failed. Try again.','err'); redirect('register'); }
        session_regenerate_id(true); $_SESSION['uid']=$uid; $_SESSION['ws']=$wid; audit($uid,'register','user',$uid);
        flash('Welcome! Your workspace is ready.'); redirect('dashboard');
    }
    $b='<h1>Create account</h1><form method="post" class="card form">'.csrf_field()
      .field('Your name','<input name="name" required autocomplete="name">')
      .field('Email','<input type="email" name="email" required autocomplete="email">')
      .field('Password (10+ characters)','<input type="password" name="password" required minlength="10" autocomplete="new-password">')
      .field('Workspace name','<input name="workspace" placeholder="e.g. Acme Agency">')
      .'<button class="btn">Create workspace</button></form>';
    layout('Register',$b,null,null); exit;
}
if ($r==='login') {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        check_csrf();
        $email=strtolower(trim($_POST['email']??'')); $pass=$_POST['password']??'';
        start_session(); $tries=$_SESSION['login_tries']??[]; $tries=array_filter($tries,fn($t)=>$t>time()-900);
        if (count($tries)>=10) { flash('Too many attempts. Wait 15 minutes.','err'); redirect('login'); }
        $u=one("SELECT * FROM users WHERE email=?",[$email]);
        if (!$u||empty($u['is_active'])||!password_verify($pass,$u['pass_hash'])) {
            $tries[]=time(); $_SESSION['login_tries']=$tries; audit($u['id']??null,'login_failed','user',$u['id']??null);
            flash('Invalid email or password.','err'); redirect('login');
        }
        unset($_SESSION['login_tries']); session_regenerate_id(true); $_SESSION['uid']=(int)$u['id'];
        $w=user_workspaces((int)$u['id']); if($w) $_SESSION['ws']=(int)$w[0]['id'];
        audit((int)$u['id'],'login','user',(int)$u['id']); redirect('dashboard');
    }
    $demo = !empty($cfg['demo']) ? '<div class="card"><strong>Sample demo accounts</strong><br>admin@demo.local / DemoAdmin123!<br>manager@demo.local / DemoManager123!<br>member@demo.local / DemoMember123!</div>' : '';
    $b='<h1>Login</h1><form method="post" class="card form">'.csrf_field()
      .field('Email','<input type="email" name="email" required autocomplete="email">')
      .field('Password','<input type="password" name="password" required autocomplete="current-password">')
      .'<button class="btn">Login</button> <a href="?r=forgot">Forgot password?</a></form>'.$demo;
    layout('Login',$b,null,null); exit;
}
if ($r==='logout' && $_SERVER['REQUEST_METHOD']==='POST') { check_csrf(); audit($user['id']??null,'logout'); session_unset(); session_destroy(); header('Location: ?r=login'); exit; }
if ($r==='forgot') {
    $msg='';
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        check_csrf(); $email=strtolower(trim($_POST['email']??'')); $u=one("SELECT * FROM users WHERE email=?",[$email]);
        if ($u) { $tok=bin2hex(random_bytes(32));
            q("INSERT INTO password_resets(user_id,token_hash,expires_at,created_at) VALUES(?,?,?,?)",[(int)$u['id'],hash('sha256',$tok),date('Y-m-d H:i:s',time()+3600),now()]);
            // Email is NOT connected: never claim it was sent. In demo mode only, show link so flow is testable.
            $msg = !empty($cfg['demo']) ? 'Email is not connected. Demo reset link (shown only in demo mode): <a href="?r=reset&token='.e($tok).'">reset password</a>' : 'If that email exists, a reset token was created. Email delivery is not connected — contact your admin to enable it.';
        } else $msg='If that email exists, a reset token was created. Email delivery is not connected.';
    }
    layout('Forgot password','<h1>Forgot password</h1>'.($msg?'<div class="flash ok">'.$msg.'</div>':'').'<form method="post" class="card form">'.csrf_field().field('Email','<input type="email" name="email" required>').'<button class="btn">Request reset</button></form>',null,null); exit;
}
if ($r==='reset') {
    $tok=$_GET['token']??($_POST['token']??'');
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        check_csrf(); $pass=$_POST['password']??'';
        $row=one("SELECT * FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>?",[hash('sha256',(string)$tok),now()]);
        if (!$row||mb_strlen($pass)<10){ flash('Invalid/expired token or password under 10 characters.','err'); redirect('forgot'); }
        q("UPDATE users SET pass_hash=? WHERE id=?",[password_hash($pass,PASSWORD_DEFAULT),(int)$row['user_id']]);
        q("UPDATE password_resets SET used_at=? WHERE id=?",[now(),(int)$row['id']]);
        flash('Password updated. Login now.'); redirect('login');
    }
    layout('Reset password','<h1>Reset password</h1><form method="post" class="card form">'.csrf_field().'<input type="hidden" name="token" value="'.e($tok).'">'.field('New password (10+)','<input type="password" name="password" required minlength="10">').'<button class="btn">Set password</button></form>',null,null); exit;
}

/* ---------------- Everything below needs login ---------------- */
$user = require_login();
$ws = require_ws($user);
$uid = (int)$user['id']; $wsId = (int)$ws['id'];

if ($r==='home') redirect('dashboard');

if ($r==='dashboard') {
    $ids = visible_project_ids($user,$wsId); $in = $ids ? implode(',',array_map('intval',$ids)) : '0';
    $stats = one("SELECT COUNT(*) total, SUM(CASE WHEN status='done' THEN 1 ELSE 0 END) done, SUM(CASE WHEN status<>'done' AND due_date IS NOT NULL AND due_date<? THEN 1 ELSE 0 END) overdue FROM tasks WHERE project_id IN ($in)",[today()]);
    $mine = all("SELECT t.*,p.name pname FROM tasks t JOIN projects p ON p.id=t.project_id WHERE t.project_id IN ($in) AND t.assignee_id=? AND t.status<>'done' ORDER BY t.due_date IS NULL,t.due_date LIMIT 10",[$uid]);
    $over = all("SELECT t.*,p.name pname,u.name aname FROM tasks t JOIN projects p ON p.id=t.project_id LEFT JOIN users u ON u.id=t.assignee_id WHERE t.project_id IN ($in) AND t.status<>'done' AND t.due_date<? ORDER BY t.due_date LIMIT 10",[today()]);
    $b='<h1>Dashboard</h1><div class="grid3">'
      .'<div class="card stat"><span>'.count($ids).'</span>Projects</div>'
      .'<div class="card stat"><span>'.(int)($stats['total']??0).'</span>Tasks ('.progress_percent((int)($stats['done']??0),(int)($stats['total']??0)).'% done)</div>'
      .'<div class="card stat danger"><span>'.(int)($stats['overdue']??0).'</span>Overdue tasks</div></div>'
      .'<p><a class="btn" href="?r=project_new">+ New project</a> <a class="btn ghost" href="?r=task_new">+ New task</a></p>'
      .'<h2>My open tasks</h2>'.task_table($mine,true)
      .'<h2>Overdue (review dependencies)</h2>'.task_table($over,true);
    layout('Dashboard',$b,$user,$ws); exit;
}
function task_table(array $rows, bool $showProject=false): string {
    if (!$rows) return '<p class="muted">Nothing here yet.</p>';
    $h='<div class="tablewrap"><table><tr><th>Task</th>'.($showProject?'<th>Project</th>':'').'<th>Status</th><th>Priority</th><th>Due</th><th>Assignee</th></tr>';
    foreach($rows as $t){
        $od=is_overdue($t['due_date']??null,$t['status']);
        $h.='<tr><td><a href="?r=task&id='.(int)$t['id'].'">'.e($t['title']).'</a></td>'
          .($showProject?'<td>'.e($t['pname']??'').'</td>':'')
          .'<td><span class="pill st-'.e($t['status']).'">'.e(STATUSES[$t['status']]??$t['status']).'</span></td>'
          .'<td>'.e(PRIORITIES[$t['priority']]??$t['priority']).'</td>'
          .'<td class="'.($od?'overdue':'').'">'.e($t['due_date']??'—').($od?' (overdue)':'').'</td>'
          .'<td>'.e($t['aname']??'—').'</td></tr>';
    }
    return $h.'</table></div>';
}

/* ---------------- Projects ---------------- */
if ($r==='projects') {
    $q=trim($_GET['q']??''); $status=$_GET['status']??''; $page=max(1,(int)($_GET['page']??1)); $per=10;
    $ids=visible_project_ids($user,$wsId); $in=$ids?implode(',',array_map('intval',$ids)):'0';
    $where="p.id IN ($in)"; $args=[];
    if($q!==''){$where.=" AND p.name LIKE ?";$args[]='%'.$q.'%';}
    if(in_array($status,['active','on_hold','completed','archived'],true)){$where.=" AND p.status=?";$args[]=$status;}
    $total=(int)one("SELECT COUNT(*) c FROM projects p WHERE $where",$args)['c'];
    $rows=all("SELECT p.*,(SELECT COUNT(*) FROM tasks t WHERE t.project_id=p.id) tc,(SELECT COUNT(*) FROM tasks t WHERE t.project_id=p.id AND t.status='done') dc FROM projects p WHERE $where ORDER BY p.created_at DESC LIMIT $per OFFSET ".(($page-1)*$per),$args);
    $b='<h1>Projects</h1><p><a class="btn" href="?r=project_new">+ New project</a></p>'
      .'<form method="get" class="filters"><input type="hidden" name="r" value="projects"><input name="q" placeholder="Search projects" value="'.e($q).'">'
      .sel('status',[''=>'All statuses','active'=>'Active','on_hold'=>'On hold','completed'=>'Completed','archived'=>'Archived'],$status)
      .'<button class="btn ghost">Filter</button></form>';
    if(!$rows) $b.='<p class="muted">No projects match.</p>';
    $b.='<div class="grid3">';
    foreach($rows as $p){ $pct=progress_percent((int)$p['dc'],(int)$p['tc']);
        $b.='<div class="card"><h3><a href="?r=project&id='.(int)$p['id'].'">'.e($p['name']).'</a></h3><p class="muted">'.e($p['status']).' · '.e($p['visibility']).' · due '.e($p['due_date']??'—').'</p><div class="bar"><i style="width:'.$pct.'%"></i></div><p>'.$pct.'% · '.(int)$p['dc'].'/'.(int)$p['tc'].' tasks done</p></div>'; }
    $b.='</div>'.pagination($page,$total,$per,'?r=projects&q='.urlencode($q).'&status='.urlencode($status));
    layout('Projects',$b,$user,$ws); exit;
}
if ($r==='project_new'||$r==='project_edit') {
    $p=null;
    if($r==='project_edit'){ $p=project_for_user((int)($_GET['id']??0),$user); if(!$p||!$p['can_manage']){http_response_code(403);layout('Forbidden','<h1>403</h1><p>You cannot edit this project.</p>',$user,$ws);exit;} }
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_csrf(); $name=trim($_POST['name']??'');
        if(mb_strlen($name)<2){flash('Project name required.','err');redirect($r.($p?'&id='.$p['id']:''));}
        $status=in_array($_POST['status']??'',['active','on_hold','completed','archived'],true)?$_POST['status']:'active';
        $vis=($_POST['visibility']??'')==='private'?'private':'workspace';
        $due=$_POST['due_date']?:null; if($due&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',$due))$due=null;
        if($p){ q("UPDATE projects SET name=?,description=?,status=?,visibility=?,due_date=? WHERE id=?",[$name,trim($_POST['description']??''),$status,$vis,$due,(int)$p['id']]); audit($uid,'project_update','project',(int)$p['id']); flash('Project updated.'); redirect('project&id='.$p['id']); }
        db()->beginTransaction();
        $pid=insert("INSERT INTO projects(workspace_id,name,description,status,visibility,due_date,created_by,created_at) VALUES(?,?,?,?,?,?,?,?)",[$wsId,$name,trim($_POST['description']??''),$status,$vis,$due,$uid,now()]);
        q("INSERT INTO project_members(project_id,user_id,role) VALUES(?,?,'manager')",[$pid,$uid]);
        create_project_board($pid); db()->commit();
        audit($uid,'project_create','project',$pid); flash('Project created.'); redirect('project&id='.$pid);
    }
    $b='<h1>'.($p?'Edit':'New').' project</h1><form method="post" class="card form">'.csrf_field()
      .field('Name','<input name="name" required value="'.e($p['name']??'').'">')
      .field('Description','<textarea name="description" rows="4">'.e($p['description']??'').'</textarea>')
      .field('Status',sel('status',['active'=>'Active','on_hold'=>'On hold','completed'=>'Completed','archived'=>'Archived'],$p['status']??'active'))
      .field('Visibility',sel('visibility',['workspace'=>'Workspace members','private'=>'Private (project members only)'],$p['visibility']??'workspace'))
      .field('Due date','<input type="date" name="due_date" value="'.e($p['due_date']??'').'">')
      .'<button class="btn">Save project</button></form>';
    layout($p?'Edit project':'New project',$b,$user,$ws); exit;
}
if ($r==='project_delete'&&$_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf(); $p=project_for_user((int)($_POST['id']??0),$user);
    if(!$p||!$p['can_manage']){http_response_code(403);exit('Forbidden');}
    q("DELETE FROM task_dependencies WHERE task_id IN (SELECT id FROM tasks WHERE project_id=?) OR depends_on_id IN (SELECT id FROM tasks WHERE project_id=?)",[(int)$p['id'],(int)$p['id']]);
    foreach(['comments','attachments','time_entries'] as $t) q("DELETE FROM $t WHERE task_id IN (SELECT id FROM tasks WHERE project_id=?)",[(int)$p['id']]);
    q("DELETE FROM tasks WHERE project_id=?",[(int)$p['id']]);
    q("DELETE FROM milestones WHERE project_id=?",[(int)$p['id']]);
    q("DELETE FROM board_columns WHERE board_id IN (SELECT id FROM boards WHERE project_id=?)",[(int)$p['id']]);
    q("DELETE FROM boards WHERE project_id=?",[(int)$p['id']]);
    q("DELETE FROM project_members WHERE project_id=?",[(int)$p['id']]);
    q("DELETE FROM projects WHERE id=?",[(int)$p['id']]);
    audit($uid,'project_delete','project',(int)$p['id']); flash('Project deleted.'); redirect('projects');
}
if ($r==='project') {
    $p=project_for_user((int)($_GET['id']??0),$user);
    if(!$p){http_response_code(404);layout('Not found','<h1>404</h1><p>Project not found or you have no access (private boards are restricted).</p>',$user,$ws);exit;}
    $view=$_GET['view']??'board';
    $tasks=all("SELECT t.*,u.name aname FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.project_id=? ORDER BY t.sort_order,t.id",[(int)$p['id']]);
    $miles=all("SELECT * FROM milestones WHERE project_id=? ORDER BY due_date IS NULL,due_date",[(int)$p['id']]);
    $pmembers=all("SELECT pm.role,u.id,u.name,u.email FROM project_members pm JOIN users u ON u.id=pm.user_id WHERE pm.project_id=? ORDER BY u.name",[(int)$p['id']]);
    $done=count(array_filter($tasks,fn($t)=>$t['status']==='done'));
    $b='<h1>'.e($p['name']).'</h1><p class="muted">'.e($p['description']).'</p><p>'.e($p['status']).' · '.e($p['visibility']).' · '.progress_percent($done,count($tasks)).'% complete</p>'
      .'<p><a class="btn" href="?r=task_new&project_id='.(int)$p['id'].'">+ Task</a> <a class="btn ghost" href="?r=project&id='.(int)$p['id'].'&view=board">Board</a> <a class="btn ghost" href="?r=project&id='.(int)$p['id'].'&view=list">List</a> <a class="btn ghost" href="?r=milestones&project_id='.(int)$p['id'].'">Milestones</a> <a class="btn ghost" href="?r=export_tasks&project_id='.(int)$p['id'].'">Export CSV</a>';
    if($p['can_manage']) $b.=' <a class="btn ghost" href="?r=project_edit&id='.(int)$p['id'].'">Edit</a></p><form method="post" action="?r=project_delete" onsubmit="return confirm(\'Delete this project and all its tasks?\')">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$p['id'].'"><button class="btn danger">Delete project</button></form>';
    else $b.='</p>';
    if($view==='list'){ $b.=task_table($tasks); }
    else {
        $b.='<div class="board" id="board">';
        foreach(STATUSES as $key=>$label){
            $b.='<section class="col" data-status="'.e($key).'"><h3>'.e($label).'</h3><div class="cards">';
            foreach($tasks as $t) if($t['status']===$key){
                $od=is_overdue($t['due_date'],$t['status']);
                $b.='<article class="tcard" draggable="'.($p['can_edit']?'true':'false').'" data-id="'.(int)$t['id'].'" data-version="'.(int)$t['version'].'">'
                  .'<a href="?r=task&id='.(int)$t['id'].'">'.e($t['title']).'</a>'
                  .'<div class="muted">'.e(PRIORITIES[$t['priority']]).' · '.e($t['aname']??'Unassigned').' · <span class="'.($od?'overdue':'').'">'.e($t['due_date']??'no due date').'</span></div>';
                if($p['can_edit']) $b.='<form method="post" action="?r=task_move" class="moveform">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$t['id'].'"><label>Move '.sel('status',STATUSES,$t['status']).'</label><button>Move</button></form>';
                $b.='</article>';
            }
            $b.='</div></section>';
        }
        $b.='</div><p class="muted">Drag cards between columns, or use the Move control (keyboard accessible).</p>';
    }
    $b.='<h2>Milestones</h2>';
    if(!$miles)$b.='<p class="muted">No milestones yet.</p>';
    foreach($miles as $m) $b.='<div class="card">'.e($m['title']).' — '.e($m['status']).' · due '.e($m['due_date']??'—').'</div>';
    $b.='<h2>Project members</h2>';
    foreach($pmembers as $m) $b.='<div class="card">'.e($m['name']).' ('.e($m['email']).') — '.e($m['role']).'</div>';
    if($p['can_manage']){
        $wsm=all("SELECT u.id,u.name,u.email FROM workspace_members wm JOIN users u ON u.id=wm.user_id WHERE wm.workspace_id=? ORDER BY u.name",[$wsId]);
        $opts=[]; foreach($wsm as $m)$opts[$m['id']]=$m['name'].' ('.$m['email'].')';
        $b.='<form method="post" action="?r=project_member_add" class="card form">'.csrf_field().'<input type="hidden" name="project_id" value="'.(int)$p['id'].'"><h3>Add project member</h3>'
          .field('Workspace member',sel('user_id',$opts,'')).field('Role',sel('role',['manager'=>'Manager','member'=>'Member','viewer'=>'Viewer'],'member'))
          .'<button class="btn">Add member</button></form>';
    }
    layout($p['name'],$b,$user,$ws); exit;
}
if ($r==='project_member_add'&&$_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf(); $p=project_for_user((int)($_POST['project_id']??0),$user);
    if(!$p||!$p['can_manage']){http_response_code(403);exit('Forbidden');}
    $target=(int)($_POST['user_id']??0);
    if(!ws_role($wsId,$target)){flash('That user is not in this workspace.','err');redirect('project&id='.$p['id']);}
    $role=in_array($_POST['role']??'',['manager','member','viewer'],true)?$_POST['role']:'member';
    // portable upsert
    if(one("SELECT 1 x FROM project_members WHERE project_id=? AND user_id=?",[(int)$p['id'],$target]))
        q("UPDATE project_members SET role=? WHERE project_id=? AND user_id=?",[$role,(int)$p['id'],$target]);
    else q("INSERT INTO project_members(project_id,user_id,role) VALUES(?,?,?)",[(int)$p['id'],$target,$role]);
    notify($target,'project','Added to project',$p['name'],'?r=project&id='.$p['id']);
    flash('Member added.'); redirect('project&id='.$p['id']);
}

/* ---------------- Tasks ---------------- */
function assignee_options(array $user,int $wsId): array {
    $opts=[''=>'Unassigned'];
    foreach(all("SELECT u.id,u.name FROM workspace_members wm JOIN users u ON u.id=wm.user_id WHERE wm.workspace_id=? AND u.is_active=1 ORDER BY u.name",[$wsId]) as $m) $opts[$m['id']]=$m['name'];
    return $opts;
}
function move_task(array $user,int $taskId,string $status,?int $version=null): array {
    $t=task_for_user($taskId,$user);
    if(!$t) return [404,'Task not found or no access.'];
    if(empty($t['project']['can_edit'])) return [403,'You cannot edit this task.'];
    if(!can_transition($t['status'],$status)) return [422,'Invalid status transition. Reopen a done task via In Progress.'];
    if($version!==null && $version!==(int)$t['version']) return [409,'This task was changed by someone else. Refresh and retry.'];
    // optimistic lock: version check in WHERE keeps concurrent reorder consistent
    $s=q("UPDATE tasks SET status=?,version=version+1,updated_at=?,completed_at=? WHERE id=? AND version=?",
        [$status,now(),$status==='done'?now():null,$taskId,(int)$t['version']]);
    if($s->rowCount()===0) return [409,'Concurrent update conflict. Refresh and retry.'];
    audit((int)$user['id'],'task_move','task',$taskId,$t['status'].' -> '.$status);
    if($t['assignee_id'] && (int)$t['assignee_id']!==(int)$user['id'])
        notify((int)$t['assignee_id'],'status','Task status changed',$t['title'].' → '.STATUSES[$status],'?r=task&id='.$taskId);
    return [200,'Moved to '.STATUSES[$status].'.'];
}
if ($r==='task_move'&&$_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf(); [$code,$msg]=move_task($user,(int)($_POST['id']??0),(string)($_POST['status']??''));
    flash($msg,$code===200?'ok':'err');
    $t=one("SELECT project_id FROM tasks WHERE id=?",[(int)($_POST['id']??0)]);
    redirect($t?'project&id='.(int)$t['project_id']:'tasks');
}
if ($r==='api_task_move'&&$_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf();
    $in=json_decode(file_get_contents('php://input')?:'{}',true)?:[];
    [$code,$msg]=move_task($user,(int)($in['id']??0),(string)($in['status']??''),isset($in['version'])?(int)$in['version']:null);
    http_response_code($code); header('Content-Type: application/json');
    echo json_encode($code===200?['ok'=>true,'message'=>$msg]:['ok'=>false,'error'=>['code'=>$code,'message'=>$msg]]); exit;
}
if ($r==='tasks'||$r==='export_tasks') {
    $ids=visible_project_ids($user,$wsId); $in=$ids?implode(',',array_map('intval',$ids)):'0';
    $qtxt=trim($_GET['q']??''); $status=$_GET['status']??''; $prio=$_GET['priority']??''; $assignee=$_GET['assignee']??''; $overdue=($_GET['overdue']??'')==='1';
    $pid=(int)($_GET['project_id']??0);
    $where="t.project_id IN ($in)"; $args=[];
    if($pid){ if(!project_for_user($pid,$user)){http_response_code(403);exit('Forbidden');} $where.=" AND t.project_id=?"; $args[]=$pid; }
    if($qtxt!==''){$where.=" AND t.title LIKE ?";$args[]='%'.$qtxt.'%';}
    if(valid_status($status)){$where.=" AND t.status=?";$args[]=$status;}
    if(isset(PRIORITIES[$prio])){$where.=" AND t.priority=?";$args[]=$prio;}
    if($assignee!==''){$where.=" AND t.assignee_id=?";$args[]=(int)$assignee;}
    if($overdue){$where.=" AND t.status<>'done' AND t.due_date<?";$args[]=today();}
    $sort=in_array($_GET['sort']??'',['due_date','priority','created_at'],true)?$_GET['sort']:'due_date';
    if($r==='export_tasks'){
        $rows=all("SELECT t.id,t.title,p.name project,t.status,t.priority,u.name assignee,t.due_date,t.estimate_minutes FROM tasks t JOIN projects p ON p.id=t.project_id LEFT JOIN users u ON u.id=t.assignee_id WHERE $where ORDER BY t.$sort IS NULL,t.$sort LIMIT 5000",$args);
        header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="tasks.csv"');
        $out=fopen('php://output','w'); fputcsv($out,['id','title','project','status','priority','assignee','due_date','estimate_minutes']);
        foreach($rows as $row) fputcsv($out,$row);
        fclose($out); exit;
    }
    $page=max(1,(int)($_GET['page']??1)); $per=15;
    $total=(int)one("SELECT COUNT(*) c FROM tasks t WHERE $where",$args)['c'];
    $rows=all("SELECT t.*,p.name pname,u.name aname FROM tasks t JOIN projects p ON p.id=t.project_id LEFT JOIN users u ON u.id=t.assignee_id WHERE $where ORDER BY t.$sort IS NULL,t.$sort,t.id LIMIT $per OFFSET ".(($page-1)*$per),$args);
    $b='<h1>Tasks</h1><p><a class="btn" href="?r=task_new">+ New task</a> <a class="btn ghost" href="?r=export_tasks">Export CSV</a></p>'
      .'<form method="get" class="filters"><input type="hidden" name="r" value="tasks"><input name="q" placeholder="Search tasks" value="'.e($qtxt).'">'
      .sel('status',[''=>'All statuses']+STATUSES,$status).sel('priority',[''=>'All priorities']+PRIORITIES,$prio)
      .sel('assignee',assignee_options($user,$wsId),$assignee)
      .sel('sort',['due_date'=>'Sort: due date','priority'=>'Sort: priority','created_at'=>'Sort: created'],$sort)
      .'<label><input type="checkbox" name="overdue" value="1"'.($overdue?' checked':'').'> Overdue only</label>'
      .'<button class="btn ghost">Filter</button></form>'
      .task_table($rows,true)
      .pagination($page,$total,$per,'?r=tasks&q='.urlencode($qtxt).'&status='.urlencode($status).'&priority='.urlencode($prio));
    layout('Tasks',$b,$user,$ws); exit;
}
if ($r==='task_new'||$r==='task_edit') {
    $t=null;
    if($r==='task_edit'){ $t=task_for_user((int)($_GET['id']??0),$user); if(!$t||empty($t['project']['can_edit'])){http_response_code(403);layout('Forbidden','<h1>403</h1><p>You cannot edit this task.</p>',$user,$ws);exit;} }
    $ids=visible_project_ids($user,$wsId);
    $popts=[]; foreach(all("SELECT id,name FROM projects WHERE workspace_id=? ORDER BY name",[$wsId]) as $p) if(in_array((int)$p['id'],$ids,true)) $popts[$p['id']]=$p['name'];
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_csrf();
        $pid=(int)($_POST['project_id']??($t['project_id']??0));
        $proj=project_for_user($pid,$user);
        if(!$proj||!$proj['can_edit']){flash('Choose a project you can edit.','err');redirect('task_new');}
        $title=trim($_POST['title']??''); if(mb_strlen($title)<2){flash('Task title required.','err');redirect('task_new');}
        $status=valid_status($_POST['status']??'')?$_POST['status']:'todo';
        if($t&&!can_transition($t['status'],$status)){flash('Invalid status transition.','err');redirect('task_edit&id='.$t['id']);}
        $prio=isset(PRIORITIES[$_POST['priority']??''])?$_POST['priority']:'medium';
        $assignee=($_POST['assignee_id']??'')!==''?(int)$_POST['assignee_id']:null;
        if($assignee&&!ws_role($wsId,$assignee)) $assignee=null;
        $due=$_POST['due_date']?:null; if($due&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',$due))$due=null;
        $est=max(0,(int)($_POST['estimate_minutes']??0));
        $parent=($_POST['parent_id']??'')!==''?(int)$_POST['parent_id']:null;
        if($parent){ $pt=one("SELECT id FROM tasks WHERE id=? AND project_id=?",[$parent,$pid]); if(!$pt||($t&&$parent===(int)$t['id']))$parent=null; }
        $mile=($_POST['milestone_id']??'')!==''?(int)$_POST['milestone_id']:null;
        if($mile&&!one("SELECT id FROM milestones WHERE id=? AND project_id=?",[$mile,$pid]))$mile=null;
        if($t){
            $oldAssignee=$t['assignee_id'];
            q("UPDATE tasks SET project_id=?,parent_id=?,milestone_id=?,title=?,description=?,status=?,priority=?,assignee_id=?,due_date=?,estimate_minutes=?,version=version+1,updated_at=?,completed_at=? WHERE id=?",
              [$pid,$parent,$mile,$title,trim($_POST['description']??''),$status,$prio,$assignee,$due,$est,now(),$status==='done'?now():null,(int)$t['id']]);
            $tid=(int)$t['id']; audit($uid,'task_update','task',$tid);
            if($assignee&&$assignee!==$uid&&(int)$oldAssignee!==$assignee) notify($assignee,'assigned','You were assigned a task',$title,'?r=task&id='.$tid);
        } else {
            $tid=insert("INSERT INTO tasks(project_id,parent_id,milestone_id,title,description,status,priority,assignee_id,reporter_id,due_date,estimate_minutes,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)",
              [$pid,$parent,$mile,$title,trim($_POST['description']??''),$status,$prio,$assignee,$uid,$due,$est,now(),now()]);
            audit($uid,'task_create','task',$tid);
            if($assignee&&$assignee!==$uid) notify($assignee,'assigned','You were assigned a task',$title,'?r=task&id='.$tid);
        }
        flash('Task saved.'); redirect('task&id='.$tid);
    }
    $curPid=(int)($_GET['project_id']??($t['project_id']??(array_key_first($popts)?:0)));
    $parents=[''=>'None (top-level task)'];
    foreach(all("SELECT id,title FROM tasks WHERE project_id=? ORDER BY id",[$curPid]) as $x) if(!$t||(int)$x['id']!==(int)$t['id']) $parents[$x['id']]=$x['title'];
    $miles=[''=>'No milestone'];
    foreach(all("SELECT id,title FROM milestones WHERE project_id=?",[$curPid]) as $x) $miles[$x['id']]=$x['title'];
    $b='<h1>'.($t?'Edit':'New').' task</h1><form method="post" class="card form">'.csrf_field()
      .field('Project',sel('project_id',$popts,$curPid,true))
      .field('Title','<input name="title" required value="'.e($t['title']??'').'">')
      .field('Description','<textarea name="description" rows="4">'.e($t['description']??'').'</textarea>')
      .field('Status',sel('status',STATUSES,$t['status']??'todo'))
      .field('Priority',sel('priority',PRIORITIES,$t['priority']??'medium'))
      .field('Assignee',sel('assignee_id',assignee_options($user,$wsId),$t['assignee_id']??''))
      .field('Due date','<input type="date" name="due_date" value="'.e($t['due_date']??'').'">')
      .field('Estimate (minutes)','<input type="number" name="estimate_minutes" min="0" value="'.e($t['estimate_minutes']??0).'">')
      .field('Parent task (subtask of)',sel('parent_id',$parents,$t['parent_id']??''))
      .field('Milestone',sel('milestone_id',$miles,$t['milestone_id']??''))
      .'<button class="btn">Save task</button></form>';
    layout($t?'Edit task':'New task',$b,$user,$ws); exit;
}
if ($r==='task') {
    $t=task_for_user((int)($_GET['id']??0),$user);
    if(!$t){http_response_code(404);layout('Not found','<h1>404</h1><p>Task not found or no access.</p>',$user,$ws);exit;}
    $tid=(int)$t['id'];
    $assignee=$t['assignee_id']?one("SELECT name FROM users WHERE id=?",[(int)$t['assignee_id']]):null;
    $subs=all("SELECT t.*,u.name aname FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.parent_id=?",[$tid]);
    $deps=all("SELECT t.* FROM task_dependencies d JOIN tasks t ON t.id=d.depends_on_id WHERE d.task_id=?",[$tid]);
    $blocked=blocked_by_open_deps($tid);
    $comments=all("SELECT c.*,u.name FROM comments c JOIN users u ON u.id=c.user_id WHERE c.task_id=? ORDER BY c.created_at",[$tid]);
    $atts=all("SELECT a.*,u.name FROM attachments a JOIN users u ON u.id=a.user_id WHERE a.task_id=? ORDER BY a.created_at",[$tid]);
    $times=all("SELECT te.*,u.name FROM time_entries te JOIN users u ON u.id=te.user_id WHERE te.task_id=? ORDER BY te.entry_date DESC",[$tid]);
    $totalMin=array_sum(array_map(fn($x)=>(int)$x['minutes'],$times));
    $b='<p><a href="?r=project&id='.(int)$t['project_id'].'">← '.e($t['project_name']).'</a></p><h1>'.e($t['title']).'</h1>'
      .'<p><span class="pill st-'.e($t['status']).'">'.e(STATUSES[$t['status']]).'</span> '.e(PRIORITIES[$t['priority']]).' priority · Assignee: '.e($assignee['name']??'Unassigned')
      .' · Due: <span class="'.(is_overdue($t['due_date'],$t['status'])?'overdue':'').'">'.e($t['due_date']??'—').'</span> · Estimate '.minutes_label((int)$t['estimate_minutes']).' · Logged '.minutes_label($totalMin).'</p>'
      .'<div class="card">'.nl2br(e($t['description']?:'No description.')).'</div>';
    if($blocked) $b.='<div class="flash err">Blocked by open dependencies: '.e(implode(', ',array_column($blocked,'title'))).'</div>';
    if(!empty($t['project']['can_edit']))
        $b.='<p><a class="btn" href="?r=task_edit&id='.$tid.'">Edit task</a> <a class="btn ghost" href="?r=task_new&project_id='.(int)$t['project_id'].'">+ Subtask / task</a></p>'
          .'<form method="post" action="?r=task_delete" onsubmit="return confirm(\'Delete this task?\')">'.csrf_field().'<input type="hidden" name="id" value="'.$tid.'"><button class="btn danger">Delete task</button></form>';
    $b.='<h2>Subtasks</h2>'.task_table($subs);
    $b.='<h2>Dependencies (this task depends on)</h2>';
    if(!$deps)$b.='<p class="muted">None.</p>';
    foreach($deps as $d) $b.='<div class="card"><a href="?r=task&id='.(int)$d['id'].'">'.e($d['title']).'</a> — '.e(STATUSES[$d['status']])
        .(!empty($t['project']['can_edit'])?' <form method="post" action="?r=dependency_delete" class="inline">'.csrf_field().'<input type="hidden" name="task_id" value="'.$tid.'"><input type="hidden" name="depends_on_id" value="'.(int)$d['id'].'"><button>Remove</button></form>':'').'</div>';
    if(!empty($t['project']['can_edit'])){
        $opts=[]; foreach(all("SELECT id,title FROM tasks WHERE project_id=? AND id<>? ORDER BY title",[(int)$t['project_id'],$tid]) as $x)$opts[$x['id']]=$x['title'];
        if($opts) $b.='<form method="post" action="?r=dependency_add" class="card form">'.csrf_field().'<input type="hidden" name="task_id" value="'.$tid.'">'.field('Add dependency (same project; cycles rejected)',sel('depends_on_id',$opts,'')).'<button class="btn">Add dependency</button></form>';
    }
    $b.='<h2>Comments</h2>';
    foreach($comments as $c) $b.='<div class="card"><strong>'.e($c['name']).'</strong> <span class="muted">'.e($c['created_at']).'</span><p>'.nl2br(e($c['body'])).'</p></div>';
    $b.='<form method="post" action="?r=comment_add" class="card form">'.csrf_field().'<input type="hidden" name="task_id" value="'.$tid.'">'.field('Add comment','<textarea name="body" required rows="3"></textarea>').'<button class="btn">Comment</button></form>';
    $b.='<h2>Attachments (local private storage)</h2>';
    foreach($atts as $a) $b.='<div class="card"><a href="?r=attachment_download&id='.(int)$a['id'].'">'.e($a['original_name']).'</a> · '.round($a['size']/1024,1).' KB · by '.e($a['name']).'</div>';
    $b.='<form method="post" enctype="multipart/form-data" action="?r=attachment_add" class="card form">'.csrf_field().'<input type="hidden" name="task_id" value="'.$tid.'">'.field('Upload (max 5 MB; pdf, images, txt, docx, xlsx, zip)','<input type="file" name="file" required>').'<button class="btn">Upload</button></form>';
    $b.='<h2>Time entries — total '.minutes_label($totalMin).'</h2>';
    foreach($times as $te) $b.='<div class="card">'.e($te['entry_date']).' · '.e($te['name']).' · '.minutes_label((int)$te['minutes']).' · '.e($te['note']).'</div>';
    $b.='<form method="post" action="?r=time_add" class="card form">'.csrf_field().'<input type="hidden" name="task_id" value="'.$tid.'">'
      .field('Minutes','<input type="number" name="minutes" min="1" max="10080" required>')
      .field('Date','<input type="date" name="entry_date" value="'.today().'" required>')
      .field('Note','<input name="note">').'<button class="btn">Log time</button></form>';
    layout($t['title'],$b,$user,$ws); exit;
}
if ($r==='task_delete'&&$_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf(); $t=task_for_user((int)($_POST['id']??0),$user);
    if(!$t||empty($t['project']['can_edit'])){http_response_code(403);exit('Forbidden');}
    q("DELETE FROM task_dependencies WHERE task_id=? OR depends_on_id=?",[(int)$t['id'],(int)$t['id']]);
    foreach(['comments','attachments','time_entries'] as $x) q("DELETE FROM $x WHERE task_id=?",[(int)$t['id']]);
    q("UPDATE tasks SET parent_id=NULL WHERE parent_id=?",[(int)$t['id']]);
    q("DELETE FROM tasks WHERE id=?",[(int)$t['id']]);
    audit($uid,'task_delete','task',(int)$t['id']); flash('Task deleted.'); redirect('project&id='.(int)$t['project_id']);
}
if ($r==='dependency_add'&&$_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf(); $t=task_for_user((int)($_POST['task_id']??0),$user); $depId=(int)($_POST['depends_on_id']??0);
    if(!$t||empty($t['project']['can_edit'])){http_response_code(403);exit('Forbidden');}
    $dep=one("SELECT * FROM tasks WHERE id=? AND project_id=?",[$depId,(int)$t['project_id']]);
    if(!$dep){flash('Dependency must be a task in the same project.','err');redirect('task&id='.$t['id']);}
    if(would_create_cycle((int)$t['id'],$depId)){flash('Rejected: that dependency would create a circular dependency.','err');redirect('task&id='.$t['id']);}
    try{ q("INSERT INTO task_dependencies(task_id,depends_on_id) VALUES(?,?)",[(int)$t['id'],$depId]); flash('Dependency added.'); }
    catch(Throwable){ flash('Dependency already exists.','err'); }
    redirect('task&id='.$t['id']);
}
if ($r==='dependency_delete'&&$_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf(); $t=task_for_user((int)($_POST['task_id']??0),$user);
    if(!$t||empty($t['project']['can_edit'])){http_response_code(403);exit('Forbidden');}
    q("DELETE FROM task_dependencies WHERE task_id=? AND depends_on_id=?",[(int)$t['id'],(int)($_POST['depends_on_id']??0)]);
    flash('Dependency removed.'); redirect('task&id='.$t['id']);
}
if ($r==='comment_add'&&$_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf(); $t=task_for_user((int)($_POST['task_id']??0),$user);
    if(!$t){http_response_code(403);exit('Forbidden');}
    $body=trim($_POST['body']??''); if($body===''){flash('Comment cannot be empty.','err');redirect('task&id='.$t['id']);}
    insert("INSERT INTO comments(task_id,user_id,body,created_at) VALUES(?,?,?,?)",[(int)$t['id'],$uid,mb_substr($body,0,5000),now()]);
    if($t['assignee_id']&&(int)$t['assignee_id']!==$uid) notify((int)$t['assignee_id'],'comment','New comment on your task',$t['title'],'?r=task&id='.$t['id']);
    flash('Comment added.'); redirect('task&id='.$t['id']);
}
if ($r==='time_add'&&$_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf(); $t=task_for_user((int)($_POST['task_id']??0),$user);
    if(!$t){http_response_code(403);exit('Forbidden');}
    $min=(int)($_POST['minutes']??0); $date=$_POST['entry_date']??today();
    if($min<1||$min>10080||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)){flash('Enter minutes between 1 and 10080 and a valid date.','err');redirect('task&id='.$t['id']);}
    insert("INSERT INTO time_entries(task_id,user_id,minutes,note,entry_date,created_at) VALUES(?,?,?,?,?,?)",[(int)$t['id'],$uid,$min,mb_substr(trim($_POST['note']??''),0,300),$date,now()]);
    flash('Time logged: '.minutes_label($min).'.'); redirect('task&id='.$t['id']);
}
if ($r==='attachment_add'&&$_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf(); $t=task_for_user((int)($_POST['task_id']??0),$user);
    if(!$t){http_response_code(403);exit('Forbidden');}
    $f=$_FILES['file']??null;
    $allowed=['pdf'=>'application/pdf','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','gif'=>'image/gif','txt'=>'text/plain','docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document','xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','zip'=>'application/zip'];
    if(!$f||$f['error']!==UPLOAD_ERR_OK||$f['size']<=0||$f['size']>$cfg['upload_max']){flash('Upload failed or file over 5 MB.','err');redirect('task&id='.$t['id']);}
    $ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if(!isset($allowed[$ext])){flash('File type not allowed.','err');redirect('task&id='.$t['id']);}
    $dir=app_root().'/storage/private'; if(!is_dir($dir))mkdir($dir,0775,true);
    $stored=bin2hex(random_bytes(16)).'.'.$ext;
    if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$stored)){flash('Could not store file.','err');redirect('task&id='.$t['id']);}
    insert("INSERT INTO attachments(task_id,user_id,original_name,stored_name,mime,size,created_at) VALUES(?,?,?,?,?,?,?)",
      [(int)$t['id'],$uid,mb_substr(basename($f['name']),0,200),$stored,$mime?:$allowed[$ext],(int)$f['size'],now()]);
    flash('Attachment uploaded to local private storage.'); redirect('task&id='.$t['id']);
}
if ($r==='attachment_download'){
    $a=one("SELECT * FROM attachments WHERE id=?",[(int)($_GET['id']??0)]);
    if(!$a||!task_for_user((int)$a['task_id'],$user)){http_response_code(404);exit('Not found');}
    $path=app_root().'/storage/private/'.basename($a['stored_name']);
    if(!is_file($path)){http_response_code(404);exit('File missing');}
    header('Content-Type: '.$a['mime']); header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="'.str_replace('"','',$a['original_name']).'"');
    readfile($path); exit;
}

/* ---------------- Milestones ---------------- */
if ($r==='milestones'){
    $p=project_for_user((int)($_GET['project_id']??0),$user);
    if(!$p){http_response_code(404);layout('Not found','<h1>404</h1>',$user,$ws);exit;}
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_csrf(); if(!$p['can_edit']){http_response_code(403);exit('Forbidden');}
        $action=$_POST['action']??'create';
        if($action==='create'){
            $title=trim($_POST['title']??''); if($title===''){flash('Milestone title required.','err');redirect('milestones&project_id='.$p['id']);}
            $due=$_POST['due_date']?:null; if($due&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',$due))$due=null;
            insert("INSERT INTO milestones(project_id,title,due_date,status,created_at) VALUES(?,?,?,'open',?)",[(int)$p['id'],$title,$due,now()]);
            flash('Milestone created.');
        } elseif($action==='toggle'){
            $m=one("SELECT * FROM milestones WHERE id=? AND project_id=?",[(int)($_POST['id']??0),(int)$p['id']]);
            if($m) q("UPDATE milestones SET status=? WHERE id=?",[$m['status']==='done'?'open':'done',(int)$m['id']]);
            flash('Milestone updated.');
        } elseif($action==='delete'){
            q("UPDATE tasks SET milestone_id=NULL WHERE milestone_id=? AND project_id=?",[(int)($_POST['id']??0),(int)$p['id']]);
            q("DELETE FROM milestones WHERE id=? AND project_id=?",[(int)($_POST['id']??0),(int)$p['id']]);
            flash('Milestone deleted.');
        }
        redirect('milestones&project_id='.$p['id']);
    }
    $rows=all("SELECT m.*,(SELECT COUNT(*) FROM tasks t WHERE t.milestone_id=m.id) tc,(SELECT COUNT(*) FROM tasks t WHERE t.milestone_id=m.id AND t.status='done') dc FROM milestones m WHERE m.project_id=? ORDER BY m.due_date IS NULL,m.due_date",[(int)$p['id']]);
    $b='<p><a href="?r=project&id='.(int)$p['id'].'">← '.e($p['name']).'</a></p><h1>Milestones</h1>';
    foreach($rows as $m){
        $b.='<div class="card"><strong>'.e($m['title']).'</strong> — '.e($m['status']).' · due '.e($m['due_date']??'—').' · '.progress_percent((int)$m['dc'],(int)$m['tc']).'% ('.(int)$m['dc'].'/'.(int)$m['tc'].' tasks)'
          .'<form method="post" class="inline">'.csrf_field().'<input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="'.(int)$m['id'].'"><button>'.($m['status']==='done'?'Reopen':'Mark done').'</button></form>'
          .'<form method="post" class="inline" onsubmit="return confirm(\'Delete milestone?\')">'.csrf_field().'<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="'.(int)$m['id'].'"><button>Delete</button></form></div>';
    }
    if(!$rows)$b.='<p class="muted">No milestones yet.</p>';
    $b.='<form method="post" class="card form">'.csrf_field().'<input type="hidden" name="action" value="create"><h3>New milestone</h3>'
      .field('Title','<input name="title" required>').field('Due date','<input type="date" name="due_date">')
      .'<button class="btn">Create milestone</button></form>';
    layout('Milestones',$b,$user,$ws); exit;
}

/* ---------------- Members / reports / notifications ---------------- */
if ($r==='members'){
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_csrf();
        if(!in_array($ws['my_role'],['owner','admin','manager'],true)&&empty($user['is_admin'])){http_response_code(403);exit('Forbidden');}
        $action=$_POST['action']??'';
        if($action==='add'){
            $email=strtolower(trim($_POST['email']??'')); $target=one("SELECT * FROM users WHERE email=?",[$email]);
            if(!$target){flash('No registered user with that email. Ask them to register first (email invites are not connected).','err');redirect('members');}
            $role=in_array($_POST['role']??'',['admin','manager','member','viewer'],true)?$_POST['role']:'member';
            if(ws_role($wsId,(int)$target['id'])) q("UPDATE workspace_members SET role=? WHERE workspace_id=? AND user_id=?",[$role,$wsId,(int)$target['id']]);
            else q("INSERT INTO workspace_members(workspace_id,user_id,role) VALUES(?,?,?)",[$wsId,(int)$target['id'],$role]);
            notify((int)$target['id'],'workspace','Added to workspace',$ws['name'],'?r=dashboard');
            audit($uid,'member_add','workspace',$wsId,$email); flash('Member added.');
        } elseif($action==='role'){
            $target=(int)($_POST['user_id']??0); $role=in_array($_POST['role']??'',['admin','manager','member','viewer'],true)?$_POST['role']:'member';
            if($target===(int)$ws['owner_id']){flash('Workspace owner role cannot be changed here.','err');redirect('members');}
            q("UPDATE workspace_members SET role=? WHERE workspace_id=? AND user_id=?",[$role,$wsId,$target]); flash('Role updated.');
        } elseif($action==='remove'){
            $target=(int)($_POST['user_id']??0);
            if($target===(int)$ws['owner_id']){flash('Cannot remove the workspace owner.','err');redirect('members');}
            q("DELETE FROM workspace_members WHERE workspace_id=? AND user_id=?",[$wsId,$target]); flash('Member removed.');
        }
        redirect('members');
    }
    $rows=all("SELECT wm.role,u.id,u.name,u.email FROM workspace_members wm JOIN users u ON u.id=wm.user_id WHERE wm.workspace_id=? ORDER BY u.name",[$wsId]);
    $canManage=in_array($ws['my_role'],['owner','admin','manager'],true)||!empty($user['is_admin']);
    $b='<h1>Workspace members</h1><p class="muted">Roles: owner/admin manage everything, manager manages projects, member edits tasks, viewer is read-only on workspace projects.</p>';
    foreach($rows as $m){
        $b.='<div class="card"><strong>'.e($m['name']).'</strong> ('.e($m['email']).') — '.e($m['role']);
        if($canManage&&(int)$m['id']!==(int)$ws['owner_id'])
            $b.='<form method="post" class="inline">'.csrf_field().'<input type="hidden" name="action" value="role"><input type="hidden" name="user_id" value="'.(int)$m['id'].'">'.sel('role',['admin'=>'Admin','manager'=>'Manager','member'=>'Member','viewer'=>'Viewer'],$m['role']).'<button>Set role</button></form>'
              .'<form method="post" class="inline" onsubmit="return confirm(\'Remove member?\')">'.csrf_field().'<input type="hidden" name="action" value="remove"><input type="hidden" name="user_id" value="'.(int)$m['id'].'"><button>Remove</button></form>';
        $b.='</div>';
    }
    if($canManage) $b.='<form method="post" class="card form">'.csrf_field().'<input type="hidden" name="action" value="add"><h3>Add member by email</h3>'
      .field('Registered user email','<input type="email" name="email" required>')
      .field('Role',sel('role',['admin'=>'Admin','manager'=>'Manager','member'=>'Member','viewer'=>'Viewer'],'member'))
      .'<button class="btn">Add member</button></form>';
    // workspace switcher
    $list=user_workspaces($uid);
    if(count($list)>1){ $b.='<h2>Switch workspace</h2>'; foreach($list as $w) $b.='<form method="post" action="?r=switch_ws" class="inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$w['id'].'"><button>'.e($w['name']).'</button></form> '; }
    layout('Members',$b,$user,$ws); exit;
}
if ($r==='switch_ws'&&$_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf(); $id=(int)($_POST['id']??0);
    if(ws_role($id,$uid)) $_SESSION['ws']=$id;
    redirect('dashboard');
}
if ($r==='reports'){
    $ids=visible_project_ids($user,$wsId); $in=$ids?implode(',',array_map('intval',$ids)):'0';
    $proj=all("SELECT p.name,(SELECT COUNT(*) FROM tasks t WHERE t.project_id=p.id) tc,(SELECT COUNT(*) FROM tasks t WHERE t.project_id=p.id AND t.status='done') dc,(SELECT COALESCE(SUM(te.minutes),0) FROM time_entries te JOIN tasks t ON t.id=te.task_id WHERE t.project_id=p.id) mins FROM projects p WHERE p.id IN ($in) ORDER BY p.name");
    $work=all("SELECT u.name,COUNT(t.id) open_tasks,SUM(CASE WHEN t.due_date<? THEN 1 ELSE 0 END) overdue,COALESCE(SUM(t.estimate_minutes),0) est FROM workspace_members wm JOIN users u ON u.id=wm.user_id LEFT JOIN tasks t ON t.assignee_id=u.id AND t.status<>'done' AND t.project_id IN ($in) WHERE wm.workspace_id=? GROUP BY u.id,u.name ORDER BY open_tasks DESC",[today(),$wsId]);
    $time=all("SELECT u.name,COALESCE(SUM(te.minutes),0) mins FROM workspace_members wm JOIN users u ON u.id=wm.user_id LEFT JOIN time_entries te ON te.user_id=u.id AND te.task_id IN (SELECT id FROM tasks WHERE project_id IN ($in)) WHERE wm.workspace_id=? GROUP BY u.id,u.name ORDER BY mins DESC",[$wsId]);
    $overDeps=all("SELECT t.title,dep.title dep_title,p.name pname FROM tasks t JOIN task_dependencies d ON d.task_id=t.id JOIN tasks dep ON dep.id=d.depends_on_id JOIN projects p ON p.id=t.project_id WHERE t.project_id IN ($in) AND t.status<>'done' AND dep.status<>'done' AND (t.due_date<? OR dep.due_date<?) ORDER BY t.due_date",[today(),today()]);
    $b='<h1>Progress &amp; workload reports</h1><h2>Project progress</h2><div class="tablewrap"><table><tr><th>Project</th><th>Progress</th><th>Tasks</th><th>Time logged</th></tr>';
    foreach($proj as $p) $b.='<tr><td>'.e($p['name']).'</td><td>'.progress_percent((int)$p['dc'],(int)$p['tc']).'%</td><td>'.(int)$p['dc'].'/'.(int)$p['tc'].'</td><td>'.minutes_label((int)$p['mins']).'</td></tr>';
    $b.='</table></div><h2>Workload (open tasks)</h2><div class="tablewrap"><table><tr><th>Member</th><th>Open</th><th>Overdue</th><th>Estimated remaining</th></tr>';
    foreach($work as $w) $b.='<tr><td>'.e($w['name']).'</td><td>'.(int)$w['open_tasks'].'</td><td>'.(int)($w['overdue']??0).'</td><td>'.minutes_label((int)$w['est']).'</td></tr>';
    $b.='</table></div><h2>Time logged by member</h2><div class="tablewrap"><table><tr><th>Member</th><th>Logged</th></tr>';
    foreach($time as $w) $b.='<tr><td>'.e($w['name']).'</td><td>'.minutes_label((int)$w['mins']).'</td></tr>';
    $b.='</table></div><h2>Overdue dependencies</h2>';
    if(!$overDeps)$b.='<p class="muted">No overdue blocked dependencies.</p>';
    foreach($overDeps as $d) $b.='<div class="card">'.e($d['pname']).': <strong>'.e($d['title']).'</strong> is blocked by <strong>'.e($d['dep_title']).'</strong></div>';
    layout('Reports',$b,$user,$ws); exit;
}
if ($r==='notifications'){
    if($_SERVER['REQUEST_METHOD']==='POST'){ check_csrf(); q("UPDATE notifications SET is_read=1 WHERE user_id=?",[$uid]); flash('All notifications marked read.'); redirect('notifications'); }
    $rows=all("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 100",[$uid]);
    $b='<h1>Notifications</h1><p class="muted">In-app only — email/SMS delivery is not connected.</p><form method="post">'.csrf_field().'<button class="btn ghost">Mark all read</button></form>';
    if(!$rows)$b.='<p class="muted">No notifications.</p>';
    foreach($rows as $n) $b.='<div class="card'.($n['is_read']?'':' unread').'"><strong>'.e($n['title']).'</strong><p>'.e($n['body']).'</p><span class="muted">'.e($n['created_at']).'</span>'.($n['link']?' · <a href="'.e($n['link']).'">Open</a>':'').'</div>';
    layout('Notifications',$b,$user,$ws); exit;
}
if ($r==='profile'){
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_csrf(); $action=$_POST['action']??'';
        if($action==='name'){ $name=trim($_POST['name']??''); if(mb_strlen($name)>=2)q("UPDATE users SET name=? WHERE id=?",[$name,$uid]); flash('Profile updated.'); }
        elseif($action==='password'){
            if(!password_verify($_POST['current']??'',$user['pass_hash'])||mb_strlen($_POST['new']??'')<10){flash('Current password wrong or new password under 10 characters.','err');redirect('profile');}
            q("UPDATE users SET pass_hash=? WHERE id=?",[password_hash($_POST['new'],PASSWORD_DEFAULT),$uid]);
            session_regenerate_id(true); flash('Password changed.');
        } elseif($action==='workspace'&&in_array($ws['my_role'],['owner','admin'],true)){
            q("UPDATE workspaces SET name=?,currency=?,timezone=? WHERE id=?",[trim($_POST['ws_name']??$ws['name']),mb_substr(trim($_POST['currency']??'INR'),0,3),trim($_POST['timezone']??'Asia/Kolkata'),$wsId]);
            flash('Workspace settings saved.');
        }
        redirect('profile');
    }
    $b='<h1>Profile &amp; settings</h1><form method="post" class="card form">'.csrf_field().'<input type="hidden" name="action" value="name">'
      .field('Name','<input name="name" value="'.e($user['name']).'">').field('Email','<input value="'.e($user['email']).'" disabled>')
      .'<button class="btn">Save</button></form>'
      .'<form method="post" class="card form">'.csrf_field().'<input type="hidden" name="action" value="password"><h3>Change password</h3>'
      .field('Current password','<input type="password" name="current" required>').field('New password (10+)','<input type="password" name="new" required minlength="10">')
      .'<button class="btn">Change password</button></form>';
    if(in_array($ws['my_role'],['owner','admin'],true))
        $b.='<form method="post" class="card form">'.csrf_field().'<input type="hidden" name="action" value="workspace"><h3>Workspace settings</h3>'
          .field('Workspace name','<input name="ws_name" value="'.e($ws['name']).'">')
          .field('Currency code','<input name="currency" maxlength="3" value="'.e($ws['currency']).'">')
          .field('Timezone','<input name="timezone" value="'.e($ws['timezone']).'">')
          .'<button class="btn">Save settings</button></form>';
    $b.='<p><a class="btn ghost" href="?r=export_account">Export my data (JSON)</a></p>';
    layout('Profile',$b,$user,$ws); exit;
}
if ($r==='export_account'){
    $data=['user'=>['name'=>$user['name'],'email'=>$user['email']],'workspaces'=>user_workspaces($uid),
      'my_tasks'=>all("SELECT id,title,status,priority,due_date FROM tasks WHERE assignee_id=?",[$uid]),
      'my_time_entries'=>all("SELECT task_id,minutes,entry_date,note FROM time_entries WHERE user_id=?",[$uid])];
    header('Content-Type: application/json'); header('Content-Disposition: attachment; filename="my-data.json"');
    echo json_encode($data,JSON_PRETTY_PRINT); exit;
}
if ($r==='admin'){
    if(empty($user['is_admin'])){http_response_code(403);layout('Forbidden','<h1>403</h1><p>Admins only.</p>',$user,$ws);exit;}
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_csrf(); $target=(int)($_POST['user_id']??0); $action=$_POST['action']??'';
        if($target!==$uid){
            if($action==='toggle_active') q("UPDATE users SET is_active=1-is_active WHERE id=?",[$target]);
            if($action==='toggle_admin') q("UPDATE users SET is_admin=1-is_admin WHERE id=?",[$target]);
        }
        audit($uid,'admin_'.$action,'user',$target); flash('Admin action done.'); redirect('admin');
    }
    $users=all("SELECT * FROM users ORDER BY created_at DESC LIMIT 200");
    $logs=all("SELECT a.*,u.name FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 50");
    $b='<h1>Admin</h1><div class="grid3"><div class="card stat"><span>'.count($users).'</span>Users</div>'
      .'<div class="card stat"><span>'.(int)one("SELECT COUNT(*) c FROM workspaces")['c'].'</span>Workspaces</div>'
      .'<div class="card stat"><span>'.(int)one("SELECT COUNT(*) c FROM projects")['c'].'</span>Projects</div></div>'
      .'<div class="card"><h3>Integrations</h3><p>Email notifications: <strong>not connected</strong> · SMS: <strong>not connected</strong> · Payment gateway: <strong>not connected</strong> (sample pricing only) · Calendar sync: <strong>not connected</strong> · File storage: local private folder.</p></div>'
      .'<h2>Users</h2><div class="tablewrap"><table><tr><th>Name</th><th>Email</th><th>Admin</th><th>Active</th><th>Actions</th></tr>';
    foreach($users as $u) $b.='<tr><td>'.e($u['name']).'</td><td>'.e($u['email']).'</td><td>'.($u['is_admin']?'yes':'no').'</td><td>'.($u['is_active']?'yes':'no').'</td><td>'
      .'<form method="post" class="inline">'.csrf_field().'<input type="hidden" name="action" value="toggle_active"><input type="hidden" name="user_id" value="'.(int)$u['id'].'"><button>'.($u['is_active']?'Deactivate':'Activate').'</button></form> '
      .'<form method="post" class="inline">'.csrf_field().'<input type="hidden" name="action" value="toggle_admin"><input type="hidden" name="user_id" value="'.(int)$u['id'].'"><button>Toggle admin</button></form></td></tr>';
    $b.='</table></div><h2>Audit log (latest 50)</h2><div class="tablewrap"><table><tr><th>When</th><th>User</th><th>Action</th><th>Entity</th><th>Detail</th></tr>';
    foreach($logs as $l) $b.='<tr><td>'.e($l['created_at']).'</td><td>'.e($l['name']??'—').'</td><td>'.e($l['action']).'</td><td>'.e($l['entity']).' '.e($l['entity_id']??'').'</td><td>'.e($l['detail']).'</td></tr>';
    layout('Admin',$b.'</table></div>',$user,$ws); exit;
}

http_response_code(404);
layout('Not found','<h1>404</h1><p>Page not found.</p>',$user,$ws);
