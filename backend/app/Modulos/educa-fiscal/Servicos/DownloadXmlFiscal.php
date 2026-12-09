<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;
use App\Modulos\EducaFiscal\Infra\TransporteHttpFiscal;

/**
 * XML só do caminho gravado no evento, no host da Focus do ambiente da nota.
 */
final class DownloadXmlFiscal
{
    public function __construct(
        private readonly TransporteHttpFiscal $transporte
    ) {
    }

    /**
     * @param array<string,mixed> $documento
     * @param list<array<string,mixed>> $eventos
     * @param list<int> $alunosPermitidos
     */
    public function url(array $documento, array $eventos, string $papel, bool $podeExportar, array $alunosPermitidos): string
    {
        if ($papel === 'admin') {
            if (!$podeExportar) {
                throw new FiscalException('acesso_negado', 'Exportar a nota exige a permissão correspondente.');
            }
        } elseif ($papel === 'pais') {
            $aluno = (int) ($documento['aluno_id'] ?? 0);
            $publicada = in_array((string) ($documento['situacao'] ?? ''), ['autorizado', 'cancelado'], true);
            if ($aluno <= 0 || !$publicada || !in_array($aluno, $alunosPermitidos, true)) {
                throw new FiscalException('acesso_negado', 'Esta nota não está disponível para este responsável.');
            }
        } else {
            throw new FiscalException('acesso_negado', 'O download fiscal não está disponível neste perfil.');
        }
        $caminho = CentralFiscal::caminho($eventos);
        if ($caminho === null) {
            throw new FiscalException('arquivo_indisponivel', 'A nota ainda não tem XML.');
        }
        $host = (string) ($documento['ambiente'] ?? '') === 'producao'
            ? 'https://api.focusnfe.com.br'
            : 'https://homologacao.focusnfe.com.br';
        $url = $host . $caminho;
        if (!TransporteCurlFocus::urlPermitida($url, 'GET')) {
            throw new FiscalException('arquivo_indisponivel', 'O caminho do XML não pode ser baixado.');
        }
        return $url;
    }

    public function baixar(string $url, string $token): string
    {
        $resposta = $this->transporte->enviar([
            'metodo' => 'GET',
            'url' => $url,
            'token' => $token,
        ]);
        $corpo = (string) ($resposta['bruto'] ?? '');
        if ((int) ($resposta['status'] ?? 0) !== 200 || !str_starts_with(ltrim($corpo), '<')) {
            throw new FiscalException('arquivo_indisponivel', 'A Focus não devolveu o XML.');
        }
        return $corpo;
    }
}
