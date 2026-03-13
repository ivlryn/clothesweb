<?php
session_start(); // Ensure session is started
require_once 'config_mysqli.php';

// Get all products
$products_query = "SELECT * FROM products ORDER BY created_at DESC";
if (isset($_GET['category'])) {
    $products_query = "SELECT * FROM products WHERE category = ? ORDER BY created_at DESC";
    $products_stmt = $conn->prepare($products_query);
    $products_stmt->bind_param("s", $_GET['category']);
    $products_stmt->execute();
    $products_result = $products_stmt->get_result();
} else {
    $products_result = $conn->query($products_query);
}

// Get stock status for each product
$stock_status = [];
$products_result->data_seek(0); // Reset result pointer
while ($product = $products_result->fetch_assoc()) {
    $stock_query = "SELECT SUM(stock) as total_stock FROM product_sizes WHERE product_id = ?";
    $stock_stmt = $conn->prepare($stock_query);
    $stock_stmt->bind_param("i", $product['id']);
    $stock_stmt->execute();
    $stock_result = $stock_stmt->get_result();
    $stock_status[$product['id']] = $stock_result->fetch_assoc()['total_stock'] ?? 0;
    $stock_stmt->close();
}
$products_result->data_seek(0); // Reset result pointer for display

// Get cart count
$cart_query = "SELECT SUM(quantity) as total FROM cart WHERE session_id = ?";
$cart_stmt = $conn->prepare($cart_query);
$cart_stmt->bind_param("s", $_SESSION['cart_session']);
$cart_stmt->execute();
$cart_result = $cart_stmt->get_result();
$cart_count = $cart_result->fetch_assoc()['total'] ?? 0;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clothes Store - Fashion for Everyone</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
    .hero-section {
        background: url('image/banner.webp') center/cover no-repeat;
        color: white;
        padding: 250px 0;
        text-align: center;
        position: relative;
    }

    .product-card {
        transition: transform 0.3s ease;
        border: none;
        box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    }

    .product-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 15px rgba(0, 0, 0, 0.2);
    }

    .product-image {
        aspect-ratio: 3 / 4;
        /* Maintain consistent image shape */
        overflow: hidden;
        cursor: pointer;
        position: relative;
    }

    .product-image img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        /* Show full image without cropping */
        border-top-left-radius: 0.25rem;
        border-top-right-radius: 0.25rem;
        transition: transform 0.3s ease;
        background: #f8f9fa;
        /* Light background for letterboxed areas */
    }

    .product-image:hover img {
        transform: scale(1.05);
    }

    .product-image::after {
        content: 'Click to view details';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.7);
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        opacity: 0;
        transition: opacity 0.3s ease;
        font-size: 0.9rem;
        font-weight: bold;
    }

    .product-image:hover::after {
        opacity: 1;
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

    .navbar-brand {
        font-weight: bold;
        font-size: 1.5rem;
    }

    .category-filter {
        background: #f8f9fa;
        padding: 20px 0;
    }

    .price-tag {
        background: rgb(57, 62, 70);
        color: white;
        padding: 5px 10px;
        border-radius: 20px;
        font-weight: bold;
    }

    .product-category-badge {
        position: absolute;
        top: 10px;
        left: 10px;
        background: rgba(0, 0, 0, 0.8);
        color: white;
        padding: 5px 10px;
        border-radius: 15px;
        font-size: 0.8rem;
        z-index: 2;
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
    <nav class="navbar navbar-expand-lg navbar-light bg-white sticky-top">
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
                        <a class="nav-link active" href="index.php">Home</a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            Categories
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="?category=T-Shirts">T-Shirts</a></li>
                            <li><a class="dropdown-item" href="?category=Jeans">Jeans</a></li>
                            <li><a class="dropdown-item" href="?category=Dresses">Dresses</a></li>
                            <li><a class="dropdown-item" href="?category=Hoodies">Hoodies</a></li>
                            <li><a class="dropdown-item" href="?category=Shoes">Shoes</a></li>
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

    <!-- Hero Section -->
    <section class="hero-section text-center">
        <div class="container">
            <h1 class="display-4 mb-4">Fashion for Everyone</h1>
            <p class="lead mb-4">Discover the latest trends in clothing and accessories</p>
            <!-- <a href="#products" class="btn btn-light btn-lg">Shop Now</a> -->
        </div>
    </section>

    <!-- Products Section -->
    <section id="products" class="py-5">
        <div class="container">
            <div class="row">
                <div class="col-12 text-center mb-5">
                    <h2>Our Products</h2>
                    <p class="text-muted">Choose from our wide selection of quality clothing</p>
                </div>
            </div>

            <!-- Category Filter -->
            <?php
            $categories_query = "SELECT DISTINCT category FROM products";
            $categories_result = $conn->query($categories_query);
            ?>
            <div class="row mb-4">
                <div class="col-12 text-center">
                    <a href="index.php" class="btn btn-outline-secondary me-2 mb-2">All</a>
                    <?php while($category = $categories_result->fetch_assoc()): ?>
                    <a href="?category=<?php echo urlencode($category['category']); ?>"
                        class="btn btn-outline-secondary me-2 mb-2"><?php echo $category['category']; ?></a>
                    <?php endwhile; ?>
                </div>
            </div>

            <!-- Products Grid -->
            <div class="row">
                <?php while($product = $products_result->fetch_assoc()): ?>
                <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
                    <div class="card product-card h-100">
                        <div class="product-image"
                            onclick="location.href='product.php?id=<?php echo $product['id']; ?>'">
                            <!-- <div class="product-category-badge"><?php echo $product['category']; ?></div> -->
                            <img src="image/<?php echo htmlspecialchars($product['image']); ?>" class="img-fluid"
                                alt="<?php echo htmlspecialchars($product['name']); ?>">
                        </div>
                        <div class="card-body d-flex flex-column">
                            <h5 class="card-title"><?php echo htmlspecialchars($product['name']); ?></h5>
                            <p class="card-text text-muted small flex-grow-1">
                                <?php echo htmlspecialchars(substr($product['description'], 0, 80) . '...'); ?>
                            </p>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="price-tag">$<?php echo number_format($product['price'], 2); ?></span>
                                <span
                                    class="stock-status <?php echo $stock_status[$product['id']] > 5 ? 'in-stock' : ($stock_status[$product['id']] > 0 ? 'low-stock' : 'out-of-stock'); ?>">
                                    <?php echo $stock_status[$product['id']] > 5 ? 'In Stock' : ($stock_status[$product['id']] > 0 ? 'Low Stock' : 'Out of Stock'); ?>
                                </span>
                            </div>
                            <a href="product.php?id=<?php echo $product['id']; ?>"
                                class="btn btn-outline-dark btn-sm mt-2">
                                <i class="fas fa-eye"></i> View Details
                            </a>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        </div>
    </section>

    <!-- Footer -->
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

    <!-- Show success message if item added to cart -->
    <?php if(isset($_GET['added'])): ?>
    <div class="position-fixed top-0 end-0 p-3" style="z-index: 11">
        <div class="toast show" role="alert" data-bs-autohide="true" data-bs-delay="3000">
            <div class="toast-header">
                <strong class="me-auto">Success</strong>
                <button type="button" class="btn-close" data-bs-dismiss="toast"></button>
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
if (isset($products_stmt)) $products_stmt->close();
$cart_stmt->close();
$conn->close();
?>