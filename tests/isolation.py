#!/usr/bin/env python3
"""Test d'isolation entre crèches (bout en bout).
Une crèche A attaque les identifiants de la crèche B (lecture et écriture) : rien ne doit fuiter ni changer.
Usage : MAHD_URL=http://127.0.0.1:8098/index.php DB_NAME=iso python3 tests/isolation.py
Prérequis : serveur PHP lancé sur une base vide migrée (voir tests/isolation.sh)."""
import os, re, shlex, subprocess, sys, urllib.request, urllib.parse, http.cookiejar, hashlib
B = os.environ.get('MAHD_URL', 'http://127.0.0.1:8098/index.php')
DB = os.environ.get('DB_NAME', 'iso')
def sql(q):
    r = subprocess.run(shlex.split(os.environ.get('MYSQL_CMD', 'mysql')) + [DB, '-N', '-e', q], capture_output=True, text=True)
    if r.returncode: print(r.stderr); sys.exit(2)
    return r.stdout.strip()
class C:
    def __init__(s): s.cj = http.cookiejar.CookieJar(); s.o = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(s.cj)); s.last = ''; s.url = ''
    def _do(s, req):
        try: r = s.o.open(req); s.last = r.read().decode('utf-8', 'replace'); s.url = r.geturl()
        except urllib.error.HTTPError as e: s.last = e.read().decode('utf-8', 'replace'); s.url = str(e.code)
        return s.last
    def get(self, p, **a): return self._do(B + '?' + urllib.parse.urlencode({'p': p, **a}))
    def post(self, p, data, tok='users', tokargs=None, **a):
        s=self; s.get(tok, **(tokargs or {}))
        t = re.search(r'name="_csrf" value="([^"]+)"', s.last)
        d = {'_csrf': t.group(1) if t else '', **data}
        return s._do(urllib.request.Request(B + '?' + urllib.parse.urlencode({'p': p, **a}), urllib.parse.urlencode(d).encode()))
ok = bad = 0
def chk(name, cond, extra=''):
    global ok, bad
    if cond: ok += 1
    else: bad += 1; print('FAIL', name, extra)
TABLES = ['children', 'parents', 'child_parent', 'staff', 'attendance', 'payments', 'messages', 'settings', 'authorized_pickups', 'staff_attendance',
          'staff_payments', 'payment_promises', 'section_capacity', 'menus', 'vaccinations', 'child_documents', 'users']
def snap(cid):
    """Empreinte de toutes les lignes de la crèche cid (les tables sans creche_id passent par l'enfant)."""
    out = {}
    for t in TABLES:
        if t == 'child_parent': w = f"child_id IN (SELECT id FROM children WHERE creche_id={cid})"
        else: w = f"creche_id={cid}"
        rows = sql(f"SELECT * FROM {t} WHERE {w} ORDER BY 1,2")
        out[t] = hashlib.md5(rows.encode()).hexdigest()
    return out

# ---- amorçage : deux crèches, mêmes types de données, marqueurs ZZA / ZZB
hashA = subprocess.run(['php', '-r', 'echo password_hash("passA-1234", PASSWORD_DEFAULT);'], capture_output=True, text=True).stdout
hashB = subprocess.run(['php', '-r', 'echo password_hash("passB-1234", PASSWORD_DEFAULT);'], capture_output=True, text=True).stdout
sql("SET FOREIGN_KEY_CHECKS=0; DELETE FROM users; DELETE FROM creches; SET FOREIGN_KEY_CHECKS=1")
ids = {}
for tag, h in (('A', hashA), ('B', hashB)):
    sql(f"INSERT INTO creches (name) VALUES ('ZZ{tag} Creche')")
    c = int(sql("SELECT MAX(id) FROM creches")); ids[tag] = {'cid': c}
    sql(f"INSERT INTO users (creche_id,name,email,password_hash,role) VALUES ({c},'ZZ{tag} Dir','dir{tag.lower()}@t.dz','{h}','director'),({c},'ZZ{tag} Emp','emp{tag.lower()}@t.dz','{h}','staff')")
    sql(f"INSERT INTO ms_sites (creche_id,statut) VALUES ({c},'actif') ON DUPLICATE KEY UPDATE statut='actif'")
    sql(f"INSERT INTO children (creche_id,reg_no,code,first_name,last_name,enroll_date,section,monthly_fee,allergies,notes,medical_notes,school_year) VALUES ({c},1,'CODE{tag}00001','ZZ{tag}Enfant','ZZ{tag}Nom',CURDATE(),'ZZ{tag}Sect',9000,'ZZ{tag}allergie','ZZ{tag}note','ZZ{tag}med','2026-27')")
    ch = int(sql(f"SELECT id FROM children WHERE creche_id={c}"))
    sql(f"INSERT INTO parents (creche_id,full_name,phone) VALUES ({c},'ZZ{tag} Parent','0555000{ 111 if tag=='A' else 222}')")
    pa = int(sql(f"SELECT id FROM parents WHERE creche_id={c}"))
    sql(f"INSERT INTO child_parent (child_id,parent_id) VALUES ({ch},{pa})")
    sql(f"INSERT INTO staff (creche_id,full_name,code,salary) VALUES ({c},'ZZ{tag} Staff','STAFF{tag}0001',50000)")
    st = int(sql(f"SELECT id FROM staff WHERE creche_id={c}"))
    sql(f"INSERT INTO attendance (creche_id,child_id,day,check_in) VALUES ({c},{ch},CURDATE(),'08:00:00')")
    sql(f"INSERT INTO payments (creche_id,child_id,period,amount,paid_at,kind) VALUES ({c},{ch},DATE_FORMAT(CURDATE(),'%Y-%m'),4000,CURDATE(),'monthly')")
    sql(f"INSERT INTO messages (creche_id,parent_id,child_id,kind,body,status) VALUES ({c},{pa},{ch},'custom','ZZ{tag} message envoye','sent'),({c},{pa},{ch},'custom','ZZ{tag} message attente','pending')")
    sql(f"INSERT INTO settings (creche_id,k,v) VALUES ({c},'sections','ZZ{tag}Sect')")
    sql(f"INSERT INTO authorized_pickups (creche_id,child_id,full_name) VALUES ({c},{ch},'ZZ{tag} Tiers')")
    sql(f"INSERT INTO staff_attendance (creche_id,staff_id,day,check_in) VALUES ({c},{st},CURDATE(),'07:30:00')")
    sql(f"INSERT INTO staff_payments (creche_id,staff_id,period,amount,paid_at) VALUES ({c},{st},DATE_FORMAT(CURDATE(),'%Y-%m'),50000,CURDATE())")
    sql(f"INSERT INTO payment_promises (creche_id,child_id,kind,period,promised_date) VALUES ({c},{ch},'monthly','2026-01',CURDATE())")
    sql(f"INSERT INTO section_capacity (creche_id,name,capacity) VALUES ({c},'ZZ{tag}Sect',12)")
    sql(f"INSERT INTO menus (creche_id,day,lunch) VALUES ({c},CURDATE(),'ZZ{tag} menu')")
    sql(f"INSERT INTO vaccinations (creche_id,child_id,name,due_on) VALUES ({c},{ch},'ZZ{tag} vaccin',CURDATE())")
    sql(f"INSERT INTO child_documents (creche_id,child_id,doc_type,original_name,stored_name,mime,size) VALUES ({c},{ch},'birth','ZZ{tag}.pdf','zz{tag}.pdf','application/pdf',10)")
    ids[tag].update(child=ch, parent=pa, staff=st,
        pay=int(sql(f"SELECT id FROM payments WHERE creche_id={c}")), msg=int(sql(f"SELECT id FROM messages WHERE creche_id={c} AND status='pending'")),
        msg_sent=int(sql(f"SELECT id FROM messages WHERE creche_id={c} AND status='sent'")),
        att=int(sql(f"SELECT id FROM attendance WHERE creche_id={c}")), satt=int(sql(f"SELECT id FROM staff_attendance WHERE creche_id={c}")),
        spay=int(sql(f"SELECT id FROM staff_payments WHERE creche_id={c}")), pick=int(sql(f"SELECT id FROM authorized_pickups WHERE creche_id={c}")),
        vac=int(sql(f"SELECT id FROM vaccinations WHERE creche_id={c}")), doc=int(sql(f"SELECT id FROM child_documents WHERE creche_id={c}")),
        dir=int(sql(f"SELECT id FROM users WHERE creche_id={c} AND role='director'")), emp=int(sql(f"SELECT id FROM users WHERE creche_id={c} AND role='staff'")))
a, b = ids['A'], ids['B']
os.makedirs(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'storage'), exist_ok=True)

A = C(); A.post('login', {'email': 'dira@t.dz', 'password': 'passA-1234'}, tok='login')
chk('A connecté', 'ZZA' in A.get('dashboard') or 'ZZA' in A.last, A.url)

# ---- 1. LECTURE : aucune page ne doit montrer de donnée B
reads = [('dashboard', {}), ('children', {}), ('children', {'a': 'file', 'id': b['child']}), ('children', {'a': 'form', 'id': b['child']}),
         ('children', {'st': 'waiting'}), ('children', {'s': 'BNom'}), ('parents', {}), ('parents', {'a': 'form', 'id': b['parent']}), ('parents', {'s': 'B Parent'}),
         ('staff', {}), ('staff', {'a': 'form', 'id': b['staff']}), ('staff', {'a': 'pay', 'id': b['staff']}),
         ('attendance', {}), ('attendance', {'tab': 'staff'}), ('payments', {}), ('payments', {'child': b['child']}), ('payments', {'a': 'receipt', 'id': b['pay']}),
         ('payments', {'a': 'csv'}), ('payments', {'a': 'print'}), ('messages', {}), ('messages', {'tab': 'queue'}), ('messages', {'parent': b['parent']}), ('messages', {'child': b['child']}),
         ('settings', {}), ('users', {}), ('users', {'id': b['dir']}), ('card', {'id': b['child']}), ('card', {'staff': b['staff']}), ('doc', {'id': b['doc']}),
         ('clients', {}), ('creches', {})]
for p, args in reads:
    html = A.get(p, **args)
    chk(f'lecture {p} {args} : aucune donnée B', not re.search(r'ZZB|CODEB0|STAFFB0|dirb@t|empb@t|0555000222', html), A.url)
for p in ('messages',):
    html = A.get(p, tab='queue'); chk('file messages : message B absent', 'ZZB' not in html)
# lecture de A bien présente (le test n'est pas vide)
chk('A voit ses propres données', 'ZZAEnfant' in A.get('children') and 'ZZA Parent' in A.get('parents') and 'ZZA Staff' in A.get('staff'))

# ---- 2. ÉCRITURE : A envoie toutes les actions avec les identifiants de B
before = snap(b['cid'])
cb, pb = b['child'], b['parent']
posts = [
 ('children', {'act': 'save', 'id': cb, 'first_name': 'PIRATE', 'last_name': 'X', 'enroll_date': '2026-01-01', 'monthly_fee': '1'}, {'id': cb}),
 ('children', {'act': 'delete', 'id': cb}, {'id': cb}), ('children', {'act': 'enroll', 'id': cb}, {'id': cb}),
 ('children', {'act': 'add_pickup', 'id': cb, 'name': 'PIRATE'}, {'a': 'file', 'id': cb}), ('children', {'act': 'del_pickup', 'id': cb, 'pickup_id': b['pick']}, {'a': 'file', 'id': cb}),
 ('children', {'act': 'del_pickup', 'id': a['child'], 'pickup_id': b['pick']}, {'a': 'file', 'id': a['child']}),
 ('children', {'act': 'add_vaccine', 'id': cb, 'name': 'PIRATE', 'due_on': '2026-01-01'}, {'a': 'file', 'id': cb}),
 ('children', {'act': 'vaccine_done', 'id': cb, 'vid': b['vac']}, {'a': 'file', 'id': cb}), ('children', {'act': 'vaccine_done', 'id': a['child'], 'vid': b['vac']}, {'a': 'file', 'id': a['child']}),
 ('children', {'act': 'del_vaccine', 'id': cb, 'vid': b['vac']}, {'a': 'file', 'id': cb}), ('children', {'act': 'del_vaccine', 'id': a['child'], 'vid': b['vac']}, {'a': 'file', 'id': a['child']}),
 ('children', {'act': 'del_doc', 'id': cb, 'doc_id': b['doc']}, {'a': 'file', 'id': cb}), ('children', {'act': 'del_doc', 'id': a['child'], 'doc_id': b['doc']}, {'a': 'file', 'id': a['child']}),
 ('children', {'act': 'link', 'id': cb, 'parent_id': a['parent']}, {'a': 'file', 'id': cb}), ('children', {'act': 'link', 'id': a['child'], 'parent_id': pb}, {'a': 'file', 'id': a['child']}),
 ('children', {'act': 'unlink', 'id': cb, 'parent_id': pb}, {'a': 'file', 'id': cb}), ('children', {'act': 'unlink', 'id': a['child'], 'parent_id': pb}, {'a': 'file', 'id': a['child']}),
 ('parents', {'act': 'save', 'id': pb, 'full_name': 'PIRATE', 'phone': '1'}, {'id': pb}), ('parents', {'act': 'delete', 'id': pb}, {'id': pb}),
 ('parents', {'act': 'save', 'full_name': 'PIRATE', 'child': cb}, {'child': cb}),
 ('staff', {'act': 'save', 'id': b['staff'], 'full_name': 'PIRATE', 'salary': '1'}, {'id': b['staff']}), ('staff', {'act': 'delete', 'id': b['staff']}, {'id': b['staff']}),
 ('staff', {'act': 'pay', 'id': b['staff'], 'amount': '1', 'period': '2026-01', 'paid_at': '2026-01-01'}, {'a': 'pay', 'id': b['staff']}),
 ('staff', {'act': 'delete_pay', 'id': b['staff'], 'pay_id': b['spay']}, {'a': 'pay', 'id': b['staff']}), ('staff', {'act': 'delete_pay', 'id': a['staff'], 'pay_id': b['spay']}, {'a': 'pay', 'id': a['staff']}),
 ('attendance', {'act': 'in', 'child_id': cb}, {}), ('attendance', {'act': 'out', 'child_id': cb}, {}), ('attendance', {'act': 'sick', 'child_id': cb}, {}),
 ('attendance', {'act': 'excused', 'child_id': cb}, {}), ('attendance', {'act': 'reset', 'child_id': cb}, {}),
 ('attendance', {'act': 'sin', 'staff_id': b['staff']}, {'tab': 'staff'}), ('attendance', {'act': 'sout', 'staff_id': b['staff']}, {'tab': 'staff'}),
 ('attendance', {'act': 'scan', 'code': 'CODEB00001'}, {}), ('attendance', {'act': 'scan', 'code': 'STAFFB0001'}, {}),
 ('payments', {'act': 'pay', 'child_id': cb, 'amount': '1', 'period': '2026-01', 'paid_at': '2026-01-01', 'kind': 'monthly'}, {}),
 ('payments', {'act': 'delete', 'id': b['pay']}, {}), ('payments', {'act': 'promise', 'child_id': cb, 'period': '2026-02', 'promised_date': '2026-02-02'}, {}),
 ('messages', {'act': 'send', 'parent_id': pb, 'body': 'PIRATE', 'child_id': cb}, {}), ('messages', {'act': 'send_queued', 'id': b['msg']}, {}),
 ('messages', {'act': 'dismiss', 'id': b['msg']}, {}), ('messages', {'act': 'dismiss', 'id': b['msg_sent']}, {}),
 ('users', {'act': 'save', 'id': b['dir'], 'name': 'PIRATE', 'email': 'pirate@t.dz', 'role': 'staff', 'password': 'pirate-9999'}, {'id': b['dir']}),
 ('users', {'act': 'delete', 'id': b['dir']}, {}), ('users', {'act': 'delete', 'id': b['emp']}, {}),
]
for p, d, args in posts:
    A.post(p, d, tok='users', **args)
after = snap(b['cid'])
for t in TABLES: chk(f'écriture : table {t} de B inchangée', before[t] == after[t], t)
chk('B : aucune liaison enfant/parent croisée', sql(f"SELECT COUNT(*) FROM child_parent cp JOIN children c ON c.id=cp.child_id JOIN parents p ON p.id=cp.parent_id WHERE c.creche_id<>p.creche_id")=='0')
chk('A : aucune présence créée pour un enfant de B', sql(f"SELECT COUNT(*) FROM attendance WHERE creche_id={a['cid']} AND child_id={cb}")=='0')
chk('A : aucun paiement pour un enfant de B', sql(f"SELECT COUNT(*) FROM payments WHERE creche_id={a['cid']} AND child_id={cb}")=='0')
chk('connexion de B intacte (mot de passe)', C().post('login', {'email': 'dirb@t.dz', 'password': 'passB-1234'}, tok='login') != '' )
Bc = C(); Bc.post('login', {'email': 'dirb@t.dz', 'password': 'passB-1234'}, tok='login')
chk('B se connecte toujours', 'ZZB' in Bc.get('children'), Bc.url)

# ---- 3. rôles : l'employé ne gère pas les comptes ; un directeur ne voit pas la page Clients
E_ = C(); E_.post('login', {'email': 'empa@t.dz', 'password': 'passA-1234'}, tok='login')
chk("employé : pas d'accès aux utilisateurs", 'ZZA Emp' not in E_.get('users') and 'Accès refusé' in E_.last, E_.url)
chk('directeur : Clients refusé', 'ZZB' not in A.get('clients') and 'Accès refusé' in A.last)

# ---- 4. la démo n'atteint pas non plus les données réelles
D = C(); D.post('login', {'demo': '1'}, tok='login'); D.get('dashboard')
chk('démo : aucune donnée réelle', not re.search(r'ZZA|ZZB', D.get('children') + D.get('parents') + D.get('staff') + D.get('payments')))
# ---- 5. page Sauvegardes (super admin)
sh = subprocess.run(['php', '-r', 'echo password_hash("super-1234", PASSWORD_DEFAULT);'], capture_output=True, text=True).stdout
sql(f"INSERT INTO users (creche_id,name,email,password_hash,role) VALUES (NULL,'Super','super@t.dz','{sh}','super')")
S = C(); S.post('login', {'email': 'super@t.dz', 'password': 'super-1234'}, tok='login')
html = S.get('clients', tab='backups'); chk('super : onglet Sauvegardes', 'Sauvegarder maintenant' in html, re.sub(r'<[^>]+>', ' ', html)[:600])
chk('super : alerte « aucune sauvegarde »', 'Aucune sauvegarde' in html)
n_children = sql('SELECT COUNT(*) FROM children')
S.post('clients', {'act': 'bk_now'}, tok='clients', tab='backups'); html = S.last
m = re.search(r'(mahd-\d{8}-\d{6}-manuel\.zip)', html); chk('super : sauvegarde manuelle listée', bool(m), html[:200])
name = m.group(1) if m else 'x'
raw = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(S.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'clients', 'tab': 'backups', 'a': 'bk_dl', 'name': name})).read()
chk('super : téléchargement = zip', raw[:2] == b'PK' and len(raw) > 500)
S.post('clients', {'act': 'bk_restore', 'name': name, 'confirm': 'non'}, tok='clients', tab='backups')
chk('restauration sans confirmation refusée', 'RESTAURER' in S.last and sql("SELECT COUNT(*) FROM children")!='0')
D2 = C(); D2.post('login', {'email': 'dira@t.dz', 'password': 'passA-1234'}, tok='login')
try:
    r = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(D2.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'clients', 'tab': 'backups', 'a': 'bk_dl', 'name': name})).read()
    chk('directeur : téléchargement de sauvegarde refusé', r[:2] != b'PK')
except urllib.error.HTTPError as e: chk('directeur : téléchargement de sauvegarde refusé', e.code == 403)
S.post('clients', {'act': 'bk_restore', 'name': name, 'confirm': 'RESTAURER'}, tok='clients', tab='backups')
chk('restauration confirmée : retour à la connexion', 'p=login' in S.url or 'Connexion' in S.last, S.url)
chk('données conservées après restauration', sql("SELECT COUNT(*) FROM children")==n_children, sql("SELECT COUNT(*) FROM children"))
# ---- 6. mot de passe oublié (indulgent : aucun verrouillage de la connexion)
S = C(); S.post('login', {'email': 'super@t.dz', 'password': 'super-1234'}, tok='login')
F = C(); F.post('forgot', {'email': 'empa@t.dz'}, tok='forgot'); neutral1 = re.sub(r'\s+', ' ', re.sub(r'<[^>]+>|name="_csrf" value="[^"]+"', '', F.last))
n0 = sql("SELECT COUNT(*) FROM password_resets")
F2 = C(); F2.post('forgot', {'email': 'inconnu@t.dz'}, tok='forgot'); neutral2 = re.sub(r'\s+', ' ', re.sub(r'<[^>]+>|name="_csrf" value="[^"]+"', '', F2.last))
chk('oubli : réponse identique (compte inconnu / connu)', neutral1 == neutral2 and 'lien de réinitialisation' in neutral1, neutral1[:200])
chk('oubli : un jeton pour le compte connu, aucun pour l\'inconnu', sql("SELECT COUNT(*) FROM password_resets WHERE user_id=(SELECT id FROM users WHERE email='empa@t.dz')")=='1' and sql("SELECT COUNT(*) FROM password_resets")==n0)
chk('oubli : seule l\'empreinte est stockée', len(sql("SELECT token_hash FROM password_resets LIMIT 1")) == 64)
for i in range(4): C().post('forgot', {'email': 'empa@t.dz'}, tok='forgot')
chk('oubli : limite de 3 demandes / heure / compte', sql("SELECT COUNT(*) FROM password_resets WHERE user_id=(SELECT id FROM users WHERE email='empa@t.dz')")=='3', sql("SELECT COUNT(*) FROM password_resets"))
# lien généré par l'éditeur (le directeur n'a pas d'e-mail fiable) : onglet Clients
uid = sql("SELECT id FROM users WHERE email='empa@t.dz'")
S.post('clients', {'act': 'pwlink', 'user_id': uid}, tok='clients'); mm = re.search(r'(http[^<\s"]*p=reset&amp;t=[a-f0-9]{48})', S.last)
chk('super : lien de réinitialisation affiché', bool(mm), re.sub(r'<[^>]+>', ' ', S.last)[:300])
link = mm.group(1).replace('&amp;', '&') if mm else ''; tok = link.split('t=')[-1]
chk('lien : formulaire affiché', 'name="password2"' in C().get('reset', t=tok))
R = C(); R.post('reset', {'password': 'court', 'password2': 'court'}, tok='reset', tokargs={'t': tok}, t=tok); chk('reset : mot de passe trop court refusé', 'trop court' in R.last)
R.post('reset', {'password': 'nouveau-1234', 'password2': 'different-1234'}, tok='reset', tokargs={'t': tok}, t=tok); chk('reset : confirmation différente refusée', 'pas identiques' in R.last)
chk('reset : jeton bidon refusé', 'pas valable' in C().get('reset', t='0'*48) and 'pas valable' in C().get('reset', t='zz'))
R.post('reset', {'password': 'nouveau-1234', 'password2': 'nouveau-1234'}, tok='reset', tokargs={'t': tok}, t=tok); chk('reset : mot de passe changé', 'Mot de passe modifié' in R.last, re.sub(r'<[^>]+>', ' ', R.last)[:200])
chk('reset : lien à usage unique', 'pas valable' in C().get('reset', t=tok))
N = C(); N.post('login', {'email': 'empa@t.dz', 'password': 'nouveau-1234'}, tok='login'); chk('connexion avec le nouveau mot de passe', 'p=dashboard' in N.url or 'ZZA' in N.last, N.url)
O = C(); O.post('login', {'email': 'empa@t.dz', 'password': 'passA-1234'}, tok='login'); chk('ancien mot de passe refusé', 'p=dashboard' not in O.url)
# indulgence : 12 échecs de suite ne bloquent pas le compte
L = C()
for i in range(12): L.post('login', {'email': 'empa@t.dz', 'password': 'faux-%d' % i}, tok='login')
L.post('login', {'email': 'empa@t.dz', 'password': 'nouveau-1234'}, tok='login'); chk('aucun verrouillage après 12 échecs', 'p=dashboard' in L.url, L.url)
sql("INSERT INTO password_resets (user_id,token_hash,expires_at) VALUES (%s, SHA2('expire',256), NOW() - INTERVAL 1 MINUTE)" % uid)
chk('jeton expiré refusé', 'pas valable' in C().get('reset', t='a'*48))
chk('audit : demande et changement journalisés', int(sql("SELECT COUNT(*) FROM ms_audit WHERE event IN ('pw_reset_request','pw_reset_done','pw_reset_link')")) >= 3)
chk('login : lien « mot de passe oublié » présent', 'p=forgot' in C().get('login'))
print(f'{ok} OK, {bad} échec(s)'); sys.exit(1 if bad else 0)
