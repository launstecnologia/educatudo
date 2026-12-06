<?php

namespace App\Modulos\EducaMail\Oci;

/**
 * Submissão (API 20220926). Sem retry interno: um timeout depois do envio do corpo
 * pode significar e-mail aceito, então quem decide é a fila (estado unknown).
 */
class ClienteOciEnvio extends ClienteOci
{
    private ?string $endpoint = null;

    public function usarEndpoint(?string $endpoint): void
    {
        $this->endpoint = $endpoint;
    }

    /**
     * @param array{messageId:string, de:string, deNome:string, para:list<array{email:string,nome?:string}>, assunto:string,
     *              html?:string, texto?:string, replyTo?:?string, cabecalhos?:array<string,string>} $m
     */
    public function submeter(array $m): array
    {
        $corpo = [
            'messageId' => $m['messageId'],
            'sender' => [
                'senderAddress' => array_filter(['email' => $m['de'], 'name' => $m['deNome'] ?: null]),
                'compartmentId' => $this->credencial->compartimento,
            ],
            'recipients' => ['to' => array_map(static fn($d) => array_filter(['email' => $d['email'], 'name' => $d['nome'] ?? null]), $m['para'])],
            'subject' => $m['assunto'],
        ];
        if (!empty($m['html'])) {
            $corpo['bodyHtml'] = $m['html'];
        }
        if (!empty($m['texto'])) {
            $corpo['bodyText'] = $m['texto'];
        }
        if (!empty($m['replyTo'])) {
            $corpo['replyTo'] = [['email' => $m['replyTo']]];
        }
        if (!empty($m['cabecalhos'])) {
            $corpo['headerFields'] = $m['cabecalhos'];
        }
        $json = json_encode($corpo, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        return $this->requisitar('POST', Regioes::envio($this->credencial->regiao, $this->endpoint), '/actions/submitEmail', [], $json, [], false)->json();
    }

    /** MIME completo (usado quando há anexos). */
    public function submeterBruto(string $mime, string $remetente, array $destinatarios): array
    {
        return $this->requisitar('POST', Regioes::envio($this->credencial->regiao, $this->endpoint), '/actions/submitRawEmail', [], $mime, [
            'content-type' => 'message/rfc822',
            'compartment-id' => $this->credencial->compartimento,
            'sender' => $remetente,
            'recipients' => implode(',', $destinatarios),
        ], false)->json();
    }
}
