document.addEventListener('DOMContentLoaded', function() {
    let currentQuoteId = null;
    const modal = document.getElementById('modalDetalhes');
    const content = document.getElementById('conteudoModal');
    const closeBtn = document.getElementById('btn-fechar-js');
    const printBtn = document.getElementById('btn-imprimir-js');
    const viewButtons = document.querySelectorAll('.btn-view');

    viewButtons.forEach(btn => {
        btn.onclick = function() {
            const id = this.getAttribute('data-id');
            showDetails(id);
        };
    });

    function showDetails(id) {
        currentQuoteId = id;
        modal.style.display = 'block';
        content.innerHTML = '<p style="text-align:center;">Carregando detalhes...</p>';
        
        fetch('api/get_orcamento.php?id=' + id)
        .then(r => r.text())
        .then(html => {
            content.innerHTML = html;
        })
        .catch(err => {
            content.innerHTML = '<p style="color:red">Erro ao carregar dados.</p>';
        });
    }

    window.convertToSale = function(id) {
        // Open the POS with the quote customer and items preloaded;
        // the quote is only approved once the sale is completed there.
        window.location.href = 'venda.php?orcamento=' + encodeURIComponent(id);
    };

    window.cancelQuote = function(id) {
        Swal.fire({
            title: 'Cancelar orçamento?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sim, cancelar',
            cancelButtonText: 'Voltar'
        }).then((result) => {
            if (!result.isConfirmed) return;
            fetch('api/atualizar_status_orcamento.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN },
                body: JSON.stringify({ id, status: 'Cancelado' })
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    Swal.fire('Cancelado', 'Orçamento cancelado.', 'success')
                        .then(() => location.reload());
                } else {
                    Swal.fire('Erro', data.message || 'Não foi possível cancelar.', 'error');
                }
            })
            .catch(() => Swal.fire('Erro', 'Falha na conexão.', 'error'));
        });
    };

    closeBtn.onclick = function() {
        modal.style.display = 'none';
        currentQuoteId = null;
    };

    printBtn.onclick = function() {
        if(currentQuoteId) {
            window.open('imprimir_orcamento.php?id=' + currentQuoteId, '_blank');
        }
    };

    window.onclick = function(event) {
        if (event.target == modal) {
            modal.style.display = 'none';
        }
    };
});