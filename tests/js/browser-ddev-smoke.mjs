// Opt-in DDEV-Browser-Smoke-Flow fuer brsprechstundenbuch.
// Prueft nach Login und App-Oeffnung: Seite rendert, JS-Status gesetzt,
// API listet eigene Sprechstunden (200 mit BR-Mitgliedschaft, 403 ohne),
// POST legt eine Sprechstunde an (201) und ein Duplikat wird mit 409 abgelehnt.
// UI: Startseite nur Tabelle + Plus-Button, In-Tab-Detailansicht, neuer Eintrag direkt als Edit-Zeile
// (Feldreihenfolge, Badge-Feld, Inline-Edit via Stift mit PUT-Update), Fallaufnahme-Dialog, Tabs.
export async function run(api) {
    await api.waitFor(`document.getElementById('brsprechstundenbuch-app') !== null`, 'App-Root rendert');
    const title = await api.evaluate(`document.getElementById('brsprechstundenbuch-title')?.textContent ?? ''`);
    if (!['BR-Sprechstundenbuch', 'BR consultation-hours log'].some(part => title.includes(part))) {
        throw new Error(`Titel fehlt/unerwartet: ${title}`);
    }
    await api.waitFor(`['Seite betriebsbereit', 'page ready'].some(part => (document.getElementById('brsprechstundenbuch-status')?.textContent ?? '').includes(part))`, 'JS-Status gesetzt');

    const hasZugriff = await api.evaluate(`Boolean(document.getElementById('brsprechstundenbuch-jetzt'))`);
    const listResult = await api.evaluate(`(async () => {
        const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden'));
        return { status: response.status, body: await response.text() };
    })()`);
    const list = JSON.parse(listResult.body);
    if (hasZugriff) {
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
                body: JSON.stringify({ bereich: 'tel', beteiligte: ['Browser-Smoke'], tags: ['smoke'], kurzinhalt: 'Smoke-Eintrag', aktion: 'dokumentiert', digital: true, wichtig: true }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (entryResult.status !== 201) {
            throw new Error(`Eintrag erwartet 201, got ${entryResult.status}: ${entryResult.body}`);
        }
        const createdEntry = JSON.parse(entryResult.body).eintrag;
        if (!Array.isArray(createdEntry.beteiligte) || createdEntry.beteiligte[0] !== 'Browser-Smoke' || !Array.isArray(createdEntry.tags) || createdEntry.tags[0] !== 'smoke') {
            throw new Error(`Eintrag muss beteiligte/tags als Listen liefern: ${entryResult.body}`);
        }
        // Anhang am createdEntry, damit das Stift-Overlay bestehende Anhänge listen muss
        const createdAnhangResult = await api.evaluate(`(async () => {
            const form = new FormData();
            form.append('file', new Blob(['smoke-anhang'], { type: 'text/plain' }), 'smoke.txt');
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/eintraege/${createdEntry.id}/anhaenge'), {
                method: 'POST',
                headers: { 'requesttoken': OC.requestToken },
                body: form,
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (createdAnhangResult.status !== 201) {
            throw new Error(`Anhang am createdEntry erwartet 201, got ${createdAnhangResult.status}: ${createdAnhangResult.body}`);
        }
        const entriesResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/eintraege'));
            return { status: response.status, body: await response.text() };
        })()`);
        const entries = JSON.parse(entriesResult.body)
        if (entriesResult.status !== 200 || !entries.eintraege.some(e => e.bereich === 'tel' && e.wichtig === true)) {
            throw new Error(`Eintragsliste muss den angelegten Eintrag enthalten: ${entriesResult.body}`);
        }
        // Vorschlags-Endpunkt: bekannte Beteiligte/Tags (lesend, 200)
        const vorschlaegeResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/vorschlaege'));
            return { status: response.status, body: await response.text() };
        })()`);
        const vorschlaege = JSON.parse(vorschlaegeResult.body);
        if (vorschlaegeResult.status !== 200 || !Array.isArray(vorschlaege.beteiligte) || !vorschlaege.beteiligte.includes('Browser-Smoke') || !Array.isArray(vorschlaege.tags) || !vorschlaege.tags.includes('smoke')) {
            throw new Error(`Vorschläge müssen beteiligte/tags liefern, got ${vorschlaegeResult.status}: ${vorschlaegeResult.body}`);
        }
        // Eintrag aktualisieren: PUT ohne CSRF → 412, PUT mit Token → 200 mit abgeleitetem absender
        const updateNoCsrf = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/eintraege/${createdEntry.id}'), {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ bereich: 'tel', kurzinhalt: 'Smoke-Eintrag aktualisiert' }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (updateNoCsrf.status !== 412) {
            throw new Error(`PUT ohne CSRF-Token erwartet 412, got ${updateNoCsrf.status}: ${updateNoCsrf.body}`);
        }
        const updateResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/eintraege/${createdEntry.id}'), {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereich: 'tel', beteiligte: ['Browser-Smoke', 'Smoke-Zwei'], tags: ['smoke', 'aktualisiert'], kurzinhalt: 'Smoke-Eintrag aktualisiert', aktion: 'dokumentiert', digital: true, wichtig: true }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (updateResult.status !== 200) {
            throw new Error(`PUT erwartet 200, got ${updateResult.status}: ${updateResult.body}`);
        }
        const updatedEntry = JSON.parse(updateResult.body).eintrag;
        if (updatedEntry.kurzinhalt !== 'Smoke-Eintrag aktualisiert' || updatedEntry.absender !== 'Browser-Smoke, Smoke-Zwei' || !updatedEntry.tags.includes('aktualisiert')) {
            throw new Error(`Aktualisierter Eintrag muss Felder und abgeleiteten Absender liefern: ${updateResult.body}`);
        }
        // Eintrag mit Termin anlegen (201), Anhang hochladen + herunterladen, Termin in den Kalender übertragen
        const terminEntryResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/eintraege'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereich: 'besuch', kurzinhalt: 'Browser-Smoke-Termin', termin_start: '2026-12-01T10:00:00.000Z', termin_ende: '2026-12-01T10:30:00.000Z' }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (terminEntryResult.status !== 201) {
            throw new Error(`Eintrag mit Termin erwartet 201, got ${terminEntryResult.status}: ${terminEntryResult.body}`);
        }
        const terminEntry = JSON.parse(terminEntryResult.body).eintrag;
        if (!terminEntry.termin_start || !terminEntry.termin_ende) {
            throw new Error(`Termin muss am Eintrag gespeichert sein: ${terminEntryResult.body}`);
        }
        // 2-zeiliger Eintrag (Test für schlankere, umbrechende Tabelle)
        const zweizeilenResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/eintraege'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereich: 'post', kurzinhalt: 'Smoke Zeile eins' + String.fromCharCode(10) + 'Smoke Zeile zwei' }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (zweizeilenResult.status !== 201) {
            throw new Error(`2-zeiliger Eintrag erwartet 201, got ${zweizeilenResult.status}: ${zweizeilenResult.body}`);
        }
        const zweizeilenEntry = JSON.parse(zweizeilenResult.body).eintrag;
        const anhangResult = await api.evaluate(`(async () => {
            const form = new FormData();
            form.append('file', new Blob(['smoke-anhang'], { type: 'text/plain' }), 'smoke.txt');
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/eintraege/${terminEntry.id}/anhaenge'), {
                method: 'POST',
                headers: { 'requesttoken': OC.requestToken },
                body: form,
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (anhangResult.status !== 201) {
            throw new Error(`Anhang-Upload erwartet 201, got ${anhangResult.status}: ${anhangResult.body}`);
        }
        const anhang = JSON.parse(anhangResult.body).anhang;
        const downloadResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/anhaenge/${anhang.id}'));
            return { status: response.status, text: await response.text() };
        })()`);
        if (downloadResult.status !== 200 || downloadResult.text !== 'smoke-anhang') {
            throw new Error(`Anhang-Download erwartet 200 mit Inhalt, got ${downloadResult.status}: ${downloadResult.text}`);
        }
        const entriesAfter = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/eintraege'));
            return { status: response.status, body: await response.text() };
        })()`);
        const anhangListed = JSON.parse(entriesAfter.body).eintraege.some(e => e.id === terminEntry.id && Array.isArray(e.anhaenge) && e.anhaenge.some(a => a.id === anhang.id));
        if (!anhangListed) {
            throw new Error(`Anhang muss in der Eintragsliste geführt sein: ${entriesAfter.body}`);
        }
        const kalenderResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/eintraege/${terminEntry.id}/kalendertermin'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({}),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (kalenderResult.status !== 201 || !JSON.parse(kalenderResult.body).event || !JSON.parse(kalenderResult.body).event.event_uid) {
            throw new Error(`Kalendertermin erwartet 201 mit event_uid, got ${kalenderResult.status}: ${kalenderResult.body}`);
        }
        // Zielkalender: GET /api/kalender listet eigene beschreibbare Kalender (inkl. persönlicher)
        const kalenderListe = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/kalender'));
            return { status: response.status, body: await response.text() };
        })()`);
        const kalenderListeBody = JSON.parse(kalenderListe.body);
        if (kalenderListe.status !== 200 || !Array.isArray(kalenderListeBody.kalender) || !kalenderListeBody.kalender.some(k => k.uri === 'personal')) {
            throw new Error(`GET /api/kalender erwartet 200 mit persönlichem Kalender, got ${kalenderListe.status}: ${kalenderListe.body}`);
        }
        // POST mit gültiger calendar_uri -> 201 und calendar_uri im Ergebnis gespiegelt
        const kalenderPersonal = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/eintraege/${terminEntry.id}/kalendertermin'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ calendar_uri: 'personal', start: '2026-12-01T10:00:00.000Z', ende: '2026-12-01T10:30:00.000Z' }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (kalenderPersonal.status !== 201 || JSON.parse(kalenderPersonal.body).event.calendar_uri !== 'personal') {
            throw new Error(`POST mit calendar_uri=personal erwartet 201 + calendar_uri=personal, got ${kalenderPersonal.status}: ${kalenderPersonal.body}`);
        }
        // POST mit fremder calendar_uri -> 422, kein Event
        const kalenderFremd = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/eintraege/${terminEntry.id}/kalendertermin'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ calendar_uri: 'fremder-verteilter-kalender', start: '2026-12-01T11:00:00.000Z', ende: '2026-12-01T11:30:00.000Z' }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (kalenderFremd.status !== 422) {
            throw new Error(`Fremder Zielkalender erwartet 422, got ${kalenderFremd.status}: ${kalenderFremd.body}`);
        }
        // Bearbeiter einladen/entfernen (optional, braucht zweites BR-Mitglied via FLZ_BROWSER_BR_PEER)
        const peer = process.env.FLZ_BROWSER_BR_PEER;
        const peerEnc = peer ? encodeURIComponent(peer) : '';
        const peerJson = peer ? JSON.stringify(peer) : '""';
        if (peer) {
            const inviteResult = await api.evaluate(`(async () => {
                const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/bearbeiter'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                    body: JSON.stringify({ uid: ${peerJson} }),
                });
                return { status: response.status, body: await response.text() };
            })()`);
            if (inviteResult.status !== 201) {
                throw new Error(`Bearbeiter-Einladung erwartet 201, got ${inviteResult.status}: ${inviteResult.body}`);
            }
            const listAfterInvite = await api.evaluate(`(async () => {
                const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden'));
                return { status: response.status, body: await response.text() };
            })()`);
            const row = JSON.parse(listAfterInvite.body).sprechstunden.find(s => s.id === created.id);
            if (!row || !Array.isArray(row.bearbeiter) || !row.bearbeiter.includes(peer) || row.can_edit !== true) {
                throw new Error(`Bearbeiter muss in der Liste stehen und can_edit true sein: ${listAfterInvite.body}`);
            }
            const removeResult = await api.evaluate(`(async () => {
                const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/bearbeiter/${peerEnc}'), {
                    method: 'DELETE',
                    headers: { 'requesttoken': OC.requestToken },
                });
                return { status: response.status, body: await response.text() };
            })()`);
            if (removeResult.status !== 200) {
                throw new Error(`Bearbeiter-Entfernung erwartet 200, got ${removeResult.status}: ${removeResult.body}`);
            }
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
        // Einzelfall aus dem Smoke-Eintrag anlegen (201), dann Status wechseln (200), ungültiger Übergang (422)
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
        await api.waitFor(`document.readyState === 'complete' && document.getElementById('tab-faelle') !== null`, 'Tab Einzelfälle rendert');
        // Startseite ist minimal: keine Detail-Sektion, kein Dialog/Formular im DOM
        const startMinimal = await api.evaluate(`document.getElementById('brsprech-detail-host').innerHTML === '' && document.getElementById('brsprech-dialogs').innerHTML === '' && document.getElementById('brsprech-kalender-dialog') === null && document.querySelector('.brsprech-sp-detail') === null && document.getElementById('brsprech-uebersicht').hidden === false`);
        if (!startMinimal) {
            throw new Error('Startseite darf nur die Übersichtstabelle enthalten (keine Details, keine Formulare im DOM)');
        }
        // Tabs: alle drei Haupttabs schalten exklusive Panels (sichtbar via computed style)
        await api.evaluate(`document.getElementById('tab-faelle').click()`);
        await api.waitFor(`document.getElementById('panel-faelle') && document.getElementById('panel-faelle').hidden === false`, 'Fälle-Panel sichtbar nach Tab-Wechsel');
        const tabsExklusiv = await api.evaluate(`getComputedStyle(document.getElementById('panel-faelle')).display !== 'none' && getComputedStyle(document.getElementById('panel-sprechstunden')).display === 'none'`);
        if (!tabsExklusiv) {
            throw new Error('Tabs müssen exklusive Panels schalten (panel-sprechstunden muss display:none sein)');
        }
        const fallRow = await api.evaluate(`Array.from(document.querySelectorAll('#brsprech-faelle-table tbody tr')).some(tr => tr.textContent.includes('Browser-Smoke-Fall'))`);
        if (!fallRow) {
            throw new Error('Angelegter Fall fehlt in der Tabelle des Fälle-Tabs');
        }
        await api.evaluate(`document.getElementById('tab-einstellungen').click()`);
        await api.waitFor(`getComputedStyle(document.getElementById('panel-einstellungen')).display !== 'none' && getComputedStyle(document.getElementById('panel-faelle')).display === 'none'`, 'Einstellungen-Tab schaltet exklusiv');
        const bereicheItems = await api.evaluate(`Array.from(document.querySelectorAll('#brsprech-bereiche-tabelle tr[data-key]')).map(tr => ({ key: tr.getAttribute('data-key'), anzahl: tr.getAttribute('data-anzahl'), hatRename: tr.querySelector('.brsprech-bereich-rename') !== null, hatLoesch: tr.querySelector('.brsprech-bereich-loeschen') !== null, renameTitel: (tr.querySelector('.brsprech-bereich-rename') || {}).getAttribute('title') || '', loeschTitel: (tr.querySelector('.brsprech-bereich-loeschen') || {}).getAttribute('title') || '' }))`);
        if (bereicheItems.length !== 7 || bereicheItems.some(b => !b.hatLoesch || !b.hatRename)) {
            throw new Error(`Einstellungen müssen 7 Bereichs-Zeilen mit Rename- und Lösch-Icon-Button rendern, got ${JSON.stringify(bereicheItems)}`);
        }
        if (bereicheItems.some(b => !b.renameTitel || !b.loeschTitel)) {
            throw new Error(`Icon-Buttons brauchen Tooltips (title), got ${JSON.stringify(bereicheItems.map(b => [b.renameTitel, b.loeschTitel]))}`);
        }
        const anlegenForm = await api.evaluate(`document.getElementById('brsprech-bereich-anlegen-form') !== null && document.getElementById('brsprech-bereich-neu') !== null`);
        if (!anlegenForm) {
            throw new Error('Einstellungen müssen das Anlegen-Formular (Neuer Bereich) rendern');
        }
        // UI: neuen Bereich anlegen -> POST mit Objektliste, Reload zeigt ihn
        await api.evaluate(`(() => {
            document.getElementById('brsprech-bereich-neu').value = 'Smoke-Bereich';
            document.getElementById('brsprech-bereich-anlegen-form').requestSubmit();
        })()`);
        await api.waitFor(`document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"]') !== null`, 'Neu angelegter Bereich erscheint nach Reload in der Liste', 30000);
        // UI: Rename per Stift-Icon — Zeile wechselt in Edit-Modus, Speichern postet neues Label
        await api.evaluate(`document.getElementById('tab-einstellungen').click()`);
        await api.waitFor(`getComputedStyle(document.getElementById('panel-einstellungen')).display !== 'none'`, 'Einstellungen-Tab sichtbar', 30000);
        await api.waitFor(`document.readyState === 'complete' && document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"] .brsprech-bereich-rename') !== null`, 'Rename-Icon nach Reload vorhanden', 30000);
        await api.evaluate(`document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"] .brsprech-bereich-rename').click()`);
        await api.waitFor(`document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"] .brsprech-bereich-rename-input') !== null`, 'Rename-Input erscheint in der Zeile');
        await api.evaluate(`(() => {
            const input = document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"] .brsprech-bereich-rename-input');
            input.value = 'Smoke-Bereich umbenannt';
            document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"] .brsprech-bereich-rename-save').click();
        })()`);
        await api.waitFor(`(document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"] .brsprech-bereich-label') || {}).textContent === 'Smoke-Bereich umbenannt'`, 'Umbenannter Bereich erscheint nach Reload mit neuem Label', 30000);
        // UI: Bereich MIT Alteinträgen löschen -> Lösch-Dialog fragt nach dem Verfahren (tel hat Einträge)
        const telAnzahl = await api.evaluate(`Number(document.querySelector('#brsprech-bereiche-tabelle tr[data-key="tel"]').getAttribute('data-anzahl'))`);
        if (!(telAnzahl > 0)) {
            throw new Error(`Bereich tel muss Alteinträge haben (got ${telAnzahl})`);
        }
        await api.waitFor(`document.readyState === 'complete' && document.querySelector('#brsprech-bereiche-tabelle tr[data-key="tel"] .brsprech-bereich-loeschen') !== null`, 'Lösch-Icon für tel vorhanden', 30000);
        await api.evaluate(`document.querySelector('#brsprech-bereiche-tabelle tr[data-key="tel"] .brsprech-bereich-loeschen').click()`);
        await api.waitFor(`document.getElementById('brsprech-bereich-loeschen-dialog') && document.getElementById('brsprech-bereich-loeschen-dialog').open === true`, 'Lösch-Dialog öffnet bei Alteinträgen');
        const dialogInfo = await api.evaluate(`document.getElementById('brsprech-bereich-loeschen-info').textContent`);
        if (!dialogInfo.includes(String(telAnzahl))) {
            throw new Error(`Lösch-Dialog muss die Anzahl nennen, got: ${dialogInfo}`);
        }
        const zielOptionen = await api.evaluate(`Array.from(document.querySelectorAll('#brsprech-bereich-loeschen-ziel option')).map(o => o.value)`);
        if (!zielOptionen.includes('post') || zielOptionen.includes('tel')) {
            throw new Error(`Ziel-Select muss andere Bereiche ohne tel enthalten, got ${zielOptionen}`);
        }
        await api.evaluate(`(() => {
            document.querySelector('input[name="verfahren"][value="zuordnen"]').checked = true;
            document.getElementById('brsprech-bereich-loeschen-ziel').value = 'post';
            document.getElementById('brsprech-bereich-loeschen-form').requestSubmit();
        })()`);
        await api.waitFor(`document.readyState === 'complete' && document.getElementById('tab-sprechstunden') !== null && document.querySelector('#brsprech-bereiche-tabelle tr[data-key="tel"]') === null && document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"]') !== null`, 'tel nach Zuordnen entfernt, smoke-bereich bleibt', 30000);
        // UI: Bereich OHNE Einträge (smoke-bereich) wird direkt ohne Dialog gelöscht
        await api.evaluate(`document.getElementById('tab-einstellungen').click()`);
        await api.waitFor(`getComputedStyle(document.getElementById('panel-einstellungen')).display !== 'none'`, 'Einstellungen-Tab nach Reload sichtbar', 30000);
        await api.waitFor(`document.readyState === 'complete' && document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"] .brsprech-bereich-loeschen') !== null`, 'Lösch-Icon für smoke-bereich nach Reload vorhanden', 30000);
        await api.evaluate(`document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"] .brsprech-bereich-loeschen').click()`);
        await api.waitFor(`document.readyState === 'complete' && document.getElementById('tab-sprechstunden') !== null && document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"]') === null`, 'Bereich ohne Einträge wird direkt gelöscht', 30000);
        await api.evaluate(`document.getElementById('tab-sprechstunden').click()`);
        await api.waitFor(`getComputedStyle(document.getElementById('panel-sprechstunden')).display !== 'none'`, 'Sprechstunden-Tab schaltet zurück');
        // UI: Startseite zeigt nur die Übersichtstabelle + Plus-Button; Fälle-Panel ist versteckt
        await api.evaluate(`document.getElementById('tab-sprechstunden').click()`);
        await api.waitFor(`document.getElementById('panel-sprechstunden') && document.getElementById('panel-sprechstunden').hidden === false`, 'Sprechstunden-Panel sichtbar');
        const startPageOnlyTable = await api.evaluate(`document.getElementById('brsprech-uebersicht') !== null && document.getElementById('brsprech-uebersicht').hidden === false && document.getElementById('panel-faelle').hidden === true && document.getElementById('brsprech-fall-dialog') === null`);
        if (!startPageOnlyTable) {
            throw new Error('Startseite muss nur Übersicht (Tabelle + Plus-Button) zeigen; Fall-Dialog geschlossen, Fälle-Panel versteckt');
        }
        const dreiTabs = await api.evaluate(`['tab-sprechstunden', 'tab-faelle', 'tab-einstellungen'].every(id => document.getElementById(id) !== null)`);
        if (!dreiTabs) {
            throw new Error('Drei Tabs (Sprechstunden/Einzelfälle/Einstellungen) müssen für Admin rendern');
        }
        // UI: rückwärts sortierte Übersichtstabelle aller Sprechstunden und Plus-Button rendern
        const spTable = await api.evaluate(`document.getElementById('brsprech-sp-table') !== null`);
        if (!spTable) {
            throw new Error('Übersichtstabelle #brsprech-sp-table muss rendern');
        }
        const spRows = await api.evaluate(`Array.from(document.querySelectorAll('#brsprech-sp-table tbody tr')).map(tr => tr.cells[0].textContent.trim())`);
        if (spRows.length === 0) {
            throw new Error('Übersichtstabelle muss mindestens eine Sprechstunde zeigen');
        }
        const sortedDesc = await api.evaluate(`(() => {
            const rows = Array.from(document.querySelectorAll('#brsprech-sp-table tbody tr')).map(tr => tr.cells[0].textContent.trim());
            const toTime = s => { const [d, m, y] = s.split('.').map(Number); return new Date(y, m - 1, d).getTime(); };
            return rows.every((v, i) => i === 0 || toTime(rows[i - 1]) >= toTime(v));
        })()`);
        if (!sortedDesc) {
            throw new Error(`Übersicht muss rückwärts sortiert sein: ${spRows.join(', ')}`);
        }
        const jetztButton = await api.evaluate(`document.getElementById('brsprechstundenbuch-jetzt') !== null`);
        if (!jetztButton) {
            throw new Error('Plus-Button "Ich habe jetzt Sprechstunde" muss rendern');
        }
        // UI: In-Tab-Detailansicht — Öffnen lädt die Sprechstunde dynamisch per API und rendert sie im selben Tab
        await api.evaluate(`document.querySelector('.brsprech-sp-oeffnen[data-sp-id="${created.id}"]').click()`);
        await api.waitFor(`document.getElementById('brsprech-sp-${created.id}') && document.getElementById('brsprech-sp-${created.id}').hidden === false && document.getElementById('brsprech-uebersicht').hidden === true`, 'Detailansicht im selben Tab geöffnet');
        await api.waitFor(`document.querySelector('#brsprech-sp-${created.id} h3') && /(Sprechstunde|Consultation hour) \\d{2}\\.\\d{2}\\.\\d{4} - \\S+/.test(document.querySelector('#brsprech-sp-${created.id} h3').textContent)`, 'Detail-Überschrift im Format dd.mm.YYYY - <User>');
        const ereignisPlus = await api.evaluate(`document.querySelector('.brsprech-ereignis-plus') !== null`);
        if (!ereignisPlus) {
            throw new Error('+Ereignis-Button muss in der Detailansicht sichtbar sein');
        }
        const penButtons = await api.evaluate(`document.querySelectorAll('#brsprech-sp-${created.id} .brsprech-eintrag-bearbeiten').length`);
        if (penButtons < 2) {
            throw new Error(`Stift-Buttons an den Einträgen fehlen (erwartet >= 2, got ${penButtons})`);
        }
        // UI: Ereignistabelle ohne Ablage-Spalte; Aktion ist Combobox (Datalist inkl. Ablage-Vorschläge + Freitext)
        const spalten = await api.evaluate(`(() => {
            const ths = Array.from(document.querySelectorAll('#brsprech-sp-${created.id} .brsprech-eintraege-table thead th')).map(th => th.textContent.trim());
            const dl = Array.from(document.querySelectorAll('#brsprech-aktion-datalist-inline option')).map(o => o.value);
            return { ths, dl };
        })()`);
        if (spalten.ths.includes('Ablage') || spalten.ths.includes('Storage')) {
            throw new Error(`Ablage-Spalte muss entfallen, got ${JSON.stringify(spalten.ths)}`);
        }
        if (!spalten.dl.some(v => v.includes('Ablage'))) {
            throw new Error(`Aktions-Dropdown braucht Ablage-Vorschläge (digital/analog) mit Freitext, got ${JSON.stringify(spalten.dl)}`);
        }
        // 2-zeiliges Layout: Hauptzeile (Bereich/Beteiligte/Inhalt/Tags/Aktion) + Nebenzeile (Termin/Anhänge/Aktionen)
        const zeilenLayout = await api.evaluate(`(() => {
            const haupt = document.querySelector('#brsprech-sp-${created.id} tr.brsprech-haupt[data-entry-id="${terminEntry.id}"]');
            const neben = document.querySelector('#brsprech-sp-${created.id} tr.brsprech-neben[data-entry-id="${terminEntry.id}"]');
            const ohneTermin = document.querySelector('#brsprech-sp-${created.id} tr.brsprech-neben[data-entry-id="${createdEntry.id}"]');
            if (!haupt || !neben) return { fehler: 'haupt/neben fehlen' };
            const nebenTds = Array.from(neben.querySelectorAll('td'));
            const terminTd = nebenTds[1];
            return {
                hauptZellen: haupt.querySelectorAll('td').length,
                nebenZellen: nebenTds.length,
                nurButton: terminTd.children.length === 1 && terminTd.children[0].tagName === 'BUTTON' && terminTd.children[0].classList.contains('brsprech-kalender-btn'),
                tooltipHatZeit: (terminTd.querySelector('button').getAttribute('title') || '').includes('10:00'),
                buttonAuchOhneTermin: !!(ohneTermin && ohneTermin.querySelector('button.brsprech-kalender-btn')),
                aktionenNurStift: nebenTds[3].querySelectorAll('button').length === 1 && nebenTds[3].querySelector('button').classList.contains('brsprech-eintrag-bearbeiten'),
            };
        })()`);
        if (zeilenLayout.fehler || zeilenLayout.hauptZellen !== 6 || zeilenLayout.nebenZellen !== 4 || !zeilenLayout.nurButton || !zeilenLayout.tooltipHatZeit || !zeilenLayout.buttonAuchOhneTermin || !zeilenLayout.aktionenNurStift) {
            throw new Error(`2-zeiliges Layout mit Termin-Button in der Nebenzeile erwartet, got ${JSON.stringify(zeilenLayout)}`);
        }
        // 2-zeiliger Eintrag: Inhalt bricht um (pre-line), beide Zeilen sichtbar
        const zweiZeilen = await api.evaluate(`(() => {
            const tr = document.querySelector('#brsprech-sp-${created.id} tr.brsprech-haupt[data-entry-id="${zweizeilenEntry.id}"]');
            const inhaltTd = tr.querySelectorAll('td')[2];
            const cs = getComputedStyle(inhaltTd);
            return { whiteSpace: cs.whiteSpace, text: inhaltTd.textContent };
        })()`);
        if (zweiZeilen.whiteSpace !== 'pre-line' || !zweiZeilen.text.includes('Smoke Zeile eins') || !zweiZeilen.text.includes('Smoke Zeile zwei')) {
            throw new Error(`2-zeiliger Eintrag muss umbrechen (pre-line) und beide Zeilen zeigen, got ${JSON.stringify(zweiZeilen)}`);
        }
        // UI: +Ereignis hängt direkt eine neue leere Edit-Zeile an die Ereignistabelle an (kein Overlay mehr)
        const t0Zeile = await api.evaluate(`performance.timeOrigin`);
        await api.evaluate(`document.querySelector('.brsprech-ereignis-plus').click()`);
        const neueZeileSel = `#brsprech-sp-${created.id} .brsprech-eintraege-table tbody tr[data-entry-id="neu"]`;
        await api.waitFor(`document.querySelector(${JSON.stringify(neueZeileSel)} + ' .brsprech-edit-bereich') !== null`, 'Neue Zeile direkt im Edit-Modus in der Tabelle', 15000);
        const keinOverlay = await api.evaluate(`document.getElementById('brsprech-ereignis-dialog') === null`);
        if (!keinOverlay) {
            throw new Error('Ereignis-Overlay darf nicht mehr existieren');
        }
        const neueZeile = await api.evaluate(`(() => {
            const zeilen = Array.from(document.querySelectorAll(${JSON.stringify(neueZeileSel)}));
            const alle = zeilen.map(tr => tr).concat(zeilen.flatMap(tr => Array.from(tr.querySelectorAll('*'))));
            const q = sel => { for (const z of zeilen) { const el = z.querySelector(sel); if (el) return el } return null };
            return {
                zweiZeilen: zeilen.length === 2,
                bereich: (q('.brsprech-edit-bereich') || {}).value || '',
                leer: (q('.brsprech-edit-kurzinhalt') || {}).value === '',
                hatBadgeFelder: zeilen.reduce((n, z) => n + z.querySelectorAll('.brsprech-badge-input').length, 0),
                hatDatei: q('.brsprech-edit-dateien') !== null,
                hatTermin: q('.brsprech-kalender-btn') !== null,
                hatSaveCancel: q('.brsprech-edit-save') !== null && q('.brsprech-edit-cancel') !== null,
            };
        })()`);
        if (!neueZeile.zweiZeilen || !neueZeile.bereich || !neueZeile.leer || neueZeile.hatBadgeFelder < 2 || !neueZeile.hatDatei || !neueZeile.hatTermin || !neueZeile.hatSaveCancel) {
            throw new Error(`Neue Edit-Zeile muss 2-zeilig leer vorbefüllt sein (Haupt: Bereich-Default/Badges/Inhalt/Aktion; Neben: Termin/Datei/Save/Cancel), got ${JSON.stringify(neueZeile)}`);
        }
        // Badge-Felder + Datei-Upload direkt in der Zeile, dann speichern → POST + Anhang-Upload + Redirect
        await api.evaluate(`(() => {
            const tr = document.querySelector(${JSON.stringify(neueZeileSel)});
            const input = tr.querySelector('#brsprech-edit-beteiligte-neu .brsprech-badge-text');
            input.value = 'Smoke-Badge';
            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
            tr.querySelector('.brsprech-edit-bereich').value = 'post';
            tr.querySelector('.brsprech-edit-kurzinhalt').value = 'Smoke-Ereignis via Zeile';
            const tagInput = tr.querySelector('#brsprech-edit-tags-neu .brsprech-badge-text');
            tagInput.value = 'zeile';
            tagInput.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
            tr.querySelector('.brsprech-edit-aktion').value = 'Person informiert';
            const fileInput = document.querySelector('#brsprech-sp-${created.id} .brsprech-eintraege-table tbody tr[data-entry-id="neu"]:last-child .brsprech-edit-dateien') || tr.querySelector('.brsprech-edit-dateien');
            const dt = new DataTransfer();
            dt.items.add(new File(['smoke-zeilen-anhang'], 'zeile.txt', { type: 'text/plain' }));
            fileInput.files = dt.files;
        })()`);
        const badgeCount = await api.evaluate(`document.querySelectorAll(${JSON.stringify(neueZeileSel)} + ' .brsprech-badges .brsprech-badge').length`);
        if (badgeCount < 2) {
            throw new Error(`Badges müssen in den Eingabefeldern erscheinen, got ${badgeCount}`);
        }
        // Autosave: Sobald ein Feld der neuen Zeile Inhalt hat, wird ohne Klick gespeichert (Zeile bekommt serverseitige ID)
        await api.evaluate(`(() => {
            const inp = document.querySelector(${JSON.stringify(neueZeileSel)} + ' .brsprech-edit-kurzinhalt');
            inp.dispatchEvent(new Event('input', { bubbles: true }));
        })()`);
        await api.waitFor(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/eintraege'));
            const body = await response.json();
            return (body.eintraege || []).some(x => x.kurzinhalt === 'Smoke-Ereignis via Zeile');
        })()`, 'Autosave legt den Eintrag an, sobald ein Feld Inhalt hat (ohne Klick auf Speichern)', 15000);
        await api.waitFor(`document.querySelector('#brsprech-sp-${created.id} .brsprech-eintraege-table tbody tr:last-child').getAttribute('data-entry-id') !== 'neu'`, 'Zeile trägt nach dem Autosave die serverseitige ID', 15000);
        const autosaveId = await api.evaluate(`document.querySelector('#brsprech-sp-${created.id} .brsprech-eintraege-table tbody tr:last-child').getAttribute('data-entry-id')`);
        if (!autosaveId || autosaveId === 'neu') {
            throw new Error(`Nach dem Autosave muss die Zeile eine serverseitige ID tragen, got ${autosaveId}`);
        }
        await api.evaluate(`document.querySelector('#brsprech-sp-${created.id} .brsprech-eintraege-table tbody tr:last-child .brsprech-edit-save').click()`);
        await api.waitFor(`document.readyState === 'complete' && typeof OC !== 'undefined' && performance.timeOrigin !== ${t0Zeile} && (() => { const text = Array.from(document.querySelectorAll('#brsprech-sp-${created.id} .brsprech-eintraege-table tbody tr')).map(tr => tr.textContent).join(' '); return text.includes('Smoke-Ereignis via Zeile') && text.includes('Smoke-Badge') && text.includes('zeile') && text.includes('zeile.txt'); })()`, 'Neu erfasste Zeile inkl. Badges, Tag und Anhang erscheint nach Reload in der Detail-Tabelle (über Haupt-/Nebenzeile verteilt)', 30000);
        // UI: Stift schaltet die Eintrags-Zeile direkt in den Inline-Edit-Modus (vorbefüllte Felder), Speichern ist PUT
        await api.waitFor(`document.readyState === 'complete' && document.querySelector('#brsprech-sp-${created.id} .brsprech-eintrag-bearbeiten') !== null`, 'Stift-Button nach Reload vorhanden', 30000);
        const editEntryId = await api.evaluate(`document.querySelector('#brsprech-sp-${created.id} .brsprech-eintrag-bearbeiten').getAttribute('data-entry-id')`);
        const editRowSel = `#brsprech-sp-${created.id} tr[data-entry-id="${editEntryId}"]`;
        await api.evaluate(`document.querySelector('#brsprech-sp-${created.id} .brsprech-eintrag-bearbeiten').click()`);
        await api.waitFor(`document.readyState === 'complete' && document.querySelector(${JSON.stringify(editRowSel)} + ' .brsprech-edit-bereich') !== null`, 'Zeile im Inline-Edit-Modus mit Bereich-Select', 15000);
        const prefill = await api.evaluate(`(() => {
            const zeilen = Array.from(document.querySelectorAll(${JSON.stringify(editRowSel)}));
            const q = sel => { for (const z of zeilen) { const el = z.querySelector(sel); if (el) return el } return null };
            const qa = sel => zeilen.reduce((n, z) => n + z.querySelectorAll(sel).length, 0);
            return {
                zweiEditZeilen: zeilen.length === 2,
                bereich: (q('.brsprech-edit-bereich') || {}).value || '',
                kurzinhalt: (q('.brsprech-edit-kurzinhalt') || {}).value || '',
                hatBadgeInput: qa('.brsprech-badge-input'),
                hatSaveCancel: q('.brsprech-edit-save') !== null && q('.brsprech-edit-cancel') !== null,
                saveTitel: (q('.brsprech-edit-save') || {}).getAttribute('title') || '',
                keinAblageFeld: qa('.brsprech-edit-digital') === 0,
                aktionCombobox: q('.brsprech-edit-aktion') !== null && q('.brsprech-edit-aktion').getAttribute('list') === 'brsprech-aktion-datalist-inline',
                terminInputs: qa('input[type="date"]') + qa('input[type="time"]') + qa('input[type="datetime-local"]'),
                hatKalenderBtn: q('.brsprech-kalender-btn') !== null,
            };
        })()`);
        if (!prefill.zweiEditZeilen) {
            throw new Error('Inline-Edit muss 2-zeilig sein (Haupt- + Nebenzeile)');
        }
        if (!prefill.bereich || !prefill.kurzinhalt) {
            throw new Error(`Inline-Edit muss Felder vorbefüllen, got ${JSON.stringify(prefill)}`);
        }
        if (prefill.hatBadgeInput < 2) {
            throw new Error('Inline-Edit muss Badge-Eingabefelder für Beteiligte und Tags enthalten');
        }
        if (!prefill.hatSaveCancel || !prefill.saveTitel) {
            throw new Error('Inline-Edit braucht Speichern/Abbrechen-Icon-Buttons mit Tooltip');
        }
        if (prefill.terminInputs !== 0 || !prefill.hatKalenderBtn) {
            throw new Error(`Termin-Zelle der Edit-Zeile darf keine Datumsfelder zeigen, nur den Kalender-Button fürs Overlay, got ${JSON.stringify(prefill)}`);
        }
        // Termin in der Edit-Zeile nur über das Kalender-Overlay erreichbar
        await api.evaluate(`(() => {
            const zeilen = Array.from(document.querySelectorAll(${JSON.stringify(editRowSel)}));
            const btn = zeilen.map(z => z.querySelector('.brsprech-kalender-btn')).find(b => b);
            btn.click();
        })()`);
        await api.waitFor(`document.getElementById('brsprech-kalender-dialog') && document.getElementById('brsprech-kalender-dialog').open === true`, 'Kalender-Overlay aus der Edit-Zeile geöffnet', 15000);
        await api.evaluate(`document.getElementById('brsprech-kalender-abbrechen').click()`);
        await api.waitFor(`document.getElementById('brsprech-kalender-dialog').open === false`, 'Kalender-Overlay wieder geschlossen', 15000);
        if (!prefill.keinAblageFeld || !prefill.aktionCombobox) {
            throw new Error(`Edit-Zeile ohne Ablage-Checkbox, dafür Aktion als Combobox erwartet, got ${JSON.stringify(prefill)}`);
        }
        await api.evaluate(`(() => {
            const zeilen = Array.from(document.querySelectorAll(${JSON.stringify(editRowSel)}));
            zeilen[0].querySelector('.brsprech-edit-kurzinhalt').value = 'Smoke-Ereignis inline bearbeitet';
            const save = zeilen.map(z => z.querySelector('.brsprech-edit-save')).find(b => b);
            save.click();
        })()`);
        await api.waitFor(`document.readyState === 'complete' && Array.from(document.querySelectorAll('#brsprech-sp-${created.id} .brsprech-eintraege-table tbody tr')).map(tr => tr.textContent).join(' ').includes('Smoke-Ereignis inline bearbeitet')`, 'Inline bearbeitetes Ereignis erscheint nach PUT-Reload in der Tabelle', 30000);
        // UI: Stift an einem Eintrag schaltet dessen Zeile inline bearbeitbar (vorbefüllt inkl. Anhangliste), Speichern ist PUT
        const entryRowSel = `#brsprech-sp-${created.id} tr[data-entry-id="${createdEntry.id}"]`;
        await api.waitFor(`document.readyState === 'complete' && document.querySelector('.brsprech-eintrag-bearbeiten[data-entry-id="${createdEntry.id}"]') !== null`, 'Stift am Smoke-Eintrag vorhanden', 30000);
        await api.evaluate(`document.querySelector('.brsprech-eintrag-bearbeiten[data-entry-id="${createdEntry.id}"]').click()`);
        await api.waitFor(`document.querySelector(${JSON.stringify(entryRowSel)} + ' .brsprech-edit-kurzinhalt') !== null`, 'Inline-Edit-Modus am Smoke-Eintrag', 15000);
        const inlinePrefill = await api.evaluate(`(document.querySelector(${JSON.stringify(entryRowSel)} + ' .brsprech-edit-kurzinhalt') || {}).value || ''`);
        if (!inlinePrefill) {
            throw new Error('Inline-Edit muss den bisherigen Inhalt vorbefüllen');
        }
        const inlineAnhang = await api.evaluate(`Array.from(document.querySelectorAll(${JSON.stringify(entryRowSel)} + ' .brsprech-edit-anhaenge')).some(el => el.textContent.includes('smoke.txt'))`);
        if (!inlineAnhang) {
            throw new Error('Bestehende Anhänge müssen in der Inline-Zeile gelistet sein');
        }
        await api.evaluate(`(() => {
            const zeilen = Array.from(document.querySelectorAll(${JSON.stringify(entryRowSel)}));
            const q = sel => { for (const z of zeilen) { const el = z.querySelector(sel); if (el) return el } return null };
            q('.brsprech-edit-kurzinhalt').value = 'Smoke-Eintrag per Stift geändert';
            q('.brsprech-edit-save').click();
        })()`);
        await api.waitFor(`document.readyState === 'complete' && Array.from(document.querySelectorAll('#brsprech-sp-${created.id} .brsprech-eintraege-table tbody tr')).map(tr => tr.textContent).join(' ').includes('Smoke-Eintrag per Stift geändert')`, 'Per Stift inline geänderter Eintrag erscheint nach Reload', 30000);
        // UI: "→ Fallaufnahme" in der Inline-Zeile kopiert den Inhalt in die Fall-Notiz und öffnet den Fall-Dialog
        await api.waitFor(`document.readyState === 'complete' && document.querySelector('.brsprech-eintrag-bearbeiten[data-entry-id="${createdEntry.id}"]') !== null`, 'Stift nach Inline-Save vorhanden', 30000);
        await api.evaluate(`document.querySelector('.brsprech-eintrag-bearbeiten[data-entry-id="${createdEntry.id}"]').click()`);
        await api.waitFor(`document.querySelector(${JSON.stringify(entryRowSel)} + ' .brsprech-edit-zu-fallaufnahme') !== null`, 'Inline-Zeile wieder im Edit-Modus', 15000);
        await api.evaluate(`document.querySelector(${JSON.stringify(entryRowSel)} + ' .brsprech-edit-zu-fallaufnahme').click()`);
        await api.waitFor(`document.getElementById('brsprech-fall-dialog').open === true`, 'Fall-Dialog über Fallaufnahme geöffnet');
        const fallNotiz = await api.evaluate(`document.querySelector('#brsprech-fall-create [name="notiz"]').value`);
        if (fallNotiz !== 'Smoke-Eintrag per Stift geändert') {
            throw new Error(`Fallaufnahme muss den Inhalt in die Notiz kopieren, got: ${fallNotiz}`);
        }
        const fallPreset = await api.evaluate(`String(document.getElementById('brsprech-fall-sp').value) === '${created.id}' && document.getElementById('brsprech-fall-eintrag').value === '${createdEntry.id}'`);
        if (!fallPreset) {
            throw new Error('Fall-Dialog muss Sprechstunde und verknüpften Eintrag vorbelegen');
        }
        await api.evaluate(`document.getElementById('brsprech-fall-dialog').close()`);
        // UI: "In Kalender eintragen" öffnet das Overlay in Kalender-Optik (Datum/Beginn/Ende + Zielkalender-Auswahl)
        await api.waitFor(`document.readyState === 'complete' && document.querySelector('.brsprech-kalender-btn[data-entry-id="${terminEntry.id}"]') !== null`, 'Kalender-Button am Termin-Eintrag vorhanden', 30000);
        const triggerIcon = await api.evaluate(`(() => {
            const b = document.querySelector('.brsprech-kalender-btn[data-entry-id="${terminEntry.id}"]');
            return { istIcon: b.querySelector('svg.brsprech-kalender-icon') !== null, tooltip: b.getAttribute('title') || '', aria: b.getAttribute('aria-label') || '' };
        })()`);
        if (!triggerIcon.istIcon || !triggerIcon.tooltip || !triggerIcon.aria) {
            throw new Error(`Kalender-Trigger muss kleines Icon mit Tooltip sein, got ${JSON.stringify(triggerIcon)}`);
        }
        await api.evaluate(`document.querySelector('.brsprech-kalender-btn[data-entry-id="${terminEntry.id}"]').click()`);
        await api.waitFor(`document.getElementById('brsprech-kalender-dialog') && document.getElementById('brsprech-kalender-dialog').open === true`, 'Kalender-Overlay geöffnet', 15000);
        const kalenderFelder = await api.evaluate(`(() => {
            const d = document.getElementById('brsprech-kalender-dialog');
            const sel = document.getElementById('brsprech-kalender-auswahl');
            const punkt = document.getElementById('brsprech-kalender-farbpunkt');
            return {
                hatKopf: !!d.querySelector('.brsprech-kalender-kopf'),
                hatTitel: (d.querySelector('#brsprech-kalender-summary') || {}).placeholder === 'Titel',
                hatVonBisZeilen: d.querySelectorAll('.brsprech-kalender-zeile').length === 2,
                hatDatum: !!d.querySelector('#brsprech-kalender-datum'),
                hatBeginn: !!d.querySelector('#brsprech-kalender-beginn'),
                hatEnde: !!d.querySelector('#brsprech-kalender-ende'),
                hatEndeDatum: !!d.querySelector('#brsprech-kalender-ende-datum'),
                datumWert: document.getElementById('brsprech-kalender-datum').value,
                beginnWert: document.getElementById('brsprech-kalender-beginn').value,
                endeDatumWert: document.getElementById('brsprech-kalender-ende-datum').value,
                optionen: Array.from(sel.options).map(o => o.value),
                defaultAuswahl: sel.value,
                hatFarbpunkt: punkt !== null,
                farbpunktFarbe: punkt ? punkt.style.backgroundColor : '',
                optionenFarben: Array.from(sel.options).map(o => o.dataset.color || ''),
            };
        })()`);
        if (!kalenderFelder.hatDatum || !kalenderFelder.hatBeginn || !kalenderFelder.hatEnde || !kalenderFelder.hatEndeDatum) {
            throw new Error(`Kalender-Overlay braucht Von/Bis mit Datum+Zeit, got ${JSON.stringify(kalenderFelder)}`);
        }
        if (!kalenderFelder.hatKopf || !kalenderFelder.hatTitel || !kalenderFelder.hatVonBisZeilen) {
            throw new Error(`Kalender-Overlay braucht Editor-Kopf (Farbpunkt+Auswahl), Titel-Feld und Von/Bis-Zeilen, got ${JSON.stringify(kalenderFelder)}`);
        }
        if (!kalenderFelder.datumWert || !kalenderFelder.beginnWert || !kalenderFelder.endeDatumWert) {
            throw new Error('Kalender-Overlay muss Von/Bis (Datum+Zeit) aus dem Eintrag vorbefüllen');
        }
        if (!kalenderFelder.optionen.includes('personal') || kalenderFelder.defaultAuswahl !== 'personal') {
            throw new Error(`Zielkalender-Auswahl muss 'personal' vorwählen, got ${JSON.stringify(kalenderFelder.optionen)} default=${kalenderFelder.defaultAuswahl}`);
        }
        if (!kalenderFelder.hatFarbpunkt || !kalenderFelder.farbpunktFarbe || !kalenderFelder.optionenFarben.some(f => f)) {
            throw new Error(`Kalender-Auswahl braucht Farbpunkt mit Kalenderfarbe, got ${JSON.stringify(kalenderFelder)}`);
        }
        const t0 = await api.evaluate(`performance.timeOrigin`);
        await api.evaluate(`(() => {
            document.getElementById('brsprech-kalender-datum').value = '2026-12-01';
            document.getElementById('brsprech-kalender-beginn').value = '10:00';
            document.getElementById('brsprech-kalender-ende-datum').value = '2026-12-01';
            document.getElementById('brsprech-kalender-ende').value = '10:30';
            document.getElementById('brsprech-kalender-auswahl').value = 'personal';
            document.getElementById('brsprech-kalender-form').requestSubmit();
        })()`);
        await api.waitFor(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/eintraege'));
            const body = await response.json();
            const e = body.eintraege.find(x => x.id === ${terminEntry.id});
            return !!(e && e.kalender_event_uid);
        })()`, 'kalender_event_uid nach UI-Submit am Eintrag gesetzt', 30000);
        await api.waitFor(`document.readyState === 'complete' && typeof OC !== 'undefined' && performance.timeOrigin !== ${t0} && document.getElementById('brsprechstundenbuch-app') !== null`, 'Reload nach Kalender-Submit abgeschlossen', 30000);
        // UI: Zurück zur Übersicht schaltet wieder auf die Tabelle um
        await api.waitFor(`document.readyState === 'complete' && document.querySelector('#brsprech-sp-${created.id} .brsprech-zurueck') !== null`, 'Detail nach Kalender-Reload gerendert', 30000);
        await api.evaluate(`document.querySelector('#brsprech-sp-${created.id} .brsprech-zurueck').click()`);
        await api.waitFor(`document.getElementById('brsprech-uebersicht').hidden === false && getComputedStyle(document.getElementById('brsprech-uebersicht')).display !== 'none'`, 'Zurück zur Übersicht');
        // UI: +Ereignis in einer leeren Sprechstunde (0 Einträge) — Tabelle wird trotzdem gerendert, neue Edit-Zeile erscheint, Abbrechen räumt auf
        const emptyDate = new Date(Date.now() + 86400000 * (400 + Math.floor(Math.random() * 300))).toISOString().slice(0, 10);
        const emptyCreate = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ date: ${JSON.stringify(emptyDate)} }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (emptyCreate.status !== 201) {
            throw new Error(`Leere Sprechstunde anlegen erwartet 201, got ${emptyCreate.status}: ${emptyCreate.body}`);
        }
        const emptySp = JSON.parse(emptyCreate.body).sprechstunde;
        const t0Leer = await api.evaluate(`performance.timeOrigin`);
        await api.evaluate(`window.location.href = OC.generateUrl('/apps/brsprechstundenbuch/') + '?oeffnen=${emptySp.id}'`);
        await api.waitFor(`document.readyState === 'complete' && typeof OC !== 'undefined' && performance.timeOrigin !== ${t0Leer} && document.querySelector('#brsprech-sp-${emptySp.id} .brsprech-ereignis-plus') !== null`, 'Leere Sprechstunde via oeffnen geöffnet', 30000);
        await api.waitFor(`document.querySelector('#brsprech-sp-${emptySp.id} .brsprech-eintraege-table tbody') !== null`, 'Eintrags-Tabelle wird auch bei 0 Einträgen gerendert', 15000);
        await api.evaluate(`document.querySelector('#brsprech-sp-${emptySp.id} .brsprech-ereignis-plus').click()`);
        await api.waitFor(`document.querySelector('#brsprech-sp-${emptySp.id} .brsprech-eintraege-table tbody tr[data-entry-id="neu"] .brsprech-edit-bereich') !== null`, '+Ereignis hängt in leerer Sprechstunde eine Edit-Zeile an', 15000);
        await api.evaluate(`document.querySelector('#brsprech-sp-${emptySp.id} tr[data-entry-id="neu"] .brsprech-edit-cancel').click()`);
        await api.waitFor(`document.readyState === 'complete' && document.querySelector('#brsprech-sp-${emptySp.id} tr[data-entry-id="neu"]') === null`, 'Abbrechen entfernt die neue Zeile wieder', 15000);
        // Admin-Bereichskonfiguration: GET liefert Detail-Liste mit Label + Eintrags-Anzahl
        const adminList = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'));
            return { status: response.status, body: await response.text() };
        })()`);
        const adminListBody = JSON.parse(adminList.body);
        if (adminList.status !== 200 || !Array.isArray(adminListBody.bereiche) || !adminListBody.aktive_bereiche.includes('post')) {
            throw new Error(`Admin-List erwartet 200 mit Detail-Liste, got ${adminList.status}: ${adminList.body}`);
        }
        const adminTel = adminListBody.bereiche.find(b => b.key === 'post');
        if (!adminTel || adminTel.label !== 'Post' || typeof adminTel.anzahl_eintraege !== 'number') {
            throw new Error(`Admin-List muss label + anzahl_eintraege liefern, got ${JSON.stringify(adminTel)}`);
        }
        // tel wurde per UI gelöscht (zugeordnet): Eintrags-Liste enthält kein tel mehr
        const eintraegeAfterReassign = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/eintraege'));
            return { status: response.status, body: await response.text() };
        })()`);
        const eintraegeListe = JSON.parse(eintraegeAfterReassign.body).eintraege || [];
        if (eintraegeListe.some(e => e.bereich === 'tel')) {
            throw new Error('Nach dem Zuordnen darf kein Eintrag mehr den Bereich tel haben');
        }
        // POST: leere Menge → 422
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
        // POST: Bereich mit Einträgen ohne Verfahren → 422 mit key + anzahl_eintraege (besuch hat den Termin-Eintrag)
        const adminNoVerfahren = await api.evaluate(`(async () => {
            const list = await (await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'))).json();
            const ohne = list.bereiche.filter(b => b.key !== 'besuch').map(b => ({ key: b.key, label: b.label }));
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereiche: ohne }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        const noVerfahrenBody = JSON.parse(adminNoVerfahren.body);
        if (adminNoVerfahren.status !== 422 || noVerfahrenBody.key !== 'besuch' || !(noVerfahrenBody.anzahl_eintraege > 0)) {
            throw new Error(`Löschen mit Einträgen ohne Verfahren erwartet 422 + key + anzahl, got ${adminNoVerfahren.status}: ${adminNoVerfahren.body}`);
        }
        // POST: behalten → 200, Label archiviert, Einträge unverändert
        const adminBehalten = await api.evaluate(`(async () => {
            const list = await (await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'))).json();
            const ohne = list.bereiche.filter(b => b.key !== 'besuch').map(b => ({ key: b.key, label: b.label }));
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereiche: ohne, loeschungen: { besuch: { verfahren: 'behalten' } } }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (adminBehalten.status !== 200 || JSON.parse(adminBehalten.body).archivierte_labels.besuch !== 'Besuch') {
            throw new Error(`Behalten erwartet 200 + archiviertes Label, got ${adminBehalten.status}: ${adminBehalten.body}`);
        }
        // POST: Default wiederherstellen (tel/besuch wieder anlegen) → 200 mit 7 Bereichen
        const adminSet = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereiche: [
                    { key: 'post', label: 'Post' }, { key: 'tel', label: 'Telefon' }, { key: 'email', label: 'E-Mail' },
                    { key: 'fax', label: 'Fax' }, { key: 'kopano', label: 'Kopano' }, { key: 'besuch', label: 'Besuch' }, { key: 'todo', label: 'TODOs' },
                ] }),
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
