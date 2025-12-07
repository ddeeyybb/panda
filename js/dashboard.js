// dashboard.js

document.addEventListener("DOMContentLoaded", function() {
    const sidebar = document.querySelector(".sidebar");
    const main = document.querySelector(".main");
    const toggleBtn = document.getElementById("sidebarToggle");
    const toggleIcon = toggleBtn ? toggleBtn.querySelector("i") : null;

    // --- NEW: Invoice Modal Elements ---
    const invoiceModal = document.getElementById("invoiceModal");
    const invoiceModalClose = document.getElementById("invoiceModalClose");
    const invoicePrintBtn = document.getElementById("invoicePrintBtn");
    const invoiceContent = document.getElementById("invoiceContent");
    const recentRequestsContainer = document.getElementById("recentRequestsContainer"); // Container for event delegation

    // Constants for Add-ons (Needed for invoice generation)
    const ADDON_PRICE_EXEC = 200;
    const ADDON_PRICE_DIAB = 200;

    // Sidebar toggle (remains the same)
    if (toggleBtn && toggleIcon) {
        toggleBtn.addEventListener("click", () => {
            sidebar.classList.toggle("collapsed");
            main.classList.toggle("collapsed-main");

            // Change arrow direction
            if (sidebar.classList.contains("collapsed")) {
                toggleIcon.classList.remove("fa-angle-left");
                toggleIcon.classList.add("fa-angle-right");
            } else {
                toggleIcon.classList.remove("fa-angle-right");
                toggleIcon.classList.add("fa-angle-left");
            }
        });
    }

    // ====== GLOBAL SEARCH (top bar) (remains the same) ======
    const globalSearchInput = document.getElementById("globalSearch");
    if (globalSearchInput) {
        globalSearchInput.addEventListener("input", function(e) {
            const query = e.target.value.toLowerCase().trim();

            // Filter recent test requests
            document.querySelectorAll(".request-card.view-info-card").forEach(card => {
                const text = card.textContent.toLowerCase();
                // Use 'flex' for visibility in the container style
                card.style.display = text.includes(query) ? "flex" : "none";
            });

            // Filter low stock cards
            document.querySelectorAll(".small-stock-card").forEach(card => {
                const text = card.textContent.toLowerCase();
                card.style.display = text.includes(query) ? "block" : "none";
            });
        });
    }

    // ====== RANGE DROPDOWN + SPECIFIC DATE (GLOBAL) (remains the same) ======
    const dateInput = document.getElementById("globalDate");
    const rangeSelect = document.getElementById("rangeSelect");

    function updateRange(rangeValue) {
        const url = new URL(window.location.href);
        url.searchParams.set("range", rangeValue);

        if (rangeValue === "date" && dateInput && dateInput.value) {
            url.searchParams.set("date", dateInput.value);
        } else {
            url.searchParams.delete("date");
        }
        window.location.href = url.toString();
    }

    if (rangeSelect) {
        rangeSelect.addEventListener("change", () => {
            updateRange(rangeSelect.value);
        });
    }

    if (dateInput) {
        dateInput.addEventListener("change", () => {
            if (dateInput.value) {
                const url = new URL(window.location.href);
                url.searchParams.set("range", "date");
                url.searchParams.set("date", dateInput.value);
                window.location.href = url.toString();
            }
        });
    }

    // ====== CHARTS (Chart.js) (remains the same) ======
    const testsCtx = document.getElementById("testsChart");
    if (testsCtx && window.testsChartData) {
        new Chart(testsCtx, {
            type: "line",
            data: {
                labels: window.testsChartData.labels,
                datasets: [{
                    label: "Test Requests",
                    data: window.testsChartData.data,
                    tension: 0.4,
                    borderWidth: 2,
                    pointRadius: 3
                }]
            },
            options: {
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { stepSize: 1 }
                    }
                }
            }
        });
    }

    const revenueCtx = document.getElementById("revenueChart");
    if (revenueCtx && window.revenueChartData) {
        new Chart(revenueCtx, {
            type: "line",
            data: {
                labels: window.revenueChartData.labels,
                datasets: [{
                    label: "Revenue (₱)",
                    data: window.revenueChartData.data,
                    tension: 0.4,
                    borderWidth: 2,
                    pointRadius: 3
                }]
            },
            options: {
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    }

    // --- NEW: Invoice Modal Control Functions ---

    function openInvoiceModal(title = "Invoice/Receipt") {
        if (!invoiceModal) return;
        invoiceModal.classList.add("open");
        invoiceModal.style.display = "flex";
        if (document.getElementById("invoiceModalTitle")) {
            document.getElementById("invoiceModalTitle").textContent = title;
        }
    }

    function closeInvoiceModal() {
        if (!invoiceModal) return;
        invoiceModal.classList.remove("open");
        invoiceModal.style.display = "none";
        invoiceContent.innerHTML = '<p style="text-align: center;">Loading invoice...</p>';
    }

    if (invoiceModalClose) invoiceModalClose.addEventListener("click", closeInvoiceModal);

    // Invoice Print Handler
    if (invoicePrintBtn) invoicePrintBtn.addEventListener("click", () => {
        const printContent = invoiceContent.innerHTML;
        const printWindow = window.open('', '', 'height=600,width=800');

        printWindow.document.write('<html><head><title>Invoice</title>');
        printWindow.document.write('<style>body{font-family: Arial, sans-serif; margin: 0; padding: 20px;} table{width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 0.9em;} th, td{border: 1px solid #ddd; padding: 8px; text-align: left;} .header{text-align: center;} .total{font-weight: bold; text-align: right;}</style>');
        printWindow.document.write('</head><body>');
        printWindow.document.write(printContent);
        printWindow.document.write('</body></html>');
        printWindow.document.close();

        printWindow.focus();
        printWindow.print();
        printWindow.close();

        closeInvoiceModal();
    });


    // --- Function to generate and load the invoice content ---
    function generateInvoiceContent(req) {
        const reqDate = new Date(req.request_datetime).toLocaleString();

        let mainTestPrice = parseFloat(req.test_price);
        let mainTestName = req.test_type;
        if (req.test_type === 'OTHERS' && req.other_test_name) {
            mainTestName = req.other_test_name;
            mainTestPrice = parseFloat(req.other_test_price);
        }

        let testDetails = `
            <tr style="border-bottom: 1px solid #ddd;">
                <td style="padding: 8px; text-align: left;">${mainTestName}</td>
                <td style="padding: 8px; text-align: center;">1</td>
                <td style="padding: 8px; text-align: right;">${mainTestPrice.toFixed(2)}</td>
                <td style="padding: 8px; text-align: right;">${mainTestPrice.toFixed(2)}</td>
            </tr>
        `;

        if (req.package_name && req.package_name !== 'NONE') {
            const pkgPrice = parseFloat(req.package_price);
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
        let addonsHtml = '';
        if (req.exec_addon == 1) { addonPrice += ADDON_PRICE_EXEC;
            addonsHtml += '<li>Executive Add-on (CBC, ECG, SGPT, PLT)</li>'; }
        if (req.diab_addon == 1) { addonPrice += ADDON_PRICE_DIAB;
            addonsHtml += '<li>Diabetic Add-on (SGPT)</li>'; }

        if (addonPrice > 0) {
            testDetails += `
                <tr style="border-bottom: 1px solid #ddd;">
                    <td style="padding: 8px; text-align: left;">Add-ons: ${addonsHtml}</td>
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

        invoiceContent.innerHTML = contentHtml;
    }

    function loadInvoiceForRequest(id) {
        // Fetch request details using the action from patient_test_requests_actions.php
        fetch(`../php/patient_test_requests_actions.php?action=fetch_request&id=${id}`)
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success' && data.request) {
                    generateInvoiceContent(data.request);
                    openInvoiceModal(`Invoice ID: ${data.request.request_code}`);
                } else {
                    alert(data.message || "Error loading request data for invoice.");
                }
            })
            .catch(err => {
                console.error("Fetch error during invoice load:", err);
                alert("An error occurred while fetching the request details for the invoice.");
            });
    }


    // --- NEW: Event Listener for Dashboard Request Info Icon ---
    if (recentRequestsContainer) {
        recentRequestsContainer.addEventListener("click", (e) => {
            // Target the button or the icon within it
            const btn = e.target.closest(".btn-info-view");
            if (btn) {
                const id = btn.dataset.id;
                if (id) {
                    loadInvoiceForRequest(id);
                }
            }
        });
    }
});