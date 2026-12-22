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
    // Header/Initial-Statustext entfallen: JS-ran-Signal ist die sticky App-Menüzeile
    // (--brsprech-suite-top wird per JS unter das Suite-Menü gesetzt) samt Tabs und Status-Element
    await api.waitFor(`document.getElementById('brsprech-menueleiste') !== null && document.getElementById('brsprech-menueleiste').style.getPropertyValue('--brsprech-suite-top') !== '' && document.getElementById('tab-sprechstunden') !== null && document.getElementById('brsprechstundenbuch-status') !== null && getComputedStyle(document.getElementById('brsprech-menueleiste')).position === 'sticky'`, 'JS initialisiert (Menüzeile sticky unter Suite-Menü, Tabs, Status-Element)');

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
        // Idempotenz: Standard-Bereiche sicherstellen (frühere Läufe können bereiche gelöscht haben)
        const ensureConfig = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereiche: [
                    { key: 'post', label: 'Post' }, { key: 'email', label: 'E-Mail' }, { key: 'fax', label: 'Fax' },
                    { key: 'kopano', label: 'Kopano' }, { key: 'besuch', label: 'Besuch' }, { key: 'todo', label: 'TODOs' },
                ] }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (ensureConfig.status !== 200) {
            throw new Error(`Bereichs-Config sicherstellen erwartet 200, got ${ensureConfig.status}: ${ensureConfig.body}`);
        }
        let created = null;
        for (let attempt = 0; attempt < 8 && !created; attempt++) {
            const date = new Date(Date.now() + 86400000 * (40 + Math.floor(Math.random() * 300))).toISOString().slice(0, 10);
            const createResult = await api.evaluate(`(async () => {
                const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                    body: JSON.stringify({ date: ${JSON.stringify(date)} }),
                });
                return { status: response.status, body: await response.text() };
            })()`);
            if (createResult.status === 201) {
                created = JSON.parse(createResult.body).sprechstunde;
            } else if (createResult.status !== 409) {
                throw new Error(`Anlegen erwartet 201, got ${createResult.status}: ${createResult.body}`);
            }
        }
        if (!created) {
            // Alle acht Zufallsdaten waren belegt: vorhandene Sprechstunde wiederverwenden
            const reuse = await api.evaluate(`(async () => {
                const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden'));
                return { status: response.status, body: await response.text() };
            })()`);
            const existing = JSON.parse(reuse.body).sprechstunden;
            if (reuse.status !== 200 || !existing.length) {
                throw new Error(`Sprechstunde anlegen und wiederverwenden fehlgeschlagen: ${reuse.status}: ${reuse.body}`);
            }
            created = existing[0];
        }
        const entryResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/eintraege'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereich: 'post', beteiligte: ['Browser-Smoke'], tags: ['smoke'], kurzinhalt: 'Smoke-Eintrag', aktion: 'dokumentiert', digital: true, wichtig: true }),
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
        if (entriesResult.status !== 200 || !entries.eintraege.some(e => e.bereich === 'post' && e.wichtig === true)) {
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
        if (!vorschlaege.tags.includes('DPA') || !vorschlaege.tags.includes('smoke')) {
            throw new Error(`Vorschläge müssen gemeinsamen Pool (DPA...) + verwendete Tags liefern, got: ${vorschlaegeResult.body}`);
        }
        // Capability: Tag-Pool ist öffentlich (z. B. für künftige Protokolle) verfügbar
        const capsResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/ocs/v2.php/cloud/capabilities'), { headers: { 'OCS-APIRequest': 'true', 'Accept': 'application/json' } });
            const body = await response.json();
            return body.ocs.data.capabilities.brsprechstundenbuch || null;
        })()`);
        if (!capsResult || !Array.isArray(capsResult.tag_pool) || !capsResult.tag_pool.includes('DPA')) {
            throw new Error(`Capability brsprechstundenbuch.tag_pool muss den Pool liefern, got: ${JSON.stringify(capsResult)}`);
        }
        // Eintrag aktualisieren: PUT ohne CSRF → 412, PUT mit Token → 200 mit abgeleitetem absender
        const updateNoCsrf = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/eintraege/${createdEntry.id}'), {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ bereich: 'post', kurzinhalt: 'Smoke-Eintrag aktualisiert' }),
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
                body: JSON.stringify({ bereich: 'post', beteiligte: ['Browser-Smoke', 'Smoke-Zwei'], tags: ['smoke', 'aktualisiert'], kurzinhalt: 'Smoke-Eintrag aktualisiert', aktion: 'dokumentiert', digital: true, wichtig: true }),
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
                body: JSON.stringify({ date: ${JSON.stringify(String(created.date ?? created.sprechstunde_date ?? '').slice(0, 10))} }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (duplicateResult.status !== 409) {
            throw new Error(`Duplikat erwartet 409, got ${duplicateResult.status}: ${duplicateResult.body}`);
        }
        const fallToken = 'Smoke' + Math.floor(Math.random() * 1000000)
        // Einzelfall aus dem Smoke-Eintrag anlegen (201), dann Status wechseln (200), ungültiger Übergang (422)
        const entry = entries.eintraege.find(e => e.bereich === 'post' && e.wichtig === true)
        const fallResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/faelle'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ eintrag_id: ${entry.id}, thema: 'Browser-${fallToken}-Fall', kontakt_name: '${fallToken}', notiz: 'aus Smoke-Eintrag' }),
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
        // Drei Fälle für die Suchrangfolge Name > Tag > Volltext (zufälliges Query, damit Altdaten nicht dazwischenfunken)
        const rankQuery = 'smokerank' + Math.floor(Math.random() * 1000000)
        const mkFall = async body => {
            const r = await api.evaluate(`(async () => {
                const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/faelle'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                    body: JSON.stringify(${JSON.stringify(body)}),
                });
                return { status: response.status, body: await response.text() };
            })()`)
            if (r.status !== 201) throw new Error('Rangfolge-Fall erwartet 201: ' + r.body)
            return JSON.parse(r.body).fall
        }
        const fallName = await mkFall({ thema: 'Anderer Fall', kontakt_name: rankQuery + ' Admin', notiz: '' })
        const fallText = await mkFall({ thema: rankQuery + '-Textfall', kontakt_name: 'Info', notiz: '' })
        const fallTagRaw = await mkFall({ thema: 'Tagfall', kontakt_name: 'Zed', notiz: '' })
        const tagPut = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle/${fallTagRaw.id}'), {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ tags: ['${rankQuery}'] }),
            });
            return response.status
        })()`)
        if (tagPut !== 200) throw new Error('Tag per PUT erwartet 200, got ' + tagPut)
        const fallTag = fallTagRaw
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
        const startMinimal = await api.evaluate(`document.getElementById('brsprech-detail-host').innerHTML === '' && document.getElementById('brsprech-dialogs').innerHTML === '' && document.getElementById('brsprech-kalender-dialog') === null && document.querySelector('.brsprech-sp-detail') === null && document.getElementById('brsprech-uebersicht').hidden === false && document.getElementById('brsprech-menueleiste') !== null && document.getElementById('brsprech-zurueck-leiste').hidden === true`);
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
        const fallRow = await api.evaluate(`Array.from(document.querySelectorAll('#brsprech-faelle-table tbody tr')).some(tr => tr.textContent.includes('Browser-' + '${fallToken}' + '-Fall'))`);
        if (!fallRow) {
            throw new Error('Angelegter Fall fehlt in der Tabelle des Fälle-Tabs');
        }
        await api.evaluate(`document.getElementById('tab-einstellungen').click()`);
        await api.waitFor(`getComputedStyle(document.getElementById('panel-einstellungen')).display !== 'none' && getComputedStyle(document.getElementById('panel-faelle')).display === 'none'`, 'Einstellungen-Tab schaltet exklusiv');
        const bereicheItems = await api.evaluate(`Array.from(document.querySelectorAll('#brsprech-bereiche-tabelle tr[data-key]')).map(tr => ({ key: tr.getAttribute('data-key'), anzahl: tr.getAttribute('data-anzahl'), hatRename: tr.querySelector('.brsprech-bereich-rename') !== null, hatLoesch: tr.querySelector('.brsprech-bereich-loeschen') !== null, renameTitel: (tr.querySelector('.brsprech-bereich-rename') || {}).getAttribute('title') || '', loeschTitel: (tr.querySelector('.brsprech-bereich-loeschen') || {}).getAttribute('title') || '' }))`);
        if (bereicheItems.length < 6 || bereicheItems.some(b => !b.hatLoesch || !b.hatRename)) {
            throw new Error(`Einstellungen müssen die konfigurierten Bereichs-Zeilen (mind. 6) mit Rename- und Lösch-Icon-Button rendern, got ${JSON.stringify(bereicheItems)}`);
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
        // UI: Bereich MIT Alteinträgen löschen -> Lösch-Dialog fragt nach dem Verfahren (besuch hat Einträge)
        const besuchAnzahl = await api.evaluate(`Number(document.querySelector('#brsprech-bereiche-tabelle tr[data-key="besuch"]').getAttribute('data-anzahl'))`);
        if (!(besuchAnzahl > 0)) {
            throw new Error(`Bereich besuch muss Alteinträge haben (got ${besuchAnzahl})`);
        }
        await api.waitFor(`document.readyState === 'complete' && document.querySelector('#brsprech-bereiche-tabelle tr[data-key="besuch"] .brsprech-bereich-loeschen') !== null`, 'Lösch-Icon für besuch vorhanden', 30000);
        await api.evaluate(`document.querySelector('#brsprech-bereiche-tabelle tr[data-key="besuch"] .brsprech-bereich-loeschen').click()`);
        await api.waitFor(`document.getElementById('brsprech-bereich-loeschen-dialog') && document.getElementById('brsprech-bereich-loeschen-dialog').open === true`, 'Lösch-Dialog öffnet bei Alteinträgen');
        const dialogInfo = await api.evaluate(`document.getElementById('brsprech-bereich-loeschen-info').textContent`);
        if (!dialogInfo.includes(String(besuchAnzahl))) {
            throw new Error(`Lösch-Dialog muss die Anzahl nennen, got: ${dialogInfo}`);
        }
        const zielOptionen = await api.evaluate(`Array.from(document.querySelectorAll('#brsprech-bereich-loeschen-ziel option')).map(o => o.value)`);
        if (!zielOptionen.includes('post') || zielOptionen.includes('besuch')) {
            throw new Error(`Ziel-Select muss andere Bereiche ohne besuch enthalten, got ${zielOptionen}`);
        }
        await api.evaluate(`(() => {
            document.querySelector('input[name="verfahren"][value="zuordnen"]').checked = true;
            document.getElementById('brsprech-bereich-loeschen-ziel').value = 'post';
            document.getElementById('brsprech-bereich-loeschen-form').requestSubmit();
        })()`);
        await api.waitFor(`document.readyState === 'complete' && document.getElementById('tab-sprechstunden') !== null && document.querySelector('#brsprech-bereiche-tabelle tr[data-key="besuch"]') === null && document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"]') !== null`, 'besuch nach Zuordnen entfernt, smoke-bereich bleibt', 30000);
        // UI: Bereich OHNE Einträge (smoke-bereich) wird direkt ohne Dialog gelöscht
        await api.evaluate(`document.getElementById('tab-einstellungen').click()`);
        await api.waitFor(`getComputedStyle(document.getElementById('panel-einstellungen')).display !== 'none'`, 'Einstellungen-Tab nach Reload sichtbar', 30000);
        await api.waitFor(`document.readyState === 'complete' && document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"] .brsprech-bereich-loeschen') !== null`, 'Lösch-Icon für smoke-bereich nach Reload vorhanden', 30000);
        await api.evaluate(`document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"] .brsprech-bereich-loeschen').click()`);
        await api.waitFor(`document.readyState === 'complete' && document.getElementById('tab-sprechstunden') !== null && document.querySelector('#brsprech-bereiche-tabelle tr[data-key="smoke-bereich"]') === null`, 'Bereich ohne Einträge wird direkt gelöscht', 30000);
        // UI: Taglisten in den Einstellungen bearbeiten (Badges vorbefüllt, Freitext-Tag, speichern, wiederherstellen)
        await api.evaluate(`document.getElementById('tab-einstellungen').click()`);
        await api.waitFor(`getComputedStyle(document.getElementById('panel-einstellungen')).display !== 'none' && document.getElementById('brsprech-tags-pool') !== null`, 'Tag-Pool-Bereich in den Einstellungen sichtbar', 30000);
        const poolVorher = await api.evaluate(`Array.from(document.querySelectorAll('#brsprech-tags-pool .brsprech-badge')).map(b => b.getAttribute('data-value'))`);
        if (!poolVorher.includes('DPA') || !poolVorher.includes('Einzelfall') || !poolVorher.includes('ToDo')) {
            throw new Error(`Tag-Pool muss mit DPA/Einzelfall/ToDo vorbefüllt sein, got ${JSON.stringify(poolVorher)}`);
        }
        await api.evaluate(`(() => {
            const input = document.querySelector('#brsprech-tags-pool .brsprech-badge-text');
            input.value = 'SmokeTag';
            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
        })()`);
        await api.waitFor(`Array.from(document.querySelectorAll('#brsprech-tags-pool .brsprech-badge')).some(b => b.getAttribute('data-value') === 'SmokeTag')`, 'SmokeTag sammelt sich als Badge im Tag-Pool');
        const t0Tags = await api.evaluate(`performance.timeOrigin`);
        await api.evaluate(`document.getElementById('brsprech-tags-speichern').click()`);
        await api.waitFor(`document.readyState === 'complete' && performance.timeOrigin !== ${t0Tags} && Array.from(document.querySelectorAll('#brsprech-tags-pool .brsprech-badge')).some(b => b.getAttribute('data-value') === 'SmokeTag')`, 'Tag-Pool nach Reload gespeichert (SmokeTag persistiert)', 30000);
        const tagsApi = await api.evaluate(`(async () => { const r = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/tags')); const b = await r.json(); return { status: r.status, pool: b.tag_pool }; })()`);
        if (tagsApi.status !== 200 || !tagsApi.pool.includes('SmokeTag') || !tagsApi.pool.includes('DPA')) {
            throw new Error(`GET /api/admin/tags muss tag_pool mit SmokeTag + DPA liefern, got ${JSON.stringify(tagsApi)}`);
        }
        const capsAfter = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/ocs/v2.php/cloud/capabilities'), { headers: { 'OCS-APIRequest': 'true', 'Accept': 'application/json' } });
            return (await response.json()).ocs.data.capabilities.brsprechstundenbuch || null;
        })()`);
        if (!capsAfter || !capsAfter.tag_pool.includes('SmokeTag')) {
            throw new Error(`Capability tag_pool muss den gespeicherten Pool reflektieren, got ${JSON.stringify(capsAfter)}`);
        }
        await api.evaluate(`(async () => {
            await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/tags'), { method: 'POST', headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken }, body: JSON.stringify({ tags: ${JSON.stringify('POOLVORHER')} }) });
        })()`.replace('"POOLVORHER"', JSON.stringify(poolVorher)));
        const tagsApiRestore = await api.evaluate(`(async () => { const r = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/tags')); return (await r.json()).tag_pool; })()`);
        if (tagsApiRestore.includes('SmokeTag')) {
            throw new Error(`Tag-Pool muss nach dem Smoke wiederhergestellt sein, got ${JSON.stringify(tagsApiRestore)}`);
        }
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
        // Einzeiliges Layout: eine Zeile pro Eintrag (Bereich/Beteiligte/Inhalt/Tags/Aktion/Termin/Anhänge/Aktionen)
        const zeilenLayout = await api.evaluate(`(() => {
            const zeile = document.querySelector('#brsprech-sp-${created.id} tr.brsprech-zeile[data-entry-id="${terminEntry.id}"]');
            const ohneTermin = document.querySelector('#brsprech-sp-${created.id} tr.brsprech-zeile[data-entry-id="${createdEntry.id}"]');
            if (!zeile) return { fehler: 'brsprech-zeile fehlt' };
            const nebenCount = document.querySelectorAll('#brsprech-sp-${created.id} tr.brsprech-neben').length;
            const tds = Array.from(zeile.querySelectorAll('td'));
            const terminTd = tds[5];
            const anhangTd = tds[6];
            const aktionenTd = tds[7];
            const ohneTerminTds = ohneTermin ? Array.from(ohneTermin.querySelectorAll('td')) : [];
            const ohneTerminTd = ohneTerminTds[5];
            return {
                eineZeile: nebenCount === 0,
                zellen: tds.length,
                terminText: (terminTd.querySelector('.brsprech-termin-text') || {}).textContent || '',
                terminNurText: terminTd.querySelector('button') === null && !!terminTd.querySelector('.brsprech-termin-text'),
                ohneTerminLeer: !!ohneTerminTd && ohneTerminTd.querySelector('.brsprech-termin-text') === null && ohneTerminTd.querySelector('button') === null && ohneTerminTd.textContent.trim() === '',
                anhangLink: !!(anhangTd.querySelector('a.brsprech-anhang-link') && anhangTd.textContent.includes('smoke.txt')),
                keinAnhangBtnRead: anhangTd.querySelector('.brsprech-anhang-btn') === null,
                aktionen: aktionenTd.querySelectorAll('button').length === 2 && !!aktionenTd.querySelector('.brsprech-eintrag-bearbeiten') && !!aktionenTd.querySelector('.brsprech-mog-btn') && !aktionenTd.querySelector('.brsprech-korrektur-btn') && !aktionenTd.querySelector('.brsprech-fallaufnahme-btn'),
            };
        })()`);
        if (zeilenLayout.fehler || !zeilenLayout.eineZeile || zeilenLayout.zellen !== 8 || !zeilenLayout.terminNurText || !/\d{2}\.\d{2}\.\d{2} \d{2}:\d{2}–\d{2}:\d{2}/.test(zeilenLayout.terminText) || !zeilenLayout.ohneTerminLeer || !zeilenLayout.anhangLink || !zeilenLayout.keinAnhangBtnRead || !zeilenLayout.aktionen) {
            throw new Error(`Einzeiliges Layout (8 Zellen, Termin als Text dd.mm.YY HH:ii–HH:ii ohne Button, Anhang als Download-Link, Aktionen = Stift + MoG-Button) erwartet, got ${JSON.stringify(zeilenLayout)}`);
        }
        // 2-zeiliger Eintrag: Inhalt bricht um (pre-line), beide Zeilen sichtbar
        const zweiZeilen = await api.evaluate(`(() => {
            const tr = document.querySelector('#brsprech-sp-${created.id} tr.brsprech-zeile[data-entry-id="${zweizeilenEntry.id}"]');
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
                eineZeile: zeilen.length === 1,
                bereich: (q('.brsprech-edit-bereich') || {}).value || '',
                leer: (q('.brsprech-edit-kurzinhalt') || {}).value === '',
                hatBadgeFelder: zeilen.reduce((n, z) => n + z.querySelectorAll('.brsprech-badge-input').length, 0),
                keinDateiInput: q('.brsprech-edit-dateien') === null,
                hatAnhangBtn: q('.brsprech-anhang-btn') !== null,
                hatTermin: q('.brsprech-kalender-btn') !== null,
                hatSaveCancel: q('.brsprech-edit-save') !== null && q('.brsprech-edit-cancel') !== null,
                inhaltKopf: (() => { const k = q('.brsprech-edit-inhalt-kopf'); const w = q('.brsprech-edit-wichtig'); const f = q('.brsprech-edit-zu-fallaufnahme'); const t = q('.brsprech-edit-kurzinhalt'); return !!k && !!w && w.type === 'checkbox' && !!f && !!t && k.contains(w) && k.contains(f) && k.parentElement && k.parentElement.contains(t) && t.getAttribute('rows') === '5' })(),
            };
        })()`);
        if (!neueZeile.eineZeile || !neueZeile.bereich || !neueZeile.leer || neueZeile.hatBadgeFelder < 2 || !neueZeile.keinDateiInput || !neueZeile.hatAnhangBtn || !neueZeile.hatTermin || !neueZeile.hatSaveCancel || !neueZeile.inhaltKopf) {
            throw new Error(`Neue Edit-Zeile muss einzeilig leer vorbefüllt sein (Bereich-Default/Badges/Inhalt/Aktion/Termin/Anhang-Button/Save/Cancel, kein Datei-Input; Wichtig-Checkbox + Fallaufnahme-Button in der Kopfzeile über dem 5-zeiligen Textfeld), got ${JSON.stringify(neueZeile)}`);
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
        })()`);
        const badgeCount = await api.evaluate(`document.querySelectorAll(${JSON.stringify(neueZeileSel)} + ' .brsprech-badges .brsprech-badge').length`);
        if (badgeCount < 2) {
            throw new Error(`Badges müssen in den Eingabefeldern erscheinen, got ${badgeCount}`);
        }
        // Datei-Upload in der neuen Zeile über das Anhang-Overlay (öffnet am Anhang-Button) per Drag'n'Drop
        await api.evaluate(`(() => {
            const tr = document.querySelector(${JSON.stringify(neueZeileSel)});
            tr.querySelector('.brsprech-anhang-btn').click();
        })()`);
        await api.waitFor(`document.getElementById('brsprech-anhang-dialog') && document.getElementById('brsprech-anhang-dialog').open === true`, 'Anhang-Overlay aus der neuen Zeile geöffnet', 15000);
        await api.evaluate(`(() => {
            const dz = document.querySelector('.brsprech-dropzone');
            const dt = new DataTransfer();
            dt.items.add(new File(['smoke-zeilen-anhang'], 'zeile.txt', { type: 'text/plain' }));
            dz.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: dt }));
        })()`);
        await api.waitFor(`document.querySelector('#brsprech-anhang-liste').textContent.includes('zeile.txt')`, 'Drag\'n\'Drop auf die Dropzone lädt hoch (Autosave der neuen Zeile + POST /anhaenge)', 20000);
        await api.evaluate(`document.getElementById('brsprech-anhang-abbrechen').click()`);
        await api.waitFor(`document.getElementById('brsprech-anhang-dialog').open === false`, 'Anhang-Overlay geschlossen', 15000);
        // Autosave wurde bereits durch den Drop auf die Dropzone ausgelöst (Feldinhalt vorhanden);
        // die Zeile hat dadurch ihre serverseitige ID bekommen (data-entry-id nicht mehr "neu")
        await api.waitFor(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${created.id}/eintraege'));
            const body = await response.json();
            return (body.eintraege || []).some(x => x.kurzinhalt === 'Smoke-Ereignis via Zeile');
        })()`, 'Autosave legt den Eintrag an, sobald ein Feld Inhalt hat (ohne Klick auf Speichern)', 15000);
        await api.waitFor(`(() => { const tr = document.querySelector('#brsprech-sp-${created.id} tr.brsprech-edit-zeile'); return !!tr && tr.getAttribute('data-entry-id') !== 'neu' })()`, 'Zeile trägt nach dem Autosave die serverseitige ID', 15000);
        const autosaveId = await api.evaluate(`document.querySelector('#brsprech-sp-${created.id} tr.brsprech-edit-zeile').getAttribute('data-entry-id')`);
        if (!autosaveId || autosaveId === 'neu') {
            throw new Error(`Nach dem Autosave muss die Zeile eine serverseitige ID tragen, got ${autosaveId}`);
        }
        await api.evaluate(`document.querySelector('#brsprech-sp-${created.id} tr.brsprech-edit-zeile .brsprech-edit-save').click()`);
        await api.waitFor(`document.readyState === 'complete' && typeof OC !== 'undefined' && performance.timeOrigin !== ${t0Zeile} && (() => { const text = Array.from(document.querySelectorAll('#brsprech-sp-${created.id} .brsprech-eintraege-table tbody tr')).map(tr => tr.textContent).join(' '); const tr = document.querySelector('#brsprech-sp-${created.id} tr[data-entry-id="${autosaveId}"]'); const link = tr ? tr.querySelector('a.brsprech-anhang-link') : null; return text.includes('Smoke-Ereignis via Zeile') && text.includes('Smoke-Badge') && text.includes('zeile') && !!tr && !tr.classList.contains('brsprech-edit-zeile') && !!link && link.textContent.includes('zeile.txt'); })()`, 'Neu erfasste Zeile inkl. Badges/Tag erscheint nach Reload als Lese-Zeile; Anhang als Download-Link in der Zeile (kein Button mehr)', 30000);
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
                eineEditZeile: zeilen.length === 1,
                bereich: (q('.brsprech-edit-bereich') || {}).value || '',
                kurzinhalt: (q('.brsprech-edit-kurzinhalt') || {}).value || '',
                hatBadgeInput: qa('.brsprech-badge-input'),
                hatSaveCancel: q('.brsprech-edit-save') !== null && q('.brsprech-edit-cancel') !== null,
                saveTitel: (q('.brsprech-edit-save') || {}).getAttribute('title') || '',
                keinAblageFeld: qa('.brsprech-edit-digital') === 0,
                aktionCombobox: q('.brsprech-edit-aktion') !== null && q('.brsprech-edit-aktion').getAttribute('list') === 'brsprech-aktion-datalist-inline',
                terminInputs: qa('input[type="date"]') + qa('input[type="time"]') + qa('input[type="datetime-local"]'),
                hatKalenderBtn: q('.brsprech-kalender-btn') !== null,
                hatWichtigCheckbox: q('.brsprech-edit-wichtig') !== null && q('.brsprech-edit-wichtig').type === 'checkbox',
                inhaltKopf: (() => { const k = q('.brsprech-edit-inhalt-kopf'); const w = q('.brsprech-edit-wichtig'); const f = q('.brsprech-edit-zu-fallaufnahme'); const t = q('.brsprech-edit-kurzinhalt'); return !!k && !!w && !!f && !!t && k.contains(w) && k.contains(f) && k.parentElement && k.parentElement.contains(t) && t.getAttribute('rows') === '5' })(),
            };
        })()`);
        if (!prefill.eineEditZeile) {
            throw new Error('Inline-Edit muss einzeilig sein (eine Zeile mit allen Feldern + Anhang-Button)');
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
        if (!prefill.hatWichtigCheckbox || !prefill.inhaltKopf) {
            throw new Error(`Edit-Zeile braucht Wichtig-Checkbox + Fallaufnahme-Button in der Kopfzeile über dem 5-zeiligen Textfeld, got ${JSON.stringify(prefill)}`);
        }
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
        const inlineWichtig = await api.evaluate(`(() => { const tr = document.querySelector(${JSON.stringify(entryRowSel)}); const w = tr.querySelector('.brsprech-edit-wichtig'); const badges = Array.from(tr.querySelectorAll('.brsprech-badges .brsprech-badge')).map(b => b.getAttribute('data-value')); return { checked: !!w && w.checked === true, badges }; })()`);
        if (!inlineWichtig.checked || !inlineWichtig.badges.includes('smoke') || !inlineWichtig.badges.includes('aktualisiert')) {
            throw new Error(`Inline-Edit muss wichtig=true als angehakte Checkbox und die Tags als Badges vorbefüllen, got ${JSON.stringify(inlineWichtig)}`);
        }
        await api.evaluate(`document.querySelector(${JSON.stringify(entryRowSel)} + ' .brsprech-anhang-btn').click()`);
        await api.waitFor(`document.getElementById('brsprech-anhang-dialog') && document.getElementById('brsprech-anhang-dialog').open === true && document.querySelector('#brsprech-anhang-liste').textContent.includes('smoke.txt')`, 'Anhang-Overlay aus der Edit-Zeile listet bestehende Anhänge', 15000);
        const anhangOverlayPos = await api.evaluate(`(() => { const d = document.getElementById('brsprech-anhang-dialog'); return { fixed: d.style.position === 'fixed', left: d.style.left, top: d.style.top, dropzoneSichtbar: !document.querySelector('.brsprech-dropzone').hidden }; })()`);
        if (!anhangOverlayPos.fixed || !anhangOverlayPos.left || !anhangOverlayPos.top || !anhangOverlayPos.dropzoneSichtbar) {
            throw new Error(`Anhang-Overlay muss nahe am Button öffnen (fixed + left/top) und die Dropzone zeigen, got ${JSON.stringify(anhangOverlayPos)}`);
        }
        const anhangClamp = await api.evaluate(`(() => { const r = document.getElementById('brsprech-anhang-dialog').getBoundingClientRect(); return r.left >= 0 && r.top >= 0 && r.right <= window.innerWidth && r.bottom <= window.innerHeight; })()`);
        if (!anhangClamp) {
            throw new Error('Anhang-Overlay muss vollständig im Viewport liegen (kein Teil außerhalb)');
        }
        await api.evaluate(`document.getElementById('brsprech-anhang-abbrechen').click()`);
        await api.waitFor(`document.getElementById('brsprech-anhang-dialog').open === false`, 'Anhang-Overlay geschlossen', 15000);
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
        await api.waitFor(`document.getElementById('brsprech-fall-wahl-dialog') && document.getElementById('brsprech-fall-wahl-dialog').open === true`, 'Fallaufnahme-Wahl-Overlay geöffnet (Suche-Dropdown + Neuer Einzelfall)', 15000);
        const wahlFixed = await api.evaluate(`document.getElementById('brsprech-fall-wahl-dialog').style.position === 'fixed'`);
        if (!wahlFixed) throw new Error('Wahl-Overlay muss nahe am Button öffnen (fixed)');
        const wahlClamp = await api.evaluate(`(() => { const r = document.getElementById('brsprech-fall-wahl-dialog').getBoundingClientRect(); return { ok: r.left >= 0 && r.top >= 0 && r.right <= window.innerWidth && r.bottom <= window.innerHeight, rect: { left: r.left, top: r.top, right: r.right, bottom: r.bottom }, vw: window.innerWidth, vh: window.innerHeight }; })()`);
        if (!wahlClamp.ok) throw new Error('Fallaufnahme-Wahl-Overlay muss vollständig im Viewport liegen: ' + JSON.stringify(wahlClamp));
        const wahlLayout = await api.evaluate(`(() => {
            const dlg = document.getElementById('brsprech-fall-wahl-dialog')
            const cs = getComputedStyle(dlg)
            const dd = document.getElementById('brsprech-fall-suggest')
            return { width: dlg.offsetWidth, overflowY: cs.overflowY, ddPos: getComputedStyle(dd).position, ddVisible: !dd.hidden, ddScrollNeeded: dd.scrollHeight > dd.clientHeight, hasNeu: !!dd.querySelector('button[data-fall-neu]'), combobox: document.getElementById('brsprech-fall-suche').getAttribute('role'), expanded: document.getElementById('brsprech-fall-suche').getAttribute('aria-expanded') }
        })()`);
        if (wahlLayout.width < 600) throw new Error(`Wahl-Overlay muss größer sein (>= 600px), got ${wahlLayout.width}`);
        if (wahlLayout.overflowY !== 'visible') throw new Error('Wahl-Overlay darf keinen Scrollbalken haben (overflow muss visible sein): ' + JSON.stringify(wahlLayout));
        if (wahlLayout.ddScrollNeeded) throw new Error('Such-Dropdown darf bei <= 6 Treffern + Neu-Eintrag keinen Scrollbalken haben: ' + JSON.stringify(wahlLayout));
        if (wahlLayout.ddPos !== 'absolute' || !wahlLayout.ddVisible || !wahlLayout.hasNeu || wahlLayout.combobox !== 'combobox' || wahlLayout.expanded !== 'true') throw new Error('Such-Dropdown (combobox, aufgeklappt, mit Neu-Eintrag) fehlt: ' + JSON.stringify(wahlLayout));
        // Dropdown-Neu-Eintrag: Query landet als Thema im Formular
        await api.evaluate(`(() => { const inp = document.getElementById('brsprech-fall-suche'); inp.value = 'Stift-Test'; inp.dispatchEvent(new Event('input', { bubbles: true })) })()`);
        await api.evaluate(`document.querySelector('#brsprech-fall-suggest button[data-fall-neu]').click()`);
        await api.waitFor(`document.getElementById('brsprech-fall-dialog').open === true && document.getElementById('brsprech-fall-id').value !== ''`, 'Dropdown-Neu-Eintrag legt den Fall DIREKT an (POST create) — Formular öffnet im Edit-Modus', 20000);
        const neuCheck = await api.evaluate(`(async () => {
            const r = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle'));
            const f = ((await r.json()).faelle || []).find(x => x.thema === 'Stift-Test');
            if (!f) return { ok: false, reason: 'kein Fall mit Thema Stift-Test nach Klick' };
            const e = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle/' + f.id + '/eintraege'));
            const body = await e.json();
            return { ok: (body.eintraege || []).some(x => x.id === ${createdEntry.id}), fallId: f.id, verlauf: (f.eintrag_verlauf || []).map(v => v.kurzinhalt) };
        })()`);
        if (!neuCheck.ok) throw new Error('Dropdown-Neu-Eintrag muss Fall direkt anlegen + Eintrag verknüpfen: ' + JSON.stringify(neuCheck));
        if (!neuCheck.verlauf.some(t => /Smoke-Eintrag per Stift geändert/.test(t || ''))) throw new Error('Eintragstext muss im Verlauf des direkt angelegten Falls stehen: ' + JSON.stringify(neuCheck.verlauf));
        const formNeu = await api.evaluate(`({ id: document.getElementById('brsprech-fall-id').value, thema: document.querySelector('#brsprech-fall-create [name="thema"]').value, verlauf: document.getElementById('brsprech-fall-verlauf').textContent })`);
        if (formNeu.id !== String(neuCheck.fallId)) throw new Error(`Formular zeigt den direkt angelegten Fall (id ${neuCheck.fallId}), got ${formNeu.id}`);
        if (formNeu.thema !== 'Stift-Test') throw new Error(`Neu-Eintrag muss die Suchanfrage als Thema vorbelegen, got: ${formNeu.thema}`);
        if (!/Smoke-Eintrag per Stift geändert/.test(formNeu.verlauf) || !/\d{2}\.\d{2}\.\d{4}/.test(formNeu.verlauf)) throw new Error('Verlauf im Formular muss Eintragstext mit Datum zeigen: ' + formNeu.verlauf);
        await api.evaluate(`document.getElementById('brsprech-fall-dialog').close()`);
        // erneut öffnen, dann Footer-Button „Neuer Einzelfall“
        await api.evaluate(`document.querySelector(${JSON.stringify(entryRowSel)} + ' .brsprech-edit-zu-fallaufnahme').click()`);
        await api.waitFor(`document.getElementById('brsprech-fall-wahl-dialog').open === true`, 'Wahl-Overlay erneut geöffnet', 15000);
        await api.evaluate(`document.getElementById('brsprech-fall-neu-btn').click()`);
        await api.waitFor(`document.getElementById('brsprech-fall-dialog').open === true`, 'Fall-Formular öffnet sich nach Wahl „Neuer Einzelfall"');
        const wahlClosed = await api.evaluate(`document.getElementById('brsprech-fall-wahl-dialog').open === false && getComputedStyle(document.getElementById('brsprech-fall-wahl-dialog')).display === 'none'`);
        if (!wahlClosed) throw new Error('Wahl-Overlay muss geschlossen UND unsichtbar (display:none) sein, sobald das Fall-Formular offen ist');
        const fallPreset = await api.evaluate(`String(document.getElementById('brsprech-fall-sp').value) === '${created.id}' && document.getElementById('brsprech-fall-eintrag').value === '${createdEntry.id}' && document.getElementById('brsprech-fall-id').value !== ''`);
        if (!fallPreset) {
            throw new Error('Direkt angelegter Fall: Sprechstunde + verknüpfter Eintrag vorbelegt, Fall-ID gesetzt (Edit-Modus)');
        }
        const fallNotiz = await api.evaluate(`document.querySelector('#brsprech-fall-create [name="notiz"]').value`);
        if (fallNotiz !== '') {
            throw new Error(`Notiz bleibt leer — der Eintragstext steht im chronologischen Verlauf, got: ${fallNotiz}`);
        }
        const verlaufNeu = await api.evaluate(`document.getElementById('brsprech-fall-verlauf').textContent`);
        if (!/Smoke-Eintrag per Stift geändert/.test(verlaufNeu) || !/\d{2}\.\d{2}\.\d{4}/.test(verlaufNeu)) {
            throw new Error(`Verlauf muss Eintragstext mit Datum enthalten, got: ${verlaufNeu}`);
        }
        await api.evaluate(`document.getElementById('brsprech-fall-dialog').close()`);
        // Zurück in die Anzeige-Zeile (Inline-Edit verlassen): Dort darf nur noch der Stift stehen —
        // Korrektur = Bearbeiten (kein eigener Button/Overlay), Fallaufnahme hängt an der Edit-Zeile
        await api.evaluate(`document.querySelector(${JSON.stringify(entryRowSel)} + ' .brsprech-edit-cancel').click()`);
        await api.waitFor(`document.querySelector('.brsprech-eintrag-bearbeiten[data-entry-id=\"${createdEntry.id}\"]') !== null && document.querySelector('.brsprech-korrektur-btn') === null && document.querySelector('.brsprech-fallaufnahme-btn') === null && document.getElementById('brsprech-korrektur-dialog') === null`, 'Anzeige-Zeile: nur der Stift, kein Korrektur-/Fallaufnahme-Button, kein Korrektur-Overlay im DOM', 15000);
        // Korrektur läuft ohne eigenes UI über die API (POST /api/eintraege/{id}/korrektur) und wird
        // in der Lese-Zeile als Ergänzung mit Autor/Datum gerendert
        const korrResult = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/eintraege/${createdEntry.id}/korrektur'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ text: 'Browser-Smoke-Korrektur' }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (korrResult.status !== 200 || !JSON.parse(korrResult.body).eintrag.ergaenzungen.some(g => String(g.text || '').includes('Browser-Smoke-Korrektur'))) {
            throw new Error(`Korrektur-API erwartet 200 mit Ergaenzung im Eintrag, got ${korrResult.status}: ${korrResult.body}`);
        }
        const t0Korr = await api.evaluate(`performance.timeOrigin`);
        await api.evaluate(`window.location.href = OC.generateUrl('/apps/brsprechstundenbuch/') + '?oeffnen=${created.id}'`);
        await api.waitFor(`document.readyState === 'complete' && performance.timeOrigin !== ${t0Korr} && (() => { const tr = document.querySelector('#brsprech-sp-${created.id} tr.brsprech-zeile[data-entry-id=\"${createdEntry.id}\"]'); const erg = tr ? tr.querySelector('.brsprech-ergaenzungen') : null; return !!erg && erg.textContent.includes('Browser-Smoke-Korrektur'); })()`, 'Korrektur rendert nach Reload in der Lese-Zeile (Ergaenzungen-Liste)', 30000);
        // UI: Fallaufnahme-Button der Zeile öffnet Wahl-Overlay; Suche nach bestehendem Fall; Formular mit Präfill + angehängtem Text; PUT + Zuordnen
        // UI: Tagfeld der Eintrags-Zeile — Fokus zeigt Vorschläge als Badges (DPA/Einzelfall/ToDo), Klick fügt Badge hinzu
        await api.evaluate(`document.querySelector('.brsprech-eintrag-bearbeiten[data-entry-id="${terminEntry.id}"]').click()`);
        await api.waitFor(`document.querySelector('#brsprech-edit-tags-${terminEntry.id} .brsprech-badge-text') !== null`, 'Edit-Zeile mit Tagfeld offen', 15000);
        const tagSuggest = await api.evaluate(`(() => {
            const box = document.querySelector('#brsprech-edit-tags-${terminEntry.id}');
            const input = box.querySelector('.brsprech-badge-text');
            input.focus();
            input.dispatchEvent(new FocusEvent('focus'));
            const sug = box.querySelector('.brsprech-badge-suggest');
            return { hidden: sug.hidden, badges: Array.from(sug.querySelectorAll('.brsprech-badge-vorschlag')).map(b => b.textContent) };
        })()`);
        if (tagSuggest.hidden || !tagSuggest.badges.includes('DPA') || !tagSuggest.badges.includes('Einzelfall') || !tagSuggest.badges.includes('ToDo')) {
            throw new Error(`Fokus ins Tagfeld muss DPA/Einzelfall/ToDo als Badge-Vorschläge zeigen, got ${JSON.stringify(tagSuggest)}`);
        }
        await api.evaluate(`(() => {
            const box = document.querySelector('#brsprech-edit-tags-${terminEntry.id}');
            Array.from(box.querySelectorAll('.brsprech-badge-vorschlag')).find(b => b.textContent === 'DPA').click();
        })()`);
        await api.waitFor(`Array.from(document.querySelectorAll('#brsprech-edit-tags-${terminEntry.id} .brsprech-badges .brsprech-badge')).some(b => b.getAttribute('data-value') === 'DPA')`, 'DPA landet als Badge im Tagfeld');
        await api.evaluate(`document.querySelector('#brsprech-edit-tags-${terminEntry.id}').closest('tr').querySelector('.brsprech-edit-cancel').click()`);
        await api.waitFor(`document.querySelector('#brsprech-edit-tags-${terminEntry.id}') === null`, 'Edit-Zeile nach Abbrechen geschlossen', 15000);
        // Fallaufnahme hängt an der Edit-Zeile (vorn beim Inhalt): Stift drücken, dann „→ Fallaufnahme“
        await api.evaluate(`document.querySelector('.brsprech-eintrag-bearbeiten[data-entry-id=\"${terminEntry.id}\"]').click()`);
        await api.waitFor(`document.querySelector('#brsprech-sp-${created.id} tr[data-entry-id=\"${terminEntry.id}\"] .brsprech-edit-zu-fallaufnahme') !== null`, 'Edit-Zeile am Termin-Eintrag: Fallaufnahme-Button vorn beim Inhalt', 15000);
        await api.evaluate(`document.querySelector('#brsprech-sp-${created.id} tr[data-entry-id=\"${terminEntry.id}\"] .brsprech-edit-zu-fallaufnahme').click()`);
        await api.waitFor(`document.getElementById('brsprech-fall-wahl-dialog') && document.getElementById('brsprech-fall-wahl-dialog').open === true`, 'Wahl-Overlay über den Fallaufnahme-Button der Edit-Zeile geöffnet', 15000);
        await api.waitFor(`document.querySelectorAll('#brsprech-fall-suggest button').length > 0`, 'Suche-Dropdown ist aufgeklappt und gefüllt', 15000);
        await api.evaluate(`(() => {
            const inp = document.getElementById('brsprech-fall-suche');
            inp.value = '${rankQuery}';
            inp.dispatchEvent(new Event('input', { bubbles: true }));
        })()`);
        await api.waitFor(`(document.querySelector('#brsprech-fall-suggest button[data-fall-neu]') || { textContent: '' }).textContent.includes('${rankQuery}')`, 'Dropdown rendert zur Query (Neu-Eintrag mit Query)', 15000);
        const missing = await api.evaluate(`['${fallName.id}', '${fallTag.id}', '${fallText.id}'].filter(id => !document.querySelector('#brsprech-fall-suggest button[data-fall-id="' + id + '"]'))`);
        if (missing.length) {
            const ddIds = await api.evaluate(`Array.from(document.querySelectorAll('#brsprech-fall-suggest button[data-fall-id]')).map(b => b.getAttribute('data-fall-id'))`);
            throw new Error(`Rangfolge-Fälle fehlen im Dropdown: dd=${JSON.stringify(ddIds)} missing=${JSON.stringify(missing)} erwartet name=${fallName.id} tag=${fallTag.id} text=${fallText.id} query=${rankQuery}`);
        }
        const rangfolge = await api.evaluate(`Array.from(document.querySelectorAll('#brsprech-fall-suggest button[data-fall-id]')).map(b => b.getAttribute('data-fall-id'))`);
        const iName = rangfolge.indexOf(String(fallName.id))
        const iTag = rangfolge.indexOf(String(fallTag.id))
        const iText = rangfolge.indexOf(String(fallText.id))
        if (!(iName > -1 && iTag > -1 && iText > -1 && iName < iTag && iTag < iText)) {
            throw new Error(`Suchrangfolge Name > Tag > Volltext verletzt: order=${JSON.stringify(rangfolge)} name=${iName} tag=${iTag} text=${iText}`);
        }
        await api.evaluate(`(() => {
            const inp = document.getElementById('brsprech-fall-suche');
            inp.value = '${fallToken}';
            inp.dispatchEvent(new Event('input', { bubbles: true }));
        })()`);
        await api.waitFor(`Array.from(document.querySelectorAll('#brsprech-fall-suggest button')).some(b => b.getAttribute('data-fall-id') === '${fall.id}')`, 'Suche filtert auf den Fall', 15000);
        await api.evaluate(`document.querySelector('#brsprech-fall-suggest button[data-fall-id="${fall.id}"]').click()`);
        // Direkte Verknüpfung: Eintrag ist SOFORT zugewiesen (noch vor Formular-Submit)
        await api.waitFor(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle/${fall.id}/eintraege'));
            const body = await response.json();
            return (body.eintraege || []).some(e => e.id === ${terminEntry.id});
        })()`, 'Klick im Sprechstundenbuch verknüpft den Eintrag DIREKT mit dem Fall', 20000);
        await api.waitFor(`document.getElementById('brsprech-fall-dialog') && document.getElementById('brsprech-fall-dialog').open === true && document.getElementById('brsprech-fall-id').value === '${fall.id}'`, 'Formular öffnet sich für den bestehenden Fall (ID gesetzt)', 15000);
        const wahlClosed2 = await api.evaluate(`document.getElementById('brsprech-fall-wahl-dialog').open === false && getComputedStyle(document.getElementById('brsprech-fall-wahl-dialog')).display === 'none'`);
        if (!wahlClosed2) throw new Error('Wahl-Overlay muss geschlossen UND unsichtbar (display:none) sein, sobald das Fall-Formular für den bestehenden Fall offen ist');
        const fallExisting = await api.evaluate(`(() => {
            const dlg = document.getElementById('brsprech-fall-dialog');
            const grid = dlg.querySelector('.brsprech-fall-grid');
            return {
                notiz: dlg.querySelector('#brsprech-fall-create [name="notiz"]').value,
                thema: dlg.querySelector('#brsprech-fall-create [name="thema"]').value,
                eintrag: document.getElementById('brsprech-fall-eintrag').value,
                verlauf: document.getElementById('brsprech-fall-verlauf').textContent,
                secs: dlg.querySelectorAll('.brsprech-fall-sec').length,
                gridCols: grid ? getComputedStyle(grid).gridTemplateColumns.split(' ').length : 0,
                width: dlg.offsetWidth,
                vwFit: Math.min(960, window.innerWidth - 32),
                titel: document.getElementById('brsprech-fall-title').textContent,
                submit: document.getElementById('brsprech-fall-submit').textContent,
            };
        })()`);
        if (fallExisting.thema !== 'Browser-' + fallToken + '-Fall' || fallExisting.eintrag !== String(terminEntry.id)) {
            throw new Error(`Bestehender Fall muss vorbefüllt sein (Thema/Eintrag, erwartet Eintrag ${terminEntry.id}), got ${JSON.stringify(fallExisting)}`);
        }
        if (fallExisting.notiz !== 'aus Smoke-Eintrag') {
            throw new Error(`Notiz bleibt unverändert (kein Doppel-Anhängen), got: ${fallExisting.notiz}`);
        }
        if (!/Browser-Smoke-Termin/.test(fallExisting.verlauf) || !/\d{2}\.\d{2}\.\d{4}/.test(fallExisting.verlauf)) {
            throw new Error(`Verlauf im Formular muss den verknüpften Eintragstext mit Datum zeigen, got: ${fallExisting.verlauf}`);
        }
        if (fallExisting.secs < 6 || fallExisting.gridCols !== 2 || fallExisting.width < fallExisting.vwFit - 2 || fallExisting.width < 700) {
            throw new Error(`Fall-Formular muss strukturiert breit verteilt sein (Sektionen/2-Spalten-Grid), got: ${JSON.stringify(fallExisting)}`);
        }
        // Gefüllte Felder read-only als Text; der Stift der Sektion schaltet die ganze Sektion frei;
        // „Maßnahmen“ ist immer offen, leere Felder direkt editierbar, keine Feld-Edit-Icons mehr
        const felder = await api.evaluate(`(() => {
            const out = {}
            for (const name of ['thema', 'notiz', 'kontakt_tel']) {
                const el = document.querySelector('#brsprech-fall-create [name="' + name + '"]')
                const feld = el.closest('.brsprech-fall-feld')
                const lesen = feld.querySelector('.brsprech-fall-lesen')
                out[name] = { lesenHidden: lesen.hidden, inputHidden: el.hidden, wert: feld.querySelector('.brsprech-fall-wert').textContent }
            }
            const secEinzelfall = document.querySelector('#brsprech-fall-create .brsprech-fall-sec[data-sec="Einzelfall"]')
            const massnahmen = document.querySelector('#brsprech-fall-create [name="massnahmen"]')
            out.secPens = document.querySelectorAll('#brsprech-fall-create .brsprech-fall-sec-edit').length
            out.secPenEinzelfall = !!(secEinzelfall && secEinzelfall.querySelector('.brsprech-fall-sec-edit'))
            out.massnahmenImmerOffen = !!massnahmen && !massnahmen.hidden
            out.keinFeldEditIcon = document.querySelectorAll('#brsprech-fall-create .brsprech-fall-feld-edit').length === 0
            return out
        })()`);
        if (felder.thema.lesenHidden !== false || felder.thema.inputHidden !== true || felder.thema.wert !== 'Browser-' + fallToken + '-Fall') {
            throw new Error(`Gefülltes Feld „thema“ muss read-only als Text sein (Sektions-Stift statt Feld-Icon), got: ${JSON.stringify(felder.thema)}`);
        }
        if (felder.notiz.lesenHidden !== false || felder.notiz.inputHidden !== true || felder.notiz.wert !== 'aus Smoke-Eintrag') {
            throw new Error(`Gefülltes Feld „notiz“ muss read-only als Text sein, got: ${JSON.stringify(felder.notiz)}`);
        }
        if (felder.kontakt_tel.lesenHidden !== true || felder.kontakt_tel.inputHidden !== false) {
            throw new Error(`Leeres Feld „kontakt_tel“ muss direkt editierbar sein, got: ${JSON.stringify(felder.kontakt_tel)}`);
        }
        if (!felder.secPenEinzelfall || felder.secPens < 5 || !felder.massnahmenImmerOffen || !felder.keinFeldEditIcon) {
            throw new Error(`Sektionen brauchen je einen Stift (.brsprech-fall-sec-edit), „Maßnahmen“ muss immer offen sein, keine Feld-Edit-Icons mehr, got: ${JSON.stringify(felder)}`);
        }
        // Fall-Tagfeld: Vorschläge als Badges beim Fokus ins Tagfeld
        const fallTagSug = await api.evaluate(`(() => {
            const box = document.querySelector('#brsprech-fall-tags');
            if (!box) return { fehlt: true };
            const input = box.querySelector('.brsprech-badge-text');
            input.focus();
            input.dispatchEvent(new FocusEvent('focus'));
            const sug = box.querySelector('.brsprech-badge-suggest');
            return { hidden: sug.hidden, badges: Array.from(sug.querySelectorAll('.brsprech-badge-vorschlag')).map(b => b.textContent) };
        })()`);
        if (fallTagSug.fehlt || fallTagSug.hidden || !fallTagSug.badges.includes('DPA') || !fallTagSug.badges.includes('ToDo')) {
            throw new Error(`Fall-Tagfeld muss DPA/ToDo als Badge-Vorschläge zeigen, got ${JSON.stringify(fallTagSug)}`);
        }
        // Sektions-Stift schaltet die ganze Sektion frei (Feld sichtbar + fokussiert)
        await api.evaluate(`(() => { const sec = document.querySelector('#brsprech-fall-create .brsprech-fall-sec[data-sec="Einzelfall"]'); sec.querySelector('.brsprech-fall-sec-edit').click() })()`);
        const nachEdit = await api.evaluate(`(() => { const el = document.querySelector('#brsprech-fall-create [name="thema"]'); return { inputHidden: el.hidden, lesenHidden: el.closest('.brsprech-fall-feld').querySelector('.brsprech-fall-lesen').hidden, focused: document.activeElement === el } })()`);
        if (nachEdit.inputHidden !== false || nachEdit.lesenHidden !== true || !nachEdit.focused) {
            throw new Error(`Sektions-Stift muss das Feld freischalten (sichtbar + fokussiert), got: ${JSON.stringify(nachEdit)}`);
        }
        // Blur-Save: Wert ändern und Feld verlassen -> PUT, Feld wieder read-only, Formular bleibt offen
        await api.evaluate(`(() => { const el = document.querySelector('#brsprech-fall-create [name="thema"]'); el.value = 'Browser-${fallToken}-Fall v2'; el.dispatchEvent(new FocusEvent('blur')) })()`);
        await api.waitFor(`(() => {
            const el = document.querySelector('#brsprech-fall-create [name="thema"]');
            const feld = el.closest('.brsprech-fall-feld');
            return el.hidden === true
                && feld.querySelector('.brsprech-fall-lesen').hidden === false
                && feld.querySelector('.brsprech-fall-wert').textContent === 'Browser-${fallToken}-Fall v2'
                && document.getElementById('brsprech-fall-dialog').open === true
                && document.getElementById('brsprechstundenbuch-status').textContent.includes('Einzelfall gespeichert.')
        })()`, 'Blur-Save: Feld verlassen -> gespeichert (PUT), wieder read-only, Dialog offen, Status gesetzt', 15000);
        // Zusätzlicher Speichern-Button: speichert alle Felder ohne Schließen
        const saveBtnSichtbar = await api.evaluate(`(() => { const b = document.getElementById('brsprech-fall-save'); return b !== null && !b.hidden })()`);
        if (!saveBtnSichtbar) throw new Error('Speichern-Button muss im Fall-Formular sichtbar sein');
        await api.evaluate(`(() => { document.querySelector('#brsprech-fall-create [name="kontakt_tel"]').value = '0123/999'; document.getElementById('brsprech-fall-save').click() })()`);
        await api.waitFor(`(() => {
            const tel = document.querySelector('#brsprech-fall-create [name="kontakt_tel"]');
            const feld = tel.closest('.brsprech-fall-feld');
            return tel.hidden === true
                && feld.querySelector('.brsprech-fall-lesen').hidden === false
                && feld.querySelector('.brsprech-fall-wert').textContent === '0123/999'
                && document.getElementById('brsprech-fall-dialog').open === true
                && document.getElementById('brsprechstundenbuch-status').textContent.includes('Einzelfall gespeichert.')
        })()`, 'Speichern-Button: alle Felder gespeichert, gefülltes Feld read-only, Dialog bleibt offen', 15000);
        const t0Fall = await api.evaluate(`performance.timeOrigin`);
        await api.evaluate(`document.getElementById('brsprech-fall-create').requestSubmit()`);
        await api.waitFor(`document.readyState === 'complete' && performance.timeOrigin !== ${t0Fall} && document.getElementById('brsprechstundenbuch-app') !== null`, 'Reload nach Fall-Aktualisierung abgeschlossen', 30000);
        await api.waitFor(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle/${fall.id}/eintraege'));
            const body = await response.json();
            return (body.eintraege || []).some(e => e.id === ${terminEntry.id});
        })()`, 'Eintrag ist dem Fall zugeordnet (direkte Verknüpfung beim Klick + idempotent beim Submit)', 20000);
        const fallAfter = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle'));
            const f = ((await response.json()).faelle || []).find(x => x.id === ${fall.id});
            return { notiz: f.notiz || '', thema: f.thema || '', kontakt_tel: f.kontakt_tel || '', verlauf: (f.eintrag_verlauf || []).map(v => ({ id: v.eintrag_id, text: v.kurzinhalt, datum: v.datum, removed: v.removed })) };
        })()`);
        if (fallAfter.notiz !== 'aus Smoke-Eintrag') {
            throw new Error(`Notiz des Falls bleibt unverändert, got: ${fallAfter.notiz}`);
        }
        if (fallAfter.thema !== 'Browser-' + fallToken + '-Fall v2' || fallAfter.kontakt_tel !== '0123/999') {
            throw new Error(`Blur-Save (thema) und Speichern-Button (kontakt_tel) müssen serverseitig persistiert sein, got: ${JSON.stringify(fallAfter)}`);
        }
        if (!fallAfter.verlauf.some(v => v.id === Number(terminEntry.id) && /Browser-Smoke-Termin/.test(v.text || '') && v.datum && v.removed === false)) {
            throw new Error(`Serverseitiger Verlauf muss den verknüpften Eintrag mit Text + Datum enthalten, got: ${JSON.stringify(fallAfter.verlauf)}`);
        }
        // Mehrere Einträge können mit einem Fall verknüpft sein
        await api.evaluate(`(async () => {
            await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle/${fall.id}/eintraege'), { method: 'POST', headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken }, body: JSON.stringify({ eintrag_id: ${createdEntry.id} }) });
        })()`);
        const multi = await api.evaluate(`(async () => {
            const r = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle/${fall.id}/eintraege'));
            const body = await r.json();
            const r2 = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle'));
            const f = ((await r2.json()).faelle || []).find(x => x.id === ${fall.id});
            return { eintraege: (body.eintraege || []).length, verlauf: (f.eintrag_verlauf || []).length };
        })()`);
        if (multi.eintraege !== 2 || multi.verlauf !== 2) {
            throw new Error(`Mehrere Einträge müssen mit einem Fall verknüpfbar sein (2 erwartet), got: ${JSON.stringify(multi)}`);
        }
        // Ehemals verknüpft: Sprechstunde löschen → Eintragtext bleibt im Verlauf (removed=true)
        const detach = await api.evaluate(`(async () => {
            const mk = async (url, opts) => {
                const r = await fetch(OC.generateUrl(url), { method: (opts && opts.method) || 'GET', headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken }, body: opts && opts.body ? JSON.stringify(opts.body) : undefined });
                return { status: r.status, body: await r.text() };
            };
            const d = new Date(Date.now() + 86400000 * (1 + Math.floor(Math.random() * 600))).toISOString().slice(0, 10);
            const sp = await mk('/apps/brsprechstundenbuch/api/sprechstunden', { method: 'POST', body: { date: d } });
            const spId = JSON.parse(sp.body).sprechstunde.id;
            const e = await mk('/apps/brsprechstundenbuch/api/sprechstunden/' + spId + '/eintraege', { method: 'POST', body: { bereich: 'post', kurzinhalt: 'Ehemals-Verknuepft-Test', aktion: 'dokumentiert' } });
            const eId = JSON.parse(e.body).eintrag.id;
            const f = await mk('/apps/brsprechstundenbuch/api/sprechstunden/' + spId + '/faelle', { method: 'POST', body: { eintrag_id: eId, thema: 'Detach-' + d, kontakt_name: 'Detach', notiz: '' } });
            const fallId = JSON.parse(f.body).fall.id;
            const del = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/' + spId), { method: 'DELETE', headers: { 'requesttoken': OC.requestToken } });
            const r2 = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/faelle'));
            const fall = ((await r2.json()).faelle || []).find(x => x.id === fallId);
            return { delStatus: del.status, eId, eintragIds: fall ? fall.eintrag_ids : null, verlauf: fall ? (fall.eintrag_verlauf || []).map(v => ({ id: v.eintrag_id, text: v.kurzinhalt, datum: v.datum, removed: v.removed })) : null };
        })()`);
        if (detach.delStatus !== 200) throw new Error('DELETE Sprechstunde erwartet 200, got ' + detach.delStatus);
        const removed = (detach.verlauf || []).find(v => v.id === detach.eId);
        if (!removed || removed.removed !== true || !/Ehemals-Verknuepft-Test/.test(removed.text || '') || !removed.datum) {
            throw new Error(`Ehemals verknüpfter Eintrag muss mit Text + Datum im Verlauf bleiben (removed=true), got: ${JSON.stringify(detach)}`);
        }
        if ((detach.eintragIds || []).length !== 0) {
            throw new Error(`Gelöschte Einträge dürfen nicht mehr aktiv verknüpft sein, got: ${JSON.stringify(detach.eintragIds)}`);
        }
        // UI: Abschluss über zweistufigen Toolbar-Button (an frischer Sprechstunde, damit der weitere Flow offen bleibt)
        const abschlussDate = new Date(Date.now() + 86400000 * (700 + Math.floor(Math.random() * 200))).toISOString().slice(0, 10);
        const abschlussCreate = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ date: ${JSON.stringify(abschlussDate)} }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (abschlussCreate.status !== 201) {
            throw new Error(`Abschluss-Test-Sprechstunde erwartet 201, got ${abschlussCreate.status}: ${abschlussCreate.body}`);
        }
        const abschlussSp = JSON.parse(abschlussCreate.body).sprechstunde;
        const t0Abschluss = await api.evaluate(`performance.timeOrigin`);
        await api.evaluate(`window.location.href = OC.generateUrl('/apps/brsprechstundenbuch/') + '?oeffnen=${abschlussSp.id}'`);
        await api.waitFor(`document.readyState === 'complete' && performance.timeOrigin !== ${t0Abschluss} && document.querySelector('#brsprech-sp-${abschlussSp.id} .brsprech-abschluss-btn') !== null`, 'Abschluss-Button in der Toolbar', 30000);
        await api.evaluate(`document.querySelector('#brsprech-sp-${abschlussSp.id} .brsprech-abschluss-btn').click()`);
        await api.evaluate(`document.querySelector('#brsprech-sp-${abschlussSp.id} .brsprech-abschluss-btn').click()`);
        await api.waitFor(`document.readyState === 'complete' && performance.timeOrigin !== ${t0Abschluss} && document.querySelector('#brsprech-sp-${abschlussSp.id} .brsprech-meta').textContent.includes('Abgeschlossen am') && document.querySelector('#brsprech-sp-${abschlussSp.id} .brsprech-abschluss-btn') === null && document.querySelector('#brsprech-sp-${abschlussSp.id} .brsprech-ereignis-plus') === null`, 'Nach Abschluss: Metadatum sichtbar, keine Schreib-Buttons mehr', 30000);
        await api.evaluate(`(async () => {
            await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden/${abschlussSp.id}'), { method: 'DELETE', headers: { 'requesttoken': OC.requestToken } });
        })()`);
        const t0ZurueckCreated = await api.evaluate(`performance.timeOrigin`);
        await api.evaluate(`window.location.href = OC.generateUrl('/apps/brsprechstundenbuch/') + '?oeffnen=${created.id}'`);
        await api.waitFor(`document.readyState === 'complete' && performance.timeOrigin !== ${t0ZurueckCreated} && document.querySelector('#brsprech-sp-${created.id} .brsprech-eintrag-bearbeiten[data-entry-id=\"${terminEntry.id}\"]') !== null`, 'Zurück in der Smoke-Sprechstunde (Stift am Termin-Eintrag in der Lese-Zeile)', 30000);
        // UI: Termin-/Anhang-Buttons erst im Bearbeitungsmodus — in der Lese-Zeile steht nur der Termin-Text
        await api.waitFor(`document.querySelector('#brsprech-sp-${created.id} tr.brsprech-zeile[data-entry-id=\"${terminEntry.id}\"] .brsprech-kalender-btn') === null && document.querySelector('#brsprech-sp-${created.id} tr.brsprech-zeile[data-entry-id=\"${terminEntry.id}\"] .brsprech-termin-text') !== null`, 'Lese-Zeile: Termin als Text, noch kein Kalender-Button (erst nach Stift)', 15000);
        await api.evaluate(`document.querySelector('.brsprech-eintrag-bearbeiten[data-entry-id=\"${terminEntry.id}\"]').click()`);
        await api.waitFor(`document.querySelector('#brsprech-sp-${created.id} tr.brsprech-edit-zeile[data-entry-id=\"${terminEntry.id}\"] .brsprech-kalender-btn') !== null`, 'Kalender-Button erst im Bearbeitungsmodus (Stift gedrückt) sichtbar', 15000);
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
        // UI: Zurück zur Übersicht — der Zurück-Button sitzt in der sticky App-Menüzeile (nur in der Detailansicht sichtbar)
        await api.waitFor(`document.readyState === 'complete' && document.querySelector('#brsprech-sp-${created.id}') !== null && document.getElementById('brsprech-zurueck-leiste').hidden === false && document.getElementById('brsprech-menueleiste').contains(document.getElementById('brsprech-zurueck-leiste'))`, 'Detail nach Kalender-Reload gerendert; Zurück-Button in der Menüzeile sichtbar', 30000);
        const menueleisteSticky = await api.evaluate(`(() => { const m = document.getElementById('brsprech-menueleiste'); const cs = getComputedStyle(m); return { position: cs.position, top: cs.top, suiteTop: m.style.getPropertyValue('--brsprech-suite-top') }; })()`);
        if (menueleisteSticky.position !== 'sticky' || !menueleisteSticky.suiteTop) {
            throw new Error(`App-Menüzeile muss sticky unter dem Suite-Menü kleben (position + --brsprech-suite-top gesetzt), got ${JSON.stringify(menueleisteSticky)}`);
        }
        await api.evaluate(`document.getElementById('brsprech-zurueck-leiste').click()`);
        await api.waitFor(`document.getElementById('brsprech-uebersicht').hidden === false && getComputedStyle(document.getElementById('brsprech-uebersicht')).display !== 'none' && document.getElementById('brsprech-zurueck-leiste').hidden === true`, 'Zurück zur Übersicht (Menüzeilen-Button wird wieder versteckt)');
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
        await api.waitFor(`(() => { const tr = document.querySelector('#brsprech-sp-${emptySp.id} tr.brsprech-edit-zeile[data-entry-id=\"neu\"]'); const inp = tr ? tr.querySelector('.brsprech-edit-kurzinhalt') : null; return !!tr && !!inp && inp.value === '' })()`, 'Abbrechen stellt die neue Zeile leer zurück (bearbeitbare Sprechstunde startet immer mit leerer Ereigniszeile)', 15000);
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
        if (eintraegeListe.some(e => e.bereich === 'besuch')) {
            throw new Error('Nach dem Zuordnen darf kein Eintrag mehr den Bereich besuch haben');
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
        // POST: Bereich mit Einträgen ohne Verfahren → 422 mit key + anzahl_eintraege (post hat die Smoke-Einträge)
        const adminNoVerfahren = await api.evaluate(`(async () => {
            const list = await (await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'))).json();
            const ohne = list.bereiche.filter(b => b.key !== 'post').map(b => ({ key: b.key, label: b.label }));
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereiche: ohne }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        const noVerfahrenBody = JSON.parse(adminNoVerfahren.body);
        if (adminNoVerfahren.status !== 422 || noVerfahrenBody.key !== 'post' || !(noVerfahrenBody.anzahl_eintraege > 0)) {
            throw new Error(`Löschen mit Einträgen ohne Verfahren erwartet 422 + key + anzahl, got ${adminNoVerfahren.status}: ${adminNoVerfahren.body}`);
        }
        // POST: behalten → 200, Label archiviert, Einträge unverändert
        const adminBehalten = await api.evaluate(`(async () => {
            const list = await (await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'))).json();
            const ohne = list.bereiche.filter(b => b.key !== 'post').map(b => ({ key: b.key, label: b.label }));
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ bereiche: ohne, loeschungen: { post: { verfahren: 'behalten' } } }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (adminBehalten.status !== 200 || JSON.parse(adminBehalten.body).archivierte_labels.post !== 'Post') {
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
        const detachedFall = JSON.parse(afterDeleteFaelle.body).faelle.find(f => f.id === fall.id);
        if (!detachedFall || detachedFall.sprechstunden_id !== null) {
            throw new Error('Fall der gelöschten Sprechstunde muss entkoppelt bleiben (sprechstunden_id NULL), nicht gelöscht: ' + afterDeleteFaelle.body);
        }
        // UI: nach Reload ist die gelöschte Sprechstunde samt Löschbutton nicht mehr gerendert
        await api.evaluate(`window.location.reload()`);
        await api.waitFor(`document.getElementById('brsprechstundenbuch-app') !== null`, 'App-Root rendert nach Reload');
        const deleteButtonGone = await api.evaluate(`document.querySelector('.brsprech-loeschen[data-sp-id="${created.id}"]') === null`);
        if (!deleteButtonGone) {
            throw new Error('Löschbutton der gelöschten Sprechstunde darf nicht mehr rendern.');
        }
        // Zentraler Tag-Pool: Smoke-Tags komplett löschen (aus Pool + allen Einträgen/Fällen), Pool auf Default zurücksetzen
        const tagDelete = await api.evaluate(`(async () => {
            const response = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/tags'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ tags: ['DPA', 'Einzelfall', 'ToDo'], geloeschte: ['smoke', 'aktualisiert', 'zeile', 'SmokeTag'] }),
            });
            return { status: response.status, body: await response.text() };
        })()`);
        if (tagDelete.status !== 200) {
            throw new Error(`Zentrales Tag-Löschen erwartet 200, got ${tagDelete.status}: ${tagDelete.body}`);
        }
        const tagDeleteBody = JSON.parse(tagDelete.body);
        if (!Array.isArray(tagDeleteBody.tag_pool) || JSON.stringify(tagDeleteBody.tag_pool) !== JSON.stringify(['DPA', 'Einzelfall', 'ToDo'])) {
            throw new Error(`Tag-Pool muss nach dem Löschen auf Default zurückgesetzt sein, got ${tagDelete.body}`);
        }
        const tagsAfterDelete = await api.evaluate(`(async () => {
            const r = await fetch(OC.generateUrl('/apps/brsprechstundenbuch/api/admin/tags'));
            const b = await r.json();
            const caps = await (await fetch(OC.generateUrl('/ocs/v2.php/cloud/capabilities'), { headers: { 'OCS-APIRequest': 'true', 'Accept': 'application/json' } })).json();
            return { alle: b.alle_tags, pool: b.tag_pool, cap: caps.ocs.data.capabilities.brsprechstundenbuch.tag_pool };
        })()`);
        if (['smoke', 'aktualisiert', 'zeile', 'SmokeTag'].some(t => (tagsAfterDelete.alle || []).includes(t) || (tagsAfterDelete.pool || []).includes(t) || (tagsAfterDelete.cap || []).includes(t))) {
            throw new Error(`Gelöschte Tags dürfen weder in alle_tags noch im Pool noch in der Capability auftauchen, got ${JSON.stringify(tagsAfterDelete)}`);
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
