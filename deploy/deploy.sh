#!/usr/bin/env bash
# Merilis commit HEAD ke server. Alamat server tidak disimpan di repositori:
#   DEPLOY_HOST=pengguna@server deploy/deploy.sh
set -euo pipefail
cd "$(dirname "$0")/.."
host=${DEPLOY_HOST:?set DEPLOY_HOST=pengguna@server}
[ -z "$(git status --porcelain)" ] || { echo "Ada perubahan belum di-commit." >&2; exit 1; }
tag=$(git rev-parse --short=7 HEAD)

git archive --format=tar HEAD api deploy | ssh "$host" "rm -rf /srv/bengkelpro/releases/$tag && mkdir -p /srv/bengkelpro/releases/$tag && tar -x -C /srv/bengkelpro/releases/$tag"
ssh "$host" "set -e
  cd /srv/bengkelpro/releases/$tag/deploy
  TAG=$tag nice docker compose build web
  TAG=$tag docker compose up -d db
  TAG=$tag docker compose run --rm web sh -c 'php artisan package:discover && php artisan migrate --force'
  TAG=$tag docker compose up -d --remove-orphans --wait --wait-timeout 180
  echo $tag > /srv/bengkelpro/current
  for i in \$(seq 1 30); do curl -fsS -o /dev/null http://127.0.0.1:8280/up && exit 0; sleep 2; done
  echo 'Aplikasi tidak sehat setelah rilis' >&2; TAG=$tag docker compose logs --tail 40 web; exit 1"
echo "Dirilis: $tag"
