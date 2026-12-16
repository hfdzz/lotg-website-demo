import { mediaBlockTypes, setupLawBlockMedia } from './law-block-media';

const languages = ['id', 'en'];
const typeLabels = { section: 'Section', rich_text: 'Text', image: 'Images', video_group: 'Videos', resource_list: 'Resources' };

function blankBlock(key, type, parent = null) {
    return { key, type, parent, id_title: '', id_body: '', id_format: 'markdown', en_title: '', en_body: '', en_format: 'markdown' };
}

function readOutline(input) {
    try {
        const blocks = JSON.parse(input.value);
        return Array.isArray(blocks) && blocks.every((block) => block && typeof block.key === 'string') ? blocks : null;
    } catch {
        return null;
    }
}

function outlineOrder(blocks) {
    const children = new Map();
    for (const block of blocks) {
        const siblings = children.get(block.parent) ?? [];
        siblings.push(block);
        children.set(block.parent, siblings);
    }

    const visited = new Set();
    const ordered = [];
    const visit = (siblings, depth, sectionPath) => {
        let sectionIndex = 0;
        for (const block of siblings) {
            if (visited.has(block.key)) continue;
            visited.add(block.key);
            const path = block.type === 'section' ? [...sectionPath, ++sectionIndex] : sectionPath;
            const descendants = children.get(block.key) ?? [];
            ordered.push({ block, depth, path, hasChildren: descendants.length > 0 });
            visit(descendants, depth + 1, path);
        }
    };
    visit(children.get(null) ?? [], 0, []);
    return ordered;
}

function label(block) {
    return block.id_title || block.en_title || typeLabels[block.type] || 'Content';
}

function textFromHtml(html) {
    const template = document.createElement('template');
    template.innerHTML = html;
    template.content.querySelectorAll('script, style').forEach((element) => element.remove());
    template.content.querySelectorAll('p, li, h1, h2, h3, h4, h5, h6, br').forEach((element) => element.after('\n'));
    return template.content.textContent.trim();
}

function applyImport(raw, blocks, makeKey) {
    const draft = JSON.parse(raw.trim().replace(/^```(?:json)?\s*\n/i, '').replace(/\n```\s*$/, ''));
    if (!draft || !Array.isArray(draft.sections)) throw new Error('Include a sections array in the JSON.');

    const next = blocks.map((block) => ({ ...block }));
    const byKey = new Map(next.map((block) => [block.key, block]));
    const imported = new Set();
    const updated = new Set();
    let added = 0;

    const readText = (translations, language, field, maxLength) => {
        const value = translations?.[language]?.[field];
        if (value === undefined) return undefined;
        if (typeof value !== 'string' || value.length > maxLength) {
            throw new Error(`${language}.${field} must be text${Number.isFinite(maxLength) ? ` up to ${maxLength} characters` : ''}.`);
        }
        return value;
    };

    const visit = (sections, parent = null) => {
        for (const section of sections) {
            if (!section || typeof section !== 'object' || Array.isArray(section)) throw new Error('Each section must be a JSON object.');
            let block = byKey.get(section.key);
            if (section.key !== undefined) {
                if (!block || imported.has(section.key)) throw new Error(`Unknown or repeated block key: ${section.key}.`);
                imported.add(section.key);
            } else {
                const type = section.type ?? 'section';
                if (!['section', 'rich_text'].includes(type)) throw new Error('New blocks must use section or rich_text.');
                block = blankBlock(makeKey(), type, parent);
                next.push(block);
                added++;
            }

            for (const code of languages) {
                const title = readText(section, code, 'title', 255);
                const body = readText(section, code, 'body', Infinity);
                if (section.key && (title !== undefined || body !== undefined)) updated.add(block.key);
                if (title !== undefined) block[`${code}_title`] = title;
                if (body !== undefined) {
                    block[`${code}_body`] = body;
                    block[`${code}_format`] = 'markdown';
                }
            }

            if (section.children !== undefined) {
                if (!Array.isArray(section.children)) throw new Error('Children must be an array.');
                visit(section.children, block.key);
            }
        }
    };

    visit(draft.sections);
    const fields = {};
    for (const code of languages) {
        for (const field of ['title', 'subtitle', 'description']) {
            const value = readText(draft, code, field, field === 'description' ? Infinity : 255);
            if (value !== undefined) fields[`${field === 'description' ? 'description_text' : field}_${code}`] = value;
        }
    }
    if (draft.law_number !== undefined) {
        if (typeof draft.law_number !== 'string' || draft.law_number.length > 20) throw new Error('law_number must be text up to 20 characters.');
        fields.law_number = draft.law_number;
    }

    return { next, fields, added, updated };
}

export function setupWholeLawEditor() {
    const form = document.querySelector('[data-whole-law-editor]');
    if (!form) return;

    const find = (name) => form.querySelector(`[data-law-${name}]`);
    const outlineInput = form.elements.outline;
    const baseline = readOutline(form.querySelector('[data-whole-law-baseline]')) ?? [];
    const savedBlocks = new Map(baseline.map((block) => [block.key, block]));
    const submitted = readOutline(outlineInput);
    let blocks = submitted && outlineOrder(submitted).length === submitted.length ? submitted : baseline;
    let selected = outlineOrder(blocks)[0]?.block.key;
    let nextNumber = 1;
    const updatedBlocks = new Set();
    const collapsed = new Set();

    const fields = Array.from(form.querySelectorAll('[data-law-field]'));
    const preview = find('preview-content');
    const parentSelect = find('parent');
    const current = () => blocks.find((block) => block.key === selected);
    const outlineNumber = (path) => [form.elements.law_number.value.trim(), ...path].filter(Boolean).join('.');
    const makeKey = () => {
        while (blocks.some((block) => block.key === `new-${nextNumber}`)) nextNumber++;
        return `new-${nextNumber++}`;
    };
    const siblingsOf = (block) => blocks.filter((item) => item.parent === block.parent);

    const isDescendant = (candidate, ancestor) => {
        const byKey = new Map(blocks.map((item) => [item.key, item]));
        for (let key = candidate.parent; key; key = byKey.get(key)?.parent) {
            if (key === ancestor.key) return true;
        }
        return false;
    };

    const hidePreview = () => {
        preview.hidden = true;
        find('preview').textContent = 'Preview law';
    };

    const refreshOutline = () => {
        const list = document.createElement('ul');
        const lists = new Map([[null, list]]);
        for (const { block, depth, path, hasChildren } of outlineOrder(blocks)) {
            const parentList = lists.get(block.parent);
            if (!parentList) continue;
            const item = document.createElement('li');
            if (depth >= 5) item.classList.add('whole-law-outline-deep');
            const row = document.createElement('div');
            row.className = 'whole-law-outline-row';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'whole-law-outline-item';
            const number = block.type === 'section' ? `${outlineNumber(path)} ` : '';
            const title = document.createElement('span');
            title.textContent = number + label(block);
            const detail = document.createElement('small');
            const note = !savedBlocks.has(block.key) ? 'New' : updatedBlocks.has(block.key) ? 'Updated' : '';
            const count = block.media?.length ?? 0;
            detail.textContent = [typeLabels[block.type], count ? `${count} attached` : '', note].filter(Boolean).join(' · ');
            button.append(title, detail);
            if (block.key === selected) button.setAttribute('aria-current', 'true');
            button.addEventListener('click', () => {
                selected = block.key;
                render();
                find('block-title').focus();
            });

            const toggle = document.createElement(hasChildren ? 'button' : 'span');
            if (hasChildren) {
                toggle.type = 'button';
                toggle.className = 'whole-law-outline-toggle';
                toggle.dataset.lawBranch = block.key;
                const expanded = !collapsed.has(block.key);
                toggle.setAttribute('aria-expanded', expanded.toString());
                toggle.setAttribute('aria-label', `${expanded ? 'Collapse' : 'Expand'} ${title.textContent}`);
                toggle.append(document.createElement('span'));
                toggle.addEventListener('click', () => {
                    if (expanded) collapsed.add(block.key);
                    else collapsed.delete(block.key);
                    refreshOutline();
                    find('outline').querySelector(`[data-law-branch="${CSS.escape(block.key)}"]`)?.focus();
                });

                if (expanded) lists.set(block.key, document.createElement('ul'));
            }
            row.append(toggle, button);
            item.append(row);
            if (lists.has(block.key)) item.append(lists.get(block.key));
            parentList.append(item);
        }
        find('outline').replaceChildren(list);
    };

    const media = setupLawBlockMedia(form, current, savedBlocks, () => {
        refreshOutline();
        hidePreview();
    });

    const reveal = (block) => {
        const byKey = new Map(blocks.map((item) => [item.key, item]));
        const parts = [];
        for (let parent = byKey.get(block.parent); parent; parent = byKey.get(parent.parent)) {
            collapsed.delete(parent.key);
            parts.unshift(label(parent));
        }
        return parts;
    };

    const render = () => {
        const block = current();
        const ancestors = block ? reveal(block) : [];
        refreshOutline();
        find('empty').hidden = Boolean(block);
        find('block-fields').hidden = !block;
        find('block-title').textContent = block ? label(block) : 'Content';
        find('path').textContent = ancestors.join(' / ');
        find('path').hidden = ancestors.length === 0;
        find('add-child').hidden = block?.type !== 'section';
        media.render();
        if (!block) return;

        for (const input of fields) input.value = block[input.dataset.lawField] ?? '';
        for (const code of languages) {
            form.querySelector(`[data-law-body-label="${code}"]`).textContent = `Body (${block[`${code}_format`] === 'html' ? 'HTML' : 'Markdown'})`;
        }

        parentSelect.replaceChildren(new Option('Top level', ''));
        for (const { block: option, path } of outlineOrder(blocks)) {
            if (option.key === selected || isDescendant(option, block)) continue;
            if (option.type === 'section' || option.key === block.parent) {
                const prefix = option.type === 'section' ? `${outlineNumber(path)} ` : '';
                parentSelect.add(new Option(prefix + label(option), option.key));
            }
        }
        parentSelect.value = block.parent ?? '';
        const siblings = siblingsOf(block);
        form.querySelector('[data-law-move="-1"]').disabled = siblings[0] === block;
        form.querySelector('[data-law-move="1"]').disabled = siblings.at(-1) === block;
        find('remove').hidden = savedBlocks.has(block.key);

        const original = savedBlocks.get(block.key);
        find('block-settings').hidden = !original;
        if (original) {
            find('block-link').href = original.manage_url;
        }
    };

    const add = (type, parent = null) => {
        selected = makeKey();
        blocks.push(blankBlock(selected, type, parent));
        hidePreview();
        render();
        if (mediaBlockTypes[type]) find('media-heading').focus();
        else fields[0].focus();
    };

    find('add').addEventListener('click', () => add(find('add-type').value));
    find('add-child').addEventListener('click', () => add(find('add-type').value, selected));
    for (const button of form.querySelectorAll('[data-law-move]')) {
        button.addEventListener('click', () => {
            const block = current();
            const siblings = siblingsOf(block);
            const other = siblings[siblings.indexOf(block) + Number(button.dataset.lawMove)];
            if (!other) return;
            const first = blocks.indexOf(block);
            const second = blocks.indexOf(other);
            [blocks[first], blocks[second]] = [blocks[second], blocks[first]];
            hidePreview();
            render();
        });
    }
    parentSelect.addEventListener('change', () => {
        const block = current();
        block.parent = parentSelect.value || null;
        blocks = [...blocks.filter((item) => item !== block), block];
        hidePreview();
        render();
    });
    find('remove').addEventListener('click', () => {
        const block = current();
        if (savedBlocks.has(block.key)) return;
        media.discard(block);
        blocks = blocks.filter((item) => item !== block);
        for (const child of blocks.filter((item) => item.parent === block.key)) child.parent = block.parent;
        selected = block.parent ?? outlineOrder(blocks)[0]?.block.key;
        hidePreview();
        render();
    });
    for (const input of fields) {
        input.addEventListener('input', () => {
            const block = current();
            block[input.dataset.lawField] = input.value;
            if (input.dataset.lawField.endsWith('_title')) {
                find('block-title').textContent = label(block);
                refreshOutline();
            }
        });
    }
    form.addEventListener('input', hidePreview);
    form.elements.law_number.addEventListener('input', refreshOutline);

    find('copy-prompt').addEventListener('click', async () => {
        const context = outlineOrder(blocks).map(({ block }) => ({ key: block.key, parent: block.parent, title: label(block) }));
        const prompt = `Use only the Laws of the Game source text or official amendment I supply below. Preserve wording and order. Omit any language I did not supply. Return only JSON using this structure (omit unused fields):\n${JSON.stringify({
            law_number: '12', id: { title: 'Law title in Indonesian' }, en: { title: 'Law title in English' },
            sections: [{ type: 'section', en: { title: 'Section title', body: 'Body in Markdown' }, children: [] }],
        }, null, 2)}\nFor an amendment, include a section's key only to edit the matching block and omit unchanged fields, including the law number. A new section can go in the children of a matching block. Current outline: ${JSON.stringify(context)}\n\nSource or amendment:\n`;
        try {
            await navigator.clipboard.writeText(prompt);
            find('import-status').textContent = 'Prompt copied.';
        } catch {
            find('paste').value = prompt;
            find('paste').select();
            find('import-status').textContent = 'Copy the selected prompt, then replace it with the returned JSON.';
        }
    });

    find('import').addEventListener('click', () => {
        const status = find('import-status');
        try {
            const { next, fields: lawFields, added, updated } = applyImport(find('paste').value, blocks, makeKey);
            blocks = next;
            for (const [name, value] of Object.entries(lawFields)) form.elements.namedItem(name).value = value;
            for (const key of updated) updatedBlocks.add(key);
            selected = updated.values().next().value ?? outlineOrder(blocks)[0]?.block.key;
            find('paste').value = '';
            status.textContent = `Loaded ${added} new and ${updated.size} updated blocks. Review the draft before saving.`;
            hidePreview();
            render();
        } catch (error) {
            status.textContent = error instanceof SyntaxError ? 'Paste valid JSON from ChatGPT.' : error.message;
        }
    });

    find('preview').addEventListener('click', () => {
        if (!preview.hidden) {
            hidePreview();
            return;
        }

        const columns = document.createElement('div');
        columns.className = 'whole-law-languages';
        for (const code of languages) {
            const column = document.createElement('section');
            const title = document.createElement('h2');
            title.textContent = form.elements[`title_${code}`].value || (code === 'id' ? 'Indonesian' : 'English');
            const description = document.createElement('p');
            description.textContent = form.elements[`description_text_${code}`].value;
            column.append(title, description);

            for (const { block, depth } of outlineOrder(blocks)) {
                const heading = document.createElement(`h${Math.min(depth + 3, 6)}`);
                const body = document.createElement('p');
                heading.textContent = block[`${code}_title`] || typeLabels[block.type] || 'Content';
                const content = block[`${code}_body`] ?? '';
                body.textContent = block[`${code}_format`] === 'html' ? textFromHtml(content) : content;
                column.append(heading, body);
            }
            columns.append(column);
        }
        preview.replaceChildren(columns);
        preview.hidden = false;
        find('preview').textContent = 'Hide preview';
    });

    form.addEventListener('submit', (event) => {
        const missing = media.incomplete(blocks);
        if (missing) {
            event.preventDefault();
            selected = missing.block.key;
            render();
            media.setStatus(missing.message);
            find('media-heading').focus();
            return;
        }
        if (form.dataset.live === 'true' && !window.confirm('Apply these changes to the published law now?')) {
            event.preventDefault();
            return;
        }
        outlineInput.value = JSON.stringify(blocks);
    });
    form.addEventListener('formdata', (event) => media.appendFiles(event.formData, blocks));
    render();
    find('save').disabled = false;
}
