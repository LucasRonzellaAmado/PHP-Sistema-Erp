<?php
/**
 * Writes an entry to the audit log (log_auditoria).
 *
 * Failures are logged and swallowed on purpose: auditing must never break
 * the user action that triggered it.
 *
 * @param mysqli      $mysql
 * @param string      $action    Machine-readable action, e.g. "venda_finalizada".
 * @param string|null $entity    Affected table.
 * @param int|null    $entityId  Affected record id.
 * @param string|null $details   Free text, truncated to the column size (500).
 * @param int|null    $companyId Overrides the session company (needed before login, e.g. failed logins).
 */
function audit_log($mysql, $action, $entity = null, $entityId = null, $details = null, $companyId = null): void {
    $userId = $_SESSION['id'] ?? null;
    $userName = $_SESSION['nome'] ?? null;
    // log_auditoria.empresa_id is NOT NULL; 0 marks events that belong to no company.
    $companyId = (int)($companyId ?? $_SESSION['empresa_id'] ?? 0);
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;

    if ($details !== null) {
        $details = mb_substr($details, 0, 500, 'UTF-8');
    }

    try {
        $stmt = $mysql->prepare("INSERT INTO log_auditoria (usuario_id, usuario_nome, acao, entidade, entidade_id, detalhes, ip, empresa_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            error_log("[audit] Prepare failed for action '$action' (is migration 008 applied?): " . $mysql->error);
            return;
        }
        $stmt->bind_param("isssissi", $userId, $userName, $action, $entity, $entityId, $details, $ip, $companyId);
        if (!$stmt->execute()) {
            error_log("[audit] Insert failed for action '$action': " . $stmt->error);
        }
    } catch (Throwable $e) {
        error_log("[audit] Failed to record action '$action': " . $e->getMessage());
    }
}
