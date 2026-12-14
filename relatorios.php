<?php
require_once 'include/auth.php';

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'admin'])) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

$report = $_GET['r'] ?? 'abc';
$startDate = $_GET['inicio'] ?? date('Y-m-01');
$endDate = $_GET['fim'] ?? date('Y-m-d');
$periodStart = "$startDate 00:00:00";
$periodEnd = "$endDate 23:59:59";

$REPORTS = [
    'abc' => 'Curva ABC de Produtos',
    'comissoes' => 'Comissão de Vendedores',
    'estoque' => 'Estoque Valorizado',
    'clientes' => 'Ranking de Clientes',
    'dre' => 'DRE Simplificado',
];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Relatórios - NexusFlow</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/estoque_lista.css">
</head>
<body>
<div class="container" style="display:flex;">
    <?php include 'include/sidebar.php'; ?>

    <div class="conteudo">
        <div class="header-estoque">
            <div class="title-group">
                <h1><i class="bi bi-graph-up"></i> Relatórios Gerenciais</h1>
                <p>Indicadores de vendas, estoque e financeiro</p>
            </div>
        </div>

        <div class="card-erp">
            <div class="filter-bar" style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:15px;">
                <?php foreach ($REPORTS as $key => $label): ?>
                    <a href="?r=<?= $key ?>&inicio=<?= htmlspecialchars($startDate) ?>&fim=<?= htmlspecialchars($endDate) ?>"
                       class="btn-filtrar" style="<?= $report === $key ? 'background:#2563eb; color:#fff;' : '' ?> padding:8px 14px; border-radius:6px; text-decoration:none; font-size:13px;">
                        <?= $label ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <?php if ($report !== 'estoque'): ?>
            <form method="GET" style="display:flex; gap:10px; align-items:flex-end; margin-bottom:20px;">
                <input type="hidden" name="r" value="<?= htmlspecialchars($report) ?>">
                <div><label>Início</label><br><input type="date" name="inicio" class="input-erp" value="<?= htmlspecialchars($startDate) ?>"></div>
                <div><label>Fim</label><br><input type="date" name="fim" class="input-erp" value="<?= htmlspecialchars($endDate) ?>"></div>
                <button type="submit" class="btn-filtrar">Aplicar Período</button>
            </form>
            <?php endif; ?>

            <?php if ($report === 'abc'): ?>
                <?php
                $stmt = $mysql->prepare("SELECT e.id, e.nome, SUM(vi.quantidade) as qtd_vendida, SUM(vi.valor_total_item) as valor_vendido
                    FROM venda_itens vi
                    JOIN vendas v ON vi.id_venda = v.id
                    LEFT JOIN estoque e ON vi.id_produto = e.id
                    WHERE v.data_venda BETWEEN ? AND ? AND v.empresa_id = ?
                    GROUP BY e.id, e.nome
                    ORDER BY valor_vendido DESC");
                $stmt->bind_param("ssi", $periodStart, $periodEnd, $_SESSION['empresa_id']);
                $stmt->execute();
                $products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $grandTotal = array_sum(array_column($products, 'valor_vendido'));
                $cumulative = 0;
                ?>
                <table class="table-erp">
                    <thead><tr><th>#</th><th>Produto</th><th>Qtd Vendida</th><th>Valor Vendido</th><th>% do Total</th><th>% Acumulado</th><th>Classe</th></tr></thead>
                    <tbody>
                        <?php if (empty($products)): ?>
                            <tr><td colspan="7" class="empty-state">Nenhuma venda no período.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($products as $i => $p):
                            $percent = $grandTotal > 0 ? ($p['valor_vendido'] / $grandTotal) * 100 : 0;
                            $cumulative += $percent;
                            $cssClass = $cumulative <= 80 ? 'A' : ($cumulative <= 95 ? 'B' : 'C');
                            $color = $cssClass === 'A' ? '#10b981' : ($cssClass === 'B' ? '#f59e0b' : '#ef4444');
                        ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= htmlspecialchars($p['nome'] ?? 'Produto removido') ?></td>
                            <td><?= number_format($p['qtd_vendida'], 2, ',', '.') ?></td>
                            <td>R$ <?= number_format($p['valor_vendido'], 2, ',', '.') ?></td>
                            <td><?= number_format($percent, 1, ',', '.') ?>%</td>
                            <td><?= number_format($cumulative, 1, ',', '.') ?>%</td>
                            <td><span style="background:<?= $color ?>; color:#fff; padding:2px 10px; border-radius:10px; font-weight:bold;"><?= $cssClass ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            <?php elseif ($report === 'comissoes'): ?>
                <?php
                $stmt = $mysql->prepare("SELECT u.id, u.nome, COUNT(DISTINCT v.id) as qtd_vendas, SUM(v.valor_total) as total_vendido
                    FROM vendas v
                    JOIN usuarios u ON v.usuario_id = u.id
                    WHERE v.data_venda BETWEEN ? AND ? AND v.empresa_id = ?
                    GROUP BY u.id, u.nome
                    ORDER BY total_vendido DESC");
                $stmt->bind_param("ssi", $periodStart, $periodEnd, $_SESSION['empresa_id']);
                $stmt->execute();
                $sellers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                ?>
                <div style="margin-bottom:15px;">
                    <label>% de comissão: </label>
                    <input type="number" id="percentComissao" value="3" step="0.1" style="width:80px;" onchange="recalculateCommissions()"> %
                </div>
                <table class="table-erp">
                    <thead><tr><th>Vendedor</th><th>Qtd Vendas</th><th>Total Vendido</th><th>Comissão</th></tr></thead>
                    <tbody>
                        <?php if (empty($sellers)): ?>
                            <tr><td colspan="4" class="empty-state">Nenhuma venda no período.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($sellers as $v): ?>
                        <tr>
                            <td><?= htmlspecialchars($v['nome']) ?></td>
                            <td><?= (int)$v['qtd_vendas'] ?></td>
                            <td class="valor-vendido" data-valor="<?= (float)$v['total_vendido'] ?>">R$ <?= number_format($v['total_vendido'], 2, ',', '.') ?></td>
                            <td class="valor-comissao txt-bold" style="color:#10b981;">R$ 0,00</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <script>
                function recalculateCommissions() {
                    const percent = parseFloat(document.getElementById('percentComissao').value) || 0;
                    document.querySelectorAll('.valor-vendido').forEach(td => {
                        const soldAmount = parseFloat(td.dataset.valor);
                        const commission = soldAmount * (percent / 100);
                        td.parentElement.querySelector('.valor-comissao').innerText = 'R$ ' + commission.toLocaleString('pt-br', {minimumFractionDigits: 2});
                    });
                }
                document.addEventListener('DOMContentLoaded', recalculateCommissions);
                </script>

            <?php elseif ($report === 'estoque'): ?>
                <?php
                $amountResult = $mysql->query("SELECT COUNT(*) as total_produtos, SUM(quantidade * preco_custo) as valor_custo, SUM(quantidade * preco_venda) as valor_venda
                    FROM estoque WHERE status = 1 AND empresa_id = " . (int)$_SESSION['empresa_id']);
                $summary = $amountResult->fetch_assoc();

                $categories = $mysql->query("SELECT COALESCE(NULLIF(categoria,''), 'Sem categoria') as categoria,
                    SUM(quantidade * preco_custo) as valor_custo, SUM(quantidade) as qtd_total
                    FROM estoque WHERE status = 1 AND empresa_id = " . (int)$_SESSION['empresa_id'] . " GROUP BY categoria ORDER BY valor_custo DESC");
                ?>
                <div class="dashboard-grid" style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:15px; margin-bottom:20px;">
                    <div class="card-erp"><span style="font-size:12px; color:#64748b;">PRODUTOS ATIVOS</span><h3><?= (int)$summary['total_produtos'] ?></h3></div>
                    <div class="card-erp"><span style="font-size:12px; color:#64748b;">VALOR EM CUSTO</span><h3>R$ <?= number_format($summary['valor_custo'] ?? 0, 2, ',', '.') ?></h3></div>
                    <div class="card-erp"><span style="font-size:12px; color:#64748b;">VALOR EM VENDA (POTENCIAL)</span><h3>R$ <?= number_format($summary['valor_venda'] ?? 0, 2, ',', '.') ?></h3></div>
                </div>
                <table class="table-erp">
                    <thead><tr><th>Categoria</th><th>Qtd em Estoque</th><th>Valor em Custo</th></tr></thead>
                    <tbody>
                        <?php while ($c = $categories->fetch_assoc()): ?>
                        <tr>
                            <td><?= htmlspecialchars($c['categoria'] ?? 'Sem Categoria') ?></td>
                            <td><?= number_format($c['qtd_total'] ?? 0, 2, ',', '.') ?></td>
                            <td>R$ <?= number_format($c['valor_custo'] ?? 0, 2, ',', '.') ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>

            <?php elseif ($report === 'clientes'): ?>
                <?php
                $stmt = $mysql->prepare("SELECT c.id, c.nome, COUNT(v.id) as qtd_compras, SUM(v.valor_total) as total_comprado
                    FROM vendas v
                    JOIN clientes c ON v.id_cliente = c.id AND c.empresa_id = v.empresa_id
                    WHERE v.data_venda BETWEEN ? AND ? AND v.empresa_id = ?
                    GROUP BY c.id, c.nome
                    ORDER BY total_comprado DESC
                    LIMIT 30");
                $stmt->bind_param("ssi", $periodStart, $periodEnd, $_SESSION['empresa_id']);
                $stmt->execute();
                $customerList = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                ?>
                <table class="table-erp">
                    <thead><tr><th>#</th><th>Cliente</th><th>Qtd Compras</th><th>Total Comprado</th><th>Ticket Médio</th></tr></thead>
                    <tbody>
                        <?php if (empty($customerList)): ?>
                            <tr><td colspan="5" class="empty-state">Nenhuma venda no período.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($customerList as $i => $c): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= htmlspecialchars($c['nome']) ?></td>
                            <td><?= (int)$c['qtd_compras'] ?></td>
                            <td class="txt-bold">R$ <?= number_format($c['total_comprado'], 2, ',', '.') ?></td>
                            <td>R$ <?= number_format($c['total_comprado'] / max(1, $c['qtd_compras']), 2, ',', '.') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            <?php elseif ($report === 'dre'): ?>
                <?php
                $stmtRevenue = $mysql->prepare("SELECT COALESCE(SUM(valor_total),0) as total FROM vendas WHERE data_venda BETWEEN ? AND ? AND empresa_id = ?");
                $stmtRevenue->bind_param("ssi", $periodStart, $periodEnd, $_SESSION['empresa_id']);
                $stmtRevenue->execute();
                $revenue = (float)$stmtRevenue->get_result()->fetch_assoc()['total'];

                $stmtCogs = $mysql->prepare("SELECT COALESCE(SUM(vi.quantidade * e.preco_custo),0) as total
                    FROM venda_itens vi
                    JOIN vendas v ON vi.id_venda = v.id
                    LEFT JOIN estoque e ON vi.id_produto = e.id
                    WHERE v.data_venda BETWEEN ? AND ? AND v.empresa_id = ?");
                $stmtCogs->bind_param("ssi", $periodStart, $periodEnd, $_SESSION['empresa_id']);
                $stmtCogs->execute();
                $cogs = (float)$stmtCogs->get_result()->fetch_assoc()['total'];

                $stmtExpenses = $mysql->prepare("SELECT COALESCE(SUM(valor),0) as total FROM contas_pagar WHERE status = 'Pago' AND data_pagamento BETWEEN ? AND ? AND empresa_id = ?");
                $stmtExpenses->bind_param("ssi", $periodStart, $periodEnd, $_SESSION['empresa_id']);
                $stmtExpenses->execute();
                $expenses = (float)$stmtExpenses->get_result()->fetch_assoc()['total'];

                $grossProfit = $revenue - $cogs;
                $outcome = $grossProfit - $expenses;
                ?>
                <p style="color:#64748b; font-size:13px; margin-bottom:15px;">
                    <i class="bi bi-exclamation-triangle"></i> O CMV usa o preço de custo <strong>atual</strong> dos produtos (o sistema não guarda o custo histórico por venda) — é uma aproximação, não um valor contábil exato.
                </p>
                <table class="table-erp">
                    <tbody>
                        <tr><td>Receita Bruta de Vendas</td><td class="txt-bold" style="text-align:right;">R$ <?= number_format($revenue, 2, ',', '.') ?></td></tr>
                        <tr><td>(-) CMV (Custo da Mercadoria Vendida)</td><td style="text-align:right; color:#ef4444;">R$ <?= number_format($cogs, 2, ',', '.') ?></td></tr>
                        <tr style="border-top:2px solid #e2e8f0;"><td class="txt-bold">= Lucro Bruto</td><td class="txt-bold" style="text-align:right;">R$ <?= number_format($grossProfit, 2, ',', '.') ?></td></tr>
                        <tr><td>(-) Despesas Pagas no Período (Contas a Pagar)</td><td style="text-align:right; color:#ef4444;">R$ <?= number_format($expenses, 2, ',', '.') ?></td></tr>
                        <tr style="border-top:2px solid #1e293b;"><td class="txt-bold" style="font-size:16px;">= Resultado do Período</td><td class="txt-bold" style="text-align:right; font-size:16px; color:<?= $outcome >= 0 ? '#10b981' : '#ef4444' ?>;">R$ <?= number_format($outcome, 2, ',', '.') ?></td></tr>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>
