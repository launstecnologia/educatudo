<?php

namespace App\Modulos\Matricula\Services;

/**
 * Máquina de estados da Esteira de Matrícula (processos com fluxo = 'esteira').
 * Processos com fluxo = 'legado' continuam em MatriculaProcessoService::transicoesPermitidas().
 */
final class MatriculaEsteiraEstados
{
    public const FLUXO = 'esteira';

    public const LEAD = 'lead';
    public const VISITA_REGISTRADA = 'visita_registrada';
    public const AGUARDANDO_APROVACAO = 'aguardando_aprovacao';
    public const TERMO_ENVIADO = 'termo_enviado';
    public const VAGA_RESERVADA = 'vaga_reservada';
    public const FICHA_EM_PREENCHIMENTO = 'ficha_em_preenchimento';
    public const PENDENCIA_FAMILIA = 'pendencia_familia';
    public const EM_ANALISE = 'em_analise';
    public const CONTRATO_EM_REVISAO = 'contrato_em_revisao';
    public const CONTRATO_ENVIADO = 'contrato_enviado';
    public const ASSINADO_FAMILIA = 'assinado_familia';
    public const CONTRATO_ASSINADO = 'contrato_assinado';
    public const MATRICULA_EFETIVADA = 'matricula_efetivada';

    public const RESERVA_EXPIRADA = 'reserva_expirada';
    public const DESISTENCIA = 'desistencia';
    public const NAO_APROVADA = 'nao_aprovada';
    public const CANCELADA = 'cancelada';

    public const ROTULOS = [
        self::LEAD => 'Lead',
        self::VISITA_REGISTRADA => 'Visita registrada',
        self::AGUARDANDO_APROVACAO => 'Aguardando aprovação',
        self::TERMO_ENVIADO => 'Termo enviado',
        self::VAGA_RESERVADA => 'Vaga reservada',
        self::FICHA_EM_PREENCHIMENTO => 'Ficha em preenchimento',
        self::PENDENCIA_FAMILIA => 'Pendência da família',
        self::EM_ANALISE => 'Em análise',
        self::CONTRATO_EM_REVISAO => 'Contrato em revisão',
        self::CONTRATO_ENVIADO => 'Contrato enviado',
        self::ASSINADO_FAMILIA => 'Assinado pela família',
        self::CONTRATO_ASSINADO => 'Contrato assinado',
        self::MATRICULA_EFETIVADA => 'Matriculado',
        self::RESERVA_EXPIRADA => 'Reserva expirada',
        self::DESISTENCIA => 'Desistência',
        self::NAO_APROVADA => 'Não aprovada',
        self::CANCELADA => 'Cancelada',
    ];

    /** Colunas do Kanban, na ordem de exibição. */
    public const COLUNAS = [
        ['id' => 'lead', 'titulo' => 'Lead', 'estados' => [self::LEAD]],
        ['id' => 'visita', 'titulo' => 'Visita', 'estados' => [self::VISITA_REGISTRADA, self::AGUARDANDO_APROVACAO]],
        ['id' => 'reserva', 'titulo' => 'Reserva', 'estados' => [self::TERMO_ENVIADO, self::VAGA_RESERVADA]],
        ['id' => 'ficha', 'titulo' => 'Ficha', 'estados' => [self::FICHA_EM_PREENCHIMENTO, self::PENDENCIA_FAMILIA]],
        ['id' => 'contrato', 'titulo' => 'Contrato', 'estados' => [
            self::EM_ANALISE, self::CONTRATO_EM_REVISAO, self::CONTRATO_ENVIADO, self::ASSINADO_FAMILIA, self::CONTRATO_ASSINADO,
        ]],
        ['id' => 'efetivada', 'titulo' => 'Matriculado', 'estados' => [self::MATRICULA_EFETIVADA]],
    ];

    public const TERMINAIS = [self::RESERVA_EXPIRADA, self::DESISTENCIA, self::NAO_APROVADA, self::CANCELADA];

    /** Motivos aceitos no encerramento manual (status de destino). */
    public const ENCERRAMENTOS_MANUAIS = [self::DESISTENCIA, self::NAO_APROVADA, self::CANCELADA];

    /** Estados que seguram vaga na turma até a efetivação. */
    public const STATUS_OCUPA_VAGA = [
        self::VAGA_RESERVADA,
        self::FICHA_EM_PREENCHIMENTO,
        self::PENDENCIA_FAMILIA,
        self::EM_ANALISE,
        self::CONTRATO_EM_REVISAO,
        self::CONTRATO_ENVIADO,
        self::ASSINADO_FAMILIA,
        self::CONTRATO_ASSINADO,
    ];

    /** Reserva vence só enquanto a bola está com a família. */
    public const STATUS_RESERVA_EXPIRAVEL = [
        self::VAGA_RESERVADA,
        self::FICHA_EM_PREENCHIMENTO,
        self::PENDENCIA_FAMILIA,
    ];

    /**
     * Alcançados só pelo sistema (assinatura OTP da família, cron de reserva).
     * Arrastar o card para eles devolve 422.
     */
    public const SO_AUTOMATICOS = [
        self::VAGA_RESERVADA,
        self::ASSINADO_FAMILIA,
        self::RESERVA_EXPIRADA,
    ];

    /**
     * Destinos que disparam uma ação (e-mail, PDF, handoff) em vez de só trocar o status.
     * O arraste para eles executa a ação; se ela falhar, o card não se move.
     */
    public const ESTADOS_COM_ACAO = [
        self::TERMO_ENVIADO => 'enviar_termo',
        self::FICHA_EM_PREENCHIMENTO => 'liberar_ficha',
        self::CONTRATO_EM_REVISAO => 'gerar_contrato',
        self::CONTRATO_ENVIADO => 'enviar_contrato',
        self::MATRICULA_EFETIVADA => 'efetivar',
    ];

    /** Próximo passo exibido no card. */
    public const PROXIMO_PASSO = [
        self::LEAD => 'Agendar a visita num horário liberado',
        self::VISITA_REGISTRADA => 'Enviar PIX da entrada e o termo para o responsável assinar',
        self::AGUARDANDO_APROVACAO => 'Aguardar aprovação do desconto',
        self::TERMO_ENVIADO => 'Aguardar o responsável assinar o termo e pagar o PIX',
        self::VAGA_RESERVADA => 'Aguardar o pagamento da entrada para abrir a ficha',
        self::FICHA_EM_PREENCHIMENTO => 'Família preencher a ficha',
        self::PENDENCIA_FAMILIA => 'Família resolver pendências',
        self::EM_ANALISE => 'Gerar o contrato',
        self::CONTRATO_EM_REVISAO => 'Revisar e enviar contrato',
        self::CONTRATO_ENVIADO => 'Família assinar o contrato',
        self::ASSINADO_FAMILIA => 'Confirmar assinatura da escola',
        self::CONTRATO_ASSINADO => 'Matricular o aluno',
        self::MATRICULA_EFETIVADA => 'Matriculado',
    ];

    /** Dias parados na etapa antes de o card ficar atrasado. */
    public const SLA_DIAS = [
        self::LEAD => 3,
        self::VISITA_REGISTRADA => 2,
        self::AGUARDANDO_APROVACAO => 1,
        self::TERMO_ENVIADO => 2,
        self::VAGA_RESERVADA => 1,
        self::FICHA_EM_PREENCHIMENTO => 5,
        self::PENDENCIA_FAMILIA => 3,
        self::EM_ANALISE => 2,
        self::CONTRATO_EM_REVISAO => 1,
        self::CONTRATO_ENVIADO => 3,
        self::ASSINADO_FAMILIA => 1,
        self::CONTRATO_ASSINADO => 2,
    ];

    /** @return array<string, list<string>> */
    public static function transicoes(): array
    {
        return [
            self::LEAD => [
                self::VISITA_REGISTRADA, self::DESISTENCIA, self::CANCELADA,
            ],
            self::VISITA_REGISTRADA => [
                self::AGUARDANDO_APROVACAO, self::TERMO_ENVIADO, self::DESISTENCIA, self::CANCELADA,
            ],
            self::AGUARDANDO_APROVACAO => [
                self::VISITA_REGISTRADA, self::NAO_APROVADA, self::DESISTENCIA, self::CANCELADA,
            ],
            self::TERMO_ENVIADO => [
                self::VAGA_RESERVADA, self::VISITA_REGISTRADA, self::RESERVA_EXPIRADA, self::DESISTENCIA, self::CANCELADA,
            ],
            self::VAGA_RESERVADA => [
                self::FICHA_EM_PREENCHIMENTO, self::RESERVA_EXPIRADA, self::DESISTENCIA, self::CANCELADA,
            ],
            self::FICHA_EM_PREENCHIMENTO => [
                self::CONTRATO_EM_REVISAO, self::RESERVA_EXPIRADA, self::DESISTENCIA, self::CANCELADA,
            ],
            self::PENDENCIA_FAMILIA => [
                self::CONTRATO_EM_REVISAO, self::RESERVA_EXPIRADA, self::DESISTENCIA, self::CANCELADA,
            ],
            self::EM_ANALISE => [
                self::PENDENCIA_FAMILIA, self::CONTRATO_EM_REVISAO, self::NAO_APROVADA, self::DESISTENCIA, self::CANCELADA,
            ],
            self::CONTRATO_EM_REVISAO => [
                self::CONTRATO_ENVIADO, self::PENDENCIA_FAMILIA, self::DESISTENCIA, self::CANCELADA,
            ],
            self::CONTRATO_ENVIADO => [
                self::ASSINADO_FAMILIA, self::CONTRATO_EM_REVISAO, self::DESISTENCIA, self::CANCELADA,
            ],
            self::ASSINADO_FAMILIA => [
                self::CONTRATO_ASSINADO, self::CONTRATO_EM_REVISAO, self::CANCELADA,
            ],
            self::CONTRATO_ASSINADO => [
                self::MATRICULA_EFETIVADA, self::CANCELADA,
            ],
            self::MATRICULA_EFETIVADA => [],
            self::RESERVA_EXPIRADA => [self::VISITA_REGISTRADA],
            self::DESISTENCIA => [self::VISITA_REGISTRADA],
            self::NAO_APROVADA => [self::VISITA_REGISTRADA],
            self::CANCELADA => [self::VISITA_REGISTRADA],
        ];
    }

    public static function existe(string $status): bool
    {
        return array_key_exists($status, self::ROTULOS);
    }

    public static function podeTransicionar(string $de, string $para): bool
    {
        $de = strtolower(trim($de));
        $para = strtolower(trim($para));
        if (!self::existe($para)) {
            return false;
        }
        if ($de === $para) {
            return true;
        }
        return in_array($para, self::transicoes()[$de] ?? [], true);
    }

    /** Transição que a secretaria pode disparar (arrastar card / botão). */
    public static function podeMoverManual(string $de, string $para): bool
    {
        if ($de === $para || in_array($para, self::SO_AUTOMATICOS, true)) {
            return false;
        }
        // Sai de aguardando_aprovacao só pela decisão da coordenação.
        if ($de === self::AGUARDANDO_APROVACAO || $de === self::LEAD) {
            return false;
        }
        // Reabrir e encerrar têm endpoint próprio (exigem motivo / limpam campos).
        if (self::ehTerminal($de) || self::ehTerminal($para)) {
            return false;
        }
        return self::podeTransicionar($de, $para);
    }

    public static function acaoDoDestino(string $para): ?string
    {
        return self::ESTADOS_COM_ACAO[$para] ?? null;
    }

    public static function colunaDoStatus(string $status): ?string
    {
        foreach (self::COLUNAS as $coluna) {
            if (in_array($status, $coluna['estados'], true)) {
                return $coluna['id'];
            }
        }
        return null;
    }

    /** @return list<string> */
    public static function estadosDaColuna(string $colunaId): array
    {
        foreach (self::COLUNAS as $coluna) {
            if ($coluna['id'] === $colunaId) {
                return $coluna['estados'];
            }
        }
        return [];
    }

    /**
     * Resolve o status de destino de um arraste. Com status explícito, ele precisa pertencer à coluna.
     * Sem status, usa o primeiro estado da coluna alcançável à mão.
     */
    public static function resolverDestinoManual(string $statusAtual, string $colunaDestino, ?string $statusDestino = null): ?string
    {
        $estados = self::estadosDaColuna($colunaDestino);
        if ($estados === []) {
            return null;
        }
        if ($statusDestino !== null && $statusDestino !== '') {
            return in_array($statusDestino, $estados, true) && self::podeMoverManual($statusAtual, $statusDestino)
                ? $statusDestino
                : null;
        }
        foreach ($estados as $estado) {
            if (self::podeMoverManual($statusAtual, $estado)) {
                return $estado;
            }
        }
        return null;
    }

    /** Card pode ser arrastado se existe ao menos um destino manual em outra coluna. */
    public static function podeArrastar(string $status): bool
    {
        $colunaAtual = self::colunaDoStatus($status);
        foreach (self::transicoes()[$status] ?? [] as $para) {
            $col = self::colunaDoStatus($para);
            if ($col !== null && $col !== $colunaAtual && self::podeMoverManual($status, $para)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Garante que o processo é da esteira e pode ir para $para.
     *
     * @param array<string,mixed> $processo
     * @throws \InvalidArgumentException
     */
    public static function exigirTransicao(array $processo, string $para): void
    {
        if (($processo['fluxo'] ?? '') !== self::FLUXO) {
            throw new \InvalidArgumentException('Este processo não está na Esteira de Matrícula.');
        }
        $de = (string) ($processo['status'] ?? '');
        if ($de === $para) {
            return;
        }
        if (!self::podeTransicionar($de, $para)) {
            throw new \InvalidArgumentException(
                'Não é possível passar de "' . self::rotulo($de) . '" para "' . self::rotulo($para) . '".'
            );
        }
    }

    public static function ehTerminal(string $status): bool
    {
        return in_array($status, self::TERMINAIS, true);
    }

    public static function rotulo(string $status): string
    {
        return self::ROTULOS[$status] ?? $status;
    }
}

if (!class_exists('MatriculaEsteiraEstados', false) && class_exists(__NAMESPACE__ . '\\MatriculaEsteiraEstados', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaEsteiraEstados', 'MatriculaEsteiraEstados');
}
