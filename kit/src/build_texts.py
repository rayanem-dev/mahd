# -*- coding: utf-8 -*-
"""Textes réseaux (packs + séries), e-mails vendeur HTML, pitch pour la vitrine (data.js)."""
import sys, os, json, html
sys.path.insert(0, os.path.dirname(__file__))
from content import L, URL, VITRINE, MAIL, BLUE, NAVY, PEACH, INK
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..')); K = os.path.join(ROOT, 'kit')
e = html.escape
TAGS = {'fr': '#Mahd #Crèche #GestionDeCrèche #Algérie #JawlaDev', 'en': '#Mahd #Daycare #Nursery #Algeria #JawlaDev', 'ar': '#مهد #حضانة #تسيير_الحضانات #الجزائر #JawlaDev'}
EMO = ['🏠', '👶', '📱', '💳', '💬', '👩‍🏫', '👪', '📷', '💸']

# ---- réseaux : 3 textes par langue (même forme que admin/reseaux-data.js : [libellé, texte], {lien} = lien suivi)
pack = {
 'fr': [["Présentation", "👶 Mahd : gérez votre crèche simplement.\n\n✅ Dossiers des enfants, allergies, vaccins, documents\n✅ Présences par QR code, arrivées et départs\n✅ Paiements suivis et relances en un clic\n✅ Messages prêts pour les parents\n\nEssayez la démo gratuite 👉 {lien}\n\n%s" % TAGS['fr']],
        ["Fonction : présences par QR code", "📱 Chaque enfant a sa carte QR : un scan à l'entrée, et l'arrivée est enregistrée.\nRetard, absence, maladie, qui dépose, qui récupère : tout est tracé.\n\nDécouvrez Mahd 👉 {lien}\n\n#Mahd #Crèche #Algérie #JawlaDev"],
        ["Essai", "Vous dirigez une crèche ? Fini les cahiers et les paiements suivis de mémoire.\nEssayez Mahd en un clic, sans compte 👉 {lien}\n\n#Mahd #Crèche #Algérie #JawlaDev"]],
 'en': [["Presentation", "👶 Mahd: run your daycare simply.\n\n✅ Children's files, allergies, vaccines, documents\n✅ QR-code attendance, arrivals and departures\n✅ Payments tracked, reminders in one click\n✅ Ready-made messages for parents\n\nTry the free demo 👉 {lien}\n\n%s" % TAGS['en']],
        ["Feature: QR-code attendance", "📱 Every child has a QR card: one scan at the door and the arrival is recorded.\nLate, absent, sick, who drops off, who picks up: everything is tracked.\n\nDiscover Mahd 👉 {lien}\n\n#Mahd #Daycare #Algeria #JawlaDev"],
        ["Trial", "Do you run a daycare? No more notebooks and payments tracked from memory.\nTry Mahd in one click, no account 👉 {lien}\n\n#Mahd #Daycare #Algeria #JawlaDev"]],
 'ar': [["تقديم", "👶 مهد : سيّر حضانتك ببساطة.\n\n✅ ملفات الأطفال والحساسية والتلقيحات والوثائق\n✅ الحضور برمز QR : الدخول والخروج\n✅ مدفوعات متابَعة وتذكير بنقرة واحدة\n✅ رسائل جاهزة للأولياء\n\nجرّب النسخة التجريبية المجانية 👉 {lien}\n\n%s" % TAGS['ar']],
        ["ميزة : الحضور برمز QR", "📱 لكل طفل بطاقة QR : مسح واحد عند الباب ويُسجَّل الوصول.\nتأخر، غياب، مرض، من أوصل ومن استلم : كل شيء مسجَّل.\n\nاكتشف مهد 👉 {lien}\n\n#مهد #حضانة #الجزائر #JawlaDev"],
        ["تجربة", "تدير حضانة؟ وداعا للدفاتر والمدفوعات المتابَعة من الذاكرة.\nجرّب مهد بنقرة واحدة ودون حساب 👉 {lien}\n\n#مهد #حضانة #الجزائر #JawlaDev"]],
}
series = {lg: [[t, f"{EMO[i]} {t} : {sub}\n\n" + "\n".join("• " + p for p in pts[:3]) + f"\n\nEssayez la démo 👉 {{lien}}\n\n{TAGS[lg]}" if lg == 'fr' else
               f"{EMO[i]} {t}: {sub}\n\n" + "\n".join("• " + p for p in pts[:3]) + f"\n\nTry the demo 👉 {{lien}}\n\n{TAGS[lg]}" if lg == 'en' else
               f"{EMO[i]} {t} : {sub}\n\n" + "\n".join("• " + p for p in pts[:3]) + f"\n\nجرّب النسخة التجريبية 👉 {{lien}}\n\n{TAGS[lg]}"] for i, (t, k, sub, pts) in enumerate(L[lg]['themes'])] for lg in L}
os.makedirs(f"{K}/social", exist_ok=True)
json.dump({'lien': 'https://jawladev.com/?s=<réseau>#mahd', 'packs': pack, 'series': series}, open(f"{K}/social/textes.json", 'w', encoding='utf8'), ensure_ascii=False, indent=1)

# ---- pitch (même forme que `pitch` dans assets/data.js : intro + groups [{titre, items}] + outro), trois langues
pitch = {lg: {'intro': L[lg]['intro'], 'groups': [{'title': t, 'items': pts} for (t, k, sub, pts) in L[lg]['themes']], 'outro': L[lg]['priv']} for lg in L}
json.dump({'pitch': pitch, 'tagline': {lg: L[lg]['slogan'] for lg in L}}, open(f"{K}/pitch.json", 'w', encoding='utf8'), ensure_ascii=False, indent=1)

# ---- e-mails vendeur (HTML mis en page, prêts à envoyer) : points importants puis proposition d'essai gratuit
T = {
 'fr': dict(sig="Cordialement,<br><b>JawlaDev</b>", btn="Essayer la démo gratuite", pre="Points importants", greet="Bonjour,", stop="Si vous ne souhaitez plus recevoir de messages, répondez STOP.",
   kinds={'premier': ("Gérer votre crèche plus simplement", "Je vous contacte car Mahd peut vous faire gagner du temps chaque jour dans votre crèche.", ["Dossier complet de chaque enfant : parents, allergies, vaccins, documents","Présences par QR code : un scan à l'entrée, arrivée et départ enregistrés","Paiements suivis, promesses de paiement, relance en un clic","Messages aux parents prêts à envoyer sur WhatsApp","Espace parents : présence, mensualités et reçus sur leur téléphone","Photos partagées avec l'accord des parents","En français, en arabe et en anglais, sur ordinateur et téléphone"], "Je vous propose un essai gratuit : la démo s'ouvre en un clic, sans inscription, avec des données fictives."),
          'direction': ("Pour la direction : voir toute la crèche d'un coup d'œil", "Mahd donne à la direction une vue claire de la journée et des finances.", ["Tableau de bord : présents, impayés, encaissements du mois","Capacité par section et alerte si trop d'enfants par éducatrice","Alertes médicales des enfants présents et vaccins en retard","Rapport quotidien envoyé par e-mail à la direction","Dépenses, résultat du mois et 20 rapports en Excel et PDF","Une personne = un accès, avec les droits choisis par la direction ; vos données restent protégées"], "Je serais heureux de vous présenter Mahd en quelques minutes, ou vous pouvez l'essayer vous-même gratuitement."),
          'relance': ("Avez-vous pu essayer Mahd ?", "Je me permets de revenir vers vous au sujet de Mahd, notre logiciel de gestion de crèche.", ["La démo est gratuite et s'ouvre en un clic","Vous pouvez tester les présences par QR code et les paiements avec des données fictives","Je reste disponible pour répondre à vos questions"], "Souhaitez-vous que je vous présente l'outil ou que je prépare une démonstration avec votre organisation ?"),
          'court': ("Message court (WhatsApp / SMS)", "", [], "")},
   short="Bonjour, je vous présente Mahd, un logiciel de gestion de crèche : dossiers, présences par QR code, paiements, messages aux parents. Essai gratuit en un clic, sans compte : " + URL),
 'en': dict(sig="Kind regards,<br><b>JawlaDev</b>", btn="Try the free demo", pre="Key points", greet="Hello,", stop="If you no longer wish to receive messages, reply STOP.",
   kinds={'premier': ("Run your daycare more simply", "I'm reaching out because Mahd can save you time every day in your daycare.", ["A complete file for every child: parents, allergies, vaccines, documents","QR-code attendance: one scan at the door, arrival and departure recorded","Payments tracked, payment promises, one-click reminders","Messages to parents ready to send on WhatsApp","Parents' space: attendance, monthly fees and receipts on their phone","Photos shared with parents' consent","In French, Arabic and English, on computer and phone"], "I'd like to offer a free trial: the demo opens in one click, no sign-up, with sample data."),
          'direction': ("For management: see the whole daycare at a glance", "Mahd gives management a clear view of the day and of finances.", ["Dashboard: attendance, unpaid fees, this month's collections","Capacity by section and an alert for too many children per educator","Medical alerts for children present and overdue vaccines","Daily report sent by e-mail to management","Expenses, monthly result and 20 reports in Excel and PDF","One person = one login, with the rights the director chooses; your data stays protected"], "I'd be glad to present Mahd in a few minutes, or you can try it yourself for free."),
          'relance': ("Did you get a chance to try Mahd?", "I'm following up about Mahd, our daycare management software.", ["The demo is free and opens in one click","You can test QR-code attendance and payments with sample data","I'm available to answer your questions"], "Would you like me to present the tool or prepare a demonstration for your organisation?"),
          'court': ("Short message (WhatsApp / SMS)", "", [], "")},
   short="Hello, I'd like to introduce Mahd, daycare management software: children's files, QR-code attendance, payments, messages to parents. Free trial in one click, no account: " + URL),
 'ar': dict(sig="مع أطيب التحيات،<br><b>JawlaDev</b>", btn="جرّب النسخة التجريبية المجانية", pre="أهم النقاط", greet="السلام عليكم،", stop="إن لم ترغبوا في تلقي رسائل أخرى فأجيبوا بكلمة STOP.",
   kinds={'premier': ("تسيير حضانتكم بطريقة أبسط", "أتواصل معكم لأن مهد يمكنه توفير وقتكم كل يوم في الحضانة.", ["ملف كامل لكل طفل : الأولياء، الحساسية، التلقيحات، الوثائق","الحضور برمز QR : مسح واحد عند الباب فيُسجَّل الدخول والخروج","مدفوعات متابَعة ووعود دفع وتذكير بنقرة واحدة","رسائل للأولياء جاهزة للإرسال عبر واتساب","فضاء للأولياء : الحضور والاشتراكات والوصولات على هاتفهم","صور تُشارك بموافقة الأولياء","بالعربية والفرنسية والإنجليزية، على الحاسوب والهاتف"], "أقترح عليكم تجربة مجانية : تُفتح النسخة التجريبية بنقرة واحدة دون تسجيل وببيانات وهمية."),
          'direction': ("للإدارة : رؤية الحضانة كلها في لمحة", "يمنح مهد الإدارة رؤية واضحة لليوم وللمالية.", ["لوحة قيادة : الحاضرون، غير المدفوع، المحصَّل هذا الشهر","الطاقة حسب القسم وتنبيه عند كثرة الأطفال لكل مربية","تنبيهات طبية للأطفال الحاضرين وتلقيحات متأخرة","تقرير يومي يُرسل بالبريد الإلكتروني إلى الإدارة","مصاريف ونتيجة الشهر و20 تقريرا بصيغة Excel وPDF","شخص واحد = دخول واحد بصلاحيات يحددها المدير، وبياناتكم تبقى محمية"], "يسعدني أن أقدّم لكم مهد في دقائق، أو يمكنكم تجربته بأنفسكم مجانا."),
          'relance': ("هل تمكّنتم من تجربة مهد؟", "أعود إليكم بخصوص مهد، برنامج تسيير الحضانات.", ["النسخة التجريبية مجانية وتُفتح بنقرة واحدة","يمكنكم تجربة الحضور برمز QR والمدفوعات ببيانات وهمية","أنا رهن إشارتكم للإجابة عن أسئلتكم"], "هل تودون أن أقدّم لكم الأداة أو أن أحضّر عرضا خاصا بمؤسستكم؟"),
          'court': ("رسالة قصيرة (واتساب / SMS)", "", [], "")},
   short="السلام عليكم، أقدّم لكم مهد، برنامج لتسيير الحضانات : ملفات الأطفال، الحضور برمز QR، المدفوعات، الرسائل للأولياء. تجربة مجانية بنقرة واحدة ودون حساب : " + URL),
}
os.makedirs(f"{K}/emails", exist_ok=True)
for lg, t in T.items():
    d = L[lg]['dir']; al = 'right' if d == 'rtl' else 'left'
    for kind, (subject, opening, pts, close) in t['kinds'].items():
        if kind == 'court':
            open(f"{K}/emails/court-{lg}.txt", 'w', encoding='utf8').write(t['short'] + "\n"); continue
        lis = "".join(f"<li style='margin:6px 0'>{e(p)}</li>" for p in pts)
        h = f"""<!doctype html><html lang="{lg}" dir="{d}"><head><meta charset="utf-8"><title>{e(subject)}</title>{'<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700&display=swap" rel="stylesheet">' if lg == 'ar' else ''}</head>
<body style="margin:0;background:#f3f6fa;font-family:{'Cairo,Tahoma,Arial,sans-serif' if lg == 'ar' else 'Arial,Helvetica,sans-serif'};color:{INK}"><div dir="{d}" style="max-width:620px;margin:0 auto;padding:20px;direction:{d};text-align:{al}">
<div dir="{d}" style="background:{NAVY};color:#fff;border-radius:12px 12px 0 0;padding:18px 24px;font-size:20px;font-weight:bold;direction:{d};text-align:{al}">Mahd · {e(L[lg]['tag'])}</div>
<div dir="{d}" style="background:#fff;padding:24px;border-radius:0 0 12px 12px;line-height:1.6;font-size:15px;direction:{d};text-align:{al}">
<p>{e(t['greet'])}</p><p>{e(opening)}</p>
<div dir="{d}" style="background:#eef3f9;border-radius:10px;padding:6px 18px;margin:16px 0;direction:{d};text-align:{al}"><p style="margin:10px 0 0;font-weight:bold;color:{NAVY}">{e(t['pre'])}</p><ul dir="{d}" style="padding-{'right' if d == 'rtl' else 'left'}:20px;padding-{'left' if d == 'rtl' else 'right'}:0;margin:6px 0 10px;text-align:{al}">{lis}</ul></div>
<p>{e(close)}</p>
<p style="text-align:center;margin:22px 0"><a href="{URL}" style="background:{BLUE};color:#fff;text-decoration:none;padding:13px 26px;border-radius:10px;font-weight:bold;display:inline-block">{e(t['btn'])}</a></p>
<p>{t['sig']}<br><a href="mailto:{MAIL}" style="color:{BLUE}">{MAIL}</a> · <a href="{VITRINE}" style="color:{BLUE}">jawladev.com</a></p>
<p style="font-size:12px;color:#7a8794;border-top:1px solid #e3e9f0;padding-top:10px">{e(t['stop'])}</p></div></div></body></html>"""
        open(f"{K}/emails/{kind}-{lg}.html", 'w', encoding='utf8').write(h)
print('ok')
