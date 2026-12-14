<?php
require_once '../include/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'admin'])) {
    echo json_encode(['success' => false, 'message' => 'Sem permissão para esta ação']);
    exit;
}

csrf_verify_json();

$data = json_decode(file_get_contents('php://input'), true);
$id = isset($data['id']) ? intval($data['id']) : 0;
$newStatus = $data['status'] ?? '';

if ($id <= 0 || !in_array($newStatus, ['Aprovado', 'Cancelado'], true)) {
    echo json_encode(['success' => false, 'message' => 'Dados inválidos.']);
    exit;
}

$stmt = $mysql->prepare("UPDATE orcamentos SET status = ? WHERE id = ? AND status = 'Pendente' AND empresa_id = ?");
$stmt->bind_param("sii", $newStatus, $id, $_SESSION['empresa_id']);
$stmt->execute();

if ($stmt->affected_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Orçamento não encontrado ou já finalizado.']);
    exit;
}

audit_log($mysql, strtolower($newStatus) === 'aprovado' ? 'aprovar_orcamento' : 'cancelar_orcamento', 'orcamentos', $id);
echo json_encode(['success' => true]);
