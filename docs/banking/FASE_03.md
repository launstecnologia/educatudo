# Fase 03 — A escola escolhe o banco

Tela no financeiro da escola e catálogo no master. Sem OAuth, sem HTTP e sem emissão de cobrança. O checkout do EducaShop e o Asaas de faturamento da plataforma não mudaram de comportamento.

## O que a escola vê

`/admin/finance/bancario`, dentro do módulo opcional `bancario`.

O assistente grava instituição, ambiente, beneficiário, conta, credenciais, modalidades e deixa a integração em rascunho. Banco do Brasil e Asaas são as instituições da tela. O simulado não aparece e não ativa em produção.

Credenciais entram no cofre AES-256-GCM (`BANCARIO_ENCRYPTION_KEY`) e não voltam para o HTML, a listagem nem o log. Campo vazio na edição mantém o segredo já gravado. A tela não pede token de acesso e não recebe certificado.

O teste de conexão do Banco do Brasil e do Asaas responde que a comunicação fica para a fase seguinte e registra que nenhuma cobrança foi emitida. Ativar produção exige o checkbox. Sandbox e homologação também não quitam recebível.

Rotas de mensalidade, EducaShop e avulsa apontam para a integração da escola. Sem rota, o núcleo continua sem escolher banco. O perfil de cobrança só guarda desconto, multa e juros.

## Master

`/master/bancario` lista o catálogo e o mapa `uuid → escola`, sem segredo. A migration `2026_12_05_bancario_asaas_catalogo_master.sql` inclui o Asaas da escola e fica depois de `2026_12_04_bancario_nucleo_master.sql` na ordem alfabética do lote. `asaas_master_config` permanece o faturamento do EducaTudo.

## Permissões

O prefixo mais longo separa ver, credenciais, teste, ativação, rotas, perfis e logs. Cobranças, conciliação, devoluções e webhooks entram na matriz para as fases seguintes, ainda sem tela. Quem já tem o financeiro escolar recebe essas chaves enquanto o perfil não as gravar explicitamente desligadas.

## Fora desta fase

OAuth e HTTP do Banco do Brasil, adaptador HTTP do Asaas, boleto, webhook, baixa no financeiro e mudança do checkout. A migration não foi aplicada no banco da aplicação.
