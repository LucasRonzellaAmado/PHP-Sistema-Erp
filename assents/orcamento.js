let quoteItems = [];

function addQuoteItem() {
    const select = document.getElementById('select_produto');
    const qty = parseInt(document.getElementById('qtd_item').value);
    
    if (!select.value) return Swal.fire('Atenção', 'Selecione um produto', 'warning');

    const option = select.options[select.selectedIndex];
    const id = select.value;
    const name = option.dataset.nome;
    const price = parseFloat(option.dataset.preco);

    const index = quoteItems.findIndex(i => i.id === id);
    if (index > -1) {
        quoteItems[index].qtd += qty;
    } else {
        quoteItems.push({ id, nome: name, preco: price, qtd: qty });
    }

    renderQuoteTable();
    select.value = '';
    document.getElementById('qtd_item').value = 1;
}

function removeItem(index) {
    quoteItems.splice(index, 1);
    renderQuoteTable();
}

function renderQuoteTable() {
    const tbody = document.querySelector('#tabela_itens_orcamento tbody');
    const discountInput = document.getElementById('desconto_orcamento').value;
    const discountPercent = parseFloat(discountInput.replace(',', '.')) || 0;
    
    tbody.innerHTML = '';
    let grossTotal = 0;

    quoteItems.forEach((item, index) => {
        const subtotal = item.preco * item.qtd;
        grossTotal += subtotal;

        const tr = document.createElement('tr');

        const tdName = document.createElement('td');
        tdName.textContent = item.nome;

        const tdQty = document.createElement('td');
        tdQty.className = 'center';
        tdQty.textContent = item.qtd;

        const tdPrice = document.createElement('td');
        tdPrice.textContent = 'R$ ' + item.preco.toLocaleString('pt-br', {minimumFractionDigits: 2});

        const tdSub = document.createElement('td');
        tdSub.textContent = 'R$ ' + subtotal.toLocaleString('pt-br', {minimumFractionDigits: 2});

        const tdBtn = document.createElement('td');
        tdBtn.className = 'center';
        const btn = document.createElement('button');
        btn.className = 'btn-remove';
        btn.innerHTML = '&times;';
        btn.onclick = () => removeItem(index);
        tdBtn.appendChild(btn);

        tr.append(tdName, tdQty, tdPrice, tdSub, tdBtn);
        tbody.appendChild(tr);
    });

    const discountValue = grossTotal * (discountPercent / 100);
    const totalFinal = grossTotal - discountValue;

    document.getElementById('total_orcamento').innerText = 
        totalFinal.toLocaleString('pt-br', { style: 'currency', currency: 'BRL' });
}

function saveQuote() {
    if (quoteItems.length === 0) return Swal.fire('Erro', 'Adicione itens ao orçamento', 'error');

    const payload = {
        id_cliente: document.getElementById('id_cliente').value,
        validade: document.getElementById('validade').value,
        desconto: document.getElementById('desconto_orcamento').value,
        condicoes: document.getElementById('condicoes').value,
        observacoes: document.getElementById('obs_orcamento').value,
        itens: quoteItems
    };

    fetch('api/salvar_orcamento.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN },
        body: JSON.stringify(payload)
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            Swal.fire('Sucesso!', 'Orçamento gerado: #' + res.id, 'success')
                .then(() => window.location.href = 'historico-orcamento.php');
        } else {
            Swal.fire('Erro', res.message, 'error');
        }
    })
    .catch(() => Swal.fire('Erro', 'Falha na conexão.', 'error'));
}