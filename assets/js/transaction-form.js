/* Add/Edit transaction: show only the categories that match the chosen type. */
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('txForm');
    var select = document.getElementById('category_id');
    var hint = document.getElementById('noCatHint');
    var cats = window.PB_CATEGORIES || [];
    if (!form || !select) return;

    function currentType() {
        var checked = form.querySelector('input[name="type"]:checked');
        return checked ? checked.value : 'expense';
    }

    function rebuild() {
        var type = currentType();
        var previous = select.value;
        var matching = cats.filter(function (c) { return c.type === type; });

        select.innerHTML = '';
        var placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Choose a category';
        select.appendChild(placeholder);

        matching.forEach(function (c) {
            var opt = document.createElement('option');
            opt.value = c.id;
            opt.textContent = c.name;      // textContent => no HTML injection
            if (c.id === previous) opt.selected = true;
            select.appendChild(opt);
        });

        if (hint) {
            hint.hidden = matching.length > 0;
            var label = hint.querySelector('[data-type-name]');
            if (label) label.textContent = type;
        }
    }

    form.querySelectorAll('input[name="type"]').forEach(function (r) {
        r.addEventListener('change', rebuild);
    });
});
