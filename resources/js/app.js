import './bootstrap';
import { setupWholeLawEditor } from './law-editor';
import './assets';

document.addEventListener('DOMContentLoaded', () => {
    setupWholeLawEditor();
    setupMobileHeader();
    setupHubNavExpansions();
    setupSearchPopover();
    setupConfirmForms();
    setupTableOfContentsTracking();
    setupEditionCodePlaceholders();
    setupLawSlugPreview();
    setupDocumentSlugPreview();
    setupTranslationEditor();
    setupNodeTypeSections();
    setupNodeSettingControls();
    setupMediaTypeSections();
    setupVideoSourceSections();
    setupBulkMediaEditor();
    setupImageAssetPicker();
    setupVideoGroupEditor();
    setupQaEditor();
    setupDocumentPageEditor();
});

window.addEventListener('load', () => {
    setupDeferredMediaLoading();
});

function setupMobileHeader() {
    const mobileHeader = document.querySelector('[data-mobile-header]');
    const toggleButton = document.querySelector('[data-mobile-menu-toggle]');
    const tray = document.querySelector('[data-mobile-tray]');
    const scrollTopButtons = Array.from(document.querySelectorAll('[data-scroll-top]'));
    const root = document.documentElement;

    if (!mobileHeader || !toggleButton) {
        return;
    }

    let lastScrollY = window.scrollY;

    const setTrayOpen = (open) => {
        mobileHeader.classList.toggle('is-open', open);
        document.body.classList.toggle('menu-open', open);
        toggleButton.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggleButton.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
        toggleButton.innerHTML = open ? '&times;' : '&#9776;';
    };

    toggleButton.addEventListener('click', (event) => {
        event.stopPropagation();
        setTrayOpen(!mobileHeader.classList.contains('is-open'));
    });

    tray?.addEventListener('click', (event) => {
        const target = event.target;

        if (target instanceof HTMLElement && target.closest('a')) {
            setTrayOpen(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && mobileHeader.classList.contains('is-open')) {
            setTrayOpen(false);
        }
    });

    scrollTopButtons.forEach((button) => {
        button.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    });

    window.addEventListener(
        'resize',
        () => {
            if (window.innerWidth > 700) {
                setTrayOpen(false);
                mobileHeader.classList.remove('is-hidden');
                root.classList.remove('mobile-header-hidden');
            }
        },
        { passive: true },
    );

    window.addEventListener(
        'scroll',
        () => {
            const currentScrollY = window.scrollY;
            const isMobile = window.innerWidth <= 700;

            if (!isMobile) {
                mobileHeader.classList.remove('is-hidden');
                root.classList.remove('mobile-header-hidden');
                return;
            }

            if (mobileHeader.classList.contains('is-open')) {
                mobileHeader.classList.remove('is-hidden');
                root.classList.remove('mobile-header-hidden');
                lastScrollY = currentScrollY;
                return;
            }

            if (currentScrollY <= 12 || currentScrollY + 6 < lastScrollY) {
                mobileHeader.classList.remove('is-hidden');
                root.classList.remove('mobile-header-hidden');
            } else if (currentScrollY > lastScrollY + 6) {
                mobileHeader.classList.add('is-hidden');
                root.classList.add('mobile-header-hidden');
            }

            lastScrollY = currentScrollY;
        },
        { passive: true },
    );
}

function setupHubNavExpansions() {
    const toggleButtons = Array.from(document.querySelectorAll('[data-hub-nav-toggle]'));

    toggleButtons.forEach((button) => {
        if (!(button instanceof HTMLButtonElement)) {
            return;
        }

        const item = button.closest('.hub-nav-item');
        const panel = item?.querySelector('[data-hub-nav-panel]');
        const icon = button.querySelector('[aria-hidden="true"]');

        if (!(panel instanceof HTMLElement)) {
            return;
        }

        button.addEventListener('click', () => {
            const expanded = button.getAttribute('aria-expanded') === 'true';
            const nextExpanded = !expanded;

            if (nextExpanded) {
                const list = button.closest('.hub-nav-list');

                list?.querySelectorAll('[data-hub-nav-toggle]').forEach((otherButton) => {
                    if (!(otherButton instanceof HTMLButtonElement) || otherButton === button) {
                        return;
                    }

                    const otherItem = otherButton.closest('.hub-nav-item');
                    const otherPanel = otherItem?.querySelector('[data-hub-nav-panel]');
                    const otherIcon = otherButton.querySelector('[aria-hidden="true"]');

                    otherButton.setAttribute('aria-expanded', 'false');

                    if (otherPanel instanceof HTMLElement) {
                        otherPanel.hidden = true;
                    }

                    if (otherIcon instanceof HTMLElement) {
                        otherIcon.textContent = '+';
                    }
                });
            }

            button.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');
            panel.hidden = !nextExpanded;

            if (icon instanceof HTMLElement) {
                icon.textContent = nextExpanded ? '-' : '+';
            }
        });
    });
}

function setupTableOfContentsTracking() {
    const tocLinks = Array.from(document.querySelectorAll('.toc-link[data-anchor]'));

    if (!tocLinks.length) {
        return;
    }

    const headings = tocLinks
        .map((link) => document.getElementById(link.dataset.anchor))
        .filter(Boolean);

    if (!headings.length) {
        return;
    }

    const setActive = (id) => {
        tocLinks.forEach((link) => {
            link.classList.toggle('is-active', link.dataset.anchor === id);
        });
    };

    const observer = new IntersectionObserver(
        (entries) => {
            const visible = entries
                .filter((entry) => entry.isIntersecting)
                .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);

            if (visible.length > 0) {
                setActive(visible[0].target.id);
            }
        },
        {
            rootMargin: '-18% 0px -65% 0px',
            threshold: [0, 1],
        },
    );

    headings.forEach((heading) => observer.observe(heading));

    if (headings[0]) {
        setActive(headings[0].id);
    }
}

function setupSearchPopover() {
    const popovers = Array.from(document.querySelectorAll('.search-popover'));

    if (!popovers.length) {
        return;
    }

    document.addEventListener('click', (event) => {
        popovers.forEach((popover) => {
            if (!(popover instanceof HTMLElement)) {
                return;
            }

            if (!popover.contains(event.target)) {
                popover.removeAttribute('open');
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            popovers.forEach((popover) => popover.removeAttribute('open'));
        }
    });
}

function setupConfirmForms() {
    const forms = Array.from(document.querySelectorAll('form[data-confirm-message]'));

    forms.forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        form.addEventListener('submit', (event) => {
            const message = form.dataset.confirmMessage;

            if (message && !window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
}

function setupDeferredMediaLoading() {
    const deferredMedia = Array.from(document.querySelectorAll('[data-deferred-src]'));

    deferredMedia.forEach((element) => {
        if (!(element instanceof HTMLIFrameElement || element instanceof HTMLImageElement)) {
            return;
        }

        const source = element.dataset.src;

        if (!source || element.getAttribute('src')) {
            return;
        }

        element.setAttribute('src', source);
    });
}

function setupEditionCodePlaceholders() {
    const codeInputs = Array.from(document.querySelectorAll('[data-edition-code-input]'));

    codeInputs.forEach((codeInput) => {
        if (!(codeInput instanceof HTMLInputElement)) {
            return;
        }

        const form = codeInput.closest('form');

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const nameInput = form.querySelector('[data-edition-name-input]');

        if (!(nameInput instanceof HTMLInputElement)) {
            return;
        }

        const slugify = (value) =>
            value
                .toString()
                .normalize('NFKD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '')
                .replace(/-{2,}/g, '-');

        const updatePlaceholder = () => {
            const autoCode = slugify(nameInput.value) || 'edition';
            codeInput.placeholder = `Auto: ${autoCode}`;
        };

        nameInput.addEventListener('input', updatePlaceholder);

        updatePlaceholder();
    });
}

function setupLawSlugPreview() {
    const lawForms = Array.from(document.querySelectorAll('form'));

    lawForms.forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const lawNumberInput = form.querySelector('[data-law-number-input]');
        const slugInput = form.querySelector('[data-law-slug-input]');
        const titleIdInput = form.querySelector('[data-law-title-id-input]');
        const preview = form.querySelector('[data-law-slug-preview]');

        if (!(slugInput instanceof HTMLInputElement) || !(preview instanceof HTMLElement)) {
            return;
        }

        const slugify = (value) =>
            value
                .toString()
                .normalize('NFKD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '')
                .replace(/-{2,}/g, '-');

        const updatePreview = () => {
            const fallbackTitle = titleIdInput instanceof HTMLInputElement ? titleIdInput.value : '';
            preview.textContent = slugify(slugInput.value || fallbackTitle) || '-';
        };

        slugInput.addEventListener('input', updatePreview);
        if (lawNumberInput instanceof HTMLInputElement) {
            lawNumberInput.addEventListener('input', updatePreview);
        }
        if (titleIdInput instanceof HTMLInputElement) {
            titleIdInput.addEventListener('input', updatePreview);
        }

        updatePreview();
    });
}

function setupDocumentSlugPreview() {
    const documentForms = Array.from(document.querySelectorAll('form'));

    const slugify = (value) =>
        value
            .toString()
            .normalize('NFKD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '')
            .replace(/-{2,}/g, '-');

    const bindPreview = (slugInput, titleInput, preview) => {
        if (!(slugInput instanceof HTMLInputElement) || !(preview instanceof HTMLElement)) {
            return;
        }

        const updatePreview = () => {
            const fallbackTitle = titleInput instanceof HTMLInputElement ? titleInput.value : '';
            preview.textContent = slugify(slugInput.value || fallbackTitle) || '-';
        };

        slugInput.addEventListener('input', updatePreview);

        if (titleInput instanceof HTMLInputElement) {
            titleInput.addEventListener('input', updatePreview);
        }

        updatePreview();
    };

    documentForms.forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        bindPreview(
            form.querySelector('[data-document-slug-input]'),
            form.querySelector('[data-document-title-id-input]'),
            form.querySelector('[data-document-slug-preview]'),
        );

        Array.from(form.querySelectorAll('[data-document-page-item]')).forEach((item) => {
            if (!(item instanceof HTMLElement)) {
                return;
            }

            bindPreview(
                item.querySelector('[data-document-page-slug-input]'),
                item.querySelector('[data-document-page-title-id-input]'),
                item.querySelector('[data-document-page-slug-preview]'),
            );
        });
    });
}

function setupTranslationEditor() {
    const editors = Array.from(document.querySelectorAll('[data-translation-editor]'));

    editors.forEach((editor) => {
        if (!(editor instanceof HTMLElement)) {
            return;
        }

        const select = editor.querySelector('[data-translation-select]');
        const panels = Array.from(editor.querySelectorAll('[data-translation-panel]'));
        const fields = Array.from(editor.querySelectorAll('[data-translation-field]'));

        if (!(select instanceof HTMLSelectElement) || !panels.length) {
            return;
        }

        const updateVisiblePanel = () => {
            panels.forEach((panel) => {
                if (!(panel instanceof HTMLElement)) {
                    return;
                }

                panel.hidden = panel.dataset.translationPanel !== select.value;
            });
        };

        const updateOptionLabels = () => {
            Array.from(select.options).forEach((option) => {
                const languageCode = option.value;
                const optionLabel = option.text.replace(/\s*\*$/, '');
                const languageFields = fields.filter(
                    (field) => field instanceof HTMLElement && field.dataset.translationField === languageCode,
                );
                const isDirty = languageFields.some((field) => {
                    if (!(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement)) {
                        return false;
                    }

                    return (field.value || '') !== (field.dataset.initialValue || '');
                });

                option.text = isDirty ? `${optionLabel} *` : optionLabel;
            });
        };

        fields.forEach((field) => {
            field.addEventListener('input', updateOptionLabels);
            field.addEventListener('change', updateOptionLabels);
        });

        select.addEventListener('change', updateVisiblePanel);

        updateVisiblePanel();
        updateOptionLabels();
    });
}

function setupNodeTypeSections() {
    const nodeTypeSelects = Array.from(document.querySelectorAll('[data-node-type-select]'));

    nodeTypeSelects.forEach((select) => {
        if (!(select instanceof HTMLSelectElement)) {
            return;
        }

        const form = select.closest('form');

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const sections = Array.from(form.querySelectorAll('[data-node-type-section]'));

        const updateSections = () => {
            sections.forEach((section) => {
                if (!(section instanceof HTMLElement)) {
                    return;
                }

                const supportedTypes = (section.dataset.nodeTypeSection || '')
                    .split(/\s+/)
                    .map((value) => value.trim())
                    .filter(Boolean);

                section.hidden = !supportedTypes.includes(select.value);
            });
        };

        select.addEventListener('change', updateSections);
        updateSections();
    });
}

function setupNodeSettingControls() {
    const forms = Array.from(document.querySelectorAll('form'));

    forms.forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const collapsibleToggle = form.querySelector('[data-node-collapsible-toggle]');
        const collapsibleOptions = form.querySelector('[data-node-collapsible-options]');
        const collapsibleOptionFields = Array.from(form.querySelectorAll('[data-node-collapsible-option]'));

        if (!(collapsibleToggle instanceof HTMLInputElement) || !(collapsibleOptions instanceof HTMLElement)) {
            return;
        }

        const updateCollapsibleOptions = () => {
            const enabled = collapsibleToggle.checked;

            collapsibleOptions.hidden = !enabled;

            collapsibleOptionFields.forEach((field) => {
                if (!(field instanceof HTMLInputElement)) {
                    return;
                }

                field.disabled = !enabled;

                if (!enabled && field.type === 'checkbox') {
                    field.checked = false;
                }
            });
        };

        collapsibleToggle.addEventListener('change', updateCollapsibleOptions);
        updateCollapsibleOptions();
    });
}

function setupMediaTypeSections() {
    const selects = Array.from(document.querySelectorAll('[data-media-type-select]'));

    selects.forEach((select) => {
        if (!(select instanceof HTMLSelectElement)) {
            return;
        }

        const form = select.closest('form');

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const sections = Array.from(form.querySelectorAll('[data-media-type-section]'));

        const updateSections = () => {
            sections.forEach((section) => {
                if (!(section instanceof HTMLElement)) {
                    return;
                }

                section.hidden = section.dataset.mediaTypeSection !== select.value;
            });
        };

        select.addEventListener('change', updateSections);
        updateSections();
    });
}

function setupVideoSourceSections() {
    const selects = Array.from(document.querySelectorAll('[data-video-source-select]'));

    selects.forEach((select) => {
        if (!(select instanceof HTMLSelectElement)) {
            return;
        }

        const form = select.closest('form');

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const sections = Array.from(form.querySelectorAll('[data-video-source-section]'));

        const updateSections = () => {
            sections.forEach((section) => {
                if (!(section instanceof HTMLElement)) {
                    return;
                }

                section.hidden = section.dataset.videoSourceSection !== select.value;
            });
        };

        select.addEventListener('change', updateSections);
        updateSections();
    });
}

function setupBulkMediaEditor() {
    const editors = Array.from(document.querySelectorAll('[data-media-bulk-editor]'));
    const desktopDropEnabled = () => window.matchMedia('(min-width: 1024px) and (pointer: fine)').matches;

    const setSectionState = (section, enabled) => {
        if (!(section instanceof HTMLElement)) {
            return;
        }

        section.hidden = !enabled;

        Array.from(section.querySelectorAll('input, select, textarea')).forEach((field) => {
            if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement)) {
                return;
            }

            field.disabled = !enabled;
        });
    };

    const fileKind = (file) => {
        if (!(file instanceof File)) {
            return null;
        }

        const type = (file.type || '').toLowerCase();
        const name = (file.name || '').toLowerCase();

        if (type.startsWith('image/') || /\.(jpg|jpeg|png|gif|webp|avif|svg)$/i.test(name)) {
            return 'image';
        }

        if (type === 'video/mp4' || /\.mp4$/i.test(name)) {
            return 'video';
        }

        return null;
    };

    const setInputFile = (input, file) => {
        if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !(file instanceof File)) {
            return;
        }

        const transfer = new DataTransfer();
        transfer.items.add(file);
        input.files = transfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const clearFileInput = (input, shouldDispatch = true) => {
        if (!(input instanceof HTMLInputElement) || input.type !== 'file') {
            return;
        }

        input.value = '';

        if (shouldDispatch) {
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
    };

    const uploadTokenInputFor = (item) => item?.querySelector('[data-media-bulk-upload-token]');
    const uploadStatusFor = (item) => item?.querySelector('[data-media-bulk-upload-status]');
    const uploadDiskSelectFor = (item) => {
        if (!(item instanceof HTMLElement)) {
            return null;
        }

        return Array.from(item.querySelectorAll('[data-media-bulk-upload-disk]')).find(
            (field) => field instanceof HTMLSelectElement && !field.disabled,
        ) ?? null;
    };

    const mediaTypeSelectFor = (item) => item?.querySelector('[data-media-type-select]');
    const videoSourceSelectFor = (item) => item?.querySelector('[data-video-source-select]');
    const imageInputFor = (item) => item?.querySelector('[data-media-bulk-image-input]');
    const videoInputFor = (item) => item?.querySelector('[data-media-bulk-video-input]');
    const externalUrlInputFor = (item) => item?.querySelector('[data-media-bulk-external-url]');

    const setUploadStatus = (item, state, message) => {
        const status = uploadStatusFor(item);

        if (!(status instanceof HTMLElement)) {
            return;
        }

        status.hidden = !message;
        status.textContent = message || '';
        status.classList.remove('is-uploading', 'is-success', 'is-error');

        if (state) {
            status.classList.add(`is-${state}`);
        }
    };

    const itemIsBlank = (item) => {
        if (!(item instanceof HTMLElement)) {
            return false;
        }

        const captionInput = item.querySelector('input[name$="[caption]"]');
        const creditInput = item.querySelector('input[name$="[credit]"]');
        const externalUrlInput = item.querySelector('[data-media-bulk-external-url]');
        const imageInput = item.querySelector('[data-media-bulk-image-input]');
        const videoInput = item.querySelector('[data-media-bulk-video-input]');
        const uploadTokenInput = uploadTokenInputFor(item);

        return (captionInput instanceof HTMLInputElement ? captionInput.value.trim() === '' : true)
            && (creditInput instanceof HTMLInputElement ? creditInput.value.trim() === '' : true)
            && (externalUrlInput instanceof HTMLInputElement ? externalUrlInput.value.trim() === '' : true)
            && (uploadTokenInput instanceof HTMLInputElement ? uploadTokenInput.value.trim() === '' : true)
            && (imageInput instanceof HTMLInputElement ? imageInput.files?.length !== 1 : true)
            && (videoInput instanceof HTMLInputElement ? videoInput.files?.length !== 1 : true);
    };

    const syncItem = (item) => {
        if (!(item instanceof HTMLElement)) {
            return;
        }

        const mediaTypeSelect = item.querySelector('[data-media-type-select]');
        const videoSourceSelect = item.querySelector('[data-video-source-select]');

        Array.from(item.querySelectorAll('[data-media-type-section]')).forEach((section) => {
            if (!(section instanceof HTMLElement)) {
                return;
            }

            setSectionState(section, section.dataset.mediaTypeSection === mediaTypeSelect?.value);
        });

        Array.from(item.querySelectorAll('[data-video-source-section]')).forEach((section) => {
            if (!(section instanceof HTMLElement)) {
                return;
            }

            setSectionState(section, section.dataset.videoSourceSection === videoSourceSelect?.value);
        });
    };

    editors.forEach((editor) => {
        if (!(editor instanceof HTMLFormElement)) {
            return;
        }

        const list = editor.querySelector('[data-media-bulk-list]');
        const template = editor.querySelector('[data-media-bulk-template]');
        const addButton = editor.querySelector('[data-media-bulk-add]');
        const submitButton = editor.querySelector('[data-media-bulk-submit]');
        const dropSurface = editor.querySelector('.media-add-card-body');
        const uploadUrl = editor.dataset.mediaUploadUrl;
        const deleteUrlTemplate = editor.dataset.mediaUploadDeleteTemplate;
        const csrfToken = editor.querySelector('input[name="_token"]')?.value || '';

        if (!(list instanceof HTMLElement) || !(template instanceof HTMLTemplateElement) || !(addButton instanceof HTMLButtonElement)) {
            return;
        }

        let activeDropTarget = null;

        const updateEditorSubmitState = () => {
            if (!(submitButton instanceof HTMLButtonElement)) {
                return;
            }

            const items = Array.from(list.querySelectorAll('[data-media-bulk-item]'));
            const hasUploadingItem = items.some(
                (item) => item instanceof HTMLElement && item.dataset.mediaBulkUploading === 'true',
            );
            const hasPendingRawFile = items.some((item) => {
                if (!(item instanceof HTMLElement)) {
                    return false;
                }

                const imageInput = imageInputFor(item);
                const videoInput = videoInputFor(item);

                return (imageInput instanceof HTMLInputElement && (imageInput.files?.length || 0) > 0)
                    || (videoInput instanceof HTMLInputElement && (videoInput.files?.length || 0) > 0);
            });

            const isBlocked = hasUploadingItem || hasPendingRawFile;
            submitButton.disabled = isBlocked;
            submitButton.setAttribute('aria-disabled', isBlocked ? 'true' : 'false');
            submitButton.classList.toggle('is-disabled', isBlocked);
            submitButton.textContent = isBlocked
                ? (submitButton.dataset.uploadingLabel || 'Uploading media...')
                : (submitButton.dataset.defaultLabel || 'Create media');
        };

        const clearDropTarget = () => {
            if (activeDropTarget instanceof HTMLElement) {
                activeDropTarget.classList.remove('is-dragover');
            }

            activeDropTarget = null;
            if (dropSurface instanceof HTMLElement) {
                dropSurface.classList.remove('is-dragover');
            }
        };

        const deletePendingUploadToken = async (token) => {
            if (!token || !deleteUrlTemplate || !csrfToken) {
                return;
            }

            try {
                await fetch(deleteUrlTemplate.replace('__UUID__', encodeURIComponent(token)), {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
            } catch {
                // Ignore cleanup failures for temporary uploads.
            }
        };

        const clearPendingUpload = async (item, options = {}) => {
            if (!(item instanceof HTMLElement)) {
                return;
            }

            const {
                deleteRemote = true,
                statusState = null,
                statusMessage = '',
                clearFiles = false,
            } = options;
            const tokenInput = uploadTokenInputFor(item);
            const existingToken = tokenInput instanceof HTMLInputElement ? tokenInput.value.trim() : '';

            if (deleteRemote && existingToken) {
                await deletePendingUploadToken(existingToken);
            }

            if (tokenInput instanceof HTMLInputElement) {
                tokenInput.value = '';
                delete tokenInput.dataset.assetType;
            }

            if (clearFiles) {
                clearFileInput(imageInputFor(item), false);
                clearFileInput(videoInputFor(item), false);
            }

            setUploadStatus(item, statusState, statusMessage);
            updateEditorSubmitState();
        };

        const initializeItemUploadState = (item) => {
            const tokenInput = uploadTokenInputFor(item);

            if (!(tokenInput instanceof HTMLInputElement) || tokenInput.value.trim() === '') {
                return;
            }

            if (!tokenInput.dataset.assetType) {
                const mediaTypeSelect = mediaTypeSelectFor(item);
                tokenInput.dataset.assetType = mediaTypeSelect instanceof HTMLSelectElement
                    ? mediaTypeSelect.value
                    : 'image';
            }

            const status = uploadStatusFor(item);

            if (status instanceof HTMLElement && status.textContent.trim() !== '') {
                status.hidden = false;
                return;
            }

            setUploadStatus(item, 'success', 'Uploaded file ready for save.');
        };

        const clearPendingUploadIfSelectionChanged = async (item) => {
            if (!(item instanceof HTMLElement)) {
                return;
            }

            const tokenInput = uploadTokenInputFor(item);

            if (!(tokenInput instanceof HTMLInputElement) || tokenInput.value.trim() === '') {
                return;
            }

            const tokenAssetType = tokenInput.dataset.assetType || '';
            const mediaTypeSelect = mediaTypeSelectFor(item);
            const videoSourceSelect = videoSourceSelectFor(item);
            const selectedMediaType = mediaTypeSelect instanceof HTMLSelectElement ? mediaTypeSelect.value : '';
            const selectedVideoSource = videoSourceSelect instanceof HTMLSelectElement ? videoSourceSelect.value : '';

            if (tokenAssetType && tokenAssetType !== selectedMediaType) {
                await clearPendingUpload(item, {
                    statusState: null,
                    statusMessage: '',
                });

                return;
            }

            if (tokenAssetType === 'video' && selectedVideoSource === 'youtube') {
                await clearPendingUpload(item, {
                    statusState: null,
                    statusMessage: '',
                });
            }
        };

        const uploadSelectedFile = async (item, input, file) => {
            if (!(item instanceof HTMLElement) || !(input instanceof HTMLInputElement) || !(file instanceof File)) {
                return;
            }

            if (!uploadUrl || !csrfToken) {
                setUploadStatus(item, 'error', 'Upload endpoint is not configured.');
                clearFileInput(input, false);
                updateEditorSubmitState();
                return;
            }

            await clearPendingUpload(item, {
                deleteRemote: true,
                statusState: null,
                statusMessage: '',
            });

            item.dataset.mediaBulkUploading = 'true';
            item.setAttribute('aria-busy', 'true');
            setUploadStatus(item, 'uploading', `Uploading ${file.name}...`);
            updateEditorSubmitState();

            const formData = new FormData();
            formData.append('file', file);

            const uploadDiskSelect = uploadDiskSelectFor(item);
            if (uploadDiskSelect instanceof HTMLSelectElement && uploadDiskSelect.value !== '') {
                formData.append('upload_disk', uploadDiskSelect.value);
            }

            try {
                const response = await fetch(uploadUrl, {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                const payload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    const message = payload?.message
                        || Object.values(payload?.errors || {}).flat()[0]
                        || 'Upload failed.';
                    throw new Error(message);
                }

                if (!item.isConnected) {
                    if (payload?.token) {
                        await deletePendingUploadToken(payload.token);
                    }

                    return;
                }

                const tokenInput = uploadTokenInputFor(item);
                if (tokenInput instanceof HTMLInputElement) {
                    tokenInput.value = payload.token || '';
                    tokenInput.dataset.assetType = payload.asset_type || '';
                }

                clearFileInput(input, false);
                setUploadStatus(item, 'success', `${payload.original_name || file.name} uploaded. Ready to save.`);
            } catch (error) {
                if (item.isConnected) {
                    clearFileInput(input, false);
                    setUploadStatus(
                        item,
                        'error',
                        error instanceof Error ? error.message : 'Upload failed.',
                    );
                }
            } finally {
                if (item.isConnected) {
                    item.dataset.mediaBulkUploading = 'false';
                    item.removeAttribute('aria-busy');
                }

                updateEditorSubmitState();
            }
        };

        const renumberItems = () => {
            const items = Array.from(list.querySelectorAll('[data-media-bulk-item]'));
            const canRemove = items.length > 1;

            items.forEach((item, index) => {
                if (!(item instanceof HTMLElement)) {
                    return;
                }

                Array.from(item.querySelectorAll('[data-media-bulk-number]')).forEach((number) => {
                    number.textContent = `${index + 1}`;
                });

                Array.from(item.querySelectorAll('input, select, textarea')).forEach((field) => {
                    if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement)) {
                        return;
                    }

                    field.name = field.name.replace(/items\[(?:__INDEX__|\d+)\]/g, `items[${index}]`);
                });

                const removeButton = item.querySelector('[data-media-bulk-remove]');

                if (removeButton instanceof HTMLButtonElement) {
                    removeButton.hidden = !canRemove;
                    removeButton.disabled = !canRemove;
                }

                syncItem(item);
            });

            updateEditorSubmitState();
        };

        const createItem = () => {
            const nextIndex = list.querySelectorAll('[data-media-bulk-item]').length;
            const wrapper = document.createElement('div');
            wrapper.innerHTML = template.innerHTML.replace(/__INDEX__/g, `${nextIndex}`);
            const item = wrapper.firstElementChild;

            if (!(item instanceof HTMLElement)) {
                return null;
            }

            list.appendChild(item);
            renumberItems();
            initializeItemUploadState(item);
            return item;
        };

        const assignFileToItem = (item, file) => {
            if (!(item instanceof HTMLElement) || !(file instanceof File)) {
                return;
            }

            const kind = fileKind(file);

            if (!kind) {
                return;
            }

            const mediaTypeSelect = item.querySelector('[data-media-type-select]');
            const videoSourceSelect = item.querySelector('[data-video-source-select]');
            const imageInput = item.querySelector('[data-media-bulk-image-input]');
            const videoInput = item.querySelector('[data-media-bulk-video-input]');
            const externalUrlInput = item.querySelector('[data-media-bulk-external-url]');

            if (mediaTypeSelect instanceof HTMLSelectElement) {
                mediaTypeSelect.value = kind;
            }

            if (kind === 'video' && videoSourceSelect instanceof HTMLSelectElement) {
                videoSourceSelect.value = 'upload';
            }

            syncItem(item);

            if (externalUrlInput instanceof HTMLInputElement) {
                externalUrlInput.value = '';
            }

            if (kind === 'image') {
                clearFileInput(videoInput, false);
                setInputFile(imageInput, file);
                return;
            }

            clearFileInput(imageInput, false);
            setInputFile(videoInput, file);
        };

        const firstReusableItem = () => {
            const items = Array.from(list.querySelectorAll('[data-media-bulk-item]'));

            if (items.length !== 1) {
                return null;
            }

            return itemIsBlank(items[0]) ? items[0] : null;
        };

        addButton.addEventListener('click', () => {
            createItem();
        });

        const handleDroppedFiles = (files, targetItem = null) => {
            const supportedFiles = Array.from(files).filter((file) => fileKind(file));

            if (!supportedFiles.length) {
                return;
            }

            if (supportedFiles.length === 1 && targetItem instanceof HTMLElement) {
                assignFileToItem(targetItem, supportedFiles[0]);
                return;
            }

            const baseItem = targetItem instanceof HTMLElement ? targetItem : firstReusableItem();

            supportedFiles.forEach((file, index) => {
                const item = index === 0 && baseItem instanceof HTMLElement
                    ? baseItem
                    : createItem();

                if (item instanceof HTMLElement) {
                    assignFileToItem(item, file);
                }
            });
        };

        editor.addEventListener('click', (event) => {
            const target = event.target;

            if (!(target instanceof HTMLElement)) {
                return;
            }

            const removeButton = target.closest('[data-media-bulk-remove]');

            if (!(removeButton instanceof HTMLButtonElement)) {
                return;
            }

            const item = removeButton.closest('[data-media-bulk-item]');

            if (!(item instanceof HTMLElement)) {
                return;
            }

            const finishRemoval = () => {
                item.remove();
                renumberItems();
            };

            void clearPendingUpload(item, {
                deleteRemote: true,
                statusState: null,
                statusMessage: '',
            }).finally(finishRemoval);
        });

        editor.addEventListener('change', async (event) => {
            const target = event.target;

            if (!(target instanceof HTMLElement)) {
                return;
            }

            const item = target.closest('[data-media-bulk-item]');

            if (!(item instanceof HTMLElement)) {
                return;
            }

            syncItem(item);

            if (target.matches('[data-media-type-select], [data-video-source-select]')) {
                await clearPendingUploadIfSelectionChanged(item);
                updateEditorSubmitState();
                return;
            }

            if (target.matches('[data-media-bulk-image-input], [data-media-bulk-video-input]')) {
                const input = target;

                if (!(input instanceof HTMLInputElement) || (input.files?.length || 0) !== 1) {
                    updateEditorSubmitState();
                    return;
                }

                const file = input.files[0];
                const kind = fileKind(file);
                const mediaTypeSelect = mediaTypeSelectFor(item);
                const videoSourceSelect = videoSourceSelectFor(item);

                if (mediaTypeSelect instanceof HTMLSelectElement && kind) {
                    mediaTypeSelect.value = kind;
                }

                if (kind === 'video' && videoSourceSelect instanceof HTMLSelectElement) {
                    videoSourceSelect.value = 'upload';
                }

                syncItem(item);
                await uploadSelectedFile(item, input, file);
                return;
            }

            updateEditorSubmitState();
        });

        editor.addEventListener('dragover', (event) => {
            if (!desktopDropEnabled()) {
                return;
            }

            const dataTransfer = event.dataTransfer;

            if (!dataTransfer || !Array.from(dataTransfer.items || []).some((item) => item.kind === 'file')) {
                return;
            }

            event.preventDefault();
            dataTransfer.dropEffect = 'copy';

            const hoveredItem = event.target instanceof HTMLElement
                ? event.target.closest('[data-media-bulk-item]')
                : null;

            if (activeDropTarget !== hoveredItem) {
                clearDropTarget();

                if (hoveredItem instanceof HTMLElement) {
                    hoveredItem.classList.add('is-dragover');
                    activeDropTarget = hoveredItem;
                } else if (dropSurface instanceof HTMLElement) {
                    dropSurface.classList.add('is-dragover');
                }
            }
        });

        editor.addEventListener('dragleave', (event) => {
            if (!desktopDropEnabled()) {
                return;
            }

            const relatedTarget = event.relatedTarget;

            if (relatedTarget instanceof Node && editor.contains(relatedTarget)) {
                return;
            }

            clearDropTarget();
        });

        editor.addEventListener('drop', (event) => {
            if (!desktopDropEnabled()) {
                return;
            }

            const dataTransfer = event.dataTransfer;

            if (!dataTransfer?.files?.length) {
                return;
            }

            event.preventDefault();

            const targetItem = event.target instanceof HTMLElement
                ? event.target.closest('[data-media-bulk-item]')
                : null;

            clearDropTarget();
            handleDroppedFiles(dataTransfer.files, targetItem);
        });

        editor.addEventListener('submit', (event) => {
            const items = Array.from(list.querySelectorAll('[data-media-bulk-item]'));
            const hasUploadingItem = items.some(
                (item) => item instanceof HTMLElement && item.dataset.mediaBulkUploading === 'true',
            );
            const hasPendingRawFile = items.some((item) => {
                if (!(item instanceof HTMLElement)) {
                    return false;
                }

                const imageInput = imageInputFor(item);
                const videoInput = videoInputFor(item);

                return (imageInput instanceof HTMLInputElement && (imageInput.files?.length || 0) > 0)
                    || (videoInput instanceof HTMLInputElement && (videoInput.files?.length || 0) > 0);
            });

            if (!hasUploadingItem && !hasPendingRawFile) {
                return;
            }

            event.preventDefault();

            if (hasUploadingItem) {
                window.alert('Wait for all media uploads to finish before creating media.');
                return;
            }

            window.alert('A selected file has not finished uploading. Re-select the file or wait for the upload to complete.');
        });

        renumberItems();
        Array.from(list.querySelectorAll('[data-media-bulk-item]')).forEach((item) => {
            if (item instanceof HTMLElement) {
                initializeItemUploadState(item);
            }
        });
    });
}

function parsePreviewMap(rawValue) {
    if (!rawValue) {
        return {};
    }

    try {
        return JSON.parse(rawValue);
    } catch {
        return {};
    }
}

function updateMediaSelectionPreview(container, previewItem) {
    if (!(container instanceof HTMLElement)) {
        return;
    }

    if (!previewItem || !previewItem.url) {
        container.hidden = true;
        container.replaceChildren();
        return;
    }

    const frame = document.createElement('div');
    frame.className = 'media-preview-frame media-preview-frame-selection';

    if (previewItem.type === 'video') {
        const video = document.createElement('video');
        video.className = 'media-preview-thumb media-preview-video';
        video.src = previewItem.url;
        video.preload = 'metadata';
        video.controls = true;
        video.muted = true;
        video.playsInline = true;
        frame.appendChild(video);
    } else {
        const image = document.createElement('img');
        image.className = 'media-preview-thumb';
        image.loading = 'lazy';
        image.src = previewItem.url;
        image.alt = previewItem.label || 'Selected media preview';
        frame.appendChild(image);
    }

    container.replaceChildren(frame);
    container.hidden = false;
}

function setupImageAssetPicker() {
    const sections = Array.from(document.querySelectorAll('[data-existing-image-select]'));

    sections.forEach((select) => {
        if (!(select instanceof HTMLSelectElement)) {
            return;
        }

        const container = select.closest('[data-node-type-section="image"]');

        if (!(container instanceof HTMLElement)) {
            return;
        }

        const fields = Array.from(container.querySelectorAll('[data-image-new-field]'));
        const preview = container.querySelector('[data-image-selection-preview]');
        const previewMap = parsePreviewMap(select.dataset.previewMap);

        const updateFields = () => {
            const hasExistingSelection = select.value !== '';

            fields.forEach((field) => {
                if (!(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement)) {
                    return;
                }

                field.disabled = hasExistingSelection;
            });

            updateMediaSelectionPreview(preview, previewMap[select.value] ?? null);
        };

        select.addEventListener('change', updateFields);
        updateFields();
    });
}

function setupVideoGroupEditor() {
    const editors = Array.from(document.querySelectorAll('[data-video-group-editor]'));

    editors.forEach((editor) => {
        if (!(editor instanceof HTMLElement)) {
            return;
        }

        const list = editor.querySelector('[data-video-group-list]');
        const addButton = editor.querySelector('[data-video-add]');

        if (!(list instanceof HTMLElement) || !(addButton instanceof HTMLButtonElement)) {
            return;
        }

        const template = editor.querySelector('[data-video-item-template]');
        const previewMap = parsePreviewMap(editor.dataset.videoPreviewMap);

        const buildItem = (index) => {
            const wrapper = document.createElement('div');
            wrapper.className = 'card video-item-card';
            wrapper.dataset.videoItem = '';
            const templateHtml = template instanceof HTMLTemplateElement
                ? template.innerHTML
                : `
                    <div class="video-item-header">
                        <h4>Video <span data-video-item-number>__NUMBER__</span></h4>
                        <button type="button" class="button-danger" data-video-remove data-confirm-message="Remove this video row? Unsaved changes in this row will be lost.">Remove video</button>
                    </div>
                    <label>
                        <div class="law-meta">Use existing video</div>
                        <select name="video_items[__INDEX__][existing_media_asset_id]" data-video-existing-select>
                            <option value="">Create a new video from URL below</option>
                        </select>
                    </label>
                    <label>
                        <div class="law-meta">Source URL</div>
                        <input type="url" name="video_items[__INDEX__][url]" value="" placeholder="https://www.youtube.com/watch?v=..." data-video-new-field>
                    </label>
                    <label>
                        <div class="law-meta">Caption</div>
                        <input type="text" name="video_items[__INDEX__][caption]" value="" data-video-new-field>
                    </label>
                    <label>
                        <div class="law-meta">Credit / attribution</div>
                        <input type="text" name="video_items[__INDEX__][credit]" value="" data-video-new-field>
                    </label>
                `;
            wrapper.innerHTML = templateHtml
                .replace(/__INDEX__/g, `${index}`)
                .replace(/__NUMBER__/g, `${index + 1}`);

            return wrapper;
        };

        const updateItemMode = (item) => {
            if (!(item instanceof HTMLElement)) {
                return;
            }

            const existingSelect = item.querySelector('[data-video-existing-select]');
            const newFields = Array.from(item.querySelectorAll('[data-video-new-field]'));
            const hasExistingSelection = existingSelect instanceof HTMLSelectElement && existingSelect.value !== '';
            const preview = item.querySelector('[data-video-selection-preview]');

            newFields.forEach((field) => {
                if (!(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement)) {
                    return;
                }

                field.disabled = hasExistingSelection;
            });

            if (existingSelect instanceof HTMLSelectElement) {
                updateMediaSelectionPreview(preview, previewMap[existingSelect.value] ?? null);
            }
        };

        const renumberItems = () => {
            const items = Array.from(list.querySelectorAll('[data-video-item]'));

            items.forEach((item, index) => {
                if (!(item instanceof HTMLElement)) {
                    return;
                }

                const number = item.querySelector('[data-video-item-number]');
                if (number) {
                    number.textContent = `${index + 1}`;
                }

                Array.from(item.querySelectorAll('input')).forEach((input) => {
                    if (!(input instanceof HTMLInputElement)) {
                        return;
                    }

                    if (input.name.endsWith('[url]')) {
                        input.name = `video_items[${index}][url]`;
                    }

                    if (input.name.endsWith('[caption]')) {
                        input.name = `video_items[${index}][caption]`;
                    }

                    if (input.name.endsWith('[credit]')) {
                        input.name = `video_items[${index}][credit]`;
                    }
                });

                const existingSelect = item.querySelector('[data-video-existing-select]');
                if (existingSelect instanceof HTMLSelectElement) {
                    existingSelect.name = `video_items[${index}][existing_media_asset_id]`;
                }

                updateItemMode(item);
            });
        };

        const ensureAtLeastOneItem = () => {
            if (!list.querySelector('[data-video-item]')) {
                list.appendChild(buildItem(0));
            }

            renumberItems();
        };

        addButton.addEventListener('click', () => {
            const nextIndex = list.querySelectorAll('[data-video-item]').length;
            list.appendChild(buildItem(nextIndex));
            renumberItems();
        });

        list.addEventListener('click', (event) => {
            const target = event.target;

            if (!(target instanceof HTMLElement)) {
                return;
            }

            const removeButton = target.closest('[data-video-remove]');
            if (!removeButton) {
                return;
            }

            if (removeButton instanceof HTMLElement) {
                const confirmMessage = removeButton.dataset.confirmMessage;

                if (confirmMessage && !window.confirm(confirmMessage)) {
                    return;
                }
            }

            const item = removeButton.closest('[data-video-item]');
            if (item instanceof HTMLElement) {
                item.remove();
                ensureAtLeastOneItem();
            }
        });

        list.addEventListener('change', (event) => {
            const target = event.target;

            if (!(target instanceof HTMLElement)) {
                return;
            }

            const existingSelect = target.closest('[data-video-existing-select]');

            if (existingSelect instanceof HTMLSelectElement) {
                const item = existingSelect.closest('[data-video-item]');

                if (item instanceof HTMLElement) {
                    updateItemMode(item);
                }
            }
        });

        ensureAtLeastOneItem();
    });
}

function setupQaEditor() {
    const editors = Array.from(document.querySelectorAll('[data-qa-editor]'));

    editors.forEach((editor) => {
        if (!(editor instanceof HTMLElement)) {
            return;
        }

        const typeSelect = editor.querySelector('[data-qa-type-select]');
        const optionsSection = editor.querySelector('[data-qa-options-section]');
        const optionList = editor.querySelector('[data-qa-option-list]');
        const addButton = editor.querySelector('[data-qa-option-add]');
        const template = editor.querySelector('[data-qa-option-template]');
        const customToggle = editor.querySelector('[data-qa-custom-answer-toggle]');
        const customInput = editor.querySelector('[data-qa-custom-answer-input]');
        const answerFields = Array.from(editor.querySelectorAll('[data-qa-answer-field]'));

        if (!(typeSelect instanceof HTMLSelectElement) || !(optionList instanceof HTMLElement) || !(addButton instanceof HTMLButtonElement)) {
            return;
        }

        const buildOption = (index) => {
            const wrapper = document.createElement('div');
            wrapper.className = 'card qa-option-card';
            wrapper.dataset.qaOptionItem = '';

            const templateHtml = template instanceof HTMLTemplateElement
                ? template.innerHTML
                : '';

            wrapper.innerHTML = templateHtml
                .replace(/__INDEX__/g, `${index}`)
                .replace(/__NUMBER__/g, `${index + 1}`);

            return wrapper.firstElementChild instanceof HTMLElement ? wrapper.firstElementChild : wrapper;
        };

        const renumberOptions = () => {
            const items = Array.from(optionList.querySelectorAll('[data-qa-option-item]'));

            items.forEach((item, index) => {
                if (!(item instanceof HTMLElement)) {
                    return;
                }

                const number = item.querySelector('[data-qa-option-number]');
                if (number) {
                    number.textContent = `${index + 1}`;
                }

                Array.from(item.querySelectorAll('input')).forEach((input) => {
                    if (!(input instanceof HTMLInputElement)) {
                        return;
                    }

                    input.name = input.name.replace(/options\[\d+\]/, `options[${index}]`);
                });
            });
        };

        const ensureMinimumOptions = () => {
            while (optionList.querySelectorAll('[data-qa-option-item]').length < 2) {
                optionList.appendChild(buildOption(optionList.querySelectorAll('[data-qa-option-item]').length));
            }

            renumberOptions();
        };

        const updateVisibility = () => {
            const isMultipleChoice = typeSelect.value === 'multiple_choice';
            const hasCustomAnswer = customInput instanceof HTMLInputElement && customInput.checked;

            if (optionsSection instanceof HTMLElement) {
                optionsSection.hidden = !isMultipleChoice;
                Array.from(optionsSection.querySelectorAll('input, select, textarea, button')).forEach((field) => {
                    if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement || field instanceof HTMLButtonElement)) {
                        return;
                    }

                    field.disabled = !isMultipleChoice;
                });
            }

            if (customToggle instanceof HTMLElement) {
                customToggle.hidden = !isMultipleChoice;
            }

            answerFields.forEach((field) => {
                if (field instanceof HTMLElement) {
                    field.hidden = isMultipleChoice && !hasCustomAnswer;
                }
            });

            if (isMultipleChoice) {
                ensureMinimumOptions();
            }
        };

        addButton.addEventListener('click', () => {
            optionList.appendChild(buildOption(optionList.querySelectorAll('[data-qa-option-item]').length));
            renumberOptions();
        });

        optionList.addEventListener('click', (event) => {
            const target = event.target;

            if (!(target instanceof HTMLElement)) {
                return;
            }

            const removeButton = target.closest('[data-qa-option-remove]');

            if (!(removeButton instanceof HTMLElement)) {
                return;
            }

            const confirmMessage = removeButton.dataset.confirmMessage;

            if (confirmMessage && !window.confirm(confirmMessage)) {
                return;
            }

            const item = removeButton.closest('[data-qa-option-item]');

            if (item instanceof HTMLElement) {
                item.remove();
                ensureMinimumOptions();
            }
        });

        typeSelect.addEventListener('change', updateVisibility);

        if (customInput instanceof HTMLInputElement) {
            customInput.addEventListener('change', updateVisibility);
        }

        updateVisibility();
    });
}

function setupDocumentPageEditor() {
    const editors = Array.from(document.querySelectorAll('[data-document-pages-editor]'));

    editors.forEach((editor) => {
        if (!(editor instanceof HTMLElement)) {
            return;
        }

        const form = editor.closest('form');
        const addButton = form?.querySelector('[data-document-page-add]');
        const typeSelect = form?.querySelector('[data-document-type-select]');
        const removedPagesContainer = form?.querySelector('[data-document-removed-pages]');

        if (!(form instanceof HTMLFormElement) || !(addButton instanceof HTMLButtonElement)) {
            return;
        }

        const slugify = (value) =>
            value
                .toString()
                .normalize('NFKD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '')
                .replace(/-{2,}/g, '-');

        const updateDocumentMediaPlaceholder = (item) => {
            if (!(item instanceof HTMLElement)) {
                return;
            }

            const keyInput = item.querySelector('[data-document-media-key]');
            const placeholder = item.querySelector('[data-document-media-placeholder]');

            if (!(keyInput instanceof HTMLInputElement) || !(placeholder instanceof HTMLElement)) {
                return;
            }

            const mediaKey = slugify(keyInput.value) || 'example-key';
            placeholder.textContent = `{{media:${mediaKey}}}`;
        };

        const updateDocumentPageSlugPreview = (item) => {
            if (!(item instanceof HTMLElement)) {
                return;
            }

            const slugInput = item.querySelector('[data-document-page-slug-input]');
            const titleInput = item.querySelector('[data-document-page-title-id-input]');
            const preview = item.querySelector('[data-document-page-slug-preview]');

            if (!(slugInput instanceof HTMLInputElement) || !(preview instanceof HTMLElement)) {
                return;
            }

            const fallbackTitle = titleInput instanceof HTMLInputElement ? titleInput.value : '';
            preview.textContent = slugify(slugInput.value || fallbackTitle) || '-';
        };

        const updateDocumentPageSummary = (item) => {
            if (!(item instanceof HTMLElement)) {
                return;
            }

            const titleInput = item.querySelector('[data-document-page-title-id-input]');
            const slugPreview = item.querySelector('[data-document-page-slug-preview]');
            const statusSelect = item.querySelector('[data-document-page-status-select]');
            const titleSummary = item.querySelector('[data-document-page-summary-title]');
            const slugSummary = item.querySelector('[data-document-page-summary-slug]');
            const statusSummary = item.querySelector('[data-document-page-summary-status]');
            const mediaCountSummary = item.querySelector('[data-document-page-summary-media-count]');
            const mediaSuffixSummary = item.querySelector('[data-document-page-summary-media-suffix]');

            if (titleSummary instanceof HTMLElement) {
                titleSummary.textContent = titleInput instanceof HTMLInputElement && titleInput.value.trim() !== ''
                    ? titleInput.value.trim()
                    : 'Untitled page';
            }

            if (slugSummary instanceof HTMLElement) {
                slugSummary.textContent = slugPreview instanceof HTMLElement && slugPreview.textContent?.trim()
                    ? slugPreview.textContent.trim()
                    : '-';
            }

            if (statusSummary instanceof HTMLElement && statusSelect instanceof HTMLSelectElement) {
                statusSummary.textContent = statusSelect.value.charAt(0).toUpperCase() + statusSelect.value.slice(1);
            }

            if (mediaCountSummary instanceof HTMLElement) {
                const visibleMediaCount = Array.from(item.querySelectorAll('[data-document-media-item]'))
                    .filter((mediaItem) => mediaItem instanceof HTMLElement && !mediaItem.hidden)
                    .length;
                mediaCountSummary.textContent = `${visibleMediaCount}`;

                if (mediaSuffixSummary instanceof HTMLElement) {
                    mediaSuffixSummary.textContent = visibleMediaCount === 1 ? '' : 's';
                }
            }
        };

        const updateDocumentMediaSummary = (item) => {
            if (!(item instanceof HTMLElement)) {
                return;
            }

            const keyInput = item.querySelector('[data-document-media-key]');
            const captionInput = item.querySelector('[data-document-media-caption-input]');
            const existingSelect = item.querySelector('[data-document-media-existing-select]');
            const titleSummary = item.querySelector('[data-document-media-summary-title]');
            const keySummary = item.querySelector('[data-document-media-summary-key]');
            const captionSummary = item.querySelector('[data-document-media-summary-caption]');
            const keyText = keyInput instanceof HTMLInputElement ? slugify(keyInput.value).trim() : '';
            const captionText = captionInput instanceof HTMLInputElement ? captionInput.value.trim() : '';
            const selectedLabel = existingSelect instanceof HTMLSelectElement && existingSelect.value !== '' && existingSelect.selectedOptions[0]
                ? existingSelect.selectedOptions[0].textContent?.trim().replace(/\s+/g, ' ')
                : '';

            if (titleSummary instanceof HTMLElement) {
                titleSummary.textContent = keyText || captionText || selectedLabel || 'Untitled image';
            }

            if (keySummary instanceof HTMLElement) {
                keySummary.textContent = keyText || '-';
            }

            if (captionSummary instanceof HTMLElement) {
                captionSummary.textContent = captionText || selectedLabel || 'No caption';
            }
        };

        const updateDocumentMediaRowMode = (item) => {
            if (!(item instanceof HTMLElement) || item.hidden) {
                return;
            }

            const editorElement = item.closest('[data-document-media-editor]');
            const existingSelect = item.querySelector('[data-document-media-existing-select]');
            const newFields = Array.from(item.querySelectorAll('[data-document-media-new-field]'));
            const preview = item.querySelector('[data-document-media-selection-preview]');
            const previewMap = editorElement instanceof HTMLElement
                ? parsePreviewMap(editorElement.dataset.documentMediaPreviewMap)
                : {};
            const hasExistingSelection = existingSelect instanceof HTMLSelectElement && existingSelect.value !== '';

            newFields.forEach((field) => {
                if (!(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement)) {
                    return;
                }

                field.disabled = hasExistingSelection;
            });

            if (existingSelect instanceof HTMLSelectElement) {
                updateMediaSelectionPreview(preview, previewMap[existingSelect.value] ?? null);
            }

            updateDocumentMediaSummary(item);
        };

        const renumberMediaItems = (pageItem, pageIndex) => {
            if (!(pageItem instanceof HTMLElement)) {
                return;
            }

            const mediaItems = Array.from(pageItem.querySelectorAll('[data-document-media-item]'));

            mediaItems.forEach((mediaItem, mediaIndex) => {
                if (!(mediaItem instanceof HTMLElement)) {
                    return;
                }

                Array.from(mediaItem.querySelectorAll('[data-document-media-number]')).forEach((number) => {
                    if (number && !mediaItem.hidden) {
                        number.textContent = `${mediaIndex + 1}`;
                    }
                });

                Array.from(mediaItem.querySelectorAll('input, select')).forEach((field) => {
                    if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement)) {
                        return;
                    }

                    field.name = field.name
                        .replace(/pages\[\d+\]/, `pages[${pageIndex}]`)
                        .replace(/media\[\d+\]/, `media[${mediaIndex}]`);
                });

                updateDocumentMediaPlaceholder(mediaItem);
                updateDocumentMediaRowMode(mediaItem);
                updateDocumentMediaSummary(mediaItem);
            });
        };

        const renumberItems = () => {
            const items = Array.from(editor.querySelectorAll('[data-document-page-item]'));

            items.forEach((item, index) => {
                if (!(item instanceof HTMLElement)) {
                    return;
                }

                Array.from(item.querySelectorAll('[data-document-page-number]')).forEach((number) => {
                    number.textContent = `${index + 1}`;
                });

                Array.from(item.querySelectorAll('input, textarea, select')).forEach((field) => {
                    if (!(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement)) {
                        return;
                    }

                    field.name = field.name.replace(/pages\[\d+\]/, `pages[${index}]`);
                });

                renumberMediaItems(item, index);
                updateDocumentPageSlugPreview(item);
                updateDocumentPageSummary(item);
            });
        };

        const updateTypeVisibility = () => {
            if (!(typeSelect instanceof HTMLSelectElement)) {
                return;
            }

            const isSingle = typeSelect.value === 'single';

            Array.from(editor.querySelectorAll('[data-document-collection-only]')).forEach((element) => {
                if (element instanceof HTMLElement) {
                    element.hidden = isSingle;
                }
            });
        };

        addButton.addEventListener('click', () => {
            const nextIndex = editor.querySelectorAll('[data-document-page-item]').length;
            const mediaTemplate = editor.querySelector('[data-document-media-template]');
            const mediaTemplateHtml = mediaTemplate instanceof HTMLTemplateElement ? mediaTemplate.outerHTML : '';
            const mediaPreviewMap = editor.querySelector('[data-document-media-editor]')?.getAttribute('data-document-media-preview-map') || '{}';
            const wrapper = document.createElement('details');
            wrapper.className = 'card document-page-card document-collapse-card';
            wrapper.dataset.documentPageItem = '';
            wrapper.open = true;
            wrapper.innerHTML = `
                <summary class="document-collapse-summary">
                    <span class="document-summary-main">
                        <span class="document-summary-title">Page <span data-document-page-number>${nextIndex + 1}</span>: <span data-document-page-summary-title>Untitled page</span></span>
                        <span class="document-summary-meta">
                            Slug: <span data-document-page-summary-slug>-</span>
                            - <span data-document-page-summary-media-count>0</span> image<span data-document-page-summary-media-suffix>s</span>
                            - <span data-document-page-summary-status>Draft</span>
                        </span>
                    </span>
                </summary>
                <div class="collapse-body stack-form">
                    <div class="video-item-header">
                        <h2>Page <span data-document-page-number>${nextIndex + 1}</span></h2>
                        <button type="button" class="button-danger" data-document-page-remove data-confirm-message="Remove this page? Unsaved changes in this page will be lost.">Remove page</button>
                    </div>
                    <input type="hidden" name="pages[${nextIndex}][id]" value="">
                    <label>
                        <div class="law-meta">Page slug</div>
                        <input type="text" name="pages[${nextIndex}][slug]" value="" placeholder="Leave blank to generate from page ID title" data-document-page-slug-input>
                        <div class="nav-meta">Result: <span data-document-page-slug-preview>-</span></div>
                    </label>
                    <label>
                        <div class="law-meta">Page title (ID)</div>
                        <input type="text" name="pages[${nextIndex}][title_id]" value="" data-document-page-title-id-input>
                    </label>
                    <label>
                        <div class="law-meta">Page title (EN)</div>
                        <input type="text" name="pages[${nextIndex}][title_en]" value="">
                    </label>
                    <label>
                        <div class="law-meta">Body HTML (ID)</div>
                        <textarea name="pages[${nextIndex}][body_html_id]" rows="10"></textarea>
                    </label>
                    <label>
                        <div class="law-meta">Body HTML (EN)</div>
                        <textarea name="pages[${nextIndex}][body_html_en]" rows="10"></textarea>
                    </label>
                    <label data-document-collection-only>
                        <div class="law-meta">Sort order</div>
                        <input type="number" min="1" name="pages[${nextIndex}][sort_order]" value="${nextIndex + 1}">
                    </label>
                    <label>
                        <div class="law-meta">Page status</div>
                        <select name="pages[${nextIndex}][status]" data-document-page-status-select>
                            <option value="draft">Draft</option>
                            <option value="published">Published</option>
                        </select>
                    </label>
                    <div class="document-inline-media-editor" data-document-media-editor data-document-media-preview-map="{}">
                        <div class="video-item-header">
                            <div>
                                <h3>Inline media</h3>
                                <p class="nav-meta">Attach image assets to this page, then place them in the body with placeholders like <code>{{media:example-key}}</code>.</p>
                            </div>
                            <button type="button" data-document-media-add>Add image</button>
                        </div>
                        <div class="stack-form" data-document-media-list></div>
                        ${mediaTemplateHtml}
                    </div>
                </div>
            `;
            const mediaEditor = wrapper.querySelector('[data-document-media-editor]');
            if (mediaEditor instanceof HTMLElement) {
                mediaEditor.setAttribute('data-document-media-preview-map', mediaPreviewMap);
            }
            editor.appendChild(wrapper);
            renumberItems();
            updateTypeVisibility();
        });

        editor.addEventListener('click', (event) => {
            const target = event.target;

            if (!(target instanceof HTMLElement)) {
                return;
            }

            const addMediaButton = target.closest('[data-document-media-add]');
            if (addMediaButton instanceof HTMLElement) {
                const mediaEditor = addMediaButton.closest('[data-document-media-editor]');
                const pageItem = addMediaButton.closest('[data-document-page-item]');
                const list = mediaEditor?.querySelector('[data-document-media-list]');
                const template = mediaEditor?.querySelector('[data-document-media-template]');

                if (!(mediaEditor instanceof HTMLElement) || !(pageItem instanceof HTMLElement) || !(list instanceof HTMLElement) || !(template instanceof HTMLTemplateElement)) {
                    return;
                }

                const pageIndex = Array.from(editor.querySelectorAll('[data-document-page-item]')).indexOf(pageItem);
                const mediaIndex = list.querySelectorAll('[data-document-media-item]').length;
                const wrapper = document.createElement('details');
                wrapper.className = 'card document-media-card document-collapse-card';
                wrapper.dataset.documentMediaItem = '';
                wrapper.open = true;
                wrapper.innerHTML = template.innerHTML
                    .replace(/__PAGE_INDEX__/g, `${pageIndex}`)
                    .replace(/__MEDIA_INDEX__/g, `${mediaIndex}`)
                    .replace(/__NUMBER__/g, `${mediaIndex + 1}`);

                list.appendChild(wrapper);
                renumberItems();
                return;
            }

            const removeMediaButton = target.closest('[data-document-media-remove]');
            if (removeMediaButton instanceof HTMLElement) {
                const confirmMessage = removeMediaButton.dataset.confirmMessage;
                if (confirmMessage && !window.confirm(confirmMessage)) {
                    return;
                }

                const mediaItem = removeMediaButton.closest('[data-document-media-item]');

                if (!(mediaItem instanceof HTMLElement)) {
                    return;
                }

                const removeInput = mediaItem.querySelector('[data-document-media-remove-input]');

                if (mediaItem.dataset.documentMediaPivotId && removeInput instanceof HTMLInputElement) {
                    removeInput.value = '1';
                    mediaItem.hidden = true;
                } else {
                    mediaItem.remove();
                }

                renumberItems();
                return;
            }

            const removeButton = target.closest('[data-document-page-remove]');
            if (!(removeButton instanceof HTMLElement)) {
                return;
            }

            const confirmMessage = removeButton.dataset.confirmMessage;
            if (confirmMessage && !window.confirm(confirmMessage)) {
                return;
            }

            const item = removeButton.closest('[data-document-page-item]');
            if (!(item instanceof HTMLElement)) {
                return;
            }

            const existingPageId = item.dataset.documentPageId;
            if (existingPageId && removedPagesContainer instanceof HTMLElement) {
                const alreadyMarked = removedPagesContainer.querySelector(`input[value="${existingPageId}"]`);

                if (!alreadyMarked) {
                    const hiddenInput = document.createElement('input');
                    hiddenInput.type = 'hidden';
                    hiddenInput.name = 'remove_page_ids[]';
                    hiddenInput.value = existingPageId;
                    removedPagesContainer.appendChild(hiddenInput);
                }
            }

            item.remove();
            renumberItems();
        });

        editor.addEventListener('input', (event) => {
            const target = event.target;

            if (!(target instanceof HTMLElement)) {
                return;
            }

            if (target.closest('[data-document-page-slug-input]') || target.closest('[data-document-page-title-id-input]')) {
                const pageItem = target.closest('[data-document-page-item]');
                updateDocumentPageSlugPreview(pageItem);
                updateDocumentPageSummary(pageItem);
            }

            const keyInput = target.closest('[data-document-media-key]');

            if (keyInput instanceof HTMLInputElement) {
                const mediaItem = keyInput.closest('[data-document-media-item]');
                updateDocumentMediaPlaceholder(mediaItem);
                updateDocumentMediaSummary(mediaItem);
            }

            const captionInput = target.closest('[data-document-media-caption-input]');

            if (captionInput instanceof HTMLInputElement) {
                updateDocumentMediaSummary(captionInput.closest('[data-document-media-item]'));
            }
        });

        editor.addEventListener('change', (event) => {
            const target = event.target;

            if (!(target instanceof HTMLElement)) {
                return;
            }

            const existingSelect = target.closest('[data-document-media-existing-select]');

            if (existingSelect instanceof HTMLSelectElement) {
                updateDocumentMediaRowMode(existingSelect.closest('[data-document-media-item]'));
            }

            const statusSelect = target.closest('[data-document-page-status-select]');

            if (statusSelect instanceof HTMLSelectElement) {
                updateDocumentPageSummary(statusSelect.closest('[data-document-page-item]'));
            }
        });

        if (typeSelect instanceof HTMLSelectElement) {
            typeSelect.addEventListener('change', updateTypeVisibility);
            updateTypeVisibility();
        }

        renumberItems();
    });
}
