// js/laboratory_test_results.js

document.addEventListener('DOMContentLoaded', () => {
    // Global elements
    const resultsBody = document.getElementById('resultsBody');
    const detailModal = document.getElementById('detailModal');
    const modalClose = document.getElementById('modalClose');
    const btnUploadResult = document.getElementById('btnUploadResult');
    const btnFinalizeResult = document.getElementById('btnFinalizeResult');
    const btnEditResultData = document.getElementById('btnEditResultData');
    const dateFilter = document.getElementById('dateFilter');
    const statusFilter = document.getElementById('statusFilter');
    const filterSearchBox = document.getElementById('filterSearchBox');
    const resetFilters = document.getElementById('resetFilters');

    // State for the currently viewed result in the modal
    let currentViewingResultId = null;

    // --- Helper Functions ---

    /**
     * Converts a status string into a styled badge HTML class.
     * @param {string} status - The status text.
     * @returns {string} HTML string for the status badge.
     */
    function getStatusBadge(status) {
        let className = 'status-badge ';
        let text = status;
        switch (status) {
            case 'Awaiting Result':
                className += 'status-awaiting';
                break;
            case 'Pending Review':
                className += 'status-review';
                break;
            case 'Finalized':
                className += 'status-finalized';
                break;
            default:
                className += 'status-badge';
                text = 'N/A';
        }
        return `<span class="${className}">${text}</span>`;
    }

    /**
     * Shows a custom modal message box (replaces alert/confirm).
     * @param {string} title - The message title.
     * @param {string} message - The message body.
     * @param {Array<Object>} buttons - Array of button configs [{text, className, action}]
     */
    function showMessageBox(title, message, buttons = [{ text: 'OK', className: 'btn-primary', action: 'close' }]) {
        const overlay = document.getElementById('messageBoxOverlay');
        const titleEl = document.getElementById('messageBoxTitle');
        const textEl = document.getElementById('messageBoxText');
        const footerEl = document.getElementById('messageBoxFooter');

        titleEl.textContent = title;
        textEl.textContent = message;
        footerEl.innerHTML = ''; // Clear existing buttons

        buttons.forEach(btnConfig => {
            const button = document.createElement('button');
            button.textContent = btnConfig.text;
            button.className = btnConfig.className;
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


    // --- Data Fetching and Rendering ---

    /**
     * Fetches the list of test results from the backend and renders the main table.
     */
    async function fetchAndRenderResults() {
        resultsBody.innerHTML = '<tr><td colspan="8" class="text-center">Loading test results...</td></tr>';

        // Collect filter values
        const searchValue = filterSearchBox.value.trim().toLowerCase();
        const statusValue = statusFilter.value;
        const dateValue = dateFilter.value;

        try {
            // In a real app, filters would be passed to the API
            const response = await fetch(`${API_ACTION_URL}?action=fetch_results`);
            const result = await response.json();

            if (result.success && result.data) {
                const filteredData = result.data.filter(item => {
                    // Apply Search filter
                    const searchMatch = searchValue === '' ||
                        item.req_id.toLowerCase().includes(searchValue) ||
                        item.patient_name.toLowerCase().includes(searchValue) ||
                        item.test_package.toLowerCase().includes(searchValue);

                    // Apply Status filter
                    const statusMatch = statusValue === '' || item.status === statusValue;

                    // Apply Date filter (checking reported date or taken date if reported is null)
                    const itemDate = item.date_reported || item.date_taken;
                    const dateMatch = dateValue === '' || itemDate === dateValue;

                    return searchMatch && statusMatch && dateMatch;
                });

                renderTableRows(filteredData);
            } else {
                resultsBody.innerHTML = `<tr><td colspan="8" class="text-center text-danger">${result.message || 'Failed to load results.'}</td></tr>`;
            }

        } catch (error) {
            console.error('Error fetching results:', error);
            resultsBody.innerHTML = `<tr><td colspan="8" class="text-center text-danger">Network error. Check console for details.</td></tr>`;
        }
    }

    /**
     * Renders the fetched data into the main table body.
     * @param {Array<Object>} data - The array of lab result objects.
     */
    function renderTableRows(data) {
        if (data.length === 0) {
            resultsBody.innerHTML = '<tr><td colspan="8" class="text-center">No results found matching your criteria.</td></tr>';
            return;
        }

        resultsBody.innerHTML = '';
        data.forEach(item => {
            const row = resultsBody.insertRow();
            // Optional: highlight row if abnormal results found
            if (item.has_abnormal) {
                row.style.backgroundColor = '#fef3f2'; // light red background
            }

            row.innerHTML = `
                <td>${item.req_id}</td>
                <td>${item.patient_name}</td>
                <td>${item.test_package}</td>
                <td>${item.date_taken}</td>
                <td>${item.date_reported || 'N/A'}</td>
                <td>${getStatusBadge(item.status)}</td>
                <td>${item.reported_by || 'N/A'}</td>
                <td class="action-buttons">
                    <button class="action-btn" title="View Details" onclick="viewResultDetails('${item.req_id}')">
                        <i class="fas fa-eye"></i>
                    </button>
                    <button class="action-btn text-danger" title="Delete Report" onclick="deleteResult('${item.req_id}')">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            `;
        });
    }

    // --- Modal and Detail Logic ---

    /**
     * Fetches details for a specific result and opens the modal.
     * @param {string} reqId - The Request ID.
     */
    window.viewResultDetails = async function(reqId) {
        currentViewingResultId = reqId;
        const parameterBody = document.getElementById('parameter-table-body');
        const modalTitleEl = document.getElementById('modalTitle');
        const modalResultIdEl = document.getElementById('modal-result-id');

        modalTitleEl.textContent = 'Loading Details...';
        modalResultIdEl.textContent = reqId;
        parameterBody.innerHTML = '<tr><td colspan="6" class="text-center">Loading parameters...</td></tr>';

        detailModal.style.display = 'flex';

        try {
            const response = await fetch(`${API_ACTION_URL}?action=get_details&req_id=${reqId}`);
            const result = await response.json();

            if (result.success && result.data) {
                const data = result.data;
                modalTitleEl.textContent = 'Test Result Details';
                document.getElementById('modal-patient-name').textContent = data.patient_name;
                document.getElementById('modal-test-type').textContent = data.test_type;
                document.getElementById('modal-status-badge').innerHTML = getStatusBadge(data.status);
                document.getElementById('reviewerNotes').value = data.notes;

                // Disable finalize/edit if already finalized
                const isFinalized = data.status === 'Finalized';
                btnFinalizeResult.disabled = isFinalized;
                btnEditResultData.disabled = isFinalized;
                document.getElementById('reviewerNotes').disabled = isFinalized;


                // Render parameters table
                parameterBody.innerHTML = '';
                data.parameters.forEach(param => {
                    const flagClass = param.flag === 'H' ? 'flag-high' : (param.flag === 'L' ? 'flag-low' : '');
                    const row = parameterBody.insertRow();
                    row.innerHTML = `
                        <td class="border border-gray-300 p-2">${param.param_name}</td>
                        <td class="border border-gray-300 p-2 ${flagClass}">${param.value}</td>
                        <td class="border border-gray-300 p-2">${param.units}</td>
                        <td class="border border-gray-300 p-2">${param.reference}</td>
                        <td class="border border-gray-300 p-2 ${flagClass}">${param.flag || 'N/A'}</td>
                        <td class="border border-gray-300 p-2">${param.comment || 'N/A'}</td>
                    `;
                });

            } else {
                showMessageBox('Error', result.message || 'Failed to load report details.');
                detailModal.style.display = 'none';
            }

        } catch (error) {
            console.error('Error fetching details:', error);
            showMessageBox('Error', 'Network error while fetching details.');
            detailModal.style.display = 'none';
        }
    }

    /**
     * Closes the detail modal.
     */
    window.closeModal = function() {
        detailModal.style.display = 'none';
        currentViewingResultId = null;
    }


    /**
     * Handles the finalization of a report.
     */
    async function finalizeReport() {
        if (!currentViewingResultId) return;

        showMessageBox(
            'Confirm Finalization',
            `Are you sure you want to finalize report ${currentViewingResultId}? This action cannot be undone.`, [
                { text: 'Cancel', className: 'btn-secondary', action: 'close' },
                {
                    text: 'Finalize',
                    className: 'btn-success',
                    action: async() => {
                        const notes = document.getElementById('reviewerNotes').value;
                        closeMessageBox(); // Close the confirmation box

                        try {
                            const response = await fetch(API_ACTION_URL, {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({
                                    action: 'finalize_result',
                                    req_id: currentViewingResultId,
                                    reviewer_notes: notes,
                                    reported_by: CURRENT_USER_NAME // Use PHP variable
                                })
                            });

                            const result = await response.json();
                            if (result.success) {
                                showMessageBox('Success', result.message, [{ text: 'OK', className: 'btn-primary', action: 'close' }]);
                                closeModal();
                                fetchAndRenderResults(); // Reload main table
                            } else {
                                showMessageBox('Error', result.message || 'Finalization failed.', [{ text: 'OK', className: 'btn-danger', action: 'close' }]);
                            }
                        } catch (error) {
                            console.error('Error during finalization:', error);
                            showMessageBox('Error', 'Network error during finalization.', [{ text: 'OK', className: 'btn-danger', action: 'close' }]);
                        }
                    }
                }
            ]
        );
    }

    /**
     * Placeholder for the delete action.
     * @param {string} reqId - The Request ID.
     */
    window.deleteResult = function(reqId) {
        showMessageBox(
            'Confirm Deletion',
            `Are you sure you want to delete report ${reqId}? This action cannot be reversed.`, [
                { text: 'Cancel', className: 'btn-secondary', action: 'close' },
                {
                    text: 'Delete',
                    className: 'btn-danger',
                    action: () => {
                        // Simulate API call to delete...
                        console.log(`Deleting report ${reqId}`);
                        closeMessageBox();
                        showMessageBox('Success', `Report ${reqId} deleted successfully. (Simulated)`);
                        fetchAndRenderResults();
                    }
                }
            ]
        );
    }

    /**
     * Placeholder for edit data action.
     */
    window.editResultData = function() {
        showMessageBox('Edit Data', 'This feature would open a separate form to modify the individual parameters of the result.', [{ text: 'OK', className: 'btn-info', action: 'close' }]);
    }

    // Simple close function for the message box
    function closeMessageBox() {
        document.getElementById('messageBoxOverlay').style.display = 'none';
    }


    // --- Event Listeners ---

    modalClose.addEventListener('click', closeModal);
    btnFinalizeResult.addEventListener('click', finalizeReport);
    btnEditResultData.addEventListener('click', editResultData);

    // Filter/Search listeners
    statusFilter.addEventListener('change', fetchAndRenderResults);
    dateFilter.addEventListener('change', fetchAndRenderResults);
    filterSearchBox.addEventListener('input', fetchAndRenderResults);
    resetFilters.addEventListener('click', () => {
        filterSearchBox.value = '';
        statusFilter.value = '';
        dateFilter.value = '';
        fetchAndRenderResults();
    });

    // Upload button placeholder
    btnUploadResult.addEventListener('click', () => {
        showMessageBox('Upload Result', 'This action would navigate to a form to input or upload new result data for a patient request.', [{ text: 'OK', className: 'btn-primary', action: 'close' }]);
    });

    // Initial load
    fetchAndRenderResults();
});

// Sidebar toggle logic (from dashboard.css/js assumption)
document.getElementById('sidebarToggle').addEventListener('click', () => {
    const sidebar = document.querySelector('.sidebar');
    const main = document.querySelector('.main');
    const isCollapsed = sidebar.style.width === '60px';

    if (isCollapsed) {
        sidebar.style.width = '280px';
        main.style.width = 'calc(100% - 280px)';
        // Re-show text content
        document.querySelectorAll('.sidebar .nav-item span').forEach(el => el.style.display = 'inline');
    } else {
        sidebar.style.width = '60px';
        main.style.width = 'calc(100% - 60px)';
        // Hide text content
        document.querySelectorAll('.sidebar .nav-item span').forEach(el => el.style.display = 'none');
    }
});