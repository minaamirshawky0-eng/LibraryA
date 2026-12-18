<?php
declare(strict_types=1);

require_once __DIR__ . '/_helpers.php';

$method = requireMethod(['GET', 'POST', 'PATCH']);
$pdo = getDB();
apiRequireAdmin($pdo);

if ($method === 'GET') {
    $status = trim((string) ($_GET['status'] ?? 'all'));
    $allowed = ['all', 'pending', 'approved', 'rejected', 'returned', 'cancelled'];
    if (!in_array($status, $allowed, true)) {
        jsonError('Invalid status filter.', 422);
    }

    $sql = '
        SELECT
            r.id, r.user_id, r.book_id, r.request_type, r.status, r.requested_days,
            r.user_note, r.admin_note, r.requested_at, r.reviewed_at, r.due_date, r.returned_at,
            u.name AS user_name, u.email AS user_email,
            b.title AS book_title, b.author AS book_author, b.category AS book_category,
            b.available_copies, b.total_copies
        FROM borrow_requests r
        INNER JOIN users u ON u.id = r.user_id
        INNER JOIN books b ON b.id = r.book_id
    ';
    $params = [];

    if ($status !== 'all') {
        $sql .= ' WHERE r.status = ?';
        $params[] = $status;
    }

    $sql .= " ORDER BY CASE WHEN r.status = 'pending' THEN 0 ELSE 1 END, r.requested_at DESC, r.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];
        $row['book_id'] = (int) $row['book_id'];
        $row['requested_days'] = (int) $row['requested_days'];
        $row['available_copies'] = (int) $row['available_copies'];
        $row['total_copies'] = (int) $row['total_copies'];
    }
    unset($row);

    jsonResponse([
        'success' => true,
        'count' => count($rows),
        'data' => $rows,
    ]);
}

// POST / PATCH: Admin approves, rejects, or marks a request as returned
$data = getRequestData();
$requestId = (int) ($data['request_id'] ?? $data['id'] ?? 0);
$action = strtolower(trim((string) ($data['action'] ?? '')));
$adminNote = trim((string) ($data['admin_note'] ?? ''));
$customDueDate = trim((string) ($data['due_date'] ?? ''));

if ($requestId <= 0) {
    jsonError('request_id is required.', 422);
}
if (!in_array($action, ['approve', 'reject', 'mark_returned'], true)) {
    jsonError('action must be "approve", "reject", or "mark_returned".', 422);
}
if (mb_strlen($adminNote) > 500) {
    jsonError('admin_note must not exceed 500 characters.', 422);
}

try {
    $pdo->beginTransaction();

    $reqStmt = $pdo->prepare('SELECT * FROM borrow_requests WHERE id = ? FOR UPDATE');
    $reqStmt->execute([$requestId]);
    $req = $reqStmt->fetch();

    if (!$req) {
        $pdo->rollBack();
        jsonError('Request not found.', 404);
    }

    if ($action === 'approve' || $action === 'reject') {
        if ($req['status'] !== 'pending') {
            $pdo->rollBack();
            jsonError('Only pending requests can be approved or rejected.', 409);
        }

        $bookStmt = $pdo->prepare('SELECT id, title, available_copies FROM books WHERE id = ? FOR UPDATE');
        $bookStmt->execute([(int) $req['book_id']]);
        $book = $bookStmt->fetch();

        if ($action === 'approve') {
            if (!$book || (int) $book['available_copies'] <= 0) {
                $pdo->rollBack();
                jsonError('No available copies left for this book.', 409);
            }

            $today = new DateTimeImmutable('today');
            $dueDateObj = $customDueDate !== '' ? DateTimeImmutable::createFromFormat('Y-m-d', $customDueDate) : false;
            if (!$dueDateObj || $dueDateObj < $today) {
                $days = max(1, (int) $req['requested_days']);
                $dueDateObj = $today->modify('+' . $days . ' days');
            }

            $defaultApprovalNote = 'تمت الموافقة على طلب الاستعارة، وعليك الذهاب لاستلام الكتاب.';
            $storedNote = $adminNote !== '' ? $adminNote : $defaultApprovalNote;

            $pdo->prepare('UPDATE books SET available_copies = available_copies - 1 WHERE id = ?')
                ->execute([(int) $book['id']]);

            $pdo->prepare(
                "UPDATE borrow_requests SET status = 'approved', reviewed_at = NOW(), due_date = ?, admin_note = ? WHERE id = ?"
            )->execute([
                $dueDateObj->format('Y-m-d'),
                $storedNote,
                $requestId,
            ]);

            $notifTitle = 'تمت الموافقة على طلب الاستعارة — ' . $book['title'];
            $notifMessage = 'تمت الموافقة على طلب الاستعارة لكتاب "' . $book['title']
                . '"، وعليك الذهاب لاستلام الكتاب من المكتبة. موعد الإرجاع المحدد: '
                . $dueDateObj->format('Y-m-d')
                . ($adminNote !== '' ? ' | ملاحظة الإدارة: ' . $adminNote : '');

            $pdo->prepare('INSERT INTO notifications (user_id, request_id, title, message) VALUES (?, ?, ?, ?)')
                ->execute([(int) $req['user_id'], $requestId, $notifTitle, $notifMessage]);

            $pdo->commit();

            jsonResponse([
                'success' => true,
                'message' => 'Request approved and user notified.',
                'data' => [
                    'request_id' => $requestId,
                    'status' => 'approved',
                    'due_date' => $dueDateObj->format('Y-m-d'),
                    'admin_note' => $storedNote,
                    'notification_sent' => $notifMessage,
                ],
            ]);
        } else {
            $bookTitle = $book['title'] ?? 'Book';
            $storedNote = $adminNote !== '' ? $adminNote : 'تم رفض الطلب من قبل الإدارة.';

            $pdo->prepare(
                "UPDATE borrow_requests SET status = 'rejected', reviewed_at = NOW(), admin_note = ? WHERE id = ?"
            )->execute([$storedNote, $requestId]);

            $notifTitle = 'تحديث بخصوص طلب الاستعارة — ' . $bookTitle;
            $notifMessage = 'تم رفض طلب الاستعارة لكتاب "' . $bookTitle . '".' . ($adminNote !== '' ? ' السبب: ' . $adminNote : '');

            $pdo->prepare('INSERT INTO notifications (user_id, request_id, title, message) VALUES (?, ?, ?, ?)')
                ->execute([(int) $req['user_id'], $requestId, $notifTitle, $notifMessage]);

            $pdo->commit();

            jsonResponse([
                'success' => true,
                'message' => 'Request rejected and user notified.',
                'data' => [
                    'request_id' => $requestId,
                    'status' => 'rejected',
                    'admin_note' => $storedNote,
                ],
            ]);
        }
    }

    // mark_returned
    if ($req['status'] !== 'approved') {
        $pdo->rollBack();
        jsonError('Only approved requests can be marked as returned.', 409);
    }

    $pdo->prepare('UPDATE books SET available_copies = LEAST(total_copies, available_copies + 1) WHERE id = ?')
        ->execute([(int) $req['book_id']]);

    $pdo->prepare("UPDATE borrow_requests SET status = 'returned', returned_at = NOW() WHERE id = ?")
        ->execute([$requestId]);

    $pdo->commit();

    jsonResponse([
        'success' => true,
        'message' => 'Book marked as returned and inventory updated.',
        'data' => [
            'request_id' => $requestId,
            'status' => 'returned',
        ],
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonError('Internal server error while processing request.', 500);
}
