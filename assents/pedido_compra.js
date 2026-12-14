let order = [];

function loadSupplierProducts(selectedSupplierId) {
    const tbody = document.getElementById('lista_produtos_fornecedor');
    
    if(!selectedSupplierId) {
        tbody.innerHTML = '<tr><td colspan="5" class="empty-state">Aguardando seleção de fornecedor...</td></tr>';
        return;
    }
    
    tbody.innerHTML = '<tr><td colspan="5" class="empty-state">Carregando produtos...</td></tr>';

    fetch(`api/get_produtos_fornecedor.php?id=${selectedSupplierId}`)
    .then(r => r.json())
    .then(produtos => {
        tbody.innerHTML = '';
        if(produtos.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="empty-state" style="color:#ef4444">Nenhum produto vinculado.</td></tr>';
            return;
        }

        produtos.forEach(p => {
            const tr = document.createElement('tr');

            const tdName = document.createElement('td');
            const strong = document.createElement('strong');
            strong.textContent = p.nome;
            tdName.appendChild(strong);

            const tdQty = document.createElement('td');
            tdQty.className = 'center';
            tdQty.textContent = p.quantidade;

            const tdPrice = document.createElement('td');
            tdPrice.textContent = 'R$ ' + parseFloat(p.preco_custo).toLocaleString('pt-br', {minimumFractionDigits: 2});

            const tdInput = document.createElement('td');
            tdInput.className = 'center';
            const input = document.createElement('input');
            input.type = 'number';
            input.id = `qtd_${p.id}`;
            input.value = 1;
            input.min = 1;
            input.className = 'input-qtd';
            tdInput.appendChild(input);

            const tdBtn = document.createElement('td');
            const btn = document.createElement('button');
            btn.className = 'btn-add';
            btn.textContent = 'ADICIONAR';
            btn.onclick = () => addToOrder(p.id, p.nome, p.preco_custo);
            tdBtn.appendChild(btn);

            tr.append(tdName, tdQty, tdPrice, tdInput, tdBtn);
            tbody.appendChild(tr);
        });
    })
    .catch(err => {
        tbody.innerHTML = `<tr><td colspan="5" class="empty-state" style="color:red">Erro ao carregar dados.</td></tr>`;
    });
}

function addToOrder(id, name, price) {
    const qty = parseInt(document.getElementById('qtd_'+id).value);
    const index = order.findIndex(item => item.id === id);
    
    if (index !== -1) {
        order[index].qtd += qty;
    } else {
        order.push({ id, nome: name, preco: parseFloat(price), qtd: qty });
    }
    renderCart();
}

function renderCart() {
    const tbody = document.getElementById('itens_carrinho');
    let total = 0;
    tbody.innerHTML = '';
    
    order.forEach((item, index) => {
        const sub = item.preco * item.qtd;
        total += sub;

        const tr = document.createElement('tr');

        const tdItem = document.createElement('td');
        const strong = document.createElement('strong');
        strong.textContent = item.nome;
        const small = document.createElement('small');
        small.textContent = `${item.qtd}un x R$ ${item.preco.toFixed(2)}`;
        tdItem.appendChild(strong);
        tdItem.appendChild(document.createElement('br'));
        tdItem.appendChild(small);

        const tdSub = document.createElement('td');
        tdSub.style.textAlign = 'right';
        tdSub.style.fontWeight = '600';
        tdSub.textContent = `R$ ${sub.toFixed(2)}`;

        const tdBtn = document.createElement('td');
        tdBtn.style.textAlign = 'right';
        tdBtn.style.width = '30px';
        const btn = document.createElement('button');
        btn.className = 'btn-del';
        btn.textContent = '✕';
        btn.onclick = () => { order.splice(index, 1); renderCart(); };
        tdBtn.appendChild(btn);

        tr.append(tdItem, tdSub, tdBtn);
        tbody.appendChild(tr);
    });
    document.getElementById('total_pedido').innerText = `R$ ${total.toLocaleString('pt-br', {minimumFractionDigits: 2})}`;
}

function finalizePurchaseOrder() {
    if(order.length === 0) return Swal.fire('Atenção', 'O carrinho está vazio!', 'warning');
    
    const supplierId = document.getElementById('select_fornecedor').value;

    fetch('api/salvar_pedido_compra.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN },
        body: JSON.stringify({
            id_fornecedor: supplierId,
            itens: order
        })
    })
    .then(r => r.json())
    .then(res => {
        if(res.success) {
            Swal.fire('Sucesso', 'Pedido de compra gerado com sucesso!', 'success')
            .then(() => location.reload());
        } else {
            Swal.fire('Erro', res.message || 'Não foi possível gerar o pedido.', 'error');
        }
    })
    .catch(() => Swal.fire('Erro', 'Falha na conexão.', 'error'));
}