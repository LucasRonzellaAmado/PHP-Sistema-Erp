<?php
require_once 'include/auth.php';

$error = '';
$success = false;
$canChangePassword = in_array(strtolower($_SESSION['nivel'] ?? ''), ['admin', 'gerente'], true);

$stmt = $mysql->prepare("SELECT id, usuario, nome, senha, nivel FROM usuarios WHERE id = ?");
$stmt->bind_param("i", $_SESSION['id']);
$stmt->execute();
$currentUser = $stmt->get_result()->fetch_assoc();

if ($canChangePassword && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify_form();

    $currentPassword = $_POST['senha_atual'] ?? '';
    $newPassword = $_POST['nova_senha'] ?? '';
    $newPasswordConfirm = $_POST['nova_senha_confirma'] ?? '';

    if (!password_matches($currentPassword, $currentUser['senha'])) {
        $error = 'Senha atual incorreta.';
    } elseif ($policyError = password_policy_error($newPassword)) {
        $error = $policyError;
    } elseif ($newPassword !== $newPasswordConfirm) {
        $error = 'As senhas não conferem.';
    } else {
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmtUpdate = $mysql->prepare("UPDATE usuarios SET senha = ? WHERE id = ?");
        $stmtUpdate->bind_param("si", $hash, $_SESSION['id']);
        $stmtUpdate->execute();
        audit_log($mysql, 'senha_alterada', 'usuarios', $_SESSION['id']);
        $success = true;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Meu Perfil - NexusFlow</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/estoque_edit.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<div class="container" style="display:flex;">
    <?php include 'include/sidebar.php'; ?>
    <div class="conteudo">
        <div class="header-edit">
            <h2><i class="bi bi-person-circle"></i> Meu Perfil</h2>
        </div>

        <?php if ($success): ?>
            <script>Swal.fire({icon:'success', title:'Senha alterada!', text:'Sua senha foi atualizada com sucesso.', timer:2500, showConfirmButton:false});</script>
        <?php endif; ?>

        <div class="card-erp" style="max-width:500px;">
            <p><strong>Login:</strong> <?= htmlspecialchars($currentUser['usuario']) ?></p>
            <p><strong>Nome:</strong> <?= htmlspecialchars($currentUser['nome']) ?></p>
            <p><strong>Nível:</strong> <?= htmlspecialchars(ucfirst($currentUser['nivel'])) ?></p>
        </div>

        <?php if ($canChangePassword): ?>
        <div class="card-erp" style="max-width:500px;">
            <h3 style="margin-bottom:15px;">Alterar Senha</h3>

            <?php if ($error): ?>
                <p style="color:#dc2626;"><?= htmlspecialchars($error) ?></p>
            <?php endif; ?>

            <form method="post">
                <?php csrf_field(); ?>
                <div class="grid-form" style="grid-template-columns: 1fr;">
                    <div><label>SENHA ATUAL</label><input type="password" name="senha_atual" class="input-erp" required autocomplete="current-password"></div>
                    <div><label>NOVA SENHA (mín. <?= MIN_PASSWORD_LENGTH ?> caracteres)</label><input type="password" name="nova_senha" class="input-erp" required minlength="<?= MIN_PASSWORD_LENGTH ?>" autocomplete="new-password"></div>
                    <div><label>CONFIRMAR NOVA SENHA</label><input type="password" name="nova_senha_confirma" class="input-erp" required minlength="<?= MIN_PASSWORD_LENGTH ?>" autocomplete="new-password"></div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn-save">ALTERAR SENHA</button>
                </div>
            </form>
        </div>
        <?php else: ?>
        <div class="card-erp" style="max-width:500px;">
            <p style="color:#64748b;">Sua senha só pode ser alterada por um gerente ou administrador. Fale com um deles se precisar trocá-la.</p>
        </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
