<?php
require_once '../include/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'caixa', 'admin'])) {
    echo json_encode(['results' => []]);
    exit;
}

$term = isset($_GET['q']) ? trim($_GET['q']) : '';

if ($term === '') {
    echo json_encode(['results' => []]);
    exit;
}

$like = '%' . $term . '%';
$prefix = $term . '%';

$stmt = $mysql->prepare(
    "SELECT id, nome,
        CASE WHEN preco_venda > 0 THEN preco_venda WHEN preco > 0 THEN preco ELSE 0 END as preco_venda,
        quantidade
     FROM estoque
     WHERE status = 'ATIVO' AND empresa_id = ?
       AND (nome LIKE ? OR CAST(id AS CHAR) LIKE ? OR codigo_barras LIKE ? OR codigo_produto LIKE ?)
     ORDER BY nome ASC
     LIMIT 20"
);
$stmt->bind_param("issss", $_SESSION['empresa_id'], $like, $prefix, $prefix, $prefix);
$stmt->execute();
$result = $stmt->get_result();

$results = [];
while ($p = $result->fetch_assoc()) {
    $price = (float)$p['preco_venda'];
    $results[] = [
        'id' => (int)$p['id'],
        'text' => $p['id'] . ' - ' . $p['nome'] . ' (R$ ' . number_format($price, 2, ',', '.') . ')'
                  . ((int)$p['quantidade'] > 0 ? ' — estoque: ' . (int)$p['quantidade'] : ' — SEM ESTOQUE'),
        'nome' => $p['nome'],
        'preco' => $price,
        'quantidade' => (int)$p['quantidade'],
    ];
}

echo json_encode(['results' => $results]);
