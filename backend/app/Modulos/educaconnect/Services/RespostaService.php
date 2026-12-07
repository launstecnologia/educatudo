<?php

namespace App\Modulos\EducaConnect\Services;

use PDO;
use App\Core\AdminPermissionMatrix;
use App\Core\Database;

final class RespostaService
{
    public const CONFIG_PREFIXO_ATENDENTE = 'educaconnect_prefixo_atendente';

    /** @param array<string,mixed> $config */
    public function __construct(private PDO $tenant, private array $config = [])
    {
    }

    public static function prefixoAtendenteAtivo(PDO $pdo): bool
    {
        $consulta = $pdo->prepare('SELECT config_value FROM config_layout WHERE config_key=:chave LIMIT 1');
        $consulta->execute(['chave' => self::CONFIG_PREFIXO_ATENDENTE]);
        return (string) $consulta->fetchColumn() === '1';
    }

    public static function salvarPrefixoAtendente(PDO $pdo, bool $ativo): void
    {
        $pdo->prepare(
            'INSERT INTO config_layout (config_key, config_value) VALUES (:chave, :valor)
             ON DUPLICATE KEY UPDATE config_value=VALUES(config_value)'
        )->execute([
            'chave' => self::CONFIG_PREFIXO_ATENDENTE,
            'valor' => $ativo ? '1' : '0',
        ]);
    }

    /** Primeiro nome do atendente para assinatura no WhatsApp. */
    public function nomeAtendente(int $usuarioId): string
    {
        if ($usuarioId < 1) {
            return '';
        }
        $consulta = $this->tenant->prepare('SELECT nome FROM usuarios WHERE id=? AND ativo=1 LIMIT 1');
        $consulta->execute([$usuarioId]);
        $nome = trim((string) $consulta->fetchColumn());
        if ($nome === '') {
            return '';
        }
        $partes = preg_split('/\s+/u', $nome) ?: [];
        $primeiro = trim((string) ($partes[0] ?? ''));
        if ($primeiro === '' || mb_strlen($primeiro) > 40) {
            return '';
        }
        return $primeiro;
    }

    /** Texto enviado ao WhatsApp (com prefixo *Nome:* se a opção estiver ativa). */
    public function textoParaEnvio(array $conteudo): string
    {
        $corpo = (string) ($conteudo['body'] ?? '');
        if ($corpo === '' || !self::prefixoAtendenteAtivo($this->tenant)) {
            return $corpo;
        }
        $nome = trim((string) ($conteudo['autor_nome'] ?? ''));
        if ($nome === '') {
            $nome = $this->nomeAtendente((int) ($conteudo['autor'] ?? 0));
        }
        if ($nome === '') {
            return $corpo;
        }
        $prefixo = '*' . $nome . ':*';
        if (str_starts_with($corpo, $prefixo)) {
            return $corpo;
        }
        return $prefixo . "\n" . $corpo;
    }

    public function assumir(int $conversa, int $usuario): bool
    {
        $comando = $this->tenant->prepare("UPDATE ec_conversas c JOIN ec_equipe e ON e.departamento_id=c.departamento_id SET c.atendente_id=?,c.estado='atribuida',c.versao=c.versao+1 WHERE c.id=? AND e.usuario_id=? AND c.atendente_id IS NULL AND c.estado='aguardando'");
        $comando->execute([$usuario, $conversa, $usuario]);
        return $comando->rowCount() === 1;
    }

    public function concluir(int $id, int $usuario, int $versao): bool
    {
        $comando = $this->tenant->prepare("UPDATE ec_conversas c JOIN ec_equipe e ON e.departamento_id=c.departamento_id
            SET c.estado='resolvida',c.atendente_id=NULL,c.versao=c.versao+1
            WHERE c.id=? AND c.versao=? AND e.usuario_id=? AND c.atendente_id=? AND c.estado='atribuida'
            AND NOT EXISTS (SELECT 1 FROM ec_mensagens m WHERE m.conversa_id=c.id AND m.estado IN ('queued','sending'))");
        $comando->execute([$id, $versao, $usuario, $usuario]);
        return $comando->rowCount() === 1;
    }

    public function transferir(int $id, int $usuario, int $destino, int $versao, string $motivo): bool
    {
        if ($destino < 1 || $motivo === '' || mb_strlen($motivo) > 255) {
            return false;
        }
        $this->tenant->beginTransaction();
        try {
            $busca = $this->tenant->prepare('SELECT c.departamento_id FROM ec_conversas c
                JOIN ec_equipe e ON e.departamento_id=c.departamento_id AND e.usuario_id=?
                JOIN ec_departamentos d ON d.id=? AND d.id<>c.departamento_id
                WHERE c.id=? AND c.versao=? FOR UPDATE');
            $busca->execute([$usuario, $destino, $id, $versao]);
            $origem = $busca->fetchColumn();
            if (!$origem) {
                $this->tenant->rollBack();
                return false;
            }
            $this->tenant->prepare("UPDATE ec_conversas SET departamento_id=?,atendente_id=NULL,estado='aguardando',versao=versao+1 WHERE id=?")->execute([$destino, $id]);
            $this->tenant->prepare('INSERT INTO ec_transferencias (conversa_id,origem_id,destino_id,usuario_id,motivo,versao,criada_em) VALUES (?,?,?,?,?,?,UTC_TIMESTAMP())')->execute([$id,$origem,$destino,$usuario,$motivo,$versao+1]);
            $this->tenant->commit();
            return true;
        } catch (\Throwable $erro) {
            $this->tenant->rollBack();
            throw $erro;
        }
    }

    /**
     * Abre conversa no canal WhatsApp Web (qr:) e enfileira a primeira mensagem.
     * @return int|null id da conversa
     */
    public function iniciarSaidaQr(string $numeroMeta, string $telefone, int $usuario, string $texto, string $chave): ?int
    {
        if (!str_starts_with($numeroMeta, 'qr:')) {
            return null;
        }
        $telefone = self::normalizarTelefoneBrasil($telefone);
        if (!preg_match('/^55\d{10,11}$/', $telefone)) {
            return null;
        }
        $texto = trim($texto);
        if ($usuario < 1 || mb_strlen($texto) > 4096) {
            return null;
        }
        if ($texto !== '' && !preg_match('/^[a-f0-9]{32}$/D', $chave)) {
            return null;
        }

        $this->tenant->beginTransaction();
        try {
            $equipe = $this->tenant->prepare(
                'SELECT departamento_id FROM ec_equipe WHERE usuario_id=? ORDER BY departamento_id ASC LIMIT 1'
            );
            $equipe->execute([$usuario]);
            $departamento = (int) $equipe->fetchColumn();
            if ($departamento < 1) {
                $this->tenant->rollBack();
                return null;
            }

            $agora = gmdate('Y-m-d H:i:s');
            $this->tenant->prepare(
                'INSERT INTO ec_conversas (numero_meta,contato,ultima_entrada,departamento_id,atendente_id,estado,versao)
                 VALUES (?,?,?,?,?,\'atribuida\',1)
                 ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id), departamento_id=VALUES(departamento_id),
                   atendente_id=VALUES(atendente_id), estado=\'atribuida\', versao=versao+1,
                   ultima_entrada=GREATEST(COALESCE(ultima_entrada,VALUES(ultima_entrada)),VALUES(ultima_entrada))'
            )->execute([$numeroMeta, $telefone, $agora, $departamento, $usuario]);
            $conversaId = (int) $this->tenant->lastInsertId();
            if ($conversaId < 1) {
                $this->tenant->rollBack();
                return null;
            }

            $msgs = new MensagemService($this->tenant);
            if ($texto !== '') {
                $dados = [
                    'body' => $texto,
                    'autor' => $usuario,
                    'autor_nome' => $this->nomeAtendente($usuario),
                ];
                $this->tenant->prepare(
                    "INSERT INTO ec_mensagens (conversa_id,numero_meta,chave_cliente,direcao,tipo,conteudo,estado,criada_em)
                     VALUES (?,?,?,'saida','text',?,'queued',UTC_TIMESTAMP())
                     ON DUPLICATE KEY UPDATE id=ec_mensagens.id"
                )->execute([$conversaId, $numeroMeta, $chave, json_encode($dados, JSON_THROW_ON_ERROR)]);
                $msgs->atualizarPreview($conversaId, MensagemService::resumoDeMensagem('text', $dados, 'saida'), false);
            }
            $msgs->garantirProtocolo($conversaId);

            $this->tenant->commit();
            return $conversaId;
        } catch (\Throwable $erro) {
            if ($this->tenant->inTransaction()) {
                $this->tenant->rollBack();
            }
            throw $erro;
        }
    }

    /** DDD + número vira 55. Quem já digitou o DDI permanece como está. */
    public static function normalizarTelefoneBrasil(string $telefone): string
    {
        $digitos = preg_replace('/\D+/', '', $telefone) ?? '';
        if (preg_match('/^55\d{10,11}$/', $digitos)) {
            return $digitos;
        }
        if (preg_match('/^\d{10,11}$/', $digitos)) {
            return '55' . $digitos;
        }
        return $digitos;
    }

    public function enfileirar(int $id, int $usuario, string $texto, string $chave, ?array $anexo = null): bool
    {
        if (trim($texto) === '' || mb_strlen($texto) > 4096 || !preg_match('/^[a-f0-9]{32}$/D', $chave)) {
            return false;
        }
        // Canal qr (uazapi/WhatsApp Web) não exige janela de 24h da Cloud API.
        $comando = $this->tenant->prepare("INSERT INTO ec_mensagens (conversa_id,numero_meta,chave_cliente,direcao,tipo,conteudo,estado,criada_em)
            SELECT c.id,c.numero_meta,?,'saida',?,?,'queued',UTC_TIMESTAMP() FROM ec_conversas c
            JOIN ec_equipe e ON e.departamento_id=c.departamento_id AND e.usuario_id=c.atendente_id
            WHERE c.id=? AND c.atendente_id=?
              AND (c.numero_meta LIKE 'qr:%' OR c.ultima_entrada>UTC_TIMESTAMP()-INTERVAL 24 HOUR)
            ON DUPLICATE KEY UPDATE id=ec_mensagens.id");
        $dados = [
            'body' => $texto,
            'autor' => $usuario,
            'autor_nome' => $this->nomeAtendente($usuario),
        ] + ($anexo ?? []);
        $tipoMsg = $anexo['tipo'] ?? 'text';
        $comando->execute([$chave, $tipoMsg, json_encode($dados, JSON_THROW_ON_ERROR), $id, $usuario]);
        if ($comando->rowCount() > 0) {
            $msgs = new MensagemService($this->tenant);
            $msgs->atualizarPreview($id, MensagemService::resumoDeMensagem((string) $tipoMsg, $dados, 'saida'), false);
            $msgs->garantirProtocolo($id);
            return true;
        }
        $anterior = $this->tenant->prepare("SELECT conteudo FROM ec_mensagens WHERE conversa_id=? AND chave_cliente=?");
        $anterior->execute([$id, $chave]);
        $conteudo = json_decode((string) $anterior->fetchColumn(), true);
        return ($conteudo['autor'] ?? null) === $usuario && ($conteudo['body'] ?? null) === $texto;
    }

    public function enfileirarModelo(int $id, int $usuario, array $modelo, array $parametros, string $chave, string $conta): bool
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$chave) || count($parametros) !== $modelo['quantidade']) return false;
        foreach ($parametros as $valor) {
            if (!is_string($valor) || trim($valor) === '' || mb_strlen($valor)>1024) return false;
        }
        $pdo = $this->tenant;
        $pdo->beginTransaction();
        try {
            $consulta = $pdo->prepare('SELECT c.numero_meta,c.contato FROM ec_conversas c JOIN ec_equipe e ON e.departamento_id=c.departamento_id AND e.usuario_id=c.atendente_id WHERE c.id=? AND c.atendente_id=? FOR UPDATE');
            $consulta->execute([$id,$usuario]);
            $c = $consulta->fetch(PDO::FETCH_ASSOC);
            if (!$c || !ctype_digit($c['numero_meta'])) {
                $pdo->rollBack();
                return false;
            }
            $conteudo = ['autor'=>$usuario,'nome'=>$modelo['nome'],'idioma'=>$modelo['idioma'],'categoria'=>$modelo['categoria'],
                'parametros'=>$parametros,'conta'=>$conta,'body'=>$modelo['texto']];
            $anterior = $pdo->prepare('SELECT conteudo FROM ec_mensagens WHERE conversa_id=? AND chave_cliente=? FOR UPDATE');
            $anterior->execute([$id,$chave]);
            $existente = $anterior->fetchColumn();
            if ($existente !== false) {
                $pdo->rollBack();
                return json_decode($existente,true) == $conteudo;
            }
            $pdo->prepare("INSERT INTO ec_mensagens (conversa_id,numero_meta,chave_cliente,direcao,tipo,conteudo,estado,criada_em) VALUES (?,?,?,'saida','template',?,'queued',UTC_TIMESTAMP())")
                ->execute([$id,$c['numero_meta'],$chave,json_encode($conteudo,JSON_THROW_ON_ERROR)]);
            (new OrcamentoService($pdo))->reservar((int) $pdo->lastInsertId(),$c['contato'],$modelo['categoria']);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function despachar(string $numero, string $token, EnvioMetaInterface $meta): bool
    {
        $expirar = $this->tenant->prepare("UPDATE ec_mensagens SET estado='unknown' WHERE numero_meta=? AND estado='sending' AND tentativa_em<UTC_TIMESTAMP()-INTERVAL 5 MINUTE");
        $expirar->execute([$numero]);
        $this->tenant->beginTransaction();
        try {
            $selecao = $this->tenant->prepare("SELECT m.id,m.tipo,m.conteudo,c.contato,c.ultima_entrada,
                ((m.tipo='template' OR c.numero_meta LIKE 'qr:%' OR c.ultima_entrada>UTC_TIMESTAMP()-INTERVAL 24 HOUR)
                  AND e.usuario_id IS NOT NULL AND c.atendente_id=JSON_EXTRACT(m.conteudo,'$.autor')) AS permitido
                FROM ec_mensagens m JOIN ec_conversas c ON c.id=m.conversa_id
                LEFT JOIN ec_equipe e ON e.departamento_id=c.departamento_id AND e.usuario_id=c.atendente_id
                WHERE m.estado='queued' AND m.numero_meta=? ORDER BY m.id LIMIT 1 FOR UPDATE SKIP LOCKED");
            $selecao->execute([$numero]);
            $msg = $selecao->fetch(PDO::FETCH_ASSOC);
            if (!$msg) {
                $this->tenant->commit();
                return false;
            }
            $conteudo = json_decode($msg['conteudo'], true, 512, JSON_THROW_ON_ERROR);
            $ator = $this->tenant->prepare("SELECT id,perfil_admin FROM usuarios WHERE id=? AND ativo=1 AND tipo='admin_escola'");
            $ator->execute([$conteudo['autor']]);
            $usuario = $ator->fetch(PDO::FETCH_ASSOC);
            $permissoes = $usuario ? AdminPermissionMatrix::effectivePermissionsForUser(Database::createFromPdo($this->tenant), $usuario) : [];
            $msg['permitido'] = $msg['permitido'] && AdminPermissionMatrix::can($permissoes, 'educaconnect_enviar', 'alterar');
            $this->tenant->prepare('UPDATE ec_mensagens SET estado=?,tentativa_em=UTC_TIMESTAMP() WHERE id=?')->execute([$msg['permitido'] ? 'sending' : 'failed', $msg['id']]);
            $this->tenant->commit();
        } catch (\Throwable $erro) {
            $this->tenant->rollBack();
            throw $erro;
        }
        if ($msg['permitido']) {
            if ($msg['tipo'] === 'template') {
                $resultado = ['estado'=>'failed','id'=>null];
                if ($meta instanceof ModeloMetaInterface) {
                    try {
                        $modelos = $meta->modelos($conteudo['conta'],$token);
                    } catch (\RuntimeException $erro) {
                        // Nenhuma chamada de envio ocorreu; a reserva acompanha a mensagem.
                        $this->tenant->prepare("UPDATE ec_mensagens SET estado='queued' WHERE id=? AND estado='sending'")->execute([$msg['id']]);
                        throw $erro;
                    }
                    foreach ($modelos as $modelo) {
                        if ($modelo['nome'] === $conteudo['nome'] && $modelo['idioma'] === $conteudo['idioma']
                            && $modelo['categoria'] === $conteudo['categoria'] && $modelo['quantidade'] === count($conteudo['parametros'])) {
                            $resultado = $meta->enviarModelo($numero,$token,$msg['contato'],$conteudo,(string) $msg['id']);
                            break;
                        }
                    }
                }
            } elseif ($msg['tipo'] !== 'text') {
                if ($meta instanceof CanalQrTesteService) {
                    $resultado = $meta->enviarMidiaLocal($msg['contato'], $conteudo, $this->config);
                } elseif ($meta instanceof IntegracaoMetaService) {
                    $resultado = $meta->enviarMidia($numero, $token, $msg['contato'], $conteudo, (string) $msg['id']);
                } else {
                    $resultado = ['estado' => 'failed', 'id' => null];
                }
            } else {
                $resultado = $meta->enviarTexto(
                    $numero,
                    $token,
                    $msg['contato'],
                    $this->textoParaEnvio($conteudo),
                    (string) $msg['id']
                );
            }
            $this->tenant->prepare("UPDATE ec_mensagens SET estado=?, id_meta=? WHERE id=? AND estado='sending'")->execute([$resultado['estado'], $resultado['id'], $msg['id']]);
        }
        if ($msg['tipo'] === 'template' && (!$msg['permitido'] || $resultado['estado'] === 'failed')) {
            $this->tenant->prepare("UPDATE ec_reservas r JOIN ec_mensagens m ON m.id=r.mensagem_id SET r.estado='liberado' WHERE m.id=? AND m.estado='failed' AND r.estado='reservado'")->execute([$msg['id']]);
        }
        return true;
    }

    /** @return array<string,mixed>|null */
    public function editarTexto(int $mensagemId, int $usuario, string $texto, ?CanalQrTesteService $canal): ?array
    {
        $texto = trim($texto);
        if ($mensagemId < 1 || $usuario < 1 || $texto === '' || mb_strlen($texto) > 4096) {
            throw new \RuntimeException('Informe o novo texto.');
        }
        $this->tenant->beginTransaction();
        $consulta = $this->tenant->prepare(
            "SELECT m.id,m.tipo,m.direcao,m.estado,m.conteudo,m.id_meta,m.numero_meta,m.conversa_id,m.criada_em
             FROM ec_mensagens m
             JOIN ec_conversas c ON c.id=m.conversa_id
             JOIN ec_equipe e ON e.departamento_id=c.departamento_id AND e.usuario_id=c.atendente_id
             WHERE m.id=? AND c.atendente_id=?
             FOR UPDATE"
        );
        $consulta->execute([$mensagemId, $usuario]);
        $linha = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$linha || (string) $linha['direcao'] !== 'saida' || (string) $linha['tipo'] !== 'text') {
            $this->tenant->rollBack();
            return null;
        }
        $dados = json_decode((string) $linha['conteudo'], true);
        if (!is_array($dados)) {
            $dados = [];
        }
        $idMeta = trim((string) ($linha['id_meta'] ?? ''));
        $estado = (string) $linha['estado'];
        if (in_array($estado, ['failed', 'unknown'], true)) {
            $this->tenant->rollBack();
            throw new \RuntimeException('Esta mensagem não foi enviada, então não dá para editar no WhatsApp.');
        }
        if ($estado === 'sending' || ($estado === 'queued' && $idMeta !== '')) {
            $this->tenant->rollBack();
            throw new \RuntimeException('A mensagem ainda está sendo enviada. Espere um instante para editar.');
        }
        if ($estado === 'queued') {
            $dados['body'] = $texto;
            try {
                $this->gravarTextoEditado((int) $linha['id'], (int) $linha['conversa_id'], $dados, true);
                $this->tenant->commit();
            } catch (\Throwable $erro) {
                if ($this->tenant->inTransaction()) {
                    $this->tenant->rollBack();
                }
                if ($erro instanceof \PDOException) {
                    throw new \RuntimeException('Não foi possível editar esta mensagem.');
                }
                throw $erro;
            }
            $linha['conteudo'] = json_encode($dados, JSON_THROW_ON_ERROR);
            return MensagemService::serializar($linha);
        }
        if ($idMeta === '' || !str_starts_with((string) $linha['numero_meta'], 'qr:') || !$canal) {
            $this->tenant->rollBack();
            throw new \RuntimeException('Só é possível editar texto enviado pelo WhatsApp Web.');
        }
        $momento = strtotime(((string) $linha['criada_em']) . ' UTC');
        if ($momento === false || $momento < time() - 900) {
            $this->tenant->rollBack();
            throw new \RuntimeException('O WhatsApp só permite editar o texto por cerca de 15 minutos.');
        }
        $this->tenant->commit();
        try {
            $canal->editarMensagem($idMeta, $texto);
        } catch (\RuntimeException $erro) {
            throw new \RuntimeException('O WhatsApp não aceitou a edição. Só dá para alterar o texto por cerca de 15 minutos.');
        }
        $dados['body'] = $texto;
        $dados['editada'] = true;
        $this->gravarTextoEditado((int) $linha['id'], (int) $linha['conversa_id'], $dados, false);
        $linha['conteudo'] = json_encode($dados, JSON_THROW_ON_ERROR);
        return MensagemService::serializar($linha);
    }

    /** @param array<string,mixed> $dados */
    private function gravarTextoEditado(int $mensagemId, int $conversaId, array $dados, bool $soNaFila): void
    {
        $sql = "UPDATE ec_mensagens SET conteudo=? WHERE id=? AND direcao='saida' AND tipo='text'";
        if ($soNaFila) {
            $sql .= " AND estado='queued' AND (id_meta IS NULL OR id_meta='')";
        }
        $comando = $this->tenant->prepare($sql);
        $comando->execute([json_encode($dados, JSON_THROW_ON_ERROR), $mensagemId]);
        if ($soNaFila) {
            $confere = $this->tenant->prepare('SELECT estado,id_meta,conteudo FROM ec_mensagens WHERE id=?');
            $confere->execute([$mensagemId]);
            $atual = $confere->fetch(PDO::FETCH_ASSOC) ?: [];
            $corpo = json_decode((string) ($atual['conteudo'] ?? ''), true);
            $gravou = is_array($corpo) && (string) ($corpo['body'] ?? '') === (string) ($dados['body'] ?? '');
            if ((string) ($atual['estado'] ?? '') !== 'queued' || trim((string) ($atual['id_meta'] ?? '')) !== '' || !$gravou) {
                throw new \RuntimeException('A mensagem ainda está sendo enviada. Espere um instante para editar.');
            }
        }
        $ultima = $this->tenant->prepare('SELECT COALESCE(MAX(id),0) FROM ec_mensagens WHERE conversa_id=?');
        $ultima->execute([$conversaId]);
        if ((int) $ultima->fetchColumn() === $mensagemId) {
            (new MensagemService($this->tenant))->atualizarPreview(
                $conversaId,
                MensagemService::resumoDeMensagem('text', $dados, 'saida'),
                false
            );
        }
    }
}
