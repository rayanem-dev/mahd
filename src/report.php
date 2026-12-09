<?php
declare(strict_types=1);
/* Rapport journalier / hebdomadaire d'une crèche : données (indépendantes de la session : tout est filtré par l'identifiant de crèche passé en paramètre,
   car la tâche planifiée tourne sans utilisateur connecté), réglages, rendu e-mail HTML, Excel, page imprimable, envoi et déclenchement automatique. */

function rp_set(int $cid, string $k, $default = null)
{
    $v = val('SELECT v FROM settings WHERE creche_id=? AND k=?', [$cid, $k]);
    return $v === null ? $default : $v;
}
function rp_money($n, string $cur): string { return number_format((float)$n, 0, ',', ' ') . ' ' . $cur; }
function with_lang(string $l, callable $fn)
{
    $old = $GLOBALS['lang']; $GLOBALS['lang'] = in_array($l, ['ar', 'fr', 'en'], true) ? $l : $old;
    try { return $fn(); } finally { $GLOBALS['lang'] = $old; }
}

/** Réglages du rapport d'une crèche (valeurs par défaut incluses). */
function rp_cfg(int $cid): array
{
    $users = rp_set($cid, 'report_users'); $days = (string)rp_set($cid, 'report_days', '0,1,2,3,4');
    return [
        'on' => rp_set($cid, 'report_on', '1') === '1', 'time' => (string)rp_set($cid, 'report_time', '18:30'),
        'days' => array_values(array_filter(array_map('intval', explode(',', $days)), fn($d) => $d >= 0 && $d <= 6)),
        'lang' => (string)rp_set($cid, 'report_lang', $GLOBALS['cfg']['default_lang'] ?? 'fr'),
        'users' => $users === null ? null : array_values(array_filter(array_map('intval', explode(',', (string)$users)))),
        'extra' => array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string)rp_set($cid, 'report_extra', '')) ?: []), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))),
        'attach' => rp_set($cid, 'report_attach', '1') === '1', 'skip_empty' => rp_set($cid, 'report_skip_empty', '1') === '1',
        'weekly_on' => rp_set($cid, 'report_weekly_on', '1') === '1', 'weekly_day' => (int)rp_set($cid, 'report_weekly_day', '0'),
    ];
}
/** Adresses destinataires : directeurs choisis (tous par défaut) + adresses supplémentaires. */
function rp_recipients(int $cid): array
{
    $c = rp_cfg($cid); $out = [];
    foreach (rows("SELECT id,email FROM users WHERE creche_id=? AND role='director' AND active=1 ORDER BY id", [$cid]) as $u) {
        if (($c['users'] === null || in_array((int)$u['id'], $c['users'], true)) && filter_var($u['email'], FILTER_VALIDATE_EMAIL)) $out[strtolower($u['email'])] = $u['email'];
    }
    foreach ($c['extra'] as $e) $out[strtolower($e)] = $e;
    return array_values($out);
}

/** Données du jour. */
function rp_data(int $cid, string $day): array
{
    $cr = row('SELECT * FROM creches WHERE id=?', [$cid]) ?: ['name' => ''];
    $cur = (string)rp_set($cid, 'currency_label', 'DA'); $period = substr($day, 0, 7);
    $lateAfter = (string)rp_set($cid, 'late_after', '09:00') . ':00';
    $r = ['cid' => $cid, 'day' => $day, 'creche' => $cr['name'], 'cur' => $cur, 'period' => $period];

    // présences
    $kids = rows("SELECT c.id,c.reg_no,c.first_name,c.last_name,c.section,c.allergies,c.medical_notes,a.check_in,a.check_out,a.status att_status,a.note att_note,a.dropped_by,a.picked_by,a.nap,a.day_note
                  FROM children c LEFT JOIN attendance a ON a.child_id=c.id AND a.day=? WHERE c.creche_id=? AND c.status='active' AND c.enroll_date<=? ORDER BY c.reg_no", [$day, $cid, $day]);
    $present = $late = $absent = $sick = $excused = $notPicked = $remarks = $medical = $napList = []; $napUnset = 0;
    foreach ($kids as $k) {
        $n = trim($k['first_name'] . ' ' . $k['last_name']);
        if ($k['check_in']) {
            $present[] = ['name' => $n, 'section' => (string)$k['section'], 'in' => substr($k['check_in'], 0, 5), 'out' => $k['check_out'] ? substr($k['check_out'], 0, 5) : ''];
            if ($k['check_in'] > $lateAfter) $late[] = ['name' => $n, 'in' => substr($k['check_in'], 0, 5)];
            if (!$k['check_out']) $notPicked[] = ['name' => $n, 'in' => substr($k['check_in'], 0, 5)];
            if ($k['nap'] !== null) $napList[] = ['name' => $n, 'nap' => (int)$k['nap'] === 1, 'note' => trim((string)$k['day_note'])]; else $napUnset++;
            if ($k['allergies'] || $k['medical_notes']) $medical[] = ['name' => $n, 'text' => trim($k['allergies'] . ' ' . $k['medical_notes'])];
        } elseif ($k['att_status'] === 'sick') $sick[] = ['name' => $n, 'section' => (string)$k['section']];
        elseif ($k['att_status'] === 'excused') $excused[] = ['name' => $n, 'section' => (string)$k['section']];
        else $absent[] = ['name' => $n, 'section' => (string)$k['section']];
        if ($k['att_note']) $remarks[] = ['name' => $n, 'text' => $k['att_note']];
    }
    $r += ['active' => count($kids), 'present' => $present, 'late' => $late, 'absent' => $absent, 'sick' => $sick, 'excused' => $excused, 'notPicked' => $notPicked, 'remarks' => $remarks, 'medical' => $medical,
        'naps' => ['list' => $napList, 'slept' => count(array_filter($napList, fn($x) => $x['nap'])), 'none' => count(array_filter($napList, fn($x) => !$x['nap'])), 'unset' => $napUnset]];
    $secs = [];
    foreach ($kids as $k) { $s = (string)($k['section'] ?: '—'); $secs[$s] ??= ['name' => $s, 'active' => 0, 'present' => 0]; $secs[$s]['active']++; if ($k['check_in']) $secs[$s]['present']++; }
    $r['sections'] = array_values($secs);

    // personnel
    $staff = rows("SELECT s.full_name,s.is_educator,sa.check_in FROM staff s LEFT JOIN staff_attendance sa ON sa.staff_id=s.id AND sa.day=? WHERE s.creche_id=? AND s.status='active' ORDER BY s.full_name", [$day, $cid]);
    $r['staffPresent'] = count(array_filter($staff, fn($s) => $s['check_in'])); $r['staffAbsent'] = array_values(array_map(fn($s) => $s['full_name'], array_filter($staff, fn($s) => !$s['check_in'])));
    $edHere = count(array_filter($staff, fn($s) => $s['check_in'] && $s['is_educator'])); $ratioMax = max(1, (int)rp_set($cid, 'ratio_max', '6'));
    $r['ratio'] = ['children' => count($present), 'educators' => $edHere, 'max' => $ratioMax, 'bad' => count($present) > 0 && count($present) > $edHere * $ratioMax];

    // argent du jour
    $pays = rows('SELECT p.amount,p.kind,p.method,p.period,c.first_name,c.last_name FROM payments p JOIN children c ON c.id=p.child_id WHERE p.creche_id=? AND p.paid_at=? ORDER BY p.id', [$cid, $day]);
    $byKind = []; $byMethod = []; $tot = 0.0;
    foreach ($pays as $p) { $tot += (float)$p['amount']; $byKind[$p['kind']] = ($byKind[$p['kind']] ?? 0) + (float)$p['amount']; $byMethod[$p['method']] = ($byMethod[$p['method']] ?? 0) + (float)$p['amount']; }
    $r['pay'] = ['total' => $tot, 'count' => count($pays), 'byKind' => $byKind, 'byMethod' => $byMethod,
        'list' => array_map(fn($p) => ['name' => trim($p['first_name'] . ' ' . $p['last_name']), 'amount' => (float)$p['amount'], 'kind' => $p['kind'], 'period' => $p['period'], 'method' => $p['method']], $pays)];
    $salaries = (float)val('SELECT COALESCE(SUM(amount),0) FROM staff_payments WHERE creche_id=? AND paid_at=?', [$cid, $day]);
    $r['salaries'] = $salaries;

    // jauge du mois : mensualités dues / encaissées (même règle que la page Paiements : encaissé plafonné au dû de chaque enfant)
    $first = $period . '-01'; $last = date('Y-m-t', strtotime($first));
    $mk = rows("SELECT c.id,c.reg_no,c.first_name,c.last_name,c.monthly_fee due,COALESCE((SELECT SUM(amount) FROM payments p WHERE p.child_id=c.id AND p.kind='monthly' AND p.period=? AND p.paid_at<=?),0) paid,
                (SELECT promised_date FROM payment_promises pp WHERE pp.child_id=c.id AND pp.kind='monthly' AND pp.period=?) promised
                FROM children c WHERE c.creche_id=? AND c.status<>'waiting' AND c.enroll_date<=? AND (c.leave_date IS NULL OR c.leave_date>=?) ORDER BY c.reg_no", [$period, $day, $period, $cid, $last, $first]);
    $due = $paid = 0.0; $unpaid = []; $overdue = [];
    foreach ($mk as $k) {
        $due += (float)$k['due']; $paid += min((float)$k['paid'], (float)$k['due']);
        $rest = max(0, (float)$k['due'] - (float)$k['paid']);
        if ($rest > 0 && (float)$k['due'] > 0) {
            $row = ['name' => trim($k['first_name'] . ' ' . $k['last_name']), 'due' => (float)$k['due'], 'paid' => (float)$k['paid'], 'rest' => $rest, 'promised' => (string)$k['promised']];
            $unpaid[] = $row; if ($k['promised'] && $k['promised'] < $day) $overdue[] = $row;
        }
    }
    $monthCash = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE creche_id=? AND paid_at BETWEEN ? AND ?', [$cid, $first, $day]);
    usort($unpaid, fn($a, $b) => $b['rest'] <=> $a['rest']);
    $r['month'] = ['due' => $due, 'paid' => $paid, 'rest' => max(0, $due - $paid), 'pct' => $due > 0 ? (int)round($paid / $due * 100) : 0, 'cash' => $monthCash, 'unpaid' => $unpaid, 'overdue' => $overdue];

    // alertes
    $vac = rows('SELECT v.name,v.due_on,c.first_name,c.last_name FROM vaccinations v JOIN children c ON c.id=v.child_id WHERE v.creche_id=? AND v.done_on IS NULL AND v.due_on<? AND c.status="active" ORDER BY v.due_on LIMIT 8', [$cid, $day]);
    $r['vaccines'] = array_map(fn($v) => ['name' => trim($v['first_name'] . ' ' . $v['last_name']), 'vaccine' => $v['name'], 'due' => $v['due_on']], $vac);
    $r['birthdays'] = array_map(fn($b) => trim($b['first_name'] . ' ' . $b['last_name']), rows('SELECT first_name,last_name FROM children WHERE creche_id=? AND status="active" AND MONTH(birth_date)=MONTH(?) AND DAY(birth_date)=DAY(?)', [$cid, $day, $day]));
    $r['pending'] = (int)val("SELECT COUNT(*) FROM messages WHERE creche_id=? AND status='pending'", [$cid]);
    $r['menu'] = row('SELECT lunch,snack,notes FROM menus WHERE creche_id=? AND day=?', [$cid, $day]);

    // activité du jour (depuis le journal)
    $acts = [];
    try { $acts = rows('SELECT at,user_name,action,label,detail FROM activity_log WHERE creche_id=? AND DATE(at)=? ORDER BY id', [$cid, $day]); } catch (Throwable $e) {}
    $counts = [];
    foreach ($acts as $a) { $g = explode('.', $a['action'])[0]; $counts[$g] = ($counts[$g] ?? 0) + 1; }
    $notable = array_values(array_filter($acts, fn($a) => in_array($a['action'], ['payment.add', 'payment.delete', 'payment.promise', 'child.create', 'child.update', 'child.delete', 'child.enroll', 'staff.pay', 'staff.create', 'staff.delete', 'user.create', 'user.update', 'user.delete', 'settings.update'], true)));
    $r['activity'] = ['total' => count($acts), 'counts' => $counts, 'notable' => array_slice($notable, -20), 'notableTotal' => count($notable)];
    $r['empty'] = !$present && !$pays && !$acts && !$sick && !$excused;
    return $r;
}

/** Résumé des 7 jours se terminant à $end (inclus). */
function rp_week(int $cid, string $end): array
{
    $days = []; $totPresent = $totCash = 0; $acts = 0;
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("$end -$i day")); $x = rp_data($cid, $d);
        $days[] = ['day' => $d, 'active' => $x['active'], 'present' => count($x['present']), 'absent' => count($x['absent']), 'sick' => count($x['sick']), 'excused' => count($x['excused']), 'late' => count($x['late']), 'cash' => $x['pay']['total'], 'acts' => $x['activity']['total'], 'empty' => $x['empty']];
    }
    $open = array_values(array_filter($days, fn($d) => !$d['empty']));
    $last = rp_data($cid, $end);
    return ['cid' => $cid, 'end' => $end, 'start' => $days[0]['day'], 'creche' => $last['creche'], 'cur' => $last['cur'], 'days' => $days, 'openDays' => count($open),
        'avgPresent' => $open ? round(array_sum(array_column($open, 'present')) / count($open), 1) : 0, 'cash' => array_sum(array_column($days, 'cash')), 'acts' => array_sum(array_column($days, 'acts')),
        'month' => $last['month'], 'period' => $last['period'], 'active' => $last['active'], 'vaccines' => $last['vaccines']];
}

function rp_day_label(string $day): string
{
    $names = ['ar' => ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'], 'fr' => ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'], 'en' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']];
    return ($names[lang()] ?? $names['fr'])[(int)date('w', strtotime($day))] . ' ' . date('d/m/Y', strtotime($day));
}
function rp_kind_label(string $k): string { return t('rp_kind_' . $k); }
function rp_act_label(string $a): string { $s = t('act_' . $a); return $s === 'act_' . $a ? $a : $s; }

/** Rapport journalier en HTML d'e-mail (tableaux + styles en ligne : compatible messageries). */
function rp_email_html(array $r): string
{
    $rtl = lang() === 'ar'; $al = $rtl ? 'right' : 'left'; $cur = $r['cur']; $M = fn($n) => rp_money($n, $cur); $E = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $card = fn(string $title, string $body, string $color = '#3F6FA3') => '<div style="border:1px solid #D7DFE9;border-radius:8px;margin:0 0 12px;overflow:hidden"><div style="background:' . $color . ';color:#fff;padding:6px 10px;font-weight:bold;font-size:13px">' . $E($title) . '</div><div style="padding:8px 10px;font-size:13px">' . $body . '</div></div>';
    $kpi = fn(string $v, string $l, string $c = '#1D2B3A') => '<td style="width:25%;padding:4px"><div style="border:1px solid #D7DFE9;border-radius:8px;background:#EEF3F9;padding:8px 10px;text-align:center"><div style="font-size:19px;font-weight:bold;color:' . $c . '">' . $E($v) . '</div><div style="font-size:11px;color:#667789">' . $E($l) . '</div></div></td>';
    $list = function (array $items, callable $fmt) use ($E) { if (!$items) return '<div style="color:#667789;font-style:italic">' . $E(t('none')) . '</div>'; return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size:13px">' . implode('', array_map(fn($i) => '<tr><td style="padding:3px 0;border-bottom:1px solid #EEF1F5">' . $fmt($i) . '</td></tr>', $items)) . '</table>'; };
    $m = $r['month']; $pct = $m['pct'];
    $h = '<div dir="' . ($rtl ? 'rtl' : 'ltr') . '" style="font-family:Segoe UI,Arial,Helvetica,sans-serif;color:#1D2B3A;max-width:720px;margin:0 auto;padding:12px">'
       . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-bottom:3px solid #3F6FA3;margin-bottom:10px"><tr><td style="padding-bottom:8px"><div style="font-size:19px;font-weight:bold;color:#3F6FA3">' . $E(t('rp_title_daily')) . '</div><div style="font-size:12px;color:#667789">' . $E(rp_day_label($r['day'])) . '</div></td><td style="text-align:' . ($rtl ? 'left' : 'right') . ';font-weight:bold;vertical-align:top;padding-bottom:8px">' . $E($r['creche']) . '</td></tr></table>'
       . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr>'
       . $kpi(count($r['present']) . ' / ' . $r['active'], t('rp_present'), '#14866D') . $kpi((string)(count($r['absent']) + count($r['sick']) + count($r['excused'])), t('rp_absent_total'), count($r['absent']) ? '#D64545' : '#1D2B3A')
       . $kpi($M($r['pay']['total']), t('rp_collected_today'), '#14866D') . $kpi($M($m['rest']), t('rp_rest_month'), $m['rest'] > 0 ? '#D64545' : '#14866D') . '</tr></table>';
    // jauge du mois (cellules colorées : fonctionne sans CSS avancé)
    $h .= '<div style="margin:10px 0 14px"><div style="font-size:12px;margin-bottom:3px"><b>' . $E(t('rp_gauge_month')) . ' ' . $E($r['period']) . '</b> — ' . $E($M($m['paid'])) . ' / ' . $E($M($m['due'])) . ' (<b>' . $pct . '%</b>)</div>'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #BCC8D6;height:16px;border-radius:8px"><tr>' . ($pct > 0 ? '<td width="' . $pct . '%" bgcolor="#14866D" height="16" style="background:#14866D;height:16px;line-height:16px;font-size:1px">&nbsp;</td>' : '') . ($pct < 100 ? '<td width="' . (100 - $pct) . '%" bgcolor="#E3E9F0" style="background:#E3E9F0;font-size:1px">&nbsp;</td>' : '') . '</tr></table>'
        . '<div style="font-size:11px;color:#667789;margin-top:3px">' . $E(t('rp_cash_month')) . ' : ' . $E($M($m['cash'])) . '</div></div>';
    // présences
    $abs = $list(array_merge(array_map(fn($x) => ['t' => 'a', 'x' => $x], $r['absent']), array_map(fn($x) => ['t' => 's', 'x' => $x], $r['sick']), array_map(fn($x) => ['t' => 'e', 'x' => $x], $r['excused'])),
        fn($i) => '<b>' . $E($i['x']['name']) . '</b> <span style="color:#667789">' . $E($i['x']['section']) . '</span> — <span style="color:' . ($i['t'] === 'a' ? '#D64545' : '#B87500') . ';font-weight:bold">' . $E(t($i['t'] === 'a' ? 'rp_absent' : ($i['t'] === 's' ? 'sick' : 'excused'))) . '</span>');
    $h .= $card('👶 ' . t('rp_attendance') . ' — ' . count($r['present']) . ' / ' . $r['active'], '<div style="margin-bottom:6px">' . $E(t('rp_absent_total')) . ' :</div>' . $abs
        . ($r['late'] ? '<div style="margin:8px 0 3px"><b>⏰ ' . $E(t('late')) . ' (' . count($r['late']) . ')</b> : ' . $E(implode(' · ', array_map(fn($x) => $x['name'] . ' ' . $x['in'], $r['late']))) . '</div>' : '')
        . ($r['notPicked'] ? '<div style="margin:8px 0 3px"><b>🕘 ' . $E(t('not_picked')) . ' (' . count($r['notPicked']) . ')</b> : ' . $E(implode(' · ', array_map(fn($x) => $x['name'], $r['notPicked']))) . '</div>' : ''));
    // encaissement
    $h .= $card('💰 ' . t('rp_money'), '<div><b>' . $E(t('rp_collected_today')) . ' : ' . $E($M($r['pay']['total'])) . '</b> (' . $r['pay']['count'] . ')</div>'
        . ($r['pay']['list'] ? $list($r['pay']['list'], fn($p) => $E($p['name']) . ' — <b>' . $E($M($p['amount'])) . '</b> <span style="color:#667789">' . $E(rp_kind_label($p['kind']) . ' · ' . $p['period']) . '</span>') : '')
        . ($r['salaries'] > 0 ? '<div style="margin-top:6px;color:#667789">' . $E(t('rp_salaries_paid')) . ' : ' . $E($M($r['salaries'])) . '</div>' : ''), '#14866D');
    // reste à payer
    $un = array_slice($m['unpaid'], 0, 10);
    $h .= $card('⏳ ' . t('rp_unpaid') . ' (' . count($m['unpaid']) . ')', $list($un, fn($u) => $E($u['name']) . ' — <b style="color:#D64545">' . $E($M($u['rest'])) . '</b>' . ($u['promised'] ? ' <span style="color:' . ($u['promised'] < $r['day'] ? '#D64545' : '#667789') . '">(' . $E(t('promise_short')) . ' ' . $E($u['promised']) . ')</span>' : ''))
        . (count($m['unpaid']) > 10 ? '<div style="color:#667789;margin-top:4px">+ ' . (count($m['unpaid']) - 10) . '</div>' : ''), '#B87500');
    // alertes
    $al = '';
    if ($r['ratio']['bad']) $al .= '<div style="color:#D64545;font-weight:bold">👩‍🏫 ' . $E(t('ratio_alert')) . ' (' . $r['ratio']['children'] . ' / ' . $r['ratio']['educators'] . ' × ' . $r['ratio']['max'] . ')</div>';
    foreach ($r['medical'] as $x) $al .= '<div>⚠️ <b>' . $E($x['name']) . '</b> — ' . $E($x['text']) . '</div>';
    foreach ($r['vaccines'] as $x) $al .= '<div>💉 ' . $E($x['name']) . ' — ' . $E($x['vaccine']) . ' <span style="color:#D64545">(' . $E($x['due']) . ')</span></div>';
    foreach ($m['overdue'] as $x) $al .= '<div>📅 ' . $E(t('overdue')) . ' : <b>' . $E($x['name']) . '</b> — ' . $E($M($x['rest'])) . '</div>';
    if ($r['pending']) $al .= '<div>💬 ' . $r['pending'] . ' ' . $E(t('queued')) . '</div>';
    $h .= $card('⚠️ ' . t('alerts'), $al ?: '<div style="color:#667789;font-style:italic">' . $E(t('no_alerts')) . '</div>', '#D64545');
    // remarques, menu, anniversaires, personnel
    $rem = '';
    foreach ($r['remarks'] as $x) $rem .= '<div>📝 <b>' . $E($x['name']) . '</b> — ' . $E($x['text']) . '</div>';
    foreach ($r['birthdays'] as $x) $rem .= '<div>🎂 ' . $E($x) . '</div>';
    $rem .= '<div style="color:#667789;margin-top:4px">👩‍🏫 ' . $E(t('rp_staff')) . ' : ' . $r['staffPresent'] . ($r['staffAbsent'] ? ' — ' . $E(t('rp_absent')) . ' : ' . $E(implode(', ', $r['staffAbsent'])) : '') . '</div>';
    $h .= $card('📝 ' . t('rp_remarks'), $rem);
    // menu du jour : section à part entière
    $mn = $r['menu'];
    $h .= $card('🍽 ' . rx('Menu du jour', 'قائمة اليوم', 'Menu of the day'), $mn
        ? '<div>🥣 <b>' . $E(t('lunch')) . '</b> : ' . $E($mn['lunch'] ?: '—') . '</div><div>🍎 <b>' . $E(t('snack')) . '</b> : ' . $E($mn['snack'] ?: '—') . '</div>' . ($mn['notes'] ? '<div>ℹ️ ' . $E($mn['notes']) . '</div>' : '')
        : '<div style="color:#667789;font-style:italic">' . $E(rx('Menu non renseigné', 'لم تُسجَّل قائمة اليوم', 'Menu not entered')) . '</div>', '#B87500');
    // sieste et petits mots
    $np = $r['naps'];
    $sl = $np['list'] ? implode('', array_map(fn($x) => '<div>' . ($x['nap'] ? '😴' : '☀️') . ' <b>' . $E($x['name']) . '</b> — ' . $E($x['nap'] ? rx('sieste', 'قيلولة', 'nap') : rx('pas de sieste', 'بدون قيلولة', 'no nap')) . ' · <span style="color:#667789">' . $E($x['note'] !== '' ? $x['note'] : rx('RAS', 'لا جديد', 'Nothing to report')) . '</span></div>', $np['list']))
        : '<div style="color:#667789;font-style:italic">' . $E(rx('Aucune sieste renseignée', 'لم تُسجَّل قيلولة', 'No nap entered')) . '</div>';
    $h .= $card('😴 ' . rx('Sieste et petits mots', 'القيلولة وكلمات اليوم', 'Nap and daily notes') . ' — ' . $np['slept'] . ' / ' . count($r['present']), '<div style="color:#667789;margin-bottom:4px">' . $E(rx($np['slept'] . ' ont fait la sieste, ' . $np['none'] . ' sans sieste, ' . $np['unset'] . ' non renseigné(s)', $np['slept'] . ' ناموا قيلولة، ' . $np['none'] . ' بدون قيلولة، ' . $np['unset'] . ' غير مسجَّل', $np['slept'] . ' napped, ' . $np['none'] . ' no nap, ' . $np['unset'] . ' not entered')) . '</div>' . $sl, '#6A5ACD');
    // activité
    $a = $r['activity'];
    $h .= $card('🧾 ' . t('rp_activity') . ' (' . $a['total'] . ')', $a['notable']
        ? $list($a['notable'], fn($x) => '<span style="color:#667789">' . $E(substr($x['at'], 11, 5)) . '</span> <b>' . $E($x['user_name']) . '</b> — ' . $E(rp_act_label($x['action'])) . ' ' . $E($x['label']) . ($x['detail'] ? ' <span style="color:#667789">(' . $E(mb_substr($x['detail'], 0, 70)) . ')</span>' : ''))
        : '<div style="color:#667789;font-style:italic">' . $E(t('none')) . '</div>', '#5A6B7F');
    return $h . '<div style="font-size:11px;color:#8896A5;text-align:center;margin-top:10px">' . $E(cr_powered()) . ' — ' . $E(t('rp_footer')) . '</div></div>';
}

function rp_week_html(array $w): string
{
    $rtl = lang() === 'ar'; $E = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); $M = fn($n) => rp_money($n, $w['cur']); $m = $w['month']; $pct = $m['pct'];
    $h = '<div dir="' . ($rtl ? 'rtl' : 'ltr') . '" style="font-family:Segoe UI,Arial,Helvetica,sans-serif;color:#1D2B3A;max-width:720px;margin:0 auto;padding:12px">'
       . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-bottom:3px solid #3F6FA3;margin-bottom:10px"><tr><td style="padding-bottom:8px"><div style="font-size:19px;font-weight:bold;color:#3F6FA3">' . $E(t('rp_title_weekly')) . '</div><div style="font-size:12px;color:#667789">' . $E(date('d/m/Y', strtotime($w['start'])) . ' → ' . date('d/m/Y', strtotime($w['end']))) . '</div></td><td style="text-align:' . ($rtl ? 'left' : 'right') . ';font-weight:bold;vertical-align:top">' . $E($w['creche']) . '</td></tr></table>'
       . '<div style="margin:6px 0"><b>' . $E(t('rp_collected_week')) . ' : ' . $E($M($w['cash'])) . '</b> · ' . $E(t('rp_avg_present')) . ' : <b>' . $w['avgPresent'] . '</b> · ' . $E(t('rp_open_days')) . ' : <b>' . $w['openDays'] . '</b></div>'
       . '<table width="100%" cellspacing="0" cellpadding="5" style="border-collapse:collapse;font-size:13px;margin:8px 0"><tr style="background:#3F6FA3;color:#fff"><th>' . $E(t('date')) . '</th><th>' . $E(t('rp_present')) . '</th><th>' . $E(t('rp_absent')) . '</th><th>' . $E(t('late')) . '</th><th>' . $E(t('rp_collected_today')) . '</th></tr>';
    foreach ($w['days'] as $i => $d) $h .= '<tr style="background:' . ($i % 2 ? '#EEF3F9' : '#fff') . ';' . ($d['empty'] ? 'color:#99A5B2' : '') . '"><td style="border-bottom:1px solid #D7DFE9">' . $E(rp_day_label($d['day'])) . '</td><td align="center" style="border-bottom:1px solid #D7DFE9">' . $d['present'] . ' / ' . $d['active'] . '</td><td align="center" style="border-bottom:1px solid #D7DFE9">' . ($d['absent'] + $d['sick'] + $d['excused']) . '</td><td align="center" style="border-bottom:1px solid #D7DFE9">' . $d['late'] . '</td><td align="right" style="border-bottom:1px solid #D7DFE9">' . $E($M($d['cash'])) . '</td></tr>';
    $h .= '</table><div style="margin:10px 0 4px;font-size:12px"><b>' . $E(t('rp_gauge_month')) . ' ' . $E($w['period']) . '</b> — ' . $E($M($m['paid'])) . ' / ' . $E($M($m['due'])) . ' (<b>' . $pct . '%</b>) · ' . $E(t('rp_rest_month')) . ' : <b>' . $E($M($m['rest'])) . '</b></div>'
       . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #BCC8D6;height:16px"><tr>' . ($pct > 0 ? '<td width="' . $pct . '%" bgcolor="#14866D" height="16" style="font-size:1px">&nbsp;</td>' : '') . ($pct < 100 ? '<td width="' . (100 - $pct) . '%" bgcolor="#E3E9F0" style="font-size:1px">&nbsp;</td>' : '') . '</tr></table>'
       . '<div style="margin-top:8px;font-size:13px">⏳ ' . $E(t('rp_unpaid')) . ' : <b>' . count($m['unpaid']) . '</b> · 🧾 ' . $E(t('rp_activity')) . ' : <b>' . $w['acts'] . '</b></div>'
       . '<div style="font-size:11px;color:#8896A5;text-align:center;margin-top:10px">' . $E(cr_powered()) . ' — ' . $E(t('rp_footer')) . '</div></div>';
    return $h;
}

/** Classeur Excel du rapport du jour (plusieurs feuilles). */
function rp_xlsx(array $r): XlsxBook
{
    $b = new XlsxBook(); $rtl = lang() === 'ar'; $cur = $r['cur']; $o = ['rtl' => $rtl, 'footer' => 'Mahd — ' . $r['creche']]; $m = $r['month'];
    $s = $b->sheet(t('rp_sheet_summary'), $o)->title(t('rp_title_daily') . ' — ' . $r['creche'], 4)->subtitle(rp_day_label($r['day']), 4)->blank();
    $s->header([t('rp_indicator'), t('rp_value')], [38, 26]);
    $rows = [[t('rp_present'), count($r['present']) . ' / ' . $r['active']], [t('rp_absent'), count($r['absent'])], [t('sick'), count($r['sick'])], [t('excused'), count($r['excused'])], [t('late'), count($r['late'])], [t('not_picked'), count($r['notPicked'])],
        [t('rp_collected_today') . ' (' . $cur . ')', $r['pay']['total']], [t('rp_salaries_paid') . ' (' . $cur . ')', $r['salaries']], [t('rp_gauge_month') . ' — ' . t('due') . ' (' . $cur . ')', $m['due']], [t('rp_gauge_month') . ' — ' . t('collected') . ' (' . $cur . ')', $m['paid']],
        [t('rp_rest_month') . ' (' . $cur . ')', $m['rest']], [t('rp_gauge_month') . ' (%)', $m['pct'] / 100], [t('rp_unpaid'), count($m['unpaid'])], [t('rp_staff'), $r['staffPresent']], [t('rp_activity'), $r['activity']['total']]];
    foreach ($rows as $x) { $isPct = str_contains((string)$x[0], '(%)'); $s->row($x, ['t', $isPct ? 'p' : (is_numeric($x[1]) ? 'm' : 'c')]); }
    $p = $b->sheet(t('rp_attendance'), $o)->title(t('rp_attendance') . ' — ' . rp_day_label($r['day']), 5)->blank();
    $p->header([t('children'), t('section'), t('check_in'), t('check_out'), t('status')], [28, 16, 11, 11, 16]);
    foreach ($r['present'] as $x) $p->row([$x['name'], $x['section'], $x['in'], $x['out'], t('rp_present')], ['t', 't', 'c', 'c', 'c'], ['colors' => [4 => '14866D']]);
    foreach ($r['absent'] as $x) $p->row([$x['name'], $x['section'], '', '', t('rp_absent')], ['t', 't', 'c', 'c', 'c'], ['colors' => [4 => 'D64545']]);
    foreach ($r['sick'] as $x) $p->row([$x['name'], $x['section'], '', '', t('sick')], ['t', 't', 'c', 'c', 'c'], ['colors' => [4 => 'B87500']]);
    foreach ($r['excused'] as $x) $p->row([$x['name'], $x['section'], '', '', t('excused')], ['t', 't', 'c', 'c', 'c'], ['colors' => [4 => 'B87500']]);
    $q = $b->sheet(t('rp_money'), $o)->title(t('rp_money') . ' — ' . rp_day_label($r['day']), 5)->blank();
    $q->header([t('children'), t('amount') . ' (' . $cur . ')', t('rp_kind'), t('period'), t('method')], [28, 16, 18, 12, 14]);
    foreach ($r['pay']['list'] as $x) $q->row([$x['name'], $x['amount'], rp_kind_label($x['kind']), $x['period'], t($x['method'])], ['t', 'm', 't', 'c', 'c']);
    $q->total([t('total'), $r['pay']['total'], '', '', ''], ['t', 'm', 't', 't', 't']);
    $u = $b->sheet(t('rp_unpaid'), $o)->title(t('rp_unpaid') . ' — ' . $r['period'], 6)->blank();
    $u->header([t('children'), t('due') . ' (' . $cur . ')', t('paid') . ' (' . $cur . ')', t('remaining') . ' (' . $cur . ')', t('rp_rate'), t('promise_short')], [28, 14, 14, 16, 10, 16]);
    $td = $tp = 0;
    foreach ($m['unpaid'] as $x) { $td += $x['due']; $tp += $x['paid']; $late = $x['promised'] && $x['promised'] < $r['day']; $u->row([$x['name'], $x['due'], $x['paid'], $x['rest'], $x['due'] > 0 ? $x['paid'] / $x['due'] : 0, $x['promised']], ['t', 'm', 'm', 'm', 'p', 'd'], ['colors' => [5 => $late ? 'D64545' : '000000']]); }
    $u->dataBar(4)->total([t('total'), $td, $tp, $td - $tp, $td > 0 ? $tp / $td : 0, ''], ['t', 'm', 'm', 'm', 'p', 't']);
    $nz = $b->sheet(rx('Sieste', 'القيلولة', 'Nap'), $o)->title(rx('Sieste et petits mots', 'القيلولة وكلمات اليوم', 'Nap and daily notes') . ' — ' . rp_day_label($r['day']), 3)->blank();
    $nz->header([t('children'), rx('Sieste', 'القيلولة', 'Nap'), rx('Petit mot (vide = RAS)', 'كلمة اليوم (فارغ = لا جديد)', 'Note (empty = nothing to report)')], [28, 14, 50]);
    foreach ($r['naps']['list'] as $x) $nz->row([$x['name'], $x['nap'] ? rx('Oui', 'نعم', 'Yes') : rx('Non', 'لا', 'No'), $x['note'] !== '' ? $x['note'] : rx('RAS', 'لا جديد', 'Nothing to report')], ['t', 'c', 'w']);
    $mz = $b->sheet(rx('Menu', 'القائمة', 'Menu'), $o)->title(rx('Menu du jour', 'قائمة اليوم', 'Menu of the day') . ' — ' . rp_day_label($r['day']), 2)->blank();
    $mz->header([rx('Repas', 'الوجبة', 'Meal'), rx('Menu', 'القائمة', 'Menu')], [18, 60]);
    $mz->row([t('lunch'), (string)($r['menu']['lunch'] ?? '')], ['t', 'w']); $mz->row([t('snack'), (string)($r['menu']['snack'] ?? '')], ['t', 'w']); if (!empty($r['menu']['notes'])) $mz->row([t('notes'), (string)$r['menu']['notes']], ['t', 'w']);
    $a = $b->sheet(t('rp_activity'), $o)->title(t('rp_activity') . ' — ' . rp_day_label($r['day']), 5)->blank();
    $a->header([t('rp_time'), t('rp_user'), t('rp_action'), t('rp_concerned'), t('rp_detail')], [9, 18, 24, 26, 46]);
    foreach ($r['activity']['notable'] as $x) $a->row([substr($x['at'], 11, 5), $x['user_name'], rp_act_label($x['action']), $x['label'], $x['detail']], ['c', 't', 't', 't', 'w']);
    return $b;
}

/** Page imprimable du rapport journalier. */
function rp_doc(array $r): never
{
    $cur = $r['cur']; $M = fn($n) => rp_money($n, $cur); $m = $r['month'];
    doc_open(t('rp_title_daily'), rp_day_label($r['day']));
    doc_kpis([[t('rp_present'), count($r['present']) . ' / ' . $r['active'], 'ok'], [t('rp_absent_total'), count($r['absent']) + count($r['sick']) + count($r['excused']), count($r['absent']) ? 'bad' : ''],
        [t('rp_collected_today'), $M($r['pay']['total']), 'ok'], [t('rp_rest_month'), $M($m['rest']), $m['rest'] > 0 ? 'bad' : 'ok']]);
    doc_gauge($m['pct'], t('rp_gauge_month') . ' ' . $r['period'], $M($m['paid']) . ' / ' . $M($m['due']), t('rp_cash_month') . ' : ' . $M($m['cash']));
    doc_section(t('rp_attendance'));
    $rows = [];
    foreach ($r['absent'] as $x) $rows[] = [$x['name'], $x['section'], ['v' => t('rp_absent'), 'tone' => 'bad']];
    foreach ($r['sick'] as $x) $rows[] = [$x['name'], $x['section'], ['v' => t('sick'), 'tone' => 'warn']];
    foreach ($r['excused'] as $x) $rows[] = [$x['name'], $x['section'], ['v' => t('excused'), 'tone' => 'warn']];
    if ($rows) doc_table([t('children'), t('section'), t('status')], $rows, ['l', 'l', 'c']); else doc_empty(t('rp_nobody_absent'));
    if ($r['late']) { doc_section(t('late')); doc_table([t('children'), t('check_in')], array_map(fn($x) => [$x['name'], $x['in']], $r['late']), ['l', 'c']); }
    if ($r['notPicked']) { doc_section(t('not_picked')); doc_table([t('children'), t('check_in')], array_map(fn($x) => [$x['name'], $x['in']], $r['notPicked']), ['l', 'c']); }
    doc_section(t('rp_money'));
    if ($r['pay']['list']) doc_table([t('children'), t('rp_kind'), t('period'), t('amount')], array_map(fn($x) => [$x['name'], rp_kind_label($x['kind']), $x['period'], $M($x['amount'])], $r['pay']['list']), ['l', 'l', 'c', 'n'], [t('total'), '', '', $M($r['pay']['total'])]); else doc_empty(t('none'));
    doc_section(t('rp_unpaid') . ' (' . count($m['unpaid']) . ')');
    if ($m['unpaid']) doc_table([t('children'), t('due'), t('paid'), t('remaining'), t('promise_short')], array_map(fn($x) => [$x['name'], $M($x['due']), $M($x['paid']), ['v' => $M($x['rest']), 'tone' => 'bad'], ['v' => $x['promised'], 'tone' => $x['promised'] && $x['promised'] < $r['day'] ? 'bad' : '']], array_slice($m['unpaid'], 0, 40)), ['l', 'n', 'n', 'n', 'c']); else doc_empty(t('none'));
    doc_section(t('alerts'));
    $al = [];
    if ($r['ratio']['bad']) $al[] = ['👩‍🏫', t('ratio_alert') . ' (' . $r['ratio']['children'] . ' / ' . $r['ratio']['educators'] . ' × ' . $r['ratio']['max'] . ')'];
    foreach ($r['medical'] as $x) $al[] = ['⚠️', $x['name'] . ' — ' . $x['text']];
    foreach ($r['vaccines'] as $x) $al[] = ['💉', $x['name'] . ' — ' . $x['vaccine'] . ' (' . $x['due'] . ')'];
    foreach ($m['overdue'] as $x) $al[] = ['📅', t('overdue') . ' : ' . $x['name'] . ' — ' . $M($x['rest'])];
    if ($al) doc_table(['', t('rp_detail')], $al, ['c', 'l']); else doc_empty(t('no_alerts'));
    $rem = [];
    foreach ($r['remarks'] as $x) $rem[] = [$x['name'], $x['text']];
    if ($rem) { doc_section(t('rp_remarks')); doc_table([t('children'), t('notes')], $rem); }
    doc_section('🍽 ' . rx('Menu du jour', 'قائمة اليوم', 'Menu of the day'));
    if ($r['menu']) doc_table([rx('Repas', 'الوجبة', 'Meal'), rx('Menu', 'القائمة', 'Menu')], array_values(array_filter([[t('lunch'), $r['menu']['lunch'] ?: '—'], [t('snack'), $r['menu']['snack'] ?: '—'], $r['menu']['notes'] ? [t('notes'), $r['menu']['notes']] : null])), ['l', 'l']); else doc_empty(rx('Menu non renseigné', 'لم تُسجَّل قائمة اليوم', 'Menu not entered'));
    doc_section('😴 ' . rx('Sieste et petits mots', 'القيلولة وكلمات اليوم', 'Nap and daily notes'));
    if ($r['naps']['list']) doc_table([t('children'), rx('Sieste', 'القيلولة', 'Nap'), rx('Petit mot', 'كلمة اليوم', 'Note')], array_map(fn($x) => [$x['name'], $x['nap'] ? rx('Oui', 'نعم', 'Yes') : rx('Non', 'لا', 'No'), $x['note'] !== '' ? $x['note'] : rx('RAS', 'لا جديد', 'Nothing to report')], $r['naps']['list']), ['l', 'c', 'l']); else doc_empty(rx('Aucune sieste renseignée', 'لم تُسجَّل قيلولة', 'No nap entered'));
    doc_section(t('rp_activity') . ' (' . $r['activity']['total'] . ')');
    if ($r['activity']['notable']) doc_table([t('rp_time'), t('rp_user'), t('rp_action'), t('rp_detail')], array_map(fn($x) => [substr($x['at'], 11, 5), $x['user_name'], rp_act_label($x['action']) . ' ' . $x['label'], $x['detail']], $r['activity']['notable']), ['c', 'l', 'l', 'l']); else doc_empty(t('none'));
    doc_close();
}

/** Envoie le rapport (journalier ou hebdomadaire). Renvoie [nombre d'envois réussis, message]. Écrit dans report_log. */
function rp_send(int $cid, string $day, string $kind = 'daily', ?string $logDay = null): array
{
    $logDay ??= $day;
    $cfg = rp_cfg($cid); $to = rp_recipients($cid);
    if (!$to) { q('INSERT INTO report_log (creche_id,kind,day,recipients,ok,note) VALUES (?,?,?,?,0,?)', [$cid, $kind, $logDay, '', 'no_recipient']); return [0, 'no_recipient']; }
    $ok = 0; $errs = [];
    with_lang($cfg['lang'], function () use ($cid, $day, $kind, $cfg, $to, &$ok, &$errs) {
        if ($kind === 'weekly') { $w = rp_week($cid, $day); $html = rp_week_html($w); $subject = t('rp_title_weekly') . ' — ' . $w['creche'] . ' — ' . date('d/m', strtotime($w['start'])) . ' → ' . date('d/m/Y', strtotime($w['end'])); $att = []; }
        else {
            $r = rp_data($cid, $day); $html = rp_email_html($r); $subject = t('rp_title_daily') . ' — ' . $r['creche'] . ' — ' . date('d/m/Y', strtotime($day)); $att = [];
            if ($cfg['attach']) { $tmp = tempnam(sys_get_temp_dir(), 'mahdr'); rp_xlsx($r)->save($tmp); $att[] = ['name' => 'rapport-' . $day . '.xlsx', 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'data' => file_get_contents($tmp)]; @unlink($tmp); }
        }
        foreach ($to as $addr) { $e = mail_send($addr, $subject, $html, '', $att, mail_opts_for($cid)); if ($e === null) $ok++; else $errs[] = $addr . ' : ' . $e; }
    });
    q('INSERT INTO report_log (creche_id,kind,day,recipients,ok,note) VALUES (?,?,?,?,?,?)', [$cid, $kind, $logDay, mb_substr(implode(', ', $to), 0, 600), $ok > 0 ? 1 : 0, mb_substr(implode(' | ', $errs), 0, 300)]);
    return [$ok, implode(' | ', $errs)];
}

/** Appelée par la tâche planifiée : envoie les rapports dont l'heure est passée et qui n'ont pas encore été envoyés. Renvoie des lignes de compte rendu. */
function rp_run_due(?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable('now', new DateTimeZone($GLOBALS['cfg']['timezone'] ?? 'Africa/Algiers'));
    $log = []; $today = $now->format('Y-m-d'); $hm = $now->format('H:i'); $dow = (int)$now->format('w');
    foreach (rows('SELECT id,name FROM creches WHERE active=1 ORDER BY id') as $c) {
        $cid = (int)$c['id'];
        try { if (function_exists('ms_state') && ms_state($cid)['state'] === 'suspendu') continue; } catch (Throwable $e) {}
        $cfg = rp_cfg($cid);
        if (!$cfg['on'] || $hm < $cfg['time']) continue;
        // journalier : jour ouvrable choisi, pas déjà envoyé, au plus 3 tentatives ratées
        if (in_array($dow, $cfg['days'], true) && !val("SELECT 1 FROM report_log WHERE creche_id=? AND kind='daily' AND day=? AND ok=1", [$cid, $today])
            && (int)val("SELECT COUNT(*) FROM report_log WHERE creche_id=? AND kind='daily' AND day=? AND ok=0", [$cid, $today]) < 3) {
            if ($cfg['skip_empty'] && rp_data($cid, $today)['empty']) { $log[] = "{$c['name']} : journée sans activité, rien envoyé"; }
            else { [$ok, $note] = rp_send($cid, $today, 'daily'); $log[] = "{$c['name']} : journalier " . ($ok ? "envoyé à $ok" : "ÉCHEC ($note)"); }
        }
        // hebdomadaire : les 7 jours se terminant hier
        if ($cfg['weekly_on'] && $dow === $cfg['weekly_day'] && !val("SELECT 1 FROM report_log WHERE creche_id=? AND kind='weekly' AND day=? AND ok=1", [$cid, $today])
            && (int)val("SELECT COUNT(*) FROM report_log WHERE creche_id=? AND kind='weekly' AND day=? AND ok=0", [$cid, $today]) < 3) {
            [$ok, $note] = rp_send($cid, date('Y-m-d', strtotime($today . ' -1 day')), 'weekly', $today);   // journalisé au jour d'envoi : évite le double envoi
            $log[] = "{$c['name']} : hebdomadaire " . ($ok ? "envoyé à $ok" : "ÉCHEC ($note)");
        }
    }
    return $log;
}
