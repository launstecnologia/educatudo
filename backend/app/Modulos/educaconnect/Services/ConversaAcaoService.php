<?php

namespace App\Modulos\EducaConnect\Services;

use PDO;

/** Assumir / transferir / concluir com evento de sistema no histórico. */
final class ConversaAcaoService
{
    public function __construct(private PDO $tenant)
    {
    }

    public function assumir(int $conversaId, int $usuarioId): bool
    {
        $ok = (new RespostaService($this->tenant))->assumir($conversaId, $usuarioId);
        if ($ok) {
            $nome = (new RespostaService($this->tenant))->nomeAtendente($usuarioId);
            (new MensagemService($this->tenant))->registrarSistema(
                $conversaId,
                'assumido',
                ($nome !== '' ? $nome : 'Atendente') . ' assumiu o atendimento.',
                $usuarioId
            );
            (new MensagemService($this->tenant))->garantirProtocolo($conversaId);
        }
        return $ok;
    }

    public function concluir(int $conversaId, int $usuarioId, int $versao): bool
    {
        $ok = (new RespostaService($this->tenant))->concluir($conversaId, $usuarioId, $versao);
        if ($ok) {
            $nome = (new RespostaService($this->tenant))->nomeAtendente($usuarioId);
            (new MensagemService($this->tenant))->registrarSistema(
                $conversaId,
                'finalizado',
                ($nome !== '' ? $nome : 'Atendente') . ' finalizou o atendimento.',
                $usuarioId
            );
        }
        return $ok;
    }

    public function transferir(int $conversaId, int $usuarioId, int $destino, int $versao, string $motivo): bool
    {
        $ok = (new RespostaService($this->tenant))->transferir($conversaId, $usuarioId, $destino, $versao, $motivo);
        if ($ok) {
            $dep = $this->tenant->prepare('SELECT nome FROM ec_departamentos WHERE id=?');
            $dep->execute([$destino]);
            $nomeDep = trim((string) $dep->fetchColumn());
            $nome = (new RespostaService($this->tenant))->nomeAtendente($usuarioId);
            $texto = ($nome !== '' ? $nome : 'Atendente') . ' transferiu para '
                . ($nomeDep !== '' ? $nomeDep : 'outro departamento') . '.';
            (new MensagemService($this->tenant))->registrarSistema(
                $conversaId,
                'transferido',
                $texto,
                $usuarioId,
                ['motivo' => $motivo, 'destino_id' => $destino]
            );
        }
        return $ok;
    }
}
