<?php
/**
 * Returns a pending quote in the POS cart format, used by venda.php?orcamento=ID.
 */
require_once '../include/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'caixa', 'admin'])) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Sem permissão para esta ação.']);
    exit;
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$companyId = (int)$_SESSION['empresa_id'];

$stmt = $mysql->prepare("SELECT o.id, o.id_cliente, o.valor_total, o.status, c.nome AS cliente_nome
                         FROM orcamentos o
                         LEFT JOIN clientes c ON c.id = o.id_cliente AND c.empresa_id = o.empresa_id
                         WHERE o.id = ? AND o.empresa_id = ?");
$stmt->bind_param("ii", $id, $companyId);
$stmt->execute();
$quote = $stmt->get_result()->fetch_assoc();

if (!$quote) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Orçamento não encontrado.']);
    exit;
}
if ($quote['status'] !== 'Pendente') {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Este orçamento já está ' . $quote['status'] . ' e não pode virar venda.']);
    exit;
}

// Uses the current stock price, the same one action/processa_venda.php charges when the sale is saved.
$stmtItems = $mysql->prepare("SELECT oi.id_produto, oi.quantidade, oi.preco_unitario, e.nome,
                                      CASE WHEN e.preco_venda > 0 THEN e.preco_venda WHEN e.preco > 0 THEN e.preco ELSE 0 END AS preco_atual
                               FROM orcamento_itens oi
                               JOIN estoque e ON e.id = oi.id_produto AND e.empresa_id = oi.empresa_id
                               WHERE oi.id_orcamento = ? AND oi.empresa_id = ?");
$stmtItems->bind_param("ii", $id, $companyId);
$stmtItems->execute();
$result = $stmtItems->get_result();

$items = [];
$quoteItemsSum = 0;
while ($r = $result->fetch_assoc()) {
    $items[] = [
        'id'    => (string)$r['id_produto'],
        'nome'  => $r['nome'],
        'preco' => (float)$r['preco_atual'],
        'qtd'   => (int)$r['quantidade'],
    ];
    $quoteItemsSum += (float)$r['preco_unitario'] * (int)$r['quantidade'];
}

// Quotes do not store the discount separately; it is the difference between the items sum and the quote total.
$discount = max(0, round($quoteItemsSum - (float)$quote['valor_total'], 2));

echo json_encode([
    'sucesso'      => true,
    'id'           => (int)$quote['id'],
    'id_cliente'   => $quote['id_cliente'] !== null ? (string)$quote['id_cliente'] : null,
    'cliente_nome' => $quote['cliente_nome'],
    'desconto'     => $discount,
    'itens'        => $items,
]);
