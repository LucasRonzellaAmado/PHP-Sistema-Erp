<?php
require_once 'include/auth.php';

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'admin'])) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$isCsrfValid = isset($_GET['csrf']) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_GET['csrf']);
$success = false;

if ($id > 0 && $isCsrfValid) {
    $stmt = $mysql->prepare("UPDATE orcamentos SET status = 'Aprovado', data_aprovacao = NOW() WHERE id = ? AND status = 'Pendente' AND empresa_id = ?");
    $stmt->bind_param("ii", $id, $_SESSION['empresa_id']);
    $stmt->execute();
    $success = $stmt->affected_rows > 0;
    if ($success) {
        audit_log($mysql, 'aprovar_orcamento', 'orcamentos', $id);
    }
}

header("Location: historico-orcamento.php?aprovado=" . ($success ? '1' : '0'));
exit;
