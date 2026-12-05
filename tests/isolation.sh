#!/bin/sh
# Lance le test d'isolation : base jetable « iso », copie de l'application, serveur PHP local.
# Prérequis : MariaDB/MySQL local (socket root), php, python3.   Usage : sh tests/isolation.sh
set -e
M=${MYSQL_CMD:-mysql}; export MYSQL_CMD="$M"   # CI : MYSQL_CMD="mysql -h127.0.0.1 -uroot -proot"
R=$(cd "$(dirname "$0")/.." && pwd); T=$(mktemp -d); trap 'kill $PID 2>/dev/null; rm -rf "$T"' EXIT
$M -e "DROP DATABASE IF EXISTS iso; CREATE DATABASE iso CHARACTER SET utf8mb4; CREATE USER IF NOT EXISTS 'iso'@'%' IDENTIFIED BY 'iso'; GRANT ALL ON iso.* TO 'iso'@'%'"
mkdir "$T/app"; cp -r "$R/public" "$R/src" "$R/views" "$R/sql" "$T/app/"; mkdir "$T/app/storage"
cat > "$T/app/config.php" <<'C'
<?php return ['db_host'=>'127.0.0.1','db_name'=>'iso','db_user'=>'iso','db_pass'=>'iso','base_url'=>'','default_lang'=>'fr','timezone'=>'Africa/Algiers','deploy_token'=>'x','demo'=>true,'debug'=>true,'smtp'=>['host'=>'127.0.0.1','port'=>2525,'secure'=>'none','user'=>'u','pass'=>'p','from'=>'mahd@test.dz','from_name'=>'Mahd']];
C
(cd "$T/app" && php -r 'require "src/migrate.php"; $p=new PDO("mysql:host=127.0.0.1;dbname=iso;charset=utf8mb4","iso","iso",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); foreach (array_filter(array_map("trim", explode(";", file_get_contents("sql/schema.sql")))) as $s) $p->exec($s); run_migrations($p);')
cp "$R/tests/router.php" "$T/app/public/router.php"; sed -i "s#__DIR__ . '/jawla-admin.php'#__DIR__ . '/jawla-admin.php'#" "$T/app/public/router.php"
(cd "$T/app/public" && JAWLA_ADMIN_KEY="$(printf 'k%.0s' $(seq 1 40))" php -S 127.0.0.1:8098 router.php >"$T/php.log" 2>&1 & echo $! >"$T/pid"); PID=$(cat "$T/pid"); sleep 1
APP_DIR="$T/app" MAHD_URL=http://127.0.0.1:8098/index.php DB_NAME=iso python3 "$R/tests/isolation.py"
php "$R/tests/backup.php" "$T/app" http://127.0.0.1:8098
php "$R/tests/i18n_audit.php"
node "$R/tests/live_search.js"
MAHD_URL=http://127.0.0.1:8098/index.php node "$R/tests/csp_crawl.js"
