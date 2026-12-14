<?php
require_once 'include/auth.php';

if (!isset($_SESSION['nivel']) || !in_array(strtolower($_SESSION['nivel']), ['admin', 'gerente'], true)) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

$actionFilter = $_GET['acao'] ?? '';
$userFilter = isset($_GET['usuario_id']) ? intval($_GET['usuario_id']) : 0;
$page = max(1, intval($_GET['pagina'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

$where = ['empresa_id = ?'];
$params = [$_SESSION['empresa_id']];
$types = 'i';

if ($actionFilter !== '') {
    $where[] = "acao = ?";
    $params[] = $actionFilter;
    $types .= 's';
}
if ($userFilter > 0) {
    $where[] = "usuario_id = ?";
    $params[] = $userFilter;
    $types .= 'i';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmtCount = $mysql->prepare("SELECT COUNT(*) as total FROM log_auditoria $whereSql");
if ($params) $stmtCount->bind_param($types, ...$params);
$stmtCount->execute();
$totalRows = $stmtCount->get_result()->fetch_assoc()['total'];
$totalPages = max(1, ceil($totalRows / $perPage));

$sql = "SELECT * FROM log_auditoria $whereSql ORDER BY data_hora DESC LIMIT ? OFFSET ?";
$stmt = $mysql->prepare($sql);
$pagedParams = $params;
$pagedParams[] = $perPage;
$pagedParams[] = $offset;
$stmt->bind_param($types . 'ii', ...$pagedParams);
$stmt->execute();
$result = $stmt->get_result();

$actions = $mysql->query("SELECT DISTINCT acao FROM log_auditoria WHERE empresa_id = " . (int)$_SESSION['empresa_id'] . " ORDER BY acao ASC");
$users = $mysql->query("SELECT id, nome FROM usuarios WHERE empresa_id = " . (int)$_SESSION['empresa_id'] . " ORDER BY nome ASC");
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Auditoria - NexusFlow</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/estoque_lista.css">
</head>
<body>
<div class="container" style="display:flex;">
    <?php include 'include/sidebar.php'; ?>

    <div class="conteudo">
        <div class="header-estoque">
            <div class="title-group">
                <h1><i class="bi bi-shield-check"></i> Log de Auditoria</h1>
                <p>Registro de ações sensíveis: login, vendas, financeiro, cadastros</p>
            </div>
        </div>

        <div class="card-erp">
            <form method="GET" style="display:flex; gap:10px; margin-bottom:15px; flex-wrap:wrap;">
                <select name="acao" class="input-erp">
                    <option value="">Todas as ações</option>
                    <?php while ($a = $actions->fetch_assoc()): ?>
                        <option value="<?= htmlspecialchars($a['acao']) ?>" <?= $actionFilter === $a['acao'] ? 'selected' : '' ?>><?= htmlspecialchars($a['acao']) ?></option>
                    <?php endwhile; ?>
                </select>
                <select name="usuario_id" class="input-erp">
                    <option value="">Todos os usuários</option>
                    <?php while ($u = $users->fetch_assoc()): ?>
                        <option value="<?= (int)$u['id'] ?>" <?= $userFilter === (int)$u['id'] ? 'selected' : '' ?>><?= htmlspecialchars($u['nome']) ?></option>
                    <?php endwhile; ?>
                </select>
                <button type="submit" class="btn-filtrar">Filtrar</button>
            </form>

            <div class="table-responsive">
                <table class="table-erp">
                    <thead><tr><th>Data/Hora</th><th>Usuário</th><th>Ação</th><th>Entidade</th><th>Detalhes</th><th>IP</th></tr></thead>
                    <tbody>
                        <?php if ($result->num_rows > 0): ?>
                            <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td><?= date('d/m/Y H:i:s', strtotime($row['data_hora'])) ?></td>
                                <td><?= htmlspecialchars($row['usuario_nome'] ?? 'Sistema') ?></td>
                                <td><span class="badge-categoria"><?= htmlspecialchars($row['acao']) ?></span></td>
                                <td><?= htmlspecialchars($row['entidade'] ?? '') ?><?= $row['entidade_id'] ? ' #' . (int)$row['entidade_id'] : '' ?></td>
                                <td><?= htmlspecialchars($row['detalhes'] ?? '') ?></td>
                                <td><small><?= htmlspecialchars($row['ip'] ?? '') ?></small></td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="empty-state">Nenhum registro encontrado.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:15px;">
                <small>Página <?= $page ?> de <?= $totalPages ?> (<?= $totalRows ?> registros)</small>
                <div style="display:flex; gap:10px;">
                    <?php if ($page > 1): ?>
                        <a href="?pagina=<?= $page - 1 ?>&acao=<?= urlencode($actionFilter) ?>&usuario_id=<?= $userFilter ?>" class="btn-voltar"><i class="bi bi-arrow-left"></i> Anterior</a>
                    <?php endif; ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="?pagina=<?= $page + 1 ?>&acao=<?= urlencode($actionFilter) ?>&usuario_id=<?= $userFilter ?>" class="btn-voltar">Próxima <i class="bi bi-arrow-right"></i></a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
