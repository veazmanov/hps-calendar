document.querySelectorAll('[data-copy]').forEach(button => {
    if (!navigator.clipboard) return;
    const input = document.getElementById(button.dataset.copy);
    const label = button.textContent;
    let reset;
    button.hidden = false;
    button.addEventListener('click', async () => {
        clearTimeout(reset);
        try {
            await navigator.clipboard.writeText(input ? input.value : location.href);
            button.textContent = button.dataset.success;
        } catch {
            if (input) input.select();
            button.textContent = 'Copy failed';
        }
        reset = setTimeout(() => { button.textContent = label; }, 2000);
    });
});
