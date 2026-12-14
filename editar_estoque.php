<?php
require_once (file_exists('include/session.php') ? 'include/' : '') . 'session.php';
start_secure_session();

$path = file_exists('include/auth.php') ? 'include/' : '';
require_once $path . 'auth.php';
require_once $path . 'conexao.php';

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'estoque', 'admin'])) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id > 0) {
    $stmtGet = $mysql->prepare("SELECT * FROM estoque WHERE id = ? AND empresa_id = ?");
    $stmtGet->bind_param("ii", $id, $_SESSION['empresa_id']);
    $stmtGet->execute();
    $data = $stmtGet->get_result()->fetch_assoc();
}

if (!$data) {
    header("Location: estoque.php?erro=produto_nao_encontrado");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btn_atualizar'])) {
    csrf_verify_form();

    $textFields = [
        'nome', 'descricao', 'codigo_produto', 'unidade', 'fornecedor', 'localizacao',
        'codigo_barras', 'categoria', 'fabricante', 'codigo_produto_fornecedor',
        'ncm', 'cfop', 'subcategoria', 'marca', 'modelo', 'cst_csosn', 'data_validade', 'lote'
    ];
    $decimalFields = [
        'preco_custo', 'ipi', 'substituicao_tributaria', 'margem_lucro',
        'preco_venda', 'peso', 'volume', 'frete',
        'preco_venda_minimo', 'pis_aliquota', 'cofins_aliquota'
    ];
    $intFields = ['quantidade', 'qtd_maxima', 'qtd_minima', 'qtd_fornecedor', 'ponto_reposicao'];

    $d = [];
    foreach ($textFields as $campo) {
        $d[$campo] = $_POST[$campo] ?? '';
    }
    foreach ($decimalFields as $campo) {
        $d[$campo] = isset($_POST[$campo]) && $_POST[$campo] !== '' ? max(0, (float)$_POST[$campo]) : 0;
    }
    foreach ($intFields as $campo) {
        $d[$campo] = isset($_POST[$campo]) && $_POST[$campo] !== '' ? max(0, (int)round((float)$_POST[$campo])) : 0;
    }
    $d['data_validade'] = $d['data_validade'] !== '' ? $d['data_validade'] : null;
    $status = ($_POST['status'] ?? 'ATIVO') === 'ATIVO' ? 'ATIVO' : 'INATIVO';
    $productOrigin = isset($_POST['origem_produto']) ? max(0, (int)$_POST['origem_produto']) : 0;

    $stmt = $mysql->prepare("UPDATE estoque SET
        nome=?, descricao=?, quantidade=?, codigo_produto=?, unidade=?, preco_custo=?,
        ipi=?, substituicao_tributaria=?, margem_lucro=?, preco_venda=?, fornecedor=?,
        localizacao=?, peso=?, volume=?, frete=?, qtd_maxima=?, qtd_minima=?,
        codigo_barras=?, categoria=?, fabricante=?, status=?, codigo_produto_fornecedor=?,
        qtd_fornecedor=?, ncm=?, cfop=?, subcategoria=?, marca=?, modelo=?,
        preco_venda_minimo=?, cst_csosn=?, origem_produto=?, pis_aliquota=?,
        cofins_aliquota=?, ponto_reposicao=?, data_validade=?, lote=?
        WHERE id = ? AND empresa_id = ?");

    $stmt->bind_param(
        "ssissdddddssdddiisssssisssssdsiddissii",
        $d['nome'], $d['descricao'], $d['quantidade'], $d['codigo_produto'], $d['unidade'], $d['preco_custo'],
        $d['ipi'], $d['substituicao_tributaria'], $d['margem_lucro'], $d['preco_venda'], $d['fornecedor'],
        $d['localizacao'], $d['peso'], $d['volume'], $d['frete'], $d['qtd_maxima'], $d['qtd_minima'],
        $d['codigo_barras'], $d['categoria'], $d['fabricante'], $status, $d['codigo_produto_fornecedor'],
        $d['qtd_fornecedor'], $d['ncm'], $d['cfop'], $d['subcategoria'], $d['marca'], $d['modelo'],
        $d['preco_venda_minimo'], $d['cst_csosn'], $productOrigin, $d['pis_aliquota'],
        $d['cofins_aliquota'], $d['ponto_reposicao'], $d['data_validade'], $d['lote'], $id, $_SESSION['empresa_id']
    );

    if ($stmt->execute()) {
        audit_log($mysql, 'produto_editado', 'estoque', $id, "Produto: " . $d['nome'] . ", status: $status");
        header("Location: estoque.php?sucesso_edit=1");
        exit;
    }
    error_log("[product] Update failed: " . $mysql->error);
}

$companyId = (int)$_SESSION['empresa_id'];
$categories = $mysql->query("SELECT nome FROM categorias WHERE status = 1 AND empresa_id = $companyId ORDER BY nome ASC");
$brands = $mysql->query("SELECT nome FROM marcas WHERE status = 1 AND empresa_id = $companyId ORDER BY nome ASC");
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar Produto - NexusFlow</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/estoque_edit.css">
</head>
<body>
<div class="container" style="display:flex;">
    <?php include 'include/sidebar.php'; ?>
    <div class="conteudo">
        <div class="header-edit">
            <h2><i class="bi bi-pencil-square"></i> Editando: <?= htmlspecialchars($data['nome'] ?? 'Produto') ?></h2>
            <a href="estoque.php" class="btn-voltar"><i class="bi bi-arrow-left"></i> Voltar</a>
        </div>

        <div class="card-erp">
            <form method="post">
                <?php csrf_field(); ?>
                <div class="grid-form">
                    <div class="section-title">1. Identificação</div>
                    <div><label>NOME</label><input type="text" name="nome" class="input-erp" value="<?= htmlspecialchars($data['nome'] ?? '') ?>"></div>
                    <div><label>SKU/CÓDIGO</label><input type="text" name="codigo_produto" class="input-erp" value="<?= htmlspecialchars($data['codigo_produto'] ?? '') ?>"></div>
                    <div><label>CÓDIGO DE BARRAS</label><input type="text" name="codigo_barras" class="input-erp" value="<?= htmlspecialchars($data['codigo_barras'] ?? '') ?>"></div>
                    <div style="grid-column: span 3;"><label>DESCRIÇÃO</label><textarea name="descricao" class="input-erp" rows="2"><?= htmlspecialchars($data['descricao'] ?? '') ?></textarea></div>

                    <div><label>CATEGORIA</label>
                        <select name="categoria" class="input-erp">
                            <option value="">Sem categoria</option>
                            <?php
                            $hasCategory = false;
                            while ($c = $categories->fetch_assoc()):
                                if ($c['nome'] === ($data['categoria'] ?? '')) $hasCategory = true;
                            ?>
                                <option value="<?= htmlspecialchars($c['nome']) ?>" <?= $c['nome'] === ($data['categoria'] ?? '') ? 'selected' : '' ?>><?= htmlspecialchars($c['nome']) ?></option>
                            <?php endwhile; ?>
                            <?php if (!$hasCategory && !empty($data['categoria'])): ?>
                                <option value="<?= htmlspecialchars($data['categoria']) ?>" selected><?= htmlspecialchars($data['categoria']) ?> (não cadastrada)</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div><label>SUBCATEGORIA</label><input type="text" name="subcategoria" class="input-erp" value="<?= htmlspecialchars($data['subcategoria'] ?? '') ?>"></div>
                    <div><label>MARCA</label>
                        <select name="marca" class="input-erp">
                            <option value="">Sem marca</option>
                            <?php
                            $hasBrand = false;
                            while ($m = $brands->fetch_assoc()):
                                if ($m['nome'] === ($data['marca'] ?? '')) $hasBrand = true;
                            ?>
                                <option value="<?= htmlspecialchars($m['nome']) ?>" <?= $m['nome'] === ($data['marca'] ?? '') ? 'selected' : '' ?>><?= htmlspecialchars($m['nome']) ?></option>
                            <?php endwhile; ?>
                            <?php if (!$hasBrand && !empty($data['marca'])): ?>
                                <option value="<?= htmlspecialchars($data['marca']) ?>" selected><?= htmlspecialchars($data['marca']) ?> (não cadastrada)</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div><label>MODELO</label><input type="text" name="modelo" class="input-erp" value="<?= htmlspecialchars($data['modelo'] ?? '') ?>"></div>
                    <div><label>FABRICANTE</label><input type="text" name="fabricante" class="input-erp" value="<?= htmlspecialchars($data['fabricante'] ?? '') ?>"></div>

                    <div class="section-title">2. Valores e Estoque</div>
                    <div><label>PREÇO CUSTO</label><input type="number" step="0.01" min="0" name="preco_custo" class="input-erp" value="<?= (float)($data['preco_custo'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>PREÇO VENDA</label><input type="number" step="0.01" min="0" name="preco_venda" class="input-erp" value="<?= (float)($data['preco_venda'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>PREÇO VENDA MÍNIMO</label><input type="number" step="0.01" min="0" name="preco_venda_minimo" class="input-erp" value="<?= (float)($data['preco_venda_minimo'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>MARGEM DE LUCRO (%)</label><input type="number" step="0.01" name="margem_lucro" class="input-erp" value="<?= (float)($data['margem_lucro'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>QUANTIDADE ATUAL</label><input type="number" step="1" min="0" name="quantidade" class="input-erp" value="<?= (int)($data['quantidade'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>QTD MÍNIMA</label><input type="number" step="1" min="0" name="qtd_minima" class="input-erp" value="<?= (int)($data['qtd_minima'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>QTD MÁXIMA</label><input type="number" step="1" min="0" name="qtd_maxima" class="input-erp" value="<?= (int)($data['qtd_maxima'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>PONTO DE REPOSIÇÃO</label><input type="number" step="1" min="0" name="ponto_reposicao" class="input-erp" value="<?= (int)($data['ponto_reposicao'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>UNIDADE</label><select name="unidade" class="input-erp"><option value="KG" <?= ($data["unidade"] ?? "") === "KG" ? "selected" : "" ?>>KG</option><option value="PEÇA" <?= ($data["unidade"] ?? "") === "PEÇA" ? "selected" : "" ?>>PEÇA</option><option value="ROLO" <?= ($data["unidade"] ?? "") === "ROLO" ? "selected" : "" ?>>ROLO</option></select></div>
                    <div><label>STATUS</label><select name="status" class="input-erp"><option value="ATIVO" <?= ($data["status"] ?? "") === "ATIVO" ? "selected" : "" ?>>ATIVO</option><option value="INATIVO" <?= ($data["status"] ?? "") === "INATIVO" ? "selected" : "" ?>>INATIVO</option></select></div>

                    <div class="section-title">3. Informações Fiscais (NCM/CFOP/IPI)</div>
                    <div><label>NCM</label><input type="text" name="ncm" class="input-erp" value="<?= htmlspecialchars($data['ncm'] ?? '') ?>"></div>
                    <div><label>CFOP</label><input type="text" name="cfop" class="input-erp" value="<?= htmlspecialchars($data['cfop'] ?? '') ?>"></div>
                    <div><label>CST/CSOSN</label><input type="text" name="cst_csosn" class="input-erp" value="<?= htmlspecialchars($data['cst_csosn'] ?? '') ?>"></div>
                    <div><label>ORIGEM DO PRODUTO</label><input type="number" step="1" min="0" name="origem_produto" class="input-erp" value="<?= (int)($data['origem_produto'] ?? 0) ?>"></div>
                    <div><label>IPI (%)</label><input type="number" step="0.01" min="0" name="ipi" class="input-erp" value="<?= (float)($data['ipi'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>SUBST. TRIB. (R$)</label><input type="number" step="0.01" min="0" name="substituicao_tributaria" class="input-erp" value="<?= (float)($data['substituicao_tributaria'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>PIS (%)</label><input type="number" step="0.01" min="0" name="pis_aliquota" class="input-erp" value="<?= (float)($data['pis_aliquota'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>COFINS (%)</label><input type="number" step="0.01" min="0" name="cofins_aliquota" class="input-erp" value="<?= (float)($data['cofins_aliquota'] ?? 0) ?>" onfocus="this.select()"></div>

                    <div class="section-title">4. Logística e Fornecedor</div>
                    <div><label>FORNECEDOR</label><input type="text" name="fornecedor" class="input-erp" value="<?= htmlspecialchars($data['fornecedor'] ?? '') ?>"></div>
                    <div><label>CÓD. PRODUTO NO FORNECEDOR</label><input type="text" name="codigo_produto_fornecedor" class="input-erp" value="<?= htmlspecialchars($data['codigo_produto_fornecedor'] ?? '') ?>"></div>
                    <div><label>QTD POR EMBALAGEM FORNECEDOR</label><input type="number" step="1" min="0" name="qtd_fornecedor" class="input-erp" value="<?= (int)($data['qtd_fornecedor'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>LOCALIZAÇÃO</label><input type="text" name="localizacao" class="input-erp" value="<?= htmlspecialchars($data['localizacao'] ?? '') ?>"></div>
                    <div><label>PESO (KG)</label><input type="number" step="0.001" min="0" name="peso" class="input-erp" value="<?= (float)($data['peso'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>VOLUME</label><input type="number" step="0.01" min="0" name="volume" class="input-erp" value="<?= (float)($data['volume'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>FRETE (R$)</label><input type="number" step="0.01" min="0" name="frete" class="input-erp" value="<?= (float)($data['frete'] ?? 0) ?>" onfocus="this.select()"></div>
                    <div><label>LOTE</label><input type="text" name="lote" class="input-erp" value="<?= htmlspecialchars($data['lote'] ?? '') ?>"></div>
                    <div><label>VALIDADE</label><input type="date" name="data_validade" class="input-erp" value="<?= $data['data_validade'] ?? '' ?>"></div>
                </div>

                <div class="form-actions">
                    <button type="submit" name="btn_atualizar" class="btn-save">ATUALIZAR DADOS DO PRODUTO</button>
                </div>
            </form>
        </div>
    </div>
</div>
</body>
</html>
