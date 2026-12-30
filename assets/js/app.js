document.addEventListener('DOMContentLoaded', () => {
    const savedTheme = localStorage.getItem('ebuku_theme') || document.documentElement.dataset.defaultTheme || 'light';
    document.documentElement.setAttribute('data-theme', savedTheme);
    const themeBtn = document.getElementById('themeToggle');
    if (themeBtn) {
        updateThemeIcon(savedTheme);
        themeBtn.addEventListener('click', () => {
            const current = document.documentElement.getAttribute('data-theme');
            const next = current === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', next);
            localStorage.setItem('ebuku_theme', next);
            updateThemeIcon(next);
        });
    }

    function updateThemeIcon(theme) {
        const icon = document.querySelector('#themeToggle i');
        if (icon) icon.className = theme === 'dark' ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
    }

    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', () => sidebar.classList.toggle('open'));
    }

    document.querySelectorAll('.tabs').forEach(tabGroup => {
        const buttons = tabGroup.querySelectorAll('.tab-btn');
        buttons.forEach(btn => {
            btn.addEventListener('click', () => {
                const container = tabGroup.parentElement;
                buttons.forEach(b => b.classList.remove('active'));
                container.querySelectorAll(':scope > .tab-pane').forEach(p => p.classList.remove('active'));
                btn.classList.add('active');
                const target = container.querySelector('#' + btn.dataset.tab);
                if (target) target.classList.add('active');
            });
        });
    });

    document.querySelectorAll('form[data-confirm]').forEach(form => {
        form.addEventListener('submit', e => {
            if (!confirm(form.dataset.confirm || 'Yakin ingin melanjutkan aksi ini?')) {
                e.preventDefault();
            }
        });
    });
});

function showToast(msg, type = 'success') {
    let container = document.getElementById('toastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toastContainer';
        container.className = 'toast-container';
        document.body.appendChild(container);
    }
    const toast = document.createElement('div');
    toast.className = 'toast toast-' + type;
    toast.textContent = msg;
    container.appendChild(toast);
    setTimeout(() => toast.remove(), 3500);
}

function setLoading(active) {
    const el = document.getElementById('loadingOverlay');
    if (el) el.classList.toggle('active', active);
}

function openModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.add('open');
}

function closeModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('open');
}

function applyTenRowTableScroll() {
    document.querySelectorAll('table.data-table').forEach(tbl => {
        const maxRows = parseInt(tbl.dataset.maxRows || '10', 10);
        const tbody = tbl.tBodies[0];
        if (!tbody || tbody.rows.length <= maxRows) return;

        let wrapper = tbl.closest('.table-responsive');
        if (!wrapper) {
            wrapper = document.createElement('div');
            wrapper.className = 'table-responsive';
            tbl.parentNode.insertBefore(wrapper, tbl);
            wrapper.appendChild(tbl);
        }

        if (wrapper.dataset.customHeight === '1') return;
        const headH = tbl.tHead ? tbl.tHead.getBoundingClientRect().height : 0;
        let rowsH = 0;
        for (let i = 0; i < maxRows; i++) {
            rowsH += tbody.rows[i].getBoundingClientRect().height;
        }
        if (rowsH > 0) {
            wrapper.style.maxHeight = Math.ceil(headH + rowsH + 2) + 'px';
            wrapper.style.overflowY = 'auto';
        }
    });
}

document.addEventListener('DOMContentLoaded', () => {
    applyTenRowTableScroll();
    document.addEventListener('click', () => setTimeout(applyTenRowTableScroll, 60));
});
window.addEventListener('load', applyTenRowTableScroll);