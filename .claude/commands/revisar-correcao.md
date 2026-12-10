---
description: Checklist de 2 minutos sobre o diff da branch antes do commit ou do merge (atalhos proibidos, texto fixo, cálculo fora da fonte única)
---

Revise o diff desta branch contra a branch principal (`git diff $(git merge-base HEAD main)...HEAD`; se a principal tiver outro nome, use o dela) mais o que ainda não foi commitado (`git diff`).

Para cada linha do checklist, procure no diff e responda **OK** ou **PROBLEMA** com `arquivo:linha` e o trecho:

1. `if` por ano, id, nome de aluno, turma ou escola (ex.: `== 2020`, `== 6710`, `== 143`, nome de tenant).
2. Texto fixo onde existe dado: "Bimestre", "Trimestre", "Média Bim", "MT", "MA", "RF", "NF", "Recuperação Final", "Aprovado pelo Conselho", "75%" em view, PDF ou JS. O rótulo vem do cadastro da escola.
3. Cálculo de nota, média, frequência ou situação dentro de view, template de PDF ou JavaScript, em vez de ler o serviço único.
4. CSS ou JS escondendo o que o servidor manda errado.
5. Filtro só no front, quando a consulta devia filtrar.
6. Script de dados sem um teste que cria dado **novo** pela tela.
7. Escolha de regra embutida no código (arredondamento, efeito da RF, qual falta vale, rótulo oficial). Toda escolha é opção da escola, com padrão.
8. Teste que só cobre o exemplo do relatório (falta o cenário b) ou cujo esperado não veio do oráculo.
9. Lugar da varredura do plano que não aparece no diff e não tem "não se aplica porque…".
10. "Aprovado pelo Conselho" (ou outro rótulo interno) chegando a documento oficial ou ao portal.

No fim: uma tabela com as 10 linhas e o status, e a lista do que precisa ser corrigido antes do commit. Não corrija nada sem o Lucas pedir.
