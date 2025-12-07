document.addEventListener('DOMContentLoaded', () => {
    // Inventory Modal elements (kept for Edit/Add Item functionality)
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
    const btnAddItem = document.querySelector('.inv-add-btn');
    const inventoryBody = document.getElementById('inventoryBody');
    const transactionBody = document.getElementById('transactionBody'); // Request Log table body
    const inventorySearch = document.getElementById('inventorySearch');
    const categoryFilter = document.getElementById('categoryFilter');
    const exportInventoryBtn = document.getElementById('exportInventory');
    const exportRequestsBtn = document.getElementById('exportRequests');

    // NEW: Remarks Modal Elements
    const remarksModal = document.getElementById('remarksModal');
    const remarksModalTitle = document.getElementById('remarksModalTitle');
    const remarksModalClose = document.getElementById('remarksModalClose');
    const remarksModalOk = document.getElementById('remarksModalOk');
    const fullRemarksText = document.getElementById('fullRemarksText');


    // --- Utility Functions (Modal functions simplified and retained) ---

    function showModal(title, mode, itemData = {}) {
        modalTitle.textContent = title;
        formMode.value = mode;
        formItemId.value = itemData.id || 0;
        form.reset();

        const submitAction = (mode === 'edit') ? 'edit_item' : 'save_movement';
        form.querySelector('input[name="action"]').value = submitAction;

        // Hide movement specific rows and show edit fields
        quantityRow.style.display = (mode === 'edit') ? 'none' : 'grid';
        outActionLabel.style.display = 'none';
        formNewTotal.parentElement.style.display = (mode === 'edit') ? 'block' : 'none';

        formQuantity.required = (mode === 'add');
        formItemName.readOnly = (mode !== 'add');
        formSupplier.readOnly = (mode !== 'add');
        formCategoryName.readOnly = (mode !== 'add');
        formPrice.readOnly = (mode !== 'add');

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

        const now = new Date();
        const offset = now.getTimezoneOffset() * 60000;
        const localISOTime = (new Date(now - offset)).toISOString().slice(0, 16);
        document.getElementById('formMovementDate').value = localISOTime;

        if (mode === 'add') {
            formItemId.value = 0;
            formQuantity.value = 1;
            formPrice.value = 0.01;
            modalTitle.textContent = 'Add New Item / Initial Supply In';
            form.querySelector('input[name="action"]').value = 'save_movement';
        } else if (mode === 'edit') {
            modalTitle.textContent = 'Edit Inventory Item Details (Static Data)';
            form.querySelector('input[name="action"]').value = 'edit_item';
        }

        updateTotalPrice();
        modal.classList.add('active');
        modal.style.display = 'flex';
    }

    function hideModal() {
        modal.classList.remove('active');
        modal.style.display = 'none';
        form.reset();
    }

    function refreshTable() {
        window.location.reload();
    }

    function updateTotalPrice() {
        const mode = formMode.value;
        const qty = parseInt(formQuantity.value) || 0;
        const price = parseFloat(formPrice.value) || 0;

        if (mode === 'add') {
            formMoveTotal.value = (qty * price).toFixed(2);
        } else {
            formMoveTotal.value = '';
        }
    }

    // --- NEW: Remarks Modal Control ---
    function openRemarksModal(itemId, remarks) {
        remarksModalTitle.textContent = `Remarks for Item ID: ${itemId}`;
        fullRemarksText.textContent = remarks;
        remarksModal.style.display = 'flex';
        remarksModal.classList.add('active');
    }

    function closeRemarksModal() {
        remarksModal.classList.remove('active');
        remarksModal.style.display = 'none';
        fullRemarksText.textContent = '';
    }

    if (remarksModalClose) remarksModalClose.addEventListener('click', closeRemarksModal);
    if (remarksModalOk) remarksModalOk.addEventListener('click', closeRemarksModal);


    // --- Core Action Listeners ---

    if (formQuantity) formQuantity.addEventListener('input', updateTotalPrice);
    if (formPrice) formPrice.addEventListener('input', updateTotalPrice);

    if (modalClose) modalClose.addEventListener('click', hideModal);
    if (modalCancel) modalCancel.addEventListener('click', hideModal);

    if (btnAddItem) {
        btnAddItem.addEventListener('click', () => {
            showModal('Add New Item / Initial Supply In', 'add', {});
        });
    }

    // Delegated event listener for action buttons on the INVENTORY table
    if (inventoryBody) {
        inventoryBody.addEventListener('click', (e) => {
            const target = e.target.closest('button');
            if (!target) return;

            const action = target.getAttribute('data-action');
            const row = target.closest('tr');
            if (!row) return;

            const itemId = row.getAttribute('data-item-id');
            const itemRemarks = row.getAttribute('data-remarks-full');

            // Extract data from the row (for Edit/Delete actions)
            const itemData = {
                id: itemId,
                name: row.getAttribute('data-item-name'),
                category: row.getAttribute('data-category-name'),
                supplier: row.getAttribute('data-supplier'),
                lot: row.getAttribute('data-lot'),
                expiration: row.getAttribute('data-expiration'),
                total: parseInt(row.getAttribute('data-total')),
                price: parseFloat(row.getAttribute('data-price')),
                unit: row.getAttribute('data-unit'),
                remarks: row.getAttribute('data-remarks-full')
            };

            if (action === 'view_remarks') {
                openRemarksModal(itemId, itemRemarks);
                return;
            }

            if (action === 'edit') {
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
    }

    // Form Submission Handler (Handles Add New Item and Edit Item Details)
    if (form) {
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
    }


    // --- Combined Search and Filter Logic ---
    function applyFilters() {
        const searchText = inventorySearch.value.toLowerCase();
        const categoryFilterValue = categoryFilter.value.toLowerCase();

        // 1. Filter Inventory Table
        if (inventoryBody) {
            inventoryBody.querySelectorAll('tr').forEach(row => {
                if (!row.hasAttribute('data-item-id')) return;

                const itemName = row.getAttribute('data-item-name').toLowerCase();
                const categoryName = row.getAttribute('data-category-name').toLowerCase();
                const lotNumber = row.getAttribute('data-lot').toLowerCase();

                const matchesSearch = itemName.includes(searchText) || lotNumber.includes(searchText);
                const matchesCategory = categoryFilterValue === 'all' || categoryName === categoryFilterValue;

                row.style.display = (matchesSearch && matchesCategory) ? '' : 'none';
            });
        }

        // 2. Filter Request Log Table (Financial Transactions)
        if (transactionBody) {
            transactionBody.querySelectorAll('tr').forEach(row => {
                if (!row.hasAttribute('data-req-code')) return;

                const reqCode = row.getAttribute('data-req-code').toLowerCase();
                const patientName = row.getAttribute('data-patient').toLowerCase();
                const status = row.getAttribute('data-status').toLowerCase();

                const matchesSearch = reqCode.includes(searchText) || patientName.includes(searchText);
                const matchesCompleted = status === 'completed';

                // If the user starts typing (searchText is NOT empty), show ALL matches regardless of status.
                if (searchText !== '') {
                    row.style.display = matchesSearch ? '' : 'none';
                } else {
                    // Default view (Search box empty): ONLY show 'completed' status.
                    row.style.display = matchesCompleted ? '' : 'none';
                }
            });
        }
    }

    // Filter Listeners
    if (inventorySearch) inventorySearch.addEventListener('input', applyFilters);
    if (categoryFilter) categoryFilter.addEventListener('change', applyFilters);

    if (exportInventoryBtn) {
        exportInventoryBtn.addEventListener('click', () => {
            alert('Export Inventory functionality is not yet implemented.');
        });
    }

    if (exportRequestsBtn) {
        exportRequestsBtn.addEventListener('click', () => {
            alert('Export Requests functionality is not yet implemented.');
        });
    }

    // --- Sidebar Toggle ---
    const sidebarElement = document.querySelector('.sidebar');
    const sidebarToggle = document.getElementById('sidebarToggle');

    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', () => {
            const mainElement = document.querySelector('.main');
            sidebarElement.classList.toggle('collapsed');
            mainElement.classList.toggle('collapsed-main');
            const icon = sidebarToggle.querySelector('i');
            if (sidebarElement.classList.contains('collapsed')) {
                icon.classList.remove('fa-angle-left');
                icon.classList.add('fa-angle-right');
            } else {
                icon.classList.remove('fa-angle-right');
                icon.classList.add('fa-angle-left');
            }
        });
    }

    // Apply filters immediately on load
    applyFilters();
});