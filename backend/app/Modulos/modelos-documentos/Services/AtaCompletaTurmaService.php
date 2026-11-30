<?php

namespace App\Modulos\ModelosDocumentos\Services;

/**
 * Ata de resultados finais em tabela única por turma.
 * Lê notas, frequência e situação já homologadas. Não recalcula média.
 */
class AtaCompletaTurmaService
{
    public const DISCIPLINAS_POR_FOLHA = 8;

    public const ALUNOS_POR_FOLHA = 36;

    public const ALUNOS_FOLHA_RESUMO = 32;

    public const ALUNOS_FOLHA_ASSINATURA = 28;

    /** Uma folha só, com legenda e assinaturas, cabe neste tanto de alunos. */
    public const ALUNOS_FOLHA_UNICA = 32;

    /**
     * @param array<string,mixed> $contexto
     */
    public function html(array $contexto): string
    {
        $linhas = $this->linhasUnicas(is_array($contexto['linhas'] ?? null) ? $contexto['linhas'] : []);
        $componentes = self::componentesDasLinhas($linhas);
        $siglas = $this->siglasDosComponentes(
            $componentes,
            is_array($contexto['siglas_cadastro'] ?? null) ? $contexto['siglas_cadastro'] : [],
            is_array($contexto['glossario'] ?? null) ? $contexto['glossario'] : []
        );
        $grupos = $this->gruposDeColunas($componentes, $siglas);
        if (!empty($contexto['embutido'])) {
            return $this->htmlNoLayout($linhas, $grupos);
        }
        $janelas = self::janelas(count($linhas));
        $totalFolhas = max(1, count($janelas) * max(1, count($grupos)));
        $folha = 0;
        $partes = [$this->css()];

        if ($linhas === []) {
            $partes[] = $this->folhaVazia($contexto, 1, 1);

            return implode('', $partes);
        }

        $ultimoGrupo = count($grupos) - 1;
        $ultimaJanela = count($janelas) - 1;
        foreach ($janelas as $ji => $janela) {
            $alunos = array_slice($linhas, $janela[0], $janela[1]);
            foreach ($grupos as $gi => $grupo) {
                $folha++;
                $ultima = $ji === $ultimaJanela && $gi === $ultimoGrupo;
                $partes[] = $this->folha(
                    $contexto,
                    $alunos,
                    $grupo,
                    $janela[0],
                    $folha,
                    $totalFolhas,
                    $ultima,
                    $gi === $ultimoGrupo
                );
            }
        }

        return implode('', $partes);
    }

    /**
     * Só a grade. Cabeçalho, título, rodapé e assinaturas ficam no layout.
     *
     * @param list<array<string,mixed>> $linhas
     * @param list<list<array{chave:string,nome:string,sigla:string}>> $grupos
     */
    private function htmlNoLayout(array $linhas, array $grupos): string
    {
        if ($linhas === [] || $grupos === []) {
            return '<p class="aviso">Nenhuma matrícula válida nesta turma.</p>';
        }
        $partes = [];
        $ultimo = count($grupos) - 1;
        foreach ($grupos as $gi => $grupo) {
            $quebra = $gi > 0 ? ' style="page-break-before:always;"' : '';
            $partes[] = '<div' . $quebra . '>'
                . $this->tabela($linhas, $grupo, 0, $gi === $ultimo)
                . $this->legenda($grupo)
                . '</div>';
        }

        return implode('', $partes);
    }

    /**
     * @param list<array<string,mixed>> $linhas
     * @return array{total:int,aprovados:int,retidos:int,transferidos:int,recuperacao:int,progressao:int,cancelados:int,outros:int,texto:string}
     */
    public function totais(array $linhas): array
    {
        $contagem = [
            'aprovados' => 0,
            'retidos' => 0,
            'transferidos' => 0,
            'recuperacao' => 0,
            'progressao' => 0,
            'cancelados' => 0,
            'outros' => 0,
        ];
        foreach ($this->linhasUnicas($linhas) as $linha) {
            $contagem[$this->grupoDaLinha($linha)]++;
        }
        $total = array_sum($contagem);
        $rotulos = [
            'aprovados' => 'Aprovados',
            'retidos' => 'Retidos',
            'transferidos' => 'Transferidos',
            'recuperacao' => 'Em recuperação',
            'progressao' => 'Progressão parcial',
            'cancelados' => 'Cancelados ou desistentes',
            'outros' => 'Outras situações',
        ];
        $partes = ['Total de alunos: ' . $total];
        foreach ($rotulos as $chave => $rotulo) {
            if ($contagem[$chave] > 0 || in_array($chave, ['aprovados', 'retidos', 'transferidos'], true)) {
                $partes[] = $rotulo . ': ' . $contagem[$chave];
            }
        }

        return [
            'total' => $total,
            'aprovados' => $contagem['aprovados'],
            'retidos' => $contagem['retidos'],
            'transferidos' => $contagem['transferidos'],
            'recuperacao' => $contagem['recuperacao'],
            'progressao' => $contagem['progressao'],
            'cancelados' => $contagem['cancelados'],
            'outros' => $contagem['outros'],
            'texto' => implode(' | ', $partes),
        ];
    }

    /**
     * Fatias [início, quantidade] que cabem em cada folha, na ordem dos alunos.
     *
     * @return list<array{0:int,1:int}>
     */
    public static function janelas(int $total): array
    {
        if ($total <= 0) {
            return [];
        }
        if ($total <= self::ALUNOS_FOLHA_UNICA) {
            return [[0, $total]];
        }

        $ultima = min(self::ALUNOS_FOLHA_ASSINATURA, $total - 1);
        $prefixo = $total - $ultima;
        $primeira = min(self::ALUNOS_FOLHA_RESUMO, $prefixo);
        if ($prefixo === $primeira && $primeira < 4 && $ultima > 4) {
            $mover = min(4 - $primeira, $ultima - 1);
            $primeira += $mover;
            $ultima -= $mover;
            $prefixo = $total - $ultima;
        }

        $janelas = [[0, $primeira]];
        $inicio = $primeira;
        $limite = $total - $ultima;
        while ($inicio < $limite) {
            $qtd = min(self::ALUNOS_POR_FOLHA, $limite - $inicio);
            $janelas[] = [$inicio, $qtd];
            $inicio += $qtd;
        }
        $janelas[] = [$inicio, $total - $inicio];

        return $janelas;
    }

    /**
     * @param list<array<string,mixed>> $linhas
     * @return list<array{chave:string,materia_id:int,nome:string,ordem:int}>
     */
    public static function componentesDasLinhas(array $linhas): array
    {
        $mapa = [];
        foreach ($linhas as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $comps = is_array($linha['componentes'] ?? null) ? $linha['componentes'] : [];
            foreach ($comps as $comp) {
                if (!is_array($comp)) {
                    continue;
                }
                $nome = trim((string) ($comp['materia_nome'] ?? $comp['nome'] ?? ''));
                if ($nome === '') {
                    continue;
                }
                $id = (int) ($comp['materia_id'] ?? 0);
                $chave = $id > 0 ? 'id:' . $id : 'nome:' . mb_strtolower($nome);
                $ordem = (int) ($comp['ordem'] ?? 0);
                if (!isset($mapa[$chave]) || ($ordem > 0 && ($mapa[$chave]['ordem'] === 0 || $ordem < $mapa[$chave]['ordem']))) {
                    $mapa[$chave] = [
                        'chave' => $chave,
                        'materia_id' => $id,
                        'nome' => $nome,
                        'ordem' => $ordem,
                    ];
                }
            }
        }
        $lista = array_values($mapa);
        usort($lista, static function (array $a, array $b): int {
            $oa = $a['ordem'] > 0 ? $a['ordem'] : 9999;
            $ob = $b['ordem'] > 0 ? $b['ordem'] : 9999;
            if ($oa !== $ob) {
                return $oa <=> $ob;
            }

            return strnatcasecmp($a['nome'], $b['nome']);
        });

        return $lista;
    }

    /**
     * @param array<string,mixed> $comp
     */
    public static function textoNota(array $comp): string
    {
        foreach (['conceito', 'nota_texto', 'media_texto'] as $campo) {
            $texto = trim((string) ($comp[$campo] ?? ''));
            if ($texto !== '') {
                return $texto;
            }
        }
        $media = $comp['media_final'] ?? $comp['media'] ?? null;
        if (is_numeric($media)) {
            return number_format((float) $media, 1, ',', '.');
        }
        $situacao = (string) ($comp['situacao'] ?? '');

        return match ($situacao) {
            'dispensado' => 'Disp.',
            'aproveitamento' => 'Aprov.',
            default => '—',
        };
    }

    /**
     * Código da coluna Resultado final: P, R, TR, D ou PC.
     *
     * @param array<string,mixed> $linha
     */
    public static function codigoResultado(array $linha): string
    {
        $aluno = is_array($linha['aluno'] ?? null) ? $linha['aluno'] : [];
        $situacao = strtolower(trim((string) ($linha['situacao'] ?? '')));
        if (!empty($aluno['transferido']) || in_array($situacao, ['transferido', 'transferencia'], true)) {
            return 'TR';
        }

        return match ($situacao) {
            'aprovado', 'aprovado_recuperacao', 'aproveitamento' => 'P',
            'aprovado_conselho' => 'PC',
            'reprovado_rendimento', 'reprovado_frequencia' => 'R',
            'desistente', 'cancelado' => 'D',
            default => '—',
        };
    }

    public static function rotuloDisciplina(string $nome): string
    {
        $limpo = trim($nome);
        if ($limpo === '') {
            return '—';
        }
        $chave = mb_strtolower($limpo);
        $mapa = [
            'língua portuguesa' => 'PORTUGUÊS',
            'lingua portuguesa' => 'PORTUGUÊS',
            'português' => 'PORTUGUÊS',
            'portugues' => 'PORTUGUÊS',
            'matemática' => 'MATEMÁTICA',
            'matematica' => 'MATEMÁTICA',
            'ciências' => 'CIÊNCIAS',
            'ciencias' => 'CIÊNCIAS',
            'geografia' => 'GEOGRAFIA',
            'história' => 'HISTÓRIA',
            'historia' => 'HISTÓRIA',
            'inglês' => 'INGLÊS',
            'ingles' => 'INGLÊS',
            'arte' => 'ARTE',
            'educação artística' => 'ARTE',
            'educacao artistica' => 'ARTE',
            'educação física' => 'ED. FÍSICA',
            'educacao fisica' => 'ED. FÍSICA',
            'ed. física' => 'ED. FÍSICA',
            'ed. fisica' => 'ED. FÍSICA',
        ];
        if (isset($mapa[$chave])) {
            return $mapa[$chave];
        }

        return mb_strtoupper($limpo);
    }

    /**
     * @param list<array<string,mixed>> $linhas
     * @return list<array<string,mixed>>
     */
    private function linhasUnicas(array $linhas): array
    {
        $vistas = [];
        $unicas = [];
        foreach ($linhas as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $aluno = is_array($linha['aluno'] ?? null) ? $linha['aluno'] : [];
            $id = (int) ($aluno['id'] ?? 0);
            $nome = trim((string) ($aluno['nome'] ?? ''));
            $chave = $id > 0 ? 'id:' . $id : 'nome:' . mb_strtolower($nome);
            if ($chave === 'nome:' || isset($vistas[$chave])) {
                continue;
            }
            $vistas[$chave] = true;
            $unicas[] = $linha;
        }
        if (class_exists(\Collator::class)) {
            $collator = new \Collator('pt_BR');
            usort($unicas, static function (array $a, array $b) use ($collator): int {
                $na = (string) ($a['aluno']['nome'] ?? '');
                $nb = (string) ($b['aluno']['nome'] ?? '');

                $cmp = $collator->compare($na, $nb);

                return $cmp === false ? 0 : $cmp;
            });
        } else {
            usort($unicas, static function (array $a, array $b): int {
                return strnatcasecmp((string) ($a['aluno']['nome'] ?? ''), (string) ($b['aluno']['nome'] ?? ''));
            });
        }

        return $unicas;
    }

    /**
     * @param array<string,mixed> $linha
     */
    private function grupoDaLinha(array $linha): string
    {
        $aluno = is_array($linha['aluno'] ?? null) ? $linha['aluno'] : [];
        $situacao = (string) ($linha['situacao'] ?? '');
        if (!empty($aluno['transferido']) || in_array($situacao, ['transferido', 'transferencia'], true)) {
            return 'transferidos';
        }
        $mapa = [
            'aprovados' => ['aprovado', 'aprovado_recuperacao', 'aprovado_conselho', 'aproveitamento'],
            'retidos' => ['reprovado_rendimento', 'reprovado_frequencia'],
            'recuperacao' => ['recuperacao', 'exame_final'],
            'progressao' => ['progressao_parcial', 'dependencia'],
            'cancelados' => ['desistente'],
        ];
        foreach ($mapa as $grupo => $codigos) {
            if (in_array($situacao, $codigos, true)) {
                return $grupo;
            }
        }

        return 'outros';
    }

    /**
     * @param list<array{chave:string,materia_id:int,nome:string,ordem:int}> $componentes
     * @param array<int|string,string> $cadastro
     * @param list<array<string,mixed>> $glossario
     * @return array<string,string> chave do componente => sigla
     */
    private function siglasDosComponentes(array $componentes, array $cadastro, array $glossario): array
    {
        $usadas = [];
        $out = [];
        foreach ($componentes as $comp) {
            $sigla = $this->siglaDe($comp, $cadastro, $glossario, $usadas);
            $usadas[$sigla] = true;
            $out[$comp['chave']] = $sigla;
        }

        return $out;
    }

    /**
     * @param array{chave:string,materia_id:int,nome:string,ordem:int} $comp
     * @param array<int|string,string> $cadastro
     * @param list<array<string,mixed>> $glossario
     * @param array<string,bool> $usadas
     */
    private function siglaDe(array $comp, array $cadastro, array $glossario, array $usadas): string
    {
        $id = (int) $comp['materia_id'];
        $candidata = '';
        if ($id > 0 && isset($cadastro[$id]) && trim((string) $cadastro[$id]) !== '') {
            $candidata = (string) $cadastro[$id];
        }
        $nomeChave = mb_strtolower($comp['nome']);
        if ($candidata === '' && isset($cadastro[$nomeChave]) && trim((string) $cadastro[$nomeChave]) !== '') {
            $candidata = (string) $cadastro[$nomeChave];
        }
        if ($candidata === '') {
            $slug = $this->slug($comp['nome']);
            foreach ($glossario as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $siglaItem = trim((string) ($item['sigla'] ?? ''));
                if ($siglaItem === '') {
                    continue;
                }
                $slugItem = strtolower(trim((string) ($item['slug'] ?? '')));
                $nomeItem = mb_strtolower(trim((string) ($item['nome'] ?? '')));
                if (($slugItem !== '' && $slugItem === $slug) || ($nomeItem !== '' && $nomeItem === $nomeChave)) {
                    $candidata = $siglaItem;
                    break;
                }
            }
        }
        if ($candidata === '') {
            $candidata = $this->siglaDoNome($comp['nome']);
        }
        $candidata = strtoupper((string) preg_replace('/[^A-Z0-9]/i', '', $candidata));
        $candidata = substr($candidata, 0, 12);
        if ($candidata === '') {
            $candidata = 'DISC';
        }
        $base = $candidata;
        $n = 2;
        while (isset($usadas[$candidata])) {
            $candidata = substr($base, 0, 10) . $n;
            $n++;
        }

        return $candidata;
    }

    private function siglaDoNome(string $nome): string
    {
        $limpo = $this->semAcento(mb_strtolower($nome));
        $palavras = preg_split('/[^a-z0-9]+/i', $limpo) ?: [];
        $ignorar = ['de', 'da', 'do', 'das', 'dos', 'e', 'a', 'o', 'em', 'para'];
        $letras = '';
        $uteis = [];
        foreach ($palavras as $palavra) {
            if ($palavra === '' || in_array($palavra, $ignorar, true)) {
                continue;
            }
            $uteis[] = $palavra;
            $letras .= substr($palavra, 0, 1);
            if (strlen($letras) >= 4) {
                break;
            }
        }
        if (count($uteis) >= 2 && $letras !== '') {
            return strtoupper(substr($letras, 0, 4));
        }
        $uma = $uteis[0] ?? '';

        return strtoupper(substr($uma !== '' ? $uma : 'disc', 0, 4));
    }

    private function slug(string $nome): string
    {
        $limpo = $this->semAcento(mb_strtolower($nome));
        $limpo = preg_replace('/[^a-z0-9]+/', '_', $limpo) ?? '';

        return trim($limpo, '_');
    }

    private function semAcento(string $texto): string
    {
        return strtr($texto, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'ê' => 'e',
            'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u',
            'ç' => 'c',
        ]);
    }

    /**
     * @param list<array{chave:string,materia_id:int,nome:string,ordem:int}> $componentes
     * @param array<string,string> $siglas
     * @return list<list<array{chave:string,materia_id:int,nome:string,ordem:int,sigla:string}>>
     */
    private function gruposDeColunas(array $componentes, array $siglas): array
    {
        $comSigla = [];
        foreach ($componentes as $comp) {
            $comp['sigla'] = $siglas[$comp['chave']] ?? 'DISC';
            $comSigla[] = $comp;
        }
        if ($comSigla === []) {
            return [[]];
        }

        return array_chunk($comSigla, self::DISCIPLINAS_POR_FOLHA);
    }

    /**
     * @param array<string,mixed> $contexto
     * @param list<array<string,mixed>> $alunos
     * @param list<array{chave:string,nome:string,sigla:string}> $grupo
     */
    private function folha(
        array $contexto,
        array $alunos,
        array $grupo,
        int $offset,
        int $numero,
        int $total,
        bool $ultima,
        bool $comResultado
    ): string {
        $classe = $ultima ? 'folha ultima' : 'folha';
        $html = '<section class="' . $classe . '">';
        $html .= $this->cabecalho($contexto, $numero, $total);
        $html .= $this->tabela($alunos, $grupo, $offset, $comResultado);
        if ($ultima) {
            $html .= $this->legenda($grupo);
        }
        if ($ultima && empty($contexto['embutido'])) {
            $html .= $this->assinaturas($contexto);
        }
        $html .= '</section>';

        return $html;
    }

    /**
     * @param array<string,mixed> $contexto
     */
    private function folhaVazia(array $contexto, int $numero, int $total): string
    {
        $assinaturas = empty($contexto['embutido']) ? $this->assinaturas($contexto) : '';

        return '<section class="folha ultima">'
            . $this->cabecalho($contexto, $numero, $total)
            . '<p class="aviso">Nenhuma matrícula válida nesta turma.</p>'
            . $assinaturas
            . '</section>';
    }

    /**
     * @param array<string,mixed> $contexto
     */
    private function cabecalho(array $contexto, int $numero, int $total): string
    {
        $ano = (string) ($contexto['ano_letivo'] ?? '');
        if (!empty($contexto['embutido'])) {
            $linha = array_filter([
                $this->par('Escola', (string) ($contexto['escola_nome'] ?? '')),
                $this->par('Turma', (string) ($contexto['turma_nome'] ?? '')),
                $this->par('Ano', $ano),
            ]);

            return '<p class="meta">' . implode(' · ', $linha) . ' · Página ' . $numero . ' de ' . $total . '</p>';
        }
        $ident = array_filter([
            $ano !== '' ? $ano : date('Y'),
            trim((string) ($contexto['turno'] ?? '')),
            trim((string) ($contexto['etapa'] ?? '')),
            trim((string) ($contexto['turma_nome'] ?? '')),
        ], static fn ($v) => $v !== '' && $v !== '—');
        $linhasIdent = '';
        foreach ($ident as $item) {
            $linhasIdent .= '<div>' . $this->e(mb_strtoupper((string) $item)) . '</div>';
        }

        return '<header class="topo">'
            . '<table class="timbre"><tr>'
            . '<td class="logo"><!--LOGO--></td>'
            . '<td><h1>ATA CONSELHO FINAL - RENDIMENTO ESCOLAR</h1></td>'
            . '</tr></table>'
            . '<div class="ident">' . $linhasIdent . '</div>'
            . '<p class="pagina">Página ' . $numero . ' de ' . $total . '</p>'
            . '</header>';
    }

    private function par(string $rotulo, string $valor): string
    {
        $valor = trim($valor);
        if ($valor === '' || $valor === '—') {
            return '';
        }

        return $this->e($rotulo) . ': ' . $this->e($valor);
    }

    /**
     * @param list<array<string,mixed>> $alunos
     * @param list<array{chave:string,nome:string,sigla:string}> $grupo
     */
    private function tabela(array $alunos, array $grupo, int $offset, bool $comResultado): string
    {
        $colspanAviso = 2 + count($grupo) + ($comResultado ? 1 : 0);
        $html = '<table class="ata">' . $this->colgroup(count($grupo), $comResultado)
            . '<thead><tr>'
            . '<th class="nome">NOME DO ALUNO</th><th class="num">Nº</th>';
        foreach ($grupo as $comp) {
            $html .= '<th class="disc"><span>' . $this->e(self::rotuloDisciplina((string) ($comp['nome'] ?? ''))) . '</span></th>';
        }
        if ($comResultado) {
            $html .= '<th class="resultado"><span>RESULTADO FINAL</span></th>';
        }
        $html .= '</tr></thead><tbody>';
        if ($grupo === [] && $alunos !== []) {
            $html .= '<tr><td colspan="' . $colspanAviso . '">Nenhum componente curricular consolidado para esta turma.</td></tr>';
        }
        $i = $offset;
        foreach ($alunos as $linha) {
            $i++;
            $aluno = is_array($linha['aluno'] ?? null) ? $linha['aluno'] : [];
            $situacao = strtolower(trim((string) ($linha['situacao'] ?? '')));
            $transferido = !empty($aluno['transferido']) || in_array($situacao, ['transferido', 'transferencia'], true);
            $notas = $this->notasPorChave($linha);
            $html .= '<tr>'
                . '<td class="nome">' . $this->e($aluno['nome'] ?? '') . '</td>'
                . '<td class="num">' . $i . '</td>';
            foreach ($grupo as $comp) {
                if ($transferido) {
                    $texto = 'TR';
                } else {
                    $celula = $notas[$comp['chave']] ?? null;
                    $texto = is_array($celula) ? self::textoNota($celula) : '—';
                }
                $html .= '<td class="nota">' . $this->e($texto) . '</td>';
            }
            if ($comResultado) {
                $html .= '<td class="resultado">' . $this->e(self::codigoResultado($linha)) . '</td>';
            }
            $html .= '</tr>';
        }
        if ($alunos === []) {
            $html .= '<tr><td colspan="' . max(3, $colspanAviso) . '">Nenhum aluno neste recorte.</td></tr>';
        }

        return $html . '</tbody></table>';
    }

    /**
     * Larguras iniciais. O editor substitui este colgroup quando o usuário arrasta as colunas.
     */
    private function colgroup(int $disciplinas, bool $comResultado): string
    {
        $cauda = $comResultado ? 8.0 : 0.0;
        $resto = max(1.0, 100.0 - 32.0 - $cauda);
        $cada = $disciplinas > 0 ? $resto / $disciplinas : 0.0;
        $pesos = [28.0, 4.0];
        for ($i = 0; $i < $disciplinas; $i++) {
            $pesos[] = $cada;
        }
        if ($comResultado) {
            $pesos[] = 8.0;
        }
        $soma = array_sum($pesos) ?: 1.0;
        $html = '<colgroup>';
        foreach ($pesos as $peso) {
            $html .= '<col style="width:' . number_format($peso / $soma * 100, 2, '.', '') . '%">';
        }

        return $html . '</colgroup>';
    }

    /**
     * @param array<string,mixed> $linha
     * @return array<string,array<string,mixed>>
     */
    private function notasPorChave(array $linha): array
    {
        $out = [];
        $comps = is_array($linha['componentes'] ?? null) ? $linha['componentes'] : [];
        foreach ($comps as $comp) {
            if (!is_array($comp)) {
                continue;
            }
            $nome = trim((string) ($comp['materia_nome'] ?? $comp['nome'] ?? ''));
            $id = (int) ($comp['materia_id'] ?? 0);
            $chave = $id > 0 ? 'id:' . $id : 'nome:' . mb_strtolower($nome);
            if ($chave === 'nome:') {
                continue;
            }
            $out[$chave] = $comp;
        }

        return $out;
    }

    /**
     * @param list<array{nome:string,sigla:string}> $grupo
     */
    private function legenda(array $grupo): string
    {
        return '<p class="legenda">(P) PROMOVIDO - (R) RETIDO - (TR) TRANSFERIDO - (D) DESISTENTE - (PC) PROMOVIDO PELO CONSELHO</p>';
    }

    /**
     * @param array<string,mixed> $contexto
     */
    private function assinaturas(array $contexto): string
    {
        $local = trim((string) ($contexto['cidade_data'] ?? ''));
        $diretor = trim((string) ($contexto['diretor_nome'] ?? ''));
        $secretario = trim((string) ($contexto['secretario_nome'] ?? ''));
        if ($diretor === '') {
            $diretor = 'Direção';
        }
        if ($secretario === '') {
            $secretario = 'Secretaria';
        }

        return '<div class="fecho">'
            . ($local !== '' ? '<p class="local">' . $this->e($local) . '</p>' : '')
            . '<table class="assinaturas"><tr>'
            . '<td><span>' . $this->e($diretor) . '<br>DIRETOR DE ENSINO</span></td>'
            . '<td><span>' . $this->e($secretario) . '<br>SECRETÁRIA ESCOLAR</span></td>'
            . '</tr></table></div>';
    }

    private function css(): string
    {
        return '<style>
@page { margin: 8mm; }
body { font-family: DejaVu Sans, sans-serif; color: #111; font-size: 9pt; }
.folha { page-break-after: always; }
.folha.ultima { page-break-after: auto; }
.timbre { width: 100%; border-collapse: collapse; margin: 0 0 4px; }
.timbre td { border: none; vertical-align: middle; padding: 0; }
.logo { width: 70px; }
.logo img { max-height: 42px; max-width: 64px; }
.escola { font-size: 11pt; font-weight: bold; text-align: center; }
.sub, .meta, .pagina, .legenda { font-size: 8pt; color: #333; text-align: center; margin: 0; }
h1 { font-size: 12pt; text-align: center; margin: 0; letter-spacing: .02em; }
.ident { font-size: 9pt; font-weight: bold; line-height: 1.35; margin: 4px 0 6px; }
.pagina { margin: 2px 0 6px; }
table.resumo { width: 220px; border-collapse: collapse; margin: 0 0 8px; font-size: 8pt; }
table.resumo th, table.resumo td { border: 1px solid #d1d5db; padding: 2px 6px; }
table.resumo th { background: #f3f4f6; text-align: left; }
table.resumo td.qtd { text-align: right; }
.pendencias { border: 1px solid #fcd34d; background: #fffbeb; color: #92400e; font-size: 8pt; padding: 4px 8px; margin: 0 0 8px; }
.pendencias ul { margin: 4px 0 0; padding-left: 16px; }
table.ata { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 8pt; }
table.ata th, table.ata td { border: 1px solid #111; padding: 1px 2px; vertical-align: middle; }
table.ata th { background: #fff; font-size: 7pt; text-align: center; font-weight: bold; }
table.ata th.disc, table.ata th.resultado { height: 118px; vertical-align: bottom; padding: 2px 0 4px; }
table.ata th.disc span, table.ata th.resultado span { display: inline-block; writing-mode: vertical-rl; transform: rotate(180deg); white-space: nowrap; font-size: 7pt; line-height: 1; }
table.ata td.nota, table.ata td.num, table.ata td.resultado { text-align: center; }
table.ata td.nome, table.ata th.nome { text-align: left; padding-left: 4px; }
table.ata th.num, table.ata td.num { width: 4%; }
table.ata th.resultado, table.ata td.resultado { width: 8%; font-weight: bold; }
.legenda { text-align: left; margin: 4px 0 0; }
.aviso { font-size: 9pt; margin: 8px 0; }
.local { text-align: center; margin: 10px 0 0; font-size: 9pt; }
table.assinaturas { width: 100%; border-collapse: collapse; margin-top: 8px; }
table.assinaturas td { border: none; text-align: center; padding-top: 22px; width: 50%; }
table.assinaturas span { display: block; border-top: 1px solid #333; margin: 0 24px; padding-top: 4px; font-size: 8pt; }
</style>';
    }

    private function e(mixed $valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}
