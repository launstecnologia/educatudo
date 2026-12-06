# EducaConnect · integração de teste

O módulo está desligado por padrão. A entrega atual cobre vinculação manual, webhook assinado, fila de entrada, atendimento por departamento e resposta de texto dentro da janela. Os workers usam o PHP do monólito.

## Preparar um ambiente de homologação

1. Regenerar o autoload do Composer após instalar esta versão. Conferir extensões PDO MySQL, cURL, mbstring e sodium no PHP CLI e no PHP-FPM.
2. No painel de migrations, aplicar a migration Master e a migration da escola com prefixo `2026_12_04_educaconnect`. Em seguida, aplicar a migration de tenant `2026_12_05_educaconnect_transferencias.sql`. Usar uma escola de teste. O rollback de cada migration remove suas tabelas e seus dados.
3. Configurar no ambiente do PHP-FPM e dos workers os valores abaixo. A chave de proteção precisa ser a mesma nos dois processos. Preservá-la no gerenciador de segredos para que backups continuem recuperáveis.

| Variável | Valor |
|---|---|
| `EDUCACONNECT_APP_SECRET` | App Secret do aplicativo de teste Meta |
| `EDUCACONNECT_TOKEN_VERIFICACAO` | Segredo aleatório escolhido para a verificação inicial do callback |
| `EDUCACONNECT_CHAVE_V1` | 32 bytes aleatórios em Base64, gerados no ambiente de destino |
| `EDUCACONNECT_GRAPH_VERSAO` | Versão Graph configurada para a integração, padrão `v27.0` |

4. Habilitar EducaConnect nos módulos da escola pelo Master. No admin, abrir **EducaConnect → Configurar WhatsApp**. Vincular uma conta de mensagens e o identificador do número de teste usando um token autorizado para os ativos. O backend consulta os números na Graph e protege o token antes de gravá-lo. A consulta manual cobre os primeiros 100 números da conta.
5. No aplicativo Meta, configurar o callback HTTPS no domínio Master, caminho `/api/webhooks/educaconnect`, com o mesmo token de verificação. Habilitar o campo `messages` no painel Meta. No EducaConnect, acionar **Assinar eventos da conta na Meta** no número vinculado. A ação solicita a assinatura do aplicativo para a conta inteira. Validar o registro do número no painel Meta quando aplicável. A vinculação manual no admin valida a titularidade do número e não executa essas operações externas.
6. Cadastrar o primeiro departamento e atribuir os administradores escolares autorizados. Novas mensagens vão ao departamento de menor ID. A escola administra as permissões independentes no cadastro de perfis.
7. Agendar `php backend/cron/educaconnect_receber.php` e `php backend/cron/educaconnect_enviar.php` no ambiente de teste. O segundo comando envia mensagens enfileiradas para a Cloud API. Habilitá-lo somente com o número de teste autorizado.
8. Com um interlocutor de teste autorizado, iniciar a conversa pelo WhatsApp, executar o consumidor de entrada, abrir a conversa no admin, assumir, responder e conferir a entrega pelo webhook. A página atual atualiza por recarga. Guardar como evidência apenas identificadores mascarados, horários e estados.

## Verificações e recuperação

Uma assinatura inválida recebe 403. Sem persistência durável o callback recebe 503. O consumidor verifica conta, número, escola e flag. Lotes desconhecidos ficam em quarentena. Reprocessamento respeita a unicidade dos IDs de provedor. O operador deve investigar lotes em falha e respostas em `unknown` ou `sending` antes de qualquer reenvio. A desativação da escola bloqueia a interface e as próximas tentativas de despacho. Para interromper o recebimento no Master, desabilitar o callback no aplicativo de teste.

## Aceites em aberto

Homologação de envio e recepção com sandbox oficial, Embedded Signup, reconexão e revogação, WebSocket autorizado, mídia privada, templates, orçamento, conciliação, quotas e saúde no Master. Abertura para piloto depende desses aceites.

Referência do gateway de assinatura: [Meta, subscribed_apps](https://developers.facebook.com/docs/graph-api/reference/whats-app-business-account/subscribed_apps).

## Alternativa de homologação por QR

O conector usa uma instância Evolution API v2 dedicada, previamente provisionada com suporte a aparelhos vinculados. Configure no servidor de homologação:

| Variável | Uso |
|---|---|
| EDUCACONNECT_QR_URL | Origem HTTPS da Evolution |
| EDUCACONNECT_QR_ESCOLA | ID da escola de teste |
| EDUCACONNECT_QR_INSTANCIA | Nome da instância dedicada |
| EDUCACONNECT_QR_CHAVE | Chave autorizada nessa instância |
| EDUCACONNECT_QR_CONTATO | Telefone do interlocutor de teste, com país e DDD, somente dígitos |
| EDUCACONNECT_QR_WEBHOOK | Segredo aleatório de pelo menos 32 caracteres |

Use APP_ENV=development no ambiente dedicado de homologação para o PHP web e CLI. Com o módulo habilitado, abra a configuração da escola e escolha **Consultar conexão ou gerar QR**. Escaneie com o aparelho de teste. Na instância Evolution, configure o evento MESSAGES_UPSERT para o callback HTTPS no host Master, caminho `/api/webhooks/educaconnect-teste`, com o cabeçalho `X-EducaConnect-Teste` contendo o segredo do webhook. Use a URL fixa, com eventos por URL desabilitados. Mensagens individuais de texto do contato configurado entram na fila da escola. As respostas saem pelo worker de envio. Para encerrar a sessão, desvincule o aparelho no WhatsApp e remova a configuração de teste. Em produção o conector permanece desabilitado.
