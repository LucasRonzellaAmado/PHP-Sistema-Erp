<?php
require_once 'include/auth.php';

$companyId = (int)$_SESSION['empresa_id'];

// Today's sales
$salesToday = $mysql->query("SELECT SUM(valor_total) as total FROM vendas WHERE data_venda >= CURDATE() AND data_venda < CURDATE() + INTERVAL 1 DAY AND empresa_id = $companyId")->fetch_assoc();
$salesCount = $salesToday['total'] ?? 0;

// Low-stock alerts
$lowStock = $mysql->query("SELECT COUNT(*) as total FROM estoque WHERE quantidade <= qtd_minima AND status = 'ATIVO' AND empresa_id = $companyId")->fetch_assoc();

// Pending quotes
$quotesResult = $mysql->query("SELECT COUNT(*) as total FROM orcamentos WHERE status = 'Pendente' AND empresa_id = $companyId")->fetch_assoc();
$pendingQuotes = $quotesResult['total'] ?? 0;

// Overdue accounts (managers and admins only)
$showFinancials = in_array(strtolower($_SESSION['nivel'] ?? ''), ['gerente', 'admin']);
$overduePayables = 0;
$overdueReceivables = 0;
if ($showFinancials) {
    $r1 = $mysql->query("SELECT COALESCE(SUM(valor),0) as total FROM contas_pagar WHERE status = 'Pendente' AND data_vencimento < CURDATE() AND empresa_id = $companyId")->fetch_assoc();
    $overduePayables = (float)$r1['total'];
    $r2 = $mysql->query("SELECT COALESCE(SUM(valor),0) as total FROM contas_receber WHERE status = 'Pendente' AND data_vencimento < CURDATE() AND empresa_id = $companyId")->fetch_assoc();
    $overdueReceivables = (float)$r2['total'];
}

// Revenue for the last 7 days (single aggregated query)
$days = [];
$values = [];
$revenueByDay = [];
$revenueResult = $mysql->query("SELECT DATE(data_venda) as dia, SUM(valor_total) as total
                           FROM vendas
                           WHERE data_venda >= CURDATE() - INTERVAL 6 DAY AND empresa_id = $companyId
                           GROUP BY DATE(data_venda)");
while ($row = $revenueResult->fetch_assoc()) {
    $revenueByDay[$row['dia']] = (float)$row['total'];
}
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $days[] = date('d/m', strtotime($date));
    $values[] = $revenueByDay[$date] ?? 0;
}

// Quote status breakdown
$statsResult = $mysql->query("SELECT status, COUNT(*) as qtd FROM orcamentos WHERE empresa_id = $companyId GROUP BY status");
$statusLabels = [];
$statusCounts = [];
while($row = $statsResult->fetch_assoc()){
    $statusLabels[] = $row['status'];
    $statusCounts[] = (int)$row['qtd'];
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NexusFlow - Dashboard Comercial</title>
    <link rel="stylesheet" href="assents/layout.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .dashboard-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; margin-top: 25px; }
        
        .stat-card { background: white; padding: 25px; border-radius: 15px; border: 1px solid #e2e8f0; display: flex; flex-direction: column; position: relative; overflow: hidden; }
        .stat-card::after { content: ''; position: absolute; left: 0; top: 0; height: 100%; width: 5px; background: #2563eb; }
        .stat-card.alerta::after { background: #ef4444; }
        
        .stat-card span { font-size: 11px; color: #64748b; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-card h3 { font-size: 28px; margin: 10px 0; color: #0f172a; font-weight: 800; }
        .stat-card a { font-size: 13px; color: #2563eb; text-decoration: none; font-weight: 600; display: flex; align-items: center; gap: 5px; }
        .stat-card a:hover { text-decoration: underline; }

        .charts-container { display: grid; grid-template-columns: 1.8fr 1.2fr; gap: 25px; margin-top: 30px; }
        .card-grafico { background: white; padding: 25px; border-radius: 15px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); }
        .card-grafico h3 { font-size: 15px; color: #1e293b; margin-bottom: 20px; font-weight: 700; display: flex; align-items: center; gap: 10px; }

        @media (max-width: 1024px) { .charts-container { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

<div class="container" style="display:flex;">
    <?php include 'include/sidebar.php'; ?>

    <div class="conteudo" style="flex:1; padding: 30px; background: #f8fafc;">
        
        <header style="display:flex; justify-content:space-between; align-items: center; margin-bottom: 30px;">
            <div>
                <h2 style="font-size: 24px; color: #0f172a;">Olá, <?= htmlspecialchars(explode(' ', $_SESSION['nome'])[0]) ?></h2>
                <p style="color: #64748b;">Aqui está o que está acontecendo na sua empresa hoje.</p>
            </div>
            <div style="background: white; padding: 10px 20px; border-radius: 10px; border: 1px solid #e2e8f0; text-align: right;">
                <span style="font-weight: 800; color: #1e293b; display: block;"><?= date('d/m/Y') ?></span>
                <small id="relogio" style="color: #2563eb; font-family: monospace; font-weight: bold;"></small>
            </div>
        </header>

        <div class="dashboard-grid">
            <div class="stat-card">
                <span><i class="bi bi-cash-coin"></i> Faturamento Hoje</span>
                <h3>R$ <?= number_format($salesCount, 2, ',', '.') ?></h3>
                <a href="historico-venda.php">Ver relatório →</a>
            </div>

            <div class="stat-card <?= ($lowStock['total'] > 0) ? 'alerta' : '' ?>">
                <span><i class="bi bi-box-seam"></i> Estoque Crítico</span>
                <h3><?= $lowStock['total'] ?> <small style="font-size: 14px; color: #94a3b8;">itens</small></h3>
                <a href="estoque.php" style="<?= ($lowStock['total'] > 0) ? 'color:#ef4444' : '' ?>">Repor agora →</a>
            </div>

            <div class="stat-card">
                <span><i class="bi bi-file-earmark-text"></i> Propostas Abertas</span>
                <h3><?= $pendingQuotes ?></h3>
                <a href="historico-orcamento.php">Acompanhar vendas →</a>
            </div>

            <?php if ($showFinancials): ?>
            <div class="stat-card <?= $overduePayables > 0 ? 'alerta' : '' ?>">
                <span><i class="bi bi-arrow-up-circle"></i> Contas a Pagar Atrasadas</span>
                <h3>R$ <?= number_format($overduePayables, 2, ',', '.') ?></h3>
                <a href="contas_pagar.php?status=Atrasado" style="<?= $overduePayables > 0 ? 'color:#ef4444' : '' ?>">Ver contas →</a>
            </div>

            <div class="stat-card <?= $overdueReceivables > 0 ? 'alerta' : '' ?>">
                <span><i class="bi bi-arrow-down-circle"></i> Contas a Receber Atrasadas</span>
                <h3>R$ <?= number_format($overdueReceivables, 2, ',', '.') ?></h3>
                <a href="contas_receber.php?status=Atrasado" style="<?= $overdueReceivables > 0 ? 'color:#ef4444' : '' ?>">Ver contas →</a>
            </div>
            <?php endif; ?>
        </div>

        

        <div class="charts-container">
            <div class="card-grafico">
                <h3><i class="bi bi-graph-up"></i> Desempenho de Vendas (7 dias)</h3>
                <div style="height: 300px;">
                    <canvas id="faturamentoChart"></canvas>
                </div>
            </div>

            <div class="card-grafico">
                <h3><i class="bi bi-pie-chart"></i> Funil de Orçamentos</h3>
                <div style="height: 300px; display: flex; justify-content: center;">
                    <canvas id="orcamentoChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Revenue chart
const revenueCtx = document.getElementById('faturamentoChart').getContext('2d');
new Chart(revenueCtx, {
    type: 'line',
    data: {
        labels: <?= json_encode($days) ?>,
        datasets: [{
            label: 'Vendas Diárias',
            data: <?= json_encode($values) ?>,
            borderColor: '#2563eb',
            backgroundColor: 'rgba(37, 99, 235, 0.05)',
            fill: true,
            tension: 0.4,
            borderWidth: 4,
            pointBackgroundColor: '#fff',
            pointBorderColor: '#2563eb',
            pointBorderWidth: 2,
            pointRadius: 5
        }]
    },
    options: { 
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { grid: { borderDash: [5, 5] }, ticks: { callback: v => 'R$ ' + v.toLocaleString('pt-br') } },
            x: { grid: { display: false } }
        }
    }
});

// Quote status chart
const quotesCtx = document.getElementById('orcamentoChart').getContext('2d');
new Chart(quotesCtx, {
    type: 'doughnut',
    data: {
        labels: <?= json_encode($statusLabels) ?>,
        datasets: [{
            data: <?= json_encode($statusCounts) ?>,
            backgroundColor: ['#2563eb', '#10b981', '#f59e0b', '#ef4444', '#64748b'],
            borderWidth: 0,
            hoverOffset: 10
        }]
    },
    options: { 
        responsive: true,
        maintainAspectRatio: false,
        plugins: { 
            legend: { position: 'bottom', labels: { usePointStyle: true, padding: 20 } } 
        },
        cutout: '70%'
    }
});

// Live clock
setInterval(() => {
    document.getElementById('relogio').innerText = new Date().toLocaleTimeString('pt-BR');
}, 1000);
</script>

</body>
</html>