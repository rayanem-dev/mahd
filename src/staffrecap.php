<?php
declare(strict_types=1);
/* Récapitulatif mensuel du personnel (paie) : présences, retards, absences, heures, salaire. Fonctions à crèche explicite.
   Jours d'ouverture = jours où quelqu'un (enfant ou employée) a été pointé. Absence = jour d'ouverture sans pointage (les congés ne sont pas encore gérés).
   Retard = arrivée après l'heure d'ouverture + tolérance (réglage `staff_grace`, 15 min par défaut). Les heures ne comptent que les jours avec arrivée ET départ. */

function sr_hm(float $hours): string { $m = (int)round($hours * 60); return intdiv($m, 60) . ' h ' . str_pad((string)($m % 60), 2, '0', STR_PAD_LEFT); }

function sr_data(int $cid, string $month): array
{
    $from = $month . '-01'; $to = date('Y-m-t', strtotime($from));
    $cr = row('SELECT open_time FROM creches WHERE id=?', [$cid]);
    $grace = max(0, (int)rp_set($cid, 'staff_grace', '15'));
    $limit = date('H:i:s', strtotime((string)($cr['open_time'] ?? '07:00:00')) + $grace * 60);
    $open = array_column(rows('SELECT day FROM (SELECT day FROM attendance WHERE creche_id=? AND day BETWEEN ? AND ? UNION SELECT day FROM staff_attendance WHERE creche_id=? AND day BETWEEN ? AND ?) x ORDER BY day',
        [$cid, $from, $to, $cid, $from, $to]), 'day');
    $att = [];
    foreach (rows('SELECT staff_id, day, check_in, check_out FROM staff_attendance WHERE creche_id=? AND day BETWEEN ? AND ? ORDER BY day', [$cid, $from, $to]) as $r) $att[(int)$r['staff_id']][$r['day']] = $r;
    $paid = array_column(rows('SELECT staff_id, SUM(amount) amt FROM staff_payments WHERE creche_id=? AND period=? GROUP BY staff_id', [$cid, $month]), 'amt', 'staff_id');
    $staff = rows("SELECT * FROM staff WHERE creche_id=? AND (status='active' OR id IN (SELECT staff_id FROM staff_attendance WHERE creche_id=? AND day BETWEEN ? AND ?)) AND (hire_date IS NULL OR hire_date<=?) ORDER BY full_name", [$cid, $cid, $from, $to, $to]);
    $out = []; $detail = [];
    foreach ($staff as $s) {
        $mine = $att[(int)$s['id']] ?? [];
        $days = array_values(array_filter($open, fn($d) => !$s['hire_date'] || $d >= $s['hire_date']));
        $present = 0; $late = 0; $hours = 0.0; $noOut = 0; $sumIn = 0; $nIn = 0;
        foreach ($mine as $d => $r) {
            if (!$r['check_in']) continue;
            $present++; $isLate = $r['check_in'] > $limit; if ($isLate) $late++;
            $sumIn += (int)substr($r['check_in'], 0, 2) * 60 + (int)substr($r['check_in'], 3, 2); $nIn++;
            $h = null;
            if ($r['check_out']) { $h = max(0.0, (strtotime($r['check_out']) - strtotime($r['check_in'])) / 3600); $hours += $h; } else $noOut++;
            $detail[] = ['name' => $s['full_name'], 'day' => $d, 'in' => substr($r['check_in'], 0, 5), 'out' => $r['check_out'] ? substr($r['check_out'], 0, 5) : '', 'hours' => $h, 'late' => $isLate];
        }
        $absent = max(0, count($days) - $present);
        $out[] = ['id' => (int)$s['id'], 'name' => $s['full_name'], 'job' => (string)$s['job'], 'open' => count($days), 'present' => $present, 'absent' => $absent, 'late' => $late, 'hours' => $hours,
            'avg_in' => $nIn ? sprintf('%02d:%02d', intdiv(intdiv($sumIn, $nIn), 60), intdiv($sumIn, $nIn) % 60) : '', 'no_out' => $noOut, 'rate' => count($days) ? min(1.0, $present / count($days)) : 0.0,
            'salary' => (float)$s['salary'], 'paid' => (float)($paid[$s['id']] ?? 0), 'full' => (float)$s['salary'] > 0 && (float)($paid[$s['id']] ?? 0) >= (float)$s['salary']];
    }
    usort($detail, fn($a, $b) => [$a['name'], $a['day']] <=> [$b['name'], $b['day']]);
    return ['month' => $month, 'open_days' => count($open), 'rows' => $out, 'detail' => $detail, 'limit' => substr($limit, 0, 5), 'grace' => $grace,
            'cur' => (string)rp_set($cid, 'currency_label', 'DA')];
}
