<?php
require_once '../include/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'caixa', 'admin'])) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Sem permissão para esta ação']);
    exit;
}

csrf_verify_json();

$json = file_get_contents('php://input');
$data = json_decode($json, true);

if (!$data || empty($data['itens'])) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Carrinho vazio ou dados inválidos']);
    exit;
}

$VALID_SALE_TYPES = ['Local', 'Entrega'];

$mysql->begin_transaction();

try {
    $userId = $_SESSION['id'] ?? 0;
    $companyId = (int)$_SESSION['empresa_id'];
    $walkInCustomer = (int)$_SESSION['cliente_avulso_id'];

    if (empty($_SESSION['caixa_aberto']) || empty($_SESSION['id_caixa_atual'])) {
        throw new Exception("Abra o caixa antes de lançar uma venda.");
    }
    $registerId   = intval($_SESSION['id_caixa_atual']);

    $customerId  = intval($data['id_cliente'] ?? $walkInCustomer);
    $stmtOwner = $mysql->prepare("SELECT id FROM clientes WHERE id = ? AND empresa_id = ?");
    $stmtOwner->bind_param("ii", $customerId, $companyId);
    $stmtOwner->execute();
    if (!$stmtOwner->get_result()->fetch_assoc()) {
        throw new Exception("Cliente inválido.");
    }
    $saleType  = in_array($data['tipo_venda'] ?? '', $VALID_SALE_TYPES, true) ? $data['tipo_venda'] : 'Local';

    // The payment method must exist in the company catalog; free text from the client is never accepted.
    $paymentInput = $data['forma_pagamento'] ?? 'Dinheiro';
    $stmtPaymentMethod = $mysql->prepare("SELECT nome, permite_prazo FROM formas_pagamento WHERE nome = ? AND status = 1 AND empresa_id = ?");
    $stmtPaymentMethod->bind_param("si", $paymentInput, $companyId);
    $stmtPaymentMethod->execute();
    $methodRow = $stmtPaymentMethod->get_result()->fetch_assoc();

    if (!$methodRow) {
        throw new Exception("Forma de pagamento inválida.");
    }
    $paymentMethod = $methodRow['nome'];
    $isCreditSale = (bool)$methodRow['permite_prazo'];

    // Never trust client-side prices or quantities: everything is recalculated from the database.
    $pricedItems = [];
    $total = 0.0;

    foreach ($data['itens'] as $item) {
        $productId = intval($item['id'] ?? 0);
        $qty  = intval($item['qtd'] ?? 0);

        if ($productId <= 0 || $qty <= 0) {
            throw new Exception("Item inválido no carrinho.");
        }

        $stmtProduct = $mysql->prepare("SELECT CASE WHEN preco_venda > 0 THEN preco_venda WHEN preco > 0 THEN preco ELSE 0 END as preco_venda, quantidade FROM estoque WHERE id = ? AND status = 'ATIVO' AND empresa_id = ? FOR UPDATE");
        $stmtProduct->bind_param("ii", $productId, $companyId);
        $stmtProduct->execute();
        $product = $stmtProduct->get_result()->fetch_assoc();

        if (!$product) {
            throw new Exception("Produto #$productId não encontrado ou inativo.");
        }
        if ($product['quantidade'] < $qty) {
            throw new Exception("Estoque insuficiente para o produto #$productId.");
        }

        $actualPrice = (float)$product['preco_venda'];
        $itemTotal = $qty * $actualPrice;
        $total += $itemTotal;

        $pricedItems[] = [
            'id' => $productId,
            'qtd' => $qty,
            'preco' => $actualPrice,
            'total' => $itemTotal,
        ];
    }

    $discount = isset($data['desconto']) ? max(0, floatval($data['desconto'])) : 0;
    $shipping = 0.0;
    if ($saleType === 'Entrega' && isset($data['entrega']['frete'])) {
        $shipping = max(0, floatval($data['entrega']['frete']));
    }
    $total = max(0, $total + $shipping - $discount);

    if ($isCreditSale) {
        if ($customerId === $walkInCustomer) {
            throw new Exception("Venda a prazo exige um cliente cadastrado.");
        }

        $stmtCustomer = $mysql->prepare("SELECT nome, limite_credito, validar_limite FROM clientes WHERE id = ? AND empresa_id = ?");
        $stmtCustomer->bind_param("ii", $customerId, $companyId);
        $stmtCustomer->execute();
        $customer = $stmtCustomer->get_result()->fetch_assoc();

        if (!$customer) {
            throw new Exception("Cliente inválido.");
        }

        if ((int)$customer['validar_limite'] === 1) {
            $stmtDebt = $mysql->prepare("SELECT COALESCE(SUM(valor), 0) as em_aberto FROM contas_receber WHERE id_cliente = ? AND status = 'Pendente' AND empresa_id = ?");
            $stmtDebt->bind_param("ii", $customerId, $companyId);
            $stmtDebt->execute();
            $outstanding = (float)$stmtDebt->get_result()->fetch_assoc()['em_aberto'];

            if (($outstanding + $total) > (float)$customer['limite_credito']) {
                $available = max(0, (float)$customer['limite_credito'] - $outstanding);
                throw new Exception("Limite de crédito insuficiente. Disponível: R$ " . number_format($available, 2, ',', '.'));
            }
        }
    }

    // Sale header
    $stmtSale = $mysql->prepare("INSERT INTO vendas (id_cliente, usuario_id, id_caixa, valor_total, forma_pagamento, tipo_venda, status_entrega, data_venda, empresa_id)
                  VALUES (?, ?, ?, ?, ?, ?, 'Pendente', NOW(), ?)");
    $stmtSale->bind_param("iiidssi", $customerId, $userId, $registerId, $total, $paymentMethod, $saleType, $companyId);

    if (!$stmtSale->execute()) {
        error_log("[sale] Failed to insert sale header: " . $mysql->error);
        throw new Exception("Erro ao registrar a venda. Tente novamente.");
    }

    $saleId = $mysql->insert_id;

    // Delivery details
    if ($saleType === 'Entrega' && isset($data['entrega'])) {
        $e      = $data['entrega'];
        $street    = $e['rua'] ?? '';
        $streetNumber    = $e['num'] ?? '';
        $district = $e['bairro'] ?? '';

        $stmtDelivery = $mysql->prepare("INSERT INTO venda_entregas (id_venda, logradouro, numero, bairro, valor_frete, empresa_id)
                        VALUES (?, ?, ?, ?, ?, ?)");
        $stmtDelivery->bind_param("isssdi", $saleId, $street, $streetNumber, $district, $shipping, $companyId);

        if (!$stmtDelivery->execute()) {
            throw new Exception("Erro ao salvar dados de entrega");
        }
    }

    // Sale items and stock deduction (price and stock were validated above)
    $stmtItem = $mysql->prepare("INSERT INTO venda_itens (id_venda, id_produto, quantidade, preco_unitario, valor_total_item, empresa_id)
                          VALUES (?, ?, ?, ?, ?, ?)");
    $stmtStockOut = $mysql->prepare("UPDATE estoque SET quantidade = quantidade - ? WHERE id = ? AND quantidade >= ? AND empresa_id = ?");

    foreach ($pricedItems as $item) {
        $stmtItem->bind_param("iiiddi", $saleId, $item['id'], $item['qtd'], $item['preco'], $item['total'], $companyId);
        if (!$stmtItem->execute()) {
            error_log("[sale] Failed to insert sale item: " . $mysql->error);
            throw new Exception("Erro ao registrar item da venda. Tente novamente.");
        }

        $stmtStockOut->bind_param("iiii", $item['qtd'], $item['id'], $item['qtd'], $companyId);
        if (!$stmtStockOut->execute() || $stmtStockOut->affected_rows === 0) {
            throw new Exception("Erro ao baixar estoque do produto #{$item['id']}.");
        }
    }

    if ($isCreditSale) {
        // Credit sales do not hit the cash register now: they become a receivable, settled when the customer pays.
        $receivableDescription = "Venda #$saleId" . (!empty($customer['nome']) ? " - " . $customer['nome'] : '');
        $receivableDueDate = date('Y-m-d', strtotime('+30 days'));
        if (!empty($data['vencimento_fiado'])) {
            $givenDate = DateTime::createFromFormat('Y-m-d', $data['vencimento_fiado']);
            if ($givenDate) {
                $receivableDueDate = $givenDate->format('Y-m-d');
            }
        }

        $stmtReceivable = $mysql->prepare("INSERT INTO contas_receber (id_cliente, id_venda, descricao, valor, data_vencimento, status, forma_pagamento, usuario_id, empresa_id)
                                     VALUES (?, ?, ?, ?, ?, 'Pendente', ?, ?, ?)");
        $stmtReceivable->bind_param("iisdssii", $customerId, $saleId, $receivableDescription, $total, $receivableDueDate, $paymentMethod, $userId, $companyId);
        if (!$stmtReceivable->execute()) {
            error_log("[sale] Failed to insert account receivable: " . $mysql->error);
            throw new Exception("Erro ao registrar a conta a receber. Tente novamente.");
        }
    } else {
        // Cash register entry
        $note = "Venda #$saleId";
        $stmtCashEntry = $mysql->prepare("INSERT INTO movimentacoes_caixa (caixa_id, tipo, origem, forma_pagamento, valor, observacao, empresa_id)
                                    VALUES (?, 'ENTRADA', 'Venda', ?, ?, ?, ?)");
        $stmtCashEntry->bind_param("isdsi", $registerId, $paymentMethod, $total, $note, $companyId);
        if (!$stmtCashEntry->execute()) {
            error_log("[sale] Failed to insert cash register entry: " . $mysql->error);
            throw new Exception("Erro ao registrar a movimentação de caixa. Tente novamente.");
        }
    }

    // Sale created from a quote (venda.php?orcamento=ID): approve the quote in the same transaction.
    $quoteId = intval($data['orcamento_id'] ?? 0);
    if ($quoteId > 0) {
        $stmtQuote = $mysql->prepare("SELECT id FROM orcamentos WHERE id = ? AND status = 'Pendente' AND empresa_id = ? FOR UPDATE");
        $stmtQuote->bind_param("ii", $quoteId, $companyId);
        $stmtQuote->execute();
        if (!$stmtQuote->get_result()->fetch_assoc()) {
            throw new Exception("Orçamento não encontrado ou já finalizado.");
        }
        $stmtStatus = $mysql->prepare("UPDATE orcamentos SET status = 'Aprovado' WHERE id = ? AND empresa_id = ?");
        $stmtStatus->bind_param("ii", $quoteId, $companyId);
        if (!$stmtStatus->execute()) {
            throw new Exception("Erro ao atualizar o status do orçamento.");
        }
    }

    $mysql->commit();
    audit_log($mysql, 'venda_finalizada', 'vendas', $saleId, "Total: R$ " . number_format($total, 2, ',', '.') . ", pagamento: $paymentMethod" . ($isCreditSale ? ' (fiado)' : '') . ($quoteId > 0 ? ", orçamento #$quoteId" : ''));
    if ($quoteId > 0) {
        audit_log($mysql, 'converter_orcamento_venda', 'orcamentos', $quoteId, "Gerou venda #$saleId");
    }
    echo json_encode(['sucesso' => true, 'venda_id' => $saleId]);

} catch (Throwable $e) {
    $mysql->rollback();
    error_log("[sale] Transaction rolled back: " . $e->getMessage());
    // Database/PHP errors may expose internals, so they are logged and replaced with a generic message.
    $isInternal = ($e instanceof mysqli_sql_exception) || ($e instanceof Error);
    echo json_encode(['sucesso' => false, 'mensagem' => $isInternal ? 'Erro interno ao processar a venda. Tente novamente.' : $e->getMessage()]);
}
