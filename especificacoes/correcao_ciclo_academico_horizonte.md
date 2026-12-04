# Correção do ciclo acadêmico do Colégio Horizonte

Solicitação para o Cursor · 03/12/2026 · Plataforma PHP · PAC-00 executado; pacotes seguintes em andamento

## Objetivo e limites

Reproduzir e corrigir a divergência entre Eventos Avaliativos, Vida Escolar, Boletim, Fechamento e documentos. Começar pelo caso de Tiago. Rastrear o primeiro ponto onde os valores divergem antes de mudar fórmulas. Preservar as regras configuráveis de cada escola, os históricos homologados e os layouts personalizados. Usar apenas o tenant fictício horizonte2026.localhost, com conexão PDO isolada. Não modificar o Colégio Educa, gravar notas diretamente no banco ou incluir credenciais no repositório. Seguir AGENTS.md e CLAUDE.md. Registrar evidências antes e depois de cada correção.

## PAC-00 — Arquitetura e integridade dos resultados

Executado em 03/12/2026 no Colégio Horizonte antes dos pacotes P0 e P1. Não foi criado um motor paralelo. O cálculo continua em `ResultadoAcademicoService::avaliar` e `avaliarFormula`. A leitura do boletim anual vigente ficou em `LeituraCicloAnual`, usada pelo fechamento e pela sincronização da ficha.

### Arquitetura atual e depois da correção

```mermaid
flowchart LR
  subgraph origem [Camada 1 - origem]
    EV[Eventos avaliativos]
    EXT[Notas externas validadas]
    FAL[Faltas]
    CON[Conselho]
  end
  subgraph motor [Camada 2 - motor]
    FORM[avaliarFormula]
    REG[ResultadoAcademicoService.avaliar]
  end
  subgraph calc [Camada 3 - calculado]
    JSON[boletim_resultados_gerados vigente]
    LEIT[LeituraCicloAnual]
  end
  subgraph oficial [Camada 4 - homologado]
    HOM[resultado_academico e snapshot]
  end
  subgraph uso [Camada 5 - consumidores]
    BOL[Boletim e PDF]
    FIC[Vida Escolar]
    FEC[Fechamento]
    DOC[Documentos]
  end
  EV --> FORM
  EXT --> FORM
  FORM --> JSON
  JSON --> LEIT
  FAL --> REG
  CON --> REG
  LEIT --> REG
  REG --> FEC
  JSON --> BOL
  LEIT --> FIC
  REG --> HOM
  HOM --> DOC
  JSON --> DOC
```

Antes da correção, a fórmula convertia ausência em zero, o fechamento média a coluna `media_final` junto com a linha anual, e a ficha copiava a média bruta do evento do período. Depois, ausência total não vira zero, a nota externa só preenche período sem lançamento, e ficha e fechamento leem a última média calculada de cada grupo do boletim anual vigente.

### Quem grava, calcula e consulta

| Etapa | Grava | Calcula | Consulta |
|---|---|---|---|
| Lançamento no evento | `provas_blocos_notas_lancadas` | não | grade do evento |
| Nota externa | importação validada e célula `origem=externa` | não | trajetória |
| Boletim | `boletim_resultados_gerados` via simulação | `avaliarFormula` | PDF e demonstrativo |
| Ficha | células da vida escolar | `recalcularFinal` depois da leitura do boletim | trajetória e ficha |
| Situação | só na homologação | `ResultadoAcademicoService::avaliar` | fechamento |
| Documento oficial | emissão em `resultado_documento_emissoes` | não recalcula fórmula | snapshot homologado, se houver |

Não há homologação da turma 6º Ano A. `resultado_academico` existe e permanece vazio para este caso. Documento emitido antes da homologação lê o calculado vigente. Depois da homologação deve ler o snapshot, sem recalcular.

### Tabelas e campos

Confirmado no banco `educatudo_horizonte2026` e nas migrations `2026_08_22_resultados_finais.sql` e nas de boletim:

| Tabela | Responsabilidade |
|---|---|
| `boletim_regras` / `boletim_componentes` | Fórmula, layout e regra do quadro. `bimestre` nulo é o anual |
| `boletim_resultados_gerados` | JSON calculado. `notas_json`, `colunas_json`, `media_final`, `periodo_ref`, `regra_id`, `geracao_id`, `vigente`, `preview` |
| `boletim_ficha_celulas` | Trajetória. `origem`, `status`, `versao` |
| `resultado_academico` e `_itens` e `_historico` | Resultado homologado e retificação |
| `resultado_situacoes_especiais` | Dispensa, aproveitamento, dependência |
| `resultado_documento_emissoes` | Emissão já feita |

Não há `colunas_json` em todas as linhas antigas com o mesmo tamanho; a linha vigente da regra 57 tem colunas completas. Não há JSON inválido (`JSON_VALID` = 0 em zero linhas). Não há dois vigentes para o mesmo aluno, regra, matéria e `periodo_ref`. Simulação grava com `preview`; a oficial usa `gravarSimulacaoOficial` e tira a vigência da versão anterior.

`media_final` na linha SQL não é, nesta escola, a média anual. Na regra 57 o código `media_final` é a média bruta do 2º bimestre. A média anual está em `media_9`. A final do layout está em `media_10`. Por isso o fechamento antigo lia 0 ou 9 nessa coluna e errava a conta.

JSON nativo do MySQL não foi adotado. O TEXT atual já valida com `JSON_VALID` e `JSON_EXTRACT`. Migrar o tipo em todos os tenants não corrige a fórmula e exige compatibilidade com o PHP que grava string. Mantém-se TEXT com validação na leitura.

### Caso Tiago e os outros afetados

Notas externas em `vida_escolar_importacoes` validada e nas células B1=7 e B2=9, origem externa, fechadas. Notas internas de B3 e B4 nos eventos 166 a 171. O JSON antigo da regra 57 tinha MB 0/0/8/8 e `media_9` = 4 porque PM/PB/TR ausentes viraram 0. O fechamento fazia (8+8+0)/3 = 5,3 ao incluir a linha anual e a linha “—”.

Depois do recálculo da regra 57 e da sincronização da ficha:

| Aluno | Ficha B1–B4 e final | Fechamento |
|---|---|---|
| Tiago | 7 externa, 9 externa, 8, 8, final 8 | 8,0 aprovado |
| Gabriela | 6, 6, 6, 6, final 6 | 6,0 aprovado, sem exame |
| Davi | 5,9 nos quatro e final 5,9 | média 5,9, exame 6,0, final 6,0 |
| Isabela | 5,0 nos quatro e final 5,0 | média 5,0, exame 7,0, final 7,0 pela regra `maior_nota` |

A segunda sincronização da Gabriela atualizou 0 células. A primeira tinha alinhado a ficha ao boletim. Célula externa de Tiago não foi reaberta.

### Centralização e o que o sistema já suporta

Um só avaliador de fórmula e um só avaliador de situação. `FormulaMediaFinal` continua no evento de média simples do período; não substitui o boletim personalizado. Modalidades já existentes na regra: bimestre, trimestre, semestre, etapa única, recuperação por maior nota, média ou substitutiva, exame final, conselho, dispensa e aproveitamento. Componentes agrupados e fórmula livre já estão no boletim. Não foi fixada média 6, frequência 75% nem quatro bimestres na comparação do fechamento: a mínima vem da regra, e os períodos saem dos grupos `b`, `t` ou `s` do layout.

### Versionamento, desempenho e compatibilidade

Recálculo da regra 57 gravou geração nova e deixou a anterior não vigente. Homologado não é reescrito pela sincronização (`status=homologada` e `origem=externa` recusam escrita). Não houve migration. Isolamento segue o PDO do tenant.

Medido no CLI local, turma de 20 alunos: abertura do fechamento anual em 126 ms; sincronização de uma ficha já alinhada em 98 ms. Projeção linear, não medida: cerca de 3 s para 500 alunos e cerca de 30 s para 5.000, se o custo por aluno se mantiver. O fechamento cacheia as colunas da regra. A nota de um aluno recalcula pela simulação daquele aluno, não da escola inteira.

### Testes e evidência

PHPUnit do filtro original mais `CicloAcademicoHorizonteTest`: 60 testes, 169 asserções, OK. Navegador no fechamento do 6º Ano A, ano 2026, com Helena: Tiago 8,0; Davi 5,9 / 6,0 / 6,0; Gabriela 6,0; Isabela 5,0 / 7,0 / 7,0. Memória de cálculo no título da média.

### Pendência pedagógica

A regra acadêmica da Isabela usa a maior nota entre a média e o exame (final 7,0). A coluna `media_10` do boletim usa `composicao` e fica 6. As duas estão configuradas. O fechamento e a situação seguem a regra. O quadro personalizado continua mostrando a fórmula do layout. Não se alterou a configuração da escola.

## Onde foram lançados os dados

- Acesso pelo Master local → Escolas → Colégio Horizonte → Detalhes → Usuários → Helena Horizonte (Desenvolvedor) → Entrar como.
- Ano 2026, Ensino Fundamental, 6º Ano A, 20 alunos. Regra e modelo “Horizonte 2026 – Fundamental II”. Média mínima 6,0 e frequência mínima 75%. Confirmar os IDs da regra, turma, matrícula e modelo ativo. A lista exibiu duas entradas de mesmo título. Investigar a seleção antes de inferir duplicidade.
- **Notas internas** em Como a escola avalia → Eventos Avaliativos (/admin/eventos-avaliativos) → Abrir regra → Chaveamento → período → evento → Ações → Detalhes → linha de professor e matéria → Lançar notas. Conferir as notas e o Log nessa grade. O boletim da Vida Escolar é uma visualização de leitura. Não cadastrar provas avulsas para simular as médias anteriores.
- **Notas externas** em Alunos (/admin/students) → Tiago Almeida Horizonte, RA 26000118 → Detalhes → Vida escolar → Trajetória → Chegou no meio do ano → Salvar notas no boletim → confirmação de senha. Escola Fictícia Aurora, transferência em 20/07/2026. Não usar a opção de anos concluídos. Conferir o Log do meio do ano.
- **Faltas** em Frequência (/admin/frequencia) → evento do bimestre → Lançar faltas. Distinguir faltas externas, frequência da sala e presença na portaria.
- **Leitura** na ficha → Vida escolar → Boletim → Sincronizar eventos e Baixar boletim (PDF). Comparar com Painel de Fechamento (/admin/fechamento) → 2026 → Ano letivo → 6º Ano A → Ações → Alunos → Tiago → Ações → Disciplinas.
- **Documentos** em Layout de Documentos. Identificar os modelos efetivamente vinculados ao boletim e ao histórico, respectivas versões e campos dinâmicos. Comparar a prévia no editor, o PDF individual e a emissão em lote.

### Referências locais dos eventos

| Período | Prova Mensal PM | Prova Bimestral PB | Trabalho TR |
|---|---|---|---|
| B1 | 160 | 161 | 162 |
| B2 | 163 | 164 | 165 |
| B3 | 166 | 167 | 168 |
| B4 | 169 | 170 | 171 |

R1 é o evento 172, recuperação bimestral REC. RF é o evento 176, recuperação final. Confirmar R2 a R4 na tela. Os números são referências da massa local e não devem entrar na lógica do produto.

## P0 — Transferência, média anual e fechamento

1. Antes de alterar dados, reabrir a Trajetória de Tiago. Confirmar 7,0 no B1, 9,0 no B2 e zero faltas em ambos para Arte, Ciências, Educação Física, Geografia, História, Língua Inglesa, Língua Portuguesa e Matemática. B3 e B4 externos ficaram vazios. As médias internas exibidas em B3 e B4 são 8,0. Não presumir que cada prova individual vale 8.
2. Recarregar, sincronizar duas vezes e comparar por componente. Na rodada original as 16 notas persistiram. Boletim e PDF de simulação exibiram 0 / 0 / 8 / 8 e média 4,0. Fechamento exibiu 5,3 nas oito disciplinas, recuperação e uma linha adicional sem nome. Investigar também a origem dessa linha. Não há resultado homologado.
3. Para a fórmula configurada (MB1 + MB2 + MB3 + MB4) / 4, esperar (7 + 9 + 8 + 8) / 4 = 8,0 em todas as saídas. Sem recuperação por nota. Avaliar frequência separadamente antes de declarar aprovação.
4. Rastrear matrícula, ano, componente, período, origem validada, coluna de destino, versão do quadro, cache, sincronização e consolidação. Identificar como 5,3 é obtido. Diferenciar ausência, zero explícito e nota externa validada. Aplicar o aproveitamento somente aos períodos correspondentes, sem sobrescrever notas internas posteriores. Se houver conflito entre fontes, registrar o critério adotado e expor a origem ao usuário.
5. Testar nova gravação, recarga, sincronização repetida, emissão, retificação autorizada e aluno de controle sem transferência. Não duplicar notas ou faltas. Corrigir dados derivados antigos por recálculo rastreável, preservando versões oficiais. Não mascarar o erro ajustando apenas o PDF.

## P0 — Recuperação e exame final

Na grade de Arte da professora Ana Prado comparar R1 e RF com o fechamento anual.

| Aluno | RA | R1 | RF | Final exibida |
|---|---|---|---|---|
| Davi | 26000103 | 5 | 6 | 5,9 |
| Gabriela | 26000106 | 8 | em branco | 4,0 |
| Isabela | 26000108 | 5 | 7 | 5,0 |

A coluna de recuperação anual apareceu vazia. R1 mostrava 76/76 lançamentos e RF 40/76. Investigar a elegibilidade, o status Aguardando, a publicação, o destino S1 e a fórmula vigente. Uma recuperação bimestral não precisa aparecer como exame anual. Calcular independentemente cada etapa antes de afirmar defeito. Testar recuperação superior e inferior, exame pendente, zero, ausência e segunda chamada. Verificar se a segunda chamada substitui a avaliação correta sem somar duas vezes. Se faltar uma etapa operacional, indicar a pendência e o caminho para concluí-la. Exibir a memória do cálculo e o arredondamento aplicado.

## P0 — Frequência e conselho

Tiago aparece com oito linhas editáveis em B1, antes da matrícula. Fechamento anual mostrou frequência em branco, 1.095 chamadas pendentes e 11 pendências críticas. Validar se os lançamentos são aceitos e se afetam o denominador. Calcular aulas elegíveis desde o ingresso, incorporando dados externos apenas conforme a regra e sem duplicidade. Testar 74,99%, 75%, 100%, nenhuma aula e frequência desconhecida. Não transformar ausência de dados em frequência integral.

No motor isolado, conselho marcado aprovou média 5 e frequência 60%. Confirmar com o produto a precedência do conselho e a política para chamada pendente antes de mudar bloqueios. Testar /admin/conselhos, justificativa, autor, ata e efeito no fechamento. Não homologar a turma com divergências conhecidas. Testar reabertura, nova consolidação e retificação em cenário isolado respeitando a máquina de estados.

## P1 — Layout de Documentos e emissão

- Boletim e histórico são configurados no Layout de Documentos. Distinguir dado de origem incorreto, campo vinculado incorretamente, configuração do modelo e defeito do renderizador. Alterar uma cópia do modelo de teste quando o ajuste for editorial. Não substituir os modelos personalizados por HTML fixo.
- Boletim de Tiago em simulação, uma página, média 4,0 e frequência em branco. Validar a origem dos dados antes de alterar o layout. Conferir legibilidade, indicação de notas externas, carga horária, frequência, situação e identificação de simulação.
- Histórico de Bento Almeida Horizonte, RA 26000101, simulação em três páginas. Título de resultados isolado na primeira, quatro quadros sem período claramente identificado na segunda e assinaturas sozinhas na terceira. Manter título junto ao quadro, identificar cada período e evitar página exclusiva para assinaturas quando houver espaço. Conferir margens, cabeçalhos repetidos, nomes longos e tabelas extensas.
- Renderizar e inspecionar todas as páginas. Confrontar prévia, PDF individual, lote, histórico, ficha, ata e portal da família com a mesma versão acadêmica. Após homologação em massa controlada, comparar documentos oficiais com o resultado homologado e comprovar que uma reemissão não altera o original.

## P1 — Eventos, clonagem e auditoria

- Bug reproduzido em Detalhes do evento. R1 exibe “61º Bimestre” e RF “90º Bimestre”. Exibir “Recuperação do 1º bimestre” e “Recuperação final” conforme a regra. Preservar identificadores internos e validar trimestre e semestre.
- Criar evento de teste e verificar preenchimento a partir de ano, matriz, componente, turma e professor. Vínculos já existentes não comprovam preenchimento automático. Testar Clonar bimestre separadamente no chaveamento e na configuração do boletim, em destino livre. Comparar datas, pesos, fórmulas, referências remapeadas e professores. Não copiar notas, faltas ou resultados. Repetir para verificar proteção contra duplicação.
- Log de RF exibiu pares semelhantes, por exemplo #14765 e #14766 para Hugo em Geografia. Comparar operação, matéria, subevento e horário antes de deduplicar. Validar valor anterior, novo, usuário e data. Testar offline, reconexão, recarga e edições concorrentes em duas sessões. Exigir feedback de pendência e impedir perda silenciosa.
- Portal da família desabilitado na ficha de Tiago. Usar responsável fictício vinculado e validar o resultado publicado. Não enviar mensagens a terceiros.

## Pontos de entrada para diagnóstico

Caminhos relativos a backend/app/Modulos/. São pistas para rastrear o fluxo, sem atribuição antecipada de causa.

- eventos-avaliativos/Controllers/EventoAvaliativoAdminController.php e Services/EventoAvaliativoService.php, Services/FormulaMediaFinal.php
- vida-escolar/Views/admin/_aba_trajetoria.php, _aba_boletim.php e Controllers/VidaEscolarAdminController.php (bim_nota e bim_faltas)
- vida-escolar/Services/VidaEscolarService.php (reaplicarNotasMeioAno, notasMeioAnoValidadas, linhasDaNotaExterna) e VidaEscolarPdfService.php
- fechamento/Services/ResultadoAcademicoService.php e ResultadoHomologacaoService.php
- modelos-documentos/Services/ModeloDocumentoService.php, DocumentoRenderer.php, QuadroBoletimEditavelService.php, HistoricoEscolarService.php, LayoutsHistoricoEscolar.php e DocumentoOficialService.php

## Regressão e entrega

A seleção original registrou 54 testes, 144 asserções, duas falhas e um erro. Reproduzir em backend/ com a configuração do projeto.

~~~sh
vendor/bin/phpunit --do-not-cache-result --filter 'FechamentoGatesTest|FechamentoMaquinaEstadosTest|FormulaMediaFinalTest|VidaEscolarPrioridadeNotasTest|EscalaNotaTest|GrupoRegrasNotasNormalizarTest|BoletimGrupoSemNotasTest|BoletimRegravacaoDemonstrativoTest|BoletimTituloHerdadoDasFontesTest|SimulacaoBoletimConsultaTest|DocumentoBoletimRenderizacaoTest|EmissaoBoletimModeloTest|QuadroBoletimEditavelTest'
~~~

Investigar GrupoRegrasNotasNormalizarTest (media_sem retornou vazio), BoletimGrupoSemNotasTest (resultado_final ausente) e DocumentoBoletimRenderizacaoTest (marcador do quadro esperado na linha 23). Não relaxar asserções sem validar o contrato atual.

Adicionar regressões para o cenário 7/9/8/8, notas zero e ausente, limites 5,99/6/6,01, recuperação, frequência e documentos. Executar testes E2E pelo navegador na escola fictícia. Entregar por item causa comprovada, arquivos alterados, evidência antes/depois, testes executados, PDFs revisados e pendências. Classificar cada cenário como corrigido, já funcionava, configuração, decisão de produto ou bloqueado. Só concluir o ciclo quando notas, frequência, fechamento e documentos forem reconciliados.

## Situação depois do PAC-00

| Cenário | Classificação |
|---|---|
| Média 8,0 de Tiago no boletim, na ficha e no fechamento | Corrigido. Ausência não vira zero; externa só entra no período sem lançamento |
| Fechamento 5,3 e linha sem nome | Corrigido. A média anual não usa a coluna SQL `media_final` nem a linha “—” |
| Gabriela final 4,0 com recuperação 8 | Corrigido na ficha e no fechamento: média 6,0, exame em branco |
| Davi e Isabela no fechamento | Corrigido pela regra `maior_nota`. Isabela 7,0 no fechamento e 6 na coluna `media_10` do layout: decisão pedagógica, configuração mantida |
| Frequência em branco e chamada pendente | Já funcionava. Sem aula no diário, o percentual não vira 100% e não reprova. Chamada pendente não bloqueia a homologação |
| Rótulos 61º e 90º bimestre | Corrigido em `RecuperacaoConfig::rotuloVisivel` |
| Sincronização repetida da ficha | Corrigido. A segunda passagem da Gabriela atualizou 0 células |
| Log duplicado da recuperação final | Corrigido na gravação. O bloco 223 tem um par idêntico por aluno (Hugo Geografia #14765 e #14766, mesma nota, mesmo segundo) e uma só linha de nota. O lote repetia o aluno antes de a memória ver a nota já tratada. O histórico antigo não foi apagado |
| Histórico do Bento | Configuração do modelo 94, histórico do Espírito Santo. A quebra de página antes da guia está no HTML salvo. As colunas são 1ª, 2ª e 3ª série. Não se reescreveu o modelo personalizado |
| Portal da família | Bloqueado. A escola não tem responsável cadastrado nem vínculo. Não foi criada pessoa nem enviada mensagem |
| Homologação da turma | Não executada, como pedido |
| Boletim Colag | Preservado. O módulo não foi editado. Com o tenant Colag ativo, o fechamento termina na média Colag, a simulação não preenche nota externa e a ficha não usa a leitura do boletim anual |

## Reteste local PAC-10 a PAC-13 — 03/12/2026

- PAC-10. Bento homologado individualmente com a turma aberta. Histórico escolar emitido às 23h13 e 23h15. Registro de transferência anterior das 23h04 preservado. Alice sem homologação manteve a opção de transferência. Verificado o tipo e o registro, sem revisão integral do conteúdo do novo PDF.
- PAC-11. Portal web do responsável fictício de Bento exibiu oito médias 7,9 e aprovação após recarga, sem solicitar a aba do admin. Não valida o app Flutter nem a liberação dos demonstrativos.
- PAC-12. Arte em 05/03 com 19 alunos, sem Tiago. Em 07/12 com 20, incluindo Tiago. Percentual testado isoladamente com datas de ingresso e saída inclusivas. Nenhuma chamada de turma finalizada para fabricar frequência.
- PAC-13. Duas abas da coordenação, mesma conta, RF de Arte de Hugo. Gravação 4,00 → 4,10, tentativa obsoleta de 4,20 recusada, restauração 4,10 → 4,00. Log #14807 e #14808. Escopo da proteção é a gravação AJAX da grade atualizada, não importação em lote.
- Suíte acadêmica local ampliada com 84 testes e 292 asserções aprovadas. Pendentes desconexão real, duas contas distintas, retificação oficial, segunda chamada publicada e conferência anual com diários completos. Mantidas as políticas de pendências e a configuração de Isabela.

## Reteste de homologação coletiva em 03/12/2026

Horizonte local, 6º A, turma 50. Em Eventos Avaliativos, recuperação final 176, foram incluídas 28 notas. Felipe 6, Nicolas 8 em Matemática, Olivia 7 em três componentes, Paulo 4 e Vitória 6,5. Vitória recebeu ainda 48 notas fictícias de 4 nos dois últimos bimestres. A convocação precisou de inclusão manual após recálculo para 5,5.

Com frequência obrigatória, 16 bloqueados e quatro homologações anteriores preservadas. Restaurada frequência opcional com 1.095 chamadas pendentes. Após retificação justificada e nova homologação, 17 aprovados e três reprovados. Gravação em aba antiga rejeitada. Auditoria registrou ambas as transições.

Pendências de emissão observadas nos PDFs
- Tiago 492 tem 7 e 9 em Vida Escolar nos dois primeiros bimestres. Ficha e boletim 75 trazem traços nos oito componentes. A média 8 também é obtida só com os dois últimos bimestres. Repetir com notas assimétricas para demonstrar a inclusão no cálculo.
- Ata anual mostra células vazias para Paulo onde o fechamento aponta 4. Conferir também Hugo e João e revisar o mapeamento de Ciências no histórico 74. Preservar versões emitidas.

## Reteste das correções documentais e do exame final

Em 03/12/2026, no Horizonte local, turma 50, conferidos no Chrome os oito componentes da ficha 79 e do boletim 80 de Tiago. Períodos 7, 9, 8 e 8. Histórico 77 mostra Ciências na base comum com 8,0. Na ata homologada as linhas 8, 10 e 16 exibem 5,0, 5,0 e 4,0. Versões anteriores preservadas.

Evento 176, regra 30. A média anual antes do exame de Vitória mudou de 7,0 para 5,5 nas oito disciplinas. A tela recalcula as sugestões ao abrir. Desmarcar uma disciplina produziu 83 seleções e uma pendência. Puxar alunos abaixo da média restaurou 84, mantendo inclusões manuais. Nenhuma gravação automática ou alteração do fechamento. O uso da média anual do fechamento aplica-se à recuperação final com métrica media_final. Outras métricas preservam a configuração própria.

Teste assimétrico no motor anual com externas 4 e 6 e internas 8 e 8 produziu 6,5. Uma externa conflitante no terceiro período não substituiu a interna. PHPUnit no contêiner PHP passou em 107 testes com 625 verificações. Turma não reaberta nesta rodada.
