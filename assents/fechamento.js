document.addEventListener('DOMContentLoaded', function() {
    const currencyInputs = document.querySelectorAll('.c-input');
    const expectedBalance = parseFloat(document.getElementById('esperado-js').dataset.valor);
    const openModalBtn = document.getElementById('btn-abrir-modal');
    const closeModalBtn = document.getElementById('btn-fechar-modal');
    const confirmBtn = document.getElementById('btn-enviar-fechamento');
    const modal = document.getElementById('modalConfirmacao');

    currencyInputs.forEach(input => {
        input.addEventListener('input', function() {
            applyCurrencyMask(this);
            calculateTotal();
        });
        input.addEventListener('click', function() { this.select(); });
    });

    function applyCurrencyMask(field) {
        let digits = field.value.replace(/\D/g, "");
        if (digits === "") digits = "0";
        let decimalValue = (parseFloat(digits) / 100).toFixed(2);
        field.value = decimalValue.replace(".", ",").replace(/(\d)(?=(\d{3})+(?!\d))/g, "$1.");
    }

    function calculateTotal() {
        let total = 0;
        currencyInputs.forEach(input => {
            let val = parseFloat(input.value.replace(/\./g, "").replace(",", "."));
            total += isNaN(val) ? 0 : val;
        });

        document.getElementById('display-total').innerText = 'R$ ' + total.toLocaleString('pt-BR', {minimumFractionDigits: 2});
        document.getElementById('valor_total_final').value = total.toFixed(2);

        const status = document.getElementById('status-conferencia');
        status.style.display = 'block';
        const difference = total - expectedBalance;

        if (Math.abs(difference) < 0.01) {
            status.className = 'status-batido';
            status.innerHTML = '<i class="bi bi-check-circle"></i> CAIXA CONFERIDO E BATIDO';
        } else {
            status.className = difference > 0 ? 'status-sobra' : 'status-falta';
            status.innerHTML = (difference > 0 ? '<i class="bi bi-exclamation-triangle"></i> SOBRA: ' : '<i class="bi bi-x-circle"></i> FALTA: ') + 'R$ ' + Math.abs(difference).toLocaleString('pt-BR', {minimumFractionDigits: 2});
        }
    }

    openModalBtn.onclick = function() {
        const countedTotal = document.getElementById('display-total').innerText;
        const finalValue = parseFloat(document.getElementById('valor_total_final').value);
        const difference = finalValue - expectedBalance;
        
        let msg = `Você contou um total de <strong>${countedTotal}</strong>.`;
        if (Math.abs(difference) > 0.01) {
            msg += `<br><span style="color:#dc2626">Diferença de R$ ${Math.abs(difference).toLocaleString('pt-BR', {minimumFractionDigits: 2})}</span>`;
        }
        
        document.getElementById('m-resumo').innerHTML = msg;
        modal.style.display = 'flex';
    };

    closeModalBtn.onclick = () => modal.style.display = 'none';

    confirmBtn.onclick = function() {
        const form = document.getElementById('formFechamento');
        const hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        hiddenInput.name = 'confirmar_fechamento';
        hiddenInput.value = '1';
        form.appendChild(hiddenInput);
        form.submit();
    };
});