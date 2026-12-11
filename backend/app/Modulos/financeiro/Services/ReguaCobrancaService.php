<?php

namespace App\Modulos\Financeiro\Services;

use App\Core\Database;
use App\Modulos\Financeiro\Models\EtapaReguaCobranca;
use App\Modulos\Financeiro\Models\FinanceConfig;
use App\Modulos\Financeiro\Models\ModeloMensagemCobranca;

/**
 * Régua de cobrança: para cada etapa ativa, acha as parcelas daquele dia e envia o modelo
 * do tipo (lembrete, boleto, cobrança) pelos canais da etapa. Cada parcela recebe cada
 * etapa uma única vez por canal (controle por billing_message_log.etapa_id).
 *
 * Canais: e-mail pelo EmailService, WhatsApp pela instância que a escola conectou no EducaConnect
 * e SMS pela KingSMS (ver CanaisCobrancaService). Canal sem conexão registra falha com o motivo.
 */
final class ReguaCobrancaService
{
    /** @var array<string,callable(string,?string,string):array{status:string,erro:?string}> */
    private array $enviadores;
    private CanaisCobrancaService $canais;

    /**
     * @param array<string,callable(string,?string,string):array{status:string,erro:?string}> $enviadores canal => envio
     */
    public function __construct(
        private Database $db,
        private EtapaReguaCobranca $etapas,
        private ModeloMensagemCobranca $modelos,
        private FinanceConfig $config,
        private FinanceContractService $contratos,
        array $enviadores = [],
        ?CanaisCobrancaService $canais = null
    ) {
        $this->canais = $canais ?? new CanaisCobrancaService($db, 0);
        $this->enviadores = $enviadores + [
            'email' => [self::class, 'enviarEmail'],
            'whatsapp' => $this->canais->enviarWhatsapp(...),
            'sms' => $this->canais->enviarSms(...),
        ];
    }

    /** $escolaId identifica a instância de WhatsApp da escola no EducaConnect (0 = sem escola resolvida). */
    public static function criar(?Database $db = null, int $escolaId = 0): self
    {
        $db ??= Database::getInstance();
        return new self(
            $db,
            new EtapaReguaCobranca($db),
            new ModeloMensagemCobranca($db),
            new FinanceConfig($db),
            new FinanceContractService($db),
            [],
            new CanaisCobrancaService($db, $escolaId)
        );
    }

    /** @return array{whatsapp:array{pronto:bool,detalhe:string},sms:array{pronto:bool,detalhe:string}} */
    public function statusCanais(): array
    {
        return ['whatsapp' => $this->canais->statusWhatsapp(), 'sms' => $this->canais->statusSms()];
    }

    /**
     * Data de vencimento das parcelas que a etapa atinge hoje.
     * Lembrete e boleto: vencimento daqui a N dias. Cobrança: vencimento há N dias.
     */
    public static function dataVencimentoAlvo(string $tipo, int $dias, \DateTimeInterface $hoje): string
    {
        $base = \DateTimeImmutable::createFromInterface($hoje)->setTime(0, 0);
        $antes = (MensagemCobrancaService::tipos()[$tipo]['sentido'] ?? 'antes') === 'antes';
        return $base->modify(($antes ? '+' : '-') . max(0, $dias) . ' days')->format('Y-m-d');
    }

    /**
     * @param int $limite máximo de envios nesta execução (0 = sem limite); o que sobrar sai na próxima chamada do mesmo dia
     * @return array{pronta:bool,ligada:bool,ocupada:bool,limitado:bool,enviados:int,simulados:int,falhas:int,itens:list<array<string,mixed>>}
     */
    public function disparar(string $baseUrl = '', ?\DateTimeImmutable $hoje = null, int $limite = 0): array
    {
        $resumo = ['pronta' => false, 'ligada' => false, 'ocupada' => false, 'limitado' => false, 'enviados' => 0, 'simulados' => 0, 'falhas' => 0, 'itens' => []];
        if (!$this->etapas->schemaPronto() || !$this->modelos->schemaPronto() || !$this->logPronto()) {
            return $resumo;
        }
        $resumo['pronta'] = true;
        $configuracao = $this->config->get();
        if (empty($configuracao['regua_ativa'])) {
            return $resumo;
        }
        $resumo['ligada'] = true;
        $hoje ??= new \DateTimeImmutable('today');

        // Cron e botão manual não rodam juntos na mesma escola (o lock vale por banco de dados).
        if (!$this->obterTrava()) {
            $resumo['ocupada'] = true;
            return $resumo;
        }
        try {
            $this->percorrerEtapas($resumo, $configuracao, $baseUrl, $hoje, $limite);
        } finally {
            $this->liberarTrava();
        }
        return $resumo;
    }

    /**
     * @param array<string,mixed> $resumo
     * @param array<string,mixed> $configuracao
     */
    private function percorrerEtapas(array &$resumo, array $configuracao, string $baseUrl, \DateTimeImmutable $hoje, int $limite): void
    {

        foreach ($this->etapas->listar(true) as $etapa) {
            foreach ($this->canaisDaEtapa($etapa) as $canal) {
                $modelo = $this->modelos->obter($etapa['tipo'], $canal);
                if (!$modelo['ativo']) {
                    continue;
                }
                foreach ($this->parcelasPendentes($etapa, $canal, $hoje) as $parcela) {
                    if ($limite > 0 && count($resumo['itens']) >= $limite) {
                        $resumo['limitado'] = true;
                        return;
                    }
                    $item = $this->enviarParcela($etapa, $canal, $modelo, $parcela, $configuracao, $baseUrl, $hoje);
                    $resumo['itens'][] = $item;
                    match ($item['status']) {
                        'enviado' => $resumo['enviados']++,
                        'simulado' => $resumo['simulados']++,
                        default => $resumo['falhas']++,
                    };
                }
            }
        }
    }

    private function nomeDaTrava(): string
    {
        $banco = (string) ($this->db->fetch('SELECT DATABASE() AS banco')['banco'] ?? '');
        return 'regua_cobranca_' . substr(md5($banco), 0, 20);
    }

    private function obterTrava(): bool
    {
        $linha = $this->db->fetch('SELECT GET_LOCK(:nome, 0) AS obtida', ['nome' => $this->nomeDaTrava()]);
        return (int) ($linha['obtida'] ?? 0) === 1;
    }

    private function liberarTrava(): void
    {
        $this->db->fetch('SELECT RELEASE_LOCK(:nome) AS liberada', ['nome' => $this->nomeDaTrava()]);
    }

    /**
     * @param array{id:int,tipo:string,dias:int,usa_whatsapp:bool,usa_sms:bool,usa_email:bool,ativo:bool} $etapa
     * @return list<string>
     */
    private function canaisDaEtapa(array $etapa): array
    {
        $canais = [];
        foreach (['email' => 'usa_email', 'whatsapp' => 'usa_whatsapp', 'sms' => 'usa_sms'] as $canal => $campo) {
            if ($etapa[$campo]) {
                $canais[] = $canal;
            }
        }
        return $canais;
    }

    /**
     * Parcelas em aberto, de contrato ativo, que a etapa atinge hoje e ainda não receberam esta etapa neste canal.
     *
     * @param array{id:int,tipo:string,dias:int} $etapa
     * @return list<array<string,mixed>>
     */
    /** Item 7 (decisão 16): sem lembrete de cobrança para a família de aluno falecido. */
    private function semComunicacaoAFamilia(string $coluna): string
    {
        try {
            return (new \App\Dominio\Pessoas\Services\SituacaoNaTurma($this->db))->sqlSemComunicacaoAFamilia($coluna);
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function parcelasPendentes(array $etapa, string $canal, \DateTimeImmutable $hoje): array
    {
        return $this->db->fetchAll(
            "SELECT fi.id, fi.descricao, fi.valor_cobrado, fi.data_vencimento, fi.status, fi.boleto_codigo,
                    fc.aluno_id, fc.responsavel_id, fc.responsavel_email, fc.responsavel_telefone, fc.responsavel_nome,
                    a.nome AS aluno_nome
             FROM finance_installments fi
             JOIN finance_contracts fc ON fc.id = fi.contract_id AND fc.status = 'ativo'
             LEFT JOIN alunos a ON a.id = fc.aluno_id
             WHERE fi.data_vencimento = :alvo
               AND fi.status IN ('pendente', 'vencido'){$this->semComunicacaoAFamilia('fc.aluno_id')}
               AND NOT EXISTS (
                   SELECT 1 FROM billing_message_log bml
                   WHERE bml.installment_id = fi.id AND bml.canal = :canal AND bml.etapa_id = :etapa
               )
             ORDER BY fi.id",
            [
                'alvo' => self::dataVencimentoAlvo($etapa['tipo'], $etapa['dias'], $hoje),
                'canal' => $canal,
                'etapa' => $etapa['id'],
            ]
        ) ?: [];
    }

    /**
     * @param array{id:int,tipo:string,dias:int} $etapa
     * @param array{assunto:?string,corpo:string} $modelo
     * @param array<string,mixed> $parcela
     * @param array<string,mixed> $configuracao
     * @return array<string,mixed>
     */
    private function enviarParcela(array $etapa, string $canal, array $modelo, array $parcela, array $configuracao, string $baseUrl, \DateTimeImmutable $hoje): array
    {
        $destino = $this->destino($canal, $parcela);
        $status = 'falha';
        $erro = null;

        // O registro nasce antes do envio como "interrompido": se o PHP morrer no meio, a etapa não é reenviada.
        $logId = (int) $this->db->insert(
            'INSERT INTO billing_message_log (installment_id, aluno_id, responsavel_id, canal, template_usado, etapa_id, destinatario, status, erro)
             VALUES (:parcela, :aluno, :responsavel, :canal, :modelo, :etapa, :destino, :status, :erro)',
            [
                'parcela' => (int) $parcela['id'],
                'aluno' => (int) ($parcela['aluno_id'] ?? 0),
                'responsavel' => $parcela['responsavel_id'] !== null ? (int) $parcela['responsavel_id'] : null,
                'canal' => $canal,
                'modelo' => mb_substr($etapa['tipo'] . ' ' . $etapa['dias'] . 'd', 0, 100),
                'etapa' => $etapa['id'],
                'destino' => mb_substr($destino, 0, 200),
                'status' => 'falha',
                'erro' => 'Envio interrompido antes de concluir.',
            ]
        );

        if ($destino === '') {
            $erro = $canal === 'email' ? 'Responsável sem e-mail válido.' : 'Responsável sem telefone válido.';
        } else {
            $variaveis = $this->variaveis($etapa, $parcela, $configuracao, $baseUrl, $hoje);
            if ($etapa['tipo'] === 'boleto' && ($variaveis['linha_digitavel'] ?? '') === '') {
                $erro = 'Boleto ainda não foi gerado para esta parcela.';
            } else {
                $assunto = $modelo['assunto'] !== null ? MensagemCobrancaService::renderizar($modelo['assunto'], $variaveis, 'texto') : null;
                $corpo = MensagemCobrancaService::renderizar($modelo['corpo'], $variaveis, $canal);
                try {
                    $resultado = ($this->enviadores[$canal])($destino, $assunto, $corpo);
                    $status = $resultado['status'];
                    $erro = $resultado['erro'];
                } catch (\Throwable $e) {
                    $erro = mb_substr($e->getMessage(), 0, 500);
                }
            }
        }

        $this->db->update(
            'UPDATE billing_message_log SET status = :status, erro = :erro WHERE id = :id',
            ['status' => $status, 'erro' => $erro, 'id' => $logId]
        );

        return [
            'parcela_id' => (int) $parcela['id'],
            'etapa_id' => $etapa['id'],
            'canal' => $canal,
            'status' => $status,
            'erro' => $erro,
        ];
    }

    private function destino(string $canal, array $parcela): string
    {
        if ($canal === 'email') {
            $email = trim((string) ($parcela['responsavel_email'] ?? ''));
            return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
        }
        $digitos = preg_replace('/\D/', '', (string) ($parcela['responsavel_telefone'] ?? '')) ?? '';
        if (str_starts_with($digitos, '55') && strlen($digitos) > 11) {
            $digitos = substr($digitos, 2);
        }
        if (strlen($digitos) < 10 || strlen($digitos) > 11) {
            return '';
        }
        return $canal === 'whatsapp' ? '55' . $digitos : $digitos;
    }

    /**
     * @param array{id:int,tipo:string,dias:int} $etapa
     * @param array<string,mixed> $parcela
     * @param array<string,mixed> $configuracao
     * @return array<string,string>
     */
    private function variaveis(array $etapa, array $parcela, array $configuracao, string $baseUrl, \DateTimeImmutable $hoje): array
    {
        $vencimento = new \DateTimeImmutable((string) $parcela['data_vencimento']);
        $diasAtraso = max(0, (int) $vencimento->diff($hoje)->format('%r%a'));
        $diasParaVencer = max(0, (int) $hoje->diff($vencimento)->format('%r%a'));
        $variaveis = [
            'responsavel_nome' => (string) ($parcela['responsavel_nome'] ?? ''),
            'aluno_nome' => (string) ($parcela['aluno_nome'] ?? ''),
            'descricao' => (string) ($parcela['descricao'] ?? ''),
            'valor' => $this->dinheiro((float) $parcela['valor_cobrado']),
            'data_vencimento' => $vencimento->format('d/m/Y'),
            'escola_nome' => $this->nomeDaEscola($configuracao),
            'link_portal' => rtrim($baseUrl, '/') !== '' ? rtrim($baseUrl, '/') . '/pais' : '',
            'dias_para_vencer' => (string) $diasParaVencer,
            'dias_atraso' => (string) $diasAtraso,
        ];
        if ($etapa['tipo'] === 'cobranca') {
            $encargos = $this->contratos->calcularEncargos(
                $parcela,
                (float) ($configuracao['multa_atraso'] ?? 2.0),
                (float) ($configuracao['juros_mensal'] ?? 1.0),
                $hoje
            );
            $variaveis['multa'] = $this->dinheiro((float) ($encargos['multa'] ?? 0));
            $variaveis['juros'] = $this->dinheiro((float) ($encargos['juros'] ?? 0));
            $variaveis['valor_atualizado'] = $this->dinheiro((float) ($encargos['total'] ?? $parcela['valor_cobrado']));
        }
        if ($etapa['tipo'] === 'boleto') {
            $variaveis['linha_digitavel'] = $this->linhaDigitavel($parcela);
        }
        return $variaveis;
    }

    /** Linha digitável do título CNAB da parcela; sem CNAB, o código de boleto guardado na própria parcela. */
    private function linhaDigitavel(array $parcela): string
    {
        if ($this->db->tableExists('cnab_titulos')) {
            $titulo = $this->db->fetch(
                "SELECT linha_digitavel FROM cnab_titulos
                 WHERE origem_tipo = 'parcela' AND origem_id = :id
                   AND status_bancario NOT IN ('cancelado', 'baixado', 'rejeitado')
                   AND linha_digitavel IS NOT NULL AND linha_digitavel <> ''
                 ORDER BY id DESC LIMIT 1",
                ['id' => (int) $parcela['id']]
            );
            if (is_array($titulo) && trim((string) $titulo['linha_digitavel']) !== '') {
                return trim((string) $titulo['linha_digitavel']);
            }
        }
        return trim((string) ($parcela['boleto_codigo'] ?? ''));
    }

    /** @param array<string,mixed> $configuracao */
    private function nomeDaEscola(array $configuracao): string
    {
        $nome = trim((string) ($configuracao['nome_escola_boleto'] ?? ''));
        if ($nome !== '') {
            return $nome;
        }
        // Direto na conexão da escola: o LayoutHelper guarda cache estático e em cron serviria a escola errada.
        try {
            $linha = $this->db->fetch(
                "SELECT config_value FROM config_layout WHERE config_key IN ('school_name', 'nome_escola')
                 ORDER BY FIELD(config_key, 'school_name', 'nome_escola') LIMIT 1"
            );
            $nome = trim((string) ($linha['config_value'] ?? ''));
        } catch (\Throwable $e) {
            $nome = '';
        }
        return $nome !== '' ? $nome : 'Escola';
    }

    private function dinheiro(float $valor): string
    {
        return number_format($valor, 2, ',', '.');
    }

    private function logPronto(): bool
    {
        if (!$this->db->tableExists('billing_message_log')) {
            return false;
        }
        $coluna = $this->db->fetch(
            "SELECT COUNT(*) AS total FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'billing_message_log' AND COLUMN_NAME = 'etapa_id'"
        );
        return (int) ($coluna['total'] ?? 0) > 0;
    }

    /** @return array{status:string,erro:?string} */
    public static function enviarEmail(string $destino, ?string $assunto, string $corpo): array
    {
        $servico = new \App\Infra\Services\EmailService();
        if (!$servico->isConfigured()) {
            return ['status' => 'falha', 'erro' => 'Servidor de e-mail não configurado.'];
        }
        $servico->comContexto('financeiro', 'regua_cobranca', 'transacional', 'financeiro')->send($destino, (string) $assunto, $corpo, true);
        return ['status' => 'enviado', 'erro' => null];
    }
}
