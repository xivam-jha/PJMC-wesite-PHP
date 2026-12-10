<?php

declare(strict_types=1);

/* PJMC Status — Part 18I.3: draft ordering and pinning.
 * Internal only. The calling admin page must authenticate and verify CSRF.
 * Published/hidden items and any previously queued item are read-only here.
 * No Firebase calls, media changes or content-version changes.
 */
if (!defined('PJMC_STATUS_ORDER_INTERNAL') || PJMC_STATUS_ORDER_INTERNAL !== true) {
    http_response_code(403);
    exit;
}

const PJMC_ORDER_MAX_DRAFTS = 200;

function pjoPositive($value): int
{
    if ((!is_int($value) && !is_string($value))
        || !preg_match('/\A[1-9][0-9]*\z/', (string)$value)) {
        throw new DomainException('Invalid order identity or revision.');
    }
    $number = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($number === false) throw new DomainException('Invalid order identity or revision.');
    return $number;
}

/* A complete draft snapshot, not a paginated subset. A previously queued
 * draft is excluded even if its current local state is draft. */
function pjoDraftRows(PDO $conn, int $groupId, bool $lock = false): array
{
    pjoPositive($groupId);
    if ($lock && !$conn->inTransaction()) throw new LogicException('Order transaction required.');
    $sql = "SELECT i.id, i.revision, i.sort_order, i.is_pinned, i.status_type,
                i.title, i.content, i.caption
            FROM pjmc_status_items i
            WHERE i.group_id = ? AND i.deleted_at IS NULL AND i.publish_state = 'draft'
                AND i.status_type IN ('text','photo','video')
                AND NOT EXISTS (SELECT 1 FROM pjmc_status_sync_queue q
                    WHERE q.entity_type = 'item' AND q.entity_key = CAST(i.id AS CHAR))
            ORDER BY i.id LIMIT " . (PJMC_ORDER_MAX_DRAFTS + 1);
    $stmt = $conn->prepare($sql . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$groupId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    if (count($rows) > PJMC_ORDER_MAX_DRAFTS) {
        throw new DomainException('Too many drafts for a single order change.');
    }
    usort($rows, static function (array $a, array $b): int {
        return ((int)$b['is_pinned'] <=> (int)$a['is_pinned'])
            ?: ((int)$a['sort_order'] <=> (int)$b['sort_order'])
            ?: (pjoPositive($a['id']) <=> pjoPositive($b['id']));
    });
    return $rows;
}

/* Return ordered records with revision tokens for the future Arrange UI. */
function pjmcStatusDraftOrderSnapshot(PDO $conn, int $groupId): array
{
    pjoPositive($groupId);
    $stmt = $conn->prepare('SELECT id, name FROM pjmc_status_groups WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$groupId]);
    $group = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    if (!is_array($group)) throw new DomainException('Status circle unavailable.');
    return ['group'=>$group, 'items'=>pjoDraftRows($conn, $groupId)];
}

/* Pure validation/plan. Input is a complete list of {id, revision} objects.
 * Pin-enabled callers must supply a boolean pinned field on every entry.
 * Sort positions are calculated here; content versions are never accepted. */
function pjoOrderPlan(array $rows, array $ordered, bool $allowPin = false): array
{
    if (!array_is_list($rows) || !array_is_list($ordered)
        || count($rows) !== count($ordered) || count($rows) > PJMC_ORDER_MAX_DRAFTS) {
        throw new DomainException('Draft list changed. Refresh and retry.');
    }
    $current = [];
    foreach ($rows as $row) {
        $id = pjoPositive($row['id'] ?? null);
        $rev = pjoPositive($row['revision'] ?? null);
        $pin = $row['is_pinned'] ?? null;
        $order = filter_var($row['sort_order'] ?? null, FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>0,'max_range'=>1000000]]);
        if (isset($current[$id]) || !in_array($pin, [0,1,'0','1'], true) || $order === false) {
            throw new DomainException('Invalid saved ordering data.');
        }
        $current[$id] = ['revision'=>$rev, 'pin'=>(int)$pin, 'order'=>$order];
    }
    $seen = [];
    $plan = [];
    $unpinnedSeen = false;
    foreach ($ordered as $index => $entry) {
        if (!is_array($entry) || count($entry) !== ($allowPin ? 3 : 2)
            || !array_key_exists('id', $entry) || !array_key_exists('revision', $entry)
            || ($allowPin && (!array_key_exists('pinned', $entry) || !is_bool($entry['pinned'])))) {
            throw new DomainException('Invalid draft order.');
        }
        $id = pjoPositive($entry['id']);
        $rev = pjoPositive($entry['revision']);
        if (isset($seen[$id]) || !isset($current[$id]) || $current[$id]['revision'] !== $rev) {
            throw new DomainException('Draft list or revision changed. Refresh and retry.');
        }
        $seen[$id] = true;
        $row = $current[$id];
        // Validate the final requested pin state, not the previous saved state.
        $pin = $allowPin ? (int)$entry['pinned'] : $row['pin'];
        if ($pin === 0) $unpinnedSeen = true;
        elseif ($unpinnedSeen) throw new DomainException('Pinned drafts must remain above other drafts.');
        $position = $index + 1;
        if ($row['order'] !== $position || $row['pin'] !== $pin) {
            if ($rev === PHP_INT_MAX) throw new DomainException('Draft revision limit reached.');
            $change = ['id'=>$id,'revision'=>$rev,'sort_order'=>$position];
            if ($allowPin) $change['is_pinned'] = $pin;
            $plan[] = $change;
        }
    }
    return $plan;
}

/* Atomic draft order update. Re-check membership, the complete list and every
 * revision under locks. The editor/publication path also locks group before
 * item. No remote request is made while holding these locks. */
function pjmcStatusSaveDraftOrder(PDO $conn, int $groupId, int $adminId, array $ordered, bool $allowPin = false): array
{
    pjoPositive($groupId);
    pjoPositive($adminId);
    if ($conn->inTransaction()) throw new LogicException('Order save requires its own transaction.');
    if (!array_is_list($ordered) || count($ordered) > PJMC_ORDER_MAX_DRAFTS) {
        throw new DomainException('Invalid draft order.');
    }
    try {
        $conn->beginTransaction();
        foreach ([
            ['SELECT id FROM admins WHERE id = ? LIMIT 1 FOR UPDATE', $adminId, 'Admin account unavailable.'],
            ['SELECT id FROM pjmc_status_groups WHERE id = ? AND deleted_at IS NULL LIMIT 1 FOR UPDATE', $groupId, 'Status circle unavailable.']
        ] as [$sql,$id,$message]) {
            $stmt = $conn->prepare($sql);
            $stmt->execute([$id]);
            $exists = $stmt->fetchColumn() !== false;
            $stmt->closeCursor();
            if (!$exists) throw new DomainException($message);
        }
        $rows = pjoDraftRows($conn, $groupId, true);
        $plan = pjoOrderPlan($rows, $ordered, $allowPin);
        $stmt = $conn->prepare("UPDATE pjmc_status_items i SET i.sort_order = ?, "
            . ($allowPin ? "i.is_pinned = ?, " : "") . "
            i.revision = i.revision + 1, i.updated_by = ?, i.updated_at = UTC_TIMESTAMP()
            WHERE i.id = ? AND i.group_id = ? AND i.revision = ?
                AND i.deleted_at IS NULL AND i.publish_state = 'draft'
                AND i.status_type IN ('text','photo','video')
                AND NOT EXISTS (SELECT 1 FROM pjmc_status_sync_queue q
                    WHERE q.entity_type = 'item' AND q.entity_key = CAST(i.id AS CHAR))");
        foreach ($plan as $change) {
            $params = [$change['sort_order']];
            if ($allowPin) $params[] = $change['is_pinned'];
            $stmt->execute(array_merge($params, [$adminId,$change['id'],$groupId,$change['revision']]));
            if ($stmt->rowCount() !== 1) throw new DomainException('Draft changed. Refresh and retry.');
            $stmt->closeCursor();
        }
        $conn->commit();
        return ['success'=>true,'group_id'=>$groupId,'total'=>count($rows),'changed'=>count($plan)];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $error;
    }
}
