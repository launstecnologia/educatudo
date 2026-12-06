<?php

namespace App\Modulos\EducaMail\Transporte;

/** Mensagem já renderizada, pronta para um transporte. Um destinatário por mensagem na fila. */
final class MensagemPronta
{
    /**
     * @param list<array{email:string,nome?:?string}> $para
     * @param array<string,string> $cabecalhos cabeçalhos extras permitidos (List-Unsubscribe etc.)
     * @param list<array{caminho:string,nome:string,mime:string}> $anexos
     */
    public function __construct(
        public readonly string $messageId,
        public readonly string $de,
        public readonly string $deNome,
        public readonly array $para,
        public readonly string $assunto,
        public readonly string $html,
        public readonly string $texto,
        public readonly ?string $replyTo = null,
        public readonly array $cabecalhos = [],
        public readonly array $anexos = []
    ) {
    }

    /** @return list<string> */
    public function enderecos(): array
    {
        return array_map(static fn($d) => $d['email'], $this->para);
    }
}
