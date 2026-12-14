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
    echo json_encode(['success' => false, 'message' => 'Nota fiscal inválida.']);
    exit;
}

$stmt = $mysql->prepare("UPDATE notas_fiscais SET status = 'Cancelada' WHERE id = ? AND status != 'Cancelada' AND empresa_id = ?");
$stmt->bind_param("ii", $id, $_SESSION['empresa_id']);
$stmt->execute();

if ($stmt->affected_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Nota fiscal não encontrada ou já cancelada.']);
    exit;
}

$reason = isset($data['motivo']) ? trim($data['motivo']) : null;
audit_log($mysql, 'cancelar_nf', 'notas_fiscais', $id, $reason);
echo json_encode(['success' => true]);
