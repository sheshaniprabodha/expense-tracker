/* Pocketbook - shared UI behaviour */
document.addEventListener('DOMContentLoaded', function () {

    // ---- Mobile sidebar ---------------------------------------------------
    var sidebar = document.getElementById('sidebar');
    var backdrop = document.getElementById('sidebarBackdrop');

    function setSidebar(open) {
        if (!sidebar || !backdrop) return;
        sidebar.classList.toggle('open', open);
        backdrop.classList.toggle('show', open);
    }
    document.querySelectorAll('[data-sidebar-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () { setSidebar(!sidebar.classList.contains('open')); });
    });
    if (backdrop) backdrop.addEventListener('click', function () { setSidebar(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setSidebar(false); });

    // ---- Flash messages fade away after a few seconds ---------------------
    document.querySelectorAll('.auto-dismiss').forEach(function (el) {
        setTimeout(function () {
            if (window.bootstrap && document.body.contains(el)) {
                bootstrap.Alert.getOrCreateInstance(el).close();
            }
        }, 6000);
    });

    // ---- Show / hide password --------------------------------------------
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.querySelector(btn.getAttribute('data-toggle-password'));
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    });

    // ---- Generic delete confirmation modal --------------------------------
    // Trigger button needs: data-bs-toggle="modal" data-bs-target="#deleteModal"
    //                       data-id="..." data-label="..."
    var deleteModal = document.getElementById('deleteModal');
    if (deleteModal) {
        deleteModal.addEventListener('show.bs.modal', function (event) {
            var btn = event.relatedTarget;
            if (!btn) return;
            deleteModal.querySelector('[name="id"]').value = btn.getAttribute('data-id') || '';
            deleteModal.querySelector('[data-delete-label]').textContent = btn.getAttribute('data-label') || '';
        });
    }

    // ---- Category add / edit modal ----------------------------------------
    var catModal = document.getElementById('categoryModal');
    if (catModal) {
        catModal.addEventListener('show.bs.modal', function (event) {
            var btn = event.relatedTarget;
            var id = btn ? btn.getAttribute('data-id') : '';
            var editing = !!id;
            catModal.querySelector('[name="action"]').value = editing ? 'edit' : 'add';
            catModal.querySelector('[name="id"]').value = id || '';
            catModal.querySelector('[name="name"]').value = editing ? btn.getAttribute('data-name') : '';
            catModal.querySelector('[name="color"]').value = editing ? btn.getAttribute('data-color') : '#3FCB8E';
            catModal.querySelector('[data-modal-title]').textContent = editing ? 'Edit category' : 'Add category';

            var typeWrap = catModal.querySelector('[data-type-wrap]');
            var typeSelect = catModal.querySelector('select[name="type"]');
            var typeFixed = catModal.querySelector('[data-type-fixed]');
            if (editing) {
                // The type of an existing category cannot change (it would break its transactions).
                typeSelect.value = btn.getAttribute('data-type');
                typeSelect.disabled = true;
                typeFixed.value = btn.getAttribute('data-type');
                typeFixed.disabled = false;
            } else {
                typeSelect.disabled = false;
                typeFixed.disabled = true;
                typeSelect.value = (btn && btn.getAttribute('data-type')) || 'expense';
            }
            typeWrap.classList.toggle('opacity-50', editing);
        });
        catModal.addEventListener('shown.bs.modal', function () {
            catModal.querySelector('[name="name"]').focus();
        });
    }
});
