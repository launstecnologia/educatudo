<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Oci\AssinadorOci;
use App\Modulos\EducaMail\Oci\ClienteHttp;
use App\Modulos\EducaMail\Oci\ClienteHttpCurl;
use App\Modulos\EducaMail\Oci\ClienteOciEmail;
use App\Modulos\EducaMail\Oci\ClienteOciEnvio;
use App\Modulos\EducaMail\Oci\ClienteOciLogs;
use App\Modulos\EducaMail\Oci\CredencialOci;
use App\Modulos\EducaMail\Oci\ErroOci;
use App\Modulos\EducaMail\Oci\Regioes;
use App\Modulos\EducaMail\Suporte\Cofre;
use App\Modulos\EducaMail\Suporte\Sanitizador;
use App\Modulos\EducaMail\Suporte\ValidadorEmail;
use InvalidArgumentException;
use PDO;

/** Provedor OCI global do EducaMail, administrado só pelo Master. */
final class ConfiguracaoMasterService
{
    public const CREDENCIAIS = [
        'oci_chave_privada' => 'Chave privada da API (PEM)',
        'oci_senha_chave' => 'Senha da chave privada',
        'oci_smtp_usuario' => 'Usuário SMTP OCI',
        'oci_smtp_senha' => 'Senha SMTP OCI',
    ];

    private static ?ClienteHttp $httpPadrao = null;

    public function __construct(private PDO $master)
    {
    }

    public static function definirHttpParaTeste(?ClienteHttp $http): void
    {
        self::$httpPadrao = $http;
    }

    public static function http(): ClienteHttp
    {
        return self::$httpPadrao ?? new ClienteHttpCurl();
    }

    public function provedor(): array
    {
        $linha = $this->master->query('SELECT * FROM educamail_provedor WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        return is_array($linha) ? $linha : [];
    }

    public function salvarProvedor(array $d, string $ator): void
    {
        $regiao = trim((string) ($d['regiao'] ?? ''));
        if ($regiao !== '' && !Regioes::valida($regiao)) {
            throw new InvalidArgumentException('Região OCI inválida (ex.: sa-saopaulo-1).');
        }
        foreach (['tenancy_ocid' => 'tenancy', 'usuario_ocid' => 'user', 'compartimento_ocid' => 'compartment'] as $campo => $tipo) {
            $v = trim((string) ($d[$campo] ?? ''));
            if ($v !== '' && !preg_match('/^ocid1\.' . $tipo . '\.[a-z0-9]+\.[a-z0-9-]*\.[a-z0-9]+$/i', $v)) {
                throw new InvalidArgumentException('OCID inválido em ' . $campo . '.');
            }
        }
        $fingerprint = strtolower(trim((string) ($d['fingerprint'] ?? '')));
        if ($fingerprint !== '' && !preg_match('/^([0-9a-f]{2}:){15}[0-9a-f]{2}$/D', $fingerprint)) {
            throw new InvalidArgumentException('Fingerprint inválido (formato aa:bb:…, 16 pares).');
        }
        foreach (['dominio_compartilhado', 'dominio_marketing'] as $campo) {
            $v = strtolower(trim((string) ($d[$campo] ?? '')));
            if ($v !== '' && !ValidadorEmail::dominio($v)) {
                throw new InvalidArgumentException('Domínio inválido em ' . $campo . '.');
            }
        }
        $institucional = ValidadorEmail::normalizar((string) ($d['remetente_institucional'] ?? ''));
        if ($institucional !== '' && !ValidadorEmail::endereco($institucional)) {
            throw new InvalidArgumentException('Remetente institucional inválido.');
        }
        $nomeInst = trim((string) ($d['remetente_institucional_nome'] ?? ''));
        if (!ValidadorEmail::textoCabecalho($nomeInst, 120)) {
            throw new InvalidArgumentException('Nome do remetente institucional inválido.');
        }
        $porta = (int) ($d['smtp_porta'] ?? 587);
        if (!in_array($porta, [465, 587], true)) {
            throw new InvalidArgumentException('Porta SMTP OCI deve ser 587 (STARTTLS) ou 465 (TLS).');
        }
        $modo = in_array($d['modo_envio'] ?? '', ['https', 'smtp'], true) ? $d['modo_envio'] : 'https';
        $limMin = max(1, min(18000, (int) ($d['limite_global_minuto'] ?? 600)));
        $limDia = max(1, min(10000000, (int) ($d['limite_global_diario'] ?? 45000)));
        $reserva = max(0, min(80, (int) ($d['reserva_critica_percentual'] ?? 20)));
        $retencao = max(30, min(3650, (int) ($d['retencao_dias_padrao'] ?? 180)));
        $anterior = $this->provedor();
        $identidade = [$regiao, trim((string) ($d['tenancy_ocid'] ?? '')), trim((string) ($d['usuario_ocid'] ?? '')), trim((string) ($d['compartimento_ocid'] ?? '')), $fingerprint];
        $identidadeAnterior = [(string) $anterior['regiao'], (string) $anterior['tenancy_ocid'], (string) $anterior['usuario_ocid'], (string) $anterior['compartimento_ocid'], (string) $anterior['fingerprint']];

        $sql = 'UPDATE educamail_provedor SET regiao = :regiao, tenancy_ocid = :tenancy, usuario_ocid = :usuario,
                compartimento_ocid = :comp, fingerprint = :fp, smtp_porta = :porta, smtp_seguranca = :seg, modo_envio = :modo,
                dominio_compartilhado = :dc, dominio_marketing = :dm, remetente_institucional = :ri, remetente_institucional_nome = :rin,
                institucional_para_master = :ipm, return_path_habilitado = :rp, logs_habilitados = :logs,
                limite_global_minuto = :lm, limite_global_diario = :ld, reserva_critica_percentual = :rc, retencao_dias_padrao = :ret
                WHERE id = 1';
        $this->master->prepare($sql)->execute([
            ':regiao' => $regiao ?: null,
            ':tenancy' => trim((string) ($d['tenancy_ocid'] ?? '')) ?: null,
            ':usuario' => trim((string) ($d['usuario_ocid'] ?? '')) ?: null,
            ':comp' => trim((string) ($d['compartimento_ocid'] ?? '')) ?: null,
            ':fp' => $fingerprint ?: null,
            ':porta' => $porta,
            ':seg' => $porta === 465 ? 'ssl' : 'starttls',
            ':modo' => $modo,
            ':dc' => strtolower(trim((string) ($d['dominio_compartilhado'] ?? ''))) ?: null,
            ':dm' => strtolower(trim((string) ($d['dominio_marketing'] ?? ''))) ?: null,
            ':ri' => $institucional ?: null,
            ':rin' => $nomeInst ?: null,
            ':ipm' => !empty($d['institucional_para_master']) ? 1 : 0,
            ':rp' => !empty($d['return_path_habilitado']) ? 1 : 0,
            ':logs' => !empty($d['logs_habilitados']) ? 1 : 0,
            ':lm' => $limMin,
            ':ld' => $limDia,
            ':rc' => $reserva,
            ':ret' => $retencao,
        ]);
        if ($identidade !== $identidadeAnterior) {
            $this->invalidarTesteApi();
        }
        $this->recalcularEstado();
        AuditoriaService::master($this->master, $ator, 'provedor_salvo', null, 'região ' . ($regiao ?: '-') . ', modo ' . $modo);
    }

    public function salvarCredencial(string $tipo, string $valor, string $ator): void
    {
        if (!isset(self::CREDENCIAIS[$tipo])) {
            throw new InvalidArgumentException('Tipo de credencial desconhecido.');
        }
        $valor = $tipo === 'oci_chave_privada' ? trim($valor) . "\n" : trim($valor);
        if (trim($valor) === '' || strlen($valor) > 16000) {
            throw new InvalidArgumentException('Informe a credencial.');
        }
        if ($tipo === 'oci_chave_privada') {
            $senha = $this->credencial('oci_senha_chave') ?? '';
            if (!str_contains($valor, 'PRIVATE KEY-----')) {
                throw new InvalidArgumentException('A chave precisa estar no formato PEM.');
            }
            if (openssl_pkey_get_private($valor, $senha) === false) {
                throw new InvalidArgumentException('Chave privada inválida ou protegida por senha não cadastrada. Cadastre a senha antes.');
            }
            $fp = AssinadorOci::fingerprint($valor, $senha);
            $esperado = (string) ($this->provedor()['fingerprint'] ?? '');
            if ($esperado !== '' && $fp !== null && $fp !== $esperado) {
                throw new InvalidArgumentException('A chave não corresponde ao fingerprint cadastrado (' . $fp . ').');
            }
        }
        $this->master->beginTransaction();
        try {
            $st = $this->master->prepare('SELECT COALESCE(MAX(versao), 0) + 1 FROM educamail_credenciais WHERE tipo = :t');
            $st->execute([':t' => $tipo]);
            $versao = (int) $st->fetchColumn();
            $this->master->prepare('UPDATE educamail_credenciais SET revogado_em = NOW() WHERE tipo = :t AND revogado_em IS NULL')->execute([':t' => $tipo]);
            $this->master->prepare('INSERT INTO educamail_credenciais (tipo, versao, valor_cifrado, mascara, criado_por) VALUES (:t, :v, :c, :m, :a)')
                ->execute([':t' => $tipo, ':v' => $versao, ':c' => Cofre::cifrar($valor), ':m' => $tipo === 'oci_chave_privada' ? 'PEM v' . $versao : Cofre::mascarar($valor), ':a' => mb_substr($ator, 0, 120)]);
            $this->master->commit();
        } catch (\Throwable $e) {
            $this->master->rollBack();
            throw $e;
        }
        if (in_array($tipo, ['oci_chave_privada', 'oci_senha_chave'], true)) {
            $this->invalidarTesteApi();
        }
        $this->recalcularEstado();
        AuditoriaService::master($this->master, $ator, 'credencial_rotacionada', null, $tipo);
    }

    public function revogarCredencial(string $tipo, string $ator): void
    {
        if (!isset(self::CREDENCIAIS[$tipo])) {
            throw new InvalidArgumentException('Tipo de credencial desconhecido.');
        }
        $this->master->prepare('UPDATE educamail_credenciais SET revogado_em = NOW() WHERE tipo = :t AND revogado_em IS NULL')->execute([':t' => $tipo]);
        if (in_array($tipo, ['oci_chave_privada', 'oci_senha_chave'], true)) {
            $this->invalidarTesteApi();
        }
        $this->recalcularEstado();
        AuditoriaService::master($this->master, $ator, 'credencial_revogada', null, $tipo);
    }

    /** @return array<string,array{versao:int,mascara:string,criado_em:string}> */
    public function credenciaisAtivas(): array
    {
        $linhas = $this->master->query('SELECT tipo, versao, mascara, criado_em FROM educamail_credenciais WHERE revogado_em IS NULL')->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($linhas as $l) {
            $out[$l['tipo']] = $l;
        }
        return $out;
    }

    public function credencial(string $tipo): ?string
    {
        $st = $this->master->prepare('SELECT valor_cifrado FROM educamail_credenciais WHERE tipo = :t AND revogado_em IS NULL ORDER BY versao DESC LIMIT 1');
        $st->execute([':t' => $tipo]);
        $valor = $st->fetchColumn();
        return $valor === false ? null : Cofre::decifrar((string) $valor);
    }

    public function credencialOci(): ?CredencialOci
    {
        $p = $this->provedor();
        foreach (['regiao', 'tenancy_ocid', 'usuario_ocid', 'fingerprint', 'compartimento_ocid'] as $c) {
            if (empty($p[$c])) {
                return null;
            }
        }
        $pem = $this->credencial('oci_chave_privada');
        if ($pem === null) {
            return null;
        }
        return new CredencialOci($p['tenancy_ocid'], $p['usuario_ocid'], $p['fingerprint'], $pem, $p['regiao'], $p['compartimento_ocid'], $this->credencial('oci_senha_chave') ?? '');
    }

    public function clienteEmail(): ClienteOciEmail
    {
        return new ClienteOciEmail($this->exigirCredencial(), self::http());
    }

    public function clienteEnvio(int $timeout = 20): ClienteOciEnvio
    {
        $cliente = new ClienteOciEnvio($this->exigirCredencial(), self::http(), $timeout, 1);
        $cliente->usarEndpoint($this->provedor()['endpoint_http'] ?? null);
        return $cliente;
    }

    public function clienteLogs(): ClienteOciLogs
    {
        return new ClienteOciLogs($this->exigirCredencial(), self::http(), 30);
    }

    /** GetEmailConfiguration: valida assinatura, IAM e grava os endpoints reais. */
    public function testarApi(string $ator): array
    {
        try {
            $cfg = $this->clienteEmail()->configuracao();
            $http = (string) ($cfg['httpSubmitEndpoint'] ?? '');
            $smtp = (string) ($cfg['smtpSubmitEndpoint'] ?? '');
            $this->master->prepare('UPDATE educamail_provedor SET endpoint_http = :h, endpoint_smtp = :s, teste_api_em = NOW(), teste_api_ok = 1, teste_api_mensagem = :m WHERE id = 1')
                ->execute([':h' => $http ?: null, ':s' => $smtp ?: null, ':m' => 'Configuração obtida da OCI.']);
            $resultado = ['ok' => true, 'mensagem' => 'API OCI respondeu. Endpoint HTTP: ' . ($http ?: '—') . ' · SMTP: ' . ($smtp ?: '—')];
        } catch (\Throwable $e) {
            $msg = $e instanceof ErroOci ? $e->resumo() : Sanitizador::erro($e->getMessage());
            $this->master->prepare('UPDATE educamail_provedor SET teste_api_em = NOW(), teste_api_ok = 0, teste_api_mensagem = :m WHERE id = 1')->execute([':m' => $msg]);
            $resultado = ['ok' => false, 'mensagem' => $msg];
        }
        $this->recalcularEstado();
        AuditoriaService::master($this->master, $ator, 'teste_api', null, $resultado['ok'] ? 'ok' : $resultado['mensagem']);
        return $resultado;
    }

    public function testarSmtp(string $ator): array
    {
        $p = $this->provedor();
        $usuario = $this->credencial('oci_smtp_usuario');
        $senha = $this->credencial('oci_smtp_senha');
        if (empty($p['endpoint_smtp']) || $usuario === null || $senha === null) {
            $resultado = ['ok' => false, 'mensagem' => 'Teste a API primeiro (traz o endpoint SMTP) e cadastre usuário e senha SMTP.'];
        } else {
            $transporte = new \App\Modulos\EducaMail\Transporte\TransporteSmtp((string) $p['endpoint_smtp'], (int) $p['smtp_porta'], (string) $p['smtp_seguranca'], $usuario, $senha, 'oci_smtp');
            $erro = $transporte->testarConexao();
            $resultado = $erro === null ? ['ok' => true, 'mensagem' => 'Conexão TLS e autenticação SMTP aceitas.'] : ['ok' => false, 'mensagem' => Sanitizador::erro($erro)];
        }
        $this->master->prepare('UPDATE educamail_provedor SET teste_smtp_em = NOW(), teste_smtp_ok = :ok, teste_smtp_mensagem = :m WHERE id = 1')
            ->execute([':ok' => $resultado['ok'] ? 1 : 0, ':m' => $resultado['mensagem']]);
        AuditoriaService::master($this->master, $ator, 'teste_smtp', null, $resultado['ok'] ? 'ok' : $resultado['mensagem']);
        return $resultado;
    }

    public function registrarTesteEnvio(bool $ok, string $mensagem): void
    {
        $this->master->prepare('UPDATE educamail_provedor SET teste_envio_em = NOW(), teste_envio_ok = :ok, teste_envio_mensagem = :m WHERE id = 1')
            ->execute([':ok' => $ok ? 1 : 0, ':m' => Sanitizador::erro($mensagem)]);
        $this->recalcularEstado();
    }

    /** Provedor ativo = credencial completa + API testada com sucesso. */
    public function ativo(): bool
    {
        return ($this->provedor()['estado'] ?? '') === 'ativo';
    }

    private function exigirCredencial(): CredencialOci
    {
        $c = $this->credencialOci();
        if ($c === null) {
            throw new InvalidArgumentException('Credenciais OCI incompletas no Master.');
        }
        return $c;
    }

    private function invalidarTesteApi(): void
    {
        $this->master->exec("UPDATE educamail_provedor SET teste_api_ok = NULL, teste_api_mensagem = 'Dados alterados: teste a API novamente.' WHERE id = 1");
    }

    private function recalcularEstado(): void
    {
        $p = $this->provedor();
        if ($this->credencialOci() === null) {
            $estado = 'nao_configurado';
        } elseif ((int) ($p['teste_api_ok'] ?? 0) === 1) {
            $estado = 'ativo';
        } elseif ($p['teste_api_ok'] !== null && (int) $p['teste_api_ok'] === 0) {
            $estado = 'erro';
        } else {
            $estado = 'pronto_teste';
        }
        $this->master->prepare('UPDATE educamail_provedor SET estado = :e WHERE id = 1')->execute([':e' => $estado]);
    }
}
