<?php
require_once 'include/auth.php';

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'admin'])) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['novo_lancamento'])) {
    csrf_verify_form();

    $customerId = !empty($_POST['id_cliente']) ? intval($_POST['id_cliente']) : null;
    if ($customerId !== null) {
        $stmtCheck = $mysql->prepare("SELECT id FROM clientes WHERE id = ? AND empresa_id = ?");
        $stmtCheck->bind_param("ii", $customerId, $_SESSION['empresa_id']);
        $stmtCheck->execute();
        if (!$stmtCheck->get_result()->fetch_assoc()) $customerId = null;
    }
    $description = trim($_POST['descricao'] ?? '');
    $amount = (float)str_replace(',', '.', str_replace('.', '', $_POST['valor'] ?? '0'));
    $dueDate = $_POST['vencimento'] ?? '';

    if ($description === '' || $amount <= 0 || $dueDate === '') {
        $error = 'Preencha descrição, valor e vencimento corretamente.';
    } else {
        $stmt = $mysql->prepare("INSERT INTO contas_receber (id_cliente, descricao, valor, data_vencimento, status, usuario_id, empresa_id) VALUES (?, ?, ?, ?, 'Pendente', ?, ?)");
        $stmt->bind_param("isdsii", $customerId, $description, $amount, $dueDate, $_SESSION['id'], $_SESSION['empresa_id']);
        $stmt->execute();
        header("Location: contas_receber.php?sucesso=1");
        exit;
    }
}

$filter = $_GET['status'] ?? 'Pendente';
$companyId = (int)$_SESSION['empresa_id'];
$where = "WHERE cr.empresa_id = $companyId";
if ($filter === 'Pendente') $where .= " AND cr.status = 'Pendente'";
elseif ($filter === 'Recebido') $where .= " AND cr.status = 'Recebido'";
elseif ($filter === 'Atrasado') $where .= " AND cr.status = 'Pendente' AND cr.data_vencimento < CURDATE()";

$result = $mysql->query("SELECT cr.*, c.nome as cliente_nome FROM contas_receber cr
                       LEFT JOIN clientes c ON cr.id_cliente = c.id AND c.empresa_id = cr.empresa_id
                       $where
                       ORDER BY cr.data_vencimento ASC");

$summaryResult = $mysql->query("SELECT
    SUM(CASE WHEN status = 'Pendente' THEN valor ELSE 0 END) as total_pendente,
    SUM(CASE WHEN status = 'Pendente' AND data_vencimento < CURDATE() THEN valor ELSE 0 END) as total_atrasado,
    SUM(CASE WHEN status = 'Recebido' AND MONTH(data_recebimento) = MONTH(CURDATE()) AND YEAR(data_recebimento) = YEAR(CURDATE()) THEN valor ELSE 0 END) as total_recebido_mes
    FROM contas_receber WHERE empresa_id = $companyId");
$summary = $summaryResult->fetch_assoc();

$customers = $mysql->query("SELECT id, nome FROM clientes WHERE empresa_id = $companyId ORDER BY nome ASC");
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contas a Receber - NexusFlow</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/estoque_lista.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<div class="container" style="display:flex;">
    <?php include 'include/sidebar.php'; ?>

    <div class="conteudo">
        <div class="header-estoque">
            <div class="title-group">
                <h1><i class="bi bi-arrow-down-circle"></i> Contas a Receber</h1>
                <p>Vendas a prazo (fiado) e lançamentos manuais de clientes</p>
            </div>
        </div>

        <?php if (isset($_GET['sucesso'])): ?>
            <script>Swal.fire({icon:'success', title:'Salvo!', timer:1500, showConfirmButton:false});</script>
        <?php endif; ?>

        <div class="dashboard-grid" style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:15px; margin-bottom:20px;">
            <div class="card-erp"><span style="font-size:12px; color:#64748b;">TOTAL A RECEBER</span><h3 style="margin:5px 0; color:#1e293b;">R$ <?= number_format($summary['total_pendente'] ?? 0, 2, ',', '.') ?></h3></div>
            <div class="card-erp"><span style="font-size:12px; color:#64748b;">TOTAL ATRASADO</span><h3 style="margin:5px 0; color:#ef4444;">R$ <?= number_format($summary['total_atrasado'] ?? 0, 2, ',', '.') ?></h3></div>
            <div class="card-erp"><span style="font-size:12px; color:#64748b;">RECEBIDO ESTE MÊS</span><h3 style="margin:5px 0; color:#10b981;">R$ <?= number_format($summary['total_recebido_mes'] ?? 0, 2, ',', '.') ?></h3></div>
        </div>

        <div class="card-erp" style="max-width:700px;">
            <h3 style="margin-bottom:15px;">Novo Lançamento</h3>
            <?php if ($error): ?><p style="color:#dc2626;"><?= htmlspecialchars($error) ?></p><?php endif; ?>
            <form method="post">
                <?php csrf_field(); ?>
                <div class="row" style="display:flex; gap:10px; flex-wrap:wrap;">
                    <div style="flex:2; min-width:180px;">
                        <label>Cliente</label>
                        <select name="id_cliente" class="input-erp" style="width:100%;">
                            <option value="">Sem cliente vinculado</option>
                            <?php while ($c = $customers->fetch_assoc()): ?>
                                <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['nome']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div style="flex:2; min-width:180px;"><label>Descrição</label><input type="text" name="descricao" class="input-erp" required style="width:100%;"></div>
                    <div style="flex:1; min-width:120px;"><label>Valor (R$)</label><input type="text" name="valor" class="input-erp money-mask" value="0,00" required style="width:100%;"></div>
                    <div style="flex:1; min-width:150px;"><label>Vencimento</label><input type="date" name="vencimento" class="input-erp" required style="width:100%;"></div>
                    <div style="display:flex; align-items:flex-end;"><button type="submit" name="novo_lancamento" value="1" class="btn-primary">Lançar</button></div>
                </div>
            </form>
        </div>

        <div class="card-erp">
            <div class="filter-bar" style="display:flex; gap:10px; margin-bottom:15px;">
                <a href="?status=Pendente" class="btn-filtrar" style="<?= $filter==='Pendente'?'font-weight:bold;':'' ?>">Pendentes</a>
                <a href="?status=Atrasado" class="btn-filtrar" style="<?= $filter==='Atrasado'?'font-weight:bold;':'' ?>">Atrasadas</a>
                <a href="?status=Recebido" class="btn-filtrar" style="<?= $filter==='Recebido'?'font-weight:bold;':'' ?>">Recebidas</a>
                <a href="?status=Todas" class="btn-filtrar" style="<?= $filter==='Todas'?'font-weight:bold;':'' ?>">Todas</a>
            </div>

            <div class="table-responsive">
                <table class="table-erp">
                    <thead><tr><th>Cliente</th><th>Descrição</th><th>Vencimento</th><th>Valor</th><th>Status</th><th>Ações</th></tr></thead>
                    <tbody>
                        <?php if ($result->num_rows > 0): ?>
                            <?php while ($row = $result->fetch_assoc()):
                                $isOverdue = $row['status'] === 'Pendente' && strtotime($row['data_vencimento']) < strtotime(date('Y-m-d'));
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($row['cliente_nome'] ?? '—') ?></td>
                                <td><?= htmlspecialchars($row['descricao']) ?></td>
                                <td class="<?= $isOverdue ? 'txt-danger txt-bold' : '' ?>"><?= date('d/m/Y', strtotime($row['data_vencimento'])) ?><?= $isOverdue ? ' <i class="bi bi-exclamation-triangle"></i>' : '' ?></td>
                                <td class="txt-bold">R$ <?= number_format($row['valor'], 2, ',', '.') ?></td>
                                <td><span class="status-dot <?= $row['status']==='Recebido'?'status-active':($isOverdue?'status-inactive':'') ?>"><?= strtoupper($isOverdue ? 'ATRASADO' : $row['status']) ?></span></td>
                                <td class="actions-cell">
                                    <?php if ($row['status'] === 'Pendente'): ?>
                                        <button class="btn-primary" style="padding:6px 12px; font-size:12px;" onclick="settleAccount(<?= (int)$row['id'] ?>)">Dar baixa</button>
                                    <?php else: ?>
                                        <small>Recebido em <?= $row['data_recebimento'] ? date('d/m/Y', strtotime($row['data_recebimento'])) : '-' ?></small>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="empty-state">Nenhuma conta encontrada.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function settleAccount(id) {
    Swal.fire({
        title: 'Confirmar recebimento?',
        text: 'Isso marcará a conta como recebida.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sim, foi recebido',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            fetch('api/baixar_conta_receber.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN },
                body: JSON.stringify({ id })
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) location.reload();
                else Swal.fire('Erro', data.message || 'Não foi possível dar baixa.', 'error');
            })
            .catch(() => Swal.fire('Erro', 'Falha na conexão.', 'error'));
        }
    });
}
</script>
</body>
</html>
