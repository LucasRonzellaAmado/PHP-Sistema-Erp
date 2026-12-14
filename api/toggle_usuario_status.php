<?php
require_once '../include/auth.php';

$myRole = strtolower($_SESSION['nivel'] ?? '');
if (!in_array($myRole, ['admin', 'gerente'], true)) {
    header("Location: ../home.php?erro=sem_permissao");
    exit;
}
$isAdmin = $myRole === 'admin';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$isCsrfValid = isset($_GET['csrf']) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_GET['csrf']);

if ($id > 0 && $isCsrfValid && $id != $_SESSION['id']) {
    $stmt = $mysql->prepare("SELECT nivel, status FROM usuarios WHERE id = ? AND empresa_id = ?");
    $stmt->bind_param("ii", $id, $_SESSION['empresa_id']);
    $stmt->execute();
    $target = $stmt->get_result()->fetch_assoc();

    // Managers cannot change the status of admin accounts.
    if ($target && !$isAdmin && strtolower($target['nivel']) === 'admin') {
        $target = null;
    }

    if ($target) {
        $willDeactivate = (string)$target['status'] === '1';
        $isLocked = false;

        // Never deactivate the last active administrator.
        if ($willDeactivate && strtolower($target['nivel']) === 'admin') {
            $stmtCount = $mysql->prepare("SELECT COUNT(*) as total FROM usuarios WHERE nivel = 'admin' AND status = 1 AND empresa_id = ?");
            $stmtCount->bind_param("i", $_SESSION['empresa_id']);
            $stmtCount->execute();
            $adminCount = $stmtCount->get_result()->fetch_assoc()['total'];
            $isLocked = $adminCount <= 1;
        }

        if (!$isLocked) {
            $newStatus = $willDeactivate ? '0' : '1';
            $stmtUpdate = $mysql->prepare("UPDATE usuarios SET status = ? WHERE id = ? AND empresa_id = ?");
            $stmtUpdate->bind_param("sii", $newStatus, $id, $_SESSION['empresa_id']);
            $stmtUpdate->execute();
            audit_log($mysql, $willDeactivate ? 'desativar_usuario' : 'reativar_usuario', 'usuarios', $id);
        }
    }
}

header("Location: ../usuarios.php?sucesso=1");
exit;
