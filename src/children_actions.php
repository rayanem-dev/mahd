<?php
/* Fiche enfant : traitement des envois du formulaire (enregistrer, parents liés, documents, photo de profil, suppression).
   Sorti de views/children.php pour séparer le traitement de l'affichage. Chaque branche se termine par une redirection. */
function children_handle_post(int $id): void
{
    $act = post('act');
    if ($act === 'save') {
        $f = [
            post('first_name'), post('last_name'), post('birth_date') ?: null, post('gender') === 'F' ? 'F' : 'M', post('section') ?: null,
            post('enroll_date') ?: date('Y-m-d'), post('leave_date') ?: null, (float)post('monthly_fee', '0'),
            post('allergies') ?: null, post('notes') ?: null, in_array(post('status'), ['active', 'waiting', 'left'], true) ? post('status') : 'active',
            preg_match('/^\d{4}-\d{2}$/', post('school_year')) ? post('school_year') : school_year_of(post('enroll_date') ?: null),
            (float)post('registration_fee', '0'), (float)post('transport_fee', '0'), post('medical_notes') ?: null, post('leave_reason') ?: null,
            post('transport_info') ?: null, post('activities') ?: null,
        ];
        if ($f[0] === '' || $f[1] === '') { flash(t('first_name') . ' ?', 'err'); redirect(url('children', ['a' => 'form', 'id' => $id])); }
        if ($id && ($oldChild = get_child($id))) {
            q('UPDATE children SET first_name=?,last_name=?,birth_date=?,gender=?,section=?,enroll_date=?,leave_date=?,monthly_fee=?,allergies=?,notes=?,status=?,school_year=?,registration_fee=?,transport_fee=?,medical_notes=?,leave_reason=?,transport_info=?,activities=? WHERE id=? AND creche_id=?', [...$f, $id, cid()]);
            fee_record_change($id, (float)$oldChild['monthly_fee'], (float)$f[7]);
        } else {
            /* Un enfant ne s'inscrit pas sans responsable joignable : parent existant, ou nom + téléphone */
            $lp0 = (int)post('parent_id'); $okP = $lp0 && val('SELECT id FROM parents WHERE id=? AND creche_id=?', [$lp0, cid()]);
            if (!$okP && (trim(post('p_name')) === '' || strlen(preg_replace('/\D/', '', post('p_phone'))) < 8)) {
                flash(rx('Parent obligatoire : nom et téléphone (8 chiffres minimum), ou choisir un parent déjà enregistré.', 'الولي إجباري: الاسم والهاتف (8 أرقام على الأقل) أو اختر وليا مسجلا.', 'Parent required: name and phone (8 digits minimum), or pick an existing parent.'), 'err');
                redirect(url('children', ['a' => 'form']));
            }
            $reg = (int)post('reg_no') ?: next_reg_no();
            if (val('SELECT id FROM children WHERE creche_id=? AND reg_no=?', [cid(), $reg])) $reg = next_reg_no();
            q('INSERT INTO children (first_name,last_name,birth_date,gender,section,enroll_date,leave_date,monthly_fee,allergies,notes,status,school_year,registration_fee,transport_fee,medical_notes,leave_reason,transport_info,activities,creche_id,reg_no,code) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$f, cid(), $reg, new_code()]);
            $id = (int)db()->lastInsertId();
            $lp = (int)post('parent_id');   // parent saisi dès l'inscription : existant (fratrie) ou nouveau
            if (!($lp && val('SELECT id FROM parents WHERE id=? AND creche_id=?', [$lp, cid()])) && trim(post('p_name')) !== '') {
                q('INSERT INTO parents (full_name,phone,creche_id) VALUES (?,?,?)', [trim(post('p_name')), post('p_phone') ?: null, cid()]);
                $lp = (int)db()->lastInsertId();
                if (filter_var(post('p_email'), FILTER_VALIDATE_EMAIL)) { try { q('UPDATE parents SET email=? WHERE id=? AND creche_id=?', [post('p_email'), $lp, cid()]); } catch (Throwable $e) {} }
            }
            if ($lp) q('INSERT IGNORE INTO child_parent (child_id,parent_id,relation,can_pickup) SELECT c.id,p.id,?,1 FROM children c JOIN parents p ON p.creche_id=c.creche_id WHERE c.id=? AND p.id=? AND c.creche_id=?', [post('p_relation', 'parent'), $id, $lp, cid()]);
            if ($f[10] === 'active') enqueue_message('welcome', get_child($id), [], 'welcome-' . $id);
        }
        flash(t('saved'));
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
    if ($act === 'delete' && is_director() && get_child($id)) {
        if ((int)val('SELECT COUNT(*) FROM payments WHERE child_id=? AND creche_id=?', [$id, cid()]) > 0) {   // les encaissements font partie de la comptabilité
            flash(rx('Suppression refusée : cet enfant a des paiements enregistrés (ils font partie des recettes). Passez-le en « Sorti » à la place.', 'تعذر الحذف: لهذا الطفل مدفوعات مسجلة (وهي جزء من الإيرادات). اجعل حالته «خرج» بدلا من ذلك.', 'Deletion refused: this child has recorded payments (part of revenue). Set them to “Left” instead.'), 'err');
            redirect(url('children', ['a' => 'file', 'id' => $id]));
        }
        ph_avatar_remove(cid(), $id);
        q('DELETE FROM children WHERE id=? AND creche_id=?', [$id, cid()]);
        ph_gc(cid());
        flash(t('deleted'));
        redirect(url('children'));
    }
    if ($act === 'enroll' && get_child($id)) {
        q("UPDATE children SET status='active', enroll_date=CURDATE() WHERE id=? AND creche_id=? AND status='waiting'", [$id, cid()]);
        enqueue_message('welcome', get_child($id), [], 'welcome-' . $id);
        flash(t('enrolled_msg'));
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
    if ($act === 'add_pickup' && get_child($id) && post('full_name') !== '') {
        q('INSERT INTO authorized_pickups (creche_id,child_id,full_name,relation,phone) VALUES (?,?,?,?,?)', [cid(), $id, post('full_name'), post('relation') ?: null, post('phone') ?: null]);
        flash(t('saved'));
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
    if ($act === 'del_pickup' && get_child($id)) {
        q('DELETE FROM authorized_pickups WHERE id=? AND child_id=? AND creche_id=?', [(int)post('pickup_id'), $id, cid()]);
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
    if ($act === 'add_vaccine' && get_child($id) && post('name') !== '') {
        q('INSERT INTO vaccinations (creche_id,child_id,name,due_on,done_on) VALUES (?,?,?,?,?)', [cid(), $id, post('name'), post('due_on') ?: null, post('done_on') ?: null]);
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
    if ($act === 'vaccine_done' && get_child($id)) {
        q('UPDATE vaccinations SET done_on=CURDATE() WHERE id=? AND child_id=? AND creche_id=?', [(int)post('vid'), $id, cid()]);
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
    if ($act === 'del_vaccine' && get_child($id)) {
        q('DELETE FROM vaccinations WHERE id=? AND child_id=? AND creche_id=?', [(int)post('vid'), $id, cid()]);
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
    if ($act === 'upload_doc' && get_child($id)) {
        $f = $_FILES['doc'] ?? null;
        $ok = $f && $f['error'] === UPLOAD_ERR_OK && $f['size'] > 0 && $f['size'] <= 5 * 1024 * 1024 && is_uploaded_file($f['tmp_name']);
        $mime = $ok ? (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : '';
        $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
        if ($ok && $ext) {
            $dir = dirname(__DIR__) . '/storage/documents/' . cid();
            if (!is_dir($dir)) mkdir($dir, 0750, true);
            $stored = bin2hex(random_bytes(16)) . '.' . $ext;
            if (move_uploaded_file($f['tmp_name'], $dir . '/' . $stored)) {
                $type = in_array(post('doc_type'), ['birth', 'vaccine', 'medical', 'id', 'other'], true) ? post('doc_type') : 'other';
                q('INSERT INTO child_documents (creche_id,child_id,doc_type,original_name,stored_name,mime,size) VALUES (?,?,?,?,?,?,?)',
                    [cid(), $id, $type, mb_substr(preg_replace('/[^\p{L}\p{N}._ -]/u', '_', basename((string)$f['name'])), 0, 180), $stored, $mime, (int)$f['size']]);
                flash(t('saved'));
            }
        } else {
            flash(t('doc_bad'), 'err');
        }
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
    if ($act === 'avatar' && ($ch0 = get_child($id))) {
        if ((int)($ch0['photo_level'] ?? 0) < 1) flash(rx('La photo de profil demande l\'autorisation photo des parents (Photos → Autorisations).', 'الصورة الشخصية تتطلب ترخيص الأولياء (الصور ← التراخيص).', 'A profile photo needs the parents\' photo consent (Photos → Consents).'), 'err');
        else { $e = ph_avatar_store($_FILES['avatar'] ?? [], cid(), $id); flash($e ? ph_avatar_error($e) : t('saved'), $e ? 'err' : 'ok'); }
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
    if ($act === 'del_avatar' && get_child($id)) { ph_avatar_remove(cid(), $id); redirect(url('children', ['a' => 'file', 'id' => $id])); }
    if ($act === 'del_doc' && get_child($id)) {
        $d = row('SELECT * FROM child_documents WHERE id=? AND child_id=? AND creche_id=?', [(int)post('doc_id'), $id, cid()]);
        if ($d) {
            @unlink(dirname(__DIR__) . '/storage/documents/' . cid() . '/' . $d['stored_name']);
            q('DELETE FROM child_documents WHERE id=? AND creche_id=?', [$d['id'], cid()]);
        }
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
    if ($act === 'link' && get_child($id)) {
        $pid = (int)post('parent_id');
        if ($pid && val('SELECT id FROM parents WHERE id=? AND creche_id=?', [$pid, cid()])) {
            q('INSERT INTO child_parent (child_id,parent_id,relation,can_pickup) SELECT c.id,p.id,?,? FROM children c JOIN parents p ON p.creche_id=c.creche_id WHERE c.id=? AND p.id=? AND c.creche_id=? ON DUPLICATE KEY UPDATE relation=VALUES(relation), can_pickup=VALUES(can_pickup)',
                [post('relation', 'parent'), post('can_pickup') === '0' ? 0 : 1, $id, $pid, cid()]);
            flash(t('saved'));
        }
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
    if ($act === 'unlink' && get_child($id)) {
        if ((int)val('SELECT COUNT(*) FROM child_parent cp JOIN children c ON c.id=cp.child_id WHERE cp.child_id=? AND c.creche_id=?', [$id, cid()]) <= 1) {
            flash(rx('Un enfant doit garder au moins un parent : ajoutez-en un autre avant de retirer celui-ci.', 'يجب أن يبقى للطفل ولي واحد على الأقل: أضف وليا آخر قبل حذف هذا.', 'A child must keep at least one parent: add another before removing this one.'), 'err');
            redirect(url('children', ['a' => 'file', 'id' => $id]));
        }
        q('DELETE cp FROM child_parent cp JOIN children c ON c.id=cp.child_id WHERE cp.child_id=? AND cp.parent_id=? AND c.creche_id=?', [$id, (int)post('parent_id'), cid()]);
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
}
