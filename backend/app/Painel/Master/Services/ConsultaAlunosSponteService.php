<?php

namespace App\Painel\Master\Services;

class ConsultaAlunosSponteService
{
    private const ENDPOINT = 'https://api.sponteeducacional.net.br/WSAPIEdu.asmx/GetAlunos2';

    public const COLUNAS = [
        'AlunoID' => 'ID',
        'Nome' => 'Nome',
        'RA' => 'RA',
        'NumeroMatricula' => 'Matrícula',
        'Situacao' => 'Situação',
        'TurmaAtual' => 'Turma atual',
        'Sexo' => 'Sexo',
        'DataNascimento' => 'Nascimento',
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

    public function parametrosValidos(string $parametros): bool
    {
        return (bool) preg_match('/^[\p{L}\p{N}_ ]+=[\p{L}\p{N} ._-]{1,80}$/u', $parametros);
    }

    /**
     * @return array{ok:bool,mensagem:string,alunos:list<array<string,string>>}
     */
    public function interpretar(string $xml): array
    {
        if (trim($xml) === '') {
            return ['ok' => false, 'mensagem' => 'A Sponte não devolveu dados.', 'alunos' => []];
        }

        $anterior = libxml_use_internal_errors(true);
        $documento = new \DOMDocument();
        $carregou = $documento->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);
        if (!$carregou) {
            return ['ok' => false, 'mensagem' => 'A resposta da Sponte não é um XML válido.', 'alunos' => []];
        }

        $nos = $documento->getElementsByTagName('wsAluno');
        if ($nos->length === 0) {
            $falha = $documento->getElementsByTagName('faultstring')->item(0);
            if ($falha) {
                return ['ok' => false, 'mensagem' => trim($falha->textContent), 'alunos' => []];
            }

            return ['ok' => true, 'mensagem' => 'Nenhum aluno para esse filtro.', 'alunos' => []];
        }

        $alunos = [];
        $retorno = '';
        foreach ($nos as $no) {
            $campos = [];
            foreach ($no->childNodes as $filho) {
                if (!$filho instanceof \DOMElement || $filho->getElementsByTagName('*')->length > 0) {
                    continue;
                }
                $campos[$filho->localName] = trim($filho->textContent);
            }
            if ($retorno === '' && ($campos['RetornoOperacao'] ?? '') !== '') {
                $retorno = $campos['RetornoOperacao'];
            }
            if (($campos['Nome'] ?? '') === '') {
                continue;
            }
            $linha = [];
            foreach (self::COLUNAS as $chave => $_rotulo) {
                $linha[$chave] = $campos[$chave] ?? '';
            }
            $alunos[] = $linha;
        }

        if ($alunos !== []) {
            $quantidade = count($alunos);

            return [
                'ok' => true,
                'mensagem' => $quantidade === 1 ? '1 aluno encontrado.' : $quantidade . ' alunos encontrados.',
                'alunos' => $alunos,
            ];
        }

        if ($retorno !== '' && !str_starts_with($retorno, '01')) {
            return ['ok' => false, 'mensagem' => $retorno, 'alunos' => []];
        }

        return ['ok' => true, 'mensagem' => 'Nenhum aluno para esse filtro.', 'alunos' => []];
    }

    /**
     * @return array{ok:bool,mensagem:string,alunos:list<array<string,string>>}
     */
    public function buscar(int $codigo, string $token, string $parametros): array
    {
        if ($codigo < 1 || !$this->parametrosValidos($parametros) || !preg_match('/^[!-~]{1,128}$/D', $token)) {
            return ['ok' => false, 'mensagem' => 'Confira a unidade, o token e o filtro.', 'alunos' => []];
        }

        $http = curl_init(self::ENDPOINT);
        curl_setopt_array($http, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'nCodigoCliente' => $codigo,
                'sToken' => $token,
                'sParametrosBusca' => $parametros,
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: text/xml'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 40,
        ]);
        $resposta = curl_exec($http);
        $status = (int) curl_getinfo($http, CURLINFO_RESPONSE_CODE);
        if (!is_string($resposta) || $status !== 200) {
            return ['ok' => false, 'mensagem' => 'Não foi possível consultar a Sponte.', 'alunos' => []];
        }

        return $this->interpretar($resposta);
    }
}
