# Regras do Boletim Colag

Documento das regras fixas do módulo `boletim-26-colag` (tenant Colag).  
A escola **não monta fórmula**: a conta já vem pronta no código (`Boletim26ColagService`).

Fonte: `backend/app/Modulos/boletim-26-colag/`  
Última conferência no código: 2026-11-25.

---

## 1. Escopo

- Só roda no tenant **Colag** (`TENANT_SLUG = colag`).
- Só Ensino Médio (1ª, 2ª e 3ª série).
- Recalcula **ao vivo** a partir do Lançamento de Notas, jornadas e faltas.
- Não depende de “gerar boletim” do Evento de Notas antigo.
- Homologar grava um snapshot; **não** é obrigatório para a nota aparecer no admin.

---

## 2. Estrutura por série

### 1ª e 2ª série

- Duas listas: **Bloco A** e **Bloco B**.
- Semanas ímpares → Bloco A; semanas pares → Bloco B.
- **1º bimestre:** semanas S1–S6.
- **2º, 3º e 4º bimestres:** semanas S1–S4.

**Bloco A (modelo):** Língua Portuguesa (+ frentes), Educação Física, Arte, Inglês, Física, Biologia, Sociologia  

**Bloco B (modelo):** Matemática, História, Geografia, Química, Filosofia

### 3ª série

- Uma lista só (“Matérias”), **sem** colunas de semana / média semanal.
- Média = média da **prova bim** com a **jornada** (quando houver).

---

## 3. Peças que entram (origem do lançamento)

O sistema classifica cada evento/prova pelo título + tipo:

| Peça | Como reconhece | Coluna |
|------|----------------|--------|
| Semanal | título/tipo com “semanal”, ou semana 1–6 preenchida | S1…S6 / Méd. Sem |
| Prova bim | “bimest”, “prova bim”, ou lançamento sem semana | P. Bim |
| ENAC | “enac” | Enac |
| Recuperação | “recup” | Rec. Sem |
| Itinerário | “itinerar” | **ignorado** |

Formato `lancamento_nota` sem semana → tratado como prova bim.

### Recuperação entre bimestres

- Rec do **1º semestre** (eventos do bim 1 ou 2) entra no **1º e no 2º**.
- Rec do **2º semestre** (bim 3 ou 4) entra no **3º e no 4º**.

---

## 4. Arredondamento

Todas as médias usam arredondamento **half** (para o meio ponto mais próximo):

`round(valor × 2) / 2`  
Exemplos: 7,25 → **7,5** · 6,75 → **7,0** · 5,1 → **5,0**

---

## 5. Fórmulas — 1ª e 2ª série

### 5.1 Média semanal

- Soma acertos (N) e questões (Q) das semanas do bloco.
- `Méd. Sem = 10 × (N / Q)`, arredondada half.
- Se não houver Q, usa média das notas lançadas da semana.

### 5.2 Média (coluna MÉDIA)

Entre os valores **presentes** (não nulos):

```
MÉDIA = média( Méd. Sem , Prova Bim , Jornada )
```

Só entram as peças que existem. Ex.: sem média semanal → `(Prova + Jornada) / 2`.

### 5.3 Média bimestral (com ENAC)

```
Méd. Bim = max( MÉDIA , (MÉDIA + ENAC) / 2 )
```

- Sem ENAC → Méd. Bim = MÉDIA.
- ENAC **só sobe**; nunca abaixa a média.

### 5.4 Resultado final (com recuperação)

```
Res. Final = max( Méd. Bim , min(7, Rec) )
```

- A recuperação sobe a nota, mas o teto da rec é **7,0**.
- Se Méd. Bim já for ≥ 7 (ex.: 7,5), **mantém a Méd. Bim**.
- Ex.: Méd. Bim 6,5 + Rec 8,0 → `max(6,5, 7) = 7,0`.

---

## 6. Fórmulas — 3ª série

```
MÉDIA       = média( Prova Bim , Jornada )
Méd. Final  = max( MÉDIA , (MÉDIA + ENAC) / 2 )   // mesmo critério do ENAC
Res. Final  = max( Méd. Final , min(7, Rec) )
```

Sem colunas de semana.

---

## 7. Jornada do aluno

- Nota **única** por bimestre (mesma nota em todas as matérias que recebem jornada).
- Base: % de jornadas do bimestre concluídas → tabela de faixas.
- **Educação Física** não recebe jornada.

### Faixas — 1º bimestre

| % mínimo concluído | Nota |
|--------------------|------|
| 100 | 10,0 |
| 90 | 9,5 |
| 80 | 9,0 |
| 70 | 8,5 |
| 60 | 8,0 |
| 50 | 7,5 |
| 40 | 7,0 |
| 30 | 6,5 |
| 20 | 6,0 |
| 10 | 5,5 |

### Faixas — 2º, 3º e 4º bimestres

Iguais acima até 50% → 7,5, mas de **10% a 40% o piso é 7,0** (não desce para 5,5 / 6,0 / 6,5).

| % mínimo | Nota |
|----------|------|
| 40–10 | **7,0** |
| 50 | 7,5 |
| … | … |
| 100 | 10,0 |

**Arte** recebe jornada (igual às demais, exceto Ed. Física).

---

## 8. Casos especiais por matéria

### Educação Física

- Só entra a **prova bimestral** (e recuperação, se houver).
- Sem jornada, sem ENAC.
- Resultado = `max(prova, min(7, rec))` (mesmo teto da rec).

### Arte

- Recebe jornada.
- ENAC pode ser copiado de outro cadastro de Arte/Artes ou, se houver uma única nota ENAC nas outras matérias, essa nota é usada.

### Língua Portuguesa (e frentes)

- Frentes: Gramática, Literatura, Leitura e Interpretação.
- No demonstrativo de **notas**, as frentes ficam ocultas; a mãe (Língua Portuguesa) aparece.
- Prova bim da mãe = **soma** das provas das frentes (arredondada).
- Jornada / ENAC / Rec da mãe = **média** das frentes.
- N, Q e faltas das frentes **somam** na mãe.
- **3º bimestre:** Literatura **não entra** nas semanais da mãe (continua nas demais peças).

### Redação

- Não aparece no boletim Colag.

### Vários professores na mesma matéria

- Prova bim = **soma** das notas lançadas por cada professor da matéria na turma do aluno.

### Aluno que chegou no meio do ano

- Pode usar nota/faltas já validadas da vida escolar (importação) no lugar do cálculo daquele bimestre.

---

## 9. Faltas

- Preferência: lançamento de faltas do evento de boletim.
- Se não houver, usa faltas do diário no período do bimestre.
- Ed. Física e demais matérias exibem a falta da matéria.

---

## 10. Boletim consolidado (visão anual)

Tabela: Componente × 1º / 2º / 3º / 4º (Nota + Falta).

- Nota de cada bimestre = **Resultado Final** daquele bimestre.
- **Admin:** mostra também a coluna **Média** (média half dos bimestres com nota).
- **Portal aluno/pais:** a coluna **Média** fica **oculta**.

---

## 11. Publicação para alunos e responsáveis

Em **Exibição para pais e alunos** (só no ano atual):

| Opção | Efeito |
|-------|--------|
| Notas do 1º / 2º / 3º / 4º | Abre a aba Notas daquele bimestre |
| Boletim consolidado | Boletim com os 4 bimestres reais |
| Boletim até o 3º bimestre | Boletim com 1º–3º preenchidos; **4º = —** |

- Se as duas opções de boletim estiverem marcadas, vale o **consolidado completo**.
- Sem marcar e salvar, o portal não mostra nada daquela seção.

---

## 12. Fluxo rápido (1ª/2ª série)

```
Semanais (N/Q)     → Méd. Sem
Prova bim (+ soma professores se houver)
Jornada (% → faixa do bimestre)
        ↓
MÉDIA = média dos presentes (sem, prova, jornada)
        ↓
Méd. Bim = max( MÉDIA , (MÉDIA+ENAC)/2 )
        ↓
Res. Final = max( Méd. Bim , min(7, Rec) )
```

---

## 13. O que NÃO é regra deste módulo

- Fórmulas configuráveis do Evento de Notas antigo (regras 6/14/15 etc.) — o Colag **não** lê essas fórmulas; replica o comportamento combinado no código.
- Itinerários formativos.
- Notas de redação no quadro Colag.

---

## 14. Referência de arquivos

| Pasta / arquivo | Papel |
|-----------------|--------|
| `Services/Boletim26ColagService.php` | Todas as contas |
| `Models/Boletim26ColagLeitura.php` | Leitura de provas, notas, publicação |
| `Views/admin/_aluno.php` | Tabela de notas + boletim consolidado |
| `Views/portal.php` | Portal aluno/pais |
| `Views/admin/index.php` | Exibição para pais e alunos |
| `Controllers/Boletim26ColagAdminController.php` | Admin + salvar publicação |
