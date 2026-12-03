<?php
/**
 * Dados de demonstração do EducaShop no Colégio Educa (somente banco local).
 *
 * Popula catálogo, estoque, carrinho aberto e pedidos PIX (pendente + pago).
 * MVP: comprador = aluno (finance_charges.aluno_id). Pedidos de Alice servem
 * também para o responsável vinculado testar o financeiro do filho.
 *
 * Uso (container PHP): php scripts/seed_educashop_educa.php
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$basePath = dirname(__DIR__);
define('BASE_PATH', $basePath);
define('ENV_FILE_PATH', $basePath . '/.env');

require_once $basePath . '/config/app.php';

const TENANT_DB = 'educatudo_educa';
const SKU_PREFIX = 'EDU-SHOP-DEMO-';

function println(string $msg): void
{
    echo $msg . PHP_EOL;
}

function fail(string $msg): void
{
    fwrite(STDERR, $msg . PHP_EOL);
    exit(1);
}

$host = (string) env('DB_HOST', 'mysql');
$port = (int) env('DB_PORT', 3306);
$dbUser = (string) env('DB_USER', 'root');
$dbPass = (string) env('DB_PASS', 'root');
if (!in_array($host, ['mysql', 'localhost', '127.0.0.1', '::1'], true)) {
    fail("Abortado: DB_HOST={$host} não parece local.");
}

$pdo = new PDO(
    'mysql:host=' . $host . ';port=' . $port . ';dbname=' . TENANT_DB . ';charset=utf8mb4',
    $dbUser,
    $dbPass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');

$check = $pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'educashop_produtos'"
)->fetchColumn();
if ((int) $check === 0) {
    fail('Tabelas educashop_* ausentes. Rode a migration 2026_12_02_educashop_mvp primeiro.');
}

$ja = $pdo->prepare('SELECT id FROM educashop_produtos WHERE sku = :sku LIMIT 1');
$ja->execute(['sku' => SKU_PREFIX . 'CAMISETA']);
if ($ja->fetch()) {
    println('EducaShop de demonstração já existe em ' . TENANT_DB . '.');
    exit(0);
}

$alunos = $pdo->query(
    'SELECT id, nome FROM alunos WHERE ativo = 1 ORDER BY id ASC LIMIT 5'
)->fetchAll();
if (count($alunos) < 3) {
    fail('Poucos alunos ativos para vincular pedidos de teste.');
}

$adminId = (int) ($pdo->query(
    "SELECT id FROM usuarios WHERE tipo = 'admin_escola' AND ativo = 1 ORDER BY id ASC LIMIT 1"
)->fetchColumn() ?: 0);

$pdo->beginTransaction();
try {
    $pdo->prepare(
        'INSERT INTO educashop_config (id, nome_loja, ativa, pedido_minimo_centavos, prazo_reserva_minutos)
         VALUES (1, :nome, 1, 0, 45)
         ON DUPLICATE KEY UPDATE
            nome_loja = VALUES(nome_loja),
            ativa = 1,
            pedido_minimo_centavos = 0,
            prazo_reserva_minutos = 45,
            updated_at = NOW()'
    )->execute(['nome' => 'EducaShop Colégio Educa']);

    $produtosDef = [
        [
            'sku' => SKU_PREFIX . 'CAMISETA',
            'nome' => 'Camiseta uniforme — tamanho M',
            'slug' => 'camiseta-uniforme-m-demo',
            'tipo' => 'fisico',
            'descricao_curta' => 'Malha 100% algodão com logo da escola.',
            'descricao' => 'Camiseta oficial do uniforme. Retirada na secretaria após confirmação do PIX.',
            'preco_centavos' => 8990,
            'controla_estoque' => 1,
            'estoque_fisico' => 50,
            'estoque_minimo' => 5,
            'destaque' => 1,
            'entrega_tipo' => 'retirada',
        ],
        [
            'sku' => SKU_PREFIX . 'KIT-MAT',
            'nome' => 'Kit material didático 1º ano',
            'slug' => 'kit-material-1o-ano-demo',
            'tipo' => 'fisico',
            'descricao_curta' => 'Livros e cadernos do pacote anual.',
            'descricao' => 'Kit completo do 1º ano. Estoque limitado. Pagamento via PIX.',
            'preco_centavos' => 24900,
            'controla_estoque' => 1,
            'estoque_fisico' => 30,
            'estoque_minimo' => 3,
            'destaque' => 1,
            'entrega_tipo' => 'retirada',
        ],
        [
            'sku' => SKU_PREFIX . 'AGENDA',
            'nome' => 'Agenda escolar 2026',
            'slug' => 'agenda-escolar-2026-demo',
            'tipo' => 'fisico',
            'descricao_curta' => 'Agenda com calendário letivo impresso.',
            'descricao' => 'Capa dura, 1 página por dia útil. Retirada na portaria.',
            'preco_centavos' => 3990,
            'controla_estoque' => 1,
            'estoque_fisico' => 100,
            'estoque_minimo' => 10,
            'destaque' => 0,
            'entrega_tipo' => 'retirada',
        ],
        [
            'sku' => SKU_PREFIX . 'EBOOK',
            'nome' => 'E-book: orientação aos responsáveis',
            'slug' => 'ebook-orientacao-responsaveis-demo',
            'tipo' => 'digital',
            'descricao_curta' => 'Guia PDF com rotina e comunicação escola–família.',
            'descricao' => 'Entrega digital após o pagamento PIX. Ideal para pais e alunos.',
            'preco_centavos' => 1990,
            'controla_estoque' => 0,
            'estoque_fisico' => 0,
            'estoque_minimo' => 0,
            'destaque' => 1,
            'entrega_tipo' => 'digital',
        ],
        [
            'sku' => SKU_PREFIX . 'REFORCO',
            'nome' => 'Aula de reforço avulsa (1h)',
            'slug' => 'aula-reforco-avulsa-demo',
            'tipo' => 'servico',
            'descricao_curta' => 'Agendamento com o professor após pagamento.',
            'descricao' => 'Serviço avulso. Confirmação automática quando o PIX for quitado.',
            'preco_centavos' => 8000,
            'controla_estoque' => 0,
            'estoque_fisico' => 0,
            'estoque_minimo' => 0,
            'destaque' => 0,
            'entrega_tipo' => 'servico',
        ],
    ];

    $insProd = $pdo->prepare(
        'INSERT INTO educashop_produtos
            (nome, slug, tipo, descricao_curta, descricao, sku, preco_centavos,
             controla_estoque, estoque_fisico, estoque_reservado, estoque_minimo,
             status, destaque, entrega_tipo)
         VALUES
            (:nome, :slug, :tipo, :descricao_curta, :descricao, :sku, :preco_centavos,
             :controla_estoque, :estoque_fisico, 0, :estoque_minimo,
             \'ativo\', :destaque, :entrega_tipo)'
    );
    $insMov = $pdo->prepare(
        'INSERT INTO educashop_estoque_movimentos
            (produto_id, tipo, quantidade, saldo_fisico_apos, saldo_reservado_apos, motivo, usuario_tipo, usuario_id)
         VALUES (?, \'entrada\', ?, ?, 0, ?, \'admin\', ?)'
    );

    $produtoIds = [];
    foreach ($produtosDef as $p) {
        $insProd->execute([
            'nome' => $p['nome'],
            'slug' => $p['slug'],
            'tipo' => $p['tipo'],
            'descricao_curta' => $p['descricao_curta'],
            'descricao' => $p['descricao'],
            'sku' => $p['sku'],
            'preco_centavos' => $p['preco_centavos'],
            'controla_estoque' => $p['controla_estoque'],
            'estoque_fisico' => $p['estoque_fisico'],
            'estoque_minimo' => $p['estoque_minimo'],
            'destaque' => $p['destaque'],
            'entrega_tipo' => $p['entrega_tipo'],
        ]);
        $pid = (int) $pdo->lastInsertId();
        $produtoIds[$p['sku']] = $pid;
        if ((int) $p['controla_estoque'] === 1 && (int) $p['estoque_fisico'] > 0) {
            $insMov->execute([
                $pid,
                (int) $p['estoque_fisico'],
                (int) $p['estoque_fisico'],
                'Entrada inicial seed EducaShop',
                $adminId > 0 ? $adminId : null,
            ]);
        }
    }

    $camiseta = $produtoIds[SKU_PREFIX . 'CAMISETA'];
    $kit = $produtoIds[SKU_PREFIX . 'KIT-MAT'];
    $agenda = $produtoIds[SKU_PREFIX . 'AGENDA'];
    $ebook = $produtoIds[SKU_PREFIX . 'EBOOK'];

    $alice = (int) $alunos[0]['id'];
    $benicio = (int) $alunos[1]['id'];
    $cecilia = (int) $alunos[2]['id'];
    $davi = (int) $alunos[3]['id'];

    // Carrinho aberto (aluno) — pronto para checkout na vitrine
    $pdo->prepare(
        "INSERT INTO educashop_carrinhos (comprador_tipo, comprador_id, status)
         VALUES ('aluno', ?, 'aberto')"
    )->execute([$davi]);
    $carrinhoId = (int) $pdo->lastInsertId();
    $insItemCarrinho = $pdo->prepare(
        'INSERT INTO educashop_carrinho_itens (carrinho_id, produto_id, quantidade) VALUES (?, ?, ?)'
    );
    $insItemCarrinho->execute([$carrinhoId, $agenda, 1]);
    $insItemCarrinho->execute([$carrinhoId, $ebook, 1]);

    $criarPedido = function (
        int $alunoId,
        string $numero,
        string $statusFin,
        string $statusAtend,
        string $statusCom,
        array $itens,
        string $obs,
        bool $comPixPendente,
        ?string $asaasId,
        ?string $pagoEm
    ) use ($pdo, $adminId): int {
        $subtotal = 0;
        foreach ($itens as $it) {
            $subtotal += (int) $it['qtd'] * (int) $it['preco'];
        }
        $valorReais = round($subtotal / 100, 2);

        $stCharge = $pdo->prepare(
            "INSERT INTO finance_charges
                (aluno_id, categoria, descricao, valor, data_vencimento, status,
                 data_pagamento, valor_pago, forma_pagamento, observacoes, criado_por)
             VALUES
                (?, 'educashop', ?, ?, DATE_ADD(CURDATE(), INTERVAL 5 DAY), ?,
                 ?, ?, ?, ?, ?)"
        );
        $stCharge->execute([
            $alunoId,
            'EducaShop pedido ' . $numero,
            $valorReais,
            $statusFin === 'pago' ? 'pago' : 'pendente',
            $statusFin === 'pago' ? date('Y-m-d') : null,
            $statusFin === 'pago' ? $valorReais : null,
            $statusFin === 'pago' ? 'pix' : null,
            $obs,
            $adminId > 0 ? $adminId : $alunoId,
        ]);
        $chargeId = (int) $pdo->lastInsertId();

        $reservaExpira = $statusFin === 'pendente'
            ? (new DateTimeImmutable('now'))->modify('+2 hours')->format('Y-m-d H:i:s')
            : null;

        $pdo->prepare(
            "INSERT INTO educashop_pedidos
                (numero, comprador_tipo, comprador_id, status_comercial, status_financeiro, status_atendimento,
                 subtotal_centavos, total_centavos, finance_charge_id, asaas_payment_id, billing_type,
                 reserva_expira_em, pago_em, observacoes)
             VALUES
                (?, 'aluno', ?, ?, ?, ?, ?, ?, ?, ?, 'PIX', ?, ?, ?)"
        )->execute([
            $numero,
            $alunoId,
            $statusCom,
            $statusFin,
            $statusAtend,
            $subtotal,
            $subtotal,
            $chargeId,
            $asaasId,
            $reservaExpira,
            $pagoEm,
            $obs,
        ]);
        $pedidoId = (int) $pdo->lastInsertId();

        $insItem = $pdo->prepare(
            'INSERT INTO educashop_pedido_itens
                (pedido_id, produto_id, nome_snapshot, sku_snapshot, tipo_snapshot,
                 quantidade, preco_unitario_centavos, total_centavos)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($itens as $it) {
            $qtd = (int) $it['qtd'];
            $preco = (int) $it['preco'];
            $insItem->execute([
                $pedidoId,
                (int) $it['produto_id'],
                (string) $it['nome'],
                (string) $it['sku'],
                (string) $it['tipo'],
                $qtd,
                $preco,
                $qtd * $preco,
            ]);

            if (!empty($it['controla'])) {
                $st = $pdo->prepare('SELECT estoque_fisico, estoque_reservado FROM educashop_produtos WHERE id = ? FOR UPDATE');
                $st->execute([(int) $it['produto_id']]);
                $row = $st->fetch();
                $fisico = (int) ($row['estoque_fisico'] ?? 0);
                $reservado = (int) ($row['estoque_reservado'] ?? 0);

                if ($statusFin === 'pago') {
                    $fisicoApos = max(0, $fisico - $qtd);
                    $pdo->prepare(
                        'UPDATE educashop_produtos SET estoque_fisico = ?, updated_at = NOW() WHERE id = ?'
                    )->execute([$fisicoApos, (int) $it['produto_id']]);
                    $pdo->prepare(
                        'INSERT INTO educashop_estoque_movimentos
                            (produto_id, tipo, quantidade, saldo_fisico_apos, saldo_reservado_apos, pedido_id, motivo)
                         VALUES (?, \'baixa_venda\', ?, ?, ?, ?, ?)'
                    )->execute([
                        (int) $it['produto_id'],
                        $qtd,
                        $fisicoApos,
                        $reservado,
                        $pedidoId,
                        'Baixa seed pedido pago',
                    ]);
                } else {
                    $reservadoApos = $reservado + $qtd;
                    $pdo->prepare(
                        'UPDATE educashop_produtos SET estoque_reservado = ?, updated_at = NOW() WHERE id = ?'
                    )->execute([$reservadoApos, (int) $it['produto_id']]);
                    $pdo->prepare(
                        'INSERT INTO educashop_estoque_movimentos
                            (produto_id, tipo, quantidade, saldo_fisico_apos, saldo_reservado_apos, pedido_id, motivo)
                         VALUES (?, \'reserva\', ?, ?, ?, ?, ?)'
                    )->execute([
                        (int) $it['produto_id'],
                        $qtd,
                        $fisico,
                        $reservadoApos,
                        $pedidoId,
                        'Reserva seed PIX pendente',
                    ]);
                }
            }
        }

        if ($comPixPendente || $statusFin === 'pago') {
            $pixPayload = '00020126580014BR.GOV.BCB.PIX0136seed-educashop-' . $numero . '520400005303986540'
                . number_format($valorReais, 2, '.', '') . '5802BR5925COLEGIO EDUCA DEMO6009SAO PAULO62070503***6304ABCD';
            $pdo->prepare(
                "INSERT INTO educashop_pagamentos
                    (pedido_id, billing_type, valor_centavos, status, asaas_payment_id, pix_payload, pix_qrcode, paid_at)
                 VALUES (?, 'PIX', ?, ?, ?, ?, ?, ?)"
            )->execute([
                $pedidoId,
                $subtotal,
                $statusFin === 'pago' ? 'paid' : 'pending',
                $asaasId,
                $pixPayload,
                'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
                $statusFin === 'pago' ? $pagoEm : null,
            ]);
        }

        return $pedidoId;
    };

    // Alice — PIX pendente (responsável João Paulo vinculado a este aluno)
    $criarPedido(
        $alice,
        'ESH-DEMO-ALICE-01',
        'pendente',
        'nao_iniciado',
        'confirmado',
        [
            [
                'produto_id' => $camiseta,
                'nome' => 'Camiseta uniforme — tamanho M',
                'sku' => SKU_PREFIX . 'CAMISETA',
                'tipo' => 'fisico',
                'qtd' => 1,
                'preco' => 8990,
                'controla' => true,
            ],
            [
                'produto_id' => $ebook,
                'nome' => 'E-book: orientação aos responsáveis',
                'sku' => SKU_PREFIX . 'EBOOK',
                'tipo' => 'digital',
                'qtd' => 1,
                'preco' => 1990,
                'controla' => false,
            ],
        ],
        'Seed: compra do aluno Alice (filho do responsável João Paulo). Aguardando PIX.',
        true,
        'pay_seed_alice_pendente',
        null
    );

    // Benício — PIX pago + estoque baixado
    $criarPedido(
        $benicio,
        'ESH-DEMO-BEN-01',
        'pago',
        'separacao',
        'confirmado',
        [
            [
                'produto_id' => $kit,
                'nome' => 'Kit material didático 1º ano',
                'sku' => SKU_PREFIX . 'KIT-MAT',
                'tipo' => 'fisico',
                'qtd' => 1,
                'preco' => 24900,
                'controla' => true,
            ],
        ],
        'Seed: pedido aluno pago via PIX (simulado).',
        false,
        'pay_seed_benicio_pago',
        (new DateTimeImmutable('now'))->modify('-1 day')->format('Y-m-d H:i:s')
    );

    // Cecília — outro PIX pendente
    $criarPedido(
        $cecilia,
        'ESH-DEMO-CEC-01',
        'pendente',
        'nao_iniciado',
        'confirmado',
        [
            [
                'produto_id' => $agenda,
                'nome' => 'Agenda escolar 2026',
                'sku' => SKU_PREFIX . 'AGENDA',
                'tipo' => 'fisico',
                'qtd' => 2,
                'preco' => 3990,
                'controla' => true,
            ],
        ],
        'Seed: pedido aluno com 2 agendas — PIX pendente.',
        true,
        'pay_seed_cecilia_pendente',
        null
    );

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail('Falha no seed: ' . $e->getMessage());
}

$totProd = (int) $pdo->query('SELECT COUNT(*) FROM educashop_produtos')->fetchColumn();
$totPed = (int) $pdo->query('SELECT COUNT(*) FROM educashop_pedidos')->fetchColumn();
$totPag = (int) $pdo->query('SELECT COUNT(*) FROM educashop_pagamentos')->fetchColumn();

println('✓ EducaShop demo populado em ' . TENANT_DB);
println("  Produtos: {$totProd} | Pedidos: {$totPed} | Pagamentos PIX: {$totPag}");
println('  Loja ativa · carrinho aberto do aluno Davi (agenda + e-book)');
println('  Alice: PIX pendente (responsável João Paulo) · Benício: pago · Cecília: PIX pendente');
println('  Admin:   http://educa.localhost/admin/educashop');
println('  Vitrine: http://educa.localhost/educashop');
println('  Obs: MVP só vende para aluno; pais acompanham via charge do filho no financeiro.');
