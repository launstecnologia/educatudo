# Guia do responsável — App Educa (rascunho)

> **Rascunho** alinhado às telas do Flutter (fases 5–10). Textos e prints finais dependem da API central (`/api/app/v1`) e da publicação nas lojas. Não distribuir antes de validar com a escola piloto.

## O que é o App Educa

Um único aplicativo para acompanhar **todos os seus filhos, em todas as escolas** que usam o EducaTudo. Você cria uma conta uma vez e vincula cada escola. Dentro de cada escola, o app assume as cores e o logo dela.

## 1. Criar a conta

1. Abra o app e toque em **Criar conta**.
2. Informe nome, e-mail e uma senha de pelo menos 8 caracteres.
3. Leia e aceite os termos de uso e a política de privacidade.
4. Se a escola ou a plataforma exigir confirmação, confirme o e-mail e depois toque em **Já tenho conta**.

Esqueceu a senha? Em **Entrar**, toque em **Esqueço minha senha** e siga o link enviado por e-mail.

> A conta do App Educa é só sua. Ela não substitui o CPF e a senha que a escola já deu a você; esses dados servem para **confirmar o vínculo** com cada escola.

## 2. Vincular uma escola

Em **Meus filhos**, toque em **Vincular escola** e escolha uma das formas:

| Forma | Quando usar |
|---|---|
| **Código da escola** | A escola informou um código (ex.: `COLEGIO123`). |
| **QR Code** | A escola mostrou um QR Code. Toque em **Ler QR Code** e permita a câmera. |
| **Link de convite** | Você recebeu um link por mensagem. Ao tocar, o app abre direto na escola (cole o link no campo de código se ele abrir no navegador). |

O app mostra o nome e o logo da escola para você conferir. Depois confirme o vínculo:

- **CPF e senha da escola** — os mesmos do portal da família daquela escola; ou
- **Convite** — basta aceitar.

A senha da escola é enviada só para confirmar o vínculo e **não fica salva no aparelho**.

Se a escola não aparecer ou o vínculo for recusado, confira o código e o CPF com a secretaria. A escola precisa ter liberado o App Educa.

## 3. Meus filhos e escolas

A tela **Meus filhos** lista cada escola vinculada com os alunos que você acompanha nela. Toque em um aluno para abrir a página inicial dele.

O app lembra o último aluno escolhido e abre direto nele na próxima vez. Para trocar:

- toque no seu avatar na página inicial → **Escola** (troca de escola) e a linha de alunos (troca de aluno); ou
- **Meus filhos e escolas** no mesmo menu.

## 4. Identidade visual da escola

Ao entrar em uma escola, o app usa as cores dela. Telas da sua conta (entrar, criar conta, Meus filhos, vincular escola) sempre mantêm o visual do App Educa. Algumas telas ainda não acompanham 100% as cores da escola; isso será ajustado aos poucos.

## 5. Funcionalidades

Notas, boletim, agenda, comunicados, ocorrências, financeiro e demais módulos são os mesmos do aplicativo da escola. Cada escola decide o que libera; o que não estiver liberado não aparece.

## 6. Sair e privacidade

**Perfil → Sair** encerra a sessão neste aparelho e esquece a escola/aluno lembrados. Para excluir a conta e os dados, use a opção prevista na política de privacidade (fase de LGPD — ainda não implementada no app).

## Problemas comuns

| Sintoma | O que fazer |
|---|---|
| "E-mail ou senha inválidos" | Use **Esqueço minha senha**. |
| Sessão expirou e voltou para a tela inicial | Entre de novo; seus vínculos continuam salvos na conta. |
| QR Code não abre a câmera | Permita a câmera nos ajustes do aparelho ou digite o código. |
| Link de convite abriu no navegador | Copie o link e cole no campo de código em **Vincular escola**. |
| Não vejo um filho | Peça à escola para conferir o vínculo do seu CPF com o aluno. |
