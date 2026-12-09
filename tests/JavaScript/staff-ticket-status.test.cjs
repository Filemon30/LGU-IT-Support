const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

function setup(fetchResponse) {
    const view = readFileSync(resolve(__dirname, '../../resources/views/clients/tickets/index.blade.php'), 'utf8');
    const script = view.match(/<script>\s*([\s\S]*?)<\/script>/)[1];
    const elements = new Map();
    const listeners = {};
    const requests = [];
    function element(id) {
        if (!elements.has(id)) {
            const classes = new Set();
            elements.set(id, {
                value: '', disabled: false, style: {}, handlers: {},
                classList: {
                    add(name) { classes.add(name); },
                    remove(name) { classes.delete(name); },
                    contains(name) { return classes.has(name); },
                    toggle(name, force) {
                        const enabled = force === undefined ? !classes.has(name) : force;
                        if (enabled) classes.add(name);
                        else classes.delete(name);
                        return enabled;
                    },
                },
                addEventListener(name, callback) { this.handlers[name] = callback; },
                appendChild() {}, replaceChildren() {},
                querySelector() { return element('resolved-option'); },
            });
        }
        return elements.get(id);
    }
    const document = {
        getElementById: element,
        addEventListener(name, callback) { listeners[name] = callback; },
        createElement() { return { style: {}, appendChild() {} }; },
        querySelector() { return { content: 'test-csrf-token' }; },
        querySelectorAll() { return []; },
        body: element('body'),
    };
    vm.runInNewContext(script, {
        document,
        window: { dispatchEvent() {} },
        Event: class {},
        openModal() {}, closeModal() {}, setTimeout() {},
        fetch: async (url, options) => {
            requests.push({ url, body: JSON.parse(options.body) });
            return fetchResponse();
        },
    });
    return {
        element, requests,
        selectTicket(status, id = 1) {
            const attributes = { 'data-original-status': status, 'data-update-url': `/tickets/${id}/status` };
            listeners.click({ target: { closest: () => ({ getAttribute: (key) => attributes[key] }) } });
        },
        save(status) {
            element('ticket-update-status').value = status;
            const button = element('save-ticket-status');
            assert.equal(button.disabled, false, 'The update button must be available before each submission');
            return button.handlers.click.call(button);
        },
    };
}

test('On Hold update re-enables the button so work can resume without reloading', async () => {
    const page = setup(() => ({ ok: true, json: async () => ({ success: true }) }));
    page.selectTicket('On Progress');
    await page.save('On Hold');
    assert.equal(page.element('save-ticket-status').disabled, false);
    page.selectTicket('On Hold');
    await page.save('On Progress');
    assert.equal(page.requests.length, 2);
    assert.equal(page.element('save-ticket-status').disabled, false);
});

test('resolving a ticket does not disable updates for another ticket', async () => {
    const page = setup(() => ({ ok: true, json: async () => ({ success: true }) }));
    page.selectTicket('On Progress', 1);
    await page.save('Resolved');
    page.selectTicket('Confirmed', 2);
    await page.save('On Progress');
    assert.equal(page.requests[1].url, '/tickets/2/status');
    assert.equal(page.element('save-ticket-status').disabled, false);
});

test('server errors re-enable the button and display the error', async () => {
    const page = setup(() => ({ ok: false, json: async () => ({ message: 'This ticket cannot be updated.' }) }));
    page.selectTicket('Resolved');
    await page.save('On Progress');
    assert.equal(page.element('save-ticket-status').disabled, false);
    assert.equal(page.element('ticket-update-error').textContent, 'This ticket cannot be updated.');
});

test('the button stays disabled while an update is in flight', async () => {
    let finish;
    const page = setup(() => new Promise((resolveResponse) => { finish = resolveResponse; }));
    page.selectTicket('On Progress');
    const update = page.save('On Hold');
    assert.equal(page.element('save-ticket-status').disabled, true);
    finish({ ok: true, json: async () => ({ success: true }) });
    await update;
    assert.equal(page.element('save-ticket-status').disabled, false);
});

test('resolved ticket information hides both action buttons', () => {
    const page = setup(() => ({ ok: true, json: async () => ({ success: true }) }));
    page.selectTicket('Resolved');
    assert.equal(page.element('ticket-modal-actions').classList.contains('hidden'), true);
});

test('opening an active ticket restores actions after viewing a resolved ticket', () => {
    const page = setup(() => ({ ok: true, json: async () => ({ success: true }) }));
    for (const status of ['Pending', 'Confirmed', 'On Progress', 'On Hold']) {
        page.selectTicket('Resolved', 1);
        page.selectTicket(status, 2);
        assert.equal(page.element('ticket-modal-actions').classList.contains('hidden'), false);
    }
});
