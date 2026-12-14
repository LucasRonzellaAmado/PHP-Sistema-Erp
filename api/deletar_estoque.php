<?php
require_once '../include/auth.php';

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'estoque', 'admin'])) {
    header("Location: ../home.php?erro=sem_permissao");
    exit;
}

$productId = isset($_GET['id']) ? intval($_GET['id']) : 0;
$isCsrfValid = isset($_GET['csrf']) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_GET['csrf']);

if ($productId > 0 && $isCsrfValid) {
    // Soft delete: sale and quote items still reference this product, so a hard DELETE would break history.
    $stmt = $mysql->prepare("UPDATE estoque SET status = 'INATIVO' WHERE id = ? AND empresa_id = ?");
    $stmt->bind_param("ii", $productId, $_SESSION['empresa_id']);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        audit_log($mysql, 'produto_desativado', 'estoque', $productId);
    }
}

header("Location: ../estoque.php?produto_desativado=1");
exit;
