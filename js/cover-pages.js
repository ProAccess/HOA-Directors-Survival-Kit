(function (global) {
    'use strict';

    class HOACoverPages {
        static pages(yaml) {
            const pages = yaml.cover_pages;
            if (pages === undefined) return [];
            if (!Array.isArray(pages)) throw new Error('Cover pages must be an ordered list.');
            const ids = new Set();
            for (const page of pages) {
                if (!page || typeof page !== 'object' || Array.isArray(page) ||
                    typeof page.id !== 'string' || !page.id || ids.has(page.id)) {
                    throw new Error('Each supplemental cover page must have a unique ID.');
                }
                ids.add(page.id);
            }
            return pages;
        }

        static readBack(yaml) {
            if (yaml.cover_back_enabled !== undefined && typeof yaml.cover_back_enabled !== 'boolean') {
                throw new Error('Include cover back must be true or false.');
            }
            const page = this.pages(yaml).find(page => page.id === 'back');
            if (page && (typeof page.template !== 'string' || !Array.isArray(page.elements))) {
                throw new Error('The saved cover back requires a template and an element list.');
            }
            if (yaml.cover_back_enabled === true && !page) {
                throw new Error('Include cover back is enabled, but its saved design is missing.');
            }
            return page ? JSON.parse(JSON.stringify(page)) : null;
        }

        static snapshot(editor, previous = {}) {
            const elements = JSON.parse(JSON.stringify(editor.state.elements || []));
            elements.forEach(element => { delete element.tintedImagePath; });
            return {
                ...previous,
                id: 'back',
                template: editor.currentTemplate || '',
                elements,
                photo_href: editor.state.photoHref || '',
                photo_path: editor.state.photoLocalPath || '',
                photo_id: editor.state.photoId || '',
                aspect_locked: editor.state.aspectLocked,
                author_omit_byline_permission: !!editor.state.authorOmitBylinePermission,
                export_format: editor.state.exportFormat
            };
        }

        static saveBack(yaml, editor, enabled) {
            const previous = this.readBack(yaml);
            if (enabled && !editor.currentTemplate) {
                throw new Error('Select a cover-back template, or uncheck Include cover back.');
            }
            if (enabled && (!editor.state.background?.dataUrl || editor.state.loadError)) {
                throw new Error('The cover back has not loaded successfully. Select its template again before saving.');
            }
            if (!enabled && previous && (editor.state.loadError ||
                (!editor.state.background?.dataUrl && editor.currentTemplate === previous.template))) {
                yaml.cover_back_enabled = false;
                return;
            }
            if (editor.currentTemplate && !editor.state.background?.dataUrl) {
                throw new Error('Wait for the cover-back template to finish loading before saving.');
            }
            if (!previous && !enabled && !editor.currentTemplate) return;
            const pages = this.pages(yaml).map(page => JSON.parse(JSON.stringify(page)));
            const page = this.snapshot(editor, previous || {});
            const designChanged = Object.keys(this.snapshot(editor)).some(key =>
                JSON.stringify(page[key]) !== JSON.stringify(previous?.[key]));
            if (designChanged) {
                Object.keys(page).filter(key => key.startsWith('output_')).forEach(key => { delete page[key]; });
            }
            const index = pages.findIndex(page => page.id === 'back');
            if (index < 0) pages.push(page);
            else pages[index] = page;
            yaml.cover_pages = pages;
            yaml.cover_back_enabled = enabled;
        }
    }

    global.HOACoverPages = HOACoverPages;
})(globalThis);
