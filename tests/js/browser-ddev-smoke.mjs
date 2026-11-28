// Opt-in DDEV-Browser-Smoke-Flow fuer brsprechstundenbuch.
// Prueft nach Login und App-Oeffnung: Seite rendert, JS-Status gesetzt,
// API listet eigene Sprechstunden (200 mit BR-Mitgliedschaft, 403 ohne),
// POST legt eine Sprechstunde an (201) und ein Duplikat wird mit 409 abgelehnt.
export async function run(api) {
    await api.waitFor(`document.getElementById('brsprechstundenbuch-app') !== null`, 'App-Root rendert');
    const title = await api.evaluate(`document.getElementById('brsprechstundenbuch-title')?.textContent ?? ''`);
    if (!title.includes('BR-Sprechstundenbuch')) {
        throw new Error(`Titel fehlt/unerwartet: ${title}`);
    }
    await api.waitFor(`['Seite betriebsbereit', 'page ready'].some(part => (document.getElementById('brsprechstundenbuch-status')?.textContent ?? '').includes(part))`, 'JS-Status gesetzt');

    const hasForm = await api.evaluate(`Boolean(document.getElementById('brsprechstundenbuch-create'))`);
    const listResult = await api.evaluate(`(async () => {
        const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden'));
        return { status: response.status, body: await response.text() };
    })()`);
    const list = JSON.parse(listResult.body);
    if (hasForm) {
        if (listResult.status !== 200 || !Array.isArray(list.sprechstunden)) {
            throw new Error(`BR-Mitglied erwartet 200 mit Liste, got ${listResult.status}: ${listResult.body}`);
        }
        const date = new Date(Date.now() + 86400000 * 40).toISOString().slice(0, 10);
        const createResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ date: ${JSON.stringify(date)} }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (createResult.status !== 201) {
            throw new Error(`Anlegen erwartet 201, got ${createResult.status}: ${createResult.body}`);
        }
        const created = JSON.parse(createResult.body).sprechstunde
        const entryResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/eintraege'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereich: 'tel', absender: 'Browser-Smoke', kurzinhalt: 'Smoke-Eintrag', aktion: 'dokumentiert', digital: true, wichtig: true }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (entryResult.status !== 201) {
            throw new Error(`Eintrag erwartet 201, got ${entryResult.status}: ${entryResult.body}`);
        }
        const entriesResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/eintraege'));
            return { status: response.status, body: await response.text() };
        })()`);
        const entries = JSON.parse(entriesResult.body)
        if (entriesResult.status !== 200 || !entries.eintraege.some(e => e.bereich === 'tel' && e.wichtig === true)) {
            throw new Error(`Eintragsliste muss den angelegten Eintrag enthalten: ${entriesResult.body}`);
        }
        const duplicateResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ date: ${JSON.stringify(date)} }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (duplicateResult.status !== 409) {
            throw new Error(`Duplikat erwartet 409, got ${duplicateResult.status}: ${duplicateResult.body}`);
        }
    } else if (listResult.status !== 403) {
        throw new Error(`Ohne BR-Mitgliedschaft erwartet 403, got ${listResult.status}: ${listResult.body}`);
    }
}
