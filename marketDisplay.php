<?php
session_start();
require_once 'connection.php';
// -----------------------------
// DEBUG MODE (SHOW ALL ERRORS)
// -----------------------------
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Show MySQLi errors clearly
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* ---------- SESSION SECURITY ---------- */
$isLoggedIn = isset($_SESSION['user_id']);
$userId = $isLoggedIn ? (int)$_SESSION['user_id'] : null;

/* ---------- FETCH BUYER DELIVERY DETAILS ---------- */
$stmt = $conn->prepare("
  SELECT 
    u.full_name,
    u.phone,
    u.address,
    w.name AS ward,
    c.name AS county
  FROM users u

  LEFT JOIN locations w 
    ON u.location_id = w.location_id AND w.type = 'ward'

  LEFT JOIN locations c 
    ON w.parent_id = c.location_id AND c.type = 'county'

  WHERE u.user_id = ?
  LIMIT 1
");

$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();


// ===============================
// FORMAT DATA
// ===============================

// Format full name
$formattedName = isset($user['full_name']) 
  ? ucwords(strtolower($user['full_name'])) 
  : 'Not Provided';

// Decode phone
$decodedPhone = isset($user['phone']) 
  ? base64_decode($user['phone']) 
  : 'No Phone';

// Location names
$ward   = $user['ward']   ?? 'Not set';
$county = $user['county'] ?? 'Not set';

/* ---------- HANDLE FOLLOW / UNFOLLOW AJAX ---------- */
if (
  $_SERVER['REQUEST_METHOD'] === 'POST' &&
  isset($_POST['action']) &&
  $_POST['action'] === 'toggle_follow'
) {

  header('Content-Type: application/json; charset=utf-8');

  if (!$isLoggedIn) {
      echo json_encode([
          'success' => false,
          'error' => 'Login Required',
          'redirect' => 'login.php?redirect=' .
              urlencode($_SERVER['REQUEST_URI'])
      ]);
      exit();
  }

  // ALWAYS convert both IDs to integers
  $followerId = (int)$_SESSION['user_id'];
  $followedId = (int)($_POST['seller_id'] ?? 0);

  // Prevent invalid IDs and self-following
  if (
      $followerId <= 0 ||
      $followedId <= 0 ||
      $followerId === $followedId
  ) {
      echo json_encode([
          'success' => false,
          'error' => 'You cannot follow your own account!'
      ]);
      exit();
  }

  // Confirm that the target account exists and is a seller
  $sellerCheck = $conn->prepare("
      SELECT user_id
      FROM users
      WHERE user_id = ?
        AND account_type = 'seller'
      LIMIT 1
  ");

  $sellerCheck->bind_param("i", $followedId);
  $sellerCheck->execute();
  $sellerCheck->store_result();

  if ($sellerCheck->num_rows === 0) {
      $sellerCheck->close();

      echo json_encode([
          'success' => false,
          'error' => 'Seller account not found.'
      ]);
      exit();
  }

  $sellerCheck->close();

  // Check whether the relationship already exists
  $check = $conn->prepare("
      SELECT 1
      FROM user_followers
      WHERE follower_id = ?
        AND followed_id = ?
      LIMIT 1
  ");

  $check->bind_param("ii", $followerId, $followedId);
  $check->execute();
  $check->store_result();

  if ($check->num_rows > 0) {

      // UNFOLLOW
      $delete = $conn->prepare("
          DELETE FROM user_followers
          WHERE follower_id = ?
            AND followed_id = ?
      ");

      $delete->bind_param("ii", $followerId, $followedId);
      $delete->execute();
      $delete->close();

      $isFollowing = false;

  } else {

      // FOLLOW
      $insert = $conn->prepare("
          INSERT INTO user_followers
              (follower_id, followed_id)
          VALUES (?, ?)
      ");

      $insert->bind_param("ii", $followerId, $followedId);
      $insert->execute();
      $insert->close();

      $isFollowing = true;
  }

  $check->close();

  // Get updated followers count
  $countStmt = $conn->prepare("
      SELECT COUNT(*)
      FROM user_followers
      WHERE followed_id = ?
  ");

  $countStmt->bind_param("i", $followedId);
  $countStmt->execute();
  $countStmt->bind_result($followersCount);
  $countStmt->fetch();
  $countStmt->close();

  echo json_encode([
      'success' => true,
      'is_following' => $isFollowing,
      'followers' => (int)$followersCount
  ]);

  exit();
}

/* ---------- HANDLE CART AJAX ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
  $action = $_POST['action'];

  /* ================= PLACE ORDER ================= */
  if ($action === 'place_order') {
    if (!$isLoggedIn) {
      echo json_encode(['success' => false, 'error' => 'Login Required']);
      exit();
    }
    // Fetch current stock before committing
    $stockStmt = $conn->prepare("SELECT stock_quantity FROM productservicesrentals WHERE product_id = ? LIMIT 1");
    $stockStmt->bind_param("i", $productId);
    $stockStmt->execute();
    $stockStmt->bind_result($currentStock);
    $stockStmt->fetch();
    $stockStmt->close();

    if ($quantity > $currentStock) {
      echo json_encode(['success' => false, 'error' => 'Not enough stock']);
      exit();
    }

    foreach ($items as $item) {
      $productId = (int)$item['product_id'];
      $quantity = (int)$item['quantity'];

      $stockStmt->bind_param("i", $productId);
      $stockStmt->execute();
      $stockStmt->bind_result($currentStock);
      $stockStmt->fetch();

      if ($quantity > $currentStock) {
          throw new Exception("Product ID {$productId} does not have enough stock.");
      }
    }
    $stockStmt->close();

    $productId = (int)($_POST['product_id'] ?? 0);
    $quantity = (float)$item['quantity'];

    if ($productId <= 0 || $quantity <= 0) {
      echo json_encode([
          'success' => false,
          'error' => 'Invalid product or quantity'
      ]);
      exit();
    }

    /*
    * ALWAYS retrieve the actual seller and price
    * from the database. Never trust seller_id from JavaScript.
    */
    $productStmt = $conn->prepare("
      SELECT user_id, selling_price
      FROM productservicesrentals
      WHERE product_id = ?
        AND status = 'active'
        AND is_public = 1
      LIMIT 1
    ");

    $productStmt->bind_param("i", $productId);
    $productStmt->execute();

    $productStmt->bind_result($productOwnerId, $realPrice);

    if (!$productStmt->fetch()) {
      $productStmt->close();

      echo json_encode([
          'success' => false,
          'error' => 'Product not found or unavailable'
      ]);
      exit();
    }

    $productStmt->close();

    $sellerId = (int)$productOwnerId;
    $realPrice = (float)$realPrice;

    // Prevent purchasing from your own store
    if ($sellerId === (int)$userId) {
      echo json_encode([
          'success' => false,
          'error' => 'You cannot purchase products from your own store.'
      ]);
      exit();
    }

    if ($realPrice <= 0) {
      echo json_encode([
          'success' => false,
          'error' => 'Invalid product price'
      ]);
      exit();
    }

    // ✅ Validate
    if ($productId <= 0 || $sellerId <= 0 || $quantity <= 0 || $realPrice <= 0) {
        echo json_encode(['success' => false, 'error' => 'Invalid order']);
        exit();
    }

    $totalAmount = $realPrice * $quantity;

    $conn->begin_transaction();

    try {


        /*
        * =========================================================
        * GENERATE UNIQUE MARKET HUB ORDER CODE
        * =========================================================
        *
        * Example:
        *
        *     MH-7K4P9X
        *
        * The database order_id remains the internal primary key.
        * This code is the public-facing order reference.
        */


        /*
        * Characters intentionally exclude:
        *
        * 0 O 1 I L
        *
        * to avoid confusion when customers read or type
        * the order code.
        */

        $characters =
          'ABCDEFGHJKMNPQRSTUVWXYZ23456789';


        $characterCount =
          strlen($characters);


        /*
        * Generate a 6-character random code.
        */

        do {

          $randomPart = '';

          for ($i = 0; $i < 6; $i++) {

              $randomPart .=
                  $characters[
                      random_int(
                          0,
                          $characterCount - 1
                      )
                  ];

          }


          /*
            * Final public order code.
            */

          $orderCode =
              'MH-' . $randomPart;


          /*
            * Check whether the code already exists.
            */

          $checkStmt = $conn->prepare("
              SELECT order_id
              FROM orders
              WHERE order_code = ?
              LIMIT 1
          ");

          $checkStmt->bind_param(
              "s",
              $orderCode
          );

          $checkStmt->execute();

          $checkResult =
              $checkStmt->get_result();

          $codeExists =
              $checkResult->num_rows > 0;

          $checkStmt->close();


        } while ($codeExists);

        // 2️⃣ Insert order
        $orderStmt = $conn->prepare("
            INSERT INTO orders (order_code, buyer_id, total_amount, created_at)
            VALUES (?, ?, ?, NOW())
        ");

        $orderStmt->bind_param("sid", $orderCode, $userId, $totalAmount);
        $orderStmt->execute();
        $orderId = $orderStmt->insert_id;
        $orderStmt->close();

        // 3️⃣ Insert order item
        $subtotal = $realPrice * $quantity;

        $itemStmt = $conn->prepare("
          INSERT INTO order_items 
          (order_id, product_id, seller_id, quantity, price, subtotal, payment_status, order_status)
          VALUES (?, ?, ?, ?, ?, ?, 'pending', 'pending')
        ");

        $itemStmt->bind_param(
          "iiiddd",
          $orderId,
          $productId,
          $sellerId,
          $quantity,
          $realPrice,
          $subtotal
        );

        $itemStmt->execute();
        $itemStmt->close();

        $updateStock = $conn->prepare("
            UPDATE productservicesrentals
            SET stock_quantity = stock_quantity - ?
            WHERE product_id = ? AND stock_quantity >= ?
        ");
        $updateStock->bind_param("did", $quantity, $productId, $quantity);
        $updateStock->execute();
        $updateStock->close();

        $conn->commit();

        echo json_encode([
          'success' => true,
          'order_code' => $orderCode,
          'order_id' => $orderId // ✅ REQUIRED
        ]);

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'error' => 'Database error']);
    }

    exit();
  }

  if ($action === 'place_order_multi') {
    
    if (!$isLoggedIn) {
      echo json_encode(['success' => false, 'error' => 'Login Required']);
      exit();
    }
    $items = json_decode($_POST['items'] ?? '[]', true);
    $totalAmount = floatval($_POST['total_amount'] ?? 0);

    if (!$items || $totalAmount <= 0) {
        echo json_encode(['success' => false, 'error' => 'Invalid order']);
        exit();
    }

    $conn->begin_transaction();
    try {


        /*
        * =========================================================
        * GENERATE UNIQUE MARKET HUB ORDER CODE
        * =========================================================
        *
        * Example:
        *
        *     MH-7K4P9X
        *
        * The database order_id remains the internal primary key.
        * This code is the public-facing order reference.
        */


        /*
        * Characters intentionally exclude:
        *
        * 0 O 1 I L
        *
        * to avoid confusion when customers read or type
        * the order code.
        */

        $characters =
          'ABCDEFGHJKMNPQRSTUVWXYZ23456789';


        $characterCount =
          strlen($characters);


        /*
        * Generate a 6-character random code.
        */

        do {

          $randomPart = '';

          for ($i = 0; $i < 6; $i++) {

              $randomPart .=
                  $characters[
                      random_int(
                          0,
                          $characterCount - 1
                      )
                  ];

          }


          /*
            * Final public order code.
            */

          $orderCode =
              'MH-' . $randomPart;


          /*
            * Check whether the code already exists.
            */

          $checkStmt = $conn->prepare("
              SELECT order_id
              FROM orders
              WHERE order_code = ?
              LIMIT 1
          ");

          $checkStmt->bind_param(
              "s",
              $orderCode
          );

          $checkStmt->execute();

          $checkResult =
              $checkStmt->get_result();

          $codeExists =
              $checkResult->num_rows > 0;

          $checkStmt->close();


        } while ($codeExists);

        // Insert order
        $orderStmt = $conn->prepare("
            INSERT INTO orders (order_code, buyer_id, total_amount, created_at)
            VALUES (?, ?, ?, NOW())
        ");

        $orderStmt->bind_param("sid", $orderCode, $userId, $totalAmount);
        $orderStmt->execute();
        $orderId = $orderStmt->insert_id;
        $orderStmt->close();

        foreach ($items as $item) {
            $productId = (int)$item['product_id'];
            // ✅ ALWAYS GET seller from DB (correct way)
            $sellerStmt = $conn->prepare("
                SELECT user_id 
                FROM productservicesrentals 
                WHERE product_id = ? 
                LIMIT 1
            ");
            $sellerStmt->bind_param("i", $productId);
            $sellerStmt->execute();
            $sellerStmt->bind_result($sellerId);
            $sellerStmt->fetch();
            $sellerStmt->close();
            // Prevent purchasing products from your own store
            if ((int)$sellerId === (int)$userId) {
              throw new Exception(
                  "You cannot purchase products from your own store."
              );
            }

            if (!$sellerId || !is_numeric($sellerId) || $sellerId <= 0) {
              error_log("❌ Invalid seller_id for product {$productId}: " . var_export($sellerId, true));
              throw new Exception("Seller not found for product ID {$productId}");
            }
            $quantity = (float)$item['quantity'];
            $priceStmt = $conn->prepare("
              SELECT selling_price
              FROM productservicesrentals
              WHERE product_id = ?
              LIMIT 1
            ");

            $priceStmt->bind_param("i", $productId);
            $priceStmt->execute();
            $priceStmt->bind_result($dbPrice);

            if (!$priceStmt->fetch()) {
              $priceStmt->close();
              throw new Exception("Product not found.");
            }

            $priceStmt->close();

            $price = (float)$dbPrice;

            if ($price <= 0) {
              throw new Exception("Invalid product price.");
            }

            // Fetch product name from DB
            $nameStmt = $conn->prepare("SELECT product_name FROM productservicesrentals WHERE product_id = ? LIMIT 1");
            $nameStmt->bind_param("i", $productId);
            $nameStmt->execute();
            $nameStmt->bind_result($productName);
            if (!$nameStmt->fetch()) {
                $productName = "Unknown Product";
            }
            $nameStmt->close();

            // --- Check stock for this product ---
            $stockStmt = $conn->prepare("SELECT stock_quantity FROM productservicesrentals WHERE product_id = ? LIMIT 1");
            $stockStmt->bind_param("i", $productId);
            $stockStmt->execute();
            $stockStmt->bind_result($currentStock);
            $stockStmt->fetch();
            $stockStmt->close();

            if ($quantity > $currentStock) {
              if ($currentStock <= 0) {
                throw new Exception("Oops! {$productName} is out of stock.");
              } else {
                throw new Exception("Sorry, we only have {$currentStock} of {$productName} left.");
              }
            }

            // --- Insert order item ---
            $subtotal = $price * $quantity;

            $itemStmt = $conn->prepare("
              INSERT INTO order_items 
              (order_id, product_id, seller_id, quantity, price, subtotal, payment_status, order_status)
              VALUES (?, ?, ?, ?, ?, ?, 'pending', 'pending')
            ");

            $itemStmt->bind_param(
              "iiiddd",
              $orderId,
              $productId,
              $sellerId,
              $quantity,
              $price,
              $subtotal
            );

            $itemStmt->execute();
            $itemStmt->close();

            // --- Reduce stock ---
            $updateStock = $conn->prepare("
                UPDATE productservicesrentals
                SET stock_quantity = stock_quantity - ?
                WHERE product_id = ? AND stock_quantity >= ?
            ");
            $updateStock->bind_param("did", $quantity, $productId, $quantity);
            $updateStock->execute();
            $updateStock->close();

            // --- Remove from cart ---
            $removeStmt = $conn->prepare("DELETE FROM user_cart WHERE user_id = ? AND product_id = ?");
            $removeStmt->bind_param("ii", $userId, $productId);
            $removeStmt->execute();
            $removeStmt->close();
        }

        $conn->commit();
        echo json_encode([
          'success' => true,
          'order_code' => $orderCode,
          'order_id' => $orderId // ✅ REQUIRED
        ]);

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }

    exit();
  }
  
  /* ================= ADD TO CART ================= */
  if ($action === 'add_to_cart') {

    if (!$isLoggedIn) {
        echo json_encode([
            'success' => false,
            'error' => 'Login Required'
        ]);
        exit();
    }

    $productId = (int)($_POST['product_id'] ?? 0);
    $quantity = (float)($_POST['quantity'] ?? 1);

    if ($productId <= 0 || $quantity <= 0) {
        echo json_encode([
            'success' => false,
            'error' => 'Invalid product or quantity'
        ]);
        exit();
    }

    // Get available stock
    $stockStmt = $conn->prepare("
      SELECT stock_quantity, user_id
      FROM productservicesrentals
      WHERE product_id = ?
        AND status = 'active'
        AND is_public = 1
      LIMIT 1
    ");

    $stockStmt->bind_param("i", $productId);
    $stockStmt->execute();
    $stockStmt->bind_result($stock, $productOwnerId);

    if (!$stockStmt->fetch()) {
        $stockStmt->close();

        echo json_encode([
            'success' => false,
            'error' => 'Product not found or unavailable'
        ]);
        exit();
    }
    // Prevent sellers from adding their own products to their cart
    if ((int)$productOwnerId === (int)$userId) {
        $stockStmt->close();

        echo json_encode([
            'success' => false,
            'error' => 'You cannot purchase products from your own store.'
        ]);
        exit();
    }

    $stockStmt->close();

    if ($quantity > $stock) {
        echo json_encode([
            'success' => false,
            'error' => 'Requested quantity exceeds available stock'
        ]);
        exit();
    }

    // Check whether product already exists in cart
    $check = $conn->prepare("
        SELECT quantity
        FROM user_cart
        WHERE user_id = ? AND product_id = ?
        LIMIT 1
    ");

    $check->bind_param("ii", $userId, $productId);
    $check->execute();
    $check->bind_result($existingQuantity);

    if ($check->fetch()) {

        $check->close();

        $newQuantity = (float)$existingQuantity + $quantity;

        if ($newQuantity > $stock) {
            echo json_encode([
                'success' => false,
                'error' => 'You have reached the available stock limit'
            ]);
            exit();
        }

        $update = $conn->prepare("
            UPDATE user_cart
            SET quantity = ?
            WHERE user_id = ? AND product_id = ?
        ");

        $update->bind_param(
          "dii",
          $newQuantity,
          $userId,
          $productId
        );

        $update->execute();
        $update->close();

    } else {

        $check->close();

        $insert = $conn->prepare("
            INSERT INTO user_cart
                (user_id, product_id, quantity)
            VALUES (?, ?, ?)
        ");

        $insert->bind_param(
          "iid",
          $userId,
          $productId,
          $quantity
        );

        $insert->execute();
        $insert->close();
    }

    echo json_encode(['success' => true]);
    exit();
  }

  /* ================= FETCH CART ================= */
  if ($action === 'fetch_cart') {
    
    if (!$isLoggedIn) {
      echo json_encode(['success' => false, 'error' => 'Login Required']);
      exit();
    }

    $stmt = $conn->prepare("
        SELECT 
            uc.product_id,
            uc.quantity,
            p.product_name,
            p.selling_price AS price,
            p.image_path,
            p.user_id AS seller_id,
            u.business_name
        FROM user_cart uc
        JOIN productservicesrentals p 
            ON uc.product_id = p.product_id
        JOIN users u
            ON p.user_id = u.user_id
        WHERE uc.user_id = ?
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $items = [];
    while ($row = $result->fetch_assoc()) {
        $items[] = $row;
    }

    echo json_encode(['success' => true, 'items' => $items]);
    exit();
  }

  /* ================= REMOVE ================= */
  if ($action === 'remove_from_cart') {
    
    if (!$isLoggedIn) {
      echo json_encode(['success' => false, 'error' => 'Login Required']);
      exit();
    }

    $productId = (int)($_POST['product_id'] ?? 0);

    $stmt = $conn->prepare("
        DELETE FROM user_cart
        WHERE user_id = ? AND product_id = ?
    ");
    $stmt->bind_param("ii", $userId, $productId);
    $stmt->execute();
    $stmt->close();

    echo json_encode(['success' => true]);
    exit();
  }

  /* ================= UPDATE QUANTITY ================= */
  if ($action === 'update_quantity') {
    
    if (!$isLoggedIn) {
      echo json_encode(['success' => false, 'error' => 'Login Required']);
      exit();
    }

    $productId = (int)($_POST['product_id'] ?? 0);
    $quantity  = (float)($_POST['quantity'] ?? 1);

    if (!is_finite($quantity) || $quantity <= 0) {
        echo json_encode([
            'success' => false,
            'error' => 'Invalid quantity'
        ]);
        exit();
    }

    $stmt = $conn->prepare("
        UPDATE user_cart
        SET quantity = ?
        WHERE user_id = ? AND product_id = ?
    ");

    $stmt->bind_param("dii", $quantity, $userId, $productId);
    $stmt->execute();
    $stmt->close();

    echo json_encode(['success' => true]);
    exit();
  }

  if ($action === 'checkout_cart') {

    $conn->begin_transaction();

    try {

        // Fetch cart items
        $cartStmt = $conn->prepare("
            SELECT 
            uc.product_id, 
            uc.quantity, 
            p.price, 
            p.stock_quantity,
            p.user_id AS seller_id
            FROM user_cart uc
            JOIN productservicesrentals p ON uc.product_id = p.product_id
            WHERE uc.user_id = ?
        ");
        $cartStmt->bind_param("i", $userId);
        $cartStmt->execute();
        $result = $cartStmt->get_result();

        $grouped = [];
        while ($row = $result->fetch_assoc()) {

          // Prevent a buyer from checking out their own products
          if ((int)$row['seller_id'] === (int)$userId) {
              throw new Exception(
                  "You cannot purchase products from your own store."
              );
          }

          if ($row['quantity'] > $row['stock_quantity']) {
              throw new Exception("Stock exceeded");
          }

          $grouped[$row['seller_id']][] = $row;
        }

        foreach ($grouped as $sellerId => $items) {

            $totalAmount = 0;
            foreach ($items as $item) {
                $totalAmount += $item['price'] * $item['quantity'];
            }

            // Generate unique order code with 5 random digits for each seller
            $dateStr = date('Ymd'); // e.g., 20260303
            $randomDigits = str_pad(rand(0, 99999), 5, '0', STR_PAD_LEFT); // 5 random digits
            $orderCode = "ORD-" . $dateStr . "-" . $randomDigits;

            // Insert order
            $orderStmt = $conn->prepare("
                INSERT INTO orders (order_code, buyer_id, total_amount, created_at)
                VALUES (?, ?, ?, NOW())
            ");

            $orderStmt->bind_param("sid", $orderCode, $userId, $totalAmount);
            $orderStmt->execute();
            $orderId = $orderStmt->insert_id;
            $orderStmt->close();

            // Insert order items
            foreach ($items as $item) {
            $subtotal = $item['price'] * $item['quantity'];

            $itemStmt = $conn->prepare("
              INSERT INTO order_items 
              (order_id, product_id, seller_id, quantity, price, subtotal, payment_status, order_status)
              VALUES (?, ?, ?, ?, ?, ?, 'pending', 'pending')
            ");

              $itemStmt->bind_param(
                "iiiddd",
                $orderId,
                $productId,
                $sellerId,
                $quantity,
                $price,
                $subtotal
              );

              $itemStmt->execute();
              $itemStmt->close();
            }
        }

        // Clear cart
        $clear = $conn->prepare("DELETE FROM user_cart WHERE user_id = ?");
        $clear->bind_param("i", $userId);
        $clear->execute();
        $clear->close();

        $conn->commit();
        echo json_encode(['success' => true]);

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false]);
    }

    exit();
  }

  /* ================= PROCESS PAYMENT ================= */
  if ($action === 'process_payment') {
    
    if (!$isLoggedIn) {
      echo json_encode(['success' => false, 'error' => 'Login Required']);
      exit();
    }
    

    $orderId = $_POST['order_id'] ?? null;
    
    $orderCheck = $conn->prepare("
      SELECT buyer_id FROM orders WHERE order_id = ? LIMIT 1
    ");
    $orderCheck->bind_param("i", $orderId);
    $orderCheck->execute();
    $orderCheck->bind_result($orderOwner);
    $orderCheck->fetch();
    $orderCheck->close();

    if ($orderOwner !== $userId) {
      throw new Exception("Unauthorized payment attempt");
    }

    if (!$orderId || !is_numeric($orderId)) {
      echo json_encode([
          'success' => false,
          'error' => 'Invalid order ID received: ' . $orderId
      ]);
      exit();
    }

    $orderId = (int)$orderId;

    if ($orderId <= 0) {
        echo json_encode(['success' => false, 'error' => 'Invalid order']);
        exit();
    }
    // Final protection: reject payment for an order containing
    // products owned by the logged-in buyer.
    $selfPurchaseCheck = $conn->prepare("
      SELECT COUNT(*)
      FROM order_items
      WHERE order_id = ?
        AND seller_id = ?
    ");

    $selfPurchaseCheck->bind_param(
      "ii",
      $orderId,
      $userId
    );

    $selfPurchaseCheck->execute();
    $selfPurchaseCheck->bind_result($selfPurchaseCount);
    $selfPurchaseCheck->fetch();
    $selfPurchaseCheck->close();

    if ($selfPurchaseCount > 0) {
      echo json_encode([
          'success' => false,
          'error' => 'You cannot pay for products from your own store.'
      ]);
      exit();
    }
    $conn->begin_transaction();

    try {
        error_log("PROCESSING ORDER ID: " . $orderId);

        $itemsStmt = $conn->prepare("
            SELECT item_id, seller_id, subtotal, order_status
            FROM order_items
            WHERE order_id = ?
            FOR UPDATE
        ");
        $itemsStmt->bind_param("i", $orderId);
        $itemsStmt->execute();
        $result = $itemsStmt->get_result();

        if ($result->num_rows === 0) {
            throw new Exception("Order not found");
        }

        $updateItem = $conn->prepare("
            UPDATE order_items SET payment_status = 'paid' WHERE item_id = ?
        ");

        $walletCheck = $conn->prepare("
            SELECT wallet_id FROM wallets WHERE user_id = ? AND wallet_type = 'seller' LIMIT 1
        ");

        $walletInsert = $conn->prepare("
            INSERT INTO wallets (user_id, wallet_type, balance, total_transacted, created_at, updated_at)
            VALUES (?, 'seller', ?, ?, NOW(), NOW())
        ");

        $walletUpdate = $conn->prepare("
            UPDATE wallets
            SET balance = balance + ?, total_transacted = total_transacted + ?, updated_at = NOW()
            WHERE user_id = ? AND wallet_type = 'seller'
        ");

        while ($row = $result->fetch_assoc()) {

          $itemId       = (int)$row['item_id'];
          $itemSellerId = $row['seller_id'];
          $amount       = (float)$row['subtotal'];
          $status       = $row['order_status'];

          if (!$itemSellerId || !is_numeric($itemSellerId) || $itemSellerId <= 0) {
            throw new Exception("Invalid seller ID in order_items (item_id: {$itemId})");
          }

          $itemSellerId = (int)$itemSellerId;

          $userCheck = $conn->prepare("SELECT user_id FROM users WHERE user_id = ? LIMIT 1");
          $userCheck->bind_param("i", $itemSellerId);
          $userCheck->execute();
          $userCheck->store_result();

          if ($status === 'paid') continue;

          $updateItem->bind_param("i", $itemId);
          $updateItem->execute();

          if ($userCheck->num_rows === 0) {
              throw new Exception("Seller does not exist (ID: {$itemSellerId})");
          }
          $userCheck->close();

          $walletCheck->bind_param("i", $itemSellerId);
          $walletCheck->execute();
          $walletCheck->store_result();

          if ($walletCheck->num_rows === 0) {
              $walletInsert->bind_param("idd", $itemSellerId, $amount, $amount);
              if (!$walletInsert->execute()) {
                  throw new Exception("Failed to create wallet for seller {$itemSellerId}");
              }
          } else {
              $walletUpdate->bind_param("ddi", $amount, $amount, $itemSellerId);
              $walletUpdate->execute();
          }

          error_log("Processing item {$itemId} | seller_id: {$itemSellerId} | amount: {$amount}");
        }

        $conn->commit();
        echo json_encode(['success' => true]);

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage(),
            'debug' => [
                'order_id' => $orderId,
                'last_error' => $conn->error ?? null
            ]
        ]);
    }

    exit();
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    if (!isset($_GET['seller']) || !is_numeric($_GET['seller'])) {
        die("Invalid seller");
    }

}

$buyerId = $userId;
$sellerId = (int)($_GET['seller'] ?? 0);

/* ---------- FETCH SELLER PROFILE ---------- */
$sellerStmt = $conn->prepare("
  SELECT 
    u.user_id,
    u.business_name,
    u.business_type,
    u.market_scope,
    u.address,
    u.profile_image,
    w.name AS ward,
    c.name AS county

  FROM users u

  LEFT JOIN locations w 
    ON u.location_id = w.location_id AND w.type = 'ward'

  LEFT JOIN locations c 
    ON w.parent_id = c.location_id AND c.type = 'county'

  WHERE u.user_id = ? 
  AND u.account_type = 'seller'
  LIMIT 1
");

$sellerStmt->bind_param("i", $sellerId);
$sellerStmt->execute();
$seller = $sellerStmt->get_result()->fetch_assoc();
$sellerStmt->close();

if (!$seller) {
  echo json_encode([
      "success" => false,
      "error" => "Seller not found"
  ]);
  exit;
}

/* ---------- FOLLOWERS COUNT ---------- */
$followersStmt = $conn->prepare(
    "SELECT COUNT(*) FROM user_followers WHERE followed_id = ?"
);
$followersStmt->bind_param("i", $sellerId);
$followersStmt->execute();
$followersStmt->bind_result($followersCount);
$followersStmt->fetch();
$followersStmt->close();

/* ---------- FOLLOWING COUNT ---------- */
$followingStmt = $conn->prepare(
    "SELECT COUNT(*) FROM user_followers WHERE follower_id = ?"
);
$followingStmt->bind_param("i", $sellerId);
$followingStmt->execute();
$followingStmt->bind_result($followingCount);
$followingStmt->fetch();
$followingStmt->close();

/* ---------- IS BUYER FOLLOWING SELLER ---------- */
$isFollowing = false;
$checkFollow = $conn->prepare(
    "SELECT 1 FROM user_followers WHERE follower_id = ? AND followed_id = ?"
);
$checkFollow->bind_param("ii", $buyerId, $sellerId);
$checkFollow->execute();
$checkFollow->store_result();
$isFollowing = $checkFollow->num_rows > 0;
$checkFollow->close();

// Fetch seller orders
$sellerOrders = [];
$stmt = $conn->prepare("
    SELECT 
        o.order_id,
        o.order_code,
        o.total_amount,
        o.created_at,
        u.username AS buyer_name,
        oi.quantity,
        oi.price,
        p.product_name
    FROM orders o
    JOIN order_items oi ON o.order_id = oi.order_id
    JOIN users u ON o.buyer_id = u.user_id
    JOIN productservicesrentals p ON oi.product_id = p.product_id
    WHERE oi.seller_id = ?
    ORDER BY o.created_at DESC
");
$stmt->bind_param("i", $sellerId);
$stmt->execute();
$result = $stmt->get_result();

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $sellerOrders[] = $row;
    }
}
$stmt->close();



/* ---------- FETCH SELLER PRODUCTS ---------- */

$productsByCategory = [];
$productViewProducts = [];

$productStmt = $conn->prepare("
    SELECT
        product_id,
        user_id,
        product_name,
        description,
        category,
        original_price,
        stock_quantity,
        selling_price,
        unit,
        image_path
    FROM productservicesrentals
    WHERE user_id = ?
      AND status = 'active'
      AND is_public = 1
    ORDER BY created_at DESC
");

$productStmt->bind_param("i", $sellerId);
$productStmt->execute();

$result = $productStmt->get_result();

while ($row = $result->fetch_assoc()) {

    $category = $row['category'] ?? 'Uncategorized';

    $viewIndex = count($productViewProducts);

    // Normalized product structure shared with index.php
    $productViewProducts[] = [
        'id' => (int)$row['product_id'],

        'sellerId' => (int)$row['user_id'],

        'sellerName' =>
            trim($seller['business_name'] ?? '') ?: 'Marketplace Seller',

        'sellerProfileImage' =>
            $seller['profile_image'] ?? '',

        'title' => $row['product_name'],

        'description' => $row['description'] ?? '',

        'category' => $row['category'] ?? 'General',

        'price' => (float)$row['selling_price'],

        'old' => !empty($row['original_price'])
            ? (float)$row['original_price']
            : null,

        'stockQuantity' => (float)($row['stock_quantity'] ?? 0),

        'unit' => $row['unit'] ?? '',

        'image' => $row['image_path'] ?? '',

        'gallery' => []
    ];

    // Keep the index connected to its original product card.
    $row['_view_index'] = $viewIndex;

    $productsByCategory[$category][] = $row;
}

$productStmt->close();


/* ---------- FETCH PRODUCT GALLERY IMAGES ---------- */

if (!empty($productViewProducts)) {

  $productIds = array_column($productViewProducts, 'id');

  $placeholders = implode(
      ',',
      array_fill(0, count($productIds), '?')
  );

  $galleryStmt = $conn->prepare("
      SELECT product_id, image_path
      FROM product_images
      WHERE product_id IN ($placeholders)
      ORDER BY is_primary DESC, display_order ASC, image_id ASC
  ");

  if ($galleryStmt) {

      $types = str_repeat('i', count($productIds));

      $galleryStmt->bind_param($types, ...$productIds);

      $galleryStmt->execute();

      $galleryResult = $galleryStmt->get_result();

      $productIndexes = [];

      foreach ($productViewProducts as $index => $product) {
          $productIndexes[$product['id']] = $index;
      }

      while ($image = $galleryResult->fetch_assoc()) {

          $productId = (int)$image['product_id'];

          $imagePath = $image['image_path'];

          if (
              isset($productIndexes[$productId]) &&
              !empty($imagePath)
          ) {

              $index = $productIndexes[$productId];

              $productViewProducts[$index]['gallery'][] = $imagePath;
          }
      }

      $galleryStmt->close();
  }
}


/* ---------- ENSURE MAIN IMAGE IS INCLUDED ---------- */

foreach ($productViewProducts as &$product) {

  if (!empty($product['image'])) {

      if (!in_array(
          $product['image'],
          $product['gallery'],
          true
      )) {

          array_unshift(
              $product['gallery'],
              $product['image']
          );
      }

  } elseif (!empty($product['gallery'])) {

      $product['image'] = $product['gallery'][0];
  }
}

unset($product);


/* ---------- CONVERT PRODUCT DATA TO JSON ---------- */

$productViewJsonFlags =
  JSON_HEX_TAG |
  JSON_HEX_APOS |
  JSON_HEX_QUOT |
  JSON_HEX_AMP |
  JSON_UNESCAPED_SLASHES;

$productViewProductsJson = json_encode(
  $productViewProducts,
  $productViewJsonFlags
);

if ($productViewProductsJson === false) {
  $productViewProductsJson = '[]';
}

/* ---------- TRACK QR SCAN ---------- */
if (isset($_GET['seller'])) {

  $sellerId = intval($_GET['seller']);

  $stmt = $conn->prepare("
      INSERT INTO qr_scans (seller_id, ip_address, user_agent, created_at)
      VALUES (?, ?, ?, NOW())
  ");

  $ip = $_SERVER['REMOTE_ADDR'];
  $agent = $_SERVER['HTTP_USER_AGENT'];

  $stmt->bind_param("iss", $sellerId, $ip, $agent);
  $stmt->execute();
  $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <link rel="apple-touch-icon" sizes="180x180" href="Images/apple-touch-icon.png">
  <link rel="icon" type="image/png" sizes="32x32" href="Images/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="Images/favicon-16x16.png">
  <link rel="manifest" href="Images/site.webmanifest">

  <link rel="stylesheet" href="assets/css/general.css">

  <!-- Font Awesome CDN -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

  <link href="https://fonts.googleapis.com/css2?family=Chewy&display=swap" rel="stylesheet">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap" rel="stylesheet">

  <title>Seller's shelf | Makethub</title>
</head>
<body>
  <div class="container">
    <section class="topSection">
      <div class="cart-wrapper" onclick="toggleCartBar()">
        <i class="fa-solid fa-cart-arrow-down"></i>
        <span class="cart-count">0</span>
      </div>
      <button onclick="goBackHandler()">
        <i class="fa-solid fa-circle-arrow-left"></i><span>Go&nbsp;Back</span>
      </button>


    </section>
    <div class="cart-container" id="cart-container">
      <div class="cartTop">
        <h1>My&nbsp;Cart</h1>
        <i class="fa-solid fa-xmark" onclick="toggleCartBar()"></i>
      </div>
      <div class="inner-cart-container">
        <div class="cart-items" id="cartItems">
        </div>
        <div id="emptyCartMessage" class="empty-cart">
          🛒 Your cart is empty
        </div>

        <div class="cart-summary">
          <h1>Cart Summary</h1>
          <div class="summary-row">
            <span>Subtotal</span>
            <span id="subtotal">KES 0</span>
          </div>

          <div class="summary-row">
            <span>Delivery</span>
            <span>KES 0</span>
          </div>

          <div class="summary-row">
            <span>Discount</span>
            <span>KES 0</span>
          </div>

          <div class="summary-row">
            <span>Makethub Points</span>
            <span>KES 0</span>
          </div>

          <div class="summary-row summary-total">
            <span>Total</span>
            <span id="total">KES 0</span>
          </div>

          <button class="checkout-btn" onclick="proceedFromCart()">Proceed&nbsp;to&nbsp;Payment</button>
        </div>
      </div>
    </div>
    <div class="cartOverlay" onclick="toggleCartBar()" id="cartOverlay"></div>
    <div class="payOverlay" onclick="togglePaymentOption()" id="payOverlay"></div>
    <form class="paymentContainer" action="" id="paymentContainer">
      <h1>Choose&nbsp;Account <br><span>You can set your default account in settings</span></h1>
      <label class="radio-container">
        <div class="rightDiv">
          <img src="Images/M-PESA_LOGO-01.svg.png" alt="Mpesa Logo" width="60">
          <p>MPESA<br><span>+254759578630</span></p>
        </div>
        <input type="radio" name="payment" value="mpesa">
        <span class="checkmark"></span>
      </label><!-- 
      <label class="radio-container">
        <div class="rightDiv">
          <img src="Images/credit-card-01.jpg" alt="Mpesa Logo" width="60">
          <p>Card&nbsp;Payment</p>
        </div>
        <input type="radio" name="payment" value="card">
        <span class="checkmark"></span>
      </label> -->
      <button>Continue</button>
      <a href="" onclick="togglePaymentOption()">Cancel&nbsp;Payment</a>

    </form>
    <div class="overlay" onclick="toggleWhatsAppChat()" id="overlay"></div>
    <div id="whatsapp-button" onclick="toggleWhatsAppChat()">
      <img src="Images/Makethub WhatsApp Icon.avif" width="45" alt="Chat with us on WhatsApp">
    </div>

    <div id="whatsapp-chat-box">
      <div class="chat-header">
        <div class="top">
          <img src="Images/Makethub Logo.png" alt="Makethub Logo" width="35">
          <p><strong>Makethub</strong><br>
          <small>online</small></p>
        </div>
        <i class="fa-solid fa-xmark" onclick="toggleWhatsAppChat()"></i>
      </div>
      <div class="chat-body">
        <div class="chat-container">
          <div class="chat-bubble">
            <div class="sender">Makethub</div>
            <div class="message">
              Hello there! 😊<br>
              How can we help?
            </div>
            <div class="time">
              11:31 PM
            </div>
          </div>
        </div>
        <div class="containerWhp">
          <textarea id="userMessage" placeholder="Type a message.."></textarea>
          <img src="Images/Send-35.png" alt="Send Icon" width="45" onclick="sendWhatsAppMessage()">
        </div>
      </div>
    </div>
    <main class="sellerMain" id="marketMain">
      <div class="sellerProfileContainer">
        <div class="seller mDisplay">
          <div class="seller-left">
            <div class="avatar">
              <?php echo strtoupper(substr($seller['business_name'], 0, 2)); ?>
            </div><!-- 
            <img src="" alt="Seller Logo"> -->
            <div>
              <div class="name">
                <?php echo htmlspecialchars(ucwords(strtolower($seller['business_name']))); ?>
              </div>

              <div class="rating">
                ★★★★★ 5
              </div>

              <div class="meta">
                <h2 class="following-count" data-seller="<?php echo $sellerId; ?>">
                  <?php echo $followingCount; ?>&nbsp;<span>following</span>
                </h2>
                <h2 
                  class="<?php echo $isFollowing  ? 'followingBtn' : 'followBtn'; ?>" 
                  data-seller="<?php echo $seller['user_id']; ?>"
                >
                  <?php echo $isFollowing ? 'Following' : 'Follow'; ?>
                </h2>
              </div>

              <div class="meta">
                <h2 class="followers-count" data-seller="<?php echo $sellerId; ?>">
                  <?php echo $followersCount; ?>&nbsp;<span>followers</span>
                </h2>
              </div>

              <div class="bsInfo">
                <strong>Location :</strong>
                <?php echo htmlspecialchars(ucwords(strtolower($seller['address']))); ?>
              </div>
            </div>
          </div>
          <a href="" class="seller-right">
            <?php
              /* ---------- FETCH SELLER TOTAL DISTINCT ORDERS ---------- */
              $orderCountStmt = $conn->prepare("
                SELECT COUNT(DISTINCT oi.order_id) AS total_orders
                FROM order_items oi
                JOIN orders o ON oi.order_id = o.order_id
                WHERE oi.seller_id = ?
                AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
              ");
              $orderCountStmt->bind_param("i", $sellerId);
              $orderCountStmt->execute();
              $orderCountStmt->bind_result($totalOrders);
              $orderCountStmt->fetch();
              $orderCountStmt->close();

              $totalOrders = (int)$totalOrders;
              if ($totalOrders < 100) {
                  $displayOrders = $totalOrders;
                  $badgeClass = 'promoBadgeDefault';

              } elseif ($totalOrders < 200) {
                  $displayOrders = "100+";
                  $badgeClass = 'promoBadgeGoGold';

              } elseif ($totalOrders < 250) {
                  $displayOrders = "200+";
                  $badgeClass = 'promoBadgeGoPro';

              } else {
                  $displayOrders = "250+";
                  $badgeClass = 'promoBadgeGoPro';
              }

            ?>
            <div class="promo-badge-container">Orders : 
              <p class="<?php echo $badgeClass; ?>">
                <?php echo $displayOrders; ?>
              </p>
            </div>

            <div class="bsType">
              Business Type :
              <i><?php echo ucwords(strtolower($seller['business_type'])); ?></i>
            </div>

            <div class="action">
              <h2><?php echo strtoupper($seller['market_scope']); ?> MARKET</h2>
            </div>
          </a>
        </div>
      </div>
      <div class="tabs-container">
        <?php if (empty($productsByCategory)): ?>
            <p>No products available.</p>
        <?php endif; ?>
        <div class="tabs">
          <?php 
          $first = true;
          foreach ($productsByCategory as $category => $items): 
              $safeId = preg_replace('/[^a-zA-Z0-9]/', '_', strtolower($category));
          ?>
              <button 
                  class="tab-btn <?= $first ? 'active' : '' ?>" 
                  data-tab="<?= $safeId ?>"
              >
                  <?= htmlspecialchars($category) ?>
              </button>
          <?php 
              $first = false;
          endforeach; 
          ?>
        </div>
        <div class="tab-content">
          <div class="tab-top">
            <p>You order we deliver.</p>
          </div>
        <?php 
        $first = true;
        foreach ($productsByCategory as $category => $items): 
            $safeId = preg_replace('/[^a-zA-Z0-9]/', '_', strtolower($category));
        ?>
            <div id="<?= $safeId ?>" class="tab-panel <?= $first ? 'active' : '' ?>">
                
                <div class="variables-grid">
                    <?php foreach ($items as $product): ?>
                    <div class="variable-card"
                        onclick="openProductView(<?= (int)$product['_view_index']; ?>)"
                        data-product-index="<?= (int)$product['_view_index']; ?>"
                        data-id="<?= (int)$product['product_id']; ?>"
                        data-name="<?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8'); ?>"
                        data-price="<?= (float)$product['selling_price']; ?>"
                        data-image="<?= htmlspecialchars($product['image_path'], ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="product-image">
                              <img class="variableAndSnacksImage"
                                  src="<?= htmlspecialchars($product['image_path']); ?>"
                                  alt="Product Image">
                            </div>
                            <div class="variable-content">
                              <div class="variable-title">
                                <?= htmlspecialchars($product['description']); ?>
                              </div>

                              <div class="price-row">
                                  <div class="product-price">
                                      KES <?= number_format($product['selling_price'], 2); ?>
                                  </div>
                              </div>

                              <div class="stock 
                                <?= ($product['stock_quantity'] > 5) ? 'in-stock' : 
                                    (($product['stock_quantity'] > 0) ? 'low-stock' : 'out-stock') ?>">
                                <?= ($product['stock_quantity'] > 0) 
                                    ? "In stock" 
                                    : "Out of stock" ?>
                              </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

            </div>
        <?php 
          $first = false;
        endforeach; 
        ?>
        </div>
      </div>
      <div class="order-container" id="marketOrderContainer">

        <!-- LEFT COLUMN -->
        <div>
        <!-- Shipping -->
        <div class="card">
          <div class="card-title">
            Delivery Details

            <?php if ($isLoggedIn): ?>
              <a href="userProfile.php" class="update-btn">
                <i class="fa-solid fa-cloud-arrow-up"></i> Update
              </a>
            <?php endif; ?>
          </div>

          <?php if ($isLoggedIn): ?>

            <div class="address-name">
              <?= htmlspecialchars($formattedName) ?>:
            </div>

            <div class="address-text">
              From <?= htmlspecialchars($user['address'] ?? '') ?>,
              <?= htmlspecialchars($user['ward'] ?? '') ?> ward in
              <?= htmlspecialchars($user['county'] ?? '') ?><br>
              Contact: <?= htmlspecialchars($decodedPhone) ?>
            </div>

          <?php else: ?>

            <div class="address-text" style="padding: 12px 0;">
              <i class="fa-solid fa-triangle-exclamation"></i>
              You are not logged in. Please
              <a href="/index" style="color:#0f0f0f; font-weight:600;">
                log in
              </a>
              to view or set delivery details!
            </div>

          <?php endif; ?>
        </div>                 

          <br>
          
          <br>

          <!-- PRODUCTS BY SELLER -->
          <div class="card" id="orderProductsContainer">
          </div>

        </div>

        <!-- RIGHT COLUMN -->
        <div>
          <div class="card">
            <div class="card-title">Payment Summary</div>

            <div class="summary-row">
              <span>Items Total</span>
              <span id="itemsTotal">KES 0.00</span>
            </div>

            <div class="summary-row">
              <span>Delivery Fees</span>
              <span>0</span>
            </div>

            <div class="summary-row">
              <span>Promotions</span>
              <span>0</span>
            </div>

            <div class="summary-row">
              <span>Makethub Points</span>
              <span>0</span>
            </div>

            <div class="summary-row total">
              <span>Total</span>
              <span id="finalTotal">KES 0.00</span>
            </div>

            <button id="payButton" class="place-order" onclick="placeOrder()">
              Pay KES 0.00
            </button>
          </div>
        </div>

      </div>
    </main>
  
        <footer>
      <p>&copy; 2025/2026, makethub.com, All Rights Reserved.</p><br>
      <p>
        <a href="privacy.php">Privacy Policy</a> |
        <a href="terms.php">Terms & Conditions</a> |
        <a href="/contact">Contact Us</a>
      </p>
    </footer>
  </div>

  <!-- =========================================
      MAKETHUB PROFESSIONAL PRODUCT VIEW
  ========================================= -->

  <div class="product-view-overlay" id="productView">

    <div class="product-view-container">

        <!-- TOP NAVIGATION -->
        <div class="product-view-header">

            <div class="view-brand">
                Product View
            </div>
            <button class="header-action" onclick="toggleCartBar()">
                <i class="fa-solid fa-cart-arrow-down"></i>
                <span class="cart-count" id="cartCount">0</span>
            </button>
            <button class="view-close" onclick="closeProductView()">
                ✕
            </button>

        </div>

        <!-- BREADCRUMB -->
        <div class="product-breadcrumb" id="productBreadcrumb">
            Home / Products / Product
        </div>

        <!-- MAIN PRODUCT CONTENT -->
        <div class="product-view-layout">

            <!-- LEFT: PRODUCT GALLERY -->
            <div class="product-gallery">

                <div class="product-gallery-main">

                    <!-- Vertical thumbnail rail (desktop) -->
                    <div class="product-thumbnail-rail" id="productThumbnailRail">
                        <button class="thumbnail-rail-arrow thumbnail-rail-up"
                                id="thumbnailRailUp" type="button"
                                onclick="scrollProductThumbnails(-1)"
                                aria-label="Scroll thumbnails up">
                            <i class="fa-solid fa-chevron-up"></i>
                        </button>

                        <div class="product-thumbnails" id="productThumbnails"></div>

                        <button class="thumbnail-rail-arrow thumbnail-rail-down"
                                id="thumbnailRailDown" type="button"
                                onclick="scrollProductThumbnails(1)"
                                aria-label="Scroll thumbnails down">
                            <i class="fa-solid fa-chevron-down"></i>
                        </button>
                    </div>

                    <!-- Main image and navigation -->
                    <div class="product-gallery-stage-wrap">
                        <div class="product-view-image" id="productImageStage">
                            <img id="mainProductImage" src="" alt="Product">
                        </div>

                        <button class="gallery-arrow gallery-prev"
                                id="galleryPrev" type="button"
                                onclick="changeProductImage(-1)"
                                aria-label="Previous product image">
                            <i class="fa-solid fa-chevron-left"></i>
                        </button>

                        <button class="gallery-arrow gallery-next"
                                id="galleryNext" type="button"
                                onclick="changeProductImage(1)"
                                aria-label="Next product image">
                            <i class="fa-solid fa-chevron-right"></i>
                        </button>
                    </div>

                    <!-- Desktop hover magnification window -->
                    <div class="product-zoom-preview" id="productZoomPreview"
                          aria-hidden="true"></div>
                </div>

                <div class="gallery-media-label">
                    <span>PRODUCT MEDIA</span>
                    <span>Photos & videos</span>
                </div>

            </div>

            <!-- RIGHT: PRODUCT DETAILS -->
            <div class="product-information">

                <h1 id="viewProductTitle"></h1><!-- 

                <div class="product-meta">

                    <span class="view-rating">★★★★★</span>

                    <span id="viewReviews">0 reviews</span>

                    <span class="meta-divider"></span>

                    <span id="viewSold">Available</span>

                </div> -->

                <div class="view-price-section">

                    <div class="view-current-price" id="viewProductPrice"></div>

                    <div class="view-old-price" id="viewOldPrice"></div>

                    <div class="view-discount" id="viewDiscount"></div>

                </div>

                <!-- AVAILABILITY -->
                <div class="view-stock">
                    <span class="stock-indicator"></span>
                    <span id="viewStockText">Availability subject to confirmation</span>
                </div>

                <!-- VARIATIONS -->
                <div id="productVariants"></div>

                <!-- QUANTITY -->
                  
                <div class="view-option-section">

                    <div class="view-option-title">Quantity</div>

                    <div class="quantity-calc" id="quantityCalc">

                        <div class="adjust-buttons">

                            <!-- WHOLE NUMBER DECREMENT -->
                            <button
                                type="button"
                                class="adjust-btn minus whole-btn"
                                data-value="-1">
                                -1
                            </button>

                            <!-- FRACTION DECREMENT -->
                            <button
                                type="button"
                                class="adjust-btn minus fraction-btn"
                                data-value="-0.5">
                                -½
                            </button>

                            <button
                                type="button"
                                class="adjust-btn minus fraction-btn"
                                data-value="-0.25">
                                -¼
                            </button>

                            <!-- QUANTITY INPUT -->
                            <input
                                type="text"
                                id="viewQuantity"
                                value="1"
                                inputmode="decimal"
                                autocomplete="off"
                                spellcheck="false"
                                aria-label="Product quantity">

                            <!-- FRACTION INCREMENT -->
                            <button
                                type="button"
                                class="adjust-btn plus fraction-btn"
                                data-value="0.25">
                                +¼
                            </button>

                            <button
                                type="button"
                                class="adjust-btn plus fraction-btn"
                                data-value="0.5">
                                +½
                            </button>

                            <!-- WHOLE NUMBER INCREMENT -->
                            <button
                                type="button"
                                class="adjust-btn plus whole-btn"
                                data-value="1">
                                +1
                            </button>

                        </div>

                    </div>

                </div>


                <!-- TOTAL -->
                <div class="view-total">
                    <span>Estimated total</span>
                    <strong id="viewTotalPrice"></strong>
                </div>

                <!-- PURCHASE BUTTONS -->
                <div class="view-purchase-buttons">

                    <button class="view-add-cart" onclick="viewAddToCart()">
                        Add to Cart
                    </button>

                    <button class="view-buy-now" onclick="viewBuyNow()">
                        Buy Now
                        
                    </button>

                </div>

                <!-- SELLER INFORMATION -->

                <div class="product-seller-card">

                    <div class="seller-avatar" id="viewSellerAvatar">
                        <i class="fa-solid fa-user"></i>
                    </div>

                    <div class="seller-description">

                        <strong id="viewSellerName">Marketplace Seller</strong>

                        <span>Makethub Marketplace</span>

                    </div>

                    <button onclick="visitCurrentSeller()">
                        Visit Store →
                    </button>

                </div>


            </div>

        </div>

        <!-- PRODUCT INFORMATION TABS -->
        <div class="product-extra-information">

            <div class="product-info-tabs">

                <button class="product-info-tab active"
                        onclick="showProductTab('description',this)">
                    Description
                </button>

                <button class="product-info-tab"
                        onclick="showProductTab('specifications',this)">
                    Specifications
                </button>

                <button class="product-info-tab"
                        onclick="showProductTab('reviews',this)">
                    Reviews
                </button>

            </div>

            <div class="product-tab-content" id="productTabContent"></div>

        </div>

        <!-- RELATED PRODUCTS -->
        <div class="related-products-section">

            <div class="section-heading">
                <h2>You may also like</h2>
            </div>

            <div class="product-grid" id="relatedProductsGrid"></div>

        </div>
    
        <footer class="mplc-footer">
            <p>&copy; 2025/2026, makethub.com, All Rights Reserved.</p><br>
            <p>
                <a href="privacy.php">Privacy Policy</a> |
                <a href="terms.php">Terms & Conditions</a> |
                <a href="/contact">Contact Us</a>
            </p>
        </footer>
    </div>

  </div>
  
  <!-- Notification container -->
  <div id="notification-container"></div>
  <script>
    window.productViewProducts = <?= $productViewProductsJson ?>;
  </script>
  <script src="assets/js/general.js" type="text/javascript" defer></script>
  <script src="assets/js/product-view.js" defer></script>
  <script src="assets/js/cart.js" type="text/javascript" defer></script>
  <script src="assets/js/tab-system.js" type="text/javascript" defer></script>
  <script src="assets/js/marketDisplay.js" type="text/javascript" defer></script>

  <script>
  document.querySelectorAll(".toggle").forEach(btn => {
    btn.addEventListener("click", () => {
      const target = document.getElementById(btn.dataset.target);
      target.classList.toggle("active");
      btn.textContent = target.classList.contains("active")
        ? "Hide details"
        : "View details";
    });
  });
  </script>
  <script>
    document.addEventListener("DOMContentLoaded", () => {
        document.addEventListener("click", (e) => {
            // Handle clicks on both followBtn and followingBtn
            const button = e.target.closest(".followBtn, .followingBtn");
            if (!button) return;

            e.preventDefault();

            const sellerId = button.dataset.seller;
            if (!sellerId) return;

            // Disable button briefly to prevent double-click
            button.style.pointerEvents = "none";

            fetch("marketDisplay.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/x-www-form-urlencoded",
                    "X-Requested-With": "XMLHttpRequest"
                },
                body: `action=toggle_follow&seller_id=${sellerId}`
            })
            .then(res => res.json())
            .then(data => {

                const duration = 3000;

                if (!data.success) {
                  showNotification(
                    `<i class="fa-solid fa-triangle-exclamation"></i> ${data.error || "Action failed"}`,
                    duration,
                    "warning"
                  );
                  return;
                }
                // Animate button (Instagram-style pop)
                button.classList.add("follow-animate");
                setTimeout(() => {
                    button.classList.remove("follow-animate");
                }, 200);

                // Toggle text
                button.textContent = data.is_following ? "Following" : "Follow";

                // Toggle class
                if (data.is_following) {
                  button.classList.remove("followBtn");
                  button.classList.add("followingBtn");

                  showNotification(
                    `<i class="fa-solid fa-user-check"></i> You are now following this seller!`,
                    duration,
                    "success"
                  );
                } else {
                  button.classList.remove("followingBtn");
                  button.classList.add("followBtn");

                  showNotification(
                    `<i class="fa-solid fa-user-minus"></i> You unfollowed this seller!`,
                    duration,
                    "warning"
                  );
                }

                // Update followers count
                const followersCountEl = document.querySelector(
                    `.followers-count[data-seller="${sellerId}"]`
                );

                if (followersCountEl) {
                    followersCountEl.innerHTML = `${data.followers}&nbsp;<span>followers</span>`;
                }
            })
            .catch(() => {
                showNotification(
                    `<i class="fa-solid fa-wifi"></i> Network error`,
                    3000,
                    "error"
                );
            })
            .finally(() => {
                // Re-enable button
                button.style.pointerEvents = "auto";
            });
        });
    });
  </script>
  
</body>
</html>