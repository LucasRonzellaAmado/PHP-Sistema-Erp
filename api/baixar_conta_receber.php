<?php
require_once '../include/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'admin'])) {
    echo json_encode(['success' => false, 'message' => 'Sem permissão para esta ação']);
    exit;
}

csrf_verify_json();

$data = json_decode(file_get_contents('php://input'), true);
$id = isset($data['id']) ? intval($data['id']) : 0;

if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Conta inválida.']);
    exit;
}

$stmt = $mysql->prepare("UPDATE contas_receber SET status = 'Recebido', data_recebimento = NOW() WHERE id = ? AND status = 'Pendente' AND empresa_id = ?");
$stmt->bind_param("ii", $id, $_SESSION['empresa_id']);
$stmt->execute();

if ($stmt->affected_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Conta não encontrada ou já baixada.']);
    exit;
}

audit_log($mysql, 'baixar_conta_receber', 'contas_receber', $id);
echo json_encode(['success' => true]);
