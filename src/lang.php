<?php
if (isset($_GET['lang']) && in_array($_GET['lang'], ['ar', 'fr', 'en'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
}
$GLOBALS['lang'] = $_SESSION['lang'] ?? ($GLOBALS['cfg']['default_lang'] ?? 'ar');

function lang(): string { return $GLOBALS['lang']; }
function dir_attr(): string { return lang() === 'ar' ? 'rtl' : 'ltr'; }

function t(string $k): string
{
    static $all = null;
    $all ??= [
        'ar' => [
            'app' => 'مهد', 'login' => 'تسجيل الدخول', 'logout' => 'خروج', 'email' => 'البريد الإلكتروني', 'password' => 'كلمة المرور',
            'bad_login' => 'بيانات الدخول غير صحيحة', 'forbidden' => 'غير مسموح',
            'dashboard' => 'لوحة القيادة', 'children' => 'الأطفال', 'parents' => 'الأولياء', 'staff' => 'الموظفون', 'attendance' => 'الحضور',
            'payments' => 'المدفوعات', 'messages' => 'التواصل', 'settings' => 'الإعدادات', 'creches' => 'الحضانات', 'users' => 'المستخدمون',
            'add' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف', 'save' => 'حفظ', 'cancel' => 'إلغاء', 'search' => 'بحث', 'file' => 'الملف', 'print' => 'طباعة',
            'confirm_delete' => 'هل أنت متأكد من الحذف؟', 'saved' => 'تم الحفظ', 'deleted' => 'تم الحذف', 'none' => 'لا شيء',
            'first_name' => 'الاسم', 'last_name' => 'اللقب', 'birth_date' => 'تاريخ الميلاد', 'gender' => 'الجنس', 'boy' => 'ذكر', 'girl' => 'أنثى',
            'section' => 'القسم', 'enroll_date' => 'تاريخ التسجيل', 'leave_date' => 'تاريخ المغادرة', 'monthly_fee' => 'الاشتراك الشهري', 'allergies' => 'الحساسية',
            'notes' => 'ملاحظات', 'status' => 'الحالة', 'active' => 'مسجّل', 'left' => 'غادر', 'reg_no' => 'رقم التسجيل', 'age' => 'العمر',
            'months' => 'شهرا', 'years' => 'سنوات', 'full_name' => 'الاسم الكامل', 'phone' => 'الهاتف', 'address' => 'العنوان', 'job' => 'الوظيفة',
            'relation' => 'القرابة', 'can_pickup' => 'مرخّص باستلام الطفل', 'father' => 'أب', 'mother' => 'أم', 'other' => 'آخر',
            'link_parent' => 'ربط ولي', 'child_card' => 'بطاقة الطفل', 'full_file' => 'الملف الكامل', 'print_card' => 'طباعة البطاقة',
            'salary' => 'الراتب', 'hire_date' => 'تاريخ التوظيف', 'total_salaries' => 'مجموع الرواتب',
            'present_now' => 'حاضر الآن', 'absent' => 'غائب', 'left_today' => 'غادر', 'check_in' => 'الوصول', 'check_out' => 'المغادرة',
            'scan_code' => 'امسح الرمز أو أدخله', 'scan' => 'تسجيل', 'camera' => 'الكاميرا', 'dropped_by' => 'أحضره', 'picked_by' => 'استلمه',
            'unknown_code' => 'رمز غير معروف', 'checked_in' => 'تم تسجيل وصول', 'checked_out' => 'تم تسجيل مغادرة', 'already_done' => 'الحضور مكتمل لهذا اليوم',
            'mark_in' => 'تسجيل وصول', 'mark_out' => 'تسجيل مغادرة', 'day' => 'اليوم', 'send_msg' => 'إرسال رسالة',
            'period' => 'الشهر', 'due' => 'المستحق', 'paid' => 'المدفوع', 'remaining' => 'المتبقي', 'paid_full' => 'مدفوع', 'partial' => 'جزئي', 'unpaid' => 'غير مدفوع',
            'add_payment' => 'تسجيل دفعة', 'amount' => 'المبلغ', 'method' => 'الطريقة', 'cash' => 'نقدا', 'transfer' => 'تحويل', 'cheque' => 'شيك', 'date' => 'التاريخ',
            'receipt' => 'وصل دفع', 'collected' => 'المحصّل', 'to_collect' => 'غير المحصّل', 'children_unpaid' => 'أطفال لم يدفعوا',
            'template' => 'نموذج', 'message' => 'الرسالة', 'open_whatsapp' => 'فتح واتساب', 'history' => 'السجل', 'compose' => 'رسالة جديدة', 'to' => 'إلى',
            'tpl_arrival' => 'وصل {child} إلى {creche} على الساعة {time}.', 'tpl_departure' => 'غادر {child} {creche} على الساعة {time}. شكرا لكم.',
            'tpl_absence' => 'السلام عليكم، لم يحضر {child} اليوم إلى {creche}. نرجو إبلاغنا بالسبب.',
            'tpl_payment' => 'السلام عليكم، نذكّركم بأن اشتراك {child} لشهر {period} غير مسدّد (المتبقي {remaining}). {creche}',
            'k_arrival' => 'وصول الطفل', 'k_departure' => 'خروج الطفل', 'k_absence' => 'الإعلام بالغياب', 'k_payment' => 'تذكير بالدفع', 'k_custom' => 'رسالة حرّة',
            'enabled' => 'مفعّل', 'creche_name' => 'اسم الحضانة', 'currency' => 'العملة', 'country_code' => 'رمز الدولة (الهاتف)', 'open_time' => 'وقت الفتح', 'close_time' => 'وقت الغلق',
            'sections' => 'الأقسام (مفصولة بفاصلة)', 'variables' => 'المتغيرات المتاحة', 'role' => 'الدور', 'director' => 'مدير', 'staff_role' => 'موظف', 'super' => 'مشرف عام',
            'switch_creche' => 'تغيير الحضانة', 'new_creche' => 'حضانة جديدة', 'creche_admin' => 'مدير الحضانة', 'present_today' => 'حاضرون اليوم', 'unpaid_month' => 'غير مدفوع هذا الشهر',
            'collected_month' => 'محصّل هذا الشهر', 'birthdays' => 'أعياد ميلاد هذا الشهر', 'alerts' => 'تنبيهات اليوم', 'no_alerts' => 'لا توجد تنبيهات',
            'absent_today' => 'غائبون اليوم', 'not_picked' => 'لم يغادروا بعد', 'all' => 'الكل', 'total' => 'المجموع', 'active_children' => 'الأطفال المسجّلون',
            'new_password' => 'كلمة مرور جديدة (اتركها فارغة للإبقاء)', 'name' => 'الاسم', 'welcome' => 'مرحبا', 'prev' => 'السابق', 'next' => 'التالي',
        ],
        'fr' => [
            'app' => 'Mahd', 'login' => 'Connexion', 'logout' => 'Déconnexion', 'email' => 'E-mail', 'password' => 'Mot de passe',
            'bad_login' => 'Identifiants incorrects', 'forbidden' => 'Accès refusé',
            'dashboard' => 'Tableau de bord', 'children' => 'Enfants', 'parents' => 'Parents', 'staff' => 'Personnel', 'attendance' => 'Présences',
            'payments' => 'Paiements', 'messages' => 'Communication', 'settings' => 'Réglages', 'creches' => 'Crèches', 'users' => 'Utilisateurs',
            'add' => 'Ajouter', 'edit' => 'Modifier', 'delete' => 'Supprimer', 'save' => 'Enregistrer', 'cancel' => 'Annuler', 'search' => 'Rechercher', 'file' => 'Dossier', 'print' => 'Imprimer',
            'confirm_delete' => 'Confirmer la suppression ?', 'saved' => 'Enregistré', 'deleted' => 'Supprimé', 'none' => 'Aucun',
            'first_name' => 'Prénom', 'last_name' => 'Nom', 'birth_date' => 'Date de naissance', 'gender' => 'Sexe', 'boy' => 'Garçon', 'girl' => 'Fille',
            'section' => 'Section', 'enroll_date' => "Date d'inscription", 'leave_date' => 'Date de départ', 'monthly_fee' => 'Mensualité', 'allergies' => 'Allergies',
            'notes' => 'Notes', 'status' => 'Statut', 'active' => 'Inscrit', 'left' => 'Parti', 'reg_no' => "N° d'inscription", 'age' => 'Âge',
            'months' => 'mois', 'years' => 'ans', 'full_name' => 'Nom complet', 'phone' => 'Téléphone', 'address' => 'Adresse', 'job' => 'Profession',
            'relation' => 'Lien', 'can_pickup' => 'Autorisé à récupérer', 'father' => 'Père', 'mother' => 'Mère', 'other' => 'Autre',
            'link_parent' => 'Lier un parent', 'child_card' => "Carte de l'enfant", 'full_file' => 'Dossier complet', 'print_card' => 'Imprimer la carte',
            'salary' => 'Salaire', 'hire_date' => "Date d'embauche", 'total_salaries' => 'Total des salaires',
            'present_now' => 'Présent', 'absent' => 'Absent', 'left_today' => 'Parti', 'check_in' => 'Arrivée', 'check_out' => 'Départ',
            'scan_code' => 'Scanner ou saisir le code', 'scan' => 'Valider', 'camera' => 'Caméra', 'dropped_by' => 'Déposé par', 'picked_by' => 'Récupéré par',
            'unknown_code' => 'Code inconnu', 'checked_in' => 'Arrivée enregistrée', 'checked_out' => 'Départ enregistré', 'already_done' => 'Présence déjà complète aujourd’hui',
            'mark_in' => 'Arrivée', 'mark_out' => 'Départ', 'day' => 'Jour', 'send_msg' => 'Envoyer un message',
            'period' => 'Mois', 'due' => 'Dû', 'paid' => 'Payé', 'remaining' => 'Reste', 'paid_full' => 'Payé', 'partial' => 'Partiel', 'unpaid' => 'Impayé',
            'add_payment' => 'Enregistrer un paiement', 'amount' => 'Montant', 'method' => 'Mode', 'cash' => 'Espèces', 'transfer' => 'Virement', 'cheque' => 'Chèque', 'date' => 'Date',
            'receipt' => 'Reçu de paiement', 'collected' => 'Encaissé', 'to_collect' => 'Reste à encaisser', 'children_unpaid' => 'Enfants impayés',
            'template' => 'Modèle', 'message' => 'Message', 'open_whatsapp' => 'Ouvrir WhatsApp', 'history' => 'Historique', 'compose' => 'Nouveau message', 'to' => 'À',
            'tpl_arrival' => '{child} est bien arrivé(e) à {creche} à {time}.', 'tpl_departure' => '{child} a quitté {creche} à {time}. Merci.',
            'tpl_absence' => "Bonjour, {child} n'est pas venu(e) aujourd'hui à {creche}. Merci de nous informer du motif.",
            'tpl_payment' => 'Bonjour, nous vous rappelons que la mensualité de {child} pour {period} est impayée (reste {remaining}). {creche}',
            'k_arrival' => "Arrivée de l'enfant", 'k_departure' => "Départ de l'enfant", 'k_absence' => "Information d'absence", 'k_payment' => 'Rappel de paiement', 'k_custom' => 'Message libre',
            'enabled' => 'Activé', 'creche_name' => 'Nom de la crèche', 'currency' => 'Devise', 'country_code' => 'Indicatif pays (téléphone)', 'open_time' => 'Ouverture', 'close_time' => 'Fermeture',
            'sections' => 'Sections (séparées par une virgule)', 'variables' => 'Variables disponibles', 'role' => 'Rôle', 'director' => 'Directeur', 'staff_role' => 'Employé', 'super' => 'Super admin',
            'switch_creche' => 'Changer de crèche', 'new_creche' => 'Nouvelle crèche', 'creche_admin' => 'Directeur de la crèche', 'present_today' => "Présents aujourd'hui", 'unpaid_month' => 'Impayés ce mois',
            'collected_month' => 'Encaissé ce mois', 'birthdays' => 'Anniversaires du mois', 'alerts' => "Alertes du jour", 'no_alerts' => 'Aucune alerte',
            'absent_today' => "Absents aujourd'hui", 'not_picked' => 'Pas encore partis', 'all' => 'Tous', 'total' => 'Total', 'active_children' => 'Enfants inscrits',
            'new_password' => 'Nouveau mot de passe (vide = inchangé)', 'name' => 'Nom', 'welcome' => 'Bonjour', 'prev' => 'Précédent', 'next' => 'Suivant',
        ],
    ];
    $all = array_replace_recursive($all, require __DIR__ . '/lang_extra.php');
    $all = array_replace_recursive($all, require __DIR__ . '/lang_extra2.php');
    $all = array_replace_recursive($all, require __DIR__ . '/lang_extra3.php');
    $all = array_replace_recursive($all, require __DIR__ . '/lang_extra4.php');
    $all = array_replace_recursive($all, require __DIR__ . '/lang_ms.php');
    $all = array_replace_recursive($all, require __DIR__ . '/lang_bk.php');
    $all = array_replace_recursive($all, require __DIR__ . '/lang_pw.php');
    $all = array_replace_recursive($all, require __DIR__ . '/lang_rp.php');
    $all = array_replace_recursive($all, require __DIR__ . '/lang_rc.php');
    $all = array_replace_recursive($all, require __DIR__ . '/lang_pt.php');
    $all = array_replace_recursive($all, require __DIR__ . '/lang_en.php');
    return $all[lang()][$k] ?? $all['fr'][$k] ?? $k;
}
