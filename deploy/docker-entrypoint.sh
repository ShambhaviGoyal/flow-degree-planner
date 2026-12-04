#!/usr/bin/env bash
# Start MySQL, seed fresh demo data, write private config from environment, run Apache.
set -euo pipefail

mkdir -p /var/run/mysqld && chown mysql:mysql /var/run/mysqld
mysqld --user=mysql &
for i in $(seq 1 60); do mysqladmin -uroot ping >/dev/null 2>&1 && break; sleep 1; done

php /opt/flow/deploy/seed_demo.php 127.0.0.1 3306 flow flow flow-demo-local

config=/var/www/html/backend/config
otp_secret="${OTP_SECRET:-$(php -r 'echo bin2hex(random_bytes(32));')}"
cat > "$config/database_information.php" <<PHP
<?php
return [
    'host' => '127.0.0.1',
    'database' => 'flow',
    'username' => 'flow',
    'password' => 'flow-demo-local',
    'mail_from' => 'noreply@example.com',
    'reset_url' => '/app/#/reset-password',
    'otp_secret' => '$otp_secret',
];
PHP
php -r '
$key = getenv("GROQ_API_KEY") ?: "PASTE_YOUR_GROQ_KEY_HERE";
$model = getenv("GROQ_MODEL") ?: "openai/gpt-oss-20b";
file_put_contents($argv[1], "<?php\nreturn " . var_export(["api_key" => $key, "model" => $model], true) . ";\n");
' "$config/flow_ai_config.php"
chown www-data:www-data "$config"/*.php && chmod 640 "$config"/*.php

sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
exec apache2-foreground
