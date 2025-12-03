document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('inventoryModal');
    const modalClose = document.getElementById('modalClose');
    const modalCancel = document.getElementById('modalCancel');
    const form = document.getElementById('inventoryForm');
    const modalTitle = document.getElementById('modalTitle');
    const formMode = document.getElementById('formMode');
    const formItemId = document.getElementById('formItemId');
    const formQuantity = document.getElementById('formQuantity');
    const quantityRow = document.getElementById('quantityRow');
    const outActionLabel = document.getElementById('outActionLabel');
    const formMovementAction = document.getElementById('formMovementAction');
    const formNewTotal = document.getElementById('formNewTotal');
    const formPrice = document.getElementById('formPrice');
    const formMoveTotal = document.getElementById('formMoveTotal');
    const formItemName = document.getElementById('formItemName');
    const formSupplier = document.getElementById('formSupplier');
    const formLot = document.getElementById('formLot');
    const formExpiration = document.getElementById('formExpiration');
    const formUnit = document.getElementById('formUnit');
    const formCategoryName = document.getElementById('formCategoryName');
    const formNotes = document.getElementById('formNotes');
    const rowCategoryItem = document.getElementById('rowCategoryItem');
    const btnAddItem = document.getElementById('btnAddItem');
    const inventoryBody = document.getElementById('inventoryBody');
    const inventorySearch = document.getElementById('inventorySearch');
    const categoryFilter = document.getElementById('categoryFilter');

    // --- Utility Functions ---

    function showModal(title, mode, itemData = {}) {
        modalTitle.textContent = title;
        formMode.value = mode;
        formItemId.value = itemData.id || 0;
        form.reset();

        // --- Reset and Default Settings ---
        form.querySelector('input[name="action"]').value = 'save_movement';
        rowCategoryItem.style.display = 'grid';
        quantityRow.style.display = 'grid';
        outActionLabel.style.display = 'none';
        formMovementAction.required = false;
        formMovementAction.value = '';
        formNewTotal.parentElement.style.display = 'none';
        formQuantity.required = true;
        formItemName.readOnly = false;
        formSupplier.readOnly = false;
        formCategoryName.readOnly = false;

        // Pre-fill item data if available
        if (itemData.id) {
            formCategoryName.value = itemData.category;
            formItemName.value = itemData.name;
            formSupplier.value = itemData.supplier;
            formLot.value = itemData.lot;
            formExpiration.value = itemData.expiration;
            formUnit.value = itemData.unit;
            formPrice.value = parseFloat(itemData.price).toFixed(2);
            formNewTotal.value = itemData.total;
            formNotes.value = itemData.remarks || '';
        }

        // --- Mode-specific logic ---
        const now = new Date();
        const offset = now.getTimezoneOffset() * 60000;
        const localISOTime = (new Date(now - offset)).toISOString().slice(0, 16);
        document.getElementById('formMovementDate').value = localISOTime;

        if (mode === 'add') {
            formItemId.value = 0;
            formQuantity.min = 1;
            formQuantity.value = 1;
            formPrice.value = 0.01;
        } else if (mode === 'in') {
            formQuantity.min = 1;
            formQuantity.value = 1;
            formItemName.readOnly = true;
            formSupplier.readOnly = true;
            formCategoryName.readOnly = true;
        } else if (mode === 'out') {
            outActionLabel.style.display = 'block';
            formMovementAction.required = true;
            formQuantity.min = 1;
            formQuantity.max = itemData.total;
            formQuantity.value = 1;
            formItemName.readOnly = true;
            formSupplier.readOnly = true;
            formCategoryName.readOnly = true;
        } else if (mode === 'edit') {
            modalTitle.textContent = 'Edit Inventory Item Details (Static Data)';
            formQuantity.required = false;
            quantityRow.style.display = 'none';
            formNewTotal.parentElement.style.display = 'block';
            formNewTotal.readOnly = false;
            form.querySelector('input[name="action"]').value = 'edit_item';
        }

        updateTotalPrice();
        modal.classList.add('active');
    }

    function hideModal() {
        modal.classList.remove('active');
        form.reset();
        form.querySelector('input[name="action"]').value = 'save_movement';
    }

    function refreshTable() {
        window.location.reload();
    }

    // --- Event Handlers ---

    function updateTotalPrice() {
        const mode = formMode.value;
        const qty = parseInt(formQuantity.value) || 0;
        const price = parseFloat(formPrice.value) || 0;

        if (mode === 'in' || mode === 'add' || mode === 'out') {
            formMoveTotal.value = (qty * price).toFixed(2);
        } else {
            formMoveTotal.value = '';
        }
    }

    formQuantity.addEventListener('input', updateTotalPrice);
    formPrice.addEventListener('input', updateTotalPrice);

    modalClose.addEventListener('click', hideModal);
    modalCancel.addEventListener('click', hideModal);

    // Open modal for adding a new item
    btnAddItem.addEventListener('click', () => {
        showModal('Add New Item / Initial Supply In', 'add', {});
    });

    // Delegated event listener for action buttons on the table
    inventoryBody.addEventListener('click', (e) => {
        const target = e.target.closest('button');
        if (!target) return;

        const action = target.getAttribute('data-action');
        const row = target.closest('tr');
        if (!row) return;

        // Extract data from the row
        const itemData = {
            id: row.getAttribute('data-item-id'),
            name: row.getAttribute('data-item-name'),
            category: row.getAttribute('data-category-name'),
            supplier: row.getAttribute('data-supplier'),
            lot: row.getAttribute('data-lot'),
            expiration: row.getAttribute('data-expiration'),
            total: parseInt(row.getAttribute('data-total')),
            price: parseFloat(row.getAttribute('data-price')),
            unit: row.getAttribute('data-unit'),
            remarks: row.getAttribute('data-remarks')
        };

        if (action === 'in') {
            showModal('Supply In: ' + itemData.name, 'in', itemData);
        } else if (action === 'out') {
            showModal('Supply Out: ' + itemData.name, 'out', itemData);
        } else if (action === 'edit') {
            showModal('Edit Item Details: ' + itemData.name, 'edit', itemData);
        } else if (action === 'delete') {
            if (confirm(`Are you sure you want to delete item "${itemData.name}" (ID: ${itemData.id}) and ALL its transaction history? This cannot be undone.`)) {
                // AJAX call to delete item
                fetch('transactions_management_actions.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({
                            action: 'delete_item',
                            item_id: itemData.id
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert(data.message);
                            refreshTable();
                        } else {
                            alert('Delete Failed: ' + data.message);
                        }
                    })
                    .catch(error => console.error('Error:', error));
            }
        }
    });

    // Form Submission Handler
    form.addEventListener('submit', (e) => {
        e.preventDefault();

        fetch('transactions_management_actions.php', {
                method: 'POST',
                body: new URLSearchParams(new FormData(form))
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    hideModal();
                    refreshTable();
                } else {
                    alert('Operation Failed: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error submitting form:', error);
                alert('An unexpected error occurred during submission.');
            });
    });

    // --- Search and Filter Logic ---
    function applyFilters() {
        const searchText = inventorySearch.value.toLowerCase();
        const categoryFilterValue = categoryFilter.value.toLowerCase();

        inventoryBody.querySelectorAll('tr').forEach(row => {
            if (!row.hasAttribute('data-item-id')) return;

            const itemName = row.getAttribute('data-item-name').toLowerCase();
            const categoryName = row.getAttribute('data-category-name').toLowerCase();
            const lotNumber = row.getAttribute('data-lot').toLowerCase();

            const matchesSearch = itemName.includes(searchText) || lotNumber.includes(searchText);
            const matchesCategory = categoryFilterValue === 'all' || categoryName === categoryFilterValue;

            if (matchesSearch && matchesCategory) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    }

    inventorySearch.addEventListener('input', applyFilters);
    categoryFilter.addEventListener('change', applyFilters);

    // --- Sidebar Toggle ---
    const sidebar = document.querySelector('.sidebar');
    const sidebarToggle = document.getElementById('sidebarToggle');

    sidebarToggle.addEventListener('click', () => {
        sidebar.classList.toggle('collapsed');
        sidebarToggle.classList.toggle('rotated');
    });

    applyFilters();
});