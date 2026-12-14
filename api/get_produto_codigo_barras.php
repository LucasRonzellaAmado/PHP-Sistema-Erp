<?php
require_once '../include/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'caixa', 'admin'])) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Sem permissão para esta ação']);
    exit;
}

$code = isset($_GET['codigo']) ? trim($_GET['codigo']) : '';

if ($code === '') {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Código não informado']);
    exit;
}

$stmt = $mysql->prepare("SELECT id, nome, CASE WHEN preco_venda > 0 THEN preco_venda WHEN preco > 0 THEN preco ELSE 0 END as preco_venda, quantidade FROM estoque WHERE codigo_barras = ? AND status = 'ATIVO' AND empresa_id = ? LIMIT 1");
$stmt->bind_param("si", $code, $_SESSION['empresa_id']);
$stmt->execute();
$result = $stmt->get_result();
$product = $result->fetch_assoc();

if ($product) {
    echo json_encode([
        'sucesso' => true,
        'produto' => [
            'id' => $product['id'],
            'nome' => $product['nome'],
            'preco' => $product['preco_venda'],
            'quantidade_estoque' => $product['quantidade']
        ]
    ]);
} else {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Produto não encontrado para este código de barras']);
}
