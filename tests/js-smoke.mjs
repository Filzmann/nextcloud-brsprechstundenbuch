import fs from 'node:fs'
const js=fs.readFileSync(new URL('../js/app.js',import.meta.url),'utf8')
const l10n=fs.readFileSync(new URL('../js/shared/l10n.js',import.meta.url),'utf8')
const composedTemplate=(rel)=>{const index=fs.readFileSync(new URL('../'+rel,import.meta.url),'utf8');return index.replace(/require __DIR__ \. '(\/partials\/[^']+\.php)';/g,(_,p)=>fs.readFileSync(new URL('../templates'+p,import.meta.url),'utf8'))}
const template=composedTemplate('templates/index.php')
const routes=fs.readFileSync(new URL('../appinfo/routes.php',import.meta.url),'utf8')
const css=fs.readFileSync(new URL('../css/app.css',import.meta.url),'utf8')
const en=JSON.parse(fs.readFileSync(new URL('../l10n/en.json',import.meta.url),'utf8')).translations
for(const contract of ['brsprechstundenbuch-app','brsprechstundenbuch-status'])if(!js.includes(contract)&&!template.includes(contract))throw new Error(`UI-Vertrag fehlt: ${contract}`)
if(!js.includes('window.BrSprechstundenbuch.l10n'))throw new Error('app.js nutzt nicht den l10n-Adapter.')
if(!l10n.includes("const appId = 'brsprechstundenbuch';")||!l10n.includes('window.t')||!l10n.includes('window.BrSprechstundenbuch.l10n = l10n;'))throw new Error('l10n-Adapter (flz_shared-Bundle) fehlt oder registriert nicht App-ID/App-Global/Domain.')
if(!template.includes("p($l->t("))throw new Error('Template nutzt nicht $l->t().')
if(!template.includes("script('brsprechstundenbuch','shared/l10n')"))throw new Error('js/shared/l10n.js wird nicht geladen.')
if(!template.includes("script('brsprechstundenbuch','shared/app-shell')"))throw new Error('js/shared/app-shell.js wird nicht geladen.')
for(const key of [...js.matchAll(/l10n\.t\('([^']+)'/g)].map(m=>m[1]))if(!(key in en))throw new Error(`en-Katalog fehlt JS-Schlüssel: ${key}`)
if(js.includes('prompt(')||js.includes('alert(')||/\bconfirm\s*\(/.test(js))throw new Error('UI-Vertrag verletzt: Browser-Prompts sind nicht erlaubt.')
if(!routes.includes("'/'"))throw new Error('Route / fehlt.')
if(!css.includes('#brsprechstundenbuch-app'))throw new Error('CSS-Vertrag fehlt.')
console.log('js-smoke: OK')
