<?php
declare(strict_types=1);
/* Centre de rapports : chaque rapport est un « jeu de données » (colonnes typées + lignes + totaux) construit pour UNE crèche ($c explicite),
   rendu à l'écran, en Excel (.xlsx mis en forme) et en PDF (page imprimable). Ajouter un rapport = ajouter une entrée au catalogue + une fonction rxb_*.
   Chaque requête filtre par creche_id. Lecture seule (aucune écriture). */

function rx(string $fr, string $ar, string $en): string { return ['fr' => $fr, 'ar' => $ar, 'en' => $en][lang()] ?? $fr; }
function rx_month_days(string $m): array { $n = (int)date('t', strtotime($m . '-01')); $o = []; for ($i = 1; $i <= $n; $i++) $o[] = sprintf('%s-%02d', $m, $i); return $o; }
function rx_name(array $r): string { return trim($r['first_name'] . ' ' . $r['last_name']); }
function rx_kind(string $k): string { return ['monthly' => t('kind_monthly'), 'registration' => t('kind_registration'), 'transport' => t('kind_transport')][$k] ?? $k; }

/** Catalogue : clé => groupe, titre (fr, ar, en), description, paramètres acceptés, constructeur. */
function rx_catalog(): array
{
    $c = fn($g, $t, $d, $p, $f) => ['g' => $g, 't' => $t, 'd' => $d, 'p' => $p, 'f' => $f];
    return [
        'headcount' => $c('kids', ['Effectif par section', 'عدد الأطفال حسب القسم', 'Headcount by section'], ['Inscrits, liste d\'attente, sorties, capacité utilisée', 'المسجلون وقائمة الانتظار والخروج والطاقة المستعملة', 'Enrolled, waiting list, left, capacity used'], [], 'rxb_headcount'),
        'moves' => $c('kids', ['Entrées et sorties', 'الدخول والخروج', 'Enrolments and departures'], ['Arrivées et départs d\'enfants sur une période, avec le motif', 'التحاق وخروج الأطفال خلال فترة مع السبب', 'Children joining and leaving over a period, with reason'], ['from', 'to'], 'rxb_moves'),
        'classlist' => $c('kids', ['Liste de classe', 'قائمة القسم', 'Class list'], ['Enfants d\'une section, parents, téléphones, allergies, avec une case « présent »', 'أطفال القسم والأولياء والهواتف والحساسية', 'Children of a section, parents, phones, allergies'], ['section'], 'rxb_classlist'),
        'birthdays' => $c('kids', ['Anniversaires du mois', 'أعياد ميلاد الشهر', 'Birthdays of the month'], ['Enfants qui fêtent leur anniversaire ce mois-ci', 'الأطفال الذين يحتفلون هذا الشهر', 'Children with a birthday this month'], ['month'], 'rxb_birthdays'),
        'att_month' => $c('att', ['Présences du mois par enfant', 'حضور الشهر لكل طفل', 'Monthly attendance by child'], ['Présents, absents, malades, justifiés, retards et taux de présence', 'الحاضرون والغائبون والمرضى والتأخرات ونسبة الحضور', 'Present, absent, sick, excused, late and attendance rate'], ['month', 'section'], 'rxb_att_month'),
        'att_grid' => $c('att', ['Feuille de présence mensuelle', 'ورقة الحضور الشهرية', 'Monthly attendance sheet'], ['Grille enfant × jour (P présent, A absent, M malade, J justifié)', 'جدول الطفل × اليوم', 'Child × day grid (P present, A absent, M sick, J excused)'], ['month', 'section'], 'rxb_att_grid'),
        'long_absent' => $c('att', ['Absences prolongées', 'الغيابات الطويلة', 'Extended absences'], ['Enfants absents depuis plusieurs jours d\'ouverture de suite', 'أطفال غائبون عدة أيام متتالية', 'Children absent for several open days in a row'], ['days'], 'rxb_long_absent'),
        'late_arrivals' => $c('att', ['Retards à l\'arrivée', 'التأخرات عند الوصول', 'Late arrivals'], ['Arrivées après l\'heure limite sur une période', 'الوصول بعد الوقت المحدد خلال فترة', 'Arrivals after the cut-off over a period'], ['from', 'to'], 'rxb_late_arrivals'),
        'unpaid_aging' => $c('money', ['Impayés avec ancienneté', 'المتأخرات حسب القدم', 'Unpaid fees by age'], ['Mensualités impayées par enfant, plus ancien mois, promesses : pour les relances', 'اشتراكات غير مدفوعة لكل طفل وأقدم شهر والوعود', 'Unpaid monthly fees per child, oldest month, promises: for reminders'], [], 'rxb_unpaid_aging'),
        'cash_period' => $c('money', ['Encaissements d\'une période', 'المقبوضات خلال فترة', 'Payments received'], ['Tous les paiements reçus, par jour, type et mode, avec totaux', 'كل المدفوعات حسب اليوم والنوع والطريقة مع المجاميع', 'All payments received, by day, type and method, with totals'], ['from', 'to'], 'rxb_cash_period'),
        'financial' => $c('money', ['Bilan mensuel et annuel', 'الحصيلة الشهرية والسنوية', 'Monthly and yearly balance'], ['Dû, encaissé, taux de recouvrement, salaires payés et solde, mois par mois', 'المستحق والمقبوض ونسبة التحصيل والأجور والرصيد شهريا', 'Due, collected, collection rate, salaries paid and balance, month by month'], ['year'], 'rxb_financial'),
        'expenses_list' => $c('money', ['Dépenses d\'une période', 'المصاريف خلال فترة', 'Expenses over a period'], ['Toutes les dépenses, salaires du personnel compris, par date et catégorie, avec totaux', 'كل المصاريف بما فيها رواتب الموظفين حسب التاريخ والفئة', 'All expenses, staff salaries included, by date and category, with totals'], ['from', 'to'], 'rxb_expenses_list'),
        'payroll' => $c('staff', ['État des salaires', 'كشف الأجور', 'Payroll status'], ['Qui est payé, qui ne l\'est pas, pour un mois', 'من تقاضى أجره ومن لم يتقاضه خلال شهر', 'Who is paid and who is not, for a month'], ['month'], 'rxb_payroll'),
        'staff_ratio' => $c('staff', ['Ratio enfants par éducatrice', 'نسبة الأطفال لكل مربية', 'Children per educator'], ['Jour par jour : enfants présents, éducatrices présentes, ratio et dépassements', 'يوما بيوم: الأطفال والمربيات والنسبة', 'Day by day: children present, educators present, ratio'], ['month'], 'rxb_staff_ratio'),
        'allergies' => $c('health', ['Allergies et notes médicales', 'الحساسية والملاحظات الطبية', 'Allergies and medical notes'], ['Liste pour la cuisine et les éducatrices', 'قائمة للمطبخ والمربيات', 'List for the kitchen and educators'], ['section'], 'rxb_allergies'),
        'vaccines_late' => $c('health', ['Vaccins en retard', 'التلقيحات المتأخرة', 'Overdue vaccinations'], ['Vaccins prévus et non faits, avec les jours de retard', 'تلقيحات لم تنجز مع أيام التأخر', 'Scheduled vaccinations not done, with days late'], [], 'rxb_vaccines_late'),
        'pickups' => $c('health', ['Personnes autorisées à récupérer', 'الأشخاص المخولون بالاستلام', 'Authorised pick-up persons'], ['Par enfant : parents et personnes autorisées', 'لكل طفل: الأولياء والمخولون', 'Per child: parents and authorised persons'], ['section'], 'rxb_pickups'),
        'parents_dir' => $c('comm', ['Annuaire des parents', 'دليل الأولياء', 'Parents directory'], ['Nom, téléphone, e-mail et enfants de chaque parent', 'الاسم والهاتف والبريد والأطفال', 'Name, phone, e-mail and children of each parent'], [], 'rxb_parents_dir'),
        'messages_log' => $c('comm', ['Messages envoyés', 'الرسائل المرسلة', 'Messages sent'], ['Messages envoyés aux parents sur une période', 'الرسائل المرسلة للأولياء خلال فترة', 'Messages sent to parents over a period'], ['from', 'to'], 'rxb_messages_log'),
        'missing_contact' => $c('comm', ['Enfants sans parent ou sans téléphone', 'أطفال بدون ولي أو هاتف', 'Children without parent or phone'], ['Dossiers à compléter pour pouvoir envoyer messages et reçus', 'ملفات يجب إكمالها لإرسال الرسائل والوصولات', 'Records to complete so messages and receipts can be sent'], [], 'rxb_missing_contact'),
        'dashboard' => $c('dir', ['Tableau de bord mensuel', 'لوحة القيادة الشهرية', 'Monthly dashboard'], ['Une page de synthèse : effectif, présence, argent, alertes', 'صفحة ملخص: العدد والحضور والمال والتنبيهات', 'One-page summary: headcount, attendance, money, alerts'], ['month'], 'rxb_dashboard'),
    ];
}
function rx_groups(): array
{
    return ['kids' => rx('Enfants et effectifs', 'الأطفال والأعداد', 'Children and headcount'), 'att' => rx('Présence', 'الحضور', 'Attendance'), 'money' => rx('Argent', 'المال', 'Money'),
            'staff' => rx('Personnel', 'الموظفون', 'Staff'), 'health' => rx('Santé et sécurité', 'الصحة والسلامة', 'Health and safety'), 'comm' => rx('Parents et communication', 'الأولياء والتواصل', 'Parents and communication'), 'dir' => rx('Direction', 'الإدارة', 'Management')];
}
function rx_pick(array $v): string { return $v[['fr' => 0, 'ar' => 1, 'en' => 2][lang()] ?? 0]; }

/** Paramètres filtrés depuis $_GET. */
function rx_params(): array
{
    $m = (string)($_GET['month'] ?? ''); $f = (string)($_GET['from'] ?? ''); $t = (string)($_GET['to'] ?? '');
    return ['month' => preg_match('/^\d{4}-\d{2}$/', $m) ? $m : date('Y-m'), 'from' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) ? $f : date('Y-m-01'), 'to' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) ? $t : date('Y-m-d'),
            'section' => mb_substr(trim((string)($_GET['section'] ?? '')), 0, 60), 'days' => max(1, min(60, (int)($_GET['days'] ?? 3))), 'year' => preg_match('/^\d{4}$/', (string)($_GET['year'] ?? '')) ? (string)$_GET['year'] : date('Y')];
}
function rx_ds(string $title, string $sub, array $cols, array $rows, ?array $total = null, array $kpis = [], array $o = []): array
{ return ['title' => $title, 'sub' => $sub, 'cols' => $cols, 'rows' => $rows, 'total' => $total, 'kpis' => $kpis, 'landscape' => !empty($o['landscape']) || count($cols) > 8, 'note' => (string)($o['note'] ?? '')]; }
function rx_col(string $label, string $type = 't', int $w = 16): array { return ['l' => $label, 't' => $type, 'w' => $w]; }
function rx_main_parent_sql(): string { return "(SELECT p.full_name FROM parents p JOIN child_parent cp ON cp.parent_id=p.id WHERE cp.child_id=c.id AND p.creche_id=c.creche_id ORDER BY cp.can_pickup DESC, p.id LIMIT 1)"; }
function rx_main_phone_sql(): string { return "(SELECT p.phone FROM parents p JOIN child_parent cp ON cp.parent_id=p.id WHERE cp.child_id=c.id AND p.creche_id=c.creche_id ORDER BY cp.can_pickup DESC, p.id LIMIT 1)"; }
function rx_kids(int $c, string $section = '', string $status = 'active'): array
{
    return rows("SELECT c.*, " . rx_main_parent_sql() . " AS parent, " . rx_main_phone_sql() . " AS pphone FROM children c WHERE c.creche_id=? AND c.status=?" . ($section !== '' ? ' AND c.section=?' : '') . ' ORDER BY c.section, c.reg_no', $section !== '' ? [$c, $status, $section] : [$c, $status]);
}
function rx_open_days(int $c, string $from, string $to): array
{
    return array_column(rows('SELECT DISTINCT day FROM attendance WHERE creche_id=? AND day BETWEEN ? AND ? AND check_in IS NOT NULL ORDER BY day', [$c, $from, $to]), 'day');
}
function rx_sections(int $c): array { return array_column(rows("SELECT DISTINCT section FROM children WHERE creche_id=? AND section IS NOT NULL AND section<>'' ORDER BY section", [$c]), 'section'); }
function rx_pad(array $r): string { return str_pad((string)$r['reg_no'], 3, '0', STR_PAD_LEFT); }

function rxb_headcount(int $c, array $p): array
{
    $cap = array_column(rows('SELECT name, capacity FROM section_capacity WHERE creche_id=?', [$c]), 'capacity', 'name'); $out = []; $T = [0, 0, 0, 0];
    foreach (rows("SELECT COALESCE(NULLIF(section,''),'—') sec, SUM(status='active') a, SUM(status='waiting') w, SUM(status='left') l FROM children WHERE creche_id=? GROUP BY sec ORDER BY sec", [$c]) as $r) {
        $k = (int)($cap[$r['sec']] ?? 0); $out[] = [$r['sec'], (int)$r['a'], (int)$r['w'], (int)$r['l'], $k, $k ? min(1, $r['a'] / $k) : 0]; $T[0] += $r['a']; $T[1] += $r['w']; $T[2] += $r['l']; $T[3] += $k;
    }
    return rx_ds(rx('Effectif par section', 'عدد الأطفال حسب القسم', 'Headcount by section'), date('d/m/Y'), [rx_col(t('section'), 't', 22), rx_col(t('active'), 'i', 12), rx_col(t('waiting'), 'i', 14), rx_col(t('left'), 'i', 12), rx_col(rx('Capacité', 'الطاقة', 'Capacity'), 'i', 12), rx_col(rx('Occupation', 'الإشغال', 'Occupancy'), 'p', 12)],
        $out, [t('total'), $T[0], $T[1], $T[2], $T[3], $T[3] ? min(1, $T[0] / $T[3]) : 0], [[t('active'), (string)$T[0], 'ok'], [t('waiting'), (string)$T[1], ''], [t('left'), (string)$T[2], '']]);
}
function rxb_moves(int $c, array $p): array
{
    $rows = [];
    foreach (rows("SELECT * FROM children WHERE creche_id=? AND status<>'waiting' AND enroll_date BETWEEN ? AND ?", [$c, $p['from'], $p['to']]) as $r) $rows[] = [$r['enroll_date'], ['v' => rx('Entrée', 'دخول', 'Joined'), 'tone' => 'ok'], rx_name($r), (string)$r['section'], ''];
    foreach (rows("SELECT * FROM children WHERE creche_id=? AND leave_date BETWEEN ? AND ?", [$c, $p['from'], $p['to']]) as $r) $rows[] = [$r['leave_date'], ['v' => rx('Sortie', 'خروج', 'Left'), 'tone' => 'bad'], rx_name($r), (string)$r['section'], (string)$r['leave_reason']];
    usort($rows, fn($a, $b) => strcmp($a[0], $b[0]));
    return rx_ds(rx('Entrées et sorties', 'الدخول والخروج', 'Enrolments and departures'), $p['from'] . ' → ' . $p['to'], [rx_col(t('date'), 'd', 13), rx_col(t('status'), 'c', 12), rx_col(t('children'), 't', 28), rx_col(t('section'), 't', 16), rx_col(t('leave_reason'), 't', 30)], $rows);
}
function rxb_classlist(int $c, array $p): array
{
    $rows = [];
    foreach (rx_kids($c, $p['section']) as $r) $rows[] = [rx_pad($r), rx_name($r), (string)$r['birth_date'], (string)$r['section'], (string)$r['parent'], (string)$r['pphone'], (string)$r['allergies'], ''];
    return rx_ds(rx('Liste de classe', 'قائمة القسم', 'Class list') . ($p['section'] !== '' ? ' — ' . $p['section'] : ''), date('d/m/Y'), [rx_col('N°', 'c', 7), rx_col(t('children'), 't', 26), rx_col(t('birth_date'), 'd', 13), rx_col(t('section'), 't', 14), rx_col(t('parents'), 't', 24), rx_col(t('phone'), 'c', 15), rx_col(t('allergies'), 't', 24), rx_col(rx('Présent', 'حاضر', 'Present'), 'c', 10)], $rows, null, [], ['landscape' => true]);
}
function rxb_birthdays(int $c, array $p): array
{
    $mm = (int)substr($p['month'], 5, 2); $rows = [];
    foreach (rows("SELECT c.*, " . rx_main_phone_sql() . " AS pphone FROM children c WHERE c.creche_id=? AND c.status='active' AND c.birth_date IS NOT NULL AND MONTH(c.birth_date)=? ORDER BY DAY(c.birth_date)", [$c, $mm]) as $r)
        $rows[] = [sprintf('%02d/%02d', (int)substr($r['birth_date'], 8, 2), $mm), rx_name($r), (string)$r['section'], (int)substr($p['month'], 0, 4) - (int)substr($r['birth_date'], 0, 4), (string)$r['pphone']];
    return rx_ds(rx('Anniversaires du mois', 'أعياد ميلاد الشهر', 'Birthdays of the month'), $p['month'], [rx_col(t('date'), 'c', 10), rx_col(t('children'), 't', 28), rx_col(t('section'), 't', 16), rx_col(rx('Âge', 'العمر', 'Turns'), 'i', 9), rx_col(t('phone'), 'c', 16)], $rows);
}
function rxb_att_month(int $c, array $p): array
{
    $from = $p['month'] . '-01'; $to = date('Y-m-t', strtotime($from)); $open = rx_open_days($c, $from, $to); $late = (string)rp_set($c, 'late_after', '09:00') . ':00';
    $att = [];
    foreach (rows('SELECT child_id, day, status, check_in FROM attendance WHERE creche_id=? AND day BETWEEN ? AND ?', [$c, $from, $to]) as $r) $att[(int)$r['child_id']][$r['day']] = $r;
    $rows = []; $T = [0, 0, 0, 0, 0];
    foreach (rx_kids($c, $p['section']) as $k) {
        $days = array_values(array_filter($open, fn($d) => $d >= $k['enroll_date'] && (!$k['leave_date'] || $d <= $k['leave_date'])));
        $pr = $sk = $ex = $lt = 0;
        foreach ($days as $d) { $r = $att[(int)$k['id']][$d] ?? null; if ($r && $r['check_in']) { $pr++; if ($r['check_in'] > $late) $lt++; } elseif ($r && $r['status'] === 'sick') $sk++; elseif ($r && $r['status'] === 'excused') $ex++; }
        $ab = max(0, count($days) - $pr - $sk - $ex); $rate = count($days) ? $pr / count($days) : 0;
        $rows[] = [rx_pad($k), rx_name($k), (string)$k['section'], $pr, ['v' => (string)$ab, 'tone' => $ab ? 'bad' : ''], $sk, $ex, ['v' => (string)$lt, 'tone' => $lt ? 'warn' : ''], $rate];
        $T[0] += $pr; $T[1] += $ab; $T[2] += $sk; $T[3] += $ex; $T[4] += $lt;
    }
    $den = $T[0] + $T[1] + $T[2] + $T[3];
    return rx_ds(rx('Présences du mois', 'حضور الشهر', 'Monthly attendance') . ($p['section'] !== '' ? ' — ' . $p['section'] : ''), $p['month'] . ' · ' . count($open) . ' ' . rx('jours d\'ouverture', 'أيام عمل', 'open days'),
        [rx_col('N°', 'c', 7), rx_col(t('children'), 't', 28), rx_col(t('section'), 't', 14), rx_col(rx('Présents', 'حاضر', 'Present'), 'i', 10), rx_col(t('absent'), 'i', 10), rx_col(t('sick'), 'i', 10), rx_col(t('excused'), 'i', 10), rx_col(t('late'), 'i', 10), rx_col(rx('Taux', 'النسبة', 'Rate'), 'p', 10)],
        $rows, ['', t('total'), '', $T[0], $T[1], $T[2], $T[3], $T[4], $den ? $T[0] / $den : 0], [[rx('Taux de présence', 'نسبة الحضور', 'Attendance rate'), $den ? round($T[0] / $den * 100) . '%' : '—', 'ok'], [rx('Jours d\'ouverture', 'أيام العمل', 'Open days'), (string)count($open), '']]);
}
function rxb_att_grid(int $c, array $p): array
{
    $from = $p['month'] . '-01'; $to = date('Y-m-t', strtotime($from)); $open = rx_open_days($c, $from, $to);
    $att = [];
    foreach (rows('SELECT child_id, day, status, check_in FROM attendance WHERE creche_id=? AND day BETWEEN ? AND ?', [$c, $from, $to]) as $r) $att[(int)$r['child_id']][$r['day']] = $r;
    $cols = [rx_col('N°', 'c', 6), rx_col(t('children'), 't', 26)]; foreach ($open as $d) $cols[] = rx_col((string)(int)substr($d, 8, 2), 'c', 4);
    $cols[] = rx_col('P', 'i', 6); $rows = [];
    foreach (rx_kids($c, $p['section']) as $k) {
        $row = [rx_pad($k), rx_name($k)]; $pr = 0;
        foreach ($open as $d) {
            if ($d < $k['enroll_date'] || ($k['leave_date'] && $d > $k['leave_date'])) { $row[] = ''; continue; }
            $r = $att[(int)$k['id']][$d] ?? null;
            if ($r && $r['check_in']) { $row[] = 'P'; $pr++; } elseif ($r && $r['status'] === 'sick') $row[] = ['v' => 'M', 'tone' => 'warn']; elseif ($r && $r['status'] === 'excused') $row[] = ['v' => 'J', 'tone' => 'warn']; else $row[] = ['v' => 'A', 'tone' => 'bad'];
        }
        $row[] = $pr; $rows[] = $row;
    }
    return rx_ds(rx('Feuille de présence mensuelle', 'ورقة الحضور الشهرية', 'Monthly attendance sheet') . ($p['section'] !== '' ? ' — ' . $p['section'] : ''), $p['month'], $cols, $rows, null, [], ['landscape' => true, 'note' => 'P = ' . rx('présent', 'حاضر', 'present') . ' · A = ' . t('absent') . ' · M = ' . t('sick') . ' · J = ' . t('excused')]);
}
function rxb_long_absent(int $c, array $p): array
{
    $open = rx_open_days($c, date('Y-m-d', strtotime('-90 days')), date('Y-m-d')); rsort($open); $rows = [];
    foreach (rx_kids($c) as $k) {
        $seen = array_column(rows('SELECT day FROM attendance WHERE creche_id=? AND child_id=? AND check_in IS NOT NULL AND day>=?', [$c, $k['id'], date('Y-m-d', strtotime('-90 days'))]), 'day'); $n = 0; $since = '';
        foreach ($open as $d) { if ($d < $k['enroll_date']) break; if (in_array($d, $seen, true)) break; $n++; $since = $d; }
        if ($n >= $p['days']) $rows[] = [rx_pad($k), rx_name($k), (string)$k['section'], $since, ['v' => (string)$n, 'tone' => 'bad'], (string)$k['parent'], (string)$k['pphone']];
    }
    usort($rows, fn($a, $b) => (int)$b[4]['v'] <=> (int)$a[4]['v']);
    return rx_ds(rx('Absences prolongées', 'الغيابات الطويلة', 'Extended absences'), '≥ ' . $p['days'] . ' ' . rx('jours d\'ouverture de suite', 'أيام عمل متتالية', 'open days in a row'), [rx_col('N°', 'c', 7), rx_col(t('children'), 't', 26), rx_col(t('section'), 't', 14), rx_col(rx('Depuis le', 'منذ', 'Since'), 'd', 13), rx_col(rx('Jours', 'أيام', 'Days'), 'i', 9), rx_col(t('parents'), 't', 24), rx_col(t('phone'), 'c', 15)], $rows);
}
function rxb_late_arrivals(int $c, array $p): array
{
    $late = (string)rp_set($c, 'late_after', '09:00') . ':00'; $rows = [];
    foreach (rows("SELECT a.day, a.check_in, c.first_name, c.last_name, c.reg_no, c.section FROM attendance a JOIN children c ON c.id=a.child_id AND c.creche_id=a.creche_id WHERE a.creche_id=? AND a.day BETWEEN ? AND ? AND a.check_in>? ORDER BY a.day DESC, a.check_in", [$c, $p['from'], $p['to'], $late]) as $r)
        $rows[] = [$r['day'], rx_pad($r), rx_name($r), (string)$r['section'], substr($r['check_in'], 0, 5), (int)round((strtotime($r['check_in']) - strtotime($late)) / 60)];
    return rx_ds(rx('Retards à l\'arrivée', 'التأخرات عند الوصول', 'Late arrivals'), $p['from'] . ' → ' . $p['to'] . ' · ' . rx('après', 'بعد', 'after') . ' ' . substr($late, 0, 5), [rx_col(t('date'), 'd', 13), rx_col('N°', 'c', 7), rx_col(t('children'), 't', 28), rx_col(t('section'), 't', 14), rx_col(rx('Arrivée', 'الوصول', 'Arrival'), 'c', 10), rx_col('min', 'i', 8)], $rows);
}
function rxb_unpaid_aging(int $c, array $p): array
{
    $cur = date('Y-m'); $start = date('Y-m', strtotime('-11 months')); $paid = [];
    foreach (rows("SELECT child_id, period, SUM(amount) amt FROM payments WHERE creche_id=? AND kind='monthly' AND period>=? GROUP BY child_id, period", [$c, $start]) as $r) $paid[(int)$r['child_id']][$r['period']] = (float)$r['amt'];
    $prom = array_column(rows("SELECT child_id, MAX(promised_date) d FROM payment_promises WHERE creche_id=? AND kind='monthly' GROUP BY child_id", [$c]), 'd', 'child_id'); $rows = []; $tot = 0.0; $cnt = 0;
    foreach (rx_kids($c) as $k) {
        $fee = (float)$k['monthly_fee']; if ($fee <= 0) continue; $m = max($start, substr((string)$k['enroll_date'], 0, 7)); $due = 0.0; $n = 0; $old = '';
        for ($i = 0; $i < 13 && $m <= $cur; $i++, $m = date('Y-m', strtotime($m . '-01 +1 month'))) {
            if ($k['leave_date'] && $m > substr($k['leave_date'], 0, 7)) break;
            $rest = $fee - ($paid[(int)$k['id']][$m] ?? 0.0); if ($rest > 0.5) { $due += $rest; $n++; if ($old === '') $old = $m; }
        }
        if ($n === 0) continue;
        $age = (int)((strtotime($cur . '-01') - strtotime($old . '-01')) / (86400 * 30.4)); $bucket = $age <= 0 ? rx('Mois courant', 'الشهر الحالي', 'Current month') : ($age == 1 ? '1 ' . rx('mois', 'شهر', 'month') : ($age == 2 ? '2 ' . rx('mois', 'أشهر', 'months') : '3+ ' . rx('mois', 'أشهر', 'months')));
        $pr = $prom[(int)$k['id']] ?? ''; $tot += $due; $cnt++;
        $rows[] = [rx_pad($k), rx_name($k), (string)$k['parent'], (string)$k['pphone'], $n, $old, ['v' => $bucket, 'tone' => $age >= 2 ? 'bad' : ($age == 1 ? 'warn' : '')], $due, $pr !== '' ? ['v' => $pr, 'tone' => $pr < date('Y-m-d') ? 'bad' : ''] : ''];
    }
    usort($rows, fn($a, $b) => $b[7] <=> $a[7]);
    return rx_ds(rx('Impayés avec ancienneté', 'المتأخرات حسب القدم', 'Unpaid fees by age'), rx('Mensualités, 12 derniers mois', 'الاشتراكات الشهرية آخر 12 شهرا', 'Monthly fees, last 12 months') . ' · ' . date('d/m/Y'),
        [rx_col('N°', 'c', 7), rx_col(t('children'), 't', 26), rx_col(t('parents'), 't', 24), rx_col(t('phone'), 'c', 15), rx_col(rx('Mois impayés', 'أشهر غير مدفوعة', 'Months unpaid'), 'i', 12), rx_col(rx('Plus ancien', 'الأقدم', 'Oldest'), 'c', 11), rx_col(rx('Ancienneté', 'القدم', 'Age'), 'c', 14), rx_col(t('remaining'), 'm', 14), rx_col(t('promise'), 'd', 13)],
        $rows, ['', t('total') . ' (' . $cnt . ')', '', '', '', '', '', $tot, ''], [[rx('Total impayé', 'مجموع المتأخرات', 'Total unpaid'), '__M' . $tot, 'bad'], [t('children'), (string)$cnt, '']], ['landscape' => true]);
}
function rxb_cash_period(int $c, array $p): array
{
    $rows = []; $tot = 0.0; $by = [];
    foreach (rows("SELECT p.id, p.paid_at, p.kind, p.period, p.method, p.amount, c.first_name, c.last_name FROM payments p JOIN children c ON c.id=p.child_id AND c.creche_id=p.creche_id WHERE p.creche_id=? AND p.paid_at BETWEEN ? AND ? ORDER BY p.paid_at, p.id", [$c, $p['from'], $p['to']]) as $r) {
        $rows[] = [(int)$r['id'], $r['paid_at'], rx_name($r), rx_kind($r['kind']), $r['period'], t($r['method']), (float)$r['amount']]; $tot += (float)$r['amount']; $by[$r['method']] = ($by[$r['method']] ?? 0) + (float)$r['amount'];
    }
    $k = [[rx('Total encaissé', 'المجموع المقبوض', 'Total received'), '__M' . $tot, 'ok']]; foreach ($by as $m => $v) $k[] = [t($m), '__M' . $v, ''];
    return rx_ds(rx('Encaissements', 'المقبوضات', 'Payments received'), $p['from'] . ' → ' . $p['to'] . ' · ' . count($rows) . ' ' . rx('paiements', 'دفعة', 'payments'), [rx_col(rx('N° reçu', 'رقم الوصل', 'Receipt'), 'i', 9), rx_col(t('date'), 'd', 13), rx_col(t('children'), 't', 28), rx_col(rx('Type', 'النوع', 'Type'), 't', 16), rx_col(t('period'), 'c', 10), rx_col(t('method'), 'c', 12), rx_col(t('amount'), 'm', 14)], $rows, ['', '', t('total'), '', '', '', $tot], $k);
}
function rxb_financial(int $c, array $p): array
{
    ex_generate($c);   // les dépenses récurrentes échues sont créées avant de compter
    $y = $p['year']; $rows = []; $T = [0.0, 0.0, 0.0, 0.0, 0.0];
    for ($m = 1; $m <= 12; $m++) {
        $per = sprintf('%s-%02d', $y, $m); $a = $per . '-01'; $b = date('Y-m-t', strtotime($a));
        $due = (float)val("SELECT COALESCE(SUM(monthly_fee),0) FROM children WHERE creche_id=? AND status<>'waiting' AND enroll_date<=? AND (leave_date IS NULL OR leave_date>=?)", [$c, $b, $a]);
        $col = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE creche_id=? AND paid_at BETWEEN ? AND ?', [$c, $a, $b]);
        $sal = (float)val('SELECT COALESCE(SUM(amount),0) FROM staff_payments WHERE creche_id=? AND paid_at BETWEEN ? AND ?', [$c, $a, $b]);
        try { $oth = (float)val('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE creche_id=? AND spent_on BETWEEN ? AND ?', [$c, $a, $b]); } catch (Throwable $e) { $oth = 0.0; }
        if ($due == 0 && $col == 0 && $sal == 0 && $oth == 0) continue;
        $rows[] = [$per, $due, $col, $due > 0 ? $col / $due : 0, $sal, $oth, $col - $sal - $oth]; $T[0] += $due; $T[1] += $col; $T[2] += $sal; $T[3] += $col - $sal - $oth; $T[4] += $oth;
    }
    return rx_ds(rx('Bilan annuel', 'الحصيلة السنوية', 'Yearly balance') . ' ' . $y, rx('Encaissé = tous les paiements reçus dans le mois ; solde = encaissé − salaires − autres dépenses', 'المقبوض = كل المدفوعات في الشهر ؛ الرصيد = المقبوض − الأجور', 'Collected = all payments received in the month; balance = collected − salaries paid'),
        [rx_col(t('period'), 'c', 11), rx_col(rx('Dû (mensualités)', 'المستحق', 'Due (monthly fees)'), 'm', 18), rx_col(t('collected'), 'm', 16), rx_col(rx('Taux', 'النسبة', 'Rate'), 'p', 9), rx_col(rx('Salaires payés', 'الأجور', 'Salaries paid'), 'm', 16), rx_col(rx('Autres dépenses', 'مصاريف أخرى', 'Other expenses'), 'm', 16), rx_col(rx('Solde', 'الرصيد', 'Balance'), 'm', 16)],
        $rows, [t('total'), $T[0], $T[1], $T[0] > 0 ? $T[1] / $T[0] : 0, $T[2], $T[4], $T[3]], [[t('collected'), '__M' . $T[1], 'ok'], [rx('Salaires payés', 'الأجور', 'Salaries paid'), '__M' . $T[2], ''], [rx('Autres dépenses', 'مصاريف أخرى', 'Other expenses'), '__M' . $T[4], ''], [rx('Solde', 'الرصيد', 'Balance'), '__M' . $T[3], $T[3] >= 0 ? 'ok' : 'bad']]);
}
function rxb_expenses_list(int $c, array $p): array
{
    ex_generate($c);
    $rows = []; $tot = 0.0; $totSal = 0.0;
    foreach (rows('SELECT sp.paid_at, sp.amount, sp.period, sp.method, s.full_name FROM staff_payments sp JOIN staff s ON s.id=sp.staff_id AND s.creche_id=sp.creche_id WHERE sp.creche_id=? AND sp.paid_at BETWEEN ? AND ?', [$c, $p['from'], $p['to']]) as $x) {   // la paie du personnel fait partie des dépenses
        $rows[] = [$x['paid_at'], rx('Salaires', 'الرواتب', 'Salaries'), (string)$x['full_name'], (string)$x['period'], (float)$x['amount']]; $tot += (float)$x['amount']; $totSal += (float)$x['amount'];
    }
    foreach (rows('SELECT e.*, k.name cat FROM expenses e LEFT JOIN expense_categories k ON k.id=e.category_id AND k.creche_id=e.creche_id WHERE e.creche_id=? AND e.spent_on BETWEEN ? AND ? ORDER BY e.spent_on, e.id', [$c, $p['from'], $p['to']]) as $x) { $rows[] = [$x['spent_on'], (string)$x['cat'], (string)$x['supplier'], (string)$x['note'], (float)$x['amount']]; $tot += (float)$x['amount']; }
    usort($rows, fn($u, $v) => strcmp((string)$u[0], (string)$v[0]));
    return rx_ds(rx('Dépenses', 'المصاريف', 'Expenses'), $p['from'] . ' → ' . $p['to'] . ' · ' . count($rows), [rx_col(t('date'), 'd', 13), rx_col(rx('Catégorie', 'الفئة', 'Category'), 't', 22), rx_col(rx('Fournisseur', 'المورد', 'Supplier'), 't', 26), rx_col(rx('Note', 'ملاحظة', 'Note'), 't', 28), rx_col(t('amount'), 'm', 14)], $rows, [t('total'), '', '', '', $tot], [[t('total'), '__M' . $tot, '']]);
}
function rxb_payroll(int $c, array $p): array
{
    $paid = array_column(rows('SELECT staff_id, SUM(amount) amt FROM staff_payments WHERE creche_id=? AND period=? GROUP BY staff_id', [$c, $p['month']]), 'amt', 'staff_id'); $rows = []; $S = $P = 0.0;
    foreach (rows("SELECT * FROM staff WHERE creche_id=? AND status='active' ORDER BY full_name", [$c]) as $s) {
        $pd = (float)($paid[$s['id']] ?? 0); $full = $s['salary'] > 0 && $pd >= $s['salary']; $S += (float)$s['salary']; $P += $pd;
        $rows[] = [$s['full_name'], (string)$s['job'], (float)$s['salary'], $pd, max(0, (float)$s['salary'] - $pd), ['v' => $full ? t('salary_paid') : t('salary_unpaid'), 'tone' => $full ? 'ok' : 'bad']];
    }
    return rx_ds(rx('État des salaires', 'كشف الأجور', 'Payroll status'), $p['month'], [rx_col(t('full_name'), 't', 28), rx_col(t('job'), 't', 18), rx_col(t('salary'), 'm', 14), rx_col(rx('Payé', 'المدفوع', 'Paid'), 'm', 14), rx_col(t('remaining'), 'm', 14), rx_col(t('status'), 'c', 14)], $rows, [t('total'), '', $S, $P, max(0, $S - $P), ''],
        [[t('salary'), '__M' . $S, ''], [rx('Payé', 'المدفوع', 'Paid'), '__M' . $P, $P >= $S ? 'ok' : 'warn']]);
}
function rxb_staff_ratio(int $c, array $p): array
{
    $from = $p['month'] . '-01'; $to = date('Y-m-t', strtotime($from)); $max = (int)rp_set($c, 'ratio_max', '6'); $rows = []; $over = 0;
    $kids = array_column(rows('SELECT day, COUNT(*) n FROM attendance WHERE creche_id=? AND day BETWEEN ? AND ? AND check_in IS NOT NULL GROUP BY day', [$c, $from, $to]), 'n', 'day');
    $edu = array_column(rows('SELECT sa.day, COUNT(*) n FROM staff_attendance sa JOIN staff s ON s.id=sa.staff_id AND s.creche_id=sa.creche_id WHERE sa.creche_id=? AND sa.day BETWEEN ? AND ? AND sa.check_in IS NOT NULL AND s.is_educator=1 GROUP BY sa.day', [$c, $from, $to]), 'n', 'day');
    foreach ($kids as $d => $n) { $e = (int)($edu[$d] ?? 0); $r = $e ? $n / $e : null; $bad = $e === 0 || $r > $max; if ($bad) $over++; $rows[] = [$d, (int)$n, $e, $r === null ? ['v' => '∞', 'tone' => 'bad'] : ['v' => number_format($r, 1, ',', ''), 'tone' => $bad ? 'bad' : 'ok']]; }
    return rx_ds(rx('Ratio enfants par éducatrice', 'نسبة الأطفال لكل مربية', 'Children per educator'), $p['month'] . ' · ' . rx('limite', 'الحد', 'limit') . ' ' . $max, [rx_col(t('date'), 'd', 13), rx_col(t('children'), 'i', 12), rx_col(rx('Éducatrices', 'المربيات', 'Educators'), 'i', 13), rx_col('Ratio', 'c', 10)], $rows, null, [[rx('Jours au-dessus de la limite', 'أيام فوق الحد', 'Days over the limit'), (string)$over, $over ? 'bad' : 'ok']]);
}
function rxb_allergies(int $c, array $p): array
{
    $rows = [];
    foreach (rx_kids($c, $p['section']) as $k) if ($k['allergies'] || $k['medical_notes']) $rows[] = [rx_pad($k), rx_name($k), (string)$k['section'], ['v' => (string)$k['allergies'], 'tone' => $k['allergies'] ? 'bad' : ''], (string)$k['medical_notes'], (string)$k['parent'], (string)$k['pphone']];
    return rx_ds(rx('Allergies et notes médicales', 'الحساسية والملاحظات الطبية', 'Allergies and medical notes') . ($p['section'] !== '' ? ' — ' . $p['section'] : ''), date('d/m/Y') . ' · ' . count($rows) . ' ' . t('children'), [rx_col('N°', 'c', 7), rx_col(t('children'), 't', 26), rx_col(t('section'), 't', 14), rx_col(t('allergies'), 't', 26), rx_col(t('medical_notes'), 't', 28), rx_col(t('parents'), 't', 22), rx_col(t('phone'), 'c', 15)], $rows, null, [], ['landscape' => true]);
}
function rxb_vaccines_late(int $c, array $p): array
{
    $rows = [];
    foreach (rows("SELECT v.name, v.due_on, c.first_name, c.last_name, c.reg_no, c.section, " . rx_main_phone_sql() . " AS pphone FROM vaccinations v JOIN children c ON c.id=v.child_id AND c.creche_id=v.creche_id WHERE v.creche_id=? AND v.done_on IS NULL AND v.due_on IS NOT NULL AND v.due_on<CURDATE() AND c.status='active' ORDER BY v.due_on", [$c]) as $r)
        $rows[] = [rx_pad($r), rx_name($r), (string)$r['section'], $r['name'], $r['due_on'], ['v' => (string)(int)((time() - strtotime($r['due_on'])) / 86400), 'tone' => 'bad'], (string)$r['pphone']];
    return rx_ds(rx('Vaccins en retard', 'التلقيحات المتأخرة', 'Overdue vaccinations'), date('d/m/Y'), [rx_col('N°', 'c', 7), rx_col(t('children'), 't', 26), rx_col(t('section'), 't', 14), rx_col(rx('Vaccin', 'التلقيح', 'Vaccine'), 't', 24), rx_col(rx('Prévu le', 'المقرر', 'Due'), 'd', 13), rx_col(rx('Jours de retard', 'أيام التأخر', 'Days late'), 'i', 13), rx_col(t('phone'), 'c', 15)], $rows);
}
function rxb_pickups(int $c, array $p): array
{
    $rows = [];
    foreach (rx_kids($c, $p['section']) as $k) {
        foreach (rows('SELECT pa.full_name, cp.relation, pa.phone FROM parents pa JOIN child_parent cp ON cp.parent_id=pa.id WHERE cp.child_id=? AND pa.creche_id=? AND cp.can_pickup=1', [$k['id'], $c]) as $r) $rows[] = [rx_pad($k), rx_name($k), $r['full_name'], (string)$r['relation'], (string)$r['phone']];
        foreach (rows('SELECT full_name, relation, phone FROM authorized_pickups WHERE child_id=? AND creche_id=?', [$k['id'], $c]) as $r) $rows[] = [rx_pad($k), rx_name($k), $r['full_name'], (string)$r['relation'], (string)$r['phone']];
    }
    return rx_ds(rx('Personnes autorisées à récupérer', 'الأشخاص المخولون بالاستلام', 'Authorised pick-up persons'), date('d/m/Y'), [rx_col('N°', 'c', 7), rx_col(t('children'), 't', 26), rx_col(t('full_name'), 't', 26), rx_col(t('relation'), 't', 16), rx_col(t('phone'), 'c', 16)], $rows);
}
function rxb_parents_dir(int $c, array $p): array
{
    $rows = [];
    foreach (rows("SELECT pa.*, GROUP_CONCAT(CONCAT(ch.first_name,' ',ch.last_name) ORDER BY ch.first_name SEPARATOR ', ') kids FROM parents pa LEFT JOIN child_parent cp ON cp.parent_id=pa.id LEFT JOIN children ch ON ch.id=cp.child_id AND ch.creche_id=pa.creche_id WHERE pa.creche_id=? GROUP BY pa.id ORDER BY pa.full_name", [$c]) as $r) $rows[] = [$r['full_name'], (string)$r['phone'], (string)($r['email'] ?? ''), (string)$r['kids']];
    return rx_ds(rx('Annuaire des parents', 'دليل الأولياء', 'Parents directory'), date('d/m/Y') . ' · ' . count($rows), [rx_col(t('full_name'), 't', 28), rx_col(t('phone'), 'c', 16), rx_col(t('email'), 't', 28), rx_col(t('children'), 't', 40)], $rows);
}
function rxb_messages_log(int $c, array $p): array
{
    $rows = [];
    foreach (rows("SELECT m.kind, m.body, COALESCE(m.sent_at, m.created_at) at, pa.full_name FROM messages m JOIN parents pa ON pa.id=m.parent_id AND pa.creche_id=m.creche_id WHERE m.creche_id=? AND m.status='sent' AND DATE(COALESCE(m.sent_at, m.created_at)) BETWEEN ? AND ? ORDER BY at DESC", [$c, $p['from'], $p['to']]) as $r)
        $rows[] = [substr((string)$r['at'], 0, 16), $r['full_name'], t('k_' . $r['kind']), mb_substr(preg_replace('/\s+/', ' ', (string)$r['body']), 0, 140)];
    return rx_ds(rx('Messages envoyés', 'الرسائل المرسلة', 'Messages sent'), $p['from'] . ' → ' . $p['to'] . ' · ' . count($rows), [rx_col(t('date'), 'c', 17), rx_col(t('parents'), 't', 26), rx_col(rx('Type', 'النوع', 'Type'), 't', 18), rx_col('Message', 'w', 60)], $rows);
}
function rxb_missing_contact(int $c, array $p): array
{
    $rows = [];
    foreach (rx_kids($c) as $k) {
        if ($k['parent'] === null) $rows[] = [rx_pad($k), rx_name($k), (string)$k['section'], ['v' => rx('Aucun parent lié', 'لا يوجد ولي', 'No parent linked'), 'tone' => 'bad']];
        elseif (phone_digits_plain((string)$k['pphone']) === '') $rows[] = [rx_pad($k), rx_name($k), (string)$k['section'], ['v' => rx('Pas de téléphone', 'لا يوجد هاتف', 'No phone'), 'tone' => 'warn']];
    }
    return rx_ds(rx('Enfants sans parent ou sans téléphone', 'أطفال بدون ولي أو هاتف', 'Children without parent or phone'), date('d/m/Y') . ' · ' . count($rows), [rx_col('N°', 'c', 7), rx_col(t('children'), 't', 28), rx_col(t('section'), 't', 16), rx_col(rx('Problème', 'المشكلة', 'Issue'), 't', 24)], $rows);
}
function phone_digits_plain(string $p): string { return preg_replace('/\D+/', '', $p); }
function rxb_dashboard(int $c, array $p): array
{
    $m = $p['month']; $a = $m . '-01'; $b = date('Y-m-t', strtotime($a)); $open = rx_open_days($c, $a, $b);
    $act = (int)val("SELECT COUNT(*) FROM children WHERE creche_id=? AND status='active'", [$c]); $wait = (int)val("SELECT COUNT(*) FROM children WHERE creche_id=? AND status='waiting'", [$c]);
    $pres = (int)val('SELECT COUNT(*) FROM attendance WHERE creche_id=? AND day BETWEEN ? AND ? AND check_in IS NOT NULL', [$c, $a, $b]);
    $rate = ($act && $open) ? min(1, $pres / ($act * count($open))) : 0;
    $due = (float)val("SELECT COALESCE(SUM(monthly_fee),0) FROM children WHERE creche_id=? AND status<>'waiting' AND enroll_date<=? AND (leave_date IS NULL OR leave_date>=?)", [$c, $b, $a]);
    $col = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE creche_id=? AND paid_at BETWEEN ? AND ?', [$c, $a, $b]);
    $sal = (float)val('SELECT COALESCE(SUM(amount),0) FROM staff_payments WHERE creche_id=? AND paid_at BETWEEN ? AND ?', [$c, $a, $b]);
    $vac = (int)val("SELECT COUNT(*) FROM vaccinations v JOIN children c ON c.id=v.child_id AND c.creche_id=v.creche_id WHERE v.creche_id=? AND v.done_on IS NULL AND v.due_on<CURDATE() AND c.status='active'", [$c]);
    $all = (int)val("SELECT COUNT(*) FROM children WHERE creche_id=? AND status='active' AND ((allergies IS NOT NULL AND allergies<>'') OR (medical_notes IS NOT NULL AND medical_notes<>''))", [$c]);
    $nop = (int)val("SELECT COUNT(*) FROM children ch WHERE ch.creche_id=? AND ch.status='active' AND NOT EXISTS (SELECT 1 FROM child_parent cp JOIN parents pa ON pa.id=cp.parent_id WHERE cp.child_id=ch.id AND pa.creche_id=ch.creche_id)", [$c]);
    $rows = [[rx('Enfants inscrits', 'الأطفال المسجلون', 'Enrolled children'), (string)$act, ''], [rx('Liste d\'attente', 'قائمة الانتظار', 'Waiting list'), (string)$wait, ''], [rx('Jours d\'ouverture', 'أيام العمل', 'Open days'), (string)count($open), ''],
        [rx('Taux de présence', 'نسبة الحضور', 'Attendance rate'), round($rate * 100) . ' %', ''], [rx('Mensualités dues', 'الاشتراكات المستحقة', 'Monthly fees due'), '__M' . $due, ''], [t('collected'), '__M' . $col, ''], [rx('Taux d\'encaissement', 'نسبة التحصيل', 'Collection rate'), $due > 0 ? round($col / $due * 100) . ' %' : '—', ''],
        [rx('Salaires payés', 'الأجور المدفوعة', 'Salaries paid'), '__M' . $sal, ''], [rx('Solde (encaissé − salaires)', 'الرصيد', 'Balance (collected − salaries)'), '__M' . ($col - $sal), ''],
        [rx('Vaccins en retard', 'تلقيحات متأخرة', 'Overdue vaccinations'), ['v' => (string)$vac, 'tone' => $vac ? 'bad' : 'ok'], ''], [rx('Enfants avec allergie / note médicale', 'أطفال بحساسية أو ملاحظة طبية', 'Children with allergy / medical note'), (string)$all, ''], [rx('Enfants sans parent lié', 'أطفال بدون ولي', 'Children without linked parent'), ['v' => (string)$nop, 'tone' => $nop ? 'bad' : 'ok'], '']];
    $rows = array_map(fn($r) => [$r[0], $r[1]], $rows);
    return rx_ds(rx('Tableau de bord mensuel', 'لوحة القيادة الشهرية', 'Monthly dashboard'), $m, [rx_col(rx('Indicateur', 'المؤشر', 'Indicator'), 't', 44), rx_col(rx('Valeur', 'القيمة', 'Value'), 'c', 22)], $rows, null,
        [[rx('Présence', 'الحضور', 'Attendance'), round($rate * 100) . '%', $rate >= .85 ? 'ok' : 'warn'], [t('collected'), '__M' . $col, 'ok'], [rx('Solde', 'الرصيد', 'Balance'), '__M' . ($col - $sal), $col >= $sal ? 'ok' : 'bad'], [t('children'), (string)$act, '']]);
}

/** Formate une valeur de cellule pour l'écran / le PDF. */
function rx_fmt($v, string $type, string $cur): string
{
    if (is_array($v)) $v = $v['v'] ?? '';
    if (is_string($v) && str_starts_with($v, '__M')) return "\u{2066}" . rp_money((float)substr($v, 3), $cur) . "\u{2069}";
    if ($v === '' || $v === null) return '';
    return match ($type) { 'm' => "\u{2066}" . rp_money((float)$v, $cur) . "\u{2069}", 'p' => round((float)$v * 100) . ' %', 'h' => number_format((float)$v, 1, ',', ''), 'i' => (string)(int)$v, default => (string)$v };
}
function rx_tone($v): string { return is_array($v) ? (string)($v['tone'] ?? '') : ''; }

function rx_screen(array $ds, string $cur): void
{
    if ($ds['kpis']) { echo '<div class="stats">'; foreach ($ds['kpis'] as [$l, $v, $tone]) echo '<div class="stat ' . ($tone === 'ok' ? 'g' : ($tone === 'bad' ? 'r' : '')) . '"><b>' . e(rx_fmt($v, 't', $cur)) . '</b>' . e($l) . '</div>'; echo '</div>'; }
    echo '<div class="card" style="overflow:auto"><table><tr>'; foreach ($ds['cols'] as $c) echo '<th>' . e($c['l']) . '</th>'; echo '</tr>';
    foreach ($ds['rows'] as $r) { echo '<tr>'; foreach (array_values($r) as $i => $v) { $tone = rx_tone($v); $ty = $ds['cols'][$i]['t'] ?? 't'; echo '<td' . ($ty === 'm' ? ' style="text-align:end;white-space:nowrap"' : (in_array($ty, ['i', 'c', 'p', 'd', 'h'], true) ? ' style="text-align:center;white-space:nowrap"' : '')) . '>' . ($tone ? '<span class="tag ' . ($tone === 'ok' ? 'ok' : ($tone === 'bad' ? 'bad' : 'mid')) . '">' : '') . e(rx_fmt($v, $ty, $cur)) . ($tone ? '</span>' : '') . '</td>'; } echo '</tr>'; }
    if ($ds['total']) { echo '<tr style="font-weight:700">'; foreach (array_values($ds['total']) as $i => $v) echo '<td style="' . (($ds['cols'][$i]['t'] ?? 't') === 'm' ? 'text-align:end;' : '') . 'border-top:2px solid var(--pri)">' . e(rx_fmt($v, $ds['cols'][$i]['t'] ?? 't', $cur)) . '</td>'; echo '</tr>'; }
    if (!$ds['rows']) echo '<tr><td class="muted" colspan="' . count($ds['cols']) . '">' . e(t('none')) . '</td></tr>';
    echo '</table></div>'; if ($ds['note']) echo '<p class="muted small">' . e($ds['note']) . '</p>';
}
function rx_xlsx(array $ds, string $cur, string $file): never
{
    $b = new XlsxBook(); $n = count($ds['cols']); $s = $b->sheet(mb_substr($ds['title'], 0, 28), ['rtl' => lang() === 'ar', 'footer' => 'Mahd — ' . creche()['name']])->title($ds['title'] . ' — ' . creche()['name'], $n)->subtitle($ds['sub'], $n)->blank();
    $types = array_map(fn($c) => $c['t'], $ds['cols']); $s->header(array_map(fn($c) => $c['l'], $ds['cols']), array_map(fn($c) => $c['w'], $ds['cols']));
    $colour = ['ok' => '14866D', 'bad' => 'D64545', 'warn' => 'B87500'];
    foreach ($ds['rows'] as $r) {
        $vals = []; $cols = [];
        foreach (array_values($r) as $i => $v) { $t = rx_tone($v); if ($t && isset($colour[$t])) $cols[$i] = $colour[$t]; $x = is_array($v) ? ($v['v'] ?? '') : $v; if (is_string($x) && str_starts_with($x, '__M')) $x = rx_fmt($x, 't', $cur); elseif (in_array($types[$i] ?? 't', ['m', 'i', 'h', 'p'], true) && $x !== '' && is_numeric($x)) $x = (float)$x; $vals[] = $x; }
        $s->row($vals, $types, $cols ? ['colors' => $cols] : []);
    }
    if ($ds['total']) $s->total(array_map(fn($v) => is_array($v) ? ($v['v'] ?? '') : $v, $ds['total']), $types);
    $b->download($file);
}
function rx_print(array $ds, string $cur): never
{
    doc_open($ds['title'], $ds['sub'], ['landscape' => $ds['landscape']]);
    if ($ds['kpis']) doc_kpis(array_map(fn($k) => [$k[1] === '' ? '' : $k[0], rx_fmt($k[1], 't', $cur), $k[2]], $ds['kpis']));
    $align = array_map(fn($c) => ['m' => 'n', 'i' => 'c', 'c' => 'c', 'p' => 'c', 'd' => 'c', 'h' => 'c'][$c['t']] ?? 'l', $ds['cols']);
    $fmt = fn($r) => array_map(fn($v, $i) => is_array($v) ? ['v' => rx_fmt($v, $ds['cols'][$i]['t'] ?? 't', $cur), 'tone' => $v['tone'] ?? ''] : rx_fmt($v, $ds['cols'][$i]['t'] ?? 't', $cur), array_values($r), array_keys(array_values($r)));
    doc_table(array_map(fn($c) => $c['l'], $ds['cols']), array_map($fmt, $ds['rows']), $align, $ds['total'] ? $fmt($ds['total']) : null);
    if (!$ds['rows']) echo '<p class="empty">' . e(t('none')) . '</p>';
    if ($ds['note']) echo '<p class="muted">' . e($ds['note']) . '</p>';
    doc_close();
}
