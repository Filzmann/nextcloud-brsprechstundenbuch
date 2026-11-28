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
        const date = new Date(Date.now() + 86400000 * (40 + Math.floor(Math.random() * 300))).toISOString().slice(0, 10);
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
        // Einzelfall aus dem Smoke-Eintrag anlegen (201), dann Status wechseln (200), ungültiger Übergang (409)
        const entry = entries.eintraege.find(e => e.bereich === 'tel' && e.wichtig === true)
        const fallResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/faelle'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ eintrag_id: ${entry.id}, thema: 'Browser-Smoke-Fall', kontakt_name: 'Smoke', notiz: 'aus Smoke-Eintrag' }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (fallResult.status !== 201) {
            throw new Error(`Fall erwartet 201, got ${fallResult.status}: ${fallResult.body}`);
        }
        const fall = JSON.parse(fallResult.body).fall
        if (fall.status !== 'offen') {
            throw new Error(`Neuer Fall muss "offen" sein, got: ${fallResult.body}`);
        }
        const statusResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle/${fall.id}/status'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ status: 'in_bearbeitung' }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (statusResult.status !== 200) {
            throw new Error(`Statuswechsel erwartet 200, got ${statusResult.status}: ${statusResult.body}`);
        }
        const badStatusResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle/${fall.id}/status'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ status: 'offen' }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (badStatusResult.status !== 422) {
            throw new Error(`Ungültiger Übergang erwartet 422, got ${badStatusResult.status}: ${badStatusResult.body}`);
        }
        const faelleResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle'));
            return { status: response.status, body: await response.text() };
        })()`);
        const faelle = JSON.parse(faelleResult.body)
        if (faelleResult.status !== 200 || !faelle.faelle.some(f => f.id === fall.id && f.status === 'in_bearbeitung')) {
            throw new Error(`Fall-Liste muss den Fall mit neuem Status enthalten: ${faelleResult.body}`);
        }
        // UI: Tab "Einzelfälle" ist per Tastatur erreichbar und zeigt den Fall (Seite nach Anlage neu laden)
        await api.evaluate(`window.location.reload()`);
        await api.waitFor(`document.getElementById('tab-faelle') !== null`, 'Tab Einzelfälle rendert');
        await api.evaluate(`document.getElementById('tab-faelle').click()`);
        await api.waitFor(`document.getElementById('panel-faelle') && document.getElementById('panel-faelle').hidden === false`, 'Fälle-Panel sichtbar nach Tab-Wechsel');
        const fallRow = await api.evaluate(`Array.from(document.querySelectorAll('#brsprech-faelle-table tbody tr')).some(tr => tr.textContent.includes('Browser-Smoke-Fall'))`);
        if (!fallRow) {
            throw new Error('Angelegter Fall fehlt in der Tabelle des Fälle-Tabs');
        }
        // Admin-Bereichskonfiguration: als Admin lesbar, leeres Setzen → 422, komplettes Setzen → 200 (Danach wieder Default)
        const adminList = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'));
            return { status: response.status, body: await response.text() };
        })()`);
        if (adminList.status !== 200 || !JSON.parse(adminList.body).aktive_bereiche.includes('tel')) {
            throw new Error(`Admin-List erwartet 200 mit aktiven Bereichen, got ${adminList.status}: ${adminList.body}`);
        }
        const adminEmpty = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereiche: [] }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (adminEmpty.status !== 422) {
            throw new Error(`Leere Bereichsmenge erwartet 422, got ${adminEmpty.status}: ${adminEmpty.body}`);
        }
        const adminSet = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereiche: ['post', 'tel', 'email', 'fax', 'kopano', 'besuch', 'todo'] }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (adminSet.status !== 200 || JSON.parse(adminSet.body).aktive_bereiche.length !== 7) {
            throw new Error(`Admin-Set erwartet 200 mit 7 Bereichen, got ${adminSet.status}: ${adminSet.body}`);
        }
        // Manuelles Löschrecht: DELETE ohne CSRF-Token wird abgelehnt (412), mit Token 200 und kaskadiert
        const deleteNoCsrf = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}'), { method: 'DELETE' });
            return { status: response.status, body: await response.text() };
        })()`);
        if (deleteNoCsrf.status !== 412) {
            throw new Error(`DELETE ohne CSRF-Token erwartet 412, got ${deleteNoCsrf.status}: ${deleteNoCsrf.body}`);
        }
        const deleteResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}'), {
                method: 'DELETE',
                headers: { 'requesttoken': OC.requestToken },
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (deleteResult.status !== 200) {
            throw new Error(`DELETE erwartet 200, got ${deleteResult.status}: ${deleteResult.body}`);
        }
        const afterDeleteList = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden'));
            return { status: response.status, body: await response.text() };
        })()`);
        if (!JSON.parse(afterDeleteList.body).sprechstunden.every(s => s.id !== created.id)) {
            throw new Error('Gelöschte Sprechstunde darf nicht mehr gelistet sein.');
        }
        const afterDeleteFaelle = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle'));
            return { status: response.status, body: await response.text() };
        })()`);
        if (JSON.parse(afterDeleteFaelle.body).faelle.some(f => f.id === fall.id)) {
            throw new Error('Zum gelöschten Sprechstunde gehörender Fall muss kaskadiert entfernt sein.');
        }
        // UI: nach Reload ist die gelöschte Sprechstunde samt Löschbutton nicht mehr gerendert
        await api.evaluate(`window.location.reload()`);
        await api.waitFor(`document.getElementById('brsprechstundenbuch-app') !== null`, 'App-Root rendert nach Reload');
        const deleteButtonGone = await api.evaluate(`document.querySelector('.brsprech-loeschen[data-sp-id="${created.id}"]') === null`);
        if (!deleteButtonGone) {
            throw new Error('Löschbutton der gelöschten Sprechstunde darf nicht mehr rendern.');
        }
    } else {
        if (listResult.status !== 403) {
            throw new Error(`Ohne BR-Mitgliedschaft erwartet 403, got ${listResult.status}: ${listResult.body}`);
        }
        // Admin-Endpunkt: ohne Admin-Rechte 403
        const adminResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereiche: ['tel'] }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (adminResult.status !== 403) {
            throw new Error(`Admin-Set ohne Admin-Rechte erwartet 403, got ${adminResult.status}: ${adminResult.body}`);
        }
    }
}
