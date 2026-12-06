<?php

namespace App\Modulos\EducaMail\Transporte;

use App\Modulos\EducaMail\Suporte\ValidadorEmail;
use InvalidArgumentException;
use PHPMailer\PHPMailer\PHPMailer;

/** Monta a mensagem no PHPMailer (usado pelo SMTP e pelo MIME bruto da OCI). */
final class MontadorMime
{
    private const CABECALHOS_PERMITIDOS = ['List-Unsubscribe', 'List-Unsubscribe-Post', 'X-EducaMail-Categoria', 'X-EducaMail-Ref'];

    public static function preparar(PHPMailer $mail, MensagemPronta $m): void
    {
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;
        $mail->XMailer = ' ';
        if (!ValidadorEmail::endereco($m->de) || !ValidadorEmail::textoCabecalho($m->deNome, 120)) {
            throw new InvalidArgumentException('Remetente inválido.');
        }
        $mail->setFrom($m->de, $m->deNome, false);
        foreach ($m->para as $d) {
            if (!ValidadorEmail::endereco($d['email']) || !ValidadorEmail::textoCabecalho((string) ($d['nome'] ?? ''), 120)) {
                throw new InvalidArgumentException('Destinatário inválido.');
            }
            $mail->addAddress($d['email'], (string) ($d['nome'] ?? ''));
        }
        if ($m->replyTo) {
            if (!ValidadorEmail::endereco($m->replyTo)) {
                throw new InvalidArgumentException('Responder-para inválido.');
            }
            $mail->addReplyTo($m->replyTo);
        }
        if (!ValidadorEmail::textoCabecalho($m->assunto, 255)) {
            throw new InvalidArgumentException('Assunto inválido.');
        }
        $mail->Subject = $m->assunto;
        $mail->MessageID = '<' . $m->messageId . '>';
        foreach ($m->cabecalhos as $nome => $valor) {
            if (!in_array($nome, self::CABECALHOS_PERMITIDOS, true) || !ValidadorEmail::textoCabecalho($valor, 900)) {
                throw new InvalidArgumentException('Cabeçalho não permitido.');
            }
            $mail->addCustomHeader($nome, $valor);
        }
        if ($m->html !== '') {
            $mail->isHTML(true);
            $mail->Body = $m->html;
            $mail->AltBody = $m->texto;
        } else {
            $mail->isHTML(false);
            $mail->Body = $m->texto;
        }
        foreach ($m->anexos as $a) {
            if (!is_file($a['caminho'])) {
                throw new InvalidArgumentException('Anexo indisponível.');
            }
            $mail->addAttachment($a['caminho'], $a['nome'], PHPMailer::ENCODING_BASE64, $a['mime']);
        }
    }

    public static function gerar(MensagemPronta $m): string
    {
        $mail = new PHPMailer(true);
        self::preparar($mail, $m);
        $mail->preSend();
        return $mail->getSentMIMEMessage();
    }
}
