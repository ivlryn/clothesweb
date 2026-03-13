<?php
session_start(); // Ensure session is started
require_once 'config_mysqli.php';

// Get cart items with product details
$cart_query = "
    SELECT c.id, c.product_id, c.quantity, c.size, p.name, p.price, p.image, p.category 
    FROM cart c 
    JOIN products p ON c.product_id = p.id 
    WHERE c.session_id = ?
";
$cart_stmt = $conn->prepare($cart_query);
if (!$cart_stmt) {
    error_log("Prepare failed for cart query: " . $conn->error);
    die("Database error: Unable to fetch cart items. Please try again later.");
}
$cart_stmt->bind_param("s", $_SESSION['cart_session']);
if (!$cart_stmt->execute()) {
    error_log("Execute failed for cart query: " . $cart_stmt->error);
    die("Database error: Unable to fetch cart items. Please try again later.");
}
$cart_result = $cart_stmt->get_result();

$cart_items = [];
$total = 0;
while ($item = $cart_result->fetch_assoc()) {
    // Get stock for the selected size (handle NULL size gracefully)
    if ($item['size']) {
        $stock_query = "SELECT stock FROM product_sizes WHERE product_id = ? AND size = ?";
        $stock_stmt = $conn->prepare($stock_query);
        if (!$stock_stmt) {
            error_log("Prepare failed for stock query: " . $conn->error);
            $item['stock'] = 0; // Default to 0 if query fails
        } else {
            $stock_stmt->bind_param("is", $item['product_id'], $item['size']);
            $stock_stmt->execute();
            $stock_result = $stock_stmt->get_result();
            $item['stock'] = $stock_result->fetch_assoc()['stock'] ?? 0;
            $stock_stmt->close();
        }
    } else {
        $item['stock'] = 0; // No stock for items with NULL size
    }
    
    $cart_items[] = $item;
    $total += $item['price'] * $item['quantity'];
}

// Handle quantity updates
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] == 'update_quantity') {
        $cart_id = (int)$_POST['cart_id'];
        $new_quantity = (int)$_POST['quantity'];
        
        // Find the cart item to get product_id and size
        $cart_item_query = "SELECT product_id, size FROM cart WHERE id = ? AND session_id = ?";
        $cart_item_stmt = $conn->prepare($cart_item_query);
        if (!$cart_item_stmt) {
            error_log("Prepare failed for cart item query: " . $conn->error);
            header("Location: cart.php?error=database");
            exit();
        }
        $cart_item_stmt->bind_param("is", $cart_id, $_SESSION['cart_session']);
        $cart_item_stmt->execute();
        $cart_item_result = $cart_item_stmt->get_result();
        $cart_item = $cart_item_result->fetch_assoc();
        
        if (!$cart_item) {
            header("Location: cart.php?error=invalid_cart");
            exit();
        }
        
        // Validate quantity against stock (skip if size is NULL)
        $stock = 0;
        if ($cart_item['size']) {
            $stock_query = "SELECT stock FROM product_sizes WHERE product_id = ? AND size = ?";
            $stock_stmt = $conn->prepare($stock_query);
            if (!$stock_stmt) {
                error_log("Prepare failed for stock query: " . $conn->error);
                header("Location: cart.php?error=database");
                exit();
            }
            $stock_stmt->bind_param("is", $cart_item['product_id'], $cart_item['size']);
            $stock_stmt->execute();
            $stock_result = $stock_stmt->get_result();
            $stock = $stock_result->fetch_assoc()['stock'] ?? 0;
            $stock_stmt->close();
        }
        
        if ($new_quantity > 0 && ($cart_item['size'] === null || $new_quantity <= $stock)) {
            $update_query = "UPDATE cart SET quantity = ? WHERE id = ? AND session_id = ?";
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bind_param("iis", $new_quantity, $cart_id, $_SESSION['cart_session']);
            $update_stmt->execute();
            $update_stmt->close();
        } elseif ($new_quantity <= 0) {
            $delete_query = "DELETE FROM cart WHERE id = ? AND session_id = ?";
            $delete_stmt = $conn->prepare($delete_query);
            $delete_stmt->bind_param("is", $cart_id, $_SESSION['cart_session']);
            $delete_stmt->execute();
            $delete_stmt->close();
        } else {
            // Quantity exceeds stock
            header("Location: cart.php?error=stock");
            exit();
        }
        
        $cart_item_stmt->close();
        header("Location: cart.php");
        exit();
    }
    
    if ($_POST['action'] == 'remove_item') {
        $cart_id = (int)$_POST['cart_id'];
        $delete_query = "DELETE FROM cart WHERE id = ? AND session_id = ?";
        $delete_stmt = $conn->prepare($delete_query);
        $delete_stmt->bind_param("is", $cart_id, $_SESSION['cart_session']);
        $delete_stmt->execute();
        $delete_stmt->close();
        
        header("Location: cart.php");
        exit();
    }
    
    if ($_POST['action'] == 'clear_cart') {
        $clear_query = "DELETE FROM cart WHERE session_id = ?";
        $clear_stmt = $conn->prepare($clear_query);
        $clear_stmt->bind_param("s", $_SESSION['cart_session']);
        $clear_stmt->execute();
        $clear_stmt->close();
        
        header("Location: cart.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopping Cart - ClothesStore</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
    .cart-item {
        border-bottom: 1px solid #dee2e6;
        padding: 20px 0;
    }

    .cart-item:last-child {
        border-bottom: none;
    }

    .product-image {
        width: 100px;
        height: 100px;
        overflow: hidden;
        border-radius: 8px;
    }

    .product-image img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        background: #f8f9fa;
    }

    .quantity-input {
        width: 80px;
    }

    .cart-summary {
        background: #f8f9fa;
        border-radius: 10px;
        padding: 20px;
    }

    .empty-cart {
        text-align: center;
        padding: 50px 0;
    }

    .empty-cart i {
        font-size: 4rem;
        color: #6c757d;
        margin-bottom: 20px;
    }

    .stock-status {
        font-size: 0.8rem;
        padding: 3px 8px;
        border-radius: 15px;
    }

    .in-stock {
        background: #d4edda;
        color: #155724;
    }

    .low-stock {
        background: #fff3cd;
        color: #856404;
    }

    .out-of-stock {
        background: #f8d7da;
        color: #721c24;
    }

    /* Updated Modal Styles */
    .modal-content {
        border-radius: 12px;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.2);
        background: #ffffff;
        overflow: hidden;
    }

    .modal-header {
        background: linear-gradient(135deg, #2c3e50, #34495e);
        color: white;
        padding: 20px 25px;
        border-bottom: none;
        border-top-left-radius: 12px;
        border-top-right-radius: 12px;
    }

    .modal-title {
        font-weight: 700;
        font-size: 1.5rem;
        display: flex;
        align-items: center;
    }

    .modal-body {
        padding: 30px;
        background: #f9fafb;
    }

    .modal-body h6 {
        font-weight: 600;
        color: #2c3e50;
        margin-bottom: 20px;
        font-size: 1.2rem;
        display: flex;
        align-items: center;
        border-bottom: 1px solid #e9ecef;
        padding-bottom: 10px;
    }

    .payment-option,
    .delivery-option {
        background: white;
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 15px;
        transition: all 0.3s ease;
        cursor: pointer;
        border: 1px solid #e9ecef;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
    }

    .payment-option:hover,
    .delivery-option:hover {
        border-color: #3498db;
        transform: translateY(-3px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }

    .form-check-input {
        margin-right: 12px;
        transform: scale(1.3);
        cursor: pointer;
    }

    .form-check-input:checked {
        background-color: #3498db;
        border-color: #3498db;
    }

    .form-check-label {
        font-size: 1rem;
        color: #2c3e50;
        font-weight: 500;
        display: flex;
        align-items: center;
        width: 100%;
    }

    .delivery-option img {
        max-height: 50px;
        object-fit: contain;
        transition: transform 0.3s ease;
        margin: 0 auto;
    }

    .delivery-option .form-check-label {
        flex-direction: column;
        text-align: center;
        gap: 8px;
    }

    .delivery-option .form-check-label span {
        font-size: 0.9rem;
        color: #495057;
    }

    .delivery-option input:checked+.form-check-label img,
    .delivery-option input:checked+.form-check-label i {
        transform: scale(1.15);
    }

    .modal-footer {
        padding: 20px 25px;
        border-top: 1px solid #e9ecef;
        background: #fff;
    }

    .modal-footer .btn-primary {
        background: #3498db;
        border: none;
        padding: 12px 24px;
        font-weight: 600;
        border-radius: 8px;
        transition: background 0.3s ease, transform 0.2s ease;
    }

    .modal-footer .btn-primary:hover {
        background: #2980b9;
        transform: translateY(-2px);
    }

    .modal-footer .btn-secondary {
        background: #6c757d;
        border: none;
        padding: 12px 24px;
        font-weight: 600;
        border-radius: 8px;
        transition: background 0.3s ease, transform 0.2s ease;
    }

    .modal-footer .btn-secondary:hover {
        background: #5a6268;
        transform: translateY(-2px);
    }

    /* Elegant Beige Footer Styles */
    .elegant-footer {
        background: rgb(223, 208, 184) color: #5a5a5a;
        border-top: 1px solid #e0d5c7;
    }

    .brand-section {
        text-align: left;
    }

    .brand-logo {
        display: flex;
        align-items: center;
    }

    .logo-icon {
        width: 45px;
        height: 45px;
        background: #fff;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        margin-right: 10px;
    }

    .logo-icon i {
        font-size: 20px;
        color: #8b7355;
    }

    .brand-tagline {
        font-size: 16px;
        font-weight: 600;
        color: #4a4a4a;
        margin-bottom: 8px;
        line-height: 1.4;
    }

    .recycling-icon {
        font-size: 18px;
    }

    .footer-title {
        font-size: 18px;
        font-weight: 600;
        color: #3a3a3a;
        margin-bottom: 20px;
        position: relative;
    }

    .footer-links {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .footer-links li {
        margin-bottom: 12px;
    }

    .footer-links a {
        color: #6a6a6a;
        text-decoration: none;
        font-size: 14px;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
    }

    .footer-links a:hover {
        color: #8b7355;
        transform: translateX(3px);
    }

    .social-link i {
        width: 20px;
        margin-right: 10px;
        font-size: 16px;
    }

    .contact-link i {
        width: 18px;
        margin-right: 10px;
        font-size: 14px;
        color: #8b7355;
    }

    .footer-bottom {
        border-top: 1px solid #e0d5c7;
        padding-top: 25px;
        margin-top: 30px;
    }

    .copyright {
        font-size: 13px;
        color: #7a7a7a;
        margin: 0 0 5px 0;
    }

    .powered-by {
        font-size: 12px;
        color: #9a9a9a;
        margin: 0;
    }

    .brand-link {
        color: #8b7355;
        text-decoration: none;
        font-weight: 500;
    }

    .brand-link:hover {
        color: #6d5a42;
    }

    .payment-section {
        text-align: right;
    }

    .payment-text {
        font-size: 13px;
        color: #7a7a7a;
        display: block;
        margin-bottom: 8px;
    }

    .payment-methods {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
    }

    .payment-badge {
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .payment-badge.aba {
        background: #1e3a8a;
        color: white;
    }

    .payment-badge.wing {
        background: #dc2626;
        color: white;
    }

    /* Responsive Design */
    @media (max-width: 768px) {
        .footer-title {
            font-size: 16px;
            margin-bottom: 15px;
        }

        .brand-tagline {
            font-size: 14px;
        }

        .payment-section {
            text-align: left;
            margin-top: 20px;
        }

        .payment-methods {
            justify-content: flex-start;
        }

        .footer-links a {
            font-size: 13px;
        }

        .copyright,
        .powered-by {
            text-align: center;
        }
    }

    /* Subtle Animations */
    .footer-links a,
    .brand-link,
    .payment-badge {
        transition: all 0.2s ease;
    }

    .payment-badge:hover {
        transform: translateY(-1px);
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
    }

    .logo-icon:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    }
    </style>
</head>

<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-tshirt"></i> ClothesStore
            </a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="index.php">
                    <i class="fas fa-arrow-left"></i> Continue Shopping
                </a>
            </div>
        </div>
    </nav>

    <div class="container my-5">
        <h2 class="mb-4">
            <i class="fas fa-shopping-cart"></i> Your Shopping Cart
        </h2>

        <?php if (isset($_GET['error'])): ?>
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <?php
            if ($_GET['error'] == 'stock') {
                echo 'Quantity exceeds available stock. Please adjust your selection.';
            } elseif ($_GET['error'] == 'database') {
                echo 'Database error occurred. Please try again later.';
            } elseif ($_GET['error'] == 'invalid_cart') {
                echo 'Invalid cart item. Please try again.';
            }
            ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>

        <?php if (empty($cart_items)): ?>
        <!-- Empty Cart -->
        <div class="empty-cart">
            <i class="fas fa-shopping-cart"></i>
            <h4>Your cart is empty</h4>
            <p class="text-muted">Add some items to your cart to see them here.</p>
            <a href="index.php" class="btn btn-primary">Start Shopping</a>
        </div>
        <?php else: ?>
        <div class="row">
            <div class="col-lg-8">
                <!-- Cart Items -->
                <?php foreach($cart_items as $item): ?>
                <div class="cart-item">
                    <div class="row align-items-center">
                        <div class="col-md-2">
                            <div class="product-image">
                                <img src="image/<?php echo htmlspecialchars($item['image']); ?>" class="img-fluid"
                                    alt="<?php echo htmlspecialchars($item['name']); ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <h5><?php echo htmlspecialchars($item['name']); ?></h5>
                            <p class="text-muted mb-1"><?php echo htmlspecialchars($item['category']); ?></p>
                            <p class="text-muted mb-0">Size:
                                <?php echo htmlspecialchars($item['size'] ?? 'Not selected'); ?></p>
                            <span
                                class="stock-status <?php echo $item['stock'] > 5 ? 'in-stock' : ($item['stock'] > 0 ? 'low-stock' : 'out-of-stock'); ?>">
                                <?php echo $item['stock'] > 5 ? 'In Stock' : ($item['stock'] > 0 ? 'Low Stock' : 'Out of Stock'); ?>
                            </span>
                        </div>
                        <div class="col-md-2">
                            <strong>$<?php echo number_format($item['price'], 2); ?></strong>
                        </div>
                        <div class="col-md-2">
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="action" value="update_quantity">
                                <input type="hidden" name="cart_id" value="<?php echo $item['id']; ?>">
                                <div class="input-group">
                                    <input type="number" name="quantity" value="<?php echo $item['quantity']; ?>"
                                        min="0" max="<?php echo $item['stock'] ?: 999; ?>"
                                        class="form-control quantity-input" onchange="this.form.submit()">
                                </div>
                            </form>
                        </div>
                        <div class="col-md-2 text-end">
                            <strong>$<?php echo number_format($item['price'] * $item['quantity'], 2); ?></strong>
                            <form method="POST" class="d-inline ms-2">
                                <input type="hidden" name="action" value="remove_item">
                                <input type="hidden" name="cart_id" value="<?php echo $item['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger"
                                    onclick="return confirm('Remove this item from cart?')">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>

                <!-- Cart Actions -->
                <div class="mt-4">
                    <form method="POST" class="d-inline">
                        <input type="hidden" name="action" value="clear_cart">
                        <button type="submit" class="btn btn-outline-danger"
                            onclick="return confirm('Clear entire cart?')">
                            <i class="fas fa-trash"></i> Clear Cart
                        </button>
                    </form>
                </div>
            </div>

            <div class="col-lg-4">
                <!-- Cart Summary -->
                <div class="cart-summary">
                    <h4>Order Summary</h4>
                    <hr>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Subtotal:</span>
                        <span>$<?php echo number_format($total, 2); ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Delivery:</span>
                        <span>$2.00</span>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between mb-3">
                        <strong>Total:</strong>
                        <strong>$<?php echo number_format($total + 2, 2); ?></strong>
                    </div>
                    <button class="btn btn-success w-100 mb-2">
                        <i class="fas fa-credit-card"></i> Proceed to Checkout
                    </button>
                    <div class="text-center">
                        <small class="text-muted">Secure checkout with SSL encryption</small>
                    </div>
                </div>

                <!-- Promo Code -->
                <div class="card mt-4">
                    <div class="card-body">
                        <h6>Have a promo code?</h6>
                        <div class="input-group">
                            <input type="text" class="form-control" placeholder="Enter code">
                            <button class="btn btn-outline-secondary">Apply</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Checkout Modal -->
    <div class="modal fade" id="checkoutModal" tabindex="-1" aria-labelledby="checkoutModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form action="receipt.php" method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title" id="checkoutModalLabel">
                            <i class="fas fa-credit-card me-2"></i> Choose Payment & Delivery
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-4">
                            <h6><i class="fas fa-wallet me-2"></i> Payment Method</h6>
                            <div class="payment-option">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="payment_method" id="cod"
                                        value="Cash on Delivery" required>
                                    <label class="form-check-label" for="cod">
                                        <i class="fas fa-money-bill-wave me-2"></i> Cash on Delivery
                                    </label>
                                </div>
                            </div>
                            <div class="payment-option">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="payment_method" id="khmqr"
                                        value="KHMQR">
                                    <label class="form-check-label" for="khmqr">
                                        <i class="fas fa-qrcode me-2"></i> KHMQR
                                    </label>
                                </div>
                            </div>
                        </div>

                        <h6><i class="fas fa-shipping-fast me-2"></i> Delivery Options</h6>
                        <div class="row g-3">
                            <div class="col-6 col-md-4">
                                <div class="delivery-option">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="delivery_method" id="j&t"
                                            value="J&T Express" required>
                                        <label class="form-check-label" for="j&t">
                                            <img src="image/J&T.jpg" alt="J&T" class="img-fluid">
                                            <span>J&T Express</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-6 col-md-4">
                                <div class="delivery-option">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="delivery_method" id="VET"
                                            value="VET Express">
                                        <label class="form-check-label" for="VET">
                                            <img src="image/vetexpress.png" alt="VET" class="img-fluid">
                                            <span>VET Express</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-6 col-md-4">
                                <div class="delivery-option">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="delivery_method"
                                            id="self-pickup" value="Self-Pickup">
                                        <label class="form-check-label" for="self-pickup">
                                            <img src="image/pickup.png" alt="pickup" class="img-fluid">
                                            <span>Self-Pickup</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="fas fa-times me-2"></i> Cancel
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-check me-2"></i> Confirm & Proceed
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Trigger the modal with updated button -->
    <script>
    document.querySelector(".btn-success").addEventListener("click", function(e) {
        e.preventDefault();
        const modal = new bootstrap.Modal(document.getElementById('checkoutModal'));
        modal.show();
    });
    </script>

    <!-- Clean & Elegant Beige Footer -->
    <footer class="elegant-footer py-5">
        <div class="container">
            <div class="row">
                <!-- Brand Section -->
                <div class="col-lg-3 col-md-6 mb-4">
                    <div class="brand-section">
                        <div class="brand-logo mb-3">
                            <div class="logo-icon">
                                <i class="fas fa-tshirt"></i>
                            </div>
                        </div>
                        <h5 class="brand-tagline">Living Better, Go Fashion</h5>
                        <div class="recycling-icon">
                            <i class="fas fa-recycle text-success"></i>
                        </div>
                    </div>
                </div>

                <!-- Mores Section -->
                <div class="col-lg-3 col-md-6 mb-4">
                    <h6 class="footer-title">Mores</h6>
                    <ul class="footer-links">
                        <li><a href="index.php">All Products</a></li>
                        <li><a href="#faq">FAQ</a></li>
                        <li><a href="#about">About us</a></li>
                        <li><a href="#blog">Blogs</a></li>
                        <li><a href="#privacy">Privacy Policy</a></li>
                    </ul>
                </div>

                <!-- Follow Us Section -->
                <div class="col-lg-3 col-md-6 mb-4">
                    <h6 class="footer-title">Follow us</h6>
                    <ul class="footer-links social-links">
                        <li>
                            <a href="#" class="social-link">
                                <i class="fab fa-facebook"></i>
                                <span>Facebook</span>
                            </a>
                        </li>
                        <li>
                            <a href="#" class="social-link">
                                <i class="fab fa-instagram"></i>
                                <span>Instagram</span>
                            </a>
                        </li>
                        <li>
                            <a href="#" class="social-link">
                                <i class="fab fa-telegram"></i>
                                <span>Telegram</span>
                            </a>
                        </li>
                    </ul>
                </div>

                <!-- Contact Us Section -->
                <div class="col-lg-3 col-md-6 mb-4">
                    <h6 class="footer-title">Contact us</h6>
                    <ul class="footer-links contact-links">
                        <li>
                            <a href="tel:010556780" class="contact-link">
                                <i class="fas fa-phone"></i>
                                <span>010 556 780</span>
                            </a>
                        </li>
                        <li>
                            <a href="mailto:clothesstore@gmail.com" class="contact-link">
                                <i class="fas fa-envelope"></i>
                                <span>clothesstore@gmail.com</span>
                            </a>
                        </li>
                        <li>
                            <a href="#" class="contact-link">
                                <i class="fas fa-map-marker-alt"></i>
                                <span>Phnom Penh, Cambodia</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Footer Bottom -->
            <div class="footer-bottom">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <p class="copyright">Copyright © 2025 by CLOTHESSTORE All right reserved.</p>
                        <p class="powered-by">
                            Powered by <a href="#" class="brand-link">ClothesStore</a>
                        </p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <div class="payment-section">
                            <span class="payment-text">Accept Payment:</span>
                            <div class="payment-methods">
                                <span class="payment-badge aba">ABA</span>
                                <span class="payment-badge wing">KHQR</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>

<?php
$cart_stmt->close();
$conn->close();
?>