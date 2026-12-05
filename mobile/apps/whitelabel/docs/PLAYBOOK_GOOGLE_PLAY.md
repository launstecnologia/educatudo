# Playbook Google Play — criar e modificar apps

Guia operacional para a Play Console. Pensado para **vários apps** na mesma conta (ex.: pais, aluno, professor white-label).  
Textos de loja / assets deste app: `familia/store/google-play/`.  
iOS (App Store / TestFlight): `familia/docs/PUBLICACAO_APP_STORE.md`.

---

## 0. Catálogo de apps (preencher um bloco por app)

Quando houver N apps, **não misture** keystore, `applicationId`, pasta de assets nem versão. Use uma ficha por app:

```
### App: [nome na loja]
- Pasta no repo: …
- applicationId / package: …
- Conta Play Console: …
- Keystore (arquivo + alias): …  [NUNCA compartilhado com outro app]
- key.properties: local, fora do git
- Faixa padrão de distribuição: teste aberto | teste fechado | produção
- Países da faixa: …
- Link opt-in teste aberto: https://play.google.com/apps/testing/<package>
- URL privacidade / suporte: …
- Declaração ID de publicidade: Sim | Não
- versionName / versionCode atual na loja: …
- Último AAB enviado: …
- Status atual: rascunho | em análise | disponível
```

#### Ficha atual — Escola Educa (Pais)

- Pasta: `familia/`
- Package: `br.com.escolaeduca.pais`
- Keystore: `familia/android/app/upload-keystore-escola-educa.jks` + `familia/android/key.properties` (não commitar senhas)
- Package antigo (outra conta / legado): `br.com.educatudo.educatudo_pais` + `upload-keystore-educatudo-pais.jks.bak`
- Faixa padrão: **teste aberto**, só **Brasil**
- Opt-in: https://play.google.com/apps/testing/br.com.escolaeduca.pais
- Privacidade em uso: `https://educa.educatudo.com/politica-privacidade`
- ID de publicidade: **Não**
- Assets: `familia/store/google-play/`

---

## 1. Criar app novo (primeira vez na Play)

Faça **um app por vez**. Não abra duas consoles misturando dados.

### A. Código / assinatura

1. Definir `applicationId` único (nunca reutilizar package de outro app).
2. Gerar **keystore próprio** desse app; guardar backup offline.
3. Configurar `key.properties` local (fora do git).
4. Subir `version` no `pubspec.yaml` (`x.y.z+N` → versionName + versionCode).
5. Build:  
   `cd familia && flutter build appbundle --release --dart-define=APP_ENV=prod`  
   (ajustar defines de API/tenant).
6. Conferir AAB em `build/app/outputs/bundle/release/`.

### B. Play Console — cadastro

1. **Criar app** → nome, idioma padrão (pt-BR), app ou jogo, grátis/pago.
2. **Página Detalhes do app**: nome, descrição curta/longa, ícone 512, feature graphic, ≥2 screenshots.
3. **Configurações da loja**: categoria (Educação), e-mail de contato.
4. **Conteúdo do app** (bloquear envio se faltar):
   - Política de Privacidade (URL pública)
   - Classificação do conteúdo
   - Público-alvo
   - Segurança dos dados
   - Declaração de anúncios
   - **ID de publicidade** (Sim/Não — alinhar com manifest/SDKs)
   - Fotos/vídeos, saúde, governo, financeiro se perguntarem
5. **Países**: na faixa escolhida, selecionar só o necessário (ex.: Brasil).

### C. Faixa de teste (recomendado antes de produção)

| Faixa | Quando usar |
|---|---|
| Interno | QA da equipe (lista de e-mails, sem revisão longa) |
| Aberto | Qualquer um no país com o link opt-in (caso atual) |
| Fechado | Conta pessoal nova → produção (12 testadores / 14 dias) |
| Produção | Loja pública oficial |

Fluxo aberto (padrão EducaTudo Pais agora):

1. Teste aberto → criar versão → upload AAB → salvar.
2. Países → só Brasil (não sincronizar com produção vazia).
3. Testadores → “Qualquer pessoa com o link”.
4. Visualizar e confirmar → Salvar.
5. **Visão geral da publicação** → Enviar mudanças para revisão.
6. Esperar **Alterações em análise**. Link opt-in só funciona depois de aprovado.

### D. Após aprovação

- Conferir status da faixa (**Disponível** / ativo).
- Testar o link opt-in logado em conta no país liberado.
- Atualizar a ficha do catálogo (§0) com versão e status.

---

## 2. Modificar app existente (release / hotfix)

Use quando o app **já existe** na Console. Um ciclo = **um app**. Com vários apps, repita o ciclo por ficha.

### Checklist curto

1. Abrir a **ficha** do app (§0) — package e keystore certos.
2. Mudança de código na pasta correta do repo.
3. Bump de versão: **versionCode** sempre sobe; versionName conforme semver.
4. Build AAB com a keystore **desse** app.
5. Play Console → app certo → faixa certa (aberto / fechado / produção).
6. Criar nova versão → upload AAB → notas da versão.
7. Se mudou país / conteúdo / privacidade: revisar essas telas.
8. Visão geral da publicação → enviar para revisão.
9. Atualizar ficha (§0).

### O que NÃO reaproveitar entre apps

- Keystore / alias / senhas  
- `applicationId`  
- AAB de outro package  
- Feature graphic / screenshots de outro produto (só se for white-label consciente)  
- Declarações de conteúdo “copiadas no automático” sem revisar permissões/SDKs  

### Tipos de mudança

| Tipo | Onde mexer | Precisa revisão? |
|---|---|---|
| Só binário (bugfix, feature) | Nova versão na faixa | Sim (envio) |
| Textos/imagens da loja | Detalhes do app | Sim |
| País da faixa | Países / regiões da faixa | Sim |
| Política / dados / anúncios | Conteúdo do app | Sim |
| Trocar faixa (aberto → produção) | Produção + requisitos da conta | Sim + regras extras |

---

## 3. Vários apps na mesma sprint

### Ordem sugerida

1. Listar apps afetados (fichas §0).
2. Agrupar: mesma mudança de código white-label vs mudança só de um app.
3. Para cada app, em sequência:
   - branch/pasta → bump → build → upload → enviar revisão  
   - **não** misturar uploads de dois packages na mesma aba.
4. Planilha mental: App | versionCode enviado | faixa | status revisão.
5. Só marcar “feito” quando a faixa estiver disponível (não só “enviado”).

### Se o código é compartilhado (monorepo / flavors)

- Um flavor = um `applicationId` = uma ficha = um keystore.
- Build com flavor/dart-define explícito no comando.
- Nome do AAB de saída: anotar na ficha para não subir o arquivo errado.

### Se só um app muda

Ignore os outros. Não “aproveite” o envio de revisão de um app para alterar outro sem checklist.

---

## 4. Onde olhar status

| Pergunta | Onde |
|---|---|
| O que está em revisão agora? | **Visão geral da publicação** → Alterações em análise |
| Histórico de envios | Atividades de envio |
| Faixa ativa / link de teste | Testar e lançar → Teste aberto (ou fechado) |
| Link ainda “App not available”? | Revisão não publicada ou conta/país errado |

---

## 5. Produção (só quando for o caso)

Este playbook assume **teste aberto** como distribuição padrão atual.

Para loja oficial (produção), além do AAB e checklist de conteúdo:

- Conta pessoal **nova**: teste fechado com ≥12 testadores opt-in + instalados por ≥14 dias.
- Sem os 12: produção bloqueada; continuar no aberto.
- Depois: criar versão em Produção → países → enviar revisão.

---

## 6. Comandos úteis (Android / Flutter)

```bash
# Versão no pubspec: version: X.Y.Z+N  (N = versionCode)
cd familia
flutter pub get
flutter build appbundle --release --dart-define=APP_ENV=prod
# Saída típica:
# build/app/outputs/bundle/release/app-release.aab
```

Keystore novo (só app novo):

```bash
keytool -genkey -v -keystore upload-keystore.jks -keyalg RSA -keysize 2048 -validity 10000 -alias upload
```

---

## 7. Anti-padrões

- Um keystore para “todos os apps EducaTudo”
- Subir versionCode menor ou igual ao já publicado
- Sincronizar países da faixa com produção vazia (trava edição)
- Enviar revisão com declaração de AD_ID “Não” se o AAB tiver a permission
- Testar o link opt-in antes da análise terminar e achar que “quebramos” a publicação
- Editar dois apps na Console sem fechar o ciclo do primeiro
