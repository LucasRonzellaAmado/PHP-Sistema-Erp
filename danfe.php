<?php
/**
 * DANFE-style preview of a sale. It is a demonstration document only:
 * it is not an NF-e, has no SEFAZ authorization and carries no fiscal value.
 */
require_once 'include/auth.php';

if (!isset($_SESSION['nivel']) || !in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'caixa', 'admin'])) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

$saleId = intval($_GET['venda'] ?? 0);
$companyId = (int)$_SESSION['empresa_id'];

$stmtSale = $mysql->prepare("SELECT v.*, u.nome AS vendedor FROM vendas v LEFT JOIN usuarios u ON v.usuario_id = u.id WHERE v.id = ? AND v.empresa_id = ?");
$stmtSale->bind_param("ii", $saleId, $companyId);
$stmtSale->execute();
$sale = $stmtSale->get_result()->fetch_assoc();
if (!$sale) exit("Venda não encontrada.");

$stmtCompany = $mysql->prepare("SELECT * FROM empresas WHERE id = ?");
$stmtCompany->bind_param("i", $companyId);
$stmtCompany->execute();
$company = $stmtCompany->get_result()->fetch_assoc() ?: [];

$customer = [];
if (!empty($sale['id_cliente'])) {
    $stmtCustomer = $mysql->prepare("SELECT * FROM clientes WHERE id = ? AND empresa_id = ?");
    $stmtCustomer->bind_param("ii", $sale['id_cliente'], $companyId);
    $stmtCustomer->execute();
    $customer = $stmtCustomer->get_result()->fetch_assoc() ?: [];
}

$stmtItems = $mysql->prepare("SELECT vi.quantidade, vi.preco_unitario, vi.valor_total_item, e.nome, e.codigo_produto, e.unidade
                              FROM venda_itens vi LEFT JOIN estoque e ON vi.id_produto = e.id
                              WHERE vi.id_venda = ? AND vi.empresa_id = ?");
$stmtItems->bind_param("ii", $saleId, $companyId);
$stmtItems->execute();
$items = $stmtItems->get_result()->fetch_all(MYSQLI_ASSOC);

$productsTotal = 0;
foreach ($items as $it) $productsTotal += (float)$it['valor_total_item'];
$saleTotal = (float)$sale['valor_total'];
$discount = max(0, $productsTotal - $saleTotal);

function h($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function money($v) { return number_format((float)$v, 2, ',', '.'); }

$number = str_pad((string)$saleId, 9, '0', STR_PAD_LEFT);
$numberFmt = substr($number, 0, 3) . '.' . substr($number, 3, 3) . '.' . substr($number, 6, 3);
$issued = $sale['data_venda'] ? date('d/m/Y', strtotime($sale['data_venda'])) : '';
$issuedTime = $sale['data_venda'] ? date('H:i:s', strtotime($sale['data_venda'])) : '';
$companyName = $company['razao_social'] ?? ($company['nome_fantasia'] ?? 'NexusFlow');
$customerAddress = trim(($customer['endereco'] ?? '') . ', ' . ($customer['numero'] ?? ''), ', ');
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<title>DANFE (sem valor fiscal) - Venda #<?= $saleId ?></title>
<script src="https://cdn.jsdelivr.net/npm/html2pdf.js@0.10.2/dist/html2pdf.bundle.min.js"></script>
<style>
    * { box-sizing: border-box; }
    body { background: #e5e7eb; margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; }
    .toolbar { text-align: center; padding: 12px; }
    .toolbar button { background: #2563eb; color: #fff; border: 0; padding: 10px 18px; border-radius: 6px; font-weight: bold; cursor: pointer; margin: 0 4px; }
    .toolbar button.sec { background: #64748b; }
    #danfe { width: 200mm; min-height: 287mm; margin: 0 auto 20px; background: #fff; padding: 5mm; position: relative; font-size: 7pt; overflow: hidden; }
    .watermark { position: absolute; top: 40%; left: 50%; transform: translate(-50%, -50%) rotate(-30deg); font-size: 46pt; font-weight: bold; color: rgba(220, 38, 38, 0.18); white-space: nowrap; pointer-events: none; z-index: 5; }
    .notice { border: 1px solid #000; background: #fee2e2; text-align: center; font-weight: bold; font-size: 8pt; padding: 2mm; margin-bottom: 1.5mm; }
    table.box { width: 100%; border-collapse: collapse; margin-bottom: 1.5mm; }
    table.box td { border: 1px solid #000; padding: 0.8mm 1.2mm; vertical-align: top; }
    .lbl { display: block; font-size: 5.5pt; text-transform: uppercase; }
    .val { display: block; font-size: 8pt; font-weight: bold; min-height: 3.5mm; }
    .section { font-size: 6.5pt; font-weight: bold; text-transform: uppercase; margin: 1mm 0 0.5mm; }
    .center { text-align: center; }
    .right { text-align: right; }
    .emit-name { font-size: 11pt; font-weight: bold; }
    .danfe-title { font-size: 13pt; font-weight: bold; }
    .key { font-family: 'Courier New', monospace; font-size: 8pt; letter-spacing: 0.5px; }
    .nokey { height: 11mm; border: 1px dashed #000; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 9pt; }
    table.items { width: 100%; border-collapse: collapse; }
    table.items th, table.items td { border: 1px solid #000; padding: 0.8mm 1mm; font-size: 6.5pt; }
    table.items th { font-size: 5.5pt; background: #f3f4f6; }
    .items-wrap { min-height: 95mm; }
    @media print { body { background: #fff; } .toolbar { display: none; } #danfe { margin: 0; } }
</style>
</head>
<body>
<div class="toolbar">
    <button id="btn_pdf">BAIXAR PDF</button>
    <button class="sec" onclick="window.print()">IMPRIMIR</button>
    <button class="sec" onclick="window.close()">FECHAR</button>
</div>

<div id="danfe">
    <div class="watermark">SEM VALOR FISCAL</div>
    <div class="notice">DOCUMENTO DE DEMONSTRAÇÃO — SEM VALOR FISCAL — NÃO É NF-e E NÃO FOI AUTORIZADO PELA SEFAZ</div>

    <!-- Receipt stub -->
    <table class="box">
        <tr>
            <td style="width:80%"><span class="lbl">Recebemos de <?= h($companyName) ?> os produtos constantes do documento indicado ao lado</span><span class="val">&nbsp;</span></td>
            <td rowspan="2" class="center" style="width:20%"><span class="danfe-title" style="font-size:10pt">DANFE</span><br>Nº <?= $numberFmt ?><br>SÉRIE 001</td>
        </tr>
        <tr><td><span class="lbl">Data de recebimento &nbsp;&nbsp;|&nbsp;&nbsp; Identificação e assinatura do recebedor</span><span class="val">&nbsp;</span></td></tr>
    </table>

    <!-- Issuer / DANFE header -->
    <table class="box">
        <tr>
            <td style="width:40%" class="center">
                <div class="emit-name"><?= h($companyName) ?></div>
                <?= h($company['endereco'] ?? '') ?><br>
                <?= h($company['cidade'] ?? '') ?><?= !empty($company['estado']) ? ' - ' . h($company['estado']) : '' ?><br>
                <?= !empty($company['telefone']) ? 'Fone: ' . h($company['telefone']) : '' ?>
            </td>
            <td style="width:18%" class="center">
                <div class="danfe-title">DANFE</div>
                Documento Auxiliar da<br>Nota Fiscal Eletrônica<br><br>
                0 - ENTRADA<br>1 - SAÍDA &nbsp;<b style="border:1px solid #000;padding:0 2mm">1</b><br><br>
                <b>Nº <?= $numberFmt ?></b><br><b>SÉRIE 001</b><br>FOLHA 1/1
            </td>
            <td style="width:42%">
                <div class="nokey">SEM CHAVE DE ACESSO — SEM VALOR FISCAL</div>
                <span class="lbl" style="margin-top:1mm">Chave de acesso</span>
                <span class="val key">0000 0000 0000 0000 0000 0000 0000 0000 0000 0000 0000</span>
                <span class="lbl" style="margin-top:1mm">Consulta de autenticidade</span>
                <span class="val">Não disponível — documento não autorizado</span>
            </td>
        </tr>
    </table>

    <table class="box">
        <tr>
            <td style="width:60%"><span class="lbl">Natureza da operação</span><span class="val">VENDA DE MERCADORIA</span></td>
            <td><span class="lbl">Protocolo de autorização de uso</span><span class="val">SEM PROTOCOLO — SEM VALOR FISCAL</span></td>
        </tr>
    </table>
    <table class="box">
        <tr>
            <td><span class="lbl">Inscrição estadual</span><span class="val">&nbsp;</span></td>
            <td><span class="lbl">Insc. estadual do subst. trib.</span><span class="val">&nbsp;</span></td>
            <td><span class="lbl">CNPJ</span><span class="val"><?= h($company['cnpj'] ?? '') ?></span></td>
        </tr>
    </table>

    <div class="section">Destinatário / Remetente</div>
    <table class="box">
        <tr>
            <td style="width:55%"><span class="lbl">Nome / Razão social</span><span class="val"><?= h($customer['nome'] ?? 'CONSUMIDOR FINAL') ?></span></td>
            <td style="width:25%"><span class="lbl">CNPJ / CPF</span><span class="val"><?= h($customer['cpf_cnpj'] ?? '') ?></span></td>
            <td><span class="lbl">Data da emissão</span><span class="val"><?= $issued ?></span></td>
        </tr>
        <tr>
            <td><span class="lbl">Endereço</span><span class="val"><?= h($customerAddress) ?></span></td>
            <td><span class="lbl">Bairro / Distrito</span><span class="val"><?= h($customer['bairro'] ?? '') ?></span></td>
            <td><span class="lbl">Data da saída</span><span class="val"><?= $issued ?></span></td>
        </tr>
        <tr>
            <td><span class="lbl">Município</span><span class="val"><?= h($customer['cidade'] ?? '') ?></span></td>
            <td><span class="lbl">UF &nbsp;|&nbsp; CEP</span><span class="val"><?= h($customer['estado'] ?? '') ?> &nbsp; <?= h($customer['cep'] ?? '') ?></span></td>
            <td><span class="lbl">Hora da saída</span><span class="val"><?= $issuedTime ?></span></td>
        </tr>
    </table>

    <div class="section">Fatura / Pagamento</div>
    <table class="box">
        <tr><td><span class="lbl">Forma de pagamento</span><span class="val"><?= h($sale['forma_pagamento'] ?? '') ?></span></td></tr>
    </table>

    <div class="section">Cálculo do imposto</div>
    <table class="box">
        <tr>
            <td><span class="lbl">Base de cálc. do ICMS</span><span class="val right">0,00</span></td>
            <td><span class="lbl">Valor do ICMS</span><span class="val right">0,00</span></td>
            <td><span class="lbl">Base cálc. ICMS ST</span><span class="val right">0,00</span></td>
            <td><span class="lbl">Valor do ICMS ST</span><span class="val right">0,00</span></td>
            <td><span class="lbl">Valor total dos produtos</span><span class="val right"><?= money($productsTotal) ?></span></td>
        </tr>
        <tr>
            <td><span class="lbl">Valor do frete</span><span class="val right">0,00</span></td>
            <td><span class="lbl">Valor do seguro</span><span class="val right">0,00</span></td>
            <td><span class="lbl">Desconto</span><span class="val right"><?= money($discount) ?></span></td>
            <td><span class="lbl">Valor do IPI</span><span class="val right">0,00</span></td>
            <td><span class="lbl">Valor total da nota</span><span class="val right"><?= money($saleTotal) ?></span></td>
        </tr>
    </table>

    <div class="section">Transportador / Volumes transportados</div>
    <table class="box">
        <tr>
            <td style="width:45%"><span class="lbl">Razão social</span><span class="val">&nbsp;</span></td>
            <td><span class="lbl">Frete por conta</span><span class="val">9 - SEM FRETE</span></td>
            <td><span class="lbl">Placa do veículo</span><span class="val">&nbsp;</span></td>
            <td><span class="lbl">UF</span><span class="val">&nbsp;</span></td>
        </tr>
    </table>

    <div class="section">Dados dos produtos / serviços</div>
    <div class="items-wrap">
        <table class="items">
            <thead>
                <tr>
                    <th>CÓDIGO</th><th>DESCRIÇÃO DO PRODUTO / SERVIÇO</th><th>NCM/SH</th><th>CST</th><th>CFOP</th>
                    <th>UN</th><th>QUANT.</th><th>VALOR UNIT.</th><th>VALOR TOTAL</th><th>BC ICMS</th><th>V. ICMS</th><th>ALÍQ. ICMS</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                <tr>
                    <td><?= h($it['codigo_produto'] ?? '') ?></td>
                    <td><?= h($it['nome'] ?? 'PRODUTO NÃO ENCONTRADO') ?></td>
                    <td class="center">—</td>
                    <td class="center">—</td>
                    <td class="center">5102</td>
                    <td class="center"><?= h($it['unidade'] ?? 'UN') ?></td>
                    <td class="right"><?= number_format((float)$it['quantidade'], 2, ',', '.') ?></td>
                    <td class="right"><?= money($it['preco_unitario']) ?></td>
                    <td class="right"><?= money($it['valor_total_item']) ?></td>
                    <td class="right">0,00</td>
                    <td class="right">0,00</td>
                    <td class="right">0,00</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="section">Dados adicionais</div>
    <table class="box">
        <tr>
            <td style="width:65%; height:22mm"><span class="lbl">Informações complementares</span>
                DOCUMENTO GERADO PELO NEXUSFLOW ERP PARA FINS DE DEMONSTRAÇÃO. SEM VALOR FISCAL.
                Referente à venda #<?= $saleId ?>. Vendedor: <?= h($sale['vendedor'] ?? 'SISTEMA') ?>.
            </td>
            <td><span class="lbl">Reservado ao fisco</span></td>
        </tr>
    </table>
</div>

<script>
document.getElementById('btn_pdf').addEventListener('click', function () {
    html2pdf().set({
        margin: 0,
        filename: 'danfe_sem_valor_fiscal_venda_<?= $saleId ?>.pdf',
        image: { type: 'jpeg', quality: 0.98 },
        html2canvas: { scale: 2, useCORS: true },
        jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
    }).from(document.getElementById('danfe')).save();
});
</script>
</body>
</html>
