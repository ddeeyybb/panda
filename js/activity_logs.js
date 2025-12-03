// js/Activity_Logs.js

document.addEventListener('DOMContentLoaded', () => {
    const tableBody = document.getElementById('activityLogsTableBody');
    const searchInput = document.getElementById('logSearchInput');
    const actionFilter = document.getElementById('logActionFilter');
    const dateInput = document.getElementById('logDateInput');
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

        const params = new URLSearchParams({
            action: 'fetch_logs',
            search: search,
            action_type: actionType,
            date: date
        });

        try {
            // Show loading state
            tableBody.innerHTML = '<tr><td colspan="5" style="text-align: center; padding: 20px; color: #9ca3af;">Loading logs...</td></tr>';

            // Note: Using Activity_Logs_results.php as requested
            const response = await fetch(`../php/Activity_Logs_results.php?${params.toString()}`);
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
        if (logs.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="5" style="text-align: center; padding: 20px; color: #9ca3af;">No activity logs found matching the filters.</td></tr>';
            return;
        }

        logs.forEach(log => {
            const row = document.createElement('tr');

            // Format action type for CSS class (e.g., REQUEST_SAVED)
            const actionClass = `action-${log.action_type.toUpperCase().replace(/\s/g, '_')}`;

            row.innerHTML = `
                <td>${log.log_datetime}</td>
                <td>
                    <span class="action-chip ${actionClass}">
                        ${log.action_type}
                    </span>
                </td>
                <td>${log.description}</td>
                <td>${log.user_id}</td>
                <td>${log.ip_address}</td>
            `;
            tableBody.appendChild(row);
        });
    }

    function renderError(message) {
        tableBody.innerHTML = `<tr><td colspan="5" style="text-align: center; padding: 20px; color: #ef4444;">Error: ${message}</td></tr>`;
    }


    // --- Event Listeners ---

    const debouncedFetch = debounce(fetchLogs, 400);

    // Filter changes trigger debounce fetch
    searchInput.addEventListener('input', debouncedFetch);
    actionFilter.addEventListener('change', fetchLogs);
    dateInput.addEventListener('change', fetchLogs);

    // Reset button
    resetBtn.addEventListener('click', () => {
        searchInput.value = '';
        actionFilter.value = 'ALL';
        dateInput.value = '';
        fetchLogs();
    });

    // Initial load
    fetchLogs();
});