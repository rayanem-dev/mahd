<?php
/* Contenu de l'aide intégrée (bouton « ? »). Un sujet par page ; chaque personne ne voit que les sujets des pages qu'elle peut ouvrir.
   Chaque phrase est écrite en français, arabe et anglais (rx). */
function help_topics(): array
{
    return [
        'dashboard' => ['🏠', rx('Tableau de bord', 'لوحة القيادة', 'Dashboard'), [
            rx('Il résume la journée : enfants présents, équipe présente, alertes et menu du jour.', 'يلخص اليوم: الأطفال الحاضرون، الفريق الحاضر، التنبيهات وقائمة اليوم.', 'It summarises the day: children present, team present, alerts and today\'s menu.'),
            rx('Les boutons en haut ouvrent directement les pages que vous utilisez le plus.', 'الأزرار في الأعلى تفتح مباشرة الصفحات الأكثر استعمالا.', 'The buttons at the top open the pages you use most.'),
            rx('Les montants ne sont visibles que par la direction ou une personne ayant le droit « Finance ».', 'المبالغ لا يراها إلا المدير أو من لديه صلاحية «المالية».', 'Amounts are only visible to the director or someone with the "Finance" right.'),
        ]],
        'children' => ['🧸', rx('Enfants', 'الأطفال', 'Children'), [
            rx('Ajoutez un enfant avec « Ajouter » : nom, date de naissance, section, mensualité et date d\'inscription.', 'أضف طفلا بزر «إضافة»: الاسم، تاريخ الميلاد، القسم، المبلغ الشهري وتاريخ التسجيل.', 'Add a child with "Add": name, birth date, section, monthly fee and enrolment date.'),
            rx('Sur la fiche : parents, personnes autorisées à récupérer l\'enfant, allergies, vaccins et documents.', 'في البطاقة: الأولياء، الأشخاص المخوّلون باستلام الطفل، الحساسية، التلقيحات والوثائق.', 'On the child\'s page: parents, people allowed to pick up the child, allergies, vaccines and documents.'),
            rx('Chaque enfant a un code et une carte imprimable : le code sert au pointage (saisie, scan ou caméra).', 'لكل طفل رمز وبطاقة قابلة للطباعة: الرمز يستعمل في التسجيل (كتابة أو مسح أو كاميرا).', 'Each child has a code and a printable card: the code is used for attendance (typing, scanning or camera).'),
            rx('Quand un enfant part, changez son statut : il quitte les listes mais son historique reste.', 'عند مغادرة طفل غيّر حالته: يخرج من القوائم ويبقى سجله.', 'When a child leaves, change their status: they leave the lists but their history is kept.'),
        ]],
        'parents' => ['👪', rx('Parents', 'الأولياء', 'Parents'), [
            rx('Créez la fiche d\'un parent (nom, téléphone) puis liez-le à son ou ses enfants depuis la fiche enfant.', 'أنشئ بطاقة الولي (الاسم، الهاتف) ثم اربطه بطفله من بطاقة الطفل.', 'Create a parent (name, phone) then link them to their child(ren) from the child\'s page.'),
            rx('La direction peut inviter un parent à l\'espace Parents : il suit les présences, paiements et photos de son enfant, en lecture seule.', 'يمكن للإدارة دعوة الولي إلى فضاء الأولياء: يتابع حضور ومدفوعات وصور طفله للاطلاع فقط.', 'The director can invite a parent to the Parents space: they follow their child\'s attendance, payments and photos, read-only.'),
        ]],
        'attendance' => ['🕘', rx('Présences', 'الحضور', 'Attendance'), [
            rx('Onglet Enfants : saisissez ou scannez le code d\'un enfant pour noter l\'arrivée, puis le départ. Indiquez qui dépose et qui récupère.', 'تبويب الأطفال: اكتب أو امسح رمز الطفل لتسجيل الوصول ثم المغادرة. حدّد من أحضره ومن استلمه.', 'Children tab: type or scan a child\'s code to record arrival, then departure. Say who dropped off and who picked up.'),
            rx('Malade ou absence justifiée : utilisez les boutons dédiés, l\'enfant n\'est pas compté absent.', 'مريض أو غياب مبرّر: استعمل الأزرار الخاصة، فلا يحتسب الطفل غائبا.', 'Sick or excused: use the dedicated buttons, the child is not counted absent.'),
            rx('Onglet Équipe : réservé à la personne que la direction a désignée (droit « Pointer le personnel »), pour que personne ne pointe à la place d\'un collègue.', 'تبويب الفريق: مخصص للشخص الذي عيّنته الإدارة (صلاحية «تسجيل حضور الموظفين»)، حتى لا يسجّل أحد حضور زميله.', 'Team tab: reserved for the person the director designated ("Record staff attendance" right), so nobody records a colleague\'s attendance.'),
            rx('QR code : chaque enfant a une carte imprimable avec un QR code et un code-barres (fiche de l\'enfant, bouton Carte). Imprimez-la et remettez-la au parent.', 'رمز QR: لكل طفل بطاقة قابلة للطباعة عليها رمز QR وشريط الرمز (بطاقة الطفل، زر البطاقة). اطبعها وسلّمها للولي.', 'QR code: each child has a printable card with a QR code and a barcode (child page, Card button). Print it and give it to the parent.'),
            rx('Pour noter une arrivée ou un départ, scannez la carte avec un lecteur USB ou avec la caméra du téléphone (bouton caméra de la page Présences), ou tapez le numéro puis validez.', 'لتسجيل وصول أو مغادرة امسح البطاقة بقارئ USB أو بكاميرا الهاتف (زر الكاميرا في صفحة الحضور) أو اكتب الرقم ثم أكّد.', 'To record an arrival or departure, scan the card with a USB reader or the phone camera (camera button on the Attendance page), or type the number and confirm.'),
            rx('Plusieurs cartes à la fois : page Enfants, « Imprimer toutes les cartes » (toute la crèche ou une section). La direction peut aussi autoriser les parents à réimprimer la carte de leur enfant (Réglages).', 'عدة بطاقات دفعة واحدة: صفحة الأطفال، «طباعة كل البطاقات» (كل الحضانة أو قسم). ويمكن للإدارة السماح للأولياء بإعادة طباعة بطاقة طفلهم (الإعدادات).', 'Several cards at once: Children page, “Print all cards” (whole daycare or one section). The director can also let parents reprint their child\'s card (Settings).'),
]],
        'payments' => ['💰', rx('Paiements', 'المدفوعات', 'Payments'), [
            rx('Choisissez l\'enfant, le mois (ou frais d\'inscription, transport…) et le montant, puis enregistrez : un reçu est généré.', 'اختر الطفل والشهر (أو رسوم التسجيل، النقل…) والمبلغ ثم سجّل: يُنشأ وصل.', 'Pick the child, the month (or registration, transport…) and the amount, then save: a receipt is generated.'),
            rx('La liste des impayés montre qui doit quoi ; notez une promesse de paiement pour relancer au bon moment.', 'قائمة غير المسدّد تبيّن من عليه ماذا؛ سجّل وعد الدفع للتذكير في الوقت المناسب.', 'The unpaid list shows who owes what; note a payment promise to follow up at the right time.'),
            rx('Le reçu peut être imprimé ou envoyé au parent.', 'يمكن طباعة الوصل أو إرساله إلى الولي.', 'The receipt can be printed or sent to the parent.'),
        ]],
        'messages' => ['💬', rx('Communication', 'التواصل', 'Communication'), [
            rx('Les messages aux parents (arrivée, départ, paiement reçu, anniversaire…) sont préparés automatiquement à partir de modèles.', 'رسائل الأولياء (الوصول، المغادرة، استلام الدفع، عيد الميلاد…) تُحضَّر تلقائيا من نماذج.', 'Messages to parents (arrival, departure, payment received, birthday…) are prepared automatically from templates.'),
            rx('Vous relisez puis envoyez : rien ne part sans votre clic. Les modèles se modifient dans Réglages › Messages.', 'تراجعها ثم ترسلها: لا يُرسل شيء دون نقرتك. تعدّل النماذج من الإعدادات › الرسائل.', 'You review then send: nothing goes out without your click. Templates are edited in Settings › Messages.'),
        ]],
        'photos' => ['📷', rx('Photos', 'الصور', 'Photos'), [
            rx('Envoyez des photos et indiquez les enfants concernés : seuls leurs parents les voient.', 'أرسل الصور وحدّد الأطفال المعنيين: لا يراها إلا أولياؤهم.', 'Upload photos and tag the children concerned: only their parents see them.'),
            rx('Seuls les enfants dont les parents ont donné leur accord peuvent être choisis ; la direction enregistre cet accord.', 'يمكن اختيار الأطفال الذين وافق أولياؤهم فقط؛ وتسجّل الإدارة هذه الموافقة.', 'Only children whose parents have given consent can be picked; the director records that consent.'),
        ]],
        'staff' => ['👩‍🏫', rx('Personnel', 'الموظفون', 'Staff'), [
            rx('La fiche du personnel regroupe fonction, salaire, présences et paiements de salaire.', 'بطاقة الموظف تجمع الوظيفة والراتب والحضور ودفعات الراتب.', 'A staff page gathers job, salary, attendance and salary payments.'),
            rx('Créez les accès (identifiant et mot de passe) depuis la page Utilisateurs.', 'أنشئ حسابات الدخول (المعرّف وكلمة المرور) من صفحة المستخدمين.', 'Create logins (username and password) from the Users page.'),
        ]],
        'expenses' => ['💸', rx('Dépenses', 'المصاريف', 'Expenses'), [
            rx('Notez chaque dépense avec sa catégorie et, si possible, la photo de la facture.', 'سجّل كل مصروف مع فئته وإن أمكن صورة الفاتورة.', 'Record each expense with its category and, if possible, a photo of the invoice.'),
            rx('Les dépenses qui reviennent chaque mois (loyer, électricité…) peuvent être enregistrées une fois comme récurrentes.', 'المصاريف المتكررة كل شهر (الكراء، الكهرباء…) تسجَّل مرة واحدة كمتكررة.', 'Expenses that repeat monthly (rent, electricity…) can be saved once as recurring.'),
        ]],
        'reports' => ['📑', rx('Rapports', 'التقارير', 'Reports'), [
            rx('Le centre des rapports regroupe tout : rapport journalier et hebdomadaire, effectifs, présences, finances.', 'مركز التقارير يجمع كل شيء: التقرير اليومي والأسبوعي، الأعداد، الحضور، المالية.', 'The reports centre gathers everything: daily and weekly report, headcount, attendance, finance.'),
            rx('Chaque rapport s\'affiche à l\'écran, puis s\'exporte en Excel ou en PDF.', 'يُعرض كل تقرير على الشاشة ثم يُصدَّر إلى Excel أو PDF.', 'Each report is shown on screen, then exported to Excel or PDF.'),
            rx('Le rapport journalier peut être envoyé automatiquement par e-mail à l\'heure choisie.', 'يمكن إرسال التقرير اليومي تلقائيا بالبريد في الوقت المختار.', 'The daily report can be e-mailed automatically at the time you choose.'),
        ]],
        'users' => ['🔑', rx('Utilisateurs et droits', 'المستخدمون والصلاحيات', 'Users and rights'), [
            rx('Ajoutez une personne : choisissez sa fonction, puis cochez ses droits un par un.', 'أضف شخصا: اختر وظيفته ثم حدّد صلاحياته واحدة واحدة.', 'Add a person: pick their job, then tick their rights one by one.'),
            rx('« Pointer les enfants » et « Pointer le personnel » sont deux droits séparés : donnez le second uniquement à la personne désignée.', '«تسجيل حضور الأطفال» و«تسجيل حضور الموظفين» صلاحيتان منفصلتان: أعط الثانية فقط للشخص المعيّن.', '"Record children\'s attendance" and "Record staff attendance" are two separate rights: give the second only to the designated person.'),
            rx('Mot de passe oublié : ouvrez la personne, saisissez un nouveau mot de passe (8 caractères minimum) ou faites-en générer un, puis transmettez-le-lui.', 'كلمة مرور منسية: افتح بطاقة الشخص وأدخل كلمة مرور جديدة (8 أحرف على الأقل) أو أنشئ واحدة ثم سلّمها له.', 'Forgotten password: open the person, enter a new password (8 characters minimum) or have one generated, then pass it on.'),
        ]],
        'settings' => ['⚙️', rx('Réglages', 'الإعدادات', 'Settings'), [
            rx('Crèche : nom, téléphone, adresse. Apparence : logo et couleur. Horaires et règles, sections, messages.', 'الحضانة: الاسم، الهاتف، العنوان. المظهر: الشعار واللون. الأوقات والقواعد، الأقسام، الرسائل.', 'Crèche: name, phone, address. Appearance: logo and colour. Hours and rules, sections, messages.'),
            rx('Sauvegardes : vos données sont sauvegardées chaque nuit ; vous pouvez en créer une à tout moment, la télécharger ou restaurer votre crèche.', 'النسخ الاحتياطية: بياناتكم تُحفظ كل ليلة؛ يمكنكم إنشاء نسخة في أي وقت وتنزيلها أو استعادة حضانتكم.', 'Backups: your data is backed up every night; you can create one at any time, download it or restore your daycare.'),
        ]],
        'activity' => ['🧾', rx('Journal d\'activité', 'سجل النشاط', 'Activity log'), [
            rx('Il garde la trace de qui a fait quoi et quand (création, modification, suppression).', 'يحتفظ بأثر من فعل ماذا ومتى (إنشاء، تعديل، حذف).', 'It keeps track of who did what and when (create, edit, delete).'),
        ]],
    ];
}

/** Sujets de l'aide visibles par la personne connectée (pages qu'elle peut ouvrir). */
function help_visible(): array { return array_filter(help_topics(), fn($k) => can_page($k), ARRAY_FILTER_USE_KEY); }

/** Catégories de la demande d'assistance. */
function help_cats(): array
{
    return ['bug' => rx('Quelque chose ne marche pas', 'شيء لا يعمل', 'Something does not work'), 'howto' => rx('Je ne sais pas comment faire', 'لا أعرف كيف أفعل', 'I do not know how to do something'),
            'idea' => rx('Une idée ou une demande', 'فكرة أو طلب', 'An idea or a request'), 'other' => rx('Autre', 'أخرى', 'Other')];
}

/** E-mail de demande d'assistance : envoyé AU nom de la crèche (expéditeur = nom de la crèche, réponse = son adresse de contact) vers l'éditeur. Renvoie null si envoyé, sinon un message d'erreur court. */
function help_send(string $cat, string $msg, string $page): ?string
{
    $c = creche() ?: []; $u = user(); $E = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
    $to = ms_cfg('contact_email'); $o = mail_opts_for(cid());
    if ($o['reply_to'] === '' && filter_var((string)($u['contact_email'] ?? ''), FILTER_VALIDATE_EMAIL)) $o['reply_to'] = (string)$u['contact_email'];   // à défaut, l'adresse de la personne
    $cats = help_cats(); $catLabel = $cats[$cat] ?? $cats['other'];
    $subject = 'Mahd · assistance · ' . mb_substr((string)($c['name'] ?? ''), 0, 60) . ' · ' . $catLabel;
    $rows = [['Crèche', ($c['name'] ?? '') . ' (' . ($c['slug'] ?? '#' . cid()) . ')'], ['Personne', ($u['name'] ?? '') . ' — ' . ($u['role'] ?? '')], ['Contact', $o['reply_to'] ?: '—'],
             ['Page', $page], ['Catégorie', $catLabel], ['Version', APP_VERSION], ['Langue', lang()]];
    $tr = fn($r) => '<tr><td style="padding:6px 10px;color:#6b7280;border-bottom:1px solid #eef0f6">' . $E($r[0]) . '</td><td style="padding:6px 10px;border-bottom:1px solid #eef0f6">' . $E($r[1]) . '</td></tr>';
    $html = '<div style="font-family:system-ui,Segoe UI,Arial,sans-serif;max-width:600px"><h3 style="margin:0 0 10px">' . $E(rx('Demande d\'assistance', 'طلب مساعدة', 'Assistance request')) . '</h3>'
        . '<table style="width:100%;border-collapse:collapse;font-size:14px">' . implode('', array_map($tr, $rows)) . '</table>'
        . '<p style="margin:14px 0 4px;color:#6b7280;font-size:13px">' . $E(rx('Message', 'الرسالة', 'Message')) . '</p><div style="white-space:pre-wrap;background:#f7f8fd;border-radius:10px;padding:12px">' . $E($msg) . '</div></div>';
    $text = "Demande d'assistance\n" . implode("\n", array_map(fn($r) => $r[0] . ' : ' . $r[1], $rows)) . "\n\n" . $msg;
    return mail_send($to, $subject, $html, $text, [], $o);
}
