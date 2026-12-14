window.onload = function() {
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
