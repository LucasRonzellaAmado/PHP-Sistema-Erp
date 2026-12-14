const inputSearch = document.getElementById('smart_search');
const resultsDiv = document.getElementById('search_results');

inputSearch.addEventListener('input', function() {
    const term = this.value.toLowerCase();
    resultsDiv.innerHTML = '';
    if (term.length < 1) { resultsDiv.style.display = 'none'; return; }

    const filtered = customerList.filter(c => c.nome.toLowerCase().includes(term) || c.id.toString().includes(term));

    if (filtered.length > 0) {
        filtered.forEach(c => {
            const item = document.createElement('div');
            item.className = 'search-item';
            const nameSpan = document.createElement('span');
            nameSpan.textContent = c.nome;
            const bId = document.createElement('b');
            bId.textContent = `#${c.id}`;
            item.appendChild(nameSpan);
            item.appendChild(document.createTextNode(' '));
            item.appendChild(bId);
            item.onclick = () => {
                inputSearch.value = `${c.nome} (#${c.id})`;
                resultsDiv.style.display = 'none';
                loadHistory(c.id);
            };
            resultsDiv.appendChild(item);
        });
        resultsDiv.style.display = 'block';
    } else {
        resultsDiv.style.display = 'none';
    }
});

function loadHistory(customerId) {
    const body = document.getElementById('corpo_historico');
    body.innerHTML = "<tr><td colspan='7' style='text-align:center;'>Carregando dados...</td></tr>";

    fetch(`api/get_saldo_devedor.php?id_cliente=${customerId}`)
        .then(r => r.json())
        .then(payload => {
            const box = document.getElementById('box_saldo_devedor');
            const valueElement = document.getElementById('valor_saldo_devedor');
            if (payload.saldo > 0) {
                let text = 'R$ ' + payload.saldo.toLocaleString('pt-BR', {minimumFractionDigits: 2});
                if (payload.validar_limite) {
                    text += ' de R$ ' + payload.limite.toLocaleString('pt-BR', {minimumFractionDigits: 2}) + ' de limite';
                }
                valueElement.innerText = text;
                box.style.display = 'block';
            } else {
                box.style.display = 'none';
            }
        })
        .catch(() => {});

    fetch(`api/get_historico.php?id_cliente=${customerId}`)
        .then(response => response.json())
        .then(vendas => {
            body.innerHTML = "";
            if (vendas.length === 0) {
                body.innerHTML = "<tr><td colspan='7' style='text-align:center;'>Nenhuma venda encontrada.</td></tr>";
                return;
            }
            vendas.forEach(v => {
                const unitPrice = parseFloat(v.valor_venda || 0);
                const qty = parseFloat(v.quantidade || 0);
                const subtotal = unitPrice * qty;

                const tr = document.createElement('tr');

                const tdDate = document.createElement('td');
                tdDate.textContent = v.data_venda || '---';

                const tdProduct = document.createElement('td');
                tdProduct.textContent = v.nome_produto || '';

                const tdQty = document.createElement('td');
                tdQty.textContent = qty;

                const tdUnit = document.createElement('td');
                tdUnit.textContent = 'R$ ' + unitPrice.toLocaleString('pt-BR', {minimumFractionDigits: 2});

                const tdSub = document.createElement('td');
                tdSub.textContent = 'R$ ' + subtotal.toLocaleString('pt-BR', {minimumFractionDigits: 2});

                const tdPayment = document.createElement('td');
                const paymentBadge = document.createElement('span');
                paymentBadge.className = 'badge-pgto';
                paymentBadge.textContent = v.metodo_pagamento || 'DINHEIRO';
                tdPayment.appendChild(paymentBadge);

                const tdActions = document.createElement('td');
                const viewBtn = document.createElement('button');
                viewBtn.className = 'btn-action btn-view';
                viewBtn.innerHTML = '<i class="bi bi-eye"></i>';
                viewBtn.onclick = () => showDetails(v.id, v.nome_produto, qty, unitPrice, v.data_venda);
                const printBtn = document.createElement('button');
                printBtn.className = 'btn-action btn-print';
                printBtn.innerHTML = '<i class="bi bi-printer"></i>';
                printBtn.onclick = () => printSale(v.id);
                tdActions.appendChild(viewBtn);
                tdActions.appendChild(printBtn);

                tr.append(tdDate, tdProduct, tdQty, tdUnit, tdSub, tdPayment, tdActions);
                body.appendChild(tr);
            });
        }).catch(() => {
            body.innerHTML = "<tr><td colspan='7' class='txt-red'>Erro de conexão.</td></tr>";
        });
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str ?? '';
    return div.innerHTML;
}

function showDetails(id, productName, qty, price, data) {
    const total = parseFloat(qty) * parseFloat(price);
    Swal.fire({
        title: `Detalhes da Venda #${escapeHtml(id)}`,
        html: `<div style="text-align: left; line-height: 2;"><hr>
                <b>Data:</b> ${escapeHtml(data)}<br><b>Produto:</b> ${escapeHtml(productName)}<br>
                <b>Quantidade:</b> ${escapeHtml(qty)}<br><b>Valor Unit.:</b> R$ ${parseFloat(price).toLocaleString('pt-BR', {minimumFractionDigits: 2})}<br>
                <b style="color: #2563eb; font-size: 1.2em;">Total: R$ ${total.toLocaleString('pt-BR', {minimumFractionDigits: 2})}</b></div>`,
        icon: 'info', confirmButtonColor: '#2563eb'
    });
}

function printSale(saleId) {
    if(!saleId) return;
    window.open(`imprimir_cupom.php?id=${saleId}`, '_blank');
}

function toggleCard(id, iconId) {
    const el = document.getElementById(id);
    const icon = document.getElementById(iconId);
    const txt = document.getElementById('txt_botao');
    el.classList.toggle('collapsed');
    icon.classList.toggle('rotate');
    txt.innerText = el.classList.contains('collapsed') ? "CLIQUE PARA ABRIR" : "RECOLHER FORMULÁRIO";
}

function toggleFields(type) {
    const tradeNameBox = document.getElementById('box_fantasia');
    const nameLabel = document.getElementById('label_nome');
    const documentLabel = document.getElementById('label_doc');

    if(type === 'PJ') {
        tradeNameBox.style.display = 'flex';
        nameLabel.innerText = 'Razão Social';
        documentLabel.innerText = 'CNPJ';
    } else {
        tradeNameBox.style.display = 'none';
        nameLabel.innerText = 'Nome Completo';
        documentLabel.innerText = 'CPF';
    }
}

function toggleCreditLimit(v) {
    const inp = document.getElementById('limite_credito');
    if(v == "0") { inp.value = "ILIMITADO"; inp.readOnly = true; }
    else { inp.value = "0,00"; inp.readOnly = false; }
}

function lookupPostalCode(cep) {
    fetch(`https://viacep.com.br/ws/${cep.replace(/\D/g, '')}/json/`)
    .then(r => r.json()).then(d => {
        if(!d.erro) {
            document.getElementById('logradouro').value = d.logradouro;
            document.getElementById('bairro').value = d.bairro;
            document.getElementById('cidade').value = d.localidade;
            document.getElementById('uf').value = d.uf;
        }
    });
}

function confirmRegistration(id, name) {
    Swal.fire({
        title: 'Cliente Cadastrado!',
        html: `<div class="swal-custom-box"><b>ID:</b> #${escapeHtml(id)}<br><b>Nome:</b> ${escapeHtml(name)}</div>`,
        icon: 'success', confirmButtonColor: '#2563eb'
    }).then(() => { window.location='cliente.php'; });
}

document.querySelectorAll('.money-mask').forEach(input => {
    input.addEventListener('input', function() {
        let v = this.value.replace(/\D/g, "");
        v = (parseFloat(v) / 100).toFixed(2).replace(".", ",");
        this.value = v.replace(/(\d)(?=(\d{3})+(?!\d))/g, "$1.");
    });
});

document.addEventListener('click', (e) => { if (!inputSearch.contains(e.target)) resultsDiv.style.display = 'none'; });