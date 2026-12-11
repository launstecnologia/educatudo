<?php

namespace App\Dominio\Escola\Services;

use App\Core\Database;

/**
 * Padrões acadêmicos da escola (Item 7). Valem quando a turma não tem configuração própria.
 * Cada chave tem o padrão Educa; a escola muda em Turmas › Lista de chamada › Padrão da escola.
 */
class ConfigAcademicaEscola
{
    /** Ordem da lista de chamada quando a turma não escolheu a sua. */
    public const LISTA_CRITERIO = 'lista.criterio_ordem';
    /** Sem "Data limite" na turma: vale o início do ano letivo (decisão 14). */
    public const LISTA_DATA_LIMITE = 'lista.data_limite';
    /** Quem saiu continua na lista, com sigla e data (decisões 12 e 14). */
    public const LISTA_MOSTRAR_QUEM_SAIU = 'lista.mostrar_quem_saiu';
    /** Aulas de antes da entrada sem dado da origem: "fora" da conta ou "presenca" (decisão 15). */
    public const FREQ_ANTES_DA_ENTRADA = 'frequencia.antes_da_entrada';

    public const DATA_LIMITE_INICIO_DO_ANO = 'inicio_do_ano';
    public const ANTES_DA_ENTRADA_FORA = 'fora';
    public const ANTES_DA_ENTRADA_PRESENCA = 'presenca';

    public const PADROES = [
        self::LISTA_CRITERIO => 'alfabetica',
        self::LISTA_DATA_LIMITE => self::DATA_LIMITE_INICIO_DO_ANO,
        self::LISTA_MOSTRAR_QUEM_SAIU => '1',
        self::FREQ_ANTES_DA_ENTRADA => self::ANTES_DA_ENTRADA_FORA,
    ];

    private ?Database $db;
    /** @var array<string,string>|null */
    private ?array $valores = null;

    public function __construct(?Database $db = null)
    {
        $this->db = $db;
    }

    private function db(): Database
    {
        return $this->db ??= Database::getInstance();
    }

    public function get(string $chave): string
    {
        if ($this->valores === null) {
            $this->valores = [];
            try {
                if ($this->db()->tableExists('escola_config_academica')) {
                    foreach ($this->db()->fetchAll('SELECT chave, valor FROM escola_config_academica') ?: [] as $r) {
                        $this->valores[(string) $r['chave']] = (string) ($r['valor'] ?? '');
                    }
                }
            } catch (\Throwable $e) {
                error_log('[config-academica] ' . $e->getMessage());
            }
        }
        $v = $this->valores[$chave] ?? '';

        return $v !== '' ? $v : (string) (self::PADROES[$chave] ?? '');
    }

    public function set(string $chave, string $valor): void
    {
        if (!array_key_exists($chave, self::PADROES)) {
            throw new \InvalidArgumentException('Configuração desconhecida: ' . $chave);
        }
        $this->db()->query('DELETE FROM escola_config_academica WHERE chave = :c', ['c' => $chave]);
        $this->db()->query('INSERT INTO escola_config_academica (chave, valor) VALUES (:c, :v)', ['c' => $chave, 'v' => $valor]);
        $this->valores = null;
    }

    public function mostrarQuemSaiu(): bool
    {
        return $this->get(self::LISTA_MOSTRAR_QUEM_SAIU) !== '0';
    }

    public function antesDaEntradaContaComoPresenca(): bool
    {
        return $this->get(self::FREQ_ANTES_DA_ENTRADA) === self::ANTES_DA_ENTRADA_PRESENCA;
    }
}
