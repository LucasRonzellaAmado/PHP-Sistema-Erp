<?php
require_once '../include/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'admin'])) {
    echo json_encode(['saldo' => 0, 'limite' => 0]);
    exit;
}

$customerId = isset($_GET['id_cliente']) ? intval($_GET['id_cliente']) : 0;

if ($customerId <= 0) {
    echo json_encode(['saldo' => 0, 'limite' => 0]);
    exit;
}

$stmt = $mysql->prepare("SELECT COALESCE(SUM(valor), 0) as saldo FROM contas_receber WHERE id_cliente = ? AND status = 'Pendente' AND empresa_id = ?");
$stmt->bind_param("ii", $customerId, $_SESSION['empresa_id']);
$stmt->execute();
$balance = (float)$stmt->get_result()->fetch_assoc()['saldo'];

$stmtCustomer = $mysql->prepare("SELECT limite_credito, validar_limite FROM clientes WHERE id = ? AND empresa_id = ?");
$stmtCustomer->bind_param("ii", $customerId, $_SESSION['empresa_id']);
$stmtCustomer->execute();
$customer = $stmtCustomer->get_result()->fetch_assoc();

echo json_encode([
    'saldo' => $balance,
    'limite' => $customer ? (float)$customer['limite_credito'] : 0,
    'validar_limite' => $customer ? (int)$customer['validar_limite'] : 0,
]);
