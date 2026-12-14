<?php
require_once 'include/auth.php';

if (strtolower($_SESSION['nivel'] ?? '') !== 'super_admin') {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nova_empresa'])) {
    csrf_verify_form();

    $tradeName = trim($_POST['nome_fantasia'] ?? '');
    $legalName = trim($_POST['razao_social'] ?? '');
    $cnpj = trim($_POST['cnpj'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['telefone'] ?? '');
    $address = trim($_POST['endereco'] ?? '');
    $city = trim($_POST['cidade'] ?? '');
    $state = trim($_POST['estado'] ?? '');

    $adminName = trim($_POST['admin_nome'] ?? '');
    $adminLogin = trim($_POST['admin_usuario'] ?? '');
    $adminPassword = $_POST['admin_senha'] ?? '';
    $adminPasswordConfirm = $_POST['admin_senha_confirma'] ?? '';

    if ($tradeName === '' || $adminName === '' || $adminLogin === '') {
        $error = 'Preencha ao menos o nome da empresa e o nome/login do administrador.';
    } elseif ($policyError = password_policy_error($adminPassword)) {
        $error = $policyError;
    } elseif ($adminPassword !== $adminPasswordConfirm) {
        $error = 'As senhas não conferem.';
    } else {
        $stmtCheck = $mysql->prepare("SELECT id FROM usuarios WHERE usuario = ?");
        $stmtCheck->bind_param("s", $adminLogin);
        $stmtCheck->execute();

        if ($stmtCheck->get_result()->fetch_assoc()) {
            $error = 'Já existe um usuário com esse login em alguma empresa. Escolha outro.';
        } else {
            // Fail fast instead of hanging for the default 50 s when a table is locked.
            try { $mysql->query("SET SESSION innodb_lock_wait_timeout = 10"); } catch (Throwable $e) { }

            $mysql->begin_transaction();

            try {
                $cnpjOrNull = $cnpj !== '' ? $cnpj : null;
                $stmtCompany = $mysql->prepare("INSERT INTO empresas (nome_fantasia, razao_social, cnpj, email, telefone, endereco, cidade, estado, status)
                                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Ativo')");
                $stmtCompany->bind_param("ssssssss", $tradeName, $legalName, $cnpjOrNull, $email, $phone, $address, $city, $state);
                if (!$stmtCompany->execute()) {
                    throw new Exception($mysql->errno === 1062 ? 'Já existe uma empresa com esse CNPJ.' : 'Erro ao criar empresa.');
                }
                $newCompanyId = $mysql->insert_id;

                $hash = password_hash($adminPassword, PASSWORD_DEFAULT);
                $stmtUser = $mysql->prepare("INSERT INTO usuarios (usuario, senha, nome, nivel, status, empresa_id) VALUES (?, ?, ?, 'admin', 1, ?)");
                $stmtUser->bind_param("sssi", $adminLogin, $hash, $adminName, $newCompanyId);
                if (!$stmtUser->execute()) {
                    throw new Exception('Erro ao criar o usuário administrador.');
                }

                $stmtPaymentMethod = $mysql->prepare("INSERT INTO formas_pagamento (nome, permite_prazo, empresa_id) VALUES (?, ?, ?)");
                foreach ([['Dinheiro', 0], ['Pix', 0], ['Cartão Débito', 0], ['Cartão Crédito', 0], ['Fiado', 1]] as $fp) {
                    $stmtPaymentMethod->bind_param("sii", $fp[0], $fp[1], $newCompanyId);
                    if (!$stmtPaymentMethod->execute()) {
                        throw new Exception('Erro ao criar formas de pagamento padrão.');
                    }
                }

                $stmtCustomer = $mysql->prepare("INSERT INTO clientes (nome, tipo_pessoa, empresa_id) VALUES ('Consumidor Final', 'PF', ?)");
                $stmtCustomer->bind_param("i", $newCompanyId);
                if (!$stmtCustomer->execute()) {
                    throw new Exception('Erro ao criar cliente padrão.');
                }
                $walkInCustomerId = $mysql->insert_id;

                $stmtUpdate = $mysql->prepare("UPDATE empresas SET cliente_avulso_id = ? WHERE id = ?");
                $stmtUpdate->bind_param("ii", $walkInCustomerId, $newCompanyId);
                if (!$stmtUpdate->execute()) {
                    throw new Exception('Erro ao vincular o cliente padrão à empresa.');
                }

                $mysql->commit();
                audit_log($mysql, 'criar_empresa', 'empresas', $newCompanyId, "Empresa: $tradeName, admin: $adminLogin");
                header("Location: empresas.php?sucesso=1");
                exit;
            } catch (Throwable $e) {
                $mysql->rollback();
                error_log("[company] Creation rolled back: " . $e->getMessage());
                if ($e instanceof mysqli_sql_exception) {
                    // Show only the error code to the user; the full message goes to the PHP error log.
                    $error = $e->getCode() == 1062
                        ? 'Já existe um registro com esses dados (CNPJ, login ou forma de pagamento duplicada). Rode a migration 007 se o erro persistir.'
                        : 'Erro do banco ao criar a empresa (código ' . (int)$e->getCode() . '). Veja o log de erros do PHP.';
                } elseif ($e instanceof Error) {
                    $error = 'Erro interno ao criar a empresa. Veja o log de erros do PHP.';
                } else {
                    $error = $e->getMessage();
                }
            }
        }
    }
}

$companies = $mysql->query("SELECT id, nome_fantasia, razao_social, cnpj, email, status, data_criacao FROM empresas ORDER BY nome_fantasia ASC");
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Empresas - NexusFlow</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/estoque_lista.css">
    <link rel="stylesheet" href="assents/estoque_edit.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<div class="container" style="display:flex;">
    <?php include 'include/sidebar.php'; ?>

    <div class="conteudo">
        <div class="header-estoque">
            <div class="title-group">
                <h1><i class="bi bi-buildings"></i> Empresas</h1>
                <p>Cada empresa cadastrada aqui enxerga só os próprios dados — nenhuma vê a outra</p>
            </div>
        </div>

        <?php if (isset($_GET['sucesso'])): ?>
            <script>Swal.fire({icon:'success', title:'Salvo!', timer:1500, showConfirmButton:false});</script>
        <?php endif; ?>

        <div class="card-erp" style="max-width:700px;">
            <h3 style="margin-bottom:15px;">Nova Empresa</h3>
            <?php if ($error): ?><p style="color:#dc2626;"><?= htmlspecialchars($error) ?></p><?php endif; ?>

            <form method="post" onsubmit="const b=this.querySelector('button[type=submit]'); setTimeout(()=>{b.disabled=true; b.textContent='CADASTRANDO...';},0);">
                <?php csrf_field(); ?>
                <div class="grid-form">
                    <div class="section-title">Dados da Empresa</div>
                    <div><label>NOME FANTASIA *</label><input type="text" name="nome_fantasia" class="input-erp" required></div>
                    <div><label>RAZÃO SOCIAL</label><input type="text" name="razao_social" class="input-erp"></div>
                    <div><label>CNPJ</label><input type="text" name="cnpj" class="input-erp"></div>
                    <div><label>EMAIL</label><input type="email" name="email" class="input-erp"></div>
                    <div><label>TELEFONE</label><input type="text" name="telefone" class="input-erp"></div>
                    <div><label>ENDEREÇO</label><input type="text" name="endereco" class="input-erp"></div>
                    <div><label>CIDADE</label><input type="text" name="cidade" class="input-erp"></div>
                    <div><label>UF</label><input type="text" name="estado" class="input-erp" maxlength="2"></div>

                    <div class="section-title">Administrador da Empresa</div>
                    <div><label>NOME *</label><input type="text" name="admin_nome" class="input-erp" required></div>
                    <div><label>LOGIN *</label><input type="text" name="admin_usuario" class="input-erp" required autocomplete="off"></div>
                    <div><label>SENHA (mín. <?= MIN_PASSWORD_LENGTH ?> caracteres) *</label><input type="password" name="admin_senha" class="input-erp" required minlength="<?= MIN_PASSWORD_LENGTH ?>" autocomplete="new-password"></div>
                    <div><label>CONFIRMAR SENHA *</label><input type="password" name="admin_senha_confirma" class="input-erp" required minlength="<?= MIN_PASSWORD_LENGTH ?>" autocomplete="new-password"></div>
                </div>
                <div class="form-actions">
                    <button type="submit" name="nova_empresa" value="1" class="btn-save">CADASTRAR EMPRESA</button>
                </div>
            </form>
        </div>

        <div class="card-erp">
            <div class="table-responsive">
                <table class="table-erp">
                    <thead><tr><th>Nome Fantasia</th><th>CNPJ</th><th>Email</th><th>Status</th><th>Criada em</th><th>Ações</th></tr></thead>
                    <tbody>
                        <?php if ($companies->num_rows > 0): ?>
                            <?php while ($row = $companies->fetch_assoc()): ?>
                            <tr>
                                <td class="txt-bold"><?= htmlspecialchars($row['nome_fantasia']) ?></td>
                                <td><?= htmlspecialchars($row['cnpj'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['email'] ?? '') ?></td>
                                <td><span class="status-dot <?= strtolower($row['status']) === 'ativo' ? 'status-active' : 'status-inactive' ?>"><?= htmlspecialchars($row['status']) ?></span></td>
                                <td><?= date('d/m/Y', strtotime($row['data_criacao'])) ?></td>
                                <td class="actions-cell">
                                    <a href="api/toggle_empresa_status.php?id=<?= (int)$row['id'] ?>&csrf=<?= urlencode(csrf_token()) ?>"
                                       class="btn-edit" title="<?= strtolower($row['status']) === 'ativo' ? 'Desativar' : 'Reativar' ?>"
                                       onclick="return confirm('<?= strtolower($row['status']) === 'ativo' ? 'Desativar' : 'Reativar' ?> esta empresa?')">
                                        <i class="bi bi-<?= strtolower($row['status']) === 'ativo' ? 'x-circle' : 'check-circle' ?>"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="empty-state">Nenhuma empresa cadastrada.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
</body>
</html>
