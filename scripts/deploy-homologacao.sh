#!/usr/bin/env bash
# Deploy da HOMOLOGAÇÃO (hml-educatudo, Oracle). Roda pelo runner "hml-educatudo" a cada push no branch homologacao.
# Nunca roda na produção: o runner da hml não tem os rótulos self-hosted/Linux/X64 que o deploy-main usa.
# Mantém as alterações locais da VM (Docker, Nginx, PHP, Mailpit) e o .env da homologação.
set -euo pipefail
cd /opt/educatudo

ATUAL=$(git rev-parse --abbrev-ref HEAD)
[ "$ATUAL" = "homologacao" ] || { echo "Esta pasta não está no branch homologacao ($ATUAL); parei."; exit 1; }
grep -qE '^DB_HOST=10\.0\.3\.' backend/.env || { echo "O .env não aponta para a cópia do banco; parei por segurança."; exit 1; }

ANTES=$(git rev-parse HEAD)
git fetch -q origin homologacao
git checkout -q -B homologacao origin/homologacao
DEPOIS=$(git rev-parse HEAD)
echo "código: ${ANTES:0:8} -> ${DEPOIS:0:8}"
git log --oneline "${ANTES}..${DEPOIS}" | head -20 || true

if ! git diff --quiet "$ANTES" "$DEPOIS" -- backend/composer.lock backend/composer.json; then
  echo "composer.lock mudou: instalando dependências"
  docker run --rm --network host -u "$(id -u ubuntu):$(id -g ubuntu)" -v /opt/educatudo/backend:/app -w /app composer:2 \
    composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader --ignore-platform-reqs
fi

docker restart php_app_educatudo >/dev/null

# VM worker (PAPEL_VM=worker): só o PHP, sem Nginx. Saúde = o PHP do contêiner responde e o papel é worker.
if grep -qE '^PAPEL_VM=worker' backend/.env; then
  for i in $(seq 1 20); do
    P=$(docker exec php_app_educatudo php -r 'require "/var/www/html/vendor/autoload.php"; echo \App\Core\PapelDaVm::papel();' 2>/dev/null || true)
    [ "$P" = "worker" ] && { echo "saúde: PHP da worker respondeu (papel worker)"; exit 0; }
    sleep 3
  done
  echo "saúde: PHP da worker não respondeu"; exit 1
fi

for i in $(seq 1 20); do
  C=$(curl -sk -o /dev/null -w '%{http_code}' --resolve hml-master.educatudo.com:443:127.0.0.1 https://hml-master.educatudo.com/master || true)
  [ "$C" = "200" ] && { echo "saúde: /master respondeu 200"; exit 0; }
  sleep 3
done
echo "saúde: /master não respondeu 200 (último: $C)"; exit 1
