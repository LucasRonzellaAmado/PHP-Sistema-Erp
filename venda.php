<?php
require_once 'include/auth.php';

if (!isset($_SESSION['caixa_aberto']) || $_SESSION['caixa_aberto'] === false) {
    echo "<!DOCTYPE html>
    <html lang='pt-br'>
    <head>
        <meta charset='UTF-8'>
        <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
        <link rel='stylesheet' href='assents/layout.css'> 
    </head>
    <body style='background-color: #f1f5f9;'>
        <script>
            window.onload = function() {
                Swal.fire({
                    icon: 'warning',
                    title: 'Caixa Fechado!',
                    text: 'Você precisa abrir o caixa para acessar o PDV.',
                    confirmButtonColor: '#3085d6',
                    confirmButtonText: 'Ir para Gerenciamento de Caixa',
                    allowOutsideClick: false
                }).then((result) => {
                    if (result.isConfirmed) {
                        window.location.href = 'caixa.php';
                    }
                });
            }
        </script>
    </body>
    </html>";
    exit;
}

if (!in_array($_SESSION['nivel'], ['gerente', 'vendedor', 'caixa', 'admin'])) {
    header("Location: home.php?erro=sem_permissao");
    exit;
}

$paymentMethods = $mysql->query("SELECT nome, permite_prazo FROM formas_pagamento WHERE status = 1 AND empresa_id = " . (int)$_SESSION['empresa_id'] . " ORDER BY id ASC");
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NexusFlow - PDV</title>
    <link rel="stylesheet" href="assents/layout.css">
    <link rel="stylesheet" href="assents/pdv_venda.css">
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        .entrega-container { display: none; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 10px; margin-top: 10px; }
        .entrega-container input { margin-bottom: 5px; font-size: 13px; }
        .select2-container--default .select2-selection--single {
            height: 45px !important;
            border: 1px solid #cbd5e1 !important;
            display: flex !important;
            align-items: center !important;
        }
        .select2-container--open .select2-dropdown {
            z-index: 9999999 !important;
        }
        .select2-search__field {
            color: #000 !important;
            background-color: #fff !important;
            display: inline-block !important;
            visibility: visible !important;
            border: 1px solid #2563eb !important;
            margin-top: 5px !important;
        }
        input.select2-search__field[type="search"] {
            color: #000 !important;
            background: #fff !important;
        }
        .select2-container { width: 100% !important; }
    </style>
</head>
<body>

<div class="container" style="display: flex;">
    <?php include 'include/sidebar.php'; ?>

    <div class="conteudo-pdv">
        <header class="pdv-header">
            <div>
                <h2><i class="bi bi-cart3"></i> Frente de Caixa (PDV)</h2>
                <p>Realize vendas rápidas e emita comprovantes.</p>
            </div>
            <div class="operador-badge">
                <small>Operador: <strong><?= htmlspecialchars(explode(' ', $_SESSION['nome'])[0]) ?></strong></small><br>
                <span class="status-caixa">● CAIXA ABERTO</span>
            </div>
        </header>

        <div id="aviso_orcamento" style="display:none; margin:0 0 15px; padding:10px 14px; border-radius:8px; background:#eff6ff; border:1px solid #bfdbfe; color:#1e40af; font-weight:600;"></div>

        <div class="pdv-grid">
            <div class="col-principal">
                <section class="card-erp">
                    <label class="label-tiny">1. IDENTIFICAR CLIENTE</label>
                    <div class="cliente-input-group">
                        <input type="number" id="busca_id_cliente" placeholder="ID" oninput="findCustomerById(this.value)">
                        <select id="id_cliente" style="width: 100%">
                            <option value="<?= (int)$_SESSION['cliente_avulso_id'] ?>">Consumidor Final</option>
                        </select>
                    </div>
                </section>

                <section class="card-erp">
                    <label class="label-tiny">2. ADICIONAR ITENS (BUSQUE POR ID, NOME OU CÓDIGO DE BARRAS)</label>
                    <div class="produto-input-group">
                        <input type="text" id="input_codigo_barras" placeholder="Cód. barras" autocomplete="off">
                        <select id="select_produto" style="width: 100%">
                            <option value="">Pesquisar código ou nome...</option>
                        </select>
                        <input type="number" id="qtd_item" value="1" min="1" style="width: 80px;">
                        <button class="btn-add-pdv" onclick="addPosItem()">ADICIONAR</button>
                    </div>

                    <div class="scroll-table">
                        <table class="table-pdv" id="tabela_itens_venda">
                            <thead>
                                <tr>
                                    <th>PRODUTO</th>
                                    <th class="center">QTD</th>
                                    <th>VALOR UNIT.</th>
                                    <th>SUBTOTAL</th>
                                    <th class="center">AÇÃO</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </section>
            </div>

            <div class="col-lateral">
                <div class="card-erp summary-pdv">
                    <div class="resumo-linha">
                        <span>Subtotal Itens:</span>
                        <strong id="res_subtotal">R$ 0,00</strong>
                    </div>
                    
                    <div class="resumo-linha">
                        <label>Desconto (R$):</label>
                        <input type="number" id="desconto_geral" value="0.00" step="0.01" oninput="recalculatePos()">
                    </div>

                    <hr>

                    <label class="label-tiny">TIPO DE PEDIDO</label>
                    <select id="tipo_venda" onchange="toggleDeliveryFields()" class="form-control mb-2">
                        <option value="Local">Balcão / Retirada</option>
                        <option value="Entrega">Entrega</option>
                    </select>

                    <div id="area_entrega" class="entrega-container">
                        <input type="text" id="ent_logradouro" class="form-control" placeholder="Rua / Avenida">
                        <div style="display: flex; gap: 5px;">
                            <input type="text" id="ent_numero" class="form-control" placeholder="Nº" style="width: 30%;">
                            <input type="text" id="ent_bairro" class="form-control" placeholder="Bairro" style="width: 70%;">
                        </div>
                        <input type="number" id="ent_frete" class="form-control" placeholder="Taxa de Entrega R$" oninput="recalculatePos()">
                    </div>

                    <label class="label-tiny mt-2">FORMA DE PAGAMENTO</label>
                    <select id="forma_pagamento" onchange="toggleInstallments()">
                        <?php while ($fp = $paymentMethods->fetch_assoc()): ?>
                            <option value="<?= htmlspecialchars($fp['nome']) ?>" data-prazo="<?= (int)$fp['permite_prazo'] ?>"><?= htmlspecialchars($fp['nome']) ?></option>
                        <?php endwhile; ?>
                    </select>

                    <div id="div_parcelas" class="hidden">
                        <label class="label-tiny">PARCELAMENTO</label>
                        <select id="parcelas">
                            <option value="1">1x à vista</option>
                            <option value="2">2x sem juros</option>
                            <option value="3">3x sem juros</option>
                        </select>
                    </div>

                    <div id="div_vencimento_fiado" class="hidden">
                        <label class="label-tiny">VENCIMENTO (FIADO)</label>
                        <input type="date" id="vencimento_fiado" class="form-control" value="<?= date('Y-m-d', strtotime('+30 days')) ?>">
                        <small style="color:#94a3b8;">Selecione um cliente cadastrado — obrigatório para venda a prazo.</small>
                    </div>

                    <div class="total-box-pdv">
                        <small>TOTAL FINAL</small>
                        <span id="total_final_exibicao" data-valor="0">R$ 0,00</span>
                    </div>

                    <div class="card-erp fiscal-toggle-area">
                        <label class="switch-fiscal">
                            <input type="checkbox" id="emitir_nota">
                            <span class="slider-fiscal"></span>
                        </label>
                        <span class="label-fiscal">Gerar Nota Fiscal?</span>
                    </div>

                    <button class="btn-finalize" onclick="finalizePosSale()"><i class="bi bi-check2-circle"></i> FINALIZAR VENDA</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>window.WALK_IN_CUSTOMER_ID = <?= json_encode((string)(int)$_SESSION['cliente_avulso_id']) ?>;</script>
<script src="assents/pdv_venda.js"></script>
<script>
$(document).ready(function() {
    const $prodSelect = $('#select_produto').select2({
        placeholder: "Busque por ID ou Nome...",
        allowClear: true,
        width: 'resolve',
        minimumInputLength: 1,
        ajax: {
            url: 'api/buscar_produtos.php',
            dataType: 'json',
            delay: 250,
            data: params => ({ q: params.term }),
            processResults: data => ({ results: data.results })
        },
        language: {
            inputTooShort: () => 'Digite ao menos 1 caractere...',
            searching: () => 'Buscando...',
            noResults: () => 'Nenhum produto encontrado'
        }
    });

    $('#id_cliente').select2({
        placeholder: "Buscar cliente pelo nome...",
        allowClear: false,
        width: 'resolve',
        minimumInputLength: 1,
        ajax: {
            url: 'api/buscar_clientes.php',
            dataType: 'json',
            delay: 250,
            data: params => ({ q: params.term }),
            processResults: data => ({ results: data.results })
        },
        language: {
            inputTooShort: () => 'Digite ao menos 1 caractere...',
            searching: () => 'Buscando...',
            noResults: () => 'Nenhum cliente encontrado'
        }
    });

    $prodSelect.on('select2:open', function() {
        setTimeout(() => {
            const searchField = document.querySelector('.select2-search__field');
            if(searchField) searchField.focus();
        }, 10);
    });

    $prodSelect.on('select2:select', function () {
        setTimeout(() => { $('#qtd_item').focus().select(); }, 50);
    });

    $('#qtd_item').on('keypress', function(e) {
        if(e.which == 13) {
            e.preventDefault();
            addPosItem();
            $prodSelect.select2('open');
        }
    });
});
</script>
</body>
</html>