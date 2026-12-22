<?php
declare(strict_types=1);
// php tests/run.php — uses a throwaway SQLite DB, never touches demo/production data.
$tmp = sys_get_temp_dir() . '/pm_test_' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('PM_DRIVER=sqlite'); putenv('PM_DB_PATH=' . $tmp); putenv('PM_DEMO=1');
require dirname(__DIR__) . '/app/lib.php';
$pass = 0; $fail = 0;
function check(string $name, bool $ok): void { global $pass,$fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name\n"; } }

// domain rules
check('transition todo->in_progress', can_transition('todo','in_progress'));
check('transition done->todo rejected (reopen via in_progress)', !can_transition('done','todo'));
check('transition done->in_progress allowed', can_transition('done','in_progress'));
check('transition invalid status rejected', !can_transition('todo','bogus'));
check('progress 1/4 = 25', progress_percent(1,4) === 25);
check('progress 0/0 = 0', progress_percent(0,0) === 0);
check('minutes label 90 = 1h 30m', minutes_label(90) === '1h 30m');
check('overdue past due open', is_overdue('2020-01-01','todo','2020-01-02'));
check('not overdue when done', !is_overdue('2020-01-01','done','2020-01-02'));
check('cycle self rejected', would_create_cycle(1,1));
$edges = fn(int $id): array => [2=>[3],3=>[4],4=>[]][$id] ?? [];
// adding 4 depends on 2, and 2 depends (transitively) on 4 => cycle
check('cycle indirect detected', would_create_cycle(4,2,$edges) === true);
check('no cycle 2->4', would_create_cycle(2,4,$edges) === false);

// seeded demo + ownership / private board
$admin = one("SELECT * FROM users WHERE email='admin@demo.local'");
$member = one("SELECT * FROM users WHERE email='member@demo.local'");
check('demo seed admin exists', (bool)$admin && (int)$admin['is_admin'] === 1);
check('demo password verifies', password_verify('DemoAdmin123!', $admin['pass_hash']));
$proj = one("SELECT * FROM projects ORDER BY id LIMIT 1");
check('member can view workspace project', project_for_user((int)$proj['id'], $member) !== null);
q("UPDATE projects SET visibility='private' WHERE id=?", [(int)$proj['id']]);
// member is a project member in seed, so still visible; create outsider
$oid = insert("INSERT INTO users(name,email,pass_hash,created_at) VALUES(?,?,?,?)", ['Outsider','out@test.local',password_hash('Outsider123!',PASSWORD_DEFAULT),now()]);
$outsider = one("SELECT * FROM users WHERE id=?", [$oid]);
check('outsider cannot view private project (IDOR)', project_for_user((int)$proj['id'], $outsider) === null);
$task = one("SELECT * FROM tasks WHERE project_id=? ORDER BY id LIMIT 1", [(int)$proj['id']]);
check('outsider cannot view task in private project (IDOR)', task_for_user((int)$task['id'], $outsider) === null);
q("UPDATE projects SET visibility='workspace' WHERE id=?", [(int)$proj['id']]);
check('outsider still blocked (not workspace member)', project_for_user((int)$proj['id'], $outsider) === null);

// dependencies in DB + blocked + time calc
$tasks = all("SELECT * FROM tasks WHERE project_id=? ORDER BY id", [(int)$proj['id']]);
check('seed dependency exists', count(blocked_by_open_deps((int)$tasks[1]['id'])) >= 1);
check('DB cycle would be detected', would_create_cycle((int)$tasks[0]['id'], (int)$tasks[1]['id']));
$mins = (int)one("SELECT COALESCE(SUM(minutes),0) s FROM time_entries WHERE task_id=?", [(int)$tasks[1]['id']])['s'];
check('time entries sum = 90 sample', $mins === 90);

// notify assignee (in-app only)
$before = (int)one("SELECT COUNT(*) c FROM notifications WHERE user_id=?", [(int)$member['id']])['c'];
notify((int)$member['id'], 'assigned', 'Test assignment', 'x', '?r=task&id='.$tasks[0]['id']);
$after = (int)one("SELECT COUNT(*) c FROM notifications WHERE user_id=?", [(int)$member['id']])['c'];
check('assignee in-app notification created', $after === $before + 1);

// optimistic-lock version bump semantics (concurrent reorder consistency)
$v = (int)one("SELECT version FROM tasks WHERE id=?", [(int)$tasks[0]['id']])['version'];
$s = q("UPDATE tasks SET status='in_progress',version=version+1 WHERE id=? AND version=?", [(int)$tasks[0]['id'], $v]);
check('first concurrent move succeeds', $s->rowCount() === 1);
$s2 = q("UPDATE tasks SET status='review',version=version+1 WHERE id=? AND version=?", [(int)$tasks[0]['id'], $v]);
check('stale concurrent move conflicts (0 rows)', $s2->rowCount() === 0);

// escaping
check('html escaping', e('<script>alert(1)</script>') === '&lt;script&gt;alert(1)&lt;/script&gt;');

echo "\n$pass passed, $fail failed\n";
@unlink($tmp);
exit($fail ? 1 : 0);
