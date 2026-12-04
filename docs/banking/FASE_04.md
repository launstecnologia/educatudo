# Fase 04 — OAuth do Banco do Brasil em sandbox

O teste de conexão da integração sandbox do Banco do Brasil troca client id e client secret pelo token no endereço que o contrato declara: `https://oauth.sandbox.bb.com.br/oauth/token`. O fluxo é o `clientCredentials` do esquema `OAuth2-Sandbox`, com os três escopos de cobrança. O corpo leva só `grant_type` e `scope`. A app key fica no cofre: o contrato coloca `gw-dev-app-key` na query da API, e esta fase não chama essa API.

O token vai para o Redis com TTL menor que `expires_in` (60 segundos de margem, ou 1 segundo quando a expiração é curta). A chave é um hash de escola, integração, versão da credencial e escopos. Outra versão de credencial não reutiliza o token. Uma trava impede duas trocas ao mesmo tempo. Homologação e produção não abrem HTTP. A API `api.sandbox.bb.com.br` também não é chamada.

TLS com verificação de certificado do servidor, sem seguir redirecionamento. O esquema `mutualTLS` do contrato não informa URL de token, então esta chamada não envia certificado de cliente. O access token não volta para a tela nem para o log. Nenhuma cobrança é emitida. Sandbox continua sem quitar recebível.

O Asaas da escola segue sem HTTP. O checkout e o Asaas da plataforma não mudaram.
