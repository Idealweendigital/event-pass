const editor = document.querySelector('#invitation-editor');
const designForm = document.querySelector('#invitation-design-form');
const statusElement = document.querySelector('#invitation-generation-status');
const generationForm = document.querySelector('#invitation-generation-form');
const cancelForm = document.querySelector('#invitation-generation-cancel');

generationForm?.addEventListener('submit', (event) => {
    if (Number(generationForm.dataset.otherActiveRuns) > 0
        && !window.confirm('Generation queues are already running for other events. This request may take longer. Continue?')) {
        event.preventDefault();
    }
});

cancelForm?.addEventListener('submit', (event) => {
    if (!window.confirm('Stopping generation will permanently delete all invitation images generated so far and the ZIP file for this run. This action cannot be undone. Are you sure?')) {
        event.preventDefault();
    }
});

if (designForm && editor) {
    const configuration = structuredClone(window.invitationConfiguration || {});
    const defaultTextSettings = {
        first_name: { x: 0.5, y: 0.45, font_size: 36, font_family: 'Vazirmatn', color: '#000000', opacity: 1 },
        last_name: { x: 0.5, y: 0.55, font_size: 36, font_family: 'Vazirmatn', color: '#000000', opacity: 1 },
        full_name: {
            enabled: false,
            gender_enabled: false,
            prefix: '',
            suffix: '',
            male_prefix: '',
            male_suffix: '',
            female_prefix: '',
            female_suffix: '',
            x: 0.5,
            y: 0.45,
            font_size: 36,
            font_family: 'Vazirmatn',
            color: '#000000',
            opacity: 1,
        },
    };
    const image = editor.querySelector('img');
    const templateInput = designForm.querySelector('#template');
    const previewError = document.querySelector('#invitation-preview-error');
    const elements = Object.fromEntries([...editor.querySelectorAll('[data-element]')].map((element) => [element.dataset.element, element]));
    let previewUrl = null;

    Object.entries(defaultTextSettings).forEach(([name, defaults]) => {
        configuration[name] = { ...defaults, ...(configuration[name] || {}) };
        Object.entries(defaults).forEach(([setting, value]) => {
            configuration[name][setting] ??= value;
        });
    });

    const getValue = (path) => path.split('.').reduce((value, key) => value?.[key], configuration);
    const setValue = (path, value) => {
        const keys = path.split('.');
        let target = configuration;
        keys.slice(0, -1).forEach((key) => { target = target[key]; });
        target[keys.at(-1)] = value;
    };

    const clamp = (value) => Math.min(1, Math.max(0, value));
    const isEnabled = (value) => value === true || value === 1 || value === '1';
    const syncInputs = () => {
        designForm.querySelectorAll('[data-setting]').forEach((input) => {
            const value = getValue(input.dataset.setting);
            if (input.type === 'checkbox') {
                input.checked = isEnabled(value);
            } else {
                input.value = value ?? '';
            }
        });
        designForm.querySelectorAll('[data-hidden-setting]').forEach((input) => {
            const value = getValue(input.dataset.hiddenSetting);
            input.value = typeof value === 'boolean' ? Number(value) : (value ?? '');
        });
    };

    const render = () => {
        const bounds = image.getBoundingClientRect();
        const originalWidth = Number(editor.dataset.width) || image.naturalWidth;
        const originalHeight = Number(editor.dataset.height) || image.naturalHeight;
        const scale = originalWidth > 0 ? bounds.width / originalWidth : 1;
        const combinedNameEnabled = isEnabled(configuration.full_name.enabled);
        const genderTextEnabled = isEnabled(configuration.full_name.gender_enabled);
        const combinedNamePrefix = genderTextEnabled
            ? configuration.full_name.male_prefix
            : configuration.full_name.prefix;
        const combinedNameSuffix = genderTextEnabled
            ? configuration.full_name.male_suffix
            : configuration.full_name.suffix;
        elements.full_name.textContent = [combinedNamePrefix, 'نام کامل', combinedNameSuffix]
            .filter((part) => part != null && part !== '')
            .join(' ');
        elements.full_name.classList.toggle('d-none', !combinedNameEnabled);
        elements.first_name.classList.toggle('d-none', combinedNameEnabled);
        elements.last_name.classList.toggle('d-none', combinedNameEnabled);
        designForm.querySelectorAll('[data-separate-name-settings]').forEach((element) => {
            element.classList.toggle('d-none', combinedNameEnabled);
        });
        designForm.querySelector('[data-combined-name-settings]').classList.toggle('d-none', !combinedNameEnabled);
        designForm.querySelector('[data-gender-name-settings]').classList.toggle('d-none', !genderTextEnabled);
        designForm.querySelector('[data-shared-name-settings]').classList.toggle('d-none', genderTextEnabled);

        Object.entries(elements).forEach(([name, element]) => {
            const settings = configuration[name];
            element.style.left = `${settings.x * 100}%`;
            element.style.top = `${settings.y * 100}%`;
            if (name === 'qr') {
                const qrSize = Math.min(settings.width * originalWidth, settings.height * originalHeight) * scale;
                element.style.width = `${qrSize}px`;
                element.style.height = `${qrSize}px`;
            } else {
                element.style.fontSize = `${settings.font_size * scale}px`;
                element.style.fontFamily = settings.font_family;
                element.style.color = settings.color;
                element.style.opacity = settings.opacity;
            }
        });
        syncInputs();
    };

    const showPreviewError = () => {
        editor.classList.add('d-none');
        previewError?.classList.remove('d-none');
    };

    image.addEventListener('load', () => {
        editor.dataset.width = image.naturalWidth;
        editor.dataset.height = image.naturalHeight;
        editor.classList.remove('d-none');
        previewError?.classList.add('d-none');
        render();
    });
    image.addEventListener('error', showPreviewError);

    templateInput.addEventListener('change', () => {
        const file = templateInput.files[0];
        if (!file) {
            return;
        }

        const nextPreviewUrl = URL.createObjectURL(file);
        image.src = nextPreviewUrl;
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }
        previewUrl = nextPreviewUrl;
    });

    Object.keys(elements).forEach((name) => {
        let pointerOffset = null;
        elements[name].addEventListener('pointerdown', (event) => {
            event.preventDefault();
            const bounds = image.getBoundingClientRect();
            const settings = configuration[name];
            pointerOffset = {
                x: event.clientX - (bounds.left + settings.x * bounds.width),
                y: event.clientY - (bounds.top + settings.y * bounds.height),
            };
            elements[name].setPointerCapture(event.pointerId);
        });
        elements[name].addEventListener('pointermove', (event) => {
            if (!pointerOffset) {
                return;
            }

            const bounds = image.getBoundingClientRect();
            if (bounds.width === 0 || bounds.height === 0) {
                return;
            }

            setValue(`${name}.x`, clamp((event.clientX - pointerOffset.x - bounds.left) / bounds.width));
            setValue(`${name}.y`, clamp((event.clientY - pointerOffset.y - bounds.top) / bounds.height));
            render();
        });
        elements[name].addEventListener('pointerup', () => { pointerOffset = null; });
        elements[name].addEventListener('pointercancel', () => { pointerOffset = null; });
    });

    designForm.querySelectorAll('[data-setting]').forEach((input) => {
        input.addEventListener('input', () => {
        const value = input.type === 'checkbox'
            ? input.checked
            : (input.type === 'color' || input.type === 'text' ? input.value : Number(input.value));
        setValue(input.dataset.setting, value);

            if (input.dataset.setting === 'qr.width') {
                setValue('qr.height', value);
            }

            render();
        });
    });

    designForm.addEventListener('submit', render);
    window.addEventListener('resize', render);
    if (image.complete && image.naturalWidth > 0) {
        render();
    } else if (image.getAttribute('src')) {
        image.addEventListener('error', showPreviewError, { once: true });
    }
}

if (statusElement) {
    const statusUrl = statusElement.dataset.statusUrl;
    const escapeHtml = (value) => String(value ?? '').replace(/[&<>'"]/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;' }[character]));

    const updateStatus = async () => {
        const response = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
        if (!response.ok) {
            throw new Error('Invitation status request failed.');
        }

        const status = await response.json();
        const statusLabels = {
            pending: 'در صف',
            running: 'در حال تولید',
            finalizing: 'در حال ساخت ZIP',
            completed: 'تکمیل شد',
            failed: 'ناموفق',
            cancelled: 'لغو شد',
        };
        const isActive = ['pending', 'running', 'finalizing'].includes(status.status);
        if (cancelForm) {
            cancelForm.hidden = !isActive;
        }
        statusElement.innerHTML = `${status.status === 'cancelled' ? '<div class="alert alert-warning">تولید این اجرا لغو شده است و دیگر ادامه نخواهد یافت.</div>' : ''}<div class="progress mb-2" role="progressbar" aria-valuenow="${status.progress}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:${status.progress}%">${status.progress}%</div></div><div>${escapeHtml(status.completed)} از ${escapeHtml(status.total)} کارت تولید شده · وضعیت: ${escapeHtml(statusLabels[status.status] || status.status)}</div>${status.failed ? `<div class="text-danger mt-2">${escapeHtml(status.failed)} کارت ناموفق</div>` : ''}${status.error ? `<div class="text-danger mt-2">${escapeHtml(status.error)}</div>` : ''}${status.download_url ? `<a class="btn btn-success btn-sm mt-2" href="${escapeHtml(status.download_url)}">دانلود ZIP</a>` : ''}`;
        return isActive;
    };

    const pollStatus = async () => {
        try {
            if (await updateStatus()) {
                window.setTimeout(pollStatus, 3000);
            }
        } catch {
            statusElement.textContent = 'دریافت وضعیت تولید ناموفق بود؛ تلاش دوباره انجام می‌شود…';
            window.setTimeout(() => pollStatus().catch(() => {
                statusElement.textContent = 'وضعیت تولید در دسترس نیست؛ صفحه را دوباره بارگذاری کنید.';
            }), 3000);
        }
    };

    pollStatus();
}
