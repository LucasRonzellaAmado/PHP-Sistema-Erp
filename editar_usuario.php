<?php
require_once 'include/auth.php';

$myRole = strtolower($_SESSION['nivel'] ?? '');
if (!in_array($myRole, ['admin', 'gerente'], true)) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}
$isAdmin = $myRole === 'admin';

// Managers may promote up to manager, never to admin (privilege escalation guard).
$VALID_ROLES = $isAdmin ? ['admin', 'gerente', 'vendedor', 'caixa', 'estoque', 'entregador'] : ['gerente', 'vendedor', 'caixa', 'estoque', 'entregador'];

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    header("Location: usuarios.php");
    exit;
}

$stmt = $mysql->prepare("SELECT id, usuario, nome, nivel, status FROM usuarios WHERE id = ? AND empresa_id = ?");
$stmt->bind_param("ii", $id, $_SESSION['empresa_id']);
$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();

if (!$data) {
    header("Location: usuarios.php?erro=nao_encontrado");
    exit;
}

// Only admins can edit admin accounts.
if (!$isAdmin && strtolower($data['nivel']) === 'admin') {
    header("Location: usuarios.php?erro=sem_permissao");
    exit;
}

$error = '';
$isSelf = ($id == $_SESSION['id']);
$originalRole = strtolower($data['nivel']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify_form();

    $name = trim($_POST['nome'] ?? '');
    $newRole = in_array($_POST['nivel'] ?? '', $VALID_ROLES, true) ? $_POST['nivel'] : $data['nivel'];
    $updatedStatus = ($_POST['status'] ?? '1') === '1' ? '1' : '0';
    $newPassword = $_POST['nova_senha'] ?? '';
    $newPasswordConfirm = $_POST['nova_senha_confirma'] ?? '';

    // Users cannot demote or deactivate themselves (lockout guard).
    if ($isSelf && (strtolower($newRole) !== $originalRole || $updatedStatus !== '1')) {
        $error = 'Você não pode alterar seu próprio nível de acesso ou se desativar.';
    } elseif ($name === '') {
        $error = 'Informe o nome.';
    } elseif ($newPassword !== '' && ($policyError = password_policy_error($newPassword))) {
        $error = $policyError;
    } elseif ($newPassword !== $newPasswordConfirm) {
        $error = 'As senhas não conferem.';
    } else {
        if ($newPassword !== '') {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmtUser = $mysql->prepare("UPDATE usuarios SET nome = ?, nivel = ?, status = ?, senha = ? WHERE id = ? AND empresa_id = ?");
            $stmtUser->bind_param("ssssii", $name, $newRole, $updatedStatus, $hash, $id, $_SESSION['empresa_id']);
        } else {
            $stmtUser = $mysql->prepare("UPDATE usuarios SET nome = ?, nivel = ?, status = ? WHERE id = ? AND empresa_id = ?");
            $stmtUser->bind_param("sssii", $name, $newRole, $updatedStatus, $id, $_SESSION['empresa_id']);
        }

        if ($stmtUser->execute()) {
            $detail = "nome: $name, nível: $newRole, status: $updatedStatus" . ($newPassword !== '' ? ' (senha redefinida)' : '');
            audit_log($mysql, 'editar_usuario', 'usuarios', $id, $detail);
            header("Location: usuarios.php?sucesso=1");
            exit;
        }
        $error = 'Erro ao salvar alterações.';
        error_log("[user] Update failed: " . $mysql->error);
    }

    $data['nome'] = $name;
    $data['nivel'] = $newRole;
    $data['status'] = $updatedStatus;
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar Usuário - NexusFlow</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/estoque_edit.css">
</head>
<body>
<div class="container" style="display:flex;">
    <?php include 'include/sidebar.php'; ?>
    <div class="conteudo">
        <div class="header-edit">
            <h2><i class="bi bi-pencil-square"></i> Editando: <?= htmlspecialchars($data['nome']) ?></h2>
            <a href="usuarios.php" class="btn-voltar"><i class="bi bi-arrow-left"></i> Voltar</a>
        </div>

        <div class="card-erp" style="max-width:600px;">
            <?php if ($error): ?>
                <p style="color:#dc2626;"><?= htmlspecialchars($error) ?></p>
            <?php endif; ?>
            <?php if ($isSelf): ?>
                <p style="color:#64748b; font-size:13px;">Você está editando a sua própria conta — não é possível alterar seu nível de acesso nem se desativar por aqui.</p>
            <?php endif; ?>

            <form method="post">
                <?php csrf_field(); ?>
                <div class="grid-form">
                    <div><label>LOGIN</label><input type="text" class="input-erp" value="<?= htmlspecialchars($data['usuario']) ?>" disabled></div>
                    <div><label>NOME COMPLETO *</label><input type="text" name="nome" class="input-erp" required value="<?= htmlspecialchars($data['nome']) ?>"></div>
                    <div>
                        <label>NÍVEL DE ACESSO</label>
                        <select name="nivel" class="input-erp" <?= $isSelf ? 'disabled' : '' ?>>
                            <?php
                            $roleOptions = ['vendedor' => 'Vendedor', 'caixa' => 'Caixa', 'estoque' => 'Estoque', 'entregador' => 'Entregador', 'gerente' => 'Gerente'];
                            if ($isAdmin) $roleOptions['admin'] = 'Administrador';
                            foreach ($roleOptions as $val => $label): ?>
                                <option value="<?= $val ?>" <?= strtolower($data['nivel']) === $val ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($isSelf): ?><input type="hidden" name="nivel" value="<?= htmlspecialchars($originalRole) ?>"><?php endif; ?>
                    </div>
                    <div>
                        <label>STATUS</label>
                        <select name="status" class="input-erp" <?= $isSelf ? 'disabled' : '' ?>>
                            <option value="1" <?= (string)$data['status'] === '1' ? 'selected' : '' ?>>ATIVO</option>
                            <option value="0" <?= (string)$data['status'] === '0' ? 'selected' : '' ?>>INATIVO</option>
                        </select>
                        <?php if ($isSelf): ?><input type="hidden" name="status" value="1"><?php endif; ?>
                    </div>
                    <div><label>NOVA SENHA (deixe em branco para não alterar)</label><input type="password" name="nova_senha" class="input-erp" minlength="<?= MIN_PASSWORD_LENGTH ?>" autocomplete="new-password"></div>
                    <div><label>CONFIRMAR NOVA SENHA</label><input type="password" name="nova_senha_confirma" class="input-erp" minlength="<?= MIN_PASSWORD_LENGTH ?>" autocomplete="new-password"></div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-save">SALVAR ALTERAÇÕES</button>
                </div>
            </form>
        </div>
    </div>
</div>
</body>
</html>
