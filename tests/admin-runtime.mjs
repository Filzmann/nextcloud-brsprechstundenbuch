import fs from 'node:fs'
import vm from 'node:vm'
import assert from 'node:assert/strict'
import {fileURLToPath} from 'node:url'

const l10nPath = fileURLToPath(new URL('../js/l10n.js', import.meta.url))
const adminPath = fileURLToPath(new URL('../js/admin.js', import.meta.url))
const l10nSource = fs.readFileSync(l10nPath, 'utf8')
const adminSource = fs.readFileSync(adminPath, 'utf8')
const enCatalog = JSON.parse(fs.readFileSync(new URL('../l10n/en.json', import.meta.url), 'utf8')).translations

function run(locale, withTranslations, opts = {}) {
    const checkboxes = (opts.checked ?? ['post', 'tel']).map(value => ({ value, checked: true }))
        .concat((opts.unchecked ?? ['fax']).map(value => ({ value, checked: false })))
    const form = {
        listeners: {},
        addEventListener(n, f) { this.listeners[n] = f },
        querySelectorAll: sel => sel === 'input[name="bereiche[]"]:checked' ? checkboxes.filter(c => c.checked) : [],
    }
    const status = { textContent: '' }
    const window = { OC: { generateUrl: p => '/index.php' + p, requestToken: 'token' } }
    if (withTranslations) window.t = (app, key) => (app === 'brsprechstundenbuch' && enCatalog[key]) ? enCatalog[key] : key
    const fetches = []
    const context = {
        window,
        document: {
            documentElement: { dataset: { locale }, lang: locale.split(/[-_]/)[0] },
            getElementById: id => ({ 'brsprechstundenbuch-admin-bereiche': form, 'brsprechstundenbuch-admin-status': status }[id] ?? null),
        },
        console,
        fetch: async (url, init) => { fetches.push({ url, init }); return opts.fetchResponse ?? { ok: true, json: async () => ({ aktive_bereiche: ['post', 'tel'] }) } },
    }
    vm.runInNewContext(l10nSource, context, { filename: l10nPath })
    vm.runInNewContext(adminSource, context, { filename: adminPath })
    return { form, status, fetches }
}

// 1. Speichern: nur aktivierte Checkboxen werden als JSON gePOSTet
{
    const { form, status, fetches } = run('de-DE', false, { checked: ['post', 'tel'], unchecked: ['fax'] })
    assert.ok(typeof form.listeners.submit === 'function', 'submit-Listener fehlt')
    let prevented = false
    await form.listeners.submit({ preventDefault: () => { prevented = true } })
    assert.ok(prevented)
    assert.equal(fetches.length, 1)
    assert.equal(fetches[0].init.method, 'POST')
    assert.ok(fetches[0].url.includes('/api/admin/bereiche'), `URL falsch: ${fetches[0].url}`)
    assert.equal(fetches[0].init.headers.requesttoken, 'token')
    assert.deepEqual(JSON.parse(fetches[0].init.body), { bereiche: ['post', 'tel'] })
    assert.ok(status.textContent.includes('Bereiche gespeichert'), `Status falsch: ${status.textContent}`)
}

// 2. Serverfehler: Fehlermeldung aus dem Payload landet im Status
{
    const { form, status } = run('en-GB', true, { fetchResponse: { ok: false, json: async () => ({ error: 'At least one area must remain active.' }) } })
    await form.listeners.submit({ preventDefault: () => {} })
    assert.ok(status.textContent.includes('At least one area'), `en-Fehlertext erwartet: ${status.textContent}`)
}

// 3. Netzwerkfehler: Fallback-Text
{
    const { form, status } = run('de-DE', false, { fetchResponse: null })
    const r = run('de-DE', false, {})
    await r.form.listeners.submit({ preventDefault: () => {} })
    assert.ok(r.status.textContent.includes('Bereiche gespeichert'), 'Default-OK')
    const failing = { form, status }
    const context = { window: { OC: { generateUrl: p => p, requestToken: 't' } }, document: { documentElement: { dataset: { locale: 'de-DE' }, lang: 'de' }, getElementById: id => ({ 'brsprechstundenbuch-admin-bereiche': failing.form, 'brsprechstundenbuch-admin-status': failing.status }[id] ?? null) }, console, fetch: async () => { throw new Error('offline') } }
    vm.runInNewContext(l10nSource, context, { filename: l10nPath })
    vm.runInNewContext(adminSource, context, { filename: adminPath })
    await failing.form.listeners.submit({ preventDefault: () => {} })
    assert.ok(failing.status.textContent.includes('konnten nicht gespeichert werden'), `Fallback erwartet: ${failing.status.textContent}`)
}

console.log('admin-runtime: OK')
