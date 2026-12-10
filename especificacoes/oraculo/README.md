# Oráculo de notas

Uma calculadora independente do sistema. Recebe a **regra de aprovação** e as **notas lançadas** e devolve o que boletim, fechamento, ficha, histórico, ata, conselho e portal **deveriam** mostrar. Não lê nada da Educa e não tem Python além da biblioteca padrão.

Ela existe porque, em quatro rodadas de 2020, eu aceitei como "certo" o número que o boletim mostrava (MA 5,25), e a própria regra da escola dizia outra coisa.

## Como usar

```bash
python3 oraculo.py --regra regra-2020.json --notas melissa-2020.csv --conselho conselho-2020.csv
```

```bash
python3 oraculo.py --regra regra-2020.json --notas melissa-2020.csv --conselho conselho-2020.csv --obtido obtido-melissa-2020.csv
```

O primeiro imprime o esperado. O segundo compara com o que cada tela mostrou e lista as divergências (sai com código 1 se houver alguma).

## Arquivos

| Arquivo | O que é |
|---|---|
| `oraculo.py` | A calculadora |
| `regra-2019.json`, `regra-2020.json` | Regras 18 e 17, como estão cadastradas na Educa |
| `regra-A.json`, `regra-B.json`, `regra-C.json` | Regras das turmas gêmeas de 2021 (ver `01-matriz-de-anos.md`) |
| `melissa-2020.csv` | Notas reais da Melissa (6710), copiadas do portal em 08/12/2026 |
| `obtido-melissa-2020.csv` | O que boletim, fechamento, histórico e ficha mostraram para ela |
| `sondas.csv`, `sondas-especiais.csv`, `sondas-conselho.csv` | Os 14 alunos-sonda, prontos para virar planilha de importação |
| `esperado-sondas-A.md`, `-B.md`, `-C.md` | O esperado das sondas em cada regra, gerado **antes** de montar 2021 |

## O que o oráculo calcula

1. **MT** de cada período: média dos instrumentos, com os pesos da regra (`pesos`) ou média simples.
2. **MF** do período: aplica a REC do período conforme o efeito da regra (`maior`, `menor_nota`, `media`, `soma`), só para quem ficou abaixo do limiar.
3. **MA**: média das MF.
4. **Convocação da RF**: MA abaixo do limiar da Rec Final.
5. **NF**: aplica a RF conforme o efeito (`maior` ou `media`), só para convocados.
6. **Situação por componente**: Aprovado, Aprovado após recuperação, Reprovado, Reprovado por frequência, Não avaliado, Dispensado.
7. **Resultado do ano**: preliminar e depois do conselho. A decisão do conselho **muda a situação, nunca a nota**.

## Avisos que ele levanta sozinho (os "pontos duvidosos")

| Aviso | Significa |
|---|---|
| RF/REC lançada para quem não devia ser convocado | A convocação do sistema não seguiu a regra. Foi assim que a Melissa foi para a RF em 5 matérias que já tinha passado |
| DÚVIDA D1 | O arredondamento decide aprovar ou reprovar. A regra "1 casa, só nas médias" não diz em quais médias |
| DÚVIDA D2 | "(Média + REC)/2" **baixa** a nota de quem foi mal na recuperação. A escola aceita isso? |
| DÚVIDA D3 | A área (Língua Portuguesa) e as partes dão resultados diferentes. Aprova por área ou por parte? |
| DÚVIDA D4 | Efeito "soma" sem teto definido |
| DÚVIDA D5 | "Substitui a menor nota" com empate entre instrumentos de pesos diferentes |
| Decisão do conselho em aluno sem reprovação | O conselho deliberou sobre quem não precisava (fila errada) |

As dúvidas não são erros do sistema: são **decisões de regra** que precisam de resposta da escola (ou sua). Até a resposta, o teste trata os dois resultados como aceitáveis e registra qual o sistema escolheu.

## Validação (08/12/2026)

- **Melissa 2020, regra 17:** o oráculo reproduz a tabela feita à mão (sem arredondar: Matemática 7,05 · Arte 6,33 · Geografia 6,08 · Física 5,67 · Química 6,00) e a MT do portal em todos os 45 períodos (pesos AP 3, PT 5, TA 2).
- **Conferência contra as telas:** 30 valores, **22 divergências**, incluindo o histórico "Aprovado" para um ano Reprovado.
- **Sondas:** só a S04 muda entre as regras A e B, que é a variável que a turma gêmea isola.

## Limites

- Não calcula frequência a partir do diário; recebe faltas e aulas prontas.
- Não conhece dependência, progressão parcial nem reclassificação.
- Se a regra da escola tiver um efeito que não está na lista, o oráculo precisa ser ampliado **antes** do teste, nunca depois de ver a tela.

## Opções das decisões de 08/12/2026

| Campo no JSON da regra | Valores | Padrão |
|---|---|---|
| `arredondamento` | `half_up` (0,05 sobe) · `truncar` · `para_cima` · `meio_ponto` (de 0,5 em 0,5) | `half_up` |
| `arredondamento_escopo` | `cada_media` (arredonda cada média e calcula a próxima com o valor arredondado) · `so_final` (só a nota final) | `cada_media` |
| `rec_final.efeito` | `maior` · `media` ((MA + RF) ÷ 2, pode baixar) · `media_sem_baixar` (maior(MA; (MA + RF) ÷ 2)) | o que a escola cadastrou; para regra nova, `media_sem_baixar` |
| `rotulos_oficiais` | nome do resultado nos documentos oficiais e no portal | `{"aprovado_conselho": "Aprovado"}` |

Na conferência (`--obtido`), as saídas cujo nome contém boletim, histórico, portal, ficha ou declaração são comparadas com o **rótulo oficial**; as outras (fechamento, conselho, ata), com o interno.
