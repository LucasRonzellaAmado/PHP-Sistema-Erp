<?php
require_once 'include/auth.php';

if (!in_array($_SESSION['nivel'], ['gerente', 'caixa', 'admin'])) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

$sessionRegisterId = $_SESSION['id_caixa_atual'] ?? null;

$registerResult = $mysql->query("SELECT * FROM controle_caixas WHERE id = '" . (int)$sessionRegisterId . "' AND status = 'Aberto' AND empresa_id = " . (int)$_SESSION['empresa_id'] . " LIMIT 1");
$register = $registerResult->fetch_assoc();

if (!$register) { 
    header("Location: caixa.php?erro=nenhum_caixa_aberto"); 
    exit; 
}

$registerId = $register['id'];
$totalsByMethod = ['Dinheiro' => 0, 'Cartão de Crédito' => 0, 'Cartão de Débito' => 0, 'PIX' => 0];

$movements = $mysql->query("SELECT forma_pagamento, valor, tipo FROM movimentacoes_caixa WHERE caixa_id = $registerId AND empresa_id = " . (int)$_SESSION['empresa_id']);
$movementsBalance = 0;

while ($movement = $movements->fetch_assoc()) {
    $amount = (float)$movement['valor'];
    $signedAmount = ($movement['tipo'] === 'ENTRADA') ? $amount : -$amount;
    $method = mb_strtoupper($movement['forma_pagamento'], 'UTF-8');

    if (strpos($method, 'DINHEIRO') !== false) $totalsByMethod['Dinheiro'] += $signedAmount;
    elseif (strpos($method, 'CRÉDITO') !== false || strpos($method, 'CREDITO') !== false) $totalsByMethod['Cartão de Crédito'] += $signedAmount;
    elseif (strpos($method, 'DÉBITO') !== false || strpos($method, 'DEBITO') !== false) $totalsByMethod['Cartão de Débito'] += $signedAmount;
    elseif (strpos($method, 'PIX') !== false) $totalsByMethod['PIX'] += $signedAmount;

    $movementsBalance += $signedAmount;
}

$expectedBalance = (float)$register['valor_inicial'] + $movementsBalance;

if (isset($_POST['confirmar_fechamento'])) {
    csrf_verify_form();

    // fechamento.js posts a plain decimal string ("150.00"), not a pt-BR formatted value.
    $countedAmount = round((float)($_POST['valor_total_final'] ?? 0), 2);
    $closedAt = date('Y-m-d H:i:s');
    $companyId = (int)$_SESSION['empresa_id'];

    try {
        $sql = "UPDATE controle_caixas SET valor_fechamento_esperado = ?, valor_fechamento_contado = ?, status = 'Fechado', data_fechamento = ? WHERE id = ? AND empresa_id = ?";
        $stmt = $mysql->prepare($sql);
        $stmt->bind_param("ddsii", $expectedBalance, $countedAmount, $closedAt, $registerId, $companyId);
        $isClosed = $stmt->execute();
        if (!$isClosed) {
            error_log("[cash-register] Closing failed: " . $stmt->error);
            $closingError = 'Não foi possível fechar o caixa. Verifique se a migration 008 foi aplicada no banco.';
        }
    } catch (Throwable $e) {
        error_log("[cash-register] Closing failed: " . $e->getMessage());
        $isClosed = false;
        $closingError = 'Não foi possível fechar o caixa. Verifique se a migration 008 foi aplicada no banco.';
    }

    if ($isClosed) {
        $difference = $countedAmount - $expectedBalance;
        audit_log($mysql, 'fechar_caixa', 'controle_caixas', $registerId, "Esperado: R$ " . number_format($expectedBalance, 2, ',', '.') . ", Contado: R$ " . number_format($countedAmount, 2, ',', '.') . ", Diferença: R$ " . number_format($difference, 2, ',', '.'));
        unset($_SESSION['caixa_aberto'], $_SESSION['id_caixa_atual']);
        header("Location: caixa.php?msg=caixa_fechado_sucesso");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fechar Caixa - NexusFlow</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/caixa_fechamento.css">
</head>
<body>
<div class="container" style="display:flex;">
    <?php include 'include/sidebar.php'; ?>
    
    <div class="conteudo">
        <div class="header-fechamento">
            <h2><i class="bi bi-lock"></i> Fechamento de Turno</h2>
            <p>Compare os valores do sistema com o dinheiro físico no caixa.</p>
            <?php if (!empty($closingError)): ?>
                <p style="color:#dc2626; font-weight:bold;"><?= htmlspecialchars($closingError) ?></p>
            <?php endif; ?>
        </div>

        <form method="post" id="formFechamento">
            <?php csrf_field(); ?>
            <div class="pdv-grid">
                <div class="col-principal">
                    <div class="card-erp">
                        <h3 class="card-title"><i class="bi bi-bar-chart"></i> RESUMO DO SISTEMA</h3>
                        <table class="tabela-resumo">
                            <tr>
                                <td>Fundo de Caixa (Abertura)</td>
                                <td class="val-resumo">R$ <?= number_format($register['valor_inicial'], 2, ',', '.') ?></td>
                            </tr>
                            <?php foreach ($totalsByMethod as $name => $amount): ?>
                            <tr>
                                <td>Vendas em <?= $name ?></td>
                                <td class="val-resumo">R$ <?= number_format($amount, 2, ',', '.') ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <tr class="linha-total">
                                <td>TOTAL ESPERADO</td>
                                <td class="val-resumo" id="esperado-js" data-valor="<?= $expectedBalance ?>">R$ <?= number_format($expectedBalance, 2, ',', '.') ?></td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div class="col-lateral">
                    <div class="card-erp">
                        <h3 class="card-title"><i class="bi bi-cash"></i> CONFERÊNCIA FÍSICA</h3>
                        
                        <div class="input-group">
                            <label>Dinheiro em Espécie</label>
                            <input type="text" class="input-moeda c-input" value="0,00">
                        </div>
                        <div class="input-group">
                            <label>Cartões (Total)</label>
                            <input type="text" class="input-moeda c-input" value="0,00">
                        </div>
                        <div class="input-group">
                            <label>PIX Recebido</label>
                            <input type="text" class="input-moeda c-input" value="0,00">
                        </div>

                        <div class="total-box">
                            <label>TOTAL CONTADO NO CAIXA</label>
                            <h4 id="display-total">R$ 0,00</h4>
                            <input type="hidden" name="valor_total_final" id="valor_total_final" value="0">
                        </div>

                        <div id="status-conferencia"></div>

                        <button type="button" class="btn-finalizar" id="btn-abrir-modal">ENCERRAR CAIXA</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<div id="modalConfirmacao" class="modal-overlay">
    <div class="modal-content">
        <h3>Confirmar Encerramento?</h3>
        <p id="m-resumo"></p>
        <div class="modal-actions">
            <button type="button" class="btn-voltar" id="btn-fechar-modal">VOLTAR</button>
            <button type="button" class="btn-confirmar" id="btn-enviar-fechamento">FECHAR AGORA</button>
        </div>
    </div>
</div>

<script src="assents/fechamento.js"></script>
</body>
</html>