# Contratos oficiais BB incluídos
Arquivos originais fornecidos pelo usuário, preservados byte a byte. Não representam homologação.

## cobrancas — 3.2.2 (OpenAPI 3.1.1)
Arquivo: `backend/app/Modulos/bancario/Catalogo/contratos/cobrancas/v2/OpenAPI_BB_Cobrancas_v2.json`
SHA-256: `68b5f03853ab28c876ef2053c829620f6052666f883f86c34956dfe923b1522d`
Origem: https://apoio.developers.bb.com.br/apis/5?versaoApi=2&topico=18894719
Data de exportação original não confirmada.
### Hosts
- https://api.sandbox.bb.com.br/cobrancas/v2 — Servidor de Testes
- https://api.hm.bb.com.br/cobrancas/v2 — Servidor de Homologação
- https://api.bb.com.br/cobrancas/v2 — Servidor de Produção
### Operações
| Método | Caminho | operationId |
|---|---|---|
| GET | `/boletos` | `listaBoletosId` |
| POST | `/boletos` | `incluiBoletoBancarioId` |
| GET | `/boletos/{id}` | `detalhaBoletoBancarioId` |
| PATCH | `/boletos/{id}` | `alteraBoletoBancarioId` |
| POST | `/boletos/{id}/baixar` | `permitirBaixaCancelamentoId` |
| POST | `/boletos/{id}/cancelar-pix` | `cancelarPixBoletoId` |
| POST | `/boletos/{id}/gerar-pix` | `gerarPixBoletoId` |
| GET | `/boletos/{id}/pix` | `consultarPixBoletoId` |
| POST | `/convenios/{id}/listar-retorno-movimento` | `post-convenios-id-listar-retorno-movimento` |
| GET | `/boletos-baixa-operacional` | `boletosBaixaOperacional` |
| PATCH | `/convenios/{id}/ativar-consulta-baixa-operacional` | `AtivarConsultaBaixaOperacional` |
| PATCH | `/convenios/{id}/desativar-consulta-baixa-operacional` | `DesativaConsultaBaixaOperacional` |

### Segurança (declarações do contrato; conferir por operação)
```json
{
  "OAuth2-Sandbox": {
    "type": "oauth2",
    "description": "pt-BR: Com a proteção de credenciais de usuários, o OAuth 2.0 permite a recuperação segura de recursos seguros. AMBIENTE DE TESTES",
    "flows": {
      "clientCredentials": {
        "tokenUrl": "https://oauth.sandbox.bb.com.br/oauth/token",
        "scopes": {
          "cobrancas.boletos-requisicao": "Permite registrar e baixar boletos de cobrança.",
          "cobrancas.boletos-info": "Permite consultar detalhes de boletos de cobrança.",
          "cobrancas.convenio-requisicao": "Permite habilitar e desabilitar a personalização dos convênios"
        },
        "refreshUrl": "https://oauth.sandbox.bb.com.br/oauth/token"
      }
    }
  },
  "OAuth2-Homologacao": {
    "type": "oauth2",
    "description": "pt-BR: Com a proteção de credenciais de usuários, o OAuth 2.0 permite a recuperação segura de recursos seguros. AMBIENTE DE HOMOLOGAÇÃO.",
    "flows": {
      "clientCredentials": {
        "tokenUrl": "https://oauth.hm.bb.com.br/oauth/token",
        "scopes": {
          "cobrancas.boletos-requisicao": "Permite registrar e baixar boletos de cobrança.",
          "cobrancas.boletos-info": "Permite consultar detalhes de boletos de cobrança.",
          "cobrancas.convenio-requisicao": "Permite habilitar e desabilitar a personalização dos convênios"
        },
        "refreshUrl": "https://oauth.hm.bb.com.br/oauth/token"
      }
    }
  },
  "OAuth2": {
    "type": "oauth2",
    "description": "pt-BR: Com a proteção de credenciais de usuários, o OAuth 2.0 permite a recuperação segura de recursos seguros. AMBIENTE DE PRODUÇÃO.",
    "flows": {
      "clientCredentials": {
        "tokenUrl": "https://oauth.bb.com.br/oauth/token",
        "scopes": {
          "cobrancas.boletos-requisicao": "Permite registrar e baixar boletos de cobrança.",
          "cobrancas.boletos-info": "Permite consultar detalhes de boletos de cobrança.",
          "cobrancas.convenio-requisicao": "Permite habilitar e desabilitar a personalização dos convênios"
        },
        "refreshUrl": "https://oauth.bb.com.br/oauth/token"
      }
    }
  },
  "ApiKey": {
    "type": "apiKey",
    "name": "gw-dev-app-key",
    "in": "query",
    "description": "Chave da aplicação. É a developer_application_key que pode ser encontrada acessando o item Credenciais dentro da sua aplicação no Portal Developers BB."
  },
  "mutualTLS": {
    "type": "mutualTLS"
  }
}
```
Webhooks declarados: baixa-operacional

## pix — 2.10.7 (OpenAPI 3.1.0)
Arquivo: `backend/app/Modulos/bancario/Catalogo/contratos/pix/v2/OpenAPI_BB_Pix_v2.json`
SHA-256: `9a9eb678cffb604ff4de7e8c0512fe32dd36e955d2ee00afadab8846f285cfe1`
Origem: https://apoio.developers.bb.com.br/apis/28?versaoApi=2&topico=19605699
Data de exportação original não confirmada.
### Hosts
- https://api-pix.hm.bb.com.br/pix/v2 — Teste
- https://api-pix.bb.com.br/pix/v2 — Produção
### Operações
| Método | Caminho | operationId |
|---|---|---|
| GET | `/webhookcobr` | `19540528` |
| DELETE | `/webhookcobr` | `19540529` |
| PUT | `/webhookcobr` | `19540527` |
| GET | `/pix` | `19540550` |
| DELETE | `/locrec/{id}/idRec` | `19540573` |
| PATCH | `/cob/{txid}` | `19540545` |
| GET | `/cob/{txid}` | `19540546` |
| PUT | `/cob/{txid}` | `19540544` |
| DELETE | `/loc/{id}/txid` | `19540540` |
| PATCH | `/lotecobv/{id}` | `19540557` |
| GET | `/lotecobv/{id}` | `19540558` |
| PUT | `/lotecobv/{id}` | `19540556` |
| POST | `/rec` | `19540567` |
| GET | `/rec` | `19540565` |
| GET | `/pix/{e2eid}/devolucao/{id}` | `19540553` |
| PUT | `/pix/{e2eid}/devolucao/{id}` | `19540552` |
| POST | `/solicrec` | `19540569` |
| PATCH | `/cobv/{txid}` | `19540533` |
| GET | `/cobv/{txid}` | `19540532` |
| PUT | `/cobv/{txid}` | `19540548` |
| GET | `/webhook` | `19540554` |
| POST | `/locrec` | `19540572` |
| GET | `/locrec` | `19540574` |
| GET | `/webhook/{chave}` | `19540536` |
| DELETE | `/webhook/{chave}` | `19540537` |
| PUT | `/webhook/{chave}` | `19540555` |
| PATCH | `/cobr/{txid}` | `19540561` |
| GET | `/cobr/{txid}` | `19540563` |
| PUT | `/cobr/{txid}` | `19540549` |
| PATCH | `/rec/{idRec}` | `19540568` |
| GET | `/rec/{idRec}` | `19540566` |
| POST | `/loc` | `19540539` |
| GET | `/loc` | `19540538` |
| GET | `/loc/{id}` | `19540534` |
| POST | `/cobr/{txid}/retentativa/{data}` | `19540562` |
| GET | `/cobv` | `19540547` |
| GET | `/pix-bb/devolucoes` | `19540525` |
| GET | `/pix-bb/contestacoes` | `19540530` |
| POST | `/cobr` | `19540560` |
| GET | `/cobr` | `19540564` |
| GET | `/lotecobv` | `19540559` |
| POST | `/cob` | `19540542` |
| GET | `/cob` | `19540543` |
| GET | `/locrec/{id}` | `19540575` |
| GET | `/pix/{e2eid}` | `19540551` |
| PATCH | `/solicrec/{idSolicRec}` | `19540570` |
| GET | `/solicrec/{idSolicRec}` | `19540571` |
| GET | `/webhookrec` | `19540577` |
| DELETE | `/webhookrec` | `19540526` |
| PUT | `/webhookrec` | `19540576` |
| GET | `/webhooksolicrec` | `19540579` |
| DELETE | `/webhooksolicrec` | `19540531` |
| PUT | `/webhooksolicrec` | `19540578` |
| GET | `/pix-bb` | `19540541` |

### Segurança (declarações do contrato; conferir por operação)
```json
{
  "apikey": {
    "type": "apiKey",
    "name": "gw-dev-app-key",
    "in": "query",
    "description": "Chave da aplicação. É a developer_application_key que pode ser encontrada acessando o item Credenciais dentro da sua aplicação no Portal Developers BB"
  },
  "mutualTLS": {
    "type": "mutualTLS",
    "description": "A utilização da certificação mútua de certificados (mTLS) é uma exigência do Bacen, garantindo mais segurança nas transações da API Pix."
  },
  "OAuth2_Teste": {
    "type": "oauth2",
    "name": "OAuth2 homologacao",
    "flows": {
      "clientCredentials": {
        "tokenUrl": "https://oauth.hm.bb.com.br/oauth/token",
        "scopes": {
          "webhook.write": "",
          "cobr.read": "",
          "cobv.read": "",
          "webhookcobr.read": "",
          "payloadlocationrec.write": "",
          "payloadlocation.read": "",
          "cobv.write": "",
          "webhookrec.write": "",
          "cob.write": "",
          "rec.write": "",
          "webhookrec.read": "",
          "cobr.write": "",
          "solicrec.read": "",
          "lotecobv.write": "",
          "solicrec.write": "",
          "pix-bb.read": "",
          "webhooksolicrec.read": "",
          "pix.write": "",
          "payloadlocationrec.read": "",
          "payloadlocation.write": "",
          "lotecobv.read": "",
          "cob.read": "",
          "webhook.read": "",
          "pix.read": "",
          "webhooksolicrec.write": "",
          "webhookcobr.write": "",
          "rec.read": ""
        }
      }
    }
  },
  "OAuth2_Producao": {
    "type": "oauth2",
    "name": "OAuth2 producao",
    "flows": {
      "clientCredentials": {
        "tokenUrl": "https://oauth.bb.com.br/oauth/token",
        "scopes": {
          "webhook.write": "",
          "cobr.read": "",
          "cobv.read": "",
          "webhookcobr.read": "",
          "payloadlocationrec.write": "",
          "payloadlocation.read": "",
          "cobv.write": "",
          "webhookrec.write": "",
          "cob.write": "",
          "rec.write": "",
          "webhookrec.read": "",
          "cobr.write": "",
          "solicrec.read": "",
          "lotecobv.write": "",
          "solicrec.write": "",
          "pix-bb.read": "",
          "webhooksolicrec.read": "",
          "pix.write": "",
          "payloadlocationrec.read": "",
          "payloadlocation.write": "",
          "lotecobv.read": "",
          "cob.read": "",
          "webhook.read": "",
          "pix.read": "",
          "webhooksolicrec.write": "",
          "webhookcobr.write": "",
          "rec.read": ""
        }
      }
    }
  }
}
```
Webhooks declarados: nenhum objeto webhooks no nível raiz; consultar operações e callbacks.

## Regras de implementação
Usar schemas, required, enums, security e respostas de cada operação; não usar payloads ilustrativos como contrato. BolePix: verificar indicadorPix e operações gerar-pix/cancelar-pix no JSON; não criar Pix independente para o mesmo título. Confirmar escopos, mTLS, OAuth e convênio por ambiente. Não confundir sandbox de Cobranças com homologação ou teste Pix. Pix Automático reservado para fase futura.
## Pendências
Guia webhook: https://apoio.developers.bb.com.br/guias-e-tutoriais/webhook/apis-com-webhook/api-cobranca — portal retornou apenas carregamento; conteúdo não incluído. Confirmar autenticação inbound, payload, retentativas, resposta HTTP, cadastro e testes. Confirmar requisitos de certificados, OAuth, contratação e credenciais de teste. Divergências de schema/descrição devem ser registradas e esclarecidas com BB. Nenhuma chamada autenticada realizada.