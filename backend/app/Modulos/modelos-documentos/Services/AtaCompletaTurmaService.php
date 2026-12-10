<?php

namespace App\Modulos\ModelosDocumentos\Services;

/**
 * Ata de resultados finais em tabela única por turma.
 * Lê notas, frequência e situação já homologadas. Não recalcula média.
 */
class AtaCompletaTurmaService
{
    public const DISCIPLINAS_POR_FOLHA = 24;

    /** Tipos que não entram na ata do ano regular. */
    public const TIPOS_FORA_DA_ATA = [
        'itinerario_formativo',
        'eletiva',
        'extracurricular',
        'complementar',
    ];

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
            return $this->htmlNoLayout($contexto, $linhas, $grupos);
        }
        if (self::temPrevia($linhas)) {
            $contexto['marca_previa'] = true;
        }
        $janelas = self::janelas(count($linhas));
        $totalFolhas = max(1, count($janelas) * max(1, count($grupos)));
        $folha = 0;
        $partes = [$this->css()];
        if (self::temPrevia($linhas)) {
            $partes[] = '<p class="previa">Documento em prévia — o resultado ainda não foi homologado. Os números podem mudar até o fechamento.</p>';
        }

        if ($linhas === []) {
            $partes[] = $this->folhaVazia($contexto, 1, 1);

            return $this->documento(implode('', $partes), $this->tituloAta($contexto));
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

        return $this->documento(implode('', $partes), $this->tituloAta($contexto));
    }

    /**
     * Uma ata em seguida da outra. Cada contexto é um itinerário.
     *
     * @param list<array<string,mixed>> $contextos
     */
    public function htmlLista(array $contextos): string
    {
        $contextos = array_values(array_filter($contextos, 'is_array'));
        if (count($contextos) <= 1) {
            return $this->html($contextos[0] ?? ['linhas' => []]);
        }
        $ultimo = count($contextos) - 1;
        $secoes = [];
        foreach ($contextos as $i => $contexto) {
            $html = $this->html($contexto);
            $html = preg_replace('/^.*?<body>/s', '', $html) ?? $html;
            $html = preg_replace('/<\/body>.*$/s', '', $html) ?? $html;
            $html = preg_replace('/<style\b[^>]*>.*?<\/style>/s', '', $html) ?? $html;
            if ($i < $ultimo) {
                $html = str_replace('folha ultima', 'folha', $html);
            }
            $secoes[] = $html;
        }

        $tituloLista = 'Ata conselho';
        foreach ($contextos as $ctxTitulo) {
            if (!is_array($ctxTitulo)) {
                continue;
            }
            if (self::temPrevia(is_array($ctxTitulo['linhas'] ?? null) ? $ctxTitulo['linhas'] : [])) {
                $ctxTitulo['marca_previa'] = true;
            }
            $tituloLista = $this->tituloAta($ctxTitulo);
            break;
        }

        return $this->documento($this->css() . implode('', $secoes), $tituloLista);
    }

    private function documento(string $miolo, string $titulo = 'Ata conselho'): string
    {
        $titulo = trim($titulo) !== '' ? $titulo : 'Ata conselho';

        return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><title>'
            . htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8')
            . '</title></head><body>'
            . $miolo
            . '</body></html>';
    }

    /**
     * Só a grade. Cabeçalho, título, rodapé e assinaturas ficam no layout.
     *
     * @param array<string,mixed> $contexto
     * @param list<array<string,mixed>> $linhas
     * @param list<list<array{chave:string,nome:string,sigla:string}>> $grupos
     */
    private function htmlNoLayout(array $contexto, array $linhas, array $grupos): string
    {
        if ($linhas === [] || $grupos === []) {
            return '<p class="aviso">Nenhuma matrícula válida nesta turma.</p>';
        }
        if (self::temPrevia($linhas)) {
            $contexto['marca_previa'] = true;
        }
        $partes = [];
        if (self::temPrevia($linhas)) {
            $partes[] = '<p class="previa">Documento em prévia — o resultado ainda não foi homologado. Os números podem mudar até o fechamento.</p>';
        }
        $ultimo = count($grupos) - 1;
        foreach ($grupos as $gi => $grupo) {
            $quebra = $gi > 0 ? ' style="page-break-before:always;"' : '';
            $partes[] = '<div' . $quebra . '>'
                . $this->tabela($contexto, $linhas, $grupo, 0, $gi === $ultimo)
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

        return [[0, $total]];
    }

    /**
     * Ata do conselho lista a formação geral do ano. Itinerário, eletiva e extra ficam de fora.
     * Desdobramento (frente) some quando o componente pai já tem nota.
     *
     * @param list<array<string,mixed>> $linhas
     * @param array<int, array{tipo?:string,pai_id?:int,nome?:string}> $cadastro
     * @return list<array<string,mixed>>
     */
    public static function linhasDoAnoRegular(array $linhas, array $cadastro, array $idsDaMatriz = []): array
    {
        if ($cadastro === []) {
            return $linhas;
        }
        $manter = [];
        foreach ($idsDaMatriz as $idMatriz) {
            $idMatriz = (int) $idMatriz;
            if ($idMatriz > 0) {
                $manter[$idMatriz] = true;
            }
        }
        $out = [];
        foreach ($linhas as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $comps = self::ancorarLinhaDoBoletim(
                is_array($linha['componentes'] ?? null) ? $linha['componentes'] : [],
                $cadastro
            );
            $minima = is_array($linha['regra'] ?? null) ? ($linha['regra']['media_minima'] ?? null) : null;
            $paisPresentes = [];
            foreach ($comps as $comp) {
                if (!is_array($comp)) {
                    continue;
                }
                $id = (int) ($comp['materia_id'] ?? 0);
                $meta = $cadastro[$id] ?? null;
                $notaDaMae = self::notaVisivel($comp, $minima)
                    || (!empty($comp['linha_boletim']) && self::textoNota($comp) !== '');
                $naMatriz = $id > 0 && isset($manter[$id]);
                if ($id > 0 && is_array($meta) && (int) ($meta['pai_id'] ?? 0) === 0 && ($naMatriz || !self::tipoForaDaAta((string) ($meta['tipo'] ?? ''))) && $notaDaMae) {
                    $paisPresentes[$id] = true;
                }
            }
            $mantidos = [];
            $vistos = [];
            foreach ($comps as $comp) {
                if (!is_array($comp)) {
                    continue;
                }
                $id = (int) ($comp['materia_id'] ?? 0);
                $meta = $id > 0 && isset($cadastro[$id]) && is_array($cadastro[$id]) ? $cadastro[$id] : null;
                $naMatriz = $id > 0 && isset($manter[$id]);
                if ($meta !== null && !$naMatriz && self::tipoForaDaAta((string) ($meta['tipo'] ?? ''))) {
                    continue;
                }
                $paiId = $meta !== null ? (int) ($meta['pai_id'] ?? 0) : 0;
                if ($paiId > 0) {
                    $pai = isset($cadastro[$paiId]) && is_array($cadastro[$paiId]) ? $cadastro[$paiId] : null;
                    $paiNaMatriz = isset($manter[$paiId]);
                    if ($pai === null || (!$paiNaMatriz && self::tipoForaDaAta((string) ($pai['tipo'] ?? '')))) {
                        continue;
                    }
                    if (!empty($paisPresentes[$paiId])) {
                        continue;
                    }
                    $comp['materia_id'] = $paiId;
                    $comp['materia_nome'] = (string) ($pai['nome'] ?? ($comp['materia_nome'] ?? ''));
                    $id = $paiId;
                }
                $nome = trim((string) ($comp['materia_nome'] ?? $comp['nome'] ?? ''));
                $chave = $id > 0 ? 'id:' . $id : 'nome:' . mb_strtolower($nome);
                if ($chave === 'nome:') {
                    continue;
                }
                if (isset($vistos[$chave])) {
                    $idx = $vistos[$chave];
                    $atual = $mantidos[$idx];
                    if ($paiId > 0 && is_array($atual)) {
                        $mantidos[$idx] = self::mediaDasFrentes($atual, $comp);
                        continue;
                    }
                    $boletim = !empty($comp['linha_boletim']) && self::textoNota($comp) !== '';
                    $atualBoletim = is_array($atual) && !empty($atual['linha_boletim']) && self::textoNota($atual) !== '';
                    if ($boletim && !$atualBoletim) {
                        $mantidos[$idx] = $comp;
                    } elseif (!$atualBoletim && !self::notaVisivel($atual, $minima) && self::notaVisivel($comp, $minima)) {
                        $mantidos[$idx] = $comp;
                    }
                    continue;
                }
                $vistos[$chave] = count($mantidos);
                $mantidos[] = $comp;
            }
            $linha['componentes'] = $mantidos;
            $out[] = $linha;
        }

        return $out;
    }

    public static function tipoForaDaAta(string $tipo): bool
    {
        return in_array($tipo, self::TIPOS_FORA_DA_ATA, true);
    }

    /**
     * A linha única do boletim (Língua Portuguesa) grava sem id de matéria.
     * Aqui ela assume o id da mãe no cadastro, para a ata usar a mesma nota.
     *
     * @param list<array<string,mixed>> $comps
     * @param array<int, array{tipo?:string,pai_id?:int,nome?:string}> $cadastro
     * @return list<array<string,mixed>>
     */
    private static function ancorarLinhaDoBoletim(array $comps, array $cadastro): array
    {
        $paiPorNome = [];
        foreach ($cadastro as $idCad => $meta) {
            if (!is_array($meta) || (int) ($meta['pai_id'] ?? 0) > 0 || self::tipoForaDaAta((string) ($meta['tipo'] ?? ''))) {
                continue;
            }
            $chave = self::chaveNome((string) ($meta['nome'] ?? ''));
            if ($chave !== '') {
                $paiPorNome[$chave] = (int) $idCad;
            }
        }
        if (!isset($paiPorNome['portugues']) && isset($paiPorNome['lingua portuguesa'])) {
            $paiPorNome['portugues'] = $paiPorNome['lingua portuguesa'];
        }
        if (!isset($paiPorNome['lingua portuguesa']) && isset($paiPorNome['portugues'])) {
            $paiPorNome['lingua portuguesa'] = $paiPorNome['portugues'];
        }
        if ($paiPorNome === []) {
            return $comps;
        }
        foreach ($comps as $i => $comp) {
            if (!is_array($comp) || (int) ($comp['materia_id'] ?? 0) > 0) {
                continue;
            }
            $nome = trim((string) ($comp['materia_nome'] ?? $comp['nome'] ?? ''));
            $paiId = $paiPorNome[self::chaveNome($nome)] ?? 0;
            if ($paiId <= 0) {
                continue;
            }
            $comp['materia_id'] = $paiId;
            $comp['materia_nome'] = (string) ($cadastro[$paiId]['nome'] ?? $nome);
            $comp['linha_boletim'] = true;
            $comps[$i] = $comp;
        }

        return $comps;
    }

    public static function chaveNome(string $nome): string
    {
        $nome = mb_strtolower(trim($nome));
        $nome = strtr($nome, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
            'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ü' => 'u', 'ç' => 'c',
        ]);
        $nome = preg_replace('/\s+/', ' ', $nome);

        return is_string($nome) ? $nome : '';
    }

    /**
     * Quando o boletim oficial da turma lista as matérias, a ata fica nesse conjunto.
     * A linha única (sem id) entra pelo nome da mãe. Itinerário sai mesmo com nota.
     *
     * @param list<array<string,mixed>> $linhas
     * @param list<int> $permitidas
     * @param list<int> $bloqueadas
     * @param array<int, array{tipo?:string,pai_id?:int,nome?:string}> $cadastro
     * @return list<array<string,mixed>>
     */
    public static function linhasSomenteMaterias(array $linhas, array $permitidas, array $bloqueadas, array $cadastro = []): array
    {
        $permitidasMapa = [];
        foreach ($permitidas as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $permitidasMapa[$id] = true;
            }
        }
        $bloqueadasMapa = [];
        foreach ($bloqueadas as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $bloqueadasMapa[$id] = true;
            }
        }
        if ($permitidasMapa === [] && $bloqueadasMapa === []) {
            return $linhas;
        }
        $aceitas = $permitidasMapa;
        foreach (array_keys($permitidasMapa) as $id) {
            $meta = $cadastro[$id] ?? null;
            $pai = is_array($meta) ? (int) ($meta['pai_id'] ?? 0) : 0;
            if ($pai > 0 && !isset($bloqueadasMapa[$pai])) {
                $aceitas[$pai] = true;
            }
        }
        $nomesAceitos = [];
        foreach (array_keys($aceitas) as $id) {
            $nome = self::chaveNome((string) (($cadastro[$id]['nome'] ?? '')));
            if ($nome !== '') {
                $nomesAceitos[$nome] = $id;
            }
        }
        $out = [];
        foreach ($linhas as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $mantidos = [];
            $comps = is_array($linha['componentes'] ?? null) ? $linha['componentes'] : [];
            foreach ($comps as $comp) {
                if (!is_array($comp)) {
                    continue;
                }
                $id = (int) ($comp['materia_id'] ?? 0);
                if ($id > 0 && isset($bloqueadasMapa[$id])) {
                    continue;
                }
                if ($id <= 0) {
                    $chave = self::chaveNome((string) ($comp['materia_nome'] ?? $comp['nome'] ?? ''));
                    $idNome = $nomesAceitos[$chave] ?? 0;
                    if ($idNome <= 0) {
                        continue;
                    }
                    $comp['materia_id'] = $idNome;
                    $comp['linha_boletim'] = true;
                    $mantidos[] = $comp;
                    continue;
                }
                if ($permitidasMapa !== [] && !isset($aceitas[$id])) {
                    continue;
                }
                $mantidos[] = $comp;
            }
            $linha['componentes'] = $mantidos;
            $out[] = $linha;
        }

        return $out;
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
    /**
     * Várias frentes da mesma área viram a média, não a nota da primeira.
     *
     * @param array<string,mixed> $atual
     * @param array<string,mixed> $novo
     * @return array<string,mixed>
     */
    private static function mediaDasFrentes(array $atual, array $novo): array
    {
        $valores = [];
        foreach ([$atual, $novo] as $item) {
            if (isset($item['_frentes']) && is_array($item['_frentes'])) {
                foreach ($item['_frentes'] as $valor) {
                    if (is_numeric($valor)) {
                        $valores[] = (float) $valor;
                    }
                }
                continue;
            }
            $media = $item['media_final'] ?? $item['media'] ?? null;
            if (is_numeric($media)) {
                $valores[] = (float) $media;
            }
        }
        if (count($valores) < 2) {
            return $atual;
        }
        $media = array_sum($valores) / count($valores);
        $atual['media_final'] = $media;
        $atual['media'] = $media;
        $atual['_frentes'] = $valores;
        unset($atual['conceito'], $atual['nota_texto'], $atual['media_texto']);

        return $atual;
    }

    public static function textoNota(array $comp): string
    {
        foreach (['conceito', 'nota_texto', 'media_texto'] as $campo) {
            $texto = trim((string) ($comp[$campo] ?? ''));
            if ($texto !== '') {
                return self::notaColagNaAta($texto);
            }
        }
        $media = $comp['media_final'] ?? $comp['media'] ?? null;
        if (is_numeric($media)) {
            return self::notaColagNaAta(number_format((float) $media, 1, ',', '.'));
        }
        $situacao = (string) ($comp['situacao'] ?? '');

        return match ($situacao) {
            'dispensado' => 'Disp.',
            'aproveitamento' => 'Aprov.',
            default => '',
        };
    }

    /**
     * No Colag, a ata do consolidado mostra 7,0 no lugar de 6,5. O boletim não usa isto.
     */
    private static function notaColagNaAta(string $texto): string
    {
        if (!\App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()) {
            return $texto;
        }
        $numero = str_replace(',', '.', $texto);
        if (!is_numeric($numero)) {
            return $texto;
        }
        $ajustada = \App\Modulos\Boletim26Colag\Services\Boletim26ColagService::notaExibidaNaAta((float) $numero);
        if (abs($ajustada - (float) $numero) < 0.001) {
            return $texto;
        }

        return number_format($ajustada, 1, ',', '.');
    }

    /**
     * Nota ainda abaixo da média fica em branco: recuperação e conselho não fecharam a disciplina.
     *
     * @param array<string,mixed> $comp
     */
    public static function notaAbaixoDaMedia(array $comp, mixed $minima): bool
    {
        if (!is_numeric($minima)) {
            return false;
        }
        $media = $comp['media_final'] ?? $comp['media'] ?? null;
        if (!is_numeric($media)) {
            return false;
        }

        return round((float) $media, 1) < round((float) $minima, 1);
    }

    /**
     * Nota que entra na ata: existe e já atingiu a média mínima.
     *
     * @param array<string,mixed> $comp
     */
    public static function notaVisivel(array $comp, mixed $minima): bool
    {
        return self::textoNota($comp) !== '' && !self::notaAbaixoDaMedia($comp, $minima);
    }

    /**
     * Todas as disciplinas desta linha já passaram da média.
     *
     * @param array<string,mixed> $linha
     */
    public static function passouDaMedia(array $linha): bool
    {
        $minima = is_array($linha['regra'] ?? null) ? ($linha['regra']['media_minima'] ?? null) : null;
        if (!is_numeric($minima) && is_numeric($linha['nota_minima'] ?? null)) {
            $minima = $linha['nota_minima'];
        }
        $comps = is_array($linha['componentes'] ?? null) ? $linha['componentes'] : [];
        if ($comps === []) {
            return false;
        }
        foreach ($comps as $comp) {
            if (!is_array($comp) || !self::componenteAprovado($comp, $minima)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Disciplina já aprovada no boletim, ou com nota na média quando a mínima existe.
     *
     * @param array<string,mixed> $comp
     */
    public static function componenteAprovado(array $comp, mixed $minima): bool
    {
        if (is_numeric($minima)) {
            return self::notaVisivel($comp, $minima);
        }
        $situacao = strtolower(trim((string) ($comp['situacao'] ?? '')));

        return in_array($situacao, ['aprovado', 'aprovado_recuperacao', 'aproveitamento', 'dispensado'], true);
    }

    /**
     * Código da coluna Resultado final: P, R, TR, D ou PC.
     * Quem já passou da média sai como P, mesmo com o conselho ainda aberto.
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
        if (in_array($situacao, ['desistente', 'cancelado'], true)) {
            return 'D';
        }
        if ($situacao === 'aprovado_conselho') {
            // Documento oficial: a sigla do nome oficial (D6), não um código próprio da ata.
            $oficial = \App\Modulos\Fechamento\Services\CalculoResultadoService::rotuloOficialDoCodigo('aprovado_conselho', '');

            return self::siglaDoNomeOficial($oficial);
        }
        $homologada = self::linhaHomologada($linha);
        if (!$homologada && in_array($situacao, ['reprovado_rendimento', 'reprovado_frequencia', 'reprovado'], true)) {
            return 'Cursando';
        }
        if (in_array($situacao, ['reprovado_rendimento', 'reprovado_frequencia'], true)) {
            return 'R';
        }
        if (self::passouDaMedia($linha) || in_array($situacao, ['aprovado', 'aprovado_recuperacao', 'aproveitamento'], true)) {
            return 'P';
        }

        return '—';
    }

    /** Sigla da ata a partir do nome oficial do resultado. */
    private static function siglaDoNomeOficial(string $nome): string
    {
        $nome = mb_strtolower(trim($nome), 'UTF-8');
        if (str_starts_with($nome, 'aprovado') || str_starts_with($nome, 'promovido')) {
            return 'P';
        }
        if (str_starts_with($nome, 'retido') || str_starts_with($nome, 'reprovado')) {
            return 'R';
        }

        return '—';
    }

    /** Legenda das siglas da ata (uma fonte para o HTML, o PDF e a planilha). */
    public static function legendaResultados(): string
    {
        return '(P) PROMOVIDO - (R) RETIDO - (TR) TRANSFERIDO - (D) DESISTENTE';
    }

    /**
     * @param array<string,mixed> $linha
     */
    public static function linhaHomologada(array $linha): bool
    {
        return ($linha['status'] ?? '') === 'homologado' || !empty($linha['_persistido_homologado']);
    }

    /**
     * @param list<array<string,mixed>> $linhas
     */
    public static function temPrevia(array $linhas): bool
    {
        foreach ($linhas as $linha) {
            if (is_array($linha) && !self::linhaHomologada($linha)) {
                return true;
            }
        }

        return false;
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
            'língua inglesa' => 'INGLÊS',
            'lingua inglesa' => 'INGLÊS',
            'espanhol' => 'ESPANHOL',
            'língua espanhola' => 'ESPANHOL',
            'lingua espanhola' => 'ESPANHOL',
            'física' => 'FÍSICA',
            'fisica' => 'FÍSICA',
            'química' => 'QUÍMICA',
            'quimica' => 'QUÍMICA',
            'biologia' => 'BIOLOGIA',
            'filosofia' => 'FILOSOFIA',
            'sociologia' => 'SOCIOLOGIA',
            'arte' => 'ARTE',
            'artes' => 'ARTE',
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
                $cmpNum = self::compararNumeroChamada($a, $b);
                if ($cmpNum !== 0) {
                    return $cmpNum;
                }
                $na = (string) ($a['aluno']['nome'] ?? '');
                $nb = (string) ($b['aluno']['nome'] ?? '');
                $cmp = $collator->compare($na, $nb);

                return $cmp === false ? 0 : $cmp;
            });
        } else {
            usort($unicas, static function (array $a, array $b): int {
                $cmpNum = self::compararNumeroChamada($a, $b);
                if ($cmpNum !== 0) {
                    return $cmpNum;
                }

                return strnatcasecmp((string) ($a['aluno']['nome'] ?? ''), (string) ($b['aluno']['nome'] ?? ''));
            });
        }

        return $unicas;
    }

    /**
     * Ordena pela numeração da lista de chamada da turma.
     * Quem não tem número vai para o fim.
     *
     * @param array<string,mixed> $a
     * @param array<string,mixed> $b
     */
    private static function compararNumeroChamada(array $a, array $b): int
    {
        $na = (int) ($a['aluno']['numero_chamada'] ?? 0);
        $nb = (int) ($b['aluno']['numero_chamada'] ?? 0);
        if ($na > 0 && $nb > 0) {
            return $na <=> $nb;
        }
        if ($na > 0) {
            return -1;
        }
        if ($nb > 0) {
            return 1;
        }

        return 0;
    }

    /**
     * Nº da ata = número da chamada; se faltar, usa a posição na lista.
     *
     * @param array<string,mixed> $linha
     */
    private function numeroDaLinha(array $linha, int $fallback): string
    {
        $n = (int) (($linha['aluno']['numero_chamada'] ?? 0));
        if ($n <= 0) {
            $n = $fallback;
        }

        return $n > 0 ? (string) $n : '';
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
        if (count($alunos) > 22) {
            $classe .= ' compacta';
        }
        $html = '<section class="' . $classe . '">';
        $html .= $this->cabecalho($contexto, $numero, $total);
        $html .= $this->tabela($contexto, $alunos, $grupo, $offset, $comResultado);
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
        if ($total > 1) {
            return '<p class="pagina">Página ' . $numero . ' de ' . $total . '</p>';
        }

        return '';
    }

    /**
     * Ano, turno, etapa e turma ficam na célula do nome, acima do rótulo.
     *
     * @param array<string,mixed> $contexto
     */
    private function identHtml(array $contexto): string
    {
        $ano = trim((string) ($contexto['ano_letivo'] ?? ''));
        $turno = trim((string) ($contexto['turno'] ?? ''));
        $etapa = trim((string) ($contexto['etapa'] ?? ''));
        $turma = trim((string) ($contexto['turma_nome'] ?? ''));
        $linhas = [];
        if ($ano !== '' && $ano !== '—') {
            $linhas[] = $ano;
        }
        if ($turno !== '' && $turno !== '—') {
            $linhas[] = mb_strtoupper($turno);
        }
        if ($etapa !== '' && $etapa !== '—') {
            $linhas[] = mb_strtoupper($etapa);
        }
        if ($turma !== '' && $turma !== '—') {
            $linhas[] = $turma;
        }
        $html = '';
        foreach ($linhas as $item) {
            $html .= '<div>' . $this->e($item) . '</div>';
        }

        return '<div class="ident">' . $html . '</div>';
    }

    /**
     * Todos os nomes saem no mesmo tamanho, alinhados embaixo. O texto curto
     * não encolhe a caixa e o longo não vira outra fonte.
     *
     * @param list<string> $rotulos
     * @return list<string>
     */
    private function imagensVerticais(array $rotulos): array
    {
        $fonte = dirname(__DIR__, 4) . '/vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf';
        $tamanho = 10;
        $pronto = function_exists('imagecreatetruecolor')
            && function_exists('imagettftext')
            && function_exists('imagerotate')
            && is_file($fonte);
        if (!$pronto) {
            return array_map(fn (string $texto): string => '<span class="vert">' . $this->e($texto) . '</span>', $rotulos);
        }

        $maxLargura = 1;
        $alturaFaixa = 1;
        $medidas = [];
        foreach ($rotulos as $texto) {
            $caixa = imagettfbbox($tamanho, 0, $fonte, $texto === '' ? ' ' : $texto);
            $largura = is_array($caixa) ? max(1, (int) abs($caixa[2] - $caixa[0])) : 1;
            $altura = is_array($caixa) ? max(1, (int) abs($caixa[7] - $caixa[1])) : 1;
            $medidas[] = [$largura, $altura];
            $maxLargura = max($maxLargura, $largura);
            $alturaFaixa = max($alturaFaixa, $altura);
        }
        $padX = 8;
        $padY = 6;
        $canvasW = $maxLargura + ($padX * 2);
        $canvasH = $alturaFaixa + ($padY * 2);
        $mostraLargura = 13;
        $mostraAltura = max(36, (int) round($canvasW * ($mostraLargura / max(1, $canvasH))));
        $htmls = [];
        foreach ($rotulos as $i => $texto) {
            $faixa = imagecreatetruecolor($canvasW, $canvasH);
            if ($faixa === false) {
                $htmls[] = '<span class="vert">' . $this->e($texto) . '</span>';
                continue;
            }
            $branco = imagecolorallocate($faixa, 255, 255, 255);
            $preto = imagecolorallocate($faixa, 17, 17, 17);
            imagefill($faixa, 0, 0, $branco);
            $baseline = $padY + $medidas[$i][1];
            imagettftext($faixa, $tamanho, 0, $padX, $baseline, $preto, $fonte, $texto);
            $giro = imagerotate($faixa, 90, $branco);
            if ($giro === false) {
                $htmls[] = '<span class="vert">' . $this->e($texto) . '</span>';
                continue;
            }
            ob_start();
            imagepng($giro);
            $bin = ob_get_clean();
            if (!is_string($bin) || $bin === '') {
                $htmls[] = '<span class="vert">' . $this->e($texto) . '</span>';
                continue;
            }
            $htmls[] = '<img src="data:image/png;base64,' . base64_encode($bin)
                . '" width="' . $mostraLargura . '" height="' . $mostraAltura . '" alt="' . $this->e($texto) . '">';
        }

        return $htmls;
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
    private function tabela(array $contexto, array $alunos, array $grupo, int $offset, bool $comResultado): string
    {
        $rotulos = [];
        foreach ($grupo as $comp) {
            $rotulos[] = self::rotuloDisciplina((string) ($comp['nome'] ?? ''));
        }
        if ($comResultado) {
            $rotulos[] = 'RESULTADO FINAL';
        }
        $colspanAviso = 2 + count($grupo) + ($comResultado ? 1 : 0);
        $html = '<table class="ata">' . $this->colgroup(count($grupo), $comResultado)
            . $this->cabecaTabela($contexto, $grupo, $rotulos, $comResultado)
            . '<tbody>';
        if ($grupo === [] && $alunos !== []) {
            $html .= '<tr><td colspan="' . $colspanAviso . '">Nenhum componente curricular consolidado para esta turma.</td></tr>';
        }
        $i = $offset;
        foreach ($alunos as $linha) {
            $i++;
            $aluno = is_array($linha['aluno'] ?? null) ? $linha['aluno'] : [];
            $situacao = strtolower(trim((string) ($linha['situacao'] ?? '')));
            $transferido = !empty($aluno['transferido']) || in_array($situacao, ['transferido', 'transferencia'], true);
            $html .= '<tr>'
                . '<td class="nome">' . $this->e($aluno['nome'] ?? '') . '</td>'
                . '<td class="num">' . $this->e($this->numeroDaLinha($linha, $i)) . '</td>';
            foreach ($grupo as $comp) {
                $html .= '<td class="nota">' . $this->e($this->textoDaDisciplina($linha, $comp, $transferido)) . '</td>';
            }
            if ($comResultado) {
                $codigo = self::codigoResultado($linha);
                $html .= '<td class="resultado">' . $this->e($codigo === '—' ? '' : $codigo) . '</td>';
            }
            $html .= '</tr>';
        }
        if ($alunos === []) {
            $html .= '<tr><td colspan="' . max(3, $colspanAviso) . '">Nenhum aluno neste recorte.</td></tr>';
        }

        return $html . '</tbody></table>';
    }

    /**
     * Mesma grade da ata, em planilha.
     *
     * @param array<string,mixed> $contexto
     */
    public function xlsx(array $contexto): string
    {
        $linhas = $this->linhasUnicas(is_array($contexto['linhas'] ?? null) ? $contexto['linhas'] : []);
        $componentes = self::componentesDasLinhas($linhas);
        $colunas = ['NOME DO ALUNO', 'Nº'];
        foreach ($componentes as $comp) {
            $colunas[] = self::rotuloDisciplina((string) ($comp['nome'] ?? ''));
        }
        $colunas[] = 'RESULTADO FINAL';
        $dados = [];
        $i = 0;
        foreach ($linhas as $linha) {
            $i++;
            $aluno = is_array($linha['aluno'] ?? null) ? $linha['aluno'] : [];
            $situacao = strtolower(trim((string) ($linha['situacao'] ?? '')));
            $transferido = !empty($aluno['transferido']) || in_array($situacao, ['transferido', 'transferencia'], true);
            $row = [(string) ($aluno['nome'] ?? ''), $this->numeroDaLinha($linha, $i)];
            foreach ($componentes as $comp) {
                $row[] = $this->textoDaDisciplina($linha, $comp, $transferido);
            }
            $codigo = self::codigoResultado($linha);
            $row[] = $codigo === '—' ? '' : $codigo;
            $dados[] = $row;
        }
        $ident = [];
        foreach (['ano_letivo', 'turno', 'etapa', 'turma_nome'] as $campo) {
            $valor = trim((string) ($contexto[$campo] ?? ''));
            if ($valor === '' || $valor === '—') {
                continue;
            }
            $ident[] = in_array($campo, ['turno', 'etapa'], true) ? mb_strtoupper($valor) : $valor;
        }

        return $this->arquivoXlsx($ident, $colunas, $dados, $this->logoDaAta($contexto), $this->tituloAta($contexto));
    }

    /**
     * Uma aba por itinerário.
     *
     * @param list<array<string,mixed>> $contextos
     */
    public function xlsxLista(array $contextos): string
    {
        $contextos = array_values(array_filter($contextos, 'is_array'));
        if (count($contextos) <= 1) {
            return $this->xlsx($contextos[0] ?? ['linhas' => []]);
        }
        $folhas = [];
        $nomes = [];
        $usadas = [];
        foreach ($contextos as $contexto) {
            $linhas = $this->linhasUnicas(is_array($contexto['linhas'] ?? null) ? $contexto['linhas'] : []);
            $componentes = self::componentesDasLinhas($linhas);
            $colunas = ['NOME DO ALUNO', 'Nº'];
            foreach ($componentes as $comp) {
                $colunas[] = self::rotuloDisciplina((string) ($comp['nome'] ?? ''));
            }
            $colunas[] = 'RESULTADO FINAL';
            $dados = [];
            $i = 0;
            foreach ($linhas as $linha) {
                $i++;
                $aluno = is_array($linha['aluno'] ?? null) ? $linha['aluno'] : [];
                $situacao = strtolower(trim((string) ($linha['situacao'] ?? '')));
                $transferido = !empty($aluno['transferido']) || in_array($situacao, ['transferido', 'transferencia'], true);
                $row = [(string) ($aluno['nome'] ?? ''), $this->numeroDaLinha($linha, $i)];
                foreach ($componentes as $comp) {
                    $row[] = $this->textoDaDisciplina($linha, $comp, $transferido);
                }
                $codigo = self::codigoResultado($linha);
                $row[] = $codigo === '—' ? '' : $codigo;
                $dados[] = $row;
            }
            $ident = [];
            foreach (['ano_letivo', 'turno', 'etapa', 'turma_nome'] as $campo) {
                $valor = trim((string) ($contexto[$campo] ?? ''));
                if ($valor === '' || $valor === '—') {
                    continue;
                }
                $ident[] = in_array($campo, ['turno', 'etapa'], true) ? mb_strtoupper($valor) : $valor;
            }
            $folhas[] = $this->xlsxPlanilha($ident, $colunas, $dados, null, $this->tituloAta($contexto));
            $nomes[] = $this->nomeAbaAta((string) ($contexto['turma_nome'] ?? 'Itinerário'), $usadas);
        }

        return $this->arquivoXlsxVarias($folhas, $nomes);
    }

    /**
     * @param array<string, true> $usadas
     */
    private function nomeAbaAta(string $nome, array &$usadas): string
    {
        $base = preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $nome) ?? $nome;
        $base = trim(preg_replace('/\s+/', ' ', $base) ?? $base);
        if ($base === '') {
            $base = 'Itinerário';
        }
        $base = function_exists('mb_substr') ? mb_substr($base, 0, 31, 'UTF-8') : substr($base, 0, 31);
        $aba = $base;
        $n = 2;
        while (isset($usadas[$aba])) {
            $sufixo = ' ' . $n;
            $limite = 31 - strlen($sufixo);
            $aba = (function_exists('mb_substr') ? mb_substr($base, 0, max(1, $limite), 'UTF-8') : substr($base, 0, max(1, $limite))) . $sufixo;
            $n++;
        }
        $usadas[$aba] = true;

        return $aba;
    }

    /**
     * @param list<string> $folhas
     * @param list<string> $nomes
     */
    private function arquivoXlsxVarias(array $folhas, array $nomes): string
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Extensão ZipArchive indisponível no servidor.');
        }
        $caminho = tempnam(sys_get_temp_dir(), 'ataxlsx');
        if ($caminho === false) {
            throw new \RuntimeException('Não foi possível criar a planilha.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($caminho, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Não foi possível criar a planilha.');
        }
        $sheets = '';
        $rels = '';
        $tipos = '';
        foreach ($folhas as $i => $xml) {
            $n = $i + 1;
            $nome = htmlspecialchars($nomes[$i] ?? ('Itinerário ' . $n), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $zip->addFromString('xl/worksheets/sheet' . $n . '.xml', $xml);
            $sheets .= '<sheet name="' . $nome . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
            $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
            $tipos .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $estiloId = count($folhas) + 1;
        $rels .= '<Relationship Id="rId' . $estiloId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $tipos
            . '</Types>');
        $zip->addFromString('_rels/.rels', $this->xlsxRelsRaiz());
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheets . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $rels
            . '</Relationships>');
        $zip->addFromString('xl/styles.xml', $this->xlsxEstilos());
        $zip->close();
        $bin = file_get_contents($caminho);
        unlink($caminho);
        if (!is_string($bin) || $bin === '') {
            throw new \RuntimeException('Não foi possível gravar a planilha.');
        }

        return $bin;
    }

    /**
     * @param array<string,mixed> $contexto
     */
    private function tituloAta(array $contexto): string
    {
        $titulo = trim((string) ($contexto['titulo_ata'] ?? ''));
        if ($titulo === '') {
            $organizacao = trim((string) ($contexto['organizacao'] ?? ''));
            $titulo = ($organizacao !== '' && !preg_match('/ano letivo|final/i', $organizacao))
                ? ('Ata do conselho — ' . $organizacao)
                : 'ATA CONSELHO FINAL - RENDIMENTO ESCOLAR';
        }
        if (!empty($contexto['marca_previa']) && !str_contains(mb_strtoupper($titulo), 'PRÉVIA') && !str_contains(mb_strtoupper($titulo), 'PREVIA')) {
            $titulo .= ' — PRÉVIA';
        }

        return $titulo;
    }

    /**
     * A logo institucional chega como data-URI, igual à do PDF.
     *
     * @param array<string,mixed> $contexto
     * @return array{bin:string,ext:string,largura:int,altura:int}|null
     */
    private function logoDaAta(array $contexto): ?array
    {
        $html = (string) ($contexto['logo_html'] ?? '');
        if (!preg_match('#data:image/(png|jpeg|jpg|gif|webp);base64,([A-Za-z0-9+/=\s]+)#', $html, $m)) {
            return null;
        }
        $bin = base64_decode(preg_replace('/\s+/', '', $m[2]) ?? '', true);
        if (!is_string($bin) || $bin === '' || strlen($bin) > 2_000_000) {
            return null;
        }
        if ($m[1] === 'webp' && function_exists('imagecreatefromstring')) {
            $imagem = @imagecreatefromstring($bin);
            if ($imagem === false) {
                return null;
            }
            ob_start();
            imagepng($imagem);
            $png = ob_get_clean();
            unset($imagem);
            if (!is_string($png) || $png === '') {
                return null;
            }
            $bin = $png;
        }
        $info = @getimagesizefromstring($bin);
        if (!is_array($info) || (int) $info[0] < 1 || (int) $info[1] < 1) {
            return null;
        }
        $mime = (string) ($info['mime'] ?? '');
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpeg', 'image/gif' => 'gif'][$mime] ?? '';
        if ($ext === '') {
            return null;
        }

        return [
            'bin' => $bin,
            'ext' => $ext,
            'largura' => (int) $info[0],
            'altura' => (int) $info[1],
        ];
    }

    /**
     * @param array<string,mixed> $linha
     * @param array{chave?:string} $comp
     */
    private function textoDaDisciplina(array $linha, array $comp, bool $transferido): string
    {
        if ($transferido) {
            return 'TR';
        }
        $notas = $this->notasPorChave($linha);
        $celula = $notas[(string) ($comp['chave'] ?? '')] ?? null;
        if (!is_array($celula)) {
            return '';
        }

        return self::textoNota($celula);
    }

    /**
     * @param list<string> $ident
     * @param list<string> $colunas
     * @param list<list<string>> $dados
     * @param array{bin:string,ext:string,largura:int,altura:int}|null $logo
     */
    private function arquivoXlsx(array $ident, array $colunas, array $dados, ?array $logo = null, string $titulo = 'ATA CONSELHO FINAL - RENDIMENTO ESCOLAR'): string
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Extensão ZipArchive indisponível no servidor.');
        }
        $caminho = tempnam(sys_get_temp_dir(), 'ataxlsx');
        if ($caminho === false) {
            throw new \RuntimeException('Não foi possível criar a planilha.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($caminho, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Não foi possível criar a planilha.');
        }
        $zip->addFromString('[Content_Types].xml', $this->xlsxTipos($logo));
        $zip->addFromString('_rels/.rels', $this->xlsxRelsRaiz());
        $zip->addFromString('xl/workbook.xml', $this->xlsxWorkbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->xlsxRelsWorkbook());
        $zip->addFromString('xl/styles.xml', $this->xlsxEstilos());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->xlsxPlanilha($ident, $colunas, $dados, $logo, $titulo));
        if ($logo !== null) {
            $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels', $this->xlsxRelsPlanilha());
            $zip->addFromString('xl/drawings/drawing1.xml', $this->xlsxDesenho($logo));
            $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels', $this->xlsxRelsDesenho($logo['ext']));
            $zip->addFromString('xl/media/logo.' . $logo['ext'], $logo['bin']);
        }
        $zip->close();
        $bin = file_get_contents($caminho);
        unlink($caminho);
        if (!is_string($bin) || $bin === '') {
            throw new \RuntimeException('Não foi possível gravar a planilha.');
        }

        return $bin;
    }

    /**
     * @param array{ext:string}|null $logo
     */
    private function xlsxTipos(?array $logo): string
    {
        $imagem = '';
        $desenho = '';
        if ($logo !== null) {
            $tipo = ['png' => 'image/png', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif'][$logo['ext']] ?? 'image/png';
            $imagem = '<Default Extension="' . $logo['ext'] . '" ContentType="' . $tipo . '"/>';
            $desenho = '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . $imagem
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . $desenho
            . '</Types>';
    }

    private function xlsxRelsRaiz(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function xlsxWorkbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Ata do conselho" sheetId="1" r:id="rId1"/></sheets></workbook>';
    }

    private function xlsxRelsWorkbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function xlsxRelsPlanilha(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/>'
            . '</Relationships>';
    }

    /**
     * @param array{largura:int,altura:int} $logo
     */
    private function xlsxDesenho(array $logo): string
    {
        $largura = max(1, $logo['largura']);
        $altura = max(1, $logo['altura']);
        $escala = min(160 / $largura, 52 / $altura, 1);
        $cx = (int) round($largura * $escala * 9525);
        $cy = (int) round($altura * $escala * 9525);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<xdr:oneCellAnchor>'
            . '<xdr:from><xdr:col>0</xdr:col><xdr:colOff>40000</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>30000</xdr:rowOff></xdr:from>'
            . '<xdr:ext cx="' . $cx . '" cy="' . $cy . '"/>'
            . '<xdr:pic>'
            . '<xdr:nvPicPr><xdr:cNvPr id="1" name="Logo"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr>'
            . '<xdr:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
            . '<xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr>'
            . '</xdr:pic>'
            . '<xdr:clientData/>'
            . '</xdr:oneCellAnchor>'
            . '</xdr:wsDr>';
    }

    private function xlsxRelsDesenho(string $ext): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/logo.' . $ext . '"/>'
            . '</Relationships>';
    }

    /**
     * @param list<string> $ident
     * @param list<string> $colunas
     * @param list<list<string>> $dados
     * @param array{bin:string,ext:string,largura:int,altura:int}|null $logo
     */
    private function xlsxPlanilha(array $ident, array $colunas, array $dados, ?array $logo = null, string $titulo = 'ATA CONSELHO FINAL - RENDIMENTO ESCOLAR'): string
    {
        $total = count($colunas);
        $ultima = $this->xlsxColuna(max(0, $total - 1));
        $meio = intdiv(max(1, $total), 2);
        $letraMeio = $this->xlsxColuna($meio);
        $identTexto = implode("\n", $ident);
        $linhaAluno = 4;
        $linhaLegenda = $linhaAluno + count($dados) + 1;
        $linhaAssinatura = $linhaLegenda + 2;

        $cabeca = array_fill(0, $total, ['', 1]);
        if ($logo !== null) {
            $cabeca[0] = ['', 8];
            $cabeca[1] = ['', 8];
        }
        $cabeca[2] = [$titulo, 1];
        $faixa = array_fill(0, $total, ['', 3]);
        $faixa[0] = [$identTexto, 2];
        $nomes = array_fill(0, $total, ['', 3]);
        $nomes[0] = ['NOME DO ALUNO', 4];
        $nomes[1] = ['Nº', 4];
        foreach ($colunas as $i => $rotulo) {
            if ($i < 2) {
                continue;
            }
            $faixa[$i] = [$rotulo, 3];
        }

        $merges = [
            'A1:B1',
            'C1:' . $ultima,
            'A2:B2',
        ];
        for ($i = 2; $i < $total; $i++) {
            $letra = $this->xlsxColuna($i);
            $merges[] = $letra . '2:' . $letra . '3';
        }
        $merges[] = 'A' . $linhaLegenda . ':' . $ultima . $linhaLegenda;
        $merges[] = 'A' . $linhaAssinatura . ':' . $this->xlsxColuna($meio - 1) . $linhaAssinatura;
        $merges[] = $letraMeio . $linhaAssinatura . ':' . $ultima . $linhaAssinatura;

        $xmlns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        if ($logo !== null) {
            $xmlns .= ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
        }
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet ' . $xmlns . '>'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<sheetViews><sheetView showGridLines="0" workbookViewId="0">'
            . '<pane ySplit="3" topLeftCell="A4" activePane="bottomLeft" state="frozen"/>'
            . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="16"/>'
            . $this->xlsxLarguras($total)
            . '<sheetData>';
        $xml .= $this->xlsxLinha(1, $cabeca, $logo !== null ? 48 : 26);
        $xml .= $this->xlsxLinha(2, $faixa, 78);
        $xml .= $this->xlsxLinha(3, $nomes, 18);
        foreach ($dados as $i => $linha) {
            $celulas = [];
            foreach (array_values($linha) as $c => $valor) {
                $celulas[] = [(string) $valor, $c === 0 ? 5 : 6];
            }
            $xml .= $this->xlsxLinha($linhaAluno + $i, $celulas, 16);
        }
        $legenda = array_fill(0, $total, ['', 0]);
        $legenda[0] = [self::legendaResultados(), 0];
        $xml .= $this->xlsxLinha($linhaLegenda, $legenda, 20);
        $xml .= $this->xlsxLinha($linhaLegenda + 1, array_fill(0, $total, ['', 0]), 28);
        $assinaturas = array_fill(0, $total, ['', 0]);
        $assinaturas[0] = ['DIRETOR DE ENSINO', 7];
        $assinaturas[$meio] = ['SECRETÁRIA', 7];
        $xml .= $this->xlsxLinha($linhaAssinatura, $assinaturas, 36);
        $xml .= '</sheetData><mergeCells count="' . count($merges) . '">';
        foreach ($merges as $ref) {
            $xml .= '<mergeCell ref="' . $ref . '"/>';
        }
        $xml .= '</mergeCells>'
            . '<pageMargins left="0.4" right="0.4" top="0.4" bottom="0.4" header="0.2" footer="0.2"/>'
            . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="1"/>'
            . ($logo !== null ? '<drawing r:id="rId1"/>' : '')
            . '</worksheet>';

        return $xml;
    }

    private function xlsxLarguras(int $total): string
    {
        if ($total < 1) {
            return '';
        }
        $xml = '<cols>'
            . '<col min="1" max="1" width="38" customWidth="1"/>'
            . '<col min="2" max="2" width="6" customWidth="1"/>';
        if ($total > 3) {
            $xml .= '<col min="3" max="' . ($total - 1) . '" width="5" customWidth="1"/>';
        }
        if ($total >= 3) {
            $xml .= '<col min="' . $total . '" max="' . $total . '" width="6" customWidth="1"/>';
        }
        return $xml . '</cols>';
    }

    private function xlsxEstilos(): string
    {
        $borda = '<left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/>';
        $topo = '<left/><right/><top style="thin"/><bottom/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="4">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="16"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="12"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="9"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE5E7EB"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="3">'
            . '<border><left/><right/><top/><bottom/></border>'
            . '<border>' . $borda . '</border>'
            . '<border>' . $topo . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="9">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="bottom" textRotation="90"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="2" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="bottom"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    /**
     * @param list<array{0:string,1:int}|string> $celulas
     */
    private function xlsxLinha(int $numero, array $celulas, float $altura = 0): string
    {
        $attrs = ' r="' . $numero . '"';
        if ($altura > 0) {
            $attrs .= ' ht="' . $altura . '" customHeight="1"';
        }
        $xml = '<row' . $attrs . '>';
        foreach (array_values($celulas) as $i => $celula) {
            $valor = is_array($celula) ? (string) ($celula[0] ?? '') : (string) $celula;
            $estilo = is_array($celula) ? (int) ($celula[1] ?? 0) : 0;
            $ref = $this->xlsxColuna($i) . $numero;
            $xml .= '<c r="' . $ref . '" s="' . $estilo . '" t="inlineStr"><is><t xml:space="preserve">'
                . htmlspecialchars($valor, ENT_XML1 | ENT_QUOTES, 'UTF-8')
                . '</t></is></c>';
        }

        return $xml . '</row>';
    }

    private function xlsxColuna(int $indice): string
    {
        $indice++;
        $letras = '';
        while ($indice > 0) {
            $indice--;
            $letras = chr(65 + ($indice % 26)) . $letras;
            $indice = intdiv($indice, 26);
        }

        return $letras;
    }

    /**
     * Cabeçalho no formato da ata impressa: logo, título sobre as disciplinas,
     * bloco cinza (ano, turno, etapa, turma) e nomes na vertical.
     *
     * @param array<string,mixed> $contexto
     * @param list<array{chave:string,nome:string,sigla:string}> $grupo
     * @param list<string> $rotulos
     */
    private function cabecaTabela(array $contexto, array $grupo, array $rotulos, bool $comResultado): string
    {
        $imagens = $this->imagensVerticais($rotulos);
        $colunasNota = count($grupo) + ($comResultado ? 1 : 0);
        $faixaPrevia = '';
        if (!empty($contexto['marca_previa'])) {
            $faixaPrevia = '<tr><th colspan="' . (2 + $colunasNota) . '" style="background:#fffbeb;color:#92400e;border:1px solid #b45309;text-align:center;font-size:8pt;font-weight:bold;">PRÉVIA — o resultado ainda não foi homologado. Os números podem mudar até o fechamento.</th></tr>';
        }
        if (!empty($contexto['embutido'])) {
            $html = '<thead>' . $faixaPrevia . '<tr>'
                . '<th class="nome">NOME DO ALUNO</th>'
                . '<th class="num">Nº</th>';
            foreach ($grupo as $i => $comp) {
                $html .= '<th class="disc">' . $imagens[$i] . '</th>';
            }
            if ($comResultado) {
                $html .= '<th class="resultado">' . $imagens[count($grupo)] . '</th>';
            }

            return $html . '</tr></thead>';
        }

        $colunasNota = count($grupo) + ($comResultado ? 1 : 0);
        $html = '<thead>' . $faixaPrevia . '<tr class="linha-titulo">'
            . '<th colspan="2" class="logo"><!--LOGO--></th>'
            . '<th colspan="' . max(1, $colunasNota) . '" class="titulo">' . $this->e($this->tituloAta($contexto)) . '</th>'
            . '</tr><tr>'
            . '<th colspan="2" class="ident">' . $this->identHtml($contexto) . '</th>';
        foreach ($grupo as $i => $comp) {
            $html .= '<th class="disc" rowspan="2">' . $imagens[$i] . '</th>';
        }
        if ($comResultado) {
            $html .= '<th class="resultado" rowspan="2">' . $imagens[count($grupo)] . '</th>';
        }
        $html .= '</tr><tr>'
            . '<th class="nome">NOME DO ALUNO</th>'
            . '<th class="num">Nº</th>'
            . '</tr></thead>';

        return $html;
    }

    /**
     * Larguras iniciais. O editor substitui este colgroup quando o usuário arrasta as colunas.
     */
    private function colgroup(int $disciplinas, bool $comResultado): string
    {
        $estreitas = $disciplinas + ($comResultado ? 1 : 0);
        $resto = max(1.0, 100.0 - 62.0);
        $cada = $estreitas > 0 ? $resto / $estreitas : 0.0;
        $pesos = [58.5, 3.5];
        for ($i = 0; $i < $estreitas; $i++) {
            $pesos[] = $cada;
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
        return '<p class="legenda">' . htmlspecialchars(self::legendaResultados(), ENT_QUOTES, 'UTF-8') . '</p>';
    }

    /**
     * @param array<string,mixed> $contexto
     */
    private function assinaturas(array $contexto): string
    {
        return '<table class="assinaturas"><tr>'
            . '<td><span>DIRETOR DE ENSINO</span></td>'
            . '<td><span>SECRETÁRIA</span></td>'
            . '</tr></table>';
    }

    private function css(): string
    {
        return '<style>
@page { margin: 5mm 6mm 6mm 6mm; }
body { font-family: DejaVu Sans, sans-serif; color: #111; font-size: 8pt; }
.folha { page-break-after: always; }
.folha.ultima { page-break-after: auto; }
.pagina { font-size: 8pt; text-align: right; margin: 0 0 2px; }
table.ata { width: 100%; border-collapse: collapse; table-layout: auto; font-size: 8pt; }
table.ata th, table.ata td { border: 1px solid #111; padding: 1px 2px; }
table.ata th { background: #fff; font-weight: bold; text-align: center; vertical-align: bottom; padding: 2px 1px; }
table.ata th.logo { border: none; background: #fff; vertical-align: middle; text-align: left; padding: 0 8px 6px 0; }
table.ata th.logo img { max-height: 52px; max-width: 160px; }
table.ata th.titulo { font-size: 12pt; font-weight: bold; letter-spacing: .02em; text-align: center; vertical-align: middle; padding: 8px 4px; }
table.ata th.ident { background: #d9d9d9; text-align: center; vertical-align: middle; font-size: 9pt; font-weight: bold; padding: 5px 4px; }
table.ata th.ident .ident div { line-height: 1.35; white-space: nowrap; }
table.ata th.nome { text-align: center; vertical-align: middle; font-size: 8pt; padding: 3px 4px; white-space: nowrap; }
table.ata th.num { vertical-align: middle; font-size: 8pt; }
table.ata th.disc, table.ata th.resultado { vertical-align: bottom; padding: 2px 0; }
table.ata th img { display: block; margin: 0 auto; }
table.ata td.nome { text-align: left; padding-left: 4px; font-size: 8pt; white-space: nowrap; }
table.ata td.nota, table.ata td.num, table.ata td.resultado { text-align: center; font-size: 8pt; }
table.ata td.resultado { font-weight: bold; }
table.ata svg { display: block; margin: 0 auto; }
.legenda { text-align: center; font-size: 7.5pt; margin: 4px 0 0; }
.aviso { font-size: 9pt; margin: 8px 0; }
.previa { font-size: 8pt; margin: 0 0 6px; padding: 4px 6px; border: 1px solid #b45309; background: #fffbeb; color: #92400e; }
table.assinaturas { width: 100%; border-collapse: collapse; margin-top: 56px; page-break-inside: avoid; }
.compacta table.ata td, .compacta table.ata td.nome { font-size: 6.5pt; padding: 0 2px; line-height: 1.05; }
.compacta table.ata th.ident { font-size: 8pt; padding: 2px 4px; }
.compacta table.assinaturas { margin-top: 46px; }
.compacta table.assinaturas td { padding-top: 28px; }
table.assinaturas td { border: none; text-align: center; width: 50%; padding-top: 32px; }
table.assinaturas span { display: inline-block; min-width: 220px; border-top: 1px solid #111; padding-top: 6px; font-size: 8pt; font-weight: bold; }
</style>';
    }

    private function e(mixed $valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}
