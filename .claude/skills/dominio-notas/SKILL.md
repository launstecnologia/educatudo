---
name: dominio-notas
description: Domínio de notas, frequência, situação, conselho e documentos da Educa (papéis MT/REC/MF/MA/RF/NF, decisões D1, D2, D6 e D7, rótulo interno × oficial, fonte única, resultado do ano). Use sempre que o trabalho tocar regra de aprovação, boletim, fechamento, conselho, ficha individual, histórico, ata, portal, app dos pais, frequência ou faltas.
---
# Domínio: notas, frequência e resultado do ano

## Vocabulário interno (conceitos, não nomes de tela)
Estas siglas são só a forma de **falar dos conceitos** nos relatórios, nos testes e no código. **Não são nomes que a Educa impõe.**
- Cada escola dá os próprios nomes às avaliações, aos eventos, às médias e às recuperações (ex.: "Média Trimestral", "M1", "Nota do Período", "Exame Final", "Prova Final", "PF"). A escola define em **Estrutura › Ano Letivo** se o ano é bimestral, trimestral, semestral ou etapa única, e em **Como a escola avalia › Eventos Avaliativos** o nome e a sigla de cada evento. Esses nomes são os únicos que aparecem nas telas, no boletim, nos documentos e no portal.
- Proibido: texto fixo "MT", "MA", "RF", "NF", "Média Bim", "Recuperação Final" em tela, PDF ou JS. O rótulo vem sempre do cadastro da escola (evento, coluna do boletim, regra).
- O que é fixo é o **papel** de cada valor no cálculo (média do período, média do ano, recuperação final...), não o nome.

Papéis:
- **MT**: média do período (trimestre/bimestre/semestre), pela composição e pesos dos instrumentos.
- **REC**: recuperação do período. **MF**: média do período depois da REC, conforme o efeito da regra.
- **MA**: média do ano = média das MF (com os pesos por período, se a regra tiver).
- **RF**: recuperação final. **NF**: nota final do componente depois da RF, conforme o efeito da regra.
- **Situação**: por componente e do ano (Aprovado, Aprovado após RF, Reprovado, Retido por frequência...).

## Quem define o quê (fonte única)
- **Regra de aprovação**: escala, média mínima, frequência mínima, efeito da REC e da RF, arredondamento, quem tem direito à RF, média após a RF, conselho, rótulos. **Ela comanda o cálculo.**
- **Boletim (fórmula)**: só a composição e os pesos dos instrumentos. Não pode contradizer a regra; se contradiz, avisa.
- **Fechamento**: não tem fórmula própria. Lê o serviço de cálculo.
- Boletim, fechamento, ficha, histórico, ata, conselho, portal, app dos pais, PDFs e relatórios **leem o mesmo serviço**. Nenhum deles recalcula.
- Isso já é o desenho da plataforma (catálogo 12/2026): Regras de Aprovação guardam versão a cada gravação; a homologação congela o resultado; **ficha, ata e boletim em PDF saem do snapshot homologado**, sem recalcular na impressão. Todo código novo segue esse desenho.

## A Educa não escolhe pela escola
Toda escolha de regra é **opção da escola, com padrão**, explicada na tela com um exemplo calculado. Nunca embutir a escolha no código.

| Ponto | Padrão | Opções |
|---|---|---|
| Arredondamento (D1) | Arredonda **cada média mostrada** (MT, MF, MA, NF) e a próxima conta usa o valor arredondado; 1 casa; 0,05 sobe | Onde: cada média / só a final / todas as notas. Como: 0,05 sobe / corta / sempre para cima / meio ponto / inteiro. Casas: 0, 1, 2 |
| Efeito da RF (D2) | **(MA + RF) ÷ 2 sem baixar** = maior(MA; (MA + RF) ÷ 2) para regra nova | Maior nota / (MA + RF) ÷ 2 mesmo que baixe / substitui / ponderada / fórmula. O resultado reflete **exatamente** a opção cadastrada |
| Conselho (D6) | Muda só a **situação** das matérias reprovadas. **Nunca muda nota.** Matérias já aprovadas ficam como estavam | — |
| Rótulo oficial (D6) | Documentos oficiais e família (boletim, histórico, ficha, declarações, portal) mostram **"Aprovado"** para quem o conselho aprovou | "Aprovado pelo Conselho" é registro interno (fechamento, conselho, ata do conselho, log). Cada resultado tem nome interno e nome oficial |
| Frequência (D7) | Lançamento consolidado do período, se houver; senão, a chamada do diário | Fontes que já existem na Educa: chamada do Diário de Classe, lançamento de Faltas, módulo **Presença** (catraca, reconhecimento facial, API de dispositivo, consolidado de faltas). **Uma frequência só**, num serviço só, com a origem mostrada na tela; a escola escolhe se a entrada pela Presença conta como presença na aula |

## Resultado do ano
- O resultado do ano vem do **registro de homologação**. Sem homologação: "Cursando", com aviso.
- O conselho final é do **período "ano"**, depois da RF. A fila é: reprovados no ano + abaixo da frequência mínima (conforme a regra de conselho da escola).
- Aluno transferido, que não compareceu ou deixou de frequentar: situação própria, fora da fila e fora da contagem de aprovados.
- Aproveitamento de estudos e dispensa **sem nota** nunca contam como aprovado.

## Expectativas de teste
- O esperado vem do **oráculo** (`../educa-especificacoes/oraculo/`; leia o `README.md` de lá para rodar), calculado pela regra, nunca da tela.
- Fixtures mínimas: Melissa 2020 (REC e RF, rótulos), Emanuel e Priscila 2019 (conselho × manter), Escola Modelo (todas as variações: RF limitada, média após RF, aprovação por parte, frequência total, dispensa, transferido).
