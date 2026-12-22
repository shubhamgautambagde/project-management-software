<?php
declare(strict_types=1);
// Daily cron (CLI only): in-app overdue notifications for assignees, deduped per day.
// cPanel cron example: 0 9 * * * php /home/USER/app/scripts/cron.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require dirname(__DIR__) . '/app/lib.php';
$rows = all("SELECT t.id,t.title,t.assignee_id,t.due_date FROM tasks t WHERE t.status<>'done' AND t.assignee_id IS NOT NULL AND t.due_date<?", [today()]);
$n = 0;
foreach ($rows as $t) {
    $before = (int)one("SELECT COUNT(*) c FROM notifications WHERE dedupe_key=?", ['overdue-'.$t['id'].'-'.today()])['c'];
    notify((int)$t['assignee_id'], 'overdue', 'Overdue task', $t['title'].' was due '.$t['due_date'], '?r=task&id='.$t['id'], 'overdue-'.$t['id'].'-'.today());
    if (!$before) $n++;
}
echo "Overdue tasks: ".count($rows).", new in-app notifications: $n (email/SMS not connected)\n";
