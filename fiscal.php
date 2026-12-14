<?php
require_once 'include/auth.php';

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'admin'])) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

$statusFilter = $_GET['status'] ?? '';
$customerFilter = $_GET['cliente'] ?? '';

$sql = "SELECT * FROM notas_fiscais WHERE empresa_id = ?";
$params = [$_SESSION['empresa_id']];
$types = "i";
if ($statusFilter !== '') {
    $sql .= " AND status = ?";
    $params[] = $statusFilter;
    $types .= "s";
}
if ($customerFilter !== '') {
    $sql .= " AND cliente_nome LIKE ?";
    $params[] = "%$customerFilter%";
    $types .= "s";
}
$sql .= " ORDER BY data_emissao DESC";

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
    <title>NexusFlow - Gestão Fiscal</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/fiscal.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <div class="container">
        <?php include 'include/sidebar.php'; ?>
        
        <div class="conteudo">
            <header class="fiscal-header">
                <h1><i class="bi bi-file-earmark-ruled"></i> Painel de Notas Fiscais</h1>
                <button class="btn-export" onclick="exportMonth()">Exportar XMLs (Mês)</button>
            </header>

            <div class="card-erp filters">
                <form method="GET">
                    <input type="text" name="cliente" placeholder="Buscar cliente..." value="<?= htmlspecialchars($customerFilter) ?>">
                    <select name="status">
                        <option value="">Todos Status</option>
                        <option value="Autorizada">Autorizada</option>
                        <option value="Cancelada">Cancelada</option>
                    </select>
                    <button type="submit">Filtrar</button>
                </form>
            </div>

            <div class="card-erp">
                <table class="table-fiscal">
                    <thead>
                        <tr>
                            <th>Nº/Série</th>
                            <th>Emissão</th>
                            <th>Cliente</th>
                            <th>Valor Total</th>
                            <th>Status</th>
                            <th>Arquivos</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($nf = $result->fetch_assoc()): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($nf['numero_nota'] ?? '') ?></strong>/<?= htmlspecialchars($nf['serie'] ?? '') ?></td>
                            <td><?= $nf['data_emissao'] ? date('d/m/Y H:i', strtotime($nf['data_emissao'])) : '---' ?></td>
                            <td><?= htmlspecialchars($nf['cliente_nome'] ?? '') ?></td>
                            <td>R$ <?= number_format($nf['valor_total_nota'] ?? 0, 2, ',', '.') ?></td>
                            <td><span class="status-badge <?= htmlspecialchars(strtolower($nf['status'] ?? '')) ?>"><?= htmlspecialchars($nf['status'] ?? '') ?></span></td>
                            <td class="files-cell">
                                <?php if (!empty($nf['xml_path'])): ?><a href="<?= htmlspecialchars($nf['xml_path']) ?>" download>XML</a><?php endif; ?>
                                <?php if (!empty($nf['pdf_path'])): ?><a href="<?= htmlspecialchars($nf['pdf_path']) ?>" download>PDF</a><?php endif; ?>
                            </td>
                            <td>
                                <button onclick="showInvoiceDetails(<?= $nf['id'] ?>)" class="btn-icon"><i class="bi bi-eye"></i></button>
                                <button onclick="cancelInvoice(<?= $nf['id'] ?>)" class="btn-icon danger"><i class="bi bi-x-circle"></i></button>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="modal_fiscal" class="modal-overlay">
        <div class="modal-content">
            <span class="close" onclick="closeModal()">&times;</span>
            <div id="detalhes_nf_ajax"></div>
        </div>
    </div>

    <script src="assents/fiscal.js"></script>
</body>
</html>