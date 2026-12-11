# Educa · regras do projeto para o Claude Code

Este arquivo é lido em toda conversa. Ele substitui a regra `correcao-definitiva` do Cursor.
O domínio de notas está na skill `dominio-notas`, que carrega sozinha quando o assunto é nota, frequência, situação, conselho ou documento.

## Onde estão as coisas

- **Este repositório:** o código da plataforma.
- **Especificações:** repositório `educa-especificacoes`, clonado ao lado deste (`../educa-especificacoes/`; o caminho exato está em `.claude/settings.local.json`).
  - `ESTADO.md`: o item da vez e o que está esperando quem. **Leia antes de começar.**
  - `relatorio-unico-lucas.md`: o que corrigir, em blocos e na ordem.
  - `oraculo/`: o esperado de nota, situação e frequência, calculado pela regra. **O esperado nunca vem da tela.**
  - `embarque/`: a especificação da seção Embarque Educa.
  - `retornos/`: conferências na tela, pareceres e as respostas de cada item.
- **Comandos:** `/corrigir-item <n>` (o ciclo inteiro de um item) e `/revisar-correcao` (o checklist do diff antes do commit).

## Como rodar o projeto e os testes

O backend é PHP (PHPUnit 9) e fica em `backend/`. Os testes usam SQLite em memória e não precisam de banco nem de `.env`.

- Instalar dependências: `cd backend && composer install`
- Suíte inteira: `cd backend && vendor/bin/phpunit` (o mesmo que `composer test`)
- Um arquivo de teste: `cd backend && vendor/bin/phpunit tests/EscalaNotaTest.php`
- Um teste só: `cd backend && vendor/bin/phpunit --filter 'NomeDaClasseTest::testNomeDoMetodo'`
- Testes de tela (Playwright, `tests/*.spec.ts` na raiz) precisam do sistema rodando: `npm install && npx playwright test tests/<arquivo>.spec.ts`

Estado em 2026-12-10, na `origin/main`: 911 testes, com 11 falhas e 1 erro já existentes, em Ata completa, Catálogo de documentos, Título herdado do boletim, Ciclo acadêmico, Campos do editor e EducaMail OCI. Antes de dizer que um teste quebrou por causa do seu diff, compare com essa lista.

## Segurança

- Nunca escrever no banco de produção nem ler credenciais de produção. Simulação de deploy é feita numa **cópia**.
- Exceção (autorizada pelo Lucas em 2026-12-11): **consultas só de leitura (SELECT)** em produção, por SSH na VM `proxy` (`ubuntu@147.15.71.95`), com `mysql --defaults-file=~/.my-claude.cnf` (usuário `claude_leitura`, só SELECT e SHOW VIEW). Nada de escrita, DDL ou credencial de admin.
- Deploy e push são do Lucas. O Claude não faz deploy e só faz push quando o Lucas pede.
- Um item por branch (`item-<n>-<assunto>`), com commits pequenos.
- Não mexer no que o relatório lista em "O que NÃO mexer": notas lançadas, forma de lançar, o que já passou na regressão e turmas homologadas sem retificação registrada.
- Nada do Bloco 5 sem proposta aprovada. Campo novo nasce com o padrão de hoje.

## Correção definitiva (todo bug e toda melhoria)

Estes erros já aconteceram neste projeto e são proibidos:
- **Corrigir o exemplo, não a regra.** A ficha ficou "Média = MA" porque o relatório de 2020 só tinha esse caso. Quebrou em 2019, com Recuperação Final.
- **Corrigir uma tela, não o padrão.** "Turma sem ano" foi corrigida em Documentos e continuou no modal de faltas, no calendário e na grade por Excel.
- **Corrigir o dado, não o código.** O RA foi renumerado por SQL sem provar que a próxima importação já sai certa.

### Antes de editar
1. **Caminho real.** Parta da URL da tela: rota → controller → service/query → view/JS. Cite o arquivo e a função que produzem o valor visto.
2. **Causa raiz em uma frase.** Se a frase descreve um caso particular ("quando é 2020", "quando é o Rafael"), ainda não é a causa.
3. **Regra geral escrita** antes do código, valendo para qualquer ano, turma, aluno e organização (bimestre, trimestre, semestre).
4. **Varredura do padrão.** Procure **todos** os lugares com a mesma consulta, filtro, cálculo, rótulo ou enum. Liste-os. Corrija todos, ou diga por que um não se aplica.
5. **Fonte única.** Valor que aparece em mais de uma tela ou documento (boletim, fechamento, ficha, histórico, ata, conselho, portal, app) vem de **uma função/serviço só**. Não reimplemente o cálculo na view, no PDF ou no JS.

### Ao corrigir
6. **Sem atalho:** nada de `if` por ano, id, nome de aluno, turma ou tenant; nada de CSS/JS escondendo o que o servidor manda errado; nada de filtrar só no front; nada de texto fixo onde existe dado ("Bimestre" numa regra trimestral).
7. **Componentes reutilizáveis:** seletor de turma com ano, busca de componente pela matriz da turma, rótulo de período pela organização do ano, tradução de enum. Cada um é **um** helper usado em todas as telas.
8. **Dados existentes:** script de dados só **junto** com a correção do código e com um teste que cria dado **novo** pelo mesmo caminho da tela. Script sozinho = item não entregue.
9. **Padrão inteligente:** quando o relatório traz um 💡, implemente o comportamento geral, não a frase literal.

### Testes obrigatórios
10. O teste **falha antes e passa depois**. Guarde as duas saídas.
11. No mínimo dois cenários: (a) o caso exato do relatório; (b) um caso **diferente** que exercita a regra geral (outro ano, outra organização de período, com e sem recuperação, com RF, com conselho). A Escola Modelo (`oraculo/escola-modelo/`) é o cenário (b) padrão.
12. Cálculo de nota, frequência ou situação: teste de consistência com o **mesmo aluno** em todas as saídas, comparado com o **oráculo** (concordar entre si não basta).
13. A prova na tela é feita num ano **diferente** do usado no teste, ou num ano limpo.

### Ao responder
14. Nunca escreva "feito", "corrigido" ou "resolvido" sem teste passando **e** valor conferido na tela depois do deploy. Sem isso: **NÃO VERIFICADO**, com o motivo.
15. Formato de cada item: caminho real · causa raiz · regra geral · varredura · fonte única · testes (a) e (b) · script de dados + teste de dado novo · valor na tela · status.
16. Rode a seção "Regressão" do relatório inteira, não só o item mexido.
17. A resposta vai para `../educa-especificacoes/retornos/AAAA-MM-DD-item-<n>-resposta.md`, com commit no repositório de especificações. O push é do Lucas.
