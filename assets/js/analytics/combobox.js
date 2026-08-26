(function () {
    'use strict';

    const states = [];
    let activeState = null;

    function selectedOption(state) {
        return state.select.options[state.select.selectedIndex] || null;
    }

    function positionMenu(state) {
        const rect = state.trigger.getBoundingClientRect();
        const gap = 6;
        const viewportGap = 8;
        const width = Math.min(rect.width, window.innerWidth - (viewportGap * 2));
        state.menu.style.width = width + 'px';
        state.menu.style.left = Math.max(viewportGap, Math.min(rect.left, window.innerWidth - width - viewportGap)) + 'px';
        state.menu.style.top = (rect.bottom + gap) + 'px';
        const menuRect = state.menu.getBoundingClientRect();
        if (menuRect.bottom > window.innerHeight - viewportGap && rect.top > menuRect.height + gap) {
            state.menu.style.top = Math.max(viewportGap, rect.top - menuRect.height - gap) + 'px';
        }
    }

    function visibleOptions(state) {
        return Array.from(state.options.querySelectorAll('.analytics-combobox-option:not([disabled])'));
    }

    function focusOption(state, index) {
        const options = visibleOptions(state);
        if (!options.length) return;
        state.focusedIndex = Math.max(0, Math.min(index, options.length - 1));
        options.forEach(function (option, optionIndex) {
            option.classList.toggle('is-focused', optionIndex === state.focusedIndex);
        });
        options[state.focusedIndex].scrollIntoView({ block: 'nearest' });
    }

    function render(state) {
        const query = state.search ? state.search.value.trim().toLowerCase() : '';
        const source = Array.from(state.select.options).filter(function (option) {
            return option.value !== '' || option.text.trim() !== '';
        }).filter(function (option) {
            return !query || option.text.toLowerCase().includes(query);
        });
        state.options.replaceChildren();
        if (!source.length) {
            const empty = document.createElement('div');
            empty.className = 'analytics-combobox-empty text-secondary';
            empty.textContent = 'No results';
            state.options.appendChild(empty);
            return;
        }
        source.forEach(function (option) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'analytics-combobox-option';
            button.setAttribute('role', 'option');
            button.dataset.value = option.value;
            button.textContent = option.text;
            button.disabled = option.disabled;
            const isSelected = state.select.value === option.value;
            button.classList.toggle('is-selected', isSelected);
            button.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            button.addEventListener('click', function () { choose(state, option.value); });
            state.options.appendChild(button);
        });
        const options = visibleOptions(state);
        const selectedIndex = options.findIndex(function (option) { return option.dataset.value === state.select.value; });
        focusOption(state, selectedIndex >= 0 ? selectedIndex : 0);
    }

    function sync(state) {
        const option = selectedOption(state);
        state.label.textContent = option ? option.text : 'Select option';
        state.trigger.disabled = state.select.disabled;
        state.trigger.setAttribute('aria-disabled', state.select.disabled ? 'true' : 'false');
    }

    function choose(state, value) {
        state.select.value = value;
        sync(state);
        close(state, true);
        state.select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function open(state) {
        states.forEach(function (item) { if (item !== state) close(item, false); });
        activeState = state;
        state.wrapper.classList.add('is-open');
        state.trigger.setAttribute('aria-expanded', 'true');
        state.menu.hidden = false;
        if (state.menu.parentNode !== document.body) document.body.appendChild(state.menu);
        if (state.search) state.search.value = '';
        render(state);
        positionMenu(state);
        if (state.search) state.search.focus();
    }

    function close(state, returnFocus) {
        if (!state || state.menu.hidden) return;
        state.wrapper.classList.remove('is-open');
        state.trigger.setAttribute('aria-expanded', 'false');
        state.menu.hidden = true;
        if (activeState === state) activeState = null;
        if (returnFocus) state.trigger.focus();
    }

    function register(select, index) {
        const wrapper = document.createElement('div');
        wrapper.className = 'analytics-combobox';
        select.parentNode.insertBefore(wrapper, select);
        wrapper.appendChild(select);
        select.classList.add('analytics-combobox-native');

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'analytics-combobox-trigger';
        trigger.setAttribute('role', 'combobox');
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        const label = document.createElement('span');
        const caret = document.createElement('span');
        caret.className = 'analytics-combobox-caret';
        trigger.append(label, caret);
        wrapper.insertBefore(trigger, select);

        const menu = document.createElement('div');
        menu.className = 'analytics-combobox-menu';
        menu.hidden = true;
        const listId = 'analytics-combobox-' + index;
        const useSearch = select.options.length > 6;
        let search = null;
        if (useSearch) {
            search = document.createElement('input');
            search.type = 'search';
            search.className = 'analytics-combobox-search';
            search.placeholder = 'Search options';
            search.autocomplete = 'off';
            menu.appendChild(search);
        }
        const options = document.createElement('div');
        options.className = 'analytics-combobox-options';
        options.id = listId;
        options.setAttribute('role', 'listbox');
        menu.appendChild(options);
        trigger.setAttribute('aria-controls', listId);

        const state = { select, wrapper, trigger, label, menu, search, options, focusedIndex: 0 };
        states.push(state);
        sync(state);
        trigger.addEventListener('click', function () { menu.hidden ? open(state) : close(state, true); });
        select.addEventListener('change', function () { sync(state); });
        if (search) search.addEventListener('input', function () { render(state); });
        new MutationObserver(function () {
            sync(state);
            if (!state.menu.hidden) render(state);
        }).observe(select, { attributes: true, childList: true, subtree: true });
        menu.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                focusOption(state, state.focusedIndex + (event.key === 'ArrowDown' ? 1 : -1));
            } else if (event.key === 'Enter') {
                const optionsList = visibleOptions(state);
                if (optionsList[state.focusedIndex]) {
                    event.preventDefault();
                    choose(state, optionsList[state.focusedIndex].dataset.value);
                }
            } else if (event.key === 'Escape') {
                event.preventDefault();
                close(state, true);
            }
        });
        trigger.addEventListener('keydown', function (event) {
            if (['Enter', ' ', 'ArrowDown', 'ArrowUp'].includes(event.key)) {
                event.preventDefault();
                open(state);
            }
        });
    }

    function init() {
        document.addEventListener('click', function (event) {
            if (activeState && !activeState.wrapper.contains(event.target) && !activeState.menu.contains(event.target)) close(activeState, false);
        });
        window.addEventListener('resize', function () { if (activeState) positionMenu(activeState); });
        window.addEventListener('scroll', function () { if (activeState) positionMenu(activeState); }, true);
        document.querySelectorAll('select:not([multiple]):not([size]):not([hidden]):not([data-native-select])').forEach(register);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
