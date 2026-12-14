<?php
require_once '../include/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'admin'])) {
    echo json_encode([]);
    exit;
}

$customerId = isset($_GET['id_cliente']) ? intval($_GET['id_cliente']) : 0;

if ($customerId > 0) {
    $sql = "SELECT
                v.id,
                v.data_venda,
                v.forma_pagamento AS metodo_pagamento,
                vi.quantidade,
                vi.preco_unitario AS valor_venda,
                COALESCE(e.nome, CONCAT('Produto #', vi.id_produto)) AS nome_produto
            FROM vendas v
            JOIN venda_itens vi ON vi.id_venda = v.id
            LEFT JOIN estoque e ON vi.id_produto = e.id
            WHERE v.id_cliente = ? AND v.empresa_id = ?
            ORDER BY v.data_venda DESC";

    $stmt = $mysql->prepare($sql);
    $stmt->bind_param("ii", $customerId, $_SESSION['empresa_id']);
    $stmt->execute();
    $result = $stmt->get_result();

    $sales = [];
    while ($row = $result->fetch_assoc()) {
        $row['data_venda'] = $row['data_venda'] ? date('d/m/Y H:i', strtotime($row['data_venda'])) : '---';
        $sales[] = $row;
    }

    echo json_encode($sales);
} else {
    echo json_encode([]);
}
