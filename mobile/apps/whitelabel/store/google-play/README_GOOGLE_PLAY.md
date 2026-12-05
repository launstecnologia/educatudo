# Assets Google Play — Escola Educa (app família)

Playbook operacional (criar / modificar / vários apps): `familia/docs/PLAYBOOK_GOOGLE_PLAY.md`.

Pasta gerada em 14/11/2026 a partir do Simulator iOS (sem emulador Android local).
As dimensões (1206×2622) são aceitas pela Play Console para **telefone**.

## O que a Play Console pede

| Item | Obrigatório | Arquivo nesta pasta | Spec |
|---|---|---|---|
| Ícone de alta resolução | Sim | `assets/icon_512.png` | PNG 512×512 |
| Feature graphic | Sim | `assets/feature_graphic_1024x500.png` | 1024×500 |
| Screenshots de telefone | Sim (mín. 2) | `screenshots/*.png` | JPEG/PNG, 16:9–9:16 |
| Screenshots tablet 7" | Não | — | opcional |
| Screenshots tablet 10" | Não | — | opcional |
| Trailer YouTube | Não | — | opcional |

## Screenshots sugeridos (ordem na loja)

1. `01_inicio.png` — Home com aluno e atalhos  
2. `02_notas.png` — Notas e provas  
3. `03_agenda.png` — Calendário / agenda  
4. `04_arquivos.png` — Arquivos do professor  
5. `05_mural.png` — Mural de recados  
6. `06_entrada_saida.png` — Entrada/saída e faltas  

Use só as que estiverem corretas (revise os arquivos). Evite tela vazia de comunicação na vitrine.

## Textos sugeridos (loja)

- **Nome do app:** Escola Educa  
- **Descrição curta (80 chars):** Acompanhe notas, agenda e comunicados da escola.  
- **Categoria:** Educação  
- **Contato / privacidade / suporte:** URLs públicas da Launs/EducaTudo  

## Observações

- Prints vieram do **iPhone Simulator**. Para a loja Android o ideal é repetir em um emulador/device Android (mesmo conteúdo).  
- Rode a migration `2026_11_14_responsaveis_foto_url` no tenant antes de demo com foto de perfil.  
- Build AAB: `cd familia && flutter build appbundle --release --dart-define=APP_ENV=prod` (ajustar defines de API).

## Política de privacidade (Play Console)

Use esta URL (após deploy do backend):

`https://educa.educatudo.com/legal/politica-privacidade-app.html`

Alternativas:

- `https://educa.educatudo.com/politica-privacidade-app`
- Política geral (já no ar): `https://educa.educatudo.com/politica-privacidade`
