<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Enums\AmbienteFiscal;
use App\Modulos\EducaFiscal\Enums\TipoDocumentoFiscal;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Repositorios\ArmazenamentoIntencaoInterface;

/**
 * Grava a referência e a intenção antes de qualquer transmissão.
 * Não recebe provedor e não abre HTTP.
 */
final class IntencaoFiscalService
{
    public function __construct(private readonly ArmazenamentoIntencaoInterface $armazenamento)
    {
    }

    /** @param array<string,mixed> $pedido @return array<string,mixed> */
    public function registrar(array $pedido): array
    {
        $pedido['referencia'] = ReferenciaFiscal::validar((string) ($pedido['referencia'] ?? ''));
        $pedido['total'] = DinheiroFiscal::normalizar((string) ($pedido['total'] ?? ''));
        $pedido['base_tributavel'] = DinheiroFiscal::normalizar((string) ($pedido['base_tributavel'] ?? ''));
        $pedido['ambiente'] = AmbienteFiscal::deTexto((string) ($pedido['ambiente'] ?? ''))->value;
        $pedido['tipo'] = TipoDocumentoFiscal::deTexto((string) ($pedido['tipo'] ?? ''))->value;
        $competencia = (string) ($pedido['competencia'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}$/', $competencia)) {
            throw new FiscalException('competencia_invalida', 'A competência fiscal usa o formato AAAA-MM.');
        }
        if (!isset($pedido['snapshot']) || !is_array($pedido['snapshot'])) {
            throw new FiscalException('snapshot_ausente', 'A intenção fiscal exige um snapshot.');
        }
        self::rejeitarSegredo($pedido['snapshot']);
        $pedido['empresa_id'] = (int) ($pedido['empresa_id'] ?? 0);
        $pedido['integracao_id'] = (int) ($pedido['integracao_id'] ?? 0);
        if ($pedido['empresa_id'] <= 0 || $pedido['integracao_id'] <= 0) {
            throw new FiscalException('intencao_incompleta', 'Empresa e integração são obrigatórias.');
        }
        $pedido['aluno_id'] = self::aluno($pedido['aluno_id'] ?? null);
        $pedido['chave_negocio'] = trim((string) ($pedido['chave_negocio'] ?? ''));
        if ($pedido['chave_negocio'] === '' || strlen($pedido['chave_negocio']) > 191) {
            throw new FiscalException('chave_negocio_invalida', 'A chave de negócio da intenção é obrigatória.');
        }
        $pedido['agora'] = (string) ($pedido['agora'] ?? (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s'));
        return $this->armazenamento->registrar($pedido);
    }

    /** @return array<string,mixed>|null */
    public function buscarPorChave(int $integracaoId, string $tipo, string $chave): ?array
    {
        return $this->armazenamento->buscarPorChave($integracaoId, $tipo, $chave);
    }

    private static function aluno(mixed $aluno): ?int
    {
        if ($aluno === null || $aluno === '') {
            return null;
        }
        if (is_int($aluno) && $aluno > 0) {
            return $aluno;
        }
        if (is_string($aluno) && preg_match('/^[1-9][0-9]*$/', $aluno)) {
            return (int) $aluno;
        }
        throw new FiscalException('aluno_invalido', 'O aluno da nota fiscal é inválido.');
    }

    /** @param array<string,mixed> $dados */
    private static function rejeitarSegredo(array $dados): void
    {
        foreach ($dados as $chave => $valor) {
            $nome = strtolower((string) $chave);
            if (str_contains($nome, 'senha')
                || str_contains($nome, 'token')
                || str_contains($nome, 'csc')
                || str_contains($nome, 'certificado')
                || str_contains($nome, 'password')
                || str_contains($nome, 'secret')
                || str_contains($nome, 'pfx')) {
                throw new FiscalException('snapshot_com_segredo', 'O snapshot não pode carregar segredo. Use o cofre.');
            }
            if (is_array($valor)) {
                self::rejeitarSegredo($valor);
            }
        }
    }
}
