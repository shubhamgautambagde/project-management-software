<?php
// Copy to config.php (app root, NOT inside public/) and fill in. Never commit config.php.
return [
    'app_name'  => 'FlowBoard PM',
    'driver'    => 'mysql',          // 'mysql' for production, 'sqlite' only for local demo
    'demo'      => false,            // true only for the labeled SQLite demo with sample data
    'mysql_host'=> 'localhost',
    'mysql_db'  => 'your_database',
    'mysql_user'=> 'your_db_user',
    'mysql_pass'=> 'your_db_password',
    'sqlite_path'=> __DIR__ . '/storage/demo.sqlite',
    'timezone'  => 'Asia/Kolkata',
    'currency'  => 'INR',
    'upload_max'=> 5 * 1024 * 1024,
];
