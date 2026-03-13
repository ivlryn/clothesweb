<?php
session_start(); // Start session first
require_once 'config_mysqli.php';

// Initialize cart session if not exists
if (!isset($_SESSION['cart_session'])) {
    $_SESSION['cart_session'] = session_id();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['product_id'])) {
    $product_id = (int)$_POST['product_id'];
    $quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;
    $size = isset($_POST['size']) ? $_POST['size'] : null; // Get size from form
    
    // Validate inputs
    if ($product_id <= 0 || $quantity <= 0) {
        header("Location: index.php?error=invalid_data");
        exit();
    }
    
    // Check if product exists
    $product_query = "SELECT * FROM products WHERE id = ?";
    $product_stmt = $conn->prepare($product_query);
    if (!$product_stmt) {
        error_log("Prepare failed for product query: " . $conn->error);
        header("Location: index.php?error=database");
        exit();
    }
    
    $product_stmt->bind_param("i", $product_id);
    $product_stmt->execute();
    $product_result = $product_stmt->get_result();
    $product = $product_result->fetch_assoc();
    
    if (!$product) {
        header("Location: index.php?error=product_not_found");
        exit();
    }
    
    // If size is provided, check stock availability
    if ($size) {
        $stock_query = "SELECT stock FROM product_sizes WHERE product_id = ? AND size = ?";
        $stock_stmt = $conn->prepare($stock_query);
        if (!$stock_stmt) {
            error_log("Prepare failed for stock query: " . $conn->error);
            header("Location: product.php?id=" . $product_id . "&error=database");
            exit();
        }
        
        $stock_stmt->bind_param("is", $product_id, $size);
        $stock_stmt->execute();
        $stock_result = $stock_stmt->get_result();
        $stock_data = $stock_result->fetch_assoc();
        
        if (!$stock_data || $stock_data['stock'] < $quantity) {
            header("Location: product.php?id=" . $product_id . "&error=insufficient_stock");
            exit();
        }
        $stock_stmt->close();
    }
    
    // Check if item already exists in cart (with same size)
    $cart_query = "SELECT * FROM cart WHERE product_id = ? AND session_id = ? AND size = ?";
    $cart_stmt = $conn->prepare($cart_query);
    if (!$cart_stmt) {
        error_log("Prepare failed for cart query: " . $conn->error);
        header("Location: product.php?id=" . $product_id . "&error=database");
        exit();
    }
    
    $cart_stmt->bind_param("iss", $product_id, $_SESSION['cart_session'], $size);
    $cart_stmt->execute();
    $cart_result = $cart_stmt->get_result();
    $existing_item = $cart_result->fetch_assoc();
    
    if ($existing_item) {
        // Update quantity
        $new_quantity = $existing_item['quantity'] + $quantity;
        
        // Check stock again for updated quantity
        if ($size) {
            $stock_stmt = $conn->prepare("SELECT stock FROM product_sizes WHERE product_id = ? AND size = ?");
            $stock_stmt->bind_param("is", $product_id, $size);
            $stock_stmt->execute();
            $stock_result = $stock_stmt->get_result();
            $stock_data = $stock_result->fetch_assoc();
            
            if (!$stock_data || $stock_data['stock'] < $new_quantity) {
                header("Location: product.php?id=" . $product_id . "&error=insufficient_stock");
                exit();
            }
            $stock_stmt->close();
        }
        
        $update_query = "UPDATE cart SET quantity = ? WHERE id = ?";
        $update_stmt = $conn->prepare($update_query);
        if (!$update_stmt) {
            error_log("Prepare failed for update query: " . $conn->error);
            header("Location: product.php?id=" . $product_id . "&error=database");
            exit();
        }
        
        $update_stmt->bind_param("ii", $new_quantity, $existing_item['id']);
        if (!$update_stmt->execute()) {
            error_log("Execute failed for update query: " . $update_stmt->error);
            header("Location: product.php?id=" . $product_id . "&error=database");
            exit();
        }
        $update_stmt->close();
    } else {
        // Insert new item
        $insert_query = "INSERT INTO cart (product_id, quantity, session_id, size) VALUES (?, ?, ?, ?)";
        $insert_stmt = $conn->prepare($insert_query);
        if (!$insert_stmt) {
            error_log("Prepare failed for insert query: " . $conn->error);
            header("Location: product.php?id=" . $product_id . "&error=database");
            exit();
        }
        
        $insert_stmt->bind_param("iiss", $product_id, $quantity, $_SESSION['cart_session'], $size);
        if (!$insert_stmt->execute()) {
            error_log("Execute failed for insert query: " . $insert_stmt->error);
            header("Location: product.php?id=" . $product_id . "&error=database");
            exit();
        }
        $insert_stmt->close();
    }
    
    $cart_stmt->close();
    $product_stmt->close();
    
    // Redirect back with success message
    $redirect_url = isset($_POST['redirect']) ? $_POST['redirect'] : "product.php?id=" . $product_id;
    header("Location: $redirect_url&added=1");
    exit();
}

// If something went wrong, redirect to home
header("Location: index.php?error=invalid_request");
exit();
?>