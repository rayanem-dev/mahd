// Teste le moteur de recherche instantanée (public/assets/app.js) sans navigateur : faux DOM minimal.
const fs = require('fs'), path = require('path');
global.window = {}; global.document = { querySelectorAll: () => [], getElementById: () => null, addEventListener() {} };
global.WeakMap = WeakMap;
new Function('window', 'document', fs.readFileSync(path.join(__dirname, '../public/assets/app.js'), 'utf8'))(global.window, global.document);
const T = global.window.mahdSearch.test; let ok = 0, bad = 0;
function chk(name, c) { if (c) ok++; else { bad++; console.log('FAIL recherche :', name); } }
chk('casse ignorée', T('Fatima Benali', 'fatima'));
chk('accents ignorés (é = e)', T('Hélène Aït', 'helene ait') && T('Helene', 'hélène'));
chk('début de mot', T('Mohamed Amine', 'moha am'));
chk('ordre des mots libre', T('Benali Fatima', 'fatima benali'));
chk('plusieurs mots obligatoires', !T('Fatima Boudiaf', 'fatima benali'));
chk('arabe : alef/hamza ignorées', T('أحمد بن علي', 'احمد') && T('إيمان', 'ايمان'));
chk('arabe : ة = ه et ى = ي', T('فاطمة', 'فاطمه') && T('موسى', 'موسي'));
chk('arabe : voyelles ignorées', T('مُحَمَّد', 'محمد'));
chk('chiffres arabes = latins', T('0555123456', '٠٥٥٥١٢٣'));
chk('téléphone sans espaces', T('Parent 0555 12 34 56', '055512'));
chk('téléphone avec espaces tapés', T('Parent 0555123456', '0555 123'));
chk('faute de frappe tolérée (Meriem/Mariem)', T('Meriem Saidi', 'mariem'));
chk('faute de frappe : lettre en trop', T('Amine', 'aminee'));
chk('mot trop différent refusé', !T('Meriem Saidi', 'karim'));
chk('mot court sans tolérance', !T('Ali', 'alo'));
chk('recherche vide = tout', T('Quelqu\'un', '   '));
chk('code enfant', T('Enfant 016 ZZ12AB34CD', 'zz12ab'));
console.log(ok + ' OK, ' + bad + ' échec(s) (recherche instantanée)');
process.exit(bad ? 1 : 0);
