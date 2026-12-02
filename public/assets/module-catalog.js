(() => {
    const search = document.querySelector('[data-module-search]');
    if (!search) return;
    const cards = [...document.querySelectorAll('[data-module-card]')];
    const buttons = [...document.querySelectorAll('[data-module-filter]')];
    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase().trim();
    let filter = 'all';
    function update() {
        let visible = 0;
        const query = normalize(search.value);
        for (const card of cards) {
            const match = normalize(card.dataset.search || '').includes(query) && (filter === 'all' || card.dataset.kind === filter || (filter === 'active' && card.dataset.active === '1'));
            card.hidden = !match;
            if (match) visible++;
        }
        const empty = document.querySelector('[data-module-empty]');
        if (empty) empty.hidden = visible !== 0;
        const count = document.querySelector('[data-module-count]');
        if (count) count.textContent = `${visible} ${visible === 1 ? 'módulo' : 'módulos'}`;
    }
    search.addEventListener('input', update);
    buttons.forEach(button => button.addEventListener('click', () => {
        filter = button.dataset.moduleFilter;
        buttons.forEach(item => {
            item.classList.toggle('active', item === button);
            item.setAttribute('aria-pressed', String(item === button));
        });
        update();
    }));
    update();
})();
