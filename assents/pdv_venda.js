let cartItems = [];
let sourceQuoteId = null;

// venda.php?orcamento=ID: preload the quote customer, items and discount into the cart.
function loadQuoteIntoPos() {
    const id = new URLSearchParams(window.location.search).get('orcamento');
    if (!id) return;

    fetch('api/get_orcamento_json.php?id=' + encodeURIComponent(id))
        .then(r => r.json())
        .then(data => {
            if (!data.sucesso) {
                Swal.fire('Orçamento', data.mensagem || 'Não foi possível carregar o orçamento.', 'warning');
                return;
            }
            sourceQuoteId = data.id;
            cartItems = data.itens.map(i => ({ id: String(i.id), nome: i.nome, preco: Number(i.preco) || 0, qtd: parseInt(i.qtd) || 1 }));

            const desc = document.getElementById('desconto_geral');
            if (desc) desc.value = (Number(data.desconto) || 0).toFixed(2);

            if (data.id_cliente) findCustomerById(data.id_cliente);
            recalculatePos();

            const notice = document.getElementById('aviso_orcamento');
            if (notice) {
                notice.textContent = 'Venda gerada a partir do orçamento #' + String(data.id).padStart(5, '0') + '. Confira os itens e escolha a forma de pagamento.';
                notice.style.display = 'block';
            }
        })
        .catch(() => Swal.fire('Erro', 'Falha ao carregar o orçamento.', 'error'));
}
document.addEventListener('DOMContentLoaded', () => setTimeout(loadQuoteIntoPos, 0));

function findCustomerById(id) {
    const $select = window.jQuery ? jQuery('#id_cliente') : null;
    if (!id || !$select) return;

    if (String(id) === String(window.WALK_IN_CUSTOMER_ID)) {
        $select.val(String(window.WALK_IN_CUSTOMER_ID)).trigger('change');
        return;
    }

    fetch('api/buscar_clientes.php?id=' + encodeURIComponent(id))
        .then(r => r.json())
        .then(data => {
            const customer = data.results && data.results[0];
            if (!customer) return;
            if ($select.find(`option[value='${customer.id}']`).length === 0) {
                $select.append(new Option(customer.text, customer.id, false, false));
            }
            $select.val(String(customer.id)).trigger('change');
        })
        .catch(() => {});
}

function toggleInstallments() {
    const paymentSelect = document.getElementById('forma_pagamento');
    const installmentsBox = document.getElementById('div_parcelas');
    const creditDueDateBox = document.getElementById('div_vencimento_fiado');
    if(paymentSelect && installmentsBox) {
        installmentsBox.className = (paymentSelect.value === 'Cartão Crédito') ? '' : 'hidden';
    }
    if (paymentSelect && creditDueDateBox) {
        const option = paymentSelect.options[paymentSelect.selectedIndex];
        const allowsCredit = option && option.dataset.prazo === '1';
        creditDueDateBox.className = allowsCredit ? '' : 'hidden';
    }
}

function toggleDeliveryFields() {
    const typeSelect = document.getElementById('tipo_venda');
    const area = document.getElementById('area_entrega');
    if (typeSelect && area) {
        area.style.display = (typeSelect.value === 'Entrega') ? 'block' : 'none';
    }
    recalculatePos();
}

// Warns before the item reaches the cart when the requested quantity
// (plus what is already in the cart) exceeds the available stock.
function hasStockFor(productId, name, requestedQty, availableQty) {
    if (availableQty === undefined || availableQty === null) return true;
    const stock = parseInt(availableQty, 10) || 0;
    const inCart = cartItems.filter(i => i.id == productId).reduce((sum, i) => sum + i.qtd, 0);

    if (stock <= 0) {
        Swal.fire('Sem estoque', `"${name}" está sem estoque disponível.`, 'warning');
        return false;
    }
    if (inCart + requestedQty > stock) {
        const left = Math.max(0, stock - inCart);
        Swal.fire('Estoque insuficiente',
            `"${name}" tem apenas ${stock} em estoque` + (inCart > 0 ? ` (${inCart} já no carrinho)` : '') +
            `. Você ainda pode adicionar ${left}.`, 'warning');
        return false;
    }
    return true;
}

function addPosItem() {
    if (event) event.preventDefault();

    const select = document.getElementById('select_produto');
    const qtyInput = document.getElementById('qtd_item');
    const $select = window.jQuery ? jQuery(select) : null;

    if(!select || !select.value || !$select) return;

    const selected = $select.select2('data')[0];
    if (!selected) return;

    const item = {
        id: select.value,
        nome: selected.nome,
        preco: parseFloat(selected.preco) || 0,
        qtd: parseInt(qtyInput.value) || 1
    };

    if (!hasStockFor(item.id, item.nome, item.qtd, selected.quantidade)) return;

    const index = cartItems.findIndex(i => i.id === item.id);
    if(index > -1) {
        cartItems[index].qtd += item.qtd;
    } else {
        cartItems.push(item);
    }

    $select.val(null).trigger('change');
    qtyInput.value = 1;
    recalculatePos();
}

function recalculatePos() {
    const tbody = document.querySelector('#tabela_itens_venda tbody');
    const discountInput = document.getElementById('desconto_geral');
    const shippingInput = document.getElementById('ent_frete');
    const saleType = document.getElementById('tipo_venda');
    
    const discount = parseFloat(discountInput ? discountInput.value : 0) || 0;
    const shipping = (saleType && saleType.value === 'Entrega') ? (parseFloat(shippingInput ? shippingInput.value : 0) || 0) : 0;
    
    let subtotal = 0;

    if(tbody) {
        tbody.innerHTML = '';
        cartItems.forEach((item, index) => {
            const itemTotal = item.preco * item.qtd;
            subtotal += itemTotal;

            const tr = document.createElement('tr');

            const tdName = document.createElement('td');
            tdName.textContent = item.nome;

            const tdQty = document.createElement('td');
            tdQty.className = 'center';
            tdQty.textContent = item.qtd;

            const tdPrice = document.createElement('td');
            tdPrice.textContent = 'R$ ' + item.preco.toLocaleString('pt-BR', {minimumFractionDigits: 2});

            const tdTotal = document.createElement('td');
            tdTotal.textContent = 'R$ ' + itemTotal.toLocaleString('pt-BR', {minimumFractionDigits: 2});

            const tdBtn = document.createElement('td');
            tdBtn.className = 'center';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn-remove-item';
            btn.textContent = '×';
            btn.onclick = () => removePosItem(index);
            tdBtn.appendChild(btn);

            tr.append(tdName, tdQty, tdPrice, tdTotal, tdBtn);
            tbody.appendChild(tr);
        });
    }

    const totalFinal = Math.max(0, (subtotal + shipping) - discount);
    
    const subtotalElement = document.getElementById('res_subtotal');
    const totalDisplay = document.getElementById('total_final_exibicao');

    if(subtotalElement) subtotalElement.innerText = `R$ ${subtotal.toLocaleString('pt-BR', {minimumFractionDigits: 2})}`;
    if(totalDisplay) {
        totalDisplay.innerText = `R$ ${totalFinal.toLocaleString('pt-BR', {minimumFractionDigits: 2})}`;
        totalDisplay.dataset.valor = totalFinal;
    }
}

function removePosItem(index) {
    cartItems.splice(index, 1);
    recalculatePos();
}

function finalizePosSale() {
    const totalElement = document.getElementById('total_final_exibicao');
    if(!totalElement) return;

    // Read the raw numeric total from data-valor (not the formatted text).
    const totalFinal = parseFloat(totalElement.dataset.valor) || 0;

    if (cartItems.length === 0) {
        Swal.fire('Atenção', 'Adicione produtos ao carrinho antes de finalizar.', 'warning');
        return;
    }

    const customerId = document.getElementById('id_cliente')?.value || String(window.WALK_IN_CUSTOMER_ID);
    const paymentMethod = document.getElementById('forma_pagamento')?.value || 'Dinheiro';
    const saleType = document.getElementById('tipo_venda')?.value || 'Local';
    const discount = parseFloat(document.getElementById('desconto_geral')?.value || 0) || 0;
    const issueInvoice = document.getElementById('emitir_nota')?.checked ? 1 : 0;

    const creditDueDateBox = document.getElementById('div_vencimento_fiado');
    const isCreditSale = creditDueDateBox && !creditDueDateBox.className.includes('hidden');
    if (isCreditSale && customerId === String(window.WALK_IN_CUSTOMER_ID)) {
        Swal.fire('Atenção', 'Venda a prazo (fiado) exige um cliente cadastrado, não pode ser "Consumidor Final".', 'warning');
        return;
    }

    const payload = {
        id_cliente: customerId,
        forma_pagamento: paymentMethod,
        tipo_venda: saleType,
        total: totalFinal,
        desconto: discount,
        itens: cartItems,
        gerar_nf: issueInvoice,
        orcamento_id: sourceQuoteId,
        vencimento_fiado: isCreditSale ? document.getElementById('vencimento_fiado')?.value : null,
        entrega: {
            rua: document.getElementById('ent_logradouro')?.value || '',
            num: document.getElementById('ent_numero')?.value || '',
            bairro: document.getElementById('ent_bairro')?.value || '',
            frete: parseFloat(document.getElementById('ent_frete')?.value || 0) || 0
        }
    };

    fetch('action/processa_venda.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN },
        body: JSON.stringify(payload)
    })
    .then(response => {
        if (!response.ok) throw new Error('Caminho não encontrado ou erro no servidor.');
        return response.json();
    })
    .then(data => {
        if (data.sucesso) {
            printReceiptSilently(data.venda_id);
            // Reload a clean POS (drop ?orcamento=, the quote is already converted).
            Swal.fire('Sucesso!', 'Venda finalizada.', 'success').then(() => { window.location.href = 'venda.php'; });
        } else {
            Swal.fire('Erro', data.mensagem || 'Erro ao processar', 'error');
        }
    })
    .catch(error => {
        console.error('[pos] Failed to submit sale:', error);
        Swal.fire('Erro Crítico', 'Não foi possível falar com o servidor. Verifique o arquivo processa_venda.php', 'error');
    });
}
function printReceiptSilently(saleId) {
    const iframe = document.createElement('iframe');
    // Off-screen instead of display:none: a hidden iframe has no layout and prints blank pages.
    iframe.style.cssText = 'position:fixed; left:-10000px; top:0; width:80mm; height:600px; border:0;';
    iframe.src = 'imprimir_cupom.php?id=' + saleId;
    document.body.appendChild(iframe);

    iframe.onload = function() {
        iframe.contentWindow.focus();
        iframe.contentWindow.print();
        setTimeout(function() {
            document.body.removeChild(iframe);
        }, 60000);
    };
}

// ===== Barcode scanner (HID keyboard emulation) =====
document.addEventListener('DOMContentLoaded', function() {
    const barcodeInput = document.getElementById('input_codigo_barras');
    if (!barcodeInput) return;

    barcodeInput.focus();

    barcodeInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const code = barcodeInput.value.trim();
            barcodeInput.value = '';
            if (code) {
                findProductByBarcode(code);
            }
        }
    });

    document.addEventListener('click', function(e) {
        setTimeout(() => {
            const isActive = document.activeElement;
            const isInsideSelect2 = e.target.closest('.select2-container, .select2-dropdown, .swal2-container');
            const isEditableField = isActive && ['INPUT', 'SELECT', 'TEXTAREA', 'BUTTON'].includes(isActive.tagName);

            if (!isEditableField && !isInsideSelect2 && isActive !== barcodeInput) {
                barcodeInput.focus();
            }
        }, 0);
    });
});

function findProductByBarcode(code) {
    fetch('api/get_produto_codigo_barras.php?codigo=' + encodeURIComponent(code))
        .then(response => response.json())
        .then(data => {
            if (data.sucesso) {
                const p = data.produto;

                if (!hasStockFor(p.id, p.nome, 1, p.quantidade_estoque)) return;

                const index = cartItems.findIndex(i => i.id == p.id);
                if (index > -1) {
                    cartItems[index].qtd += 1;
                } else {
                    cartItems.push({
                        id: p.id,
                        nome: p.nome,
                        preco: parseFloat(p.preco) || 0,
                        qtd: 1
                    });
                }
                recalculatePos();

                const toastFeedback = Swal.mixin({
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 1200,
                    timerProgressBar: true
                });
                toastFeedback.fire({ icon: 'success', title: p.nome });

            } else {
                Swal.fire('Não encontrado', data.mensagem || 'Código de barras não localizado.', 'error');
            }
        })
        .catch(error => {
            console.error('[pos] Barcode lookup failed:', error);
            Swal.fire('Erro', 'Não foi possível consultar o código de barras.', 'error');
        })
        .finally(() => {
            const barcodeInput = document.getElementById('input_codigo_barras');
            if (barcodeInput) barcodeInput.focus();
        });
}
