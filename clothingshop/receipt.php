<?php
session_start();
require_once 'config_mysqli.php';

// Check for POST submission
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit;
}

// Basic form data
$session_id = $_SESSION['cart_session'] ?? session_id();
$payment = $_POST['payment_method'] ?? 'N/A';
$delivery = $_POST['delivery_method'] ?? 'N/A';
$reference_code = 'ORD-' . date('Ymd') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
$delivery_cost = ($delivery === 'Self-Pickup') ? 0 : 2.00;

// Get cart items
$cart_stmt = $conn->prepare("
    SELECT c.*, p.name, p.image, p.price 
    FROM cart c 
    JOIN products p ON c.product_id = p.id 
    WHERE c.session_id = ?
");
$cart_stmt->bind_param("s", $session_id);
$cart_stmt->execute();
$cart_items_result = $cart_stmt->get_result();

$cart_items = [];
$subtotal = 0;

while ($row = $cart_items_result->fetch_assoc()) {
    $row['subtotal'] = $row['price'] * $row['quantity'];
    $subtotal += $row['subtotal'];
    $cart_items[] = $row;
}
$total = $subtotal + $delivery_cost;

// Insert order
$order_stmt = $conn->prepare("
    INSERT INTO orders (reference_code, session_id, payment_method, delivery_method, total)
    VALUES (?, ?, ?, ?, ?)
");
$order_stmt->bind_param("ssssd", $reference_code, $session_id, $payment, $delivery, $total);
$order_stmt->execute();
$order_id = $order_stmt->insert_id;

// Insert items
$item_stmt = $conn->prepare("
    INSERT INTO order_items (order_id, product_id, size, quantity, price)
    VALUES (?, ?, ?, ?, ?)
");
foreach ($cart_items as $item) {
    $item_stmt->bind_param(
        "iisid",
        $order_id,
        $item['product_id'],
        $item['size'],
        $item['quantity'],
        $item['price']
    );
    $item_stmt->execute();
}

// Optional: clear cart
$clear_stmt = $conn->prepare("DELETE FROM cart WHERE session_id = ?");
$clear_stmt->bind_param("s", $session_id);
$clear_stmt->execute();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <title>Order Receipt - ClothesStore</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
    body {
        background: #f4f6f8;
        font-family: -apple-system, BlinkMacSystemFont, sans-serif;
    }

    .receipt-card {
        background: #fff;
        border-radius: 12px;
        padding: 30px;
        box-shadow: 0 8px 16px rgba(0, 0, 0, 0.05);
        max-width: 900px;
        margin: auto;
    }

    .product-thumb {
        width: 60px;
        height: 60px;
        object-fit: contain;
        background: #f0f0f0;
        border-radius: 8px;
    }

    .line-item {
        border-bottom: 1px dashed #ddd;
        padding: 1rem 0;
    }

    .line-item:last-child {
        border-bottom: none;
    }

    .section-title {
        font-weight: 600;
        color: #2c3e50;
        margin-top: 2rem;
    }
    </style>
</head>

<body>
    <div class="container py-5">
        <div class="text-center mb-4">
            <h2><i class="fas fa-receipt"></i> Order Receipt</h2>
            <p class="text-muted">Reference #: <strong><?= htmlspecialchars($reference_code) ?></strong></p>
        </div>

        <div class="receipt-card">
            <h5 class="mb-4">🛍️ Items Ordered</h5>

            <?php foreach ($cart_items as $item): ?>
            <div class="line-item d-flex align-items-center justify-content-between">
                <div class="d-flex gap-3 align-items-center">
                    <img src="image/<?= $item['image'] ?>" class="product-thumb" alt="<?= $item['name'] ?>">
                    <div>
                        <strong><?= $item['name'] ?></strong><br>
                        <small class="text-muted">Size: <?= $item['size'] ?> | Qty: <?= $item['quantity'] ?></small>
                    </div>
                </div>
                <div class="text-end">
                    <small class="text-muted">$<?= number_format($item['price'], 2) ?> each</small><br>
                    <strong>$<?= number_format($item['subtotal'], 2) ?></strong>
                </div>
            </div>
            <?php endforeach; ?>

            <div class="mt-4">
                <div class="d-flex justify-content-between">
                    <span>Subtotal:</span>
                    <span>$<?= number_format($subtotal, 2) ?></span>
                </div>
                <div class="d-flex justify-content-between">
                    <span>Delivery (<?= htmlspecialchars($delivery) ?>):</span>
                    <span>$<?= number_format($delivery_cost, 2) ?></span>
                </div>
                <hr>
                <div class="d-flex justify-content-between fs-5 fw-semibold">
                    <span>Total:</span>
                    <span>$<?= number_format($total, 2) ?></span>
                </div>
            </div>

            <div class="section-title">💳 Payment Method</div>
            <p><?= htmlspecialchars($payment) ?></p>

            <div class="section-title">🚚 Delivery Method</div>
            <p><?= htmlspecialchars($delivery) ?></p>

            <div class="text-center mt-4">
                <a href="index.php" class="btn btn-dark px-4 py-2"><i class="fas fa-arrow-left me-1"></i> Continue
                    Shopping</a>
            </div>
        </div>
    </div>
</body>

</html>