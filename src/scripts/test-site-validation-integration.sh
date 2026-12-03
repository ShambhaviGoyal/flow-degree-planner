#!/usr/bin/env bash
# Disposable local integration only. Never accepts a shared database connection.
set -euo pipefail
cd "$(dirname "$0")/../.."
python3 - <<'PYPORT'
import socket
for port in (8801,8802):
    with socket.socket() as probe:
        probe.bind(('127.0.0.1',port))
PYPORT
review_stage=$(mktemp -d /tmp/flow-validation-review.XXXXXX)
review_db="flow-validation-db-$$"
review_php="flow-validation-php-$$"
review_net="flow-validation-net-$$"
review_http_net="flow-validation-http-$$"
review_vite_pid=""
cleanup() {
  if [[ -n "$review_vite_pid" ]]; then kill "$review_vite_pid" 2>/dev/null || true; fi
  docker stop "$review_php" "$review_db" >/dev/null 2>&1 || true
  docker network rm "$review_net" "$review_http_net" >/dev/null 2>&1 || true
  echo "Local fixture logs retained in $review_stage"
}
trap cleanup EXIT
python3 - "$review_stage" <<'PY'
import pathlib, shutil, subprocess, sys
root=pathlib.Path(sys.argv[1])
for source in subprocess.check_output(['git','ls-files','-z','--','src/backend']).decode().split('\0'):
    if not source: continue
    target=root/pathlib.Path(source).relative_to('src'); target.parent.mkdir(parents=True,exist_ok=True)
    shutil.copyfile(source,target)
shutil.copytree('src/database',root/'database')
(root/'tests/fixtures').mkdir(parents=True)
for file in ['site_validation_review_setup.php','site_validation_review_router.php']:
    shutil.copyfile('src/tests/fixtures/'+file,root/'tests/fixtures'/file)
(root/'backend/config/database_information.php').write_text("<?php return ['host'=>'validation-db','database'=>'flow_validation_review_test','username'=>'root','password'=>''];\n")
PY
docker network create --internal "$review_net" >/dev/null
docker network create "$review_http_net" >/dev/null
docker run -d --rm --name "$review_db" --network "$review_net" --network-alias validation-db \
  -e MYSQL_ALLOW_EMPTY_PASSWORD=yes -e MYSQL_ROOT_HOST=% -e MYSQL_DATABASE=flow_validation_review_test mysql:8.4 >/dev/null
review_ready=0
for ((i=0;i<60;i++)); do
  if docker exec "$review_db" mysqladmin ping -h127.0.0.1 --silent >/dev/null 2>&1; then review_ready=1; break; fi
  sleep 1
done
[[ "$review_ready" == 1 ]] || { echo 'Disposable MySQL startup failed'; exit 1; }
docker run -d --rm --name "$review_php" --network "$review_http_net" -p127.0.0.1:8801:8080 \
  -e FLOW_VALIDATION_REVIEW=1 -e FLOW_VALIDATION_REVIEW_ROOT=/work -v "$review_stage:/work:ro" -w /work \
  "${FLOW_REVIEW_PHP_IMAGE:-flow-189190-php:latest}" \
  php -S0.0.0.0:8080 -t/work tests/fixtures/site_validation_review_router.php >/dev/null
docker network connect "$review_net" "$review_php"
docker exec "$review_php" php tests/fixtures/site_validation_review_setup.php
node src/tests/site_validation_app_fixture.mjs > "$review_stage/vite.log" 2>&1 &
review_vite_pid=$!
review_ready=0
for ((i=0;i<30;i++)); do
  if curl -fsS http://127.0.0.1:8802/ >/dev/null 2>&1; then review_ready=1; break; fi
  sleep 1
done
[[ "$review_ready" == 1 ]] || { cat "$review_stage/vite.log"; exit 1; }
kill -0 "$review_vite_pid"
python3 src/tests/site_validation_http_test.py
node "${FLOW_REVIEW_BROWSER_TEST:-src/tests/browser/site_validation_app_test.cjs}"
