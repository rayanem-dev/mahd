<?php
/* Dépenses : catégories (modifiables), pièce jointe (photo de facture ou PDF), dépenses récurrentes, totaux.
   La paie du personnel est lue dans staff_payments (même date de paiement) et affichée avec les dépenses : pas de double saisie.
   Toutes les requêtes sont filtrées par crèche ; fonctions à crèche explicite quand elles servent hors session. */

const EX_MAX_FILE = 5242880;   // 5 Mo
function ex_dir(int $cid): string { $d = dirname(__DIR__) . '/storage/expenses/' . $cid; if (!is_dir($d)) @mkdir($d, 0775, true); return $d; }
function ex_methods(): array { return ['cash' => t('cash'), 'transfer' => t('transfer'), 'cheque' => t('cheque')]; }
function ex_cat_defaults(): array
{
    return [rx('Loyer', 'الإيجار', 'Rent'), rx('Alimentation', 'التغذية', 'Food'), rx('Fournitures', 'اللوازم', 'Supplies'), rx('Électricité, eau, internet', 'كهرباء، ماء، إنترنت', 'Electricity, water, internet'),
            rx('Entretien et réparations', 'الصيانة والإصلاحات', 'Maintenance and repairs'), rx('Matériel et jouets', 'العتاد والألعاب', 'Equipment and toys'), rx('Transport', 'النقل', 'Transport'),
            rx('Assurance', 'التأمين', 'Insurance'), rx('Divers', 'متفرقات', 'Miscellaneous')];
}
function ex_ensure(int $cid): void
{
    try {
        if ((int)val('SELECT COUNT(*) FROM expense_categories WHERE creche_id=?', [$cid]) > 0) return;
        foreach (ex_cat_defaults() as $i => $n) q('INSERT IGNORE INTO expense_categories (creche_id,name,sort) VALUES (?,?,?)', [$cid, $n, $i]);
    } catch (Throwable $e) {}
}
function ex_cats(int $cid): array { ex_ensure($cid); try { return rows('SELECT * FROM expense_categories WHERE creche_id=? ORDER BY sort, name', [$cid]); } catch (Throwable $e) { return []; } }

/** Enregistre la pièce jointe : image → JPEG recompressé (sans GPS), PDF vérifié. Retourne [nom, ext, erreur]. */
function ex_store_file(array $f, int $cid): array
{
    if (empty($f['tmp_name']) || $f['error'] === UPLOAD_ERR_NO_FILE) return [null, null, ''];
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] <= 0 || $f['size'] > EX_MAX_FILE || !is_uploaded_file($f['tmp_name'])) return [null, null, 'file'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']); $name = bin2hex(random_bytes(16)); $d = ex_dir($cid);
    if ($mime === 'application/pdf') {
        if (strncmp((string)file_get_contents($f['tmp_name'], false, null, 0, 5), '%PDF-', 5) !== 0) return [null, null, 'type'];
        return move_uploaded_file($f['tmp_name'], $d . '/' . $name . '.pdf') ? [$name, 'pdf', ''] : [null, null, 'save'];
    }
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || !function_exists('imagecreatefromstring')) return [null, null, 'type'];
    $info = @getimagesize($f['tmp_name']); if (!$info || $info[0] * $info[1] > 40000000) return [null, null, 'big'];
    $im = @imagecreatefromstring((string)file_get_contents($f['tmp_name'])); if (!$im) return [null, null, 'type'];
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $ex = @exif_read_data($f['tmp_name']); $rot = [3 => 180, 6 => -90, 8 => 90][(int)($ex['Orientation'] ?? 1)] ?? 0;
        if ($rot) { $r = imagerotate($im, $rot, 0); if ($r) { imagedestroy($im); $im = $r; } }
    }
    $ok = ph_image_save($im, $d . '/' . $name . '.jpg', 1800, 85); imagedestroy($im);
    return $ok ? [$name, 'jpg', ''] : [null, null, 'save'];
}
function ex_file_path(int $cid, ?string $name, ?string $ext): ?string
{
    if (!$name || !preg_match('/^[a-f0-9]{32}$/', $name) || !in_array($ext, ['jpg', 'pdf'], true)) return null;
    $p = ex_dir($cid) . '/' . $name . '.' . $ext; return is_file($p) ? $p : null;
}
function ex_drop_file(int $cid, ?string $name, ?string $ext): void { if ($p = ex_file_path($cid, $name, $ext)) @unlink($p); }
function ex_file_error(string $e): string
{
    return ['file' => rx('Fichier refusé (5 Mo maximum).', 'الملف مرفوض (5 م.ب كحد أقصى).', 'File rejected (5 MB maximum).'), 'type' => rx('Pièce jointe : photo (JPEG, PNG, WebP) ou PDF seulement.', 'المرفق: صورة (JPEG، PNG، WebP) أو PDF فقط.', 'Attachment: photo (JPEG, PNG, WebP) or PDF only.'),
            'big' => rx('Image trop grande.', 'الصورة كبيرة جدا.', 'Image too large.')][$e] ?? rx('Pièce jointe non enregistrée.', 'تعذر حفظ المرفق.', 'Attachment not saved.');
}

/** Crée les dépenses récurrentes échues (idempotent : une ligne par modèle et par mois). */
function ex_generate(int $cid): void
{
    try {
        $now = date('Y-m');
        foreach (rows('SELECT * FROM expense_recurring WHERE creche_id=? AND active=1', [$cid]) as $r) {
            $m = $r['last_period'] ? date('Y-m', strtotime($r['last_period'] . '-01 +1 month')) : $r['start_month']; $n = 0; $last = $r['last_period'];
            while ($m <= $now && $n++ < 24) {
                $day = min((int)$r['day_of_month'], (int)date('t', strtotime($m . '-01'))); $date = sprintf('%s-%02d', $m, $day);
                if ($date > date('Y-m-d')) break;
                q('INSERT IGNORE INTO expenses (creche_id,category_id,spent_on,amount,supplier,note,method,recurring_id,rec_period) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$cid, $r['category_id'], $date, $r['amount'], $r['supplier'], $r['note'], $r['method'], $r['id'], $m]);
                $last = $m; $m = date('Y-m', strtotime($m . '-01 +1 month'));
            }
            if ($last !== $r['last_period']) q('UPDATE expense_recurring SET last_period=? WHERE id=? AND creche_id=?', [$last, $r['id'], $cid]);
        }
    } catch (Throwable $e) {}
}
/** Totaux d'un mois « AAAA-MM » : dépenses (hors paie), salaires versés, encaissements. */
function ex_month(int $cid, string $month): array
{
    $a = $month . '-01'; $b = date('Y-m-t', strtotime($a));
    try { $oth = (float)val('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE creche_id=? AND spent_on BETWEEN ? AND ?', [$cid, $a, $b]); } catch (Throwable $e) { $oth = 0.0; }
    $sal = (float)val('SELECT COALESCE(SUM(amount),0) FROM staff_payments WHERE creche_id=? AND paid_at BETWEEN ? AND ?', [$cid, $a, $b]);
    $in = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE creche_id=? AND paid_at BETWEEN ? AND ?', [$cid, $a, $b]);
    return ['other' => $oth, 'salaries' => $sal, 'out' => $oth + $sal, 'in' => $in, 'result' => $in - $oth - $sal];
}
