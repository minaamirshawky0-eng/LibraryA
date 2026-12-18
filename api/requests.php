<?php
declare(strict_types=1);

require_once __DIR__ . '/_helpers.php';

$method = requireMethod(['GET', 'POST', 'DELETE']);
$pdo = getDB();
$user = apiRequireAuth($pdo);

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
            b.title AS book_title, b.author AS book_author, b.category AS book_category,
            b.isbn AS book_isbn, b.available_copies, b.total_copies
        FROM borrow_requests r
        INNER JOIN books b ON b.id = r.book_id
        WHERE r.user_id = ?
    ';
    $params = [(int) $user['id']];

    if ($status !== 'all') {
        $sql .= ' AND r.status = ?';
        $params[] = $status;
    }

    $sql .= ' ORDER BY r.requested_at DESC, r.id DESC';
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

$data = getRequestData();

if ($method === 'DELETE' || (($data['action'] ?? '') === 'cancel')) {
    $requestId = (int) ($_GET['id'] ?? $data['request_id'] ?? $data['id'] ?? 0);
    if ($requestId <= 0) {
        jsonError('request_id (or query ?id=) is required.', 422);
    }

    $stmt = $pdo->prepare(
        "UPDATE borrow_requests SET status = 'cancelled' WHERE id = ? AND user_id = ? AND status = 'pending'"
    );
    $stmt->execute([$requestId, (int) $user['id']]);

    if ($stmt->rowCount() === 0) {
        jsonError('Pending request not found or already reviewed.', 404);
    }

    jsonResponse([
        'success' => true,
        'message' => 'Borrow request cancelled.',
    ]);
}

// POST: Create a new borrow or reserve request
$bookId = (int) ($data['book_id'] ?? 0);
$requestType = strtolower(trim((string) ($data['request_type'] ?? 'borrow')));
$requestedDays = (int) ($data['requested_days'] ?? 14);
$userNote = trim((string) ($data['user_note'] ?? ''));

if ($bookId <= 0) {
    jsonError('Valid book_id is required.', 422);
}
if (!in_array($requestType, ['borrow', 'reserve'], true)) {
    jsonError('request_type must be "borrow" or "reserve".', 422);
}
if ($requestedDays < 1 || $requestedDays > 30) {
    jsonError('requested_days must be between 1 and 30.', 422);
}
if (mb_strlen($userNote) > 500) {
    jsonError('user_note must not exceed 500 characters.', 422);
}

$bookStmt = $pdo->prepare('SELECT * FROM books WHERE id = ? LIMIT 1');
$bookStmt->execute([$bookId]);
$book = $bookStmt->fetch();

if (!$book) {
    jsonError('Book not found.', 404);
}

if ($requestType === 'borrow' && (int) $book['available_copies'] <= 0) {
    jsonError('No available copies for immediate borrow. Use request_type="reserve" instead.', 409);
}

$dupStmt = $pdo->prepare(
    "SELECT id, status FROM borrow_requests WHERE user_id = ? AND book_id = ? AND status IN ('pending', 'approved') LIMIT 1"
);
$dupStmt->execute([(int) $user['id'], $bookId]);
if ($dupStmt->fetch()) {
    jsonError('You already have an active or pending request for this book.', 409);
}

$insert = $pdo->prepare(
    'INSERT INTO borrow_requests (user_id, book_id, request_type, status, requested_days, user_note) VALUES (?, ?, ?, ?, ?, ?)'
);
$insert->execute([
    (int) $user['id'],
    $bookId,
    $requestType,
    'pending',
    $requestedDays,
    $userNote !== '' ? $userNote : null,
]);

$newId = (int) $pdo->lastInsertId();
$fetch = $pdo->prepare('
    SELECT r.*, b.title AS book_title, b.author AS book_author, b.category AS book_category
    FROM borrow_requests r
    INNER JOIN books b ON b.id = r.book_id
    WHERE r.id = ? LIMIT 1
');
$fetch->execute([$newId]);
$created = $fetch->fetch();
$created['id'] = (int) $created['id'];
$created['user_id'] = (int) $created['user_id'];
$created['book_id'] = (int) $created['book_id'];
$created['requested_days'] = (int) $created['requested_days'];

jsonResponse([
    'success' => true,
    'message' => 'Request submitted and pending admin approval.',
    'data' => $created,
], 201);
