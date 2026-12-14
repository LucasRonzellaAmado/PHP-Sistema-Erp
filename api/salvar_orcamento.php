<?php
require_once '../include/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'admin'])) {
    echo json_encode(['success' => false, 'message' => 'Sem permissão para esta ação']);
    exit;
}

csrf_verify_json();

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || empty($data['itens'])) {
    echo json_encode(['success' => false, 'message' => 'Orçamento vazio ou dados inválidos']);
    exit;
}

$userId = $_SESSION['id'];
$customerId = !empty($data['id_cliente']) ? intval($data['id_cliente']) : null;
if ($customerId !== null) {
    $stmtCheck = $mysql->prepare("SELECT id FROM clientes WHERE id = ? AND empresa_id = ?");
    $stmtCheck->bind_param("ii", $customerId, $_SESSION['empresa_id']);
    $stmtCheck->execute();
    if (!$stmtCheck->get_result()->fetch_assoc()) {
        echo json_encode(['success' => false, 'message' => 'Cliente inválido.']);
        exit;
    }
}
$validUntil = $data['validade'] ?? date('Y-m-d', strtotime('+7 days'));
$terms = $data['condicoes'] ?? '';
$remarks = $data['observacoes'] ?? '';

$mysql->begin_transaction();

try {
    // Item prices always come from the database, never from the browser.
    $pricedItems = [];
    $grossTotal = 0;

    foreach ($data['itens'] as $item) {
        $productId = intval($item['id'] ?? 0);
        $qty  = intval($item['qtd'] ?? 0);

        if ($productId <= 0 || $qty <= 0) {
            throw new Exception("Item inválido no orçamento.");
        }

        $stmtProduct = $mysql->prepare("SELECT CASE WHEN preco_venda > 0 THEN preco_venda WHEN preco > 0 THEN preco ELSE 0 END as preco
                                    FROM estoque WHERE id = ? AND status = 'ATIVO' AND empresa_id = ?");
        $stmtProduct->bind_param("ii", $productId, $_SESSION['empresa_id']);
        $stmtProduct->execute();
        $product = $stmtProduct->get_result()->fetch_assoc();

        if (!$product) {
            throw new Exception("Produto #$productId não encontrado ou inativo.");
        }

        $actualPrice = (float)$product['preco'];
        $subtotal = $qty * $actualPrice;
        $grossTotal += $subtotal;

        $pricedItems[] = ['id' => $productId, 'qtd' => $qty, 'preco' => $actualPrice, 'subtotal' => $subtotal];
    }

    $discountPercent = isset($data['desconto']) ? max(0, min(100, floatval($data['desconto']))) : 0;
    $finalTotal = $grossTotal - ($grossTotal * ($discountPercent / 100));

    $stmtQuote = $mysql->prepare("INSERT INTO orcamentos (id_cliente, usuario_id, status, validade, valor_total, condicoes_comerciais, observacoes, data_emissao, empresa_id)
                                  VALUES (?, ?, 'Pendente', ?, ?, ?, ?, NOW(), ?)");
    $stmtQuote->bind_param("iisdssi", $customerId, $userId, $validUntil, $finalTotal, $terms, $remarks, $_SESSION['empresa_id']);

    if (!$stmtQuote->execute()) {
        throw new Exception("Erro ao registrar orçamento.");
    }

    $quoteId = $mysql->insert_id;

    $stmtItem = $mysql->prepare("INSERT INTO orcamento_itens (id_orcamento, id_produto, quantidade, preco_unitario, valor_total_item, empresa_id)
                                   VALUES (?, ?, ?, ?, ?, ?)");

    foreach ($pricedItems as $item) {
        $stmtItem->bind_param("iiiddi", $quoteId, $item['id'], $item['qtd'], $item['preco'], $item['subtotal'], $_SESSION['empresa_id']);
        if (!$stmtItem->execute()) {
            throw new Exception("Erro ao registrar item do orçamento.");
        }
    }

    $mysql->commit();
    audit_log($mysql, 'orcamento_criado', 'orcamentos', $quoteId, "Total: R$ " . number_format($finalTotal, 2, ',', '.'));
    echo json_encode(['success' => true, 'id' => $quoteId]);

} catch (Exception $e) {
    $mysql->rollback();
    error_log("[quote] Save rolled back: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
