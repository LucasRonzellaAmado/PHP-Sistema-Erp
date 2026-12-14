<?php
require_once 'include/auth.php';

$myRole = strtolower($_SESSION['nivel'] ?? '');
if (!in_array($myRole, ['admin', 'gerente'], true)) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}
$isAdmin = $myRole === 'admin';

// Managers may create any role except admin (privilege escalation guard).
$VALID_ROLES = $isAdmin ? ['admin', 'gerente', 'vendedor', 'caixa', 'estoque', 'entregador'] : ['gerente', 'vendedor', 'caixa', 'estoque', 'entregador'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify_form();

    $login = trim($_POST['usuario'] ?? '');
    $name = trim($_POST['nome'] ?? '');
    $password = $_POST['senha'] ?? '';
    $passwordConfirm = $_POST['senha_confirma'] ?? '';
    $newRole = in_array($_POST['nivel'] ?? '', $VALID_ROLES, true) ? $_POST['nivel'] : 'vendedor';

    if ($login === '' || $name === '') {
        $error = 'Preencha o login e o nome.';
    } elseif ($policyError = password_policy_error($password)) {
        $error = $policyError;
    } elseif ($password !== $passwordConfirm) {
        $error = 'As senhas não conferem.';
    } else {
        $stmtCheck = $mysql->prepare("SELECT id FROM usuarios WHERE usuario = ?");
        $stmtCheck->bind_param("s", $login);
        $stmtCheck->execute();

        if ($stmtCheck->get_result()->fetch_assoc()) {
            header("Location: usuarios.php?erro=usuario_existe");
            exit;
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $mysql->prepare("INSERT INTO usuarios (usuario, senha, nome, nivel, status, empresa_id) VALUES (?, ?, ?, ?, 1, ?)");
        $stmt->bind_param("ssssi", $login, $hash, $name, $newRole, $_SESSION['empresa_id']);

        if ($stmt->execute()) {
            audit_log($mysql, 'criar_usuario', 'usuarios', $mysql->insert_id, "Login: $login, nível: $newRole");
            header("Location: usuarios.php?sucesso=1");
            exit;
        }
        $error = 'Erro ao salvar usuário.';
        error_log("[user] Insert failed: " . $mysql->error);
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Novo Usuário - NexusFlow</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/estoque_edit.css">
</head>
<body>
<div class="container" style="display:flex;">
    <?php include 'include/sidebar.php'; ?>
    <div class="conteudo">
        <div class="header-edit">
            <h2><i class="bi bi-person-plus"></i> Novo Usuário</h2>
            <a href="usuarios.php" class="btn-voltar"><i class="bi bi-arrow-left"></i> Voltar</a>
        </div>

        <div class="card-erp" style="max-width:600px;">
            <?php if ($error): ?>
                <p style="color:#dc2626;"><?= htmlspecialchars($error) ?></p>
            <?php endif; ?>

            <form method="post">
                <?php csrf_field(); ?>
                <div class="grid-form">
                    <div><label>LOGIN *</label><input type="text" name="usuario" class="input-erp" required autocomplete="off" value="<?= htmlspecialchars($_POST['usuario'] ?? '') ?>"></div>
                    <div><label>NOME COMPLETO *</label><input type="text" name="nome" class="input-erp" required value="<?= htmlspecialchars($_POST['nome'] ?? '') ?>"></div>
                    <div>
                        <label>NÍVEL DE ACESSO *</label>
                        <select name="nivel" class="input-erp">
                            <option value="vendedor">Vendedor</option>
                            <option value="caixa">Caixa</option>
                            <option value="estoque">Estoque</option>
                            <option value="entregador">Entregador</option>
                            <option value="gerente">Gerente</option>
                            <?php if ($isAdmin): ?>
                                <option value="admin">Administrador</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div><label>SENHA * (mín. <?= MIN_PASSWORD_LENGTH ?> caracteres)</label><input type="password" name="senha" class="input-erp" required minlength="<?= MIN_PASSWORD_LENGTH ?>" autocomplete="new-password"></div>
                    <div><label>CONFIRMAR SENHA *</label><input type="password" name="senha_confirma" class="input-erp" required minlength="<?= MIN_PASSWORD_LENGTH ?>" autocomplete="new-password"></div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-save">CADASTRAR USUÁRIO</button>
                </div>
            </form>
        </div>
    </div>
</div>
</body>
</html>
