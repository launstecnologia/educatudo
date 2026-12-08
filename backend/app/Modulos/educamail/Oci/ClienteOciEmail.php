<?php

namespace App\Modulos\EducaMail\Oci;

/** Plano de controle do Email Delivery (API 20170907). Contratos em docs/educamail/oci-contracts.md. */
class ClienteOciEmail extends ClienteOci
{
    private function base(): string
    {
        return Regioes::controle($this->credencial->regiao);
    }

    public function configuracao(): array
    {
        // GetEmailConfiguration é de nível tenancy: a OCI exige o compartimento raiz (OCID do tenancy).
        return $this->requisitar('GET', $this->base(), '/configuration', ['compartmentId' => $this->credencial->tenancy])->json();
    }

    public function listarDominios(?string $nome = null): array
    {
        return $this->paginar($this->base(), '/emailDomains', ['compartmentId' => $this->credencial->compartimento, 'name' => $nome]);
    }

    /** @return array{0:array,1:?string} domínio e opc-work-request-id */
    public function criarDominio(string $nome, string $descricao): array
    {
        $r = $this->requisitar('POST', $this->base(), '/emailDomains', [], self::json([
            'name' => $nome,
            'compartmentId' => $this->credencial->compartimento,
            'description' => $descricao,
        ]), ['opc-retry-token' => self::tokenRetry('dominio', $nome)]);
        return [$r->json(), $r->header('opc-work-request-id')];
    }

    public function obterDominio(string $id): array
    {
        return $this->requisitar('GET', $this->base(), '/emailDomains/' . self::segmento($id))->json();
    }

    public function listarDkims(string $dominioId): array
    {
        return $this->paginar($this->base(), '/dkims', ['emailDomainId' => $dominioId]);
    }

    public function criarDkim(string $dominioId, string $seletor): array
    {
        return $this->requisitar('POST', $this->base(), '/dkims', [], self::json([
            'emailDomainId' => $dominioId,
            'name' => $seletor,
            'description' => 'EducaMail',
        ]), ['opc-retry-token' => self::tokenRetry('dkim', $dominioId . '/' . $seletor)])->json();
    }

    public function obterDkim(string $id): array
    {
        return $this->requisitar('GET', $this->base(), '/dkims/' . self::segmento($id))->json();
    }

    public function listarRemetentes(?string $email = null): array
    {
        return $this->paginar($this->base(), '/senders', ['compartmentId' => $this->credencial->compartimento, 'emailAddress' => $email]);
    }

    public function criarRemetente(string $email): array
    {
        return $this->requisitar('POST', $this->base(), '/senders', [], self::json([
            'compartmentId' => $this->credencial->compartimento,
            'emailAddress' => $email,
        ]), ['opc-retry-token' => self::tokenRetry('remetente', $email)])->json();
    }

    public function obterRemetente(string $id): array
    {
        return $this->requisitar('GET', $this->base(), '/senders/' . self::segmento($id))->json();
    }

    public function excluirRemetente(string $id): void
    {
        $this->requisitar('DELETE', $this->base(), '/senders/' . self::segmento($id));
    }

    public function listarReturnPaths(string $dominioId): array
    {
        return $this->paginar($this->base(), '/emailReturnPaths', ['compartmentId' => $this->credencial->compartimento, 'parentResourceId' => $dominioId]);
    }

    public function criarReturnPath(string $dominioId, string $nome): array
    {
        return $this->requisitar('POST', $this->base(), '/emailReturnPaths', [], self::json([
            'parentResourceId' => $dominioId,
            'name' => $nome,
            'description' => 'EducaMail',
        ]), ['opc-retry-token' => self::tokenRetry('returnpath', $nome)])->json();
    }

    public function obterReturnPath(string $id): array
    {
        return $this->requisitar('GET', $this->base(), '/emailReturnPaths/' . self::segmento($id))->json();
    }

    public function listarSupressoes(?string $desde = null): array
    {
        return $this->paginar($this->base(), '/suppressions', [
            'compartmentId' => $this->credencial->compartimento,
            'timeCreatedGreaterThanOrEqualTo' => $desde,
        ]);
    }

    public function criarSupressao(string $email): array
    {
        return $this->requisitar('POST', $this->base(), '/suppressions', [], self::json([
            'compartmentId' => $this->credencial->compartimento,
            'emailAddress' => $email,
        ]), ['opc-retry-token' => self::tokenRetry('supressao', $email)])->json();
    }

    public function excluirSupressao(string $id): void
    {
        $this->requisitar('DELETE', $this->base(), '/suppressions/' . self::segmento($id));
    }

    public function obterWorkRequest(string $id): array
    {
        return $this->requisitar('GET', $this->base(), '/workRequests/' . self::segmento($id))->json();
    }

    public static function tokenRetry(string $tipo, string $chave): string
    {
        return substr(hash('sha256', 'educamail|' . $tipo . '|' . strtolower($chave)), 0, 48);
    }

    protected static function json(array $dados): string
    {
        return json_encode($dados, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
