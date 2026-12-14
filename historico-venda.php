<?php
require_once 'include/auth.php';

if (!in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'caixa', 'admin'])) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

$startDate = isset($_GET['data_inicio']) ? $_GET['data_inicio'] : date('Y-m-d');
$endDate = isset($_GET['data_fim']) ? $_GET['data_fim'] : date('Y-m-d');
$periodStart = "$startDate 00:00:00";
$periodEnd = "$endDate 23:59:59";

$sql = "SELECT v.*, u.nome as nome_vendedor,
        (SELECT COUNT(*) FROM venda_itens vi WHERE vi.id_venda = v.id AND vi.empresa_id = v.empresa_id) as total_itens
        FROM vendas v
        LEFT JOIN usuarios u ON v.usuario_id = u.id
        WHERE v.data_venda BETWEEN ? AND ? AND v.empresa_id = ?
        ORDER BY v.id DESC";
$stmt = $mysql->prepare($sql);
$stmt->bind_param("ssi", $periodStart, $periodEnd, $_SESSION['empresa_id']);
$stmt->execute();
$sales = $stmt->get_result();

$sqlSum = "SELECT SUM(valor_total) as total_periodo FROM vendas WHERE data_venda BETWEEN ? AND ? AND empresa_id = ?";
$stmtSum = $mysql->prepare($sqlSum);
$stmtSum->bind_param("ssi", $periodStart, $periodEnd, $_SESSION['empresa_id']);
$stmtSum->execute();
$totalRevenue = $stmtSum->get_result()->fetch_assoc()['total_periodo'] ?? 0;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Histórico de Vendas - NexusFlow</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/vendas_historico.css">
</head>
<body>
    <div class="container" style="display: flex;">
        <?php include 'include/sidebar.php'; ?>
        
        <div class="conteudo">
            <div class="header-vendas">
                <div>
                    <h2><i class="bi bi-bar-chart"></i> Histórico de Vendas</h2>
                    <p>Listagem de transações e faturamento do período.</p>
                </div>
                <div class="resumo-faturamento">
                    <small>TOTAL NO PERÍODO</small>
                    <strong>R$ <?= number_format($totalRevenue, 2, ',', '.') ?></strong>
                </div>
            </div>

            <form method="GET" class="filtros-venda">
                <div class="filter-field">
                    <label>INÍCIO</label>
                    <input type="date" name="data_inicio" value="<?= htmlspecialchars($startDate) ?>" class="input-erp">
                </div>
                <div class="filter-field">
                    <label>FIM</label>
                    <input type="date" name="data_fim" value="<?= htmlspecialchars($endDate) ?>" class="input-erp">
                </div>
                <button type="submit" class="btn-filtrar">FILTRAR</button>
            </form>

            <div class="table-container">
                <table class="table-erp">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>RESUMO</th>
                            <th>DATA/HORA</th>
                            <th>VENDEDOR</th>
                            <th>PAGAMENTO</th>
                            <th>TOTAL</th>
                            <th>AÇÕES</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if($sales && $sales->num_rows > 0): ?>
                            <?php while($v = $sales->fetch_assoc()): ?>
                            <tr>
                                <td class="txt-id">#<?= $v['id'] ?></td>
                                <td>
                                    <strong>Venda de Produtos</strong><br>
                                    <small><?= $v['total_itens'] ?> item(ns)</small>
                                </td>
                                <td><?= $v['data_venda'] ? date('d/m/Y H:i', strtotime($v['data_venda'])) : '---' ?></td>
                                <td><?= htmlspecialchars($v['nome_vendedor'] ?? 'Sistema') ?></td>
                                <td><span class="badge"><?= htmlspecialchars($v['forma_pagamento'] ?? '') ?></span></td>
                                <td class="txt-total">R$ <?= number_format($v['valor_total'], 2, ',', '.') ?></td>
                                <td class="actions">
                                    <button class="btn-view" data-id="<?= $v['id'] ?>"><i class="bi bi-eye"></i></button>
                                    <a href="imprimir_cupom.php?id=<?= $v['id'] ?>" target="_blank" class="btn-print"><i class="bi bi-printer"></i></a>
                                    <a href="danfe.php?venda=<?= $v['id'] ?>" target="_blank" class="btn-print" title="DANFE (sem valor fiscal)"><i class="bi bi-file-earmark-pdf"></i></a>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="empty">Nenhuma venda encontrada.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="modalDetalhes" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Detalhes da Venda</h3>
                <span class="close">&times;</span>
            </div>
            <div id="modalBody"></div>
        </div>
    </div>

    <script src="assents/vendas_historico.js"></script>
</body>
</html>