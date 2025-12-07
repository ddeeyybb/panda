// js/Activity_Logs.js - MODIFIED

document.addEventListener('DOMContentLoaded', () => {
    const tableBody = document.getElementById('activityLogsTableBody');
    const searchInput = document.getElementById('logSearchInput');
    const actionFilter = document.getElementById('logActionFilter');
    const dateInput = document.getElementById('logDateInput');
    const dateRangeFilter = document.getElementById('logDateRangeFilter'); // Capture new filter
    const resetBtn = document.getElementById('resetLogFilters');

    // Debounce function to limit excessive AJAX calls
    const debounce = (func, delay) => {
        let timeoutId;
        return function(...args) {
            clearTimeout(timeoutId);
            timeoutId = setTimeout(() => {
                func.apply(this, args);
            }, delay);
        };
    };

    // --- Data Fetching Logic ---
    async function fetchLogs() {
        const search = searchInput.value.trim();
        const actionType = actionFilter.value;
        const date = dateInput.value;
        // NOTE: Date range filter logic is assumed to be handled by setting dateInput.value 
        // or handled entirely by backend based on range. For simplicity, we only send the date input value.

        const params = new URLSearchParams({
            action: 'fetch_logs',
            search: search,
            action_type: actionType,
            date: date
        });

        try {
            const COLSPAN_COUNT = 7;
            // Show loading state (Updated colspan)
            tableBody.innerHTML = `<tr><td colspan="${COLSPAN_COUNT}" style="text-align: center; padding: 20px; color: #9ca3af;">Loading logs...</td></tr>`;

            // CRITICAL FIX: Changed file path to the correct handler
            const response = await fetch(`../php/activity_logs_actions.php?${params.toString()}`);
            const data = await response.json();

            if (data.status === 'success') {
                renderLogs(data.logs);
            } else {
                renderError(data.message || 'Failed to load activity logs.');
            }

        } catch (error) {
            console.error('Error fetching logs:', error);
            renderError('Network error or server connection failed.');
        }
    }

    // --- Rendering Logic ---
    function renderLogs(logs) {
        tableBody.innerHTML = '';
        const COLSPAN_COUNT = 7;

        if (logs.length === 0) {
            tableBody.innerHTML = `<tr><td colspan="${COLSPAN_COUNT}" style="text-align: center; padding: 20px; color: #9ca3af;">No activity logs found matching the filters.</td></tr>`;
            return;
        }

        logs.forEach(log => {
            const row = document.createElement('tr');

            // Format action type for CSS class
            const actionClass = `action-${log.action_type.toUpperCase().replace(/\s/g, '_')}`;
            // Format status for CSS class
            const statusClass = `status-${(log.status ?? 'unknown').toLowerCase()}`;

            // Check if user info is available (will be null if activity_log.user_id is NULL)
            const userFullname = log.fullname || 'System/Unknown';
            const userRole = log.role || 'N/A';
            const userStatus = log.status ? `<span class="status-chip ${statusClass}">${log.status}</span>` : 'N/A';

            // CRITICAL FIX: Updated innerHTML to map 7 columns correctly
            row.innerHTML = `
                <td>${log.log_datetime}</td>
                <td>${userFullname}</td>
                <td>${userRole}</td>
                <td>
                    <span class="action-chip ${actionClass}">
                        ${log.action_type}
                    </span>
                </td>
                <td>${log.description}</td>
                <td>${log.ip_address || 'N/A'}</td>
                <td>${userStatus}</td>
            `;
            tableBody.appendChild(row);
        });
    }

    function renderError(message) {
        // Updated colspan count to 7
        tableBody.innerHTML = `<tr><td colspan="7" style="text-align: center; padding: 20px; color: #ef4444;">Error: ${message}</td></tr>`;
    }


    // --- Event Listeners ---

    const debouncedFetch = debounce(fetchLogs, 400);

    // Filter changes trigger debounce fetch
    searchInput.addEventListener('input', debouncedFetch);
    actionFilter.addEventListener('change', fetchLogs);
    dateInput.addEventListener('change', fetchLogs);
    dateRangeFilter.addEventListener('change', fetchLogs); // Listen to the date range too

    // Reset button listener
    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            searchInput.value = '';
            actionFilter.value = 'ALL';
            dateInput.value = '';
            dateRangeFilter.value = 'ALL';
            fetchLogs();
        });
    }


    // Initial load
    fetchLogs();
});