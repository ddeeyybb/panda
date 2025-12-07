// js/patient_test_requests.js

document.addEventListener("DOMContentLoaded", () => {
    // ===== Sidebar toggle (same pattern as inventory.js) =====
    const sidebar = document.querySelector(".sidebar");
    const main = document.querySelector(".main");
    const toggleBtn = document.getElementById("sidebarToggle");
    const toggleIcon = toggleBtn ? toggleBtn.querySelector("i") : null;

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

    // ===== Modal elements =====
    const modal = document.getElementById("ptrModal");
    const modalTitle = document.getElementById("modalTitle");
    const modalClose = document.getElementById("ptrModalClose");
    const modalCancel = document.getElementById("ptrModalCancel");
    const btnNew = document.getElementById("btnNewRequest");
    const form = document.getElementById("ptrForm");

    // Elements added for Edit functionality
    const requestIdInput = document.getElementById("ptrRequestId");
    const actionInput = document.getElementById("ptrAction");
    const patientNameInput = document.getElementById("ptrPatientName");
    const patientAgeInput = document.getElementById("ptrPatientAge");
    const departmentInput = document.getElementById("department");
    const prioritySelect = document.getElementById("ptrPriority");
    const statusSelect = document.getElementById("ptrStatus");
    const orderedByInput = document.getElementById("ptrOrderedBy");

    const requestDatetimeInput = document.getElementById("ptrRequestDatetime");
    const testTypeSelect = document.getElementById("ptrTestType");
    const testPriceInput = document.getElementById("ptrTestPrice");
    const otherRow = document.getElementById("ptrOthersRow");
    const otherNameInput = document.getElementById("ptrOtherTestName");
    const otherPriceInput = document.getElementById("ptrOtherTestPrice");

    const packageSelect = document.getElementById("ptrPackageName");
    const packagePriceInput = document.getElementById("ptrPackagePrice");
    const totalAmountInput = document.getElementById("ptrTotalAmount");

    const execDetails = document.getElementById("ptrExecutiveDetails");
    const diabDetails = document.getElementById("ptrDiabeticDetails");
    const execAddonCheckbox = document.getElementById("ptrExecAddon");
    const diabAddonCheckbox = document.getElementById("ptrDiabAddon");

    // ===== Price maps =====
    const TEST_PRICES = {
        "FBS": 150,
        "SERUM URIC ACID": 250,
        "CREATININE": 350,
        "TRIGLYCERIDES": 350,
        "HDL": 300,
        "LDL": 250,
        "SGPT": 300,
        "SGOT": 300,
        "BUN": 250,
        "TSH": 700,
        "T3": 700,
        "T4": 700,
        "FT4": 800,
        "FT3": 800,
        "HbA1c": 1000,
        "PSA": 1100
    };

    const PACKAGE_PRICES = {
        "EXECUTIVE TEST PACKAGE": 1200,
        "DIABETIC TEST PACKAGE": 1900
    };

    const ADDON_PRICE_EXEC = 200;
    const ADDON_PRICE_DIAB = 200;

    // Get current user name passed from PHP
    const CURRENT_USER_NAME = window.CURRENT_USER_NAME || 'Staff';

    function setNowToRequestDate() {
        if (!requestDatetimeInput) return;
        const now = new Date();
        const pad = (n) => (n < 10 ? "0" + n : n);
        const local = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(
            now.getDate()
        )}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
        requestDatetimeInput.value = local;
    }

    function openModal(title = "New Test Request") {
        if (!modal) return;
        modal.classList.add("open");
        modal.style.display = "flex";
        if (modalTitle) modalTitle.textContent = title;
        if (actionInput.value === 'save_request') {
            setNowToRequestDate();
        }
    }

    function closeModal() {
        if (!modal) return;
        modal.classList.remove("open");
        modal.style.display = "none";

        // Reset form and hidden elements for new requests
        if (form) form.reset();
        if (requestIdInput) requestIdInput.value = "";
        if (actionInput) actionInput.value = "save_request";
        if (modalTitle) modalTitle.textContent = "New Test Request";

        // Reset price and package specific fields
        if (otherRow) otherRow.style.display = "none";
        if (packagePriceInput) packagePriceInput.value = "";
        if (totalAmountInput) totalAmountInput.value = "";
        if (execDetails) execDetails.style.display = "none";
        if (diabDetails) diabDetails.style.display = "none";
        if (execAddonCheckbox) execAddonCheckbox.checked = false;
        if (diabAddonCheckbox) diabAddonCheckbox.checked = false;
        if (testPriceInput) testPriceInput.readOnly = true;
    }

    if (btnNew) btnNew.addEventListener("click", () => {
        // Set default ordered by name on new request
        if (orderedByInput) orderedByInput.value = CURRENT_USER_NAME;
        closeModal(); // Ensure form is reset before opening
        openModal("New Test Request");
    });
    if (modalClose) modalClose.addEventListener("click", closeModal);
    if (modalCancel) modalCancel.addEventListener("click", closeModal);

    // ===== Pricing helpers =====
    function updateTestPrice() {
        const testType = testTypeSelect.value;

        if (testType === "OTHERS") {
            // Show others row, let user type price
            if (otherRow) otherRow.style.display = "grid";
            testPriceInput.readOnly = false;
            // Test price should default to Other Price input if available, which happens in updateTotalAmount
        } else {
            if (otherRow) otherRow.style.display = "none";
            if (otherNameInput) otherNameInput.value = "";
            if (otherPriceInput) otherPriceInput.value = "";
            const price = TEST_PRICES[testType] || 0;
            testPriceInput.value = price > 0 ? price.toFixed(2) : "";
            testPriceInput.readOnly = true;
        }

        updateTotalAmount();
    }

    function updatePackageUI() {
        const pkg = packageSelect.value;

        // Reset package details
        if (execDetails) execDetails.style.display = "none";
        if (diabDetails) diabDetails.style.display = "none";
        if (execAddonCheckbox) execAddonCheckbox.checked = false;
        if (diabAddonCheckbox) diabAddonCheckbox.checked = false;

        if (pkg === "EXECUTIVE TEST PACKAGE") {
            packagePriceInput.value = PACKAGE_PRICES[pkg].toFixed(2);
            if (execDetails) execDetails.style.display = "block";
        } else if (pkg === "DIABETIC TEST PACKAGE") {
            packagePriceInput.value = PACKAGE_PRICES[pkg].toFixed(2);
            if (diabDetails) diabDetails.style.display = "block";
        } else {
            packagePriceInput.value = "";
        }

        updateTotalAmount();
    }

    function updateTotalAmount() {
        let testPrice = parseFloat(testPriceInput.value || "0");

        // For OTHERS, override testPrice with otherPriceInput value
        if (testTypeSelect.value === "OTHERS" && otherPriceInput && otherPriceInput.value !== "") {
            testPrice = parseFloat(otherPriceInput.value || "0");
            if (!isNaN(testPrice)) {
                testPriceInput.value = testPrice.toFixed(2);
            }
        }

        let pkgPrice = parseFloat(packagePriceInput.value || "0");
        let addons = 0;

        if (packageSelect.value === "EXECUTIVE TEST PACKAGE" && execAddonCheckbox && execAddonCheckbox.checked) {
            addons += ADDON_PRICE_EXEC;
        }
        if (packageSelect.value === "DIABETIC TEST PACKAGE" && diabAddonCheckbox && diabAddonCheckbox.checked) {
            addons += ADDON_PRICE_DIAB;
        }

        const total = (isNaN(testPrice) ? 0 : testPrice) +
            (isNaN(pkgPrice) ? 0 : pkgPrice) +
            addons;

        totalAmountInput.value = total > 0 ? total.toFixed(2) : "";
    }

    if (testTypeSelect) testTypeSelect.addEventListener("change", updateTestPrice);
    if (otherPriceInput) otherPriceInput.addEventListener("input", updateTotalAmount);
    if (packageSelect) packageSelect.addEventListener("change", updatePackageUI);
    if (execAddonCheckbox) execAddonCheckbox.addEventListener("change", updateTotalAmount);
    if (diabAddonCheckbox) diabAddonCheckbox.addEventListener("change", updateTotalAmount);

    if (testPriceInput) testPriceInput.addEventListener("input", updateTotalAmount);
    if (packagePriceInput) packagePriceInput.addEventListener("input", updateTotalAmount);

    // ===== Form submit (AJAX) =====
    if (form) {
        form.addEventListener("submit", (e) => {
            e.preventDefault();

            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            // Set action based on whether request ID is present
            actionInput.value = requestIdInput.value ? 'update_request' : 'save_request';

            const fd = new FormData(form);

            fetch("../php/patient_test_requests_actions.php", {
                    method: "POST",
                    body: fd
                })
                .then((res) => res.json())
                .then((data) => {
                    alert(data.message || "Saved.");
                    if (data.status === "success") {
                        window.location.reload();
                    }
                })
                .catch((err) => {
                    console.error(err);
                    alert("Error saving test request.");
                });
        });
    }

    // =======================================================
    // ===== TABLE ACTION HANDLERS (EDIT & DELETE) =====
    // =======================================================

    const tableBody = document.getElementById("testRequestsBody");

    // Central handler for all action buttons
    if (tableBody) {
        tableBody.addEventListener("click", (e) => {
            const btn = e.target.closest(".action-btn");
            if (!btn) return;

            const id = btn.dataset.id;
            if (!id) {
                console.error("Request ID not found on action button.");
                return;
            }

            if (btn.classList.contains("edit-btn")) {
                loadRequestForEdit(id);
            } else if (btn.classList.contains("delete-btn")) {
                confirmDelete(id);
            }
            // Removed: Download and Upload button handlers
        });
    }

    function loadRequestForEdit(id) {
        closeModal(); // Reset form first

        // Step 1: Fetch existing data from server
        fetch(`../php/patient_test_requests_actions.php?action=fetch_request&id=${id}`)
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success' && data.request) {
                    const req = data.request;

                    // Step 2: Populate form fields
                    requestIdInput.value = id;
                    actionInput.value = "update_request";

                    patientNameInput.value = req.patient_name;
                    patientAgeInput.value = req.patient_age;
                    departmentInput.value = req.department;
                    prioritySelect.value = req.priority;
                    statusSelect.value = req.status;
                    orderedByInput.value = req.ordered_by;

                    // Format datetime to match input[type=datetime-local] format (YYYY-MM-DDTHH:MM)
                    const dt = new Date(req.request_datetime);
                    const pad = (n) => (n < 10 ? "0" + n : n);
                    const localDt = `${dt.getFullYear()}-${pad(dt.getMonth() + 1)}-${pad(dt.getDate())}T${pad(dt.getHours())}:${pad(dt.getMinutes())}`;
                    requestDatetimeInput.value = localDt;

                    // Test/Package fields
                    testTypeSelect.value = req.test_type;
                    testPriceInput.value = parseFloat(req.test_price).toFixed(2);
                    testPriceInput.readOnly = req.test_type !== 'OTHERS';

                    // Handle OTHERS field visibility
                    if (req.test_type === 'OTHERS') {
                        if (otherRow) otherRow.style.display = "grid";
                        if (otherNameInput) otherNameInput.value = req.other_test_name || '';
                        if (otherPriceInput) otherPriceInput.value = parseFloat(req.other_test_price).toFixed(2);
                    } else {
                        if (otherRow) otherRow.style.display = "none";
                    }

                    // Package fields
                    packageSelect.value = req.package_name;
                    packagePriceInput.value = parseFloat(req.package_price).toFixed(2);

                    // Add-ons
                    const hasExecAddon = req.exec_addon == 1;
                    const hasDiabAddon = req.diab_addon == 1;

                    if (packageSelect.value === "EXECUTIVE TEST PACKAGE") {
                        if (execDetails) execDetails.style.display = "block";
                        if (execAddonCheckbox) execAddonCheckbox.checked = hasExecAddon;
                    } else if (packageSelect.value === "DIABETIC TEST PACKAGE") {
                        if (diabDetails) diabDetails.style.display = "block";
                        if (diabAddonCheckbox) diabAddonCheckbox.checked = hasDiabAddon;
                    }

                    // Final amount (runs updateTotalAmount() one last time just in case)
                    updateTotalAmount();
                    totalAmountInput.value = parseFloat(req.total_amount).toFixed(2);

                    // Step 3: Open the modal
                    openModal("Edit Test Request");

                } else {
                    alert(data.message || "Error loading request data.");
                }
            })
            .catch(err => {
                console.error("Fetch error during edit:", err);
                alert("An error occurred while fetching the request details.");
            });
    }


    function confirmDelete(id) {
        if (confirm(`Are you sure you want to delete Request ID ${id}? This action cannot be undone.`)) {
            // Send deletion request to the server
            fetch("../php/patient_test_requests_actions.php", {
                    method: "POST",
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=delete_request&request_id=${id}`
                })
                .then(res => res.json())
                .then(data => {
                    alert(data.message || "Deletion successful.");
                    if (data.status === "success") {
                        window.location.reload(); // Reload to update table
                    }
                })
                .catch(err => {
                    console.error("Delete error:", err);
                    alert("Error deleting test request.");
                });
        }
    }

    // ===== Filters (search, department, status, date) =====
    const searchInput = document.getElementById("filterSearchBox");
    // NEW: Date Filter Element
    const dateRangeFilter = document.getElementById("dateRangeFilter");
    const deptFilter = document.getElementById("departmentFilter");
    const statusFilter = document.getElementById("statusFilter");
    const resetFilters = document.getElementById("resetFilters");

    // tableBody is already defined above

    function applyFilters() {
        if (!tableBody) return;

        // NOTE: Date filtering is now handled by PHP via page reload,
        // so client-side filtering only applies to search, department, and status.

        const q = (searchInput && searchInput.value ? searchInput.value : "").toLowerCase();
        const dept = deptFilter ? deptFilter.value.toLowerCase() : "";
        const stat = statusFilter ? statusFilter.value.toLowerCase() : "";

        const rows = tableBody.querySelectorAll("tr");
        rows.forEach((row) => {
            const patient = (row.dataset.patient || "").toLowerCase();
            const test = (row.dataset.test || "").toLowerCase();
            const rDept = (row.dataset.dept || "").toLowerCase();
            const rStat = (row.dataset.status || "").toLowerCase();

            // Skip empty row (no data attributes)
            if (!row.dataset.id) return;

            const matchesText =
                patient.includes(q) ||
                test.includes(q) ||
                row.innerText.toLowerCase().includes(q);

            const matchesDept = !dept || rDept === dept;
            const matchesStat = !stat || rStat === stat;

            row.style.display = (matchesText && matchesDept && matchesStat) ? "" : "none";
        });
    }

    if (searchInput) searchInput.addEventListener("input", applyFilters);
    if (deptFilter) deptFilter.addEventListener("change", applyFilters);
    if (statusFilter) statusFilter.addEventListener("change", applyFilters);

    // NEW: Handler for date range filter (triggers page reload with URL parameter)
    if (dateRangeFilter) {
        dateRangeFilter.addEventListener("change", () => {
            const selectedRange = dateRangeFilter.value;
            const url = new URL(window.location.href);

            if (selectedRange) {
                url.searchParams.set('date_range', selectedRange);
            } else {
                url.searchParams.delete('date_range');
            }

            // Navigate to the updated URL, triggering the PHP server-side filter
            window.location.href = url.toString();
        });
    }

    // The reset button functionality is only visible for Admin, but this JS ensures 
    // it resets client-side filters if they exist, then reloads to clear server-side date filter.
    if (resetFilters) {
        resetFilters.addEventListener("click", () => {
            // Clear client-side filters (if user is Admin)
            if (searchInput) searchInput.value = "";
            if (deptFilter) deptFilter.value = "";
            if (statusFilter) statusFilter.value = "";
            applyFilters();

            // Force reload without the date_range parameter
            const url = new URL(window.location.href);
            url.searchParams.delete('date_range');
            window.location.href = url.toString();
        });
    }
});