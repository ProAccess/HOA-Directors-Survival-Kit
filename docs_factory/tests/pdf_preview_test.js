const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/pdf_preview.html'), 'utf8');
const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];

async function viewer(file, fail = false) {
    const nodes = new Map();
    const events = {};
    const requests = [];
    let destroyed = false;
    const getNode = id => {
        if (!nodes.has(id)) nodes.set(id, {
            hidden: true, style: {}, textContent: '', disabled: true,
            setAttribute(name, value) { this[name] = value; },
            getContext() { return {}; }
        });
        return nodes.get(id);
    };
    const context = {
        URL, URLSearchParams, console: { error() {} },
        location: { href: 'https://example.test/pages/pdf_preview.html', origin: 'https://example.test',
            search: '?file=' + encodeURIComponent(file) + '&name=Binder.pdf' },
        document: { getElementById: getNode, documentElement: { clientWidth: 832 } },
        devicePixelRatio: 2,
        addEventListener: (name, callback) => { events[name] = callback; },
        pdfjsLib: {
            GlobalWorkerOptions: {},
            getDocument(url) {
                requests.push(url);
                return {
                    destroy() { destroyed = true; },
                    promise: fail ? Promise.reject(new Error('Invalid PDF')) : Promise.resolve({
                        numPages: 2,
                        getPage: async number => ({
                            getViewport: ({ scale }) => ({ width: 400 * scale, height: 600 * scale }),
                            render: options => {
                                requests.push({ page: number, options });
                                return { promise: Promise.resolve(), cancel() {} };
                            }
                        })
                    })
                };
            }
        }
    };
    context.window = context;
    vm.runInNewContext(script, context);
    const settle = () => new Promise(resolve => setImmediate(resolve));
    await settle();
    return { nodes, events, requests, settle, destroyed: () => destroyed };
}

async function run() {
    const url = 'https://example.test/cover.pdf?cb=123';
    const v = await viewer(url);
    assert.equal(v.requests[0], url, 'fetches the fresh PDF URL');
    assert.equal(v.nodes.get('pageNumber').textContent, 'Page 1 of 2');
    assert.equal(v.nodes.get('page').width, 1600, 'canvas accounts for device pixel ratio');
    assert.equal(v.nodes.get('previous').disabled, true);
    assert.equal(v.nodes.get('next').disabled, false);
    assert.equal(v.nodes.get('download').href, url);
    assert.equal(v.nodes.get('download').download, 'Binder.pdf');
    v.nodes.get('next').onclick();
    await v.settle();
    assert.equal(v.nodes.get('pageNumber').textContent, 'Page 2 of 2');
    assert.equal(v.nodes.get('next').disabled, true);
    v.nodes.get('zoomIn').onclick();
    await v.settle();
    assert.equal(v.nodes.get('zoom').textContent, '225%');
    v.nodes.get('fit').onclick();
    await v.settle();
    assert.equal(v.nodes.get('zoom').textContent, '200%');
    v.events.pagehide();
    assert.equal(v.destroyed(), true, 'closing the iframe releases PDF resources');

    const broken = await viewer(url, true);
    assert.match(broken.nodes.get('status').textContent, /Unable to display.*Invalid PDF/);
    assert.equal(broken.nodes.get('download').hidden, false, 'download stays available on render failure');
    const external = await viewer('https://other.test/document.pdf');
    assert.equal(external.requests.length, 0, 'rejects off-site PDFs');
    assert.match(external.nodes.get('status').textContent, /PDF must be on this site/);
    console.log('3 PDF preview tests passed (rendering/controls/cleanup, errors, same-origin restriction)');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
