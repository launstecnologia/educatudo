<?php

namespace App\Painel\Master\Services;

class ConsultaAlunosSponteService
{
    public const COLUNAS = [
        'AlunoID' => 'ID',
        'Nome' => 'Nome',
        'RA' => 'RA',
        'NumeroMatricula' => 'Matrícula',
        'Situacao' => 'Situação',
        'TurmaAtual' => 'Turma atual',
        'Sexo' => 'Sexo',
        'DataNascimento' => 'Nascimento',
        'MatrizCurricularID' => 'ID da matriz',
        'DisciplinasNome' => 'Disciplina',
        'DisciplinasFilhasNome' => 'Disciplina filha',
        'DisciplinaID' => 'ID da disciplina',
        'Modulo' => 'Módulo',
        'CH' => 'Carga horária',
    ];

    /**
     * @return list<array{nome:string,codigo:int}>
     */
    public function unidades(): array
    {
        return [
            ['nome' => 'DB - Ahú', 'codigo' => 55959],
            ['nome' => 'DB - Mercês', 'codigo' => 69950],
            ['nome' => 'DB - CEI', 'codigo' => 52956],
            ['nome' => 'DB - Batel', 'codigo' => 29995],
            ['nome' => 'DB - Curso Batel', 'codigo' => 53866],
            ['nome' => 'Colégio Santa Maria Reserva do Paiva', 'codigo' => 413366],
            ['nome' => 'Colégio Santa Maria Ltda', 'codigo' => 413242],
        ];
    }

    public static function exemploDeBusca(string $operacao): string
    {
        if (preg_match('/^Get(Alunos|Responsav|Funcion|Clientes|CursosFuncionarios|ValoresProfessores)/', $operacao)) {
            return 'Nome=Maria';
        }
        if (str_starts_with($operacao, 'GetMatrizCurricular')) {
            return 'CursoID=';
        }

        return '';
    }

    public function parametrosValidos(string $parametros): bool
    {
        return (bool) preg_match('/^[\p{L}\p{N}_ ]+=[\p{L}\p{N} ._-]{1,80}$/u', $parametros);
    }

    /**
     * @param array<string, string> $parametros
     * @return array{ok:bool,mensagem:string,alunos:list<array<string,string>>,colunas:list<string>}
     */
    public function consultar(int $codigo, string $token, string $operacao, array $parametros, int $quantidade = 5): array
    {
        $esperados = CatalogoConsultasSponte::parametros($operacao);
        if ($esperados === null || $codigo < 1 || !preg_match('/^[!-~]{1,128}$/D', $token)) {
            return $this->falha('Confira a unidade, o token e a chamada.');
        }

        $corpo = $operacao === 'GetTimeline'
            ? ['token' => $token, 'codCliSponte' => (string) $codigo]
            : ['nCodigoCliente' => (string) $codigo, 'sToken' => $token];
        foreach ($esperados as $nome) {
            $valor = trim((string) ($parametros[$nome] ?? ''));
            if ($valor === '') {
                continue;
            }
            if (!preg_match('/^[\p{L}\p{N} ._=@:\/-]{1,120}$/u', $valor)) {
                return $this->falha('O parâmetro ' . $nome . ' tem um caractere não aceito.');
            }
            $corpo[$nome] = $valor;
        }

        $xmlCampos = '';
        foreach ($corpo as $nome => $valor) {
            $xmlCampos .= '<' . $nome . '>' . htmlspecialchars($valor, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</' . $nome . '>';
        }
        $envelope = '<?xml version="1.0" encoding="utf-8"?>'
            . '<soap:Envelope xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">'
            . '<soap:Body><' . $operacao . ' xmlns="http://api.sponteeducacional.net.br/">' . $xmlCampos
            . '</' . $operacao . '></soap:Body></soap:Envelope>';

        $http = curl_init('https://api.sponteeducacional.net.br/WSAPIEdu.asmx');
        curl_setopt_array($http, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $envelope,
            CURLOPT_HTTPHEADER => [
                'Content-Type: text/xml; charset=utf-8',
                'SOAPAction: "http://api.sponteeducacional.net.br/' . $operacao . '"',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 45,
        ]);
        $resposta = curl_exec($http);
        $status = (int) curl_getinfo($http, CURLINFO_RESPONSE_CODE);
        if (!is_string($resposta) || $resposta === '') {
            return $this->falha('Não foi possível consultar a Sponte.');
        }
        if (strlen($resposta) > 8000000) {
            return $this->falha('A resposta da Sponte passou do tamanho que a tela consegue mostrar.');
        }

        $lido = $this->interpretar($resposta, $quantidade);
        if (!$lido['ok'] && $lido['mensagem'] === 'A resposta da Sponte não é um XML válido.' && $status !== 200) {
            return $this->falha('Não foi possível consultar a Sponte.');
        }

        return $lido;
    }

    /**
     * @return array{ok:bool,mensagem:string,alunos:list<array<string,string>>,colunas:list<string>}
     */
    public function buscar(int $codigo, string $token, string $parametros): array
    {
        if ($codigo < 1 || !$this->parametrosValidos($parametros) || !preg_match('/^[!-~]{1,128}$/D', $token)) {
            return $this->falha('Confira a unidade, o token e o filtro.');
        }

        return $this->consultar($codigo, $token, 'GetAlunos2', ['sParametrosBusca' => $parametros]);
    }

    /**
     * @return array{ok:bool,mensagem:string,alunos:list<array<string,string>>,colunas:list<string>}
     */
    public function interpretar(string $xml, int $quantidade = 5): array
    {
        if (trim($xml) === '') {
            return $this->falha('A Sponte não devolveu dados.');
        }

        $anterior = libxml_use_internal_errors(true);
        $documento = new \DOMDocument();
        $carregou = $documento->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);
        if (!$carregou || $documento->documentElement === null) {
            return $this->falha('A resposta da Sponte não é um XML válido.');
        }

        $falhaSoap = $documento->getElementsByTagName('faultstring')->item(0);
        $retornoNo = $documento->getElementsByTagName('RetornoOperacao')->item(0);
        $retorno = $retornoNo ? trim($retornoNo->textContent) : '';
        $recipiente = $this->recipiente($documento->documentElement);
        $linhas = $this->linhasDoRecipiente($recipiente);
        if ($linhas === [] && $falhaSoap) {
            return $this->falha(trim($falhaSoap->textContent));
        }

        $quantidade = max(1, min(50, $quantidade));
        $alunos = [];
        $total = 0;
        $colunas = [];
        foreach ($linhas as $no) {
            foreach ($this->linhasExibidas($no, [], '') as $campos) {
                $util = false;
                foreach ($campos as $valor) {
                    if ($valor !== '0') {
                        $util = true;
                        break;
                    }
                }
                if (!$util) {
                    continue;
                }
                $total++;
                if (count($alunos) >= $quantidade) {
                    continue;
                }
                foreach (array_keys($campos) as $nome) {
                    if (!in_array($nome, $colunas, true)) {
                        $colunas[] = $nome;
                    }
                }
                $alunos[] = $campos;
            }
        }

        if ($total > 0) {
            if ($total > count($alunos)) {
                $mensagem = 'Mostrando ' . count($alunos) . ' de ' . $total . ' registros.';
            } else {
                $mensagem = $total === 1 ? '1 registro encontrado.' : $total . ' registros encontrados.';
            }

            return ['ok' => true, 'mensagem' => $mensagem, 'alunos' => $alunos, 'colunas' => $colunas];
        }

        if ($retorno !== '' && !str_starts_with($retorno, '01')) {
            return $this->falha($retorno);
        }

        return ['ok' => true, 'mensagem' => 'Nenhum registro para essa consulta.', 'alunos' => [], 'colunas' => []];
    }

    /**
     * @return array{ok:bool,mensagem:string,alunos:list<array<string,string>>,colunas:list<string>}
     */
    private function falha(string $mensagem): array
    {
        return ['ok' => false, 'mensagem' => $mensagem, 'alunos' => [], 'colunas' => []];
    }

    /**
     * @param array<string, string> $heranca
     * @return list<array<string, string>>
     */
    private function linhasExibidas(\DOMElement $registro, array $heranca, string $prefixo): array
    {
        $campos = $heranca;
        foreach ($this->folhas($registro) as $nome => $valor) {
            $chave = array_key_exists($nome, $campos)
                ? ($prefixo !== '' ? $prefixo : $registro->localName) . $nome
                : $nome;
            if (array_key_exists($chave, $campos)) {
                continue;
            }
            $campos[$chave] = $valor;
        }
        $linhas = [];
        foreach ($this->listasInternas($registro) as $nomeLista => $itens) {
            foreach ($itens as $item) {
                foreach ($this->linhasExibidas($item, $campos, $nomeLista) as $linha) {
                    $linhas[] = $linha;
                }
            }
        }

        return $linhas !== [] ? $linhas : [$campos];
    }

    /**
     * @return array<string, string>
     */
    private function folhas(\DOMElement $registro): array
    {
        $campos = [];
        foreach ($registro->childNodes as $filho) {
            if (!$filho instanceof \DOMElement || $this->temElementoFilho($filho)) {
                continue;
            }
            $nome = $filho->localName;
            if ($nome === 'RetornoOperacao' || $this->sensivel($nome)) {
                continue;
            }
            $texto = trim($filho->textContent);
            if ($texto === '') {
                continue;
            }
            if (strlen($texto) > 300) {
                $texto = substr($texto, 0, 300) . '…';
            }
            $campos[$nome] = $texto;
        }

        return $campos;
    }

    /**
     * @return array<string, list<\DOMElement>>
     */
    private function listasInternas(\DOMElement $registro): array
    {
        $listas = [];
        foreach ($registro->childNodes as $filho) {
            if (!$filho instanceof \DOMElement || !$this->temElementoFilho($filho)) {
                continue;
            }
            $grupos = [];
            foreach ($filho->childNodes as $neto) {
                if ($neto instanceof \DOMElement) {
                    $grupos[$neto->localName][] = $neto;
                }
            }
            foreach ($grupos as $itens) {
                if ($itens !== [] && $this->ehRegistro($itens[0])) {
                    $listas[$filho->localName] = $itens;
                }
            }
        }

        return $listas;
    }

    private function sensivel(string $nome): bool
    {
        $normalizado = strtolower($nome);
        foreach (['senha', 'password', 'token', 'loginportal', 'cpf', 'email', 'telefone', 'celular', 'foto', 'imagem', 'image'] as $trecho) {
            if (str_contains($normalizado, $trecho)) {
                return true;
            }
        }

        return false;
    }

    private function recipiente(\DOMElement $elemento): \DOMElement
    {
        $elementos = [];
        $contagem = [];
        foreach ($elemento->childNodes as $filho) {
            if (!$filho instanceof \DOMElement) {
                continue;
            }
            $elementos[] = $filho;
            $contagem[$filho->localName] = ($contagem[$filho->localName] ?? 0) + 1;
        }
        foreach ($contagem as $nome => $quantidade) {
            if ($quantidade >= 2 && $this->filhoRepetidoEhRegistro($elementos, $nome)) {
                return $elemento;
            }
        }
        if (count($elementos) === 1 && !$this->ehRegistro($elementos[0])) {
            return $this->recipiente($elementos[0]);
        }
        if (!$this->ehRegistro($elemento)) {
            foreach ($elementos as $filho) {
                if ($this->temElementoFilho($filho)) {
                    return $this->recipiente($filho);
                }
            }
        }

        return $elemento;
    }

    /** @param list<\DOMElement> $elementos */
    private function filhoRepetidoEhRegistro(array $elementos, string $nome): bool
    {
        foreach ($elementos as $filho) {
            if ($filho->localName === $nome) {
                return $this->ehRegistro($filho);
            }
        }

        return false;
    }

    /** @return list<\DOMElement> */
    private function linhasDoRecipiente(\DOMElement $recipiente): array
    {
        $contagem = [];
        $elementos = [];
        foreach ($recipiente->childNodes as $filho) {
            if (!$filho instanceof \DOMElement) {
                continue;
            }
            $elementos[] = $filho;
            $contagem[$filho->localName] = ($contagem[$filho->localName] ?? 0) + 1;
        }
        $nome = null;
        $maior = 1;
        foreach ($contagem as $candidato => $quantidade) {
            if ($quantidade > $maior) {
                $nome = $candidato;
                $maior = $quantidade;
            }
        }
        if ($nome !== null) {
            return array_values(array_filter(
                $elementos,
                static fn (\DOMElement $filho): bool => $filho->localName === $nome
            ));
        }
        if ($this->ehRegistro($recipiente)) {
            return [$recipiente];
        }
        foreach ($elementos as $filho) {
            if ($this->ehRegistro($filho)) {
                return [$filho];
            }
        }

        return [];
    }

    private function ehRegistro(\DOMElement $elemento): bool
    {
        $folhas = 0;
        foreach ($elemento->childNodes as $filho) {
            if ($filho instanceof \DOMElement && !$this->temElementoFilho($filho)) {
                $folhas++;
            }
        }

        return $folhas >= 2;
    }

    private function temElementoFilho(\DOMElement $elemento): bool
    {
        foreach ($elemento->childNodes as $filho) {
            if ($filho instanceof \DOMElement) {
                return true;
            }
        }

        return false;
    }
}
