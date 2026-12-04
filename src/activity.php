<?php
declare(strict_types=1);
/* Journal d'activité d'une crèche : qui a fait quoi, quand. Visible du directeur seulement, conservation illimitée.
   Principe : un seul point d'accrochage (index.php) décrit l'action AVANT la vue (état « avant »), puis un rappel de fin de requête compare
   avec l'état « après » et n'écrit que si la requête a réellement modifié des données sans afficher d'erreur. Aucune vue n'est à modifier. */

/** Écrit une ligne ; ne lève jamais d'exception (le journal ne doit pas casser l'application). */
function act_log(string $action, string $entity = '', ?int $entityId = null, string $label = '', string $detail = '', ?int $crecheId = null, ?array $who = null): void
{
    try {
        $crecheId ??= cid();
        if (!$crecheId) return;
        $u = $who ?? user();
        $st = db()->prepare('INSERT INTO activity_log (creche_id,user_id,user_name,role,support,action,entity,entity_id,label,detail) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $st->execute([$crecheId, $u['id'] ?? null, mb_substr((string)($u['name'] ?? ''), 0, 120), (string)($u['role'] ?? ''), ms_in_support() ? 1 : 0,
            $action, $entity, $entityId, mb_substr($label, 0, 200), mb_substr($detail, 0, 600)]);
    } catch (Throwable $e) { /* table absente avant migration : on ignore */ }
}

function act_pick(array $row, array $fields): array { return array_intersect_key($row, array_flip($fields)); }
function act_diff(?array $before, ?array $after, array $fields): string
{
    if (!$before || !$after) return '';
    $out = [];
    foreach ($fields as $f) {
        $b = (string)($before[$f] ?? ''); $a = (string)($after[$f] ?? '');
        if ($b !== $a) $out[] = $f . ': ' . (mb_strlen($b) > 40 ? mb_substr($b, 0, 40) . '…' : ($b === '' ? '∅' : $b)) . ' → ' . (mb_strlen($a) > 40 ? mb_substr($a, 0, 40) . '…' : ($a === '' ? '∅' : $a));
    }
    return implode(' ; ', $out);
}

const ACT_CHILD_FIELDS = ['first_name', 'last_name', 'birth_date', 'gender', 'section', 'enroll_date', 'leave_date', 'monthly_fee', 'allergies', 'notes', 'status', 'school_year', 'registration_fee', 'transport_fee', 'medical_notes', 'leave_reason', 'transport_info', 'activities'];

/** Décrit l'action demandée par la requête POST courante (avant exécution de la vue). Renvoie null si elle n'est pas journalisée. */
function act_describe(string $page): ?array
{
    $act = post('act');
    $id = (int)($_GET['id'] ?? post('id'));
    $child = static fn(int $i): ?array => $i ? row('SELECT * FROM children WHERE id=? AND creche_id=?', [$i, cid()]) : null;
    $d = ['action' => '', 'entity' => '', 'id' => null, 'label' => '', 'detail' => '', 'before' => null, 'table' => '', 'fields' => []];
    switch ($page) {
        case 'children':
            $map = ['delete' => 'child.delete', 'enroll' => 'child.enroll', 'add_pickup' => 'pickup.add', 'del_pickup' => 'pickup.delete', 'add_vaccine' => 'vaccine.add',
                    'vaccine_done' => 'vaccine.done', 'del_vaccine' => 'vaccine.delete', 'upload_doc' => 'document.upload', 'del_doc' => 'document.delete', 'avatar' => 'child.avatar', 'del_avatar' => 'child.avatar_delete', 'link' => 'child.link_parent', 'unlink' => 'child.unlink_parent'];
            if ($act !== 'save' && !isset($map[$act])) return null;
            $b = $child($id); $d['entity'] = 'child'; $d['id'] = $id ?: null; $d['before'] = $b; $d['table'] = 'children'; $d['fields'] = ACT_CHILD_FIELDS;
            $d['label'] = $b ? child_name($b) : trim(post('first_name') . ' ' . post('last_name'));
            $d['action'] = $act === 'save' ? ($b ? 'child.update' : 'child.create') : $map[$act];
            if (in_array($act, ['add_pickup'], true)) $d['detail'] = post('full_name');
            if (in_array($act, ['add_vaccine'], true)) $d['detail'] = post('name');
            if ($act === 'upload_doc') $d['detail'] = post('doc_type');
            if ($act === 'link' || $act === 'unlink') { $pn = (string)val('SELECT full_name FROM parents WHERE id=? AND creche_id=?', [(int)post('parent_id'), cid()]); $d['detail'] = $pn; }
            return $d;
        case 'parents':
            if (in_array($act, ['portal_invite', 'portal_off', 'portal_on'], true)) {
                $b = $id ? row('SELECT * FROM parents WHERE id=? AND creche_id=?', [$id, cid()]) : null;
                return ['action' => 'parent.' . $act, 'entity' => 'parent', 'id' => $id ?: null, 'label' => $b['full_name'] ?? '', 'detail' => '', 'before' => null, 'table' => '', 'fields' => []];
            }
            if (!in_array($act, ['save', 'delete'], true)) return null;
            $b = $id ? row('SELECT * FROM parents WHERE id=? AND creche_id=?', [$id, cid()]) : null;
            return ['action' => $act === 'delete' ? 'parent.delete' : ($b ? 'parent.update' : 'parent.create'), 'entity' => 'parent', 'id' => $id ?: null, 'label' => $b['full_name'] ?? post('full_name'),
                    'detail' => '', 'before' => $b, 'table' => 'parents', 'fields' => ['full_name', 'phone', 'address', 'job']];
        case 'photos':
            if (!in_array($act, ['upload', 'delete', 'consent'], true)) return null;
            $c = $act === 'consent' ? $child((int)post('child_id')) : null;
            return ['action' => ['upload' => 'photo.upload', 'delete' => 'photo.delete', 'consent' => 'photo.consent'][$act], 'entity' => $c ? 'child' : 'photo', 'id' => $c ? (int)$c['id'] : null, 'label' => $c ? child_name($c) : '',
                    'detail' => $act === 'consent' ? 'niveau ' . (int)post('level') . ' · ' . post('given_by') : '', 'before' => null, 'table' => '', 'fields' => []];
        case 'staff':
            if (!in_array($act, ['save', 'delete', 'pay', 'delete_pay'], true)) return null;
            $b = $id ? row('SELECT * FROM staff WHERE id=? AND creche_id=?', [$id, cid()]) : null;
            $a = ['save' => $b ? 'staff.update' : 'staff.create', 'delete' => 'staff.delete', 'pay' => 'staff.pay', 'delete_pay' => 'staff.pay_delete'][$act];
            return ['action' => $a, 'entity' => 'staff', 'id' => $id ?: null, 'label' => $b['full_name'] ?? post('full_name'), 'detail' => $act === 'pay' ? post('amount') . ' · ' . post('period') : '',
                    'before' => $b, 'table' => 'staff', 'fields' => ['full_name', 'phone', 'job', 'section', 'salary', 'hire_date', 'status', 'is_educator']];
        case 'attendance':
            if (in_array($act, ['in', 'out', 'sick', 'excused', 'reset'], true)) {
                $c = $child((int)post('child_id'));
                return ['action' => 'attendance.' . $act, 'entity' => 'child', 'id' => $c ? (int)$c['id'] : null, 'label' => $c ? child_name($c) : '', 'detail' => post('day') . ($act === 'in' ? ' ' . post('by') . post('by_other') : ''), 'before' => null, 'table' => '', 'fields' => []];
            }
            if (in_array($act, ['sin', 'sout'], true)) {
                $s = row('SELECT * FROM staff WHERE id=? AND creche_id=?', [(int)post('staff_id'), cid()]);
                return ['action' => 'staffatt.' . $act, 'entity' => 'staff', 'id' => $s ? (int)$s['id'] : null, 'label' => $s['full_name'] ?? '', 'detail' => '', 'before' => null, 'table' => '', 'fields' => []];
            }
            if ($act === 'scan') {
                $code = strtoupper(post('code'));
                $c = row('SELECT * FROM children WHERE creche_id=? AND (code=? OR reg_no=?)', [cid(), $code, (int)$code]);
                $s = $c ? null : row('SELECT * FROM staff WHERE creche_id=? AND code=?', [cid(), $code]);
                return ['action' => 'attendance.scan', 'entity' => $c ? 'child' : 'staff', 'id' => (int)($c['id'] ?? $s['id'] ?? 0) ?: null, 'label' => $c ? child_name($c) : (string)($s['full_name'] ?? ''), 'detail' => '', 'before' => null, 'table' => '', 'fields' => []];
            }
            return null;
        case 'payments':
            if ($act === 'pay' || $act === 'promise') {
                $c = $child((int)post('child_id'));
                return ['action' => $act === 'pay' ? 'payment.add' : 'payment.promise', 'entity' => 'child', 'id' => $c ? (int)$c['id'] : null, 'label' => $c ? child_name($c) : '',
                        'detail' => $act === 'pay' ? post('amount') . ' · ' . post('kind', 'monthly') . ' · ' . post('period') . ' · ' . post('method', 'cash') : post('period') . ' → ' . post('promised_date'), 'before' => null, 'table' => '', 'fields' => []];
            }
            if ($act === 'delete') {
                $p = row('SELECT p.*, c.first_name, c.last_name FROM payments p JOIN children c ON c.id=p.child_id WHERE p.id=? AND p.creche_id=?', [(int)post('id'), cid()]);
                return ['action' => 'payment.delete', 'entity' => 'child', 'id' => $p ? (int)$p['child_id'] : null, 'label' => $p ? trim($p['first_name'] . ' ' . $p['last_name']) : '',
                        'detail' => $p ? $p['amount'] . ' · ' . $p['kind'] . ' · ' . $p['period'] . ' · ' . $p['paid_at'] : '', 'before' => null, 'table' => '', 'fields' => []];
            }
            return null;
        case 'messages':
            if (!in_array($act, ['send', 'send_queued', 'dismiss', 'notice'], true)) return null;
            $pid = $act === 'send' ? (int)post('parent_id') : (int)val('SELECT parent_id FROM messages WHERE id=? AND creche_id=?', [(int)post('id'), cid()]);
            $pn = (string)val('SELECT full_name FROM parents WHERE id=? AND creche_id=?', [$pid, cid()]);
            return ['action' => ['send' => 'message.send', 'send_queued' => 'message.send', 'dismiss' => 'message.dismiss', 'notice' => 'message.notice'][$act], 'entity' => 'parent', 'id' => $pid ?: null,
                    'label' => $act === 'notice' ? post('section') : $pn, 'detail' => $act === 'send' ? mb_substr(post('body'), 0, 80) : '', 'before' => null, 'table' => '', 'fields' => []];
        case 'users':
            if (!in_array($act, ['save', 'delete', 'creds'], true)) return null;
            if (!$id) $id = (int)post('id');
            $b = $id ? row("SELECT id,name,email,role,perms,contact_email FROM users WHERE id=? AND creche_id=?", [$id, cid()]) : null;
            return ['action' => $act === 'delete' ? 'user.delete' : (($b || $act === 'creds') ? 'user.update' : 'user.create'), 'entity' => 'user', 'id' => $id ?: null, 'label' => $b['name'] ?? post('name'),
                    'detail' => $act === 'creds' ? 'password (' . post('via') . ') ; ' : ($act === 'save' && ($_POST['password'] ?? '') !== '' ? ($b ? 'password ; ' : '') : ''), 'before' => $b, 'table' => 'users', 'fields' => ['name', 'email', 'role', 'perms', 'contact_email']];
        case 'settings':
            $b = creche() ?: [];
            $b['_settings'] = json_encode(array_column(rows('SELECT k,v FROM settings WHERE creche_id=? ORDER BY k', [cid()]), 'v', 'k'), JSON_UNESCAPED_UNICODE);
            return ['action' => 'settings.update', 'entity' => 'creche', 'id' => cid(), 'label' => (string)($b['name'] ?? ''), 'detail' => '', 'before' => $b, 'table' => 'creches', 'fields' => ['name', 'phone', 'address', 'currency', 'open_time', 'close_time']];
        case 'dashboard':
            if ($act !== 'save_menu') return null;
            return ['action' => 'menu.save', 'entity' => 'menu', 'id' => null, 'label' => post('lunch'), 'detail' => '', 'before' => null, 'table' => '', 'fields' => []];
        case 'report':
            if (!in_array($act, ['config', 'send'], true)) return null;
            return ['action' => $act === 'send' ? 'report.send' : 'report.config', 'entity' => 'report', 'id' => null, 'label' => '', 'detail' => '', 'before' => null, 'table' => '', 'fields' => []];
    }
    return null;
}

/** À appeler une fois par requête POST, avant la vue : enregistre le rappel de fin de requête. */
function act_watch(string $page): void
{
    if (!is_post() || !cid()) return;
    try { $d = act_describe($page); } catch (Throwable $e) { return; }
    if (!$d) return;
    $who = user();
    $GLOBALS['db_writes'] = 0;
    $errBefore = array_sum(array_map(fn($f) => $f[0] === 'err' ? 1 : 0, $_SESSION['flash'] ?? []));
    $crecheId = cid();
    register_shutdown_function(function () use ($d, $who, $errBefore, $crecheId, $page) {
        try {
            if (($GLOBALS['db_writes'] ?? 0) < 1) return;
            $errNow = array_sum(array_map(fn($f) => $f[0] === 'err' ? 1 : 0, $_SESSION['flash'] ?? []));
            if ($errNow > $errBefore) return;
            $id = $d['id']; $label = $d['label']; $detail = $d['detail'];
            if ($d['table'] && $d['fields']) {
                $after = null;
                if ($d['table'] === 'creches') {
                    $after = row('SELECT * FROM creches WHERE id=?', [$crecheId]) ?: [];
                    $after['_settings'] = json_encode(array_column(rows('SELECT k,v FROM settings WHERE creche_id=? ORDER BY k', [$crecheId]), 'v', 'k'), JSON_UNESCAPED_UNICODE);
                    $detail = act_diff($d['before'], $after, $d['fields']);
                    $sb = json_decode((string)($d['before']['_settings'] ?? '{}'), true) ?: []; $sa = json_decode($after['_settings'], true) ?: [];
                    $keys = []; foreach (array_unique(array_merge(array_keys($sb), array_keys($sa))) as $k) if (($sb[$k] ?? null) !== ($sa[$k] ?? null)) $keys[] = $k;
                    if ($keys) $detail .= ($detail ? ' ; ' : '') . implode(', ', $keys);
                } elseif ($d['id']) {
                    $after = row('SELECT * FROM `' . $d['table'] . '` WHERE id=?' . ($d['table'] === 'users' ? ' AND creche_id=?' : ' AND creche_id=?'), [$d['id'], $crecheId]);
                    if ($d['before'] && $after) $detail = act_diff($d['before'], $after, $d['fields']);
                    elseif ($d['before'] && !$after) $detail = '';
                } elseif (str_ends_with($d['action'], '.create')) {   // identifiant inconnu avant l'insertion : on retrouve la ligne créée
                    $col = ['children' => 'first_name', 'parents' => 'full_name', 'staff' => 'full_name', 'users' => 'name'][$d['table']] ?? null;
                    if ($col) $id = (int)val("SELECT id FROM `{$d['table']}` WHERE creche_id=? ORDER BY id DESC LIMIT 1", [$crecheId]) ?: null;
                }
                if (str_ends_with($d['action'], '.update') && $detail === '') return;   // enregistrement sans changement réel
            }
            if ($d['action'] === 'user.update' || $d['action'] === 'user.create') $detail = preg_replace('/email: [^;]*→ /', 'email → ', $detail);
            act_log($d['action'], $d['entity'], $id, $label, $detail, $crecheId, $who);
        } catch (Throwable $e) { /* jamais d'erreur visible */ }
    });
}

function act_groups(): array
{
    return ['child' => ['child.', 'pickup.', 'vaccine.', 'document.'], 'attendance' => ['attendance.', 'staffatt.'], 'payment' => ['payment.', 'staff.pay', 'expense.'], 'message' => ['message.'],
            'staff' => ['staff.create', 'staff.update', 'staff.delete'], 'parent' => ['parent.'], 'admin' => ['user.', 'settings.', 'menu.', 'report.', 'login']];
}
