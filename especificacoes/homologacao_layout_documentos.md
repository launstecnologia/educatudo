# Layout de documentos | homologação parcial de 03/12/2026

Colégio Horizonte · Helena Horizonte · Desenvolvedor · 6º Ano A · 2026. Somente interface do Chrome. Os links de prévia exigem sessão e podem regenerar o conteúdo. Não são cópias imutáveis.

## Registro de execução

|Caso|Resultado observado|
|---|---|
|01 🟢 Acesso|Master → Usuários → Entrar como Helena, painel da escola correta|
|02 🟢 Modelo em branco|Modelo 93 com blocos Boletim e Assinaturas|
|03 🟢 Persistência básica|Nome e blocos presentes após recarga. Salvando e Salvo automaticamente visíveis|
|04 🟢 Seleção acadêmica|Regra Fundamental II, turma e Tiago selecionáveis|
|05 🟢 PDF do boletim|Uma página inspecionada, oito componentes, quatro bimestres, faltas e assinaturas|
|06 🔴 Orientação|LD-01|
|07 🟠 Média anual|AC-01|
|08 🟠 Categoria|LD-02|
|09 🟢 Histórico predefinido|Modelo 94 salvo a partir do Espírito Santo, PDF com duas páginas|
|10 🟢 Identificação de Bento|Nome, 2026, 6º Ano A e Matutino na primeira página|
|11 🔴 Coerência do histórico|HD-01|
|12 ⚪ Verso|Miniatura com grade e assinaturas. O leitor permaneceu em 1/2 nas tentativas de navegação|

11 executados, 7 aprovados, 2 reprovados, 2 inconsistências abertas, 1 bloqueado. Dois modelos experimentais e dois PDFs de prévia. Nenhuma emissão oficial validada.

## Prioridades e critérios de aceite

### HD-01 · crítica · histórico · editor e PDF

Abrir o predefinido Espírito Santo, selecionar Bento em 2026 no 6º Ano A e abrir o [PDF, página 1](http://horizonte2026.localhost/admin/modelos-documentos/94/preview?turma_id=50&aluno_id=475&fonte_tipo=demonstrativo&t=1796347101715). O texto declara conclusão do 6º Ano do Ensino Médio enquanto a grade mostra CURSANDO. Cabeçalho estadual do ES e endereço de Ribeirão Preto/SP. Impedir declaração de conclusão sem resultado compatível e alertar sobre etapa e rede incompatíveis. Validar com um cursando e um concluinte. A escolha do predefinido influencia o conteúdo. Causa interna não comprovada.

### AC-01 · prioridade crítica de investigação · boletim

No [PDF de Tiago, página 1](http://horizonte2026.localhost/admin/modelos-documentos/93/preview?turma_id=50&aluno_id=492&regra_academica_id=30&fonte_tipo=layout&demonstrativo_id=9&boletim_id=9&t=1796347056326), todas as linhas mostram 0,0 / 0,0 / 8,0 / 8,0 e MA/MF 4,0. A média simples dos valores impressos é 4,0. A dos lançamentos informados pelo solicitante é 8,0. Confrontar origem, vínculo dos períodos, ausência versus zero e regra de fechamento antes de corrigir. Não se confirmou 5,3 nesta execução. A folha não identifica o estudante e exibe Diretor(a) Exemplo. Exigir conferência de identificação e signatários antes do uso.

### LD-01 · alta · boletim · propriedades da página

No modelo 93 com bloco Boletim, selecionar regra Fundamental II e Tiago, escolher A4 Retrato, salvar, ver resultado e voltar. O PDF acima saiu horizontal e o seletor voltou a Paisagem. Esperado preservar a escolha ou explicar a restrição antes de salvar. Testar orientação após atualização da grade, recarga e impressão. Não foi isolado qual passo redefiniu a orientação.

### LD-02 · média · biblioteca

Novo modelo na aba Documentos oficiais abriu com categoria oficial no endereço. Após salvar, o 93 apareceu em Todos como Outros modelos, ativo e horizontal. Mostrar categoria e estado antes de salvar. O menu consultado ofereceu Editar e Excluir, sem Duplicar. Incluir cópia independente e separar rascunho de publicação.

## Cobertura restante

Não localizados como modelos ativos separados na listagem consultada — ata de conselho, relatórios específicos de notas e frequência e boletim explicitamente bimestral. Há relatório acadêmico genérico, ata completa e demonstrativo por período. Não se conclui ausência funcional.

⚪ Fora da contagem, ainda sem execução completa — demais modelos, boletins B e C, identificação institucional, controles de edição e IA, validação cruzada dos cadastros, histórico original de Bento pela ficha, fechamento de Tiago, lote, comparação visual integral, versões, concorrência, recuperação, auditoria, desempenho e resoluções. Sem amostra suficiente para notas de 0 a 100 nas 14 dimensões. Não liberar os dois modelos para uso oficial.

## Rodada adicional — declarações e papel timbrado

Os totais iniciais referem-se à primeira rodada. Mais dois modelos salvos, ambos localizados em Outros modelos apesar da criação na aba Declarações. Quatro modelos ao todo.

🟢 Matrícula 95 e frequência 96 — criação em branco e geração de prévias de uma página antes do fundo. Trocar Alice por Bento na frequência atualizou nome e RA. O percentual 95,0% apareceu para ambos, sem validação contra o diário. A unidade aparece como Matriz e o signatário como Secretário(a) Exemplo. Conferir configuração antes de emitir.

🔴 LD-03 · alta · declaração de matrícula 95 · impressão do fundo

Abrir [editor](http://horizonte2026.localhost/admin/modelos-documentos/95/editor), anexar timbrado-horizonte.png como imagem de referência, marcar Imprimir a imagem no PDF, salvar, selecionar Alice e abrir o [PDF](http://horizonte2026.localhost/admin/modelos-documentos/95/preview?turma_id=50&aluno_id=474&fonte_tipo=demonstrativo). Na tela, texto e arte ocupam a mesma folha. No Chrome, página 1 apenas com logo, marca-d’água e rodapé, página 2 apenas com a declaração. Reproduzido com e sem herança e com margens de 15 mm, zeradas e de 40 mm no topo e 20 mm nas demais bordas. Esta última configuração persistiu após recarga. Causa interna não comprovada. Garantir que o fundo não consuma espaço no fluxo de impressão. Aceite — uma única página A4 com texto selecionável sobre a arte, abaixo da faixa e sem invadir o rodapé.

🟡 Usabilidade — indicar quando o editor está mostrando exemplos temporários, permitir duplicar declarações e exibir a categoria de destino antes de salvar. O preenchimento interno do bloco voltou a zero na matrícula após recarga. Não confundir esse ajuste com a margem da página.

## Correções locais e reteste de 03/12/2026

Esta rodada substitui os diagnósticos anteriores nos cenários indicados. Não houve publicação em produção, alteração das notas de origem nem homologação oficial da turma.

| Item | Resultado do reteste |
|---|---|
| LD-01 | 🟢 O modelo 93 conservou A4 retrato após recarga e troca de aluno. As oito linhas couberam no PDF. |
| LD-02 | 🟢 A cópia 97 do modelo 72 recebeu código próprio, categoria Declarações e estado inativo. Os códigos anteriores não foram migrados. |
| LD-03 e LD-04 | 🟢 O PDF 95 passou de duas páginas para uma. Logo, marca-d’água, texto de Alice, recuos e rodapé aparecem juntos com margens 40/20/20/20 mm. |
| LD-05 | 🟢 O recuo de 8 px persistiu depois de reabrir a matrícula. Restaurado a zero após o teste. |
| LD-06 | 🟢 O link do PDF ficou indisponível durante a troca de Bento para Tiago. Ao finalizar, apontou para Tiago. O modo de exemplos removeu os identificadores da prévia. |
| LD-07 e LD-08 | 🟢 A declaração passou a exibir Colégio Horizonte e o boletim identificou Helena Horizonte. 🔵 A secretaria não tem nome preenchido na prévia. A frequência de Alice ficou sem percentual disponível em vez de 95% fictícios. |
| AC-01 | 🟢 O quadro anterior reutilizava dados gravados. Quando há notas externas validadas em componentes do quadro, a leitura usa o motor acadêmico. Editor, PDF e consulta do fechamento mostraram 8,0 nas oito matérias. Memória do fechamento com 7,0 e 9,0 externos, 8,0 e 8,0 internos. O fechamento já tinha alterações locais de outra frente. |
| HD-01 | 🟢 A primeira página do modelo 94 informa 6º Ano, Ensino Fundamental e matrícula ativa. 🟠 A grade estadual continua específica de três séries. Conferir rede, currículo e etapa antes do uso. O histórico original emitido pela ficha continua sem reteste conclusivo. |

### Testes

25 testes Playwright do editor e 12 testes PHP selecionados no contêiner, com 43 asserções PHP. Todos passaram. A suíte do navegador usa respostas simuladas. O reteste acima foi feito no Chrome local com o cadastro da escola fictícia. A situação inativa não implementa versionamento ou auditoria. Permanecem pendentes a validação de lote, concorrência, preservação de emissões antigas e outros formatos de histórico.
