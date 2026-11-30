export function initApplicationWizard() {
    const form = document.querySelector('[data-application-wizard]');
    if (!form) {
        return;
    }

    const totalSteps = Number(form.dataset.totalSteps || '3');
    const hasQuestions = form.dataset.hasQuestions === '1';
    let currentStep = Math.min(Math.max(Number(form.dataset.initialStep || '1'), 1), totalSteps);

    const stepPanels = Array.from(form.querySelectorAll('[data-wizard-step]'));
    const indicators = Array.from(document.querySelectorAll('[data-wizard-indicator]'));
    const summaryContainer = form.querySelector('[data-wizard-summary]');

    const formatBytes = (bytes) => {
        if (!bytes) {
            return '';
        }
        if (bytes < 1024) {
            return `${bytes} B`;
        }
        if (bytes < 1024 * 1024) {
            return `${(bytes / 1024).toFixed(1)} KB`;
        }
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    };

    const showStep = (stepNumber, { scroll = false } = {}) => {
        currentStep = Math.min(Math.max(stepNumber, 1), totalSteps);

        stepPanels.forEach((panel) => {
            const panelStep = Number(panel.dataset.wizardStep);
            const active = panelStep === currentStep;
            panel.classList.toggle('hidden', !active);
        });

        indicators.forEach((indicator) => {
            const indStep = Number(indicator.dataset.wizardIndicator);
            indicator.classList.toggle('is-active', indStep === currentStep);
            indicator.classList.toggle('is-complete', indStep < currentStep);
            if (indStep === currentStep) {
                indicator.setAttribute('aria-current', 'step');
            } else {
                indicator.removeAttribute('aria-current');
            }
        });

        if (currentStep === totalSteps) {
            renderSummary();
        }

        if (scroll) {
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    };

    const validatePanel = (panel) => {
        const controls = Array.from(panel.querySelectorAll('input, select, textarea'));
        for (const control of controls) {
            if (control.disabled) {
                continue;
            }
            if (!control.checkValidity()) {
                control.reportValidity();
                control.focus();
                return false;
            }
        }

        const requiredCheckboxGroups = Array.from(panel.querySelectorAll('[data-required-checkbox-group]'));
        for (const group of requiredCheckboxGroups) {
            const boxes = Array.from(group.querySelectorAll('input[type="checkbox"]'));
            const anyChecked = boxes.some((box) => box.checked);
            if (!anyChecked && boxes.length > 0) {
                boxes[0].setCustomValidity('Pilih minimal satu jawaban.');
                boxes[0].reportValidity();
                boxes[0].setCustomValidity('');
                boxes[0].focus();
                return false;
            }
        }

        return true;
    };

    const createSummaryCard = (title, targetStep, rows) => {
        const card = document.createElement('div');
        card.className = 'rounded-2xl border border-hairline bg-fog p-5';

        const header = document.createElement('div');
        header.className = 'mb-3 flex items-center justify-between gap-2 border-b border-hairline pb-2.5';

        const heading = document.createElement('h4');
        heading.className = 'text-sm font-medium text-ink';
        heading.textContent = title;

        const editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'text-xs font-medium text-body underline-offset-4 hover:text-ink hover:underline';
        editBtn.textContent = 'Ubah';
        editBtn.addEventListener('click', () => showStep(targetStep, { scroll: true }));

        header.append(heading, editBtn);
        card.append(header);

        const list = document.createElement('dl');
        list.className = 'grid gap-2.5 text-sm sm:grid-cols-2';

        rows.forEach(([label, value, fullWidth = false]) => {
            const item = document.createElement('div');
            if (fullWidth) {
                item.className = 'sm:col-span-2';
            }

            const dt = document.createElement('dt');
            dt.className = 'text-xs text-muted';
            dt.textContent = label;

            const dd = document.createElement('dd');
            dd.className = 'mt-0.5 break-words text-ink';
            dd.textContent = value || '—';

            item.append(dt, dd);
            list.append(item);
        });

        card.append(list);
        return card;
    };

    const getFieldValue = (name) => {
        const el = form.elements.namedItem(name);
        if (!el) {
            return '';
        }
        return typeof el.value === 'string' ? el.value.trim() : '';
    };

    const renderSummary = () => {
        if (!summaryContainer) {
            return;
        }

        summaryContainer.replaceChildren();

        const personalRows = [
            ['Nama lengkap', getFieldValue('full_name')],
            ['Email', getFieldValue('email')],
            ['Nomor telepon', getFieldValue('phone')],
        ];
        if (getFieldValue('current_location')) {
            personalRows.push(['Domisili', getFieldValue('current_location')]);
        }
        if (getFieldValue('headline')) {
            personalRows.push(['Peran / Headline', getFieldValue('headline'), true]);
        }
        summaryContainer.append(createSummaryCard('Informasi Pribadi', 1, personalRows));

        const resumeInput = form.querySelector('input[name="resume"]');
        const resumeFile = resumeInput?.files?.[0];
        const expCount = form.querySelectorAll('[data-repeater="work_experiences"] [data-repeater-item]').length;
        const eduCount = form.querySelectorAll('[data-repeater="educations"] [data-repeater-item]').length;
        const supportingDocs = Array.from(form.querySelectorAll('[data-repeater="additional_documents"] [data-repeater-item]'))
            .map((item) => {
                const select = item.querySelector('select');
                const typeLabel = select?.options?.[select.selectedIndex]?.text || 'Dokumen';
                const customLabel = item.querySelector('input[type="text"]')?.value?.trim() || '';
                const file = item.querySelector('input[type="file"]')?.files?.[0];
                if (!file) {
                    return null;
                }
                const title = customLabel || file.name;
                return `${typeLabel}: ${title} (${formatBytes(file.size)})`;
            })
            .filter(Boolean);

        const experienceRows = [
            ['CV / Resume', resumeFile ? `${resumeFile.name} (${formatBytes(resumeFile.size)})` : 'Belum dipilih'],
            ['Dokumen pendukung', supportingDocs.length > 0 ? supportingDocs.join(' · ') : 'Tidak ditambahkan'],
            ['Pengalaman kerja', expCount > 0 ? `${expCount} entri` : 'Tidak ditambahkan'],
            ['Pendidikan', eduCount > 0 ? `${eduCount} entri` : 'Tidak ditambahkan'],
        ];
        if (getFieldValue('linkedin_url')) {
            experienceRows.push(['LinkedIn', getFieldValue('linkedin_url')]);
        }
        if (getFieldValue('portfolio_url')) {
            experienceRows.push(['Portofolio', getFieldValue('portfolio_url')]);
        }
        if (getFieldValue('cover_letter')) {
            const cover = getFieldValue('cover_letter');
            experienceRows.push(['Cover letter', cover.length > 140 ? `${cover.slice(0, 140)}…` : cover, true]);
        }
        summaryContainer.append(createSummaryCard('Pengalaman & Dokumen', 2, experienceRows));

        if (hasQuestions) {
            const questionBlocks = Array.from(form.querySelectorAll('[data-custom-question]'));
            const questionRows = questionBlocks.map((block) => {
                const id = block.dataset.questionId;
                const label = block.dataset.questionLabel || 'Pertanyaan';
                const type = block.dataset.questionType || 'text';
                let value = '';

                if (type === 'checkbox') {
                    const checked = Array.from(block.querySelectorAll('input[type="checkbox"]:checked'))
                        .map((el) => el.value);
                    value = checked.join(', ');
                } else if (type === 'radio' || type === 'yes_no') {
                    const checked = block.querySelector('input[type="radio"]:checked');
                    if (checked) {
                        value = type === 'yes_no'
                            ? (checked.value === 'yes' ? 'Ya' : 'Tidak')
                            : checked.value;
                    }
                } else if (type === 'file') {
                    const file = block.querySelector('input[type="file"]')?.files?.[0];
                    value = file ? `${file.name} (${formatBytes(file.size)})` : '';
                } else {
                    const input = block.querySelector(`#question-${id}`);
                    value = input?.value?.trim() || '';
                }

                return [label, value, true];
            });

            if (questionRows.length > 0) {
                summaryContainer.append(createSummaryCard('Pertanyaan Lamaran', 3, questionRows));
            }
        }
    };

    // Step navigation buttons
    form.querySelectorAll('[data-wizard-next]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const activePanel = form.querySelector(`[data-wizard-step="${currentStep}"]`);
            if (activePanel && !validatePanel(activePanel)) {
                return;
            }
            showStep(currentStep + 1, { scroll: true });
        });
    });

    form.querySelectorAll('[data-wizard-prev]').forEach((btn) => {
        btn.addEventListener('click', () => {
            showStep(currentStep - 1, { scroll: true });
        });
    });

    // Clickable step indicators for completed steps
    indicators.forEach((indicator) => {
        indicator.addEventListener('click', () => {
            const target = Number(indicator.dataset.wizardIndicator);
            if (target < currentStep) {
                showStep(target, { scroll: true });
            }
        });
    });

    // File upload filename previews
    form.querySelectorAll('[data-file-input]').forEach((input) => {
        const key = input.dataset.fileInput;
        const preview = form.querySelector(`[data-file-preview="${key}"]`);
        if (!preview) {
            return;
        }
        input.addEventListener('change', () => {
            const file = input.files?.[0];
            if (file) {
                preview.textContent = `Berkas dipilih: ${file.name} (${formatBytes(file.size)})`;
                preview.classList.remove('hidden');
            } else {
                preview.textContent = '';
                preview.classList.add('hidden');
            }
        });
    });

    // Dynamic Work Experience, Education & Supporting Documents repeaters
    form.querySelectorAll('[data-repeater]').forEach((repeater) => {
        const name = repeater.dataset.repeater;
        const maxItems = Number(repeater.dataset.repeaterMax || '10');
        const list = repeater.querySelector('[data-repeater-list]');
        const template = repeater.querySelector('[data-repeater-template]');
        const addBtn = repeater.querySelector('[data-repeater-add]');

        if (!list || !template || !addBtn) {
            return;
        }

        const reindex = () => {
            const items = Array.from(list.querySelectorAll('[data-repeater-item]'));
            items.forEach((item, index) => {
                const numberEl = item.querySelector('[data-repeater-number]');
                if (numberEl) {
                    numberEl.textContent = String(index + 1);
                }
                item.querySelectorAll('[data-field], [name]').forEach((field) => {
                    const fieldKey = field.dataset.field || field.name.match(/\[([^\]]+)\]$/)?.[1];
                    if (fieldKey) {
                        field.name = `${name}[${index}][${fieldKey}]`;
                    }
                });
            });
            addBtn.disabled = items.length >= maxItems;
        };

        list.addEventListener('click', (event) => {
            const removeBtn = event.target.closest('[data-repeater-remove]');
            if (!removeBtn) {
                return;
            }
            removeBtn.closest('[data-repeater-item]')?.remove();
            reindex();
        });

        addBtn.addEventListener('click', () => {
            if (list.querySelectorAll('[data-repeater-item]').length >= maxItems) {
                return;
            }
            const clone = template.content.cloneNode(true);
            list.append(clone);
            reindex();
            const lastItem = list.lastElementChild;
            lastItem?.querySelector('select, input, textarea')?.focus();
        });

        reindex();
    });

    showStep(currentStep);
}
