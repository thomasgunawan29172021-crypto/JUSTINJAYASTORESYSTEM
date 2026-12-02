@once
<script>
(() => {
    const storageKey = 'jjs.salary.nominalVisibility';
    const scopes = [...document.querySelectorAll('[data-salary-scope]')];
    const allAmounts = [...document.querySelectorAll('[data-salary-value]')];
    const allButton = document.querySelector('[data-salary-toggle-all]');

    if (!allAmounts.length) return;

    const setAmount = (element, hidden) => {
        element.textContent = hidden ? element.dataset.salaryMask : element.dataset.salaryReal;
        element.dataset.salaryHidden = hidden ? 'true' : 'false';
    };

    const setIcon = (button, hidden) => {
        button.querySelector('[data-salary-icon-hidden]')?.classList.toggle('hidden', !hidden);
        button.querySelector('[data-salary-icon-visible]')?.classList.toggle('hidden', hidden);
        button.setAttribute('aria-label', hidden ? 'Tampilkan nominal gaji' : 'Sembunyikan nominal gaji');
        if (!button.matches('[data-salary-toggle-all]')) {
            const label = button.querySelector('[data-salary-toggle-label]');
            if (label) label.textContent = hidden ? 'Tampilkan nominal' : 'Sembunyikan nominal';
        }
    };

    const refreshButtons = () => {
        scopes.forEach(scope => {
            const amounts = [...scope.querySelectorAll('[data-salary-value]')];
            const allVisible = amounts.every(item => item.dataset.salaryHidden === 'false');
            scope.querySelectorAll('[data-salary-toggle]').forEach(button => setIcon(button, !allVisible));

            const netAmounts = amounts.filter(item => item.matches('[data-salary-net]'));
            const detailAmounts = amounts.filter(item => !item.matches('[data-salary-net]'));
            const detailsHidden = detailAmounts.length > 0
                && detailAmounts.every(item => item.dataset.salaryHidden === 'true');
            const netHidden = netAmounts.every(item => item.dataset.salaryHidden === 'true');
            scope.querySelectorAll('[data-salary-toggle-net]').forEach(button => {
                button.classList.toggle('hidden', !detailsHidden || netAmounts.length === 0);
                const label = button.querySelector('[data-salary-net-label]');
                if (label) label.textContent = netHidden ? 'Tampilkan gaji bersih' : 'Sembunyikan gaji bersih';
                button.setAttribute('aria-label', netHidden ? 'Tampilkan gaji bersih saja' : 'Sembunyikan gaji bersih');
            });
        });

        if (allButton) {
            const hidden = allAmounts.every(item => item.dataset.salaryHidden === 'true');
            setIcon(allButton, hidden);
            const label = allButton.querySelector('[data-salary-toggle-label]');
            if (label) label.textContent = hidden ? 'Tampilkan semua' : 'Sembunyikan semua';
        }
    };

    const setScope = (scope, hidden) => {
        scope.querySelectorAll('[data-salary-value]').forEach(item => setAmount(item, hidden));
        refreshButtons();
    };

    let initiallyHidden = true;
    try {
        initiallyHidden = sessionStorage.getItem(storageKey) !== 'visible';
    } catch (error) {
        // Browser yang memblokir storage tetap aman: nominal tersembunyi secara default.
    }
    allAmounts.forEach(item => setAmount(item, initiallyHidden));
    refreshButtons();

    document.querySelectorAll('[data-salary-toggle]').forEach(button => {
        button.addEventListener('click', () => {
            const scope = button.closest('[data-salary-scope]');
            if (!scope) return;
            const shouldHide = [...scope.querySelectorAll('[data-salary-value]')]
                .every(item => item.dataset.salaryHidden === 'false');
            setScope(scope, shouldHide);
        });
    });

    document.querySelectorAll('[data-salary-toggle-net]').forEach(button => {
        button.addEventListener('click', () => {
            const scope = button.closest('[data-salary-scope]');
            if (!scope) return;
            const netAmounts = [...scope.querySelectorAll('[data-salary-net]')];
            const shouldHide = netAmounts.some(item => item.dataset.salaryHidden === 'false');
            netAmounts.forEach(item => setAmount(item, shouldHide));
            refreshButtons();
        });
    });

    allButton?.addEventListener('click', () => {
        const shouldHide = allAmounts.some(item => item.dataset.salaryHidden === 'false');
        allAmounts.forEach(item => setAmount(item, shouldHide));
        try {
            sessionStorage.setItem(storageKey, shouldHide ? 'hidden' : 'visible');
        } catch (error) {
            // Toggle tetap berfungsi walaupun storage browser tidak tersedia.
        }
        refreshButtons();
    });
})();
</script>
@endonce
