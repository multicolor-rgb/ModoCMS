/* Dashboard layout: per-user widget visibility, order, full width, columns and edit mode. */
(function () {
    'use strict';

    var grid = document.querySelector('[data-dashboard-grid]');
    var forms = Array.prototype.slice.call(document.querySelectorAll('[data-dashboard-form]'));
    var toastEl = document.getElementById('dash-toast');
    var toastTimer = null;

    function csrfToken(form) {
        if (form) {
            var input = form.querySelector('input[name="csrf_token"]');
            if (input && input.value) return input.value;
        }
        var any = document.querySelector('input[name="csrf_token"]');
        if (any && any.value) return any.value;
        return window.MODO_CSRF || '';
    }

    function toast(message) {
        if (!toastEl || !message) return;
        toastEl.textContent = message;
        toastEl.hidden = false;
        toastEl.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            toastEl.classList.remove('show');
            toastEl.hidden = true;
        }, 2600);
    }

    function setStatus(form, message, isError) {
        if (!form) return;
        var el = form.querySelector('[data-dashboard-status]');
        if (!el) return;
        el.textContent = message || '';
        el.style.color = isError ? 'var(--danger, #ef4444)' : 'var(--success, #10b981)';
    }

    function postForm(fd, endpoint) {
        return fetch(endpoint || 'dashboard-layout.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (res) {
            return res.json().catch(function () { return { ok: false, error: 'Bad response' }; });
        });
    }

    function listRows(form) {
        var list = form.querySelector('[data-dashboard-list]');
        if (!list) return null;
        return { list: list, rows: Array.prototype.slice.call(list.querySelectorAll('[data-widget-row]')) };
    }

    function syncOrder(form) {
        var data = listRows(form);
        if (!data) return;
        var input = form.querySelector('input[name="dashboard_order"]');
        if (input) {
            input.value = data.rows.map(function (li) { return li.getAttribute('data-key'); }).join(',');
        }
    }

    function syncFormFromPrefs(form, prefs) {
        if (!form || !prefs) return;
        var data = listRows(form);
        if (data) {
            var byKey = {};
            data.rows.forEach(function (li) { byKey[li.getAttribute('data-key')] = li; });
            prefs.order.forEach(function (key) {
                if (byKey[key]) data.list.appendChild(byKey[key]);
            });
            data.rows.forEach(function (li) {
                var key = li.getAttribute('data-key');
                var show = li.querySelector('input[name="dashboard_show[]"]');
                if (show) show.checked = prefs.hidden.indexOf(key) === -1;
                var full = li.querySelector('input[name="dashboard_full[]"]');
                if (full) full.checked = prefs.full.indexOf(key) !== -1;
            });
        }
        var cols = form.querySelector('[name="dashboard_columns"]');
        if (cols) cols.value = String(prefs.columns);
        syncOrder(form);
    }

    function syncAllForms(prefs) {
        forms.forEach(function (form) { syncFormFromPrefs(form, prefs); });
    }

    function currentColumns() {
        var form = forms[0];
        if (form) {
            var cols = form.querySelector('[name="dashboard_columns"]');
            if (cols) return parseInt(cols.value, 10) || 2;
        }
        if (grid) {
            var fromStyle = parseInt(grid.style.getPropertyValue('--dash-cols'), 10);
            if (fromStyle) return fromStyle;
        }
        return 2;
    }

    function updateEmptyMessage() {
        var msg = document.getElementById('dash-empty-msg');
        if (!msg || !grid) return;
        var sections = grid.querySelectorAll('[data-widget]');
        var visible = 0;
        sections.forEach(function (section) {
            if (!section.classList.contains('is-hidden')) visible++;
        });
        msg.style.display = visible === 0 ? '' : 'none';
    }

    function applyGrid(prefs) {
        if (!grid || !prefs) return;
        grid.style.setProperty('--dash-cols', String(prefs.columns));
        grid.classList.remove('dash-cols-1', 'dash-cols-2', 'dash-cols-3', 'dash-cols-4');
        grid.classList.add('dash-cols-' + prefs.columns);
        prefs.order.forEach(function (key) {
            var section = grid.querySelector('[data-widget="' + key + '"]');
            if (section) grid.appendChild(section);
        });
        grid.querySelectorAll('[data-widget]').forEach(function (section) {
            var key = section.getAttribute('data-widget');
            section.classList.toggle('is-hidden', prefs.hidden.indexOf(key) !== -1);
            var isFull = prefs.full.indexOf(key) !== -1;
            section.classList.toggle('is-full', isFull);
            var fullBtn = section.querySelector('[data-widget-action="full"]');
            if (fullBtn) {
                fullBtn.setAttribute('aria-pressed', isFull ? 'true' : 'false');
                fullBtn.classList.toggle('btn-primary', isFull);
                fullBtn.classList.toggle('btn-secondary', !isFull);
            }
        });
        updateEmptyMessage();
    }

    function applyPrefs(prefs) {
        applyGrid(prefs);
        syncAllForms(prefs);
    }

    function defaultPrefsFromForm(form) {
        var data = listRows(form);
        if (!data) return null;
        return {
            columns: parseInt((form.querySelector('[name="dashboard_columns"]') || {}).value, 10) || 2,
            order: data.rows.map(function (li) { return li.getAttribute('data-key'); }),
            hidden: data.rows.filter(function (li) {
                var cb = li.querySelector('input[name="dashboard_show[]"]');
                return cb && !cb.checked;
            }).map(function (li) { return li.getAttribute('data-key'); }),
            full: data.rows.filter(function (li) {
                var cb = li.querySelector('input[name="dashboard_full[]"]');
                return cb && cb.checked;
            }).map(function (li) { return li.getAttribute('data-key'); })
        };
    }

    /* ----- Form row reordering (arrows + drag and drop) ----- */
    forms.forEach(function (form) {
        var data = listRows(form);
        if (!data) return;
        var list = data.list;

        list.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-widget-move]');
            if (!btn) return;
            var li = btn.closest('[data-widget-row]');
            if (!li) return;
            if (btn.getAttribute('data-widget-move') === 'up' && li.previousElementSibling) {
                list.insertBefore(li, li.previousElementSibling);
            } else if (btn.getAttribute('data-widget-move') === 'down' && li.nextElementSibling) {
                list.insertBefore(li.nextElementSibling, li);
            }
            syncOrder(form);
        });

        var dragItem = null;
        list.addEventListener('dragstart', function (e) {
            var li = e.target.closest('[data-widget-row]');
            if (!li) return;
            dragItem = li;
            li.classList.add('dragging');
            try { e.dataTransfer.setData('text/plain', li.getAttribute('data-key') || ''); } catch (err) {}
        });
        list.addEventListener('dragover', function (e) {
            if (!dragItem) return;
            e.preventDefault();
            var over = e.target.closest('[data-widget-row]');
            if (!over || over === dragItem) return;
            var rect = over.getBoundingClientRect();
            var after = (e.clientY - rect.top) > rect.height / 2;
            list.insertBefore(dragItem, after ? over.nextElementSibling : over);
        });
        list.addEventListener('dragend', function () {
            if (dragItem) dragItem.classList.remove('dragging');
            dragItem = null;
            syncOrder(form);
        });

        syncOrder(form);
    });

    /* ----- AJAX save for forms (dashboard + profile) ----- */
    forms.forEach(function (form) {
        if (form.getAttribute('data-dashboard-ajax') !== '1') return;
        var endpoint = form.getAttribute('data-dashboard-endpoint') || 'dashboard-layout.php';

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            syncOrder(form);
            var fd = new FormData(form);
            fd.set('action', 'save_dashboard');
            setStatus(form, '', false);
            postForm(fd, endpoint).then(function (res) {
                if (!res || !res.ok || !res.prefs) {
                    throw new Error((res && res.error) || 'Save failed');
                }
                applyPrefs(res.prefs);
                setStatus(form, res.message || '', false);
                toast(res.message || '');
            }).catch(function (err) {
                setStatus(form, err.message || 'Save failed', true);
            });
        });

        var resetForm = document.getElementById(form.id + '_reset');
        if (resetForm) {
            resetForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var fd = new FormData(resetForm);
                fd.set('action', 'reset_dashboard');
                setStatus(form, '', false);
                postForm(fd, endpoint).then(function (res) {
                    if (!res || !res.ok || !res.prefs) {
                        throw new Error((res && res.error) || 'Reset failed');
                    }
                    applyPrefs(res.prefs);
                    setStatus(form, res.message || '', false);
                    toast(res.message || '');
                }).catch(function (err) {
                    setStatus(form, err.message || 'Reset failed', true);
                });
            });
        }
    });

    /* ----- Inline edit mode on the dashboard grid ----- */
    function collectSaveFormData() {
        var form = forms[0] || null;
        var fd = new FormData();
        fd.set('action', 'save_dashboard');
        fd.set('csrf_token', csrfToken(form));
        fd.set('dashboard_columns', String(grid ? parseInt(grid.style.getPropertyValue('--dash-cols'), 10) || currentColumns() : currentColumns()));

        var keys = [];
        var hiddenSet = {};
        var fullSet = {};
        var domKeys = {};

        if (form) {
            var data = listRows(form);
            if (data) {
                data.rows.forEach(function (li) {
                    var key = li.getAttribute('data-key');
                    keys.push(key);
                    var show = li.querySelector('input[name="dashboard_show[]"]');
                    if (show && !show.checked) hiddenSet[key] = true;
                    var full = li.querySelector('input[name="dashboard_full[]"]');
                    if (full && full.checked) fullSet[key] = true;
                });
            }
        }
        if (grid) {
            var order = [];
            grid.querySelectorAll('[data-widget]').forEach(function (section) {
                var key = section.getAttribute('data-widget');
                domKeys[key] = true;
                order.push(key);
                hiddenSet[key] = section.classList.contains('is-hidden');
                fullSet[key] = section.classList.contains('is-full');
            });
            keys = order.concat(keys.filter(function (key) { return !domKeys[key]; }));
        }

        keys.forEach(function (key) {
            if (!hiddenSet[key]) fd.append('dashboard_show[]', key);
            if (fullSet[key]) fd.append('dashboard_full[]', key);
        });
        fd.set('dashboard_order', keys.join(','));
        return fd;
    }

    function saveGridPrefs() {
        var endpoint = 'dashboard-layout.php';
        postForm(collectSaveFormData(), endpoint).then(function (res) {
            if (!res || !res.ok || !res.prefs) {
                throw new Error((res && res.error) || 'Save failed');
            }
            syncAllForms(res.prefs);
            updateEmptyMessage();
            toast(res.message || '');
        }).catch(function (err) {
            toast(err.message || 'Save failed');
        });
    }

    /* ----- Toggle the customize panel from the header button ----- */
    var customizePanel = document.getElementById('dash-customize');
    var customizeBtn = document.getElementById('dash-open-customize');
    if (customizePanel && customizeBtn) {
        customizeBtn.addEventListener('click', function () {
            var willOpen = customizePanel.hidden || !customizePanel.open;
            customizePanel.hidden = !willOpen;
            customizePanel.open = willOpen;
            customizeBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            if (willOpen) {
                customizePanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
        customizePanel.addEventListener('toggle', function () {
            customizeBtn.setAttribute('aria-expanded', customizePanel.open && !customizePanel.hidden ? 'true' : 'false');
        });
    }

    if (grid) {
        var editBtn = document.getElementById('dash-edit-toggle');
        if (editBtn) {
            editBtn.addEventListener('click', function () {
                var on = document.body.classList.toggle('dash-edit-mode');
                editBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
                editBtn.classList.toggle('btn-primary', on);
                editBtn.classList.toggle('btn-secondary', !on);
                editBtn.textContent = on
                    ? (editBtn.getAttribute('data-label-done') || 'Done')
                    : (editBtn.getAttribute('data-label-edit') || 'Edit dashboard');
                updateEmptyMessage();
            });
        }

        grid.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-widget-action]');
            if (!btn) return;
            var section = btn.closest('[data-widget]');
            if (!section) return;
            var action = btn.getAttribute('data-widget-action');
            if (action === 'up' && section.previousElementSibling) {
                grid.insertBefore(section, section.previousElementSibling);
            } else if (action === 'down' && section.nextElementSibling) {
                grid.insertBefore(section.nextElementSibling, section);
            } else if (action === 'full') {
                var isFull = section.classList.toggle('is-full');
                btn.setAttribute('aria-pressed', isFull ? 'true' : 'false');
                btn.classList.toggle('btn-primary', isFull);
                btn.classList.toggle('btn-secondary', !isFull);
            } else if (action === 'hide') {
                section.classList.toggle('is-hidden');
            } else {
                return;
            }
            updateEmptyMessage();
            saveGridPrefs();
        });
    }

    updateEmptyMessage();
})();
