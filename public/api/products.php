<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

function send($code, $arr) {
    http_response_code($code);
    echo json_encode($arr);
    exit;
}

function getOne($pdo, $id) {
    $stmt = $pdo->prepare("SELECT id, name, price, stock FROM products WHERE id = :id");
    $stmt->bindValue(':id', $id);
    $stmt->execute();
    $p = $stmt->fetch();
    if ($p == false) return null;
    $p['id'] = (int)$p['id'];
    $p['price'] = (float)$p['price'];
    $p['stock'] = (int)$p['stock'];
    return $p;
}

function check($data) {
    $err = [];
    if (!is_array($data)) {
        $err['body'] = 'must be a JSON object';
        return $err;
    }
    if (!isset($data['name']) || !is_string($data['name']) || strlen($data['name']) == 0)
        $err['name'] = 'required';
    elseif (strlen($data['name']) > 100)
        $err['name'] = 'must be 1-100 characters';

    if (!isset($data['price']) || !(is_int($data['price']) || is_float($data['price'])))
        $err['price'] = 'required, must be a number';
    elseif ($data['price'] < 0)
        $err['price'] = 'must be >= 0';

    if (isset($data['stock'])) {
        if (!is_int($data['stock'])) $err['stock'] = 'must be an integer';
        else if ($data['stock'] < 0) $err['stock'] = 'must be >= 0';
    }
    return $err;
}

try {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'];

    $id = null;
    if (isset($_GET['id'])) {
        $id = is_numeric($_GET['id']) ? (int)$_GET['id'] : 0;
    }

    if ($method == 'GET') {
        if ($id === null) {
            $stmt = $pdo->prepare("SELECT id, name, price, stock FROM products ORDER BY id");
            $stmt->execute();
            $all = [];
            while ($row = $stmt->fetch()) {
                $row['id'] = (int)$row['id'];
                $row['price'] = (float)$row['price'];
                $row['stock'] = (int)$row['stock'];
                $all[] = $row;
            }
            send(200, $all);
        }
        $p = getOne($pdo, $id);
        if ($p == null) send(404, ['error' => 'not found']);
        send(200, $p);
    }
    elseif ($method == 'POST') {
        $body = json_decode(file_get_contents('php://input'), true);
        $errors = check($body);
        if (count($errors) > 0) {
            send(422, ['error' => 'validation', 'fields' => $errors]);
        }
        $stock = 0;
        if (isset($body['stock'])) $stock = $body['stock'];

        $stmt = $pdo->prepare("INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)");
        $stmt->bindValue(':name', $body['name']);
        $stmt->bindValue(':price', $body['price']);
        $stmt->bindValue(':stock', $stock);
        $stmt->execute();

        $newId = (int)$pdo->lastInsertId();
        send(201, getOne($pdo, $newId));
    }
    elseif ($method == 'PUT') {
        if ($id === null) send(400, ['error' => 'id is required']);

        $old = getOne($pdo, $id);
        if ($old == null) {
            send(404, ['error' => 'not found']);
        }

        $body = json_decode(file_get_contents('php://input'), true);
        $errors = check($body);
        if (count($errors) > 0) send(422, ['error' => 'validation', 'fields' => $errors]);

        $stock = isset($body['stock']) ? $body['stock'] : 0;
        $stmt = $pdo->prepare("UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id");
        $stmt->bindValue(':name', $body['name']);
        $stmt->bindValue(':price', $body['price']);
        $stmt->bindValue(':stock', $stock);
        $stmt->bindValue(':id', $id);
        $stmt->execute();

        send(200, getOne($pdo, $id));
    }
    elseif ($method == 'DELETE') {
        if ($id === null) send(400, ['error' => 'id is required']);

        $stmt = $pdo->prepare("DELETE FROM products WHERE id = :id");
        $stmt->bindValue(':id', $id);
        $stmt->execute();

        if ($stmt->rowCount() == 0) send(404, ['error' => 'not found']);
        send(200, ['deleted' => true]);
    }
    else {
        send(405, ['error' => 'method not allowed']);
    }

} catch (PDOException $e) {
    send(500, ['error' => 'database error']);
}
