<?php
require_once '../include/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'admin', 'caixa', 'vendedor', 'entregador'])) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Sem permissão para esta ação']);
    exit;
}

csrf_verify_json();

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['id_venda'])) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Dados incompletos']);
    exit;
}

$saleId = intval($data['id_venda']);
$newStatus = in_array($data['status'] ?? '', ['Pendente', 'Em Rota', 'Entregue'], true) ? $data['status'] : null;
$courier = isset($data['entregador']) ? trim($data['entregador']) : null;

if (!$newStatus) {
    echo json_encode(['sucesso' => false, 'mensagem' => 'Status inválido']);
    exit;
}

// Couriers can only take unassigned orders (always under their own name) and complete their own deliveries.
if (strtolower($_SESSION['nivel']) === 'entregador') {
    $courier = $_SESSION['nome'] ?? '';

    $stmtOwner = $mysql->prepare("SELECT v.status_entrega, e.entregador FROM vendas v JOIN venda_entregas e ON e.id_venda = v.id
                                  WHERE v.id = ? AND v.empresa_id = ?");
    $stmtOwner->bind_param("ii", $saleId, $_SESSION['empresa_id']);
    $stmtOwner->execute();
    $delivery = $stmtOwner->get_result()->fetch_assoc();

    $canTake = $delivery && $newStatus === 'Em Rota' && $delivery['status_entrega'] === 'Pendente';
    $canComplete = $delivery && $newStatus === 'Entregue' && $delivery['status_entrega'] === 'Em Rota' && $delivery['entregador'] === $courier;
    if (!$canTake && !$canComplete) {
        echo json_encode(['sucesso' => false, 'mensagem' => 'Esta entrega não está disponível para você.']);
        exit;
    }
}

try {
    $mysql->begin_transaction();

    $stmtSale = $mysql->prepare("UPDATE vendas SET status_entrega = ? WHERE id = ? AND empresa_id = ?");
    $stmtSale->bind_param("sii", $newStatus, $saleId, $_SESSION['empresa_id']);
    $stmtSale->execute();

    if ($courier) {
        $stmtDelivery = $mysql->prepare("UPDATE venda_entregas SET entregador = ? WHERE id_venda = ? AND empresa_id = ?");
        $stmtDelivery->bind_param("sii", $courier, $saleId, $_SESSION['empresa_id']);
        $stmtDelivery->execute();
    }

    $mysql->commit();
    audit_log($mysql, 'entrega_status', 'vendas', $saleId, "Status: $newStatus" . ($courier ? ", entregador: $courier" : ''));
    echo json_encode(['sucesso' => true]);

} catch (Exception $e) {
    $mysql->rollback();
    error_log("[delivery] Status update failed: " . $e->getMessage());
    echo json_encode(['sucesso' => false, 'mensagem' => 'Erro ao atualizar status.']);
}