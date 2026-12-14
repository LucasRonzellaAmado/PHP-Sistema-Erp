<?php
require_once '../include/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'admin'])) {
    http_response_code(403);
    echo json_encode(['sucesso' => false, 'mensagem' => 'Sem permissão.']);
    exit;
}

$customerId = intval($_GET['id_cliente'] ?? 0);

$stmt = $mysql->prepare("SELECT id, tipo_pessoa, nome, nome_fantasia, cpf_cnpj, email, celular, cep, endereco, numero, bairro, cidade, estado, limite_credito, validar_limite
                         FROM clientes WHERE id = ? AND empresa_id = ?");
$stmt->bind_param("ii", $customerId, $_SESSION['empresa_id']);
$stmt->execute();
$customer = $stmt->get_result()->fetch_assoc();

if (!$customer) {
    http_response_code(404);
    echo json_encode(['sucesso' => false, 'mensagem' => 'Cliente não encontrado.']);
    exit;
}

$customer['limite_credito'] = (float)$customer['limite_credito'];
$customer['validar_limite'] = (int)$customer['validar_limite'];

echo json_encode(['sucesso' => true, 'cliente' => $customer], JSON_INVALID_UTF8_SUBSTITUTE);
