<?php
require_once 'include/auth.php';

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'estoque', 'admin'])) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nova_categoria'])) {
    csrf_verify_form();

    $name = trim($_POST['nome'] ?? '');
    if ($name === '') {
        $error = 'Informe o nome da categoria.';
    } else {
        $stmt = $mysql->prepare("INSERT INTO categorias (nome, status, empresa_id) VALUES (?, 1, ?)");
        $stmt->bind_param("si", $name, $_SESSION['empresa_id']);
        if (!$stmt->execute()) {
            $error = ($mysql->errno === 1062) ? 'Já existe uma categoria com esse nome.' : 'Erro ao salvar categoria.';
        } else {
            audit_log($mysql, 'categoria_criada', 'categorias', $mysql->insert_id, "Nome: $name");
            header("Location: categorias.php?sucesso=1");
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['editar_id'])) {
    csrf_verify_form();

    $id = intval($_POST['editar_id']);
    $name = trim($_POST['nome_edit'] ?? '');
    $status = ($_POST['status_edit'] ?? '1') === '1' ? 1 : 0;

    if ($name !== '') {
        $stmt = $mysql->prepare("UPDATE categorias SET nome = ?, status = ? WHERE id = ? AND empresa_id = ?");
        $stmt->bind_param("siii", $name, $status, $id, $_SESSION['empresa_id']);
        if ($stmt->execute()) {
            audit_log($mysql, 'categoria_editada', 'categorias', $id, "Nome: $name, status: $status");
        }
    }
    header("Location: categorias.php?sucesso=1");
    exit;
}

$stmtList = $mysql->prepare("SELECT id, nome, status FROM categorias WHERE empresa_id = ? ORDER BY nome ASC");
$stmtList->bind_param("i", $_SESSION['empresa_id']);
$stmtList->execute();
$result = $stmtList->get_result();
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Categorias - NexusFlow</title>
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
                <h1><i class="bi bi-tags"></i> Categorias de Produtos</h1>
                <p>Cadastro mestre usado no estoque, orçamentos e vendas</p>
            </div>
        </div>

        <?php if (isset($_GET['sucesso'])): ?>
            <script>Swal.fire({icon:'success', title:'Salvo!', timer:1500, showConfirmButton:false});</script>
        <?php endif; ?>

        <div class="card-erp" style="max-width:500px;">
            <h3 style="margin-bottom:15px;">Nova Categoria</h3>
            <?php if ($error): ?><p style="color:#dc2626;"><?= htmlspecialchars($error) ?></p><?php endif; ?>
            <form method="post" style="display:flex; gap:10px;">
                <?php csrf_field(); ?>
                <input type="text" name="nome" class="input-erp" placeholder="Nome da categoria" required style="flex:1;">
                <button type="submit" name="nova_categoria" value="1" class="btn-primary">Adicionar</button>
            </form>
        </div>

        <div class="card-erp">
            <div class="table-responsive">
                <table class="table-erp">
                    <thead><tr><th>Nome</th><th>Status</th><th>Ações</th></tr></thead>
                    <tbody>
                        <?php if ($result->num_rows > 0): ?>
                            <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td><?= htmlspecialchars($row['nome']) ?></td>
                                <td><span class="status-dot <?= $row['status'] ? 'status-active' : 'status-inactive' ?>"><?= $row['status'] ? 'ATIVO' : 'INATIVO' ?></span></td>
                                <td class="actions-cell">
                                    <button class="btn-edit" title="Editar" onclick='openEditModal(<?= json_encode(["id"=>$row["id"],"nome"=>$row["nome"],"status"=>$row["status"]]) ?>)'><i class="bi bi-pencil"></i></button>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="3" class="empty-state">Nenhuma categoria cadastrada.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div id="modalEdicao" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.4); align-items:center; justify-content:center; z-index:9999;">
    <div style="background:#fff; padding:25px; border-radius:12px; width:100%; max-width:400px;">
        <h3 style="margin-bottom:15px;">Editar Categoria</h3>
        <form method="post" id="formEdicao">
            <?php csrf_field(); ?>
            <input type="hidden" name="editar_id" id="edit_id">
            <div style="margin-bottom:10px;"><label>Nome</label><input type="text" name="nome_edit" id="edit_nome" class="input-erp" required style="width:100%;"></div>
            <div style="margin-bottom:15px;">
                <label>Status</label>
                <select name="status_edit" id="edit_status" class="input-erp" style="width:100%;">
                    <option value="1">ATIVO</option>
                    <option value="0">INATIVO</option>
                </select>
            </div>
            <div style="display:flex; gap:10px;">
                <button type="button" onclick="closeEditModal()" class="btn-voltar" style="flex:1;">Cancelar</button>
                <button type="submit" class="btn-save" style="flex:1;">Salvar</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditModal(item) {
    document.getElementById('edit_id').value = item.id;
    document.getElementById('edit_nome').value = item.nome;
    document.getElementById('edit_status').value = item.status ? '1' : '0';
    document.getElementById('modalEdicao').style.display = 'flex';
}
function closeEditModal() {
    document.getElementById('modalEdicao').style.display = 'none';
}
</script>
</body>
</html>
