<?php
declare(strict_types=1);

require_once __DIR__ . '/_helpers.php';

$method = requireMethod(['GET', 'POST', 'PUT', 'PATCH', 'DELETE']);
$pdo = getDB();

/**
 * Formats book numeric columns consistently for JSON responses.
 */
function formatBookRow(array $book): array
{
    $book['id'] = (int) $book['id'];
    $book['total_copies'] = (int) $book['total_copies'];
    $book['available_copies'] = (int) $book['available_copies'];
    return $book;
}

/**
 * Parses and validates JSON request body strictly when raw input is present.
 */
function readValidatedJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            jsonError('Invalid JSON payload.', 400);
        }
        return $decoded;
    }

    if (!empty($_POST)) {
        return $_POST;
    }

    return [];
}

/**
 * Resolves a book ID from query (?id=), PATH_INFO (/books.php/1), or request body.
 */
function resolveBookId(array $data = []): int
{
    if (isset($_GET['id']) && $_GET['id'] !== '') {
        if (filter_var($_GET['id'], FILTER_VALIDATE_INT) === false) {
            return -1;
        }
        return (int) $_GET['id'];
    }

    $pathInfo = trim((string) ($_SERVER['PATH_INFO'] ?? ''), '/');
    if ($pathInfo !== '') {
        if (filter_var($pathInfo, FILTER_VALIDATE_INT) === false) {
            return -1;
        }
        return (int) $pathInfo;
    }

    if (array_key_exists('id', $data) && $data['id'] !== '' && $data['id'] !== null) {
        if (filter_var($data['id'], FILTER_VALIDATE_INT) === false) {
            return -1;
        }
        return (int) $data['id'];
    }

    return 0;
}

/**
 * Validates integer values strictly (accepts int or integer string).
 */
function parseStrictInt(mixed $value, string $fieldName, int $min): int
{
    if (is_bool($value) || filter_var($value, FILTER_VALIDATE_INT) === false) {
        jsonError("Field '{$fieldName}' must be a valid integer.", 400);
    }
    $intVal = (int) $value;
    if ($intVal < $min) {
        jsonError("Field '{$fieldName}' must be at least {$min}.", 400);
    }
    return $intVal;
}

try {
    // 1. GET: List/search books or fetch a single book by ID
    if ($method === 'GET') {
        $bookId = resolveBookId();
        if ($bookId < 0) {
            jsonError('Book ID must be a positive integer.', 400);
        }

        if ($bookId > 0) {
            $stmt = $pdo->prepare('SELECT * FROM books WHERE id = ? LIMIT 1');
            $stmt->execute([$bookId]);
            $book = $stmt->fetch();
            if (!$book) {
                jsonError('Book not found.', 404);
            }

            jsonResponse([
                'success' => true,
                'data' => formatBookRow($book),
            ], 200);
        }

        $search = trim((string) ($_GET['q'] ?? ''));
        $category = trim((string) ($_GET['category'] ?? ''));
        $availability = trim((string) ($_GET['availability'] ?? 'all'));

        $where = [];
        $params = [];

        if ($search !== '') {
            $where[] = '(title LIKE ? OR author LIKE ? OR category LIKE ? OR isbn LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }

        if ($category !== '') {
            $where[] = 'category = ?';
            $params[] = $category;
        }

        if ($availability === 'available') {
            $where[] = 'available_copies > 0';
        }

        $sql = 'SELECT * FROM books';
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $books = array_map('formatBookRow', $stmt->fetchAll());

        $categories = $pdo->query('SELECT DISTINCT category FROM books ORDER BY category ASC')
            ->fetchAll(PDO::FETCH_COLUMN);

        jsonResponse([
            'success' => true,
            'count' => count($books),
            'categories' => $categories,
            'data' => $books,
        ], 200);
    }

    // All write operations (POST, PUT, PATCH, DELETE) require Admin authentication
    apiRequireAdmin($pdo);

    // 2. POST: Create a new book
    if ($method === 'POST') {
        $data = readValidatedJsonBody();

        $title = trim((string) ($data['title'] ?? ''));
        $author = trim((string) ($data['author'] ?? ''));
        $category = trim((string) ($data['category'] ?? ''));
        $isbn = array_key_exists('isbn', $data) && $data['isbn'] !== null ? trim((string) $data['isbn']) : '';
        $description = array_key_exists('description', $data) && $data['description'] !== null ? trim((string) $data['description']) : '';

        if ($title === '' || $author === '' || $category === '') {
            jsonError('Fields title, author, and category are required.', 400);
        }
        if (mb_strlen($title) > 200 || mb_strlen($author) > 150 || mb_strlen($category) > 100 || mb_strlen($isbn) > 32) {
            jsonError('One or more text fields exceed maximum allowed length.', 400);
        }

        $totalCopies = array_key_exists('total_copies', $data)
            ? parseStrictInt($data['total_copies'], 'total_copies', 1)
            : 1;

        $availableCopies = array_key_exists('available_copies', $data)
            ? parseStrictInt($data['available_copies'], 'available_copies', 0)
            : $totalCopies;

        if ($availableCopies > $totalCopies) {
            jsonError('available_copies cannot exceed total_copies.', 400);
        }

        $coverColor = array_key_exists('cover_color', $data) && $data['cover_color'] !== null && trim((string) $data['cover_color']) !== ''
            ? trim((string) $data['cover_color'])
            : '#1B4332';

        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $coverColor)) {
            jsonError('cover_color must be a valid hex color (e.g. #1B4332).', 400);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO books (title, author, category, isbn, description, total_copies, available_copies, cover_color) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $title,
            $author,
            $category,
            $isbn !== '' ? $isbn : null,
            $description !== '' ? $description : null,
            $totalCopies,
            $availableCopies,
            $coverColor,
        ]);

        $newId = (int) $pdo->lastInsertId();
        $created = $pdo->prepare('SELECT * FROM books WHERE id = ? LIMIT 1');
        $created->execute([$newId]);
        $book = $created->fetch();

        jsonResponse([
            'success' => true,
            'message' => 'Book added successfully.',
            'data' => formatBookRow($book),
        ], 201);
    }

    // 3. PUT: Full update of an existing book by ID
    if ($method === 'PUT') {
        $data = readValidatedJsonBody();
        $bookId = resolveBookId($data);
        if ($bookId <= 0) {
            jsonError('A valid positive book ID is required (?id= or JSON id).', 400);
        }

        $existStmt = $pdo->prepare('SELECT * FROM books WHERE id = ? LIMIT 1');
        $existStmt->execute([$bookId]);
        $existing = $existStmt->fetch();
        if (!$existing) {
            jsonError('Book not found.', 404);
        }

        $title = trim((string) ($data['title'] ?? ''));
        $author = trim((string) ($data['author'] ?? ''));
        $category = trim((string) ($data['category'] ?? ''));

        if ($title === '' || $author === '' || $category === '') {
            jsonError('PUT requires title, author, category, total_copies, and available_copies.', 400);
        }
        if (!array_key_exists('total_copies', $data) || !array_key_exists('available_copies', $data)) {
            jsonError('PUT requires total_copies and available_copies.', 400);
        }

        $isbn = array_key_exists('isbn', $data) && $data['isbn'] !== null ? trim((string) $data['isbn']) : '';
        $description = array_key_exists('description', $data) && $data['description'] !== null ? trim((string) $data['description']) : '';

        if (mb_strlen($title) > 200 || mb_strlen($author) > 150 || mb_strlen($category) > 100 || mb_strlen($isbn) > 32) {
            jsonError('One or more text fields exceed maximum allowed length.', 400);
        }

        $totalCopies = parseStrictInt($data['total_copies'], 'total_copies', 1);
        $availableCopies = parseStrictInt($data['available_copies'], 'available_copies', 0);
        if ($availableCopies > $totalCopies) {
            jsonError('available_copies cannot exceed total_copies.', 400);
        }

        $coverColor = array_key_exists('cover_color', $data) && $data['cover_color'] !== null && trim((string) $data['cover_color']) !== ''
            ? trim((string) $data['cover_color'])
            : '#1B4332';

        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $coverColor)) {
            jsonError('cover_color must be a valid hex color (e.g. #1B4332).', 400);
        }

        $updateStmt = $pdo->prepare(
            'UPDATE books SET title = ?, author = ?, category = ?, isbn = ?, description = ?, total_copies = ?, available_copies = ?, cover_color = ? WHERE id = ?'
        );
        $updateStmt->execute([
            $title,
            $author,
            $category,
            $isbn !== '' ? $isbn : null,
            $description !== '' ? $description : null,
            $totalCopies,
            $availableCopies,
            $coverColor,
            $bookId,
        ]);

        $fetchStmt = $pdo->prepare('SELECT * FROM books WHERE id = ? LIMIT 1');
        $fetchStmt->execute([$bookId]);
        $updated = $fetchStmt->fetch();

        jsonResponse([
            'success' => true,
            'message' => 'Book updated successfully.',
            'data' => formatBookRow($updated),
        ], 200);
    }

    // 4. PATCH: Partial update of one or more fields without altering omitted fields
    if ($method === 'PATCH') {
        $data = readValidatedJsonBody();
        $bookId = resolveBookId($data);
        if ($bookId <= 0) {
            jsonError('A valid positive book ID is required (?id= or JSON id).', 400);
        }

        $existStmt = $pdo->prepare('SELECT * FROM books WHERE id = ? LIMIT 1');
        $existStmt->execute([$bookId]);
        $existing = $existStmt->fetch();
        if (!$existing) {
            jsonError('Book not found.', 404);
        }

        $setClauses = [];
        $params = [];

        if (array_key_exists('title', $data)) {
            $title = trim((string) $data['title']);
            if ($title === '' || mb_strlen($title) > 200) {
                jsonError('Field title must be non-empty and at most 200 characters.', 400);
            }
            $setClauses[] = 'title = ?';
            $params[] = $title;
        }

        if (array_key_exists('author', $data)) {
            $author = trim((string) $data['author']);
            if ($author === '' || mb_strlen($author) > 150) {
                jsonError('Field author must be non-empty and at most 150 characters.', 400);
            }
            $setClauses[] = 'author = ?';
            $params[] = $author;
        }

        if (array_key_exists('category', $data)) {
            $category = trim((string) $data['category']);
            if ($category === '' || mb_strlen($category) > 100) {
                jsonError('Field category must be non-empty and at most 100 characters.', 400);
            }
            $setClauses[] = 'category = ?';
            $params[] = $category;
        }

        if (array_key_exists('isbn', $data)) {
            $isbn = $data['isbn'] !== null ? trim((string) $data['isbn']) : '';
            if (mb_strlen($isbn) > 32) {
                jsonError('Field isbn must be at most 32 characters.', 400);
            }
            $setClauses[] = 'isbn = ?';
            $params[] = $isbn !== '' ? $isbn : null;
        }

        if (array_key_exists('description', $data)) {
            $description = $data['description'] !== null ? trim((string) $data['description']) : '';
            $setClauses[] = 'description = ?';
            $params[] = $description !== '' ? $description : null;
        }

        $effectiveTotal = (int) $existing['total_copies'];
        $effectiveAvailable = (int) $existing['available_copies'];

        if (array_key_exists('total_copies', $data)) {
            $effectiveTotal = parseStrictInt($data['total_copies'], 'total_copies', 1);
            $setClauses[] = 'total_copies = ?';
            $params[] = $effectiveTotal;
        }

        if (array_key_exists('available_copies', $data)) {
            $effectiveAvailable = parseStrictInt($data['available_copies'], 'available_copies', 0);
            $setClauses[] = 'available_copies = ?';
            $params[] = $effectiveAvailable;
        }

        if ($effectiveAvailable > $effectiveTotal) {
            jsonError('available_copies cannot exceed total_copies.', 400);
        }

        if (array_key_exists('cover_color', $data)) {
            $coverColor = trim((string) $data['cover_color']);
            if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $coverColor)) {
                jsonError('cover_color must be a valid hex color (e.g. #1B4332).', 400);
            }
            $setClauses[] = 'cover_color = ?';
            $params[] = $coverColor;
        }

        if (empty($setClauses)) {
            jsonError('No valid fields provided for partial update.', 400);
        }

        $params[] = $bookId;
        $sql = 'UPDATE books SET ' . implode(', ', $setClauses) . ' WHERE id = ?';
        $updateStmt = $pdo->prepare($sql);
        $updateStmt->execute($params);

        $fetchStmt = $pdo->prepare('SELECT * FROM books WHERE id = ? LIMIT 1');
        $fetchStmt->execute([$bookId]);
        $updated = $fetchStmt->fetch();

        jsonResponse([
            'success' => true,
            'message' => 'Book partially updated successfully.',
            'data' => formatBookRow($updated),
        ], 200);
    }

    // 5. DELETE: Remove a book by ID
    $data = readValidatedJsonBody();
    $bookId = resolveBookId($data);
    if ($bookId <= 0) {
        jsonError('A valid positive book ID is required (?id= or JSON id).', 400);
    }

    $existStmt = $pdo->prepare('SELECT id, title FROM books WHERE id = ? LIMIT 1');
    $existStmt->execute([$bookId]);
    $existing = $existStmt->fetch();
    if (!$existing) {
        jsonError('Book not found.', 404);
    }

    $delStmt = $pdo->prepare('DELETE FROM books WHERE id = ?');
    $delStmt->execute([$bookId]);

    jsonResponse([
        'success' => true,
        'message' => 'Book deleted successfully.',
        'deleted_id' => $bookId,
    ], 200);
} catch (Throwable $e) {
    jsonError('Database error while processing books request.', 500);
}
