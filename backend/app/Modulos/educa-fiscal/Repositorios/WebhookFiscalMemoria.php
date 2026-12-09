<?php

namespace App\Modulos\EducaFiscal\Repositorios;

class WebhookFiscalMemoria implements WebhookFiscalRepositorio
{
    /** @var array<int,array<string,mixed>> */
    public array $empresas = [];

    /** @var array<int,array<string,mixed>> */
    public array $integracoes = [];

    /** @var list<array<string,mixed>> */
    public array $credenciais = [];

    /** @var list<array<string,mixed>> */
    public array $cabecalhos = [];

    /** @var array<int,array<string,mixed>> */
    public array $eventos = [];

    /** @var array<int,array<string,mixed>> */
    public array $documentos = [];

    /** @var array<int,array{cenario:string,regime:?string,habilita_nfse:bool,habilita_nfsen_producao:bool}> */
    public array $contextos = [];

    /** @var list<array<string,mixed>> */
    public array $documentoEventos = [];

    private int $seqEvento = 1;

    public function candidatos(string $cnpj): array
    {
        $lista = [];
        foreach ($this->empresas as $empresa) {
            if ((string) $empresa['cnpj'] !== $cnpj || (int) ($empresa['ativo'] ?? 1) !== 1) {
                continue;
            }
            foreach ($this->integracoes as $integracao) {
                if ((int) $integracao['empresa_id'] !== (int) $empresa['id'] || $integracao['provedor'] !== 'focus_nfe') {
                    continue;
                }
                $pacote = null;
                foreach ($this->credenciais as $credencial) {
                    if ((int) $credencial['integracao_id'] === (int) $integracao['id'] && $credencial['proposito'] === 'webhook') {
                        $pacote = $credencial['pacote'];
                    }
                }
                $header = null;
                foreach ($this->cabecalhos as $config) {
                    if ((int) $config['empresa_id'] === (int) $empresa['id'] && $config['ambiente'] === $integracao['ambiente']) {
                        $header = (string) $config['header'];
                    }
                }
                if (!is_array($pacote) || $header === null || $header === '') {
                    continue;
                }
                $lista[] = [
                    'integracao_id' => (int) $integracao['id'],
                    'empresa_id' => (int) $empresa['id'],
                    'ambiente' => (string) $integracao['ambiente'],
                    'header' => $header,
                    'pacote' => $pacote,
                ];
            }
        }
        return $lista;
    }

    public function registrar(int $integracaoId, string $chaveDedup, array $payload, string $recebidoEm): string
    {
        foreach ($this->eventos as $evento) {
            if ((int) $evento['integracao_id'] === $integracaoId && $evento['chave_dedup'] === $chaveDedup) {
                return 'duplicado';
            }
        }
        $id = $this->seqEvento++;
        $this->eventos[$id] = [
            'id' => $id,
            'integracao_id' => $integracaoId,
            'chave_dedup' => $chaveDedup,
            'payload' => $payload,
            'recebido_em' => $recebidoEm,
            'processado_em' => null,
        ];
        return 'novo';
    }

    public function pendentes(int $limite): array
    {
        $lista = [];
        foreach ($this->eventos as $evento) {
            if ($evento['processado_em'] !== null) {
                continue;
            }
            $lista[] = $evento;
            if (count($lista) >= $limite) {
                break;
            }
        }
        return $lista;
    }

    public function marcarProcessado(int $id, string $quando): void
    {
        if (isset($this->eventos[$id])) {
            $this->eventos[$id]['processado_em'] = $quando;
        }
    }

    public function documentoPorReferencia(int $integracaoId, string $referencia): ?array
    {
        foreach ($this->documentos as $documento) {
            if ((int) $documento['integracao_id'] === $integracaoId && (string) $documento['referencia'] === $referencia) {
                return $documento;
            }
        }
        return null;
    }

    public function documentoPorId(int $id): ?array
    {
        return $this->documentos[$id] ?? null;
    }

    public function atualizarDocumento(int $id, string $situacao, ?string $statusProvedor, ?string $protocolo, ?string $chaveAcesso): void
    {
        if (!isset($this->documentos[$id])) {
            return;
        }
        $this->documentos[$id]['situacao'] = $situacao;
        $this->documentos[$id]['status_provedor'] = $statusProvedor;
        $this->documentos[$id]['protocolo'] = $protocolo;
        $this->documentos[$id]['chave_acesso'] = $chaveAcesso;
    }

    public function decidirDocumento(int $id, callable $decidir): bool
    {
        if (!isset($this->documentos[$id])) {
            return false;
        }
        $lido = $this->documentos[$id];
        $novo = $decidir($lido);
        if (!is_array($novo)) {
            return true;
        }
        if ((string) ($this->documentos[$id]['situacao'] ?? '') !== (string) $lido['situacao']) {
            return false;
        }
        $this->atualizarDocumento($id, $novo['situacao'], $novo['status'], $novo['protocolo'], $novo['chave']);
        return true;
    }

    public function consumirPendencias(int $limite, string $quando, callable $acao): int
    {
        $n = 0;
        foreach ($this->pendentes($limite) as $evento) {
            $acao($evento);
            $this->marcarProcessado((int) $evento['id'], $quando);
            $n++;
        }
        return $n;
    }

    public function registrarEventoDocumento(int $documentoId, string $tipo, string $situacao, ?string $protocolo, array $payload, string $quando): void
    {
        $this->documentoEventos[] = [
            'documento_id' => $documentoId,
            'tipo' => $tipo,
            'situacao' => $situacao,
            'protocolo' => $protocolo,
            'payload' => $payload,
            'ocorrido_em' => $quando,
        ];
    }

    public function contarEventos(int $documentoId, string $tipo): int
    {
        $total = 0;
        foreach ($this->documentoEventos as $evento) {
            if ((int) $evento['documento_id'] === $documentoId && (string) $evento['tipo'] === $tipo) {
                $total++;
            }
        }
        return $total;
    }

    public function ocorridoEm(int $documentoId, string $tipo, string $situacao): ?string
    {
        foreach ($this->documentoEventos as $evento) {
            if ((int) $evento['documento_id'] === $documentoId && (string) $evento['tipo'] === $tipo && (string) $evento['situacao'] === $situacao) {
                return (string) $evento['ocorrido_em'];
            }
        }
        return null;
    }

    public function credencial(int $integracaoId, string $proposito): ?array
    {
        $achada = null;
        foreach ($this->credenciais as $credencial) {
            if ((int) $credencial['integracao_id'] === $integracaoId && $credencial['proposito'] === $proposito) {
                $achada = $credencial['pacote'];
            }
        }
        return is_array($achada) ? $achada : null;
    }

    public function contextoNfse(int $integracaoId): ?array
    {
        return $this->contextos[$integracaoId] ?? null;
    }
}
