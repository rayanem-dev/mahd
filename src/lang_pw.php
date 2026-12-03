<?php
// Traductions « mot de passe oublié ». Clé absente = français.
return [
    'ar' => [
        'pw_forgot' => 'نسيت كلمة المرور؟', 'pw_forgot_intro' => 'أدخل بريدك الإلكتروني وسنرسل لك رابطًا لاختيار كلمة مرور جديدة.', 'pw_send_link' => 'إرسال الرابط',
        'pw_sent' => 'إذا كان هذا البريد مسجلًا، فقد أُرسل إليه رابط لإعادة التعيين (صالح لمدة ساعتين). تحقق أيضًا من البريد غير المرغوب فيه.',
        'pw_sent_help' => 'لم يصلك شيء؟ اطلب من مدير الحضانة إعادة تعيين كلمة المرور، أو راسلنا : {email}',
        'pw_new' => 'كلمة مرور جديدة', 'pw_repeat' => 'أعد كتابة كلمة المرور', 'pw_done' => 'تم تغيير كلمة المرور. يمكنك تسجيل الدخول.',
        'pw_bad_link' => 'هذا الرابط غير صالح أو انتهت صلاحيته أو سبق استعماله.', 'pw_err_short' => 'كلمة المرور قصيرة (8 أحرف على الأقل).', 'pw_err_match' => 'كلمتا المرور غير متطابقتين.', 'pw_err_token' => 'الرابط غير صالح.',
        'pw_mail_subject' => 'مهد : إعادة تعيين كلمة المرور', 'pw_mail_body' => "مرحبا {name}،\n\nلاختيار كلمة مرور جديدة افتح هذا الرابط (صالح لمدة {h} ساعات، يُستعمل مرة واحدة) :\n{url}\n\nإذا لم تطلب ذلك فتجاهل هذه الرسالة.",
        'pw_link_btn' => 'رابط إعادة تعيين كلمة المرور', 'pw_link_ready' => 'رابط إعادة التعيين جاهز (صالح ساعتين، مرة واحدة)', 'pw_link_wa' => 'إرسال عبر واتساب',
        'pw_link_msg' => 'مرحبا {name}، لاختيار كلمة مرور جديدة في مهد : {url} (صالح ساعتين)',
    ],
    'fr' => [
        'pw_forgot' => 'Mot de passe oublié ?', 'pw_forgot_intro' => 'Saisissez votre e-mail : nous vous envoyons un lien pour choisir un nouveau mot de passe.', 'pw_send_link' => 'Envoyer le lien',
        'pw_sent' => "Si cet e-mail est enregistré, un lien de réinitialisation vient d'être envoyé (valable 2 heures). Pensez à vérifier les courriers indésirables.",
        'pw_sent_help' => "Rien reçu ? Demandez à votre directeur de réinitialiser votre mot de passe, ou écrivez-nous : {email}",
        'pw_new' => 'Nouveau mot de passe', 'pw_repeat' => 'Répétez le mot de passe', 'pw_done' => 'Mot de passe modifié. Vous pouvez vous connecter.',
        'pw_bad_link' => "Ce lien n'est pas valable : expiré, déjà utilisé ou incorrect.", 'pw_err_short' => 'Mot de passe trop court (8 caractères minimum).', 'pw_err_match' => 'Les deux mots de passe ne sont pas identiques.', 'pw_err_token' => 'Lien invalide.',
        'pw_mail_subject' => 'Mahd : réinitialisation du mot de passe', 'pw_mail_body' => "Bonjour {name},\n\nPour choisir un nouveau mot de passe, ouvrez ce lien (valable {h} h, utilisable une seule fois) :\n{url}\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message.",
        'pw_link_btn' => 'Lien de réinitialisation du mot de passe', 'pw_link_ready' => 'Lien de réinitialisation prêt (valable 2 h, usage unique)', 'pw_link_wa' => 'Envoyer par WhatsApp',
        'pw_link_msg' => 'Bonjour {name}, pour choisir un nouveau mot de passe sur Mahd : {url} (valable 2 h)',
    ],
    'en' => [
        'pw_forgot' => 'Forgot your password?', 'pw_forgot_intro' => 'Enter your e-mail and we will send you a link to choose a new password.', 'pw_send_link' => 'Send the link',
        'pw_sent' => 'If this e-mail is registered, a reset link has just been sent (valid for 2 hours). Check your spam folder too.',
        'pw_sent_help' => 'Nothing received? Ask your director to reset your password, or write to us: {email}',
        'pw_new' => 'New password', 'pw_repeat' => 'Repeat the password', 'pw_done' => 'Password changed. You can now sign in.',
        'pw_bad_link' => 'This link is not valid: expired, already used or incorrect.', 'pw_err_short' => 'Password too short (8 characters minimum).', 'pw_err_match' => 'The two passwords do not match.', 'pw_err_token' => 'Invalid link.',
        'pw_mail_subject' => 'Mahd: password reset', 'pw_mail_body' => "Hello {name},\n\nTo choose a new password, open this link (valid for {h} h, single use):\n{url}\n\nIf you did not ask for this, ignore this message.",
        'pw_link_btn' => 'Password reset link', 'pw_link_ready' => 'Reset link ready (valid 2 h, single use)', 'pw_link_wa' => 'Send via WhatsApp',
        'pw_link_msg' => 'Hello {name}, to choose a new password on Mahd: {url} (valid 2 h)',
    ],
];
