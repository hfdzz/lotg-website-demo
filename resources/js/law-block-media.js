export const mediaBlockTypes = {
    image: { library: 'image', upload: 'Upload images', accept: '.jpg,.jpeg,.png,.gif,.bmp,.webp,.avif' },
    video_group: { library: 'video', link: 'Add YouTube link', url: 'YouTube URL' },
    resource_list: { upload: 'Upload files', accept: '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.jpg,.jpeg,.png,.gif,.webp,.avif', link: 'Add resource link', url: 'Resource URL' },
};

export function setupLawBlockMedia(form, currentBlock, savedBlocks, onChange) {
    const find = (name) => form.querySelector(`[data-law-media-${name}]`);
    const library = JSON.parse(find('library').value);
    const attached = Object.values(JSON.parse(form.querySelector('[data-law-attached-media]').value));
    const knownAssets = new Map([...library, ...attached].map((asset) => [Number(asset.asset_id), asset]));
    const uploads = new Map();
    const fileInput = find('file');
    const panel = find('panel');
    const template = find('template');
    const picker = find('select');
    let uploadNumber = Date.now();
    let replacementKey;
    let lastBlock;

    const setStatus = (message = '') => {
        const status = find('status');
        status.textContent = message;
        status.hidden = !message;
    };

    const chooseFiles = (key = null) => {
        replacementKey = key;
        fileInput.multiple = !key;
        fileInput.value = '';
        fileInput.click();
    };

    const render = () => {
        const block = currentBlock();
        const settings = mediaBlockTypes[block?.type];
        panel.hidden = !settings;
        if (!settings) return;

        if (lastBlock !== block.key) setStatus();
        lastBlock = block.key;
        const items = block.media ?? [];
        const existing = savedBlocks.get(block.key)?.media ?? [];
        const attachedIds = new Set(items.filter((item) => item.asset_id).map((item) => Number(item.asset_id)));
        const choices = library.filter((asset) => asset.asset_type === settings.library && !attachedIds.has(Number(asset.asset_id)));

        find('empty').hidden = items.length > 0;
        find('picker').hidden = !settings.library;
        picker.replaceChildren(new Option(choices.length ? 'Select media' : 'No more media available', ''));
        choices.forEach((asset) => picker.add(new Option(asset.label, asset.asset_id)));
        find('attach').disabled = true;
        find('upload').hidden = !settings.upload;
        find('upload').textContent = settings.upload ?? '';
        fileInput.accept = settings.accept ?? '';
        find('link').hidden = !settings.link;
        find('link').textContent = settings.link ?? '';

        const rows = items.map((item, index) => {
            const row = template.content.firstElementChild.cloneNode(true);
            const field = (name) => row.querySelector(`[data-law-media-${name}]`);
            const asset = knownAssets.get(Number(item.asset_id));
            const upload = uploads.get(item.file_key);
            const urlItem = !item.asset_id && !item.file_key;
            const image = asset?.image ?? upload?.preview;
            field('name').textContent = asset?.label ?? upload?.file.name ?? (item.file_key ? 'File needs to be selected again' : settings.url);
            field('kind').textContent = asset ? [asset.kind, asset.credit].filter(Boolean).join(' · ') : (item.file_key ? 'Upload' : 'Link');
            if (image) {
                field('image').src = image;
                field('image').hidden = false;
            }

            const move = (delta) => {
                [items[index], items[index + delta]] = [items[index + delta], items[index]];
                changed();
                const moved = find('list').children[index + delta];
                const direction = moved.querySelector(delta < 0 ? '[data-law-media-up]' : '[data-law-media-down]');
                (direction.disabled ? moved.querySelector('[data-law-media-remove]') : direction).focus();
            };
            field('up').disabled = index === 0;
            field('down').disabled = index === items.length - 1;
            field('up').addEventListener('click', () => move(-1));
            field('down').addEventListener('click', () => move(1));
            field('remove').addEventListener('click', () => {
                discardUpload(item.file_key);
                items.splice(index, 1);
                changed();
                find('heading').focus();
            });
            field('reselect').hidden = !item.file_key || Boolean(upload);
            field('reselect').addEventListener('click', () => chooseFiles(item.file_key));

            field('url-field').hidden = !urlItem;
            if (urlItem) {
                field('url-label').textContent = settings.url;
                field('url').value = item.url ?? '';
                field('url').addEventListener('input', (event) => { item.url = event.target.value.trim(); });
            }

            const canEdit = !item.asset_id || (asset?.editable && existing.some((entry) => Number(entry.asset_id) === Number(item.asset_id)));
            field('metadata').hidden = !canEdit;
            field('metadata').open = Boolean(item.metadata);
            if (canEdit) {
                const caption = field('caption');
                const credit = field('credit');
                caption.value = (item.metadata ?? (asset || item)).caption ?? '';
                credit.value = (item.metadata ?? (asset || item)).credit ?? '';
                const updateMetadata = () => {
                    const values = { caption: caption.value.trim() || null, credit: credit.value.trim() || null };
                    if (!item.asset_id) Object.assign(item, values);
                    else if (values.caption === (asset.caption ?? null) && values.credit === (asset.credit ?? null)) delete item.metadata;
                    else item.metadata = values;
                };
                caption.addEventListener('input', updateMetadata);
                credit.addEventListener('input', updateMetadata);
            }
            return row;
        });
        find('list').replaceChildren(...rows);
    };

    const changed = () => {
        setStatus();
        render();
        onChange();
    };

    function discardUpload(key) {
        const upload = uploads.get(key);
        if (upload?.preview) URL.revokeObjectURL(upload.preview);
        uploads.delete(key);
    }

    picker.addEventListener('change', () => { find('attach').disabled = !picker.value; });
    find('attach').addEventListener('click', () => {
        if (!picker.value) return;
        (currentBlock().media ??= []).push({ asset_id: Number(picker.value) });
        changed();
        picker.focus();
    });
    find('upload').addEventListener('click', () => chooseFiles());
    find('link').addEventListener('click', () => {
        (currentBlock().media ??= []).push({ url: '' });
        changed();
        find('list').lastElementChild.querySelector('[data-law-media-url]').focus();
    });
    fileInput.addEventListener('change', () => {
        const block = currentBlock();
        for (const file of fileInput.files) {
            const key = replacementKey || `upload-${++uploadNumber}`;
            discardUpload(key);
            uploads.set(key, { file, preview: block.type === 'image' ? URL.createObjectURL(file) : null });
            if (!replacementKey) (block.media ??= []).push({ file_key: key });
        }
        changed();
    });

    return {
        render,
        setStatus,
        discard(block) {
            block.media?.forEach((item) => discardUpload(item.file_key));
        },
        incomplete(blocks) {
            for (const block of blocks) {
                for (const item of block.media ?? []) {
                    if (item.file_key && !uploads.has(item.file_key)) return { block, message: 'Choose the missing upload file to save this block.' };
                    if (!item.asset_id && !item.file_key && !item.url) return { block, message: 'Enter a URL for the added link or remove it.' };
                }
            }
            return null;
        },
        appendFiles(formData, blocks) {
            for (const block of blocks) {
                for (const item of block.media ?? []) {
                    const upload = uploads.get(item.file_key);
                    if (upload) formData.append(`media_files[${item.file_key}]`, upload.file);
                }
            }
        },
    };
}
