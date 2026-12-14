<?php
require_once 'include/auth.php';

if (!in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'admin'])) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    csrf_verify_form();

    $userId = $_SESSION['id'] ?? 1;

    function digits_only($str) {
        return preg_replace('/\D/', '', $str);
    }

    $document = digits_only($_POST['documento']);
    $mobile   = digits_only($_POST['celular']);
    $cep       = digits_only($_POST['cep']);
    $paymentTerm     = (int)$_POST['prazo_entrega_medio'];

    $mysql->begin_transaction();

    try {
        $sql = "INSERT INTO fornecedores (
                    tipo_pessoa, razao_social, nome, nome_fantasia, documento, 
                    celular, email, contato_responsavel, cep, rua, numero, 
                    bairro, cidade, estado, tipo_fornecimento, prazo_entrega_medio, 
                    usuario_cadastrou, status, empresa_id
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Ativo', ?)";
        
        $stmt = $mysql->prepare($sql);
        $stmt->bind_param("sssssssssssssssiii",
            $_POST['tipo_pessoa'], 
            $_POST['razao_social'], 
            $_POST['razao_social'],
            $_POST['nome_fantasia'], 
            $document,
            $mobile, 
            $_POST['email'], 
            $_POST['contato_responsavel'], 
            $cep,
            $_POST['rua'], 
            $_POST['numero'], 
            $_POST['bairro'], 
            $_POST['cidade'],
            $_POST['estado'], 
            $_POST['tipo_fornecimento'], 
            $paymentTerm, 
            $userId,
            $_SESSION['empresa_id']
        );
        $stmt->execute();
        $supplierId = $mysql->insert_id;

        $sqlAccount = "INSERT INTO fornecedor_contas (id_fornecedor, banco, agencia, conta, chave_pix, empresa_id) VALUES (?, ?, ?, ?, ?, ?)";
        $stmtCustomer = $mysql->prepare($sqlAccount);
        $stmtCustomer->bind_param("issssi", $supplierId, $_POST['banco'], $_POST['agencia'], $_POST['conta'], $_POST['chave_pix'], $_SESSION['empresa_id']);
        $stmtCustomer->execute();

        $mysql->commit();
        audit_log($mysql, 'fornecedor_criado', 'fornecedores', $supplierId);
        $success = true;
    } catch (Exception $e) {
        $mysql->rollback();
        $errorMessage = "Erro ao salvar: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NexusFlow - Cadastro de Fornecedor</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/fornecedor.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script> 
</head>
<body>

<div class="container">
    <?php include 'include/sidebar.php'; ?>

    <div class="conteudo">
        <form action="" method="POST">
            <?php csrf_field(); ?>
            <div class="header-form">
                <h2><i class="bi bi-building"></i> Cadastro de Fornecedor</h2>
                <div class="header-actions">
                    <button type="submit" class="btn-finalizar"><i class="bi bi-save"></i> SALVAR FORNECEDOR</button>
                </div>
            </div>

            <?php if(isset($success)): ?>
                <script>Swal.fire('Sucesso!', 'Fornecedor cadastrado com sucesso!', 'success');</script>
            <?php endif; ?>
            
            <?php if(isset($errorMessage)): ?>
                <div class="alert-error">
                    <b>Erro:</b> <?php echo $errorMessage; ?>
                </div>
            <?php endif; ?>

            <div class="pdv-grid">
                <div class="col-principal">
                    <div class="card-erp">
                        <h3>1. Identificação Principal</h3>
                        <div class="row">
                            <div class="col">
                                <label>Tipo de Pessoa</label>
                                <select name="tipo_pessoa" id="tipo_pessoa" onchange="switchFields(this.value)">
                                    <option value="PJ">Pessoa Jurídica (PJ)</option>
                                    <option value="PF">Pessoa Física (PF)</option>
                                </select>
                            </div>
                            <div class="col col-3">
                                <label id="label_nome">Razão Social *</label>
                                <input type="text" name="razao_social" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col">
                                <label id="label_doc">CNPJ *</label>
                                <input type="text" name="documento" placeholder="Apenas números" required>
                            </div>
                            <div class="col">
                                <label>Nome Fantasia</label>
                                <input type="text" name="nome_fantasia">
                            </div>
                        </div>
                    </div>

                    <div class="card-erp">
                        <h3>2. Localização</h3>
                        <div class="row">
                            <div class="col">
                                <label>CEP</label>
                                <input type="text" name="cep" id="cep" onblur="lookupAddress(this.value)">
                            </div>
                            <div class="col col-3">
                                <label>Rua</label>
                                <input type="text" name="rua" id="rua">
                            </div>
                            <div class="col">
                                <label>Nº</label>
                                <input type="text" name="numero">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col">
                                <label>Bairro</label>
                                <input type="text" name="bairro" id="bairro">
                            </div>
                            <div class="col">
                                <label>Cidade</label>
                                <input type="text" name="cidade" id="cidade">
                            </div>
                            <div class="col">
                                <label>UF</label>
                                <input type="text" name="estado" id="uf" maxlength="2">
                            </div>
                        </div>
                    </div>

                    <div class="card-erp">
                        <h3>3. Dados Financeiros</h3>
                        <div class="row">
                            <div class="col">
                                <label>Banco</label>
                                <input type="text" name="banco">
                            </div>
                            <div class="col">
                                <label>Agência</label>
                                <input type="text" name="agencia">
                            </div>
                            <div class="col">
                                <label>Conta</label>
                                <input type="text" name="conta">
                            </div>
                            <div class="col">
                                <label>Chave PIX</label>
                                <input type="text" name="chave_pix">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lateral">
                    <div class="card-erp">
                        <h3>4. Contato</h3>
                        <div class="section-form">
                            <label>Nome do Contato</label>
                            <input type="text" name="contato_responsavel">
                        </div>
                        <div class="section-form">
                            <label>WhatsApp</label>
                            <input type="text" name="celular">
                        </div>
                        <div class="section-form">
                            <label>E-mail</label>
                            <input type="email" name="email">
                        </div>
                    </div>

                    <div class="card-erp">
                        <h3>5. Comercial</h3>
                        <div class="section-form">
                            <label>Tipo de Fornecimento</label>
                            <select name="tipo_fornecimento">
                                <option value="Produto">Produto</option>
                                <option value="Serviço">Serviço</option>
                                <option value="Ambos">Ambos</option>
                            </select>
                        </div>
                        <div class="section-form">
                            <label>Prazo de Entrega (dias)</label>
                            <input type="number" name="prazo_entrega_medio" value="0">
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<script src="assents/fornecedor.js"></script>
</body>
</html>