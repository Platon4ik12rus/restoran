document.addEventListener('DOMContentLoaded', function () {
    var addBtn = document.getElementById('add-item-btn');
    var container = document.getElementById('order-items');
    if (!addBtn || !container) {
        return;
    }

    addBtn.addEventListener('click', function () {
        var row = document.createElement('div');
        row.className = 'stack-row order-item-row';

        var titleInput = document.createElement('input');
        titleInput.type = 'text';
        titleInput.name = 'item_title[]';
        titleInput.placeholder = 'Название блюда';
        titleInput.required = true;

        var qtyInput = document.createElement('input');
        qtyInput.type = 'number';
        qtyInput.name = 'item_qty[]';
        qtyInput.min = '1';
        qtyInput.value = '1';
        qtyInput.required = true;

        var removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.textContent = '×';
        removeBtn.className = 'btn btn-danger btn-small';
        removeBtn.style.minWidth = '32px';
        removeBtn.addEventListener('click', function () {
            row.remove();
        });

        row.appendChild(titleInput);
        row.appendChild(qtyInput);
        row.appendChild(removeBtn);
        container.appendChild(row);
    });
});

