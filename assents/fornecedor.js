function switchFields(type) {
    const nameLabel = document.getElementById('label_nome');
    const documentLabel = document.getElementById('label_doc');
    if(type === 'PF') {
        nameLabel.innerText = 'Nome Completo *';
        documentLabel.innerText = 'CPF *';
    } else {
        nameLabel.innerText = 'Razão Social *';
        documentLabel.innerText = 'CNPJ *';
    }
}

function lookupAddress(cep) {
    cep = cep.replace(/\D/g, '');
    if(cep.length === 8) {
        fetch(`https://viacep.com.br/ws/${cep}/json/`)
        .then(r => r.json())
        .then(d => {
            if(!d.erro) {
                document.getElementById('rua').value = d.logradouro;
                document.getElementById('bairro').value = d.bairro;
                document.getElementById('cidade').value = d.localidade;
                document.getElementById('uf').value = d.uf;
            }
        });
    }
}