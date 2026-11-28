// Opt-in DDEV-Browser-Smoke-Flow fuer brsprechstundenbuch (Scaffold-Stand).
// Prueft nach Login und App-Oeffnung, dass die Einstiegsseite rendert und der
// JS-Runtime-Status gesetzt wird.
export async function run(api) {
    await api.waitFor(`document.getElementById('brsprechstundenbuch-app') !== null`, 'App-Root rendert');
    const title = await api.evaluate(`document.getElementById('brsprechstundenbuch-title')?.textContent ?? ''`);
    if (!title.includes('BR-Sprechstundenbuch')) {
        throw new Error(`Titel fehlt/unerwartet: ${title}`);
    }
    // Locale-abhaengig: de-Quelltext oder en-Katalogtext (z. B. Admin-Locale en)
    await api.waitFor(`['Seite betriebsbereit', 'page ready'].some(part => (document.getElementById('brsprechstundenbuch-status')?.textContent ?? '').includes(part))`, 'JS-Status gesetzt');
    const about = await api.evaluate(`document.querySelector('#brsprechstundenbuch-app section p')?.textContent ?? ''`);
    if (!['Sprechstunde', 'consultation hour'].some(part => about.includes(part))) {
        throw new Error(`Beschreibungsabsatz fehlt/unerwartet: ${about.slice(0, 80)}`);
    }
}
