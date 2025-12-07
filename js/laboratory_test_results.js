// js/laboratory_test_results.js

document.addEventListener('DOMContentLoaded', () => {
    // --- Global Elements ---
    const tableBody = document.getElementById('testResultsBody');
    const resetFilters = document.getElementById('resetFilters');

    // --- Details Modal Elements ---
    const detailsModal = document.getElementById('detailsModal');
    const detailsModalClose = document.getElementById('detailsModalClose');
    const detailsModalCancel = document.getElementById('detailsModalCancel');
    const detailsForm = document.getElementById('detailsForm');
    const detailsRequestId = document.getElementById('detailsRequestId');

    // Display fields in Details Modal
    const detailsModalTitle = document.getElementById('detailsModalTitle');
    const detailsRequestDatetime = document.getElementById('detailsRequestDatetime');
    const detailsPatientName = document.getElementById('detailsPatientName');
    const detailsPatientAge = document.getElementById('detailsPatientAge');
    const detailsDepartment = document.getElementById('detailsDepartment');
    const detailsPriority = document.getElementById('detailsPriority');
    const detailsOrderedBy = document.getElementById('detailsOrderedBy');
    const detailsTestPackage = document.getElementById('detailsTestPackage');
    const detailsTotalAmount = document.getElementById('detailsTotalAmount');
    const detailsStatus = document.getElementById('detailsStatus');

    // --- NEW: Invoice Modal Elements (Used for Request Code Click) ---
    const invoiceModal = document.getElementById("invoiceModal");
    const invoiceModalClose = document.getElementById("invoiceModalClose");
    const invoicePrintBtn = document.getElementById("invoicePrintBtn");
    const invoiceContent = document.getElementById("invoiceContent");

    // --- Filter Elements ---
    const dateRangeFilter = document.getElementById('dateRangeFilter');
    const statusFilter = document.getElementById('statusFilter');
    const departmentFilter = document.getElementById('departmentFilter');
    const filterSearchBox = document.getElementById('filterSearchBox');

    // Constants
    const ADDON_PRICE_EXEC = 200;
    const ADDON_PRICE_DIAB = 200;
    const API_ACTION_URL = '../php/laboratory_test_results_actions.php';


    // =========================================================================
    // I. GENERAL MODAL & MESSAGE BOX FUNCTIONS
    // =========================================================================

    // NOTE: Assuming messageBoxOverlay and related elements exist in PHP/HTML
    function showMessageBox(title, message, buttons = [{ text: 'OK', className: 'btn-primary', action: 'close' }]) {
        const overlay = document.getElementById('messageBoxOverlay');
        const titleEl = document.getElementById('messageBoxTitle');
        const textEl = document.getElementById('messageBoxText');
        const footerEl = document.getElementById('messageBoxFooter');

        if (!overlay) {
            alert(`${title}: ${message}`);
            return;
        }

        titleEl.textContent = title;
        textEl.textContent = message;
        footerEl.innerHTML = '';

        buttons.forEach(btnConfig => {
            const button = document.createElement('button');
            button.textContent = btnConfig.text;
            button.className = btnConfig.className;
            button.style.marginRight = '8px';

            button.onclick = () => {
                if (btnConfig.action === 'close') {
                    overlay.style.display = 'none';
                } else if (typeof btnConfig.action === 'function') {
                    btnConfig.action();
                }
            };
            footerEl.appendChild(button);
        });

        overlay.style.display = 'flex';
    }

    function closeDetailsModal() {
        if (!detailsModal) return;
        detailsModal.style.display = 'none';
        if (detailsForm) detailsForm.reset();
    }

    function openDetailsModal(reqId) {
        if (!detailsModal) return;
        detailsModal.style.display = 'flex';
        detailsRequestId.value = reqId;
        detailsModalTitle.textContent = `Viewing Request ID: ${reqId}`;
    }

    function closeInvoiceModal() {
        if (!invoiceModal) return;
        invoiceModal.classList.remove("open");
        invoiceModal.style.display = "none";
        if (invoiceContent) invoiceContent.innerHTML = '<p style="text-align: center;">Loading invoice...</p>';
    }

    function openInvoiceModal(title = "Invoice/Receipt") {
        if (!invoiceModal) return;
        closeDetailsModal();

        invoiceModal.classList.add("open");
        invoiceModal.style.display = "flex";
        if (document.getElementById("invoiceModalTitle")) {
            document.getElementById("invoiceModalTitle").textContent = title;
        }
    }

    // Attach close listeners
    if (invoiceModalClose) invoiceModalClose.addEventListener("click", closeInvoiceModal);
    if (detailsModalClose) detailsModalClose.addEventListener('click', closeDetailsModal);
    if (detailsModalCancel) detailsModalCancel.addEventListener('click', closeDetailsModal);

    // NOTE: Upload/File Viewer Modals and their handlers are REMOVED per user request


    // =========================================================================
    // II. DATA FETCHING & STATUS UPDATE FIX
    // =========================================================================

    async function loadResultDetailsForView(id) {
        openDetailsModal(id);

        try {
            const response = await fetch(`${API_ACTION_URL}?action=fetch_request_details&request_id=${id}`);
            const data = await response.json();

            if (data.success && data.request) {
                const req = data.request;

                // Populate Read-Only Fields
                detailsRequestDatetime.value = req.request_datetime;
                detailsPatientName.value = req.patient_name;
                detailsPatientAge.value = req.patient_age;
                detailsDepartment.value = req.department;
                detailsPriority.value = req.priority;
                detailsOrderedBy.value = req.ordered_by;
                detailsTotalAmount.value = parseFloat(req.total_amount).toFixed(2);
                detailsStatus.value = req.status; // Set current status from database

                // Combine Test/Package Label
                let testLabel = req.test_type;
                if (req.test_type === 'OTHERS' && req.other_test_name) {
                    testLabel = `Others: ${req.other_test_name}`;
                }
                if (req.package_name && req.package_name !== 'NONE') {
                    testLabel += ` + ${req.package_name}`;
                }
                detailsTestPackage.value = testLabel;
            } else {
                showMessageBox('Error', data.message || 'Error loading request details.', [{ text: 'Close', className: 'btn-danger', action: closeDetailsModal }]);
            }

        } catch (error) {
            console.error('Fetch error during view:', error);
            showMessageBox('Error', 'An error occurred while fetching the request details.', [{ text: 'Close', className: 'btn-danger', action: closeDetailsModal }]);
        }
    }

    // Status Update Submission (CRITICAL FIX: Submits status change and reloads page)
    if (detailsForm) {
        detailsForm.addEventListener('submit', (e) => {
            e.preventDefault();

            const formData = new FormData(detailsForm);
            // Ensure the correct action is used (input field value)

            fetch(API_ACTION_URL, {
                    method: 'POST',
                    body: new URLSearchParams(formData)
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        // FIX: Successful update should reload the page to refresh the table status
                        showMessageBox("Success", data.message, [{ text: 'OK', className: 'btn-primary', action: () => window.location.reload() }]);
                        closeDetailsModal();
                    } else {
                        showMessageBox("Error", data.message || "Failed to update status.");
                    }
                })
                .catch(err => {
                    console.error("Status update error:", err);
                    showMessageBox("Error", "Network error during status update.");
                });
        });
    }

    // NOTE: deleteResultFile and Upload/File Viewer handlers were removed per user request.


    // --- Invoice Content Generation ---
    function generateInvoiceContent(req) {
        const reqDate = new Date(req.request_datetime).toLocaleString();

        let mainTestPrice = parseFloat(req.test_price);
        let mainTestName = req.test_type;
        if (req.test_type === 'OTHERS' && req.other_test_name) {
            mainTestName = req.other_test_name;
            mainTestPrice = parseFloat(req.other_test_price || req.test_price);
        }

        let testDetails = `
            <tr style="border-bottom: 1px solid #ddd;">
                <td style="padding: 8px; text-align: left;">${mainTestName}</td>
                <td style="padding: 8px; text-align: center;">1</td>
                <td style="padding: 8px; text-align: right;">${mainTestPrice.toFixed(2)}</td>
                <td style="padding: 8px; text-align: right;">${mainTestPrice.toFixed(2)}</td>
            </tr>
        `;

        let pkgPrice = 0;
        if (req.package_name && req.package_name !== 'NONE') {
            pkgPrice = parseFloat(req.package_price);
            testDetails += `
                <tr style="border-bottom: 1px solid #ddd;">
                    <td style="padding: 8px; text-align: left;">${req.package_name}</td>
                    <td style="padding: 8px; text-align: center;">1</td>
                    <td style="padding: 8px; text-align: right;">${pkgPrice.toFixed(2)}</td>
                    <td style="padding: 8px; text-align: right;">${pkgPrice.toFixed(2)}</td>
                </tr>
            `;
        }

        let addonPrice = 0;
        if (req.exec_addon == 1) addonPrice += ADDON_PRICE_EXEC;
        if (req.diab_addon == 1) addonPrice += ADDON_PRICE_DIAB;

        if (addonPrice > 0) {
            testDetails += `
                <tr style="border-bottom: 1px solid #ddd;">
                    <td style="padding: 8px; text-align: left;">Add-ons</td>
                    <td style="padding: 8px; text-align: center;">1</td>
                    <td style="padding: 8px; text-align: right;">${addonPrice.toFixed(2)}</td>
                    <td style="padding: 8px; text-align: right;">${addonPrice.toFixed(2)}</td>
                </tr>
            `;
        }

        const totalAmount = parseFloat(req.total_amount);

        const contentHtml = `
            <div style="font-family: Arial, sans-serif; padding: 0 10px;">
                <div class="header" style="text-align: center; margin-bottom: 20px;">
                    <h3 style="margin: 0; font-size: 1.5em;">P & A Laboratory</h3>
                    <p style="margin: 5px 0 0; font-size: 0.9em;">Official Receipt</p>
                </div>
                
                <div style="display: flex; justify-content: space-between; margin-bottom: 15px; border-bottom: 1px solid #eee; padding-bottom: 5px; font-size: 0.9em;">
                    <div><strong>Request ID:</strong> ${req.request_code}</div>
                    <div><strong>Date:</strong> ${reqDate}</div>
                </div>
                
                <div style="margin-bottom: 20px; font-size: 0.9em;">
                    <p style="margin: 0;"><strong>Patient:</strong> ${req.patient_name} (Age: ${req.patient_age})</p>
                    <p style="margin: 5px 0 0;"><strong>Ordered By:</strong> ${req.ordered_by}</p>
                </div>

                <table style="width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 0.9em;">
                    <thead>
                        <tr style="background-color: #f3f4f6;">
                            <th style="padding: 8px; border: 1px solid #ddd; text-align: left;">Description</th>
                            <th style="padding: 8px; border: 1px solid #ddd; text-align: center; width: 10%;">Qty</th>
                            <th style="padding: 8px; border: 1px solid #ddd; text-align: right; width: 25%;">Unit Price</th>
                            <th style="padding: 8px; border: 1px solid #ddd; text-align: right; width: 25%;">Amount (₱)</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${testDetails}
                    </tbody>
                </table>
                
                <div style="text-align: right; font-size: 1.3em; border-top: 3px double #333; padding-top: 10px;">
                    <strong>TOTAL: ₱${totalAmount.toFixed(2)}</strong>
                </div>
                
                <p style="text-align: center; margin-top: 30px; font-size: 0.8em; color: #555;">Thank you for trusting P & A Laboratory.</p>
            </div>
        `;

        if (invoiceContent) invoiceContent.innerHTML = contentHtml;
    }

    // Load invoice data (Assumes patient_test_requests_actions.php has fetch_request)
    function loadInvoiceForRequest(id) {
        closeDetailsModal();

        // NOTE: Must fetch data from patient_test_requests_actions.php to get full price details.
        fetch(`../php/patient_test_requests_actions.php?action=fetch_request&id=${id}`)
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success' && data.request) {
                    generateInvoiceContent(data.request);
                    openInvoiceModal(`Invoice ID: ${data.request.request_code}`);
                } else {
                    showMessageBox("Error", data.message || "Error loading request data for invoice.");
                }
            })
            .catch(err => {
                console.error("Fetch error during invoice load:", err);
                showMessageBox("Error", "An error occurred while fetching the request details for the invoice.");
            });
    }


    // =========================================================================
    // III. EVENT DELEGATION & FILTERS
    // =========================================================================

    // --- Table Action Handler ---
    if (tableBody) {
        tableBody.addEventListener("click", (e) => {
            const btn = e.target.closest(".action-btn");
            const clickableCode = e.target.closest(".request-code-link");

            // Handle table action buttons (view/edit/delete)
            if (btn) {
                const id = btn.dataset.id;
                // Only view/edit is needed since other buttons were removed in PHP
                if (btn.classList.contains("view-edit-btn")) {
                    loadResultDetailsForView(id);
                }
                return;
            }

            // Handle the clickable Request Code link (to open invoice)
            if (clickableCode) {
                const id = clickableCode.dataset.id;
                if (id) {
                    loadInvoiceForRequest(id);
                }
            }
        });
    }

    // Invoice Print Button Handler
    if (invoicePrintBtn) invoicePrintBtn.addEventListener("click", () => {
        const printContent = invoiceContent.innerHTML;
        const printWindow = window.open('', '', 'height=600,width=800');

        printWindow.document.write('<html><head><title>Invoice</title>');
        printWindow.document.write('<style>body{font-family: Arial, sans-serif; margin: 0; padding: 20px;} table{width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 0.9em;} th, td{border: 1px solid #ddd; padding: 8px; text-align: left;} .header{text-align: center;} .total{font-weight: bold; text-align: right;} @media print { .modal-footer { display: none !important; } }</style>');
        printWindow.document.write('</head><body>');
        printWindow.document.write(printContent);
        printWindow.document.write('</body></html>');
        printWindow.document.close();

        printWindow.focus();
        printWindow.print();
        printWindow.close();

        closeInvoiceModal();
    });

    // --- Filters and Search Logic ---

    function applyFilters() {
        if (!tableBody) return;

        const q = (filterSearchBox && filterSearchBox.value ? filterSearchBox.value : "").toLowerCase();
        const dept = departmentFilter ? departmentFilter.value.toLowerCase() : "";
        const stat = statusFilter ? statusFilter.value.toLowerCase() : "";

        const rows = tableBody.querySelectorAll("tr");
        rows.forEach((row) => {
            // Skip rows without data attributes (like the "No requests found" row)
            if (!row.dataset.id) return;

            const patient = (row.dataset.patient || "").toLowerCase();
            const test = (row.dataset.test || "").toLowerCase();
            const rDept = (row.dataset.dept || "").toLowerCase();
            const rStat = (row.dataset.status || "").toLowerCase();

            // Check text search against patient, test, and the entire row's text
            const matchesText =
                patient.includes(q) ||
                test.includes(q) ||
                row.innerText.toLowerCase().includes(q);

            const matchesDept = !dept || rDept === dept;
            const matchesStat = !stat || rStat === stat;

            row.style.display = (matchesText && matchesDept && matchesStat) ? "" : "none";
        });
    }

    if (filterSearchBox) filterSearchBox.addEventListener("input", applyFilters);
    if (departmentFilter) departmentFilter.addEventListener("change", applyFilters);
    if (statusFilter) statusFilter.addEventListener("change", applyFilters);

    // Handle URL-based date filter (triggers page reload with URL parameter)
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

    // Reset Filters Button
    if (resetFilters) {
        resetFilters.addEventListener("click", () => {
            // Clear client-side filters
            if (filterSearchBox) filterSearchBox.value = "";
            if (departmentFilter) departmentFilter.value = "";
            if (statusFilter) statusFilter.value = "";
            applyFilters();

            // Force reload without the date_range parameter to clear server filter
            const url = new URL(window.location.href);
            url.searchParams.delete('date_range');
            window.location.href = url.toString();
        });
    }

    // --- Sidebar Toggle ---
    const sidebarElement = document.querySelector(".sidebar");
    const sidebarToggle = document.getElementById("sidebarToggle");
    const mainElement = document.querySelector(".main");

    if (sidebarToggle) {
        sidebarToggle.addEventListener("click", () => {
            sidebarElement.classList.toggle("collapsed");
            mainElement.classList.toggle("collapsed-main");
            const icon = sidebarToggle.querySelector("i");
            if (sidebarElement.classList.contains("collapsed")) {
                icon.classList.remove("fa-angle-left");
                icon.classList.add("fa-angle-right");
            } else {
                icon.classList.remove("fa-angle-right");
                icon.classList.add("fa-angle-left");
            }
        });
    }

    // Initial filter application after DOM load (in case URL parameters were used)
    applyFilters();
});