# Esteira de Matrícula

| | |
|---|---|
| Status | Em implementação |
| Data | 2026-12-01 |
| Módulo | `backend/app/Modulos/matricula/` |
| Feature gate | `processo_matricula` (já existente) |

## Objetivo

Esteira contínua de captação até a matrícula operacional: visita → reserva (OTP interno) → ficha/docs → análise → contrato (OTP interno) → efetivação (aluno + responsáveis + `matricula`).

## Decisões

1. Nome na UI: **Esteira de Matrícula** (`/admin/matricula/esteira`).
2. Assinatura do termo e do contrato na esteira: **assinador interno com OTP por e-mail**. ZapSign permanece no fluxo legado e fica para integração futura na esteira.
3. Processos novos da esteira usam `fluxo = 'esteira'`; processos antigos ficam em `fluxo = 'legado'`.
4. Kanban React (ilha Vite) no admin; demais telas PHP + Tailwind do design system.
5. Sem `tenant_id` / `WHERE escola_id` — isolamento por banco PDO.
6. Tabela do processo: `matricula_processos` (não `enrollment`).

## Colunas do Kanban

| Coluna | Estados esteira |
|---|---|
| Visita | `visita_registrada`, `aguardando_aprovacao` |
| Reserva | `termo_enviado`, `vaga_reservada` |
| Ficha | `ficha_em_preenchimento`, `pendencia_familia` |
| Análise | `em_analise` |
| Contrato | `contrato_em_revisao`, `contrato_enviado`, `assinado_familia`, `contrato_assinado` |
| Efetivada | `matricula_efetivada` |

Terminais (filtro Encerrados): `reserva_expirada`, `desistencia`, `nao_aprovada`, `cancelada`.

## Handoff

Em `matricula_efetivada`, `MatriculaEfetivacaoService` cria/atualiza aluno, vincula responsáveis, cria `matricula` ativa na turma e grava `matricula_id` / `efetivado_em` no processo. Idempotente.

## Reserva (após a visita)

Ao enviar o termo (`visita_registrada` → `termo_enviado`):

1. Gera **PIX da entrada** a partir do item `matricula` do plano (BR Code com `config_layout.pix_chave` ou CNPJ da escola).
2. Envia o termo por **e-mail** (OTP interno) incluindo o PIX copia e cola.
3. Envia/prepara **WhatsApp** (Evolution se configurado; senão botão `wa.me` na ficha).

Baixa manual: **Marcar como pago** na ficha. Gateway Asaas da escola continua fora do MVP.

## Fora de escopo (MVP)

- WhatsApp / SMS para OTP (só e-mail; WhatsApp leva o link do termo)
- Cobrança Asaas / conciliação automática do PIX
- App Flutter
- Rematrícula por campanha migrada para a esteira
- ZapSign na esteira (futuro)

## Critérios de aceite

- Visita chega a efetivada só por transições válidas.
- Drag inválido no Kanban → 422.
- OTP errado 5× bloqueia; reenvio com cooldown.
- Reserva vencida libera vaga (cron).
- Efetivar duas vezes não duplica aluno/matrícula.
- Fluxo legado + ZapSign continuam intactos.
