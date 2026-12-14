<?php
require_once '../include/auth.php';

if (strtolower($_SESSION['nivel'] ?? '') !== 'super_admin') {
    header("Location: ../home.php?erro=sem_permissao");
    exit;
}

$companyId = isset($_GET['id']) ? intval($_GET['id']) : 0;
$isCsrfValid = isset($_GET['csrf']) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_GET['csrf']);

if ($companyId > 0 && $isCsrfValid) {
    $stmt = $mysql->prepare("SELECT status FROM empresas WHERE id = ?");
    $stmt->bind_param("i", $companyId);
    $stmt->execute();
    $company = $stmt->get_result()->fetch_assoc();

    if ($company) {
        $newStatus = strtolower($company['status']) === 'ativo' ? 'Inativo' : 'Ativo';
        $stmtUpdate = $mysql->prepare("UPDATE empresas SET status = ? WHERE id = ?");
        $stmtUpdate->bind_param("si", $newStatus, $companyId);
        $stmtUpdate->execute();
        audit_log($mysql, $newStatus === 'Inativo' ? 'desativar_empresa' : 'reativar_empresa', 'empresas', $companyId);
    }
}

header("Location: ../empresas.php?sucesso=1");
exit;
