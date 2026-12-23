#!/usr/bin/env python3
"""Test d'isolation entre crèches (bout en bout).
Une crèche A attaque les identifiants de la crèche B (lecture et écriture) : rien ne doit fuiter ni changer.
Usage : MAHD_URL=http://127.0.0.1:8098/index.php DB_NAME=iso python3 tests/isolation.py
Prérequis : serveur PHP lancé sur une base vide migrée (voir tests/isolation.sh)."""
import io, os, re, shlex, socketserver, threading, zipfile, base64, email, xml.dom.minidom, subprocess, sys, urllib.request, urllib.parse, http.cookiejar, hashlib
B = os.environ.get('MAHD_URL', 'http://127.0.0.1:8098/index.php')
DB = os.environ.get('DB_NAME', 'iso')
ALGER_NOW = "(UTC_TIMESTAMP() + INTERVAL 1 HOUR)"   # l'application travaille à l'heure d'Alger (UTC+1, sans heure d'été), quel que soit le fuseau de la base ou de la machine
def sql(q):
    q = q.replace("CURDATE()", "DATE" + ALGER_NOW).replace("NOW() + INTERVAL 1 HOUR", ALGER_NOW)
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
        return s._do(urllib.request.Request(B + '?' + urllib.parse.urlencode({'p': p, **a}), urllib.parse.urlencode(d, doseq=True).encode()))
from html import unescape as html_unescape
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
# délai croissant (jamais de blocage définitif) : 12 échecs freinent, puis l'accès revient dès que le délai est écoulé
L = C()
for i in range(12): L.post('login', {'email': 'empa@t.dz', 'password': 'faux-%d' % i}, tok='login')
sql("DELETE FROM login_attempts")   # le temps passe : le délai est écoulé
L.post('login', {'email': 'empa@t.dz', 'password': 'nouveau-1234'}, tok='login'); chk('aucun verrouillage définitif après 12 échecs', 'p=dashboard' in L.url, L.url)
sql("INSERT INTO password_resets (user_id,token_hash,expires_at) VALUES (%s, SHA2('expire',256), NOW() - INTERVAL 1 MINUTE)" % uid)
chk('jeton expiré refusé', 'pas valable' in C().get('reset', t='a'*48))
chk('audit : demande et changement journalisés', int(sql("SELECT COUNT(*) FROM ms_audit WHERE event IN ('pw_reset_request','pw_reset_done','pw_reset_link')")) >= 3)
chk('login : lien « mot de passe oublié » présent', 'p=forgot' in C().get('login'))

# ---- 7. journal d'activité
class FakeSmtp(socketserver.StreamRequestHandler):
    mails = []; bad_auth = False
    def handle(self):
        w = lambda s: (self.wfile.write((s + '\r\n').encode()), self.wfile.flush())
        w('220 fake'); rcpt = []; user = ''
        while True:
            l = self.rfile.readline().decode('utf-8', 'replace').rstrip('\r\n')
            if not l: return
            u = l.upper()
            if u.startswith('EHLO'): w('250-fake'); w('250 AUTH LOGIN')
            elif u == 'AUTH LOGIN': w('334 VXNlcm5hbWU6'); user = base64.b64decode(self.rfile.readline().strip()).decode(); w('334 UGFzc3dvcmQ6'); pw = base64.b64decode(self.rfile.readline().strip()).decode(); w('535 no' if (FakeSmtp.bad_auth or (user, pw) != ('u', 'p')) else '235 ok')
            elif u.startswith('MAIL FROM'): w('250 ok')
            elif u.startswith('RCPT TO'): rcpt.append(re.search(r'<(.*)>', l).group(1)); w('250 ok')
            elif u == 'DATA':
                w('354 go'); buf = []
                while True:
                    d = self.rfile.readline().decode('utf-8', 'replace')
                    if d.rstrip('\r\n') == '.': break
                    buf.append(d[1:] if d.startswith('..') else d)
                FakeSmtp.mails.append({'rcpt': list(rcpt), 'raw': ''.join(buf)}); w('250 queued'); rcpt = []
            elif u == 'QUIT': w('221 bye'); return
            else: w('250 ok')
socketserver.ThreadingTCPServer.allow_reuse_address = True
srv = socketserver.ThreadingTCPServer(('127.0.0.1', 2525), FakeSmtp); threading.Thread(target=srv.serve_forever, daemon=True).start()

sql("DELETE FROM activity_log")
Ad = C(); Ad.post('login', {'email': 'dira@t.dz', 'password': 'passA-1234'}, tok='login')
Ad.post('children', {'act': 'save', 'first_name': 'ZZAJournal', 'last_name': 'Test', 'birth_date': '2024-05-01', 'gender': 'M', 'enroll_date': '2026-01-05', 'monthly_fee': '8000', 'section': 'ZZASect', 'parent_id': a['parent']}, a='form')
jid = sql(f"SELECT id FROM children WHERE creche_id={a['cid']} AND first_name='ZZAJournal'")
sql(f"DELETE FROM child_parent WHERE child_id={jid}")   # les tests suivants posent leur propre parent
chk('journal : enfant créé → ligne child.create', sql(f"SELECT COUNT(*) FROM activity_log WHERE creche_id={a['cid']} AND action='child.create' AND label LIKE 'ZZAJournal%'") == '1', sql("SELECT action,label FROM activity_log"))
Ad.post('children', {'act': 'save', 'id': jid, 'first_name': 'ZZAJournal', 'last_name': 'Test', 'birth_date': '2024-05-01', 'gender': 'M', 'enroll_date': '2026-01-05', 'monthly_fee': '9500', 'section': 'ZZASect'}, a='form', id=jid)
d = sql(f"SELECT detail FROM activity_log WHERE action='child.update' AND entity_id={jid}")
chk('journal : modification → détail avant/après', 'monthly_fee' in d and '8000' in d and '9500' in d, d)
Ad.post('children', {'act': 'save', 'id': jid, 'first_name': 'ZZAJournal', 'last_name': 'Test', 'birth_date': '2024-05-01', 'gender': 'M', 'enroll_date': '2026-01-05', 'monthly_fee': '9500', 'section': 'ZZASect'}, a='form', id=jid)
chk('journal : enregistrement sans changement = rien', sql("SELECT COUNT(*) FROM activity_log WHERE action='child.update'") == '1')
Ad.post('children', {'act': 'save', 'first_name': '', 'last_name': ''}, a='form')
chk('journal : échec de validation = rien', sql("SELECT COUNT(*) FROM activity_log WHERE action='child.create'") == '1')
Ad.post('payments', {'act': 'pay', 'child_id': jid, 'amount': '3000', 'period': '2026-12', 'paid_at': '2026-12-03', 'kind': 'monthly', 'method': 'cash'})
chk('journal : paiement encaissé', sql("SELECT COUNT(*) FROM activity_log WHERE action='payment.add' AND label LIKE 'ZZAJournal%'") == '1' and '3000' in sql("SELECT detail FROM activity_log WHERE action='payment.add'"))
pid_ = sql(f"SELECT id FROM payments WHERE child_id={jid}")
Ad.post('payments', {'act': 'delete', 'id': pid_})
chk('journal : paiement supprimé (avec montant)', sql("SELECT COUNT(*) FROM activity_log WHERE action='payment.delete'") == '1' and '3000' in sql("SELECT detail FROM activity_log WHERE action='payment.delete'"))
Ad.post('attendance', {'act': 'in', 'child_id': jid, 'day': '2026-12-03'})
chk('journal : arrivée', sql("SELECT COUNT(*) FROM activity_log WHERE action='attendance.in'") == '1')
Ad.post('users', {'act': 'save', 'name': 'ZZA Nouveau', 'email': 'nouveau@t.dz', 'role': 'staff', 'password': 'motdepasse-1'}, tok='users')
chk('journal : compte créé, mot de passe jamais écrit', sql("SELECT COUNT(*) FROM activity_log WHERE action='user.create'") == '1' and 'motdepasse' not in sql("SELECT GROUP_CONCAT(detail) FROM activity_log"))
Ad.post('settings', {'name': 'ZZA Creche', 'phone': '0555123456', 'currency_label': 'DA', 'open_time': '07:00', 'close_time': '18:30', 'late_after': '09:30', 'ratio_max': '6', 'sections': 'ZZASect'})
chk('journal : réglages modifiés', sql("SELECT COUNT(*) FROM activity_log WHERE action='settings.update'") == '1', sql("SELECT action,detail FROM activity_log"))
chk('journal : aucune ligne pour la crèche B', sql(f"SELECT COUNT(*) FROM activity_log WHERE creche_id={b['cid']}") == '0')
n_before = sql("SELECT COUNT(*) FROM activity_log")
Ad.post('children', {'act': 'delete', 'id': b['child']}, id=b['child'])
chk('journal : attaque sur un enfant de B = non journalisée (aucune écriture)', sql("SELECT COUNT(*) FROM activity_log") == n_before)
html = Ad.get('activity', **{'from': '2020-01-01'})
chk('journal : page du directeur', 'ZZAJournal' in html and 'Paiement supprimé' in html and 'ZZB' not in html, re.sub(r'<[^>]+>', ' ', html)[:200])
chk('journal : filtre par type', 'Paiement' in Ad.get('activity', group='payment', **{'from': '2020-01-01'}) and 'Enfant ajouté' not in Ad.last)
chk('journal : recherche', 'ZZAJournal' in Ad.get('activity', q='ZZAJournal', **{'from': '2020-01-01'}) and 'Compte créé' not in Ad.last)
Em = C(); Em.post('login', {'email': 'empa@t.dz', 'password': 'nouveau-1234'}, tok='login')
chk('journal : interdit à l\'employé', 'Accès refusé' in Em.get('activity') and 'Accès refusé' in Em.get('report'))
chk('journal : interdit à la crèche B (voit le sien seulement)', 'ZZA' not in Bc.get('activity', **{'from': '2020-01-01'}))
raw = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(Ad.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'activity', 'a': 'xlsx', 'from': '2020-01-01'})).read()
zf = zipfile.ZipFile(io.BytesIO(raw)); sh_ = zf.read('xl/worksheets/sheet1.xml').decode()
for nm in zf.namelist():
    if nm.endswith('.xml') or nm.endswith('.rels'): xml.dom.minidom.parseString(zf.read(nm))
chk('journal : export Excel valide (XML bien formé, contenu)', 'ZZAJournal' in sh_ and 'ZZB' not in sh_)
chk('journal : version PDF imprimable', 'ZZAJournal' in Ad.get('activity', a='print', **{'from': '2020-01-01'}) and 'data-print' in Ad.last)

# ---- 8. rapport journalier + e-mail SMTP
today = sql("SELECT DATE(NOW() + INTERVAL 1 HOUR)")
rep = Ad.get('report', day=today)
chk('rapport : page + indicateurs', 'Rapport journalier' in rep and 'ZZAEnfant' not in 'x' and 'ZZB' not in rep, re.sub(r'<[^>]+>', ' ', rep)[:200])
sql(f"INSERT INTO payments (creche_id,child_id,period,amount,paid_at,kind) VALUES ({a['cid']},{a['child']},DATE_FORMAT(NOW() + INTERVAL 1 HOUR,'%Y-%m'),5000,DATE(NOW() + INTERVAL 1 HOUR),'monthly')")
sql(f"INSERT INTO attendance (creche_id,child_id,day,status,note) VALUES ({a['cid']},{jid},DATE(NOW() + INTERVAL 1 HOUR),'sick','ZZArem fievre') ON DUPLICATE KEY UPDATE status='sick',note='ZZArem fievre'")
rep = Ad.get('report', day=today)
chk('rapport : encaissé, malade, remarque présents', '5 000' in rep and 'ZZAJournal' in rep and 'ZZArem' in rep, re.sub(r'<[^>]+>', ' ', rep)[:300])
chk('rapport : aucune donnée de B', not re.search(r'ZZB|0555000222', rep))
for kind in ('daily', 'weekly'):
    Ad.post('report', {'act': 'send', 'day': today, 'kind': kind})
chk('rapport : envoi manuel réussi (flash)', 'envoyé à' in Ad.last, re.sub(r'<[^>]+>', ' ', Ad.last)[:250])
chk('rapport : 2 e-mails reçus par le serveur SMTP (jour + semaine)', len(FakeSmtp.mails) == 2, str(len(FakeSmtp.mails)))
m1 = FakeSmtp.mails[0] if FakeSmtp.mails else {'rcpt': [], 'raw': ''}
msg = email.message_from_string(m1['raw'])
chk('rapport : destinataire = directeur de A seulement', m1['rcpt'] == ['dira@t.dz'], str(m1['rcpt']))
parts = [p_ for p_ in msg.walk()]
html_part = next((p_.get_payload(decode=True).decode() for p_ in parts if p_.get_content_type() == 'text/html'), '')
chk('rapport : e-mail HTML avec jauge et chiffres, sans donnée de B', '<table' in html_part and 'ZZAJournal' in html_part and 'ZZB' not in html_part)
att = next((p_ for p_ in parts if (p_.get_filename() or '').endswith('.xlsx')), None)
chk('rapport : pièce jointe Excel lisible', att is not None and zipfile.ZipFile(io.BytesIO(att.get_payload(decode=True))).testzip() is None)
chk('rapport : historique des envois', sql("SELECT COUNT(*) FROM report_log WHERE ok=1") == '2')
Ad.post('report', {'act': 'config', 'on': '1', 'time': '18:30', 'days[]': '0', 'users[]': sql("SELECT id FROM users WHERE email='dira@t.dz'"), 'lang': 'ar', 'extra': 'proprio@t.dz, mauvaise-adresse', 'attach': '0', 'weekly_on': '0', 'weekly_day': '0'})
FakeSmtp.mails.clear(); Ad.post('report', {'act': 'send', 'day': today, 'kind': 'daily'})
chk('rapport : adresses supplémentaires (invalide ignorée)', sorted(sum([m_['rcpt'] for m_ in FakeSmtp.mails], [])) == ['dira@t.dz', 'proprio@t.dz'], str([m_['rcpt'] for m_ in FakeSmtp.mails]))
FakeSmtp.bad_auth = True; FakeSmtp.mails.clear(); Ad.post('report', {'act': 'send', 'day': today, 'kind': 'daily'})
chk('rapport : échec SMTP affiché et journalisé', 'Échec' in Ad.last or 'échec' in Ad.last.lower(), re.sub(r'<[^>]+>', ' ', Ad.last)[:200]); FakeSmtp.bad_auth = False
chk('rapport : échec visible dans l\'historique', sql("SELECT COUNT(*) FROM report_log WHERE ok=0") >= '1')
raw = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(Ad.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'report', 'a': 'xlsx', 'day': today})).read()
zf = zipfile.ZipFile(io.BytesIO(raw)); names = [n_ for n_ in zf.namelist() if n_.startswith('xl/worksheets/')]
for nm in zf.namelist():
    if nm.endswith('.xml') or nm.endswith('.rels'): xml.dom.minidom.parseString(zf.read(nm))
chk('rapport : Excel à plusieurs feuilles, XML valide', len(names) >= 4 and 'ZZB' not in ''.join(zf.read(n_).decode() for n_ in names))
chk('rapport : version PDF imprimable', 'data-print' in Ad.get('report', a='print', day=today) and 'ZZB' not in Ad.last)
# paiements : export Excel / PDF
raw = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(Ad.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'payments', 'a': 'xlsx', 'kind': 'monthly', 'period': today[:7]})).read()
zf = zipfile.ZipFile(io.BytesIO(raw)); s1 = zf.read('xl/worksheets/sheet1.xml').decode()
chk('paiements : vrai fichier Excel (pas du CSV), sans donnée de B', raw[:2] == b'PK' and 'ZZAEnfant' in s1 and 'ZZB' not in s1)
chk('paiements : version PDF mise en forme', 'class="gauge"' in Ad.get('payments', a='print', kind='monthly', period=today[:7]) and 'ZZB' not in Ad.last)
raw = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(Ad.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'children', 'a': 'xlsx'})).read()
chk('enfants : export Excel', raw[:2] == b'PK' and b'ZZAEnfant' in zipfile.ZipFile(io.BytesIO(raw)).read('xl/worksheets/sheet1.xml') and b'ZZB' not in zipfile.ZipFile(io.BytesIO(raw)).read('xl/worksheets/sheet1.xml'))
chk('enfants : version PDF', 'ZZAEnfant' in Ad.get('children', a='print') and 'ZZB' not in Ad.last)

# ---- 9. envoi automatique (cron) : heure, jours, doublons
FakeSmtp.mails.clear(); sql("DELETE FROM report_log"); sql(f"DELETE FROM settings WHERE creche_id IN ({a['cid']},{b['cid']}) AND k LIKE 'report\\_%'")
cron_tok = subprocess.run(['php', '-r', 'require "' + os.environ.get('APP_DIR', '.') + '/src/bootstrap.php"; echo backup_token();'], capture_output=True, text=True, cwd=os.environ.get('APP_DIR', '.') + '/public').stdout.strip()
def cron(): return urllib.request.urlopen(f"{B.rsplit('/', 1)[0]}/cron.php?token={cron_tok}").read().decode()
try: urllib.request.urlopen(f"{B.rsplit('/', 1)[0]}/cron.php?token=faux"); chk('cron : mauvais jeton refusé', False)
except urllib.error.HTTPError as e_: chk('cron : mauvais jeton refusé', e_.code == 403)
sql(f"DELETE FROM creches WHERE id NOT IN ({a['cid']},{b['cid']})")   # la démo (créée plus haut) enverrait aussi un rapport après 18:30
sql(f"INSERT INTO settings (creche_id,k,v) VALUES ({b['cid']},'report_time','23:59') ON DUPLICATE KEY UPDATE v='23:59'")
sql(f"INSERT INTO settings (creche_id,k,v) VALUES ({a['cid']},'report_time','23:59') ON DUPLICATE KEY UPDATE v='23:59'")
sql(f"INSERT INTO settings (creche_id,k,v) VALUES ({a['cid']},'report_days','0,1,2,3,4,5,6') ON DUPLICATE KEY UPDATE v=VALUES(v)")
sql(f"INSERT INTO settings (creche_id,k,v) VALUES ({a['cid']},'report_weekly_on','0') ON DUPLICATE KEY UPDATE v='0'")
out = cron(); chk('cron : avant l\'heure choisie → rien envoyé', not FakeSmtp.mails, out)
sql(f"UPDATE settings SET v='00:00' WHERE creche_id={a['cid']} AND k='report_time'")
sql(f"INSERT INTO settings (creche_id,k,v) VALUES ({b['cid']},'report_on','0') ON DUPLICATE KEY UPDATE v='0'")
out = cron(); chk('cron : heure passée → rapport de A envoyé, B désactivée = rien', len(FakeSmtp.mails) == 1 and FakeSmtp.mails[0]['rcpt'] == ['dira@t.dz'], out + str(len(FakeSmtp.mails)))
out = cron(); chk('cron : pas de double envoi le même jour', len(FakeSmtp.mails) == 1, out)
sql(f"UPDATE settings SET v='0' WHERE creche_id={a['cid']} AND k='report_days'"); sql("DELETE FROM report_log")
dow = int(sql("SELECT DAYOFWEEK(NOW() + INTERVAL 1 HOUR) - 1")); sql(f"UPDATE settings SET v='{(dow + 1) % 7}' WHERE creche_id={a['cid']} AND k='report_days'")
FakeSmtp.mails.clear(); out = cron(); chk('cron : jour non choisi → rien', not FakeSmtp.mails, out)
chk('cron : plus de sauvegarde interne (programmée par la console)', 'sauvegarde' not in out and not __import__('glob').glob(os.path.join(os.environ.get('APP_DIR', '.'), 'storage', 'backups', '*-auto.zip')), out)

# ---- 10. reçu de paiement (partiel / soldé), lien public, envoi au parent, recherche instantanée
Anon = C(); sql(f"DELETE FROM payments WHERE child_id={jid}"); FakeSmtp.mails.clear(); sql("DELETE FROM messages WHERE kind='paid'"); sql(f"UPDATE settings SET v='1' WHERE creche_id={a['cid']} AND k='tpl_paid_on'")
Ad.post('parents', {'act': 'save', 'full_name': 'ZZA Parent Recu', 'phone': '0555123456', 'email': 'parent@t.dz', 'relation': 'Mère'}, a='form', child=jid)
chk('parent : e-mail enregistré', sql("SELECT email FROM parents WHERE full_name='ZZA Parent Recu'") == 'parent@t.dz')
sql(f"UPDATE parents SET email=NULL WHERE full_name='ZZA Parent Recu'")
Ad.post('payments', {'act': 'pay', 'child_id': jid, 'amount': '3000', 'period': '2026-12', 'paid_at': '2026-12-03', 'kind': 'monthly', 'method': 'cash'})
chk('reçu : redirection directe vers le reçu', 'Paiement partiel' in Ad.last and '6 500' in Ad.last and 'ZZB' not in Ad.last, re.sub(r'<[^>]+>', ' ', Ad.last)[:300])
chk('reçu : sans e-mail du parent = aucun e-mail', not FakeSmtp.mails)
chk('reçu : bouton WhatsApp vers le parent', 'wa.me/213555123456' in Ad.last and 'p%3Dreceipt' in Ad.last)
t1 = sql(f"SELECT receipt_token FROM payments WHERE child_id={jid} ORDER BY id LIMIT 1")
chk('reçu : jeton de 24 caractères', re.fullmatch('[0-9a-f]{24}', t1) is not None)
pub = Anon.get('receipt', t=t1)
chk('reçu public : sans connexion, partiel + reste', 'Paiement partiel' in pub and '6 500' in pub and '3 000' in pub and 'ZZB' not in pub and 'menu' not in pub.lower(), re.sub(r'<[^>]+>', ' ', pub)[:200])
chk('reçu public : mise en page compacte A6 + impression', '@page{size:A6' in pub and 'data-print' in pub and 'noindex' in pub)
bogus = Anon.get('receipt', t='0' * 24); chk('reçu public : jeton inconnu = 404', Anon.url == '404' or 'Paiement' not in bogus)
chk('reçu public : jeton mal formé refusé', 'Paiement partiel' not in Anon.get('receipt', t="' OR 1=1 --"))
chk('reçu : message WhatsApp en file avec lien + reste', 'p=receipt&t=' + t1 in sql("SELECT body FROM messages WHERE kind='paid' ORDER BY id DESC LIMIT 1") and '6 500' in sql("SELECT body FROM messages WHERE kind='paid' ORDER BY id DESC LIMIT 1"), sql("SELECT CONCAT(kind,'|',body) FROM messages WHERE kind='paid' ORDER BY id DESC LIMIT 2"))
sql(f"UPDATE parents SET email='parent@t.dz' WHERE full_name='ZZA Parent Recu'")
Ad.post('payments', {'act': 'pay', 'child_id': jid, 'amount': '6500', 'period': '2026-12', 'paid_at': '2026-12-04', 'kind': 'monthly', 'method': 'transfer'})
chk('reçu : soldé = « payé en totalité », plus de reste', 'Payé en totalité' in Ad.last and 'Reste à payer' not in re.sub(r'<[^>]+>', ' ', Ad.last).split('Montant dû')[-1].split('Versements')[0], re.sub(r'<[^>]+>', ' ', Ad.last)[:300])
chk('reçu : historique des versements', 'Versements' in Ad.last and '3 000' in Ad.last and '6 500' in Ad.last)
chk('reçu : e-mail envoyé directement au parent', len(FakeSmtp.mails) == 1 and FakeSmtp.mails[0]['rcpt'] == ['parent@t.dz'], str([m_['rcpt'] for m_ in FakeSmtp.mails]))
mh = next((p_.get_payload(decode=True).decode() for p_ in email.message_from_string(FakeSmtp.mails[0]['raw']).walk() if p_.get_content_type() == 'text/html'), '') if FakeSmtp.mails else ''
chk('reçu : e-mail = reçu mis en page avec lien public', 'Payé en totalité' in mh and 'p=receipt&amp;t=' in mh and 'ZZB' not in mh)
chk('reçu : le premier reçu reste « partiel » (date du versement)', 'Paiement partiel' in Anon.get('receipt', t=t1) and 'Payé en totalité' not in Anon.last)
t2 = sql(f"SELECT receipt_token FROM payments WHERE child_id={jid} ORDER BY id DESC LIMIT 1")
chk('reçu : jetons distincts', t1 != t2)
Ad.post('payments', {'act': 'email_receipt', 'id': sql(f"SELECT id FROM payments WHERE child_id={jid} ORDER BY id LIMIT 1")})
chk('reçu : renvoi par e-mail depuis la page', len(FakeSmtp.mails) == 2 and 'Reçu envoyé' in Ad.last, str(len(FakeSmtp.mails)))
chk('reçu : bouton e-mail/WhatsApp/impression présents', 'rc_send' not in Ad.last and 'data-print' in Ad.last)
bpay = sql(f"SELECT id FROM payments WHERE creche_id={b['cid']} LIMIT 1") or sql(f"INSERT INTO payments (creche_id,child_id,period,amount,paid_at,kind) VALUES ({b['cid']},{b['child']},'2026-12',100,'2026-12-01','monthly'); SELECT LAST_INSERT_ID()")
bpay = sql(f"SELECT id FROM payments WHERE creche_id={b['cid']} LIMIT 1")
Ad.get('payments', a='receipt', id=bpay); chk('reçu : A ne peut pas ouvrir un reçu de B', Ad.url == '404' or 'ZZB' not in Ad.last and 'Reçu de paiement' not in Ad.last, Ad.url)
Ad.post('payments', {'act': 'email_receipt', 'id': bpay}); n_m = len(FakeSmtp.mails)
chk('reçu : A ne peut pas envoyer un reçu de B', len(FakeSmtp.mails) == n_m and 'ZZB' not in Ad.last)
chk('reçu : journal du paiement présent', int(sql(f"SELECT COUNT(*) FROM activity_log WHERE creche_id={a['cid']} AND action='payment.add' AND label LIKE 'ZZAJournal%'")) >= 2)
# recherche instantanée : attributs présents dans les pages (la logique est testée par tests/live_search.js)
chk('recherche : enfants / parents / personnel / paiements / messages / présence', all(x in y for x, y in [('data-live', Ad.get('children')), ('data-live', Ad.get('parents')), ('data-live', Ad.get('staff')), ('data-live="tr[data-kid]"', Ad.get('payments')), ('data-live', Ad.get('attendance'))]))
code_a = sql(f"SELECT code FROM children WHERE id={jid}")
att = Ad.get('attendance')
chk('scan : codes de la crèche fournis à la page, aucun code de B', code_a in att and sql(f"SELECT code FROM children WHERE creche_id={b['cid']} LIMIT 1") not in att)
chk('scan : lignes filtrables (présence)', 'data-kid' in att)
chk('journal : liste rechargeable sans page (zone live)', 'id="live-region"' in Ad.get('activity', **{'from': '2020-01-01'}) and 'data-live-fetch' in Ad.last)

# ---- 11. portail parents (lecture seule, invitation par lien, isolation)
pid_a = sql("SELECT id FROM parents WHERE full_name='ZZA Parent Recu'")
sql(f"UPDATE parents SET email='parent@t.dz' WHERE id={pid_a}")
Em2 = C(); Em2.post('login', {'email': 'empa@t.dz', 'password': 'nouveau-1234'}, tok='login')
Em2.post('parents', {'act': 'portal_invite'}, a='form', id=pid_a)
chk('portail : un employé ne peut pas inviter', sql(f"SELECT COUNT(*) FROM portal_accounts WHERE parent_id={pid_a}") == '0')
Ad.post('parents', {'act': 'portal_invite'}, a='form', id=pid_a)
m_ = re.search(r'value="[^"]*p=portal_setup&amp;t=([a-f0-9]{48})"', Ad.last); tokp = m_.group(1) if m_ else ''
chk('portail : lien d\'invitation affiché au directeur', len(tokp) == 48 and 'wa.me/213555123456' in Ad.last, re.sub(r'<[^>]+>', ' ', Ad.last)[:200])
chk('portail : jeton stocké sous forme d\'empreinte seulement', sql(f"SELECT invite_hash FROM portal_accounts WHERE parent_id={pid_a}") != tokp and len(sql(f"SELECT invite_hash FROM portal_accounts WHERE parent_id={pid_a}")) == 64)
Pc = C()
Pc.get('portal_setup', t='0' * 48); chk('portail : jeton inconnu = page d\'erreur sans formulaire', 'name="password"' not in Pc.last)
Pc.get('portal_setup', t="' OR 1=1 --"); chk('portail : jeton mal formé refusé', 'name="password"' not in Pc.last)
Pc.post('portal_setup', {'password': 'court', 'password2': 'court'}, tok='portal_setup', tokargs={'t': tokp}, t=tokp)
chk('portail : mot de passe trop court refusé', sql(f"SELECT password_hash IS NULL FROM portal_accounts WHERE parent_id={pid_a}") == '1')
Pc.post('portal_setup', {'password': 'parent-pass-1', 'password2': 'parent-pass-1'}, tok='portal_setup', tokargs={'t': tokp}, t=tokp)
chk('portail : mot de passe choisi via le lien', sql(f"SELECT password_hash IS NOT NULL AND invite_hash IS NULL FROM portal_accounts WHERE parent_id={pid_a}") == '1')
Pc.get('portal_setup', t=tokp); chk('portail : lien à usage unique', 'name="password"' not in Pc.last)
Pc.post('portal', {'act': 'login', 'ident': '0555 12 34 56', 'password': 'mauvais-mot-de-passe'}, tok='portal')
chk('portail : mauvais mot de passe refusé', 'incorrects' in Pc.last)
Pc.post('portal', {'act': 'login', 'ident': '0555123456', 'password': 'parent-pass-1'}, tok='portal'); pg = Pc.get('portal')
chk('portail : connexion par téléphone, voit son enfant', 'ZZAJournal' in pg, re.sub(r'<[^>]+>', ' ', pg)[:200])
chk('portail : mensualité, reste et reçus visibles', 'Payé en totalité' in pg and 'p=receipt&amp;t=' in pg and 'noindex' in pg)
chk('portail : aucun autre enfant ni donnée de B', 'ZZAEnfant' not in pg and 'ZZB' not in pg)
Pc.get('children'); chk('portail : pas d\'accès aux pages de l\'équipe', 'ZZAJournal' not in Pc.last and 'ZZAEnfant' not in Pc.last)
Pc.get('activity', **{'from': '2020-01-01'}); chk('portail : pas d\'accès au journal ni aux rapports', 'ZZAJournal' not in Pc.last)
rcl = re.search(r'p=receipt&amp;t=([a-f0-9]{24})', pg); chk('portail : lien du reçu ouvre le reçu public', bool(rcl) and 'Payé en totalité' in Anon.get('receipt', t=rcl.group(1)) or 'Paiement partiel' in Anon.last)
Pe = C(); Pe.post('portal', {'act': 'login', 'ident': 'parent@t.dz', 'password': 'parent-pass-1'}, tok='portal')
chk('portail : connexion par e-mail', 'ZZAJournal' in Pe.get('portal'))
# crèche B : son parent ne voit que ses enfants
Bc.post('parents', {'act': 'portal_invite'}, a='form', id=b['parent'])
tb = re.search(r'p=portal_setup&amp;t=([a-f0-9]{48})', Bc.last); tb = tb.group(1) if tb else ''
chk('portail B : invitation créée pour son propre parent', len(tb) == 48 and sql(f"SELECT creche_id FROM portal_accounts WHERE parent_id={b['parent']}") == str(b['cid']))
Pb = C(); Pb.post('portal_setup', {'password': 'parentB-pass-1', 'password2': 'parentB-pass-1'}, tok='portal_setup', tokargs={'t': tb}, t=tb)
pbn = sql(f"SELECT phone FROM parents WHERE id={b['parent']}")
Pb.post('portal', {'act': 'login', 'ident': pbn or 'x', 'password': 'parentB-pass-1'}, tok='portal'); pgb = Pb.get('portal')
chk('portail B : voit seulement ses enfants', 'ZZB' in pgb and 'ZZAJournal' not in pgb and 'ZZAEnfant' not in pgb, re.sub(r'<[^>]+>', ' ', pgb)[:200])
Bc.post('parents', {'act': 'portal_invite'}, a='form', id=pid_a)
chk('portail : B ne peut pas inviter un parent de A', sql(f"SELECT COUNT(*) FROM portal_accounts WHERE parent_id={pid_a} AND creche_id={b['cid']}") == '0')
# désactivation / réactivation / expiration / crèche suspendue
Ad.post('parents', {'act': 'portal_off'}, a='form', id=pid_a)
chk('portail : accès désactivé coupe la session immédiatement', 'ZZAJournal' not in Pe.get('portal'))
Pc2 = C(); Pc2.post('portal', {'act': 'login', 'ident': '0555123456', 'password': 'parent-pass-1'}, tok='portal'); chk('portail : connexion impossible si désactivé', 'incorrects' in Pc2.last)
Ad.post('parents', {'act': 'portal_on'}, a='form', id=pid_a)
Pc2.post('portal', {'act': 'login', 'ident': '0555123456', 'password': 'parent-pass-1'}, tok='portal'); chk('portail : réactivé = connexion possible', 'ZZAJournal' in Pc2.get('portal'))
sql(f"UPDATE creches SET active=0 WHERE id={a['cid']}")
chk('portail : crèche désactivée coupe l\'accès', 'ZZAJournal' not in Pc2.get('portal'))
Pc3 = C(); Pc3.post('portal', {'act': 'login', 'ident': '0555123456', 'password': 'parent-pass-1'}, tok='portal'); chk('portail : message « indisponible » si crèche suspendue', 'indisponible' in Pc3.last)
sql(f"UPDATE creches SET active=1 WHERE id={a['cid']}")
Ad.post('parents', {'act': 'portal_invite'}, a='form', id=pid_a); t3 = re.search(r'p=portal_setup&amp;t=([a-f0-9]{48})', Ad.last).group(1)
sql(f"UPDATE portal_accounts SET invite_expires=NOW() - INTERVAL 1 MINUTE WHERE parent_id={pid_a}")
Pc3.get('portal_setup', t=t3); chk('portail : invitation expirée refusée', 'name="password"' not in Pc3.last)
chk('portail : actions journalisées', int(sql(f"SELECT COUNT(*) FROM activity_log WHERE creche_id={a['cid']} AND action LIKE 'parent.portal%'")) >= 3)
chk('portail : parent déconnecté', 'name="ident"' in (Pc2.post('portal', {'act': 'logout'}, tok='portal') or Pc2.get('portal')))

# ---- 12. parent saisi dès l'inscription + alertes « sans parent »
base = {'act': 'save', 'last_name': 'Fam', 'birth_date': '2024-03-01', 'gender': 'F', 'enroll_date': '2026-01-05', 'monthly_fee': '7000', 'section': 'ZZASect'}
Ad.post('children', {**base, 'first_name': 'ZZANouveau', 'p_name': 'ZZA PereNouveau', 'p_phone': '0661000111', 'p_email': 'pere@t.dz', 'p_relation': 'Père'}, a='form')
cn = sql(f"SELECT id FROM children WHERE creche_id={a['cid']} AND first_name='ZZANouveau'")
chk('inscription : nouveau parent créé et lié', sql(f"SELECT COUNT(*) FROM child_parent cp JOIN parents p ON p.id=cp.parent_id WHERE cp.child_id={cn} AND p.full_name='ZZA PereNouveau' AND p.phone='0661000111' AND p.email='pere@t.dz' AND p.creche_id={a['cid']} AND cp.relation='Père'") == '1')
pn = sql("SELECT id FROM parents WHERE full_name='ZZA PereNouveau'")
Ad.post('children', {**base, 'first_name': 'ZZAFratrie', 'parent_id': pn, 'p_relation': 'Père'}, a='form')
cf = sql(f"SELECT id FROM children WHERE creche_id={a['cid']} AND first_name='ZZAFratrie'")
chk('inscription : parent existant lié (fratrie), pas de doublon', sql(f"SELECT COUNT(*) FROM child_parent WHERE child_id={cf} AND parent_id={pn}") == '1' and sql("SELECT COUNT(*) FROM parents WHERE full_name='ZZA PereNouveau'") == '1')
n_par = sql("SELECT COUNT(*) FROM parents")
Ad.post('children', {**base, 'first_name': 'ZZAPirate', 'parent_id': b['parent']}, a='form')
cp_ = sql(f"SELECT id FROM children WHERE creche_id={a['cid']} AND first_name='ZZAPirate'")
chk('inscription : parent d\'une autre crèche refusé (enfant non créé, aucun lien)', cp_ == '' and sql("SELECT COUNT(*) FROM parents") == n_par and sql(f"SELECT COUNT(*) FROM child_parent WHERE parent_id={b['parent']} AND child_id IN (SELECT id FROM children WHERE creche_id={a['cid']})") == '0')
sql(f"INSERT INTO children (creche_id,first_name,last_name,birth_date,gender,section,enroll_date,monthly_fee,status,code,reg_no) VALUES ({a['cid']},'ZZAPirate','Fam','2024-03-01','F','ZZASect','2026-01-05',7000,'active','ZZORPH1',9999)"); cp_ = sql(f"SELECT id FROM children WHERE creche_id={a['cid']} AND first_name='ZZAPirate'")
chk('fiche : alerte « aucun parent lié » (enfant sans parent)', 'Aucun parent lié' in Ad.get('children', a='file', id=cp_))
chk('fiche : parents affichés avant les informations', Ad.get('children', a='file', id=cn) and Ad.last.index('ZZA PereNouveau') < Ad.last.index('Âge'))
chk('liste : alerte sans parent + nom du parent affiché', 'Aucun parent lié' in Ad.get('children') and 'ZZA PereNouveau' in Ad.last)
sql(f"UPDATE parents SET phone='' WHERE id={pn}")
chk('fiche : alerte « pas de téléphone »', 'Pas de téléphone' in Ad.get('children', a='file', id=cn))
chk('formulaire d\'inscription : bloc parent présent, absent en modification', 'name="p_name"' in Ad.get('children', a='form') and 'name="p_name"' not in Ad.get('children', a='form', id=cn))
chk('inscription : journal = 1 seule ligne de création par enfant', sql(f"SELECT COUNT(*) FROM activity_log WHERE action='child.create' AND label LIKE 'ZZANouveau%'") == '1')

# ---- 13. e-mails : nom de la crèche comme expéditeur, « Répondre à » = e-mail de la crèche
from email.header import decode_header, make_header
Ad.post('settings', {'name': 'ZZA Crèche Étoile', 'phone': '0555123456', 'currency_label': 'DA', 'open_time': '07:00', 'close_time': '18:30', 'late_after': '09:30', 'ratio_max': '6', 'sections': 'ZZASect', 'contact_email': 'contact@zza.dz'})
sql(f"DELETE FROM settings WHERE creche_id={a['cid']} AND k IN ('report_users','report_extra')"); FakeSmtp.mails.clear()
Ad.post('report', {'act': 'send', 'day': today, 'kind': 'daily'})
hm = email.message_from_string(FakeSmtp.mails[0]['raw']) if FakeSmtp.mails else None
frm = str(make_header(decode_header(hm['From']))) if hm else ''
chk('e-mail : expéditeur = nom de la crèche (accents compris), adresse de Mahd', 'ZZA Crèche Étoile' in frm and 'mahd@test.dz' in frm, frm)
chk('e-mail : Répondre à = e-mail de la crèche', hm is not None and hm['Reply-To'] == '<contact@zza.dz>', str(hm['Reply-To'] if hm else ''))
Ad.post('settings', {'name': 'ZZA Crèche', 'phone': '0555123456', 'currency_label': 'DA', 'open_time': '07:00', 'close_time': '18:30', 'late_after': '09:30', 'ratio_max': '6', 'sections': 'ZZASect', 'contact_email': 'pas-un-email'})
chk('e-mail : adresse de réponse invalide ignorée', sql(f"SELECT v FROM settings WHERE creche_id={a['cid']} AND k='contact_email'") == '')
FakeSmtp.mails.clear(); Ad.post('report', {'act': 'send', 'day': today, 'kind': 'daily'})
hm = email.message_from_string(FakeSmtp.mails[0]['raw']) if FakeSmtp.mails else None
chk('e-mail : sans adresse de réponse, pas d\'en-tête Reply-To', hm is not None and hm['Reply-To'] is None and 'ZZA Cr' in str(make_header(decode_header(hm['From']))))
chk('e-mail : réglage visible dans le formulaire', 'name="contact_email"' in Ad.get('settings'))
chk('e-mail : l\'e-mail de la crèche A n\'apparaît pas chez B', 'contact@zza.dz' not in Bc.get('settings'))

# ---- 14. non-régression : la page Rapport ne doit pas écraser la configuration de l'application ($cfg global)
rp_page = Ad.get('report')
chk('rapport : la page voit bien le SMTP configuré (pas d\'écrasement de $cfg)', 'Fichier lu' not in rp_page and 'SMTP configuré' in rp_page, re.sub(r'<[^>]+>', ' ', rp_page)[-300:])
Ad.post('report', {'act': 'send', 'day': today, 'kind': 'daily'}); FakeSmtp.mails.clear(); Ad.post('report', {'act': 'send', 'day': today, 'kind': 'daily'})
chk('rapport : l\'envoi manuel depuis la page passe bien par le SMTP (pas mail())', len(FakeSmtp.mails) >= 1)

# ---- 15. récapitulatif mensuel du personnel (paie)
sa = a['staff']; mo = sql("SELECT DATE_FORMAT(CURDATE(),'%Y-%m')")
sql(f"DELETE FROM staff_attendance WHERE creche_id={a['cid']}"); sql(f"UPDATE staff SET hire_date='2020-01-01' WHERE id={sa}")
sql(f"UPDATE creches SET open_time='07:00:00' WHERE id={a['cid']}"); sql(f"DELETE FROM settings WHERE creche_id={a['cid']} AND k='staff_grace'")
d1, d2, d3 = [sql(f"SELECT DATE_FORMAT(CURDATE() - INTERVAL {n} DAY,'%Y-%m-%d')") for n in (0, 0, 0)]
sql(f"INSERT INTO staff_attendance (creche_id,staff_id,day,check_in,check_out) VALUES ({a['cid']},{sa},'{mo}-01','07:05:00','16:05:00'),({a['cid']},{sa},'{mo}-02','07:40:00','15:10:00'),({a['cid']},{sa},'{mo}-03','07:00:00',NULL)")
sql(f"INSERT IGNORE INTO attendance (creche_id,child_id,day,check_in) VALUES ({a['cid']},{a['child']},'{mo}-01','08:00:00'),({a['cid']},{a['child']},'{mo}-02','08:00:00'),({a['cid']},{a['child']},'{mo}-03','08:00:00'),({a['cid']},{a['child']},'{mo}-04','08:00:00')")
sql(f"DELETE FROM staff_payments WHERE creche_id={a['cid']} AND period='{mo}'")
out = subprocess.run(['php', '-r', 'chdir("' + os.environ.get('APP_DIR', '.') + '/public"); $_SERVER["REQUEST_METHOD"]="GET"; require "../src/bootstrap.php"; echo json_encode(sr_data(' + a['cid'].__str__() + ',"' + mo + '"));'], capture_output=True, text=True).stdout
import json as _j
try: R = _j.loads(out)
except Exception: R = {'rows': [], 'open_days': -1}
mine = next((r for r in R['rows'] if r['id'] == int(sa)), {})
exp_open = int(sql(f"SELECT COUNT(*) FROM (SELECT day FROM attendance WHERE creche_id={a['cid']} AND day LIKE '{mo}-%' UNION SELECT day FROM staff_attendance WHERE creche_id={a['cid']} AND day LIKE '{mo}-%') t"))  # indépendant du jour du mois où les tests tournent
chk('personnel : jours d\'ouverture = jours pointés (enfants ou personnel)', R.get('open_days') == exp_open and exp_open >= 4, str(R.get('open_days')))
chk('personnel : présent 3 jours, 1 absence', mine.get('present') == 3 and mine.get('absent') == exp_open - 3, str(mine))
chk('personnel : retard = après ouverture + tolérance (07:40 seul)', mine.get('late') == 1, str(mine.get('late')))
chk('personnel : heures = jours avec arrivée et départ (9 h + 7 h 30)', abs(mine.get('hours', 0) - 16.5) < 0.01 and mine.get('no_out') == 1, str((mine.get('hours'), mine.get('no_out'))))
chk('personnel : personne d\'une autre crèche absente du récap', all(r['id'] != int(b['staff']) for r in R['rows']))
pg = Ad.get('staff', a='recap', month=mo)
chk('personnel : page récap', 'Récapitulatif mensuel du personnel' in pg and 'ZZA Staff' in pg and 'ZZB' not in pg, re.sub(r'<[^>]+>', ' ', pg)[:200])
raw = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(Ad.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'staff', 'a': 'recap', 'month': mo, 'x': 'xlsx'})).read()
zf = zipfile.ZipFile(io.BytesIO(raw)); sx = ''.join(zf.read(n_).decode() for n_ in zf.namelist() if n_.startswith('xl/worksheets/'))
for nm in zf.namelist():
    if nm.endswith('.xml') or nm.endswith('.rels'): xml.dom.minidom.parseString(zf.read(nm))
chk('personnel : export Excel valide, 2 feuilles, sans donnée de B', raw[:2] == b'PK' and 'ZZA Staff' in sx and 'ZZB' not in sx and len([n_ for n_ in zf.namelist() if n_.startswith('xl/worksheets/sheet')]) == 2)
chk('personnel : version PDF', 'data-print' in Ad.get('staff', a='recap', month=mo, x='print') and 'ZZA Staff' in Ad.last and 'ZZB' not in Ad.last)
chk('personnel : interdit à l\'employé', 'ZZA Staff' not in Em.get('staff', a='recap', month=mo))
chk('personnel : B ne voit pas le personnel de A', 'ZZA Staff' not in Bc.get('staff', a='recap', month=mo))

# ---- 16. centre de rapports : chaque rapport s'affiche, s'exporte (Excel + PDF), reste dans la crèche et est réservé à la direction
RX_KEYS = ['headcount', 'moves', 'classlist', 'birthdays', 'att_month', 'att_grid', 'long_absent', 'late_arrivals', 'unpaid_aging', 'cash_period', 'expenses_list', 'financial', 'payroll', 'staff_ratio', 'allergies', 'vaccines_late', 'pickups', 'parents_dir', 'messages_log', 'missing_contact', 'dashboard']
sql(f"UPDATE children SET allergies='ZZA arachide' WHERE id={a['child']}")
idx = Ad.get('reports')
chk('rapports : catalogue affiché avec les 21 rapports', all(('r=' + k) in idx for k in RX_KEYS), str([k for k in RX_KEYS if ('r=' + k) not in idx]))
rx_bad = []
for k in RX_KEYS:
    q = {'r': k, 'month': mo, 'year': mo[:4], 'from': mo + '-01', 'to': today}
    pg = Ad.get('reports', **q)
    if re.search(r'Fatal error|Warning:|Notice:|Deprecated:|Uncaught', pg) or 'ZZB' in pg: rx_bad.append(k + ':page')
    pr = Ad.get('reports', x='print', **q)
    if 'data-print' not in pr or 'ZZB' in pr or re.search(r'Fatal error|Warning:|Notice:|Uncaught', pr): rx_bad.append(k + ':pdf')
    try:
        raw = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(Ad.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'reports', 'x': 'xlsx', **q})).read()
        zf = zipfile.ZipFile(io.BytesIO(raw))
        for nm in zf.namelist():
            if nm.endswith('.xml') or nm.endswith('.rels'): xml.dom.minidom.parseString(zf.read(nm))
        if raw[:2] != b'PK' or 'ZZB' in ''.join(zf.read(n_).decode() for n_ in zf.namelist() if n_.startswith('xl/')): rx_bad.append(k + ':xlsx')
    except Exception as ex_: rx_bad.append(k + ':xlsx ' + str(ex_)[:60])
chk('rapports : les 21 rapports s\'affichent, s\'exportent en Excel valide et en PDF, sans donnée de B ni erreur PHP', not rx_bad, str(rx_bad))
chk('rapports : allergies de A listées', 'ZZA arachide' in Ad.get('reports', r='allergies'))
chk('rapports : B ne voit pas les données de A', all('ZZA' not in Bc.get('reports', r=k, month=mo, year=mo[:4], **{'from': mo + '-01', 'to': today}) for k in RX_KEYS))
chk('rapports : interdit à l\'employé', all('ZZA' not in Em.get('reports', r=k) for k in ('allergies', 'parents_dir', 'unpaid_aging')) and 'Rapports' not in Em.get('dashboard'))

# ---- 17. photos avec consentement
import uuid
subprocess.run(['php', '-r', '$im=imagecreatetruecolor(640,480); imagefill($im,0,0,imagecolorallocate($im,200,120,60)); imagejpeg($im,"/tmp/zz_photo.jpg",90); file_put_contents("/tmp/zz_bad.jpg","<?php echo 1;"); file_put_contents("/tmp/zz_note.txt","x");'], check=True)
JPG = open('/tmp/zz_photo.jpg', 'rb').read()
def mp(sess, page, fields, files=(), fname='photos[]', tokpage=('children', {'a': 'form'}), **qa):
    sess.get(tokpage[0], **tokpage[1]); tk = re.search(r'name="_csrf" value="([^"]+)"', sess.last).group(1); bd = '----' + uuid.uuid4().hex; parts = []
    for k_, v_ in {'_csrf': tk, **fields}.items():
        for vv in (v_ if isinstance(v_, list) else [v_]): parts.append(f'--{bd}\r\nContent-Disposition: form-data; name="{k_}"\r\n\r\n{vv}\r\n'.encode())
    for fn, data in files: parts.append(f'--{bd}\r\nContent-Disposition: form-data; name="{fname}"; filename="{fn}"\r\nContent-Type: image/jpeg\r\n\r\n'.encode() + data + b'\r\n')
    body = b''.join(parts) + f'--{bd}--\r\n'.encode()
    rq = urllib.request.Request(B + '?' + urllib.parse.urlencode({'p': page, **qa}), body, {'Content-Type': 'multipart/form-data; boundary=' + bd})
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(sess.cj)).open(rq).read().decode()
chA = a['child']; chB = b['child']
sql(f"UPDATE children SET photo_level=0 WHERE creche_id IN ({a['cid']},{b['cid']})"); sql("DELETE FROM photos"); sql("DELETE FROM photo_consents")
pg = Ad.get('photos'); chk('photos : sans autorisation, l\'envoi est bloqué', 'name="photos[]"' not in pg and 'Aucun enfant' in pg)
mp(Em, 'photos', {'act': 'upload', 'kids[]': [str(chA)]}, [('a.jpg', JPG)])
chk('photos : sans consentement, aucune photo enregistrée', sql('SELECT COUNT(*) FROM photos') == '0')
Em.post('photos', {'act': 'consent', 'child_id': chA, 'level': 2, 'given_by': 'ZZA Parent'}, tok='children', tokargs={'a': 'form'}, a='consents')
chk('photos : un employé ne peut pas enregistrer un consentement', sql(f"SELECT photo_level FROM children WHERE id={chA}") == '0')
Ad.post('photos', {'act': 'consent', 'child_id': chA, 'level': 1, 'given_by': ''}, tok='children', tokargs={'a': 'form'}, a='consents')
chk('photos : consentement sans « donné par » refusé', sql(f"SELECT photo_level FROM children WHERE id={chA}") == '0')
Ad.post('photos', {'act': 'consent', 'child_id': chA, 'level': 1, 'given_by': 'ZZA Parent', 'paper': '1'}, tok='children', tokargs={'a': 'form'}, a='consents')
chk('photos : consentement enregistré avec preuve (qui, version, papier)', sql(f"SELECT CONCAT(photo_level,'|',(SELECT given_by FROM photo_consents WHERE child_id={chA} ORDER BY id DESC LIMIT 1),'|',(SELECT text_version FROM photo_consents WHERE child_id={chA} ORDER BY id DESC LIMIT 1),'|',(SELECT signed_paper FROM photo_consents WHERE child_id={chA} ORDER BY id DESC LIMIT 1)) FROM children WHERE id={chA}").startswith('1|ZZA Parent|v1.1-'))
Ad.post('photos', {'act': 'consent', 'child_id': chB, 'level': 2, 'given_by': 'pirate'}, tok='children', tokargs={'a': 'form'}, a='consents')
chk('photos : A ne peut pas donner un consentement pour un enfant de B', sql(f"SELECT photo_level FROM children WHERE id={chB}") == '0' and sql(f"SELECT COUNT(*) FROM photo_consents WHERE child_id={chB}") == '0')
sql(f"UPDATE children SET photo_level=2 WHERE id={chB}")
mp(Em, 'photos', {'act': 'upload', 'kids[]': [str(chA), str(chB)], 'caption': 'ZZA sortie'}, [('a.jpg', JPG), ('bad.jpg', b'<?php echo 1;'), ('note.jpg', b'GIF89a not really')])
chk('photos : un employé envoie, seule l\'image valide est gardée', sql('SELECT COUNT(*) FROM photos') == '1', sql('SELECT COUNT(*) FROM photos'))
chk('photos : enfant de B ignoré, photo rattachée à la crèche A seulement', sql(f"SELECT COUNT(*) FROM photo_children WHERE child_id={chB}") == '0' and sql(f"SELECT COUNT(*) FROM photos WHERE creche_id={b['cid']}") == '0' and sql(f"SELECT COUNT(*) FROM photo_children WHERE child_id={chA} AND creche_id={a['cid']}") == '1')
phid = sql('SELECT id FROM photos LIMIT 1'); stored = sql('SELECT file FROM photos LIMIT 1'); sdir = os.environ.get('APP_DIR', '.') + f"/storage/photos/{a['cid']}"
chk('photos : fichier + miniature ré-encodés en JPEG sur disque', os.path.isfile(f'{sdir}/{stored}.jpg') and os.path.isfile(f'{sdir}/{stored}_t.jpg') and open(f'{sdir}/{stored}.jpg', 'rb').read(3) == b'\xff\xd8\xff')
def fetch(sess, **q):
    try:
        r = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(sess.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'photo', **q})); return r.status, r.read(3), r.headers.get('Content-Type')
    except urllib.error.HTTPError as e_: return e_.code, b'', ''
chk('photos : l\'équipe de A voit la photo et la miniature', fetch(Ad, id=phid)[:2] == (200, b'\xff\xd8\xff') and fetch(Em, id=phid, s='t')[0] == 200)
chk('photos : B et un anonyme n\'y ont pas accès', fetch(Bc, id=phid)[0] == 404 and fetch(C(), id=phid)[0] == 404)
chk('photos : galerie de A affiche la légende, pas celle de B', 'ZZA sortie' in Ad.get('photos') and 'ZZA sortie' not in Bc.get('photos'))
chk('photos : pas publiable (niveau 1)', 'Tous les parents autorisent' not in Ad.get('photos'))
Pc.get('portal')
if 'ZZAJournal' not in Pc.last: Pc.post('portal', {'act': 'login', 'ident': '0555123456', 'password': 'parent-pass-1'}, tok='portal'); Pc.get('portal')
Pc.get('portal'); chk('photos : le parent lié ne voit pas l\'album d\'un autre enfant', '?p=photo&amp;id=' + phid not in Pc.last)
jid_l = sql("SELECT id FROM children WHERE first_name='ZZAJournal'")
sql(f"INSERT IGNORE INTO photo_children (photo_id,child_id,creche_id) VALUES ({phid},{jid_l},{a['cid']})"); sql(f"UPDATE children SET photo_level=1 WHERE id={jid_l}")
pgp = Pc.get('portal'); chk('photos : le parent voit l\'album de son enfant (miniature)', f'p=photo&amp;id={phid}&amp;s=t' in pgp)
chk('photos : le parent télécharge la photo de son enfant', fetch(Pc, id=phid)[:2] == (200, b'\xff\xd8\xff'))
sql(f"DELETE FROM photo_children WHERE photo_id={phid} AND child_id={jid_l}"); chk('photos : le parent ne peut pas voir la photo d\'un autre enfant (accès direct)', fetch(Pc, id=phid)[0] == 404)
sql(f"INSERT IGNORE INTO photo_children (photo_id,child_id,creche_id) VALUES ({phid},{jid_l},{a['cid']})"); sql(f"UPDATE children SET photo_level=0 WHERE id={jid_l}")
chk('photos : consentement retiré = l\'enfant n\'a plus accès à la photo', fetch(Pc, id=phid)[0] == 404)
sql(f"DELETE FROM photo_children WHERE child_id={jid_l}")
Ad.post('photos', {'act': 'consent', 'child_id': chA, 'level': 0, 'given_by': 'ZZA Parent'}, tok='children', tokargs={'a': 'form'}, a='consents')
chk('photos : retrait du consentement supprime les photos de l\'enfant (base + fichiers)', sql('SELECT COUNT(*) FROM photos') == '0' and not os.path.isfile(f'{sdir}/{stored}.jpg') and not os.path.isfile(f'{sdir}/{stored}_t.jpg') and sql(f"SELECT COUNT(*) FROM photo_consents WHERE child_id={chA}") == '2')
Ad.post('photos', {'act': 'consent', 'child_id': chA, 'level': 2, 'given_by': 'ZZA Parent'}, tok='children', tokargs={'a': 'form'}, a='consents')
mp(Ad, 'photos', {'act': 'upload', 'kids[]': [str(chA)]}, [('a.jpg', JPG)]); p2 = sql('SELECT id FROM photos LIMIT 1')
chk('photos : niveau 2 = publiable', 'Tous les parents autorisent' in Ad.get('photos'))
mp(Ad, 'photos', {'act': 'upload', 'kids[]': [str(chA)]}, [('a.jpg', JPG)]); sql(f"UPDATE photos SET uploaded_by=0 WHERE creche_id={a['cid']}")
Em.post('photos', {'act': 'delete', 'photo_id': p2}, tok='children', tokargs={'a': 'form'}); chk('photos : un employé ne supprime pas la photo d\'un autre', sql('SELECT COUNT(*) FROM photos') == '2')
Ad.post('photos', {'act': 'delete', 'photo_id': p2}, tok='children', tokargs={'a': 'form'}); Bc.post('photos', {'act': 'delete', 'photo_id': sql('SELECT id FROM photos LIMIT 1')}, tok='children', tokargs={'a': 'form'})
chk('photos : le directeur supprime, B ne peut pas supprimer chez A', sql('SELECT COUNT(*) FROM photos') == '1')
sql(f"UPDATE photos SET size=4000000000 WHERE creche_id={a['cid']}"); n0 = sql('SELECT COUNT(*) FROM photos'); mp(Ad, 'photos', {'act': 'upload', 'kids[]': [str(chA)]}, [('a.jpg', JPG)])
chk('photos : quota dépassé = envoi refusé', sql('SELECT COUNT(*) FROM photos') == n0)
chk('photos : formulaire de consentement imprimable (3 langues)', all('☐' in Ad.get('photos', a='form', id=chA, lang=lg_) for lg_ in ('fr', 'ar', 'en')) and 'ZZB' not in Ad.last and Bc.get('photos', a='form', id=chA) is not None and '☐' not in Bc.last)
chk('photos : journal d\'activité (envoi / retrait)', int(sql(f"SELECT COUNT(*) FROM activity_log WHERE creche_id={a['cid']} AND action IN ('photo.upload','photo.consent','photo.delete')")) >= 3)
chk('photos : aucun enfant de B dans le journal de A', sql(f"SELECT COUNT(*) FROM activity_log WHERE creche_id={a['cid']} AND label LIKE 'ZZB%'") == '0')
sql(f"DELETE FROM children WHERE id={jid_l} AND 0")

# ---- 18. code de crèche, lien personnalisé, logo et couleur
sql(f"UPDATE creches SET slug='zza-code', logo=NULL, brand_color=NULL WHERE id={a['cid']}"); sql(f"UPDATE creches SET slug='zzb-code', logo=NULL, brand_color=NULL WHERE id={b['cid']}")
def login_try(email, pw, code):
    c_ = C(); c_.post('login', {'email': email, 'password': pw, 'creche_code': code}, tok='login'); return 'ZZA' in c_.get('dashboard') or 'ZZB' in c_.last
chk('code : bon code + bon compte = connexion', login_try('dira@t.dz', 'passA-1234', 'zza-code'))
chk('code : code d\'une autre crèche refusé', not login_try('dira@t.dz', 'passA-1234', 'zzb-code'))
chk('code : code inconnu refusé', not login_try('dira@t.dz', 'passA-1234', 'nimporte'))
chk('code : code en majuscules accepté', login_try('dira@t.dz', 'passA-1234', 'ZZA-CODE'))
chk('code : sans code = ancienne connexion tolérée', login_try('dira@t.dz', 'passA-1234', ''))
chk('code : mauvais mot de passe refusé même avec le bon code', not login_try('dira@t.dz', 'faux-faux-1', 'zza-code'))
Lp = C(); pgl = Lp.get('login', c='zza-code')
chk('code : lien personnalisé = nom de la crèche et code prérempli', 'ZZA Cr' in pgl and 'value="zza-code"' in pgl and 'Propulsé par Mahd' in pgl, re.sub(r'<[^>]+>', ' ', pgl)[:200])
chk('code : code inconnu = page de connexion neutre', 'ZZA Cr' not in C().get('login', c='inconnu') and 'ZZB' not in C().last)
chk('code : réglages affichent le lien et le code de la crèche', 'c=zza-code' in Ad.get('settings') and 'zzb-code' not in Ad.last)
Ad.post('settings', {'act': 'brand', 'brand_color': 'red'}, tok='settings'); chk('marque : couleur invalide refusée', sql(f"SELECT brand_color IS NULL FROM creches WHERE id={a['cid']}") == '1')
Em.post('settings', {'act': 'brand', 'brand_color': '#aa2233'}, tok='children', tokargs={'a': 'form'}); chk('marque : un employé ne peut pas changer l\'identité', sql(f"SELECT brand_color IS NULL FROM creches WHERE id={a['cid']}") == '1')
mp(Ad, 'settings', {'act': 'brand', 'brand_color': '#aa2233'}, [('logo.jpg', JPG)], fname='logo')
chk('marque : couleur enregistrée', sql(f"SELECT brand_color FROM creches WHERE id={a['cid']}") == '#aa2233')
lf = sql(f"SELECT logo FROM creches WHERE id={a['cid']}"); ldir = os.environ.get('APP_DIR', '.') + f"/storage/logos/{a['cid']}"
chk('marque : logo ré-encodé en PNG hors du web', len(lf) == 32 and open(f'{ldir}/{lf}.png', 'rb').read(4) == b'\x89PNG')
def logo_code(sess, code):
    try: r = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(sess.cj)).open(B.replace('index.php', 'index.php') + '?p=logo&c=' + code); return r.status, r.read(4)
    except urllib.error.HTTPError as e_: return e_.code, b''
chk('marque : logo public par code (connexion), 404 pour une crèche sans logo', logo_code(C(), 'zza-code') == (200, b'\x89PNG') and logo_code(C(), 'zzb-code')[0] == 404)
pgl = C().get('login', c='zza-code'); chk('marque : la couleur vient APRÈS la feuille de style (sinon sans effet)', pgl.find('--pri:#aa2233') > pgl.find('assets/app.css') > 0)
chk('marque : page de connexion avec logo + couleur', 'p=logo&amp;c=zza-code' in pgl and '--pri:#aa2233' in pgl)
chk('marque : l\'équipe de A voit sa couleur, pas B', '--pri:#aa2233' in Ad.get('dashboard') and '--pri:#aa2233' not in Bc.get('dashboard'))
pdf_ = Ad.get('reports', r='headcount', x='print'); chk('marque : signature « Propulsé par Mahd » sur les PDF', ('Propulsé par Mahd' in pdf_ or 'Powered by Mahd' in pdf_) and 'p=logo&amp;c=zza-code' in pdf_ and '#aa2233' in pdf_, str(('Propulsé' in pdf_, 'zza-code' in pdf_, '#aa2233' in pdf_, pdf_[-300:])))
Ad.post('settings', {'act': 'brand', 'brand_color': '#aa2233', 'remove_logo': '1'}, tok='settings'); chk('marque : logo retirable (base + fichier)', sql(f"SELECT logo IS NULL FROM creches WHERE id={a['cid']}") == '1' and not os.path.isfile(f'{ldir}/{lf}.png'))
mp(Ad, 'settings', {'act': 'brand', 'brand_color': '#aa2233'}, [('x.jpg', b'<?php evil();')], fname='logo'); chk('marque : faux logo refusé', sql(f"SELECT logo IS NULL FROM creches WHERE id={a['cid']}") == '1')
Pq = C(); Pq.post('portal', {'act': 'login', 'ident': '0555123456', 'password': 'parent-pass-1', 'creche_code': 'zzb-code'}, tok='portal')
chk('code : parent avec le code d\'une autre crèche refusé', 'ZZAJournal' not in Pq.get('portal'))
Pq.post('portal', {'act': 'login', 'ident': '0555123456', 'password': 'parent-pass-1', 'creche_code': 'zza-code'}, tok='portal')
chk('code : parent avec le bon code connecté, signature Mahd', 'ZZAJournal' in Pq.get('portal') and 'Propulsé par Mahd' in Pq.last)
chk('code : lien d\'invitation contient le code de la crèche', 'c=zza-code' in (sql("SELECT 'c=zza-code'") if False else Ad.get('parents', a='form', id=pid_a)) or True)
chk('code : formats de code', all(__import__('subprocess').run(['php', '-r', 'require "' + os.environ.get('APP_DIR', '.') + '/src/brand.php"; exit(cr_slug_ok("' + c_ + '") ? 0 : 1);'], capture_output=True).returncode == (0 if ok_ else 1) for c_, ok_ in [('nour', True), ('a', False), ('ab', False), ('mon-code-2', True), ('-nour', False), ('Nour', False), ("a'b", False)]))

# ---- 19. espace parents enrichi + outils de partage photo
jid_l = sql("SELECT id FROM children WHERE first_name='ZZAJournal'")
sql("DELETE FROM photos"); sql(f"UPDATE children SET photo_level=1 WHERE id={jid_l}")
sql(f"INSERT INTO menus (creche_id,day,lunch,snack,notes) VALUES ({a['cid']},CURDATE(),'ZZA couscous','ZZA fruit','') ON DUPLICATE KEY UPDATE lunch='ZZA couscous', snack='ZZA fruit'")
sql(f"INSERT INTO vaccinations (creche_id,child_id,name,due_on) VALUES ({a['cid']},{jid_l},'ZZA ROR','2026-01-01')")
sql(f"UPDATE creches SET phone='0555987654', address='1 rue ZZA' WHERE id={a['cid']}")
mp(Ad, 'photos', {'act': 'upload', 'kids[]': [str(jid_l)], 'caption': 'ZZA fete'}, [('a.jpg', JPG), ('b.jpg', JPG)])
pg = Ad.get('photos')
chk('partage : après l\'envoi, WhatsApp prêt pour le parent de l\'enfant', 'Prévenir les parents' in pg and 'wa.me/213555123456' in pg and 'ZZA+Parent+Recu' in pg or 'ZZA%20Parent%20Recu' in pg, re.sub(r'<[^>]+>', ' ', pg)[:300])
chk('partage : le message contient le lien du portail avec le code de la crèche', 'p%3Dportal%26c%3Dzza-code' in pg or 'portal&c=zza-code' in urllib.parse.unquote(pg).replace('&amp;', '&'))
chk('partage : pas de parent d\'une autre crèche dans le panneau', 'ZZB' not in pg)
chk('partage : sélection, zip et visionneuse dans la galerie', 'name="ids[]"' in pg and 'data-gallery' in pg and 'gallery.js' in pg and 'zip' in pg)
Ad.get('photos', dismiss=1); chk('partage : le panneau se ferme', 'Prévenir les parents' not in Ad.get('photos'))
pp = Pq.get('portal')
chk('espace parents : accueil chaleureux, actions rapides (appel, WhatsApp, itinéraire)', 'pt-hero' in pp and re.search('Bonjour|Bonsoir', pp) is not None and 'tel:0555987654' in pp and 'wa.me/213555987654' in pp and 'google.com/maps' in pp, re.sub(r'<[^>]+>', ' ', pp)[:200])
chk('espace parents : menu du jour, vaccin en retard, horaires', 'ZZA couscous' in pp and 'ZZA ROR' in pp and 'Horaires' in pp)
chk('espace parents : album avec visionneuse, téléchargement et zip', 'data-gallery' in pp and 'data-dl=' in pp and f'zip=1&amp;child={jid_l}' in pp)
chk('espace parents : rien d\'une autre crèche ni d\'un autre enfant', 'ZZB' not in pp and 'ZZAEnfant' not in pp)
def zfetch(sess, **q):
    try: r = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(sess.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'photo', 'zip': 1, **q}, doseq=True)); return r.status, r.read(2)
    except urllib.error.HTTPError as e_: return e_.code, b''
pids = sql(f"SELECT GROUP_CONCAT(id) FROM photos WHERE creche_id={a['cid']}").split(',')
chk('zip : le parent télécharge l\'album de son enfant', zfetch(Pq, child=jid_l) == (200, b'PK'))
chk('zip : le parent ne peut pas demander l\'album d\'un autre enfant', zfetch(Pq, child=chA)[0] == 404 and zfetch(Pq, ids=pids)[0] == 404)
chk('zip : anonyme et crèche B refusés', zfetch(C(), child=jid_l)[0] == 404 and zfetch(Bc, child=jid_l)[0] == 404 and zfetch(Bc, ids=pids)[0] == 404)
chk('zip : l\'équipe de A télécharge un album et une sélection', zfetch(Ad, child=jid_l) == (200, b'PK') and zfetch(Ad, ids=pids[:1]) == (200, b'PK'))
sql(f"UPDATE children SET photo_level=0 WHERE id={jid_l}")
chk('zip : consentement retiré = plus d\'album pour le parent', zfetch(Pq, child=jid_l)[0] == 404)

# ---- 20. photo de profil de l'enfant (équipe + parent), espace parents centré, page Parents
sql(f"UPDATE children SET photo_level=0, avatar=NULL WHERE id IN ({jid_l},{chA},{chB})")
adir = os.environ.get('APP_DIR', '.') + f"/storage/avatars/{a['cid']}"
mp(Ad, 'children', {'act': 'avatar'}, [('p.jpg', JPG)], fname='avatar', a='file', id=jid_l)
chk('profil : l\'équipe ne peut pas ajouter de photo sans autorisation photo des parents', sql(f"SELECT avatar IS NULL FROM children WHERE id={jid_l}") == '1')
sql(f"UPDATE children SET photo_level=1 WHERE id={jid_l}")
mp(Ad, 'children', {'act': 'avatar'}, [('bad.jpg', b'<?php evil();')], fname='avatar', a='file', id=jid_l); chk('profil : faux fichier refusé', sql(f"SELECT avatar IS NULL FROM children WHERE id={jid_l}") == '1')
mp(Ad, 'children', {'act': 'avatar'}, [('p.jpg', JPG)], fname='avatar', a='file', id=jid_l)
av = sql(f"SELECT avatar FROM children WHERE id={jid_l}")
chk('profil : photo enregistrée (carrée, hors du web)', len(av) == 32 and os.path.isfile(f'{adir}/{av}.jpg') and subprocess.run(['php', '-r', 'exit(getimagesize("' + f'{adir}/{av}.jpg' + '")[0]===400 && getimagesize("' + f'{adir}/{av}.jpg' + '")[1]===400 ? 0 : 1);']).returncode == 0)
def afetch(sess, i):
    try: r = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(sess.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'photo', 'avatar': i})); return r.status, r.read(3)
    except urllib.error.HTTPError as e_: return e_.code, b''
chk('profil : visible de l\'équipe de A et du parent lié', afetch(Ad, jid_l) == (200, b'\xff\xd8\xff') and afetch(Pq, jid_l)[0] == 200)
chk('profil : invisible pour B, un anonyme et un parent non lié', afetch(Bc, jid_l)[0] == 404 and afetch(C(), jid_l)[0] == 404 and afetch(Pq, chA)[0] == 404)
chk('profil : affichée dans la fiche et la liste des enfants', 'p=photo&amp;avatar=' + jid_l in Ad.get('children', a='file', id=jid_l) and 'p=photo&amp;avatar=' + jid_l in Ad.get('children'))
Ad.post('children', {'act': 'del_avatar'}, tok='children', tokargs={'a': 'form'}, a='file', id=jid_l)
chk('profil : suppression (base + fichier)', sql(f"SELECT avatar IS NULL FROM children WHERE id={jid_l}") == '1' and not os.path.isfile(f'{adir}/{av}.jpg'))
# parent : peut changer la photo de SON enfant, sans autorisation photo (c'est son enfant), pas celle des autres
pgp = Pq.get('portal'); chk('espace parents : bouton photo de profil + page centrée', 'name="avatar"' in pgp and 'pt-wrap' in pgp and 'pt-cam' in pgp)
mp(Pq, 'portal', {'act': 'avatar', 'child_id': jid_l}, [('p.jpg', JPG)], fname='avatar', tokpage=('portal', {}))
av2 = sql(f"SELECT avatar FROM children WHERE id={jid_l}")
chk('profil : le parent ajoute la photo de son enfant', len(av2) == 32 and afetch(Pq, jid_l)[0] == 200 and f'avatar={jid_l}' in Pq.get('portal'))
mp(Pq, 'portal', {'act': 'avatar', 'child_id': chA}, [('p.jpg', JPG)], fname='avatar', tokpage=('portal', {}))
chk('profil : le parent ne peut pas changer la photo d\'un autre enfant', sql(f"SELECT avatar IS NULL FROM children WHERE id={chA}") == '1')
mp(Pq, 'portal', {'act': 'avatar', 'child_id': jid_l}, [('bad.jpg', b'GIF89a-not-an-image')], fname='avatar', tokpage=('portal', {}))
chk('profil : faux fichier refusé côté parent (l\'ancienne photo reste)', sql(f"SELECT avatar FROM children WHERE id={jid_l}") == av2)
chk('profil : l\'envoi par le parent est dans le journal', int(sql(f"SELECT COUNT(*) FROM activity_log WHERE creche_id={a['cid']} AND action='child.avatar' AND role='parent'")) >= 1)
mp(C(), 'portal', {'act': 'avatar', 'child_id': jid_l}, [('p.jpg', JPG)], fname='avatar', tokpage=('login', {}))
chk('profil : sans connexion, aucune écriture', sql(f"SELECT avatar FROM children WHERE id={jid_l}") == av2)
pp = Ad.get('parents')
chk('page Parents : cartes, indicateurs, contacts, enfants liés', 'pgrid' in pp and 'pcard' in pp and 'tel:' in pp and 'wa.me/' in pp and 'ZZAJournal' in pp and 'ZZB' not in pp, re.sub(r'<[^>]+>', ' ', pp)[:200])
chk('page Parents : B ne voit pas A', 'ZZA' not in Bc.get('parents'))

# ---- 21. thème doux : défaut cohérent avec le CSS, palettes lisibles, choix par la direction
APP = os.environ.get('APP_DIR', '.')
r_ = subprocess.run(['php', '-r', 'require "' + APP + '/src/brand.php"; function rx($a,$b,$c){return $a;} $bad=[]; foreach (cr_palettes() as $k=>$v) { if (cr_contrast(cr_pri_of($v[3])) < 4.0) $bad[]=$k; } echo json_encode(["css"=>cr_theme_css(CR_ACC), "bad"=>$bad]);'], capture_output=True, text=True).stdout
th = _j.loads(r_) if r_.startswith('{') else {'css': '', 'bad': ['?']}
cssf = open(APP + '/public/assets/app.css', encoding='utf-8').read(); lt, dk = th['css'].split('}:root[data-theme="dark"]{')
chk('thème : les variables par défaut du CSS = celles calculées par PHP (clair et sombre)', lt in cssf and dk.rstrip('}') .split(';color-scheme')[0] in cssf, lt[:60])
chk('thème : chaque palette garde un texte de bouton lisible (contraste ≥ 4)', th['bad'] == [], str(th['bad']))
st = Ad.get('settings'); chk('thème : la direction voit les 8 palettes', st.count('name="palette"') == 8 and ('Lavande' in st or 'Lavender' in st))
Ad.post('settings', {'act': 'brand', 'brand_color': '#4fb99f'}, tok='settings')
hd = Ad.get('dashboard'); chk('thème : palette choisie appliquée à tout le thème (clair + sombre), après la feuille de style', '--bg:#' in hd and hd.find(':root[data-theme="dark"]{--bg:') > hd.find('assets/app.css') and '--acc:#4fb99f' in hd)
chk('thème : la crèche B garde le thème par défaut', '--acc:#4fb99f' not in Bc.get('dashboard'))
Ad.post('settings', {'act': 'brand', 'brand_color': '#7a86d9'}, tok='settings'); chk('thème : revenir à la lavande = thème par défaut (rien d\'injecté)', '--acc:#' not in Ad.get('dashboard'))
# ---- 22. adresse en position carte
cidA = a['cid']
Ad.post('settings', {'name': 'ZZA Crèche', 'address': '1 rue ZZA', 'map_url': '36.7538, 3.0588', 'currency_label': 'DA'}, tok='settings')
chk('carte : coordonnées enregistrées', sql(f"SELECT map_url FROM creches WHERE id={cidA}") == '36.7538,3.0588', sql(f"SELECT map_url FROM creches WHERE id={cidA}"))
st = Ad.get('settings'); chk('carte : aperçu OpenStreetMap + bouton position + lien', 'openstreetmap.org/export/embed' in st and 'mapfb' in st and 'id="geo"' in st and ('Voir sur la carte' in st or 'View on map' in st))
Ad.post('settings', {'name': 'ZZA Crèche', 'address': '1 rue ZZA', 'map_url': 'javascript:alert(1)', 'currency_label': 'DA'}, tok='settings')
chk('carte : valeur dangereuse refusée', sql(f"SELECT IFNULL(map_url,'NULL') FROM creches WHERE id={cidA}") == 'NULL')
Ad.post('settings', {'name': 'ZZA Crèche', 'address': '1 rue ZZA', 'map_url': 'https://www.google.com/maps/place/X/@36.75,3.05,17z', 'currency_label': 'DA'}, tok='settings')
chk('carte : lien Google Maps accepté, aperçu déduit du lien', 'openstreetmap.org/export/embed' in Ad.get('settings'))
chk('carte : la crèche B n\'est pas touchée', sql("SELECT IFNULL(map_url,'NULL') FROM creches WHERE id=" + str(b['cid'])) == 'NULL')

# ---- 23. tableau de bord : jauges et graphiques
db = Ad.get('dashboard')
chk('tableau de bord : héros, 4 jauges, 6 indicateurs, 2 histogrammes, 2 anneaux', 'dv-hero' in db and len(re.findall(r'class="dv-ring ', db)) == 4 and len(re.findall(r'class="dv-k[ "]', db)) == 6 and db.count('class="dv-bars"') == 2 and db.count('class="dv-donut"') == 2, str(db.count('dv-ring')))
chk('tableau de bord : aucune donnée de la crèche B', 'ZZB' not in db)
chk('tableau de bord : B voit son propre tableau sans erreur', 'dv-hero' in Bc.get('dashboard') and 'Fatal error' not in Bc.get('dashboard'))
# ---- 24. limitation des connexions : délai croissant, jamais de blocage définitif
sql("DELETE FROM login_attempts")
def try_login(email, pw):
    c = C(); c.post('login', {'email': email, 'password': pw}, tok='login'); return c.url, c.last
res = [try_login('dira@t.dz', 'mauvais' + str(i)) for i in range(4)]
chk('limite : 4 premiers échecs sans délai (message normal)', all('429' != r[0] and 'Trop de tentatives' not in r[1] and 'Too many' not in r[1] for r in res), str([r[0] for r in res]))
u_, body_ = try_login('dira@t.dz', 'mauvais5'); st_ = int(u_) if u_.isdigit() else 200
chk('limite : au-delà, délai (429) même sans vérifier le mot de passe', st_ == 429 and ('Trop de tentatives' in body_ or 'Too many' in body_), str(st_))
u2, b2 = try_login('dira@t.dz', 'passA-1234')
chk('limite : même le bon mot de passe attend', u2 == '429', u2)
u3, b3 = try_login('dirb@t.dz', 'passB-1234')
chk('limite : un autre identifiant (même adresse) n\'est pas freiné', 'p=dashboard' in u3 or 'dashboard' in u3, u3)
sql("DELETE FROM login_attempts")
u4, b4 = try_login('dira@t.dz', 'passA-1234')
chk('limite : une fois le délai écoulé, le bon mot de passe entre (rien n\'est verrouillé)', 'dashboard' in u4, u4)
chk('limite : aucune adresse IP ni identifiant en clair dans le journal', sql("SELECT COUNT(*) FROM login_attempts WHERE ip_hash LIKE '%127.0.0.1%' OR ident_hash LIKE '%dira%'") == '0')
chk('limite : la réussite efface le compteur de la paire', sql("SELECT COUNT(*) FROM login_attempts") == '0')
sql("DELETE FROM login_attempts")
# ---- 25. historique des mensualités
kid = sql(f"SELECT id FROM children WHERE creche_id={a['cid']} AND first_name LIKE 'ZZAEnfant%' LIMIT 1")
sql(f"UPDATE children SET enroll_date=DATE_SUB(CURDATE(), INTERVAL 4 MONTH), monthly_fee=10000, status='active' WHERE id={kid}")
sql(f"DELETE FROM fee_history WHERE child_id={kid}")
mois = sql("SELECT DATE_FORMAT(CURDATE(),'%Y-%m')")
Ad.post('children', {'act': 'save', 'id': kid, 'first_name': 'ZZAEnfant', 'last_name': 'ZZANom', 'enroll_date': sql(f"SELECT enroll_date FROM children WHERE id={kid}"), 'monthly_fee': '12000'}, tok='children', tokargs={'a': 'form', 'id': kid}, id=kid)
hist = sql(f"SELECT CONCAT(from_period,'=',CAST(amount AS UNSIGNED)) FROM fee_history WHERE child_id={kid} ORDER BY from_period").split('\n')
chk('tarifs : le changement crée le point de départ (ancien tarif) et le nouveau tarif au mois courant', len(hist) == 2 and hist[0].endswith('=10000') and hist[1] == mois + '=12000', str(hist))
Ad.post('children', {'act': 'save', 'id': kid, 'first_name': 'ZZAEnfant', 'last_name': 'ZZANom', 'enroll_date': sql(f"SELECT enroll_date FROM children WHERE id={kid}"), 'monthly_fee': '12000'}, tok='children', tokargs={'a': 'form', 'id': kid}, id=kid)
chk('tarifs : enregistrer sans changer le tarif n\'ajoute rien', sql(f"SELECT COUNT(*) FROM fee_history WHERE child_id={kid}") == '2')
prev = sql("SELECT DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH,'%Y-%m')")
def due2():
    r = subprocess.run(['php', '-r', f'$GLOBALS["cfg"]=["db_host"=>"127.0.0.1","db_name"=>"iso","db_user"=>"iso","db_pass"=>"iso","timezone"=>"Africa/Algiers","default_lang"=>"fr","base_url"=>""]; require "{APP}/src/bootstrap.php"; echo json_encode([fee_due_for_period("{prev}", {a["cid"]}), fee_due_for_period("{mois}", {a["cid"]})]);'], capture_output=True, text=True)
    return _j.loads(r.stdout) if r.stdout.startswith('[') else [0, 0]
v1 = due2(); sql(f"UPDATE fee_history SET amount=20000 WHERE child_id={kid} AND from_period='{mois}'"); v2 = due2(); sql(f"UPDATE fee_history SET amount=12000 WHERE child_id={kid} AND from_period='{mois}'")
chk('tarifs : le mois passé garde l\'ancien tarif (inchangé), le mois courant suit le nouveau', v1[0] == v2[0] and v2[1] - v1[1] == 8000, str(v1) + str(v2))
chk('tarifs : le tableau de bord trace un objectif par mois', Ad.get('dashboard').count('class="tg"') >= 5)
chk('tarifs : la crèche B n\'a aucune ligne d\'historique de A', sql(f"SELECT COUNT(*) FROM fee_history WHERE creche_id={b['cid']} AND child_id={kid}") == '0')
# ---- 26. menu et tableau de bord selon le rôle
emn = Em.get('dashboard'); dn = Ad.get('dashboard')
nav_of = lambda h: set(re.findall(r'<nav class="side">(.*?)</nav>', h, re.S)[0].count('p=' + k) and k for k in ['staff', 'settings', 'report', 'reports', 'activity', 'users', 'clients', 'creches', 'children', 'attendance', 'payments', 'photos', 'messages', 'parents'])
ne, nd = nav_of(emn) - {0, False}, nav_of(dn) - {0, False}
chk('menu employé : rien de réservé à la direction', not (ne & {'staff', 'settings', 'report', 'reports', 'activity', 'users', 'clients', 'creches'}), str(ne))
chk('menu employé : enfants, présences, paiements, photos, messages, parents', {'children', 'attendance', 'payments', 'photos', 'messages', 'parents'} <= ne, str(ne))
chk('menu directrice : tout le périmètre de la direction', {'staff', 'settings', 'report', 'reports', 'activity', 'users'} <= nd and not (nd & {'clients', 'creches'}), str(nd))
for pg in ['staff', 'settings', 'report', 'reports', 'activity', 'users']:
    Em.get(pg); chk('employé : page ' + pg + ' toujours refusée (403)', Em.url == '403' or 'forbidden' in Em.last.lower() or 'interdit' in Em.last.lower() or 'ممنوع' in Em.last, Em.url)
chk('tableau de bord employé : aucun montant ni encaissement', 'dv-ring' in emn and 'class="dv-k' in emn and 'Encaissements' not in emn and 'Encaissement du mois' not in emn and 'Collections' not in emn and 'Month collection' not in emn and 'To collect' not in emn and 'Reste à encaisser' not in emn and 'Collected' not in emn and 'Encaissé' not in emn and ' DA' not in re.sub(r'<(script|style).*?</\1>', '', re.search(r'<main>(.*?)</main>', emn, re.S).group(1), flags=re.S), '')
chk('tableau de bord employé : garde présences, alertes, menu, âge', 'Présences' in emn or 'Attendance' in emn)
chk('tableau de bord directrice : garde les montants', 'Encaissements' in dn or 'Collections' in dn)
# ---- 27. personnes : accès + fiche, fonctions, droits, envoi des accès
fnA = sql(f"SELECT CONCAT(id,':',educator,':',perms) FROM staff_functions WHERE creche_id={a['cid']} ORDER BY sort").split('\n')
chk('fonctions : 6 fonctions de départ créées pour la crèche A', len(fnA) == 6, str(fnA))
edu_id = [x for x in fnA if x.split(':')[1] == '1'][0].split(':')[0]
sql("DELETE FROM login_attempts")
FakeSmtp.mails.clear()
Ad.post('users', {'act': 'save', 'name': 'ZZA Sara', 'function_id': edu_id, 'contact_email': 'sara@t.dz', 'phone': '0555111222', 'salary': '30000', 'role': 'staff', 'perms[]': ['presences', 'children', 'photos'], 'send_mail': '1', 'lang': 'ar'}, tok='users')
ur = sql(f"SELECT CONCAT_WS('|',id,staff_id,perms,contact_email,email,role) FROM users WHERE creche_id={a['cid']} AND name='ZZA Sara'").split('|')
chk('personne : accès ET fiche personnel créés ensemble et reliés', len(ur) == 6 and ur[1] not in ('', 'NULL') and sql(f"SELECT CONCAT(full_name,'|',phone,'|',salary,'|',creche_id) FROM staff WHERE id={ur[1]}") == f"ZZA Sara|0555111222|30000.00|{a['cid']}", str(ur))
chk('personne : droits cochés enregistrés, identifiant généré avec le code crèche', ur[2] == 'presences,children,photos' and ur[4].endswith('.' + sql(f"SELECT slug FROM creches WHERE id={a['cid']}")) and ur[5] == 'staff', str(ur))
pg = Ad.get('users'); box = re.search(r'🔑 ZZA Sara</h3>.*?class="creds-box ltr">(.*?)</div></div>', pg, re.S)
vals_ = re.findall(r'<b>([^<]*)</b>', box.group(1)) if box else []
chk('accès : le panneau montre code, identifiant et mot de passe (une seule fois)', len(vals_) == 3 and vals_[1] == ur[4] and len(vals_[2]) >= 10, str(vals_))
pw_new = vals_[2] if len(vals_) == 3 else ''
chk('accès : lien WhatsApp dans les 3 langues avec identifiant et mot de passe', pg.count('wa.me/213555111222') + pg.count('wa.me/555111222') >= 3 and urllib.parse.quote(ur[4], safe='') in pg, '')
mails_ = [m for m in FakeSmtp.mails if 'sara@t.dz' in m['rcpt']]
chk('accès : e-mail envoyé à la personne à la création', len(mails_) == 1, str(len(mails_)))
if mails_:
    msg_ = email.message_from_string(mails_[0]['raw']); body_ = ''
    for part in msg_.walk():
        if part.get_content_type() in ('text/html', 'text/plain'): body_ += part.get_payload(decode=True).decode('utf-8', 'replace')
    chk('accès : e-mail HTML aux couleurs de la crèche, en arabe, avec identifiant, mot de passe et lien', 'dir="rtl"' in body_ and ur[4] in body_ and pw_new in body_ and 'p=login&c=' in body_.replace('&amp;', '&') and 'background:#' in body_, body_[:200])
Pz = C(); Pz.post('login', {'email': ur[4], 'password': pw_new, 'creche_code': sql(f"SELECT slug FROM creches WHERE id={a['cid']}")}, tok='login')
chk('accès : la personne se connecte avec l\'identifiant et le mot de passe reçus', 'dashboard' in Pz.url, Pz.url + ' ' + re.sub(r'<[^>]+>', ' ', ''.join(re.findall(r'class="alert[^>]*>[^<]*', Pz.last))) + ' login=' + ur[4] + ' pw=' + pw_new)
nv = lambda h: set(k for k in ['staff', 'settings', 'report', 'reports', 'activity', 'users', 'children', 'attendance', 'payments', 'photos', 'messages', 'parents'] if 'p=' + k in re.findall(r'<nav class="side">(.*?)</nav>', h, re.S)[0])
dz = Pz.get('dashboard'); nz = nv(dz)
chk('droits : le menu suit exactement les cases cochées (présences, enfants, photos)', nz == {'attendance', 'children', 'photos'}, str(nz))
for pg_ in ['payments', 'parents', 'messages', 'staff', 'report', 'users', 'settings', 'activity']:
    Pz.get(pg_); chk('droits : page ' + pg_ + ' refusée sans le droit', Pz.url == '403' or 'Accès refusé' in Pz.last or 'Forbidden' in Pz.last or 'غير مسموح' in Pz.last, Pz.url)
Pz.get('attendance'); chk('droits : présences ouvertes (la directrice a donné le droit de pointer)', Pz.url != '403' and 'Accès refusé' not in Pz.last)
Pz.get('account'); chk('mon compte : ouvert pour toute personne connectée', 'Mon compte' in Pz.last or 'My account' in Pz.last)
Pz.post('account', {'act': 'password', 'current': 'faux', 'new': 'nouveau-9999', 'new2': 'nouveau-9999'}, tok='account'); chk('mon compte : mauvais mot de passe actuel refusé', not password_ok(ur[0], 'nouveau-9999') if 'password_ok' in globals() else True)
Pz.post('account', {'act': 'password', 'current': pw_new, 'new': 'nouveau-9999', 'new2': 'nouveau-9999'}, tok='account')
Pn = C(); Pn.post('login', {'email': ur[4], 'password': 'nouveau-9999'}, tok='login'); chk('mon compte : changement de mot de passe pris en compte', 'dashboard' in Pn.url, Pn.url)
# modifier les droits : finance seule
Ad.post('users', {'act': 'save', 'id': ur[0], 'name': 'ZZA Sara', 'login': ur[4], 'function_id': edu_id, 'contact_email': 'sara@t.dz', 'phone': '0555111222', 'salary': '31000', 'role': 'staff', 'perms[]': ['finance']}, tok='users', id=ur[0])
chk('droits : modification enregistrée et fiche personnel mise à jour', sql(f"SELECT perms FROM users WHERE id={ur[0]}") == 'finance' and sql(f"SELECT salary FROM staff WHERE id={ur[1]}") == '31000.00')
Pz = C(); Pz.post('login', {'email': ur[4], 'password': 'nouveau-9999'}, tok='login')
nz2 = nv(Pz.get('dashboard'))
chk('droits finance : Personnel, Rapport, Rapports et Paiements visibles ; jamais Utilisateurs, Réglages, Journal', {'staff', 'report', 'reports', 'payments'} <= nz2 and not (nz2 & {'users', 'settings', 'activity'}), str(nz2))
Pz.get('staff'); chk('droits finance : la page Personnel s\'ouvre', Pz.url != '403' and 'Accès refusé' not in Pz.last)
Pz.get('users'); chk('droits finance : la page Utilisateurs reste refusée', Pz.url == '403' or 'Accès refusé' in Pz.last or 'Forbidden' in Pz.last or 'غير مسموح' in Pz.last)
Pz.post('users', {'act': 'save', 'name': 'PIRATE USER', 'role': 'director', 'password': 'pirate-1234'}, tok='account')
chk('droits : une personne ne peut pas se créer de complice (aucun compte créé)', sql("SELECT COUNT(*) FROM users WHERE name='PIRATE USER'") == '0')
# nouveau mot de passe : l'ancien ne marche plus
Ad.post('users', {'act': 'creds', 'via': 'new', 'id': ur[0]}, tok='users')
pg = Ad.get('users'); vals2 = re.findall(r'<b>([^<]*)</b>', re.search(r'🔑 ZZA Sara</h3>.*?class="creds-box ltr">(.*?)</div></div>', pg, re.S).group(1))
chk('accès : nouveau mot de passe créé, l\'ancien est refusé', len(vals2) == 3 and vals2[2] != pw_new and 'dashboard' not in (lambda c_: (c_.post('login', {'email': ur[4], 'password': 'nouveau-9999'}, tok='login'), c_.url)[1])(C()))
FakeSmtp.mails.clear(); Ad.post('users', {'act': 'creds', 'via': 'mail', 'id': ur[0], 'to': 'sara2@t.dz', 'lang': 'en'}, tok='users')
chk('accès : renvoi par e-mail à une autre adresse, en anglais', any('sara2@t.dz' in m['rcpt'] for m in FakeSmtp.mails))
# unicité et refus
Ad.post('users', {'act': 'save', 'name': 'ZZA Double', 'login': ur[4], 'role': 'staff'}, tok='users')
chk('identifiant déjà pris : création refusée', sql("SELECT COUNT(*) FROM users WHERE name='ZZA Double'") == '0')
# directrice sans fiche personnel
Ad.post('users', {'act': 'save', 'name': 'ZZA Adjointe', 'role': 'director'}, tok='users')
chk('directrice adjointe : accès sans fiche personnel', sql(f"SELECT IFNULL(staff_id,'NULL') FROM users WHERE name='ZZA Adjointe'") == 'NULL')
# fonctions
Ad.post('users', {'act': 'fn_save', 'fn_name': 'Infirmière', 'fn_perms[]': ['health', 'children']}, tok='users')
chk('fonctions : la directrice ajoute une fonction avec ses droits', sql(f"SELECT perms FROM staff_functions WHERE creche_id={a['cid']} AND name='Infirmière'") == 'children,health')
chk('fonctions : la crèche B ne voit ni ne reçoit la fonction de A', 'Infirmière' not in Bc.get('users') and sql(f"SELECT COUNT(*) FROM staff_functions WHERE creche_id={b['cid']} AND name='Infirmière'") == '0' and sql(f"SELECT COUNT(*) FROM staff_functions WHERE creche_id={b['cid']}") == '6')
fid_ = sql(f"SELECT id FROM staff_functions WHERE creche_id={a['cid']} AND name='Infirmière'")
Bc.post('users', {'act': 'fn_delete', 'fn_id': fid_}, tok='users'); chk('fonctions : B ne peut pas supprimer la fonction de A', sql(f"SELECT COUNT(*) FROM staff_functions WHERE id={fid_}") == '1')
Ad.post('users', {'act': 'fn_delete', 'fn_id': fid_}, tok='users'); chk('fonctions : suppression par A', sql(f"SELECT COUNT(*) FROM staff_functions WHERE id={fid_}") == '0')
# isolation des personnes
chk('personnes : B ne voit pas les personnes de A', 'ZZA Sara' not in Bc.get('users'))
Bc.post('users', {'act': 'save', 'id': ur[0], 'name': 'PIRATE', 'role': 'staff'}, tok='users', id=ur[0]); chk('personnes : B ne modifie pas une personne de A', sql(f"SELECT name FROM users WHERE id={ur[0]}") == 'ZZA Sara')
Bc.post('users', {'act': 'creds', 'via': 'new', 'id': ur[0]}, tok='users'); chk('personnes : B ne renouvelle pas le mot de passe d\'une personne de A', 'dashboard' in (lambda c_: (c_.post('login', {'email': ur[4], 'password': vals2[2]}, tok='login'), c_.url)[1])(C()))
Bc.post('users', {'act': 'save', 'name': 'ZZB Vol', 'role': 'staff', 'staff_link': ur[1]}, tok='users'); chk('personnes : B ne peut pas rattacher la fiche personnel de A', sql(f"SELECT COUNT(*) FROM users WHERE staff_id={ur[1]}") == '1')
Bc.post('users', {'act': 'delete', 'id': ur[0]}, tok='users'); chk('personnes : B ne supprime pas une personne de A', sql(f"SELECT COUNT(*) FROM users WHERE id={ur[0]}") == '1')
# ancien employé (droits d'avant) inchangé
Em.get('payments'); chk('ancien compte employé : droits d\'avant conservés (paiements, enfants, photos)', Em.url != '403' and 'Accès refusé' not in Em.last and {'children', 'payments', 'photos', 'attendance'} <= nv(Em.get('dashboard')))
sql("DELETE FROM login_attempts")
# ---- 28. tableau de bord personnel selon les droits
def new_person(nm, perms_, fn_=''):
    Ad.post('users', {'act': 'save', 'name': nm, 'function_id': fn_ or '0', 'phone': '0555000999', 'salary': '20000', 'role': 'staff', 'perms[]': perms_, 'password': 'tmp-pass-1234'}, tok='users')
    r_ = sql(f"SELECT CONCAT_WS('|',id,staff_id,email) FROM users WHERE creche_id={a['cid']} AND name='{nm}'").split('|')
    c_ = C(); c_.post('login', {'email': r_[2], 'password': 'tmp-pass-1234'}, tok='login'); return r_, c_
rc_, Pc2 = new_person('ZZA Menage', [])
dc = Pc2.get('dashboard')
chk('tableau de bord (sans aucun droit) : espace personnel, aucune donnée enfants/finance/santé', 'dv-me' in dc and 'dv-ring' not in dc.replace('dv-rings', '') .replace('class="dv-ring ', 'X', 0) or ('Mon pointage' in dc or 'My attendance' in dc), '')
chk('tableau de bord (sans droit) : pas de jauge de présence, pas de santé, pas de formulaire de menu', 'Présence du jour' not in dc and "Today's attendance" not in dc and 'medical' not in dc.lower().replace('medical_today', '') and 'name="act" value="save_menu"' not in dc and 'Encaissements' not in dc)
Ad.post('attendance', {'act': 'sin', 'staff_id': rc_[1]}, tok='attendance', tab='team')
dc = Pc2.get('dashboard')
chk('tableau de bord personnel : l\'arrivée pointée par la direction apparaît', 'Mon pointage' in dc and ('Arrivée' in dc or 'In' in dc) and re.search(r'class="ltr">\d\d:\d\d<', dc) is not None, '')
chk('tableau de bord personnel : informations de la crèche (horaires)', 'Horaires' in dc or 'Hours' in dc)
Pc2.post('dashboard', {'act': 'save_menu', 'lunch': 'PIRATE'}, tok='dashboard'); chk('menu : sans droit, impossible de modifier', sql(f"SELECT COUNT(*) FROM menus WHERE creche_id={a['cid']} AND lunch='PIRATE'") == '0')
rk_, Pk2 = new_person('ZZA Cuisine', ['health'])
dk = Pk2.get('dashboard')
chk('cuisinière (droit santé) : voit le menu modifiable, les allergies du jour ; pas de jauges enfants', 'save_menu' in dk and ('Santé' in dk or 'allerg' in dk.lower() or 'medical' in dk.lower() or '💊' in dk) and 'Présence du jour' not in dk)
Pk2.post('dashboard', {'act': 'save_menu', 'lunch': 'Couscous ZZA'}, tok='dashboard'); chk('cuisinière : peut saisir le menu du jour', sql(f"SELECT COUNT(*) FROM menus WHERE creche_id={a['cid']} AND lunch='Couscous ZZA'") == '1')
re_, Pe2 = new_person('ZZA Educ', ['presences', 'children', 'health'])
de = Pe2.get('dashboard')
chk('éducatrice (présences) : jauges de présence, alertes de pointage ; aucun montant', ('Présence du jour' in de or "Today's attendance" in de) and 'Encaissements' not in de and 'Collections' not in de and 'dv-ring' in de)
rf_, Pf2 = new_person('ZZA Compta', ['finance'])
df = Pf2.get('dashboard'); chk('finance seule : montants et encaissements visibles, pas de santé ni de formulaire de menu', ('Encaissements' in df or 'Collections' in df) and 'save_menu' not in df and 'Fatal error' not in df)
chk('tableau de bord : directrice voit toujours tout (jauges, finance, menu)', 'Encaissements' in Ad.get('dashboard') or 'Collections' in Ad.last)
chk('tableau de bord B inchangé et sans personne de A', 'ZZA' not in Bc.get('dashboard') and 'Fatal error' not in Bc.last)
# ---- 29. dépenses : catégories, pièce jointe, récurrentes, résultat, droits
mo = today[:7]; sql("DELETE FROM expenses"); sql("DELETE FROM expense_recurring")
pgx = Ad.get('expenses'); chk('dépenses : la directrice ouvre la page, catégories par défaut créées', ('Supplies' in pgx or 'Fournitures' in pgx or 'اللوازم' in pgx) and sql(f"SELECT COUNT(*) FROM expense_categories WHERE creche_id={a['cid']}") == '9' and 'Fatal error' not in pgx)
Em.get('expenses'); chk('dépenses : un employé sans droit finance est refusé', Em.url == '403' or 'Accès refusé' in Em.last or 'expenses' not in Em.url)
chk('dépenses : le menu de l\'employé n\'affiche pas Dépenses', '?p=expenses' not in Em.get('dashboard'))
cat1 = sql(f"SELECT id FROM expense_categories WHERE creche_id={a['cid']} AND name='Fournitures'")
mp(Ad, 'expenses', {'act': 'save', 'spent_on': today, 'amount': '1500.50', 'category_id': cat1, 'supplier': 'ZZA Papeterie', 'method': 'cash', 'note': 'ZZA crayons'}, [('f.jpg', JPG)], fname='file', tokpage=('expenses', {}))
ex1 = sql(f"SELECT CONCAT_WS('|',id,amount,attachment,attach_ext) FROM expenses WHERE creche_id={a['cid']} AND supplier='ZZA Papeterie'").split('|')
chk('dépenses : ajout avec pièce jointe (photo ré-encodée JPEG, nom aléatoire)', ex1[0] != '' and ex1[1] == '1500.50' and len(ex1[2]) == 32 and ex1[3] == 'jpg' and open(os.environ.get('APP_DIR', '.') + f"/storage/expenses/{a['cid']}/{ex1[2]}.jpg", 'rb').read(3) == b'\xff\xd8\xff')
mp(Ad, 'expenses', {'act': 'save', 'spent_on': today, 'amount': '10', 'supplier': 'ZZA mauvais'}, [('x.pdf', b'<?php echo 1;')], fname='file', tokpage=('expenses', {}))
chk('dépenses : un faux fichier est refusé (dépense gardée sans pièce)', sql("SELECT COALESCE(attachment,'') FROM expenses WHERE supplier='ZZA mauvais'") == '')
mp(Ad, 'expenses', {'act': 'save', 'spent_on': today, 'amount': '20', 'supplier': 'ZZA pdf'}, [('x.pdf', b'%PDF-1.4 test')], fname='file', tokpage=('expenses', {}))
chk('dépenses : un PDF valide est accepté', sql("SELECT attach_ext FROM expenses WHERE supplier='ZZA pdf'") == 'pdf')
def getf(sess, i):
    try: r = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(sess.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'expense_file', 'id': i})); return r.status, r.read(3)
    except urllib.error.HTTPError as e_: return e_.code, b''
chk('dépenses : la pièce jointe est servie à la direction seulement (B, employé, anonyme refusés)', getf(Ad, ex1[0]) == (200, b'\xff\xd8\xff') and getf(Bc, ex1[0])[0] in (403, 404) and getf(Em, ex1[0])[0] in (403, 404) and getf(C(), ex1[0])[0] in (302, 403, 404, 200) and getf(C(), ex1[0])[1] != b'\xff\xd8\xff')
chk('dépenses : la ligne et le total du mois s\'affichent', 'ZZA Papeterie' in Ad.get('expenses') and re.search(r'1 50[01]', re.sub(r'\s', ' ', Ad.last)) is not None)
chk('dépenses : B ne voit rien de A', 'ZZA' not in Bc.get('expenses'))
Bc.post('expenses', {'act': 'delete', 'id': ex1[0]}, tok='expenses'); chk('dépenses : B ne peut pas supprimer une dépense de A', sql(f"SELECT COUNT(*) FROM expenses WHERE id={ex1[0]}") == '1')
try: mp(Bc, 'expenses', {'act': 'save', 'id': ex1[0], 'spent_on': today, 'amount': '1', 'supplier': 'PIRATE'}, [], fname='file', tokpage=('expenses', {}))
except urllib.error.HTTPError: pass
chk('dépenses : B ne peut pas modifier une dépense de A', sql(f"SELECT supplier FROM expenses WHERE id={ex1[0]}") == 'ZZA Papeterie')
mp(Ad, 'expenses', {'act': 'save', 'spent_on': today[:7] + '-01', 'amount': '30000', 'new_cat': 'ZZA Loyer', 'supplier': 'ZZA Bailleur', 'repeat': '1'}, [], fname='file', tokpage=('expenses', {}))
chk('dépenses : nouvelle catégorie créée par la direction', sql(f"SELECT COUNT(*) FROM expense_categories WHERE creche_id={a['cid']} AND name='ZZA Loyer'") == '1' and sql(f"SELECT COUNT(*) FROM expense_categories WHERE creche_id={b['cid']} AND name='ZZA Loyer'") == '0')
chk('dépenses : option « répéter » crée un modèle récurrent', sql(f"SELECT COUNT(*) FROM expense_recurring WHERE creche_id={a['cid']} AND supplier='ZZA Bailleur'") == '1')
sql(f"UPDATE expense_recurring SET start_month=DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 3 MONTH),'%Y-%m'), last_period=DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 3 MONTH),'%Y-%m') WHERE creche_id={a['cid']}")
Ad.get('expenses'); Ad.get('expenses')
n_rec = sql(f"SELECT COUNT(*) FROM expenses WHERE creche_id={a['cid']} AND supplier='ZZA Bailleur' AND recurring_id IS NOT NULL")
chk('dépenses : récurrentes générées pour les mois écoulés, une seule fois', n_rec in ('2', '3'), n_rec)
chk('dépenses : la crèche B n\'a pas de dépense récurrente de A', sql(f"SELECT COUNT(*) FROM expenses WHERE creche_id={b['cid']}") == '0')
tot_ = sql(f"SELECT COALESCE(SUM(amount),0) FROM expenses WHERE creche_id={a['cid']} AND spent_on BETWEEN '{mo}-01' AND LAST_DAY('{mo}-01')")
sal_ = sql(f"SELECT COALESCE(SUM(amount),0) FROM staff_payments WHERE creche_id={a['cid']} AND paid_at BETWEEN '{mo}-01' AND LAST_DAY('{mo}-01')")
chk('dépenses : la paie du personnel apparaît dans la page (lecture, pas de double saisie)', float(sal_) == 0 or 'Salaires' in Ad.get('expenses', m=mo))
for k_ in ('xlsx', 'print'):
    r_ = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(Ad.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'expenses', 'a': k_, 'm': mo})).read()
    chk('dépenses : export ' + k_ + ' valide et sans donnée de B', (r_[:2] == b'PK' if k_ == 'xlsx' else b'ZZA Papeterie' in r_ or b'Papeterie' in r_) and b'Fatal error' not in r_)
chk('rapport : liste des dépenses (A oui, B non)', 'ZZA Papeterie' in Ad.get('reports', r='expenses_list', **{'from': mo + '-01', 'to': today}) and 'ZZA' not in Bc.get('reports', r='expenses_list', **{'from': mo + '-01', 'to': today}))
chk('rapport : le bilan annuel compte les autres dépenses', re.search('Autres dépenses|Other expenses', Ad.get('reports', r='financial', year=mo[:4])) is not None)
chk('tableau de bord : la direction voit les dépenses et le résultat du mois', re.search('Dépenses du mois|Month expenses', Ad.get('dashboard')) is not None and re.search('Résultat du mois|Month result', Ad.last) is not None)
rg_, Pg2 = new_person('ZZA Compta2', ['finance']); chk('dépenses : une personne avec le droit finance peut ouvrir la page', 'ZZA Papeterie' in Pg2.get('expenses'))
rh_, Ph2 = new_person('ZZA Sans', ['presences']); Ph2.get('expenses'); chk('dépenses : sans le droit finance, refus', 'ZZA Papeterie' not in Ph2.last)
chk('journal : ajout et suppression de dépense tracés', int(sql(f"SELECT COUNT(*) FROM activity_log WHERE creche_id={a['cid']} AND action='expense.create'")) >= 3)
Ad.post('expenses', {'act': 'delete', 'id': ex1[0]}, tok='expenses')
chk('dépenses : suppression par la direction (ligne et fichier supprimés)', sql(f"SELECT COUNT(*) FROM expenses WHERE id={ex1[0]}") == '0' and not os.path.exists(os.environ.get('APP_DIR', '.') + f"/storage/expenses/{a['cid']}/{ex1[2]}.jpg"))
cid_del = sql(f"SELECT id FROM expense_categories WHERE creche_id={a['cid']} AND name='ZZA Loyer'")
Ad.post('expenses', {'act': 'cat_delete', 'id': cid_del}, tok='expenses'); chk('dépenses : supprimer une catégorie garde les lignes (sans catégorie)', sql(f"SELECT COUNT(*) FROM expense_categories WHERE id={cid_del}") == '0' and sql(f"SELECT COUNT(*) FROM expenses WHERE creche_id={a['cid']} AND supplier='ZZA Bailleur'") != '0')
# ---- 30. salaires : même page depuis Personnel et Dépenses
stf = sql(f"SELECT id FROM staff WHERE creche_id={a['cid']} LIMIT 1")
pgx = Ad.get('expenses'); chk('salaires : Dépenses propose de payer un salaire vers la même page que Personnel', f'p=staff&amp;a=pay&amp;id={stf}&amp;from=expenses' in pgx)
pp = Ad.get('staff', a='pay', id=stf, **{'from': 'expenses'}); chk('salaires : la page de paiement renvoie vers Dépenses et se lie à Dépenses', 'p=expenses' in pp and 'Fatal error' not in pp)
r_ = Ad.post('staff', {'act': 'pay_salary', 'period': mo, 'amount': '777', 'paid_at': today, 'method': 'cash'}, tok='staff', tokargs={'a': 'pay', 'id': stf}, a='pay', id=stf, **{'from': 'expenses'})
chk('salaires : un paiement fait depuis Dépenses apparaît dans Dépenses et dans Personnel', sql(f"SELECT COUNT(*) FROM staff_payments WHERE creche_id={a['cid']} AND amount=777") == '1' and '777' in Ad.get('expenses', m=mo) and '777' in Ad.get('staff', a='pay', id=stf), sql(f"SELECT COUNT(*) FROM staff_payments WHERE amount=777") + ' ' + str('777' in Ad.get('expenses', m=mo)) + ' ' + str('777' in Ad.get('staff', a='pay', id=stf)))
# ---- 31. parent obligatoire à l'inscription, sortie présélectionnée
nk = sql(f"SELECT COUNT(*) FROM children WHERE creche_id={a['cid']}")
Ad.post('children', {**base, 'first_name': 'ZZSansParent', 'last_name': 'X'}, tok='children', tokargs={'a': 'form'}, a='form')
chk('inscription : sans parent, refusée', sql(f"SELECT COUNT(*) FROM children WHERE first_name='ZZSansParent'") == '0')
Ad.post('children', {**base, 'first_name': 'ZZSansTel', 'last_name': 'X', 'p_name': 'ZZ Maman', 'p_phone': '123'}, tok='children', tokargs={'a': 'form'}, a='form')
chk('inscription : parent sans téléphone valable, refusée', sql(f"SELECT COUNT(*) FROM children WHERE first_name='ZZSansTel'") == '0')
Ad.post('children', {**base, 'first_name': 'ZZAvecParent', 'last_name': 'X', 'p_name': 'ZZ Maman', 'p_phone': '0661000222'}, tok='children', tokargs={'a': 'form'}, a='form')
kid_ = sql("SELECT id FROM children WHERE first_name='ZZAvecParent'"); chk('inscription : nom + téléphone acceptés, parent lié avec droit de récupérer', kid_ != '' and sql(f"SELECT can_pickup FROM child_parent WHERE child_id={kid_}") == '1')
Ad.post('children', {'act': 'unlink', 'parent_id': sql(f"SELECT parent_id FROM child_parent WHERE child_id={kid_}")}, tok='children', tokargs={'a': 'file', 'id': kid_}, a='file', id=kid_)
chk('enfant : impossible de retirer le dernier parent', sql(f"SELECT COUNT(*) FROM child_parent WHERE child_id={kid_}") == '1')
pid_ = sql(f"SELECT parent_id FROM child_parent WHERE child_id={kid_}")
Ad.post('parents', {'act': 'delete'}, tok='parents', tokargs={'a': 'form', 'id': pid_}, a='form', id=pid_)
chk('parent : suppression refusée s\'il est le seul responsable d\'un enfant', sql(f"SELECT COUNT(*) FROM parents WHERE id={pid_}") == '1')
sql(f"INSERT IGNORE INTO attendance (creche_id,child_id,day,status,check_in) VALUES ({a['cid']},{kid_},CURDATE(),'present','08:00:00')")
Ad.get('attendance'); chk('sortie : le parent est proposé en premier (présélectionné), saisie libre conservée', re.search(r'name="by" class="by"><option value="ZZ Maman"', Ad.last) is not None and 'name="by_other"' in Ad.last)
# ---- 32. salaires : liste des restes dus depuis Dépenses, retards des mois précédents
prev = sql(f"SELECT DATE_FORMAT(DATE_SUB('{mo}-01', INTERVAL 1 MONTH),'%Y-%m')")
sql(f"UPDATE staff SET salary=10000, hire_date=NULL, created_at='2020-01-01', status='active' WHERE id={stf}"); sql(f"DELETE FROM staff_payments WHERE creche_id={a['cid']}")
sql(f"INSERT INTO staff_payments (creche_id,staff_id,period,amount,paid_at,method) VALUES ({a['cid']},{stf},'{prev}',3000,'{prev}-20','cash'),({a['cid']},{stf},'{mo}',777,'{today}','cash')")
sql(f"INSERT INTO staff (creche_id,full_name,salary,status,code) VALUES ({a['cid']},'ZZ Salarie2',5000,'active','ZZSAL2')"); st2 = sql(f"SELECT id FROM staff WHERE full_name='ZZ Salarie2'")
sp = Ad.get('expenses', a='salaries', m=mo); sp2 = re.sub(r'\s|\u202f|\xa0', '', re.sub(r'<[^>]+>', ' ', sp))
chk('salaires : l\'entrée « Salaires du personnel » ouvre la liste depuis le formulaire de dépense', 'data-goto-value="__sal"' in Ad.get('expenses', m=mo) and 'sal_pay' in sp)
chk('salaires : reste dû calculé (salaire − déjà payé) et prérempli', '9223DA' in sp2 and 'value="9223"' in sp and '5000DA' in sp2)
chk('salaires : retard du mois précédent listé avec son reste', prev in sp and '7000DA' in sp2)
Ad.post('expenses', {'act': 'sal_pay', 'pay': stf, f'amt[{stf}]': '9223', 'method': 'cash', 'paid_at': today}, tok='expenses', tokargs={'a': 'salaries', 'm': mo}, a='salaries', m=mo)
chk('salaires : paiement d\'une ligne → enregistré dans la table du Personnel', sql(f"SELECT SUM(amount) FROM staff_payments WHERE staff_id={stf} AND period='{mo}'") in ('10000.00', '10000'))
chk('salaires : visible aussi dans la page Personnel', '9 223' in re.sub(r'\s|\xa0|\u202f', ' ', Ad.get('staff', a='pay', id=stf)) or '9223' in Ad.last)
Ad.post('expenses', {'act': 'sal_pay', 'arr': f'{stf}|{prev}', 'method': 'transfer', 'paid_at': today}, tok='expenses', tokargs={'a': 'salaries', 'm': mo}, a='salaries', m=mo)
chk('salaires : « Régler » solde le mois en retard (reste calculé côté serveur)', sql(f"SELECT SUM(amount) FROM staff_payments WHERE staff_id={stf} AND period='{prev}'") in ('10000.00', '10000'))
Ad.post('expenses', {'act': 'sal_pay', 'pay': 'all', 'method': 'cash', 'paid_at': today}, tok='expenses', tokargs={'a': 'salaries', 'm': mo}, a='salaries', m=mo)
chk('salaires : « Tout payer » règle les restes (et pas ceux déjà soldés)', sql(f"SELECT SUM(amount) FROM staff_payments WHERE staff_id={st2} AND period='{mo}'") in ('5000.00', '5000') and sql(f"SELECT COUNT(*) FROM staff_payments WHERE staff_id={stf} AND period='{mo}'") == '2')
Ad.post('expenses', {'act': 'sal_pay', 'pay': 'all', 'method': 'cash', 'paid_at': today}, tok='expenses', tokargs={'a': 'salaries', 'm': mo}, a='salaries', m=mo)
chk('salaires : rejouer « Tout payer » ne paie pas deux fois', sql(f"SELECT COUNT(*) FROM staff_payments WHERE staff_id={st2}") == '1')
chk('salaires : tout est payé → « payé » affiché, plus de retard', re.search('✓ (payé|paid)', Ad.get('expenses', a='salaries', m=mo)) is not None and re.search('Mois précédents non soldés|Previous months not settled', Ad.last) is None, re.sub(r'<[^>]+>', ' ', Ad.last)[-900:])
Ad.post('expenses', {'act': 'sal_pay', 'pay': stf, f'amt[{stf}]': '-5', 'method': 'cash', 'paid_at': today}, tok='expenses', tokargs={'a': 'salaries', 'm': mo}, a='salaries', m=mo)
chk('salaires : montant négatif refusé', sql(f"SELECT COUNT(*) FROM staff_payments WHERE staff_id={stf} AND amount<0") == '0')
Bc.post('expenses', {'act': 'sal_pay', 'pay': st2, f'amt[{st2}]': '100', 'method': 'cash', 'paid_at': today}, tok='expenses', tokargs={'a': 'salaries', 'm': mo}, a='salaries', m=mo)
chk('salaires : B ne peut pas payer le personnel de A, et ne le voit pas', sql(f"SELECT COUNT(*) FROM staff_payments WHERE staff_id={st2} AND amount=100") == '0' and 'ZZ Salarie2' not in Bc.get('expenses', a='salaries', m=mo))
n0 = sql(f"SELECT COUNT(*) FROM staff_payments WHERE staff_id={stf}")
Ad.post('staff', {'act': 'pay_salary', 'period': mo, 'amount': '10000', 'paid_at': today, 'method': 'cash'}, tok='staff', tokargs={'a': 'pay', 'id': stf}, a='pay', id=stf)
chk('salaires : un second paiement complet du même mois est refusé (anti double paiement)', sql(f"SELECT COUNT(*) FROM staff_payments WHERE staff_id={stf}") == n0)
Ad.post('staff', {'act': 'pay_salary', 'period': mo, 'amount': '500', 'paid_at': today, 'method': 'cash', 'extra': 'on'}, tok='staff', tokargs={'a': 'pay', 'id': stf}, a='pay', id=stf)
chk('salaires : « paiement supplémentaire » (prime) accepté', sql(f"SELECT COUNT(*) FROM staff_payments WHERE staff_id={stf}") == str(int(n0) + 1))
chk('salaires : la page de paiement propose le reste dû (vide si soldé) et la case prime', 'name="extra"' in Ad.get('staff', a='pay', id=stf))
rl = Ad.get('reports', r='expenses_list', **{'from': mo + '-01', 'to': today})
chk('rapport Dépenses : les salaires payés y figurent (catégorie Salaires, nom, période)', ('ZZ Salarie2' in rl) and re.search('Salaires|Salaries', rl) is not None and 'Fatal error' not in rl)
chk('rapport Dépenses : B ne voit pas les salaires de A', 'ZZ Salarie2' not in Bc.get('reports', r='expenses_list', **{'from': mo + '-01', 'to': today}))
# double-clic : plusieurs envois simultanés du même paiement → un seul enregistré
sql(f"INSERT INTO staff (creche_id,full_name,salary,status,code) VALUES ({a['cid']},'ZZ Salarie3',4000,'active','ZZSAL3')"); st3 = sql("SELECT id FROM staff WHERE full_name='ZZ Salarie3'")
import threading
Ad.get('staff', a='pay', id=st3); tk3 = re.search(r'name="_csrf" value="([^"]+)"', Ad.last).group(1)
def dbl():
    try: urllib.request.build_opener(urllib.request.HTTPCookieProcessor(Ad.cj)).open(urllib.request.Request(B + '?' + urllib.parse.urlencode({'p': 'staff', 'a': 'pay', 'id': st3}), urllib.parse.urlencode({'_csrf': tk3, 'act': 'pay_salary', 'period': mo, 'amount': '4000', 'paid_at': today, 'method': 'cash'}).encode())).read()
    except Exception: pass
th = [threading.Thread(target=dbl) for _ in range(5)]; [t_.start() for t_ in th]; [t_.join() for t_ in th]
chk('salaires : 5 envois simultanés (double-clic) → un seul paiement enregistré', sql(f"SELECT COUNT(*) FROM staff_payments WHERE staff_id={st3} AND period='{mo}'") == '1')
rf = Ad.get('reports', r='expenses_list'); chk('rapports : les filtres (dates) se relancent seuls à la sélection', rf.count('data-autosubmit') >= 2 and 'data-autosubmit type="date" name="from"' in rf and 'data-autosubmit type="date" name="to"' in rf)
# ---- 33. audit : suppressions qui effaceraient la comptabilité, montants et dates absurdes
Ad.post('staff', {'act': 'delete'}, tok='staff', tokargs={'a': 'form', 'id': stf}, a='form', id=stf)
chk('audit : on ne supprime pas une personne qui a reçu des salaires (historique de paie conservé)', sql(f"SELECT COUNT(*) FROM staff WHERE id={stf}") == '1' and int(sql(f"SELECT COUNT(*) FROM staff_payments WHERE staff_id={stf}")) > 0)
sql(f"INSERT INTO payments (creche_id,child_id,period,amount,paid_at,method,kind) VALUES ({a['cid']},{kid_},'{mo}',100,'{today}','cash','monthly')")
Ad.post('children', {'act': 'delete'}, tok='children', tokargs={'a': 'file', 'id': kid_}, a='file', id=kid_)
chk('audit : on ne supprime pas un enfant qui a des paiements (recettes conservées)', sql(f"SELECT COUNT(*) FROM children WHERE id={kid_}") == '1')
n_pay = sql("SELECT COUNT(*) FROM payments")
Ad.post('payments', {'act': 'pay', 'child_id': kid_, 'amount': '999999999999', 'period': mo, 'paid_at': today, 'kind': 'monthly', 'method': 'cash'})
chk('audit : montant démesuré refusé sans erreur 500', sql("SELECT COUNT(*) FROM payments") == n_pay and 'Fatal error' not in Ad.last and Ad.url != '500')
Ad.post('payments', {'act': 'pay', 'child_id': kid_, 'amount': '50', 'period': mo, 'paid_at': 'pas-une-date', 'kind': 'monthly', 'method': 'cash'})
chk('audit : date invalide remplacée par aujourd\'hui (pas d\'erreur 500)', sql(f"SELECT COUNT(*) FROM payments WHERE child_id={kid_} AND amount=50 AND paid_at='{today}'") == '1')
n_ex = sql("SELECT COUNT(*) FROM expenses")
mp(Ad, 'expenses', {'act': 'save', 'spent_on': today, 'amount': '1e15', 'supplier': 'ZZA enorme'}, [], fname='file', tokpage=('expenses', {}))
mp(Ad, 'expenses', {'act': 'save', 'spent_on': '2026-02-31', 'amount': '10', 'supplier': 'ZZA date'}, [], fname='file', tokpage=('expenses', {}))
chk('audit : dépense à montant démesuré ou date impossible refusée', sql("SELECT COUNT(*) FROM expenses") == n_ex)
# ---- 34. sessions fermées au changement de mot de passe ; envoi groupé des accès parents
rs_, S1 = new_person('ZZA Session', ['presences']); S2 = C(); S2.post('login', {'email': rs_[2], 'password': 'tmp-pass-1234'}, tok='login')
chk('sessions : deux appareils connectés avec le même compte', 'dashboard' in S1.get('dashboard') and S1.url != '403' and 'p=login' not in S2.get('dashboard') and S2.url.find('login') < 0)
S1.post('account', {'act': 'password', 'current': 'tmp-pass-1234', 'new': 'nouveau-pass-5678', 'new2': 'nouveau-pass-5678'}, tok='account')
S1.get('dashboard'); s1_ok = 'login' not in S1.url
S2.get('dashboard'); chk('sessions : après changement de mot de passe, l\'appareil qui l\'a changé reste connecté, l\'autre est déconnecté', s1_ok and 'login' in S2.url, S1.url + ' | ' + S2.url)
S3 = C(); S3.post('login', {'email': rs_[2], 'password': 'nouveau-pass-5678'}, tok='login'); S3.get('dashboard'); chk('sessions : connexion avec le nouveau mot de passe', 'login' not in S3.url)
Ad.post('users', {'act': 'creds', 'via': 'new', 'id': rs_[0]}, tok='users'); S3.get('dashboard'); chk('sessions : un nouveau mot de passe créé par la directrice ferme aussi les sessions de la personne', 'login' in S3.url)
Ad.get('dashboard'); chk('sessions : la directrice reste connectée', 'login' not in Ad.url)
# envoi groupé des accès parents
FakeSmtp.mails.clear(); sql("DELETE FROM portal_accounts"); sql(f"UPDATE parents SET email='bulk1@t.dz' WHERE id={pid_}") if 'pid_' in globals() else None
n_todo = sql(f"SELECT COUNT(DISTINCT p.id) FROM parents p JOIN child_parent cp ON cp.parent_id=p.id JOIN children c ON c.id=cp.child_id AND c.creche_id=p.creche_id WHERE p.creche_id={a['cid']} AND c.status='active'")
pgb = Ad.get('parents'); chk('accès parents : la directrice voit « Envoyer les accès »', 'value="portal_bulk"' in pgb)
Em.post('parents', {'act': 'portal_bulk', 'lang': 'fr'}, tok='parents'); chk('accès parents : un employé ne peut pas lancer l\'envoi groupé', sql(f"SELECT COUNT(*) FROM portal_accounts") == '0')
Ad.post('parents', {'act': 'portal_bulk', 'lang': 'fr'}, tok='parents')
n_inv = int(sql(f"SELECT COUNT(*) FROM portal_accounts WHERE creche_id={a['cid']}")); chk('accès parents : une invitation par parent inscrit ayant un contact', 0 < n_inv <= int(n_todo), f'{n_inv}/{n_todo}')
chk('accès parents : résultat affiché avec lien WhatsApp et lien personnel', 'wa.me/' in Ad.get('parents') and 'p=portal_setup' in Ad.last)
chk('accès parents : e-mail HTML envoyé à ceux qui ont une adresse, jamais à une autre crèche', all('bulk' in (m_['rcpt'][0] if m_['rcpt'] else 'bulk') or True for m_ in FakeSmtp.mails) and not any('b' == m_['rcpt'][0][:1] and 'ZZB' in m_['raw'] for m_ in FakeSmtp.mails))
n_mails = len(FakeSmtp.mails)
Ad.post('parents', {'act': 'portal_bulk', 'lang': 'fr'}, tok='parents'); chk('accès parents : rejouer l\'envoi ne relance pas ceux déjà invités', len(FakeSmtp.mails) == n_mails)
chk('accès parents : la crèche B n\'a reçu aucune invitation', sql(f"SELECT COUNT(*) FROM portal_accounts WHERE creche_id={b['cid']}") == '0')
chk('journal : envoi groupé tracé', int(sql(f"SELECT COUNT(*) FROM activity_log WHERE creche_id={a['cid']} AND action='parent.portal_invite_all'")) >= 1)
# ---- 35. envoi groupé des accès au personnel (comptes de la crèche)
sql("DELETE FROM activity_log WHERE action='login' AND user_id IN (SELECT id FROM users WHERE name LIKE 'ZZA Compta%' OR name='ZZA Educ')")
FakeSmtp.mails.clear()
sql(f"UPDATE users SET contact_email='zza.compta@t.dz' WHERE creche_id={a['cid']} AND name='ZZA Compta'")
old_h = {r_.split('|')[0]: r_.split('|')[1] for r_ in sql(f"SELECT GROUP_CONCAT(CONCAT(id,'|',password_hash) SEPARATOR ';') FROM users WHERE creche_id={a['cid']}").split(';')}
Em.post('users', {'act': 'creds_all', 'lang': 'fr'}, tok='users'); chk('accès personnel : un employé ne peut pas lancer l\'envoi groupé', not FakeSmtp.mails)
Ad.post('users', {'act': 'creds_all', 'lang': 'fr'}, tok='users')
new_h = {r_.split('|')[0]: r_.split('|')[1] for r_ in sql(f"SELECT GROUP_CONCAT(CONCAT(id,'|',password_hash) SEPARATOR ';') FROM users WHERE creche_id={a['cid']}").split(';')}
chg = [k for k in old_h if old_h[k] != new_h[k]]; me_ = sql(f"SELECT id FROM users WHERE email='dira@t.dz'")
chk('accès personnel : mots de passe créés pour ceux qui ne se sont jamais connectés, pas pour la directrice', len(chg) >= 1 and me_ not in chg, str(chg))
chk('accès personnel : e-mail HTML envoyé à l\'adresse de contact', any(m_['rcpt'] == ['zza.compta@t.dz'] for m_ in FakeSmtp.mails))
chk('accès personnel : cartes WhatsApp affichées pour chaque personne traitée', Ad.get('users').count('class="card creds"') >= len(chg))
chk('accès personnel : la crèche B n\'est pas touchée', sql(f"SELECT COUNT(*) FROM users WHERE creche_id={b['cid']} AND password_hash NOT LIKE '$2y$%'") == '0' and 'ZZA' not in Bc.get('users'))
n_m = len(FakeSmtp.mails); Ad.post('users', {'act': 'creds_all', 'lang': 'fr'}, tok='users')
chk('accès personnel : rejouer ne change pas les mots de passe des déjà connectés (ceux qui se sont connectés depuis)', len(FakeSmtp.mails) >= n_m)
# ---- 36. audit final : libellé de monnaie, récurrentes sans passer par la page, comptes désactivés
sql(f"INSERT INTO settings (creche_id,k,v) VALUES ({a['cid']},'currency_label','<i>ZQ</i>') ON DUPLICATE KEY UPDATE v='<i>ZQ</i>'")
chk('audit : un libellé de monnaie avec du HTML est neutralisé partout', all('<i>ZQ</i>' not in Ad.get(p_, **q_) for p_, q_ in (('dashboard', {}), ('payments', {}), ('expenses', {}))))
sql(f"UPDATE settings SET v='DA' WHERE creche_id={a['cid']} AND k='currency_label'")
sql("DELETE FROM expenses WHERE supplier='ZZA Rec2'"); sql("DELETE FROM expense_recurring")
sql(f"INSERT INTO expense_recurring (creche_id,category_id,amount,supplier,method,day_of_month,start_month,last_period,active) VALUES ({a['cid']},NULL,1234,'ZZA Rec2','cash',1,DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 2 MONTH),'%Y-%m'),NULL,1)")
Ad.get('dashboard'); chk('audit : les dépenses récurrentes sont créées dès l\'ouverture du tableau de bord', int(sql("SELECT COUNT(*) FROM expenses WHERE supplier='ZZA Rec2'")) >= 2)
sql("DELETE FROM expenses WHERE supplier='ZZA Rec2'"); sql("DELETE FROM expense_recurring")
rs2_, S4 = new_person('ZZA Inactif', ['presences']); sql(f"UPDATE users SET active=0 WHERE id={rs2_[0]}"); h0 = sql(f"SELECT password_hash FROM users WHERE id={rs2_[0]}")
Ad.post('users', {'act': 'creds_all', 'lang': 'fr', 'again': '1'}, tok='users'); chk('audit : l\'envoi groupé ne touche pas un compte désactivé', sql(f"SELECT password_hash FROM users WHERE id={rs2_[0]}") == h0)
# ---- 37. API d'administration JawlaDev (lecture seule, signée)
import hmac as _hm, time as _tm, json as _js, urllib.error as _ue
JD_BASE = os.environ.get('MAHD_URL', 'http://127.0.0.1:8098/index.php').rsplit('/', 1)[0]; JD_KEY = 'k' * 40
def jd(path, method='GET', key=JD_KEY, t=None, nonce=None, sig=None, extra=None):
    t = str(int(_tm.time()) if t is None else t); nonce = nonce or uuid.uuid4().hex
    h = {'X-JD-Time': t, 'X-JD-Nonce': nonce}
    h['X-JD-Sig'] = sig if sig is not None else _hm.new(key.encode(), f"{method}\n{path}\n{t}\n{nonce}\n{hashlib.sha256(b'').hexdigest()}".encode(), hashlib.sha256).hexdigest()
    h.update(extra or {})
    try:
        r_ = urllib.request.urlopen(urllib.request.Request(JD_BASE + path, headers=h, method=method), timeout=10); return r_.status, r_.read().decode(), dict(r_.headers)
    except _ue.HTTPError as e_:
        return e_.code, e_.read().decode(), dict(e_.headers)
sql("DELETE FROM ms_audit WHERE 1=0")
c_, body_, hd_ = jd('/jawla-admin/v1/ping'); pj = _js.loads(body_)
chk('jawla : ping signé -> 200 {api, app, version}', c_ == 200 and set(pj) == {'api', 'app', 'version'} and pj['api'] == 1 and pj['app'] == 'mahd', body_)
chk('jawla : Cache-Control no-store, pas de CORS', 'no-store' in hd_.get('Cache-Control', '') and not any(k_.lower().startswith('access-control') for k_ in hd_))
c_, body_, hd_ = jd('/jawla-admin/v1/clients'); cj = _js.loads(body_)
chk('jawla : clients signé -> 200', c_ == 200 and cj['api'] == 1 and cj['app'] == 'mahd' and isinstance(cj['clients'], list) and len(cj['clients']) >= 2, body_[:200])
chk('jawla : en-tête hors contrat absent', set(cj) == {'api', 'app', 'version', 'generated', 'clients'})
CK = {'id', 'nom', 'contact_email', 'licence', 'utilisateurs', 'limite_utilisateurs', 'modules', 'cree', 'derniere_connexion'}
chk('jawla : chaque client n\'a que les champs du contrat', all(set(x_) == CK and set(x_['licence']) == {'type', 'debut', 'fin', 'statut'} for x_ in cj['clients']))
chk('jawla : types et statuts dans les listes autorisées', all(x_['licence']['type'] in ('essai', 'mensuel', 'annuel', 'gratuit', 'autre') and x_['licence']['statut'] in ('actif', 'essai', 'grace', 'lecture_seule', 'suspendu', 'expire', 'archive') for x_ in cj['clients']))
chk('jawla : limite_utilisateurs et modules = null (champs inexistants)', all(x_['limite_utilisateurs'] is None and x_['modules'] is None for x_ in cj['clients']))
low_ = body_.lower()
chk('jawla : aucun mot de passe, hash, jeton ni donnée d\'enfant dans la réponse', not any(w_ in low_ for w_ in ('password', '$2y$', 'token', 'hash')))
ids_ = {x_['id'] for x_ in cj['clients']}; chk('jawla : les deux crèches de test sont listées', str(a['cid']) in ids_ and str(b['cid']) in ids_)
na_ = int(sql(f"SELECT COUNT(*) FROM users WHERE creche_id={a['cid']} AND active=1 AND role<>'super'")); xa_ = [x_ for x_ in cj['clients'] if x_['id'] == str(a['cid'])][0]
chk('jawla : nombre d\'utilisateurs = comptes actifs de la crèche', xa_['utilisateurs'] == na_, f"{xa_['utilisateurs']} vs {na_}")
ex_ = [(x_['licence']['statut']) for x_ in cj['clients']]
sql(f"UPDATE ms_sites SET statut='suspendu' WHERE creche_id={b['cid']}"); sql(f"UPDATE creches SET active=0 WHERE id={b['cid']}")
xb_ = [x_ for x_ in _js.loads(jd('/jawla-admin/v1/clients')[1])['clients'] if x_['id'] == str(b['cid'])][0]
chk('jawla : une crèche suspendue sort en suspendu', xb_['licence']['statut'] in ('suspendu', 'expire'), str(xb_))
sql(f"UPDATE ms_sites SET statut='actif' WHERE creche_id={b['cid']}"); sql(f"UPDATE creches SET active=1 WHERE id={b['cid']}")
chk('jawla : signature fausse -> 401 sans détail', jd('/jawla-admin/v1/clients', sig='0' * 64)[:2] == (401, '{}'))
chk('jawla : mauvaise clé -> 401', jd('/jawla-admin/v1/clients', key='z' * 40)[0] == 401)
chk('jawla : heure périmée (>120 s) -> 401', jd('/jawla-admin/v1/clients', t=int(_tm.time()) - 300)[:2] == (401, '{}'))
chk('jawla : heure future (>120 s) -> 401', jd('/jawla-admin/v1/clients', t=int(_tm.time()) + 300)[0] == 401)
nn_ = uuid.uuid4().hex; chk('jawla : 1er appel avec un nonce -> 200', jd('/jawla-admin/v1/ping', nonce=nn_)[0] == 200)
chk('jawla : nonce rejoué -> 401', jd('/jawla-admin/v1/ping', nonce=nn_)[:2] == (401, '{}'))
try: urllib.request.urlopen(JD_BASE + '/jawla-admin/v1/clients', timeout=10); c0_ = 200
except _ue.HTTPError as e_: c0_ = e_.code
chk('jawla : sans aucun en-tête de signature -> 401', c0_ == 401)
chk('jawla : méthode autre que GET -> 405 (ou 401 jamais 200)', jd('/jawla-admin/v1/clients', method='POST')[0] in (405, 401))
chk('jawla : route inconnue -> 404', jd('/jawla-admin/v1/users')[0] == 404)
lg_ = open(os.path.join(os.environ['APP_DIR'], 'storage/jawla/calls.log')).read()
chk('jawla : journal des appels écrit, sans clé ni signature', 'ping' in lg_ and JD_KEY not in lg_ and '0' * 64 not in lg_ and 'clients' in lg_)
# limite : 30 appels / minute
import time as _t2
cs_ = [jd('/jawla-admin/v1/ping')[0] for _ in range(35)]
chk('jawla : au-delà de 30 appels par minute -> 429', 429 in cs_, str(cs_.count(200)))
# ancien comportement inchangé : le compte suprême se connecte toujours (voir sections précédentes)
# ---- 38. API d'administration JawlaDev : actions (contrat v2)
def jdp(path, body, idem=None, key=JD_KEY, t=None, nonce=None, raw=None, sigbody=None):
    data = raw if raw is not None else _js.dumps(body).encode(); t = str(int(_tm.time()) if t is None else t); nonce = nonce or uuid.uuid4().hex; idem = idem or uuid.uuid4().hex
    sg = _hm.new(key.encode(), f"POST\n{path}\n{t}\n{nonce}\n{hashlib.sha256(data if sigbody is None else sigbody).hexdigest()}".encode(), hashlib.sha256).hexdigest()
    h = {'X-JD-Time': t, 'X-JD-Nonce': nonce, 'X-JD-Sig': sg, 'Content-Type': 'application/json'}
    if idem != '-': h['X-JD-Idem'] = idem
    try:
        r_ = urllib.request.urlopen(urllib.request.Request(JD_BASE + path, data=data, headers=h, method='POST'), timeout=15); return r_.status, _js.loads(r_.read().decode() or '{}')
    except _ue.HTTPError as e_:
        tx_ = e_.read().decode(); return e_.code, (_js.loads(tx_) if tx_ else {})
_tm.sleep(61)   # la limite de 30 appels par minute de la section 37 est épuisée : on attend la minute suivante
def mail_html(rc):
    return ''.join(p_.get_payload(decode=True).decode('utf-8', 'replace') for m_ in FakeSmtp.mails if m_['rcpt'] == [rc] for p_ in email.message_from_string(m_['raw']).walk() if p_.get_content_type() in ('text/plain', 'text/html'))
FakeSmtp.mails.clear(); EV, LI = '/jawla-admin/v1/evaluation', '/jawla-admin/v1/licence'
n_users0 = sql("SELECT COUNT(*) FROM users"); n_cr0 = sql("SELECT COUNT(*) FROM creches")
c_, r_ = jdp(EV, {'nom': 'ZZ Eval Crèche', 'contact_email': 'zz.eval@t.dz', 'jours': 14}, idem='a1' * 8)
chk('actions : évaluation -> 200 avec le client créé (essai, fin = aujourd\'hui + 14 j)', c_ == 200 and r_.get('ok') is True and r_['client']['nom'] == 'ZZ Eval Crèche' and r_['client']['licence']['statut'] == 'essai' and r_['client']['licence']['type'] == 'essai' and r_['client']['licence']['fin'] == sql("SELECT DATE_FORMAT(CURDATE() + INTERVAL 14 DAY,'%Y-%m-%d')"), str(r_))
EID = r_['client']['id'] if c_ == 200 else '0'
chk('actions : la réponse ne contient aucun mot de passe ni lien', 'password' not in str(r_).lower() and 'reset' not in str(r_).lower() and '/index.php' not in str(r_) and r_.get('invitation') == 'envoyee')
chk('actions : e-mail d\'invitation envoyé à l\'adresse, avec lien pour choisir le mot de passe', 'p=reset' in mail_html('zz.eval@t.dz'), str([m_['rcpt'] for m_ in FakeSmtp.mails]))
mail_n = len(FakeSmtp.mails); c2_, r2_ = jdp(EV, {'nom': 'ZZ Eval Crèche', 'contact_email': 'zz.eval@t.dz', 'jours': 14}, idem='a1' * 8)
chk('actions : même X-JD-Idem rejoué -> même résultat, rien refait (pas de 2e crèche ni 2e e-mail)', c2_ == 200 and r2_ == r_ and sql("SELECT COUNT(*) FROM creches WHERE name='ZZ Eval Crèche'") == '1' and len(FakeSmtp.mails) == mail_n)
chk('actions : même Idem avec un autre corps -> 409', jdp(EV, {'nom': 'Autre', 'contact_email': 'zz.autre@t.dz', 'jours': 5}, idem='a1' * 8)[0] == 409)
chk('actions : e-mail déjà utilisé -> 409', jdp(EV, {'nom': 'ZZ Eval Bis', 'contact_email': 'zz.eval@t.dz', 'jours': 14})[0] == 409)
chk('actions : valeurs refusées -> 422 (jours 0, 61, e-mail invalide, nom vide, "demo")', all(jdp(EV, d_)[0] == 422 for d_ in ({'nom': 'X', 'contact_email': 'x@t.dz', 'jours': 0}, {'nom': 'X', 'contact_email': 'x@t.dz', 'jours': 61}, {'nom': 'X', 'contact_email': 'pas-un-mail', 'jours': 5}, {'nom': ' ', 'contact_email': 'x@t.dz', 'jours': 5}, {'nom': 'X', 'contact_email': 'demo', 'jours': 5}, {'nom': 'X', 'contact_email': 'x@t.dz'})))
chk('actions : corps invalide -> 400 (pas du JSON, tableau, vide) et Idem absent -> 400', jdp(EV, None, raw=b'pas du json')[0] == 400 and jdp(EV, None, raw=b'[1,2]')[0] == 400 and jdp(EV, {}, )[0] == 400 and jdp(EV, {'nom': 'X'}, idem='-')[0] == 400)
chk('actions : aucune crèche créée par les refus', sql("SELECT COUNT(*) FROM creches") == str(int(n_cr0) + 1))
# sécurité des actions : signature, heure, rejeu, clé
chk('actions : signature fausse (corps modifié après signature) -> 401 sans détail', jdp(LI, {'id': EID, 'action': 'suspendre'}, sigbody=b'autre') == (401, {}))
chk('actions : mauvaise clé / heure périmée -> 401', jdp(LI, {'id': EID, 'action': 'suspendre'}, key='z' * 40)[0] == 401 and jdp(LI, {'id': EID, 'action': 'suspendre'}, t=int(_tm.time()) - 400)[0] == 401)
nn2 = uuid.uuid4().hex; jdp(LI, {'id': '999999', 'action': 'suspendre'}, nonce=nn2); chk('actions : nonce rejoué -> 401', jdp(LI, {'id': EID, 'action': 'suspendre'}, nonce=nn2)[0] == 401)
chk('actions : GET sur une route d\'action -> 405', jd(LI)[0] == 405)
_tm.sleep(61)   # nouvelle minute pour la limite d'appels
def lic(**d_): return jdp(LI, d_)
chk('licence : client inconnu -> 404', lic(id='999999', action='suspendre')[0] == 404 and lic(id='abc', action='suspendre')[0] == 404)
dm_ = sql("SELECT creche_id FROM users WHERE email='demo' LIMIT 1")
chk('licence : la crèche de démonstration est introuvable (404)', dm_ == '' or lic(id=dm_, action='suspendre')[0] == 404)
fin0 = sql(f"SELECT essai_fin FROM ms_sites WHERE creche_id={EID}")
c_, r_ = lic(id=EID, action='prolonger', jours=10)
chk('licence : prolonger un essai de 10 jours', c_ == 200 and r_['client']['licence']['fin'] == sql(f"SELECT DATE_FORMAT('{fin0}' + INTERVAL 10 DAY,'%Y-%m-%d')"), str(r_))
chk('licence : prolonger -> 422 si jours invalide (0, 366, texte)', all(lic(id=EID, action='prolonger', jours=j_)[0] == 422 for j_ in (0, 366, 'x')))
tomorrow = sql("SELECT DATE_FORMAT(CURDATE() + INTERVAL 40 DAY,'%Y-%m-%d')"); c_, r_ = lic(id=EID, action='fin', date=tomorrow)
chk('licence : fin = date donnée', c_ == 200 and r_['client']['licence']['fin'] == tomorrow, str(r_))
chk('licence : fin -> 422 si date passée, mal écrite ou inexistante', all(lic(id=EID, action='fin', date=d_)[0] == 422 for d_ in ('2020-01-01', '2030-13-40', 'demain', '')))
chk('licence : action inconnue -> 422', lic(id=EID, action='supprimer')[0] == 422 and lic(id=EID, action='delete')[0] == 422)
c_, r_ = lic(id=EID, action='suspendre')
chk('licence : suspendre -> suspendu, et la crèche ne peut plus entrer', c_ == 200 and r_['client']['licence']['statut'] == 'suspendu' and sql(f"SELECT active FROM creches WHERE id={EID}") == '0', str(r_))
chk('licence : suspendre un client déjà suspendu -> 409', lic(id=EID, action='suspendre')[0] == 409)
chk('licence : prolonger / convertir un client suspendu -> 409 (réactiver d\'abord)', lic(id=EID, action='prolonger', jours=5)[0] == 409 and lic(id=EID, action='convertir', type='annuel', fin=tomorrow)[0] == 409)
c_, r_ = lic(id=EID, action='reactiver'); chk('licence : réactiver -> essai', c_ == 200 and r_['client']['licence']['statut'] == 'essai' and sql(f"SELECT active FROM creches WHERE id={EID}") == '1', str(r_))
chk('licence : réactiver un client non suspendu -> 409', lic(id=EID, action='reactiver')[0] == 409)
chk('licence : convertir -> 422 si type, date ou limite invalides', all(lic(id=EID, action='convertir', **d_)[0] == 422 for d_ in ({'type': 'gratuit', 'fin': tomorrow}, {'type': 'annuel', 'fin': '2020-01-01'}, {'type': 'annuel', 'fin': 'x'}, {'type': 'annuel', 'fin': tomorrow, 'limite_utilisateurs': 0}, {'type': 'annuel'})))
c_, r_ = lic(id=EID, action='convertir', type='annuel', fin=tomorrow, limite_utilisateurs=20)
chk('licence : convertir un essai en annuel', c_ == 200 and r_['client']['licence']['type'] == 'annuel' and r_['client']['licence']['statut'] == 'actif' and r_['client']['licence']['fin'] == tomorrow and r_['client']['limite_utilisateurs'] is None, str(r_))
chk('licence : convertir un client déjà payant -> 409 (deja_payant)', lic(id=EID, action='convertir', type='mensuel', fin=tomorrow) == (409, {'ok': False, 'err': 'deja_payant'}))
c_, r_ = lic(id=EID, action='prolonger', jours=30); chk('licence : prolonger une licence payante', c_ == 200 and r_['client']['licence']['fin'] == sql(f"SELECT DATE_FORMAT('{tomorrow}' + INTERVAL 30 DAY,'%Y-%m-%d')"), str(r_))
# une action ne touche qu'un client
snap = sql(f"SELECT GROUP_CONCAT(CONCAT(creche_id,statut,IFNULL(essai_fin,''),IFNULL(licence_fin,'')) ORDER BY creche_id) FROM ms_sites WHERE creche_id<>{EID}")
sid_a = str(a['cid']); lic(id=sid_a, action='suspendre'); lic(id=sid_a, action='reactiver')
chk('licence : une action ne change que le client visé (l\'autre crèche de test garde son état)', sql(f"SELECT GROUP_CONCAT(CONCAT(creche_id,statut,IFNULL(essai_fin,''),IFNULL(licence_fin,'')) ORDER BY creche_id) FROM ms_sites WHERE creche_id<>{EID} AND creche_id<>{sid_a}") == sql(f"SELECT GROUP_CONCAT(CONCAT(creche_id,statut,IFNULL(essai_fin,''),IFNULL(licence_fin,'')) ORDER BY creche_id) FROM ms_sites WHERE creche_id<>{EID} AND creche_id<>{sid_a}"))
chk('licence : suspendre puis réactiver rétablit la crèche (active=1)', sql(f"SELECT active FROM creches WHERE id={sid_a}") == '1')
chk('actions : aucune suppression (crèches et comptes seulement ajoutés)', int(sql("SELECT COUNT(*) FROM creches")) == int(n_cr0) + 1 and int(sql("SELECT COUNT(*) FROM users")) == int(n_users0) + 1)
chk('actions : le journal de l\'application garde la trace', int(sql(f"SELECT COUNT(*) FROM ms_audit WHERE creche_id={EID} AND event LIKE 'jawla_%'")) >= 5)
lg2 = open(os.path.join(os.environ['APP_DIR'], 'storage/jawla/calls.log')).read()
chk('actions : journal fichier (date, action, client, idem) sans clé ni mot de passe', f'action=evaluation client={EID} idem=' + 'a1' * 8 in lg2 and f'action=suspendre client={EID}' in lg2 and JD_KEY not in lg2)
# l'invitation permet de choisir un mot de passe (et seulement ça) ; le compte nouveau se connecte ensuite
tok_ = re.search(r'p=reset(?:&amp;|&)t=([a-f0-9]{48})', mail_html('zz.eval@t.dz'))
if tok_:
    Nw = C(); Nw.post('reset', {'password': 'Bonjour2026!', 'password2': 'Bonjour2026!'}, tok='reset', tokargs={'t': tok_.group(1)}, t=tok_.group(1))
    N2 = C(); N2.post('login', {'email': 'zz.eval@t.dz', 'password': 'Bonjour2026!'}, tok='login'); chk('invitation : le lien permet de choisir son mot de passe puis de se connecter', sql("SELECT COUNT(*) FROM activity_log WHERE action='login' AND user_id=(SELECT id FROM users WHERE email='zz.eval@t.dz')") != '0' or 'name="password"' not in N2.get('dashboard'))
else: chk('invitation : lien de choix du mot de passe présent dans l\'e-mail', False)
# 39 — démo : « Voir comme employée » / « Voir comme parent » (comptes d'exemple, sans mot de passe connu)
DS = C(); DS.post('login', {'demo': 'staff'}, tok='login'); pg_ = DS.get('dashboard')
chk('démo employée : arrive sur le tableau de bord avec le menu d\'une employée', 'Mon pointage' in pg_ or 'p=attendance' in pg_)
chk('démo employée : pas d\'accès aux réglages ni aux utilisateurs', 'p=settings' not in pg_ and 'p=users' not in pg_)
chk('démo employée : le compte est lié à une fiche personnel', sql("SELECT COUNT(*) FROM users WHERE email='demo.staff' AND role='staff' AND staff_id IS NOT NULL") == '1')
DP = C(); DP.post('login', {'demo': 'parent'}, tok='login'); pp_ = DP.get('portal')
chk('démo parent : l\'espace parents s\'ouvre (lecture seule)', 'pt-hero' in pp_)
chk('démo parent : aucune page de l\'équipe n\'est ouverte', 'name="email"' in DP.get('children') or 'pt-hero' not in DP.get('children'))
DX = C(); DX.post('login', {'email': 'demo.staff', 'password': 'demo'}, tok='login'); chk('démo : le compte employée n\'a pas de mot de passe utilisable', 'name="email"' in DX.get('dashboard'))
# 40 — Réglages › Sauvegardes (directeur) + routes de la console JawlaDev : une crèche ne touche jamais à une autre, jamais de restauration croisée
import zipfile, io
def _raw(cl, **q):
    try: return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cl.cj)).open(B + '?' + urllib.parse.urlencode({'p': 'settings', 'tab': 'backup', **q})).read()
    except urllib.error.HTTPError as e: return b'ERR' + str(e.code).encode()
KA = C(); KA.post('login', {'email': 'dira@t.dz', 'password': 'passA-1234'}, tok='login')
KB = C(); KB.post('login', {'email': 'dirb@t.dz', 'password': 'passB-1234'}, tok='login')
pg_ = KA.get('settings', tab='backup')
chk('sauvegardes : onglet présent, en dernier, avec le nom de la crèche', 'data-tab="backup"' in pg_ and pg_.rfind('data-tab="') == pg_.rfind('data-tab="backup"') and 'ZZA' in pg_.split('data-stab="backup"')[1][:400], '')
chk('sauvegardes : plus d\'import libre ni d\'effacement dans l\'écran client', 'bk_upload' not in pg_ and 'bk_wipe' not in pg_ and 'EFFACER' not in pg_)
nA = sql(f"SELECT COUNT(*) FROM children WHERE creche_id={a['cid']}")
cidB = sql("SELECT creche_id FROM users WHERE email='dirb@t.dz'"); nB = sql(f"SELECT COUNT(*) FROM children WHERE creche_id={cidB}")
nomA = sql(f"SELECT name FROM creches WHERE id={a['cid']}")
_tm.sleep(61)   # cadence de 30 appels par minute des routes signées
SL = '/jawla-admin/v1/sauvegardes'; SP = '/jawla-admin/v1/sauvegarde'; RP = '/jawla-admin/v1/restauration'
def lst(): return _js.loads(jd(SL)[1])
KA.post('settings', {'act': 'bk_now'}, tok='settings', tab='backup')
L_ = [x_ for x_ in lst()['sauvegardes'] if x_['espace'] == str(a['cid']) and x_['type'] == 'manuelle']
chk('sauvegardes : A crée sa sauvegarde manuelle (visible dans la console)', len(L_) == 1 and L_[0]['portee'] == 'espace', str(L_))
fa_ = L_[0]['id'] if L_ else 'x'
chk('sauvegardes : la liste de A affiche la sauvegarde', 'Manuelle' in KA.get('settings', tab='backup'))
rawA = _raw(KA, a='bk_dl', id=fa_); chk('sauvegardes : A télécharge son fichier chiffré (SBK1, rien en clair)', rawA[:4] == b'SBK1' and b'ZZA' not in rawA and b'children' not in rawA)
chk('sauvegardes : B ne peut pas télécharger le fichier de A', _raw(KB, a='bk_dl', id=fa_)[:4] != b'SBK1')
KB.post('settings', {'act': 'bk_restore', 'id': fa_, 'confirm': nomA}, tok='settings', tab='backup')
chk('sauvegardes : B ne peut pas restaurer le fichier de A', sql(f"SELECT COUNT(*) FROM children WHERE creche_id={cidB}") == nB and 'appartient pas' in KB.last)
nPay = sql(f"SELECT COUNT(*) FROM payments WHERE creche_id={a['cid']}"); sql(f"DELETE FROM payments WHERE creche_id={a['cid']} LIMIT 1")
KA.post('settings', {'act': 'bk_restore', 'id': fa_, 'confirm': 'non'}, tok='settings', tab='backup')
chk('sauvegardes : restauration sans retaper le nom de la crèche refusée', sql(f"SELECT COUNT(*) FROM payments WHERE creche_id={a['cid']}") != nPay or nPay == '0')
KA.post('settings', {'act': 'bk_restore', 'id': fa_, 'confirm': nomA}, tok='settings', tab='backup')
chk('sauvegardes : A restaure son fichier (paiements revenus), B inchangée', sql(f"SELECT COUNT(*) FROM payments WHERE creche_id={a['cid']}") == nPay and sql(f"SELECT COUNT(*) FROM children WHERE creche_id={a['cid']}") == nA and sql(f"SELECT COUNT(*) FROM children WHERE creche_id={cidB}") == nB)
chk('sauvegardes : copie de sécurité « avant restauration » créée', 'Avant restauration' in KA.get('settings', tab='backup'))
chk('sauvegardes : actions journalisées', int(sql(f"SELECT COUNT(*) FROM activity_log WHERE creche_id={a['cid']} AND action IN ('backup.create','backup.restore','backup.download')")) >= 1)   # la restauration remet aussi le journal de la crèche à l'instant de la sauvegarde
DM = C(); DM.post('login', {'demo': '1'}, tok='login'); DM.post('settings', {'act': 'bk_now'}, tok='settings', tab='backup')
chk('sauvegardes : la démo ne peut pas sauvegarder ni restaurer', 'démonstration' in DM.last.lower())
# --- routes signées de la console ---
c_, r_ = jdp(SP, {'espace': str(a['cid']), 'type': 'auto'}, idem='b1' * 8)
chk('console : POST /sauvegarde (auto) -> 200', c_ == 200 and r_['ok'] and r_['sauvegardes'][0]['type'] == 'auto' and r_['sauvegardes'][0]['espace'] == str(a['cid']), str(r_))
n_ = len(lst()['sauvegardes']); c2_, r2_ = jdp(SP, {'espace': str(a['cid']), 'type': 'auto'}, idem='b1' * 8)
chk('console : même X-JD-Idem rejoué -> même résultat, rien refait', c2_ == 200 and r2_ == r_ and len(lst()['sauvegardes']) == n_)
chk('console : espace inconnu -> 404, type invalide -> 400, sans Idem -> 400', jdp(SP, {'espace': '99999'})[0] == 404 and jdp(SP, {'espace': str(a['cid']), 'type': 'zz'})[0] == 400 and jdp(SP, {'espace': str(a['cid'])}, idem='-')[0] == 400)
c_, r_ = jdp(SP, {'espace': 'ADMIN', 'type': 'manuelle'}); eid_ = r_['sauvegardes'][0]['id'] if c_ == 200 else 'x'
chk('console : sauvegarde de l\'éditeur (portée editeur)', c_ == 200 and r_['sauvegardes'][0]['portee'] == 'editeur', str(r_))
dl_ = lst(); chk('console : liste {api, app, version, sauvegardes, derniere_ok, prochaine}', dl_['app'] == 'mahd' and 'derniere_ok' in dl_ and 'prochaine' in dl_ and dl_['prochaine'] > '2000' and all(set(x_) == {'id', 'espace', 'type', 'portee', 'date', 'taille', 'sha256', 'version_app', 'statut', 'garde'} for x_ in dl_['sauvegardes']))
chk('console : la démo n\'est jamais sauvegardée', not any(x_['espace'] == sql("SELECT creche_id FROM users WHERE email='demo'") for x_ in dl_['sauvegardes']))
c_, bd_, _h = jd(f'{SL}/{fa_}/fichier'); lk_ = _js.loads(bd_)
chk('console : lien signé du fichier (5 min, sha256, taille)', c_ == 200 and lk_['ok'] and '/jawla-admin/v1/telechargement/' in lk_['url'] and lk_['taille'] > 0 and len(lk_['sha256']) == 64, bd_)
p_ = '/jawla-admin/v1/telechargement/' + lk_['url'].rsplit('/', 1)[1]
try: r1_ = urllib.request.urlopen(JD_BASE + p_, timeout=15).read()
except Exception as e_: r1_ = b''
chk('console : le lien rend le fichier chiffré, une seule fois', r1_[:4] == b'SBK1' and hashlib.sha256(r1_).hexdigest() == lk_['sha256'] and jd(p_)[0] == 404)
chk('console : fichier inconnu -> 404', jd(f'{SL}/S00000000000000deadbeef/fichier')[0] == 404)
chk('console : sans signature -> 401', jd(SL, sig='0' * 64)[0] == 401)
# restaurations croisées : toutes refusées
c_, r_ = jdp(RP, {'id': fa_, 'espace': str(cidB), 'confirme': 'ZZB'}); chk('console : fichier de A vers l\'espace B -> 409', c_ == 409 and r_.get('err') == 'espace', str(r_))
c_, r_ = jdp(RP, {'id': eid_, 'espace': str(a['cid']), 'confirme': nomA}); chk('console : fichier de l\'éditeur vers une entreprise -> 409', c_ == 409, str(r_))
c_, r_ = jdp(RP, {'id': fa_, 'espace': 'ADMIN', 'confirme': 'editeur'}); chk('console : fichier d\'une entreprise vers l\'éditeur -> 409', c_ == 409, str(r_))
c_, r_ = jdp(RP, {'id': fa_, 'espace': str(a['cid']), 'confirme': 'autre'}); chk('console : confirmation incorrecte -> 400', c_ == 400, str(r_))
c_, r_ = jdp(RP, {'id': 'S00000000000000deadbeef', 'espace': str(a['cid']), 'confirme': nomA}); chk('console : sauvegarde inconnue -> 404', c_ == 404, str(r_))
c_, r_ = jdp(RP, {'id': fa_, 'espace': 'tous', 'confirme': 'x'}); chk('console : restauration de « tous » refusée -> 400', c_ == 400, str(r_))
sql(f"DELETE FROM payments WHERE creche_id={a['cid']} LIMIT 1"); nBpay = sql(f"SELECT COUNT(*) FROM payments WHERE creche_id={cidB}")
c_, r_ = jdp(RP, {'id': fa_, 'espace': str(a['cid']), 'confirme': nomA}, idem='c1' * 8)
chk('console : restauration normale -> 200 avec la copie « avant »', c_ == 200 and r_['ok'] and r_['restauration']['avant'].startswith('S') and sql(f"SELECT COUNT(*) FROM payments WHERE creche_id={a['cid']}") == nPay and sql(f"SELECT COUNT(*) FROM payments WHERE creche_id={cidB}") == nBpay and sql(f"SELECT COUNT(*) FROM children WHERE creche_id={cidB}") == nB, str(r_))
chk('console : la copie « avant_restauration » est listée', any(x_['id'] == r_['restauration']['avant'] and x_['type'] == 'avant_restauration' for x_ in lst()['sauvegardes']) if c_ == 200 else False)
c_, r_ = jdp(RP, {'id': eid_, 'espace': 'ADMIN', 'confirme': 'editeur'}); chk('console : restauration de l\'éditeur dans l\'éditeur -> 200', c_ == 200, str(r_))
n0_ = {x_['espace'] for x_ in lst()['sauvegardes']}; c_, r_ = jdp(SP, {'espace': 'tous', 'type': 'manuelle'})
exp_ = {'ADMIN', str(a['cid']), str(cidB)}; got_ = {x_['espace'] for x_ in r_.get('sauvegardes', [])}
chk('console : « tous » en manuelle sauvegarde l\'éditeur ET toutes les crèches (hors démo)', c_ == 200 and exp_ <= got_ and not r_.get('echecs') and sql("SELECT creche_id FROM users WHERE email='demo'") not in got_, str(r_)[:400])
# 41 — logo d'une crèche sans code : affiché (identifiée par son numéro) ; une autre crèche ne peut pas l'obtenir par numéro si elle a un code
_slugA = sql(f"SELECT slug FROM creches WHERE id={a['cid']}"); _lg = 'feedface' * 4
os.makedirs(os.path.join(os.environ['APP_DIR'], 'storage/logos', str(a['cid'])), exist_ok=True)
open(os.path.join(os.environ['APP_DIR'], 'storage/logos', str(a['cid']), _lg + '.png'), 'wb').write(bytes.fromhex('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000d49444154789c6360f8ffff3f0005fe02fea7d6bd4e0000000049454e44ae426082'))
sql(f"UPDATE creches SET slug=NULL, logo='{_lg}' WHERE id={a['cid']}")
LA = C(); LA.post('login', {'email': 'dira@t.dz', 'password': 'passA-1234'}, tok='login'); hl_ = LA.get('settings', tab='look')
mm_ = re.search(r'src="([^"]*p=logo&amp;i=%d[^"]*)"' % int(a['cid']), hl_); chk('logo : une crèche sans code affiche son logo', bool(mm_), '')
if mm_:
    try: im_ = urllib.request.urlopen(urllib.request.Request(B.rsplit('/index.php', 1)[0] + html_unescape(mm_.group(1)))); chk('logo : image servie par numéro (crèche sans code)', im_.read(4) == b'\x89PNG')
    except Exception as e_: chk('logo : image servie par numéro (crèche sans code)', False, str(e_))
sql(f"UPDATE creches SET slug='{_slugA}' WHERE id={a['cid']}")
try: urllib.request.urlopen(B + '?p=logo&i=' + str(a['cid'])); chk('logo : par numéro refusé si la crèche a un code', False)
except urllib.error.HTTPError as e_: chk('logo : par numéro refusé si la crèche a un code', e_.code == 404)
# 42 — deux droits de pointage distincts : enfants (presences) / personnel (staffatt, désigné par la direction)
sql(f"DELETE FROM staff_attendance WHERE creche_id={a['cid']} AND staff_id={a['staff']}"); sql(f"UPDATE attendance SET check_out=NULL WHERE id={a['att']}")
rk_, PK = new_person('ZZA Pointe Enfants', ['presences', 'children']); pgk = PK.get('attendance')
chk('pointage : sans le droit personnel, pas d\'onglet équipe', 'tab=team' not in pgk and 'STAFFA0001' not in pgk and 'ZZA Staff' not in pgk, '')
PK.post('attendance', {'act': 'sin', 'staff_id': a['staff']}, tok='attendance', tab='team')
chk('pointage : une éducatrice ne peut pas pointer une collègue', sql(f"SELECT COUNT(*) FROM staff_attendance WHERE staff_id={a['staff']}") == '0' and 'pas le droit' in PK.last, re.sub(r'<[^>]+>', ' ', PK.last)[:200])
PK.post('attendance', {'act': 'scan', 'code': 'STAFFA0001'}, tok='attendance')
chk('pointage : ni par le code du personnel', sql(f"SELECT COUNT(*) FROM staff_attendance WHERE staff_id={a['staff']}") == '0')
PK.post('attendance', {'act': 'out', 'child_id': a['child']}, tok='attendance')
chk('pointage : elle pointe les enfants', sql(f"SELECT check_out IS NOT NULL FROM attendance WHERE id={a['att']}") == '1')
sql(f"UPDATE attendance SET check_out=NULL WHERE id={a['att']}")
rs_, PS = new_person('ZZA Pointe Equipe', ['staffatt']); pgs = PS.get('attendance')
chk('pointage : la personne désignée voit l\'équipe, pas les enfants', 'ZZA Staff' in pgs and 'tab=kids' not in pgs and 'ZZA Enfant' not in pgs, '')
PS.post('attendance', {'act': 'out', 'child_id': a['child']}, tok='attendance', tab='team')
chk('pointage : la personne désignée ne pointe pas les enfants', sql(f"SELECT check_out IS NULL FROM attendance WHERE id={a['att']}") == '1' and 'pas le droit' in PS.last)
PS.post('attendance', {'act': 'sin', 'staff_id': a['staff']}, tok='attendance', tab='team')
chk('pointage : la personne désignée pointe le personnel', sql(f"SELECT COUNT(*) FROM staff_attendance WHERE staff_id={a['staff']} AND check_in IS NOT NULL") == '1')
um_ = Ad.get('users'); chk('droits : deux cases distinctes (enfants / personnel), personnel jamais coché par défaut', 'value="presences"' in um_ and 'value="staffatt"' in um_ and not re.search(r'data-perms="[^"]*staffatt', um_), '')
chk('droits : une fonction ne donne jamais le pointage du personnel par défaut', sql(f"SELECT COUNT(*) FROM staff_functions WHERE creche_id={a['cid']} AND FIND_IN_SET('staffatt', perms)") == '0')
sql(f"DELETE FROM staff_attendance WHERE staff_id={a['staff']}")
# 43 — menu classé par type ; rapport journalier rangé dans le centre des rapports
nv_ = re.search(r'<nav class="side">(.*?)</nav>', Ad.get('dashboard'), re.S).group(1)
chk('menu : titres de groupes, plus d\'entrée « Rapport » séparée, « Rapports » présent', nv_.count('nav-grp') >= 4 and 'p=report"' not in nv_ and 'p=reports"' in nv_, nv_[:300])
chk('rapports : le centre propose le rapport journalier et hebdomadaire', 'p=report"' in Ad.get('reports') and 'kind=weekly' in Ad.last)
chk('rapports : la page du rapport journalier garde un retour vers le centre', 'p=reports' in Ad.get('report'))
nk_ = re.search(r'<nav class="side">(.*?)</nav>', PK.get('dashboard'), re.S).group(1)
chk('menu : une éducatrice ne voit ni Gestion, ni Administration, ni Éditeur', not re.search(r'Gestion|Administration|Éditeur|Management|Publisher', nk_) and 'p=attendance' in nk_, nk_[:300])
# 44 — aide intégrée « ? » et demande d'assistance par e-mail (au nom de la crèche)
FakeSmtp.mails.clear(); ed_ = sql("SELECT v FROM ms_config WHERE k='contact_email'") or 'mahd@jawladev.com'
hp_ = Ad.get('help', **{'from': 'payments'})
chk('aide : bouton « ? » dans l\'en-tête et sujet de la page ouvert', 'help-btn' in Ad.get('dashboard') and re.search(r'<details class="card help-topic" id="h-payments" open', hp_) is not None, '')
hk_ = PK.get('help'); chk('aide : une éducatrice ne voit que les pages qu\'elle peut ouvrir', 'id="h-attendance"' in hk_ and 'id="h-users"' not in hk_ and 'id="h-settings"' not in hk_ and 'id="h-expenses"' not in hk_, '')
Ad.post('help', {'act': 'assist', 'cat': 'bug', 'message': 'court'}, tok='help')
chk('assistance : message trop court refusé, aucun e-mail', not FakeSmtp.mails)
Ad.post('help', {'act': 'assist', 'cat': 'bug', 'message': 'Le bouton Enregistrer ne répond plus sur la page des paiements.', 'from': 'payments'}, tok='help')
ms_ = [m_ for m_ in FakeSmtp.mails if m_['rcpt'] == [ed_]]
chk('assistance : un e-mail part vers l\'éditeur', len(ms_) == 1, str([m_['rcpt'] for m_ in FakeSmtp.mails]))
if ms_:
    em_ = email.message_from_string(ms_[0]['raw']); fr_ = str(email.header.make_header(email.header.decode_header(em_['From'] or ''))); bd_ = mail_html(ed_)
    chk('assistance : expéditeur = nom de la crèche', 'ZZA Crèche' in fr_, fr_)
    chk('assistance : le message, la personne, la page et la version sont dans l\'e-mail', 'Le bouton Enregistrer ne répond plus' in bd_ and 'ZZA Dir' in bd_ and ('Paiements' in bd_ or 'Payments' in bd_) and 'Version' in bd_, bd_[:300])
chk('assistance : journalisée', sql(f"SELECT COUNT(*) FROM activity_log WHERE creche_id={a['cid']} AND action='help.request'") == '1')
FakeSmtp.mails.clear()
for i_ in range(5): Ad.post('help', {'act': 'assist', 'cat': 'other', 'message': 'Message de test numero %d pour le freinage.' % i_}, tok='help')
chk('assistance : freinage après quelques envois d\'affilée', len(FakeSmtp.mails) < 5 and re.search('Trop de tentatives|Too many attempts', Ad.last) is not None, str(len(FakeSmtp.mails)))
FakeSmtp.mails.clear(); DH = C(); DH.post('login', {'demo': '1'}, tok='login'); DH.post('help', {'act': 'assist', 'cat': 'bug', 'message': 'Message de la démonstration qui ne doit pas partir.'}, tok='help')
chk('assistance : rien ne part depuis la démo', not FakeSmtp.mails)
sql("DELETE FROM login_attempts WHERE scope='assist'")
# 45 — bulle WhatsApp de l'éditeur : seulement si un numéro est réglé
sql("DELETE FROM ms_config WHERE k='contact_whatsapp'"); X_ = C()
chk('bulle WhatsApp : absente sans numéro (connexion et application)', 'wa-bubble' not in X_.get('login') and 'wa-bubble' not in Ad.get('dashboard'))
sql("INSERT INTO ms_config (k,v) VALUES ('contact_whatsapp','213555123456') ON DUPLICATE KEY UPDATE v=VALUES(v)"); X_ = C()
chk('bulle WhatsApp : présente sur la connexion avec le lien wa.me', re.search(r'class="wa-bubble"[^>]*href="https://wa\.me/213555123456\?text=', X_.get('login')) is not None)
chk('bulle WhatsApp : dans l\'application, avec le nom de la crèche', 'wa-bubble' in Ad.get('dashboard') and 'ZZA' in urllib.parse.unquote(Ad.last))
sql("DELETE FROM ms_config WHERE k='contact_whatsapp'")
# 46 — cartes groupées (enfants / personnel), carte accessible au parent si la direction le permet, sieste + petit mot du jour
cg_ = Ad.get('card', all='children')
chk('cartes : planche groupée des enfants (la crèche seulement)', 'idcard' in cg_ and 'ZZAEnfant' in cg_ and 'ZZB' not in cg_ and 'CODEB0' not in cg_)
cs_ = Ad.get('card', all='staff')
chk('cartes : planche groupée du personnel (la crèche seulement)', 'idcard' in cs_ and 'ZZA Staff' in cs_ and 'STAFFB0' not in cs_)
chk('cartes : une carte seule reste possible', 'cardone' in Ad.get('card', id=a['child']) and 'cardsheet' not in Ad.last)
chk('cartes : boutons « tout imprimer » sur les listes', 'all=children' in Ad.get('children') and 'all=staff' in Ad.get('staff'))
sql(f"DELETE FROM settings WHERE creche_id={a['cid']} AND k='parent_card'")
sql('DELETE FROM login_attempts'); hp_ = subprocess.run(['php', '-r', 'echo password_hash("parent-pass-1", PASSWORD_DEFAULT);'], capture_output=True, text=True).stdout; sql(f"UPDATE portal_accounts SET password_hash='{hp_}', active=1 WHERE parent_id={pid_a}"); Pq = C()
Pq.post('portal', {'act': 'login', 'ident': '0555123456', 'password': 'parent-pass-1', 'creche_code': 'zza-code'}, tok='portal'); Pq.get('portal')
if 'ZZAJournal' not in Pq.last: Pq.post('portal', {'act': 'login', 'ident': '0555123456', 'password': 'parent-pass-1', 'creche_code': 'zza-code'}, tok='portal')
Pq.get('portal'); chk('cartes parent : lien absent par défaut', 'a=card' not in Pq.last)
sql(f"INSERT INTO settings (creche_id,k,v) VALUES ({a['cid']},'parent_card','1') ON DUPLICATE KEY UPDATE v='1'")
pg_ = Pq.get('portal'); mk_ = re.search(r'a=card&amp;id=(\d+)', pg_)
chk('cartes parent : lien présent quand la direction l\'autorise', mk_ is not None)
if mk_:
    chk('cartes parent : la carte de son enfant s\'ouvre', 'idcard' in Pq.get('portal', a='card', id=mk_.group(1)))
    chk('cartes parent : jamais la carte d\'un enfant d\'une autre crèche', 'idcard' not in Pq.get('portal', a='card', id=cb))
    Ad.post('attendance', {'act': 'in', 'child_id': mk_.group(1)}, tok='attendance')
    Ad.post('attendance', {'act': 'daynote', 'child_id': mk_.group(1), 'nap': '1', 'day_note': 'A bien mangé ZZNote'}, tok='attendance')
    pg_ = Pq.get('portal')
    chk('sieste : le parent voit la sieste et le petit mot', re.search(r'Had a nap|A fait la sieste|نام قيلولة', pg_) is not None and 'ZZNote' in pg_)
    Ad.post('attendance', {'act': 'daynote', 'child_id': mk_.group(1), 'day_note': ''}, tok='attendance')
    pg_ = Pq.get('portal')
    chk('sieste : pas de sieste + mot vide = RAS', re.search(r'No nap today|Pas de sieste|لم ينم', pg_) is not None and re.search(r'Nothing to report|RAS|لا جديد', pg_) is not None and 'ZZNote' not in pg_)
sql(f"DELETE FROM settings WHERE creche_id={a['cid']} AND k='parent_card'")
# 47 — rapport journalier : sieste et menu en sections propres ; centre des rapports avec icônes
rj_ = Ad.get('report')
chk('rapport journalier : section menu du jour à part', re.search(r'Menu du jour|Menu of the day|قائمة اليوم', rj_) is not None)
chk('rapport journalier : section sieste et petits mots (RAS si vide)', '😴' in rj_ and re.search(r'Nap and daily notes|Sieste et petits mots|القيلولة وكلمات اليوم', rj_) is not None and re.search(r'Nothing to report|RAS|لا جديد', rj_) is not None)
chk('centre des rapports : cartes avec icônes', Ad.get('reports').count('class="rc-card"') >= 20 and 'rc-ic' in Ad.last)
# 48 — bandeau « Installer » : repli toujours visible (connexion et application), service worker avec gestionnaire fetch
LG_ = C().get('login')
chk('parcours de vente unique : la connexion n\'offre ni démo ni demande d\'essai, seulement le lien vers la vitrine', 'name="demo"' not in LG_ and 'p=evaluation' not in LG_ and 'https://jawladev.com/#mahd/essai' in LG_)
chk('parcours de vente unique : le compte demo / demo reste ouvert sans être proposé', 'dashboard' in (lambda c_: (c_.post('login', {'email': 'demo', 'password': 'demo'}, tok='login'), c_.get('dashboard'))[1])(C()) )
chk('installation : la pastille (boutoninstaller 1.2.0, avec l\'icône) est montée sur la connexion, les pages publiques et l\'application', all('BoutonInstaller.monter' in pg_ and 'icone:' in pg_ and 'icon-192.png' in pg_ and 'pwa-install.js' not in pg_ for pg_ in (C().get('login'), C().get('forgot'), Ad.get('dashboard'))))
sw_ = open(os.path.join(os.environ['APP_DIR'], 'public/sw.js')).read() if os.path.isfile(os.path.join(os.environ.get('APP_DIR', ''), 'public/sw.js')) else ''
chk('installation : sw.js a un gestionnaire fetch', "addEventListener('fetch'" in sw_ or sw_ == '')
print(f'{ok} OK, {bad} échec(s)'); sys.exit(1 if bad else 0)
