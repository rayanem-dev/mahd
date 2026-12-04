<?php
/* Historique des mensualités : chaque changement de tarif est daté (mois d'effet), pour que l'objectif d'encaissement d'un mois passé
   reste celui de ce mois-là. Table absente (déploiement avant migration) : tout est ignoré, comportement d'avant. */

/** À appeler quand la mensualité d'un enfant change (ancien et nouveau montant). */
function fee_record_change(int $childId, float $old, float $new): void
{
    if (abs($old - $new) < 0.005) return;
    try {
        $ch = row('SELECT enroll_date FROM children WHERE id=? AND creche_id=?', [$childId, cid()]);
        if (!$ch) return;
        $has = (int)val('SELECT COUNT(*) FROM fee_history WHERE child_id=? AND creche_id=?', [$childId, cid()]);
        if ($has === 0 && $old > 0) q('INSERT IGNORE INTO fee_history (creche_id, child_id, from_period, amount) VALUES (?,?,?,?)', [cid(), $childId, substr((string)$ch['enroll_date'], 0, 7), $old]);
        q('INSERT INTO fee_history (creche_id, child_id, from_period, amount) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount), changed_at=NOW()', [cid(), $childId, date('Y-m'), $new]);
    } catch (Throwable $e) {}
}

/** Total des mensualités dues pour un mois « AAAA-MM » (tarif en vigueur ce mois-là, enfants inscrits et encore présents ce mois-là). */
function fee_due_for_period(string $period, int $cid): float
{
    $first = $period . '-01';
    try {
        return (float)val("SELECT COALESCE(SUM(COALESCE((SELECT h.amount FROM fee_history h WHERE h.child_id=c.id AND h.creche_id=c.creche_id AND h.from_period<=? ORDER BY h.from_period DESC LIMIT 1), c.monthly_fee)),0)
            FROM children c WHERE c.creche_id=? AND c.status<>'waiting' AND c.enroll_date<=LAST_DAY(?) AND (c.status='active' OR (c.leave_date IS NOT NULL AND c.leave_date>=?)) AND (c.leave_date IS NULL OR c.leave_date>=?)",
            [$period, $cid, $first, $first, $first]);
    } catch (Throwable $e) {
        return (float)val('SELECT COALESCE(SUM(monthly_fee),0) FROM children WHERE creche_id=? AND status="active" AND enroll_date<=LAST_DAY(?)', [$cid, $first]);
    }
}
