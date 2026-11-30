(() => {
    const field = document.querySelector('[data-job-skills]');
    if (!field) {
        return;
    }

    const select = field.querySelector('select');
    const picker = field.querySelector('[data-skill-picker]');
    const search = field.querySelector('#job-skills-search');
    const selected = field.querySelector('[data-skill-selected]');
    const options = field.querySelector('[data-skill-options]');
    const count = field.querySelector('[data-skill-count]');
    const empty = field.querySelector('[data-skill-empty]');
    if (!select || !picker || !search || !selected || !options || !count || !empty) {
        return;
    }

    function searchable(text) {
        return text.toLocaleLowerCase('vi').normalize('NFD').replace(/\p{M}/gu, '').replace(/đ/g, 'd');
    }

    const skills = new Map(Array.from(select.options, option => [
        option.value, {option, searchText: searchable(option.text)},
    ]));

    function renderSelected() {
        const fragment = document.createDocumentFragment();
        for (const option of select.selectedOptions) {
            const item = document.createElement('li');
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm job-skill-chip';
            remove.dataset.removeSkill = option.value;
            remove.setAttribute('aria-label', 'Bỏ chọn ' + option.text);
            const icon = document.createElement('i');
            icon.className = 'bi bi-x';
            icon.setAttribute('aria-hidden', 'true');
            remove.append(option.text, icon);
            item.append(remove);
            fragment.append(item);
        }
        selected.replaceChildren(fragment);
        count.textContent = select.selectedOptions.length + ' kỹ năng đã chọn';
    }

    function renderOptions() {
        const query = searchable(search.value.trim());
        const fragment = document.createDocumentFragment();
        for (const {option, searchText} of skills.values()) {
            if (!searchText.includes(query)) {
                continue;
            }
            const label = document.createElement('label');
            label.className = 'job-skill-option';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.className = 'form-check-input';
            checkbox.value = option.value;
            checkbox.checked = option.selected;
            const name = document.createElement('span');
            name.textContent = option.text;
            label.append(checkbox, name);
            fragment.append(label);
        }
        empty.hidden = fragment.childElementCount !== 0;
        options.replaceChildren(fragment);
    }

    // Select gốc tiếp tục gửi skills[] và được dùng để kiểm tra form, xem trước tin.
    function changeSkill(id, checked) {
        const skill = skills.get(id);
        if (!skill || select.matches(':disabled')) {
            return;
        }
        skill.option.selected = checked;
        select.dispatchEvent(new Event('change', {bubbles: true}));
        renderSelected();
    }

    search.addEventListener('input', renderOptions);
    search.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
        }
    });
    options.addEventListener('change', event => {
        changeSkill(event.target.value, event.target.checked);
    });
    selected.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-skill]');
        if (!button) {
            return;
        }
        changeSkill(button.dataset.removeSkill, false);
        renderOptions();
        search.focus();
    });
    select.addEventListener('focus', () => search.focus());
    new MutationObserver(() => {
        if (select.getAttribute('aria-invalid') === 'true') {
            search.setAttribute('aria-invalid', 'true');
        } else {
            search.removeAttribute('aria-invalid');
        }
    }).observe(select, {attributes: true, attributeFilter: ['aria-invalid']});
    if (select.getAttribute('aria-invalid') === 'true') {
        search.setAttribute('aria-invalid', 'true');
    }

    renderSelected();
    renderOptions();
    select.classList.add('visually-hidden');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    field.querySelector('label').htmlFor = search.id;
    picker.hidden = false;
})();
