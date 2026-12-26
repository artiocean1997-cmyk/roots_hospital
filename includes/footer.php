    </main>
    <!-- Main Page Wrapper End -->

    <!-- Global Toast Container (Fixed Top-Right) -->
    <div id="toastContainer" class="toast-container-global"></div>

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <!-- html2pdf.js for Client-Side Instant PDF Download -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

    <script>
    // Safety: ensure APP_BASE_URL exists even if a page skipped header.php
    if (typeof window.appUrl !== 'function') {
        window.APP_BASE_URL = <?php echo json_encode(defined('BASE_URL') ? BASE_URL : ''); ?>;
        window.appUrl = function(path) {
            const base = window.APP_BASE_URL || '';
            const clean = String(path || '').replace(/^\/+/, '');
            return clean ? (base + '/' + clean) : (base || '/');
        };
    }
    </script>

    <!-- Letterhead-aware PDF download / print helpers: downloadTableAsPDF(), printTableAsPDF(), LetterheadPdf -->
    <?php require_once __DIR__ . '/letterhead_config.php'; ?>

    <!-- Activity log for browser-only Excel / PDF / print: logActivity('excel'|'pdf'|'print', {description, record_id, patient_id}) -->
    <script>
    (function() {
        const pageName = () => (document.title || '').split(' | ')[0];
        const pagePatientId = () => /\/patients\/view/.test(location.pathname) ? (new URLSearchParams(location.search).get('id') || '') : '';

        window.logActivity = function(action, data) {
            try {
                const fd = new FormData();
                fd.append('log_action', action);
                Object.entries(data || {}).forEach(([k, v]) => {
                    if (v !== undefined && v !== null && v !== '') fd.append(k, v);
                });
                if (!fd.has('module')) fd.append('module', pageName());
                if (!fd.has('patient_id') && pagePatientId()) fd.append('patient_id', pagePatientId());
                navigator.sendBeacon(window.appUrl('api/log-activity'), fd);
            } catch (e) {}
        };

        const wrap = (obj, fnName, action, titleOf) => {
            const original = obj && obj[fnName];
            if (typeof original !== 'function') return;
            obj[fnName] = function() {
                const label = action === 'print' ? 'Printed' : 'Downloaded PDF';
                logActivity(action, { description: label + ': ' + (titleOf(arguments) || pageName()) });
                return original.apply(this, arguments);
            };
        };
        const titleFromOpts = o => (o && typeof o === 'object' && o.title) || '';
        wrap(window, 'downloadTableAsPDF', 'pdf', a => a[2] || a[1]);
        wrap(window, 'printTableAsPDF', 'print', a => a[2] || a[1]);
        wrap(window.LetterheadPdf, 'download', 'pdf', a => titleFromOpts(a[2]) || a[1]);
        wrap(window.LetterheadPdf, 'print', 'print', a => titleFromOpts(a[1]));
        wrap(window.LetterheadPdf, 'downloadBytes', 'pdf', a => a[1]);
        wrap(window.LetterheadPdf, 'printBytes', 'print', () => '');
    })();
    </script>

    <!-- Global Toast & Drawer Script -->
    <script>
    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = `custom-toaster custom-toaster-${type}`;

        const iconClass = type === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation';

        toast.innerHTML = `
            <i class="fa-solid ${iconClass} toaster-icon"></i>
            <span class="toaster-text">${message}</span>
            <button type="button" class="toaster-close" onclick="this.parentElement.remove()">&times;</button>
        `;

        container.appendChild(toast);

        // Auto remove after 3.5 seconds
        setTimeout(() => {
            toast.classList.add('toaster-fade-out');
            setTimeout(() => {
                if (toast.parentElement) toast.remove();
            }, 300);
        }, 3500);
    }

    // Global Record Status Toggle Function (Switch)
    function toggleRecordStatus(table, id, checkboxEl) {
        if (!table || !id) return;
        const newStatus = checkboxEl.checked ? 1 : 0;
        const previousStatus = !checkboxEl.checked;

        const formData = new FormData();
        formData.append('table', table);
        formData.append('id', id);
        formData.append('status', newStatus);

        fetch(window.appUrl('api/toggle-status'), {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        })
        .then(async res => {
            const data = await res.json().catch(() => null);
            if (!res.ok || !data) {
                throw new Error(data && data.message ? data.message : 'Request failed');
            }
            return data;
        })
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message || 'Status updated successfully', 'success');
            } else {
                checkboxEl.checked = previousStatus;
                showToast(data.message || 'Failed to update status', 'error');
            }
        })
        .catch(err => {
            checkboxEl.checked = previousStatus;
            showToast('Network error while updating status', 'error');
        });
    }
    function toggleSidebarDrawer(drawerId) {
        const drawer = document.getElementById(drawerId);
        if (!drawer) return;
        ['settingsDrawer', 'reportsDrawer', 'adminDrawer'].forEach(function(id) {
            const other = document.getElementById(id);
            if (other && id !== drawerId) other.classList.add('collapsed');
        });
        drawer.classList.toggle('collapsed');
        document.body.classList.toggle('settings-menu-open', !drawer.classList.contains('collapsed'));
        syncSidebarDrawerHighlight();
    }

    function syncSidebarDrawerHighlight() {
        const items = document.querySelectorAll('.sidebar-nav-item, .sidebar-bottom-item[data-drawer]');
        items.forEach(function(item) {
            if (item.dataset.pageActive === undefined) {
                item.dataset.pageActive = item.classList.contains('active') ? '1' : '0';
            }
        });
        const openDrawer = document.querySelector('.settings-drawer-panel:not(.collapsed)');
        items.forEach(function(item) {
            const isActive = openDrawer
                ? item.dataset.drawer === openDrawer.id
                : item.dataset.pageActive === '1';
            item.classList.toggle('active', isActive);
        });
    }
    document.addEventListener('DOMContentLoaded', syncSidebarDrawerHighlight);

    function toggleSettingsDrawer() {
        toggleSidebarDrawer('settingsDrawer');
    }

    function toggleReportsDrawer() {
        toggleSidebarDrawer('reportsDrawer');
    }

    function toggleAdminDrawer() {
        toggleSidebarDrawer('adminDrawer');
    }

    function toggleSubmenu(submenuId, headerEl) {
        const sub = document.getElementById(submenuId);
        if (sub) {
            sub.classList.toggle('d-none');
            if (headerEl) {
                headerEl.classList.toggle('active');
            }
        }
    }
    </script>

    <!-- Global Searchable Selectbox Enhancer for Settings Modules -->
    <script>
    function initSearchableSelects() {
        // Find select elements inside settings modals and forms that don't have no-search attribute
        const selects = document.querySelectorAll('.outline-select:not(.no-search-select):not([data-searchable-init])');

        selects.forEach(select => {
            select.setAttribute('data-searchable-init', 'true');
            select.style.display = 'none'; // hide native select cleanly

            // Wrapper
            const wrap = document.createElement('div');
            wrap.className = 'searchable-select-wrap';

            // Selected text
            const selectedOpt = select.options[select.selectedIndex];
            const initialText = selectedOpt ? selectedOpt.text : 'Select...';

            // Trigger button
            const trigger = document.createElement('div');
            trigger.className = 'searchable-select-trigger';
            trigger.tabIndex = 0;

            const triggerText = document.createElement('span');
            triggerText.className = 'searchable-select-trigger-text';
            triggerText.innerText = initialText;

            const arrow = document.createElement('i');
            arrow.className = 'fa-solid fa-chevron-down searchable-select-arrow';

            trigger.appendChild(triggerText);
            trigger.appendChild(arrow);
            wrap.appendChild(trigger);

            // Dropdown panel
            const dropdown = document.createElement('div');
            dropdown.className = 'searchable-select-dropdown';

            // Search box
            const searchPlaceholder = select.getAttribute('data-search-placeholder') || 'Search...';
            const searchBox = document.createElement('div');
            searchBox.className = 'searchable-select-search-box';
            const searchIcon = document.createElement('i');
            searchIcon.className = 'fa-solid fa-magnifying-glass';
            const searchInputEl = document.createElement('input');
            searchInputEl.type = 'text';
            searchInputEl.className = 'searchable-select-input';
            searchInputEl.placeholder = searchPlaceholder;
            searchInputEl.autocomplete = 'off';
            searchBox.appendChild(searchIcon);
            searchBox.appendChild(searchInputEl);
            dropdown.appendChild(searchBox);

            // Options List
            const list = document.createElement('ul');
            list.className = 'searchable-select-options-list';
            dropdown.appendChild(list);

            const noResults = document.createElement('div');
            noResults.className = 'searchable-select-no-results d-none';
            noResults.innerText = 'No options found';
            dropdown.appendChild(noResults);

            wrap.appendChild(dropdown);

            // Insert after native select
            select.parentNode.insertBefore(wrap, select.nextSibling);

            // Helper to append a single option item
            function appendOptionItem(opt, isGrouped) {
                const li = document.createElement('li');
                li.className = 'searchable-select-option' + (isGrouped ? ' searchable-select-optgroup-item' : '') + (opt.selected ? ' selected' : '');
                li.innerText = opt.text;
                li.setAttribute('data-val', opt.value);

                li.addEventListener('click', (e) => {
                    e.stopPropagation();
                    select.value = opt.value;
                    triggerText.innerText = opt.text;
                    wrap.classList.remove('open');

                    // Trigger native change event for dependent dropdowns
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    renderOptions();
                });

                list.appendChild(li);
            }

            // Helper to persist & select new option when creatable dynamic dropdown
            function handleQuickAddOption(newText) {
                const tableName = select.getAttribute('data-creatable-table');
                const val = (newText || '').trim();
                if (!tableName || !val) return;

                const fd = new FormData();
                fd.append('table', tableName);
                fd.append('name', val);

                fetch(window.appUrl('api/quick-add-master'), {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success' && data.name) {
                        const addOptToSelect = (targetSel) => {
                            const exists = Array.from(targetSel.options).some(o => o.value.toLowerCase() === data.name.toLowerCase());
                            if (!exists) {
                                const newOpt = document.createElement('option');
                                newOpt.value = data.name;
                                newOpt.text = data.name;
                                targetSel.appendChild(newOpt);
                            }
                        };

                        document.querySelectorAll(`select[data-creatable-table="${tableName}"]`).forEach(s => {
                            addOptToSelect(s);
                            if (s !== select) {
                                s.dispatchEvent(new Event('change'));
                            }
                        });
                        document.querySelectorAll('template').forEach(tpl => {
                            if (tpl.content) {
                                tpl.content.querySelectorAll(`select[data-creatable-table="${tableName}"]`).forEach(addOptToSelect);
                            }
                        });

                        select.value = data.name;
                        triggerText.innerText = data.name;
                        wrap.classList.remove('open');
                        searchInput.value = '';
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                        renderOptions();
                        showToast(data.already_exists ? `"${data.name}" selected!` : `"${data.name}" added successfully!`, 'success');
                    } else {
                        showToast(data.message || 'Failed to add option.', 'error');
                    }
                })
                .catch(() => showToast('Server error while adding option.', 'error'));
            }

            // Function to populate options (supports optgroups and flat options)
            function renderOptions(filter = '') {
                list.innerHTML = '';
                let matches = 0;
                const trimmedFilter = filter.trim();
                const filterLower = trimmedFilter.toLowerCase();
                const creatableTable = select.getAttribute('data-creatable-table');
                let hasExactMatch = false;

                Array.from(select.children).forEach(child => {
                    if (child.tagName === 'OPTGROUP') {
                        const groupLabel = child.label || '';
                        const groupMatches = filterLower !== '' && groupLabel.toLowerCase().includes(filterLower);
                        const matchingOpts = Array.from(child.children).filter(opt => {
                            if (opt.tagName !== 'OPTION' || opt.style.display === 'none') {
                                return false;
                            }
                            if (filterLower !== '' && opt.text.trim().toLowerCase() === filterLower) {
                                hasExactMatch = true;
                            }
                            return groupMatches || opt.text.toLowerCase().includes(filterLower);
                        });

                        if (matchingOpts.length > 0) {
                            const groupLi = document.createElement('li');
                            groupLi.className = 'searchable-select-optgroup';
                            groupLi.innerText = groupLabel;
                            groupLi.addEventListener('click', (e) => e.stopPropagation());
                            list.appendChild(groupLi);

                            matchingOpts.forEach(opt => {
                                matches++;
                                appendOptionItem(opt, true);
                            });
                        }
                    } else if (child.tagName === 'OPTION') {
                        if (child.style.display === 'none') {
                            return; // Skip options hidden by dynamic filtering
                        }
                        if (filterLower !== '' && child.text.trim().toLowerCase() === filterLower) {
                            hasExactMatch = true;
                        }
                        if (child.text.toLowerCase().includes(filterLower)) {
                            matches++;
                            appendOptionItem(child, false);
                        }
                    }
                });

                if (creatableTable && trimmedFilter !== '' && !hasExactMatch) {
                    const addLi = document.createElement('li');
                    addLi.className = 'searchable-select-add-item';
                    addLi.innerHTML = `<i class="fa-solid fa-plus me-1"></i> Add "<strong>${trimmedFilter.replace(/</g, '&lt;').replace(/>/g, '&gt;')}</strong>"`;
                    addLi.addEventListener('click', (e) => {
                        e.stopPropagation();
                        handleQuickAddOption(trimmedFilter);
                    });
                    list.appendChild(addLi);
                    noResults.classList.add('d-none');
                } else if (matches === 0) {
                    noResults.classList.remove('d-none');
                } else {
                    noResults.classList.add('d-none');
                }
            }

            renderOptions();

            // Toggle dropdown
            trigger.addEventListener('click', (e) => {
                e.stopPropagation();
                // Close other open searchable selects
                document.querySelectorAll('.searchable-select-wrap.open').forEach(w => {
                    if (w !== wrap) w.classList.remove('open');
                });

                wrap.classList.toggle('open');
                if (wrap.classList.contains('open')) {
                    renderOptions();
                    const searchInput = searchBox.querySelector('.searchable-select-input');
                    searchInput.value = '';
                    searchInput.focus();
                }
            });

            // Filter on typing
            const searchInput = searchBox.querySelector('.searchable-select-input');
            searchInput.addEventListener('input', (e) => {
                renderOptions(e.target.value);
            });

            searchInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && select.getAttribute('data-creatable-table')) {
                    const addItem = list.querySelector('.searchable-select-add-item');
                    if (addItem) {
                        e.preventDefault();
                        e.stopPropagation();
                        handleQuickAddOption(searchInput.value);
                    }
                }
            });

            searchInput.addEventListener('click', (e) => e.stopPropagation());

            function syncSelectedUI() {
                const opt = select.options[select.selectedIndex] || select.options[0];
                if (opt) {
                    triggerText.innerText = opt.text;
                }
                renderOptions();
            }

            // Synchronize when select value changes programmatically (e.g. edit mode or reset)
            select.addEventListener('change', syncSelectedUI);

            const valueDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
            if (valueDesc && valueDesc.get && valueDesc.set) {
                Object.defineProperty(select, 'value', {
                    get() {
                        return valueDesc.get.call(this);
                    },
                    set(val) {
                        valueDesc.set.call(this, val);
                        syncSelectedUI();
                    }
                });
            }

            const idxDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');
            if (idxDesc && idxDesc.get && idxDesc.set) {
                Object.defineProperty(select, 'selectedIndex', {
                    get() {
                        return idxDesc.get.call(this);
                    },
                    set(val) {
                        idxDesc.set.call(this, val);
                        syncSelectedUI();
                    }
                });
            }

            if (select.form) {
                select.form.addEventListener('reset', () => {
                    setTimeout(syncSelectedUI, 0);
                });
            }

            // Observer for dynamic option changes in native select
            const observer = new MutationObserver(syncSelectedUI);
            observer.observe(select, { childList: true, subtree: true, attributes: true });
        });
    }

    // Close on click outside
    document.addEventListener('click', () => {
        document.querySelectorAll('.searchable-select-wrap.open').forEach(wrap => {
            wrap.classList.remove('open');
        });
    });

    // Auto initialize on DOM ready
    document.addEventListener('DOMContentLoaded', () => {
        initSearchableSelects();

        // Enforce 10-digit numeric only on all mobile/phone inputs across all modules
        document.addEventListener('input', function(e) {
            const el = e.target;
            const isPhoneInput = !el.classList.contains('topbar-search-input') && el.name !== 'search' && (
                                 el.matches('input[type="tel"]') ||
                                 el.matches('input[name="mobile"]') ||
                                 el.matches('input[name="second_mobile"]') ||
                                 el.matches('input[name="phone"]') ||
                                 el.matches('input[name="other_phone"]') ||
                                 el.matches('input[name="emergency_contact"]') ||
                                 el.matches('input[name="spouse_phone"]') ||
                                 el.classList.contains('phone-raw-input') ||
                                 (el.placeholder && el.placeholder.toLowerCase().includes('mobile'))
                                );

            if (isPhoneInput) {
                // Strip all non-digit characters
                let val = el.value.replace(/\D/g, '');
                // Max 10 digits
                if (val.length > 10) {
                    val = val.substring(0, 10);
                }
                if (el.value !== val) {
                    el.value = val;
                }
            }
        }, true);

        // Apply Clinic Theme Colors dynamically
        const pCol = document.body.getAttribute('data-primary-color');
        const sCol = document.body.getAttribute('data-secondary-color');
        if (pCol) {
            document.documentElement.style.setProperty('--sidebar-bg', pCol);
            document.documentElement.style.setProperty('--brand-title-color', pCol);
            document.documentElement.style.setProperty('--theme-primary', pCol);
        }
        if (sCol) {
            document.documentElement.style.setProperty('--sidebar-active-color', sCol);
            document.documentElement.style.setProperty('--theme-secondary', sCol);
        }
    });
    </script>

    <script>
        (function() {
            const searchInput = document.getElementById('topbarSearchInput');
            const resultsBox = document.getElementById('topbarSearchResults');
            if (!searchInput || !resultsBox) return;

            let debounceTimer = null;

            function hideResults() {
                resultsBox.classList.add('d-none');
                resultsBox.classList.remove('show');
            }

            function escapeHtml(str) {
                return String(str || '').replace(/[&<>"']/g, s => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s]));
            }

            searchInput.addEventListener('input', function() {
                const q = this.value.trim();
                clearTimeout(debounceTimer);
                if (q.length < 3) {
                    hideResults();
                    return;
                }
                debounceTimer = setTimeout(async () => {
                    try {
                        const res = await fetch(window.appUrl('patients/ajax-search') + `?q=${encodeURIComponent(q)}`);
                        const data = await res.json();
                        if (!Array.isArray(data) || data.length === 0) {
                            resultsBox.innerHTML = '<div class="dropdown-item-text text-muted small py-2">No patients found</div>';
                        } else {
                            resultsBox.innerHTML = data.map(p => {
                                const meta = [p.patient_code, p.phone].filter(Boolean).join(' • ');
                                return `<a href="${window.appUrl('patients/view')}?id=${p.id}" class="dropdown-item py-2 border-bottom">
                                    <div class="fw-semibold small text-dark">${escapeHtml(p.name)}</div>
                                    ${meta ? `<div class="text-muted small">${escapeHtml(meta)}</div>` : ''}
                                </a>`;
                            }).join('');
                        }
                        resultsBox.classList.remove('d-none');
                        resultsBox.classList.add('show');
                    } catch (e) {
                        hideResults();
                    }
                }, 200);
            });

            document.addEventListener('click', function(e) {
                if (!searchInput.contains(e.target) && !resultsBox.contains(e.target)) {
                    hideResults();
                }
            });
        })();
    </script>

</body>
</html>
