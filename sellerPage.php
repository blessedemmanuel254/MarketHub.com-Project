<?php
session_start();
require_once 'connection.php';
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ob_start();
/* ---------- SESSION SECURITY ---------- */
if (!isset($_SESSION['user_id'])) {
  header("Location: /index");
  exit();
}

/* Optional: regenerate session ID periodically */
if (!isset($_SESSION['created'])) {
  session_regenerate_id(true);
  $_SESSION['created'] = time();
}

/* ---------- ROLE ACCESS CONTROL ---------- */
$allowedRole = 'seller';

$roleStmt = $conn->prepare(
  "SELECT account_type FROM users WHERE user_id = ? LIMIT 1"
);
$roleStmt->bind_param("i", $_SESSION['user_id']);
$roleStmt->execute();
$roleStmt->bind_result($accountType);
$roleStmt->fetch();
$roleStmt->close();

if ($accountType !== $allowedRole) {
    // Optional: destroy session for safety
    // session_destroy();

    header("Location: /index");
    exit();
}

/* ---------- FETCH USER DATA ---------- */
$user_id = $_SESSION['user_id'];

function formatDate($date) {
  if (empty($date)) return '-';

  $timestamp = strtotime($date);
  $oneYear = 31536000;

  if (time() - $timestamp < $oneYear) {
      return date("d M, H:i", $timestamp);
  } else {
      return date("d M Y", $timestamp);
  }
}

/* =========================================================
  CORRECT IMAGE ORIENTATION
  ========================================================= */

function fixImageOrientation($image, $fileTmp, $mime)
{
  /*
    * EXIF orientation is normally available for JPEG images.
    * PNG and WebP generally don't use JPEG-style EXIF
    * orientation in the same way.
    */
  if ($mime !== 'image/jpeg') {
    return $image;
  }

  if (!function_exists('exif_read_data')) {
    return $image;
  }

  $exif = @exif_read_data($fileTmp);

  if (!$exif || empty($exif['Orientation'])) {
    return $image;
  }

  $orientation = (int)$exif['Orientation'];

  switch ($orientation) {

      /* Normal */
      case 1:
        break;

      /* Flip horizontally */
      case 2:
          imageflip($image, IMG_FLIP_HORIZONTAL);
          break;

      /* Rotate 180° */
      case 3:
          $image = imagerotate($image, 180, 0);
          break;

      /* Flip vertically */
      case 4:
          imageflip($image, IMG_FLIP_VERTICAL);
          break;

      /* Flip horizontally + rotate 90° CCW */
      case 5:
          imageflip($image, IMG_FLIP_HORIZONTAL);
          $image = imagerotate($image, 90, 0);
          break;

      /* Rotate 90° CW */
      case 6:
          $image = imagerotate($image, -90, 0);
          break;

      /* Flip horizontally + rotate 90° CW */
      case 7:
          imageflip($image, IMG_FLIP_HORIZONTAL);
          $image = imagerotate($image, -90, 0);
          break;

      /* Rotate 90° CCW */
      case 8:
          $image = imagerotate($image, 90, 0);
          break;
  }

  return $image;
}

function formatToK($number) {

  if ($number >= 9950) {
    $k = $number / 1000;

    // round to nearest 0.1
    $k = round($k, 1);

    // remove .0
    if (floor($k) == $k) {
        return $k . "k";
    }

    return $k . "k";
  }

  return number_format($number);
}

function smartTitleCase(string $text): string
{
  // Normalize spacing & lowercase
  $text = strtolower(trim(preg_replace('/\s+/', ' ', $text)));

  // Capitalize words & hyphenated parts
  $text = preg_replace_callback('/\b[\w-]+\b/u', function ($match) {
      return implode('-', array_map(function ($part) {
          // Keep acronyms uppercase
          if (strlen($part) <= 3 && ctype_alpha($part)) {
              return strtoupper($part);
          }

          // Handle special brand casing
          $special = [
              'iphone' => 'iPhone',
              'ipad'   => 'iPad',
              'ipod'   => 'iPod',
              'macbook'=> 'MacBook',
              'airpods'=> 'AirPods',
              'ebay'   => 'eBay',
              'wifi'   => 'Wi-Fi'
          ];

          if (isset($special[$part])) {
              return $special[$part];
          }

          return ucfirst($part);
      }, explode('-', $match[0])));
  }, $text);

  return $text;
}

function generateImageDHash($filePath)
{
    $size = 8;

    $img = imagecreatefromstring(file_get_contents($filePath));

    $resized = imagecreatetruecolor($size + 1, $size);

    imagecopyresampled(
        $resized,
        $img,
        0,0,0,0,
        $size + 1,
        $size,
        imagesx($img),
        imagesy($img)
    );

    $hash = '';

    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {

            $left  = imagecolorat($resized, $x, $y);
            $right = imagecolorat($resized, $x+1, $y);

            $hash .= ($left > $right) ? '1' : '0';
        }
    }

    imagedestroy($img);
    imagedestroy($resized);

    return $hash;
}

// Fetch seller's data including county
$query = "
  SELECT 
    u.username,
    u.business_name,
    u.profile_image,
    county.name AS county_name
  FROM users u
  LEFT JOIN locations ward ON u.location_id = ward.location_id
  LEFT JOIN locations county ON ward.parent_id = county.location_id
  WHERE u.user_id = ?
  LIMIT 1
";
$stmt = $conn->prepare($query);

if (!$stmt) {
    die("System error.");
}

$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$username = "Not set";
$businessName = "Not set";
$profileImage = null;
$county = "Not Set"; // default

if ($result && $result->num_rows === 1) {
  $user = $result->fetch_assoc();

  if (!empty($user['username'])) {
    $username = $user['username'];
  }
  if (!empty($user['business_name'])) {
    $businessName = $user['business_name'];
  }
  $profileImage = $user['profile_image'] ?? null;
  $county = $user['county_name'] ?? $county; // use DB value if exists
}

$stmt->close();

/* ---------- SELLER QR LINK ---------- */
$shopUrl = "https://makethub.shop/marketDisplay.php?seller=" . $user_id;

/* ---------- QR IMAGE SOURCE ---------- */
$qrImageUrl = "https://api.qrserver.com/v1/create-qr-code/?size=500x500&data=" . urlencode($shopUrl);

function centerText($image, $size, $angle, $y, $color, $font, $text) {
  $box = imagettfbbox($size, $angle, $font, $text);
  $textWidth = $box[2] - $box[0];
  $x = (imagesx($image) - $textWidth) / 2;
  imagettftext($image, $size, $angle, $x, $y, $color, $font, $text);
}

function drawGoldGradientText($image, $size, $angle, $x, $y, $text, $font)
{
  // Gold gradient shades (dark → bright)
  $colors = [
    imagecolorallocate($image, 184, 134, 11),  // dark gold
    imagecolorallocate($image, 218, 165, 32),  // goldenrod
    imagecolorallocate($image, 255, 193, 7),   // your gold
    imagecolorallocate($image, 255, 215, 0),   // bright gold
  ];

  // slight offsets to simulate glow + gradient depth
  $offsets = [
    [-1, 0],
    [0, -1],
    [1, 0],
    [0, 1],
  ];

  foreach ($colors as $index => $color) {
    $ox = $offsets[$index % count($offsets)][0];
    $oy = $offsets[$index % count($offsets)][1];

    imagettftext($image, $size, $angle, $x + $ox, $y + $oy, $color, $font, $text);
  }
}

/* ---------- QR STICKER DOWNLOAD ---------- */
if (isset($_GET['download_qr'])) {

  while (ob_get_level()) {
    ob_end_clean();
  }
  header("Content-Type: image/png");
  header("Content-Disposition: attachment; filename=makethub_qr_" . $user_id . ".png");

  /* ✅ FIX 1: MATCH CANVAS SIZE */
  $width = 991;
  $height = 1236;

  $image = imagecreatetruecolor($width, $height);

  // Colors
  $black = imagecolorallocate($image, 0, 0, 0);
  $white = imagecolorallocate($image, 255, 255, 255);
  $gold  = imagecolorallocate($image, 255, 193, 7);

  imagefill($image, 0, 0, $black);

  /* ---------- LOAD QR ---------- */
  $qrData = file_get_contents($qrImageUrl);
  if ($qrData === false) die("Failed to load QR code.");

  $qr = imagecreatefromstring($qrData);
  if ($qr === false) die("Invalid QR image data.");

  /* ✅ FIX 2: CREATE THICK WHITE FRAME LIKE IMAGE 1 */
  $qrBoxSize = 560;
  $qrInnerSize = 440;
  $qrPadding = ($qrBoxSize - $qrInnerSize) / 2;

  $qrBox = imagecreatetruecolor($qrBoxSize, $qrBoxSize);
  imagefill($qrBox, 0, 0, $white);

  imagecopyresampled(
    $qrBox,
    $qr,
    $qrPadding,
    $qrPadding,
    0,
    0,
    $qrInnerSize,
    $qrInnerSize,
    imagesx($qr),
    imagesy($qr)
  );

  /* ✅ FIX 3: PERFECT CENTER + LOWER POSITION */
  $qrX = ($width - $qrBoxSize) / 2;
  $qrY = 320;

  imagecopy($image, $qrBox, $qrX, $qrY, 0, 0, $qrBoxSize, $qrBoxSize);

  /* ---------- FONTS ---------- */
  $fontBold = __DIR__ . '/fonts/impact.ttf';
  $fontScript = __DIR__ . '/fonts/GreatVibes-Regular.ttf';
  $fontShop = __DIR__ . '/fonts/calibri.ttf';

  if (!file_exists($fontBold) || !file_exists($fontScript) || !file_exists($fontShop)) {
    die("Font file missing.");
  }

  /* ✅ FIX 4: CENTER ALL TEXT */

  centerText($image, 60, 0, 140, $white, $fontBold, "FOLLOW MY SHOP");
  centerText($image, 80, 0, 250, $gold, $fontScript, "Scan Me:");

  /* ---------- LOGO + SHOP NAME (CENTERED + ALIGN-ITEMS CENTER) ---------- */

  $shopName = strtoupper($businessName);
  $fontSize = 45;

  // Measure text box
  $box = imagettfbbox($fontSize, 0, $fontShop, $shopName);
  $textWidth  = $box[2] - $box[0];
  $textHeight = $box[1] - $box[7]; // correct height

  // Logo setup
  $logoPath = __DIR__ . '/Images/Makethub Logo.png';
  $logoSize = 90;
  $gap = 20;

  // Total width (for horizontal centering)
  $totalWidth = $logoSize + $gap + $textWidth;
  $startX = ($width - $totalWidth) / 2;

  // ---- ALIGN-ITEMS CENTER LOGIC ----
  $centerY = $qrY + $qrBoxSize + 80; // vertical center line

  // Logo position (centered vertically)
  $logoX = $startX;
  $logoY = $centerY - ($logoSize / 2);

  // Text position (baseline adjusted to center)
  $textX = $startX + $logoSize + $gap;
  $textY = $centerY + ($textHeight / 2);

  // Draw logo
  if (file_exists($logoPath)) {
      $logoData = file_get_contents($logoPath);
      $logo = @imagecreatefromstring($logoData);

      if ($logo !== false) {
        imagecopyresampled(
          $image,
          $logo,
          $logoX,
          $logoY,
          0,
          0,
          $logoSize,
          $logoSize,
          imagesx($logo),
          imagesy($logo)
        );
        imagedestroy($logo);
      }
  }

  // Draw text
  imagettftext($image, $fontSize, 0, $textX, $textY, $white, $fontShop, $shopName);

  /* ---------- OUTPUT ---------- */
  imagepng($image);
  imagedestroy($image);
  imagedestroy($qr);
  imagedestroy($qrBox);
  exit();
}

/* FETCH SELLERS SUBSCRIPTION STATUS */
$stmt = $conn->prepare("
    SELECT
        subscription_status,
        subscription_started_at,
        subscription_expires_at,
        economic_period_count
    FROM users
    WHERE user_id = ?
    LIMIT 1
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$subscription =
    $stmt->get_result()->fetch_assoc();

$stmt->close();

/* Calculate Battery Percentage */
$batteryPercent = 0;
$daysRemaining = 0;

if (
    !empty($subscription['subscription_started_at']) &&
    !empty($subscription['subscription_expires_at'])
) {

    $start =
        strtotime(
            $subscription['subscription_started_at']
        );

    $end =
        strtotime(
            $subscription['subscription_expires_at']
        );

    $now = time();

    $totalSeconds =
        $end - $start;

    $remainingSeconds =
        max(
            0,
            $end - $now
        );

    if ($totalSeconds > 0) {

        $batteryPercent =
            round(
                ($remainingSeconds / $totalSeconds) * 100
            );

    }

    $daysRemaining =
        ceil(
            $remainingSeconds / 86400
        );
}

/* ---------- SUBSCRIPTION STATUS ---------- */

$subStmt = $conn->prepare(
    "SELECT subscription_expires_at
     FROM users
     WHERE user_id = ?
     LIMIT 1"
);

$subStmt->bind_param(
    "i",
    $_SESSION['user_id']
);

$subStmt->execute();

$subStmt->bind_result(
    $expiresAt
);

$subStmt->fetch();

$subStmt->close();

$isExpired = true;

if (!empty($expiresAt)) {

    $isExpired =
        strtotime($expiresAt) <= time();

}

$hasActiveBattery = !$isExpired;

/* =========================================================
   POS CHECKOUT
   ========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    $_POST['action'] === 'checkout_sale'
) {
    $subscriptionCheck =
        $conn->prepare("
            SELECT
                subscription_expires_at
            FROM users
            WHERE user_id = ?
            LIMIT 1
        ");

    $subscriptionCheck->bind_param(
        "i",
        $user_id
    );

    $subscriptionCheck->execute();

    $subscriptionCheckResult =
        $subscriptionCheck
        ->get_result()
        ->fetch_assoc();

    $subscriptionCheck->close();

    if (
        empty(
            $subscriptionCheckResult[
                'subscription_expires_at'
            ]
        ) ||

        strtotime(
            $subscriptionCheckResult[
                'subscription_expires_at'
            ]
        ) <= time()
    ) {

        echo json_encode([
            'success' => false,
            'message' =>
                'Store battery is empty. Please recharge your subscription.'
        ]);

        exit();
    }

    /*
     * Return JSON because the request is sent
     * from general.js.
     */
    header('Content-Type: application/json; charset=utf-8');

    /*
     * Never allow a checkout request to use
     * another seller's products.
     */
    $sellerId = (int)$user_id;

    /*
     * Payment method.
     */
    $paymentMethod = $_POST['payment_method'] ?? '';

    $allowedPaymentMethods = [
        'cash',
        'mpesa'
    ];

    if (!in_array($paymentMethod, $allowedPaymentMethods, true)) {

        echo json_encode([
            'success' => false,
            'message' => 'Please select a valid payment method.'
        ]);

        exit();
    }

    /*
     * Cart sent from JavaScript.
     */
    $cartJson = $_POST['cart'] ?? '';

    if ($cartJson === '') {

        echo json_encode([
            'success' => false,
            'message' => 'Checkout list is empty.'
        ]);

        exit();
    }

    $cart = json_decode(
        $cartJson,
        true
    );

    if (
        !is_array($cart) ||
        empty($cart)
    ) {

        echo json_encode([
            'success' => false,
            'message' => 'Checkout list is empty.'
        ]);

        exit();
    }

    /*
     * Validate cart items.
     */
    $cleanCart = [];

    foreach ($cart as $item) {

        if (!is_array($item)) {
            continue;
        }

        $productId = isset($item['id'])
            ? (int)$item['id']
            : 0;

        $quantity = isset($item['quantity'])
            ? (float)$item['quantity']
            : 0;

        if (
            $productId <= 0 ||
            $quantity <= 0
        ) {

            echo json_encode([
                'success' => false,
                'message' => 'Invalid product or quantity detected.'
            ]);

            exit();
        }

        /*
         * Keep measured products to quarter
         * increments.
         */
        $quantity =
            round($quantity * 4) / 4;

        $cleanCart[] = [
            'id' => $productId,
            'quantity' => $quantity
        ];
    }

    if (empty($cleanCart)) {

        echo json_encode([
            'success' => false,
            'message' => 'No valid products were found.'
        ]);

        exit();
    }

    /*
     * =====================================================
     * START DATABASE TRANSACTION
     * =====================================================
     */

    $conn->begin_transaction();

    try {

        $totalAmount = 0;

        $verifiedItems = [];

        /*
         * We lock every product row while checking
         * stock.
         *
         * This is important because the UI stock is
         * only temporary.
         *
         * The database is the final authority.
         */
        $productStmt = $conn->prepare("
            SELECT
                product_id,
                user_id,
                product_name,
                selling_price,
                stock_quantity,
                unit
            FROM productservicesrentals
            WHERE product_id = ?
              AND user_id = ?
            LIMIT 1
            FOR UPDATE
        ");

        if (!$productStmt) {
            throw new Exception(
                "Could not prepare product verification."
            );
        }

        foreach ($cleanCart as $item) {

            $productId =
                $item['id'];

            $requestedQuantity =
                $item['quantity'];

            $productStmt->bind_param(
                "ii",
                $productId,
                $sellerId
            );

            $productStmt->execute();

            $result =
                $productStmt->get_result();

            $product =
                $result->fetch_assoc();

            if (!$product) {

                throw new Exception(
                    "Product ID {$productId} was not found in your store."
                );
            }

            $databaseStock =
                (float)$product['stock_quantity'];

            /*
             * FINAL DATABASE STOCK CHECK.
             */
            if (
                $requestedQuantity >
                $databaseStock
            ) {

                throw new Exception(
                    "Not enough stock for " .
                    $product['product_name'] .
                    ". Available: " .
                    $databaseStock .
                    "."
                );
            }

            $price =
                (float)$product['selling_price'];

            $subtotal =
                $requestedQuantity *
                $price;

            $totalAmount +=
                $subtotal;

            $verifiedItems[] = [
                'product_id' =>
                    $productId,

                'product_name' =>
                    $product['product_name'],

                'quantity' =>
                    $requestedQuantity,

                'price' =>
                    $price,

                'subtotal' =>
                    $subtotal,

                'stock' =>
                    $databaseStock,

                'unit' =>
                    $product['unit']
            ];
        }

        $productStmt->close();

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



        /*
         * =================================================
         * CREATE ORDER
         * =================================================
         *
        * buyer_id = NULL
        * customer_name = Customer
        *
        * payment_method = cash/mpesa
        */

        $orderStmt = $conn->prepare("
            INSERT INTO orders
            (
              order_code,
              buyer_id,
              total_amount,
              payment_method
            )
            VALUES
            (
              ?,
              NULL,
              ?,
              ?
            )
        ");

        if (!$orderStmt) {
            throw new Exception(
                "Could not prepare order creation."
            );
        }

        $orderStmt->bind_param(
            "sds",
            $orderCode,
            $totalAmount,
            $paymentMethod
        );

        if (!$orderStmt->execute()) {

            throw new Exception(
              "Could not create the sale order."
            );
        }

        $orderId =
            $conn->insert_id;

        $orderStmt->close();

        /*
         * =================================================
         * INSERT ORDER ITEMS
         * =================================================
         */

        $itemStmt = $conn->prepare("
            INSERT INTO order_items
            (
                order_id,
                product_id,
                seller_id,
                quantity,
                price,
                subtotal,
                order_status,
                payment_status,
                shipped_at,
                delivered_at
            )
            VALUES
            (
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                'delivered',
                'paid',
                NOW(),
                NOW()
            )
        ");

        if (!$itemStmt) {
            throw new Exception(
                "Could not prepare order items."
            );
        }

        /*
         * =================================================
         * UPDATE DATABASE STOCK
         * =================================================
         */

        $stockStmt = $conn->prepare("
            UPDATE productservicesrentals
            SET
                stock_quantity =
                    stock_quantity - ?,
                updated_at = NOW()
            WHERE product_id = ?
              AND user_id = ?
              AND stock_quantity >= ?
        ");

        if (!$stockStmt) {
            throw new Exception(
                "Could not prepare stock update."
            );
        }

        foreach ($verifiedItems as $item) {

            $productId =
                $item['product_id'];

            $quantity = (float)$item['quantity'];

            $price =
                $item['price'];

            $subtotal =
                $item['subtotal'];

            /*
             * Insert order item.
             */
            $itemStmt->bind_param(
                "iiiddd",
                $orderId,
                $productId,
                $sellerId,
                $quantity,
                $price,
                $subtotal
            );

            if (!$itemStmt->execute()) {

                throw new Exception(
                    "Could not save " .
                    $item['product_name'] .
                    " to the order."
                );
            }

            /*
             * Permanently subtract stock.
             */
            $stockStmt->bind_param(
                "diid",
                $quantity,
                $productId,
                $sellerId,
                $quantity
            );

            if (!$stockStmt->execute()) {

                throw new Exception(
                    "Could not update stock for " .
                    $item['product_name'] .
                    "."
                );
            }

            /*
             * This should always be exactly 1 because
             * the row was locked and verified above.
             */
            if ($stockStmt->affected_rows !== 1) {

                throw new Exception(
                    "Stock changed while processing " .
                    $item['product_name'] .
                    ". Please try checkout again."
                );
            }
        }

        $itemStmt->close();
        $stockStmt->close();

        /*
         * =================================================
         * EVERYTHING SUCCEEDED
         * =================================================
         */

        $conn->commit();

        echo json_encode([
            'success' => true,
            'order_id' => $orderId,
            'order_code' => $orderCode,
            'total' => $totalAmount,
            'payment_method' => $paymentMethod,
            'message' => 'Sale completed successfully.'
        ]);

        exit();

    } catch (Throwable $e) {

        /*
         * Anything that failed is completely rolled back.
         *
         * This prevents situations where:
         *
         * order created
         * but stock not updated
         *
         * OR
         *
         * stock updated
         * but order item not created.
         */
        $conn->rollback();

        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);

        exit();
    }
}

/* =========================================================
   DELETE SELLER ORDER
   RESTORE STOCK
   ========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    $_POST['action'] === 'delete_order'
) {

    header('Content-Type: application/json; charset=utf-8');

    $sellerId = (int)$user_id;

    $orderId = isset($_POST['order_id'])
        ? (int)$_POST['order_id']
        : 0;

    if ($sellerId <= 0) {

        echo json_encode([
            'success' => false,
            'message' => 'Your seller session is invalid.'
        ]);

        exit();
    }

    if ($orderId <= 0) {

        echo json_encode([
            'success' => false,
            'message' => 'Invalid order selected.'
        ]);

        exit();
    }


    /* =====================================================
       START TRANSACTION
       ===================================================== */

    $conn->begin_transaction();


    try {

        /* =================================================
           1. VERIFY ORDER BELONGS TO THIS SELLER

           We also lock the order items so that another
           operation cannot modify them while deleting.
           ================================================= */

        $orderStmt = $conn->prepare("
            SELECT
                oi.item_id,
                oi.order_id,
                oi.product_id,
                oi.seller_id,
                oi.quantity,
                p.product_name,
                p.stock_quantity

            FROM order_items oi

            INNER JOIN productservicesrentals p
                ON p.product_id = oi.product_id
               AND p.user_id = oi.seller_id

            WHERE oi.order_id = ?
              AND oi.seller_id = ?

            FOR UPDATE
        ");


        if (!$orderStmt) {

            throw new Exception(
                'Could not prepare order verification.'
            );
        }


        $orderStmt->bind_param(
            "ii",
            $orderId,
            $sellerId
        );


        if (!$orderStmt->execute()) {

            throw new Exception(
                'Could not verify the selected order.'
            );
        }


        $result =
            $orderStmt->get_result();


        $orderItems = [];


        while ($row = $result->fetch_assoc()) {

            $orderItems[] = $row;
        }


        $orderStmt->close();


        /* =================================================
           ORDER NOT FOUND
           ================================================= */

        if (empty($orderItems)) {

            throw new Exception(
                'Order not found or it does not belong to your store.'
            );
        }


        /* =================================================
           2. RESTORE STOCK FOR EVERY PRODUCT
           ================================================= */

        $stockStmt = $conn->prepare("
            UPDATE productservicesrentals

            SET
                stock_quantity =
                    stock_quantity + ?,

                updated_at = NOW()

            WHERE product_id = ?
              AND user_id = ?
        ");


        if (!$stockStmt) {

            throw new Exception(
                'Could not prepare stock restoration.'
            );
        }


        foreach ($orderItems as $item) {

            $productId =
                (int)$item['product_id'];

            $quantity =
                (float)$item['quantity'];


            if (
                $productId <= 0 ||
                $quantity <= 0
            ) {

                throw new Exception(
                    'Invalid product quantity found in this order.'
                );
            }


            $stockStmt->bind_param(
                "dii",
                $quantity,
                $productId,
                $sellerId
            );


            if (!$stockStmt->execute()) {

                throw new Exception(
                    'Could not restore stock for ' .
                    $item['product_name'] .
                    '.'
                );
            }


            /*
             * Exactly one product row must have been updated.
             */

            if ($stockStmt->affected_rows !== 1) {

                throw new Exception(
                    'Could not restore stock for ' .
                    $item['product_name'] .
                    '.'
                );
            }
        }


        $stockStmt->close();


        /* =================================================
           3. DELETE ORDER ITEMS
           ================================================= */

        $deleteItemsStmt = $conn->prepare("
            DELETE FROM order_items
            WHERE order_id = ?
              AND seller_id = ?
        ");


        if (!$deleteItemsStmt) {

            throw new Exception(
                'Could not prepare order item deletion.'
            );
        }


        $deleteItemsStmt->bind_param(
            "ii",
            $orderId,
            $sellerId
        );


        if (!$deleteItemsStmt->execute()) {

            throw new Exception(
                'Could not delete the order items.'
            );
        }


        $deleteItemsStmt->close();


        /* =================================================
           4. DELETE THE ORDER
           ================================================= */

        $deleteOrderStmt = $conn->prepare("
            DELETE FROM orders
            WHERE order_id = ?
        ");


        if (!$deleteOrderStmt) {

            throw new Exception(
                'Could not prepare order deletion.'
            );
        }


        $deleteOrderStmt->bind_param(
            "i",
            $orderId
        );


        if (!$deleteOrderStmt->execute()) {

            throw new Exception(
                'Could not delete the order.'
            );
        }


        if ($deleteOrderStmt->affected_rows !== 1) {

            throw new Exception(
                'The order could not be deleted.'
            );
        }


        $deleteOrderStmt->close();


        /* =================================================
           EVERYTHING SUCCEEDED
           ================================================= */

        $conn->commit();


        echo json_encode([
            'success' => true,
            'order_id' => $orderId,
            'message' =>
                'Order deleted and stock restored successfully.'
        ]);

        exit();


    } catch (Throwable $e) {

        /*
         * Nothing is permanently changed if anything
         * above fails.
         */

        $conn->rollback();


        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);

        exit();
    }
}

/* ---------- DELETE PRODUCT ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_product_id'])) {
    $deleteId = intval($_POST['delete_product_id']);

    // Verify product belongs to current seller
    $stmt = $conn->prepare("SELECT image_path FROM productservicesrentals WHERE product_id = ? AND user_id = ?");
    $stmt->bind_param("ii", $deleteId, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows === 1) {
        $product = $result->fetch_assoc();

        // Delete image file if exists
        if (!empty($product['image_path']) && file_exists($product['image_path'])) {
            unlink($product['image_path']);
        }

        // Delete product from DB
        $stmtDel = $conn->prepare("DELETE FROM productservicesrentals WHERE product_id = ? AND user_id = ?");
        $stmtDel->bind_param("ii", $deleteId, $user_id);
        if ($stmtDel->execute()) {
            $success = "Product deleted successfully!";
        } else {
            $error = "Failed to delete product. Please try again.";
        }
        $stmtDel->close();
    } else {
        $error = "Product not found or not owned by you.";
    }

    $stmt->close();
}

/* =========================================================
   FETCH SELLER PRODUCTS + CUSTOM CATEGORY INFORMATION
   ========================================================= */

$products = [];

$stmt = $conn->prepare("
    SELECT
        p.product_id,
        p.product_name,
        p.category,

        p.custom_category_id,
        p.custom_subcategory_id,

        p.buying_price,
        p.selling_price,
        p.stock_quantity,
        p.unit,
        p.image_path,

        /* PRODUCT REPRESENTATION */
        p.representation,
        p.product_color,
        p.product_shape,

        /* CUSTOM GROUP */
        cg.name AS custom_group_name,
        cg.parent_id AS custom_group_parent_id,

        /* SUB GROUP */
        sg.name AS sub_group_name,
        sg.parent_id AS sub_group_parent_id

    FROM productservicesrentals p

    LEFT JOIN custom_categories cg
        ON p.custom_category_id = cg.custom_category_id

    LEFT JOIN custom_categories sg
        ON p.custom_subcategory_id = sg.custom_category_id

    WHERE p.user_id = ?

    ORDER BY p.created_at DESC
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
}

$stmt->close();

/* =========================================================
  FETCH SELLER CUSTOM CATEGORIES
========================================================= */

$customCategories = [];

$stmt = $conn->prepare("
  SELECT
      custom_category_id,
      company_category,
      name,
      parent_id
  FROM custom_categories
  WHERE user_id = ?
  ORDER BY name ASC
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result) {

  while ($row = $result->fetch_assoc()) {

      $customCategories[] = $row;

  }

}

$stmt->close();


/* =========================================================
  PREPARE CATEGORY DATA FOR JAVASCRIPT
========================================================= */

$categoryJson = json_encode(
  $customCategories,
  JSON_HEX_TAG |
  JSON_HEX_APOS |
  JSON_HEX_AMP |
  JSON_HEX_QUOT
);

$productJson = json_encode(
  $products,
  JSON_HEX_TAG |
  JSON_HEX_APOS |
  JSON_HEX_AMP |
  JSON_HEX_QUOT
);


/* =========================================================
   HANDLE DELETE SUBGROUP
   - Verify subgroup belongs to the logged-in seller
   - Reset products assigned to the subgroup
   - Delete the subgroup
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['delete_sub_group'])
) {
    header('Content-Type: application/json; charset=utf-8');

    $subGroupId = isset($_POST['subgroup_id'])
        ? (int) $_POST['subgroup_id']
        : 0;

    if ($subGroupId <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Invalid subgroup selected.'
        ]);
        exit;
    }

    try {
        $conn->begin_transaction();

        /* =============================================
           VERIFY SUBGROUP OWNERSHIP
        ============================================= */

        $check = $conn->prepare("
            SELECT custom_category_id
            FROM custom_categories
            WHERE custom_category_id = ?
              AND user_id = ?
              AND parent_id IS NOT NULL
              AND parent_id > 0
            LIMIT 1
        ");

        if (!$check) {
            throw new Exception($conn->error);
        }

        $check->bind_param("ii", $subGroupId, $user_id);
        $check->execute();

        $result = $check->get_result();
        $subGroupExists = $result->num_rows > 0;

        $check->close();

        if (!$subGroupExists) {
            throw new Exception(
                'Subgroup not found or you do not have permission to delete it.'
            );
        }

        /* =============================================
           RESET PRODUCTS ASSIGNED TO THIS SUBGROUP

           Keep custom_category_id unchanged.
           Only clear custom_subcategory_id.
        ============================================= */

        $update = $conn->prepare("
            UPDATE productservicesrentals
            SET custom_subcategory_id = NULL
            WHERE custom_subcategory_id = ?
              AND user_id = ?
        ");

        if (!$update) {
            throw new Exception($conn->error);
        }

        $update->bind_param("ii", $subGroupId, $user_id);

        if (!$update->execute()) {
            throw new Exception($update->error);
        }

        $affectedProducts = $update->affected_rows;
        $update->close();

        /* =============================================
           DELETE THE SUBGROUP
        ============================================= */

        $delete = $conn->prepare("
            DELETE FROM custom_categories
            WHERE custom_category_id = ?
              AND user_id = ?
              AND parent_id IS NOT NULL
              AND parent_id > 0
            LIMIT 1
        ");

        if (!$delete) {
            throw new Exception($conn->error);
        }

        $delete->bind_param("ii", $subGroupId, $user_id);

        if (!$delete->execute()) {
            throw new Exception($delete->error);
        }

        if ($delete->affected_rows !== 1) {
            $delete->close();
            throw new Exception('Failed to delete the subgroup.');
        }

        $delete->close();

        /* =============================================
           COMMIT BOTH CHANGES
        ============================================= */

        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => 'Subgroup deleted successfully.',
            'subgroup_id' => $subGroupId,
            'products_reset' => $affectedProducts
        ]);

        exit;

    } catch (Throwable $e) {

        $conn->rollback();

        error_log('Subgroup deletion error: ' . $e->getMessage());

        echo json_encode([
            'success' => false,
            'message' => 'Unable to delete the subgroup. Please try again.'
        ]);

        exit;
    }
}


/* =========================================================
  HANDLE MOVE PRODUCT TO SUB GROUP
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['move_product'])
) {

    header(
        'Content-Type: application/json; charset=utf-8'
    );


    $productId =
        isset($_POST['product_id'])
            ? (int) $_POST['product_id']
            : 0;


    $targetCategoryId =
        isset($_POST['target_category_id'])
            ? (int) $_POST['target_category_id']
            : 0;


    /* =====================================================
       BASIC VALIDATION
    ===================================================== */

    if (
        $productId <= 0 ||
        $targetCategoryId <= 0
    ) {

        echo json_encode([
            'success' => false,
            'message' => 'Invalid product or sub group.'
        ]);

        exit;

    }


    /* =====================================================
       VERIFY PRODUCT BELONGS TO THIS SELLER
    ===================================================== */

    $checkProduct =
        $conn->prepare("
            SELECT
                product_id,
                category,
                custom_category_id,
                custom_subcategory_id
            FROM productservicesrentals
            WHERE product_id = ?
              AND user_id = ?
            LIMIT 1
        ");


    if (!$checkProduct) {

        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $conn->error
        ]);

        exit;

    }


    $checkProduct->bind_param(
        "ii",
        $productId,
        $user_id
    );


    $checkProduct->execute();


    $productResult =
        $checkProduct->get_result();


    if ($productResult->num_rows === 0) {

        $checkProduct->close();

        echo json_encode([
            'success' => false,
            'message' => 'Product not found.'
        ]);

        exit;

    }


    $productRow =
        $productResult->fetch_assoc();


    $checkProduct->close();


    /* =====================================================
       PRODUCT COMPANY CATEGORY
    ===================================================== */

    $companyCategory =
        trim(
            $productRow['category']
        );


    /* =====================================================
       FIND PRODUCT'S ROOT CUSTOM GROUP
       
       Example:
       
       Drinks
          ↓
       Juices
          ↓
       Product
       
       OR
       
       Drinks
          ↓
       Sodas
          ↓
       Product
       
       In both cases, root = Drinks.
    ===================================================== */

    $rootCategoryId =
        (int) $productRow['custom_category_id'];

    if ($rootCategoryId <= 0) {

        echo json_encode([
            'success' => false,
            'message' => 'Product does not belong to a custom group.'
        ]);

        exit;
    }


    /* =====================================================
       VERIFY TARGET SUBGROUP
       
       The target must:
       
       1. Belong to this seller
       2. Belong to the product's company category
       3. Be a DIRECT subgroup of the ROOT GROUP
    ===================================================== */

    $checkTarget =
        $conn->prepare("
            SELECT
                custom_category_id,
                name,
                parent_id
            FROM custom_categories
            WHERE custom_category_id = ?
              AND user_id = ?
              AND company_category = ?
              AND parent_id = ?
            LIMIT 1
        ");


    if (!$checkTarget) {

        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $conn->error
        ]);

        exit;

    }


    $checkTarget->bind_param(
        "iisi",
        $targetCategoryId,
        $user_id,
        $companyCategory,
        $rootCategoryId
    );


    $checkTarget->execute();


    $targetResult =
        $checkTarget->get_result();


    if ($targetResult->num_rows === 0) {

        $checkTarget->close();

        echo json_encode([
            'success' => false,
            'message' =>
                'The selected sub group does not belong to the product\'s current custom group.'
        ]);

        exit;

    }


    $targetRow =
        $targetResult->fetch_assoc();


    $checkTarget->close();


    /* =====================================================
    UPDATE PRODUCT

    KEEP:
    custom_category_id = root custom group

    UPDATE:
    custom_subcategory_id = selected subgroup
    ===================================================== */

    $updateProduct =
        $conn->prepare("
            UPDATE productservicesrentals
            SET
                custom_category_id = ?,
                custom_subcategory_id = ?
            WHERE product_id = ?
            AND user_id = ?
            LIMIT 1
        ");


    if (!$updateProduct) {

        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $conn->error
        ]);

        exit;

    }


    $updateProduct->bind_param(
        "iiii",
        $rootCategoryId,
        $targetCategoryId,
        $productId,
        $user_id
    );


    if (!$updateProduct->execute()) {

        $error =
            $updateProduct->error;

        $updateProduct->close();

        echo json_encode([
            'success' => false,
            'message' =>
                'Failed to move product: ' . $error
        ]);

        exit;

    }


    $updateProduct->close();


    /* =====================================================
       SUCCESS
    ===================================================== */

    echo json_encode([
        'success' => true,
        'message' => 'Product moved successfully.',
        'product_id' => $productId,
        'category_id' => $targetCategoryId,
        'category_name' => $targetRow['name']
    ]);

    exit;
}

/* =========================================================
  HANDLE ADD SUB GROUP
========================================================= */

if (
  $_SERVER['REQUEST_METHOD'] === 'POST' &&
  isset($_POST['add_sub_group'])
) {

  header('Content-Type: application/json; charset=utf-8');

  $subGroupName = trim(
      $_POST['subgroup'] ?? ''
  );

  $companyCategory = trim(
      $_POST['company_category'] ?? ''
  );

  $parentId = isset($_POST['parent_id'])
      ? (int) $_POST['parent_id']
      : 0;


    /* =====================================================
      VALIDATION
    ===================================================== */

    if ($subGroupName === '') {

      echo json_encode([
          'success' => false,
          'message' => 'Please enter a sub group name!'
      ]);

      exit;
    }


    /* =====================================================
      MAXIMUM 25 CHARACTERS
    ===================================================== */

    if (mb_strlen($subGroupName, 'UTF-8') > 25) {

      echo json_encode([
          'success' => false,
          'message' => 'Sub group name must not be more than 25 characters!'
      ]);

      exit;
    }


    /* =====================================================
      MAXIMUM 2 WORDS
    ===================================================== */

    $wordCount =
      preg_match_all(
          '/\S+/u',
          $subGroupName,
          $matches
      );


    if ($wordCount > 2) {

      echo json_encode([
          'success' => false,
          'message' => 'Sub group name must not contain more than 2 words!'
      ]);

      exit;
    }


    /* =====================================================
      NO SPECIAL CHARACTERS
    ===================================================== */

    /*
    * Allows:
    * - Letters
    * - Numbers
    * - Spaces
    *
    * Does NOT allow:
    * - @
    * - #
    * - $
    * - %
    * - &
    * - /
    * - \
    * - .
    * - ,
    * - !
    * - etc.
    *
    * Unicode letters are allowed.
    */

    if (!preg_match('/^[\p{L}\p{N} ]+$/u', $subGroupName)) {

      echo json_encode([
          'success' => false,
          'message' => 'Sub group name must contain only letters, numbers and spaces!'
      ]);

      exit;
    }


    /* =====================================================
      COMPANY CATEGORY REQUIRED
    ===================================================== */

    if ($companyCategory === '') {

      echo json_encode([
          'success' => false,
          'message' => 'Please select a company category first!'
      ]);

      exit;
    }


    /* =====================================================
      PARENT CUSTOM GROUP REQUIRED
    ===================================================== */

    if ($parentId <= 0) {

      echo json_encode([
          'success' => false,
          'message' => 'Please select a custom group first!'
      ]);

      exit;
    }


    /* =====================================================
      SMART TITLE CASE
    ===================================================== */

    $subGroupName =
      smartTitleCase($subGroupName);


  /* =====================================================
      VERIFY PARENT
  ===================================================== */

  $checkParent = $conn->prepare("
      SELECT custom_category_id
      FROM custom_categories
      WHERE custom_category_id = ?
        AND user_id = ?
        AND company_category = ?
        AND (
              parent_id IS NULL
              OR parent_id = 0
            )
      LIMIT 1
  ");


  if (!$checkParent) {

      echo json_encode([
          'success' => false,
          'message' => 'Database error: ' . $conn->error
      ]);

      exit;
  }


  $checkParent->bind_param(
      "iis",
      $parentId,
      $user_id,
      $companyCategory
  );


  $checkParent->execute();


  $parentResult =
      $checkParent->get_result();


  if ($parentResult->num_rows === 0) {

      $checkParent->close();

      echo json_encode([
          'success' => false,
          'message' => 'The selected custom group is invalid!'
      ]);

      exit;
  }


  $checkParent->close();


  /* =====================================================
      CHECK DUPLICATE SUB GROUP
  ===================================================== */

  $checkSubGroup = $conn->prepare("
      SELECT custom_category_id
      FROM custom_categories
      WHERE user_id = ?
        AND company_category = ?
        AND parent_id = ?
        AND LOWER(name) = LOWER(?)
      LIMIT 1
  ");


  if (!$checkSubGroup) {

      echo json_encode([
          'success' => false,
          'message' => 'Database error: ' . $conn->error
      ]);

      exit;
  }


  $checkSubGroup->bind_param(
      "isis",
      $user_id,
      $companyCategory,
      $parentId,
      $subGroupName
  );


  $checkSubGroup->execute();


  $subResult =
      $checkSubGroup->get_result();


  if ($subResult->num_rows > 0) {

      $checkSubGroup->close();

      echo json_encode([
          'success' => false,
          'message' => 'This custom group name already exists!'
      ]);

      exit;
  }


  $checkSubGroup->close();


  /* =====================================================
      INSERT
  ===================================================== */

  $insertSubGroup = $conn->prepare("
      INSERT INTO custom_categories
      (
          user_id,
          company_category,
          name,
          parent_id
      )
      VALUES
      (?, ?, ?, ?)
  ");


  if (!$insertSubGroup) {

      echo json_encode([
          'success' => false,
          'message' => 'Database error: ' . $conn->error
      ]);

      exit;
  }


  $insertSubGroup->bind_param(
      "issi",
      $user_id,
      $companyCategory,
      $subGroupName,
      $parentId
  );


  if (!$insertSubGroup->execute()) {

      $errorMessage =
          $insertSubGroup->error;

      $insertSubGroup->close();

      echo json_encode([
          'success' => false,
          'message' =>
              'Failed to add sub group: ' .
              $errorMessage
      ]);

      exit;
  }


  $newSubGroupId =
      $insertSubGroup->insert_id;


  $insertSubGroup->close();
    /* =====================================================
    SUCCESS
    ===================================================== */

    echo json_encode([
        'success' => true,
        'message' => 'Sub group added successfully!',
        'id' => $newSubGroupId,
        'name' => $subGroupName
    ]);

    exit;
}

/* ---------- FORMAT BUSINESS NAME ---------- */
$businessName = trim($businessName);

/* ---------- ALL CAPS BUSINESS NAME ---------- */
$formattedBusinessName = strtoupper($businessName);

/* ---------- PROFILE LETTER ---------- */
$profileLetter = strtoupper(substr($formattedBusinessName, 0, 1));

/* ---------- SAFE OUTPUT ---------- */
$safeBusinessName = htmlspecialchars(
    $formattedBusinessName,
    ENT_QUOTES,
    'UTF-8'
);

$safeLetter = htmlspecialchars(
    $profileLetter,
    ENT_QUOTES,
    'UTF-8'
);

$safeLetter = htmlspecialchars(
    $profileLetter,
    ENT_QUOTES,
    'UTF-8'
);

$defaultAvatar = "Images/Makethub Logo.png";

if (!empty($profileImage) && file_exists($profileImage)) {
    $safeProfileImage = htmlspecialchars($profileImage, ENT_QUOTES, 'UTF-8');
} else {
    $safeProfileImage = $defaultAvatar;
}

$error = "";
$success = "";

$productName = '';
$category    = '';

$customCategoryId = null;
$saleType = '';
$unit      = '';
$buyingPrice       = '';
$sellingPrice       = '';
$stock       = '';
// Product representation
$representation = 'image';
$productColor = '';
$productShape = '';

// =====================================================
// PRODUCT REPRESENTATION
// =====================================================

$representation = trim($_POST['representation'] ?? '');

$productColor = strtoupper(
    trim($_POST['product_color'] ?? '')
);

$productShape = trim(
    $_POST['product_shape'] ?? ''
);

// Initialize image-related values
$filePath = null;
$source = null;
$canvas = null;
$imgHash = null;
$imgPhash = null;

$newWidth = null;
$newHeight = null;
$fileSizeKB = null;

$editMode = false;
$editProductId = null;

if (isset($_GET['edit_product_id'])) {

  $editProductId = intval($_GET['edit_product_id']);

    $stmt = $conn->prepare("
        SELECT
            product_name,
            description,
            category,
            custom_category_id,
            sale_type,
            unit,
            buying_price,
            selling_price,
            original_price,
            stock_quantity,
            image_path,
            representation,
            product_color,
            product_shape,
            is_public
        FROM productservicesrentals
        WHERE product_id = ? AND user_id = ?
        LIMIT 1
    ");

  $stmt->bind_param("ii", $editProductId, $user_id);
  $stmt->execute();
  $result = $stmt->get_result();

  if ($result && $result->num_rows === 1) {

      $product = $result->fetch_assoc();

        $productName       = $product['product_name'];
        $description       = $product['description'] ?? '';
        $category          = $product['category'];
        $customCategoryId  = $product['custom_category_id'];
        $saleType          = $product['sale_type'];
        $unit              = $product['unit'];

        $buyingPrice       = $product['buying_price'];
        $sellingPrice      = $product['selling_price'];
        $originalPrice     = $product['original_price'];

        $stock             = $product['stock_quantity'];
        $currentImagePath  = $product['image_path'];

        $representation    = $product['representation'];
        $productColor      = $product['product_color'];
        $productShape      = $product['product_shape'];

        $isPublic          = (int) $product['is_public'];

        $editMode = true;
  }

  $stmt->close();
    $existingGalleryImages = [];

    /*
    * Fetch images already stored in product_images.
    */
    $stmt = $conn->prepare("
        SELECT
            image_id,
            image_path,
            is_primary,
            display_order
        FROM product_images
        WHERE product_id = ?
        ORDER BY is_primary DESC, display_order ASC, image_id ASC
    ");

    $stmt->bind_param("i", $editProductId);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($image = $result->fetch_assoc()) {

        $existingGalleryImages[] = $image;

    }

    $stmt->close();


    /*
    * Make sure the existing primary image is included.
    *
    * This also supports products created before
    * product_images was introduced.
    */
    if (!empty($currentImagePath)) {

        $primaryExists = false;

        foreach ($existingGalleryImages as $image) {

            if ($image['image_path'] === $currentImagePath) {

                $primaryExists = true;
                break;

            }

        }

        if (!$primaryExists) {

            array_unshift(
                $existingGalleryImages,
                [
                    'image_id' => 0,
                    'image_path' => $currentImagePath,
                    'is_primary' => 1,
                    'display_order' => 1
                ]
            );

        }

    }
}

// ---------- ADD PRODUCT ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['edit_product_id']) && !isset($_POST['delete_product_id'])) {
$newImageUploaded = false;

$productName = smartTitleCase($_POST['name'] ?? '');
$category    = trim($_POST['category'] ?? '');

$customCategoryId = !empty($_POST['custom_category_id'])
    ? (int) $_POST['custom_category_id']
    : null;

$newCustomCategory = smartTitleCase(
    trim($_POST['new_custom_category'] ?? '')
);
$saleType = $_POST['sale_type'] ?? 'Each';
$unit      = $_POST['unit'] ?? 'Each';
$buyingPrice       = floatval($_POST['bPrice'] ?? 0);
$sellingPrice       = floatval($_POST['sPrice'] ?? 0);

if ($saleType === 'Each') {
    $unit = 'Each';
}
// Stock depends on the final selected unit
$stock = (float) ($_POST['stock'] ?? 0);
if ($unit === 'Each') {
    $stock = (int) $stock;
}

/* ---------- BASIC VALIDATION ---------- */

if ($productName === '') {

    $error = "Product name is required!";

}
elseif ($category === '') {

    $error = "Please select a category!";

}
elseif ($saleType === '') {

    $error = "Please select a sale type!";

}
elseif ($unit === '') {

    $error = "Please select a unit!";

}
elseif ($buyingPrice > $sellingPrice) {

    $error = "Buying price must be less than selling price!";

}
elseif ($buyingPrice <= 0) {

    $error = "Buying must be greater than zero!";

}
elseif ($sellingPrice <= 0) {

    $error = "Selling price must be greater than zero!";

}
elseif ($stock < 0) {

    $error = "Stock cannot be negative!";

}

/* =========================================================
   REPRESENTATION VALIDATION
========================================================= */

elseif (!in_array($representation, ['image', 'color', 'shape'], true)) {

    $error = "Add a product representation.";

}

/* IMAGE REPRESENTATION */

elseif (
    $representation === 'image' &&
    (
        !isset($_FILES['photo']) ||
        $_FILES['photo']['error'] !== UPLOAD_ERR_OK ||
        empty($_FILES['photo']['tmp_name'])
    )
) {

    $error = "Add a product representation.";

}

/* COLOR REPRESENTATION */

elseif (
    $representation === 'color' &&
    !preg_match('/^#[0-9A-F]{6}$/i', $productColor)
) {

    $error = "Add a product representation.";

}

/* SHAPE REPRESENTATION */

elseif (
    $representation === 'shape' &&
    !in_array(
        $productShape,
        ['circle', 'square', 'triangle', 'diamond', 'star'],
        true
    )
) {

    $error = "Add a product representation.";

}
if ($saleType === 'Each') {
  $unit = 'Each';
}

if ($saleType === 'Measurement') {
  $unit = $_POST['unit'] ?? null;
} else {
  $unit = 'Each';
}

/* ---------- CHECK DUPLICATE PRODUCT NAME ---------- */

if (empty($error)) {

$stmt = $conn->prepare("
SELECT product_id
FROM productservicesrentals
WHERE user_id = ? AND product_name = ?
LIMIT 1
");

$stmt->bind_param("is", $user_id, $productName);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows > 0) {
$error = "You already added a product with this name.";
}

$stmt->close();

}

/* ---------- IMAGE VALIDATION ---------- */

if (empty($error) && $representation === 'image') {

$fileTmp  = $_FILES['photo']['tmp_name'];
$fileSize = $_FILES['photo']['size'];
$mime     = mime_content_type($fileTmp);

$allowed = ['image/jpeg','image/png','image/webp'];

if (!in_array($mime,$allowed)) {
$error = "Invalid image format.";
}
elseif($fileSize > 10 * 1024 * 1024){
  $error = "Image too large. Maximum size is 10MB.";
}

$imgInfo = getimagesize($fileTmp);

if (!$imgInfo) {
$error = "Invalid image.";
}

if (empty($error)) {

[$width,$height] = $imgInfo;

if ($width < 400 || $height < 400) {
  $error = "Image too small. Minimum size is 400 × 400 pixels.";
}

}

}

/* ---------- LOAD + CORRECT IMAGE ORIENTATION ---------- */

if ($representation === 'image' && empty($error)) {

  switch ($mime) {

      case 'image/jpeg':

          $source = imagecreatefromjpeg($fileTmp);

          if (!$source) {
              $error = "Unable to process JPEG image.";
              break;
          }

          /*
            * Correct phone/camera orientation.
            */
          $source = fixImageOrientation(
              $source,
              $fileTmp,
              $mime
          );

          break;


      case 'image/png':

          $source = imagecreatefrompng($fileTmp);

          if (!$source) {
              $error = "Unable to process PNG image.";
              break;
          }

          break;


      case 'image/webp':

          $source = imagecreatefromwebp($fileTmp);

          if (!$source) {
              $error = "Unable to process WebP image.";
              break;
          }

          break;


      default:

          $error = "Unsupported image format.";
          break;
  }
}

/* ---------- VERIFY IMAGE WAS LOADED ---------- */

if (
    $representation === 'image' &&
    empty($error) &&
    !($source instanceof GdImage)
) {
    $error = "Unable to load the uploaded image. Please try another image.";
}


/* ---------- RESIZE CORRECTED IMAGE ---------- */

if (empty($error) && $representation === 'image') {

  /*
    * IMPORTANT:
    * Get dimensions AFTER EXIF orientation
    * has been corrected.
    */
  $width  = imagesx($source);
  $height = imagesy($source);


  $maxSize = 700;

  $ratio = min(
      $maxSize / $width,
      $maxSize / $height,
      1
  );


  $newWidth  = (int)round($width * $ratio);
  $newHeight = (int)round($height * $ratio);


  $canvas = imagecreatetruecolor(
      $newWidth,
      $newHeight
  );


  /* Preserve PNG/WebP transparency */
  imagealphablending(
      $canvas,
      false
  );

  imagesavealpha(
      $canvas,
      true
  );


  imagecopyresampled(
      $canvas,
      $source,
      0,
      0,
      0,
      0,
      $newWidth,
      $newHeight,
      $width,
      $height
  );


  /* ---------- SAVE TEMP IMAGE FOR HASHING ---------- */

  $tempFile =
      tempnam(
          sys_get_temp_dir(),
          'img_'
      ) . '.webp';


  imagewebp(
      $canvas,
      $tempFile,
      75
  );


  /* ---------- GENERATE HASHES ---------- */

  $imgHash =
      md5_file($tempFile);

  $imgPhash =
      generateImageDHash($tempFile);
}


/* ---------- FAST DUPLICATE CHECK (MD5) ---------- */

if (empty($error) && $representation === 'image') {

$stmt = $conn->prepare("
SELECT product_id
FROM productservicesrentals
WHERE user_id = ? AND image_hash = ?
LIMIT 1
");

$stmt->bind_param("is",$user_id,$imgHash);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows > 0) {
$error = "This image already exists for another product.";
}

$stmt->close();

}


/* ---------- VISUAL DUPLICATE CHECK (pHash) ---------- */

if (empty($error) && $representation === 'image') {

$stmt = $conn->prepare("
    SELECT image_phash
    FROM productservicesrentals
    WHERE user_id = ?
      AND image_phash IS NOT NULL
      AND image_phash <> ''
");

$stmt->bind_param("i",$user_id);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {

    // Skip products without a valid perceptual hash
    if (
        empty($row['image_phash']) ||
        empty($imgPhash)
    ) {
        continue;
    }

    $distance = levenshtein(
        (string) $imgPhash,
        (string) $row['image_phash']
    );

    if ($distance <= 5) {
        $error = "A visually similar image already exists.";
        break;
    }
}

$stmt->close();

}


/* ---------- SAVE IMAGE IF NO DUPLICATE ---------- */

if (empty($error) && $representation === 'image') {

$uploadDir = 'uploads/products/';

if (!is_dir($uploadDir)) {
mkdir($uploadDir,0755,true);
}

$fileName = uniqid('product_',true).'.webp';
$filePath = $uploadDir.$fileName;

rename($tempFile,$filePath);

$fileSizeKB = round(filesize($filePath)/1024);


/* ---------- CLEAN MEMORY ---------- */

imagedestroy($canvas);
imagedestroy($source);

} // CLOSE IMAGE REPRESENTATION BLOCK HERE


/*
=========================================================
HANDLE CUSTOM GROUP DURING PRODUCT ADD
=========================================================
*/

$postedCustomCategoryId = !empty($_POST['custom_category_id'])
    ? (int) $_POST['custom_category_id']
    : 0;

$newCustomCategory = smartTitleCase(
    trim($_POST['new_custom_category'] ?? '')
);

$customCategoryId = null;


/*
---------------------------------------------------------
MAKE SURE GENERAL CATEGORY WAS SELECTED
---------------------------------------------------------
*/

if (empty($category)) {

    $error = "Please select a general category first.";

}


/*
---------------------------------------------------------
EXISTING CUSTOM GROUP SELECTED
---------------------------------------------------------
*/

elseif ($postedCustomCategoryId > 0) {

    $stmt = $conn->prepare("
        SELECT custom_category_id
        FROM custom_categories
        WHERE custom_category_id = ?
          AND user_id = ?
          AND company_category = ?
          AND parent_id IS NULL
        LIMIT 1
    ");

    $stmt->bind_param(
        "iis",
        $postedCustomCategoryId,
        $user_id,
        $category
    );

    $stmt->execute();

    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {

        $customCategoryId = (int) $row['custom_category_id'];

    } else {

        $error = "The selected group is invalid.";

    }

    $stmt->close();

}


/*
---------------------------------------------------------
NEW CUSTOM GROUP ENTERED
---------------------------------------------------------
*/

elseif ($newCustomCategory !== '') {

    /*
    Check whether seller already has the same
    group under this general category.
    */

    $stmt = $conn->prepare("
        SELECT custom_category_id
        FROM custom_categories
        WHERE user_id = ?
          AND company_category = ?
          AND name = ?
          AND parent_id IS NULL
        LIMIT 1
    ");

    $stmt->bind_param(
        "iss",
        $user_id,
        $category,
        $newCustomCategory
    );

    $stmt->execute();

    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {

        /*
        Use existing group instead of creating duplicate.
        */

        $customCategoryId = (int) $row['custom_category_id'];

    } else {

        /*
        Create new top-level custom group.
        */

        $stmtInsertCategory = $conn->prepare("
            INSERT INTO custom_categories
            (
                user_id,
                company_category,
                name,
                parent_id
            )
            VALUES (?, ?, ?, NULL)
        ");

        $stmtInsertCategory->bind_param(
            "iss",
            $user_id,
            $category,
            $newCustomCategory
        );

        if (!$stmtInsertCategory->execute()) {

            $error = "Failed to create custom group: "
                   . $stmtInsertCategory->error;

        } else {

            $customCategoryId =
                $stmtInsertCategory->insert_id;

        }

        $stmtInsertCategory->close();
    }

    $stmt->close();

}


/*
---------------------------------------------------------
NEITHER EXISTING NOR NEW GROUP WAS PROVIDED
---------------------------------------------------------
*/

else {

    $error = "Group Name is required either by adding or selecting!";

}

/* =========================================================
   INSERT PRODUCT ONLY IF THERE IS NO ERROR
========================================================= */


/* =========================================================
   INSERT PRODUCT
========================================================= */

if (empty($error)) {

    // Image representation stores image metadata.
    // Color and shape representations store NULL image metadata.

    $imageFormat = ($representation === 'image')
        ? 'webp'
        : null;

    $savedImagePath = $filePath;

    $savedColor = ($representation === 'color')
        ? $productColor
        : null;

    $savedShape = ($representation === 'shape')
        ? $productShape
        : null;


    $stmt = $conn->prepare("
        INSERT INTO productservicesrentals
        (
            user_id,
            product_name,
            category,
            custom_category_id,
            sale_type,
            unit,
            buying_price,
            selling_price,
            stock_quantity,

            image_path,
            image_width,
            image_height,
            image_size_kb,
            image_format,
            image_hash,
            image_phash,

            representation,
            product_color,
            product_shape
        )
        VALUES
        (
            ?, ?, ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?
        )
    ");

    if (!$stmt) {

        $error = "Database preparation failed: " . $conn->error;

    }
    else {

        $stmt->bind_param(
            "ississdddsiiissssss",

            $user_id,
            $productName,
            $category,
            $customCategoryId,
            $saleType,
            $unit,
            $buyingPrice,
            $sellingPrice,
            $stock,

            $savedImagePath,
            $newWidth,
            $newHeight,
            $fileSizeKB,
            $imageFormat,
            $imgHash,
            $imgPhash,

            $representation,
            $savedColor,
            $savedShape
        );

        if ($stmt->execute()) {

            $success = "Product added successfully! <span class='redirect-msg'></span>";

            // Reset form variables
            $productName = '';
            $category = '';
            $customCategoryId = null;
            $newCustomCategory = '';

            $saleType = '';
            $unit = '';

            $buyingPrice = '';
            $sellingPrice = '';
            $stock = '';

            $representation = 'image';
            $productColor = '';
            $productShape = '';

        }
        else {

            $error = "Failed to add product: " . $stmt->error;

        }

        $stmt->close();

    }

}
}

// ---------- EDIT PRODUCT ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_product_id'])) {

$editProductId = intval($_POST['edit_product_id']);
/* =========================================
   PRODUCT VISIBILITY
========================================= */

$isPublic = (
    isset($_POST['is_public']) &&
    $_POST['is_public'] === '1'
) ? 1 : 0;

/* =========================================
   FETCH EXISTING PRODUCT VALUES
   Used to preserve hidden fields
========================================= */

$stmt = $conn->prepare("
    SELECT
        buying_price,
        description,
        original_price,
        representation,
        product_color,
        product_shape
    FROM productservicesrentals
    WHERE product_id = ?
      AND user_id = ?
    LIMIT 1
");

$stmt->bind_param("ii", $editProductId, $user_id);
$stmt->execute();

$existingProduct = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$existingProduct) {

    $error = "Product not found or you are not authorised to edit it.";

} else {

    // Preserve existing values when their fields are hidden
    $existingBuyingPrice = (float) $existingProduct['buying_price'];

    $existingDescription = $existingProduct['description'] ?? '';

    $existingOriginalPrice = $existingProduct['original_price'];

    $existingRepresentation = $existingProduct['representation'] ?? 'image';

    $existingProductColor = $existingProduct['product_color'];

    $existingProductShape = $existingProduct['product_shape'];
}

$productName = smartTitleCase($_POST['name'] ?? '');
$category    = trim($_POST['category'] ?? '');
$customCategoryId    = trim($_POST['custom_category_id'] ?? '');
$saleType = $_POST['sale_type'] ?? 'Each';
$unit      = $_POST['unit'] ?? 'Each';
$buyingPrice  = isset($_POST['bPrice']) ? (float)$_POST['bPrice'] : 0;
$sellingPrice = isset($_POST['sPrice']) ? (float)$_POST['sPrice'] : 0;
$stock = (float) ($_POST['stock'] ?? 0);
/* =========================================
   PRODUCT DESCRIPTION
========================================= */

$description = $isPublic
    ? trim($_POST['description'] ?? '')
    : ($existingDescription ?? '');
$originalPrice = $isPublic
    ? (
        isset($_POST['oPrice']) && $_POST['oPrice'] !== ''
            ? (float) $_POST['oPrice']
            : null
    )
    : $existingOriginalPrice;
// Whole-number stock for products sold as individual pieces
if ($unit === 'Each') {
    $stock = (int) $stock;
}

/* =========================================
   PRODUCT REPRESENTATION
========================================= */

$allowedRepresentations = ['image', 'color', 'shape'];

$allowedShapes = [
    'circle',
    'square',
    'triangle',
    'diamond',
    'star'
];

$representationChanged =
    ($_POST['representation_changed'] ?? '0') === '1';

if ($isPublic || !$representationChanged) {

    /*
     * Preserve the database representation when:
     * 1. The product is public.
     * 2. The seller has not intentionally changed it.
     */

    $representation = $existingRepresentation;
    $productColor = $existingProductColor;
    $productShape = $existingProductShape;

} else {

    $representation = trim(
        $_POST['representation'] ?? ($representation ?? 'image')
    );

    $productColor = null;
    $productShape = null;

    if (!in_array($representation, $allowedRepresentations, true)) {

        $error = "Invalid product representation selected.";

    } elseif ($representation === 'color') {

        $submittedColor = trim($_POST['product_color'] ?? '');

        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $submittedColor)) {

            $error = "Please select a valid product color.";

        } else {

            $productColor = strtoupper($submittedColor);

        }

    } elseif ($representation === 'shape') {

        $submittedShape = strtolower(
            trim($_POST['product_shape'] ?? '')
        );

        if (!in_array($submittedShape, $allowedShapes, true)) {

            $error = "Please select a valid product shape.";

        } else {

            $productShape = $submittedShape;

        }

    }

}

/* ---------- BASIC VALIDATION ---------- */

if (empty($error)) {

    if ($productName === '') {

        $error = "Product name required!";

    } elseif ($category === '') {

        $error = "Select category!";

    } elseif ($sellingPrice <= 0) {

        $error = "Selling price must be greater than zero!";

    } elseif ($stock < 0) {

        $error = "Stock cannot be negative!";

    } elseif (!$isPublic && $buyingPrice <= 0) {

        $error = "Buying price must be greater than zero!";

    } elseif (!$isPublic && $buyingPrice > $sellingPrice) {

        $error = "Buying price must be less than selling price!";

    } elseif (
        $isPublic &&
        mb_strlen($description, 'UTF-8') < 50
    ) {

        $error = "Product description must contain at least 50 characters.";

    } elseif (
        $isPublic &&
        $originalPrice !== null &&
        $originalPrice <= 0
    ) {

        $error = "Original price must be greater than zero.";

    } elseif (
        $isPublic &&
        $originalPrice !== null &&
        $originalPrice <= $sellingPrice
    ) {

        $error = "Original price must be greater than the selling price.";

    }

}

/* ---------- CHECK DUPLICATE PRODUCT NAME ---------- */

if (empty($error)) {

$stmt=$conn->prepare("
SELECT product_id
FROM productservicesrentals
WHERE user_id=? AND product_name=? AND product_id<>?
LIMIT 1
");

$stmt->bind_param("isi",$user_id,$productName,$editProductId);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows>0){
$error="Another product already has this name.";
}

$stmt->close();

}


/* ---------- FETCH CURRENT IMAGE AND CATEGORY ASSIGNMENTS ---------- */

$stmt = $conn->prepare("
    SELECT
        image_path,
        image_hash,
        image_phash,
        image_width,
        image_height,
        image_size_kb,
        image_format,
        category,
        custom_category_id,
        custom_subcategory_id
    FROM productservicesrentals
    WHERE product_id = ?
      AND user_id = ?
    LIMIT 1
");

$stmt->bind_param("ii",$editProductId,$user_id);
$stmt->execute();
$res=$stmt->get_result();
$row=$res->fetch_assoc();
$stmt->close();

$currentImage=$row['image_path'];
$currentHash =$row['image_hash'];
$currentPhash=$row['image_phash'];

/* ---------- PRESERVE ORIGINAL CATEGORY ASSIGNMENTS ---------- */

$originalCategory = $row['category'];

$originalCustomCategoryId =
    (int) ($row['custom_category_id'] ?? 0);

$originalCustomSubcategoryId =
    $row['custom_subcategory_id'] !== null
        ? (int) $row['custom_subcategory_id']
        : null;

$imageToSave=$currentImage;
$imgHash=$currentHash;
$imgPhash=$currentPhash;

/* =========================================================
   PUBLIC GALLERY VALIDATION
========================================================= */

$galleryUploads = [];

/* =========================================
   FETCH EXISTING GALLERY IMAGES AND HASHES
========================================= */
$existingGalleryImagesForEdit = [];

$existingGalleryPaths = [];
$existingGalleryHashes = [];
$existingGalleryPhashes = [];

$galleryImagesToDelete = [];
$deletedGalleryFiles = [];

$removeGalleryIds = array_values(array_unique(array_filter(
    array_map('intval', $_POST['remove_gallery_image_ids'] ?? []),
    fn($id) => $id > 0
)));

$stmt = $conn->prepare("
    SELECT
        image_id,
        image_path,
        image_hash,
        image_phash,
        image_width,
        image_height,
        image_size_kb,
        image_format,
        is_primary,
        display_order
    FROM product_images
    WHERE product_id = ?
");

$stmt->bind_param("i", $editProductId);
$stmt->execute();

$result = $stmt->get_result();

while ($image = $result->fetch_assoc()) {

    $imageId = (int)$image['image_id'];

    $existingGalleryImagesForEdit[$imageId] = $image;

    /*
     * Only stage images that actually belong
     * to the product being edited.
     */
    if (in_array($imageId, $removeGalleryIds, true)) {

        $galleryImagesToDelete[] = $image;

        continue;
    }

    $existingGalleryPaths[] = $image['image_path'];

    if (!empty($image['image_hash'])) {
        $existingGalleryHashes[] = $image['image_hash'];
    }

    if (!empty($image['image_phash'])) {
        $existingGalleryPhashes[] = $image['image_phash'];
    }

}

$stmt->close();


/* =========================================
   CHECK WHETHER PRIMARY IMAGE IS BEING REMOVED
========================================= */

$primaryImageBeingRemoved = false;

foreach ($galleryImagesToDelete as $image) {

    if (
        (int)$image['is_primary'] === 1 ||
        $image['image_path'] === $currentImage
    ) {
        $primaryImageBeingRemoved = true;
        break;
    }

}


/* =========================================
   INCLUDE PRIMARY IMAGE IF IT IS RETAINED
========================================= */

if (
    !empty($currentImage) &&
    !$primaryImageBeingRemoved &&
    !in_array($currentImage, $existingGalleryPaths, true)
) {

    $existingGalleryPaths[] = $currentImage;

    if (!empty($currentHash)) {
        $existingGalleryHashes[] = $currentHash;
    }

    if (!empty($currentPhash)) {
        $existingGalleryPhashes[] = $currentPhash;
    }

}

/*
 * Count newly uploaded gallery images.
 */
if ($isPublic && isset($_FILES['photos'])) {

    $files = $_FILES['photos'];

    foreach ($files['name'] as $index => $name) {

        $uploadError = $files['error'][$index];

        // Ignore empty file input slots.
        if ($uploadError === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        if ($uploadError !== UPLOAD_ERR_OK) {

            $error = "One or more gallery images failed to upload.";
            break;

        }

        $galleryUploads[] = [

            'tmp_name' => $files['tmp_name'][$index],

            'name' => $name,

            'size' => $files['size'][$index]

        ];

    }

}


/*
 * Calculate the complete gallery size.
 */
$totalGalleryImages =
    count($existingGalleryPaths) +
    count($galleryUploads);


/*
 * Public products must have at least 2 images.
 */
if (
    empty($error) &&
    $isPublic &&
    $totalGalleryImages < 2
) {

    $error =
        "A public product must have at least 2 images!";

}


/*
 * Maximum gallery images.
 */
if (
    empty($error) &&
    $isPublic &&
    $totalGalleryImages > 15
) {

    $error =
        "A product gallery cannot contain more than 15 images.";

}


/*
 * Validate description again on the server.
 */
if (
    empty($error) &&
    $isPublic &&
    mb_strlen(trim($description), 'UTF-8') < 50
) {

    $error =
        "Product description must contain at least 50 characters.";

}

/* ---------- IF USER UPLOADS NEW IMAGE ---------- */
$newImageUploaded = false;
if (
    !$isPublic &&
    isset($_FILES['photo']) &&
    $_FILES['photo']['error'] === UPLOAD_ERR_OK
) {
$newImageUploaded = true;

$fileTmp  = $_FILES['photo']['tmp_name'];
$fileSize = $_FILES['photo']['size'];
$mime     = mime_content_type($fileTmp);

$allowed=['image/jpeg','image/png','image/webp'];

if(!in_array($mime,$allowed)){
$error="Invalid image format.";
}

elseif($fileSize > 10 * 1024 * 1024){
  $error = "Image too large. Maximum size is 10MB.";
}

$imgInfo=getimagesize($fileTmp);

if(!$imgInfo){
$error="Invalid image file.";
}

if(empty($error)){

[$width,$height]=$imgInfo;

if ($width < 400 || $height < 400) {
  $error = "Image too small. Minimum size is 400 × 400 pixels.";
}

}

}


/* ---------- LOAD + CORRECT IMAGE ORIENTATION ---------- */

if (
    empty($error) &&
    !$isPublic &&
    isset($_FILES['photo']) &&
    $_FILES['photo']['error'] === UPLOAD_ERR_OK &&
    !empty($_FILES['photo']['tmp_name'])
) {

    // Always establish MIME type before using it.
    $fileTmp = $_FILES['photo']['tmp_name'];

    $mime = mime_content_type($fileTmp);

    if ($mime === false) {
        $error = "Unable to identify image format.";
    } else {

        switch ($mime) {

      case 'image/jpeg':

          $source =
              imagecreatefromjpeg($fileTmp);

          if (!$source) {
              $error = "Unable to process JPEG image.";
              break;
          }

          /*
            * Correct phone/camera EXIF orientation.
            */
          $source =
              fixImageOrientation(
                  $source,
                  $fileTmp,
                  $mime
              );

          break;


      case 'image/png':

          $source =
              imagecreatefrompng($fileTmp);

          if (!$source) {
              $error = "Unable to process PNG image.";
              break;
          }

          break;


      case 'image/webp':

        $source =
            imagecreatefromwebp($fileTmp);

        if (!$source) {
            $error = "Unable to process WebP image.";
            break;
        }

        break;

        default:

        $error = "Unsupported image format.";
        break;
    }
    }
}


/* ---------- RESIZE CORRECTED IMAGE ---------- */

if (
  empty($error) &&
  isset($source)
) {

  /*
    * Get dimensions AFTER orientation correction.
    */
  $width  = imagesx($source);
  $height = imagesy($source);


  $maxSize = 700;

  $ratio = min(
      $maxSize / $width,
      $maxSize / $height,
      1
  );


  $newWidth =
      (int)round($width * $ratio);

  $newHeight =
      (int)round($height * $ratio);


  $canvas =
      imagecreatetruecolor(
          $newWidth,
          $newHeight
      );


  /*
    * Preserve transparency.
    */
  imagealphablending(
      $canvas,
      false
  );

  imagesavealpha(
      $canvas,
      true
  );


  imagecopyresampled(
      $canvas,
      $source,
      0,
      0,
      0,
      0,
      $newWidth,
      $newHeight,
      $width,
      $height
  );


  /* ---------- TEMP FILE FOR HASH ---------- */

  $tempFile =
      tempnam(
          sys_get_temp_dir(),
          'img_'
      ) . '.webp';


  imagewebp(
      $canvas,
      $tempFile,
      75
  );


  /* ---------- GENERATE HASHES ---------- */

  $imgHash =
      md5_file($tempFile);

  $imgPhash =
      generateImageDHash($tempFile);
}


/* ---------- EXACT DUPLICATE CHECK ---------- */

if(empty($error) && $newImageUploaded) {

$stmt=$conn->prepare("
SELECT product_id
FROM productservicesrentals
WHERE user_id=? AND image_hash=? AND product_id<>?
LIMIT 1
");

$stmt->bind_param("isi",$user_id,$imgHash,$editProductId);
$stmt->execute();
$stmt->store_result();

if($stmt->num_rows>0){
$error="This image already exists for another product.";
}

$stmt->close();

}


/* ---------- VISUAL DUPLICATE CHECK ---------- */

if (
    empty($error) &&
    $newImageUploaded &&
    !empty($imgPhash)
) {

    $stmt = $conn->prepare("
        SELECT image_phash
        FROM productservicesrentals
        WHERE user_id = ?
          AND product_id <> ?
          AND image_phash IS NOT NULL
          AND image_phash <> ''
    ");

    $stmt->bind_param("ii", $user_id, $editProductId);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($r = $result->fetch_assoc()) {

        // Skip empty or NULL hashes
        if (empty($r['image_phash'])) {
            continue;
        }

        $distance = levenshtein(
            (string) $imgPhash,
            (string) $r['image_phash']
        );

        if ($distance <= 5) {
            $error = "A visually similar image already exists.";
            break;
        }
    }

    $stmt->close();
}


/* ---------- SAVE NEW IMAGE ---------- */

if(empty($error) && $newImageUploaded){

$uploadDir='uploads/products/';

if(!is_dir($uploadDir)){
mkdir($uploadDir,0755,true);
}

$fileName = uniqid('product_',true).'.webp';
$filePath = $uploadDir.$fileName;

rename($tempFile,$filePath);

if(file_exists($currentImage)){
unlink($currentImage);
}

$imageToSave = $filePath;

if(isset($canvas)) imagedestroy($canvas);
if(isset($source)) imagedestroy($source);

}

/* =========================================================
   HANDLE CUSTOM GROUP DURING PRODUCT UPDATE
========================================================= */

$customCategoryId = !empty($_POST['custom_category_id'])
    ? (int) $_POST['custom_category_id']
    : 0;

$newCustomCategory = smartTitleCase(
    trim($_POST['new_custom_category'] ?? '')
);


/*
---------------------------------------------------------
MAKE SURE GENERAL CATEGORY WAS SELECTED
---------------------------------------------------------
*/

if (empty($category)) {

    $error = "Please select a general category first.";

}


/*
---------------------------------------------------------
NEW CUSTOM GROUP ENTERED
---------------------------------------------------------
*/

elseif ($newCustomCategory !== '') {

    /*
    Check whether this seller already has this
    group under the selected general category.
    */

    $checkStmt = $conn->prepare("
        SELECT custom_category_id
        FROM custom_categories
        WHERE user_id = ?
          AND company_category = ?
          AND name = ?
          AND parent_id IS NULL
        LIMIT 1
    ");

    $checkStmt->bind_param(
        "iss",
        $user_id,
        $category,
        $newCustomCategory
    );

    $checkStmt->execute();

    $checkResult = $checkStmt->get_result();

    if ($checkResult && $checkResult->num_rows > 0) {

        /*
        Group already exists.
        */

        $existingGroup = $checkResult->fetch_assoc();

        $customCategoryId =
            (int) $existingGroup['custom_category_id'];

    } else {

        /*
        Create new custom group.
        */

        $insertCategory = $conn->prepare("
            INSERT INTO custom_categories
            (
                user_id,
                company_category,
                name,
                parent_id
            )
            VALUES (?, ?, ?, NULL)
        ");

        $insertCategory->bind_param(
            "iss",
            $user_id,
            $category,
            $newCustomCategory
        );

        if ($insertCategory->execute()) {

            $customCategoryId =
                $insertCategory->insert_id;

        } else {

            $error =
                "Failed to create custom group: "
                . $insertCategory->error;
        }

        $insertCategory->close();
    }

    $checkStmt->close();

}


/*
---------------------------------------------------------
EXISTING CUSTOM GROUP SELECTED
---------------------------------------------------------
*/

elseif ($customCategoryId > 0) {

    /*
    Make sure the selected group actually belongs
    to this seller and selected general category.
    */

    $checkStmt = $conn->prepare("
        SELECT custom_category_id
        FROM custom_categories
        WHERE custom_category_id = ?
          AND user_id = ?
          AND company_category = ?
          AND parent_id IS NULL
        LIMIT 1
    ");

    $checkStmt->bind_param(
        "iis",
        $customCategoryId,
        $user_id,
        $category
    );

    $checkStmt->execute();

    $checkResult = $checkStmt->get_result();

    if (!$checkResult || !$checkResult->fetch_assoc()) {

        $error = "The selected group is invalid.";

        $customCategoryId = 0;
    }

    $checkStmt->close();

}


/*
---------------------------------------------------------
NO GROUP PROVIDED
---------------------------------------------------------
*/

else {

    $error =
        "Group Name is required either by adding or selecting!";

    $customCategoryId = 0;
}

/* =========================================================
   PRESERVE OR RESET SUBGROUP ASSIGNMENT
========================================================= */

/*
 * Reset the subgroup only when the company category
 * or root custom group has changed.
 */

if (
    $category !== $originalCategory ||
    (int) $customCategoryId !== $originalCustomCategoryId
) {
    $customSubcategoryId = null;
} else {
    $customSubcategoryId = $originalCustomSubcategoryId;
}

/* ---------- UPDATE PRODUCT ---------- */

/* =========================================
   UPDATE PRODUCT
========================================= */

/* =========================================================
   UPDATE PRODUCT AND SAVE PUBLIC GALLERY
========================================================= */

if (empty($error)) {

    $conn->begin_transaction();

    $savedGalleryFiles = [];

    try {
        /* =========================================
        REMOVE SELECTED EXISTING GALLERY IMAGES
        ========================================= */

        foreach ($galleryImagesToDelete as $image) {

            $imageId = (int)$image['image_id'];

            $deleteStmt = $conn->prepare("
                DELETE FROM product_images
                WHERE image_id = ?
                AND product_id = ?
            ");

            $deleteStmt->bind_param(
                "ii",
                $imageId,
                $editProductId
            );

            if (!$deleteStmt->execute()) {

                throw new Exception(
                    "Failed to remove a gallery image."
                );

            }

            $deleteStmt->close();

            /*
            * Remember the physical file.
            * It will only be deleted after the transaction commits.
            */
            $deletedGalleryFiles[] = $image['image_path'];

        }


        /* =========================================
        REPLACE PRIMARY IMAGE IF IT WAS REMOVED
        ========================================= */

        if ($primaryImageBeingRemoved) {

            /*
            * Find the first remaining saved gallery image.
            */
            $stmt = $conn->prepare("
                SELECT
                    image_id,
                    image_path,
                    image_hash,
                    image_phash,
                    image_width,
                    image_height,
                    image_size_kb,
                    image_format
                FROM product_images
                WHERE product_id = ?
                ORDER BY display_order ASC, image_id ASC
                LIMIT 1
            ");

            $stmt->bind_param("i", $editProductId);
            $stmt->execute();

            $replacementImage = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$replacementImage) {

                throw new Exception(
                    "Keep at least one existing gallery image when removing the primary image."
                );

            }

            /*
            * Promote the replacement image.
            */
            $replacementId = (int)$replacementImage['image_id'];

            $stmt = $conn->prepare("
                UPDATE product_images
                SET is_primary = CASE
                    WHEN image_id = ? THEN 1
                    ELSE 0
                END
                WHERE product_id = ?
            ");

            $stmt->bind_param(
                "ii",
                $replacementId,
                $editProductId
            );

            if (!$stmt->execute()) {

                throw new Exception(
                    "Failed to update the primary gallery image."
                );

            }

            $stmt->close();


            /*
            * Update the main product image fields.
            * This keeps the product card and gallery in sync.
            */
            $imageToSave = $replacementImage['image_path'];

            $imgHash = $replacementImage['image_hash'];
            $imgPhash = $replacementImage['image_phash'];

            $row['image_width'] = $replacementImage['image_width'];
            $row['image_height'] = $replacementImage['image_height'];
            $row['image_size_kb'] = $replacementImage['image_size_kb'];
            $row['image_format'] = $replacementImage['image_format'];
            $row['image_hash'] = $replacementImage['image_hash'];
            $row['image_phash'] = $replacementImage['image_phash'];

        }

        /* =========================================
           UPDATE MAIN PRODUCT
        ========================================= */

        $stmt = $conn->prepare("
            UPDATE productservicesrentals
            SET
                product_name = ?,
                description = ?,
                category = ?,
                custom_category_id = ?,
                custom_subcategory_id = ?,
                sale_type = ?,
                unit = ?,
                buying_price = ?,
                selling_price = ?,
                stock_quantity = ?,
                original_price = ?,
                image_path = ?,
                image_hash = ?,
                image_phash = ?,
                representation = ?,
                product_color = ?,
                product_shape = ?,
                is_public = ?

            WHERE product_id = ?
              AND user_id = ?
        ");

        $stmt->bind_param(
            "sssiissddddssssssiii",

            $productName,
            $description,
            $category,

            $customCategoryId,
            $customSubcategoryId,

            $saleType,
            $unit,

            $buyingPrice,
            $sellingPrice,
            $stock,
            $originalPrice,

            $imageToSave,
            $imgHash,
            $imgPhash,

            $representation,
            $productColor,
            $productShape,

            $isPublic,

            $editProductId,
            $user_id
        );

        if (!$stmt->execute()) {

            throw new Exception(
                "Product update failed: " . $stmt->error
            );

        }

        $stmt->close();


        /* =========================================
           SAVE PUBLIC GALLERY
        ========================================= */

        if ($isPublic) {

            /*
             * Check whether the primary image already
             * exists in product_images.
             */

            $primaryExists = false;

            $stmt = $conn->prepare("
                SELECT image_id
                FROM product_images
                WHERE product_id = ?
                  AND image_path = ?
                LIMIT 1
            ");

            $stmt->bind_param(
                "is",
                $editProductId,
                $imageToSave
            );

            $stmt->execute();

            $primaryExists =
                $stmt->get_result()->num_rows > 0;

            $stmt->close();


            /*
             * Register legacy primary image.
             */

            if (!empty($imageToSave) && !$primaryExists) {

                $primaryWidth =
                    (int) ($row['image_width'] ?? 0);

                $primaryHeight =
                    (int) ($row['image_height'] ?? 0);

                $primarySize =
                    (float) ($row['image_size_kb'] ?? 0);

                $primaryFormat =
                    $row['image_format'] ?? 'webp';

                $primaryHash =
                    $row['image_hash'] ?? '';

                $primaryPhash =
                    $row['image_phash'] ?? '';

                $stmt = $conn->prepare("
                    INSERT INTO product_images
                    (
                        product_id,
                        image_path,
                        image_hash,
                        image_width,
                        image_height,
                        image_size_kb,
                        image_format,
                        image_phash,
                        is_primary,
                        display_order
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 1)
                ");

                $stmt->bind_param(
                    "issiidss",

                    $editProductId,
                    $imageToSave,
                    $primaryHash,
                    $primaryWidth,
                    $primaryHeight,
                    $primarySize,
                    $primaryFormat,
                    $primaryPhash
                );

                if (!$stmt->execute()) {

                    throw new Exception(
                        "Failed to register primary image."
                    );

                }

                $stmt->close();

            }


            /*
             * Determine next display order.
             */

            $stmt = $conn->prepare("
                SELECT COALESCE(MAX(display_order), 0) AS max_order
                FROM product_images
                WHERE product_id = ?
            ");

            $stmt->bind_param("i", $editProductId);

            $stmt->execute();

            $maxOrder = (int) $stmt->get_result()
                ->fetch_assoc()['max_order'];

            $stmt->close();


            /*
             * Process and insert additional gallery images.
             */
            foreach ($galleryUploads as $upload) {

                /* =========================================
                PROCESS NEW GALLERY IMAGE
                ========================================= */

                $imageData = processGalleryImage(
                    $upload['tmp_name'],
                    'uploads/products/'
                );

                $newImagePath = $imageData['image_path'];

                /*
                * Track the file immediately so it can be
                * deleted if the transaction fails.
                */
                $savedGalleryFiles[] = $newImagePath;


                /* =========================================
                EXACT DUPLICATE CHECK
                ========================================= */

                $newHash = $imageData['image_hash'] ?? '';

                if (!empty($newHash)) {

                    foreach ($existingGalleryHashes as $existingHash) {

                        if (
                            !empty($existingHash) &&
                            hash_equals(
                                (string) $existingHash,
                                (string) $newHash
                            )
                        ) {

                            throw new Exception(
                                "This image has already been added to this product gallery. Please choose a different image."
                            );

                        }

                    }

                }


                /* =========================================
                VISUAL DUPLICATE CHECK
                ========================================= */

                $newPhash = $imageData['image_phash'] ?? '';

                if (!empty($newPhash)) {

                    foreach ($existingGalleryPhashes as $existingPhash) {

                        if (empty($existingPhash)) {
                            continue;
                        }

                        $distance = levenshtein(
                            (string) $newPhash,
                            (string) $existingPhash
                        );

                        if ($distance <= 5) {

                            throw new Exception(
                                "This image is visually similar to an image already in the product gallery. Please choose a different image."
                            );

                        }

                    }

                }


                /* =========================================
                REGISTER HASHES FOR NEXT UPLOAD
                Prevent duplicates among new uploads too.
                ========================================= */

                if (!empty($newHash)) {
                    $existingGalleryHashes[] = $newHash;
                }

                if (!empty($newPhash)) {
                    $existingGalleryPhashes[] = $newPhash;
                }


                /* =========================================
                SAVE IMAGE TO DATABASE
                ========================================= */

                $maxOrder++;

                $stmt = $conn->prepare("
                    INSERT INTO product_images
                    (
                        product_id,
                        image_path,
                        image_hash,
                        image_width,
                        image_height,
                        image_size_kb,
                        image_format,
                        image_phash,
                        is_primary,
                        display_order
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?)
                ");

                $stmt->bind_param(
                    "issiidssi",

                    $editProductId,

                    $imageData['image_path'],
                    $imageData['image_hash'],

                    $imageData['image_width'],
                    $imageData['image_height'],

                    $imageData['image_size_kb'],
                    $imageData['image_format'],
                    $imageData['image_phash'],

                    $maxOrder
                );

                if (!$stmt->execute()) {

                    throw new Exception(
                        "Failed to save gallery image: " . $stmt->error
                    );

                }

                $stmt->close();

            }

        }

        /* =========================================
           COMMIT
        ========================================= */

        $conn->commit();
        /*
        * Delete removed image files only after
        * the database transaction succeeds.
        */
        foreach ($deletedGalleryFiles as $deletedFile) {

            /*
            * Never delete the image currently used
            * as the main product image.
            */
            if (
                $deletedFile !== $imageToSave &&
                is_file($deletedFile)
            ) {
                unlink($deletedFile);
            }

        }
        $success =
            "Product updated successfully! "
            . "<span class='redirect-msg'></span>";

        $productName = '';
        $category = '';
        $customCategoryId = null;
        $customSubcategoryId = null;
        $saleType = 'Each';
        $unit = 'Each';
        $buyingPrice = '';
        $sellingPrice = '';
        $stock = '';
        $originalPrice = '';
        

    } catch (Throwable $e) {

        $conn->rollback();

        /*
         * Remove newly created image files if
         * the database transaction fails.
         */
        foreach ($savedGalleryFiles as $file) {

            if (file_exists($file)) {
                unlink($file);
            }

        }

        $error = $e->getMessage();

    }

}
}

function processGalleryImage($tmpFile, $uploadDir) {

    $mime = mime_content_type($tmpFile);

    $allowed = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    if (!in_array($mime, $allowed, true)) {

        throw new Exception("Invalid gallery image format.");

    }

    $fileSize = filesize($tmpFile);

    if ($fileSize > 10 * 1024 * 1024) {

        throw new Exception("Each gallery image must not exceed 10MB.");

    }

    $info = getimagesize($tmpFile);

    if (!$info) {

        throw new Exception("Invalid image file.");

    }

    if ($info[0] < 400 || $info[1] < 400) {

        throw new Exception(
            "Image too small. Minimum size is 400 × 400 pixels."
        );

    }

    switch ($mime) {

        case 'image/jpeg':

            $source = imagecreatefromjpeg($tmpFile);

            if ($source) {

                $source = fixImageOrientation(
                    $source,
                    $tmpFile,
                    $mime
                );

            }

            break;

        case 'image/png':

            $source = imagecreatefrompng($tmpFile);
            break;

        case 'image/webp':

            $source = imagecreatefromwebp($tmpFile);
            break;

        default:

            throw new Exception("Unsupported image format.");

    }

    if (!$source) {

        throw new Exception("Unable to process gallery image.");

    }

    $width = imagesx($source);
    $height = imagesy($source);

    $ratio = min(
        700 / $width,
        700 / $height,
        1
    );

    $newWidth = (int) round($width * $ratio);
    $newHeight = (int) round($height * $ratio);

    $canvas = imagecreatetruecolor(
        $newWidth,
        $newHeight
    );

    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);

    imagecopyresampled(
        $canvas,
        $source,
        0,
        0,
        0,
        0,
        $newWidth,
        $newHeight,
        $width,
        $height
    );

    if (!is_dir($uploadDir)) {

        mkdir($uploadDir, 0755, true);

    }

    $fileName = uniqid('gallery_', true) . '.webp';

    $filePath = rtrim($uploadDir, '/') . '/' . $fileName;

    if (!imagewebp($canvas, $filePath, 75)) {

        imagedestroy($source);
        imagedestroy($canvas);

        throw new Exception("Failed to save gallery image.");

    }

    imagedestroy($source);
    imagedestroy($canvas);

    return [

        'image_path' => $filePath,

        'image_hash' => md5_file($filePath),

        'image_phash' => generateImageDHash($filePath),

        'image_width' => $newWidth,

        'image_height' => $newHeight,

        'image_size_kb' => round(
            filesize($filePath) / 1024,
            2
        ),

        'image_format' => 'webp'

    ];

}

/*
|--------------------------------------------------------------------------
| MAKETHUB SELLER SALES ANALYTICS HANDLER
|--------------------------------------------------------------------------
| INSERT THIS BLOCK INTO /sellerPage AFTER:
|   1. session_start() / authentication
|   2. database connection ($conn)
|   3. $user_id has been set for the logged-in seller
|
| Place it BEFORE ANY HTML OUTPUT.
|
| It uses your existing orders and order_items tables.
| Sales amount = COALESCE(oi.subtotal, oi.quantity * oi.price).
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['action'])
    && $_POST['action'] === 'get_sales_analytics'
) {
    header('Content-Type: application/json; charset=utf-8');

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    date_default_timezone_set('Africa/Nairobi');

    try {
        if (empty($user_id) || (int)$user_id <= 0) {
            http_response_code(401);
            echo json_encode([
                'success' => false,
                'message' => 'Your seller session has expired. Please sign in again.'
            ]);
            exit;
        }

        $mode = isset($_POST['mode']) ? (string)$_POST['mode'] : 'day';
        if (!in_array($mode, ['day', 'week', 'month'], true)) {
            throw new InvalidArgumentException('Invalid comparison mode.');
        }

        $currentYear = (int)date('Y');
        $year = filter_var($_POST['year'] ?? $currentYear, FILTER_VALIDATE_INT);

        if ($year === false || $year < 2000 || $year > 2100) {
            throw new InvalidArgumentException('Invalid year selected.');
        }

        $month = filter_var($_POST['month'] ?? (int)date('n'), FILTER_VALIDATE_INT);
        if ($month === false || $month < 1 || $month > 12) {
            throw new InvalidArgumentException('Invalid month selected.');
        }

        $tz = new DateTimeZone('Africa/Nairobi');

        /*
         * Determine the exact date range to query.
         * All ranges are start-inclusive and end-exclusive.
         */
        if ($mode === 'day') {
            $weekInput = trim((string)($_POST['week_start'] ?? ''));

            if ($weekInput !== '') {
                $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $weekInput, $tz);
                $dateErrors = DateTimeImmutable::getLastErrors();

                if (
                    !$parsed
                    || ($dateErrors !== false &&
                        ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
                    || $parsed->format('Y-m-d') !== $weekInput
                ) {
                    throw new InvalidArgumentException('Invalid selected week.');
                }
            } else {
                $parsed = new DateTimeImmutable('today', $tz);
            }

            // Monday is the first day of the comparison week.
            $start = $parsed->modify('monday this week')->setTime(0, 0, 0);
            $end = $start->modify('+7 days');
        } elseif ($mode === 'week') {
            $start = (new DateTimeImmutable(
                sprintf('%04d-%02d-01', $year, $month),
                $tz
            ))->setTime(0, 0, 0);

            $end = $start->modify('first day of next month');
        } else {
            $start = (new DateTimeImmutable(
                sprintf('%04d-01-01', $year),
                $tz
            ))->setTime(0, 0, 0);

            $end = $start->modify('+1 year');
        }

        /*
         * Fetch DAILY seller totals from MySQL.
         *
         * Do not join the products table here: a missing/deleted product
         * record should not cause a valid order item to disappear.
         *
         * This includes all seller order items currently stored. If your
         * POS must count only paid/completed orders, add your exact
         * payment/order-status rule to this WHERE clause.
         */
        $dailyTotals = [];

        $sql = "
            SELECT
                DATE(o.created_at) AS sale_date,
                SUM(
                    COALESCE(
                        oi.subtotal,
                        oi.quantity * oi.price
                    )
                ) AS daily_total
            FROM orders o
            INNER JOIN order_items oi
                ON oi.order_id = o.order_id
            WHERE
                oi.seller_id = ?
                AND o.created_at >= ?
                AND o.created_at < ?
            GROUP BY DATE(o.created_at)
            ORDER BY DATE(o.created_at) ASC
        ";

        $stmt = $conn->prepare($sql);

        $sellerId = (int)$user_id;
        $startSql = $start->format('Y-m-d H:i:s');
        $endSql = $end->format('Y-m-d H:i:s');

        $stmt->bind_param('iss', $sellerId, $startSql, $endSql);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $dailyTotals[$row['sale_date']] = (float)$row['daily_total'];
        }

        $stmt->close();

        /*
         * Build chart points from the database totals.
         * Missing dates are deliberately represented as zero sales.
         */
        $chartData = [];

        if ($mode === 'day') {
            for ($i = 0; $i < 7; $i++) {
                $date = $start->modify("+{$i} days");
                $key = $date->format('Y-m-d');

                $chartData[] = [
                    'label' => $date->format('D'),
                    'fullLabel' => $date->format('l'),
                    'detail' => $date->format('j M Y'),
                    'amount' => round($dailyTotals[$key] ?? 0, 2),
                    'start' => $key,
                    'end' => $key
                ];
            }
        } elseif ($mode === 'week') {
            $monthStart = $start;
            $monthEnd = $end->modify('-1 day');

            // Start at the Monday on or before the first of the month.
            $weekStart = $monthStart->modify('monday this week');
            $weekNumber = 1;

            while ($weekStart <= $monthEnd) {
                $weekEndExclusive = $weekStart->modify('+7 days');

                // Count only dates that belong to the selected month.
                $visibleStart = $weekStart < $monthStart
                    ? $monthStart
                    : $weekStart;

                $visibleEndExclusive = $weekEndExclusive > $end
                    ? $end
                    : $weekEndExclusive;

                $amount = 0.0;

                for (
                    $date = $visibleStart;
                    $date < $visibleEndExclusive;
                    $date = $date->modify('+1 day')
                ) {
                    $key = $date->format('Y-m-d');
                    $amount += $dailyTotals[$key] ?? 0;
                }

                $lastVisibleDay = $visibleEndExclusive->modify('-1 day');

                $chartData[] = [
                    'label' => 'Week ' . $weekNumber,
                    'fullLabel' => 'Week ' . $weekNumber,
                    'detail' => $visibleStart->format('j M')
                        . ' – '
                        . $lastVisibleDay->format('j M Y'),
                    'amount' => round($amount, 2),
                    'start' => $visibleStart->format('Y-m-d'),
                    'end' => $lastVisibleDay->format('Y-m-d')
                ];

                $weekStart = $weekEndExclusive;
                $weekNumber++;
            }
        } else {
            for ($monthIndex = 1; $monthIndex <= 12; $monthIndex++) {
                $monthStart = new DateTimeImmutable(
                    sprintf('%04d-%02d-01', $year, $monthIndex),
                    $tz
                );

                $monthEndExclusive = $monthStart->modify('first day of next month');
                $amount = 0.0;

                for (
                    $date = $monthStart;
                    $date < $monthEndExclusive;
                    $date = $date->modify('+1 day')
                ) {
                    $key = $date->format('Y-m-d');
                    $amount += $dailyTotals[$key] ?? 0;
                }

                $lastDay = $monthEndExclusive->modify('-1 day');

                $chartData[] = [
                    'label' => $monthStart->format('M'),
                    'fullLabel' => $monthStart->format('F'),
                    'detail' => $monthStart->format('F Y'),
                    'amount' => round($amount, 2),
                    'start' => $monthStart->format('Y-m-d'),
                    'end' => $lastDay->format('Y-m-d')
                ];
            }
        }

        $total = 0.0;
        foreach ($chartData as $point) {
            $total += (float)$point['amount'];
        }

        $best = null;
        foreach ($chartData as $point) {
            if ($best === null || $point['amount'] > $best['amount']) {
                $best = $point;
            }
        }

        $ranking = $chartData;
        usort($ranking, static function ($a, $b) {
            return $b['amount'] <=> $a['amount'];
        });

        $periodWord = $mode === 'day'
            ? 'days'
            : ($mode === 'week' ? 'weeks' : 'months');

        echo json_encode([
            'success' => true,
            'mode' => $mode,
            'year' => (int)$year,
            'month' => (int)$month,
            'range' => [
                'start' => $start->format('Y-m-d'),
                'end_exclusive' => $end->format('Y-m-d')
            ],
            'data' => $chartData,
            'summary' => [
                'total' => round($total, 2),
                'average' => count($chartData)
                    ? round($total / count($chartData), 2)
                    : 0,
                'best' => $best,
                'ranking' => array_slice($ranking, 0, 3),
                'count' => count($chartData),
                'period_word' => $periodWord
            ]
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    } catch (Throwable $e) {
        error_log('Sales analytics error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Unable to load sales analytics right now.'
        ]);
    }

    exit;
}

// Fetch seller orders
// ONE ROW PER ORDER
$sellerOrders = [];

$stmt = $conn->prepare("
  SELECT
      o.order_id,
      o.order_code,
      o.created_at,
      o.buyer_id,
      o.payment_method,

      CASE
          WHEN o.buyer_id IS NULL THEN 'Customer'
          ELSE COALESCE(u.full_name, 'Customer')
      END AS buyer_name,

      /* Number of DIFFERENT product types */
      COUNT(DISTINCT oi.product_id) AS product_count,

      /* Total physical quantity across all products */
      SUM(oi.quantity) AS total_quantity,

      /* Total value of this seller's order */
      SUM(oi.quantity * oi.price) AS seller_total,

      /* Product images, maximum handled in PHP */
      GROUP_CONCAT(
          DISTINCT p.image_path
          ORDER BY oi.item_id
          SEPARATOR '|||'
      ) AS product_images,

      /* Payment/order information */
      MAX(oi.order_status) AS order_status,
      MAX(oi.shipped_at) AS shipped_at,
      MAX(oi.delivered_at) AS delivered_at,
      MAX(oi.payment_status) AS payment_status

  FROM orders o

  INNER JOIN order_items oi
      ON oi.order_id = o.order_id

  LEFT JOIN users u
      ON o.buyer_id = u.user_id

  INNER JOIN productservicesrentals p
      ON oi.product_id = p.product_id

  WHERE oi.seller_id = ?

  GROUP BY
      o.order_id,
      o.order_code,
      o.created_at,
      o.buyer_id,
      o.payment_method,
      u.full_name

  ORDER BY o.created_at DESC
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result) {
  while ($row = $result->fetch_assoc()) {
      $sellerOrders[] = $row;
  }
}

$stmt->close();

/* =========================================================
   FETCH SELLER ORDER DETAILS
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    $_POST['action'] === 'get_order_details'
) {

    header('Content-Type: application/json; charset=utf-8');

    $orderId = isset($_POST['order_id'])
        ? (int) $_POST['order_id']
        : 0;

    if ($orderId <= 0) {

        echo json_encode([
            'success' => false,
            'message' => 'Invalid order.'
        ]);

        exit;
    }

    /* ---------------------------------------------------------
    GET ORDER + BUYER + SELLER SHOP
    --------------------------------------------------------- */

    $stmt = $conn->prepare("
        SELECT
            o.order_id,
            o.order_code,
            o.created_at,
            o.buyer_id,
            o.payment_method,

            /* BUYER NAME */
            CASE
                WHEN o.buyer_id IS NULL
                    THEN 'Walk-in customer'
                ELSE COALESCE(u.full_name, 'Customer')
            END AS buyer_name,

            /* ENCODED BUYER PHONE */
            CASE
                WHEN o.buyer_id IS NULL
                    THEN ''
                ELSE COALESCE(u.phone, '')
            END AS buyer_phone,

            /* SELLER SHOP NAME */
            COALESCE(s.business_name, '') AS shop_name

        FROM orders o

        /* ONLINE BUYER */
        LEFT JOIN users u
            ON o.buyer_id = u.user_id

        /* SELLER */
        LEFT JOIN users s
            ON s.user_id = ?

        WHERE o.order_id = ?

        LIMIT 1
    ");

    $stmt->bind_param(
        "ii",
        $user_id,
        $orderId
    );

    $stmt->execute();

    $orderResult = $stmt->get_result();

    $order = $orderResult->fetch_assoc();

    $stmt->close();


    if (!$order) {

        echo json_encode([
            'success' => false,
            'message' => 'Order not found.'
        ]);

        exit;
    }

    /* ---------------------------------------------------------
    FORMAT BUYER NAME
    --------------------------------------------------------- */

    /*
    * Walk-in customer remains exactly:
    * Walk-in customer
    *
    * Online buyer:
    * EMMANUEL WERANGAI
    * becomes:
    * Emmanuel Werangai
    */

    if (!empty($order['buyer_id'])) {

        $order['buyer_name'] = ucwords(
            strtolower(
                trim($order['buyer_name'] ?? '')
            )
        );

        if ($order['buyer_name'] === '') {
            $order['buyer_name'] = 'Customer';
        }

    } else {

        $order['buyer_name'] = 'Walk-in customer';
    }


    /* ---------------------------------------------------------
    DECODE BUYER PHONE
    --------------------------------------------------------- */

    $buyerPhone = '';

    if (!empty($order['buyer_id']) && !empty($order['buyer_phone'])) {

        $decodedPhone = base64_decode(
            $order['buyer_phone'],
            true
        );

        /*
        * Only use decoded value when decoding succeeds.
        */
        if ($decodedPhone !== false) {
            $buyerPhone = trim($decodedPhone);
        } else {
            /*
            * Fallback in case an old record wasn't encoded.
            */
            $buyerPhone = trim(
                $order['buyer_phone']
            );
        }
    }

    $order['buyer_phone'] = $buyerPhone;


    /* ---------------------------------------------------------
    SHOP NAME
    --------------------------------------------------------- */

    $shopName = trim(
        $order['shop_name'] ?? ''
    );

    if ($shopName === '') {
        $shopName = 'MAKETHUB SHOP';
    }

    $order['shop_name'] = $shopName;


    /* ---------------------------------------------------------
       GET ONLY THIS SELLER'S ITEMS
    --------------------------------------------------------- */

    $stmt = $conn->prepare("
        SELECT
            oi.item_id,
            oi.product_id,
            oi.quantity,
            oi.price,
            oi.subtotal,
            oi.order_status,
            oi.payment_status,

            p.product_name,
            p.unit,
            p.sale_type,
            p.image_path

        FROM order_items oi

        INNER JOIN productservicesrentals p
            ON oi.product_id = p.product_id

        WHERE
            oi.order_id = ?
            AND oi.seller_id = ?

        ORDER BY oi.item_id ASC
    ");

    $stmt->bind_param(
        "ii",
        $orderId,
        $user_id
    );

    $stmt->execute();

    $itemsResult = $stmt->get_result();

    $items = [];

    $subtotal = 0;

    while ($item = $itemsResult->fetch_assoc()) {

        $quantity = (float) $item['quantity'];
        $price    = (float) $item['price'];

        /*
         * Use the stored subtotal when available.
         * Otherwise calculate it.
         */
        $lineTotal = isset($item['subtotal'])
            ? (float) $item['subtotal']
            : ($quantity * $price);

        $subtotal += $lineTotal;


        $items[] = [
            'item_id'     => (int) $item['item_id'],
            'product_id'  => (int) $item['product_id'],
            'product_name'=> $item['product_name'],
            'quantity'    => $quantity,
            'price'       => $price,
            'subtotal'    => $lineTotal,
            'unit'        => $item['unit'],
            'sale_type'   => $item['sale_type'],
            'image_path'  => $item['image_path']
        ];
    }

    $stmt->close();


    /* ---------------------------------------------------------
       PAYMENT
    --------------------------------------------------------- */

    $paymentMethod = trim(
        $order['payment_method'] ?? ''
    );

    if ($paymentMethod === '') {
        $paymentMethod = 'Unknown';
    }


    /*
     * Get payment status for this seller's items.
     */
    $paymentStatus = 'Pending';

    $stmt = $conn->prepare("
        SELECT
            MAX(payment_status) AS payment_status

        FROM order_items

        WHERE
            order_id = ?
            AND seller_id = ?
    ");

    $stmt->bind_param(
        "ii",
        $orderId,
        $user_id
    );

    $stmt->execute();

    $paymentResult = $stmt->get_result();
    $paymentRow = $paymentResult->fetch_assoc();

    if (!empty($paymentRow['payment_status'])) {
        $paymentStatus = ucfirst(
            strtolower($paymentRow['payment_status'])
        );
    }

    $stmt->close();


    /* ---------------------------------------------------------
       DATE / TIME
    --------------------------------------------------------- */

    try {

        $dateTime = new DateTime(
            $order['created_at'],
            new DateTimeZone('Africa/Nairobi')
        );

        $formattedDate = $dateTime->format(
            'd M Y, H:i'
        );

        $receiptDate = $dateTime->format(
            'M d, Y • H:i'
        );

    } catch (Exception $e) {

        $formattedDate = $order['created_at'];
        $receiptDate   = $order['created_at'];
    }


    /* ---------------------------------------------------------
       RETURN JSON
    --------------------------------------------------------- */

    echo json_encode([
        'success' => true,

        'order' => [

            'order_id'       => (int) $order['order_id'],

            'order_code'     => $order['order_code'],

            'created_at'     => $order['created_at'],

            'formatted_date' => $formattedDate,

            'receipt_date'   => $receiptDate,

            'buyer_id'       => $order['buyer_id']
                ? (int) $order['buyer_id']
                : null,

            'buyer_name'     => $order['buyer_name'],

            'buyer_phone'    => $order['buyer_phone'],

            'shop_name'      => $order['shop_name'],

            'payment_method' => $paymentMethod,

            'payment_status' => $paymentStatus,

            'subtotal'       => $subtotal,

            'total'          => $subtotal
        ],

        'items' => $items
    ]);

    exit;
}

/* ============================================================
   MAKETHUB RESTOCK BACKEND
   File: /sellerPage

   Actions:
   1. get_restock_data
   2. update_restock_stock

   IMPORTANT:
   $conn   = existing MySQLi database connection
   $user_id = ID of the currently logged-in seller
============================================================ */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['restock_action'])
    && in_array(
        $_POST['restock_action'],
        ['get_restock_data', 'update_restock_stock'],
        true
    )
) {
    /*
     * This handler must run before HTML is printed.
     */
    header('Content-Type: application/json; charset=utf-8');

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {

        if (
            !isset($conn)
            || !($conn instanceof mysqli)
            || empty($user_id)
        ) {
            http_response_code(401);

            echo json_encode([
                'success' => false,
                'message' => 'Your seller session has expired. Please log in again.'
            ]);

            exit;
        }

        $sellerId = (int) $user_id;

        /* =====================================================
           ACTION 1: LOAD REAL DATABASE RESTOCK DATA
        ===================================================== */

        if ($_POST['restock_action'] === 'get_restock_data') {

            /*
             * Retrieve only products owned by this seller.
             *
             * Sales information is aggregated by product.
             * The 30-day and 90-day windows help distinguish
             * recent demand from longer-term demand.
             *
             * Cancelled/refunded items are excluded where their
             * stored status uses those values.
             */

            $sql = "
                SELECT
                    p.product_id,
                    p.product_name,
                    p.category,
                    p.custom_category_id,
                    p.custom_subcategory_id,
                    p.unit,
                    p.sale_type,
                    p.stock_quantity,
                    p.buying_price,
                    p.selling_price,
                    p.image_path,

                    COALESCE(cg.name, p.category, 'Uncategorised')
                        AS product_group,

                    COALESCE(sales.sold_30_days, 0)
                        AS sold_30_days,

                    COALESCE(sales.sold_90_days, 0)
                        AS sold_90_days,

                    COALESCE(sales.orders_30_days, 0)
                        AS orders_30_days

                FROM productservicesrentals p

                LEFT JOIN custom_categories cg
                    ON cg.custom_category_id = p.custom_category_id
                    AND cg.user_id = p.user_id

                LEFT JOIN (
                    SELECT
                        oi.product_id,

                        SUM(
                            CASE
                                WHEN o.created_at >=
                                     DATE_SUB(NOW(), INTERVAL 30 DAY)
                                THEN oi.quantity
                                ELSE 0
                            END
                        ) AS sold_30_days,

                        SUM(
                            CASE
                                WHEN o.created_at >=
                                     DATE_SUB(NOW(), INTERVAL 90 DAY)
                                THEN oi.quantity
                                ELSE 0
                            END
                        ) AS sold_90_days,

                        COUNT(
                            DISTINCT CASE
                                WHEN o.created_at >=
                                     DATE_SUB(NOW(), INTERVAL 30 DAY)
                                THEN o.order_id
                                ELSE NULL
                            END
                        ) AS orders_30_days

                    FROM order_items oi

                    INNER JOIN orders o
                        ON o.order_id = oi.order_id

                    WHERE
                        oi.seller_id = ?

                        AND LOWER(
                            COALESCE(oi.order_status, '')
                        ) NOT IN (
                            'cancelled',
                            'canceled',
                            'refunded'
                        )

                        AND LOWER(
                            COALESCE(oi.payment_status, '')
                        ) NOT IN (
                            'cancelled',
                            'canceled',
                            'refunded'
                        )

                        AND o.created_at >=
                            DATE_SUB(NOW(), INTERVAL 90 DAY)

                    GROUP BY oi.product_id

                ) sales
                    ON sales.product_id = p.product_id

                WHERE p.user_id = ?

                ORDER BY p.product_name ASC
            ";

            $stmt = $conn->prepare($sql);

            $stmt->bind_param(
                "ii",
                $sellerId,
                $sellerId
            );

            $stmt->execute();

            $result = $stmt->get_result();

            $outOfStock = [];
            $runningLow = [];
            $demandRecommendations = [];

            $allProducts = [];

            while ($row = $result->fetch_assoc()) {

                $productId = (int) $row['product_id'];

                $stock = max(
                    0,
                    (float) $row['stock_quantity']
                );

                $sold30 = max(
                    0,
                    (float) $row['sold_30_days']
                );

                $sold90 = max(
                    0,
                    (float) $row['sold_90_days']
                );

                $orders30 = (int) $row['orders_30_days'];

                /*
                 * Daily demand estimate.
                 *
                 * Use recent sales when available.
                 * If recent sales are zero but older sales exist,
                 * use the longer 90-day average.
                 */

                if ($sold30 > 0) {

                    $dailyDemand = $sold30 / 30;

                } elseif ($sold90 > 0) {

                    $dailyDemand = $sold90 / 90;

                } else {

                    $dailyDemand = 0;
                }

                /*
                 * Stock planning assumptions:
                 *
                 * 7 days for replenishment lead time.
                 * 7 additional days as a safety buffer.
                 *
                 * These are initial planning defaults, not
                 * measured supplier delivery times.
                 */

                $planningDays = 14;

                $targetStock = (int) ceil(
                    $dailyDemand * $planningDays
                );

                /*
                 * Minimum threshold for identifying low stock.
                 *
                 * Fast-selling products receive a higher threshold
                 * based on their estimated demand.
                 */

                $lowThreshold = max(
                    5,
                    (int) ceil($dailyDemand * 7)
                );

                /*
                 * Suggested additional quantity.
                 *
                 * Restock toward the 14-day target, with at least
                 * a 7-day demand quantity when demand is positive.
                 */

                $suggestedAddition = 0;

                if ($dailyDemand > 0) {

                    $suggestedAddition = max(
                        1,
                        $targetStock - $stock,
                        (int) ceil($dailyDemand * 7)
                    );

                } else {

                    /*
                     * Products without recorded sales receive
                     * a modest fallback suggestion.
                     *
                     * This is a planning default, not a demand
                     * prediction.
                     */

                    $suggestedAddition = 5;
                }

                /*
                 * Product image.
                 */

                $imagePath = trim(
                    (string) ($row['image_path'] ?? '')
                );

                /*
                 * Keep the stored image path if available.
                 * The frontend will handle missing images.
                 */

                $product = [
                    'id' => $productId,

                    'name' => (string) $row['product_name'],

                    'group' => (string) $row['product_group'],

                    'qty' => $stock,

                    'unit' => (string) (
                        $row['unit'] ?: 'units'
                    ),

                    'image' => $imagePath,

                    'sold30' => $sold30,

                    'sold90' => $sold90,

                    'orders30' => $orders30,

                    'dailyDemand' => round(
                        $dailyDemand,
                        2
                    ),

                    'targetStock' => $targetStock,

                    'suggested' => $suggestedAddition,

                    'buyingPrice' => (float) $row['buying_price'],

                    'sellingPrice' => (float) $row['selling_price']
                ];

                $allProducts[] = $product;

                /*
                 * CATEGORY 1: OUT OF STOCK
                 */

                if ($stock <= 0) {

                    $outOfStock[] = $product;
                }

                /*
                 * CATEGORY 2: RUNNING LOW
                 *
                 * Exclude out-of-stock products here so the
                 * same product does not appear twice in these
                 * two stock-alert categories.
                 */

                elseif ($stock <= $lowThreshold) {

                    $runningLow[] = $product;
                }

                /*
                 * CATEGORY 3: DEMAND-BASED RECOMMENDATIONS
                 *
                 * Recommend products with recorded sales and
                 * stock below their calculated target.
                 *
                 * These products can also appear in the low-stock
                 * category because the two alerts answer different
                 * questions: stock level and demand.
                 */

                if (
                    $dailyDemand > 0
                    && $stock < $targetStock
                ) {

                    $demandRecommendations[] = $product;
                }
            }

            $stmt->close();

            /*
             * Prioritise the demand list by estimated daily sales.
             */

            usort(
                $demandRecommendations,
                function ($a, $b) {

                    return $b['dailyDemand']
                        <=> $a['dailyDemand'];
                }
            );

            /*
             * Return database-backed data to JavaScript.
             */

            echo json_encode([
                'success' => true,

                'summary' => [
                    'out' => count($outOfStock),

                    'low' => count($runningLow),

                    'demand' => count($demandRecommendations)
                ],

                'inventory' => [
                    'out' => $outOfStock,

                    'low' => $runningLow,

                    'demand' => $demandRecommendations
                ],

                'planning' => [
                    'historyDays' => 90,

                    'recentDays' => 30,

                    'leadTimeDays' => 7,

                    'safetyDays' => 7
                ]

            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);

            exit;
        }


        /* =====================================================
           ACTION 2: SAVE THE SELLER'S NEW STOCK QUANTITY
        ===================================================== */

        if ($_POST['restock_action'] === 'update_restock_stock') {

            $productId = filter_input(
                INPUT_POST,
                'product_id',
                FILTER_VALIDATE_INT
            );

            $newQuantityRaw = trim(
                (string) ($_POST['new_quantity'] ?? '')
            );

            /*
             * Validate the product ID.
             */

            if (!$productId || $productId <= 0) {

                throw new InvalidArgumentException(
                    'Invalid product selected.'
                );
            }

            /*
             * Validate the quantity without silently converting
             * an invalid string into zero.
             */

            if (
                $newQuantityRaw === ''
                || !is_numeric($newQuantityRaw)
            ) {

                throw new InvalidArgumentException(
                    'Enter a valid stock quantity.'
                );
            }

            $newQuantity = (float) $newQuantityRaw;

            if (
                !is_finite($newQuantity)
                || $newQuantity < 0
                || $newQuantity > 999999999
            ) {

                throw new InvalidArgumentException(
                    'Stock quantity must be between 0 and 999999999.'
                );
            }

            /*
             * Check product ownership and read its current stock.
             */

            $stmt = $conn->prepare("
                SELECT product_id, stock_quantity
                FROM productservicesrentals
                WHERE product_id = ?
                  AND user_id = ?
                LIMIT 1
            ");

            $stmt->bind_param(
                "ii",
                $productId,
                $sellerId
            );

            $stmt->execute();

            $productResult = $stmt->get_result();

            $existingProduct = $productResult->fetch_assoc();

            $stmt->close();

            if (!$existingProduct) {

                http_response_code(404);

                echo json_encode([
                    'success' => false,
                    'message' => 'Product not found in your inventory.'
                ]);

                exit;
            }

            $oldQuantity = (float) $existingProduct['stock_quantity'];

            /*
             * Update only a product belonging to this seller.
             */

            $stmt = $conn->prepare("
                UPDATE productservicesrentals
                SET
                    stock_quantity = ?,
                    updated_at = NOW()
                WHERE
                    product_id = ?
                    AND user_id = ?
            ");

            $stmt->bind_param(
                "dii",
                $newQuantity,
                $productId,
                $sellerId
            );

            $stmt->execute();

            $stmt->close();

            echo json_encode([
                'success' => true,

                'message' => 'Stock quantity updated successfully.',

                'product_id' => $productId,

                'old_quantity' => $oldQuantity,

                'new_quantity' => $newQuantity

            ]);

            exit;
        }

    } catch (InvalidArgumentException $e) {

        http_response_code(422);

        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);

        exit;

    } catch (Throwable $e) {

        error_log(
            'Makethub restock error: ' . $e->getMessage()
        );

        http_response_code(500);

        echo json_encode([
            'success' => false,
            'message' => 'Unable to process the restock request. Please try again.'
        ]);

        exit;
    }
}

/* =========================================================
   FETCH SELLER SALES LEDGER ITEMS
   One row per item; JavaScript groups items by order.
   Preserve historical records even if products are deleted.
========================================================= */

$ledgerRows = [];

$stmt = $conn->prepare("
    SELECT
        o.order_id,
        o.order_code,
        o.created_at,
        o.payment_method,

        oi.item_id,
        oi.product_id,
        oi.quantity,
        oi.price,

        COALESCE(p.sale_type, 'Each') AS sale_type,
        COALESCE(p.unit, '') AS unit,

        COALESCE(
            oi.subtotal,
            oi.quantity * oi.price
        ) AS line_total,

        COALESCE(
            p.product_name,
            CONCAT('Deleted product #', oi.product_id)
        ) AS product_name

    FROM orders o

    INNER JOIN order_items oi
        ON oi.order_id = o.order_id

    LEFT JOIN productservicesrentals p
        ON p.product_id = oi.product_id

    WHERE oi.seller_id = ?

    ORDER BY
        o.created_at ASC,
        o.order_id ASC,
        oi.item_id ASC
");

if (!$stmt) {
    error_log("Sales Ledger Prepare Error: " . $conn->error);
    $ledgerRowsJson = '[]';

} else {

    $stmt->bind_param("i", $user_id);

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $ledgerRows[] = $row;
    }

    $stmt->close();

    $ledgerRowsJson = json_encode(
        $ledgerRows,
        JSON_HEX_TAG
        | JSON_HEX_APOS
        | JSON_HEX_QUOT
        | JSON_HEX_AMP
        | JSON_UNESCAPED_UNICODE
        | JSON_INVALID_UTF8_SUBSTITUTE
    );

    if ($ledgerRowsJson === false) {

        error_log(
            "Sales Ledger JSON Error: " . json_last_error_msg()
        );

        $ledgerRowsJson = '[]';
    }
}

/* =========================================================
  DAILY STATS
  Today's seller sales
  ========================================================= */

$dailySales = 0;
$dailyOrders = 0;
$dailyProducts = 0;
$dailyCash = 0;
$dailyBank = 0;

$stmt = $conn->prepare("
  SELECT
      COUNT(DISTINCT o.order_id) AS daily_orders,

      COUNT(DISTINCT oi.product_id) AS daily_products,

      COALESCE(SUM(oi.quantity * oi.price), 0) AS daily_sales,

      COALESCE(
          SUM(
              CASE
                  WHEN LOWER(o.payment_method) = 'cash'
                  THEN (oi.quantity * oi.price)
                  ELSE 0
              END
          ),
          0
      ) AS daily_cash,

      COALESCE(
          SUM(
              CASE
                  WHEN LOWER(o.payment_method) = 'mpesa'
                  THEN (oi.quantity * oi.price)
                  ELSE 0
              END
          ),
          0
      ) AS daily_bank

  FROM order_items oi

  INNER JOIN orders o
      ON oi.order_id = o.order_id

  WHERE oi.seller_id = ?
    AND DATE(o.created_at) = CURDATE()
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result) {
  $row = $result->fetch_assoc();

  $dailyOrders   = (int)($row['daily_orders'] ?? 0);
  $dailyProducts = (int)($row['daily_products'] ?? 0);
  $dailySales    = (float)($row['daily_sales'] ?? 0);
  $dailyCash     = (float)($row['daily_cash'] ?? 0);
  $dailyBank     = (float)($row['daily_bank'] ?? 0);
}

$stmt->close();

/* =========================================================
  DAILY STOCK STATUS
========================================================= */

$stmt = $conn->prepare("
  SELECT
      COALESCE(SUM(CASE WHEN stock_quantity <= 0 THEN 1 ELSE 0 END), 0)
          AS out_of_stock,

      COALESCE(SUM(
          CASE
              WHEN stock_quantity > 0
                AND stock_quantity <= 5
              THEN 1
              ELSE 0
          END
      ), 0)
          AS low_stock

  FROM productservicesrentals

  WHERE user_id = ?
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result) {
  $stockRow = $result->fetch_assoc();

  $dailyOutOfStock = (int)($stockRow['out_of_stock'] ?? 0);
  $dailyLowStock   = (int)($stockRow['low_stock'] ?? 0);
}

$stmt->close();

// Count seller's orders
// One order = one count, regardless of number of products
$countStmt = $conn->prepare("
  SELECT COUNT(DISTINCT o.order_id) AS activeOrders
  FROM orders o
  INNER JOIN order_items oi
      ON oi.order_id = o.order_id
  LEFT JOIN users u
      ON o.buyer_id = u.user_id
  INNER JOIN productservicesrentals p
      ON oi.product_id = p.product_id
  WHERE seller_id = ?
    AND order_status = 'pending'
");

$countStmt->bind_param("i", $user_id);
$countStmt->execute();

$countResult = $countStmt->get_result();

$activeOrders = 0;

if ($countResult && $countResult->num_rows === 1) {
  $row = $countResult->fetch_assoc();
  $activeOrders = (int)$row['activeOrders'];
}

$countStmt->close();

// Prepare display value
$displayCount = $activeOrders > 9 ? "9+" : $activeOrders;

$walletType = 'seller';

$stmt = $conn->prepare("
  SELECT balance 
  FROM wallets 
  WHERE user_id = ? AND wallet_type = ? 
  LIMIT 1
");
$stmt->bind_param("is", $user_id, $walletType);
$stmt->execute();
$stmt->bind_result($walletBalance);
$walletExists = $stmt->fetch();
$stmt->close();

// If wallet does not exist → initialize it
if (!$walletExists) {
  $walletBalance = 0;

  $stmt = $conn->prepare("
      INSERT INTO wallets 
      (user_id, wallet_type, balance, total_transacted, created_at, updated_at)
      VALUES (?, ?, 0, 0, NOW(), NOW())
  ");
  $stmt->bind_param("is", $user_id, $walletType);
  $stmt->execute();
  $stmt->close();
}

$minWithdrawal = 500;

$isEligible = $walletBalance >= $minWithdrawal;
$withdrawStatus = $isEligible ? "Eligible" : "Not Eligible";
$withdrawClass = $isEligible ? "green" : "red";

// Fetch seller orders summary - LAST 28 DAYS
$stmt = $conn->prepare("
  SELECT 
      COUNT(DISTINCT oi.order_id) AS total_orders,

      COUNT(DISTINCT CASE 
          WHEN oi.order_status = 'pending' 
          THEN oi.order_id 
      END) AS processing_orders,

      COUNT(DISTINCT CASE 
          WHEN oi.order_status = 'shipped' 
          THEN oi.order_id 
      END) AS shipped_orders,

      COUNT(DISTINCT CASE 
          WHEN oi.order_status = 'delivered' 
          THEN oi.order_id 
      END) AS delivered_orders

  FROM order_items oi

  INNER JOIN orders o 
      ON oi.order_id = o.order_id

  WHERE oi.seller_id = ?

    AND o.created_at >= DATE_SUB(NOW(), INTERVAL 28 DAY)
");

$stmt->bind_param("i", $user_id);

$stmt->execute();

$result = $stmt->get_result();

$row = $result->fetch_assoc();


$totalOrders      = (int)($row['total_orders'] ?? 0);
$processingOrders = (int)($row['processing_orders'] ?? 0);
$shippedOrders    = (int)($row['shipped_orders'] ?? 0);
$deliveredOrders  = (int)($row['delivered_orders'] ?? 0);

$stmt->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['withdraw_wallet'])) {

  $walletType = 'seller'; // seller always uses seller wallet
  $error = '';
  $success = '';

  $withdrawAmount = $_POST['withdraw_sales_amount'] ?? '';

  // 1️⃣ Ensure the seller has a wallet
  $stmt = $conn->prepare("SELECT wallet_id, balance FROM wallets WHERE user_id = ? AND wallet_type = ? LIMIT 1");
  $stmt->bind_param("is", $user_id, $walletType);
  $stmt->execute();
  $stmt->bind_result($walletId, $walletBalance);
  $walletExists = $stmt->fetch();
  $stmt->close();

  $balance = $walletBalance;
  $min = $minWithdrawal;

  if (!$walletExists) {
    // Create a new wallet
    $stmt = $conn->prepare("
      INSERT INTO wallets (user_id, wallet_type, balance, total_transacted, created_at, updated_at)
      VALUES (?, ?, 0, 0, NOW(), NOW())
    ");
    $stmt->bind_param("is", $user_id, $walletType);
    $stmt->execute();
    $walletId = $stmt->insert_id;
    $walletBalance = 0;
    $stmt->close();
  }

  if (empty($withdrawAmount) && $withdrawAmount !== '0') {
    $error = "Please enter a withdrawal amount!";
  } else {

    $withdrawAmount = floatval($withdrawAmount);

    // Max limit
    $maxWithdrawal = 100000.0;
    if ($withdrawAmount > $maxWithdrawal) {
        $error = "Maximum withdrawal allowed is KES $maxWithdrawal!";
    }

    // --- M-Pesa style fee ---
    if ($withdrawAmount <= 1000) {
        $fee = 40;
    } elseif ($withdrawAmount <= 10000) {
        $fee = 50 + 0.002 * $withdrawAmount;
    } elseif ($withdrawAmount <= 50000) {
        $fee = 100 + 0.0015 * $withdrawAmount;
    } else {
        $fee = 200 + 0.001 * $withdrawAmount;
    }

    $fee = round($fee, 2);
    $netAmount = $withdrawAmount - $fee;

    // Validation
    if (!$error) {
      if ($withdrawAmount < $min) {
        $error = "Minimum withdrawal is KES $min!";
      } elseif ($withdrawAmount > (float)$balance) {
        $error = "Insufficient balance. Your wallet balance is KES $balance!";
      } elseif ($netAmount <= 0) {
        $error = "Withdrawal amount must be greater than fee (KES $fee)!";
    }
    }
  }

  if (!$error) {

    $conn->begin_transaction();

    try {
      
      // 1️⃣ Deduct wallet
      $stmt = $conn->prepare("
        UPDATE wallets 
        SET balance = balance - ? 
        WHERE user_id = ? AND wallet_type = ? AND balance >= ? LIMIT 1
      ");
      $stmt->bind_param("disd", $withdrawAmount, $user_id, $walletType, $withdrawAmount);
      $stmt->execute();

      if ($stmt->error) {
        throw new Exception("Update error: " . $stmt->error);
      }

      if ($stmt->affected_rows === 0) {
        throw new Exception("No rows updated. Check wallet_type or balance.");
      }
      $stmt->close();
      $sourceType = "seller_withdrawal";
      $description = "Withdrawal request";

      // 2️⃣ financial_transactions
      $stmt = $conn->prepare("
        INSERT INTO financial_transactions 
        (source_type, source_id, wallet_id, payer_id, receiver_id, transaction_type, amount, currency, status, description, created_at)
        VALUES (?, ?, ?, ?, ?, 'withdrawal', ?, 'KES', 'pending', ?, NOW())
      ");
      $stmt->bind_param(
        "siiiids",
        $sourceType,
        $user_id,
        $walletId,
        $user_id,
        $user_id,
        $withdrawAmount,
        $description
      );
      $stmt->execute();
      $transactionId = $conn->insert_id;
      $stmt->close();

      // 3️⃣ withdrawals
      $stmt = $conn->prepare("
        INSERT INTO withdrawals (user_id, wallet_id, amount, fee, net_amount, status, transaction_id, requested_at, currency)
        VALUES (?, ?, ?, ?, ?, 'pending', ?, NOW(), 'KES')
      ");
      $stmt->bind_param("iidddi", $user_id, $walletId, $withdrawAmount, $fee, $netAmount, $transactionId);
      $stmt->execute();
      $withdrawalId = $stmt->insert_id;
      $stmt->close();

      // 4️⃣ withdrawal_logs
      $stmt = $conn->prepare("
        INSERT INTO withdrawal_logs 
        (withdrawal_id, performed_by, note, created_at)
        VALUES (?, ?, ?, NOW())
      ");

      $note = "Seller requested withdrawal of KES $withdrawAmount, net KES $netAmount, fee KES $fee";

      $stmt->bind_param("iis", $withdrawalId, $user_id, $note);
      $stmt->execute();
      $stmt->close();

      $conn->commit();

      $success = "Withdrawal request of KES $withdrawAmount submitted successfully. You will receive KES $netAmount after fees! <span class='redirect-msg'></span>";

    } catch (Exception $e) {
      $conn->rollback();
      $error = "Withdrawal failed: " . $e->getMessage();
    }
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order_status'])) {

  $itemId = intval($_POST['item_id']);
  $newStatus = $_POST['status'];

  // Only allow valid statuses
  if (!in_array($newStatus, ['shipped', 'delivered'])) {
      echo json_encode(['success' => false, 'message' => 'Invalid status']);
      exit();
  }

  if ($newStatus === 'shipped') {
      $stmt = $conn->prepare("
          UPDATE order_items 
          SET order_status = 'shipped', shipped_at = NOW()
          WHERE item_id = ? AND seller_id = ?
      ");
  } else { // Delivered
      $stmt = $conn->prepare("
          UPDATE order_items 
          SET order_status = 'delivered', delivered_at = NOW()
          WHERE item_id = ? AND seller_id = ?
      ");
  }

  $stmt->bind_param("ii", $itemId, $user_id);

  if ($stmt->execute()) {
      echo json_encode(['success' => true, 'order_id' => $itemId, 'new_status' => $newStatus]);
  } else {
      echo json_encode(['success' => false, 'message' => 'Failed to update status']);
  }

  $stmt->close();
  exit(); // Stop the script so no extra HTML or headers are sent
}

if (isset($_POST['action']) && $_POST['action'] === 'mark_shipped') {

  header('Content-Type: application/json'); // ✅ IMPORTANT

  $orderId = intval($_POST['order_id']);

  $stmt = $conn->prepare("
    UPDATE order_items SET order_status = 'shipped', shipped_at = NOW() 
    WHERE order_id = ?
  ");
  $stmt->bind_param("i", $orderId);

  if ($stmt->execute()) {
      echo json_encode([
          'success' => true,
          'status' => 'shipped'
      ]);
  } else {
      echo json_encode([
          'success' => false,
          'error' => $stmt->error
      ]);
  }

  exit; // ✅ MUST STOP EVERYTHING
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

  <!-- jQuery + DataTables JS -->
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

  <title>Seller Page | Makethub</title>
</head>
<body>
  
  <!-- =========================================================
    CAMERA MODAL
    ========================================================= -->

  <div id="cameraModal" class="camera-modal" >
    <div class="camera-box">
      <div class="camera-header">
        <span>
          <img src="Images/Makethub Logo.png" alt="Makethub Logo" width="28"> Take Product Photo
        </span>
        <button type="button" id="closeCameraButton" class="camera-close">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>
      <div class="camera-view"> 
        <video id="cameraVideo" autoplay playsinline muted>
        </video>
        <canvas id="cameraCanvas" ></canvas>
      </div>
      <div class="camera-controls">
        <button type="button" id="capturePhotoButton" class="capture-photo-button">
          <span class="capture-circle"></span>
        </button>
      </div>
    </div>
  </div>
  <div class="confirmation-popup" id="confirmation-popup">
    <h3 id="popupTitle">Confirm Action</h3>
    <p id="popupMessage">Are you sure?</p>

    <div class="popup-actions">
      <button id="confirmAction" class="btn-confirm">Yes, Confirm</button>
      <button id="cancelAction" class="btn-cancel">Cancel</button>
    </div>
  </div>
  <div class="container">
    <!-- ALERT POPUP OVERLAY -->
    <div class="alertPopupOverlay" id="alertPopupOverlay">

    <div class="alert-popup" id="alert-popup">

        <div class="alert-popup-header">
        STORE BATTERY EMPTY
        </div>

        <div class="alert-popup-body">

        <div class="warning-icon">
            <i class="fa-solid fa-battery-empty"></i>
        </div>

        <div class="alert-popup-title">
            Recharge Your Store Battery
        </div>

        <div class="alert-popup-text">

            Your Makethub POS & Online Store battery has been depleted.

            To continue enjoying:

            • POS sales and checkout<br>
            • Online store orders<br>
            • Product management<br>
            • Inventory tracking<br>
            • Sales reports and analytics<br>
            • Other premium business tools

            Your store battery must be recharged.

            Once payment is confirmed, your battery will be refilled for another 28 days.

        </div>

        <div class="buttons">

            <a href="/sellerPage" class="cancel">
            Later
            </a>

            <a href="#" class="activate" onclick="togglePaymentOption(); return false;">
                Recharge Battery
            </a>

        </div>

        </div>

    </div>

    </div>
    <header class="pgHeader">
      <section>
        <div class="sContainer seller">
          <div class="sCrh">
            <img src="<?php echo $safeProfileImage; ?>" alt="Profile" class="avatar-img">
            <p class="wcmTxt">
                Welcome to,<br>
                <span><?php echo $safeBusinessName; ?></span>
            </p>
          </div>
          <div class="sClh">
            <div class="days-battery" id="daysBattery" onclick="<?= $hasActiveBattery ? 'toggleSellerWithdrawals()' : 'showSellerBatteryPopup()' ?>">
              <div class="days-battery-fill" id="daysBatteryFill"></div>
            </div>
          </div>
        </div>
        <div class="rhs">
          <a class="lkOdr" onclick="toggleSellerOrdersTrack()">
            <div class="odrIconDiv">
              <i class="fa-brands fa-first-order-alt"></i>
              <p><?= $displayCount ?></p>
            </div>
            <p>Order(s)</p>
          </a>
          <select name="county">
            <option value="<?= htmlspecialchars($county) ?>" selected>
              <?= htmlspecialchars($county) ?>
            </option>
          </select>
          <a href="helpCentre.php" class="help-icon">
            <i class="fa-regular fa-circle-question"></i>
            <p>Help&nbsp;Centre</p>
          </a>
          <div class="profile-icon">
            <i class="fa-regular fa-user" onclick="toggleProfileOption()"></i>
            <p class="profile-text">Profile</p>
            <div class="profileOption" id="profileOption">
              <?php if ($safeProfileImage !== $defaultAvatar): ?>
                <img src="<?php echo $safeProfileImage; ?>" class="avatar-img large">
              <?php else: ?>
                <p class="avatar-letter large"><?php echo $safeLetter; ?></p>
              <?php endif; ?>

              <a href="userProfile.php"><i class="fa-solid fa-eye"></i>View Profile</a>
              <a href="logout.php"><i class="fa-solid fa-arrow-right-from-bracket"></i>Logout</a>
            </div>
          </div>
          <img src="Images/Kenya Flag.png" alt="Kenya Flag" width="40">
        </div>
      </section>
      <div class="overlay" onclick="toggleProfileOption()" id="overlay1"></div>
    </header>
    <div class="payOverlay" onclick="togglePaymentOption()" id="payOverlay"></div>

    <form class="paymentContainer" action="" id="paymentContainer">

        <!-- AUTOMATIC PAYMENT -->
        <div class="autoPyDiv">

            <div class="hetch1">
                <h1>Choose&nbsp;Account</h1>
                <span>You can set your default account in settings</span>
            </div>

            <p class="successPrompt" id="stkSuccessPrompt"></p>

            <!-- REGISTERED MPESA NUMBER -->
            <label class="radio-container mpesa">

                <div class="rightDiv">

                    <img
                        src="Images/M-PESA_LOGO-01.svg.png"
                        alt="Mpesa Logo"
                        width="60"
                    >

                    <p>
                        MPESA
                        <br>
                        <span id="registeredMpesaNumber">
                            Loading registered number...
                        </span>
                    </p>

                </div>

                <input
                    type="radio"
                    name="payment"
                    value="mpesa"
                    checked
                >

                <span class="checkmark"></span>

            </label>

            <!-- ALTERNATIVE PHONE NUMBER -->
            <div class="inp-box send-number-box">

                <span>Other payment number</span>

                <div class="send-number-row">

                    <input
                        type="tel"
                        id="alternativeMpesaNumber"
                        name="mpesa_phone"
                        placeholder="Enter number here"
                        autocomplete="tel"
                        inputmode="tel"
                    >

                </div>

            </div>

            <!-- SHARED CONTINUE BUTTON -->
            <button id="btrPayBtn" type="submit">
                Continue
            </button>

            <div class="or-divider">or</div>

            <!-- SWITCH PHONE NUMBER -->
            <button
                id="antrNoTxt"
                type="button"
            >
                <i class="fa-solid fa-mobile-screen-button"></i>
                Pay with another number
            </button>

            <!-- MANUAL PAYMENT -->
            <button
                class="mnulPay-btn"
                type="button"
            >
                Manual Payment
            </button>

            <a
                href="#"
                onclick="togglePaymentOption(); return false;"
                data-tab="dashboard"
            >
                Cancel&nbsp;payment
            </a>

        </div>

        <!-- MANUAL PAYMENT -->
        <div class="mnulPyDiv">

            <!-- TILL DETAILS -->
            <section class="till-section">

                <p class="till-label">
                    M-PESA Buy Goods Till Number
                </p>

                <div class="till-number" id="tillNumber">
                    1774156
                </div>

                <p class="business-name">
                    <i class="fa-solid fa-store"></i>
                    MAKETHUB TALES
                </p>

                <div
                    class="copy-button"
                    id="copyTillButton"
                    role="button"
                    tabindex="0"
                >
                    <i class="fa-regular fa-copy"></i>
                    <span>Copy Till Number</span>
                </div>

            </section>

            <!-- PAYMENT INSTRUCTIONS -->
            <section class="instructions">

                <h2>Manual Payment</h2>

                <p class="instructions-subtitle">
                    Follow the steps on your phone.
                </p>

                <ol class="instruction-list">

                    <p>1. Go to the <strong>M-PESA</strong> menu on your phone.</p>

                    <p>2. Select <strong>Lipa na M-PESA</strong>.</p>

                    <p>3. Choose <strong>Buy Goods and Services</strong>.</p>

                    <p>
                        4. Enter the Till Number
                        <strong>1774156</strong>.
                    </p>

                    <p>
                        5. Enter the amount to pay
                        <strong id="manualAmount">Loading amount...</strong>.
                    </p>

                    <p>
                        6. Enter your M-PESA PIN and confirm payment to
                        <strong>MAKETHUB TALES</strong>.
                    </p>

                </ol>

            </section>

            <!-- TRANSACTION CODE -->
            <div class="inp-box send-code-box">

                <span>Transaction code</span>

                <div class="send-code-row">

                    <input
                        type="text"
                        id="manualTransactionCode"
                        placeholder="Enter M-Pesa transaction code"
                        maxlength="20"
                        autocomplete="off"
                    >

                    <button
                        type="button"
                        id="trCSndBtn"
                        title="Send transaction code"
                    >
                        <i class="fa-solid fa-share"></i>
                        Send
                    </button>

                </div>

            </div>

            <!-- MANUAL PAYMENT ACTIONS -->

            <div class="respnZ">
                <span class="respnZ-span" id="manualPaidBtn">I have paid 🎉</span>

                <div id="manualGoBack" onclick="toggleOrderMarket()">
                    <i class="fa-solid fa-circle-arrow-left" data-tab="products"></i> <span>Go&nbsp;Back</span>
                </div>
            </div>

            <!-- FOOTER -->
            <div class="payment-footer">

                <i class="fa-solid fa-shield-halved"></i>

                Please verify all payment details before sending money.

            </div>

        </div>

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

    <div id="slsDetlsOverlay" class="slsDetlsOverlay"></div>

    <!-- =========================================================
        ORDER DETAILS OVERLAY
        Keep this only once in your page.
    ========================================================= -->

    <div
        id="slsDetlsOverlay"
        class="sls-detls-overlay"
    ></div>


    <!-- =========================================================
        ORDER BOTTOM SHEET
    ========================================================= -->

    <div
        id="orderSheet"
        class="order-sheet"
    >

        <!-- SHEET HANDLE -->

        <div class="sheet-handle"></div>


        <!-- =====================================================
            HEADER
        ===================================================== -->

        <div class="sheet-header">

            <div class="sheet-title">

                <strong id="sheetOrderNumber">
                    Order #MH-1048
                </strong>

                <span id="sheetOrderDate"></span>

            </div>


            <button
                type="button"
                id="closeOrderSheet"
                class="sheet-close"
                aria-label="Close order details"
            >

                <i class="fa-solid fa-xmark"></i>

            </button>

        </div>


        <!-- =====================================================
            SHEET CONTENT
        ===================================================== -->

        <div class="sheet-content">


            <!-- =================================================
                CUSTOMER INFORMATION
            ================================================= -->

            <div class="customer-card">

                <div
                    class="customer-card-name"
                    id="sheetCustomerName"
                ></div>


                <div
                    class="customer-card-phone"
                    id="sheetCustomerPhone"
                ></div>

            </div>


            <!-- =================================================
                ORDER PRODUCTS
            ================================================= -->

            <div class="items-title">
                Products
            </div>


            <!--
                JavaScript dynamically generates
                all product rows inside this container.
            -->

            <div id="sheetItems"></div>


            <!-- =================================================
                ORDER TOTALS
            ================================================= -->

            <div class="order-totals">


                <!-- SUBTOTAL -->

                <div class="total-row">

                    <span>
                        Subtotal
                    </span>

                    <span id="sheetSubtotal">
                        KES 0.00
                    </span>

                </div>


                <!-- DELIVERY -->

                <div class="total-row">

                    <span>
                        Delivery
                    </span>

                    <span>
                        KES 0.00
                    </span>

                </div>


                <!-- GRAND TOTAL -->

                <div class="total-row grand-total">

                    <span>
                        Total
                    </span>

                    <span id="sheetTotal">
                        KES 0.00
                    </span>

                </div>


            </div>


            <!-- =================================================
                PAYMENT INFORMATION
            ================================================= -->

            <div class="payment-information">


                <!-- PAYMENT METHOD -->

                <div class="payment-information-row">

                    <span>
                        Paid by
                    </span>

                    <span id="sheetPaymentMethod"></span>

                </div>


                <!-- PAYMENT STATUS -->

                <div class="payment-information-row">

                    <span>
                        Payment status
                    </span>

                    <span id="sheetPaymentStatus"></span>

                </div>


            </div>


        </div>


        <!-- =====================================================
            SHEET FOOTER
        ===================================================== -->

        <div class="sheet-footer">

            <button
                type="button"
                id="printReceiptButton"
                class="print-receipt-button"
            >

                <i class="fa-solid fa-print"></i>

                Print Receipt

            </button>

        </div>


    </div>

    <!-- =========================================================
        PRINT RECEIPT
        ========================================================= -->

    <div id="printReceipt">

        <div class="receipt-content">

            <div class="receipt-header"
                style="
                "
            >
                <img src="Images/Makethub Logo.png" alt="Makethub Logo" width="25"> <h4 id="printShopName">SUPER FASHIONS</h4>
            </div>

            <div class="headerSpn">
                Makethub Online Store
            </div>
            
            <div class="receipt-details"
                style="
                    border-bottom:1px dashed #000;
                    padding:7px 0;
                    font-size:11px;
                "
            >

                <div>
                    Receipt:
                    <strong id="printReceiptNumber">
                        #MH-1048
                    </strong>
                </div>

                <div>Date:

                    <span id="printReceiptDate">
                        Aug 28, 2026 • 14:32
                    </span>
                </div>

                <div>
                    Buyer:
                    <span id="printCustomerName">
                        John Mwangi
                    </span>
                </div>

            </div>


            <div class="print-items"
                id="printItems"
            >


                <div>

                    <span>
                        Premium Body Lotion × 2
                    </span>

                    <strong>
                        KES&nbsp;2,400
                    </strong>

                </div>


                <div>

                    <span>
                        Beauty Face Cream × 1
                    </span>

                    <strong>
                        KES&nbsp;650
                    </strong>

                </div>


                <div>

                    <span>
                        2 Metres Carpet
                    </span>

                    <strong>
                        KES&nbsp;400
                    </strong>

                </div>

            </div>
            <div class="slSbSumry"> 
                <div class="total-row">

                    <span>
                        Subtotal
                    </span>

                    <span>
                        KES 2,350.00
                    </span>

                </div><!-- 


                <div class="total-row discount">

                    <span>
                        Discount
                    </span>

                    <span>
                        - KES 0.00
                    </span>

                </div> -->


                <div class="total-row tax">

                    <span>
                        Tax
                    </span>

                    <span>
                        KES 0.00
                    </span>

                </div>

            </div>

            <div class="totalFDiv">

                <div
                    style="
                        display:flex;
                        justify-content:space-between;
                    "
                >

                    <span>
                        Total
                    </span>

                    <strong>
                        KES 3,450
                    </strong>

                </div>

                <div
                    style="
                        display:flex;
                        justify-content:space-between;
                        margin-top:4px;
                    "
                >

                    <span>
                        Paid by
                    </span>

                    <span>
                        Cash
                    </span>

                </div>

            </div>


            <div class="thankYouNote">

                THANK YOU FOR SHOPPING WITH US!

                <br>

                www.makethub.com

            </div>

        </div>

    </div>
    <main class="buyerMain" id="sellerMain">
      <div id="subGOverlay" class="subGOverlay"></div>
      <form
        action=""
        method="POST"
        class="subG-form"
        id="subGroupForm"
      >

        <h3>
            Add sub group

            <span
                id="closeSubGroupPopup"
                role="button"
                tabindex="0"
            >
                <i class="fa-solid fa-xmark"></i>
            </span>
        </h3>


        <!-- ERROR MESSAGE -->

        <p
            class="errorMessage"
            id="subGroupMessage"
            style="display:none;"
        ></p>


        <!-- SUCCESS MESSAGE -->

        <p
            class="successMessage"
            id="subGroupSuccessMessage"
            data-redirect="/sellerPage"
            style="display:none;"
        ></p>


        <label for="subgroup">
            Enter Sub Group Name
        </label>


        <input
            type="text"
            id="subgroup"
            name="subgroup"
            value="<?= htmlspecialchars($subGroupName, ENT_QUOTES) ?>"
            placeholder="eg. Cups"
            maxlength="100"
            autocomplete="off"
            required
        >


        <input
            type="hidden"
            name="company_category"
            id="subGroupCompanyCategory"
        >


        <input
            type="hidden"
            name="parent_id"
            id="subGroupParentId"
        >


        <input
            type="hidden"
            name="add_sub_group"
            value="1"
        >


        <button type="submit">
            Add
        </button>

      </form>
      <script src="assets/js/tab-system.js" type="text/javascript" defer></script>
      <div class="tabs-container" id="toggleMarketTypeTab">
        <div class="tabs">
          <button class="tab-btn" data-tab="salesboard">Salesboard</button>
          <button class="tab-btn" data-tab="my-sales">My&nbsp;Book</button>
          <button class="tab-btn" data-tab="products">My&nbsp;Store</button>
          <!-- <button class="tab-btn" data-tab="funds">Funds</button> -->
        </div>

        <div class="tab-content">
         <!--  <div style="margin:20px 0;">
            <a href="?download_qr=1" 
              style="padding:12px 20px;background:#000;color:#fff;text-decoration:none;border-radius:8px;">
              📥 Download Shop QR Sticker
            </a>

            <br><br>

            <img src="<?php echo $qrImageUrl; ?>" width="150" style="border:5px solid #eee;">
          </div> -->


          <div id="products" class="tab-panel">
            <div class="tab-top">
              <button id="restockBtn">
                <span>Restock</span>&nbsp;<i class="fa-solid fa-warehouse"></i>
              </button>
                <div class="search-box">
                    <span class="search-icon">⌕</span>

                    <input
                        type="search"
                        class="storeSearchInput"
                        data-store-search
                        placeholder="Search products in your store..."
                        autocomplete="off"
                    >

                    <div
                        type="button"
                        class="search-clear"
                        data-clear-store-search
                        aria-label="Clear search"
                    >✕</div>
                </div>
              <button onclick="toggleProductsAdd(true)">
                <i class="fa fa-plus"></i>&nbsp;<span>Add&nbsp;Product</span>
              </button>

            </div>
            
            <div class="search-box search-box-mobile">
                <span class="search-icon">⌕</span>

                <input
                    type="search"
                    class="storeSearchInput"
                    data-store-search
                    placeholder="Search products in your store..."
                    autocomplete="off"
                >

                <button
                    type="button"
                    class="search-clear"
                    data-clear-store-search
                    aria-label="Clear search"
                >✕</button>
            </div>
            
            <div class="store-page" id="myStorePage">
              

              <div class="categorical-navigation"> 
                <!-- =================================================
                  COMPANY CATEGORY
                ================================================== --> 
                <div
                    class="category-side company-side"
                    id="companyCategorySide">


                    <button
                        type="button"
                        class="category-crumb"
                        id="companyCategoryButton">

                        <span id="companyCategoryText">
                          HOME ITEMS
                        </span>
                        <span class="category-arrow"></span>
                    </button>


                    <!-- COMPANY POPUP -->

                    <div class="category-popup company-popup">

                        <div class="popup-title">
                          General Categories
                        </div>
                        <?php

                        /*
                        * Your company categories can remain
                        * whatever your existing system uses.
                        */

                        $companyCategories = [
                            'HOME ITEMS',
                            'FASHION',
                            'FOOD',
                            'STATIONERY',
                            'ELECTRONICS',
                            'BEAUTY'
                        ];

                        foreach ($companyCategories as $index => $company):

                        ?>

                            <button
                                type="button"
                                class="category-option <?= $index === 0 ? 'active' : '' ?>"
                                data-company="<?= htmlspecialchars($company) ?>">

                                <?= htmlspecialchars($company) ?>

                            </button>

                        <?php endforeach; ?>
                    </div>

                </div>


                <!-- CHEVRON -->

                <div class="category-separator"></div>


                <!-- =================================================
                      SELLER CUSTOM CATEGORY
                ================================================== -->

                <div
                    class="category-side seller-side"
                    id="sellerCategorySide">

                    <button
                        type="button"
                        class="category-crumb"
                        id="sellerCategoryButton">

                        <span id="sellerCategoryText">
                            All
                        </span>

                        <span class="category-arrow"></span>

                    </button>


                    <!-- SELLER POPUP -->

                    <div class="category-popup seller-popup">
                      <div class="popup-title">
                          Custom Categories
                      </div>
                      <div id="sellerCategoryOptions"></div>
                    </div>

                </div>

              </div>



              <!-- =====================================================
                  MINI NAVIGATION
              ====================================================== -->

              <div class="mini-navigation-wrapper">

                <div class="mini-navigation-scroll">

                    <nav
                      class="mini-navigation"
                      id="miniNavigation">

                      <button type="button" class="mini-nav-item active" data-category-id="all">

                        All

                      </button>

                      <button class="subgrou-add-btn">
                        <i class="fa fa-plus"></i>Add sub group
                      </button>
                      
                      <!-- SLIDING INDICATOR -->
                      <span
                          class="mini-nav-indicator"
                          id="miniNavIndicator">
                      </span>
                    </nav>
                </div>
              </div>
              <!-- =====================================================
                  PRODUCTS HEADER
              ====================================================== -->
              <div class="products-header">

                <h2
                    class="products-title"
                    id="productsTitle">

                    All Products

                </h2>

                <span
                    class="products-count"
                    id="productsCount">

                    0 products

                </span>

              </div>
            </div>

            <!-- PRODUCTS GRID -->
            <div class="products-grid" id="productsGrid">
              <?php if (!empty($products)): ?>
                <?php foreach ($products as $product): ?>
                    .
                
                  <div class="subMvFlder">
                    <div class="card-contain"
                        data-product-id="<?= (int) $product['product_id'] ?>"
                        data-company-category="<?= htmlspecialchars($product['category'], ENT_QUOTES, 'UTF-8') ?>"
                        data-custom-category-id="<?= (int)($product['custom_category_id'] ?? 0) ?>"
                        data-custom-subcategory-id="<?= (int)($product['custom_subcategory_id'] ?? 0) ?>">
                    
                    <div class="card">
                      <img src="<?= htmlspecialchars($product['image_path']) ?>" loading="lazy" decoding="async" alt="<?= htmlspecialchars($product['product_name']) ?>">
                      <div class="card-body">
                        <div class="price buying">KES <?= number_format($product['buying_price'], 2) ?></div>
                        <div class="price">KES <?= number_format($product['selling_price'], 2) ?></div>
                        <div class="perDiv">
                            <?php if (strcasecmp(trim($product['unit']), 'Each') === 0): ?>
                                Each
                            <?php else: ?>
                                Per <?= htmlspecialchars($product['unit']) ?>
                            <?php endif; ?>
                        </div>
                        <div class="stock <?= ((float)$product['stock_quantity'] > 5) ? 'in-stock' : (((float)$product['stock_quantity'] > 0) ? 'low-stock' : 'out-stock') ?>">
                            <?php
                            $stockP = (float)$product['stock_quantity'];

                            if ($stockP >= 100) {

                                echo '<strong>99+</strong>';

                            } elseif ($stockP <= 0) {

                                echo '<strong>0</strong>';

                            } else {

                                // Get the whole-number part
                                $whole = (int)$stockP;

                                // Get the decimal part without rounding the stock itself
                                $decimal = $stockP - $whole;

                                // Convert decimal to quarter
                                if ($decimal >= 0.875) {
                                    $whole++;
                                    $fractionText = '';

                                } elseif ($decimal >= 0.625) {
                                    $fractionText = '¾';

                                } elseif ($decimal >= 0.375) {
                                    $fractionText = '½';

                                } elseif ($decimal >= 0.125) {
                                    $fractionText = '¼';

                                } else {
                                    $fractionText = '';
                                }

                                if ($whole === 0) {
                                    $displayStock = $fractionText ?: '0';
                                } else {
                                    $displayStock = $whole . $fractionText;
                                }

                                echo '<strong>' . htmlspecialchars($displayStock) . '</strong>';
                            }
                            ?>
                        </div>
                      </div>
                      <div class="card-actions">
                        <a href="/sellerPage?edit_product_id=<?= $product['product_id'] ?>" class="edit">
                          <i class="fa fa-pen"></i>
                        </a>
                        <form method="POST" onsubmit="return confirm('Are you sure you want to delete this product?')">
                          <input type="hidden" name="delete_product_id" value="<?= $product['product_id'] ?>">
                          <button type="submit" class="delete">
                              <i class="fa fa-trash"></i>
                          </button>
                        </form>
                      </div>
                    </div>
                    <div class="product-name"><?= htmlspecialchars($product['product_name']) ?></div>
                    </div>
                    <button class="comm-btn">
                        <i class="fas fa-ellipsis-vertical"></i>
                    </button>
                    <section>
                        <h2>Move to</h2>
                        <div class="subGroupList">
                        </div>
                    </section>
                  </div>
                <?php endforeach; ?>
                <div class="card-contain products-navigation-wrapper" id="productsNavigationWrapper">
                  <div class="products-navigation-card">
                      <div class="navigation-buttons">

                          <button
                              type="button"
                              class="navigation-button"
                              id="previousProducts"
                              aria-label="Previous products"
                          >
                              <svg viewBox="0 0 24 24" fill="none">
                                  <path
                                      d="M19 12H5"
                                      stroke="currentColor"
                                      stroke-width="2"
                                      stroke-linecap="round"
                                  />
                                  <path
                                      d="M11 6L5 12L11 18"
                                      stroke="currentColor"
                                      stroke-width="2"
                                      stroke-linecap="round"
                                      stroke-linejoin="round"
                                  />
                              </svg>
                          </button>

                          <button
                              type="button"
                              class="navigation-button"
                              id="nextProducts"
                              aria-label="Next products"
                          >
                              <svg viewBox="0 0 24 24" fill="none">
                                  <path
                                      d="M5 12H19"
                                      stroke="currentColor"
                                      stroke-width="2"
                                      stroke-linecap="round"
                                  />
                                  <path
                                      d="M13 6L19 12L13 18"
                                      stroke="currentColor"
                                      stroke-width="2"
                                      stroke-linecap="round"
                                      stroke-linejoin="round"
                                  />
                              </svg>
                          </button>

                      </div>

                      <div class="navigation-page" id="navigationPage">
                          Page 1 of 1
                      </div>

                      <div class="navigation-count" id="navigationCount">
                          0 products
                      </div>
                  </div>
                </div>
                <?php else: ?>
                    <p>No products uploaded yet. Click "Add Product" to start selling.</p>
                <?php endif; ?>
              </div>
            </div>


          <div id="rstckMain" class="tab-panel">
            <div class="tab-top sales">

                
              <p>Restock products</p>


              <button onclick="goBackToSellerPage()">
                <i class="fa-solid fa-circle-arrow-left"></i>&nbsp;<span>Go&nbsp;Back</span>
              </button>

            </div>


            <div class="app"><!-- 
            <header class="topbar">
                <div class="brand"><div class="brand-mark">mh</div><div>MAKETHUB<small>Seller dashboard / Inventory</small></div></div>
                <div class="top-actions"><button class="ghost-btn" id="refreshBtn">↻ Refresh list</button><button class="primary-btn" id="exportBtn">Export list ↓</button></div>
            </header> -->

            <section class="summary" aria-label="Restock summary">
                <div class="summary-item urgent">
                    <div class="summary-icon"><i class="fa-solid fa-exclamation"></i></div>
                    <div><strong id="outSummary">0</strong>
                    <span>Out of stock</span></div>
                </div>
                <div class="summary-item low">
                    <div class="summary-icon"><i class="fa-solid fa-arrow-trend-down"></i></div>
                    <div><strong id="lowSummary">0</strong><span>Running low</span></div>
                </div>
                <div class="summary-item demand">
                    <div class="summary-icon"><i class="fa-solid fa-arrow-trend-up"></i></div>
                    <div><strong id="demandSummary">0</strong>
                    <span>Demand recommendations</span>
                    </div>
                </div>
            </section>



            <div class="toolbar">
                <div class="search-wrap"><span>⌕</span><input id="searchInput" type="search" placeholder="Search product or product group…" aria-label="Search products"></div>
                <div class="toolbar-right"><label for="pageSize">Quantity display</label><select class="control" id="pageSize"><option value="5">5</option><option value="10">10</option><option value="15" selected>15</option><option value="20">20</option><option value="30">30</option></select></div>
            </div>

            <div id="categories">
                <section class="category urgent" id="outSection">
                <div class="category-head"><div class="category-title"><div class="category-symbol"><i class="fa-solid fa-exclamation"></i></div><div><h2>Out of stock</h2><p>Unavailable products.</p></div></div></div>
                <div class="product-grid" id="outGrid"></div>
                <div class="category-foot"><span class="page-note" id="outPageNote"></span><div class="pagination" id="outPagination"></div></div>
                </section>

                <section class="category low" id="lowSection">
                <div class="category-head"><div class="category-title"><div class="category-symbol"><i class="fa-solid fa-arrow-trend-down"></i></div><div><h2>Running low</h2><p>Stock is below the preferred level.</p></div></div></div>
                <div class="product-grid" id="lowGrid"></div>
                <div class="category-foot"><span class="page-note" id="lowPageNote"></span><div class="pagination" id="lowPagination"></div></div>
                </section>

                <section class="category demand" id="demandSection">
                <div class="category-head"><div class="category-title"><div class="category-symbol"><i class="fa-solid fa-arrow-trend-up"></i></div><div><h2>Recommended by demand</h2><p>Restock to meet demand.</p></div></div></div>
                <div class="product-grid" id="demandGrid"></div>
                <div class="category-foot"><span class="page-note" id="demandPageNote"></span><div class="pagination" id="demandPagination"></div></div>
                </section>
            </div>
            </div>

            <div class="modal-backdrop" id="restockModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
            <div class="modal">
                <div class="modal-head"><div><h2 id="modalTitle">Restock product</h2><p>Review current stock and enter the new total quantity.</p></div><button class="close-btn" id="closeModal" aria-label="Close dialog">×</button></div>
                <form id="restockForm">
                <div class="modal-body">
                    <div class="modal-product"><img id="modalImage" src="" alt=""><div><strong id="modalProductName"></strong><span id="modalProductGroup"></span></div></div>
                    <div class="stock-facts"><div class="fact"><span>Current quantity</span><strong id="modalCurrent">0</strong></div><div class="fact"><span>Suggested addition</span><strong id="modalSuggested">—</strong></div></div>
                    <label class="field-label" for="newQuantity">New total stock quantity</label>
                    <input class="quantity-input" type="number" id="newQuantity" min="0" step="any" required placeholder="Enter new total quantity">
                    <p class="help-text">Enter the total quantity you expect to have after restocking, not just the number of units being added.</p>
                    <div class="modal-actions"><button type="button" class="cancel-btn" id="cancelModal">Cancel</button><button type="submit" class="save-btn">Update stock</button></div>
                </div>
                </form>
            </div>
            </div>
            <div class="toast" id="toast" role="status"></div>
          </div>
          <div id="salesboard" class="tab-panel">
                
            <!-- =========================================================
                SALES HEADER
            ========================================================== -->

            <div class="tab-top">

                <p>

                    <strong>
                        Tap to sale
                        <i class="fa-solid fa-hand-pointer"></i>
                    </strong>
                </p>

                <div class="search-box search-box-desktop">
                    <span class="search-icon">⌕</span>

                    <input
                        type="search"
                        class="storeSearchInput"
                        data-store-search
                        placeholder="Search all your products..."
                        autocomplete="off"
                    >

                    <div
                        type="button"
                        class="search-clear"
                        data-clear-store-search
                        aria-label="Clear search"
                    >✕</div>
                </div>

                <div class="salesSideDiv">

                    <div class="salesCounter">

                        <i class="fa-solid fa-receipt"></i>

                        <p id="salesCounterValue">
                            0
                        </p>

                    </div><button onclick="toggleSalesDash()">
            Dashboard&nbsp;<span><i class="fa-solid fa-tags"></i></span>
            </button>

                </div>

            </div>

            <div class="search-box search-box-mobile">
                <span class="search-icon">⌕</span>

                <input
                    type="search"
                    class="storeSearchInput"
                    data-store-search
                    placeholder="Search all your products..."
                    autocomplete="off"
                >

                <button
                    type="button"
                    class="search-clear"
                    data-clear-store-search
                    aria-label="Clear search"
                >✕</button>
            </div>
            
            <!-- =========================================================
                SALES WRAPPER
            ========================================================== -->

            <div class="sales-wrapper">


                <!-- =====================================================
                    SALES STORE PAGE
                ====================================================== -->

                <div
                    class="store-page"
                    id="salesStorePage"
                >


                    <!-- =================================================
                        CUSTOM GROUP NAVIGATION
                        
                        NO COMPANY CATEGORY HERE
                    ================================================== -->

                    <div class="categorical-navigation">


                        <div
                            class="category-side seller-side"
                            id="salesSellerCategorySide"
                        >


                            <button
                                type="button"
                                class="category-crumb"
                                id="salesSellerCategoryButton"
                            >

                                <span id="salesSellerCategoryText">
                                    Select Group
                                </span>

                                <span class="category-arrow"></span>

                            </button>



                            <!-- =========================================
                                CUSTOM GROUP POPUP
                            ========================================== -->

                            <div
                                class="category-popup seller-popup"
                                id="salesSellerCategoryPopup"
                            >

                                <div class="popup-title">
                                    Custom Groups
                                </div>


                                <div
                                    id="salesSellerCategoryOptions"
                                ></div>

                            </div>

                        </div>

                    </div>



                    <!-- =================================================
                        SALES MINI NAVIGATION

                        ALL + SUBGROUPS + ADD SUBGROUP
                    ================================================== -->

                    <div
                        class="mini-navigation-wrapper"
                        id="salesMiniNavigationWrapper"
                    >

                        <div class="mini-navigation-scroll">

                            <nav
                                class="mini-navigation"
                                id="salesMiniNavigation"
                            >

                                <!-- JavaScript creates:
                                    All
                                    Subgroup 1
                                    Subgroup 2
                                    ...
                                    Add sub group
                                    Sliding indicator
                                -->

                            </nav>

                        </div>

                    </div>

                </div>



                <!-- =====================================================
                    NO PRODUCTS MESSAGE
                ====================================================== -->

                <div
                    id="salesNoProductsMessage"
                    style="display:none;"
                >

                    <p>
                        No products here.
                        Click "My Store" to add products.
                    </p>

                </div>


                <div
                    class="store-search-results"
                    id="storeSearchResults"
                    style="display:none;"
                >
                    <span id="storeSearchResultsText"></span>
                </div>
                <!-- =====================================================
                    PRODUCTS + CHECKOUT
                ====================================================== -->

                <div
                    class="offer-container"
                    id="salesOfferContainer"
                >


                    <!-- =================================================
                        PRODUCT GRID

                        IMPORTANT:
                        Product cards are rendered by PHP.

                        This preserves compatibility with your existing
                        checkout JavaScript.
                    ================================================== -->

                    <div
                        class="sales-grid"
                        id="salesProductsGrid"
                    >


                        <?php if (empty($products)): ?>

                            <p class="sales-empty-products">
                                No products here.
                                Click "Go Back" to update your store.
                            </p>

                        <?php else: ?>


                            <?php foreach ($products as $product): ?>


                                <?php

                                $productId =
                                    (int)$product['product_id'];


                                $salesProductName =
                                    htmlspecialchars(
                                        $product['product_name'] ?? '',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );

                                $price =
                                    (float)$product['selling_price'];

                                $salesProductStock =
                                    (float)$product['stock_quantity'];


                                $unit =
                                    htmlspecialchars(
                                        $product['unit'] ?? 'Each',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );


                                $imagePath =
                                    !empty($product['image_path'])
                                        ? htmlspecialchars(
                                            $product['image_path'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        )
                                        : 'Images/Makethub Logo.png';
                                /* =====================================================
                                PRODUCT REPRESENTATION
                                ===================================================== */

                                $representation = strtolower(
                                    trim($product['representation'] ?? 'image')
                                );

                                $productColor = trim(
                                    $product['product_color'] ?? ''
                                );

                                $productShape = strtolower(
                                    trim($product['product_shape'] ?? '')
                                );

                                // Validate HEX color
                                if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $productColor)) {
                                    $productColor = '#cccccc';
                                }

                                // Allowed shapes
                                $allowedShapes = [
                                    'circle',
                                    'square',
                                    'triangle',
                                    'diamond',
                                    'star'
                                ];

                                if (!in_array($productShape, $allowedShapes, true)) {
                                    $productShape = 'circle';
                                }


                                $salesProductCustomCategoryId =
                                    !empty($product['custom_category_id'])
                                        ? (int)$product['custom_category_id']
                                        : 0;


                                $displayStock =
                                    rtrim(
                                        rtrim(
                                            number_format(
                                                $salesProductStock,
                                                2,
                                                '.',
                                                ''
                                            ),
                                            '0'
                                        ),
                                        '.'
                                    );


                                if ($salesProductStock <= 0) {

                                    $stockClass =
                                        'out-stock';

                                } elseif ($salesProductStock <= 5) {

                                    $stockClass =
                                        'low-stock';

                                } else {

                                    $stockClass =
                                        'in-stock';

                                }

                                ?>


                                <!-- =====================================
                                    EXISTING CHECKOUT CARD

                                    DO NOT CHANGE THE CLASS NAMES.
                                    Your checkout JS uses them.
                                ====================================== -->

                                <div
                                    class="cardContainer"
                                    data-product-id="<?= $productId ?>"
                                    data-product-name="<?= $salesProductName ?>"
                                    data-price="<?= $price ?>"
                                    data-stock="<?= $salesProductStock ?>"
                                    data-available-stock="<?= $salesProductStock ?>"
                                    data-unit="<?= $unit ?>"
                                    data-custom-category-id="<?= $salesProductCustomCategoryId ?>" data-custom-subcategory-id="<?= $product['custom_subcategory_id'] ?>" data-search-name="<?= htmlspecialchars($product['product_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
    data-search-category="<?= htmlspecialchars($product['category'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
    data-search-brand="<?= htmlspecialchars($product['brand'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
    data-search-sku="<?= htmlspecialchars($product['sku'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
    data-search-barcode="<?= htmlspecialchars($product['barcode'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                >


                                <div class="productSalesCard">

                                    <?php if ($representation === 'image'): ?>

                                        <!-- IMAGE REPRESENTATION -->

                                        <img
                                            class="sales-product-image"
                                            src="<?= $imagePath ?>"
                                            alt="<?= $salesProductName ?>"
                                            loading="lazy"
                                        >

                                    <?php elseif ($representation === 'color'): ?>

                                        <!-- COLOR REPRESENTATION -->

                                        <div class="sales-product-visual sales-color-visual">

                                            <span
                                                class="sales-color-swatch"
                                                style="background-color: <?= htmlspecialchars($productColor, ENT_QUOTES, 'UTF-8') ?>;"
                                                title="<?= htmlspecialchars($productColor, ENT_QUOTES, 'UTF-8') ?>"
                                            ></span>

                                        </div>

                                    <?php elseif ($representation === 'shape'): ?>

                                        <!-- SHAPE REPRESENTATION -->

                                        <?php

                                        $shapeSymbols = [
                                            'circle'   => '●',
                                            'square'   => '■',
                                            'triangle' => '▲',
                                            'diamond'  => '◆',
                                            'star'     => '★'
                                        ];

                                        ?>

                                        <div class="sales-product-visual sales-shape-visual">

                                            <span class="sales-shape-symbol shape-<?= $productShape ?>">
                                                <?= $shapeSymbols[$productShape] ?>
                                            </span>

                                        </div>

                                    <?php else: ?>

                                        <!-- FALLBACK REPRESENTATION -->

                                        <img
                                            class="sales-product-image"
                                            src="Images/Makethub Logo.png"
                                            alt="<?= $salesProductName ?>"
                                        >

                                    <?php endif; ?>


                                    <!-- EXISTING STOCK INDICATOR -->

                                    <strong class="stock <?= $stockClass ?>">
                                        <?= $displayStock ?>
                                    </strong>

                                </div>

                                    <span class="product-price">
                                        KES&nbsp;<?= number_format($price, 2) ?>
                                    </span>

                                    <p class="product-name">
                                        <?= $salesProductName ?>
                                    </p>

                                    <!-- =================================
                                        EXISTING ADJUSTMENT POPUP
                                    ================================== -->

                                    <div class="adjust-popup">


                                        <div class="adjust-buttons">


                                            <button
                                                type="button"
                                                class="adjust-btn minus"
                                                data-value="-1"
                                            >
                                                -1
                                            </button>


                                            <button
                                                type="button"
                                                class="adjust-btn minus"
                                                data-value="-0.5"
                                            >
                                                -½
                                            </button>


                                            <button
                                                type="button"
                                                class="adjust-btn minus"
                                                data-value="-0.25"
                                            >
                                                -¼
                                            </button>


                                            <button
                                                type="button"
                                                class="adjust-btn zero"
                                                data-value="0"
                                            >
                                                0
                                            </button>


                                            <button
                                                type="button"
                                                class="adjust-btn plus"
                                                data-value="0.25"
                                            >
                                                +¼
                                            </button>


                                            <button
                                                type="button"
                                                class="adjust-btn plus"
                                                data-value="0.5"
                                            >
                                                +½
                                            </button>


                                            <button
                                                type="button"
                                                class="adjust-btn plus"
                                                data-value="1"
                                            >
                                                +1
                                            </button>


                                        </div>



                                        <div class="current-adjustment">

                                            <span class="quantity-value">
                                                0
                                            </span>


                                            <span class="quantity-unit">
                                                <?= $unit ?>
                                            </span>

                                        </div>



                                        <button
                                            type="button"
                                            class="add-list-btn"
                                        >
                                            Add to list
                                        </button>


                                    </div>


                                </div>


                            <?php endforeach; ?>
                            


                        <?php endif; ?>
                        <div
                            class="store-search-empty"
                            id="storeSearchEmpty"
                            style="display:none;"
                        >
                            <i class="fa-solid fa-magnifying-glass"></i>

                            <strong>No matching products found</strong>

                            <p>Try another product name, barcode, SKU or keyword.</p>

                            <button type="button" id="resetStoreSearch">
                                Clear search
                            </button>
                        </div>

                        <!-- =================================================
                            NAVIGATION CARD

                            JavaScript controls its visibility/content.
                            It is NOT permanently shown.
                        ================================================== -->

                        <div
                            class="products-navigation-card salesPageNav"
                            id="salesProductsNavigationCard"
                            style="display:none;"
                        >


                            <div class="navigation-buttons">


                                <button
                                    type="button"
                                    class="navigation-button"
                                    id="salesPreviousProducts"
                                    aria-label="Previous products"
                                >

                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                    >

                                        <path
                                            d="M19 12H5"
                                            stroke="currentColor"
                                            stroke-width="2"
                                            stroke-linecap="round"
                                        />

                                        <path
                                            d="M11 6L5 12L11 18"
                                            stroke="currentColor"
                                            stroke-width="2"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                        />

                                    </svg>

                                </button>



                                <button
                                    type="button"
                                    class="navigation-button"
                                    id="salesNextProducts"
                                    aria-label="Next products"
                                >

                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                    >

                                        <path
                                            d="M5 12H19"
                                            stroke="currentColor"
                                            stroke-width="2"
                                            stroke-linecap="round"
                                        />

                                        <path
                                            d="M13 6L19 12L13 18"
                                            stroke="currentColor"
                                            stroke-width="2"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                        />

                                    </svg>

                                </button>


                            </div>



                            <div
                                class="navigation-page"
                                id="salesNavigationPage"
                            >
                                Page 1 of 1
                            </div>


                            <div
                                class="navigation-count"
                                id="salesNavigationCount"
                            >
                                0 products
                            </div>


                        </div>


                    </div>



                    <!-- =================================================
                        CHECKOUT PANEL

                        RETAINED FOR YOUR EXISTING CHECKOUT JS
                    ================================================== -->

                    <div class="fSales-container">

                        <form class="cardFSales">


                            <div class="card-title">

                                Checkout List

                                <a
                                    href="javascript:void(0)"
                                    class="reset-btn"
                                >

                                    <i class="fa-solid fa-rotate-left"></i>

                                    Reset

                                </a>

                            </div>



                            <div
                                id="checkoutError"
                                class="checkout-error"
                            ></div>



                            <p class="emptyListP">

                                <i class="fa-solid fa-battery-empty"></i>

                                Click on a product to sale!...

                            </p>



                            <div
                                id="checkoutItems"
                                class="checkout-items"
                            ></div>



                            <div class="summary-row items-total ksh">

                                <span>
                                    Items Total
                                </span>

                                <span id="itemsTotal">
                                    KES 0.00
                                </span>

                            </div>



                            <div class="summary-row ksh">

                                <span>
                                    Delivery Fees
                                </span>

                                <span>
                                    0
                                </span>

                            </div>



                            <div class="summary-row ksh">

                                <span>
                                    Promotions
                                </span>

                                <span>
                                    0
                                </span>

                            </div>

                            <div class="summary-row ksh">

                                <span>
                                    Discount
                                </span>

                                <span>
                                    0
                                </span>
                                <button class="edit-discount-btn" type="button">

                                    Give Discount <i class="fa-solid fa-edit"></i>

                                </button>

                            </div>

                            <div class="summary-row total">

                                <span>
                                    Total
                                </span>

                                <span id="finalTotal">
                                    KES 0.00
                                </span>

                            </div>



                            <div class="payMethodDiv">

                                <label>
                                    Paid by
                                </label>


                                <div class="paidByDiv">


                                    <label class="money-method">

                                        <input
                                            type="radio"
                                            name="pmethod"
                                            value="cash"
                                            <?= ($saleType === 'cash') ? 'checked' : '' ?>
                                        >

                                        <div class="radio-dot"></div>

                                        Cash

                                    </label>

                                    <label class="money-method">

                                        <input
                                            type="radio"
                                            name="pmethod"
                                            value="mpesa"
                                            <?= ($saleType === 'mpesa') ? 'checked' : '' ?>
                                        >

                                        <div class="radio-dot"></div>

                                        M-Pesa

                                    </label>


                                </div>

                            </div>



                            <button
                                type="button"
                                id="checkoutButton"
                                class="checkout-order"
                                onclick="checkOutOrder()"
                            >

                                Record

                                <span id="checkoutTotal">
                                    KES 0.00
                                </span>

                            </button>


                        </form>

                    </div>


                </div>


            </div>
          </div>

<script>
/* ============================================================
   MAKETHUB RESTOCK MANAGEMENT
   Database-backed version for /sellerPage

   Features:
   - Real products from the PHP backend
   - Out-of-stock alerts
   - Low-stock alerts
   - Sales-demand recommendations
   - Product search
   - Pagination
   - Database stock updates
   - Existing modal and CSS preserved
============================================================ */

(function () {

    "use strict";

    /* ========================================================
       CONFIGURATION
    ======================================================== */

    const RESTOCK_ENDPOINT =
        window.location.pathname + window.location.search;

    const categoryConfig = {
        out: {
            grid: "outGrid",
            pagination: "outPagination",
            note: "outPageNote",
            summary: "outSummary"
        },

        low: {
            grid: "lowGrid",
            pagination: "lowPagination",
            note: "lowPageNote",
            summary: "lowSummary"
        },

        demand: {
            grid: "demandGrid",
            pagination: "demandPagination",
            note: "demandPageNote",
            summary: "demandSummary"
        }
    };

    let inventory = {
        out: [],
        low: [],
        demand: []
    };

    const pageState = {
        out: 1,
        low: 1,
        demand: 1
    };

    let pageSize = 15;
    let selectedProduct = null;
    let toastTimer = null;
    let loading = false;
    let saving = false;

    const elements = {
        categories: document.getElementById("categories"),
        search: document.getElementById("searchInput"),
        pageSize: document.getElementById("pageSize"),

        modal: document.getElementById("restockModal"),
        form: document.getElementById("restockForm"),
        closeModal: document.getElementById("closeModal"),
        cancelModal: document.getElementById("cancelModal"),

        modalImage: document.getElementById("modalImage"),
        modalProductName: document.getElementById("modalProductName"),
        modalProductGroup: document.getElementById("modalProductGroup"),
        modalCurrent: document.getElementById("modalCurrent"),
        modalSuggested: document.getElementById("modalSuggested"),
        newQuantity: document.getElementById("newQuantity"),

        toast: document.getElementById("toast")
    };


    /* ========================================================
       VALIDATE REQUIRED HTML ELEMENTS
    ======================================================== */

    const requiredElements = [
        "categories",
        "search",
        "pageSize",
        "modal",
        "form",
        "closeModal",
        "cancelModal",
        "modalImage",
        "modalProductName",
        "modalProductGroup",
        "modalCurrent",
        "modalSuggested",
        "newQuantity",
        "toast"
    ];

    for (const key of requiredElements) {

        if (!elements[key]) {

            console.error(
                "Makethub restock: Missing HTML element:",
                key
            );

            return;
        }
    }


    /* ========================================================
       HTML ESCAPING
    ======================================================== */

    function escapeHtml(value) {

        return String(value ?? "").replace(
            /[&<>"']/g,

            character => ({
                "&": "&amp;",
                "<": "&lt;",
                ">": "&gt;",
                '"': "&quot;",
                "'": "&#039;"
            })[character]
        );
    }


    /* ========================================================
       NUMBER FORMATTING
    ======================================================== */

    function formatNumber(value) {

        const number = Number(value);

        if (!Number.isFinite(number)) {
            return "0";
        }

        return new Intl.NumberFormat("en-KE", {
            maximumFractionDigits: 2
        }).format(number);
    }

    /* ============================================================
    MAKETHUB STOCK QUANTITY + UNIT FORMATTING

    Supports ONLY the units defined in:
    productservicesrentals.unit

    - Each: Display quantity without a unit.
    - Measurement units: Display singular/plural correctly.
    - m²: Keep the symbol unchanged.
    ============================================================ */

    function formatStockQuantity(quantity, unit) {

        const number = Number(quantity);

        if (!Number.isFinite(number)) {
            return "0";
        }

        const normalizedUnit = String(unit || "").trim();

        // EACH: Display quantity only, without the unit.
        if (normalizedUnit.toLowerCase() === "each") {
            return formatNumber(number);
        }

        // Exact units supported by Makethub database.
        const unitMap = {

            "Kg": ["Kg", "Kgs"],

            "Liter": ["Liter", "Liters"],

            "Meter": ["Meter", "Meters"],

            "Inch": ["Inch", "Inches"],

            "Gram": ["Gram", "Grams"],

            "Dozen": ["Dozen", "Dozen"],

            "Set": ["Set", "Sets"],

            "Plate": ["Plate", "Plates"],

            "Cup": ["Cup", "Cups"],

            "Gallon": ["Gallon", "Gallons"],

            "Roll": ["Roll", "Rolls"],

            "m²": ["m²", "m²"],

            // Database stores "Tone".
            // Display as the grammatically correct "Tonne".
            "Tone": ["Tonne", "Tonnes"]

        };

        // Match database unit (case-insensitive).
        const matchedKey = Object.keys(unitMap).find(
            key => key.toLowerCase() === normalizedUnit.toLowerCase()
        );

        // Singular only when quantity is exactly 1.
        const isSingular = Math.abs(number) === 1;

        // Preserve an unrecognized database value rather than
        // inventing a different unit.
        const displayUnit = matchedKey
            ? unitMap[matchedKey][isSingular ? 0 : 1]
            : normalizedUnit;

        return `${formatNumber(number)} ${displayUnit}`;
    }


    /* ========================================================
       IMAGE FALLBACK
    ======================================================== */

    const fallbackImage =
        "data:image/svg+xml," +
        encodeURIComponent(
            '<svg xmlns="http://www.w3.org/2000/svg" ' +
            'width="80" height="80" viewBox="0 0 80 80">' +
            '<rect width="80" height="80" rx="12" fill="#eef2ef"/>' +
            '<rect x="21" y="19" width="38" height="42" rx="5" ' +
            'fill="#d1dbd3"/>' +
            '<path d="M29 31h22M29 39h22M29 47h14" ' +
            'stroke="#7b9280" stroke-width="3" stroke-linecap="round"/>' +
            '</svg>'
        );


    /* ========================================================
       API REQUEST
       All requests are sent to /sellerPage itself.
    ======================================================== */

    async function apiRequest(action, extraData = {}) {

        const formData = new FormData();

        formData.append("restock_action", action);

        Object.entries(extraData).forEach(([key, value]) => {
            formData.append(key, String(value));
        });

        const response = await fetch(RESTOCK_ENDPOINT, {
            method: "POST",
            body: formData,
            credentials: "same-origin",
            headers: {
                "X-Requested-With": "XMLHttpRequest",
                "Accept": "application/json"
            }
        });

        const rawResponse = await response.text();

        let data;

        try {

            data = JSON.parse(rawResponse);

        } catch (error) {

            console.error(
                "Restock backend returned a non-JSON response:",
                rawResponse.substring(0, 1000)
            );

            throw new Error(
                "The server returned an invalid response. " +
                "Check /sellerPage for PHP errors."
            );
        }

        if (!response.ok || !data.success) {

            throw new Error(
                data.message || "The request could not be completed."
            );
        }

        return data;
    }


    /* ========================================================
       SEARCH FILTER
    ======================================================== */

    function productList(category) {

        const query = elements.search.value
            .trim()
            .toLowerCase();

        return inventory[category].filter(product => {

            const name = String(product.name || "")
                .toLowerCase();

            const group = String(product.group || "")
                .toLowerCase();

            return (
                !query ||
                name.includes(query) ||
                group.includes(query)
            );
        });
    }


    /* ========================================================
       PRODUCT ROW

       Uses the existing .product-row and .restock-btn classes.
    ======================================================== */

    function productRow(product, category) {

        const isOut = category === "out";
        const isLow = category === "low";
        const isDemand = category === "demand";

        const quantityClass = isOut
            ? "qty critical"
            : "qty";

        const suggestedLabel = isLow
            ? `
                <span class="qty suggested">
                    Suggested: +${escapeHtml(
                        formatStockQuantity(product.suggested, product.unit)
                    )}
                </span>
            `
            : "";
        const demandLabel = isDemand
            ? `
                <span class="qty demand-tag">
                    High demand
                </span>
            `
            : "";

        const salesInformation = `
            <div class="product-sales-info"
                 style="font-size:11px;color:#64748b;line-height:1.6;">

                <span>
                    Sold in 30 days:
                    <strong>${escapeHtml(
                        formatNumber(product.sold30)
                    )}</strong>
                </span>

                &nbsp;·&nbsp;

                <span>
                    Orders:
                    <strong>${escapeHtml(
                        formatNumber(product.orders30)
                    )}</strong>
                </span>

            </div>
        `;

        return `
            <article class="product-row">

                <img
                    class="product-image"
                    src="${escapeHtml(
                        product.image || fallbackImage
                    )}"
                    alt="${escapeHtml(product.name)}"
                    loading="lazy"
                    onerror="this.onerror=null;this.src='${fallbackImage}'"
                >

                <div class="product-info">

                    <div
                        class="product-name"
                        title="${escapeHtml(product.name)}"
                    >
                        ${escapeHtml(product.name)}
                    </div>

                    <div class="product-meta">

                        <span class="${quantityClass}">
                            Stock:
                            ${escapeHtml(
                                formatStockQuantity(product.qty, product.unit)
                            )}
                        </span>

                        ${suggestedLabel}

                        ${demandLabel}

                    </div>

                    ${salesInformation}

                </div>

                <button
                    type="button"
                    class="restock-btn"
                    data-restock="${escapeHtml(product.id)}"
                    data-category="${escapeHtml(category)}"
                >
                    <i class="fa-solid fa-plus"></i> Restock
                </button>

            </article>
        `;
    }


    /* ========================================================
       UPDATE SUMMARY CARDS
    ======================================================== */

    function renderSummary() {

        document.getElementById("outSummary").textContent =
            inventory.out.length;

        document.getElementById("lowSummary").textContent =
            inventory.low.length;

        document.getElementById("demandSummary").textContent =
            inventory.demand.length;
    }


    /* ========================================================
       CATEGORY RENDERING
    ======================================================== */

    function renderCategory(category) {

        const config = categoryConfig[category];

        if (!config) {
            return;
        }

        const grid = document.getElementById(config.grid);
        const pagination = document.getElementById(
            config.pagination
        );

        const note = document.getElementById(config.note);

        const list = productList(category);

        const totalPages = Math.max(
            1,
            Math.ceil(list.length / pageSize)
        );

        pageState[category] = Math.min(
            Math.max(1, pageState[category]),
            totalPages
        );

        const start = (pageState[category] - 1) * pageSize;

        const pageItems = list.slice(
            start,
            start + pageSize
        );

        /* Product rows */

        grid.innerHTML = pageItems.length

            ? pageItems.map(product =>
                productRow(product, category)
            ).join("")

            : `
                <div class="empty-state">
                    ${
                        elements.search.value.trim()
                        ? "No matching products found."
                        : "No products currently require attention."
                    }
                </div>
            `;


        /* Pagination note */

        note.textContent = list.length

            ? `Showing ${start + 1}–${Math.min(
                start + pageSize,
                list.length
            )} of ${list.length}`

            : "0 products";


        /* Pagination controls */

        if (totalPages <= 1) {

            pagination.innerHTML = "";

            return;
        }

        let buttons = `
            <button
                type="button"
                class="page-btn"
                data-page="${category}:${pageState[category] - 1}"
                ${pageState[category] === 1 ? "disabled" : ""}
                aria-label="Previous page"
            >
                ‹
            </button>
        `;

        for (let page = 1; page <= totalPages; page++) {

            if (
                totalPages > 7 &&
                page > 2 &&
                page < totalPages - 1 &&
                Math.abs(page - pageState[category]) > 1
            ) {

                if (
                    page === 3 ||
                    page === totalPages - 2
                ) {

                    buttons += `
                        <span class="page-note">…</span>
                    `;
                }

                continue;
            }

            buttons += `
                <button
                    type="button"
                    class="page-btn ${
                        page === pageState[category]
                        ? "current"
                        : ""
                    }"
                    data-page="${category}:${page}"
                    aria-label="Page ${page}"
                    ${
                        page === pageState[category]
                        ? 'aria-current="page"'
                        : ""
                    }
                >
                    ${page}
                </button>
            `;
        }

        buttons += `
            <button
                type="button"
                class="page-btn"
                data-page="${category}:${pageState[category] + 1}"
                ${
                    pageState[category] === totalPages
                    ? "disabled"
                    : ""
                }
                aria-label="Next page"
            >
                ›
            </button>
        `;

        pagination.innerHTML = buttons;
    }


    /* ========================================================
       RENDER ALL CATEGORIES
    ======================================================== */

    function renderAll() {

        renderSummary();

        Object.keys(categoryConfig).forEach(
            renderCategory
        );
    }


    /* ========================================================
       LOAD DATABASE DATA
    ======================================================== */

    async function loadRestockData() {

        if (loading) {
            return;
        }

        loading = true;

        try {

            const data = await apiRequest(
                "get_restock_data"
            );

            inventory = {
                out: Array.isArray(data.inventory.out)
                    ? data.inventory.out
                    : [],

                low: Array.isArray(data.inventory.low)
                    ? data.inventory.low
                    : [],

                demand: Array.isArray(data.inventory.demand)
                    ? data.inventory.demand
                    : []
            };

            /*
             * Reset pagination after refreshing database data.
             */

            Object.keys(pageState).forEach(category => {
                pageState[category] = 1;
            });

            renderAll();

        } catch (error) {

            console.error(
                "Unable to load restock information:",
                error
            );

            showToast(error.message);

        } finally {

            loading = false;
        }
    }


    /* ========================================================
       OPEN RESTOCK MODAL
    ======================================================== */

    function openRestock(product, category) {

        selectedProduct = {
            product,
            category
        };

        elements.modalProductName.textContent =
            product.name;

        elements.modalProductGroup.textContent =
            product.group;

        elements.modalImage.style.visibility = "visible";

        elements.modalImage.src =
            product.image || fallbackImage;

        elements.modalImage.onerror = function () {

            this.onerror = null;
            this.src = fallbackImage;
        };

        elements.modalCurrent.textContent =
            formatStockQuantity(product.qty, product.unit);

        elements.modalSuggested.textContent =
            `+${formatStockQuantity(product.suggested, product.unit)}`;

        /*
         * The input is for the NEW TOTAL quantity,
         * not merely the quantity being added.
         */

        elements.newQuantity.value =
            Number(product.qty) + Number(product.suggested);

        elements.newQuantity.min = "0";
        elements.newQuantity.step = "any";

        elements.modal.classList.add("open");

        setTimeout(() => {
            elements.newQuantity.focus();
            elements.newQuantity.select();
        }, 50);
    }


    /* ========================================================
       CLOSE RESTOCK MODAL
    ======================================================== */

    function closeRestock() {

        if (saving) {
            return;
        }

        elements.modal.classList.remove("open");

        selectedProduct = null;

        elements.form.reset();
    }


    /* ========================================================
       TOAST NOTIFICATIONS
    ======================================================== */

    function showToast(message) {

        elements.toast.textContent = message;

        elements.toast.classList.add("show");

        clearTimeout(toastTimer);

        toastTimer = setTimeout(() => {

            elements.toast.classList.remove("show");

        }, 3500);
    }


    /* ========================================================
       CATEGORY CLICK HANDLER

       Event delegation allows pagination and restock buttons
       to continue working after the lists are re-rendered.
    ======================================================== */

    elements.categories.addEventListener("click", event => {

        const restockButton = event.target.closest(
            "[data-restock]"
        );

        if (restockButton) {

            const category = restockButton.dataset.category;

            const productId = Number(
                restockButton.dataset.restock
            );

            const product = inventory[category]?.find(
                item => Number(item.id) === productId
            );

            if (product) {

                openRestock(product, category);
            }

            return;
        }


        const pageButton = event.target.closest(
            "[data-page]"
        );

        if (pageButton && !pageButton.disabled) {

            const [category, page] =
                pageButton.dataset.page.split(":");

            if (
                categoryConfig[category] &&
                Number.isInteger(Number(page))
            ) {

                pageState[category] = Number(page);

                renderCategory(category);
            }
        }
    });


    /* ========================================================
       SEARCH
    ======================================================== */

    elements.search.addEventListener("input", () => {

        Object.keys(pageState).forEach(category => {
            pageState[category] = 1;
        });

        renderAll();
    });


    /* ========================================================
       PRODUCTS PER PAGE
    ======================================================== */

    elements.pageSize.addEventListener("change", event => {

        const requestedSize = Number(event.target.value);

        if (
            Number.isInteger(requestedSize) &&
            requestedSize > 0
        ) {

            pageSize = requestedSize;
        }

        Object.keys(pageState).forEach(category => {
            pageState[category] = 1;
        });

        renderAll();
    });


    /* ========================================================
       CLOSE MODAL BUTTONS
    ======================================================== */

    elements.closeModal.addEventListener(
        "click",
        closeRestock
    );

    elements.cancelModal.addEventListener(
        "click",
        closeRestock
    );


    /* ========================================================
       CLICK OUTSIDE MODAL TO CLOSE
    ======================================================== */

    elements.modal.addEventListener("click", event => {

        if (event.target === elements.modal) {

            closeRestock();
        }
    });


    /* ========================================================
       ESCAPE KEY
    ======================================================== */

    document.addEventListener("keydown", event => {

        if (event.key === "Escape") {

            closeRestock();
        }
    });


    /* ========================================================
       SAVE STOCK UPDATE TO DATABASE
    ======================================================== */

    elements.form.addEventListener("submit", async event => {

        event.preventDefault();

        if (!selectedProduct || saving) {
            return;
        }

        const { product } = selectedProduct;

        const quantityText =
            elements.newQuantity.value.trim();

        if (
            quantityText === "" ||
            !Number.isFinite(Number(quantityText))
        ) {

            showToast("Please enter a valid stock quantity.");

            return;
        }

        const newQuantity = Number(quantityText);

        if (
            newQuantity < 0 ||
            newQuantity > 999999999
        ) {

            showToast("Enter a valid stock quantity.");

            return;
        }

        /*
         * Disable repeated submissions while saving.
         */

        saving = true;

        const submitButton =
            elements.form.querySelector(
                'button[type="submit"]'
            );

        const originalButtonText =
            submitButton ? submitButton.textContent : "";

        if (submitButton) {

            submitButton.disabled = true;
            submitButton.textContent = "Saving...";
        }

        elements.newQuantity.disabled = true;

        try {

            const response = await apiRequest(
                "update_restock_stock",
                {
                    product_id: product.id,
                    new_quantity: newQuantity
                }
            );

            /*
             * Close modal only after the database confirms success.
             */

            elements.modal.classList.remove("open");

            selectedProduct = null;

            elements.form.reset();

            /*
             * Reload all categories from the database.
             *
             * A product can automatically move from out of stock
             * to low stock, or disappear from an alert category,
             * according to its newly saved quantity.
             */

            await loadRestockData();

        showToast(
            `${product.name}: stock updated successfully. ` +
            `${formatStockQuantity(response.old_quantity, product.unit)} → ` +
            `${formatStockQuantity(response.new_quantity, product.unit)}.`
        );

        } catch (error) {

            console.error(
                "Unable to update stock:",
                error
            );

            showToast(error.message);

        } finally {

            saving = false;

            elements.newQuantity.disabled = false;

            if (submitButton) {

                submitButton.disabled = false;

                submitButton.textContent =
                    originalButtonText;
            }
        }
    });


    /* ========================================================
       INITIALISE RESTOCK PAGE
    ======================================================== */

    loadRestockData();

})();
</script>
          <div id="my-sales" class="tab-panel">
            <div class="tab-top sales">
                <div class="search-box">
                    <span class="search-icon">⌕</span>
                    <input id="searchInput" type="search" placeholder="Search order or item..." aria-label="Search sales records">
                    <div class="search-clear" id="clearSearch">✕</div>
                </div>

                <button class="printRcdS"><i class="fa-solid fa-print"></i>Print&nbsp;Records</button>

            </div>

            <!-- NOTEBOOK -->

            <section class="ledger-shell">

                <div class="ledger-top">

                    <div class="ledger-top-title">

                        Sales record book

                    </div>

                    <input

                        class="date-control"

                        type="date"

                        id="ledgerDate"

                        aria-label="Select sales date"

                    >

                </div>

                <div class="ledger-paper" id="ledgerPaper">

                    <!-- DAY HEADING -->

                    <div class="day-heading">

                        <div>

                            <div class="day-name" id="dayName">Today</div>

                            <div class="day-date" id="dayDate">

                                12 October 2026

                            </div>

                        </div>

                        <div class="day-total">

                            <span>Day's total</span>

                            <strong id="dayTotal">KES 0.00</strong>

                        </div>

                    </div>

                    <!-- COLUMN LABELS -->

                    <div class="column-heading">

                        <span>Qty</span>

                        <span>Item / Particulars</span>

                        <span>Item total</span>

                        <span aria-hidden="true"></span>

                        <span>Order total</span>

                    </div>

                    <!-- ORDERS ARE INSERTED HERE -->

                    <div class="orders-list" id="ordersList"></div>

                    <div class="pagination no-print" id="pagination" aria-label="Order pages">

                        <button class="btn" id="prevPage" type="button" disabled>← Previous</button>

                        <span id="pageInfo" aria-live="polite">Page 1 of 1</span>

                        <button class="btn" id="nextPage" type="button" disabled>Next →</button>

                    </div>

                    <!-- EMPTY STATE -->

                    <div class="empty-state" id="emptyState" hidden>

                        <div class="empty-icon">&#9998;</div>

                        <h3>No sales written on this page yet</h3>

                        <p>

                            The first entry of the day is waiting.<br>

                            Start your records just like a fresh notebook.

                        </p>

                        <!-- <button class="btn btn-primary" id="emptyAddButton" type="button">

                            + Write first sale

                        </button> -->

                    </div>

                </div>

                <div class="ledger-footer">

                    <span>Recorded with <strong>Makethub</strong></span>

                    <span class="handwritten-note">Every shilling counts.</span>

                    <span id="footerCount">0 orders</span>

                </div>

            </section>
          </div>


<script>

/* =========================================================
   1. DATABASE DATA AND HELPERS
========================================================= */

// Loaded from the PHP query above.
const ledgerRows = <?= $ledgerRowsJson ?>;

const $ = id => document.getElementById(id);

const money = amount =>
    Number(amount || 0).toLocaleString("en-KE", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });

const currency = amount => `KES ${money(amount)}`;


/* =========================================================
   LEDGER QUANTITY FORMATTER
========================================================= */

function formatQuantityNumber(value) {
    const quantity = Number(value);

    if (!Number.isFinite(quantity)) return "0";

    const whole = Math.floor(quantity);
    const decimal = quantity - whole;

    if (decimal < 0.0000001) {
        return String(whole);
    }

    // Common fractions and their display symbols.
    const fractions = [
        [2, 1, "½"],
        [3, 1, "⅓"], [3, 2, "⅔"],
        [4, 1, "¼"], [4, 2, "½"], [4, 3, "¾"],
        [5, 1, "⅕"], [5, 2, "⅖"], [5, 3, "⅗"], [5, 4, "⅘"],
        [6, 1, "⅙"], [6, 2, "⅓"], [6, 3, "½"],
        [6, 4, "⅔"], [6, 5, "⅚"],
        [8, 1, "⅛"], [8, 2, "¼"], [8, 3, "⅜"],
        [8, 4, "½"], [8, 5, "⅝"], [8, 6, "¾"], [8, 7, "⅞"],
        [10, 1, "⅒"], [10, 5, "½"],
        [16, 1, "¹⁄₁₆"], [16, 2, "⅛"],
        [16, 3, "³⁄₁₆"], [16, 4, "¼"],
        [16, 5, "⁵⁄₁₆"], [16, 6, "⅜"],
        [16, 7, "⁷⁄₁₆"], [16, 8, "½"],
        [16, 9, "⁹⁄₁₆"], [16, 10, "⅝"],
        [16, 11, "¹¹⁄₁₆"], [16, 12, "¾"],
        [16, 13, "¹³⁄₁₆"], [16, 14, "⅞"],
        [16, 15, "¹⁵⁄₁₆"]
    ];

    let best = null;

    for (const [denominator, numerator, symbol] of fractions) {
        const difference = Math.abs(
            decimal - numerator / denominator
        );

        if (
            difference < 0.003 &&
            (!best || difference < best.difference)
        ) {
            best = { difference, symbol };
        }
    }

    if (best) {
        return `${whole > 0 ? whole : ""}${best.symbol}`;
    }

    // Preserve quantities that aren't common fractions.
    return quantity.toLocaleString("en-KE", {
        maximumFractionDigits: 2,
        useGrouping: false
    });
}


function formatLedgerQuantity(quantity, saleType, unit) {
    const value = Number(quantity || 0);
    const type = String(saleType || "Each").trim().toLowerCase();
    const originalUnit = String(unit || "").trim();
    const normalizedUnit = originalUnit.toLowerCase();

    // Individually sold products: whole number only, no unit.
    if (type === "each") {
        return String(Math.round(value));
    }

    const number = formatQuantityNumber(value);

    if (!originalUnit || normalizedUnit === "each") {
        return number;
    }

    // Convert full unit names and variations into abbreviations.
    const unitAbbreviations = {
        // Weight
        kg: "kg",
        kgs: "kg",
        kilogram: "kg",
        kilograms: "kg",
        gram: "g",
        grams: "g",
        g: "g",
        tonne: "t",
        tonnes: "t",
        ton: "t",
        tons: "t",
        tone: "t",
        tones: "t",

        // Length
        meter: "m",
        meters: "m",
        metre: "m",
        metres: "m",
        m: "m",
        centimeter: "cm",
        centimeters: "cm",
        centimetre: "cm",
        centimetres: "cm",
        cm: "cm",
        kilometer: "km",
        kilometers: "km",
        kilometre: "km",
        kilometres: "km",
        km: "km",
        inch: "in",
        inches: "in",
        in: "in",
        foot: "ft",
        feet: "ft",
        ft: "ft",

        // Area
        "m²": "m²",
        "square meter": "m²",
        "square meters": "m²",
        "square metre": "m²",
        "square metres": "m²",
        "cm²": "cm²",
        "square centimeter": "cm²",
        "square centimeters": "cm²",

        // Volume
        liter: "L",
        liters: "L",
        litre: "L",
        litres: "L",
        l: "L",
        ml: "mL",
        milliliter: "mL",
        milliliters: "mL",
        millilitre: "mL",
        millilitres: "mL",
        gallon: "gal",
        gallons: "gal",

        // Other units
        dozen: "doz",
        dozens: "doz",
        set: "set",
        sets: "set",
        plate: "plate",
        plates: "plate",
        cup: "cup",
        cups: "cup",
        roll: "roll",
        rolls: "roll"
    };

    const displayUnit =
        unitAbbreviations[normalizedUnit] || originalUnit;

    return `${number} ${displayUnit}`;
}



function localDateString(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, "0");
    const day = String(date.getDate()).padStart(2, "0");

    return `${year}-${month}-${day}`;
}

function escapeHTML(value) {
    return String(value ?? "").replace(/[&<>"']/g, char => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#039;"
    })[char]);
}

function formatDate(dateString, options = {
    day: "numeric",
    month: "long",
    year: "numeric"
}) {
    if (!dateString) return "";

    const [year, month, day] = dateString.split("-").map(Number);

    return new Date(year, month - 1, day).toLocaleDateString(
        "en-KE",
        options
    );
}

function dayName(dateString) {
    if (!dateString) return "";

    const [year, month, day] = dateString.split("-").map(Number);

    return new Date(year, month - 1, day).toLocaleDateString(
        "en-KE",
        { weekday: "long" }
    );
}


function relativeDayName(dateString) {
    if (!dateString) return "";

    // Parse the selected date without timezone issues.
    const [year, month, day] = dateString.split("-").map(Number);

    const selectedDate = new Date(year, month - 1, day);
    const today = new Date();

    // Remove the time portion so we compare calendar dates only.
    selectedDate.setHours(0, 0, 0, 0);
    today.setHours(0, 0, 0, 0);

    const differenceInDays = Math.round(
        (selectedDate.getTime() - today.getTime()) /
        (1000 * 60 * 60 * 24)
    );

    if (differenceInDays === 0) {
        return "Today";
    }

    if (differenceInDays === -1) {
        return "Yesterday";
    }

    if (differenceInDays === 1) {
        return "Tomorrow";
    }

    // For all other dates, display the actual weekday name.
    return selectedDate.toLocaleDateString("en-KE", {
        weekday: "long"
    });
}


function timeLabel(time) {
    const [hour, minute] = String(time || "00:00")
        .split(":")
        .map(Number);

    const suffix = hour >= 12 ? "pm" : "am";
    const hour12 = hour % 12 || 12;

    return `${hour12}:${String(minute).padStart(2, "0")}${suffix}`;
}

function paymentLabel(method) {
    const value = String(method || "Unknown").trim().toLowerCase();

    if (
        value === "mpesa" ||
        value === "m-pesa" ||
        value === "m pesa"
    ) {
        return "M-Pesa";
    }

    if (value === "cash") return "Cash";
    if (value === "bank") return "Bank";

    return value.replace(/\b\w/g, char => char.toUpperCase());
}

function setText(id, value) {
    const element = $(id);
    if (element) element.textContent = value;
}

/* =========================================================
   2. GROUP DATABASE ITEMS INTO ORDERS
========================================================= */

function groupLedgerRows(rows) {
    const grouped = new Map();

    rows.forEach(row => {
        const id = String(row.order_id);
        const createdAt = String(row.created_at || "");

        if (!grouped.has(id)) {
            grouped.set(id, {
                id: row.order_id,
                orderCode: row.order_code || "",
                date: createdAt.slice(0, 10),
                time: createdAt.slice(11, 16),
                paymentMethod: paymentLabel(row.payment_method),
                items: []
            });
        }

        const order = grouped.get(id);

        const quantity = Number(row.quantity || 0);
        const unitPrice = Number(row.price || 0);

        order.items.push({
            name: row.product_name || "Unnamed item",
            qty: quantity,

            saleType: row.sale_type || "Each",
            unit: row.unit || "",

            displayQty: formatLedgerQuantity(
                quantity,
                row.sale_type || "Each",
                row.unit || ""
            ),

            price: Number(
                row.line_total ?? quantity * unitPrice
            )
        });

    });

    return Array.from(grouped.values());
}

const sales = groupLedgerRows(ledgerRows);

const orderTotal = order =>
    order.items.reduce((sum, item) => sum + item.price, 0);

const totalQuantity = order =>
    order.items.reduce((sum, item) => sum + item.qty, 0);

/* =========================================================
   3. PAGINATION AND TIME-OF-DAY STYLING
========================================================= */

let currentPage = 1;
const ORDERS_PER_PAGE = 25;
let touchStartX = null;
let isPrintingLedger = false;

function periodClass(time) {
    const hour = Number(String(time || "00:00").split(":")[0]);

    if (hour >= 5 && hour < 12) {
        return "morning-sale";
    }

    if (hour >= 12 && hour < 17) {
        return "afternoon-sale";
    }

    return "evening-sale";
}

function orderMatchesSearch(order, search) {
    if (!search) return true;

    const searchableText = [
        order.orderCode,
        order.paymentMethod,
        ...order.items.map(item => item.name)
    ].join(" ").toLowerCase();

    return searchableText.includes(search);
}

/* =========================================================
   4. RENDER THE LEDGER
========================================================= */

function renderLedger(direction = 0) {
    const selectedDate = $("ledgerDate").value;
    const search = $("searchInput").value.trim().toLowerCase();

    const dailySales = sales
        .filter(order => order.date === selectedDate)
        .sort((a, b) =>
            a.time.localeCompare(b.time) ||
            Number(a.id) - Number(b.id)
        );

    const visibleSales = dailySales.filter(order =>
        orderMatchesSearch(order, search)
    );

    const totalPages = Math.max(
        1,
        Math.ceil(visibleSales.length / ORDERS_PER_PAGE)
    );

    currentPage = Math.min(
        Math.max(1, currentPage),
        totalPages
    );

    // During printing, include all matching orders for the selected date,
    // not only the 25 orders on the current screen page.
    const pageSales = isPrintingLedger
        ? visibleSales
        : visibleSales.slice(
            (currentPage - 1) * ORDERS_PER_PAGE,
            currentPage * ORDERS_PER_PAGE
        );

    // The day's total includes all orders for the selected date.
    // Searching does not reduce the day's total.
    const dailyTotal = dailySales.reduce(
        (sum, order) => sum + orderTotal(order),
        0
    );

    setText("dayName", relativeDayName(selectedDate));
    setText("dayDate", formatDate(selectedDate));
    setText("dayTotal", currency(dailyTotal));


    // Update these only if the surrounding page contains these elements.
    setText("pageDate", formatDate(selectedDate, {
        day: "numeric",
        month: "short",
        year: "numeric"
    }));

    setText("todaySales", currency(dailyTotal));
    setText("todayOrders", dailySales.length);

    setText(
        "todayItems",
        dailySales.reduce(
            (sum, order) => sum + totalQuantity(order),
            0
        )
    );

    setText(
        "recordStatus",
        `${dailySales.length} ${
            dailySales.length === 1 ? "order" : "orders"
        } on this date`
    );

    setText(
        "footerCount",
        `${visibleSales.length} ${
            visibleSales.length === 1 ? "order" : "orders"
        }`
    );

    // Each article represents one complete order.
    // No displayed order numbering and no customer name.
    $("ordersList").innerHTML = pageSales.map(order => `
        <article
            class="order-block ${periodClass(order.time)}"
            data-order-id="${escapeHTML(order.id)}"
        >
            <div class="order-content">

                <div class="order-lines">
                    ${order.items.map(item => `
                        <div class="item-row">
                            <span class="item-qty">
                                ${escapeHTML(item.displayQty)}
                            </span>

                            <span class="item-name">
                                ${escapeHTML(item.name)}
                            </span>

                            <span class="item-price">
                                ${money(item.price)}
                            </span>
                        </div>
                    `).join("")}
                </div>

                <div class="order-brace" aria-hidden="true">
                    <span class="curly-brace"></span>
                </div>

                <div class="order-total-cell">
                    <span class="order-payment-time">${escapeHTML(order.paymentMethod || "M-Pesa")} · ${escapeHTML(timeLabel(order.time))}</span>

                    <strong class="order-total">
                        ${money(orderTotal(order))}
                    </strong>
                </div>

            </div>
        </article>
    `).join("");

    const noRecords = visibleSales.length === 0;

    $("emptyState").hidden = !noRecords;

    if (noRecords) {
        $("emptyState").querySelector("h3").textContent =
            search
                ? "No matching entries found"
                : "No sales recorded for this date";

        $("emptyState").querySelector("p").textContent =
            search
                ? "Try another item name or change the selected date."
                : "Sales recorded through Makethub will appear here.";
    }

    // Keep the empty state informational: sales are loaded from the database.
    const emptyAddButton = $("emptyAddButton");

    if (emptyAddButton) {
        emptyAddButton.hidden = true;
    }

    $("pagination").hidden = noRecords || isPrintingLedger;

    setText(
        "pageInfo",
        `Page ${currentPage} of ${totalPages} · ${visibleSales.length} orders`
    );

    // Native disabled buttons cannot be clicked.
    // Your existing CSS controls their muted appearance and cursor.
    $("prevPage").disabled = currentPage <= 1;
    $("nextPage").disabled = currentPage >= totalPages;

    // Preserve the existing front/back page-slide animation.
    const list = $("ordersList");

    list.classList.remove("page-forward", "page-backward");

    if (direction && !isPrintingLedger) {
        void list.offsetWidth;

        list.classList.add(
            direction > 0 ? "page-forward" : "page-backward"
        );
    }
}

/* =========================================================
   5. PREVIOUS / NEXT PAGE
========================================================= */

function changePage(direction) {
    if (isPrintingLedger) return;

    const search = $("searchInput").value.trim().toLowerCase();
    const selectedDate = $("ledgerDate").value;

    const count = sales.filter(order =>
        order.date === selectedDate &&
        orderMatchesSearch(order, search)
    ).length;

    const pages = Math.max(
        1,
        Math.ceil(count / ORDERS_PER_PAGE)
    );

    const nextPage = currentPage + direction;

    if (nextPage < 1 || nextPage > pages) {
        return;
    }

    currentPage = nextPage;
    renderLedger(direction);
}

/* =========================================================
   6. EVENT LISTENERS
========================================================= */

$("prevPage").addEventListener("click", () => changePage(-1));
$("nextPage").addEventListener("click", () => changePage(1));

$("ledgerDate").addEventListener("change", () => {
    currentPage = 1;
    renderLedger();
});

$("searchInput").addEventListener("input", () => {
    currentPage = 1;
    renderLedger();
});

// Swipe left for the next page; swipe right for the previous page.
$("ledgerPaper").addEventListener("touchstart", event => {
    if (event.touches.length === 1) {
        touchStartX = event.touches[0].clientX;
    }
}, { passive: true });

$("ledgerPaper").addEventListener("touchend", event => {
    if (touchStartX === null || !event.changedTouches.length) {
        return;
    }

    const deltaX = event.changedTouches[0].clientX - touchStartX;
    touchStartX = null;

    if (Math.abs(deltaX) < 55) return;

    changePage(deltaX < 0 ? 1 : -1);
}, { passive: true });


/* =========================================================
   6. PRINT ONLY THE SALES RECORD BOOK
========================================================= */

const printButton = document.querySelector(".printRcdS");

if (printButton) {
    printButton.addEventListener("click", function () {
        const ledger = document.querySelector("#my-sales .ledger-shell");

        if (!ledger) {
            alert("Sales record book could not be found.");
            return;
        }

        // Render every matching order for the selected date.
        isPrintingLedger = true;
        renderLedger();

        // Copy only the ledger, not the rest of /sellerPage.
        const ledgerCopy = ledger.cloneNode(true);

        // Remove screen-only controls from the printed copy.
        ledgerCopy.querySelector("#pagination")?.remove();
        ledgerCopy.querySelector("#emptyState")?.remove();

        // Preserve the existing styles, using absolute stylesheet URLs.
        const styles = Array.from(
            document.querySelectorAll('link[rel="stylesheet"], style')
        ).map(element => {
            if (element.tagName.toLowerCase() === "link") {
                return `<link rel="stylesheet" href="${element.href}">`;
            }

            return element.outerHTML;
        }).join("\n");

        const printWindow = window.open(
            "",
            "_blank",
            "width=1000,height=750"
        );

        if (!printWindow) {
            isPrintingLedger = false;
            renderLedger();

            alert("Please allow pop-ups for Makethub to print the ledger.");
            return;
        }

        printWindow.document.open();
        printWindow.document.write(`
            <!DOCTYPE html>
            <html lang="en">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>Makethub Sales Record Book</title>

                ${styles}

                <style>
                    @page {
                        size: A4 portrait;
                        margin: 12mm;
                    }

                    html,
                    body {
                        display: block !important;
                        width: 100% !important;
                        height: auto !important;
                        min-height: 0 !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        overflow: visible !important;
                        background: white !important;
                    }

                    body > .ledger-shell {
                        display: block !important;
                        width: 100% !important;
                        height: auto !important;
                        max-height: none !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        overflow: visible !important;
                        border: none !important;
                        border-radius: 0 !important;
                        box-shadow: none !important;
                    }

                    .ledger-paper,
                    .orders-list {
                        display: block !important;
                        width: 100% !important;
                        height: auto !important;
                        max-height: none !important;
                        overflow: visible !important;
                        opacity: 1 !important;
                    }

                    .pagination,
                    .no-print,
                    .empty-state,
                    .ledger-toolbar {
                        display: none !important;
                    }

                    .order-block {
                        break-inside: avoid;
                        page-break-inside: avoid;
                    }

                    .ledger-footer {
                        break-inside: avoid;
                        page-break-inside: avoid;
                    }
                </style>
            </head>
            <body>
                ${ledgerCopy.outerHTML}
            </body>
            </html>
        `);
        printWindow.document.close();

        // Wait for stylesheets and the ledger to finish rendering.
        const waitForStyles = Array.from(
            printWindow.document.styleSheets
        ).map(sheet => {
            try {
                // Accessing cssRules confirms whether the sheet is available.
                void sheet.cssRules;
                return Promise.resolve();
            } catch {
                return new Promise(resolve => {
                    sheet.ownerNode?.addEventListener("load", resolve, {
                        once: true
                    });
                    sheet.ownerNode?.addEventListener("error", resolve, {
                        once: true
                    });
                });
            }
        });

        Promise.all(waitForStyles).then(() => {
            printWindow.focus();

            // Allow layout and fonts to settle before opening print preview.
            setTimeout(() => {
                printWindow.print();
            }, 300);
        });

        // Restore normal pagination after printing or cancelling.
        printWindow.addEventListener("afterprint", function () {
            isPrintingLedger = false;
            renderLedger();
            printWindow.close();
        });
    });
}

/* =========================================================
   7. INITIALISE
========================================================= */

$("ledgerDate").value = localDateString(new Date());

renderLedger();

</script>
          
          <div id="add-products" class="tab-panel">
            <div class="tab-top">
              <p>Add products to your catalog</em> <br><strong>Show customers what you offer <i class="fa-regular fa-circle-check"></i></strong></p>
              <button onclick="goBackToSellerPage()">
                <i class="fa-solid fa-circle-arrow-left"></i>&nbsp;<span>Go&nbsp;Back</span>
              </button>

            </div>
            <div class="form-wrapper">
            <form method="POST" enctype="multipart/form-data">

                <?php if ($editMode): ?>
                    <input type="hidden" name="edit_product_id" value="<?= $editProductId ?>">
                    <input
                        type="hidden"
                        name="representation_changed"
                        id="representationChanged"
                        value="0"
                    >
                    <div class="card-topbar">
                        <div class="visibility-control">
                            <div class="visibility-copy">
                                <span class="visibility-label">Set to Public</span>
                            </div>

                            <button
                                type="button"
                                class="visibility-switch"
                                id="publicToggle"
                                role="switch"
                                aria-checked="<?= !empty($isPublic) ? 'true' : 'false' ?>"
                                aria-label="Set product visibility to public"
                            >
                                <span class="switch-track">
                                    <span class="switch-thumb"></span>
                                </span>

                                <span class="switch-state" id="switchState">
                                    <?= !empty($isPublic) ? 'ON' : 'OFF' ?>
                                </span>
                            </button>

                            <input
                                type="hidden"
                                name="is_public"
                                id="isPublicInput"
                                value="<?= !empty($isPublic) ? '1' : '0' ?>"
                            >
                        </div>
                    </div>
                <?php endif; ?>

                <h1><?= $editMode ? 'Edit Product' : 'Add Product' ?></h1>

                <?php if (!empty($error)): ?>
                  <p class="errorMessage">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <?= htmlspecialchars($error); ?>
                  </p>
                <?php elseif ($success): ?>
                  <p class="successMessage" data-redirect="/sellerPage">
                    <i class="fa-solid fa-check-circle"></i> <?= $success ?>
                  </p>
                <?php endif; ?>

                <div class="formBody">
                  <div class="inp-box">
                      <label>Product Name</label>
                      <input type="text" name="name" placeholder="Enter name" 
                      value="<?= htmlspecialchars($productName, ENT_QUOTES) ?>" required>
                  </div>

                  <div class="inp-box">
                    <label>Stock Quantity</label>
                    <input
                    type="number"
                    placeholder="eg. 24 or 40.75" name="stock"
                    value="<?= htmlspecialchars($stock, ENT_QUOTES) ?>"
                    min="0"
                    step="any"
                    required
                    >
                  </div>
                  
                  <div class="inp-box">

                    <label>Category</label>
                    <select name="category" required>
                      <option value=""><p>-- Select category --</p></option>
                      <option value="Beauty" <?php echo ($category === 'Beauty') ? 'selected' : ''; ?>>Beauty</option>
                      <option value="Electronics" <?php echo ($category === 'Electronics') ? 'selected' : ''; ?>>Electronics</option>
                      <option value="Fashions" <?php echo ($category === 'Fashions') ? 'selected' : ''; ?>>Fashions</option>
                      <option value="Food & Snacks" <?php echo ($category === 'Food & Snacks') ? 'selected' : ''; ?>>Food & Snacks</option>
                      <option value="Home Items" <?php echo ($category === 'Home Items') ? 'selected' : ''; ?>>Home Items</option>
                      <option value="Stationery" <?php echo ($category === 'Stationery') ? 'selected' : ''; ?>>Stationery</option>
                    </select>
                  </div>
                    <div class="inp-box" id="customCategoryBox">

                        <label>Group Name <span style="color:red;">*</span></label>

                        <!-- SELECT MODE -->
                        <div class="custom-category-row" id="customCategorySelectRow">

                            <select
                                name="custom_category_id"
                                id="customCategorySelect"
                                data-selected-category-id="<?= htmlspecialchars($customCategoryId ?? '', ENT_QUOTES) ?>"
                            >
                                <option value="">-- Select Group Name --</option>
                            </select>

                            <button
                                type="button"
                                id="newCustomCategoryBtn"
                                title="Create new group"
                            >
                                <i class="fa-solid fa-plus"></i> Add
                            </button>

                        </div>


                        <!-- INPUT MODE -->
                        <div
                            class="custom-category-row"
                            id="newCustomCategoryRow"
                            style="display:none;"
                        >

                            <input
                                type="text"
                                name="new_custom_category"
                                id="newCustomCategory"
                                placeholder="e.g. Utensils"
                                maxlength="100"
                                autocomplete="off"
                            >

                            <button
                                type="button"
                                id="cancelNewCustomCategoryBtn"
                            >
                                Cancel
                            </button>

                        </div>


                        <!-- MESSAGE -->
                        <small id="customCategoryMessage">
                            <i class="fa-solid fa-circle-exclamation"></i>
                            Select general category first!
                        </small>

                    </div>
                  <div class="inp-box sold-by">

                    <label>Sold by</label>
                    <div class="soldByDiv">

                      <label class="account-type">
                        <input type="radio" name="sale_type" value="Each" <?= ($saleType === 'Each') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Each
                      </label>

                      <label class="account-type">
                        <input type="radio" name="sale_type" value="Measurement" <?= ($saleType === 'Measurement') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Measurement
                      </label>
                    </div>
                    <div class="soldByDiv" id="unitOptions">
                      <label class="account-type">
                        <input type="radio" name="unit" value="Kg" <?= ($unit === 'Kg') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Kgs
                      </label>
                      <label class="account-type">
                        <input type="radio" name="unit" value="Liter" <?= ($unit === 'Liter') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Liters
                      </label>
                      <label class="account-type">
                        <input type="radio" name="unit" value="Meter" <?= ($unit === 'Meter') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Meters
                      </label>
                      <label class="account-type">
                        <input type="radio" name="unit" value="Inch" <?= ($unit === 'Inch') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Inches
                      </label>
                      <label class="account-type">
                        <input type="radio" name="unit" value="Gram" <?= ($unit === 'Gram') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Grams
                      </label>
                      <label class="account-type">
                        <input type="radio" name="unit" value="Dozen" <?= ($unit === 'Dozen') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Dozens
                      </label>
                      <label class="account-type">
                        <input type="radio" name="unit" value="Set" <?= ($unit === 'Set') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Sets
                      </label>
                      <label class="account-type">
                        <input type="radio" name="unit" value="Plate" <?= ($unit === 'Plate') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Plate
                      </label>
                      <label class="account-type">
                        <input type="radio" name="unit" value="Cup" <?= ($unit === 'Cup') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Cup
                      </label>
                      <label class="account-type">
                        <input type="radio" name="unit" value="Gallon" <?= ($unit === 'Gallon') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Gallons
                      </label>
                      <label class="account-type">
                        <input type="radio" name="unit" value="Roll" <?= ($unit === 'Roll') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Rolls
                      </label>
                      <label class="account-type">
                        <input type="radio" name="unit" value="m²" <?= ($unit === 'm²') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Square Meters
                      </label>
                      <label class="account-type">
                        <input type="radio" name="unit" value="Tone" <?= ($unit === 'Tone') ? 'checked' : '' ?>>
                        <div class="radio-dot"></div>
                        Tones
                      </label>
                    </div>
                    
                  </div>

                    <div class="inp-box">

                        <label id="priceLabel">Price (KES)</label>

                        <!-- BUYING PRICE: PRIVATE MODE ONLY -->
                        <div id="buyingPriceGroup">

                            <input
                                type="number"
                                name="bPrice"
                                id="buyingPrice"
                                step="1"
                                placeholder="Buying price"
                                value="<?= htmlspecialchars($buyingPrice, ENT_QUOTES) ?>"
                                min="0"
                                required
                            >

                            <small id="buyingPriceMessage" style="display:none;">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                Buying price!
                            </small>

                        </div>

                        <!-- SELLING PRICE: ALWAYS VISIBLE -->
                        <input
                            type="number"
                            name="sPrice"
                            id="sellingPrice"
                            step="1"
                            placeholder="Selling price"
                            value="<?= htmlspecialchars($sellingPrice, ENT_QUOTES) ?>"
                            min="0"
                            required
                        >

                        <small id="sellingPriceMessage" style="display:none;">
                            <i class="fa-solid fa-circle-exclamation"></i>
                            Selling price!
                        </small>

                        <?php if ($editMode): ?>

                            <!-- ORIGINAL PRICE: PUBLIC MODE ONLY -->
                            <div id="publicOriginalPriceField">

                                <input
                                    type="number"
                                    name="oPrice"
                                    id="originalPrice"
                                    step="1"
                                    placeholder="Original price (If discounted)"
                                    value="<?= htmlspecialchars($originalPrice, ENT_QUOTES) ?>"
                                    min="0"
                                >

                                <small id="originalPriceMessage" style="display:none;">
                                    <i class="fa-solid fa-circle-exclamation"></i>
                                    Original price!
                                </small>

                            </div>

                        <?php endif; ?>

                    </div>

                <?php if ($editMode): ?>
                    <div class="inp-box" id="publicDescriptionField">
                        <label class="discr">
                            Description <span class="hint">short summary</span>
                        </label>

                        <textarea
                            id="description"
                            name="description"
                            minlength="50"
                            maxlength="150"
                            placeholder="Describe the product, materials, and key features..."
                        ><?= htmlspecialchars($description ?? '', ENT_QUOTES) ?></textarea>

                        <div class="character-counter" id="descriptionCounter" aria-live="polite">
                            0/150 Characters
                        </div>
                    </div>
                <?php endif; ?>
                  <?php if ($editMode): ?>
                        <div class="inp-box" id="publicGalleryField">

                            <label>Product Gallery</label>

                            <div class="photo-buttons">

                                <label for="galleryPhoto" class="photo-button">
                                    📁 Choose Multiple Photos
                                </label>

                                <div class="or-divider">or</div>

                                <label
                                    id="galleryCameraButton"
                                    class="photo-button"
                                >
                                    📷 Take Photos
                                </label>

                            </div>

                            <input
                                type="file"
                                id="galleryPhoto"
                                name="photos[]"
                                accept="image/jpeg,image/png,image/webp"
                                multiple
                                hidden
                            >

                            <p id="photoCount">
                                <?= count($existingGalleryImages) ?>/15 photos selected
                            </p>

                            <div
                                id="multiPhotoPreview"
                                class="multi-photo-preview"
                            >

                                <?php foreach ($existingGalleryImages as $image): ?>

                                    <div
                                        class="multi-photo-item existing-gallery-image"
                                        data-image-id="<?= (int)$image['image_id'] ?>"
                                        data-image-path="<?= htmlspecialchars($image['image_path'], ENT_QUOTES) ?>"
                                    >

                                        <img
                                            src="<?= htmlspecialchars($image['image_path'], ENT_QUOTES) ?>"
                                            alt="Existing product image"
                                        >

                                        <?php if ((int)$image['is_primary'] === 1): ?>
                                            <span class="primary-image-label">Primary</span>
                                        <?php endif; ?>

                                        <div
                                            type="button"
                                            class="multi-photo-remove existing-image-remove"
                                            aria-label="Remove saved image"
                                            title="Remove image"
                                        >
                                            <i class="fa-solid fa-trash"></i>
                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            </div>
                            <div id="removedGalleryImages"></div>
                            <small id="galleryValidationMessage"></small>

                        </div>
                        <!-- CURRENT PRODUCT IMAGE: PRIVATE MODE ONLY -->
                        <div class="inp-box" id="currentImageField">

                            <label>Product Image</label>

                            <?php if (!empty($currentImagePath) && file_exists($currentImagePath)): ?>
                                <div class="edit-preview">
                                    <img
                                        src="<?= htmlspecialchars($currentImagePath) ?>"
                                        style="width:80px;height:80px;object-fit:cover;border-radius:6px;"
                                        alt="Current product image"
                                    >
                                    <p>Current Image</p>
                                </div>
                            <?php endif; ?>

                        </div>

                        <div class="inp-box rep" id="representationField">

                            <label>Change product representation (optional)</label>

                            <div class="representation-section">

                                <div class="rep-options">

                                    <!-- IMAGE OPTION -->
                                    <div class="rep-option <?= (($representation ?? 'image') === 'image') ? 'active' : '' ?>" id="repImageOption">
                                        <label class="rep-header">
                                        <input
                                            type="radio"
                                            name="representation" onchange="document.getElementById('representationChanged').value='1'"
                                            value="image"
                                            id="repImageRadio"
                                            <?= (($representation ?? 'image') === 'image') ? 'checked' : '' ?>
                                        >
                                        <span class="rep-icon"><i class="fa-solid fa-image"></i></span> Image
                                        </label>


                                        <div class="photo-buttons">

                                            <!-- CHOOSE FROM DEVICE -->

                                            <label
                                                for="editRepresentationPhoto"
                                                class="photo-button"
                                            >
                                                📁 Choose from device
                                            </label>

                                            <div class="or-divider">or</div>

                                            <!-- TAKE PHOTO -->

                                            <label
                                                id="openCameraButton"
                                                class="photo-button"
                                            >
                                                📷 Take Photo
                                            </label>

                                        </div>


                                        <!--
                                            Normal gallery/file picker.

                                            IMPORTANT:
                                            This remains name="photo" so PHP receives:

                                            $_FILES['photo']
                                        -->

                                        <input
                                            type="file"
                                            id="editRepresentationPhoto"
                                            name="photo"
                                            accept="image/jpeg,image/png,image/webp"
                                            hidden
                                        >


                                        <!-- =====================================================
                                                IMAGE PREVIEW
                                                ===================================================== -->

                                        <div
                                            id="photoPreview"
                                            class="photo-preview"
                                        >

                                            <img
                                                id="photoPreviewImage"
                                                src=""
                                                alt="Product image preview"
                                            >

                                            <div
                                                id="removePhoto"
                                                class="remove-photo"
                                            >
                                                <i class="fa fa-trash"></i>
                                        </div>

                                        </div>


                                        <div class="note">

                                            400×400 – 1600×1600 px • Max 10MB<br>
                                            Automatically optimized for buyers

                                        </div>
                                    </div>


                                    <!-- COLOR OPTION -->
                                    <div class="rep-option <?= (($representation ?? 'image') === 'color') ? 'active' : '' ?>" id="repColorOption">

                                        <label class="rep-header">
                                            <input
                                                type="radio"
                                                name="representation" onchange="document.getElementById('representationChanged').value='1'"
                                                value="color"
                                                id="repColorRadio"
                                                <?= (($representation ?? 'image') === 'color') ? 'checked' : '' ?>
                                            >

                                            <span class="rep-icon">
                                                <i class="fa-solid fa-palette"></i>
                                            </span>

                                            Color

                                        </label>

                                        <div
                                            class="rep-panel <?= ($representation === 'color') ? '' : 'hidden' ?>"
                                            id="colorPanel"
                                        >

                                            <div class="color-picker-wrapper">

                                                <input
                                                    type="color"
                                                    id="colorPicker"
                                                    name="product_color"
                                                    value="<?= htmlspecialchars(
                                                        !empty($productColor) ? $productColor : '#3D6CE0',
                                                        ENT_QUOTES
                                                    ) ?>"
                                                >

                                                <span class="color-value" id="colorValue">
                                                    <?= htmlspecialchars(
                                                        !empty($productColor) ? strtoupper($productColor) : '#3D6CE0',
                                                        ENT_QUOTES
                                                    ) ?>
                                                </span>

                                            </div>

                                            <div style="font-size:0.75rem;color:#5d728b;margin-top:0.4rem;">
                                                Pick the dominant color.
                                            </div>

                                        </div>

                                    </div>


                                    <!-- SHAPE OPTION -->
                                    <div class="rep-option <?= (($representation ?? 'image') === 'shape') ? 'active' : '' ?>" id="repShapeOption">

                                        <label class="rep-header">
                                            <input
                                                type="radio"
                                                name="representation" onchange="document.getElementById('representationChanged').value='1'"
                                                value="shape"
                                                id="repShapeRadio"
                                                <?= (($representation ?? 'image') === 'shape') ? 'checked' : '' ?>
                                            >

                                            <span class="rep-icon">
                                                <i class="fa-solid fa-diamond"></i>
                                            </span>

                                            Shape

                                        </label>

                                        <div
                                            class="rep-panel <?= ($representation === 'shape') ? '' : 'hidden' ?>"
                                            id="shapePanel"
                                        >

                                            <div class="shape-selector" id="shapeSelector">

                                                <input
                                                    type="hidden"
                                                    name="product_shape"
                                                    id="productShape"
                                                    value="<?= htmlspecialchars(
                                                        !empty($productShape)
                                                            ? $productShape
                                                            : (
                                                                (($representation ?? '') === 'shape')
                                                                    ? ($existingProductShape ?? '')
                                                                    : 'circle'
                                                            ),
                                                        ENT_QUOTES
                                                    ) ?>"
                                                >

                                                <div class="shape-btn <?= ($productShape === 'circle') ? 'active' : '' ?>"
                                                    data-shape="circle">●</div>

                                                <div class="shape-btn <?= ($productShape === 'square') ? 'active' : '' ?>"
                                                    data-shape="square">■</div>

                                                <div class="shape-btn <?= ($productShape === 'triangle') ? 'active' : '' ?>"
                                                    data-shape="triangle">▲</div>

                                                <div class="shape-btn <?= ($productShape === 'diamond') ? 'active' : '' ?>"
                                                    data-shape="diamond">◆</div>

                                                <div class="shape-btn <?= ($productShape === 'star') ? 'active' : '' ?>"
                                                    data-shape="star">★</div>

                                            </div>

                                            <div style="font-size:0.75rem;color:#5d728b;margin-top:0.4rem;">
                                                Select a geometric shape.
                                            </div>

                                        </div>

                                    </div>

                                </div>

                            </div>

                        </div>
                      
                  <?php else: ?>
                      <!-- ONLY FOR ADD MODE -->
                        <!-- =========================================================
                            PRODUCT IMAGE
                            ========================================================= -->

                        <div class="inp-box rep">

                          <label> Set product representation</label>

                        <!-- REPRESENTATION: IMAGE, COLOR, SHAPE -->
                        <div class="representation-section">

                            <div class="rep-options">
                            <!-- IMAGE OPTION -->
                            <div class="rep-option active" id="repImageOption">
                                <label class="rep-header">
                                <input type="radio" name="representation" value="image" checked id="repImageRadio">
                                <span class="rep-icon"><i class="fa-solid fa-image"></i></span> Image
                                </label>


                                <div class="photo-buttons">

                                    <!-- CHOOSE FROM DEVICE -->

                                    <label for="representationPhoto" class="photo-button">
                                        📁 Choose from device
                                    </label>
                                    <div class="or-divider">or</div>

                                    <!-- TAKE PHOTO -->

                                    <label
                                        id="openCameraButton"
                                        class="photo-button"
                                    >
                                        📷 Take Photo
                                    </label>

                                </div>


                                <!--
                                    Normal gallery/file picker.

                                    IMPORTANT:
                                    This remains name="photo" so PHP receives:

                                    $_FILES['photo']
                                -->

                                <input
                                    type="file"
                                    id="representationPhoto"
                                    name="photo"
                                    accept="image/jpeg,image/png,image/webp"
                                    hidden
                                >


                                <!-- =====================================================
                                        IMAGE PREVIEW
                                        ===================================================== -->

                                <div
                                    id="photoPreview"
                                    class="photo-preview"
                                >

                                    <img
                                        id="photoPreviewImage"
                                        src=""
                                        alt="Product image preview"
                                    >

                                    <div
                                        id="removePhoto"
                                        class="remove-photo"
                                    >
                                        <i class="fa fa-trash"></i>
                                </div>

                                </div>


                                <div class="note">

                                    400×400 – 1600×1600 px • Max 10MB<br>
                                    Automatically optimized for buyers

                                </div>
                            </div>

                            <!-- COLOR OPTION -->
                            <div class="rep-option" id="repColorOption">
                                <label class="rep-header">
                                <input type="radio" name="representation" value="color" id="repColorRadio">
                                <span class="rep-icon"><i class="fa-solid fa-palette"></i></span> Color
                                </label>
                                <div class="rep-panel hidden" id="colorPanel">
                                <div class="color-picker-wrapper">
                                <input
                                    type="color"
                                    id="colorPicker"
                                    name="product_color"
                                    value="#3D6CE0"
                                >
                                    <span class="color-value" id="colorValue">#3D6CE0</span>
                                </div>
                                <div style="font-size:0.75rem; color:#5d728b; margin-top:0.4rem;">Pick the dominant color.</div>
                                </div>
                            </div>

                            <!-- SHAPE OPTION -->
                            <div class="rep-option" id="repShapeOption">
                                <label class="rep-header">
                                <input type="radio" name="representation" value="shape" id="repShapeRadio">
                                <span class="rep-icon"><i class="fa-solid fa-diamond"></i></span> Shape
                                </label>
                                <div class="rep-panel hidden" id="shapePanel">
                                <div class="shape-selector" id="shapeSelector">
                                    <input
                                        type="hidden"
                                        name="product_shape"
                                        id="productShape"
                                        value="circle"
                                    >
                                    <div type="button" class="shape-btn active" data-shape="circle" aria-label="circle">●</div>
                                    <div type="button" class="shape-btn" data-shape="square" aria-label="square">■</div>
                                    <div type="button" class="shape-btn" data-shape="triangle" aria-label="triangle">▲</div>
                                    <div type="button" class="shape-btn" data-shape="diamond" aria-label="diamond">◆</div>
                                    <div type="button" class="shape-btn" data-shape="star" aria-label="star">★</div>
                                </div>
                                <div style="font-size:0.75rem; color:#5d728b; margin-top:0.4rem;">Select a geometric shape.</div>
                                </div>
                            </div>
                            </div>
                        </div>

                        </div>

                  <?php endif; ?>
                  <div></div>

                <button type="submit"
                        id="productSubmitBtn"
                        onclick="<?= !$hasActiveBattery ? 'showSellerBatteryPopup(); return false;' : '' ?>">
                    <?= $editMode ? 'Update Product' : 'Add Product' ?>
                </button>
                </div>


<script>

/* =========================================================
   PRODUCT CAMERA
   ========================================================= */

(function () {

    const galleryPhoto =
        document.getElementById(
            "galleryPhoto"
        );

    const representationPhoto =
    document.getElementById("editRepresentationPhoto") ||
    document.getElementById("representationPhoto");

    const openCameraButton =
        document.getElementById(
            "openCameraButton"
        );

    const galleryCameraButton =
        document.getElementById("galleryCameraButton");

    const closeCameraButton =
        document.getElementById(
            "closeCameraButton"
        );

    const capturePhotoButton =
        document.getElementById(
            "capturePhotoButton"
        );

    const cameraModal =
        document.getElementById(
            "cameraModal"
        );

    const cameraVideo =
        document.getElementById(
            "cameraVideo"
        );

    const cameraCanvas =
        document.getElementById(
            "cameraCanvas"
        );

    const photoPreview =
        document.getElementById(
            "photoPreview"
        );

    const photoPreviewImage =
        document.getElementById(
            "photoPreviewImage"
        );

    const removePhoto =
        document.getElementById(
            "removePhoto"
        );


    let cameraStream = null;

    let selectedProductPhoto = null;

    let previewURL = null;

    // Determines whether the camera photo goes to the
    // representation input or the public gallery.
    let cameraTarget = "representation";


    const MAX_FILE_SIZE =
        10 * 1024 * 1024;


    /* =====================================================
    GALLERY - MULTIPLE PHOTOS IN EDIT MODE
    ===================================================== */

    const isEditMode = !!(
        galleryPhoto &&
        galleryPhoto.multiple
    );

    let selectedProductPhotos = [];

    const multiPhotoPreview =
        document.getElementById("multiPhotoPreview");

    const photoCount =
        document.getElementById("photoCount");
    /* =====================================================
    REMOVE EXISTING DATABASE GALLERY IMAGES
    ===================================================== */

    const removedGalleryImages =
        document.getElementById("removedGalleryImages");

    if (multiPhotoPreview && removedGalleryImages) {

        multiPhotoPreview.addEventListener("click", function (event) {

            const removeButton = event.target.closest(
                ".existing-image-remove"
            );

            if (!removeButton) return;

            const imageItem = removeButton.closest(
                ".existing-gallery-image"
            );

            if (!imageItem) return;

            const imageId = imageItem.dataset.imageId;

            if (!imageId) return;

            /*
            * Prevent the same image ID from being submitted twice.
            */
            const alreadyMarked = removedGalleryImages.querySelector(
                `input[value="${imageId}"]`
            );

            if (alreadyMarked) return;

            /*
            * Record the database image ID for PHP.
            */
            const hiddenInput = document.createElement("input");

            hiddenInput.type = "hidden";
            hiddenInput.name = "remove_gallery_image_ids[]";
            hiddenInput.value = imageId;

            removedGalleryImages.appendChild(hiddenInput);

            /*
            * Remove the saved image from the visual preview.
            */
            imageItem.remove();

            /*
            * Refresh the gallery count.
            */
            updateGalleryCount();

        });

    }

    const galleryValidationMessage =
        document.getElementById("galleryValidationMessage");


    /*
    * Count existing database images.
    */
    function getExistingGalleryCount() {

        if (!multiPhotoPreview) return 0;

        return multiPhotoPreview.querySelectorAll(
            ".existing-gallery-image"
        ).length;

    }


    /*
    * Count existing and newly selected images.
    */
    function getTotalGalleryCount() {

        return getExistingGalleryCount() +
            selectedProductPhotos.length;

    }


    /*
    * Update image counter.
    */
    function updateGalleryCount() {

        const total = getTotalGalleryCount();

        if (photoCount) {

            photoCount.textContent =
                `${total}/15 photos selected`;

        }

        if (galleryValidationMessage) {

            if (total < 2) {

                galleryValidationMessage.textContent =
                    `Add ${2 - total} more photo(s) to make this product public.`;

            } else if (total > 15) {

                galleryValidationMessage.textContent =
                    "Maximum 15 photos allowed.";

            } else {

                galleryValidationMessage.textContent =
                    "Gallery requirements satisfied.";

            }

        }

    }


    /*
    * Handle file selection.
    */
    if (galleryPhoto) {

        galleryPhoto.addEventListener("change", function () {

            const newFiles = Array.from(this.files);

            const existingCount = getExistingGalleryCount();

            if (
                existingCount +
                selectedProductPhotos.length +
                newFiles.length > 15
            ) {

                alert("A product gallery cannot exceed 15 photos.");

                this.value = "";

                return;

            }

            for (const file of newFiles) {

                addGalleryPhoto(file);

            }

            updateMultiplePhotoInput();

            renderMultiplePhotoPreviews();

        });

    }
    
    /* =========================================
    SINGLE REPRESENTATION IMAGE PREVIEW
    ========================================= */

    if (representationPhoto) {

        representationPhoto.addEventListener("change", function () {

            const file = this.files[0];

            if (file) {
                useProductPhoto(file);
            }

        });

    }

    function updateMultiplePhotoInput() {

        const dataTransfer = new DataTransfer();

        selectedProductPhotos.forEach(file => {
            dataTransfer.items.add(file);
        });

        galleryPhoto.files = dataTransfer.files;
    }

    function renderMultiplePhotoPreviews() {

        if (!multiPhotoPreview) return;

        /*
        * Remove only newly selected previews.
        * Existing database images remain untouched.
        */
        multiPhotoPreview.querySelectorAll(
            ".new-gallery-image"
        ).forEach(item => item.remove());


        selectedProductPhotos.forEach((file, index) => {

            const previewURL = URL.createObjectURL(file);

            const item = document.createElement("div");

            item.className =
                "multi-photo-item new-gallery-image";


            const image = document.createElement("img");

            image.src = previewURL;

            image.alt = "New gallery image";


            const removeButton = document.createElement("div");

            removeButton.className = "multi-photo-remove";

            removeButton.innerHTML =
                '<i class="fa-solid fa-trash"></i>';


            removeButton.addEventListener("click", function () {

                URL.revokeObjectURL(previewURL);

                selectedProductPhotos.splice(index, 1);

                updateMultiplePhotoInput();

                renderMultiplePhotoPreviews();

            });


            item.appendChild(image);

            item.appendChild(removeButton);

            multiPhotoPreview.appendChild(item);

        });


        updateGalleryCount();

    }

    /* =====================================================
    ADD CAMERA PHOTO TO PUBLIC GALLERY
    ===================================================== */

    function addGalleryPhoto(file) {

        if (!galleryPhoto) {
            alert("Gallery photo input was not found.");
            return;
        }

        // Check file format
        if (
            ![
                "image/jpeg",
                "image/png",
                "image/webp"
            ].includes(file.type)
        ) {

            alert("Only JPG, PNG and WEBP images are allowed.");

            return;
        }

        // Check file size
        if (file.size > MAX_FILE_SIZE) {

            alert("Each photo must not exceed 10MB.");

            return;
        }

        // Maximum 15 photos
        if (getTotalGalleryCount() >= 15) {

            alert("You can select a maximum of 15 photos.");

            return;
        }

        // Add captured photo to gallery
        selectedProductPhotos.push(file);

        // Synchronise files with the input
        updateMultiplePhotoInput();

        // Refresh previews
        renderMultiplePhotoPreviews();

    }

    /* =====================================================
    OPEN CAMERA
    ===================================================== */

    async function openProductCamera(target = "representation") {

        cameraTarget = target;

        if (
            !navigator.mediaDevices ||
            !navigator.mediaDevices.getUserMedia
        ) {

            alert(
                "Your browser does not support camera access. Please choose a photo from your device."
            );

            return;
        }

        try {

            cameraStream =
                await navigator.mediaDevices.getUserMedia({

                    video: {

                        facingMode: {
                            ideal: "environment"
                        },

                        width: {
                            ideal: 1280
                        },

                        height: {
                            ideal: 960
                        }

                    },

                    audio: false

                });

            cameraVideo.srcObject = cameraStream;

            cameraModal.classList.add("active");

            await cameraVideo.play();

        } catch (error) {

            console.error("Camera error:", error);

            alert(
                "Unable to access the camera. Please allow camera permission or choose a photo from your device."
            );

        }

    }


    // Representation camera
    if (openCameraButton) {

        openCameraButton.addEventListener("click", function () {

            openProductCamera("representation");

        });

    }


    // Public gallery camera
    if (galleryCameraButton) {

        galleryCameraButton.addEventListener("click", function () {

            openProductCamera("gallery");

        });

    }

    /* =====================================================
       CAPTURE PHOTO
       ===================================================== */

    if (capturePhotoButton) {
        capturePhotoButton.addEventListener(
            "click",
            function () {

            if (
                !cameraStream ||
                !cameraVideo.videoWidth
            ) {

                return;

            }


            /*
             * IMPORTANT:
             *
             * Limit the captured image.
             *
             * We do NOT save the camera's
             * full native resolution.
             */

            const MAX_WIDTH = 1280;

            const MAX_HEIGHT = 1280;


            let width =
                cameraVideo.videoWidth;

            let height =
                cameraVideo.videoHeight;


            const ratio =
                Math.min(
                    MAX_WIDTH / width,
                    MAX_HEIGHT / height,
                    1
                );


            width =
                Math.round(
                    width * ratio
                );

            height =
                Math.round(
                    height * ratio
                );


            cameraCanvas.width =
                width;

            cameraCanvas.height =
                height;


            const context =
                cameraCanvas.getContext(
                    "2d",
                    {
                        alpha: false
                    }
                );


            context.drawImage(
                cameraVideo,
                0,
                0,
                width,
                height
            );


            /*
             * Convert directly to JPEG.
             *
             * 80 quality gives a good
             * product image while keeping
             * memory/file size reasonable.
             */

            cameraCanvas.toBlob(
                function (blob) {

                    if (!blob) {

                        alert(
                            "Unable to capture the photo. Please try again."
                        );

                        return;

                    }


                    const file =
                        new File(
                            [blob],
                            "product-camera.jpg",
                            {
                                type:
                                    "image/jpeg",
                                lastModified:
                                    Date.now()
                            }
                        );


                    if (cameraTarget === "gallery") {

                        addGalleryPhoto(file);

                    } else {

                        useProductPhoto(file);

                    }

                    closeCamera();

                },

                "image/jpeg",

                0.80

            );

        }
    );
    }

    /* =====================================================
    USE PRODUCT REPRESENTATION PHOTO
    ===================================================== */

    function useProductPhoto(file) {

        if (!representationPhoto) {
            alert("Representation photo input was not found.");
            return;
        }

        if (
            ![
                "image/jpeg",
                "image/png",
                "image/webp"
            ].includes(file.type)
        ) {
            alert("Please select a JPG, PNG or WEBP image.");
            return;
        }

        if (file.size > MAX_FILE_SIZE) {
            alert("The image must not exceed 10MB.");
            return;
        }

        // Store the selected representation image
        selectedProductPhoto = file;

        // Attach image to the correct input: name="photo"
        try {

            const dataTransfer = new DataTransfer();

            dataTransfer.items.add(file);

            representationPhoto.files = dataTransfer.files;

        } catch (error) {

            console.error("Unable to attach photo:", error);

            alert("Unable to attach the photo. Please try again.");

            return;
        }

        // Release previous preview URL
        if (previewURL) {
            URL.revokeObjectURL(previewURL);
        }

        // Generate new preview
        previewURL = URL.createObjectURL(file);

        photoPreviewImage.src = previewURL;

        photoPreview.style.display = "block";
    }


    /* =====================================================
       CLOSE CAMERA
       ===================================================== */

    if (closeCameraButton) {
        closeCameraButton.addEventListener(
            "click",
            closeCamera
        );
    }


    function closeCamera() {

        if (cameraStream) {

            cameraStream
                .getTracks()
                .forEach(
                    function (track) {

                        track.stop();

                    }
                );

            cameraStream = null;

        }


        cameraVideo.srcObject =
            null;


        cameraModal.classList.remove(
            "active"
        );

    }


    /* =====================================================
       REMOVE PHOTO
       ===================================================== */

    if (removePhoto) {
        removePhoto.addEventListener("click", function () {

            selectedProductPhoto = null;

            if (representationPhoto) {
                representationPhoto.value = "";
            }

            if (previewURL) {
                URL.revokeObjectURL(previewURL);
                previewURL = null;
            }

            if (photoPreviewImage) {
                photoPreviewImage.src = "";
            }

            if (photoPreview) {
                photoPreview.style.display = "none";
            }

        });
    }

    /* =====================================================
    INITIALISE GALLERY COUNTER
    ========================================================= */

    updateGalleryCount();

    /* =========================================================
    PUBLIC PRODUCT SUBMISSION VALIDATION
    ========================================================= */

    const productForm = document.querySelector(
        ".form-wrapper form"
    );

    const publicToggle =
        document.getElementById("publicToggle");

    const descriptionInput =
        document.getElementById("description");


    if (productForm) {

        productForm.addEventListener("submit", function (event) {

            const isPublic =
                publicToggle &&
                publicToggle.getAttribute("aria-checked") === "true";


            /*
            * Private products retain their existing behaviour.
            */
            if (!isPublic) return;

        });

    }

    /* =====================================================
       CLEANUP
       ===================================================== */

    window.addEventListener(
        "beforeunload",
        function () {

            closeCamera();

            if (previewURL) {

                URL.revokeObjectURL(
                    previewURL
                );

            }

        }
    );

})();

/* =====================================================
   PUBLIC / PRIVATE PRODUCT VISIBILITY CONTROL
   ===================================================== */

const publicToggle = document.getElementById("publicToggle");

const switchState = document.getElementById("switchState");

const isPublicInput = document.getElementById("isPublicInput");

const descriptionField = document.getElementById("publicDescriptionField");

const originalPriceField = document.getElementById("publicOriginalPriceField");

const buyingPriceGroup = document.getElementById("buyingPriceGroup");

const buyingPriceInput = document.getElementById("buyingPrice");

const galleryField = document.getElementById("publicGalleryField");

const currentImageField =
    document.getElementById("currentImageField");

const representationField = document.getElementById("representationField");

// Tracks whether the form has been switched to Add Product
// without reloading the page.
let forceAddProductMode = false;

function updatePublicMode() {

    const isPublic =
        !forceAddProductMode &&
        publicToggle &&
        publicToggle.getAttribute("aria-checked") === "true";

    // Update the switch and hidden database value
    if (publicToggle) {
        publicToggle.setAttribute(
            "aria-checked",
            isPublic ? "true" : "false"
        );
    }

    if (switchState) {
        switchState.textContent = isPublic ? "ON" : "OFF";
    }

    if (isPublicInput) {
        isPublicInput.value = isPublic ? "1" : "0";
    }

    // Public-only fields
    if (descriptionField) {
        descriptionField.hidden = !isPublic;
        descriptionField.style.display = isPublic ? "" : "none";
    }

    if (originalPriceField) {
        originalPriceField.hidden = !isPublic;
        originalPriceField.style.display = isPublic ? "" : "none";
    }

    if (galleryField) {
        galleryField.hidden = !isPublic;
        galleryField.style.display = isPublic ? "" : "none";
    }

    // Buying price: private mode and Add Product mode
    if (buyingPriceGroup) {
        buyingPriceGroup.hidden = isPublic;
        buyingPriceGroup.style.display = isPublic ? "none" : "";
    }

    if (buyingPriceInput) {
        buyingPriceInput.required = !isPublic;
    }

    // Private/edit-only image field
    if (currentImageField) {
        const showCurrentImage = !isPublic && !forceAddProductMode;

        currentImageField.hidden = !showCurrentImage;
        currentImageField.style.display = showCurrentImage ? "" : "none";
    }

    // Product representation:
    // Visible in private mode and Add Product mode.
    if (representationField) {
        representationField.hidden = isPublic;
        representationField.style.display = isPublic ? "none" : "";
    }

    // Hide the public switch itself when entering Add Product mode
    const cardTopbar = document.querySelector(
        "#add-products .card-topbar"
    );

    if (cardTopbar) {
        cardTopbar.style.display = forceAddProductMode ? "none" : "";
    }
}

if (publicToggle) {

    publicToggle.addEventListener("click", function () {

        // A manual switch click means we are in normal edit mode.
        forceAddProductMode = false;

        const currentlyPublic =
            this.getAttribute("aria-checked") === "true";

        this.setAttribute(
            "aria-checked",
            currentlyPublic ? "false" : "true"
        );

        updatePublicMode();
    });

    // Apply the correct state when the edit form loads
    updatePublicMode();
}

const descriptionInput = document.getElementById("description");
const descriptionCounter = document.getElementById("descriptionCounter");

if (descriptionInput) {

    function validateDescription() {
        const length = descriptionInput.value.trim().length;

        descriptionCounter.textContent =
            `${length}/150 characters`;
    }

    descriptionInput.addEventListener("input", validateDescription);

    validateDescription();
}

</script>

            </form>
            </div>
          </div>
          <!-- 
          
          <div id="funds" class="tab-panel">
            <p>Access your earnings</em> <br><strong>Withdraw funds you’ve earned from completed sales <i class="fa-regular fa-circle-check"></i></strong></p>
            
            <div class="form-wrapper">
              <form method="POST" enctype="multipart/form-data">
                <h1>Withdraw Funds</h1>
                <?php if (!empty($error)): ?>
                  <p class="errorMessage usrWlt">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <?= htmlspecialchars($error); ?>
                  </p>
                <?php endif; ?>
                <?php if (!empty($success)): ?>
                  <p class="successMessage usrWlt" data-redirect="/sellerPage">
                    <i class="fa-solid fa-check-circle"></i> <?= $success ?>
                  </p>

                  <script>
                    showNotification(
                      `<i class="fa-solid fa-check-circle"></i> <?= addslashes($success) ?>`,
                      4000
                    );
                  </script>
                <?php endif; ?>

                <input type="hidden" name="withdraw_wallet" value="seller">

                <div class="formBody active">
                  <div class="card">
                    <i class="fa fa-wallet icon"></i>
                    <h3>Wallet Health</h3>

                    <div class="stat">KES <?= number_format($walletBalance, 2) ?></div>
                    <p class="meta">Available for withdrawal</p>

                    <div class="progress">
                      <span style="width:<?= min(($walletBalance/20000)*100,100) ?>%"></span>
                    </div>

                    <p class="small">KES 0 pending clearance</p>
                  </div>

                  <div>
                    <div class="inp-box">
                      <label>Withdrawal Amount</label>
                      <input type="number" name="withdraw_sales_amount" placeholder="Enter amount" min="0" required>
                      <button type="submit">Request Withdrawal</button>
                    </div>
                  </div>
                </div>
              </form>
            </div>
          </div> -->
        </div>
      </div>

      <h1>Most Recent Orders</h1>

      <div class="filter-bar">
        <select id="statusFilter">
          <option value="all">All Orders</option>
          <option value="pending">Pending</option>
          <option value="shipped">Shipped</option>
          <option value="delivered">Delivered</option>
        </select>
      </div>

      <!-- DESKTOP TABLE -->
      <div class="table-wrapper sellerOrdersTrack">

        <table id="ordersTable">
          <thead>
            <tr>
              <th>Order</th>
              <th>Product</th>
              <th>Item&nbsp;Qty</th>
              <th>Total</th>
              <th>Buyer</th>
              <th>Payment</th>
              <th>Status</th>
              <th>Paid&nbsp;by</th>
              <th>Receipt</th>
              <th class="actions">Actions</th>
            </tr>
          </thead>
          <tbody>
          <?php
          if (!empty($sellerOrders)) {
              $count = 1;
              foreach ($sellerOrders as $order) {
                  // -----------------------------------------
                  // PRODUCT IMAGES
                  // -----------------------------------------

                  $productImages = [];

                  if (!empty($order['product_images'])) {

                      $images = explode('|||', $order['product_images']);

                      // Remove empty values
                      $images = array_filter($images);

                      // Maximum of 3 images
                      $productImages = array_slice($images, 0, 3);
                  }

                  // Default image
                  $defaultImage = "Images/Makethub Logo.png";
                  $imageHTML = '
                    <div
                        class="order-product-images order-details-trigger"
                        data-order-id="' . (int)$order['order_id'] . '"
                        role="button"
                        tabindex="0"
                        aria-label="View order details"
                    >';
                  foreach ($productImages as $image) {

                      $image = trim($image);

                      if (
                          empty($image) ||
                          !file_exists($image)
                      ) {
                          $image = $defaultImage;
                      }

                      $image = htmlspecialchars($image, ENT_QUOTES, 'UTF-8');

                      $imageHTML .= "
                          <img
                              src=\"{$image}\"
                              alt=\"Product\"
                              loading=\"lazy\"
                          >
                      ";
                  }

                  $imageHTML .= '</div>';
                  $productCount = (int)$order['product_count'];

                  $total = number_format($order['seller_total'], 2);
                  $date = formatDate($order['created_at']);

                  // Payment badge
                  $paymentStatus = strtolower($order['payment_status'] ?? '');
                  $paymentClass = $paymentStatus === 'paid' ? 'paid' : 'pending';
                  $paymentLabel = ucfirst($paymentStatus ?: 'Pending');

                  // Order status badge
                  $statusClass = strtolower($order['order_status'] ?? '');
                  $statusLabel = ucfirst($order['order_status'] ?? 'Pending');

                  // Optional tooltip for shipped/delivered timestamps
                  $statusTooltip = '';
                  if (!empty($order['shipped_at'])) {
                      $statusTooltip .= "Shipped: " . date("d M Y H:i", strtotime($order['shipped_at']));
                  }
                  if (!empty($order['delivered_at'])) {
                      if ($statusTooltip) $statusTooltip .= "\n";
                      $statusTooltip .= "Delivered: " . date("d M Y H:i", strtotime($order['delivered_at']));
                  }
                  
                  // Product image
                  $productImage = !empty($order['image_path']) && file_exists($order['image_path']) 
                                  ? htmlspecialchars($order['image_path']) 
                                  : "Images/Makethub Logo.png"; // default image

                  echo "<tr data-order-id='" . (int)$order ['order_id'] . "' data-status='" . htmlspecialchars($order['order_status'], ENT_QUOTES, 'UTF-8') . "'>
                          <td>
                            <div class='newStylOrd'>
                              #{$order['order_code']}<p>{$date}</p>
                            </div>
                          </td>
                          <td>{$imageHTML}</td>
                          <td>{$productCount}</td>
                          <td>KES {$total}</td>
                          <td>".htmlspecialchars(ucwords(strtolower($order['buyer_name'])))."</td>
                          <td><span class='badge {$paymentClass}'>{$paymentLabel}</span></td>
                          <td><span class='badge {$statusClass}' title=\"".htmlspecialchars($statusTooltip)."\">{$statusLabel}</span></td>
                          <td>".htmlspecialchars(ucfirst($order['payment_method'] ?? 'Unknown'))."</td>
                          <td>
                            <div
                                class='receiptTd order-details-trigger'
                                data-order-id='{$order['order_id']}'
                                role='button'
                                tabindex='0'
                                aria-label='View order receipt'
                            >
                                <i class='fa-solid fa-receipt'></i>
                            </div>
                          </td>
                          <td class='actions'>
                        <div>";

                  // Action based on status
                  if ($statusClass === 'pending') {
                    echo "
                        <button
                            class='btn-ship'
                            data-id='{$order['order_id']}'
                        >
                            Mark&nbsp;as&nbsp;Shipped
                        </button>

                        <button
                            type='button'
                            class='ordDlte'
                            data-order-id='{$order['order_id']}'
                            aria-label='Delete order'
                            title='Delete order'
                        >
                            <i class='fa-solid fa-trash'></i>
                        </button>
                    ";
                  } else {
                    echo "
                        <button
                            class='btn-view'
                            data-buyer='{$order['buyer_id']}'
                            data-order='{$order['order_code']}'
                            data-buyername='".htmlspecialchars(
                                $order['buyer_name'],
                                ENT_QUOTES
                            )."'
                        >
                            <i class='fa-solid fa-eye'></i>
                        </button>

                        <button
                            type='button'
                            class='ordDlte'
                            data-order-id='{$order['order_id']}'
                            aria-label='Delete order'
                            title='Delete order'
                        >
                            <i class='fa-solid fa-trash'></i>
                        </button>
                    ";
                  }

                  echo "      </div>
                          </td>
                        </tr>";
                  $count++;
              }
          } else {
            // Display message when no data
            echo "<tr>
                    <td colspan='10' style='text-align:center; color:#888;'>No data available in table</td>
                  </tr>";
            }
          ?>
          </tbody>
        </table>
      </div>
      
      <p class="toggleOrdersOrMarket">Click <button href="" onclick="toggleSellerOrdersTrack()">View&nbsp;All&nbsp;Orders</button> to access all your orders.</p>



        <div class="main-grid">

            <section>

                <div class="card chart-card">

                    <div class="card-heading">
                        <div>
                            <h2 id="chartTitle">Compare daily sales</h2>
                            <p class="subtitle" id="chartSubtitle">
                                Compare the total sales of each day.
                            </p>
                        </div>
                    </div>

                    <div class="period-controls" role="group"
                        aria-label="Sales comparison period">

                        <button class="period-btn active"
                                data-mode="day"
                                aria-pressed="true">
                            Daily
                        </button>

                        <button class="period-btn"
                                data-mode="week"
                                aria-pressed="false">
                            Weekly
                        </button>

                        <button class="period-btn"
                                data-mode="month"
                                aria-pressed="false">
                            Monthly
                        </button>

                    </div>

                    <div class="filters">
                        <label id="periodLabel" for="periodSelect">
                            Selected week
                        </label>

                        <select id="periodSelect"
                                class="filter-control"></select>

                        <label for="yearSelect">Year</label>

                        <select id="yearSelect"
                                class="filter-control"></select>
                    </div>

                    <div class="chart-meta">
                        <div class="legend">
                            <div class="legend-item">
                                <span class="legend-dot"></span>
                                Other periods
                            </div>

                            <div class="legend-item">
                                <span class="legend-dot green"></span>
                                Best performer 
                            </div>
                        </div>

                        <div class="chart-summary" id="chartSummary">
                            7 days compared
                        </div>
                    </div>

                    <div class="chart-container" id="chartContainer">
                        <canvas id="salesChart"
                                aria-label="Sales comparison bar chart"
                                role="img">
                            Sales comparison chart.
                        </canvas>

                        <div class="tooltip" id="chartTooltip">
                            <span id="tooltipLabel"></span>
                            <strong id="tooltipValue"></strong>
                        </div>
                    </div>

                    <div class="chart-footer">
                        <p id="chartFooterText">
                            Bars are ranked by total sales. The green bar
                            identifies the highest-selling period.
                        </p>

                        <button class="export-btn" id="exportBtn">
                            Export CSV ↗
                        </button>
                    </div>

                </div>

                <div class="summary-grid">

                    <div class="summary-card">
                        <div class="summary-label" id="totalLabel">
                            Total sales this week
                        
                        </div>

                        <div class="summary-value" id="totalSales">
                            KES 0
                        </div>

                        <div class="summary-note">
                            Combined sales for the selected period
                        </div>
                    </div>

                    <div class="summary-card">
                        <div class="summary-label">Best performer 🎉<i class="fa-solid fa-ranking-star"></i></div>

                        <div class="summary-value green-text"
                            id="bestSales">
                            KES 0
                        </div>

                        <div class="summary-note" id="bestSalesNote">
                            Highest sales recorded
                        </div>
                    </div>

                    <div class="summary-card">
                        <div class="summary-label">Average per period<i class="fa-solid fa-gauge"></i></div>

                        <div class="summary-value" id="averageSales">
                            KES 0
                        </div>

                        <div class="summary-note" id="averageNote">
                            Average sales for each comparison
                        </div>
                    </div>

                </div>

            </section>

            <aside class="sidebar">

                <div class="side-card">
                    <h3 class="side-title" style="margin-top:8px">
                        Period champion
                    </h3>

                    <div class="winner-icon"><i class="fa-solid fa-ranking-star"></i></div>

                    <div class="winner-period" id="winnerName">
                        Loading...
                    </div>

                    <div class="winner-amount" id="winnerAmount">
                        KES 0
                    </div>

                    <div class="winner-description" id="winnerDescription">
                        The highest-performing period will appear here.
                    </div>
                </div>

                <div class="side-card">
                    <h3 class="side-title">Top 3 performance ranking</h3>

                    <div class="rank-list" id="rankingList"></div>
                </div>

                <div class="side-card">
                    <h3 class="side-title">Quick Summary</h3>

                    <div class="insight-box" id="insightBox">
                        Loading sales insights...
                    </div>

                    <p class="side-footnote">
                        Sales revenue is the sum of recorded sales.
                        Refunds, voids, taxes and discounts should be handled
                        according to your POS accounting rules.
                    </p>
                </div>

            </aside>

        </div>

<script>

/* =========================================================
   MAKETHUB SALES ANALYTICS — BACKEND-DRIVEN JAVASCRIPT

   Uses your existing HTML IDs and CSS classes.
   No demo data and no JavaScript sales aggregation.
   PHP/MySQL returns chart points, totals, averages and ranking.
========================================================= */

"use strict";

const analytics$ = id => document.getElementById(id);

const moneyFormatter = new Intl.NumberFormat("en-KE", {
    maximumFractionDigits: 2
});

const dateFormatter = new Intl.DateTimeFormat("en-GB", {
    day: "numeric",
    month: "short",
    year: "numeric"
});

const monthFormatter = new Intl.DateTimeFormat("en-GB", {
    month: "long"
});

const canvas = analytics$("salesChart");
const ctx = canvas.getContext("2d");
const chartContainer = analytics$("chartContainer");
const tooltip = analytics$("chartTooltip");

const state = {
    mode: "day",
    year: new Date().getFullYear(),
    month: new Date().getMonth() + 1,
    weekStart: null,
    data: [],
    summary: null,
    bars: [],
    hoveredIndex: -1,
    animationFrame: null,
    requestNumber: 0,
    loading: false
};

/* =========================================================
   FORMATTERS AND DATE HELPERS
========================================================= */

function formatMoney(amount) {
    return "KES " + moneyFormatter.format(Number(amount) || 0);
}

function shortMoney(amount) {
    amount = Number(amount) || 0;

    if (amount >= 1000000) {
        return "KES " + (amount / 1000000).toFixed(1) + "M";
    }

    if (amount >= 1000) {
        return "KES " + (amount / 1000).toFixed(1) + "k";
    }

    return "KES " + moneyFormatter.format(amount);
}

function dateKey(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, "0");
    const d = String(date.getDate()).padStart(2, "0");

    return `${y}-${m}-${d}`;
}

function parseDate(value) {
    const [year, month, day] = value.split("-").map(Number);
    return new Date(year, month - 1, day);
}

function addDays(date, amount) {
    const result = new Date(date);
    result.setDate(result.getDate() + amount);
    return result;
}

function startOfWeek(date) {
    const result = new Date(date);

    result.setHours(0, 0, 0, 0);

    result.setDate(
        result.getDate() - ((result.getDay() + 6) % 7)
    );

    return result;
}

function formatAnalyticsDate(date) {
    return dateFormatter.format(date);
}

/* =========================================================
   SELECTORS
========================================================= */

function initializeYearSelector() {
    const select = analytics$("yearSelect");
    const currentYear = new Date().getFullYear();

    select.innerHTML = "";

    for (
        let year = currentYear - 5;
        year <= currentYear + 1;
        year++
    ) {
        const option = document.createElement("option");

        option.value = String(year);
        option.textContent = String(year);

        select.appendChild(option);
    }

    select.value = String(state.year);
}

function getWeeksForYear(year) {
    const firstDay = new Date(year, 0, 1);
    const lastDay = new Date(year, 11, 31);

    let monday = startOfWeek(firstDay);
    const weeks = [];

    while (monday <= lastDay) {
        const sunday = addDays(monday, 6);

        if (
            monday.getFullYear() === year ||
            sunday.getFullYear() === year
        ) {
            weeks.push({
                start: new Date(monday),
                end: new Date(sunday)
            });
        }

        monday = addDays(monday, 7);
    }

    return weeks;
}

function initializePeriodSelector() {
    const select = analytics$("periodSelect");

    select.innerHTML = "";

    if (state.mode === "day") {
        analytics$("periodLabel").textContent = "Selected week";

        const weeks = getWeeksForYear(state.year);

        weeks.forEach(week => {
            const option = document.createElement("option");

            option.value = dateKey(week.start);

            option.textContent =
                `${formatAnalyticsDate(week.start)} – ${formatAnalyticsDate(week.end)}`;

            select.appendChild(option);
        });

        const desired = state.weekStart
            ? dateKey(state.weekStart)
            : dateKey(startOfWeek(new Date()));

        if (
            [...select.options].some(
                option => option.value === desired
            )
        ) {
            select.value = desired;
        } else if (select.options.length) {
            const thisYearWeek = weeks.find(week =>
                week.start.getFullYear() === state.year ||
                week.end.getFullYear() === state.year
            );

            select.value = thisYearWeek
                ? dateKey(thisYearWeek.start)
                : select.options[0].value;
        }

        state.weekStart = parseDate(select.value);
    }

    if (state.mode === "week") {
        analytics$("periodLabel").textContent = "Selected month";

        for (let month = 1; month <= 12; month++) {
            const option = document.createElement("option");

            option.value = String(month);

            option.textContent = monthFormatter.format(
                new Date(state.year, month - 1, 1)
            );

            select.appendChild(option);
        }

        select.value = String(state.month);
    }

    if (state.mode === "month") {
        analytics$("periodLabel").textContent = "Year comparison";

        const option = document.createElement("option");

        option.value = String(state.year);
        option.textContent = `January – December ${state.year}`;

        select.appendChild(option);
    }
}

/* =========================================================
   REQUEST BACKEND DATA
========================================================= */

async function loadSalesAnalytics() {
    const thisRequest = ++state.requestNumber;

    state.loading = true;

    analytics$("chartSummary").textContent = "Loading sales…";

    analytics$("chartFooterText").textContent =
        "Fetching sales totals from the database…";

    const params = new URLSearchParams();

    params.set("action", "get_sales_analytics");
    params.set("mode", state.mode);
    params.set("year", String(state.year));

    if (state.mode === "day") {
        params.set(
            "week_start",
            dateKey(parseDate(analytics$("periodSelect").value))
        );
    } else if (state.mode === "week") {
        params.set("month", analytics$("periodSelect").value);
    }

    try {
        const response = await fetch(window.location.href, {
            method: "POST",
            credentials: "same-origin",

            headers: {
                "Content-Type":
                    "application/x-www-form-urlencoded; charset=UTF-8",

                "X-Requested-With": "XMLHttpRequest"
            },

            body: params.toString()
        });

        const raw = await response.text();

        let result;

        try {
            result = JSON.parse(raw);
        } catch (error) {
            console.error(
                "Sales analytics response was not JSON:",
                raw
            );

            throw new Error(
                "The server returned an unexpected response. " +
                "Check PHP errors and place the analytics handler " +
                "before HTML output."
            );
        }

        if (!response.ok || !result.success) {
            throw new Error(
                result.message || "Could not load sales analytics."
            );
        }

        if (thisRequest !== state.requestNumber) {
            return;
        }

        state.data = Array.isArray(result.data)
            ? result.data
            : [];

        state.summary = result.summary || null;
        state.loading = false;

        updateDashboard();

    } catch (error) {
        if (thisRequest !== state.requestNumber) {
            return;
        }

        state.loading = false;

        console.error("Sales analytics:", error);

        analytics$("chartSummary").textContent = "Unable to load";
        analytics$("chartFooterText").textContent = error.message;

        state.data = [];
        state.summary = null;

        updateDashboard();
    }
}

/* =========================================================
   CHART CANVAS
========================================================= */

function resizeCanvas() {
    const rect = chartContainer.getBoundingClientRect();

    if (!rect.width || !rect.height) {
        return;
    }

    const dpr = Math.min(window.devicePixelRatio || 1, 2);

    canvas.width = Math.round(rect.width * dpr);
    canvas.height = Math.round(rect.height * dpr);

    canvas.style.width = rect.width + "px";
    canvas.style.height = rect.height + "px";

    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    drawChart();
}

function roundedRect(context, x, y, width, height, radius) {
    const r = Math.max(
        0,
        Math.min(radius, width / 2, height / 2)
    );

    context.beginPath();

    context.moveTo(x + r, y);
    context.lineTo(x + width - r, y);

    context.quadraticCurveTo(
        x + width,
        y,
        x + width,
        y + r
    );

    context.lineTo(x + width, y + height - r);

    context.quadraticCurveTo(
        x + width,
        y + height,
        x + width - r,
        y + height
    );

    context.lineTo(x + r, y + height);

    context.quadraticCurveTo(
        x,
        y + height,
        x,
        y + height - r
    );

    context.lineTo(x, y + r);

    context.quadraticCurveTo(
        x,
        y,
        x + r,
        y
    );

    context.closePath();
}

function drawChart() {
    const width = chartContainer.clientWidth;
    const height = chartContainer.clientHeight;

    if (!width || !height || !canvas.width) {
        return;
    }

    ctx.clearRect(0, 0, width, height);

    state.bars = [];

    const data = state.data;

    if (!data.length) {
        ctx.fillStyle = "#898888";
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.font = "13px sans-serif";

        ctx.fillText(
            state.loading
                ? "Loading sales data…"
                : "No sales data for this period",
            width / 2,
            height / 2
        );

        return;
    }

    const values = data.map(
        item => Number(item.amount) || 0
    );

    const maximum = Math.max(...values, 0);
    const winnerIndex = values.indexOf(maximum);

    const left = width < 420 ? 48 : 64;
    const right = 12;
    const top = 32;
    const bottom = 48;

    const chartWidth = Math.max(
        1,
        width - left - right
    );

    const chartHeight = Math.max(
        1,
        height - top - bottom
    );

    const maxScale = maximum > 0
        ? maximum * 1.25
        : 1;

    ctx.textAlign = "right";
    ctx.textBaseline = "middle";
    ctx.font = "10px sans-serif";
    ctx.fillStyle = "#898888";

    for (let i = 0; i <= 4; i++) {
        const ratio = i / 4;
        const y = top + chartHeight * ratio;
        const value = maxScale * (1 - ratio);

        ctx.strokeStyle = "#edf0f3";
        ctx.lineWidth = 1;

        ctx.beginPath();
        ctx.moveTo(left, y);
        ctx.lineTo(width - right, y);
        ctx.stroke();

        ctx.fillText(
            shortMoney(value).replace("KES ", ""),
            left - 8,
            y
        );
    }

    const slotWidth = chartWidth / data.length;

    const barWidth = Math.min(
        46,
        Math.max(9, slotWidth * 0.57)
    );

    const pulse = (
        Math.sin(performance.now() / 450) + 1
    ) / 2;

    data.forEach((item, index) => {
        const amount = Number(item.amount) || 0;

        const slotX = left + index * slotWidth;

        const x = slotX + (slotWidth - barWidth) / 2;

        const barHeight = maximum > 0
            ? (amount / maxScale) * chartHeight
            : 0;

        const y = top + chartHeight - barHeight;

        const isWinner =
            index === winnerIndex && maximum > 0;

        const isHovered =
            state.hoveredIndex === index;

        if (isWinner) {
            ctx.save();

            ctx.shadowColor =
                `rgba(8,128,0,${0.10 + pulse * 0.30})`;

            ctx.shadowBlur = 7 + pulse * 12;

            roundedRect(
                ctx,
                x,
                y,
                barWidth,
                Math.max(barHeight, 2),
                0
            );

            ctx.fillStyle = "#088000";
            ctx.fill();

            ctx.restore();

            ctx.fillStyle = "#088000";

            ctx.beginPath();

            ctx.arc(
                x + barWidth / 2,
                y - 10,
                3 + pulse,
                0,
                Math.PI * 2
            );

            ctx.fill();

        } else {
            roundedRect(
                ctx,
                x,
                y,
                barWidth,
                Math.max(barHeight, 2),
                0
            );

            ctx.fillStyle = isHovered
                ? "#898888ab"
                : "#898888";

            ctx.fill();
        }

        ctx.textAlign = "center";
        ctx.textBaseline = "top";

        ctx.font = isWinner
            ? "bold 11px sans-serif"
            : "11px sans-serif";

        ctx.fillStyle = isWinner
            ? "#088000"
            : "#858c97";

        ctx.fillText(
            String(item.label || ""),
            slotX + slotWidth / 2,
            top + chartHeight + 14
        );

        state.bars.push({
            x,
            y,
            width: barWidth,
            height: Math.max(barHeight, 2),
            slotX,
            slotWidth,
            amount,
            item,
            isWinner
        });
    });
}

/* =========================================================
   TOOLTIP
========================================================= */

function showTooltip(index, pointerX, pointerY) {
    const bar = state.bars[index];

    if (!bar) {
        tooltip.style.display = "none";
        return;
    }

    analytics$("tooltipLabel").textContent =
        `${bar.item.fullLabel || bar.item.label} · ` +
        `${bar.item.detail || ""}`;

    analytics$("tooltipValue").textContent =
        formatMoney(bar.amount);

    tooltip.style.display = "block";

    const rect = chartContainer.getBoundingClientRect();

    const tooltipWidth = tooltip.offsetWidth;
    const tooltipHeight = tooltip.offsetHeight;

    let x = pointerX + 12;
    let y = pointerY - tooltipHeight - 12;

    if (x + tooltipWidth > rect.width) {
        x = pointerX - tooltipWidth - 12;
    }

    if (y < 0) {
        y = pointerY + 14;
    }

    x = Math.max(
        0,
        Math.min(x, rect.width - tooltipWidth)
    );

    y = Math.max(
        0,
        Math.min(y, rect.height - tooltipHeight)
    );

    tooltip.style.left = x + "px";
    tooltip.style.top = y + "px";
}

function pointerPosition(event) {
    const rect = canvas.getBoundingClientRect();

    return {
        x: event.clientX - rect.left,
        y: event.clientY - rect.top
    };
}

canvas.addEventListener("pointermove", event => {
    const point = pointerPosition(event);

    const index = state.bars.findIndex(bar =>
        point.x >= bar.slotX &&
        point.x <= bar.slotX + bar.slotWidth &&
        point.y >= 0 &&
        point.y <= chartContainer.clientHeight
    );

    state.hoveredIndex = index;

    if (index >= 0) {
        showTooltip(index, point.x, point.y);
    } else {
        tooltip.style.display = "none";
    }

    drawChart();
});

canvas.addEventListener("pointerleave", () => {
    state.hoveredIndex = -1;
    tooltip.style.display = "none";

    drawChart();
});

canvas.addEventListener("pointerdown", event => {
    const point = pointerPosition(event);

    const index = state.bars.findIndex(bar =>
        point.x >= bar.slotX &&
        point.x <= bar.slotX + bar.slotWidth
    );

    if (index >= 0) {
        showTooltip(index, point.x, point.y);
    }
});

/* =========================================================
   DASHBOARD SUMMARY
   Monetary totals and rankings come from the PHP response.
========================================================= */

function updateDashboard() {
    const data = state.data;
    const summary = state.summary;

    const modeNames = {
        day: "Compare daily sales",
        week: "Compare weekly sales",
        month: "Compare monthly sales"
    };

    const descriptions = {
        day: "Take note of the total sales of each day.",
        week: "Take note of the total sales of each week in the selected month.",
        month: "Take note of the total sales of each month in the selected year."
    };

    const periodNames = {
        day: "this week",
        week: "this month",
        month: "this year"
    };

    analytics$("chartTitle").textContent = modeNames[state.mode];

    analytics$("chartSubtitle").textContent =
        descriptions[state.mode];

    analytics$("totalLabel").innerHTML =
    `Total sales ${periodNames[state.mode]} <i class="fa-solid fa-desktop"></i>`;

    if (!summary || !data.length) {
        analytics$("chartSummary").textContent = state.loading
            ? "Loading sales…"
            : "No data available";

        analytics$("totalSales").textContent = formatMoney(0);
        analytics$("bestSales").textContent = formatMoney(0);
        analytics$("averageSales").textContent = formatMoney(0);

        analytics$("bestSalesNote").textContent =
            "No sales recorded";

        analytics$("averageNote").textContent =
            "No comparison data available";

        analytics$("winnerName").textContent = "No sales yet";
        analytics$("winnerAmount").textContent = formatMoney(0);

        analytics$("winnerDescription").textContent =
            "No sales were found for the selected period.";

        analytics$("rankingList").innerHTML = "";

        analytics$("insightBox").textContent =
            "No sales data is available for this selection.";

        drawChart();

        return;
    }

    const best = summary.best;

    analytics$("chartSummary").textContent =
        `${summary.count} ${summary.period_word} compared`;

    analytics$("totalSales").textContent =
        formatMoney(summary.total);

    analytics$("bestSales").textContent =
        formatMoney(best.amount);

    analytics$("averageSales").textContent =
        formatMoney(summary.average);

    analytics$("bestSalesNote").textContent =
        `${best.fullLabel} · ${best.detail}`;

    analytics$("averageNote").textContent =
        `Across ${summary.count} comparison periods`;

    analytics$("winnerName").textContent = best.fullLabel;

    analytics$("winnerAmount").textContent =
        formatMoney(best.amount);

    analytics$("winnerDescription").textContent =
        `${best.detail}. This period has the highest recorded sales ` +
        `among the ${summary.count} periods shown.`;

    const rankingList = analytics$("rankingList");

    rankingList.innerHTML = "";

    (summary.ranking || []).forEach((item, index) => {
        const row = document.createElement("div");

        row.className = "rank-row";

        const number = document.createElement("div");

        number.className = "rank-number";
        number.textContent = String(index + 1);

        const content = document.createElement("div");

        const name = document.createElement("div");

        name.className = "rank-name";

        const nameText = document.createElement("span");

        nameText.textContent = item.label;

        const amount = document.createElement("span");

        amount.className = "rank-amount";
        amount.textContent = shortMoney(item.amount);

        name.append(nameText, amount);

        const track = document.createElement("div");

        track.className = "rank-track";

        const fill = document.createElement("div");

        fill.className = "rank-fill";

        const maximum = Number(best.amount) || 0;

        fill.style.width = maximum > 0
            ? Math.min(
                100,
                (Number(item.amount) / maximum) * 100
            ) + "%"
            : "0%";

        track.appendChild(fill);

        content.append(name, track);

        row.append(number, content);

        rankingList.appendChild(row);
    });

    const share = Number(summary.total) > 0
        ? (Number(best.amount) / Number(summary.total)) * 100
        : 0;

    analytics$("insightBox").textContent =
        `${best.fullLabel} generated ${formatMoney(best.amount)}, ` +
        `the highest total in this comparison 🎉. It represents ` +
        `${share.toFixed(1)}% of the combined sales displayed. ` +
        `Average sales per period are ${formatMoney(summary.average)}.`;

    analytics$("chartFooterText").textContent =
        "The green bar " +
        "identifies the highest-selling period.";

    drawChart();
}

/* =========================================================
   CSV EXPORT — USES THE BACKEND-RETURNED CHART DATA
========================================================= */

function escapeCSV(value) {
    return '"' +
        String(value ?? "").replaceAll('"', '""') +
        '"';
}

analytics$("exportBtn").addEventListener("click", () => {
    if (!state.data.length) {
        return;
    }

    const rows = [
        [
            "Period",
            "Start date",
            "End date",
            "Total sales (KES)"
        ]
    ];

    state.data.forEach(item => {
        rows.push([
            item.fullLabel || item.label,
            item.start,
            item.end,
            item.amount
        ]);
    });

    const csv = rows
        .map(row => row.map(escapeCSV).join(","))
        .join("\r\n");

    const blob = new Blob(["\uFEFF" + csv], {
        type: "text/csv;charset=utf-8;"
    });

    const url = URL.createObjectURL(blob);

    const link = document.createElement("a");

    link.href = url;
    link.download = `sales-${state.mode}-${state.year}.csv`;

    document.body.appendChild(link);

    link.click();
    link.remove();

    URL.revokeObjectURL(url);
});

/* =========================================================
   FILTER EVENTS
========================================================= */

function setMode(mode) {
    state.mode = mode;

    document.querySelectorAll(".period-btn").forEach(button => {
        const active = button.dataset.mode === mode;

        button.classList.toggle("active", active);

        button.setAttribute(
            "aria-pressed",
            String(active)
        );
    });

    initializePeriodSelector();

    loadSalesAnalytics();
}

document.querySelectorAll(".period-btn").forEach(button => {
    button.addEventListener("click", () => {
        setMode(button.dataset.mode);
    });
});

analytics$("periodSelect").addEventListener("change", () => {
    if (state.mode === "day") {
        state.weekStart = parseDate(
            analytics$("periodSelect").value
        );
    }

    if (state.mode === "week") {
        state.month = Number(
            analytics$("periodSelect").value
        );
    }

    loadSalesAnalytics();
});

analytics$("yearSelect").addEventListener("change", () => {
    state.year = Number(analytics$("yearSelect").value);

    initializePeriodSelector();

    loadSalesAnalytics();
});

/* =========================================================
   CONTINUOUS GREEN WINNER GLOW
========================================================= */

function animationLoop() {
    drawChart();

    state.animationFrame =
        requestAnimationFrame(animationLoop);
}

function startAnimation() {
    if (state.animationFrame !== null) {
        cancelAnimationFrame(state.animationFrame);
    }

    state.animationFrame =
        requestAnimationFrame(animationLoop);
}

/* =========================================================
   INITIALIZE
========================================================= */

function initializeDashboard() {
    const now = new Date();

    state.year = now.getFullYear();
    state.month = now.getMonth() + 1;
    state.weekStart = startOfWeek(now);

    initializeYearSelector();
    initializePeriodSelector();

    resizeCanvas();
    loadSalesAnalytics();
    startAnimation();
}

window.addEventListener("resize", resizeCanvas);

initializeDashboard();

</script>

    </main>
    
    
    <main class="buyerMain" id="salesDashMain">
        <div class="tab-top sales">
            <p>Dashboard Area</p>

            <button
                type="button"
                onclick="toggleSalesDash(true)"
            >

                <i
                    class="fa-solid fa-circle-arrow-left"
                    data-tab="products"
                ></i>

                <span>
                    Go&nbsp;Back
                </span>

            </button>

        </div>
        <div class="containerInner">

            <div class="grid">
            <!-- DAILY STATS -->
            <div class="card">

                <i class="fa-solid fa-receipt icon"></i>

                <h3>Daily Sales</h3>

                <!-- Total sales -->
                <div class="stat">
                    KES <?= number_format($dailySales, 2) ?>
                </div>

                <p class="meta">
                    Total daily stats
                </p>

                <div class="progress">
                    <span style="width:<?= min(($dailySales / 20000) * 100, 100) ?>%"></span>
                </div>

                <div class="daily-stats-slider">

                    <p class="small daily-stat-item green">
                        <?= $dailyOrders ?>
                        <?= $dailyOrders == 1 ? 'sale' : 'sales' ?>
                        made today 🎉
                    </p>

                    <p class="small daily-stat-item green">
                        KES <?= number_format($dailyCash, 2) ?>
                        collected by cash today 💸
                    </p>

                    <p class="small daily-stat-item green">
                        KES <?= number_format($dailyBank, 2) ?>
                        collected by bank today 🏦
                    </p>

                    <?php if ($dailyOutOfStock > 0): ?>

                        <p class="small daily-stat-item red">
                            <?= $dailyOutOfStock ?>
                            <?= $dailyOutOfStock == 1 ? 'product is' : 'products are' ?>
                            out of stock ❗
                        </p>

                    <?php endif; ?>

                    <?php if ($dailyLowStock > 0): ?>

                        <p class="small daily-stat-item yellow">
                            <?= $dailyLowStock ?>
                            <?= $dailyLowStock == 1 ? 'product is' : 'products are' ?>
                            running low ⚠️
                        </p>

                    <?php endif; ?>

                </div>

            </div>
            <!-- PROFIT STATS --><!-- 
            <div class="card">

                <i class="fa-solid fa-receipt icon"></i>

                <h3>Net Earnings</h3> -->

                <!-- Total sales --><!-- 
                <div class="stat">
                    KES <?= number_format($dailySales, 2) ?>
                </div>

                <p class="meta">
                    Total daily profits
                </p>

                <div class="progress">
                    <span style="width:<?= min(($dailySales / 20000) * 100, 100) ?>%"></span>
                </div>

                <div class="daily-stats-slider">

                    <p class="small daily-stat-item green">
                        <?= $dailyOrders ?>
                        <?= $dailyOrders == 1 ? 'sale' : 'sales' ?>
                        made today 🎉
                    </p>

                    <p class="small daily-stat-item green">
                        KES <?= number_format($dailyCash, 2) ?>
                        collected by cash today 💸
                    </p>

                    <p class="small daily-stat-item green">
                        KES <?= number_format($dailyBank, 2) ?>
                        collected by bank today 🏦
                    </p>

                    <?php if ($dailyOutOfStock > 0): ?>

                        <p class="small daily-stat-item red">
                            <?= $dailyOutOfStock ?>
                            <?= $dailyOutOfStock == 1 ? 'product is' : 'products are' ?>
                            out of stock ❗
                        </p>

                    <?php endif; ?>

                    <?php if ($dailyLowStock > 0): ?>

                        <p class="small daily-stat-item yellow">
                            <?= $dailyLowStock ?>
                            <?= $dailyLowStock == 1 ? 'product is' : 'products are' ?>
                            running low ⚠️
                        </p>

                    <?php endif; ?>

                </div>

            </div> -->

            <!-- WALLET HEALTH --><!-- 
            <div class="card">
                <i class="fa fa-wallet icon"></i>
                <h3>Wallet Health</h3>

                <div class="stat">KES <?= number_format($walletBalance, 2) ?></div>

                <p class="meta">Available for withdrawal</p>

                <div class="progress">
                <span style="width:<?= min(($walletBalance/20000)*100,100) ?>%"></span>
                </div>

                <p class="small">KES 0 pending clearance</p>
            </div> -->
            <!-- ORDERS SUMMARY --><!-- 
            <div class="card">
                <i class="fa fa-box icon"></i>
                <h3>Products Summary</h3>

                <div class="stat">
                    <?= formatToK($totalOrders) ?> <?= $totalOrders == 1 ? 'Order' : 'Orders' ?>
                </div>

                <p class="meta">
                    <span class="badge yellow"><?= $processingOrders ?> <?= $processingOrders == 1 ? 'Processing' : 'Processing' ?></span>
                    <span class="badge blue"><?= $shippedOrders ?> <?= $shippedOrders == 1 ? 'Shipped' : 'Shipped' ?></span>
                    <span class="badge green"><?= $deliveredOrders ?> <?= $deliveredOrders == 1 ? 'Delivered' : 'Delivered' ?></span>
                </p>
                <p class="small">In the last 28 days</p>
            </div> -->
            <div class="card">
                <i class="fa fa-box icon"></i>
                <h3>Orders Summary</h3>

                <div class="stat">
                    <?= formatToK($totalOrders) ?> <?= $totalOrders == 1 ? 'Order' : 'Orders' ?>
                </div>

                <p class="meta">
                    <span class="badge yellow"><?= $processingOrders ?> <?= $processingOrders == 1 ? 'Processing' : 'Processing' ?></span>
                    <span class="badge blue"><?= $shippedOrders ?> <?= $shippedOrders == 1 ? 'Shipped' : 'Shipped' ?></span>
                    <span class="badge green"><?= $deliveredOrders ?> <?= $deliveredOrders == 1 ? 'Delivered' : 'Delivered' ?></span>
                </p>
                <p class="small">In the last 28 days</p>
            </div>

            <!-- WITHDRAWAL STATUS --><!-- 
            <div class="card">
                <i class="fa fa-money-bill-wave icon"></i>
                <h3>Withdrawal Status</h3>

                <span class="badge <?= $withdrawClass ?>">
                <?= $withdrawStatus ?>
                </span>

                <p class="meta">
                Minimum withdrawal KES 500
                </p>

                <div class="actions">
                <button 
                    onclick="togglePaymentOption()"
                    <?= !$isEligible ? 'disabled' : '' ?>
                >
                    Withdraw
                </button>
                </div>

                <p class="small">
                Available: KES <?= number_format($walletBalance) ?>
                </p>
            </div> -->

            <!-- CUSTOMER TRUST -->
            <div class="card">
                <i class="fa fa-star icon"></i>
                <h3>Customer Trust</h3>
                <div class="stat">4.7 ★</div>
                <p class="meta">Business reviews<!-- From 1 review --></p>
                <span class="badge green">Excellent</span>
            </div>

            <!-- GROWTH INSIGHTS -->
            <div class="card">
                <i class="fa fa-seedling icon"></i>
                <h3>Growth Tips</h3>
                <p class="meta">Improve visibility</p>
                <p class="small">
                ✔ Encourage ratings<br>
                ✔ Enable fast delivery<br>
                ✔ Respond to reviews
                </p>
            </div>

            </div>
        </div>

        <!-- =====================================================
            BACK TO DASHBOARD
        ====================================================== -->

        <p class="toggleOrdersOrMarket">

            Click

            <button
                type="button"
                onclick="toggleSalesDash(true);"
            >
                Go&nbsp;back
            </button>

            to continue to your sales board.

        </p>
    </main>

    <main class="buyerMain" id="chatSection">
      <div class="tab-top">
        <p>Track customer for delivery<br><strong>Get to chat with customer using our in-built chat feature <i class="fa-regular fa-circle-check"></i></strong></p>
        <button onclick="goBack()">
          <i class="fa-solid fa-circle-arrow-left" data-tab="products"></i> <span>Go&nbsp;Back</span>
        </button>
      </div>

      <div class="chat-wrapper">

        <!-- HEADER -->
        <div class="chat-header">
          <h3 id="chatTitle">Order Chat • Seller: Alex</h3>
          <div class="meta" id="chatOrderCode">Order Code: ORD-XXXX</div>
          <div class="status" id="orderStatus">Order in progress...</div>
        </div>

        <!-- CHAT BODY -->
        <div class="chat-body" id="chatBody">

          <!-- Seller Message -->
          <div class="chat-message seller">
            <div class="bubble">
              Hello 👋 I’m ready to deliver your order.
              <span class="time">10:32 AM</span>
            </div>
          </div>

        </div>

        <!-- FOOTER -->
        <div class="chat-footer" id="chatFooter">
          
          <div class="chat-input">
            <textarea id="chatInput" placeholder="Type a message..."></textarea>
            <img src="Images/Send-35.png" alt="Send Icon" width="45" onclick="sendMessage()">
          </div>

          <div class="chat-actions">
            <button class="location-btn" onclick="shareLocation()">📍 Share Location</button>
            <button class="complete-btn" onclick="completeOrder()">✔ I have Received Order</button>
          </div>

        </div>

      </div>
      <div class="locationModal" id="locationModal" style="display:none; position:fixed; bottom:0; background:lightblue; width:100%; padding:15px;">
        <h4>Describe your location</h4>
        <input type="text" id="manualLocation" placeholder="e.g. Blue gate, near church" style="width:100%; padding:10px;">
        <button onclick="confirmLocation()">Confirm Location</button>
      </div>

    </main>

    <main class="buyerMain" id="ordersTrackMain">
      <div class="tab-top">
        <p>Track customer orders<br><strong>Monitor order status easily <i class="fa-regular fa-circle-check"></i></strong></p>
        <button onclick="toggleSellerOrdersTrack()">
          <i class="fa-solid fa-circle-arrow-left" data-tab="products"></i> <span>Go&nbsp;Back</span>
        </button>
      </div>
      <div class="table-wrapper sellerOrdersTrack">
        <table id="sellerTransactions">
          <thead>
            <tr>
              <th>Order</th>
              <th>Product</th>
              <th>Itme&nbsp;Qty</th>
              <th>Total</th>
              <th>Buyer</th>
              <th>Payment</th>
              <th>Status</th>
              <th>Paid&nbsp;by</th>
              <th>Receipt</th>
              <th class="actions">Actions</th>
            </tr>
          </thead>
          <tbody>
          <?php
          if (!empty($sellerOrders)) {
              $count = 1;
              foreach ($sellerOrders as $order) {
                  // -----------------------------------------
                  // PRODUCT IMAGES
                  // -----------------------------------------

                  $productImages = [];

                  if (!empty($order['product_images'])) {

                      $images = explode('|||', $order['product_images']);

                      // Remove empty values
                      $images = array_filter($images);

                      // Maximum of 3 images
                      $productImages = array_slice($images, 0, 3);
                  }

                  // Default image
                  $defaultImage = "Images/Makethub Logo.png";
                  $imageHTML = '
                    <div
                        class="order-product-images order-details-trigger"
                        data-order-id="' . (int)$order['order_id'] . '"
                        role="button"
                        tabindex="0"
                        aria-label="View order details"
                    >';
                  foreach ($productImages as $image) {

                      $image = trim($image);

                      if (
                          empty($image) ||
                          !file_exists($image)
                      ) {
                          $image = $defaultImage;
                      }

                      $image = htmlspecialchars($image, ENT_QUOTES, 'UTF-8');

                      $imageHTML .= "
                          <img
                              src=\"{$image}\"
                              alt=\"Product\"
                              loading=\"lazy\"
                          >
                      ";
                  }

                  $imageHTML .= '</div>';
                  $productCount = (int)$order['product_count'];

                  $total = number_format($order['seller_total'], 2);
                  $date = formatDate($order['created_at']);

                  // Payment badge
                  $paymentStatus = strtolower($order['payment_status'] ?? '');
                  $paymentClass = $paymentStatus === 'paid' ? 'paid' : 'pending';
                  $paymentLabel = ucfirst($paymentStatus ?: 'Pending');

                  // Order status badge
                  $statusClass = strtolower($order['order_status'] ?? '');
                  $statusLabel = ucfirst($order['order_status'] ?? 'Pending');

                  // Optional tooltip for shipped/delivered timestamps
                  $statusTooltip = '';
                  if (!empty($order['shipped_at'])) {
                      $statusTooltip .= "Shipped: " . date("d M Y H:i", strtotime($order['shipped_at']));
                  }
                  if (!empty($order['delivered_at'])) {
                      if ($statusTooltip) $statusTooltip .= "\n";
                      $statusTooltip .= "Delivered: " . date("d M Y H:i", strtotime($order['delivered_at']));
                  }
                  
                  // Product image
                  $productImage = !empty($order['image_path']) && file_exists($order['image_path']) 
                                  ? htmlspecialchars($order['image_path']) 
                                  : "Images/Makethub Logo.png"; // default image

                  echo "<tr data-order-id='" . (int)$order ['order_id'] . "' data-status='" . htmlspecialchars($order['order_status'], ENT_QUOTES, 'UTF-8') . "'>
                          <td>
                            <div class='newStylOrd'>
                              #{$order['order_code']}<p>{$date}</p>
                            </div>
                          </td>
                          <td>{$imageHTML}</td>
                          <td>{$productCount}</td>
                          <td>KES {$total}</td>
                          <td>".htmlspecialchars(ucwords(strtolower($order['buyer_name'])))."</td>
                          <td><span class='badge {$paymentClass}'>{$paymentLabel}</span></td>
                          <td><span class='badge {$statusClass}' title=\"".htmlspecialchars($statusTooltip)."\">{$statusLabel}</span></td>
                          <td>".htmlspecialchars(ucfirst($order['payment_method'] ?? 'Unknown'))."</td>
                          <td>
                            <div
                                class='receiptTd order-details-trigger'
                                data-order-id='{$order['order_id']}'
                                role='button'
                                tabindex='0'
                                aria-label='View order receipt'
                            >
                                <i class='fa-solid fa-receipt'></i>
                            </div>
                          </td>
                          <td class='actions'>
                        <div>";

                  // Action based on status
                  if ($statusClass === 'pending') {
                    echo "
                        <button
                            class='btn-ship'
                            data-id='{$order['order_id']}'
                        >
                            Mark&nbsp;as&nbsp;Shipped
                        </button>

                        <button
                            type='button'
                            class='ordDlte'
                            data-order-id='{$order['order_id']}'
                            aria-label='Delete order'
                            title='Delete order'
                        >
                            <i class='fa-solid fa-trash'></i>
                        </button>
                    ";
                  } else {
                    echo "
                        <button
                            class='btn-view'
                            data-buyer='{$order['buyer_id']}'
                            data-order='{$order['order_code']}'
                            data-buyername='".htmlspecialchars(
                                $order['buyer_name'],
                                ENT_QUOTES
                            )."'
                        >
                            <i class='fa-solid fa-eye'></i>
                        </button>

                        <button
                            type='button'
                            class='ordDlte'
                            data-order-id='{$order['order_id']}'
                            aria-label='Delete order'
                            title='Delete order'
                        >
                            <i class='fa-solid fa-trash'></i>
                        </button>
                    ";
                  }

                  echo "      </div>
                          </td>
                        </tr>";
                  $count++;
              }
          }/*   else {

            echo "<tr>
                    <td colspan='11' style='text-align:center; color:#888;'>No data available in table</td>
                  </tr>";
            } */
          ?>
          </tbody>
        </table>
      </div>

      <p class="toggleOrdersOrMarket">Click <button href="" onclick="toggleSellerOrdersTrack()">Go&nbsp;back</button> to continue delivering.</p>
    </main>
    <footer>
      <p>&copy; 2025/2026, Makethub.shop, All Rights Reserved.</p><br>
      <p>
        <a href="privacy.php">Privacy Policy</a> |
        <a href="terms.php">Terms & Conditions</a> |
        <a href="contact.php">Contact Us</a>
      </p>
    </footer>

  <!-- Notification container -->
  <div id="notification-container"></div>

<script>
/* =========================================================
   SELLER SALES PAGE
   CUSTOM GROUP → SUB GROUP → PRODUCTS

   IMPORTANT:
   This script DOES NOT recreate product cards.

   It filters the existing .cardContainer elements so that
   the existing checkout JavaScript remains compatible.
========================================================= */

/* =========================================================
   PHP DATA
========================================================= */

const salesCustomCategories =
    <?= $categoryJson ?: '[]' ?>;


const salesProducts =
    <?= $productJson ?: '[]' ?>;
const SALES_STORAGE_KEY =
    'sellerSalesNavigationState';


/* =========================================================
   SALES STATE

   Completely isolated from the other product grid.
========================================================= */

const salesNavigationState = {

    selectedCustomGroupId: 'all',

    selectedSubGroupId: 'all',

    currentPage: 1,

    productsPerPage: 14,

    searchQuery: ''

};

function saveSalesNavigationState() {

    localStorage.setItem(
        SALES_STORAGE_KEY,
        JSON.stringify(
            salesNavigationState
        )
    );

}

function loadSalesNavigationState() {

    const saved =
        localStorage.getItem(
            SALES_STORAGE_KEY
        );

    if (!saved) {

        return;

    }

    try {

        const state =
            JSON.parse(saved);

        salesNavigationState.selectedCustomGroupId =
            state.selectedCustomGroupId ?? 'all';

        salesNavigationState.selectedSubGroupId =
            state.selectedSubGroupId ?? 'all';

        salesNavigationState.currentPage =
            state.currentPage ?? 1;
        salesNavigationState.searchQuery = '';

    } catch (error) {

        console.error(
            'Failed loading sales state',
            error
        );

    }

}

/* =========================================================
   DOM READY
========================================================= */

document.addEventListener(
    'DOMContentLoaded',
    function () {

        initializeSellerSalesNavigation();

    }
);


/* =========================================================
   INITIALIZE
========================================================= */

function initializeSellerSalesNavigation() {

    const productCards =
        getSalesProductCards();


    const storePage =
        document.getElementById(
            'salesStorePage'
        );


    const offerContainer =
        document.getElementById(
            'salesOfferContainer'
        );


    const emptyMessage =
        document.getElementById(
            'salesNoProductsMessage'
        );


    /* -----------------------------------------------------
       NO PRODUCTS
    ----------------------------------------------------- */

    if (
        productCards.length === 0 ||
        salesProducts.length === 0
    ) {

        if (storePage) {

            storePage.style.display =
                'none';

        }


        if (offerContainer) {

            offerContainer.style.display =
                'none';

        }


        if (emptyMessage) {

            emptyMessage.style.display =
                'block';

        }


        return;

    }


    /* -----------------------------------------------------
       FIND CUSTOM GROUPS THAT ACTUALLY HAVE PRODUCTS
    ----------------------------------------------------- */

    const availableGroups =
        getSalesAvailableCustomGroups();


    /* -----------------------------------------------------
       NO GROUPS
    ----------------------------------------------------- */

    if (availableGroups.length === 0) {

        if (storePage) {

            storePage.style.display =
                'none';

        }


        if (offerContainer) {

            offerContainer.style.display =
                'none';

        }


        if (emptyMessage) {

            emptyMessage.style.display =
                'block';

        }


        return;

    }


    /* -----------------------------------------------------
       SELECT FIRST AVAILABLE GROUP
    ----------------------------------------------------- */

    loadSalesNavigationState();


    renderSalesCustomGroupPopup();

    renderSalesMiniNavigation();

    renderSalesProducts();

    bindSalesPopup();


    /* -----------------------------------------------------
       IMPORTANT:
       Run after the existing checkout JS has had a chance
       to initialize if needed.
    ----------------------------------------------------- */

    requestAnimationFrame(
        function () {

            updateSalesMiniIndicator();

        }
    );

}


/* =========================================================
   GET EXISTING PRODUCT CARDS

   We DO NOT recreate them.
========================================================= */

function getSalesProductCards() {

    return Array.from(
        document.querySelectorAll(
            '#salesProductsGrid > .cardContainer'
        )
    );

}


/* =========================================================
   GET PRODUCTS THAT ACTUALLY EXIST ON PAGE
========================================================= */

function getSalesAvailableProductIds() {

    return new Set(

        getSalesProductCards()
            .map(function (card) {

                return Number(
                    card.dataset.productId
                );

            })

    );

}


/* =========================================================
   FORMAT CATEGORY NAME

   First letter uppercase.
   Remaining letters lowercase.
========================================================= */

function formatSalesCategoryName(name) {

    if (
        name === null ||
        name === undefined
    ) {

        return '';

    }


    const value =
        String(name)
            .trim()
            .toLowerCase();


    if (!value) {

        return '';

    }


    return (
        value.charAt(0).toUpperCase() +
        value.slice(1)
    );

}


/* =========================================================
   GET PRODUCT DATA FOR A CATEGORY
========================================================= */

function salesProductsBelongingToCategory(
    categoryId
) {

    const id =
        Number(categoryId);


    return salesProducts.filter(
        function (product) {

            return Number(
                product.custom_category_id
            ) === id;

        }
    );

}


/* =========================================================
   GET CUSTOM GROUPS

   Top-level categories:
   parent_id = NULL / empty / 0

   Only groups containing products are returned.
========================================================= */

function getSalesAvailableCustomGroups() {

    const usedGroups =
        new Set(
            salesProducts.map(
                product =>
                    Number(
                        product.custom_category_id
                    )
            )
        );

    return salesCustomCategories.filter(
        function (category) {

            const isTopLevel =
                !category.parent_id ||
                Number(category.parent_id) === 0;

            return (
                isTopLevel &&
                usedGroups.has(
                    Number(
                        category.custom_category_id
                    )
                )
            );

        }
    );

}


/* =========================================================
   GET SELECTED CUSTOM GROUP
========================================================= */

function getSelectedSalesCustomGroup() {

    return salesCustomCategories.find(
        function (category) {

            return Number(
                category.custom_category_id
            ) === Number(
                salesNavigationState.selectedCustomGroupId
            );

        }
    ) || null;

}

function getSalesAvailableSubGroups(
    customGroupId
) {

    const groupId =
        Number(customGroupId);

    const usedSubGroups =
        new Set(
            salesProducts
                .map(product =>
                    Number(
                        product.custom_subcategory_id || 0
                    )
                )
                .filter(id => id > 0)
        );

    return salesCustomCategories.filter(
        function (category) {

            return (
                Number(category.parent_id) === groupId &&
                usedSubGroups.has(
                    Number(
                        category.custom_category_id
                    )
                )
            );

        }
    );

}

/* =========================================================
   RENDER CUSTOM GROUP POPUP
========================================================= */

function renderSalesCustomGroupPopup() {

    const options =
        document.getElementById(
            'salesSellerCategoryOptions'
        );


    const selectedText =
        document.getElementById(
            'salesSellerCategoryText'
        );


    if (!options || !selectedText) {

        return;

    }


    const availableGroups =
        getSalesAvailableCustomGroups();


    const selectedGroup =
        getSelectedSalesCustomGroup();


    /* -----------------------------------------------------
       CURRENT GROUP NAME
    ----------------------------------------------------- */

    if (
        salesNavigationState.selectedCustomGroupId ===
        'all'
    ) {

        selectedText.textContent =
            'Select Group';

    } else {

        selectedText.textContent =
            selectedGroup
                ? formatSalesCategoryName(
                    selectedGroup.name
                )
                : 'Select Group';

    }


    /* -----------------------------------------------------
       CLEAR OLD OPTIONS
    ----------------------------------------------------- */

    options.innerHTML = '';

    /* ==========================================
    ALL PRODUCTS
    ========================================== */

    const allButton =
        document.createElement(
            'button'
        );

    allButton.type =
        'button';

    allButton.className =
        'category-option';

    allButton.dataset.salesGroupId =
        'all';

    allButton.textContent =
        'All';

    if (
        salesNavigationState.selectedCustomGroupId ===
        'all'
    ) {

        allButton.classList.add(
            'active'
        );

    }

    allButton.addEventListener(
        'click',
        function () {
            /*
            * Only close checkout on small screens.
            *
            * Unlike Go Back, we DO NOT return after closing it.
            * The subgroup selection must continue normally.
            */
            if (window.matchMedia("(max-width: 625px)").matches) {
                closeCheckoutIfVisible();
            }

            salesNavigationState.selectedCustomGroupId =
                'all';

            salesNavigationState.selectedSubGroupId =
                'all';

            salesNavigationState.currentPage =
                1;
            saveSalesNavigationState();

            const categorySide =
                document.getElementById(
                    'salesSellerCategorySide'
                );

            if (categorySide) {

                categorySide.classList.remove(
                    'open'
                );

            }
            renderSalesCustomGroupPopup();

            renderSalesMiniNavigation();

            renderSalesProducts();

        }
    );

    options.appendChild(
        allButton
    );


    /* -----------------------------------------------------
       BUILD GROUP OPTIONS
    ----------------------------------------------------- */

    availableGroups.forEach(
        function (group) {

            const button =
                document.createElement(
                    'button'
                );


            button.type =
                'button';


            button.className =
                'category-option';


            button.dataset.salesGroupId =
                group.custom_category_id;


            if (
                Number(
                    group.custom_category_id
                ) === Number(
                    salesNavigationState.selectedCustomGroupId
                )
            ) {

                button.classList.add(
                    'active'
                );

            }


            button.textContent =
                formatSalesCategoryName(
                    group.name
                );


            button.addEventListener(
                'click',
                function () {

                    selectSalesCustomGroup(
                        group.custom_category_id
                    );

                }
            );


            options.appendChild(
                button
            );

        }
    );

}

/* =========================================================
   SELECT CUSTOM GROUP
========================================================= */

function selectSalesCustomGroup(
    groupId
) {
    /*
     * Only close checkout on small screens.
     *
     * Unlike Go Back, we DO NOT return after closing it.
     * The subgroup selection must continue normally.
     */
    if (window.matchMedia("(max-width: 625px)").matches) {
        closeCheckoutIfVisible();
    }


    salesNavigationState.selectedCustomGroupId =
        Number(groupId);


    /*
     * IMPORTANT:
     *
     * Whenever custom group changes,
     * subgroup MUST return to All.
     */

    salesNavigationState.selectedSubGroupId =
        'all';


    salesNavigationState.currentPage =
        1;
    saveSalesNavigationState();


    /* -----------------------------------------------------
       CLOSE POPUP
    ----------------------------------------------------- */

    const categorySide =
        document.getElementById(
            'salesSellerCategorySide'
        );


    if (categorySide) {

        categorySide.classList.remove(
            'open'
        );

    }


    /* -----------------------------------------------------
       REBUILD EVERYTHING
    ----------------------------------------------------- */

    renderSalesCustomGroupPopup();

    renderSalesMiniNavigation();

    renderSalesProducts();


    requestAnimationFrame(
        function () {

            updateSalesMiniIndicator();

        }
    );

}

/* =========================================================
   RENDER MINI NAVIGATION
========================================================= */

function renderSalesMiniNavigation() {

    const navigation =
        document.getElementById(
            'salesMiniNavigation'
        );


    if (!navigation) {

        return;

    }


    navigation.innerHTML = '';
    if (
        salesNavigationState.selectedCustomGroupId ===
        null
    ) {

        navigation.style.display =
            'none';

        return;

    }

    navigation.style.display =
        '';


    /* =====================================================
       ALL BUTTON
    ====================================================== */
    
    const allButton =
        document.createElement('button');

    allButton.type = 'button';

    allButton.className =
        'mini-nav-item';

    allButton.dataset.salesMini =
        'all';

    allButton.textContent =
        'All';

    /* ACTIVE */
    if (
        String(
            salesNavigationState.selectedSubGroupId
        ) === 'all'
    ) {

        allButton.classList.add(
            'active'
        );

    }

    allButton.addEventListener(
        'click',
        function () {
            /*
            * Only close checkout on small screens.
            *
            * Unlike Go Back, we DO NOT return after closing it.
            * The subgroup selection must continue normally.
            */
            if (window.matchMedia("(max-width: 625px)").matches) {
                closeCheckoutIfVisible();
            }

            salesNavigationState.selectedSubGroupId =
                'all';

            salesNavigationState.currentPage =
                1;
            saveSalesNavigationState();

            renderSalesMiniNavigation();

            renderSalesProducts();

            requestAnimationFrame(
                updateSalesMiniIndicator
            );

        }
    );

    navigation.appendChild(
        allButton
    );


    /* =====================================================
       SUBGROUPS
    ====================================================== */

    const subGroups =
        getSalesAvailableSubGroups(
            salesNavigationState.selectedCustomGroupId
        );


    subGroups.forEach(
        function (subGroup) {

            const button =
                document.createElement(
                    'button'
                );


            button.type =
                'button';


            button.className =
                'mini-nav-item';


            button.dataset.salesMini =
                subGroup.custom_category_id;


            button.textContent =
                formatSalesCategoryName(
                    subGroup.name
                );


            if (
                Number(
                    salesNavigationState.selectedSubGroupId
                ) === Number(
                    subGroup.custom_category_id
                )
            ) {

                button.classList.add(
                    'active'
                );

            }


            button.addEventListener(
                'click',
                function () {

                    selectSalesSubGroup(
                        subGroup.custom_category_id
                    );

                }
            );


            navigation.appendChild(
                button
            );

        }
    );


    /* =====================================================
       SLIDING INDICATOR
    ====================================================== */

    const indicator =
        document.createElement(
            'span'
        );


    indicator.className =
        'mini-nav-indicator';


    indicator.id =
        'salesMiniNavIndicator';


    navigation.appendChild(
        indicator
    );


    requestAnimationFrame(
        function () {

            updateSalesMiniIndicator();

        }
    );

}

/* =========================================================
   SELECT SUBGROUP
========================================================= */

function selectSalesSubGroup(
    subGroupId
) {
    /*
     * Only close checkout on small screens.
     *
     * Unlike Go Back, we DO NOT return after closing it.
     * The subgroup selection must continue normally.
     */
    if (window.matchMedia("(max-width: 625px)").matches) {
        closeCheckoutIfVisible();
    }

    
    salesNavigationState.selectedSubGroupId =
        subGroupId === 'all'
            ? 'all'
            : Number(subGroupId);


    salesNavigationState.currentPage =
        1;
    saveSalesNavigationState();

    renderSalesMiniNavigation();

    renderSalesProducts();


    requestAnimationFrame(
        function () {

            updateSalesMiniIndicator();

        }
    );

}


/* =========================================================
   SLIDING INDICATOR

   Same effect as your existing navigation but isolated
   under salesMiniNavIndicator.
========================================================= */

function updateSalesMiniIndicator() {

    const navigation =
        document.getElementById(
            'salesMiniNavigation'
        );


    const indicator =
        document.getElementById(
            'salesMiniNavIndicator'
        );


    if (
        !navigation ||
        !indicator
    ) {

        return;

    }


    const activeButton =
        navigation.querySelector(
            '.mini-nav-item.active'
        );


    if (!activeButton) {

        indicator.style.width =
            '0px';

        return;

    }


    indicator.style.width =
        activeButton.offsetWidth +
        'px';


    indicator.style.left =
        activeButton.offsetLeft +
        'px';

}


/* =========================================================
   GET FILTERED SALES CARDS
========================================================= */

function getFilteredSalesCards() {

    const selectedGroupId =
        Number(
            salesNavigationState.selectedCustomGroupId
        );


    const selectedSubGroup =
        salesNavigationState.selectedSubGroupId;


    const cards =
        getSalesProductCards();


    /* =====================================================
       SUBGROUP SELECTED
    ====================================================== */

    if (
        selectedSubGroup !== 'all'
    ) {

        return cards.filter(
            function (card) {

                return Number(
                    card.dataset.customSubcategoryId || 0
                ) === Number(
                    selectedSubGroup
                );

            }
        );

    }

    /* ==========================================
    COMPANY/CUSTOM GROUP ALL
    ========================================== */

    if (
        salesNavigationState.selectedCustomGroupId ===
        'all'
    ) {

        return cards;
    }

    /* ==========================================
    ALL UNDER CURRENT CUSTOM GROUP
    ========================================== */

    return cards.filter(
        function (card) {

            return (
                Number(
                    card.dataset.customCategoryId
                ) ===
                Number(
                    selectedGroupId
                )
            );

        }
    );

}
/* =========================================================
   SEARCH FILTER FOR SALES PRODUCTS

   Searches within the products already selected by
   the custom group/subgroup navigation.

   The search JS can also request all products by
   setting salesNavigationState.searchQuery.
========================================================= */

function getSalesSearchFilteredCards(cards) {

    const query = String(
        salesNavigationState.searchQuery || ''
    )
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();

    if (!query) {
        return cards;
    }

    const keywords = query.split(/\s+/).filter(Boolean);

    return cards.filter(function(card) {

        const searchableText = [

            card.dataset.productName,

            card.dataset.productId,

            card.dataset.searchName,

            card.dataset.searchCategory,

            card.dataset.searchBrand,

            card.dataset.searchSku,

            card.dataset.searchBarcode,

            card.dataset.unit,

            card.textContent

        ].join(' ')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase();

        return keywords.every(function(keyword) {

            return searchableText.includes(keyword);

        });

    });

}

/* =========================================================
   RENDER / FILTER PRODUCTS

   IMPORTANT:
   Existing DOM cards are NEVER destroyed.

   We simply toggle display.

   This protects your checkout JS.
========================================================= */

function renderSalesProducts() {

    const allCards =
        getSalesProductCards();


    /* =====================================================
    APPLY GROUP/SUBGROUP FILTER
    ===================================================== */

    const navigationFilteredCards =
        getFilteredSalesCards();


    /* =====================================================
    APPLY SEARCH FILTER
    ===================================================== */

    const filteredCards =
        getSalesSearchFilteredCards(
            navigationFilteredCards
        );


    const navigationCard =
        document.getElementById(
            'salesProductsNavigationCard'
        );


    const productsPerPage =
        salesNavigationState.productsPerPage;


    const totalProducts =
        filteredCards.length;


    /* =====================================================
       TOTAL PAGES
    ====================================================== */

    const totalPages =
        Math.max(
            1,
            Math.ceil(
                totalProducts /
                productsPerPage
            )
        );


    /* =====================================================
       CORRECT INVALID PAGE
    ====================================================== */

    if (
        salesNavigationState.currentPage >
        totalPages
    ) {

        salesNavigationState.currentPage =
            totalPages;

    }


    if (
        salesNavigationState.currentPage <
        1
    ) {

        salesNavigationState.currentPage =
            1;

    }


    /* =====================================================
       HIDE ALL PRODUCT CARDS FIRST
    ====================================================== */

    allCards.forEach(
        function (card) {

            card.style.display =
                'none';

        }
    );


    /* =====================================================
       DETERMINE CURRENT PAGE
    ====================================================== */

    const start =
        (
            salesNavigationState.currentPage -
            1
        ) *
        productsPerPage;


    const end =
        start +
        productsPerPage;


    const pageCards =
        filteredCards.slice(
            start,
            end
        );


    /* =====================================================
       SHOW CURRENT PAGE
    ====================================================== */

    pageCards.forEach(
        function (card) {

            card.style.display =
                '';

        }
    );


    /* =====================================================
       NAVIGATION CARD

       Only exists visually when:
       total products > 11
    ====================================================== */

    if (
        totalProducts >
        productsPerPage
    ) {

        if (navigationCard) {

            navigationCard.style.display =
                '';

        }


        updateSalesPagination(
            totalProducts,
            totalPages
        );

    } else {

        if (navigationCard) {

            navigationCard.style.display =
                'none';

        }

    }


    /* =====================================================
       NO FILTERED PRODUCTS
    ====================================================== */

    if (
        totalProducts === 0
    ) {

        if (navigationCard) {

            navigationCard.style.display =
                'none';

        }

    }

}


/* =========================================================
   UPDATE PAGINATION CARD
========================================================= */

function updateSalesPagination(
    totalProducts,
    totalPages
) {

    const previous =
        document.getElementById(
            'salesPreviousProducts'
        );


    const next =
        document.getElementById(
            'salesNextProducts'
        );


    const page =
        document.getElementById(
            'salesNavigationPage'
        );


    const count =
        document.getElementById(
            'salesNavigationCount'
        );


    if (previous) {

        previous.disabled =
            salesNavigationState.currentPage <= 1;

    }


    if (next) {

        next.disabled =
            salesNavigationState.currentPage >=
            totalPages;

    }


    if (page) {

        page.textContent =
            `Page ${
                salesNavigationState.currentPage
            } of ${
                totalPages
            }`;

    }


    if (count) {

        count.textContent =
            `${totalProducts} ${
                totalProducts === 1
                    ? 'product'
                    : 'products'
            }`;

    }

}


/* =========================================================
   PREVIOUS
========================================================= */

document.addEventListener(
    'click',
    function (event) {

        if (
            event.target.closest(
                '#salesPreviousProducts'
            )
        ) {

            if (
                salesNavigationState.currentPage >
                1
            ) {

                salesNavigationState.currentPage--;
                saveSalesNavigationState();

                renderSalesProducts();

            }

        }

    }
);


/* =========================================================
   NEXT
========================================================= */

document.addEventListener(
    'click',
    function (event) {

        if (
            event.target.closest(
                '#salesNextProducts'
            )
        ) {

            const filteredCards =
                getFilteredSalesCards();


            const totalPages =
                Math.max(
                    1,
                    Math.ceil(
                        filteredCards.length /
                        salesNavigationState.productsPerPage
                    )
                );


            if (
                salesNavigationState.currentPage <
                totalPages
            ) {

                salesNavigationState.currentPage++;
                saveSalesNavigationState();

                renderSalesProducts();

            }

        }

    }
);


/* =========================================================
   POPUP BEHAVIOR
========================================================= */

function bindSalesPopup() {

    const categorySide =
        document.getElementById(
            'salesSellerCategorySide'
        );


    const categoryButton =
        document.getElementById(
            'salesSellerCategoryButton'
        );


    const popup =
        document.getElementById(
            'salesSellerCategoryPopup'
        );


    if (
        !categorySide ||
        !categoryButton ||
        !popup
    ) {

        return;

    }


    /* =====================================================
       OPEN / CLOSE
    ====================================================== */

    categoryButton.addEventListener(
        'click',
        function (event) {

            event.stopPropagation();

            categorySide.classList.toggle(
                'open'
            );

        }
    );


    /* =====================================================
       DON'T CLOSE WHEN CLICKING INSIDE POPUP
    ====================================================== */

    popup.addEventListener(
        'click',
        function (event) {

            event.stopPropagation();

        }
    );


    /* =====================================================
       CLOSE WHEN CLICKING OUTSIDE
    ====================================================== */

    document.addEventListener(
        'click',
        function (event) {

            if (
                !categorySide.contains(
                    event.target
                )
            ) {

                categorySide.classList.remove(
                    'open'
                );

            }

        }
    );

}


/* =========================================================
   RESIZE

   Recalculate indicator because button widths can change.
========================================================= */

window.addEventListener(
    'resize',
    function () {

        updateSalesMiniIndicator();

    }
);


/* =========================================================
   OPTIONAL PUBLIC REFRESH FUNCTION

   Call this after adding/deleting a custom group or
   subgroup if your existing code changes the categories
   without reloading the page.
========================================================= */

function refreshSellerSalesNavigation() {

    renderSalesCustomGroupPopup();

    renderSalesMiniNavigation();

    renderSalesProducts();

    requestAnimationFrame(
        function () {

            updateSalesMiniIndicator();

        }
    );

}
</script>
<script>
/* =========================================================
   MARKET HUB
   DYNAMIC PRODUCT / CATEGORY NAVIGATION
   ========================================================= */

document.addEventListener("DOMContentLoaded", function () {

    /* =====================================================
       PHP DATABASE DATA
       ===================================================== */

    const products = <?= $productJson ?: '[]' ?>;
    const customCategories = <?= $categoryJson ?: '[]' ?>;


    /* =====================================================
       CONFIGURATION
    ===================================================== */

    const PRODUCTS_PER_PAGE = 11;


    /* =====================================================
       ELEMENTS
    ===================================================== */

    const productGrid =
        document.getElementById("productsGrid");/* 

    const storePage =
        productGrid
            ? productGrid.closest(".store-page")
            : null; */
    const storePage =
        document.getElementById("myStorePage");

    const companySide =
        document.getElementById("companyCategorySide");

    const sellerSide =
        document.getElementById("sellerCategorySide");

    const companyButton =
        document.getElementById("companyCategoryButton");

    const sellerButton =
        document.getElementById("sellerCategoryButton");

    const companyText =
        document.getElementById("companyCategoryText");

    const sellerText =
        document.getElementById("sellerCategoryText");

    const companyPopup =
        document.querySelector(".company-popup");

    const sellerPopup =
        document.querySelector(".seller-popup");

    const miniNavigation =
        document.getElementById("miniNavigation");

    const productsTitle =
        document.getElementById("productsTitle");

    const productsCount =
        document.getElementById("productsCount");

    const previousProducts =
        document.getElementById("previousProducts");

    const nextProducts =
        document.getElementById("nextProducts");

    const navigationPage =
        document.getElementById("navigationPage");

    const navigationCount =
        document.getElementById("navigationCount");

    /* =========================================================
      ADD SUB GROUP FORM SUBMISSION
    ========================================================= */

    const subGroupForm =
      document.getElementById("subGroupForm");


    const subGroupMessage =
      document.getElementById("subGroupMessage");


    const subGroupSuccessMessage =
      document.getElementById("subGroupSuccessMessage");


    const subgroupInput =
      document.getElementById("subgroup");


    const subGroupCompanyCategory =
      document.getElementById(
          "subGroupCompanyCategory"
      );


    const subGroupParentId =
      document.getElementById(
          "subGroupParentId"
      );


    if (subGroupForm) {

      subGroupForm.addEventListener(
          "submit",
          async function (event) {

              /*
                * STOP NORMAL FORM SUBMISSION.
                *
                * This prevents seller.php from
                * reloading when there is an error.
                */

              event.preventDefault();


              /* =================================================
                  GET CURRENT CATEGORY/GROUP
              ================================================= */

              const companyCategory =
                  selectedCompanyCategory || "";

              const parentId =
                  selectedCustomCategory || "";


              /*
                * Put the current state into the
                * hidden inputs.
                */

              subGroupCompanyCategory.value =
                  companyCategory;

              subGroupParentId.value =
                  parentId;


              /* =================================================
                CLEAR PREVIOUS MESSAGES
              ================================================= */

              if (subGroupMessage) {

                subGroupMessage.innerHTML = "";

                subGroupMessage.style.display =
                    "none";

              }


              if (subGroupSuccessMessage) {

                subGroupSuccessMessage.innerHTML = "";

                subGroupSuccessMessage.style.display =
                    "none";

              }


              /* =================================================
                  VALIDATE BEFORE SENDING
              ================================================= */

              if (!companyCategory) {

                  showSubGroupError(
                      "Please select a company category first."
                  );

                  return;
              }


              if (!parentId) {

                  showSubGroupError(
                      "Please select a custom group first."
                  );

                  return;
              }


              if (
                  !subgroupInput ||
                  !subgroupInput.value.trim()
              ) {

                  showSubGroupError(
                      "Please enter a sub group name."
                  );

                  return;
              }


              /* =================================================
                  FORM DATA
              ================================================= */

              const formData =
                  new FormData(subGroupForm);


              /*
                * Make absolutely sure these values
                * are included.
                */

              formData.set(
                  "company_category",
                  companyCategory
              );

              formData.set(
                  "parent_id",
                  parentId
              );

              formData.set(
                  "add_sub_group",
                  "1"
              );


              /* =================================================
                  DISABLE BUTTON WHILE SAVING
              ================================================= */

              const submitButton =
                  subGroupForm.querySelector(
                      'button[type="submit"]'
                  );


              if (submitButton) {

                  submitButton.disabled =
                      true;

                  submitButton.textContent =
                      "Adding...";

              }


              try {

                  /* =============================================
                      SEND TO PHP
                  ============================================= */

                  const response =
                      await fetch(
                          window.location.href,
                          {
                              method: "POST",
                              body: formData,
                              headers: {
                                  "X-Requested-With":
                                      "XMLHttpRequest"
                              }
                          }
                      );


                  /* =============================================
                      READ JSON
                  ============================================= */

                  const data =
                      await response.json();


                  /* =============================================
                      ERROR
                  ============================================= */

                  if (!data.success) {

                      showSubGroupError(
                          data.message ||
                          "Failed to add sub group."
                      );


                      /*
                        * KEEP POPUP OPEN.
                        */

                      if (subGroupForm) {

                          subGroupForm.style.display =
                              "flex";

                      }

                      if (subGOverlay) {

                          subGOverlay.style.display =
                              "block";

                      }


                      return;
                  }


                  /* =============================================
                      SUCCESS
                  ============================================= */

                  /*
                    * Only reload AFTER successful
                    * database insertion.
                    */

                showSubGroupSuccess(
                    data.message || "Sub group added successfully!"
                );

              }


              catch (error) {

                  console.error(
                      "Sub group error:",
                      error
                  );


                  showSubGroupError(
                      "Unable to add sub group. Please try again."
                  );


                  /*
                    * Keep popup open.
                    */

                  if (subGroupForm) {

                      subGroupForm.style.display =
                          "flex";

                  }

                  if (subGOverlay) {

                      subGOverlay.style.display =
                          "block";

                  }

              }


              finally {

                  /*
                    * Re-enable button.
                    *
                    * If successful, page will reload anyway.
                    */

                  if (submitButton) {

                      submitButton.disabled =
                          false;

                      submitButton.textContent =
                          "Add";

                  }

              }

          }
      );

    }
    /* =========================================================
      SHOW SUB GROUP ERROR
    ========================================================= */

    function showSubGroupError(message) {

      if (!subGroupMessage) {
          return;
      }

      subGroupMessage.innerHTML =
          '<i class="fa-solid fa-circle-exclamation"></i> ' +
          message;

      subGroupMessage.style.display = "block";


      /* Keep popup visible */

      if (subGroupForm) {
          subGroupForm.style.display = "flex";
      }

      if (subGOverlay) {
          subGOverlay.style.display = "block";
      }

    }

    /* =========================================================
    SHOW SUB GROUP SUCCESS
    ========================================================= */

    function showSubGroupSuccess(message) {

    if (!subGroupSuccessMessage) {
        return;
    }

    /*
        * Display the success message.
        */
    subGroupSuccessMessage.innerHTML =
        '<i class="fa-solid fa-circle-check"></i> ' +
        message +
        ' <span class="redirect-msg"></span>';

    subGroupSuccessMessage.style.display = "block";


    /*
        * Start the SAME redirect animation
        * used by the global success system.
        */
    const redirectSpan =
        subGroupSuccessMessage.querySelector(".redirect-msg");

    if (!redirectSpan) {
        return;
    }


    const redirectUrl =
        subGroupSuccessMessage.dataset.redirect ||
        "/sellerPage";

    const baseText = "Redirecting";

    let dotCount = 0;
    let i = 0;


    /*
        * Type "Redirecting"
        */
    const typing = setInterval(() => {

        if (i < baseText.length) {

            redirectSpan.textContent +=
                baseText.charAt(i);

            i++;

        } else {

            clearInterval(typing);


            /*
                * Animate dots.
                */
            const dots = setInterval(() => {

                dotCount =
                    (dotCount + 1) % 4;

                redirectSpan.textContent =
                    baseText +
                    ".".repeat(dotCount);

            }, 500);


            /*
                * Redirect after the same
                * 3.5 seconds.
                */
            setTimeout(() => {

                clearInterval(dots);

                window.location.href =
                    redirectUrl;

            }, 3500);

        }

    }, 100);

    }
    /* =========================================================
      CLOSE / RESET SUB GROUP POPUP
    ========================================================= */

    function closeSubGroupPopup() {

      /* =============================================
          HIDE POPUP AND OVERLAY
      ============================================= */

      if (subGroupForm) {
          subGroupForm.style.display = "none";
      }

      if (subGOverlay) {
          subGOverlay.style.display = "none";
      }


      /* =============================================
          RESET FORM
      ============================================= */

      if (subGroupForm) {
          subGroupForm.reset();
      }


      /* =============================================
          CLEAR ERROR MESSAGE
      ============================================= */

      if (subGroupMessage) {

          subGroupMessage.textContent = "";

          subGroupMessage.style.display = "none";

      }


      /* =============================================
          CLEAR HIDDEN VALUES
      ============================================= */

      if (subGroupCompanyCategory) {
          subGroupCompanyCategory.value = "";
      }

      if (subGroupParentId) {
          subGroupParentId.value = "";
      }


      /* =============================================
          CLEAR SUB GROUP INPUT
      ============================================= */

      if (subgroupInput) {
          subgroupInput.value = "";
      }

    }
    /* =========================================================
      CLOSE SUB GROUP POPUP
    ========================================================= */

    /* XMARK */

    const closeSubGroupPopupButton =
      document.getElementById("closeSubGroupPopup");

    if (closeSubGroupPopupButton) {

      closeSubGroupPopupButton.addEventListener(
          "click",
          closeSubGroupPopup
      );

    }


    /* =========================================================
      CLOSE WHEN CLICKING OVERLAY
    ========================================================= */

    if (subGOverlay) {

      subGOverlay.addEventListener(
          "click",
          closeSubGroupPopup
      );

    }
    /* =====================================================
       SAFETY CHECK
    ===================================================== */

    if (!storePage || !productGrid) {
        return;
    }


    /* =====================================================
       STORE EMPTY CHECK
       
       If seller has NO products at all:
       hide the complete store page.
    ===================================================== */

    if (!Array.isArray(products) || products.length === 0) {

        storePage.style.display = "none";

        return;
    }


    /* =====================================================
       STATE
    ===================================================== */

    let selectedCompanyCategory = null;

    let selectedCustomCategory = null;

    let selectedSubCategory = null;

    let currentProducts = [];

    let currentPage = 1;

    let isRestoringState = false;

    /* =========================================================
    MAKETHUB STORE-WIDE SEARCH
    ========================================================= */

    let storeSearchQuery = "";

    /* Desktop and mobile search inputs */
    const storeSearchInputs = document.querySelectorAll(
        "[data-store-search]"
    );

    /* Desktop and mobile clear buttons */
    const storeSearchClearButtons = document.querySelectorAll(
        "[data-clear-store-search]"
    );

    /* Search results information */
    const storeSearchResults = document.createElement("div");

    storeSearchResults.className = "store-search-results";
    storeSearchResults.style.display = "none";

    productGrid.parentNode.insertBefore(
        storeSearchResults,
        productGrid
    );


    /* =========================================================
    NORMALIZE SEARCH TEXT
    ========================================================= */

    function normalizeSearchText(value) {

        return String(value ?? "")
            .normalize("NFD")
            .replace(/[\u0300-\u036f]/g, "")
            .toLowerCase()
            .trim();

    }


    /* =========================================================
    CHECK PRODUCT SEARCH MATCH
    ========================================================= */

    function productMatchesStoreSearch(product, query) {

        const rootGroup = customCategories.find(category =>
            Number(category.custom_category_id) ===
            Number(product.custom_category_id || 0)
        );

        const subGroup = customCategories.find(category =>
            Number(category.custom_category_id) ===
            Number(product.custom_subcategory_id || 0)
        );

        const searchableText = normalizeSearchText([

            product.product_name,
            product.product_id,
            product.category,
            product.unit,
            product.buying_price,
            product.selling_price,
            product.stock_quantity,
            product.brand,
            product.sku,
            product.barcode,
            rootGroup?.name,
            subGroup?.name

        ].join(" "));

        const searchWords = normalizeSearchText(query)
            .split(/\s+/)
            .filter(Boolean);

        return searchWords.every(word =>
            searchableText.includes(word)
        );

    }


    /* =========================================================
    SYNCHRONIZE SEARCH INPUTS
    ========================================================= */

    function syncStoreSearchInputs(sourceInput = null) {

        storeSearchInputs.forEach(input => {

            if (input !== sourceInput) {
                input.value = storeSearchQuery;
            }

        });

        storeSearchClearButtons.forEach(button => {

            button.classList.toggle(
                "show",
                storeSearchQuery.length > 0
            );

        });

    }


    /* =========================================================
    UPDATE SEARCH RESULTS
    ========================================================= */

    function updateStoreSearch(event) {

        /*
        * Read directly from the input being edited.
        * Do not read the other search input.
        */

        storeSearchQuery = event.target.value;

        /*
        * Synchronize the other search input.
        */

        syncStoreSearchInputs(event.target);

        /*
        * Reset pagination.
        */

        currentPage = 1;

        /*
        * Render matching products.
        */

        renderProducts();

    }


    /* =========================================================
    SEARCH INPUT EVENTS
    ========================================================= */

    storeSearchInputs.forEach(input => {

        input.addEventListener(
            "input",
            updateStoreSearch
        );

        input.addEventListener(
            "keydown",
            function(event) {

                if (event.key === "Escape") {
                    clearStoreSearch();
                }

            }
        );

    });


    /* =========================================================
    CLEAR SEARCH
    ========================================================= */

    function clearStoreSearch() {

        storeSearchQuery = "";

        /*
        * Empty all search inputs.
        */

        storeSearchInputs.forEach(input => {
            input.value = "";
        });

        /*
        * Hide all clear buttons.
        */

        storeSearchClearButtons.forEach(button => {
            button.classList.remove("show");
        });

        /*
        * Reset pagination.
        */

        currentPage = 1;

        /*
        * Restore normal category products.
        */

        renderProducts();

    }


    /* =========================================================
    CLEAR BUTTON EVENTS
    ========================================================= */

    storeSearchClearButtons.forEach(button => {

        button.addEventListener(
            "click",
            function(event) {

                event.preventDefault();
                event.stopPropagation();

                clearStoreSearch();

            }
        );

    });

    /* =====================================================
    LOCAL STORAGE STATE
    ===================================================== */

    function saveStoreState() {

        if (isRestoringState) {
            return;
        }

        localStorage.setItem(
            "storeState",
            JSON.stringify({
                company: selectedCompanyCategory,
                custom: selectedCustomCategory,
                sub: selectedSubCategory,
                page: currentPage
            })
        );

    }


    function loadStoreState() {

        try {

            return JSON.parse(
                localStorage.getItem(
                    "storeState"
                )
            ) || null;

        } catch {

            return null;

        }

    }


    /* =====================================================
       HELPERS
    ===================================================== */

    function normalize(value) {

        return String(value ?? "")
            .trim()
            .toLowerCase();

    }


    /* =====================================================
       DISPLAY NAME
       
       Company categories:
       ALL UPPERCASE
       
       Custom groups / subgroups:
       First letter uppercase,
       remaining letters lowercase.
    ===================================================== */

    function formatCompanyName(name) {

        return String(name ?? "")
            .trim()
            .toUpperCase();

    }


    function formatNormalName(name) {

        const value =
            String(name ?? "")
                .trim()
                .toLowerCase();

        if (!value) {
            return "";
        }

        return value.charAt(0).toUpperCase() +
               value.slice(1);

    }

    /* =====================================================
       GET ROOT CUSTOM GROUPS
       
       parent_id = NULL / 0
       
       These belong directly to a company category.
    ===================================================== */

    function getRootCustomGroups(companyCategory) {

        const company =
            normalize(companyCategory);

        return customCategories.filter(category => {

            const sameCompany =
                normalize(category.company_category) === company;

            const parent =
                category.parent_id;

            const isRoot =
                parent === null ||
                parent === undefined ||
                parent === "" ||
                Number(parent) === 0;

            return sameCompany && isRoot;

        });

    }


    /* =====================================================
       GET SUBGROUPS
    ===================================================== */

    function getSubGroups(parentId, companyCategory) {

        const company =
            normalize(companyCategory);

        return customCategories.filter(category => {

            return (
                normalize(category.company_category) === company &&
                Number(category.parent_id) === Number(parentId)
            );

        });

    }
    
    /* =====================================================
    FIND ROOT CUSTOM GROUP
    ===================================================== */

    function findRootCustomCategory(categoryId) {

        let currentCategory =
            customCategories.find(function (category) {

                return (
                    Number(category.custom_category_id) ===
                    Number(categoryId)
                );

            });


        /*
        * Keep moving upward through parent_id
        * until we reach the root custom group.
        */

        while (
            currentCategory &&
            currentCategory.parent_id !== null &&
            currentCategory.parent_id !== undefined &&
            currentCategory.parent_id !== "" &&
            Number(currentCategory.parent_id) !== 0
        ) {

            currentCategory =
                customCategories.find(function (category) {

                    return (
                        Number(category.custom_category_id) ===
                        Number(currentCategory.parent_id)
                    );

                });

        }


        return currentCategory
            ? Number(currentCategory.custom_category_id)
            : 0;

    }

    /* =====================================================
    MOVE PRODUCT TO SUB GROUP
    ===================================================== */

    async function moveProductToSubGroup(
        productId,
        targetCategoryId,
        productFolder
    ) {

        if (
            !productId ||
            !targetCategoryId
        ) {
            return;
        }


        /* =================================================
        FIND PRODUCT
        ================================================= */

        const product =
            products.find(item =>
                Number(item.product_id) ===
                Number(productId)
            );

        if (!product) {
            return;
        }


        /* =================================================
        FIND TARGET SUBGROUP
        ================================================= */

        const targetSubGroup =
            customCategories.find(category => {

                return (
                    Number(category.custom_category_id) ===
                    Number(targetCategoryId)
                );

            });

        if (!targetSubGroup) {

            alert(
                "The selected sub group could not be found."
            );

            return;
        }


        /* =================================================
        ALREADY IN THIS SUBGROUP?
        ================================================= */

        if (
            Number(
                product.custom_subcategory_id || 0
            ) ===
            Number(targetCategoryId)
        ) {

            productFolder.classList.remove(
                "active"
            );

            return;
        }


        /* =================================================
        PRODUCT CARD
        ================================================= */

        const productCard =
            productFolder.querySelector(
                ".card"
            );


        /* =================================================
        AJAX DATA
        ================================================= */

        const formData =
            new FormData();

        formData.append(
            "move_product",
            "1"
        );

        formData.append(
            "product_id",
            productId
        );

        formData.append(
            "target_category_id",
            targetCategoryId
        );


        try {

            /* =============================================
            SEND REQUEST
            ============================================= */

            const response =
                await fetch(
                    window.location.href,
                    {
                        method: "POST",
                        body: formData,
                        headers: {
                            "X-Requested-With":
                                "XMLHttpRequest"
                        }
                    }
                );


            const data =
                await response.json();


            /* =============================================
            SUCCESS?
            ============================================= */

            if (!data.success) {

                alert(
                    data.message ||
                    "Failed to move product."
                );

                return;
            }


            /* =============================================
            UPDATE PRODUCT LOCALLY

            ROOT GROUP REMAINS SAME
            ONLY SUBGROUP CHANGES
            ============================================= */

            product.custom_subcategory_id =
                Number(targetCategoryId);


            /* =============================================
            FIND ROOT GROUP
            ============================================= */

            const rootCategoryId =
                findRootCustomCategory(
                    targetCategoryId
                );

            if (!rootCategoryId) {

                console.error(
                    "Root custom group not found."
                );

                return;
            }


            /* =============================================
            KEEP ROOT GROUP SELECTED
            ============================================= */

            selectedCustomCategory =
                rootCategoryId;


            /* =============================================
            SELECT TARGET SUBGROUP
            ============================================= */

            selectedSubCategory =
                Number(targetCategoryId);

            currentPage = 1;
            

            /* =============================================
            REBUILD MINI NAVIGATION
            ============================================= */

            buildMiniNavigation(
                rootCategoryId
            );


            /* =============================================
            FIND TARGET BUTTON
            ============================================= */

            const targetButton =
                miniNavigation.querySelector(
                    `.mini-nav-item[data-category-id="${targetCategoryId}"]`
                );


            /* =============================================
            FLY ANIMATION
            ============================================= */

            if (
                productCard &&
                targetButton
            ) {

                flyProductToSubGroup(
                    productFolder,
                    targetCategoryId
                );

            }


            /* =============================================
            CLOSE POPUP
            ============================================= */

            productFolder.classList.remove(
                "active"
            );


            /* =============================================
            LOAD PRODUCTS IN TARGET SUBGROUP
            ============================================= */

            currentProducts =
                getProductsForCustomCategory(
                    targetCategoryId
                );


            /* =============================================
            UPDATE TITLE
            ============================================= */

            productsTitle.textContent =
                formatNormalName(
                    targetSubGroup.name
                );


            /* =============================================
            RENDER
            ============================================= */

            setTimeout(() => {

                renderProducts();

                requestAnimationFrame(
                    updateMiniIndicator
                );

            }, 680);

        } catch (error) {

            console.error(
                "Move product error:",
                error
            );

            alert(
                "Unable to move product. Please try again."
            );

        }

    }

/* =========================================================
   FLY PRODUCT IMAGE TO SUBGROUP
   ========================================================= */

function flyProductToSubGroup(
    productFolder,
    targetCategoryId
) {

    if (!productFolder) {
        return;
    }


    /* =====================================================
       SOURCE IMAGE
       ===================================================== */

    const imageElement =
        productFolder.querySelector(
            ".card img"
        );

    if (!imageElement) {
        return;
    }


    /* =====================================================
       TARGET MINI NAVIGATION ITEM
       ===================================================== */

    const targetElement =
        document.querySelector(
            `.mini-nav-item[data-category-id="${targetCategoryId}"]`
        );

    if (!targetElement) {
        return;
    }


    /* =====================================================
       GET POSITIONS
       ===================================================== */

    const startRect =
        imageElement.getBoundingClientRect();

    const targetRect =
        targetElement.getBoundingClientRect();


    /* =====================================================
       CLONE IMAGE
       ===================================================== */

    const flyingImage =
        imageElement.cloneNode(true);


    flyingImage.classList.add(
        "fly-move-product"
    );


    /* =====================================================
       START POSITION
       ===================================================== */

    flyingImage.style.position =
        "fixed";

    flyingImage.style.left =
        startRect.left + "px";

    flyingImage.style.top =
        startRect.top + "px";

    flyingImage.style.width =
        startRect.width + "px";

    flyingImage.style.height =
        startRect.height + "px";

    flyingImage.style.opacity =
        "1";

    flyingImage.style.transform =
        "scale(1)";

    flyingImage.style.zIndex =
        "99999";


    document.body.appendChild(
        flyingImage
    );


    /* =====================================================
       FORCE INITIAL POSITION
       ===================================================== */

    flyingImage.offsetWidth;


    /* =====================================================
       TARGET CENTER
       ===================================================== */

    const targetX =
        targetRect.left +
        (targetRect.width / 2) -
        15;

    const targetY =
        targetRect.top +
        (targetRect.height / 2) -
        15;


    /* =====================================================
       START ANIMATION
       
       The image gradually:
       - moves
       - becomes smaller
       - fades
       ===================================================== */

    requestAnimationFrame(() => {

        flyingImage.style.left =
            targetX + "px";

        flyingImage.style.top =
            targetY + "px";

        flyingImage.style.width =
            "30px";

        flyingImage.style.height =
            "30px";

        flyingImage.style.opacity =
            "0.15";

        flyingImage.style.transform =
            "scale(0.25)";

    });


    /* =====================================================
       DESTINATION FEEDBACK
       ===================================================== */

    setTimeout(() => {

        targetElement.classList.add(
            "move-received"
        );

        setTimeout(() => {

            targetElement.classList.remove(
                "move-received"
            );

        }, 180);

    }, 500);


    /* =====================================================
       REMOVE FLYING IMAGE
       ===================================================== */

    flyingImage.addEventListener(
        "transitionend",
        () => {

            flyingImage.remove();

        },
        {
            once: true
        }
    );


    /* =====================================================
       SAFETY CLEANUP
       ===================================================== */

    setTimeout(() => {

        if (
            document.body.contains(
                flyingImage
            )
        ) {

            flyingImage.remove();

        }

    }, 800);
}

    /* =====================================================
    GET PRODUCTS FOR CUSTOM CATEGORY

    Returns products belonging to:

    1. A root custom group
    OR
    2. A subgroup

    Priority:
    custom_subcategory_id
    custom_category_id
    ===================================================== */

    function getProductsForCustomCategory(categoryId) {

        return products.filter(product => {

            const finalCategoryId =

                product.custom_subcategory_id &&
                Number(product.custom_subcategory_id) > 0

                    ? Number(product.custom_subcategory_id)

                    : Number(product.custom_category_id);

            return (
                finalCategoryId ===
                Number(categoryId)
            );

        });

    }


    /* =====================================================
    GET PRODUCTS FOR COMPANY CATEGORY

    Company-level filter.
    ===================================================== */

    function getProductsForCompanyCategory(companyCategory) {

        const company =
            normalize(companyCategory);

        return products.filter(product => {

            return (
                normalize(product.category) ===
                company
            );

        });

    }

    /* =====================================================
    CATEGORY HAS PRODUCTS

    A category is considered non-empty if:

    1. Products belong directly to the root group
        (custom_category_id)

    OR

    2. Products belong to any subgroup under it
        (custom_subcategory_id)
    ===================================================== */

    function categoryHasProducts(category) {

        const categoryId =
            Number(category.custom_category_id);

        const directProducts =
            products.filter(product => {

                return (
                    Number(product.custom_category_id) ===
                    categoryId
                );

            });

        if (directProducts.length > 0) {
            return true;
        }

        const subGroups =
            getSubGroups(
                category.custom_category_id,
                category.company_category
            );

        for (const subGroup of subGroups) {

            const subProducts =
                products.filter(product => {

                    return (
                        Number(product.custom_subcategory_id) ===
                        Number(
                            subGroup.custom_category_id
                        )
                    );

                });

            if (subProducts.length > 0) {
                return true;
            }

        }

        return false;
    }

    /* =====================================================
       BUILD COMPANY CATEGORY LIST
       
       Only company categories that actually have products
       are displayed.
    ===================================================== */

    function getAvailableCompanyCategories() {

        const companies = [];

        products.forEach(product => {

            const category =
                String(product.category ?? "").trim();

            if (!category) {
                return;
            }

            const exists =
                companies.some(existing =>
                    normalize(existing) === normalize(category)
                );

            if (!exists) {
                companies.push(category);
            }

        });

        return companies;

    }


    /* =====================================================
       BUILD COMPANY POPUP
    ===================================================== */

    function buildCompanyPopup() {

        if (!companyPopup) {
            return;
        }

        companyPopup.innerHTML = "";

        const title =
            document.createElement("div");

        title.className = "popup-title";
        title.textContent = "General Categories";

        companyPopup.appendChild(title);


        const companies =
            getAvailableCompanyCategories();


        companies.forEach((company, index) => {

            const button =
                document.createElement("button");

            button.type = "button";
            button.className = "category-option";

            button.dataset.company = company;

            button.textContent =
                formatCompanyName(company);

            if (
                normalize(company) ===
                normalize(selectedCompanyCategory)
            ) {

                button.classList.add("active");

            }

            companyPopup.appendChild(button);

        });

    }

    /* =====================================================
       BUILD SELLER CUSTOM GROUP POPUP
       
       Only groups having products are displayed.
    ===================================================== */

    function buildSellerPopup() {

        if (!sellerPopup) {
            return;
        }

        sellerPopup.innerHTML = "";

        const title =
            document.createElement("div");

        title.className = "popup-title";
        title.textContent = "Custom Categories";

        sellerPopup.appendChild(title);


        if (!selectedCompanyCategory) {
            return;
        }

        const groups =
            getRootCustomGroups(
                selectedCompanyCategory
            );


        /* =========================================
        ALL PRODUCTS
        ========================================= */

        const allButton =
            document.createElement("button");

        allButton.type = "button";

        allButton.className =
            "category-option";

        allButton.dataset.seller =
            "all";

        allButton.textContent =
            "All";

        if (
            selectedCustomCategory === null ||
            selectedCustomCategory === undefined
        ) {

            allButton.classList.add(
                "active"
            );

        }

        sellerPopup.appendChild(
            allButton
        );


        groups.forEach(group => {

            /*
             * Do not display empty groups.
             */
            if (!categoryHasProducts(group)) {
                return;
            }


            const button =
                document.createElement("button");

            button.type = "button";

            button.className =
                "category-option";

            button.dataset.seller =
                group.custom_category_id;

            button.dataset.categoryName =
                group.name;

            button.textContent =
                formatNormalName(group.name);

            if (
                Number(selectedCustomCategory) ===
                Number(group.custom_category_id)
            ) {

                button.classList.add("active");

            }


            sellerPopup.appendChild(button);

        });

    }


    /* =====================================================
       BUILD MINI NAVIGATION
       
       IMPORTANT:
       "All" is ALWAYS present and ACTIVE.
       
       It displays:
       - Direct products of the selected group
       - Products in its subgroups
       
       Subgroups with no products are hidden.
    ===================================================== */

    function buildMiniNavigation(customCategoryId) {

        if (!miniNavigation) {
            return;
        }

        miniNavigation.innerHTML = "";


        /* ================================================
           ALL BUTTON
        ================================================= */

        const allButton =
            document.createElement("button");

        allButton.type = "button";

        allButton.className =
            "mini-nav-item";

        if (!selectedSubCategory) {

            allButton.classList.add("active");

        }

        allButton.dataset.mini =
            "all";

        allButton.textContent =
            "All";

        miniNavigation.appendChild(
            allButton
        );


        /* ================================================
           FIND SELECTED GROUP
        ================================================= */

        const selectedGroup =
            customCategories.find(category =>
                Number(category.custom_category_id) ===
                Number(customCategoryId)
            );


        if (selectedGroup) {

            const subGroups =
                getSubGroups(
                    selectedGroup.custom_category_id,
                    selectedGroup.company_category
                );


            subGroups.forEach(subGroup => {

                /*
                 * Hide empty subgroup.
                 */
                const subgroupHasProducts =
                    products.some(product => {

                        return (
                            Number(product.custom_subcategory_id || 0) ===
                            Number(subGroup.custom_category_id)
                        );

                    });

                if (
                    !subgroupHasProducts &&
                    Number(selectedSubCategory) !==
                    Number(subGroup.custom_category_id)
                ) {

                    return;

                }


                const button =
                    document.createElement("button");

                button.type = "button";

                button.className =
                    "mini-nav-item";

                button.dataset.mini =
                    subGroup.custom_category_id;

                button.dataset.categoryId =
                    subGroup.custom_category_id;


                /*
                * If this is the currently selected subgroup,
                * make it active immediately.
                */

                if (
                    Number(selectedSubCategory) ===
                    Number(subGroup.custom_category_id)
                ) {

                    button.classList.add("active");

                }

                button.dataset.categoryId =
                    subGroup.custom_category_id;

                button.textContent =
                    formatNormalName(
                        subGroup.name
                    );

                miniNavigation.appendChild(
                    button
                );

            });

        }


        /* ================================================
           ADD SUB GROUP BUTTON
           
           ALWAYS VISIBLE
        ================================================= */

        const addButton =
            document.createElement("button");

        addButton.type = "button";

        addButton.className =
            "subgrou-add-btn";

        addButton.innerHTML =
            '<i class="fa fa-plus"></i>Add sub group';

        miniNavigation.appendChild(
            addButton
        );


        /* ================================================
           SLIDING INDICATOR
        ================================================= */

        const indicator =
            document.createElement("span");

        indicator.className =
            "mini-nav-indicator";

        indicator.id =
            "miniNavIndicator";

        miniNavigation.appendChild(
            indicator
        );


        attachMiniNavigationEvents();

        requestAnimationFrame(
            updateMiniIndicator
        );

    }

    /* =====================================================
    FIND ALL PRODUCTS UNDER A ROOT CUSTOM GROUP

    Includes:
    - Products directly in the root group
    - Products assigned to any subgroup of that root group

    Because every product keeps its
    custom_category_id = root group,
    we only need to filter by root group.
    ===================================================== */

    function getProductsUnderGroup(categoryId) {

        return products.filter(product => {

            return (
                Number(product.custom_category_id) ===
                Number(categoryId)
            );

        });

    }


    /* =====================================================
       COMPANY CATEGORY FILTER
    ===================================================== */

    /* =====================================================
      SELECT COMPANY CATEGORY
    ===================================================== */

    function selectCompanyCategory(companyCategory) {

      /*
        * =====================================================
        * 1. SET NEW COMPANY CATEGORY
        * =====================================================
        */

      selectedCompanyCategory = companyCategory;

      saveStoreState();


      /*
        * =====================================================
        * 2. RESET EVERYTHING BELOW COMPANY CATEGORY
        *
        * IMPORTANT:
        * Changing company category always returns to:
        *
        * Company Category > All
        *
        * The previous custom group/subgroup must have
        * absolutely no effect on the new company selection.
        * =====================================================
        */

      selectedCustomCategory = null;
      selectedSubCategory = null;
      currentPage = 1;
      

      /*
        * =====================================================
        * 3. UPDATE COMPANY CATEGORY DISPLAY
        * =====================================================
        */

      companyText.textContent =
          formatCompanyName(
              companyCategory
          );


      /*
        * =====================================================
        * 4. REBUILD COMPANY POPUP
        *
        * This ensures the newly selected company category
        * gets .active and the ✓ check mark.
        * =====================================================
        */

      buildCompanyPopup();


      /*
        * =====================================================
        * 5. FIND CUSTOM GROUPS BELONGING TO THIS COMPANY
        *
        * Only groups which actually contain products
        * are considered available.
        * =====================================================
        */

      const groups =
          getRootCustomGroups(
              companyCategory
          )
          .filter(category =>
              categoryHasProducts(category)
          );


      /*
        * =====================================================
        * 6. SELLER-SIDE VISIBILITY
        * =====================================================
        */

      const categorySeparator =
          document.querySelector(
              ".category-separator"
          );


      if (groups.length === 0) {

          /*
            * No custom groups with products.
            *
            * Hide seller category side.
            */

          if (sellerSide) {

              sellerSide.style.display =
                  "none";

          }


          /*
            * Hide separator.
            */

          if (categorySeparator) {

              categorySeparator.style.display =
                  "none";

          }


          /*
            * Seller selection is reset.
            */

          sellerText.textContent =
              "All";


      } else {

          /*
            * Custom groups exist.
            *
            * Show seller category side.
            */

          if (sellerSide) {

              sellerSide.style.display =
                  "";

          }


          /*
            * Show separator.
            */

          if (categorySeparator) {

              categorySeparator.style.display =
                  "";

          }


          /*
            * IMPORTANT:
            * Do NOT select the first custom group.
            *
            * The default is ALL.
            */

          sellerText.textContent =
              "All";

      }


      /*
        * =====================================================
        * 7. REBUILD SELLER POPUP
        * =====================================================
        */

      buildSellerPopup();


      /*
        * =====================================================
        * 8. RESET MINI NAVIGATION
        *
        * Since no custom group is selected, there is no
        * subgroup currently selected.
        * =====================================================
        */

      if (miniNavigation) {

          miniNavigation.innerHTML = "";

      }


      /*
        * =====================================================
        * 9. DISPLAY ALL PRODUCTS BELONGING TO THE NEW
        *    COMPANY CATEGORY
        *
        * THIS IS THE IMPORTANT PART.
        *
        * We deliberately use the company-category filter
        * here instead of getProductsUnderGroup().
        *
        * Therefore:
        *
        * ELECTRONICS > All
        *     => all ELECTRONICS products
        *
        * FOOD & SNACKS > All
        *     => all FOOD & SNACKS products
        *
        * FASHIONS > All
        *     => all FASHIONS products
        * =====================================================
        */

      currentProducts =
          getProductsForCompanyCategory(
              selectedCompanyCategory
          );


      /*
        * =====================================================
        * 10. UPDATE PRODUCTS TITLE
        *
        * At company-category level, no custom group is
        * selected, so show All products.
        * =====================================================
        */

      if (productsTitle) {

          productsTitle.textContent =
              "All products";

      }


      /*
        * =====================================================
        * 11. RENDER NEW PRODUCTS
        * =====================================================
        */
      saveStoreState();

      renderProducts();


      /*
        * =====================================================
        * 12. CLOSE COMPANY POPUP
        * =====================================================
    */

      if (companySide) {

          companySide.classList.remove(
              "open"
          );

      }

    }


    /* =====================================================
       SELECT CUSTOM GROUP
    ===================================================== */

    function selectCustomCategory(categoryId) {

        const category =
            customCategories.find(item =>
                Number(item.custom_category_id) ===
                Number(categoryId)
            );


        if (!category) {
            return;
        }


        selectedCustomCategory =
            category.custom_category_id;
        /* =====================================================
          REFRESH CUSTOM POPUP ACTIVE STATE
          ===================================================== */
        buildSellerPopup();

        selectedSubCategory = null;

        currentPage = 1;


        sellerText.textContent =
            formatNormalName(
                category.name
            );
        /*
        * Display the selected custom group
        * as the products title.
        */

        productsTitle.textContent =
          formatNormalName(
              category.name
          );


        /*
         * Rebuild mini navigation.
         *
         * ALL becomes active automatically.
         */

        buildMiniNavigation(
            selectedCustomCategory
        );


        /*
         * ALL products under this custom group.
         */

        currentProducts =
            getProductsUnderGroup(
                selectedCustomCategory
            );

        saveStoreState();
        renderProducts();


        /*
         * Close popup.
         */

        sellerSide.classList.remove(
            "open"
        );

    }

    /* =====================================================
    SELECT SUBGROUP
    ===================================================== */

    function selectSubCategory(categoryId) {

        selectedSubCategory =
            Number(categoryId);
            

        currentPage = 1;

        /*
        * Find subgroup
        */

        const subCategory =
            customCategories.find(category => {

                return (
                    Number(category.custom_category_id) ===
                    Number(categoryId)
                );

            });

        /*
        * Update title
        */

        if (subCategory) {

            productsTitle.textContent =
                formatNormalName(
                    subCategory.name
                );

        }

        /*
        * Products in subgroup
        */

        currentProducts =
            products.filter(product => {

                return (
                    Number(
                        product.custom_subcategory_id || 0
                    ) ===
                    Number(categoryId)
                );

            });
        
        saveStoreState();
        buildMiniNavigation(
            selectedCustomCategory
        );
        renderProducts();

    }

    /* =====================================================
    RENDER PRODUCTS

    Normal mode:
    Displays products in the selected category/group.

    Search mode:
    Searches across ALL products in the seller's store.

    Maximum 11 products per page.
    ===================================================== */

    function renderProducts() {

        productGrid.innerHTML = "";

        const isSearching = storeSearchQuery.length > 0;

        /*
        * SEARCH MODE:
        * Search the complete seller product array.
        *
        * NORMAL MODE:
        * Use the existing selected category products.
        */

        const displayProducts = isSearching

            ? products.filter(product =>
                productMatchesStoreSearch(
                    product,
                    storeSearchQuery
                )
            )

            : currentProducts;


        const totalProducts = displayProducts.length;


        /* =================================================
        UPDATE SEARCH RESULTS INFORMATION
        ================================================= */

        storeSearchResults.replaceChildren();

        if (isSearching) {

            const resultStrong = document.createElement("strong");

            resultStrong.textContent =
                totalProducts +
                (
                    totalProducts === 1
                        ? " matching product"
                        : " matching products"
                );

            storeSearchResults.appendChild(resultStrong);

            storeSearchResults.appendChild(
                document.createTextNode(
                    " found across your store!"
                )
            );

            storeSearchResults.style.display = "block";

        } else {

            storeSearchResults.style.display = "none";

        }


        /* =================================================
        PAGINATION
        ================================================= */

        const totalPages = Math.max(
            1,
            Math.ceil(totalProducts / PRODUCTS_PER_PAGE)
        );


        if (currentPage > totalPages) {
            currentPage = totalPages;
        }

        if (currentPage < 1) {
            currentPage = 1;
        }


        /* =================================================
        GET PRODUCTS FOR CURRENT PAGE
        ================================================= */

        const start =
            (currentPage - 1) * PRODUCTS_PER_PAGE;

        const pageProducts =
            displayProducts.slice(
                start,
                start + PRODUCTS_PER_PAGE
            );


        /* =================================================
        RENDER PRODUCT CARDS
        ================================================= */

        pageProducts.forEach(product => {

            productGrid.appendChild(
                createProductCard(product)
            );

        });


        /* =================================================
        NAVIGATION CARD
        ================================================= */

        if (totalProducts > PRODUCTS_PER_PAGE) {

            productGrid.appendChild(
                createNavigationCard(totalPages)
            );

        }


        /* =================================================
        PRODUCT COUNT
        ================================================= */

        productsCount.textContent =
            totalProducts +
            (
                totalProducts === 1
                    ? " product"
                    : " products"
            );


        /* =================================================
        NAVIGATION INFORMATION
        ================================================= */

        if (totalProducts > PRODUCTS_PER_PAGE) {

            navigationPage.textContent =
                "Page " +
                currentPage +
                " of " +
                totalPages;

            navigationCount.textContent =
                totalProducts +
                (
                    totalProducts === 1
                        ? " product"
                        : " products"
                );

            previousProducts.disabled =
                currentPage === 1;

            nextProducts.disabled =
                currentPage === totalPages;

        }


        /* =================================================
        EMPTY RESULTS
        ================================================= */

        if (totalProducts === 0) {

            if (isSearching) {

                const emptyMessage =
                    document.createElement("div");

                emptyMessage.className =
                    "store-search-empty";

                emptyMessage.innerHTML = `
                    <i class="fa-solid fa-magnifying-glass"></i>

                    <strong>No matching products found</strong>

                    <p>
                        Try another product name, category,
                        group or keyword.
                    </p>

                    <button type="button">
                        Clear search
                    </button>
                `;

                emptyMessage
                    .querySelector("button")
                    .addEventListener(
                        "click",
                        clearStoreSearch
                    );

                productGrid.appendChild(emptyMessage);

            } else {

                productGrid.innerHTML = `
                    <div class="empty-products">
                        No products available in this category.
                    </div>
                `;

            }

        }

    }

    /* =====================================================
    CREATE PRODUCT CARD

    Product structure:
    Product
        ↓
    Current Custom Group
        ↓
    All Sub Groups under that group

    The seller can then move the product
    to any subgroup belonging to its current
    custom group.
    ===================================================== */

    function createProductCard(product) {

        const outer =
            document.createElement("div");

        outer.className =
            "subMvFlder";


        /* =================================================
        PRODUCT WRAPPER
        ================================================= */

        const wrapper =
            document.createElement("div");

        wrapper.className =
            "card-contain";

        wrapper.dataset.productId =
            product.product_id;

        wrapper.dataset.customCategoryId =
            product.custom_category_id || "";

        wrapper.dataset.companyCategory =
            product.category || "";


        /* =================================================
        PRODUCT CARD
        ================================================= */

        const card =
            document.createElement("div");

        card.className =
            "card";

        /* =========================================================
        PRODUCT REPRESENTATION
        Supports IMAGE, COLOR and SHAPE
        ========================================================= */

        const representation = String(
            product.representation || "image"
        ).trim().toLowerCase();

        let productVisual;


        /* =========================================================
        IMAGE REPRESENTATION
        ========================================================= */

        if (representation === "image") {

            productVisual = document.createElement("img");

            productVisual.src = product.image_path || "";

            productVisual.loading = "lazy";

            productVisual.decoding = "async";

            productVisual.alt = product.product_name || "Product";

            productVisual.className = "product-visual-image";

            // Fallback if image is missing or cannot load.
            productVisual.onerror = function () {

                const fallback = document.createElement("div");

                fallback.className = "product-visual-fallback";

                fallback.textContent = "Image unavailable";

                this.replaceWith(fallback);

            };

        }


        /* =========================================================
        COLOR REPRESENTATION
        ========================================================= */

        else if (representation === "color") {

            productVisual = document.createElement("div");

            productVisual.className = "product-visual product-visual-color";

            const colorSwatch = document.createElement("span");

            colorSwatch.className = "product-color-swatch";

            const selectedColor = String(
                product.product_color || ""
            ).trim();

            // Accept only valid six-digit hexadecimal colors.
            if (/^#[0-9A-F]{6}$/i.test(selectedColor)) {

                colorSwatch.style.backgroundColor = selectedColor;

                colorSwatch.setAttribute(
                    "aria-label",
                    "Product color " + selectedColor
                );

            } else {

                colorSwatch.classList.add("invalid-color");

                colorSwatch.textContent = "?";

            }

            productVisual.appendChild(colorSwatch);

        }


        /* =========================================================
        SHAPE REPRESENTATION
        ========================================================= */

        else if (representation === "shape") {

            productVisual = document.createElement("div");

            productVisual.className = "product-visual product-visual-shape";

            const shapeElement = document.createElement("span");

            const selectedShape = String(
                product.product_shape || ""
            ).trim().toLowerCase();

            const allowedShapes = [
                "circle",
                "square",
                "triangle",
                "diamond",
                "star"
            ];

            if (allowedShapes.includes(selectedShape)) {

                shapeElement.className =
                    "product-shape shape-" + selectedShape;

                const shapeSymbols = {
                    circle: "●",
                    square: "■",
                    triangle: "▲",
                    diamond: "◆",
                    star: "★"
                };

                shapeElement.textContent =
                    shapeSymbols[selectedShape];

                shapeElement.setAttribute(
                    "aria-label",
                    selectedShape + " product shape"
                );

            } else {

                shapeElement.className = "invalid-shape";

                shapeElement.textContent = "?";

            }

            productVisual.appendChild(shapeElement);

        }


        /* =========================================================
        UNKNOWN REPRESENTATION FALLBACK
        ========================================================= */

        else {

            productVisual = document.createElement("div");

            productVisual.className = "product-visual-fallback";

            productVisual.textContent = "No product preview";

        }

        /* =================================================
        BODY
        ================================================= */

        const body =
            document.createElement("div");

        body.className =
            "card-body";


        /* Buying price */

        const buying =
            document.createElement("div");

        buying.className =
            "price buying";

        buying.textContent =
            "KES " +
            Number(
                product.buying_price || 0
            ).toLocaleString(
                "en-KE",
                {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }
            );


        /* Selling price */

        const selling =
            document.createElement("div");

        selling.className =
            "price";

        selling.textContent =
            "KES " +
            Number(
                product.selling_price || 0
            ).toLocaleString(
                "en-KE",
                {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }
            );


        /* Unit */

        const unit =
            document.createElement("div");

        unit.className =
            "perDiv";

        const productUnit =
            String(
                product.unit || ""
            ).trim();

        if (
            normalize(productUnit) === "each"
        ) {

            unit.textContent =
                "Each";

        } else {

            unit.textContent =
                "Per " +
                formatNormalName(
                    productUnit
                );

        }


        /* =================================================
        STOCK
        ================================================= */

        const stock =
            document.createElement("div");

        const stockValue =
            Number(
                product.stock_quantity || 0
            );

        stock.className =
            "stock " +
            (
                stockValue > 5
                    ? "in-stock"
                    : (
                        stockValue > 0
                            ? "low-stock"
                            : "out-stock"
                    )
            );

        let displayStock;

        if (stockValue >= 100) {

            displayStock = "99+";

        } else if (stockValue <= 0) {

            displayStock = "0";

        } else {

            const whole =
                Math.floor(stockValue);

            const decimal =
                stockValue - whole;

            let fractionText = "";

            if (decimal >= 0.875) {

                displayStock =
                    String(whole + 1);

            } else if (decimal >= 0.625) {

                fractionText = "¾";

            } else if (decimal >= 0.375) {

                fractionText = "½";

            } else if (decimal >= 0.125) {

                fractionText = "¼";

            }

            if (!displayStock) {

                displayStock =
                    whole > 0
                        ? whole + fractionText
                        : fractionText || "0";

            }

        }


        const strong =
            document.createElement("strong");

        strong.textContent =
            displayStock;

        stock.appendChild(
            strong
        );


        body.appendChild(buying);
        body.appendChild(selling);
        body.appendChild(unit);
        body.appendChild(stock);


        /* =================================================
        ACTIONS
        ================================================= */

        const actions =
            document.createElement("div");

        actions.className =
            "card-actions";


        /* Edit */

        const edit =
            document.createElement("a");

        edit.href =
            "?edit_product_id=" +
            encodeURIComponent(
                product.product_id
            );

        edit.className =
            "edit";

        edit.innerHTML =
            '<i class="fa fa-pen"></i>';


        /* Delete */

        const form =
            document.createElement("form");

        form.method =
            "POST";

        form.onsubmit =
            function () {

                return confirm(
                    "Are you sure you want to delete this product?"
                );

            };


        const hidden =
            document.createElement("input");

        hidden.type =
            "hidden";

        hidden.name =
            "delete_product_id";

        hidden.value =
            product.product_id;


        const deleteButton =
            document.createElement("button");

        deleteButton.type =
            "submit";

        deleteButton.className =
            "delete";

        deleteButton.innerHTML =
            '<i class="fa fa-trash"></i>';


        form.appendChild(hidden);
        form.appendChild(deleteButton);

        actions.appendChild(edit);
        actions.appendChild(form);


        /* =================================================
        ASSEMBLE PRODUCT CARD
        ================================================= */
        card.appendChild(productVisual);
        card.appendChild(body);
        card.appendChild(actions);


        const name =
            document.createElement("div");

        name.className =
            "product-name";

        name.textContent =
            product.product_name || "";


        wrapper.appendChild(card);
        wrapper.appendChild(name);

        outer.appendChild(wrapper);


        /* =================================================
        THREE DOT BUTTON
        ================================================= */

        const commBtn =
            document.createElement("button");

        commBtn.type =
            "button";

        commBtn.className =
            "comm-btn";

        commBtn.setAttribute(
            "aria-label",
            "Move product"
        );

        commBtn.innerHTML =
            '<i class="fas fa-ellipsis-vertical"></i>';

        /*
        * Show the three-dot button only when
        * a custom group is selected.
        *
        * It will also remain visible when a
        * subgroup is selected because
        * selectedCustomCategory remains active.
        */
        if (selectedCustomCategory) {
            outer.appendChild(commBtn);
        }

        /* =================================================
        MOVE TO SECTION
        ================================================= */

        const section =
            document.createElement("section");

        section.className =
            "move-section";


        const heading =
            document.createElement("h2");

        heading.textContent =
            "Move to";

        section.appendChild(
            heading
        );


        /* =================================================
        SUBGROUP LIST
        ================================================= */

        const subGroupList =
            document.createElement("div");

        subGroupList.className =
            "subGroupList";


        /* =================================================
        ROOT GROUP FOR THIS PRODUCT
        ================================================= */

        const rootGroupId =
            Number(
                product.custom_category_id || 0
            );

        const currentGroup =
            customCategories.find(category => {

                return (
                    Number(
                        category.custom_category_id
                    ) === rootGroupId
                );

            });

        /* =================================================
        SHOW ALL SUBGROUPS UNDER THIS ROOT GROUP
        ================================================= */

        if (currentGroup) {

            const subGroups =
                getSubGroups(
                    currentGroup.custom_category_id,
                    currentGroup.company_category
                );

            subGroups.forEach(subGroup => {

                const categoryButton =
                    document.createElement("button");

                categoryButton.type =
                    "button";

                categoryButton.className =
                    "subGroupItem";

                categoryButton.dataset.productId =
                    product.product_id;

                categoryButton.dataset.categoryId =
                    subGroup.custom_category_id;
                /* =========================================
                SUBGROUP NAME + DELETE ICON
                ========================================= */

                const subGroupName = document.createElement("span");

                subGroupName.className = "subGroupName";

                subGroupName.textContent =
                    formatNormalName(subGroup.name);


                const deleteIcon = document.createElement("i");

                deleteIcon.className =
                    "fas fa-trash subGroupDeleteIcon";

                deleteIcon.title = "Delete subgroup";

                deleteIcon.setAttribute(
                    "aria-label",
                    "Delete subgroup"
                );

                deleteIcon.addEventListener("click", async function (event) {

                    /* Prevent the parent subgroup button from moving a product */
                    event.preventDefault();
                    event.stopPropagation();

                    const subgroupId = Number(
                        subGroup.custom_category_id
                    );

                    const subgroupName = formatNormalName(
                        subGroup.name
                    );

                    /* =============================================
                    CONFIRM DELETION
                    ============================================= */

                    const confirmed = confirm(
                        `Are you sure you want to delete "${subgroupName}"?\n\n`
                    );

                    if (!confirmed) {
                        return;
                    }

                    /* Prevent repeated clicks while processing */
                    deleteIcon.style.pointerEvents = "none";
                    deleteIcon.style.opacity = "0.5";

                    try {

                        /* =============================================
                        SEND REQUEST TO PHP
                        ============================================= */

                        const formData = new FormData();

                        formData.append("delete_sub_group", "1");
                        formData.append("subgroup_id", subgroupId);

                        const response = await fetch(window.location.href, {
                            method: "POST",
                            body: formData,
                            credentials: "same-origin"
                        });

                        const result = await response.json();

                        if (!response.ok || !result.success) {
                            throw new Error(
                                result.message || "Failed to delete subgroup."
                            );
                        }

                        /* =============================================
                        SUCCESS
                        ============================================= */

                        /*
                        * Reload to refresh:
                        * - customCategories
                        * - product data
                        * - subgroup lists
                        * - product subgroup assignments
                        */
                        window.location.reload();

                    } catch (error) {

                        console.error("Subgroup deletion error:", error);

                        alert(
                            error.message ||
                            "An error occurred while deleting the subgroup. Please try again."
                        );

                        deleteIcon.style.pointerEvents = "";
                        deleteIcon.style.opacity = "";

                    }

                });


                categoryButton.appendChild(subGroupName);
                categoryButton.appendChild(deleteIcon);

                /* =========================================
                CURRENT SUBGROUP
                ========================================= */

                if (
                    Number(
                        product.custom_subcategory_id || 0
                    ) ===
                    Number(
                        subGroup.custom_category_id
                    )
                ) {

                    categoryButton.classList.add(
                        "current"
                    );

                }

                /* =========================================
                MOVE PRODUCT
                ========================================= */

                categoryButton.addEventListener(
                    "click",
                    function (event) {

                        event.preventDefault();

                        event.stopPropagation();

                        moveProductToSubGroup(
                            this.dataset.productId,
                            this.dataset.categoryId,
                            outer
                        );

                    }
                );

                subGroupList.appendChild(
                    categoryButton
                );

            });

        }

        /* =================================================
        NO SUBGROUPS
        ================================================= */

        if (
            subGroupList.children.length === 0
        ) {

            const emptyMessage =
                document.createElement("div");

            emptyMessage.className =
                "no-subgroups";

            const icon =
                document.createElement("i");

            icon.className =
                "fa-solid fa-circle-exclamation";

            const message =
                document.createElement("span");

            message.textContent =
                "No sub groups available!";

            emptyMessage.appendChild(icon);
            emptyMessage.appendChild(message);

            subGroupList.appendChild(
                emptyMessage
            );

        }

        section.appendChild(
            subGroupList
        );

        outer.appendChild(
            section
        );


    /* =================================================
       THREE DOT CLICK
    ================================================= */

    commBtn.addEventListener(
        "click",
        function (event) {

            event.preventDefault();

            event.stopPropagation();


            /*
             * Check current state.
             */

            const isOpen =
                outer.classList.contains(
                    "active"
                );


            /*
             * Close every other Move To section.
             */

            document
                .querySelectorAll(
                    ".products-grid .subMvFlder.active"
                )
                .forEach(folder => {

                    folder.classList.remove(
                        "active"
                    );

                });


            /*
             * Open this product's section
             * if it was previously closed.
             */

            if (!isOpen) {

                outer.classList.add(
                    "active"
                );

            }

        }
    );


    return outer;
}

/* =========================================================
   CLOSE MOVE POPUP WHEN CLICKING OUTSIDE
========================================================= */

document.addEventListener("click", function (event) {

    /* If the click happened inside an open product folder,
       don't close it. */
    if (event.target.closest(".subMvFlder.active")) {
        return;
    }

    /* Close all open Move to popups */
    document
        .querySelectorAll(
            ".products-grid .subMvFlder.active"
        )
        .forEach(function (folder) {

            folder.classList.remove("active");

        });

});

    /* =====================================================
       NAVIGATION CARD
    ===================================================== */

    function createNavigationCard(totalPages) {

        const wrapper =
            document.createElement("div");

        wrapper.className =
            "card-contain";


        const navigationCard =
            document.createElement("div");

        navigationCard.className =
            "products-navigation-card";


        navigationCard.innerHTML = `

            <div class="navigation-buttons">

                <button
                    type="button"
                    class="navigation-button"
                    id="previousProducts"
                    aria-label="Previous products"
                >

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                    >

                        <path
                            d="M19 12H5"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                        />

                        <path
                            d="M11 6L5 12L11 18"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />

                    </svg>

                </button>


                <button
                    type="button"
                    class="navigation-button"
                    id="nextProducts"
                    aria-label="Next products"
                >

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                    >

                        <path
                            d="M5 12H19"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                        />

                        <path
                            d="M13 6L19 12L13 18"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />

                    </svg>

                </button>

            </div>


            <div
                class="navigation-page"
                id="navigationPage"
            >
                Page ${currentPage} of ${totalPages}
            </div>


            <div
                class="navigation-count"
                id="navigationCount"
            >
                ${currentProducts.length} products
            </div>

        `;


        wrapper.appendChild(
            navigationCard
        );


        /*
         * Attach buttons directly.
         */

        const previous =
            navigationCard.querySelector(
                "#previousProducts"
            );

        const next =
            navigationCard.querySelector(
                "#nextProducts"
            );


        previous.disabled =
            currentPage === 1;

        next.disabled =
            currentPage === totalPages;


        previous.addEventListener(
            "click",
            function () {

                if (currentPage > 1) {

                    saveStoreState();
                    currentPage--;

                    renderProducts();

                }

            }
        );


        next.addEventListener(
            "click",
            function () {

                if (currentPage < totalPages) {
                    saveStoreState();
                    currentPage++;

                    renderProducts();

                }

            }
        );


        return wrapper;

    }

    function openSubGroupPopup() {

        subGroupCompanyCategory.value =
            selectedCompanyCategory || "";

        subGroupParentId.value =
            selectedCustomCategory || "";


        subGroupMessage.textContent = "";

        subGroupMessage.style.display =
            "none";


        subgroupInput.value = "";


        subGOverlay.style.display =
            "block";

        subGroupForm.style.display =
            "flex";


        requestAnimationFrame(() => {

            subgroupInput.focus();

        });

    }
    /* =====================================================
       MINI NAVIGATION EVENTS
    ===================================================== */

    function attachMiniNavigationEvents() {

        miniNavigation
            .querySelectorAll(
                ".mini-nav-item"
            )
            .forEach(button => {

                button.addEventListener(
                    "click",
                    function () {

                        /*
                         * Remove active from all.
                         */

                        miniNavigation
                            .querySelectorAll(
                                ".mini-nav-item"
                            )
                            .forEach(item =>
                                item.classList.remove(
                                    "active"
                                )
                            );


                        /*
                         * Activate clicked item.
                         */

                        this.classList.add(
                            "active"
                        );


                        /*
                         * Reset pagination.
                         */

                        currentPage = 1;


                        const value =
                            this.dataset.mini;


                        /*
                         * ALL
                         */

                        if (
                            value === "all"
                        ) {

                            selectedSubCategory =
                                null;
                            saveStoreState();
                            currentProducts =
                                getProductsUnderGroup(
                                    selectedCustomCategory
                                );

                            const rootGroup =
                                customCategories.find(category => {

                                    return (
                                        Number(
                                            category.custom_category_id
                                        ) ===
                                        Number(
                                            selectedCustomCategory
                                        )
                                    );

                                });

                            productsTitle.textContent =
                                rootGroup
                                    ? formatNormalName(
                                        rootGroup.name
                                    )
                                    : "All";

                        }

                        /*
                         * SUBGROUP
                         */

                        else {

                            selectSubCategory(
                                Number(value)
                            );

                            updateMiniIndicator();

                            return;
                        }


                        renderProducts();


                        updateMiniIndicator();

                    }
                );

            });


        /*
         * Add subgroup button.
         */

        const addButton =
          miniNavigation.querySelector(
              ".subgrou-add-btn"
          );

        if (addButton) {

          addButton.addEventListener(
              "click",
              function (event) {

                  event.stopPropagation();

                  openSubGroupPopup();

              }
          );

        }

    }


    /* =====================================================
       SLIDING UNDERLINE
    ===================================================== */

    function updateMiniIndicator() {

        const indicator =
            document.getElementById(
                "miniNavIndicator"
            );

        const active =
            miniNavigation.querySelector(
                ".mini-nav-item.active"
            );


        if (
            !indicator ||
            !active
        ) {

            return;

        }


        indicator.style.left =
            active.offsetLeft +
            "px";


        indicator.style.width =
            active.offsetWidth +
            "px";

    }


    /* =====================================================
       COMPANY POPUP CLICK
    ===================================================== */

    companyButton.addEventListener(
        "click",
        function (event) {

            event.stopPropagation();


            sellerSide.classList.remove(
                "open"
            );


            companySide.classList.toggle(
                "open"
            );

        }
    );


    /* =====================================================
       SELLER POPUP CLICK
    ===================================================== */

    sellerButton.addEventListener(
        "click",
        function (event) {

            event.stopPropagation();


            companySide.classList.remove(
                "open"
            );


            sellerSide.classList.toggle(
                "open"
            );

        }
    );


    /* =====================================================
       COMPANY OPTION EVENTS
       
       Delegated because popup is dynamic.
    ===================================================== */

    companyPopup.addEventListener(
        "click",
        function (event) {

            const option =
                event.target.closest(
                    ".category-option"
                );


            if (!option) {
                return;
            }


            event.stopPropagation();


            selectCompanyCategory(
                option.dataset.company
            );

        }
    );

    sellerPopup.addEventListener(
        "click",
        function (event) {

            const button =
                event.target.closest(
                    ".category-option"
                );

            if (!button) {
                return;
            }

            const value =
                button.dataset.seller;

            /* =========================================
            ALL PRODUCTS
            ========================================= */

            if (value === "all") {

                selectedCustomCategory = null;
                selectedSubCategory = null;

                currentPage = 1;

                /*
                * Update dropdown text.
                */
                sellerText.textContent =
                    "All";

                /*
                * Rebuild popup so ALL becomes active.
                */
                buildSellerPopup();

                /*
                * Hide mini navigation.
                */
                miniNavigation.innerHTML = "";

                /*
                * Title.
                */
                productsTitle.textContent =
                    "All Products";

                /*
                * Load all products under current company category.
                */
                currentProducts =
                    getProductsForCompanyCategory(
                        selectedCompanyCategory
                    );

                saveStoreState();
                renderProducts();

                sellerSide.classList.remove(
                    "open"
                );

                return;
            }

            /* =========================================
            NORMAL CUSTOM GROUP
            ========================================= */

            selectCustomCategory(value);

        }
    );


    /* =====================================================
       CLOSE POPUPS OUTSIDE
    ===================================================== */

    document.addEventListener(
        "click",
        function () {

            companySide.classList.remove(
                "open"
            );

            sellerSide.classList.remove(
                "open"
            );

        }
    );


    /* =====================================================
       STOP POPUP CLICKS
    ===================================================== */

    document
        .querySelectorAll(
            ".category-popup"
        )
        .forEach(popup => {

            popup.addEventListener(
                "click",
                function (event) {

                    event.stopPropagation();

                }
            );

        });


    /* =====================================================
       RESIZE
    ===================================================== */

    window.addEventListener(
        "resize",
        function () {

            updateMiniIndicator();

        }
    );


    /* =====================================================
       INITIALIZATION
    ===================================================== */

    const availableCompanies =
        getAvailableCompanyCategories();


    if (availableCompanies.length === 0) {

        storePage.style.display =
            "none";

        return;

    }


    /*
     * Select the first company category
     * containing products.
     */

    const savedState =
        loadStoreState();

    isRestoringState = true;

    if (
        savedState &&
        savedState.company
    ) {

        selectCompanyCategory(
            savedState.company
        );

        if (
            savedState.custom
        ) {

            selectCustomCategory(
                savedState.custom
            );

            if (
                savedState.sub
            ) {

                selectSubCategory(
                    savedState.sub
                );

            }

        }
        isRestoringState = false;
        currentPage =
            savedState.page || 1;

    } else {

        selectCompanyCategory(
            availableCompanies[0]
        );

    }
    isRestoringState = false;
    buildCompanyPopup();
    buildSellerPopup();


    /*
     * Ensure ALL is selected.
     */

    requestAnimationFrame(
        updateMiniIndicator
    );

});
</script>
<?php if (!empty($subGroupError)): ?>

<script>
document.addEventListener(
    "DOMContentLoaded",
    function () {

        const form =
            document.getElementById(
                "subGroupForm"
            );

        const overlay =
            document.getElementById(
                "subGOverlay"
            );

        const message =
            document.getElementById(
                "subGroupMessage"
            );

        if (overlay) {

            overlay.style.display =
                "block";

        }

        if (form) {

            form.style.display =
                "flex";

        }

        if (message) {

            message.textContent =
                <?= json_encode($subGroupError) ?>;

            message.style.display =
                "block";

        }

        const input =
            document.getElementById(
                "subgroup"
            );

        if (input) {

            input.focus();

        }

    }
);
</script>

<?php endif; ?>
  <script>
    const customCategories = <?= json_encode(
        $customCategories,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;
  </script>
    <script>

    const SUBSCRIPTION_DATA = {

        batteryPercent:
            <?= (int)$batteryPercent ?>,

        daysRemaining:
            <?= (int)$daysRemaining ?>,

        subscriptionStatus:
            <?= json_encode(
                $subscription['subscription_status']
            ) ?>

    };

    </script>
  <script src="assets/js/general.js" type="text/javascript" defer></script>
  <script>
  $(document).ready(function () {

    $('#sellerTransactions').DataTable({

        pagingType: "simple_numbers",
        pageLength: 15,
        lengthChange: false,
        searching: true,
        ordering: true,
        stateSave: true,

        language: {
            emptyTable: "No data available in table",

            paginate: {
                previous: "PREV",
                next: "NEXT"
            }
        }

    });

  });
  </script>
<?php if ($editMode): ?>
<script>
document.addEventListener("DOMContentLoaded", function() {

    // Open the edit form without modifying the URL.
    showSellerProductsView("add");

});
</script>
<?php endif; ?>

  <script>
    const CURRENT_USER_ID = <?php echo $_SESSION['user_id']; ?>;
    const chatBody = document.getElementById("chatBody");
    const chatInput = document.getElementById("chatInput");
    const orderStatus = document.getElementById("orderStatus");
    const chatFooter = document.getElementById("chatFooter");

    chatInput.addEventListener("keydown", function (e) {
      if (e.key === "Enter") {
        
        // If SHIFT or CTRL is pressed → allow newline
        if (e.shiftKey || e.ctrlKey) {
          return; // do nothing (default behavior = new line)
        }

        // Otherwise → send message
        e.preventDefault(); // stop newline
        sendMessage();
      }
    });

    /* SEND MESSAGE */
    async function sendMessage() {
      const input = document.getElementById("chatInput");
      if (!input.value.trim()) return;

      const messageWrapper = document.createElement("div");
      messageWrapper.className = "chat-message buyer";

      const bubble = document.createElement("div");
      bubble.className = "bubble";

      const time = new Date().toLocaleTimeString([], {
        hour: '2-digit',
        minute: '2-digit'
      });

      const text = document.createElement("span");
      text.textContent = input.value;

      const timeSpan = document.createElement("span");
      timeSpan.className = "time";
      timeSpan.textContent = time;

      bubble.appendChild(text);
      bubble.appendChild(timeSpan);

      messageWrapper.appendChild(bubble);
      document.getElementById("chatBody").appendChild(messageWrapper);

      const message = input.value;
      let conversationId;

      initChat();

      // Send to backend
      await fetch("send_message.php", {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({
          conversation_id: conversationId, // dynamic later
          message: message
        })
      });

      input.value = "";
      chatBody.scrollTop = chatBody.scrollHeight;
    }

    async function initChat(buyerId, orderCode) {
      try {
        const res = await fetch("get_or_create_conversation.php", {
          method: "POST",
          headers: {"Content-Type": "application/json"},
          body: JSON.stringify({
            buyer_id: buyerId,
            seller_id: CURRENT_USER_ID,
            order_code: orderCode
          })
        });

        const data = await res.json();

        if (!data.conversation_id) {
          console.error("No conversation returned");
          return;
        }

        conversationId = data.conversation_id;

        // Join socket room
        socket.emit("join", {
          user_id: CURRENT_USER_ID,
          conversation_id: conversationId
        });

        // Load messages
        loadMessages();

      } catch (err) {
        console.error("Init chat error:", err);
      }
    }

    let currentCoords = null;

    function shareLocation() {
      navigator.geolocation.getCurrentPosition(async (pos) => {
        currentCoords = {
          lat: pos.coords.latitude,
          lng: pos.coords.longitude,
          accuracy: pos.coords.accuracy
        };

        // Show manual input modal
        document.getElementById("locationModal").style.display = "block";
      });
    }

    async function confirmLocation() {
      const manualText = document.getElementById("manualLocation").value;

      const { lat, lng, accuracy } = currentCoords;

      const apiKey = "YOUR_GOOGLE_API_KEY";

      let address = "";

      try {
        const res = await fetch(
          `https://maps.googleapis.com/maps/api/geocode/json?latlng=${lat},${lng}&key=${apiKey}`
        );
        const data = await res.json();
        address = data.results[0]?.formatted_address || "Unknown location";
      } catch {
        address = "Address unavailable";
      }

      const mapEmbed = `
        <iframe 
          width="100%" 
          height="150" 
          style="border-radius:10px"
          src="https://maps.google.com/maps?q=${lat},${lng}&z=15&output=embed">
        </iframe>
      `;

      const time = new Date().toLocaleTimeString([], {
        hour: '2-digit',
        minute: '2-digit'
      });

      const messageWrapper = document.createElement("div");
      messageWrapper.className = "chat-message buyer";

      const bubble = document.createElement("div");
      bubble.className = "bubble";

      bubble.innerHTML = `
        📍 <strong>Delivery Location</strong><br>
        ${address}<br>
        📝 ${manualText}<br><br>
        ${mapEmbed}
        <small>Accuracy: ±${Math.round(accuracy)}m</small>
        <span class="time">${time}</span>
      `;

      messageWrapper.appendChild(bubble);
      chatBody.appendChild(messageWrapper);

      document.getElementById("locationModal").style.display = "none";

      // Send to backend
      //sendLocationToServer(lat, lng, address, manualText);
      await fetch("send_location.php", {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({
          conversation_id: conversationId,
          lat,
          lng,
          address,
          manualText
        })
      });

      // Start live tracking
      startLiveTracking();
    }

    let trackingInterval;

    function startLiveTracking() {
      trackingInterval = setInterval(() => {
        navigator.geolocation.getCurrentPosition((pos) => {
          const lat = pos.coords.latitude;
          const lng = pos.coords.longitude;

          fetch("update_location.php", {
            method: "POST",
            headers: {"Content-Type": "application/json"},
            body: JSON.stringify({ lat, lng })
          });
        });
      }, 5000); // every 5 seconds
    }

    setInterval(fetchMessages, 2000);

    let lastMessageId = 0;

    async function fetchMessages() {
      const res = await fetch(`fetch_messages.php?conversation_id=1&last_id=${lastMessageId}`);
      const messages = await res.json();

      // Check if user is near bottom BEFORE adding messages
      const threshold = 100; // px
      const isNearBottom =
        chatBody.scrollHeight - chatBody.scrollTop - chatBody.clientHeight < threshold;

      messages.forEach(msg => {
        const messageWrapper = document.createElement("div");
        messageWrapper.className =
          msg.sender_id == CURRENT_USER_ID
            ? "chat-message buyer"
            : "chat-message seller";

        const bubble = document.createElement("div");
        bubble.className = "bubble";

        bubble.innerHTML = `
          ${msg.message}
          <span class="time">${msg.time}</span>
        `;

        messageWrapper.appendChild(bubble);
        chatBody.appendChild(messageWrapper);

        lastMessageId = msg.id;
      });

      // Only scroll if user was already at bottom
      if (isNearBottom && messages.length > 0) {
        chatBody.scrollTop = chatBody.scrollHeight;
      }
    }

    /* COMPLETE ORDER */
    function completeOrder() {
      if (!confirm("This will mark the order as completed and close the chat. Continue?")) return;

      orderStatus.textContent = "Order Completed • Chat Closed";
      orderStatus.style.color = "#ffb703";

      const systemMsg = document.createElement("div");
      systemMsg.className = "message system";
      systemMsg.textContent =
        "✅ Order marked as completed. Chat has been closed!";
      chatBody.appendChild(systemMsg);

      chatFooter.classList.add("locked");
    }
  </script>
  <script>

  let conversationId = null;

  // Handle view click
  document.querySelectorAll(".btn-view").forEach(btn => {
    btn.addEventListener("click", function () {

      const buyerId = this.dataset.buyer;
      const orderCode = this.dataset.order;

      // Switch UI
      document.getElementById("sellerMain").style.display = "none";
      document.getElementById("chatSection").style.display = "flex";

      // Initialize chat with real data
      initChat(buyerId, orderCode);
    });
  });

  async function loadMessages() {
    const res = await fetch(`fetch_messages.php?conversation_id=${conversationId}&last_id=0`);
    const messages = await res.json();

    chatBody.innerHTML = "";

    messages.forEach(msg => {
      appendMessage(msg);
    });
  }

    /* =========================================================
    CHECKOUT FORM HELPER
    ========================================================= */

    function closeCheckoutIfVisible() {

    const salesGrid =
        document.querySelector("#sellerMain .sales-grid");

    const checkoutForm =
        document.querySelector("#sellerMain form.cardFSales");

    if (!salesGrid || !checkoutForm) {
        return false;
    }

    const checkoutStyle =
        window.getComputedStyle(checkoutForm);

    const checkoutVisible =
        checkoutStyle.display !== "none" &&
        checkoutStyle.visibility !== "hidden" &&
        checkoutStyle.opacity !== "0";

    if (!checkoutVisible) {
        return false;
    }

    checkoutForm.style.transition =
        "opacity 0.25s ease, transform 0.25s ease";

    checkoutForm.style.opacity = "0";
    checkoutForm.style.transform =
        "translateX(15px)";

    setTimeout(function () {

        checkoutForm.style.display = "none";

        salesGrid.style.display = "grid";
        salesGrid.style.opacity = "0";
        salesGrid.style.transform =
            "translateX(-15px)";

        salesGrid.style.transition =
            "opacity 0.25s ease, transform 0.25s ease";

        requestAnimationFrame(function () {

            salesGrid.style.opacity = "1";
            salesGrid.style.transform =
                "translateX(0)";

        });

    }, 150);

    return true;
    }


    /* =========================================================
    GO BACK
    ========================================================= */
    function goBack() {

        document.getElementById("chatSection").style.display = "none";
        document.getElementById("sellerMain").style.display = "flex";
    }

  document.querySelectorAll(".btn-view").forEach(btn => {
    btn.addEventListener("click", function () {

      const buyerId = this.dataset.buyer;
      const orderCode = this.dataset.order;
      const buyerName = this.dataset.buyername;

      // 🔥 SET CHAT HEADER DATA
      document.getElementById("chatTitle").textContent =
        "Order Chat • Buyer: " + buyerName;

      document.getElementById("chatOrderCode").textContent =
        "Order Code: " + orderCode;

      // Optional: reset status
      document.getElementById("orderStatus").textContent =
        "Order in progress...";

      // Switch UI
      document.getElementById("sellerMain").style.display = "none";
      document.getElementById("chatSection").style.display = "flex";

      // Init chat
      initChat(buyerId, orderCode);
    });
  });
  </script>
</body>
</html>