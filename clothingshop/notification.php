<?php
$messages = [
    'added' => ['text' => 'Item added to cart successfully!', 'type' => 'success'],
    'insufficient_stock' => ['text' => 'Insufficient stock for selected size.', 'type' => 'warning'],
    'database' => ['text' => 'Database error occurred. Please try again.', 'type' => 'danger'],
    'invalid_data' => ['text' => 'Invalid data provided.', 'type' => 'danger'],
    'product_not_found' => ['text' => 'Product not found.', 'type' => 'danger'],
    'invalid_request' => ['text' => 'Invalid request.', 'type' => 'danger'],
    'invalid_cart' => ['text' => 'Invalid cart item.', 'type' => 'danger']
];

if (isset($_GET['error']) && array_key_exists($_GET['error'], $messages)) {
    $msg = $messages[$_GET['error']];
    echo '
    <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 rounded shadow-sm relative mb-4">
        <p>' . htmlspecialchars($msg['text']) . '</p>
        <button onclick="this.parentElement.remove()" class="absolute top-2 right-2 text-red-600 hover:text-red-900">&times;</button>
    </div>';
} elseif (isset($_GET['added'])) {
    echo '
    <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 rounded shadow-sm relative mb-4">
        <p>Item added to cart successfully!</p>
        <button onclick="this.parentElement.remove()" class="absolute top-2 right-2 text-green-600 hover:text-green-900">&times;</button>
    </div>';
}
?>