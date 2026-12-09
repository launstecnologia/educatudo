#!/usr/bin/env bash
# Envia a simulação do ano aberto para uma pasta temporária no servidor
# e roda só leitura. Não altera /opt/educatudo.
#
# Uso, na raiz do projeto:
#   backend/scripts/enviar_simulacao_ano_aberto.sh 2020
#
# A saída fica em tmp/simulacao-ano-aberto-2020.tsv

set -euo pipefail

ANO="${1:-2020}"
HOST="${EDUCATUDO_SSH_HOST:-147.15.71.95}"
USUARIO="${EDUCATUDO_SSH_USER:-ubuntu}"
CHAVE="${EDUCATUDO_SSH_KEY:-$HOME/.ssh/educatudo_prd_claude}"
DESTINO="/tmp/educatudo-simulacao"
RAIZ="$(cd "$(dirname "$0")/../.." && pwd)"
SAIDA="$RAIZ/tmp/simulacao-ano-aberto-${ANO}.tsv"

if [[ ! "$ANO" =~ ^[0-9]{4}$ ]]; then
  echo "Informe o ano com 4 dígitos. Ex.: backend/scripts/enviar_simulacao_ano_aberto.sh 2020" >&2
  exit 1
fi

if [[ "$DESTINO" == "/opt/educatudo" || "$DESTINO" == /opt/educatudo/* ]]; then
  echo "Destino recusado: a simulação não pode escrever em /opt/educatudo." >&2
  exit 1
fi

if [[ ! -f "$CHAVE" ]]; then
  echo "Chave SSH não encontrada: $CHAVE" >&2
  exit 1
fi

SSH=(ssh -i "$CHAVE" -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=20 "${USUARIO}@${HOST}")
SCP=(scp -i "$CHAVE" -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=20)

echo "Copiando o backend de produção para ${DESTINO} sem alterar /opt/educatudo..."
"${SSH[@]}" "set -euo pipefail
if [[ '$DESTINO' == '/opt/educatudo' || '$DESTINO' == /opt/educatudo/* ]]; then
  echo 'Destino recusado.' >&2
  exit 1
fi
if [[ -d '$DESTINO' ]]; then
  rm -rf '$DESTINO' 2>/dev/null || docker run --rm --user root --entrypoint rm -v /tmp:/tmp educatudo-php:latest -rf '$DESTINO'
fi
mkdir -p '$DESTINO'
rsync -a --exclude storage --exclude node_modules /opt/educatudo/backend/ '$DESTINO/'
test -f '$DESTINO/.env'
test -f '$DESTINO/vendor/autoload.php'
"

ARQUIVOS=(
  "backend/scripts/simular_resultado_ano_aberto.php|scripts/simular_resultado_ano_aberto.php"
  "backend/app/Modulos/fechamento/Services/CalculoResultadoService.php|app/Modulos/fechamento/Services/CalculoResultadoService.php"
  "backend/app/Modulos/fechamento/Services/NotaFinalSaida.php|app/Modulos/fechamento/Services/NotaFinalSaida.php"
  "backend/app/Modulos/fechamento/Services/ResultadoHomologacaoService.php|app/Modulos/fechamento/Services/ResultadoHomologacaoService.php"
  "backend/app/Modulos/fechamento/Services/LeituraCicloAnual.php|app/Modulos/fechamento/Services/LeituraCicloAnual.php"
)

echo "Enviando só os arquivos da simulação..."
for par in "${ARQUIVOS[@]}"; do
  local_rel="${par%%|*}"
  remoto_rel="${par##*|}"
  if [[ ! -f "$RAIZ/$local_rel" ]]; then
    echo "Arquivo local ausente: $local_rel" >&2
    exit 1
  fi
  "${SCP[@]}" "$RAIZ/$local_rel" "${USUARIO}@${HOST}:${DESTINO}/${remoto_rel}"
done

mkdir -p "$(dirname "$SAIDA")"
echo "Rodando a simulação de ${ANO} dentro da rede do PHP, sem trocar o código do ar..."
"${SSH[@]}" "set -euo pipefail
IMAGEM=\$(docker inspect php_app_educatudo --format '{{.Config.Image}}')
docker run --rm \
  --network container:php_app_educatudo \
  --entrypoint php \
  -v '$DESTINO':/var/www/html \
  -w /var/www/html \
  \"\$IMAGEM\" \
  scripts/simular_resultado_ano_aberto.php '$ANO'
" | tee "$SAIDA"

echo "Lista salva em $SAIDA"
