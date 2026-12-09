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

    public function empresaPorCnpj(string $cnpj): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM fiscal_empresas WHERE cnpj = :cnpj');
        $st->execute(['cnpj' => $cnpj]);
        $linha = $st->fetch(\PDO::FETCH_ASSOC);
        return $linha === false ? null : $linha;
    }

    public function atualizarDadosEmpresa(int $empresaId, array $dados): void
    {
        $st = $this->pdo->prepare(
            'UPDATE fiscal_empresas
             SET razao_social = :razao_social, endereco_json = :endereco_json,
                 inscricao_municipal = :inscricao_municipal, inscricao_estadual = :inscricao_estadual, crt = :crt,
                 unidade_id = COALESCE(:unidade_id, unidade_id)
             WHERE id = :id'
        );
        $st->execute([
            'razao_social' => (string) $dados['razao_social'],
            'endereco_json' => $this->json($dados['endereco_json'] ?? []),
            'inscricao_municipal' => $dados['inscricao_municipal'] ?? null,
            'inscricao_estadual' => $dados['inscricao_estadual'] ?? null,
            'crt' => $dados['crt'] ?? null,
            'unidade_id' => isset($dados['unidade_id']) && (int) $dados['unidade_id'] > 0 ? (int) $dados['unidade_id'] : null,
            'id' => $empresaId,
        ]);
    }

    public function vincularProvedor(int $integracaoId, string $provedorEmpresaId): void
    {
        $st = $this->pdo->prepare(
            'UPDATE fiscal_integracoes SET provedor_empresa_id = :provedor, habilitada = 1 WHERE id = :id'
        );
        $st->execute(['provedor' => $provedorEmpresaId, 'id' => $integracaoId]);
    }

    public function resumoEmpresas(): array
    {
        $empresas = $this->pdo->query(
            'SELECT id, cnpj, razao_social, inscricao_municipal, inscricao_estadual, crt, endereco_json
             FROM fiscal_empresas WHERE ativo = 1 ORDER BY razao_social, id'
        );
        $saida = [];
        foreach ($empresas === false ? [] : $empresas->fetchAll(\PDO::FETCH_ASSOC) as $e) {
            $id = (int) $e['id'];
            $integracoes = $this->pdo->prepare(
                "SELECT i.id, i.ambiente, i.provedor_empresa_id, i.habilitada,
                        EXISTS(SELECT 1 FROM fiscal_credenciais c WHERE c.integracao_id = i.id AND c.proposito = 'token') AS tem_token
                 FROM fiscal_integracoes i WHERE i.empresa_id = :id AND i.provedor = 'focus_nfe'"
            );
            $integracoes->execute(['id' => $id]);
            $cert = $this->pdo->prepare(
                'SELECT valido_ate, status_provedor, created_at FROM fiscal_certificados
                 WHERE empresa_id = :id ORDER BY id DESC LIMIT 1'
            );
            $cert->execute(['id' => $id]);
            $config = $this->pdo->prepare(
                "SELECT config_json, created_at FROM fiscal_configuracoes
                 WHERE empresa_id = :id AND tipo = 'cadastro_focus' ORDER BY id DESC LIMIT 1"
            );
            $config->execute(['id' => $id]);
            $c = $config->fetch(\PDO::FETCH_ASSOC);
            $certificado = $cert->fetch(\PDO::FETCH_ASSOC);
            $saida[] = [
                'id' => $id,
                'cnpj' => (string) $e['cnpj'],
                'razao_social' => (string) $e['razao_social'],
                'inscricao_municipal' => $e['inscricao_municipal'],
                'inscricao_estadual' => $e['inscricao_estadual'],
                'crt' => $e['crt'],
                'endereco' => is_string($e['endereco_json']) ? (json_decode($e['endereco_json'], true) ?: []) : [],
                'integracoes' => $integracoes->fetchAll(\PDO::FETCH_ASSOC),
                'certificado' => $certificado === false ? null : $certificado,
                'cadastro' => $c === false ? null : ['config' => json_decode((string) $c['config_json'], true) ?: [], 'em' => $c['created_at']],
            ];
        }
        return $saida;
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
