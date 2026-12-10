---
description: Ciclo completo de um item do relatório único (plano sem editar → teste que falha → fonte única → varredura → regressão → resposta)
argument-hint: <número do item, ex.: 1 ou 0-B>
---

# Item $ARGUMENTS

## Leia primeiro (no repositório de especificações, `../educa-especificacoes/`)
1. `ESTADO.md`: confirme que o item $ARGUMENTS é o da vez e veja o que ficou combinado para ele.
2. `relatorio-unico-lucas.md`: a seção "ITEM $ARGUMENTS" inteira (Onde, Visto, Esperado, Regra geral, Testes), mais "O que NÃO mexer", "Teste de consistência" e "Regressão".
3. `retornos/`: os arquivos que citam o item $ARGUMENTS (procure por "Item $ARGUMENTS"). O mais recente manda sobre o relatório.
4. Se o item toca nota, frequência, situação, conselho ou documento, siga a skill `dominio-notas`.

Antes de tudo, rode `git -C ../educa-especificacoes pull` para ler a versão mais nova.

## FASE 1: plano, SEM editar nenhum arquivo
Responda, nesta ordem:
1. **Caminho real** a partir da URL da tela: o arquivo e a função que produzem o valor visto.
2. **Causa raiz** em uma frase, sem citar aluno, turma, id ou ano.
3. **Regra geral** que o código deve seguir, para qualquer ano, organização de período e escola.
4. **Varredura:** todos os lugares do projeto que fazem a mesma conta, consulta, filtro, rótulo ou enum (lista de arquivo:função).
5. **Fonte única:** qual função passa a produzir o valor, e quem passa a ler dela.
6. **Testes:** (a) o caso do relatório; (b) um cenário diferente (Escola Modelo ou outro ano), com o esperado tirado do oráculo.
7. **Dados existentes:** se algum dado precisa mudar, o script e o teste de dado novo. Turma homologada não muda sem plano de retificação aprovado pelo Matheus.
8. **O que os retornos pediram** para este item, ponto a ponto, e como o plano cobre cada um.

**Pare aqui e espere o Lucas aprovar o plano.** Se ele pedir mudanças, refaça o plano.

## FASE 2: implementar o plano aprovado
1. Crie a branch `item-$ARGUMENTS-<assunto>`.
2. Escreva os testes (a) e (b) primeiro. Rode e mostre que **falham**.
3. Corrija na fonte única e em todos os lugares da varredura.
4. Rode os testes do item, o teste de consistência e a regressão. Mostre as saídas.
5. Rode `/revisar-correcao` e resolva o que ele apontar.
6. Faça commit (mensagem: `item $ARGUMENTS: <causa raiz em poucas palavras>`). **Sem push e sem deploy:** isso é do Lucas.

## FASE 3: resposta
Escreva `../educa-especificacoes/retornos/<data de hoje AAAA-MM-DD>-item-$ARGUMENTS-resposta.md` com:
- caminho real · causa raiz · regra geral · varredura (cada lugar: corrigido ou "não se aplica porque…") · fonte única · testes (a) e (b) com as saídas antes e depois · script de dados + teste de dado novo · hash do commit;
- **Valor na tela:** em branco até o Lucas fazer o deploy e conferir. Status **NÃO VERIFICADO** até lá;
- o que ficou de fora e por quê.

Faça commit desse arquivo no repositório de especificações (`git -C ../educa-especificacoes add retornos/ && git -C ../educa-especificacoes commit -m "retorno item $ARGUMENTS"`). O push é do Lucas.
