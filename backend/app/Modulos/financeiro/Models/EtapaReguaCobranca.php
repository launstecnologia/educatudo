<?php

namespace App\Modulos\Financeiro\Models;

use App\Core\Database;

/**
 * Etapas da régua de cobrança (tabela financeiro_regua_etapas).
 * O id da etapa é estável: o log de mensagens usa o id para não enviar a mesma etapa duas vezes.
 */
class EtapaReguaCobranca
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function schemaPronto(): bool
    {
        return $this->db->tableExists('financeiro_regua_etapas');
    }

    /**
     * @return list<array{id:int,tipo:string,dias:int,usa_whatsapp:bool,usa_sms:bool,usa_email:bool,ativo:bool}>
     */
    public function listar(bool $apenasAtivas = false): array
    {
        if (!$this->schemaPronto()) {
            return [];
        }
        $sql = 'SELECT id, tipo, dias, usa_whatsapp, usa_sms, usa_email, ativo FROM financeiro_regua_etapas'
            . ($apenasAtivas ? ' WHERE ativo = 1' : '')
            . " ORDER BY FIELD(tipo, 'lembrete', 'boleto', 'cobranca'), dias, id";
        $etapas = [];
        foreach ($this->db->fetchAll($sql) ?: [] as $linha) {
            $etapas[] = [
                'id' => (int) $linha['id'],
                'tipo' => (string) $linha['tipo'],
                'dias' => (int) $linha['dias'],
                'usa_whatsapp' => (int) $linha['usa_whatsapp'] === 1,
                'usa_sms' => (int) $linha['usa_sms'] === 1,
                'usa_email' => (int) $linha['usa_email'] === 1,
                'ativo' => (int) $linha['ativo'] === 1,
            ];
        }
        return $etapas;
    }

    /**
     * Grava a lista inteira numa transação: atualiza quem tem id, cria quem não tem e
     * apaga as etapas que saíram da lista. Os dados já chegam validados pelo serviço.
     *
     * @param list<array{id:int,tipo:string,dias:int,usa_whatsapp:bool,usa_sms:bool,usa_email:bool,ativo:bool}> $etapas
     */
    public function substituir(array $etapas): void
    {
        $tiposSalvos = [];
        foreach ($this->db->fetchAll('SELECT id, tipo FROM financeiro_regua_etapas') ?: [] as $linha) {
            $tiposSalvos[(int) $linha['id']] = (string) $linha['tipo'];
        }
        // Id que não existe (ou que é de outro tipo) vira etapa nova: o controle de duplicidade é por etapa.
        foreach ($etapas as $i => $etapa) {
            if ((int) $etapa['id'] > 0 && ($tiposSalvos[(int) $etapa['id']] ?? null) !== $etapa['tipo']) {
                $etapas[$i]['id'] = 0;
            }
        }
        $this->db->beginTransaction();
        try {
            $existentes = array_values(array_filter(array_map(static fn (array $e): int => (int) $e['id'], $etapas), static fn (int $id): bool => $id > 0));
            $this->apagarForaDe($existentes);
            $this->afastarDias($existentes);
            foreach ($etapas as $etapa) {
                $parametros = [
                    'tipo' => $etapa['tipo'],
                    'dias' => $etapa['dias'],
                    'whatsapp' => $etapa['usa_whatsapp'] ? 1 : 0,
                    'sms' => $etapa['usa_sms'] ? 1 : 0,
                    'email' => $etapa['usa_email'] ? 1 : 0,
                    'ativo' => $etapa['ativo'] ? 1 : 0,
                ];
                if ($etapa['id'] > 0) {
                    $this->db->update(
                        'UPDATE financeiro_regua_etapas
                         SET tipo = :tipo, dias = :dias, usa_whatsapp = :whatsapp, usa_sms = :sms, usa_email = :email, ativo = :ativo
                         WHERE id = :id',
                        $parametros + ['id' => $etapa['id']]
                    );
                } else {
                    $this->db->insert(
                        'INSERT INTO financeiro_regua_etapas (tipo, dias, usa_whatsapp, usa_sms, usa_email, ativo)
                         VALUES (:tipo, :dias, :whatsapp, :sms, :email, :ativo)',
                        $parametros
                    );
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    /**
     * Tira temporariamente os dias das etapas que serão atualizadas, para a troca de valores entre
     * duas linhas (3 vira 5 e 5 vira 7) não bater na chave única (tipo, dias) no meio do processo.
     *
     * @param list<int> $ids
     */
    private function afastarDias(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $nomes = [];
        $parametros = [];
        foreach ($ids as $i => $id) {
            $nomes[] = ':id' . $i;
            $parametros['id' . $i] = $id;
        }
        $this->db->update('UPDATE financeiro_regua_etapas SET dias = dias + 1000 WHERE id IN (' . implode(', ', $nomes) . ')', $parametros);
    }

    /** @param list<int> $manter */
    private function apagarForaDe(array $manter): void
    {
        $manter = array_values(array_filter(array_map('intval', $manter), static fn (int $id): bool => $id > 0));
        if ($manter === []) {
            $this->db->delete('DELETE FROM financeiro_regua_etapas');
            return;
        }
        $nomes = [];
        $parametros = [];
        foreach ($manter as $i => $id) {
            $nomes[] = ':id' . $i;
            $parametros['id' . $i] = $id;
        }
        $this->db->delete('DELETE FROM financeiro_regua_etapas WHERE id NOT IN (' . implode(', ', $nomes) . ')', $parametros);
    }
}
