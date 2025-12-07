document.addEventListener('DOMContentLoaded', () => {
    // --- DOM Elements ---
    const userTableBody = document.getElementById('userTableBody');
    const userSearchInput = document.getElementById('userSearchInput');
    const userRoleFilter = document.getElementById('userRoleFilter');
    const addNewUserButton = document.getElementById('addNewUserButton');
    const userModal = document.getElementById('userModal');
    const modalTitle = document.getElementById('modalTitle');
    const closeButtons = userModal.querySelectorAll('.close-button');
    const userForm = document.getElementById('userForm');
    const formMessage = document.getElementById('formMessage');
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebar = document.querySelector('.sidebar');
    const mainContent = document.querySelector('.main');
    const userPagination = document.getElementById('userPagination');

    // --- State ---
    let currentPage = 1;
    let USERS = []; // Data cache from last successful fetch

    // --- Utility Functions ---

    /**
     * Replaces standard JS alerts/confirms with a custom modal message box.
     * @param {string} title
     * @param {string} text
     * @param {string} type - 'success', 'error', 'confirm'
     * @param {function} onConfirm - Callback for confirm action
     */
    function showMessageBox(title, text, type, onConfirm = null) {
        // Simple inline modal creation (since we don't have a pre-existing message box HTML)
        let modal = document.getElementById('customMessageBox');
        if (!modal) {
            modal = document.createElement('div');
            modal.id = 'customMessageBox';
            modal.className = 'modal';
            modal.innerHTML = `
                <div class="modal-content small-modal">
                    <div class="modal-header">
                        <h3 id="msgBoxTitle"></h3>
                        <span class="close-button msg-box-close">&times;</span>
                    </div>
                    <div class="modal-body">
                        <p id="msgBoxText"></p>
                    </div>
                    <div class="modal-footer" id="msgBoxFooter"></div>
                </div>
            `;
            document.body.appendChild(modal);
            // Basic modal style to prevent it from inheriting userModal height/width
            modal.style.cssText = `
                z-index: 1000; display: none; background: rgba(0,0,0,0.5); 
                position: fixed; top: 0; left: 0; width: 100%; height: 100%;
                justify-content: center; align-items: center;
            `;
            document.querySelector('.small-modal').style.cssText = `
                width: 90%; max-width: 400px;
            `;
        }

        document.getElementById('msgBoxTitle').textContent = title;
        document.getElementById('msgBoxText').innerHTML = text;
        const footer = document.getElementById('msgBoxFooter');
        footer.innerHTML = '';
        modal.style.display = 'flex';

        const closeModal = () => { modal.style.display = 'none'; };

        // Standard close button
        const closeBtn = document.createElement('button');
        closeBtn.className = 'btn-secondary';
        closeBtn.textContent = 'Close';
        closeBtn.onclick = closeModal;

        if (type === 'confirm' && onConfirm) {
            const confirmBtn = document.createElement('button');
            confirmBtn.className = 'btn-primary delete-confirm-btn';
            confirmBtn.textContent = 'Confirm Delete';
            confirmBtn.onclick = () => {
                onConfirm();
                closeModal();
            };
            footer.appendChild(confirmBtn);
            footer.appendChild(closeBtn);
        } else {
            // Success/Error/Info display
            footer.appendChild(closeBtn);
        }

        // Close via X button or overlay click
        document.querySelector('.msg-box-close').onclick = closeModal;
        modal.onclick = (e) => {
            if (e.target === modal) closeModal();
        };
    }

    /**
     * Formats a date string (YYYY-MM-DD HH:MM:SS) into M/D/YYYY H:MM am/pm.
     */
    function formatLastLoginDate(isoString) {
        if (!isoString || isoString === 'Never (New User)' || isoString === '0000-00-00 00:00:00') {
            return 'Never';
        }

        const date = new Date(isoString.replace(' ', 'T'));
        if (isNaN(date)) {
            return isoString;
        }

        const options = {
            year: 'numeric',
            month: 'numeric',
            day: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true
        };
        return date.toLocaleString('en-US', options);
    }

    /**
     * Shows a feedback message in the modal form.
     */
    function showFormMessage(message, type) {
        formMessage.textContent = message;
        formMessage.className = `form-message ${type}`;
        formMessage.style.display = 'block';
        setTimeout(() => {
            formMessage.style.display = 'none';
        }, 3000);
    }

    /**
     * Opens the modal for adding or editing a user.
     * @param {Object} user - User object for editing, or null for adding.
     */
    function openModal(user = null) {
        userForm.reset();
        formMessage.style.display = 'none';

        // Hide password label hint if adding new user
        const passwordLabel = userForm.querySelector('label[for="password"]');

        if (user) {
            // FIX: Use user.fullname for display title
            modalTitle.textContent = 'Edit User: ' + user.fullname;
            userForm.userId.value = user.id;
            // FIX: Use user.fullname for input value
            userForm.fullName.value = user.fullname;
            userForm.email.value = user.email;
            userForm.role.value = user.role;
            userForm.status.value = user.status;
            userForm.password.required = false;
            passwordLabel.textContent = 'Password (Leave blank to keep existing)';
        } else {
            modalTitle.textContent = 'Add New User';
            userForm.userId.value = '';
            userForm.password.required = true;
            passwordLabel.textContent = 'Password (Required)';
        }

        userModal.style.display = 'block';
    }

    /**
     * Closes the modal.
     */
    function closeModal() {
        userModal.style.display = 'none';
    }

    /**
     * Maps role and status strings to CSS pill classes.
     */
    function getPillClass(type, value) {
        if (type === 'role') {
            return `role-${value.toLowerCase().replace(/[^a-z0-9]/g, '_')}`;
        }
        if (type === 'status') {
            return `status-${value.toLowerCase()}`;
        }
        return 'user-role-pill';
    }


    // --- Core Data Functions (API Integration) ---

    /**
     * Fetches user data from the PHP backend with filtering and pagination.
     */
    async function fetchUsers(page = 1) {
        const search = userSearchInput.value.trim();
        const roleFilter = userRoleFilter.value;
        currentPage = page;

        userTableBody.innerHTML = `
            <tr>
                <td colspan="6" style="text-align: center; color: #9ca3af; padding: 20px;">
                    <i class="fas fa-spinner fa-spin mr-2"></i> Loading user data...
                </td>
            </tr>
        `;

        const params = new URLSearchParams({
            action: 'get_users',
            search: search,
            role: roleFilter,
            page: currentPage
        });

        try {
            // Path fix applied
            const response = await fetch(`./User_management_actions.php?${params.toString()}`);

            // CRITICAL FIX: Always attempt to read the JSON result to get the error message
            const result = await response.json();

            if (response.ok && result.status === 'success') {
                USERS = result.users;
                renderUsers(result);
            } else {
                // Handle 403 (Access Denied), 500 (Database Error), or other JSON errors
                const errorMessage = result.message || 'Unknown server error.';
                userTableBody.innerHTML = `
                    <tr>
                        <td colspan="6" style="text-align: center; color: #ef4444; padding: 20px;">
                            ${response.status === 403 ? 'ACCESS DENIED:' : 'ERROR:'} ${errorMessage}
                        </td>
                    </tr>
                `;
            }

        } catch (error) {
            console.error('Fetch error:', error);
            userTableBody.innerHTML = `
                <tr>
                    <td colspan="6" style="text-align: center; color: #ef4444; padding: 20px;">
                        Connection error. Could not reach server endpoint. (Check server logs if the error persists.)
                    </td>
                </tr>
            `;
        }
    }


    /**
     * Renders the user list and pagination controls into the table.
     */
    function renderUsers(data) {
        const users = data.users;

        if (users.length === 0) {
            userTableBody.innerHTML = `
                <tr>
                    <td colspan="6" style="text-align: center; color: #9ca3af; padding: 20px;">
                        No users found matching the current criteria.
                    </td>
                </tr>
            `;
            userPagination.innerHTML = '';
            return;
        }

        const html = users.map(user => `
            <tr>
                <td>${user.fullname}</td>
                <td><span class="user-role-pill ${getPillClass('role', user.role)}">${user.role}</span></td>
                <td><span class="user-role-pill ${getPillClass('status', user.status)}">${user.status}</span></td>
                <td>${formatLastLoginDate(user.last_login)}</td>
                <td class="action-buttons">
                    <button class="edit-btn action-btn" data-id="${user.id}" title="Edit User">
                        <i class="fas fa-edit"></i>
                    </button>
                    <button class="delete-btn action-btn" data-id="${user.id}" title="Delete User">
                        <i class="fas fa-trash-alt"></i>
                    </button>
                </td>
            </tr>
        `).join('');

        userTableBody.innerHTML = html;
        renderPagination(data.current_page, data.total_pages);
    }

    /**
     * Renders the pagination controls.
     */
    function renderPagination(currentPage, totalPages) {
        userPagination.innerHTML = '';
        if (totalPages <= 1) return;

        let paginationHtml = '';

        // Previous button
        paginationHtml += `<button class="page-btn" data-page="${currentPage - 1}" ${currentPage === 1 ? 'disabled' : ''}>Previous</button>`;

        // Page numbers
        for (let i = 1; i <= totalPages; i++) {
            paginationHtml += `<button class="page-btn ${i === currentPage ? 'active' : ''}" data-page="${i}">${i}</button>`;
        }

        // Next button
        paginationHtml += `<button class="page-btn" data-page="${currentPage + 1}" ${currentPage === totalPages ? 'disabled' : ''}>Next</button>`;

        userPagination.innerHTML = paginationHtml;

        userPagination.querySelectorAll('.page-btn').forEach(button => {
            if (!button.disabled) {
                button.addEventListener('click', (e) => {
                    const page = parseInt(e.currentTarget.dataset.page);
                    if (page !== currentPage) {
                        fetchUsers(page);
                    }
                });
            }
        });
    }

    /**
     * Handles form submission for adding or editing a user.
     */
    async function handleUserFormSubmit(e) {
        e.preventDefault();
        const isEdit = !!userForm.userId.value;
        const submitButton = e.submitter;

        submitButton.disabled = true;
        submitButton.textContent = isEdit ? 'Updating...' : 'Adding...';

        const formData = new FormData(userForm);

        // Convert FormData to JSON object for fetch
        const userData = {};
        formData.forEach((value, key) => {
            userData[key] = value;
        });

        // Path fix applied
        const url = './User_management_actions.php';
        const action = isEdit ? 'update_user' : 'add_user';

        // Add action to the payload
        userData.action = action;

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(userData),
            });

            const result = await response.json();

            if (response.ok && result.status === 'success') {
                showFormMessage(result.message, 'success');
                fetchUsers(currentPage); // Refresh list
                setTimeout(closeModal, 1500);
            } else {
                // Handle non-200 errors (403, 400, 409) sent as JSON
                const message = result.message || `Operation failed with status ${response.status}.`;
                showFormMessage(message, 'error');
            }

        } catch (error) {
            console.error('Submission error:', error);
            showFormMessage('An unexpected error occurred. Check console for details.', 'error');
        } finally {
            submitButton.disabled = false;
            submitButton.textContent = isEdit ? 'Save User' : 'Add User';
        }
    }

    /**
     * Handles user deletion via API call.
     */
    function deleteUser(userId) {
        const user = USERS.find(u => u.id === userId);
        if (!user) {
            showMessageBox('Error', 'User data not found locally.', 'error');
            return;
        }

        // Use custom confirm box instead of window.confirm
        showMessageBox(
            'Confirm Deletion',
            // FIX: Use user.fullname for confirmation message
            `Are you sure you want to permanently delete **${user.fullname} (${user.role})**?`,
            'confirm',
            async() => {
                // Deletion logic
                try {
                    // Path fix applied
                    const response = await fetch('./User_management_actions.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({ action: 'delete_user', user_id: userId }),
                    });

                    const result = await response.json();

                    if (response.ok && result.status === 'success') {
                        showMessageBox('Success', result.message, 'success');
                        fetchUsers(currentPage); // Refresh list
                    } else {
                        const message = result.message || `Deletion failed with status ${response.status}.`;
                        showMessageBox('Error', message, 'error');
                    }
                } catch (error) {
                    console.error('Deletion error:', error);
                    showMessageBox('Error', 'An unexpected error occurred during deletion.', 'error');
                }
            }
        );
    }


    // --- Event Listeners and Initialization ---

    // 1. Add/Edit Modal control
    addNewUserButton.addEventListener('click', () => openModal(null));
    closeButtons.forEach(button => button.addEventListener('click', closeModal));
    window.addEventListener('click', (event) => {
        if (event.target == userModal) {
            closeModal();
        }
    });

    // 2. Form submission
    userForm.addEventListener('submit', handleUserFormSubmit);

    // 3. Filtering/Searching
    userRoleFilter.addEventListener('change', () => fetchUsers(1));
    let searchTimeoutId;
    userSearchInput.addEventListener('input', () => {
        if (searchTimeoutId) clearTimeout(searchTimeoutId);
        searchTimeoutId = setTimeout(() => fetchUsers(1), 300); // Reset to page 1 on search
    });

    // 4. Table Action Delegation (for Edit/Delete buttons)
    userTableBody.addEventListener('click', (e) => {
        const btn = e.target.closest('.action-btn');
        if (!btn) return;

        const userId = parseInt(btn.dataset.id);

        if (btn.classList.contains('edit-btn')) {
            const user = USERS.find(u => u.id === userId);
            if (user) openModal(user);
        } else if (btn.classList.contains('delete-btn')) {
            deleteUser(userId);
        }
    });

    // 5. Sidebar Toggle
    sidebarToggle.addEventListener('click', () => {
        sidebar.classList.toggle('collapsed');
        mainContent.classList.toggle('expanded');
        const icon = sidebarToggle.querySelector('i');
        if (sidebar.classList.contains('collapsed')) {
            icon.classList.replace('fa-angle-left', 'fa-angle-right');
        } else {
            icon.classList.replace('fa-angle-right', 'fa-angle-left');
        }
    });

    // Initial load
    fetchUsers(1);
});