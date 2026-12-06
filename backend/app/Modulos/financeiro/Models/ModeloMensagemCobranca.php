<?php

namespace App\Modulos\Financeiro\Models;

use App\Core\Database;
use App\Modulos\Financeiro\Services\MensagemCobrancaService;

/**
 * Modelos de mensagem da régua (tabela financeiro_modelos_mensagem).
 * Sem linha salva, vale o texto padrão de MensagemCobrancaService::padrao().
 */
class ModeloMensagemCobranca
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function schemaPronto(): bool
    {
        return $this->db->tableExists('financeiro_modelos_mensagem');
    }

    /**
     * Todos os modelos, tipo por canal, já com o padrão onde a escola ainda não salvou.
     *
     * @return array<string,array<string,array{assunto:?string,corpo:string,ativo:bool,personalizado:bool}>>
     */
    public function todos(): array
    {
        $salvos = [];
        if ($this->schemaPronto()) {
            foreach ($this->db->fetchAll('SELECT tipo, canal, assunto, corpo, ativo FROM financeiro_modelos_mensagem') ?: [] as $linha) {
                $salvos[(string) $linha['tipo']][(string) $linha['canal']] = $linha;
            }
        }
        $modelos = [];
        foreach (MensagemCobrancaService::TIPOS as $tipo) {
            foreach (MensagemCobrancaService::CANAIS as $canal) {
                $modelos[$tipo][$canal] = $this->montar($tipo, $canal, $salvos[$tipo][$canal] ?? null);
            }
        }
        return $modelos;
    }

    /** @return array{assunto:?string,corpo:string,ativo:bool,personalizado:bool} */
    public function obter(string $tipo, string $canal): array
    {
        $linha = null;
        if ($this->schemaPronto()) {
            $linha = $this->db->fetch(
                'SELECT tipo, canal, assunto, corpo, ativo FROM financeiro_modelos_mensagem WHERE tipo = :tipo AND canal = :canal LIMIT 1',
                ['tipo' => $tipo, 'canal' => $canal]
            ) ?: null;
        }
        return $this->montar($tipo, $canal, $linha);
    }

    public function salvar(string $tipo, string $canal, ?string $assunto, string $corpo, bool $ativo): void
    {
        $this->db->query(
            'INSERT INTO financeiro_modelos_mensagem (tipo, canal, assunto, corpo, ativo)
             VALUES (:tipo, :canal, :assunto, :corpo, :ativo)
             ON DUPLICATE KEY UPDATE assunto = VALUES(assunto), corpo = VALUES(corpo), ativo = VALUES(ativo)',
            [
                'tipo' => $tipo,
                'canal' => $canal,
                'assunto' => $assunto,
                'corpo' => $corpo,
                'ativo' => $ativo ? 1 : 0,
            ]
        );
    }

    /** Apaga o texto salvo; a escola volta a usar o padrão. */
    public function restaurarPadrao(string $tipo, string $canal): void
    {
        $this->db->delete(
            'DELETE FROM financeiro_modelos_mensagem WHERE tipo = :tipo AND canal = :canal',
            ['tipo' => $tipo, 'canal' => $canal]
        );
    }

    /**
     * @param array<string,mixed>|null $linha
     * @return array{assunto:?string,corpo:string,ativo:bool,personalizado:bool}
     */
    private function montar(string $tipo, string $canal, ?array $linha): array
    {
        if ($linha === null) {
            $padrao = MensagemCobrancaService::padrao($tipo, $canal);
            return ['assunto' => $padrao['assunto'], 'corpo' => $padrao['corpo'], 'ativo' => true, 'personalizado' => false];
        }
        return [
            'assunto' => $linha['assunto'] !== null ? (string) $linha['assunto'] : null,
            'corpo' => (string) $linha['corpo'],
            'ativo' => (int) $linha['ativo'] === 1,
            'personalizado' => true,
        ];
    }
}
