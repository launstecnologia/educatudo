# Checklist de aceite
- [ ] Inventário do financeiro e tenancy aprovado; OpenAPI BB versionada e contratos conferidos.
- [ ] Duas escolas com credenciais distintas e múltiplas contas na mesma escola.
- [ ] Sandbox isolado de produção; conexão validada sem cobrança real.
- [ ] Renovação concorrente de tokens e rotação de certificados testadas.
- [ ] Boleto e BolePix válidos; Pix imediato/com vencimento quando contratado.
- [ ] Desconto, juros, multa, arredondamento e vencimento validados.
- [ ] Emissão sob demanda, mensal, antecipada e lote; concorrência não duplica cobrança.
- [ ] Timeout após registro não causa reemissão; recuperação por consulta.
- [ ] Webhook autêntico, duplicado, adulterado, fora de ordem e replay testados.
- [ ] Baixa automática única; conciliação sem webhook; divergência e pagamento duplicado tratados.
- [ ] Cancelamento confirmado, pagamento tardio e devolução testados.
- [ ] IDOR entre escolas, responsáveis e contas; RBAC e CSRF testados.
- [ ] Segredos não aparecem em respostas, logs, dumps ou frontend; SSRF bloqueado.
- [ ] Rate limit, indisponibilidade, DLQ e reprocessamento testados.
- [ ] Provider simulado adicionado sem alterar núcleo financeiro.
- [ ] Regressão do financeiro existente, migrations e rollback testados.
- [ ] Homologação bancária real documentada separadamente dos mocks.
- [ ] Piloto de produção autorizado e conciliado antes da expansão.

## Gate específico Fase 02
- [ ] Tenant sem escola_id; isolamento entre dois tenants e três ambientes; mock proibido em produção.
- [ ] Roteamento explícito por finalidade, múltiplas contas do mesmo banco, título preserva integração original.
- [ ] Asaas master, checkout e baixa manual sem regressão.
- [ ] AES-GCM com AAD, rotação, segredos write-only; testes de adulteração.
- [ ] Concorrência e unicidade entre integrações; unknown não reemite; pagamentos divergentes preservados.
- [ ] Fila persistente, lease expirado, DLQ e recuperação; sem dependência IA.
- [ ] Migrations locais master/tenant e rollback testados; sem chamadas reais.
- [ ] Nenhum evento de teste altera estoque, pedido, ledger ou recebível real.
- [ ] Relatório de testes e pendências; aprovação antes da fase 03.
