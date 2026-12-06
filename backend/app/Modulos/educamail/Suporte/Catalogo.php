<?php

namespace App\Modulos\EducaMail\Suporte;

/** Vocabulário fechado do EducaMail: departamentos, categorias, modalidades e estados. */
final class Catalogo
{
    public const DEPARTAMENTOS = [
        'geral' => 'Geral',
        'financeiro' => 'Financeiro',
        'secretaria' => 'Secretaria',
        'pedagogico' => 'Pedagógico',
        'matriculas' => 'Matrículas',
        'marketing' => 'Marketing',
    ];

    public const CATEGORIAS = ['critica', 'transacional', 'marketing'];

    /** Menor número = maior prioridade na fila. */
    public const PRIORIDADE = ['critica' => 1, 'transacional' => 5, 'marketing' => 9];

    public const MODALIDADES = [
        'compartilhado' => 'EducaMail compartilhado',
        'dominio_proprio' => 'Domínio próprio (OCI)',
        'smtp_proprio' => 'SMTP próprio',
    ];

    public const ESTADOS_CONFIG = [
        'nao_configurado' => 'Não configurado',
        'pendente_dns' => 'Pendente DNS',
        'verificando' => 'Verificando',
        'pronto_teste' => 'Pronto para teste',
        'ativo' => 'Ativo',
        'erro' => 'Erro',
        'suspenso' => 'Suspenso',
    ];

    public const ESTADOS_MENSAGEM = [
        'queued' => 'Na fila',
        'processing' => 'Processando',
        'accepted' => 'Aceito pelo provedor',
        'relayed' => 'Entregue ao servidor do destinatário',
        'deferred' => 'Adiado',
        'bounced' => 'Rejeitado (bounce)',
        'complained' => 'Marcado como spam',
        'suppressed' => 'Suprimido',
        'failed' => 'Falhou',
        'cancelled' => 'Cancelado',
        'unknown' => 'Resultado incerto',
    ];

    /** Estados finais: nenhum evento posterior de menor peso pode sobrescrever. */
    public const PESO_ESTADO = [
        'queued' => 0, 'deferred' => 1, 'processing' => 2, 'unknown' => 3, 'accepted' => 4,
        'relayed' => 5, 'failed' => 6, 'suppressed' => 6, 'cancelled' => 6, 'bounced' => 7, 'complained' => 8,
    ];

    public const ESTADOS_CAMPANHA = [
        'rascunho' => 'Rascunho',
        'aguardando_aprovacao' => 'Aguardando aprovação',
        'aprovada' => 'Aprovada',
        'agendada' => 'Agendada',
        'enviando' => 'Enviando',
        'pausada' => 'Pausada',
        'concluida' => 'Concluída',
        'cancelada' => 'Cancelada',
    ];

    public const BASES_LEGAIS = [
        'consentimento' => 'Consentimento',
        'legitimo_interesse' => 'Legítimo interesse',
        'execucao_contrato' => 'Execução de contrato',
    ];

    public static function departamento(string $d): string
    {
        return isset(self::DEPARTAMENTOS[$d]) ? $d : 'geral';
    }

    public static function categoria(string $c): string
    {
        return in_array($c, self::CATEGORIAS, true) ? $c : 'transacional';
    }
}
