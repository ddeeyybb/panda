// js/inventory.js

document.addEventListener("DOMContentLoaded", () => {
    const sidebar   = document.querySelector(".sidebar");
    const main      = document.querySelector(".main");
    const toggleBtn = document.getElementById("sidebarToggle");
    const toggleIcon = toggleBtn ? toggleBtn.querySelector("i") : null;

    // Sidebar collapse
    if (toggleBtn && toggleIcon) {
        toggleBtn.addEventListener("click", () => {
            sidebar.classList.toggle("collapsed");
            main.classList.toggle("collapsed-main");

            if (sidebar.classList.contains("collapsed")) {
                toggleIcon.classList.remove("fa-angle-left");
                toggleIcon.classList.add("fa-angle-right");
            } else {
                toggleIcon.classList.remove("fa-angle-right");
                toggleIcon.classList.add("fa-angle-left");
            }
        });
    }

    // ========= MODAL =========
    const modal              = document.getElementById("inventoryModal");
    const modalTitle         = document.getElementById("modalTitle");
    const modalClose         = document.getElementById("modalClose");
    const modalCancel        = document.getElementById("modalCancel");
    const inventoryForm      = document.getElementById("inventoryForm");

    const btnAddItem         = document.getElementById("btnAddItem");
    const tableBody          = document.getElementById("inventoryBody");

    const formMode           = document.getElementById("formMode");
    const formItemId         = document.getElementById("formItemId");
    const formCategoryName   = document.getElementById("formCategoryName");
    const formItemName       = document.getElementById("formItemName");
    const formSupplier       = document.getElementById("formSupplier");
    const formQuantity       = document.getElementById("formQuantity");
    const formMovementDate   = document.getElementById("formMovementDate");
    const movementDateLabel  = document.getElementById("movementDateLabel");
    const formNewTotal       = document.getElementById("formNewTotal");
    const formLot            = document.getElementById("formLot");
    const formExpiration     = document.getElementById("formExpiration");
    const formRemarks        = document.getElementById("formRemarks"); // now null, safe with checks
    const formPrice          = document.getElementById("formPrice");
    const formMoveTotal      = document.getElementById("formMoveTotal");
    const quantityRow        = document.getElementById("quantityRow");
    const outActionLabel     = document.getElementById("outActionLabel");
    const formMovementAction = document.getElementById("formMovementAction");
    const formUnit           = document.getElementById("formUnit");
    const formNotes          = document.getElementById("formNotes");

    function openModal() {
        if (!modal) return;
        modal.classList.add("open");
        modal.style.display = "flex";
    }

    function closeModal() {
        if (!modal) return;
        modal.classList.remove("open");
        modal.style.display = "none";
    }

    if (modalClose) modalClose.addEventListener("click", closeModal);
    if (modalCancel) modalCancel.addEventListener("click", closeModal);

    function setNowToMovementDate() {
        if (!formMovementDate) return;
        const now = new Date();
        const pad = (n) => (n < 10 ? "0" + n : n);
        const local = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(
            now.getDate()
        )}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
        formMovementDate.value = local;
    }

    function resetForm() {
        if (!inventoryForm) return;
        inventoryForm.reset();
        if (formItemId)          formItemId.value = "";
        if (formMode)            formMode.value   = "";
        if (formMoveTotal)       formMoveTotal.value = "";
        if (formNewTotal)        formNewTotal.value  = "";
        if (formMovementAction)  formMovementAction.value = "";
        if (formUnit)            formUnit.value = "";
        if (formNotes)           formNotes.value = "";
    }

    function configureForMode(mode) {
        if (!formMode) return;
        formMode.value = mode;

        if (formRemarks)        formRemarks.required        = false;
        if (formMoveTotal)      formMoveTotal.required      = false;
        if (formMovementAction) formMovementAction.required = false;
        if (formQuantity)       formQuantity.required       = false;
        if (formUnit)           formUnit.required           = false;

        if (mode === "add") {
            modalTitle.textContent = "Add New Item";
            if (movementDateLabel && movementDateLabel.firstChild)
                movementDateLabel.firstChild.textContent = "Movement Date";
            quantityRow.style.display = "grid";

            if (formQuantity)  formQuantity.required  = true;
            if (formMoveTotal) formMoveTotal.required = true;
            if (formUnit)      formUnit.required      = true;

            if (outActionLabel) outActionLabel.style.display = "none";

        } else if (mode === "in") {
            modalTitle.textContent = "Supply In";
            if (movementDateLabel && movementDateLabel.firstChild)
                movementDateLabel.firstChild.textContent = "Supply In Date";
            quantityRow.style.display = "grid";

            if (formQuantity)  formQuantity.required  = true;
            if (formMoveTotal) formMoveTotal.required = true;
            if (formUnit)      formUnit.required      = true;

            if (outActionLabel) outActionLabel.style.display = "none";

        } else if (mode === "out") {
            modalTitle.textContent = "Supply Out";
            if (movementDateLabel && movementDateLabel.firstChild)
                movementDateLabel.firstChild.textContent = "Supply Out Date";
            quantityRow.style.display = "grid";

            if (formQuantity)       formQuantity.required       = true;
            if (formUnit)           formUnit.required           = true;
            if (formMovementAction) formMovementAction.required = true;

            if (outActionLabel) outActionLabel.style.display = "block";

        } else if (mode === "edit") {
            modalTitle.textContent = "Edit Item";
            if (movementDateLabel && movementDateLabel.firstChild)
                movementDateLabel.firstChild.textContent = "Movement Date";
            quantityRow.style.display = "grid";

            if (outActionLabel) outActionLabel.style.display = "none";
        }
    }

    if (btnAddItem) {
        btnAddItem.addEventListener("click", () => {
            resetForm();
            configureForMode("add");
            setNowToMovementDate();
            openModal();
        });
    }

    if (tableBody) {
        tableBody.addEventListener("click", (e) => {
            const btn = e.target.closest("button");
            if (!btn) return;

            const action = btn.dataset.action;
            const row    = btn.closest("tr");
            if (!row) return;

            const itemId = row.dataset.itemId;

            if (action === "delete") {
                if (!confirm("Delete this item?")) return;
                deleteItem(itemId);
                return;
            }

            if (formItemId)         formItemId.value         = itemId;
            if (formCategoryName)   formCategoryName.value   = row.dataset.categoryName || "";
            if (formItemName)       formItemName.value       = row.dataset.itemName || "";
            if (formSupplier)       formSupplier.value       = row.dataset.supplier || "";
            if (formLot)            formLot.value            = row.dataset.lot || "";
            if (formExpiration)     formExpiration.value     = row.dataset.expiration || "";
            if (formNewTotal)       formNewTotal.value       = row.dataset.total || "";
            if (formPrice)          formPrice.value          = row.dataset.price || "";
            if (formQuantity)       formQuantity.value       = "";
            if (formMoveTotal)      formMoveTotal.value      = "";
            if (formMovementAction) formMovementAction.value = "";
            if (formUnit)           formUnit.value           = row.dataset.unit || "";
            if (formNotes)          formNotes.value          = "";
            if (formRemarks)        formRemarks.value        = row.dataset.remarks || "";

            setNowToMovementDate();

            if (action === "in") {
                configureForMode("in");
            } else if (action === "out") {
                configureForMode("out");
            } else if (action === "edit") {
                configureForMode("edit");
            }

            openModal();
        });
    }

    if (inventoryForm) {
        inventoryForm.addEventListener("submit", (e) => {
            e.preventDefault();

            if (!inventoryForm.checkValidity()) {
                inventoryForm.reportValidity();
                return;
            }

            const formData = new FormData(inventoryForm);

            fetch("../php/inventory_actions.php", {
                method: "POST",
                body: formData,
            })
                .then((res) => res.json())
                .then((data) => {
                    alert(data.message || "Saved.");
                    if (data.status === "success") {
                        location.reload();
                    }
                })
                .catch((err) => {
                    console.error(err);
                    alert("Error saving inventory.");
                });
        });
    }

    function deleteItem(id) {
        const fd = new FormData();
        fd.append("action", "delete_item");
        fd.append("item_id", id);

        fetch("../php/inventory_actions.php", {
            method: "POST",
            body: fd,
        })
            .then((res) => res.json())
            .then((data) => {
                alert(data.message || "Deleted");
                if (data.status === "success") {
                    location.reload();
                }
            })
            .catch((err) => {
                console.error(err);
                alert("Error deleting item.");
            });
    }

    const searchInput    = document.getElementById("inventorySearch");
    const categoryFilter = document.getElementById("categoryFilter");
    const resetFilters   = document.getElementById("resetFilters");

    function applyFilters() {
        if (!tableBody) return;
        const q   = (searchInput && searchInput.value ? searchInput.value : "").toLowerCase();
        const cat = categoryFilter ? categoryFilter.value : "all";

        const rows = tableBody.querySelectorAll("tr");
        rows.forEach((row) => {
            const name     = (row.dataset.itemName     || "").toLowerCase();
            const supplier = (row.dataset.supplier     || "").toLowerCase();
            const lot      = (row.dataset.lot          || "").toLowerCase();
            const remarks  = (row.dataset.remarks      || "").toLowerCase();
            const catName  = (row.dataset.categoryName || "").toLowerCase();

            const matchesText =
                name.includes(q) ||
                supplier.includes(q) ||
                lot.includes(q) ||
                remarks.includes(q);

            const matchesCat = (cat === "all" || catName === cat.toLowerCase());

            row.style.display = (matchesText && matchesCat) ? "" : "none";
        });
    }

    if (searchInput)    searchInput.addEventListener("input", applyFilters);
    if (categoryFilter) categoryFilter.addEventListener("change", applyFilters);

    if (resetFilters) {
        resetFilters.addEventListener("click", () => {
            if (searchInput)    searchInput.value = "";
            if (categoryFilter) categoryFilter.value = "all";
            applyFilters();
        });
    }
});
