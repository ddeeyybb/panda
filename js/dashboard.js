// dashboard.js

document.addEventListener("DOMContentLoaded", function () {
    const sidebar   = document.querySelector(".sidebar");
    const main      = document.querySelector(".main");
    const toggleBtn = document.getElementById("sidebarToggle");
    const toggleIcon = toggleBtn ? toggleBtn.querySelector("i") : null;

    // Sidebar toggle (collapse/expand)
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

    // ====== GLOBAL SEARCH (top bar) ======
    const globalSearchInput = document.getElementById("globalSearch");
    if (globalSearchInput) {
        globalSearchInput.addEventListener("input", function (e) {
            const query = e.target.value.toLowerCase().trim();

            // Filter recent test requests
            document.querySelectorAll(".request-card").forEach(card => {
                const text = card.textContent.toLowerCase();
                card.style.display = text.includes(query) ? "flex" : "none";
            });

            // Filter low stock cards
            document.querySelectorAll(".small-stock-card").forEach(card => {
                const text = card.textContent.toLowerCase();
                card.style.display = text.includes(query) ? "block" : "none";
            });
        });
    }

    // ====== RANGE DROPDOWN + SPECIFIC DATE (GLOBAL) ======
    const dateInput   = document.getElementById("globalDate");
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

    // If user changes the specific date, automatically switch to "date" range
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

    // ====== CHARTS (Chart.js) ======

    // Line chart: Test Requests Trend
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

    // Line chart: Revenue Trend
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
});
