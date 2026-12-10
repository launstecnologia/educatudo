<?php

namespace App\Modulos\EducaFiscal\Repositorios;

/**
 * Leitura das notas no banco da escola. Não grava e não chama a Focus.
 */
final class LeituraFiscalPdo implements LeituraFiscal
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function empresas(): array
    {
        $st = $this->pdo->query(
            'SELECT id, razao_social, cnpj FROM fiscal_empresas WHERE ativo = 1 ORDER BY razao_social, id'
        );
        $linhas = $st === false ? [] : $st->fetchAll(\PDO::FETCH_ASSOC);
        $saida = [];
        foreach ($linhas as $linha) {
            $saida[] = [
                'id' => (int) $linha['id'],
                'razao_social' => (string) $linha['razao_social'],
                'cnpj' => (string) $linha['cnpj'],
            ];
        }
        return $saida;
    }

    public function documentos(array $filtro, int $limite, int $offset): array
    {
        [$where, $params] = $this->where($filtro, true);
        $limite = max(1, $limite);
        $offset = max(0, $offset);
        $sql = 'SELECT d.id, d.empresa_id, e.razao_social, d.ambiente, d.tipo, d.referencia, d.chave_negocio,
                       d.situacao, d.competencia, d.total, d.base_tributavel, d.protocolo, d.chave_acesso, d.aluno_id
                FROM fiscal_documentos d
                INNER JOIN fiscal_empresas e ON e.id = d.empresa_id'
            . $where
            . ' ORDER BY d.competencia DESC, d.id DESC LIMIT :limite OFFSET :offset';
        $st = $this->pdo->prepare($sql);
        foreach ($params as $chave => $valor) {
            $st->bindValue(':' . $chave, $valor);
        }
        $st->bindValue(':limite', $limite, \PDO::PARAM_INT);
        $st->bindValue(':offset', $offset, \PDO::PARAM_INT);
        $st->execute();
        return array_map([$this, 'documentoLinha'], $st->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function totais(array $filtro): array
    {
        [$where, $params] = $this->where($filtro, false);
        $st = $this->pdo->prepare(
            'SELECT d.situacao, COUNT(*) AS quantidade
             FROM fiscal_documentos d
             INNER JOIN fiscal_empresas e ON e.id = d.empresa_id'
            . $where
            . ' GROUP BY d.situacao'
        );
        $st->execute($params);
        $totais = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $linha) {
            $totais[(string) $linha['situacao']] = (int) $linha['quantidade'];
        }
        return $totais;
    }

    public function documento(int $id): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT d.id, d.empresa_id, d.integracao_id, e.razao_social, d.ambiente, d.tipo, d.referencia, d.chave_negocio,
                    d.situacao, d.competencia, d.total, d.base_tributavel, d.protocolo, d.chave_acesso,
                    d.aluno_id, d.snapshot_json
             FROM fiscal_documentos d
             INNER JOIN fiscal_empresas e ON e.id = d.empresa_id
             WHERE d.id = :id'
        );
        $st->execute(['id' => $id]);
        $linha = $st->fetch(\PDO::FETCH_ASSOC);
        if ($linha === false) {
            return null;
        }
        $documento = $this->documentoLinha($linha);
        $snapshot = json_decode((string) ($linha['snapshot_json'] ?? '{}'), true);
        $documento['snapshot'] = is_array($snapshot) ? $snapshot : [];
        return $documento;
    }

    public function eventos(int $id): array
    {
        $st = $this->pdo->prepare(
            'SELECT documento_id, tipo, situacao, protocolo, payload_sanitizado, ocorrido_em
             FROM fiscal_documento_eventos
             WHERE documento_id = :documento
             ORDER BY ocorrido_em ASC, id ASC'
        );
        $st->execute(['documento' => $id]);
        $saida = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $linha) {
            $payload = json_decode((string) ($linha['payload_sanitizado'] ?? '{}'), true);
            $linha['payload'] = is_array($payload) ? $payload : [];
            unset($linha['payload_sanitizado']);
            $saida[] = $linha;
        }
        return $saida;
    }

    /**
     * @param array<string,mixed> $filtro
     * @return array{0:string,1:array<string,mixed>}
     */
    private function where(array $filtro, bool $comSituacao): array
    {
        $sql = [];
        $params = [];
        if (isset($filtro['empresa_id'])) {
            $sql[] = 'd.empresa_id = :empresa_id';
            $params['empresa_id'] = (int) $filtro['empresa_id'];
        }
        if (isset($filtro['aluno_id'])) {
            $sql[] = 'd.aluno_id = :aluno_id';
            $params['aluno_id'] = (int) $filtro['aluno_id'];
        }
        if (isset($filtro['tipo'])) {
            $sql[] = 'd.tipo = :tipo';
            $params['tipo'] = (string) $filtro['tipo'];
        }
        if ($comSituacao && isset($filtro['situacao'])) {
            $sql[] = 'd.situacao = :situacao';
            $params['situacao'] = (string) $filtro['situacao'];
        }
        if (isset($filtro['referencia'])) {
            $sql[] = 'd.referencia = :referencia';
            $params['referencia'] = (string) $filtro['referencia'];
        }
        if (isset($filtro['competencia_de'])) {
            $sql[] = 'd.competencia >= :competencia_de';
            $params['competencia_de'] = (string) $filtro['competencia_de'];
        }
        if (isset($filtro['competencia_ate'])) {
            $sql[] = 'd.competencia <= :competencia_ate';
            $params['competencia_ate'] = (string) $filtro['competencia_ate'];
        }
        if (isset($filtro['origem'])) {
            $sql[] = 'd.chave_negocio LIKE :origem';
            $params['origem'] = (string) $filtro['origem'] . ':%';
        }
        if (($filtro['somente_publicados'] ?? false) === true) {
            $sql[] = "d.situacao IN ('autorizado', 'cancelado')";
        }
        return [$sql === [] ? '' : ' WHERE ' . implode(' AND ', $sql), $params];
    }

    /** @param array<string,mixed> $linha @return array<string,mixed> */
    private function documentoLinha(array $linha): array
    {
        $linha['id'] = (int) $linha['id'];
        $linha['empresa_id'] = (int) $linha['empresa_id'];
        if (isset($linha['integracao_id'])) {
            $linha['integracao_id'] = (int) $linha['integracao_id'];
        }
        $linha['aluno_id'] = $linha['aluno_id'] === null ? null : (int) $linha['aluno_id'];
        return $linha;
    }

    /**
     * Últimas notas de teste (homologação) com o último evento de cada uma.
     *
     * @return list<array<string,mixed>>
     */
    public function notasTeste(int $limite = 10): array
    {
        $st = $this->pdo->prepare(
            "SELECT d.id, d.empresa_id, d.tipo, d.referencia, d.situacao, d.status_provedor, d.total, d.snapshot_json AS snapshot, d.created_at
             FROM fiscal_documentos d
             WHERE d.ambiente = 'homologacao' AND d.chave_negocio LIKE 'teste:%'
             ORDER BY d.id DESC
             LIMIT " . max(1, min(50, $limite))
        );
        $st->execute();
        // Último evento gravado (maior id), não o de maior horário: emissão e consulta podem vir de relógios diferentes.
        $ultimo = $this->pdo->prepare(
            'SELECT payload_sanitizado FROM fiscal_documento_eventos WHERE documento_id = :documento ORDER BY id DESC LIMIT 1'
        );
        $saida = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $linha) {
            $ultimo->execute(['documento' => (int) $linha['id']]);
            $payload = json_decode((string) ($ultimo->fetchColumn() ?: '{}'), true);
            $linha['retorno'] = is_array($payload) ? $payload : [];
            $linha['enviado'] = self::corpoEnviado((string) $linha['tipo'], (string) ($linha['snapshot'] ?? ''));
            unset($linha['snapshot']);
            $saida[] = $linha;
        }
        return $saida;
    }

    /**
     * Corpo JSON que o emissor manda à Focus, montado do snapshot pelo mesmo caminho da emissão.
     * A Focus não devolve o XML de nota recusada; este é o registro do que saiu daqui.
     *
     * @return array<string,mixed>|null
     */
    public static function corpoEnviado(string $tipo, string $snapshot): ?array
    {
        $dados = json_decode($snapshot, true);
        if (!is_array($dados)) {
            return null;
        }
        try {
            return \App\Modulos\EducaFiscal\Servicos\EmissorServicoFiscal::corpoDe($tipo, $dados);
        } catch (\Throwable) {
            return $dados;
        }
    }
}
