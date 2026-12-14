<?php
require_once 'include/auth.php';

$currentRole = strtolower($_SESSION['nivel']);

if (!in_array($currentRole, ['gerente', 'vendedor', 'caixa', 'admin'])) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

$statusFilter = $_GET['status'] ?? '';
$startDate = $_GET['inicio'] ?? '';
$endDate = $_GET['fim'] ?? '';

$terms = ["o.empresa_id = ?"];
$params = [$_SESSION['empresa_id']];
$types = "i";
if ($statusFilter !== '') { $terms[] = "o.status = ?"; $params[] = $statusFilter; $types .= "s"; }
if ($startDate !== '')   { $terms[] = "o.data_emissao >= ?"; $params[] = $startDate; $types .= "s"; }
if ($endDate !== '')      { $terms[] = "o.data_emissao <= ?"; $params[] = $endDate; $types .= "s"; }

$where = count($terms) > 0 ? "WHERE " . implode(" AND ", $terms) : "";

$sql = "SELECT o.*, u.nome as nome_vendedor, c.nome as nome_cliente
        FROM orcamentos o
        LEFT JOIN usuarios u ON o.usuario_id = u.id
        LEFT JOIN clientes c ON o.id_cliente = c.id AND c.empresa_id = o.empresa_id
        $where
        ORDER BY o.id DESC";

$stmt = $mysql->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Histórico de Orçamentos - NexusFlow</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/orcamento_historico.css">
</head>
<body>

<div class="container" style="display:flex;">
    <?php include 'include/sidebar.php'; ?>

    <div class="conteudo">
        <div class="header-historico">
            <div>
                <h2><i class="bi bi-clipboard-data"></i> Histórico de Orçamentos</h2>
                <p>Gerencie suas propostas comerciais e conversões.</p>
            </div>
            <a href="orcamento.php" class="btn-primary-custom">+ NOVO ORÇAMENTO</a>
        </div>

        <div class="card-erp-filter">
            <form method="GET" class="filter-grid">
                <div class="filter-item">
                    <label>Status</label>
                    <select name="status" class="input-erp">
                        <option value="">Todos os Status</option>
                        <option value="Pendente" <?= $statusFilter == 'Pendente' ? 'selected' : '' ?>>Pendente</option>
                        <option value="Aprovado" <?= $statusFilter == 'Aprovado' ? 'selected' : '' ?>>Aprovado</option>
                        <option value="Cancelado" <?= $statusFilter == 'Cancelado' ? 'selected' : '' ?>>Cancelado</option>
                    </select>
                </div>
                <div class="filter-item">
                    <label>Início</label>
                    <input type="date" name="inicio" class="input-erp" value="<?= htmlspecialchars($startDate) ?>">
                </div>
                <div class="filter-item">
                    <label>Fim</label>
                    <input type="date" name="fim" class="input-erp" value="<?= htmlspecialchars($endDate) ?>">
                </div>
                <div class="filter-item-btn">
                    <button type="submit" class="btn-filter">FILTRAR</button>
                </div>
            </form>
        </div>

        <div class="card-erp">
            <table class="table-erp">
                <thead>
                    <tr>
                        <th>Nº</th>
                        <th>Emissão</th>
                        <th>Cliente</th>
                        <th>Vendedor</th>
                        <th>Valor Total</th>
                        <th>Status</th>
                        <th style="text-align:right;">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($o = $result->fetch_assoc()):
                        $today = new DateTime();
                        $validUntil = new DateTime($o['validade'] ?? 'now');
                        $isExpired = ($today > $validUntil && $o['status'] == 'Pendente');

                        $statusLabel = $o['status'] ?? '';
                        $class = "status-" . strtolower($o['status'] ?? '');
                        if ($isExpired) { $class = "status-expirado"; $statusLabel = "Expirado"; }
                    ?>
                    <tr>
                        <td><strong>#<?= str_pad($o['id'], 5, '0', STR_PAD_LEFT) ?></strong></td>
                        <td><?= $o['data_emissao'] ? date('d/m/Y', strtotime($o['data_emissao'])) : '---' ?></td>
                        <td><?= htmlspecialchars($o['nome_cliente'] ?? 'Consumidor Avulso') ?></td>
                        <td><?= htmlspecialchars($o['nome_vendedor'] ?? 'Sistema') ?></td>
                        <td><strong>R$ <?= number_format($o['valor_total'] ?? 0, 2, ',', '.') ?></strong></td>
                        <td>
                            <span class="badge-status <?= $class ?>">
                                <?= strtoupper($statusLabel) ?>
                            </span>
                        </td>
                        <td class="actions-cell">
                            <button class="btn-view" data-id="<?= $o['id'] ?>"><i class="bi bi-eye"></i> Detalhes</button>
                            <?php if($o['status'] == 'Pendente' && !$isExpired): ?>
                                <a href="aprovar_orcamento.php?id=<?= (int)$o['id'] ?>&csrf=<?= urlencode(csrf_token()) ?>" class="btn-approve" title="Aprovar"><i class="bi bi-check-lg"></i></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div id="modalDetalhes" class="modal-overlay">
    <div class="modal-card">
        <div id="conteudoModal">
            <p style="text-align:center;">Carregando detalhes...</p>
        </div>
        <div class="modal-footer">
            <button class="btn-print" id="btn-imprimir-js"><i class="bi bi-printer"></i> Imprimir</button>
            <button class="btn-close-modal" id="btn-fechar-js">FECHAR</button>
        </div>
    </div>
</div>

<script src="assents/orcamento_historico.js"></script>
</body>
</html>