# EducaMail — guia da escola

Menu **E-mail (EducaMail)** no painel admin (`/admin/educamail`). Aparece só quando a plataforma habilita o módulo para a escola.

## Permissões (Perfis de permissão)

| Chave | Libera |
|---|---|
| `educamail_consultar` | Ver configuração, histórico e auditoria |
| `educamail_configurar` | Modalidade, remetentes, teste, ativar/desativar (configuração sensível: diretor/dev) |
| `educamail_modelos` | Editar modelos, prévia e envio de teste |
| `educamail_supressoes` | Supressões e consentimentos |
| `educamail_campanhas` | Criar e operar campanhas |
| `educamail_aprovar` | Aprovar campanhas de outras pessoas |
| `educamail_reprocessar` | Reprocessar ou cancelar mensagens da fila |
| `educamail_exportar` | Exportar o histórico em CSV (contém e-mails completos: conceda só a quem precisa) |

## Configuração

1. Escolha a modalidade:
   - **Endereço da plataforma**: informe o nome (`secretaria`, por exemplo) — vira `nome@<domínio compartilhado>`.
   - **Domínio próprio**: informe o domínio, publique os registros DNS exibidos (SPF, DKIM, return path se houver, DMARC sugerido) e clique em "Verificar". A verificação também roda sozinha a cada poucos minutos.
   - **SMTP próprio**: host, porta, segurança (STARTTLS ou TLS), usuário e senha. Servidor sem TLS ou em rede interna é recusado.
2. **Remetentes por departamento** (geral, financeiro, secretaria, pedagógico, matrículas, marketing): nome exibido e endereço de resposta.
3. **Enviar teste** para um endereço que você controla (limite de testes por hora). Com o teste aceito, "Ativar".
4. Ativo: todos os e-mails automáticos da escola (recuperação de senha, cobrança, matrícula, assinatura) passam pelo EducaMail. "Desativar" volta ao envio anterior na hora.

## Modelos

Modelos padrão por evento (recuperação de senha, cobrança, matrícula…). Editar cria nova versão; "Restaurar padrão" volta ao original. A prévia usa dados fictícios. "Enviar teste para mim" respeita o limite de testes por hora.

## Histórico

Cada mensagem com estado (na fila, adiada, aceita pela OCI, entregue ao servidor do destinatário, bounce, suprimida, incerta, falha), tentativas e eventos. "Aceita" não é "entregue": a confirmação vem dos logs da OCI alguns minutos depois. Mensagens **incertas** só são reprocessadas com confirmação explícita (podem duplicar).

## Supressões e consentimentos

Endereços que não recebem e-mail (bounce, reclamação, descadastro, manual). Descadastro de campanha não bloqueia e-mails transacionais (senha, cobrança). Consentimentos registram a base legal para campanhas.

## Campanhas

Rascunho → (aprovação, se exigida) → agendada → enviando → concluída; pode pausar, retomar e cancelar. Público: responsáveis, alunos, professores e equipe, com filtro por turma. O público é congelado ao iniciar; ficam de fora endereços inválidos, suprimidos e — se a base legal for consentimento — quem não consentiu. Toda campanha leva link de descadastro. Quem criou ou editou por último não aprova a campanha (exceto diretor). O envio de teste vai só para o seu e-mail de cadastro. Público acima de 50.000 endereços pausa a campanha: filtre por turma.

Quem não tem `educamail_configurar` entra pelo menu **Comunicação › E-mail da escola** (histórico, modelos ou supressões, conforme a permissão).
