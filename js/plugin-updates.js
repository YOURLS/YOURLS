(function () {
    var config = window.yourlsPluginUpdatesUi || {};
    var currentShow = config.show || 'all';
    var emptyBox = document.getElementById('plugin_updates_empty');
    var coreFilters = document.getElementById('plugin_status_filters');

    function listState() {
        return window.yourlsPluginList || null;
    }

    function goShow(show) {
        var state = listState();
        if (!state || !state.base) {
            return false;
        }
        var url = new URL(state.base, window.location.origin);
        if (state.search) {
            url.searchParams.set('search', state.search);
        }
        if (state.perpage) {
            url.searchParams.set('perpage', String(state.perpage));
        }
        if (show && show !== 'all') {
            url.searchParams.set('show', show);
        }
        url.searchParams.set('paged', '1');
        window.location.href = url.toString();
        return true;
    }

    function applyClientFilter(show) {
        if (listState()) {
            return;
        }
        var search = document.querySelector('.sk-plugins input[type="search"]');
        var words = search ? search.value.toLowerCase().split(/\s+/) : [''];
        var rows = document.querySelectorAll('#main_table tr.plugin');
        var visible = 0;
        for (var r = 0; r < rows.length; r++) {
            var text = rows[r].textContent.toLowerCase();
            var searchHide = false;
            for (var w = 0; w < words.length; w++) {
                if (words[w] && text.indexOf(words[w]) === -1) {
                    searchHide = true;
                }
            }
            var statusHide = false;
            if (show === 'active' && !rows[r].classList.contains('active')) {
                statusHide = true;
            }
            if (show === 'inactive' && !rows[r].classList.contains('inactive')) {
                statusHide = true;
            }
            if (show === 'updates' && !rows[r].classList.contains('update-available')) {
                statusHide = true;
            }
            rows[r].hidden = searchHide || statusHide;
            if (!rows[r].hidden) {
                visible++;
            }
        }
        if (emptyBox) {
            if (show === 'updates' && visible === 0) {
                emptyBox.hidden = false;
            } else if (show !== 'updates') {
                emptyBox.hidden = true;
            }
        }
    }

    function bindShowInputs(root) {
        var inputs = root.querySelectorAll('input[name="plugin-show"], input[name="sk-show"]');
        for (var i = 0; i < inputs.length; i++) {
            (function (input) {
                if (input.getAttribute('data-yourls-bound') === '1') {
                    return;
                }
                input.setAttribute('data-yourls-bound', '1');
                input.addEventListener('change', function () {
                    if (!input.checked) {
                        return;
                    }
                    var show = input.value || 'all';
                    var caption = (input.parentNode && input.parentNode.textContent) || '';
                    if (input.getAttribute('data-yourls-updates') === '1' || /update/i.test(caption)) {
                        show = 'updates';
                    } else if (/inactive/i.test(caption)) {
                        show = 'inactive';
                    } else if (/active/i.test(caption) && !/inactive/i.test(caption)) {
                        show = 'active';
                    }
                    if (!goShow(show)) {
                        currentShow = show;
                        applyClientFilter(show);
                    }
                });
            })(inputs[i]);
        }
    }

    function enhanceThemeFilters() {
        var fieldset = document.querySelector('.sk-plugins fieldset');
        if (fieldset) {
            if (coreFilters) {
                coreFilters.style.display = 'none';
            }
            if (!fieldset.querySelector('[data-yourls-updates]')) {
                var label = document.createElement('label');
                var radio = document.createElement('input');
                radio.type = 'radio';
                radio.name = 'sk-show';
                radio.value = 'updates';
                radio.setAttribute('data-yourls-updates', '1');
                radio.checked = currentShow === 'updates';
                var text = document.createElement('span');
                var state = listState();
                var count = state && typeof state.updates === 'number'
                    ? state.updates
                    : document.querySelectorAll('#main_table tr.plugin.update-available').length;
                text.textContent = (config.updatesLabel || 'Updates') + ' (' + count + ')';
                label.appendChild(radio);
                label.appendChild(text);
                var inactive = null;
                var labels = fieldset.querySelectorAll('label');
                for (var i = 0; i < labels.length; i++) {
                    if (/inactive/i.test(labels[i].textContent || '')) {
                        inactive = labels[i];
                    }
                }
                if (inactive && inactive.nextSibling) {
                    fieldset.insertBefore(label, inactive.nextSibling);
                } else if (inactive) {
                    fieldset.appendChild(label);
                } else {
                    fieldset.appendChild(label);
                }
            }
            var radios = fieldset.querySelectorAll('input[name="sk-show"]');
            for (var r = 0; r < radios.length; r++) {
                var caption = radios[r].parentNode ? radios[r].parentNode.textContent : '';
                radios[r].checked = (currentShow === 'updates' && (radios[r].getAttribute('data-yourls-updates') === '1' || /update/i.test(caption)))
                    || (currentShow === 'inactive' && /inactive/i.test(caption))
                    || (currentShow === 'active' && /active/i.test(caption) && !/inactive/i.test(caption))
                    || (currentShow === 'all' && !/active|inactive|update/i.test(caption));
            }
            bindShowInputs(fieldset);
            var search = document.querySelector('.sk-plugins input[type="search"]');
            if (search && search.getAttribute('data-yourls-updates') !== '1') {
                search.setAttribute('data-yourls-updates', '1');
                search.addEventListener('input', function () {
                    window.setTimeout(function () {
                        applyClientFilter(currentShow);
                    }, 0);
                });
            }
        } else if (coreFilters) {
            bindShowInputs(coreFilters);
        }
    }

    document.addEventListener('DOMContentLoaded', enhanceThemeFilters);
    window.addEventListener('load', enhanceThemeFilters);
    if (window.MutationObserver) {
        var observer = new MutationObserver(function () {
            enhanceThemeFilters();
        });
        observer.observe(document.documentElement, { childList: true, subtree: true });
    }
    enhanceThemeFilters();
    applyClientFilter(currentShow);

    var form = document.getElementById('plugin_goto_page');
    if (form) {
        form.addEventListener('submit', function (event) {
            var input = document.getElementById('plugin_goto_paged');
            var max = input ? parseInt(input.getAttribute('max'), 10) : 1;
            var value = input ? parseInt(input.value, 10) : NaN;
            if (!input || isNaN(value) || value < 1 || value > max) {
                event.preventDefault();
                if (input) {
                    input.focus();
                }
                window.alert(config.invalidPage || 'Enter a valid page number.');
            }
        });
    }
})();
