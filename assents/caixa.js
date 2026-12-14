function applyCurrencyMask(field) {
    let value = field.value.replace(/\D/g, "");
    if (value === "") value = "0";
    let decimalValue = (parseFloat(value) / 100).toFixed(2);
    let outcome = decimalValue.replace(".", ",");
    outcome = outcome.replace(/(\d)(?=(\d{3})+(?!\d))/g, "$1.");
    field.value = outcome;
}

document.querySelectorAll('.money-mask').forEach(input => {
    input.addEventListener('input', function() {
        applyCurrencyMask(this);
    });
    
    input.addEventListener('focus', function() {
        this.select();
    });
});