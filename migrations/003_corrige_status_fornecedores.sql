-- 003: Verification only. fornecedores.status is ENUM('Ativo','Inativo') and requires no change.
-- Kept for history; it only runs a SELECT and does not modify data.

SELECT id, razao_social, status FROM fornecedores;
