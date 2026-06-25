document.addEventListener('DOMContentLoaded', () => {
    const activeLink = document.querySelector('.sidebar__link.is-active');
    const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
    const sidebarCloseButtons = document.querySelectorAll('[data-sidebar-close]');
    const themeToggle = document.querySelector('[data-theme-toggle]');
    const savedTheme = localStorage.getItem('dashboard-theme');

    if (activeLink) {
        activeLink.setAttribute('aria-current', 'page');
    }

    if (savedTheme === 'dark') {
        document.body.classList.add('theme-dark');
    }

    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', () => {
            const isOpen = document.body.classList.toggle('sidebar-open');
            sidebarToggle.setAttribute('aria-expanded', String(isOpen));
        });
    }

    sidebarCloseButtons.forEach((button) => {
        button.addEventListener('click', () => {
            document.body.classList.remove('sidebar-open');

            if (sidebarToggle) {
                sidebarToggle.setAttribute('aria-expanded', 'false');
            }
        });
    });

    if (themeToggle) {
        themeToggle.addEventListener('click', () => {
            const isDark = document.body.classList.toggle('theme-dark');
            localStorage.setItem('dashboard-theme', isDark ? 'dark' : 'light');
        });
    }

    const orderForm = document.querySelector('[data-order-form]');

    if (orderForm) {
        const formatMoney = (value) => '$' + Number(value || 0).toFixed(2);
        const rowsContainer = orderForm.querySelector('[data-order-items]');
        const addButton = orderForm.querySelector('[data-add-order-row]');

        const calculateOrder = () => {
            let subtotal = 0;

            orderForm.querySelectorAll('[data-order-row]').forEach((row) => {
                const select = row.querySelector('[data-product-select]');
                const quantityInput = row.querySelector('[data-quantity-input]');
                const selected = select.options[select.selectedIndex];
                const price = Number(selected?.dataset.price || 0);
                const quantity = Math.max(0, Number(quantityInput.value || 0));
                const lineTotal = price * quantity;
                subtotal += lineTotal;
                row.querySelector('[data-line-total]').textContent = formatMoney(lineTotal);
            });

            const discount = Math.min(Number(orderForm.querySelector('[data-order-discount]').value || 0), subtotal);
            const taxable = Math.max(0, subtotal - discount);
            const taxRate = Number(orderForm.querySelector('[data-order-tax-rate]').value || 0);
            const tax = taxable * (taxRate / 100);
            const total = taxable + tax;

            orderForm.querySelector('[data-order-subtotal]').textContent = formatMoney(subtotal);
            orderForm.querySelector('[data-order-discount-display]').textContent = formatMoney(discount);
            orderForm.querySelector('[data-order-tax-display]').textContent = formatMoney(tax);
            orderForm.querySelector('[data-order-total]').textContent = formatMoney(total);
        };

        const bindRow = (row) => {
            row.querySelectorAll('select, input').forEach((field) => {
                field.addEventListener('input', calculateOrder);
                field.addEventListener('change', calculateOrder);
            });

            row.querySelector('[data-remove-order-row]').addEventListener('click', () => {
                if (orderForm.querySelectorAll('[data-order-row]').length > 1) {
                    row.remove();
                    calculateOrder();
                }
            });
        };

        addButton?.addEventListener('click', () => {
            const firstRow = orderForm.querySelector('[data-order-row]');
            const newRow = firstRow.cloneNode(true);
            newRow.querySelector('[data-product-select]').value = '';
            newRow.querySelector('[data-quantity-input]').value = '1';
            newRow.querySelector('[data-line-total]').textContent = '$0.00';
            rowsContainer.appendChild(newRow);
            bindRow(newRow);
            calculateOrder();
        });

        orderForm.querySelectorAll('[data-order-row]').forEach(bindRow);
        orderForm.querySelectorAll('[data-order-discount], [data-order-tax-rate]').forEach((field) => {
            field.addEventListener('input', calculateOrder);
        });
        calculateOrder();
    }
});
