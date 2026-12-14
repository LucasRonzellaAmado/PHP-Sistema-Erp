<?php
require_once '../include/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'estoque', 'admin'])) {
    echo json_encode(['success' => false, 'message' => 'Sem permissão para esta ação']);
    exit;
}

csrf_verify_json();

$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    echo json_encode(['success' => false, 'message' => 'Dados inválidos.']);
    exit;
}

$userId = $_SESSION['id'];
$supplierId = !empty($input['id_fornecedor']) ? intval($input['id_fornecedor']) : null;
$items = $input['itens'] ?? [];

if (!$supplierId) {
    echo json_encode(['success' => false, 'message' => 'Selecione um fornecedor.']);
    exit;
}

if (empty($items)) {
    echo json_encode(['success' => false, 'message' => 'O pedido está vazio.']);
    exit;
}

$mysql->begin_transaction();

try {
    // The supplier must exist and be active.
    $stmtSupplier = $mysql->prepare("SELECT id FROM fornecedores WHERE id = ? AND status = 'Ativo' AND empresa_id = ?");
    $stmtSupplier->bind_param("ii", $supplierId, $_SESSION['empresa_id']);
    $stmtSupplier->execute();
    if (!$stmtSupplier->get_result()->fetch_assoc()) {
        throw new Exception("Fornecedor inválido.");
    }

    // Cost prices always come from the database to prevent tampered orders.
    $pricedItems = [];
    $orderTotal = 0;

    foreach ($items as $i) {
        $productId = intval($i['id'] ?? 0);
        $qty = intval($i['qtd'] ?? 0);
        if ($productId <= 0 || $qty <= 0) {
            throw new Exception("Item inválido no pedido.");
        }

        $stmtProduct = $mysql->prepare("SELECT preco_custo FROM estoque WHERE id = ? AND id_fornecedor = ? AND status = 'ATIVO' AND empresa_id = ?");
        $stmtProduct->bind_param("iii", $productId, $supplierId, $_SESSION['empresa_id']);
        $stmtProduct->execute();
        $product = $stmtProduct->get_result()->fetch_assoc();
        if (!$product) {
            throw new Exception("Produto #$productId não pertence a este fornecedor.");
        }

        $price = (float)$product['preco_custo'];
        $sub = $price * $qty;
        $orderTotal += $sub;

        $pricedItems[] = ['id' => $productId, 'qtd' => $qty, 'preco' => $price, 'sub' => $sub];
    }

    $sql = "INSERT INTO pedidos_compra (id_fornecedor, usuario_id, valor_total, status, data_pedido, empresa_id)
            VALUES (?, ?, ?, 'Pendente', NOW(), ?)";

    $stmt = $mysql->prepare($sql);
    $stmt->bind_param("iidi", $supplierId, $userId, $orderTotal, $_SESSION['empresa_id']);

    if (!$stmt->execute()) throw new Exception("Falha ao gravar pedido.");

    $orderId = $mysql->insert_id;

    $stmtItem = $mysql->prepare("INSERT INTO pedido_compra_itens (id_pedido, id_produto, quantidade, preco_custo, subtotal, empresa_id) VALUES (?, ?, ?, ?, ?, ?)");

    foreach ($pricedItems as $item) {
        $stmtItem->bind_param("iiiddi", $orderId, $item['id'], $item['qtd'], $item['preco'], $item['sub'], $_SESSION['empresa_id']);
        if (!$stmtItem->execute()) throw new Exception("Erro ao registrar item do pedido.");
    }

    // Create the matching account payable (default due date: 30 days).
    $payableDescription = "Pedido de compra #$orderId";
    $payableDueDate = date('Y-m-d', strtotime('+30 days'));
    $stmtPayable = $mysql->prepare("INSERT INTO contas_pagar (id_fornecedor, id_pedido_compra, descricao, valor, data_vencimento, status, usuario_id, empresa_id)
                                 VALUES (?, ?, ?, ?, ?, 'Pendente', ?, ?)");
    $stmtPayable->bind_param("iisdsii", $supplierId, $orderId, $payableDescription, $orderTotal, $payableDueDate, $userId, $_SESSION['empresa_id']);
    if (!$stmtPayable->execute()) throw new Exception("Erro ao gerar conta a pagar do pedido.");

    $mysql->commit();
    audit_log($mysql, 'pedido_compra_criado', 'pedidos_compra', $orderId, "Total: R$ " . number_format($orderTotal, 2, ',', '.'));

    echo json_encode([
        'success' => true,
        'id' => $orderId
    ]);

} catch (Exception $e) {
    $mysql->rollback();
    error_log("[purchase-order] Save rolled back: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
