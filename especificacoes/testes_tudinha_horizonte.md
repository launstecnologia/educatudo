# Tudinha administrativa — testes de 04/12/2026

Chrome, Horizonte fictício, perfil Helena, 6º Ano A, ano 2026. Nenhum lançamento acadêmico foi alterado. Os testes de consulta foram feitos na mesma conversa para exercitar a continuidade.

## Ajuda de navegação

83 envios (35 iniciais, 40 adicionais e 8 retestes). Foram abertos 69 destinos distintos. A carteira TudiCoins redirecionou ao painel. No reteste a assistente informou a indisponibilidade. Provas Online não estava no menu. A recarga da conversa preservou os atalhos. A abertura de páginas não comprova a execução de todos os procedimentos descritos. As orientações são locais, por intenção, e as demais perguntas seguem ao motor de consultas.

## Consultas de dados

| Pedido | Observação da resposta |
|---|---|
| 1. Boletim e situação de Tiago pelo RA | Quatro períodos 7, 9, 8, 8 e finais 8 nas oito matérias. Omitiu aprovação. |
| 2. Ele foi aprovado e qual a frequência? | Manteve o aluno, reconheceu frequência indisponível, não consultou a decisão homologada. |
| 3. Relatório 360 desse aluno | Painel com evolução, notas, frequência sem dados, nenhuma ocorrência e nenhuma prova online finalizada. |
| 4. Dashboard da turma com aprovações e médias | 20 alunos, média geral 5,36 e 20 em atenção. Não apresentou os 17 aprovados e 3 reprovados nem a média anual por matéria. |
| 5. Lista de matriculados | Não forneceu lista nem total. |
| 6. Professores da turma por disciplina | Não listou os oito vínculos disponíveis na grade. |
| 7. Grade de Ana Prado sem data | Usou apenas sexta-feira, 04/12, sem aula. Faltou a semana. |
| 8. Ocorrências da turma | Retornou painel com zero registros. |
| 9. Provas de Ana Prado | Uma turma, 20 alunos e zero provas. Explicitar diferença entre provas online e eventos avaliativos. |
| 10. Diários atrasados | 25 linhas, 1.092 pendências. A grade tem 25 horários e 8 docentes. Faltam dia e horário para distinguir linhas semelhantes. Total não validado individualmente. |
| 11. Dashboard da escola | Informou indisponibilidade da consolidação solicitada. |
| 12. Resultado homologado de Paulo em Arte | Buscou PF e não retornou a nota oficial. |
| 13. Reprovados do 6º Ano A | Mostrou atenção pedagógica e explicou que não indica reprovação. Não listou João, Hugo e Paulo. |
| 14. Ana Prado em 07/12 | Arte das 10h40 às 11h30, confirmado na grade. |
| 15. Turma em 03/12 | Cinco aulas, horários e professores conferidos na grade. |
| 16. Boletim anual de Paulo | Média final divergente. |
| 17. Dashboard de provas online | Informou ausência de provas, exibiu indicadores gerais de turma. |
| 18 a 20. Boletins de Felipe, Isabela e Vitória | Médias finais divergentes. |

## Prioridade de confiabilidade

A comparação é entre a coluna MF do painel e a coluna Final em Fechamento > 2026 > Ano letivo > 6º Ano A > Alunos > Disciplinas. Os exemplos abaixo são de Arte.

| Aluno | Chat | Homologado |
|---|---:|---:|
| Tiago | 8,0 | 8,0 |
| Paulo | 2,0 | 4,0 |
| Felipe | 5,0 | 6,0 |
| Isabela | 6,0 | 7,0 |
| Vitória | 6,0 | 6,5 |

Recomendação para reteste: priorizar o resultado homologado e identificar a fonte e o período na resposta e no painel. Separar média de acompanhamento, média do boletim e decisão oficial. Confirmar que a mesma matéria e ano retornam os mesmos valores no chat e na ata. Conferir o escopo de permissões antes de oferecer novas consultas. Pendentes perfis restritos e outras escolas.

## Reteste gerencial de 04/12/2026

A seção anterior registra a linha de base. A nova versão foi testada com Helena no ambiente local e em nova aba do Chrome. O modelo seleciona consultas de leitura por intenção e pode combinar fontes no mesmo pedido. Os painéis estruturados mostram os dados da última consulta. Uma pergunta composta pode ter a síntese das demais fontes no texto.

- Matrículas ativas/concluídas do 6º A em 2026 retornaram 20 nomes. A grade retornou oito professores e as respectivas disciplinas e horários.
- Fechamento escolar e da turma com 20 homologações, 17 aprovações (7 após recuperação) e 3 reprovações por rendimento. Taxa 85% sobre os homologados. A lista de reprovados trouxe Hugo, João e Paulo.
- Arte teve média 6,83 e as outras sete disciplinas 6,87. O pedido combinando menor média, docente e horário retornou Arte e Ana Prado, segunda e quinta das 10h40 às 11h30. Foi repetido após uma resposta sem consulta com o dia incorreto.
- Texto e coluna MF de Arte conferidos com a homologação de Felipe (6), Isabela (7), Vitória (6,5), Paulo (4) e Tiago (8). A consulta do PDF oficial de Tiago contém ano 2026 e turma 50. Frequência sem lançamentos permaneceu indisponível.
- Diários da escola agrupados por docente, disciplina e turma. Oito diários e 1.092 pendências declaradas, sem recontagem manual das chamadas. As consultas de 2025 não reutilizaram os dados de 2026.
- PHPUnit filtrado com 210 testes e 582 verificações aprovados. Não houve teste de outra escola ou perfil restrito no navegador. A escola de teste tem uma turma homologada. A disponibilidade de dados e a interpretação do pedido limitam a cobertura. Não houve implantação em produção.

## Painéis de gestão em 04/12/2026

Chrome, Helena Horizonte (Dev), escola fictícia. Perguntas e resultados observados.

| Pergunta resumida | Resultado |
|---|---|
| Dashboard para reunião de pais com PDF e Excel | 85% de aprovação e 15% de reprovação |
| Quem passou após recuperação no 6º A? | 7 alunos |
| Quantos constam na matrícula do 6º A? | 20 |
| Gráfico da carga semanal dos professores | 8 docentes |
| Qual a menor média anual? | Arte, 6,83 |
| PDF dos reprovados do 6º A | 3 nomes, filtro identificado |
| Quantos passaram direto? | 10 |
| Taxa de aprovação em 2025? | Informou ausência de fechamento |
| Aulas semanais de Matemática? | 5 |
| Dashboard anual sem nomes | Totais por turma sem lista nominal |

Conferidos PDF e XLSX da escola após reabrir a conversa e PDF filtrado na resposta nova. O PDF limita cada tabela a 500 linhas. As barras aparecem no chat. Os arquivos contêm os dados tabulares.
