<?php
session_start(); // Keep session_start() here
require_once 'config_mysqli.php';

// Get product ID from URL
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$product_id = (int)$_GET['id'];

$product_query = "SELECT * FROM products WHERE id = ?";
$product_stmt = $conn->prepare($product_query);
if (!$product_stmt) {
    error_log("Prepare failed for product query: " . $conn->error);
    die("Database error. Please try again later.");
}
$product_stmt->bind_param("i", $product_id);
$product_stmt->execute();
$product_result = $product_stmt->get_result();

if ($product_result->num_rows === 0) {
    header('Location: index.php');
    exit;
}

$product = $product_result->fetch_assoc();

// Fetch available sizes and stock from product_sizes
$sizes_query = "SELECT size, stock FROM product_sizes WHERE product_id = ?";
$sizes_stmt = $conn->prepare($sizes_query);
if (!$sizes_stmt) {
    error_log("Prepare failed for sizes query: " . $conn->error);
    $available_sizes = [];
    $stock_levels = [];
    $max_stock = 0;
    $total_stock = 0;
} else {
    $sizes_stmt->bind_param("i", $product_id);
    $sizes_stmt->execute();
    $sizes_result = $sizes_stmt->get_result();
    $available_sizes = [];
    $stock_levels = [];
    $total_stock = 0;
    while ($row = $sizes_result->fetch_assoc()) {
        $available_sizes[] = $row['size'];
        $stock_levels[$row['size']] = $row['stock'];
        $total_stock += $row['stock'];
    }
    $sizes_stmt->close();
    $max_stock = !empty($stock_levels) ? max($stock_levels) : 0;
}

// Check if product is completely out of stock
$is_out_of_stock = $total_stock <= 0;

// Get related products
$related_query = "SELECT * FROM products WHERE category = ? AND id != ? LIMIT 4";
$related_stmt = $conn->prepare($related_query);
if (!$related_stmt) {
    error_log("Prepare failed for related products: " . $conn->error);
    $related_result = null;
} else {
    $related_stmt->bind_param("si", $product['category'], $product_id);
    $related_stmt->execute();
    $related_result = $related_stmt->get_result();
}

// Get cart count
$cart_query = "SELECT SUM(quantity) as total FROM cart WHERE session_id = ?";
$cart_stmt = $conn->prepare($cart_query);
if (!isset($_SESSION['cart_session'])) {
    $_SESSION['cart_session'] = session_id();
}
if (!$cart_stmt) {
    error_log("Prepare failed for cart: " . $conn->error);
    $cart_count = 0;
} else {
    $cart_stmt->bind_param("s", $_SESSION['cart_session']);
    $cart_stmt->execute();
    $cart_result = $cart_stmt->get_result();
    $cart_count = $cart_result->fetch_assoc()['total'] ?? 0;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($product['name']); ?> - ClothesStore</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
    .product-image-main {
        width: 100%;
        max-height: 800px;
        padding: 0;
        margin-bottom: 1rem;
        background-color: #fff;
        border: 1px solid #e0e0e0;
        border-radius: 12px;
        overflow: hidden;
        display: flex;
        justify-content: center;
        align-items: center;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
    }

    .product-image-main img {
        width: auto;
        max-width: 100%;
        max-height: 100%;
        object-fit: contain;
        border-radius: 0;
    }

    .product-info {
        padding: 20px 0;
    }

    .price-display {
        font-size: 2rem;
        font-weight: bold;
        color: rgb(57, 62, 70);
        margin: 20px 0;
    }

    .size-option {
        width: 50px;
        height: 50px;
        border: 2px solid #dee2e6;
        background: white;
        margin: 5px;
        border-radius: 8px;
        font-weight: bold;
        transition: all 0.3s ease;
    }

    .size-option:hover:not(:disabled) {
        border-color: #007bff;
        transform: translateY(-2px);
    }

    .size-option.selected {
        background: #007bff;
        color: white;
        border-color: #007bff;
    }

    .size-option:disabled {
        background: #f8f9fa;
        color: #6c757d;
        border-color: #dee2e6;
        cursor: not-allowed;
        opacity: 0.6;
    }

    .quantity-selector {
        max-width: 150px;
    }

    .add-to-cart-btn {
        padding: 15px 30px;
        font-size: 1.1rem;
        font-weight: bold;
        border-radius: 8px;
    }

    .product-details-tabs {
        margin-top: 50px;
    }

    .related-products {
        margin-top: 50px;
    }

    .related-product-card {
        transition: transform 0.3s ease;
        border: none;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
    }

    .related-product-card:hover {
        transform: translateY(-5px);
    }

    .breadcrumb {
        background: none;
        padding: 20px 0 10px 0;
    }

    .cart-badge {
        background: #dc3545;
        color: white;
        border-radius: 50%;
        padding: 2px 8px;
        font-size: 0.8rem;
        position: absolute;
        top: -8px;
        right: -8px;
    }

    .stock-status {
        padding: 5px 15px;
        border-radius: 20px;
        font-weight: bold;
        font-size: 0.9rem;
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

    .accordion-button:focus,
    .accordion-button:active,
    .accordion-button:not(.collapsed) {
        background-color: transparent;
        box-shadow: none;
        color: inherit;
    }

    /* Optional: Remove the default border and add custom styling if needed */
    .accordion-button {
        border: none;
        outline: none;
        background-color: transparent;
    }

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
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-tshirt"></i> FWEE
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="index.php">Home</a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            Categories
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="index.php?category=T-Shirts">T-Shirts</a></li>
                            <li><a class="dropdown-item" href="index.php?category=Jeans">Jeans</a></li>
                            <li><a class="dropdown-item" href="index.php?category=Dresses">Dresses</a></li>
                            <li><a class="dropdown-item" href="index.php?category=Hoodies">Hoodies</a></li>
                            <li><a class="dropdown-item" href="index.php?category=Shoes">Shoes</a></li>
                        </ul>
                    </li>
                </ul>
                <div class="navbar-nav">
                    <a class="nav-link position-relative" href="cart.php">
                        <i class="fas fa-shopping-cart"></i> Cart
                        <?php if($cart_count > 0): ?>
                        <span class="cart-badge"><?php echo $cart_count; ?></span>
                        <?php endif; ?>
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <div class="container">
        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a
                        href="index.php?category=<?php echo urlencode($product['category']); ?>"><?php echo $product['category']; ?></a>
                </li>
                <li class="breadcrumb-item active"><?php echo htmlspecialchars($product['name']); ?></li>
            </ol>
        </nav>
        <div class="row">
            <div class="col-md-6">
                <div class="product-image-main position-relative">
                    <?php if ($is_out_of_stock): ?>
                    <div class="position-absolute top-0 start-0 bg-danger text-white px-3 py-1 m-2"
                        style="z-index: 1; border-radius: 5px;">
                        <i class="fas fa-times-circle"></i> Out of Stock
                    </div>
                    <?php endif; ?>
                    <img src="image/<?php echo htmlspecialchars($product['image']); ?>"
                        alt="<?php echo htmlspecialchars($product['name']); ?>">
                </div>
            </div>
            <div class="col-md-6">
                <div class="product-info">
                    <h1 class="mb-3"><?php echo htmlspecialchars($product['name']); ?></h1>

                    <div class="mb-3">
                        <span class="stock-status <?php 
                            if ($is_out_of_stock) {
                                echo 'out-of-stock';
                            } elseif ($max_stock > 5) {
                                echo 'in-stock';
                            } else {
                                echo 'low-stock';
                            }
                        ?>">
                            <i class="fas <?php echo $is_out_of_stock ? 'fa-times-circle' : 'fa-check-circle'; ?>"></i>
                            <?php 
                                if ($is_out_of_stock) {
                                    echo 'Out of Stock';
                                } elseif ($max_stock > 5) {
                                    echo 'In Stock';
                                } else {
                                    echo 'Low Stock';
                                }
                            ?>
                        </span>
                    </div>

                    <div class="price-display">
                        $<?php echo number_format($product['price'], 2); ?>
                    </div>

                    <p class="lead mb-4"><?php echo htmlspecialchars($product['description']); ?></p>

                    <?php if (!$is_out_of_stock): ?>
                    <!-- Size Selection -->
                    <div class="size-selector">
                        <h5>Size:</h5>
                        <div class="d-flex flex-wrap">
                            <?php foreach($available_sizes as $size): ?>
                            <button type="button" class="btn size-option" data-size="<?php echo $size; ?>"
                                data-stock="<?php echo $stock_levels[$size]; ?>"
                                <?php echo $stock_levels[$size] <= 0 ? 'disabled' : ''; ?>>
                                <?php echo $size; ?>
                                <?php if ($stock_levels[$size] <= 0): ?>
                                <small class="d-block" style="font-size: 0.7rem;">Out</small>
                                <?php endif; ?>
                            </button>
                            <?php endforeach; ?>
                        </div>
                        <small
                            class="text-muted"><?php echo empty($available_sizes) ? 'No sizes available' : 'Select a size'; ?></small>
                    </div>
                    <div class="mb-4">
                        <h5>Quantity:</h5>
                        <div class="input-group quantity-selector">
                            <button class="btn btn-outline-secondary" type="button" id="decreaseQty">-</button>
                            <input type="number" class="form-control text-center" id="quantity" value="1" min="1"
                                max="1">
                            <button class="btn btn-outline-secondary" type="button" id="increaseQty">+</button>
                        </div>
                    </div>

                    <!-- Add to Cart -->
                    <form method="POST" action="add_to_cart.php" id="addToCartForm">
                        <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                        <input type="hidden" name="size" id="selectedSize">
                        <input type="hidden" name="quantity" id="cartQuantity" value="1">
                        <button type="submit" class="btn btn-dark add-to-cart-btn w-100 mb-3" id="addToCartBtn"
                            disabled>
                            <i class="fas fa-cart-plus"></i> Add to Cart
                        </button>
                    </form>
                    <?php else: ?>
                    <!-- Out of Stock Message -->
                    <div class="alert alert-danger mb-4">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>Sorry!</strong> This item is currently out of stock in all sizes.
                    </div>
                    <button class="btn btn-secondary add-to-cart-btn w-100 mb-3" disabled>
                        <i class="fas fa-times-circle"></i> Out of Stock
                    </button>
                    <?php endif; ?>

                    <div class="accordion mt-4" id="deliveryAccordion">
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="deliveryHeading">
                                <button
                                    class="accordion-button collapsed d-flex justify-content-between align-items-center"
                                    type="button" data-bs-toggle="collapse" data-bs-target="#deliveryCollapse"
                                    aria-expanded="false" aria-controls="deliveryCollapse">
                                    <strong>Delivery</strong>
                                </button>
                            </h2>
                            <div id="deliveryCollapse" class="accordion-collapse collapse"
                                aria-labelledby="deliveryHeading" data-bs-parent="#deliveryAccordion">
                                <div class="accordion-body small">
                                    <p><strong>What is the delivery option?</strong><br>
                                        1. In Phnom Penh, we provide home delivery<br>
                                        2. To provinces, you can pick up your order at the courier office.
                                    </p>

                                    <p><strong>How long does it take to receive my order?</strong><br>
                                        1. For Phnom Penh, We will deliver within 48 hours.<br>
                                        2. For Provinces, We will deliver within 72 hours.
                                    </p>

                                    <p><strong>How much will shipping cost?</strong><br>
                                        1. <span style="color:red;">1.25$</span> delivery to 25 provinces and cities
                                    </p>

                                    <p><strong>What shipping companies do we use?</strong><br>
                                        1. In Phnom Penh city, for short distances we use our own delivery man that is
                                        fast and convenient.<br>
                                        2. To provinces, we cooperate with Virak Buntham and J&T. We can also deliver
                                        your order by another courier on your request.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <div class="product-details-tabs">
            <ul class="nav nav-tabs" id="productTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="description-tab" data-bs-toggle="tab"
                        data-bs-target="#description" type="button">
                        Description
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="specifications-tab" data-bs-toggle="tab"
                        data-bs-target="#specifications" type="button">
                        Specifications
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="care-tab" data-bs-toggle="tab" data-bs-target="#care" type="button">
                        Care Instructions
                    </button>
                </li>
            </ul>
            <div class="tab-content p-4 border border-top-0">
                <div class="tab-pane fade show active" id="description">
                    <h5>Product Description</h5>
                    <p><?php echo htmlspecialchars($product['description']); ?></p>
                    <p>This high-quality <?php echo strtolower($product['category']); ?> is perfect for any occasion.
                        Made with premium materials and designed for comfort and style.</p>
                </div>
                <div class="tab-pane fade" id="specifications">
                    <h5>Specifications</h5>
                    <table class="table">
                        <tr>
                            <td><strong>Category:</strong></td>
                            <td><?php echo $product['category']; ?></td>
                        </tr>
                        <tr>
                            <td><strong>Material:</strong></td>
                            <td>Premium Cotton Blend</td>
                        </tr>
                        <tr>
                            <td><strong>Available Sizes:</strong></td>
                            <td><?php echo implode(', ', $available_sizes); ?></td>
                        </tr>
                        <tr>
                            <td><strong>Color:</strong></td>
                            <td>As shown in image</td>
                        </tr>
                    </table>
                </div>
                <div class="tab-pane fade" id="care">
                    <h5>Care Instructions</h5>
                    <ul>
                        <li>Machine wash cold with like colors</li>
                        <li>Use gentle cycle</li>
                        <li>Tumble dry low heat</li>
                        <li>Iron on low temperature if needed</li>
                        <li>Do not bleach</li>
                    </ul>
                </div>
            </div>
        </div>

        <?php if($related_result && $related_result->num_rows > 0): ?>
        <div class="related-products">
            <h3 class="mb-4">You might also like</h3>
            <div class="row">
                <?php while($related = $related_result->fetch_assoc()): ?>
                <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
                    <div class="card related-product-card h-100">
                        <div style="height: 400px; overflow: hidden;">
                            <img src="image/<?php echo htmlspecialchars($related['image']); ?>"
                                class="card-img-top h-100 w-100" style="object-fit: cover;"
                                alt="<?php echo htmlspecialchars($related['name']); ?>">
                        </div>
                        <div class="card-body">
                            <h6 class="card-title"><?php echo htmlspecialchars($related['name']); ?></h6>
                            <p class="card-text text-muted fw-bold">
                                $<?php echo number_format($related['price'], 2); ?></p>
                            <a href="product.php?id=<?php echo $related['id']; ?>" class="btn btn-outline-dark btn-sm">
                                View Details
                            </a>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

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
    <script>
    // Only initialize JavaScript if not out of stock
    <?php if (!$is_out_of_stock): ?>
    // Size selection with stock-based quantity limit
    document.querySelectorAll('.size-option:not(:disabled)').forEach(button => {
        button.addEventListener('click', function() {
            document.querySelectorAll('.size-option').forEach(btn => btn.classList.remove('selected'));
            this.classList.add('selected');
            document.getElementById('selectedSize').value = this.dataset.size;
            document.getElementById('addToCartBtn').disabled = false;
            // Update quantity input max based on selected size's stock
            const stock = parseInt(this.dataset.stock) || 1;
            const qtyInput = document.getElementById('quantity');
            qtyInput.max = stock;
            if (qtyInput.value > stock) qtyInput.value = stock;
            document.getElementById('cartQuantity').value = qtyInput.value;
        });
    });

    document.getElementById('decreaseQty').addEventListener('click', function() {
        const qty = document.getElementById('quantity');
        if (qty.value > 1) {
            qty.value = parseInt(qty.value) - 1;
            document.getElementById('cartQuantity').value = qty.value;
        }
    });

    document.getElementById('increaseQty').addEventListener('click', function() {
        const qty = document.getElementById('quantity');
        const selectedButton = document.querySelector('.size-option.selected');
        if (selectedButton) {
            const maxStock = parseInt(selectedButton.dataset.stock) || 1;
            if (qty.value < maxStock) {
                qty.value = parseInt(qty.value) + 1;
                document.getElementById('cartQuantity').value = qty.value;
            }
        }
    });

    document.getElementById('quantity').addEventListener('change', function() {
        const selectedButton = document.querySelector('.size-option.selected');
        if (selectedButton) {
            const maxStock = parseInt(selectedButton.dataset.stock) || 1;
            if (this.value < 1) this.value = 1;
            if (this.value > maxStock) this.value = maxStock;
            document.getElementById('cartQuantity').value = this.value;
        }
    });

    document.getElementById('addToCartForm').addEventListener('submit', function(e) {
        const selectedSize = document.getElementById('selectedSize').value;
        if (!selectedSize) {
            e.preventDefault();
            alert('Please select a size before adding to cart.');
        }
    });
    <?php endif; ?>
    </script>

    <?php if(isset($_GET['added'])): ?>
    <div class="position-fixed top-0 end-0 p-3" style="z-index: 11">
        <div class="toast show" role="alert" data-bs-autohide="true" data-bs-delay="3000">
            <div class="toast-header">
                <strong class="me-auto">Success</strong>
                <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
            <div class="toast-body">
                Item added to cart successfully!
            </div>
        </div>
    </div>
    <?php endif; ?>

</body>

</html>

<?php
$product_stmt->close();
// Already closed above: if ($sizes_stmt) $sizes_stmt->close();
if ($related_stmt) $related_stmt->close();
if ($cart_stmt) $cart_stmt->close();
$conn->close();

?>