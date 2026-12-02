<?php
declare(strict_types=1);

$databaseStatus = 'Conectado';
$pdo = null;
$erroConexao = '';      // NOVA
$erroRelatos = '';      // NOVA

try {
    require_once __DIR__ . '/../banco/database.php';
    require_once __DIR__ . '/../banco/crud.php';

    $pdo = database();
    $pdo->query('SELECT 1');
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    $databaseStatus = 'Indisponível';
}

/* ---------------------------------------------------------
   RELATOS
   --------------------------------------------------------- */
$relatos      = [];
$totalRelatos = 0;
$bancoAtual   = '';   // NOVA

if ($databaseStatus === 'Conectado') {
    try {
        $bancoAtual = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();   // NOVA

        $relatos = $pdo -> query(
            "SELECT id, relatoProblema
             FROM analise_tecnica
             WHERE relatoProblema IS NOT NULL AND relatoProblema <> ''
             ORDER BY id DESC"
        )->fetchAll();
        $totalRelatos = count($relatos);
    } catch (Throwable $e) {
    error_log($e->getMessage());
    $erroRelatos = $e->getMessage();   // NOVA
}
}

$exibirRelatos = ($_GET['abrir'] ?? '') === 'relatos';

/* ---------------------------------------------------------
   ACOMPANHAMENTO (pedidos)
   --------------------------------------------------------- */
$demandasHoje     = 0;
$emAcompanhamento = 0;
$proximas         = [];

if ($databaseStatus === 'Conectado') {
    try {
        $resumo = $pdo -> query(
            "SELECT
                SUM(DATE(criado_em) = CURDATE() AND statusPedido <> 'CANCELADO') AS hoje,
                SUM(statusPedido IN ('AGUARDANDO', 'ANDAMENTO'))                 AS ativos
             FROM pedidos"
        )->fetch();

        $demandasHoje     = (int) ($resumo['hoje'] ?? 0);
        $emAcompanhamento = (int) ($resumo['ativos'] ?? 0);

        // as 5 demandas abertas mais antigas (as que mais precisam de atenção)
        $proximas = $pdo -> query(
            "SELECT id, responsavel, ambiente, categoria, statusPedido, criado_em
             FROM pedidos
             WHERE statusPedido IN ('AGUARDANDO', 'ANDAMENTO')
             ORDER BY criado_em ASC, id ASC
             LIMIT 5"
        )->fetchAll();
    } catch (PDOException $e) {
        error_log($e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ElectroSafe - Dashboard</title>
    <link rel="stylesheet" href="styleIndexAdmin.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Roboto+Condensed:ital,wght@0,100..900;1,100..900&display=swap" rel="stylesheet">
</head>
<body>
    <div class="layout-principal">
        <aside class="barra-menu">
            <a href="index.php" class="logo.png" title="Ir para a página inicial">
                <img src="imagens/logo.png" alt="Logo ElectroSafe">
            </a>
            <div class="barra-menu-cabeça">
                <i></i>
                <div class="logo">
                    <span><span class="corElectro">Electro</span><strong><span class="corSafe">Safe</span></strong></span>
                </div>
            </div>

            <nav class="nav">
                <a href="index.php" class="nav-item active">
                    <i></i>
                    <span>Início</span>
                </a>
                <a href="acompanhamento.php" class="nav-item">
                    <i></i>
                    <span>Acompanhamento</span>
                </a>
                <a href="indicacao.php" class="nav-item">
                    <i></i>
                    <span>Novo Eletricista</span>
                </a>
                <a href="infoEle.php" class="nav-item">
                    <i></i>
                    <span>Informações dos Eletricistas</span>
                </a>
            </nav>
            <a href="../Clientes/login.php" class="nav-sair">Sair</a>
        </aside>

        <div class="conteudo">

            <!-- 1) BEM-VINDO -->
            <header class="caixa-bem-vindo">
                <div class="bem-vindo-texto">
                    <h2>Bem-vindo, Administrador!</h2>
                    <p>Veja o que precisa ser feito hoje e acompanhe suas demandas.</p>
                </div>
                <a href="acompanhamento.php" class="botao-principal">Ver acompanhamento</a>
            </header>

            <!-- 2) TRÊS CAIXAS PRINCIPAIS -->
            <section class="principais-info">
                <a href="acompanhamento.php" class="caixa-principal">
                    <div class="caixa-dados">
                        <strong><?= $demandasHoje ?></strong>
                        <span>Demandas de hoje</span>
                    </div>
                    <i class="seta"></i>
                </a>
                <a href="acompanhamento.php" class="caixa-principal">
                    <div class="caixa-dados">
                        <strong><?= $emAcompanhamento ?></strong>
                        <span>Em acompanhamento</span>
                    </div>
                    <i class="seta"></i>
                </a>
                <a href="index.php?abrir=relatos" class="caixa-principal">
                    <div class="caixa-dados">
                        <strong><?= $totalRelatos ?></strong>
                        <span>Relatos</span>
                    </div>
                    <i class="seta"></i>
                </a>
            </section>

            <!-- 3) PRÓXIMAS DEMANDAS -->
            <section class="caixa-lista">
                <div class="lista-topo">
                    <h3>Próximas demandas</h3>
                </div>

                <div class="lista-itens">
                    <?php if (empty($proximas)): ?>
                        <p class="lista-vazia">Nenhuma demanda em aberto.</p>
                    <?php endif; ?>

                    <?php foreach ($proximas as $p): ?>
                        <a href="acompanhamento.php?view=detalhes&id=<?= (int) $p['id'] ?>" class="item-lista">
                            <div class="item-texto">
                                <strong>
                                    Pedido <?= htmlspecialchars(str_pad((string) $p['id'], 2, '0', STR_PAD_LEFT)) ?>
                                    - <?= htmlspecialchars((string) ($p['ambiente'] ?? ucfirst(strtolower((string) $p['categoria'])))) ?>
                                </strong>
                                <span><?= htmlspecialchars((string) ($p['responsavel'] ?? 'Não informado')) ?></span>
                            </div>
                            <i class="seta"></i>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>

        </div>
    </div>

    <!-- GAVETA DE RELATOS -->
    <?php if ($exibirRelatos): ?>
        <a href="index.php" class="overlay" aria-label="Fechar relatos"></a>

        <div class="form-drawer" role="dialog" aria-modal="true" aria-labelledby="relatos-titulo">
            <div class="form-drawer-content">
                <a href="index.php" class="btn-fechar" aria-label="Fechar">&times;</a>

                <div class="form-cabecalho">
                    <h3 id="relatos-titulo">Relatos dos clientes</h3>
                    <p>Relatos enviados na análise técnica e inspeção:</p>
                </div>

                <?php if (empty($relatos)): ?>
                    <p id="mensagem">Nenhum relato registrado.</p>
                <?php endif; ?>

                <?php foreach ($relatos as $r): ?>
                    <div class="relato-item">
                        <p><?= nl2br(htmlspecialchars((string) $r['relatoProblema'])) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</body>
</html>