<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Oci\ClienteOciEmail;
use App\Modulos\EducaMail\Oci\ErroOci;
use App\Modulos\EducaMail\Oci\Regioes;
use App\Modulos\EducaMail\Suporte\Sanitizador;
use App\Modulos\EducaMail\Suporte\ValidadorEmail;
use InvalidArgumentException;
use PDO;

/**
 * Domínios de envio na OCI. Cada passo é idempotente: antes de criar, procura o recurso
 * pelo nome (adota se existir) e usa opc-retry-token. Rodar de novo nunca duplica.
 */
final class DominioService
{
    public function __construct(private PDO $master, private ?ClienteOciEmail $oci, private VerificadorDns $dns, private string $regiao, private bool $returnPath = false)
    {
    }

    public static function criar(PDO $master, ?\App\Modulos\EducaMail\Suporte\ResolvedorDns $resolvedor = null): self
    {
        $cfg = new ConfiguracaoMasterService($master);
        $p = $cfg->provedor();
        $cliente = $cfg->credencialOci() !== null ? $cfg->clienteEmail() : null;
        return new self($master, $cliente, new VerificadorDns($resolvedor ?? new \App\Modulos\EducaMail\Suporte\ResolvedorDnsSistema()), (string) ($p['regiao'] ?? ''), (bool) ($p['return_path_habilitado'] ?? false));
    }

    public function registrar(string $dominio, ?int $escolaId, string $tipo, string $finalidade = 'transacional'): int
    {
        $dominio = strtolower(trim($dominio));
        if (!ValidadorEmail::dominio($dominio)) {
            throw new InvalidArgumentException('Domínio inválido.');
        }
        $existente = $this->porNome($dominio);
        if ($existente) {
            $dono = (int) ($existente['escola_id'] ?? 0);
            if ($dono !== (int) ($escolaId ?? 0)) {
                if (!$this->liberarReservaAbandonada($existente, $escolaId)) {
                    throw new InvalidArgumentException('Este domínio já está vinculado a outra conta do EducaMail.');
                }
            }
            return (int) $existente['id'];
        }
        $this->master->prepare('INSERT INTO educamail_dominios (escola_id, dominio, tipo, finalidade, estado, proxima_verificacao_em) VALUES (:e, :d, :t, :f, :s, NOW())')
            ->execute([':e' => $escolaId, ':d' => $dominio, ':t' => $tipo, ':f' => $finalidade, ':s' => 'pendente_dns']);
        return (int) $this->master->lastInsertId();
    }

    /**
     * Reserva de outra escola que nunca comprovou o DNS (sem SPF nem DKIM) há mais de 7 dias passa a quem pede:
     * impede que uma escola bloqueie o domínio de outra só por cadastrá-lo primeiro.
     */
    private function liberarReservaAbandonada(array $existente, ?int $escolaId): bool
    {
        if ($escolaId === null || empty($existente['escola_id']) || $existente['tipo'] !== 'proprio') {
            return false;
        }
        $st = $this->master->prepare("UPDATE educamail_dominios SET escola_id = :novo, estado = 'pendente_dns', tentativas_verificacao = 0,
                proxima_verificacao_em = NOW(), erro_sanitizado = NULL
                WHERE id = :id AND escola_id = :antigo AND estado IN ('pendente_dns', 'erro') AND spf_ok = 0 AND dkim_ok = 0
                AND criado_em < DATE_SUB(NOW(), INTERVAL 7 DAY)");
        $st->execute([':novo' => $escolaId, ':id' => (int) $existente['id'], ':antigo' => (int) $existente['escola_id']]);
        if ($st->rowCount() !== 1) {
            return false;
        }
        $this->master->prepare('DELETE FROM educamail_remetentes_aprovados WHERE dominio_id = :d AND escola_id = :antigo')
            ->execute([':d' => (int) $existente['id'], ':antigo' => (int) $existente['escola_id']]);
        AuditoriaService::master($this->master, 'sistema', 'dominio_reserva_liberada', $escolaId,
            $existente['dominio'] . ' (antes da escola #' . (int) $existente['escola_id'] . ', sem DNS comprovado)');
        return true;
    }

    public function porNome(string $dominio): ?array
    {
        $st = $this->master->prepare('SELECT * FROM educamail_dominios WHERE dominio = :d');
        $st->execute([':d' => strtolower($dominio)]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function porId(int $id): ?array
    {
        $st = $this->master->prepare('SELECT * FROM educamail_dominios WHERE id = :i');
        $st->execute([':i' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return list<array> */
    public function registrosDns(int $dominioId): array
    {
        $st = $this->master->prepare('SELECT * FROM educamail_dns_registros WHERE dominio_id = :d ORDER BY FIELD(finalidade, \'spf\', \'dkim\', \'dmarc\', \'return_path\')');
        $st->execute([':d' => $dominioId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Cria/adota domínio, DKIM e return path na OCI e grava os registros DNS a publicar. */
    public function provisionar(int $dominioId): array
    {
        $d = $this->porId($dominioId) ?? throw new InvalidArgumentException('Domínio não encontrado.');
        if ($this->oci === null) {
            $this->atualizar($dominioId, ['estado' => 'erro', 'erro_sanitizado' => 'Credenciais OCI não configuradas no Master.']);
            return ['ok' => false, 'mensagem' => 'Credenciais OCI não configuradas no Master.'];
        }
        try {
            $ociId = $d['oci_dominio_id'];
            if (!$ociId) {
                foreach ($this->oci->listarDominios($d['dominio']) as $item) {
                    if (strtolower((string) ($item['name'] ?? '')) === $d['dominio'] && !in_array($item['lifecycleState'] ?? '', ['DELETED', 'DELETING', 'FAILED'], true)) {
                        $ociId = (string) $item['id'];
                        break;
                    }
                }
            }
            if (!$ociId) {
                [$criado, $workRequest] = $this->oci->criarDominio($d['dominio'], 'EducaMail ' . ($d['escola_id'] ? 'escola ' . $d['escola_id'] : 'plataforma'));
                $ociId = (string) ($criado['id'] ?? '');
                $this->atualizar($dominioId, ['oci_work_request_id' => $workRequest]);
            }
            $this->atualizar($dominioId, ['oci_dominio_id' => $ociId]);
            $ociDominio = $this->oci->obterDominio($ociId);
            $this->atualizar($dominioId, ['oci_estado_dominio' => $ociDominio['lifecycleState'] ?? null]);

            $seletor = $d['dkim_seletor'] ?: self::seletor($d['dominio'], $this->regiao);
            $dkimId = $d['oci_dkim_id'];
            if (!$dkimId) {
                foreach ($this->oci->listarDkims($ociId) as $item) {
                    if (($item['name'] ?? '') === $seletor && !in_array($item['lifecycleState'] ?? '', ['DELETED', 'DELETING', 'FAILED'], true)) {
                        $dkimId = (string) $item['id'];
                        break;
                    }
                }
            }
            if (!$dkimId && ($ociDominio['lifecycleState'] ?? '') === 'ACTIVE') {
                $dkimId = (string) ($this->oci->criarDkim($ociId, $seletor)['id'] ?? '');
            }
            $this->atualizar($dominioId, ['dkim_seletor' => $seletor, 'oci_dkim_id' => $dkimId ?: null]);
            if ($dkimId) {
                $dkim = $this->oci->obterDkim($dkimId);
                $this->atualizar($dominioId, ['oci_estado_dkim' => $dkim['lifecycleState'] ?? null]);
                if (!empty($dkim['dnsSubdomainName']) && !empty($dkim['cnameRecordValue'])) {
                    $this->gravarRegistro($dominioId, 'dkim', 'CNAME', (string) $dkim['dnsSubdomainName'], (string) $dkim['cnameRecordValue']);
                }
            }

            if ($this->returnPath && ($ociDominio['lifecycleState'] ?? '') === 'ACTIVE') {
                $this->provisionarReturnPath($dominioId, $ociId, $d['dominio']);
            }

            $spfAtual = $this->dns->spfs($d['dominio'])[0] ?? null;
            $this->gravarRegistro($dominioId, 'spf', 'TXT', $d['dominio'], VerificadorDns::spfSugerido($spfAtual, Regioes::includesSpf($this->regiao)));
            if (!$this->dns->dmarc($d['dominio'])['ok']) {
                $this->gravarRegistro($dominioId, 'dmarc', 'TXT', '_dmarc.' . $d['dominio'], 'v=DMARC1; p=none; adkim=r; aspf=r');
            }
            $this->atualizar($dominioId, ['erro_sanitizado' => null, 'estado' => 'pendente_dns', 'proxima_verificacao_em' => date('Y-m-d H:i:s')]);
            return ['ok' => true, 'mensagem' => $dkimId ? 'Domínio registrado na OCI. Publique os registros DNS.' : 'Domínio criado na OCI; o DKIM será gerado quando o domínio ficar ativo.'];
        } catch (ErroOci $e) {
            $this->atualizar($dominioId, ['estado' => 'erro', 'erro_sanitizado' => $e->resumo()]);
            return ['ok' => false, 'mensagem' => $e->resumo()];
        } catch (\Throwable $e) {
            $msg = Sanitizador::erro($e->getMessage());
            $this->atualizar($dominioId, ['estado' => 'erro', 'erro_sanitizado' => $msg]);
            return ['ok' => false, 'mensagem' => $msg];
        }
    }

    /** Confere DNS e estados OCI; agenda a próxima verificação com backoff. */
    public function verificar(int $dominioId): array
    {
        $d = $this->porId($dominioId) ?? throw new InvalidArgumentException('Domínio não encontrado.');
        if ($d['oci_dominio_id'] && (!$d['oci_dkim_id'] || $d['oci_estado_dkim'] !== 'ACTIVE')) {
            $this->provisionar($dominioId);
            $d = $this->porId($dominioId);
        }
        $spf = $this->dns->spfOk($d['dominio'], Regioes::includesSpf($this->regiao ?: 'sa-saopaulo-1'));
        $this->marcarRegistro($dominioId, 'spf', $spf['ok'], $spf['atual']);
        $dkimOk = false;
        foreach ($this->registrosDns($dominioId) as $r) {
            if ($r['finalidade'] === 'dkim' || $r['finalidade'] === 'return_path') {
                $c = $this->dns->cnameOk($r['nome'], $r['valor']);
                $this->marcarRegistro($dominioId, $r['finalidade'], $c['ok'], $c['atual']);
                if ($r['finalidade'] === 'dkim') {
                    $dkimOk = $c['ok'];
                } else {
                    $this->atualizar($dominioId, ['return_path_ok' => $c['ok'] ? 1 : 0]);
                }
            }
        }
        $dmarc = $this->dns->dmarc($d['dominio']);
        $this->marcarRegistro($dominioId, 'dmarc', $dmarc['ok'], $dmarc['atual']);

        $ociAtivo = $d['oci_estado_dominio'] === 'ACTIVE' && $d['oci_estado_dkim'] === 'ACTIVE';
        $pronto = $spf['ok'] && $dkimOk && $ociAtivo;
        $tentativas = (int) $d['tentativas_verificacao'] + 1;
        $atraso = min(360, 5 * (2 ** min(6, $tentativas - 1)));
        $estado = $d['estado'] === 'ativo' && $pronto ? 'ativo' : ($pronto ? 'pronto_teste' : ($d['estado'] === 'erro' && !$d['oci_dominio_id'] ? 'erro' : 'pendente_dns'));
        $this->atualizar($dominioId, [
            'spf_ok' => $spf['ok'] ? 1 : 0,
            'dkim_ok' => $dkimOk ? 1 : 0,
            'dmarc_ok' => $dmarc['ok'] ? 1 : 0,
            'estado' => $estado,
            'tentativas_verificacao' => $pronto ? 0 : $tentativas,
            'ultima_verificacao_em' => date('Y-m-d H:i:s'),
            'proxima_verificacao_em' => $pronto ? null : date('Y-m-d H:i:s', time() + $atraso * 60),
        ]);
        return ['pronto' => $pronto, 'spf' => $spf, 'dkim' => $dkimOk, 'dmarc' => $dmarc['ok'], 'oci' => $ociAtivo, 'estado' => $estado];
    }

    /** Approved sender: obrigatório para cada From. Adota existente; cria se faltar. */
    public function garantirRemetente(string $email, int $dominioId, ?int $escolaId): array
    {
        $email = ValidadorEmail::normalizar($email);
        $d = $this->porId($dominioId) ?? throw new InvalidArgumentException('Domínio não encontrado.');
        if (!ValidadorEmail::endereco($email) || !ValidadorEmail::pertenceAoDominio($email, $d['dominio'])) {
            throw new InvalidArgumentException('O remetente precisa pertencer ao domínio ' . $d['dominio'] . '.');
        }
        $st = $this->master->prepare('SELECT * FROM educamail_remetentes_aprovados WHERE email = :e');
        $st->execute([':e' => $email]);
        $atual = $st->fetch(PDO::FETCH_ASSOC);
        if ($atual && (int) ($atual['escola_id'] ?? 0) !== (int) ($escolaId ?? 0)) {
            throw new InvalidArgumentException('Este endereço já pertence a outra escola.');
        }
        if (!$atual) {
            $this->master->prepare('INSERT INTO educamail_remetentes_aprovados (dominio_id, escola_id, email) VALUES (:d, :e, :m)')
                ->execute([':d' => $dominioId, ':e' => $escolaId, ':m' => $email]);
        }
        if ($this->oci === null) {
            return ['ok' => false, 'mensagem' => 'Credenciais OCI não configuradas no Master.'];
        }
        try {
            $id = $atual['oci_sender_id'] ?? null;
            if (!$id) {
                foreach ($this->oci->listarRemetentes($email) as $s) {
                    if (strtolower((string) ($s['emailAddress'] ?? '')) === $email && !in_array($s['lifecycleState'] ?? '', ['DELETED', 'DELETING', 'FAILED'], true)) {
                        $id = (string) $s['id'];
                        break;
                    }
                }
            }
            $sender = $id ? $this->oci->obterRemetente($id) : $this->oci->criarRemetente($email);
            $this->master->prepare('UPDATE educamail_remetentes_aprovados SET oci_sender_id = :i, oci_estado = :s, spf_ok = :spf, erro_sanitizado = NULL WHERE email = :e')
                ->execute([':i' => $sender['id'] ?? $id, ':s' => $sender['lifecycleState'] ?? null, ':spf' => !empty($sender['isSpf']) ? 1 : 0, ':e' => $email]);
            return ['ok' => ($sender['lifecycleState'] ?? '') === 'ACTIVE', 'estado' => $sender['lifecycleState'] ?? null, 'mensagem' => 'Approved sender ' . ($sender['lifecycleState'] ?? 'registrado') . '.'];
        } catch (ErroOci $e) {
            $this->master->prepare('UPDATE educamail_remetentes_aprovados SET erro_sanitizado = :m WHERE email = :e')->execute([':m' => $e->resumo(), ':e' => $email]);
            return ['ok' => false, 'mensagem' => $e->resumo()];
        }
    }

    /** Sender ativo e pertencente à escola (null = remetente da plataforma, sem escola dona). */
    public function remetenteAtivo(string $email, ?int $escolaId): bool
    {
        $st = $this->master->prepare("SELECT 1 FROM educamail_remetentes_aprovados WHERE email = :e AND oci_estado = 'ACTIVE'
                AND " . ($escolaId === null ? 'escola_id IS NULL' : 'escola_id = :s'));
        $st->execute($escolaId === null ? [':e' => ValidadorEmail::normalizar($email)] : [':e' => ValidadorEmail::normalizar($email), ':s' => $escolaId]);
        return (bool) $st->fetchColumn();
    }

    /** Domínios com verificação vencida (para o job de reconciliação). @return list<int> */
    public function pendentesDeVerificacao(int $limite = 20): array
    {
        $st = $this->master->prepare("SELECT id FROM educamail_dominios WHERE estado IN ('pendente_dns', 'verificando', 'pronto_teste', 'ativo', 'erro')
                AND (proxima_verificacao_em IS NULL OR proxima_verificacao_em <= NOW()) ORDER BY proxima_verificacao_em LIMIT " . (int) $limite);
        $st->execute();
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    public function marcarAtivo(int $dominioId): void
    {
        $this->atualizar($dominioId, ['estado' => 'ativo', 'proxima_verificacao_em' => date('Y-m-d H:i:s', time() + 86400)]);
    }

    public static function seletor(string $dominio, string $regiao): string
    {
        $base = preg_replace('/[^a-z0-9]/', '', explode('.', $dominio)[0]) ?: 'educa';
        $reg = preg_replace('/[^a-z0-9]/', '', str_replace(['sa-', 'us-', 'eu-', 'ap-'], '', $regiao)) ?: 'oci';
        return substr('em' . $base, 0, 30) . '-' . substr($reg, 0, 20) . '-' . date('Ym');
    }

    private function provisionarReturnPath(int $dominioId, string $ociId, string $dominio): void
    {
        $d = $this->porId($dominioId);
        $rpId = $d['oci_return_path_id'];
        if (!$rpId) {
            $nome = 'rp.' . $dominio;
            foreach ($this->oci->listarReturnPaths($ociId) as $item) {
                if (!in_array($item['lifecycleState'] ?? '', ['DELETED', 'DELETING', 'FAILED'], true)) {
                    $rpId = (string) $item['id'];
                    break;
                }
            }
            $rpId = $rpId ?: (string) ($this->oci->criarReturnPath($ociId, $nome)['id'] ?? '');
            $this->atualizar($dominioId, ['oci_return_path_id' => $rpId ?: null]);
        }
        if ($rpId) {
            $rp = $this->oci->obterReturnPath($rpId);
            if (!empty($rp['dnsSubdomainName']) && !empty($rp['cnameRecordValue'])) {
                $this->gravarRegistro($dominioId, 'return_path', 'CNAME', (string) $rp['dnsSubdomainName'], (string) $rp['cnameRecordValue']);
            }
        }
    }

    private function gravarRegistro(int $dominioId, string $finalidade, string $tipo, string $nome, string $valor): void
    {
        $this->master->prepare('INSERT INTO educamail_dns_registros (dominio_id, finalidade, tipo, nome, valor) VALUES (:d, :f, :t, :n, :v)
                ON DUPLICATE KEY UPDATE tipo = VALUES(tipo), nome = VALUES(nome), valor = VALUES(valor)')
            ->execute([':d' => $dominioId, ':f' => $finalidade, ':t' => $tipo, ':n' => rtrim($nome, '.'), ':v' => $valor]);
    }

    private function marcarRegistro(int $dominioId, string $finalidade, bool $ok, ?string $atual): void
    {
        $this->master->prepare('UPDATE educamail_dns_registros SET verificado = :ok, valor_encontrado = :a, verificado_em = NOW() WHERE dominio_id = :d AND finalidade = :f')
            ->execute([':ok' => $ok ? 1 : 0, ':a' => $atual !== null ? mb_substr($atual, 0, 2000) : null, ':d' => $dominioId, ':f' => $finalidade]);
    }

    /** @param array<string,mixed> $campos */
    private function atualizar(int $dominioId, array $campos): void
    {
        $permitidos = ['estado', 'oci_dominio_id', 'oci_dkim_id', 'oci_return_path_id', 'oci_work_request_id', 'dkim_seletor', 'oci_estado_dominio', 'oci_estado_dkim',
            'spf_ok', 'dkim_ok', 'dmarc_ok', 'return_path_ok', 'tentativas_verificacao', 'proxima_verificacao_em', 'ultima_verificacao_em', 'erro_sanitizado'];
        $sets = [];
        $params = [':id' => $dominioId];
        foreach ($campos as $c => $v) {
            if (!in_array($c, $permitidos, true)) {
                continue;
            }
            $sets[] = $c . ' = :' . $c;
            $params[':' . $c] = $v;
        }
        if ($sets) {
            $this->master->prepare('UPDATE educamail_dominios SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
        }
    }
}
