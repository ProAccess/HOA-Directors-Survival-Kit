(function (global) {
    'use strict';

    const owners = new WeakMap();

    class HOACoverEditor {
        constructor() {
            this.root = null;
            this.listeners = [];
            this.observer = null;
            this.accentApplyTimer = null;
            this.assetExistenceCache = new Map();
            this.templateCache = new Map();
            this.svgCache = new Map();
            this.tintedSvgCache = new Map();
            // Called when the design's saved status may have changed: every assignment to state.dirty (even to its
            // current value), reset, bind, and each preview render, which ends every load, edit, undo, and clear.
            // Listeners such as the Save buttons recompute from the current state each time.
            this.onStateChanged = null;
            this.reset();
        }

        static createState() {
            return {
                outputRasterUrl: '',
                outputRasterPngUrl: '',
                outputRasterJpgUrl: '',
                outputPath: '',
                outputPdf: '',
                outputPdfPath: '',
                elements: [],
                selectedIds: [],
                aspectLocked: true,
                seededFromSvg: false,
                colorMode: 'fill',
                photoHref: '',
                photoLocalPath: '',
                photoId: '',
                photoSwapCache: null,
                exportFormat: 'jpeg-high',
                exportQuality: null,
                previewZoom: 1,
                lastPreviewUrl: '',
                lastPreviewName: '',
                authorOmitBylinePermission: false,
                dirty: false
            };
        }

        bind(root) {
            if (!root || typeof root.querySelectorAll !== 'function') {
                throw new TypeError('Cover editor requires a DOM root.');
            }
            if (owners.has(root) && owners.get(root) !== this) {
                throw new Error('Cover editor root already belongs to another editor.');
            }
            this.unbind();
            this.root = root;
            owners.set(root, this);
            this.notifyStateChanged();
            if (root.parentNode && global.MutationObserver) {
                this.observer = new global.MutationObserver(() => {
                    if (this.root === root && !root.isConnected) this.unbind();
                });
                for (let parent = root.parentNode; parent; parent = parent.parentNode) {
                    this.observer.observe(parent, { childList: true });
                }
            }
        }

        listen(target, type, listener, options) {
            if (this.listeners.some(entry => entry.target === target && entry.type === type &&
                entry.listener === listener && entry.options === options)) return;
            target.addEventListener(type, listener, options);
            this.listeners.push({
                target, type, listener, options,
                remove: () => target.removeEventListener(type, listener, options)
            });
        }

        unbind() {
            this.cancelAccentUpdate();
            this.listeners.forEach(entry => entry.remove());
            this.listeners = [];
            if (this.observer) this.observer.disconnect();
            this.observer = null;
            if (this.root) owners.delete(this.root);
            this.drag.bound = false;
            this.drag.active = false;
            this.root = null;
        }

        static forElement(element) {
            for (let node = element; node; node = node.parentNode) {
                const editor = owners.get(node);
                if (editor) return editor;
            }
            throw new Error('Cover control is not inside a bound editor.');
        }

        sessionGuard() {
            const state = this.state;
            const root = this.root;
            const previewVersion = this.previewVersion;
            return () => this.state === state && this.root === root && this.previewVersion === previewVersion;
        }

        element(id) {
            if (!this.root) return null;
            if (this.root.id === id) return this.root;
            // The root may be a detached editor; do not resolve another editor's IDs.
            return Array.from(this.root.querySelectorAll('[id]')).find(element =>
                element.id === id || element.getAttribute?.('data-cover-control') === id) || null;
        }

        reset() {
            this.cancelAccentUpdate();
            this.previewObjectUrls?.forEach(url => global.URL.revokeObjectURL(url));
            this.previewObjectUrls = new Set();
            const state = HOACoverEditor.createState();
            let dirty = false;
            Object.defineProperty(state, 'dirty', {
                enumerable: true,
                configurable: true,
                get: () => dirty,
                set: value => {
                    dirty = !!value;
                    if (this.state === state) this.notifyStateChanged();
                }
            });
            this.state = state;
            this.currentTemplate = '';
            this.savedTemplate = '';
            this.previewCleared = false;
            this.previewVersion = 0;
            this.elementListCollapsed = false;
            // The element a Shift-click range in the Elements list extends from (the last plain or Command click).
            this.selectionAnchor = null;
            this.templateSource = null;
            this.colorsAdjusted = false;
            this.hueAdjusted = false;
            this.originalSvgText = '';
            this.savedDesigns = { document: null, template: null };
            this.initializingCover = false;
            this.drag = {
                active: false, id: null, mode: 'move', startX: 0, startY: 0,
                origX: 0, origY: 0, origW: 0, origH: 0, moved: false
            };
            this.listDrag = { id: null, targetId: null };
            this.resetHistory();
            this.assetExistenceCache.clear();
            this.templateCache.clear();
            this.svgCache.clear();
            this.tintedSvgCache.clear();
            this.notifyStateChanged();
        }

        notifyStateChanged() {
            if (typeof this.onStateChanged !== 'function') return;
            try {
                this.onStateChanged(this);
            } catch (error) {
                global.console?.warn('Cover editor dirty listener failed', error);
            }

        }

        designSignature() {
            const elements = (this.state.elements || []).map(element => {
                const el = { ...element };
                if (!Number.isFinite(el.baseWidth) || el.baseWidth <= 0) el.baseWidth = Number(el.width) || 1;
                if (!Number.isFinite(el.baseHeight) || el.baseHeight <= 0) el.baseHeight = Number(el.height) || 1;
                if (!Number.isFinite(el.rotation)) el.rotation = 0;
                if (!Number.isFinite(el.scale) || el.scale <= 0) el.scale = (Number(el.width) || el.baseWidth) / el.baseWidth;
                return Object.fromEntries(Object.entries(el).sort(([a], [b]) => a.localeCompare(b)));
            });
            return JSON.stringify({
                elements,
                artwork: this.originalSvgText || this.state.background?.dataUrl || '',
                omitByline: !!this.state.authorOmitBylinePermission
            });
        }

        markDesignSaved(destination, signature = this.designSignature()) {
            if (!Object.hasOwn(this.savedDesigns, destination)) throw new Error('Unknown cover save destination.');
            this.savedDesigns[destination] = signature;
            if (destination === 'document') this.state.dirty = this.designSignature() !== signature;
            this.notifyStateChanged();
        }

        cancelAccentUpdate() {
            if (this.accentApplyTimer !== null) {
                global.clearTimeout(this.accentApplyTimer);
                this.accentApplyTimer = null;
            }
        }

        scheduleAccentUpdate(callback, delay) {
            this.cancelAccentUpdate();
            this.accentApplyTimer = global.setTimeout(() => {
                this.accentApplyTimer = null;
                callback();
            }, delay);
        }

        resetHistory() {
            this.history = [];
            this.historyIndex = -1;
        }

        captureState() {
            return {
                elements: JSON.parse(JSON.stringify(this.state.elements || [])),
                selectedIds: Array.isArray(this.state.selectedIds) ? [...this.state.selectedIds] : [],
                selectedId: this.state.selectedId || '',
                background: this.state.background || null,
                aspectLocked: this.state.aspectLocked,
                currentCoverTemplate: this.currentTemplate,
                lastSavedCoverTemplate: this.savedTemplate,
                colorMode: this.state.colorMode || 'fill'
            };
        }

        pushHistory() {
            this.state.dirty = true;
            const snapshot = this.captureState();
            if (this.historyIndex < this.history.length - 1) {
                this.history = this.history.slice(0, this.historyIndex + 1);
            }
            const last = this.history[this.history.length - 1];
            if (!last || JSON.stringify(last) !== JSON.stringify(snapshot)) {
                this.history.push(snapshot);
                if (this.history.length > 50) this.history.shift();
            }
            this.historyIndex = this.history.length - 1;
        }

        restoreState(index, normalizeElements) {
            if (index < 0 || index >= this.history.length) return false;
            const snapshot = this.history[index];
            this.historyIndex = index;
            this.state.elements = normalizeElements(JSON.parse(JSON.stringify(snapshot.elements || [])));
            this.state.selectedIds = [...(snapshot.selectedIds || [])];
            this.state.selectedId = snapshot.selectedId || snapshot.selectedIds?.[0] || '';
            this.state.background = snapshot.background || this.state.background || null;
            this.state.colorMode = snapshot.colorMode || 'fill';
            this.state.aspectLocked = !!snapshot.aspectLocked;
            this.currentTemplate = snapshot.currentCoverTemplate || this.currentTemplate;
            this.savedTemplate = snapshot.lastSavedCoverTemplate || this.savedTemplate;
            this.state.dirty = index > 0;
            return true;
        }

        dispose() {
            this.unbind();
            this.reset();
        }
    }

    global.HOACoverEditor = HOACoverEditor;
})(globalThis);
