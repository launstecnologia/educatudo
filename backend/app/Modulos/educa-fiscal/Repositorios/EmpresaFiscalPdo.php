<?php

namespace App\Modulos\EducaFiscal\Repositorios;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

final class EmpresaFiscalPdo implements EmpresaFiscalRepositorio
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function salvarEmpresa(array $empresa): array
    {
        $busca = $this->pdo->prepare('SELECT * FROM fiscal_empresas WHERE cnpj = :cnpj');
        $busca->execute(['cnpj' => (string) $empresa['cnpj']]);
        $existente = $busca->fetch(\PDO::FETCH_ASSOC);
        if ($existente !== false) {
            return $existente;
        }
        $st = $this->pdo->prepare(
            'INSERT INTO fiscal_empresas
                (unidade_id, cnpj, razao_social, endereco_json, inscricao_municipal, inscricao_estadual, crt, ativo)
             VALUES
                (:unidade_id, :cnpj, :razao_social, :endereco_json, :inscricao_municipal, :inscricao_estadual, :crt, 1)'
        );
        $st->execute([
            'unidade_id' => $empresa['unidade_id'] ?? null,
            'cnpj' => (string) $empresa['cnpj'],
            'razao_social' => (string) $empresa['razao_social'],
            'endereco_json' => $this->json($empresa['endereco_json'] ?? []),
            'inscricao_municipal' => $empresa['inscricao_municipal'] ?? null,
            'inscricao_estadual' => $empresa['inscricao_estadual'] ?? null,
            'crt' => $empresa['crt'] ?? null,
        ]);
        $empresa['id'] = (int) $this->pdo->lastInsertId();
        return $empresa;
    }

    public function garantirIntegracao(int $empresaId, string $ambiente): array
    {
        $busca = $this->pdo->prepare(
            'SELECT * FROM fiscal_integracoes
             WHERE empresa_id = :empresa_id AND provedor = :provedor AND ambiente = :ambiente'
        );
        $busca->execute([
            'empresa_id' => $empresaId,
            'provedor' => 'focus_nfe',
            'ambiente' => $ambiente,
        ]);
        $existente = $busca->fetch(\PDO::FETCH_ASSOC);
        if ($existente !== false) {
            return $existente;
        }
        $st = $this->pdo->prepare(
            'INSERT INTO fiscal_integracoes (empresa_id, provedor, ambiente, habilitada)
             VALUES (:empresa_id, :provedor, :ambiente, 0)'
        );
        $st->execute([
            'empresa_id' => $empresaId,
            'provedor' => 'focus_nfe',
            'ambiente' => $ambiente,
        ]);
        return [
            'id' => (int) $this->pdo->lastInsertId(),
            'empresa_id' => $empresaId,
            'provedor' => 'focus_nfe',
            'ambiente' => $ambiente,
            'habilitada' => 0,
        ];
    }

    public function salvarCredencial(int $integracaoId, string $proposito, array $pacote): void
    {
        $versao = $this->proximaVersao(
            'SELECT COALESCE(MAX(versao), 0) + 1 FROM fiscal_credenciais WHERE integracao_id = :id AND proposito = :proposito',
            ['id' => $integracaoId, 'proposito' => $proposito]
        );
        $st = $this->pdo->prepare(
            'INSERT INTO fiscal_credenciais
                (integracao_id, versao, key_id, nonce, tag, ciphertext, aad, proposito)
             VALUES
                (:integracao_id, :versao, :key_id, :nonce, :tag, :ciphertext, :aad, :proposito)'
        );
        $st->bindValue(':integracao_id', $integracaoId, \PDO::PARAM_INT);
        $st->bindValue(':versao', $versao, \PDO::PARAM_INT);
        $st->bindValue(':key_id', (string) $pacote['key_id']);
        $st->bindValue(':nonce', (string) $pacote['nonce'], \PDO::PARAM_LOB);
        $st->bindValue(':tag', (string) $pacote['tag'], \PDO::PARAM_LOB);
        $st->bindValue(':ciphertext', (string) $pacote['ciphertext'], \PDO::PARAM_LOB);
        $st->bindValue(':aad', (string) $pacote['aad']);
        $st->bindValue(':proposito', $proposito);
        $st->execute();
    }

    public function salvarCertificado(int $empresaId, string $fingerprint, ?string $validoAte, ?string $statusProvedor): void
    {
        $st = $this->pdo->prepare(
            'INSERT INTO fiscal_certificados (empresa_id, fingerprint, valido_ate, status_provedor)
             VALUES (:empresa_id, :fingerprint, :valido_ate, :status_provedor)'
        );
        $st->execute([
            'empresa_id' => $empresaId,
            'fingerprint' => $fingerprint,
            'valido_ate' => $validoAte,
            'status_provedor' => $statusProvedor,
        ]);
    }

    public function salvarConfiguracao(int $empresaId, string $ambiente, string $tipo, array $config): void
    {
        $versao = $this->proximaVersao(
            'SELECT COALESCE(MAX(versao), 0) + 1 FROM fiscal_configuracoes
             WHERE empresa_id = :id AND ambiente = :ambiente AND tipo = :tipo',
            ['id' => $empresaId, 'ambiente' => $ambiente, 'tipo' => $tipo]
        );
        $st = $this->pdo->prepare(
            'INSERT INTO fiscal_configuracoes (empresa_id, ambiente, tipo, config_json, versao)
             VALUES (:empresa_id, :ambiente, :tipo, :config_json, :versao)'
        );
        $st->execute([
            'empresa_id' => $empresaId,
            'ambiente' => $ambiente,
            'tipo' => $tipo,
            'config_json' => $this->json($config),
            'versao' => $versao,
        ]);
    }

    /** @param array<string,int|string> $params */
    private function proximaVersao(string $sql, array $params): int
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return (int) $st->fetchColumn();
    }

    public function transacionar(callable $acao): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $resultado = $acao();
            $this->pdo->commit();
            return $resultado;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function json(mixed $valor): string
    {
        $json = json_encode($valor, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new FiscalException('snapshot_invalido', 'Não foi possível gravar a configuração fiscal.');
        }
        return $json;
    }
}
