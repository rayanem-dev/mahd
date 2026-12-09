<?php
declare(strict_types=1);
/**
 * Démonstration en un clic (norme JawlaDev : « demo / demo »).
 * - Active seulement si config.php contient 'demo' => true.
 * - Une crèche fictive isolée (compte « demo », rôle directeur de CETTE crèche uniquement), données 100 % inventées.
 * - Remise à zéro automatique : la crèche est recréée si elle a plus de 30 minutes.
 */

function demo_enabled(): bool { return !empty($GLOBALS['cfg']['demo']); }

/** Connecte le visiteur à la crèche de démonstration (la recrée si besoin). */
function demo_login(string $as = 'director'): void
{
    if (!demo_enabled()) { http_response_code(404); exit('404'); }
    $u = row("SELECT * FROM users WHERE email='demo'");
    $fresh = false;
    if ($u && $u['creche_id']) {
        $at = val("SELECT v FROM settings WHERE creche_id=? AND k='demo_seeded_at'", [$u['creche_id']]);
        $dl = val("SELECT v FROM settings WHERE creche_id=? AND k='demo_lang'", [$u['creche_id']]);
        $fresh = $at && (time() - (int)$at) < 1800 && $dl === lang();   // recréée aussi si la langue change
    }
    if (!$fresh) {
        if ($u && $u['creche_id']) q('DELETE FROM creches WHERE id=?', [$u['creche_id']]);   // cascade : tout part avec la crèche
        q("DELETE FROM users WHERE email='demo'");
        $u = demo_seed();
    }
    session_regenerate_id(true);
    unset($_SESSION['portal']);
    $cid = (int)$u['creche_id'];
    if ($as === 'parent' && ($pa = row('SELECT id, parent_id FROM portal_accounts WHERE creche_id=? ORDER BY id LIMIT 1', [$cid]))) {
        unset($_SESSION['uid']);   // espace parents : session séparée de celle de l'équipe (comme pt_login)
        $_SESSION['portal'] = ['aid' => (int)$pa['id'], 'cid' => $cid, 'pid' => (int)$pa['parent_id']];
        return;
    }
    $st = $as === 'staff' ? row("SELECT id FROM users WHERE creche_id=? AND email='demo.staff'", [$cid]) : null;
    $_SESSION['uid'] = (int)($st['id'] ?? $u['id']);
}

/** Crée la crèche fictive et renvoie le compte « demo ». */
function demo_seed(): array
{
    $fr = lang() !== 'ar';
    // Anglais : mêmes données fictives, libellés traduits (les noms propres restent identiques).
    $en = [
        'Crèche Les Petits Pas (démo)' => 'Little Steps Nursery (demo)', 'Crèche Les Petits Pas' => 'Little Steps Nursery', 'Ville fictive' => 'Fictional town',
        'Directrice (démo)' => 'Director (demo)', 'Bébés' => 'Babies', 'Moyens' => 'Toddlers', 'Grands' => 'Preschool',
        'Arachides' => 'Peanuts', 'Lait de vache' => 'Cow\'s milk', 'Œufs' => 'Eggs', 'Asthme léger' => 'Mild asthma',
        'Salarié(e)' => 'Employee', 'Tante de ' => 'Aunt of ', 'Tante' => 'Aunt', 'Fièvre' => 'Fever', 'Voyage en famille' => 'Family trip',
        'Éducatrice' => 'Educator', 'Cuisinière' => 'Cook', 'ROR (rougeole)' => 'MMR (measles)', 'DTCoq rappel' => 'DTP booster',
        'Purée de légumes et poulet' => 'Vegetable purée with chicken', 'Compote de pomme' => 'Apple sauce', 'Sans arachides' => 'Peanut-free',
    ];
    $T = static fn(?string $x): ?string => $x !== null && lang() === 'en' ? ($en[$x] ?? $x) : $x;
    $today = date('Y-m-d');
    $thisMonth = date('Y-m');
    $lastMonth = date('Y-m', strtotime('first day of last month'));
    $year = school_year_of();
    $ago = fn(int $months) => date('Y-m-d', strtotime("-$months months"));

    q('INSERT INTO creches (name, phone, address, currency, open_time, close_time) VALUES (?,?,?,?,?,?)',
        [$fr ? $T('Crèche Les Petits Pas (démo)') : 'حضانة الخطوات الصغيرة (تجريبية)', null, $fr ? $T('Ville fictive') : 'مدينة افتراضية', 'DA', '07:00:00', '18:00:00']);
    $cid = (int)db()->lastInsertId();
    q("INSERT INTO users (creche_id,name,email,password_hash,role) VALUES (?,?,?,?,'director')",
        [$cid, $fr ? $T('Directrice (démo)') : 'المديرة (تجريبي)', 'demo', password_hash('demo', PASSWORD_DEFAULT)]);
    $uid = (int)db()->lastInsertId();

    $sections = $fr ? array_map($T, ['Bébés', 'Moyens', 'Grands']) : ['الرضّع', 'المتوسطون', 'الكبار'];
    $set = ['sections' => implode(',', $sections), 'currency_label' => 'DA', 'country_code' => '213', 'late_after' => '09:00', 'ratio_max' => '6', 'demo_seeded_at' => (string)time(), 'demo_lang' => lang()];
    foreach ($set as $k => $v) q('INSERT INTO settings (creche_id,k,v) VALUES (?,?,?)', [$cid, $k, $v]);
    foreach ([[$sections[0], 5], [$sections[1], 6], [$sections[2], 6]] as [$n, $cap]) q('INSERT INTO section_capacity (creche_id,name,capacity) VALUES (?,?,?)', [$cid, $n, $cap]);

    // [prénom, nom, sexe, âge en mois, section (0..2), mensualité, allergies, note médicale]
    $kids = $fr ? [
        ['Yanis', 'Benali', 'M', 10, 0, 16000, null, null], ['Lina', 'Hamidi', 'F', 14, 0, 16000, 'Arachides', null],
        ['Adam', 'Kaci', 'M', 20, 0, 16000, null, null], ['Inès', 'Merabet', 'F', 17, 0, 16000, null, 'Asthme léger'],
        ['Rayan', 'Boudiaf', 'M', 28, 1, 15000, null, null], ['Sara', 'Cherif', 'F', 30, 1, 15000, 'Lait de vache', null],
        ['Ilyes', 'Mansouri', 'M', 33, 1, 15000, null, null], ['Maya', 'Touati', 'F', 26, 1, 15000, null, null],
        ['Amine', 'Haddad', 'M', 44, 2, 14000, null, null], ['Nour', 'Belkacem', 'F', 48, 2, 14000, null, null],
        ['Anis', 'Zerrouki', 'M', 40, 2, 14000, 'Œufs', null], ['Dina', 'Lounis', 'F', 52, 2, 14000, null, null],
    ] : [
        ['ياسين', 'بن علي', 'M', 10, 0, 16000, null, null], ['لينا', 'حميدي', 'F', 14, 0, 16000, 'الفول السوداني', null],
        ['آدم', 'قاسي', 'M', 20, 0, 16000, null, null], ['إيناس', 'مرابط', 'F', 17, 0, 16000, null, 'ربو خفيف'],
        ['ريان', 'بوضياف', 'M', 28, 1, 15000, null, null], ['سارة', 'شريف', 'F', 30, 1, 15000, 'حليب البقر', null],
        ['إلياس', 'منصوري', 'M', 33, 1, 15000, null, null], ['مايا', 'التواتي', 'F', 26, 1, 15000, null, null],
        ['أمين', 'حداد', 'M', 44, 2, 14000, null, null], ['نور', 'بلقاسم', 'F', 48, 2, 14000, null, null],
        ['أنيس', 'زروقي', 'M', 40, 2, 14000, 'البيض', null], ['دينا', 'لونيس', 'F', 52, 2, 14000, null, null],
    ];
    if ($fr) foreach ($kids as &$kk) { $kk[6] = $T($kk[6]); $kk[7] = $T($kk[7]); } unset($kk);
    $parentNames = $fr
        ? ['Karim Benali', 'Samia Hamidi', 'Walid Kaci', 'Nadia Merabet', 'Farid Boudiaf', 'Amel Cherif', 'Sofiane Mansouri', 'Leila Touati', 'Bilal Haddad', 'Yasmine Belkacem', 'Mourad Zerrouki', 'Hanane Lounis']
        : ['كريم بن علي', 'سامية حميدي', 'وليد قاسي', 'نادية مرابط', 'فريد بوضياف', 'أمال شريف', 'سفيان منصوري', 'ليلى التواتي', 'بلال حداد', 'ياسمين بلقاسم', 'مراد زروقي', 'حنان لونيس'];

    $ids = [];
    foreach ($kids as $i => [$fn, $ln, $g, $months, $sec, $fee, $all, $med]) {
        $n = $i + 1;
        q('INSERT INTO parents (creche_id,full_name,phone,job) VALUES (?,?,?,?)', [$cid, $parentNames[$i], sprintf('0555 000 %03d', $n), $fr ? $T('Salarié(e)') : 'موظف(ة)']);
        $pid = (int)db()->lastInsertId();
        // un enfant a un anniversaire ce mois-ci
        $birth = $i === 6 ? date('Y-m-d', strtotime('-3 years -1 day')) : date('Y-m-d', strtotime("-$months months"));
        q("INSERT INTO children (creche_id,reg_no,code,first_name,last_name,birth_date,gender,section,school_year,enroll_date,monthly_fee,registration_fee,transport_fee,allergies,medical_notes,status)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'active')",
            [$cid, $n, sprintf('DEMO%06d', $n), $fn, $ln, $birth, $g, $sections[$sec], $year, $ago(6), $fee, 5000, $i === 3 ? 3000 : 0, $all, $med]);
        $kid = (int)db()->lastInsertId();
        $ids[$i] = ['id' => $kid, 'fee' => $fee, 'pid' => $pid];
        q('INSERT INTO child_parent (child_id,parent_id,relation,can_pickup) VALUES (?,?,?,1)', [$kid, $pid, $i % 2 ? 'mother' : 'father']);
        if ($i < 4) q('INSERT INTO authorized_pickups (creche_id,child_id,full_name,relation,phone) VALUES (?,?,?,?,?)',
            [$cid, $kid, $fr ? $T('Tante de ') . $fn : 'خالة ' . $fn, $fr ? $T('Tante') : 'خالة', sprintf('0555 001 %03d', $n)]);
    }
    // liste d'attente + un enfant parti
    foreach ([[13, $fr ? $T('Ayoub') : 'أيوب', $fr ? $T('Saadi') : 'سعدي', 'waiting'], [14, $fr ? $T('Celia') : 'سيليا', $fr ? $T('Ferhat') : 'فرحات', 'waiting'], [15, $fr ? $T('Zakaria') : 'زكرياء', $fr ? $T('Bouchama') : 'بوشامة', 'left']] as [$n, $fn, $ln, $st]) {
        q("INSERT INTO children (creche_id,reg_no,code,first_name,last_name,birth_date,gender,section,school_year,enroll_date,leave_date,monthly_fee,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [$cid, $n, sprintf('DEMO%06d', $n), $fn, $ln, $ago(24), 'M', $sections[1], $year, $st === 'left' ? $ago(8) : $today, $st === 'left' ? $ago(1) : null, 15000, $st]);
    }

    // présences d'aujourd'hui : 8 présents (dont 1 en retard, 2 déjà partis), 1 malade, 1 justifié
    $in = ['07:35', '07:50', '08:05', '08:15', '08:30', '08:45', '09:20', '08:55'];
    for ($i = 0; $i < 8; $i++) {
        $out = in_array($i, [1, 4], true) ? '12:30:00' : null;
        q('INSERT INTO attendance (creche_id,child_id,day,check_in,check_out,dropped_by,picked_by) VALUES (?,?,?,?,?,?,?)',
            [$cid, $ids[$i]['id'], $today, $in[$i] . ':00', $out, $parentNames[$i], $out ? $parentNames[$i] : null]);
    }
    // sieste et petit mot du jour (mot vide = RAS) pour quelques enfants présents
    $napNotes = [0 => [1, $fr ? 'A bien mangé et dormi 1 h 30' : 'أكل جيدا ونام ساعة ونصف'], 2 => [1, ''], 3 => [0, $fr ? 'Pas de sieste, un peu agité' : 'لم ينم، كان متعبا قليلا'], 5 => [1, ''], 7 => [1, $fr ? 'A fait ses premiers pas !' : 'خطا خطواته الأولى!']];
    foreach ($napNotes as $i => [$nap, $note]) q('UPDATE attendance SET nap=?, day_note=? WHERE creche_id=? AND child_id=? AND day=?', [$nap, $note !== '' ? $note : null, $cid, $ids[$i]['id'], $today]);
    q("INSERT INTO attendance (creche_id,child_id,day,status,note) VALUES (?,?,?,'sick',?)", [$cid, $ids[8]['id'], $today, $fr ? $T('Fièvre') : 'حمّى']);
    q("INSERT INTO attendance (creche_id,child_id,day,status,note) VALUES (?,?,?,'excused',?)", [$cid, $ids[9]['id'], $today, $fr ? $T('Voyage en famille') : 'سفر عائلي']);

    // paiements : mois dernier tous payés ; ce mois-ci 8 sur 12 (1 partiel)
    foreach ($ids as $i => $k) {
        q("INSERT INTO payments (creche_id,child_id,period,amount,paid_at,method,kind,created_by) VALUES (?,?,?,?,?,'cash','monthly',?)", [$cid, $k['id'], $lastMonth, $k['fee'], date('Y-m-05', strtotime('first day of last month')), $uid]);
        if ($i < 7) q("INSERT INTO payments (creche_id,child_id,period,amount,paid_at,method,kind,created_by) VALUES (?,?,?,?,?,'cash','monthly',?)", [$cid, $k['id'], $thisMonth, $k['fee'], $today, $uid]);
        if ($i === 7) q("INSERT INTO payments (creche_id,child_id,period,amount,paid_at,method,kind,created_by) VALUES (?,?,?,?,?,'cash','monthly',?)", [$cid, $k['id'], $thisMonth, 8000, $today, $uid]);
        q("INSERT INTO payments (creche_id,child_id,period,amount,paid_at,method,kind,created_by) VALUES (?,?,?,?,?,'cash','registration',?)", [$cid, $k['id'], $year, 5000, $ago(6), $uid]);
    }
    q("INSERT INTO payment_promises (creche_id,child_id,kind,period,promised_date) VALUES (?,?,'monthly',?,?)", [$cid, $ids[9]['id'], $thisMonth, date('Y-m-d', strtotime('+3 days'))]);
    q("INSERT INTO payment_promises (creche_id,child_id,kind,period,promised_date) VALUES (?,?,'monthly',?,?)", [$cid, $ids[10]['id'], $thisMonth, date('Y-m-d', strtotime('-2 days'))]);

    // personnel : 4 éducatrices + 1 cuisinière
    $staff = $fr
        ? [['Amina Rahmani', 'Éducatrice', 0, 32000, 1], ['Malika Said', 'Éducatrice', 1, 32000, 1], ['Souad Brahimi', 'Éducatrice', 2, 32000, 1], ['Wafa Guerroudj', 'Éducatrice', 1, 30000, 1], ['Zohra Medjahed', 'Cuisinière', null, 28000, 0]]
        : [['أمينة رحماني', 'مربية', 0, 32000, 1], ['مليكة سعيد', 'مربية', 1, 32000, 1], ['سعاد إبراهيمي', 'مربية', 2, 32000, 1], ['وفاء قرّوج', 'مربية', 1, 30000, 1], ['زهرة مجاهد', 'طباخة', null, 28000, 0]];
    foreach ($staff as $i => [$name, $job, $sec, $sal, $edu]) {
        if ($fr) $job = $T($job);
        q("INSERT INTO staff (creche_id,full_name,phone,job,section,salary,hire_date,status,code,is_educator) VALUES (?,?,?,?,?,?,?,'active',?,?)",
            [$cid, $name, sprintf('0555 002 %03d', $i + 1), $job, $sec === null ? null : $sections[$sec], $sal, $ago(14), sprintf('DEMOSTAFF%d', $i + 1), $edu]);
        $sid = (int)db()->lastInsertId();
        if ($i < 4) q('INSERT INTO staff_attendance (creche_id,staff_id,day,check_in) VALUES (?,?,?,?)', [$cid, $sid, $today, sprintf('07:%02d:00', 0 + $i * 7)]);
        q('INSERT INTO staff_payments (creche_id,staff_id,period,amount,paid_at,method) VALUES (?,?,?,?,?,?)', [$cid, $sid, $lastMonth, $sal, date('Y-m-28', strtotime('first day of last month')), 'cash']);
    }

    // vaccins (1 en retard), menu du jour, messages en attente
    q('INSERT INTO vaccinations (creche_id,child_id,name,due_on,done_on) VALUES (?,?,?,?,?)', [$cid, $ids[0]['id'], $fr ? $T('ROR (rougeole)') : 'الحصبة', date('Y-m-d', strtotime('-10 days')), null]);
    q('INSERT INTO vaccinations (creche_id,child_id,name,due_on,done_on) VALUES (?,?,?,?,?)', [$cid, $ids[1]['id'], $fr ? $T('DTCoq rappel') : 'جرعة منشّطة', date('Y-m-d', strtotime('+20 days')), null]);
    q('INSERT INTO vaccinations (creche_id,child_id,name,due_on,done_on) VALUES (?,?,?,?,?)', [$cid, $ids[2]['id'], $fr ? $T('ROR (rougeole)') : 'الحصبة', date('Y-m-d', strtotime('-60 days')), date('Y-m-d', strtotime('-55 days'))]);
    q('INSERT INTO menus (creche_id,day,lunch,snack,notes) VALUES (?,?,?,?,?)', [$cid, $today, $fr ? $T('Purée de légumes et poulet') : 'هريس الخضر مع الدجاج', $fr ? $T('Compote de pomme') : 'كمبوت التفاح', $fr ? $T('Sans arachides') : 'بدون فول سوداني']);
    foreach ([0, 2, 4] as $n => $i) {
        $name = $kids[$i][0] . ' ' . $kids[$i][1];
        q("INSERT INTO messages (creche_id,parent_id,child_id,kind,body,created_by,status,dedupe) VALUES (?,?,?,'arrival',?,?,'pending',?)",
            [$cid, $ids[$i]['pid'], $ids[$i]['id'], render_tpl(t('tpl_arrival'), ['child' => $name, 'creche' => $fr ? $T('Crèche Les Petits Pas') : 'حضانة الخطوات الصغيرة', 'time' => $in[$i]]), $uid, 'demo-' . $today . '-' . $n]);
    }
    // « Voir comme… » : une employée (accès personnel, droits d'origine) et un parent (espace parents). Mots de passe inconnus de tous :
    // on n'y entre que par les boutons de la page de connexion (le code de crèche ne suffit pas).
    $firstStaff = (int)val('SELECT id FROM staff WHERE creche_id=? ORDER BY id LIMIT 1', [$cid]);
    q("INSERT INTO users (creche_id,name,email,password_hash,role,staff_id) VALUES (?,?,?,?,'staff',?)",
        [$cid, $fr ? 'Amina Rahmani' : 'أمينة رحماني', 'demo.staff', password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $firstStaff ?: null]);
    q('INSERT INTO portal_accounts (creche_id,parent_id,password_hash,phone_key,active) VALUES (?,?,?,?,1)',
        [$cid, $ids[5]['pid'], password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), '']);
    return row('SELECT * FROM users WHERE id=?', [$uid]);
}
