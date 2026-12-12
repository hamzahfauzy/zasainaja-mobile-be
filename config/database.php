<?php
return [
 'dsn'=>'mysql:host='.(getenv('DB_HOST') ?: '127.0.0.1').';port='.(getenv('DB_PORT') ?: '3306').';dbname='.(getenv('DB_DATABASE') ?: '').';charset='.(getenv('DB_CHARSET') ?: 'utf8mb4'),
 'username'=>getenv('DB_USERNAME') ?: '', 'password'=>getenv('DB_PASSWORD') ?: '',
];
