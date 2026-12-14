// Size the printed page to the receipt height so the thermal printer
// does not feed a full sheet of blank paper.
function fitPageToReceipt() {
    const receipt = document.querySelector('.cupom-wrapper');
    if (!receipt) return;
    const heightMm = Math.ceil(receipt.scrollHeight * 25.4 / 96) + 8;
    let style = document.getElementById('dynamic-page-size');
    if (!style) {
        style = document.createElement('style');
        style.id = 'dynamic-page-size';
        document.head.appendChild(style);
    }
    style.textContent = `@page { size: 80mm ${heightMm}mm; margin: 0; }`;
}

window.addEventListener('beforeprint', fitPageToReceipt);

window.onload = function() {
    fitPageToReceipt();
    // Inside the PDV the parent frame triggers printing; only auto-print when opened directly.
    if (window.self === window.top) {
        window.print();
    }
};

document.getElementById('btn-imprimir').addEventListener('click', function() {
    window.print();
});

document.getElementById('btn-fechar').addEventListener('click', function() {
    window.close();
});
