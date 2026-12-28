<?php

session_start();
require_once 'connection.php';
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ob_start();

/* =========================================================
   BUYER DELIVERY DETAILS
========================================================= */

$isLoggedIn = isset($_SESSION['user_id']);
$userId = $isLoggedIn ? (int)$_SESSION['user_id'] : null;

$user = [
    'full_name' => '',
    'phone'     => '',
    'address'   => '',
    'ward'      => 'Not set',
    'county'    => 'Not set'
];

$formattedName = 'Not Provided';
$decodedPhone = 'No Phone';

if ($isLoggedIn) {

    $stmt = $conn->prepare("
        SELECT
            u.full_name,
            u.phone,
            u.address,
            w.name AS ward,
            c.name AS county

        FROM users u

        LEFT JOIN locations w
            ON u.location_id = w.location_id
            AND w.type = 'ward'

        LEFT JOIN locations c
            ON w.parent_id = c.location_id
            AND c.type = 'county'

        WHERE u.user_id = ?
        LIMIT 1
    ");

    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $result = $stmt->get_result();
    $fetchedUser = $result->fetch_assoc();

    if ($fetchedUser) {

        $user = array_merge($user, $fetchedUser);

        $formattedName = !empty($user['full_name'])
            ? ucwords(strtolower($user['full_name']))
            : 'Not Provided';

        $decodedPhone = !empty($user['phone'])
            ? (base64_decode($user['phone'], true) ?: 'No Phone')
            : 'No Phone';
    }

    $stmt->close();
}

$databaseProducts = [];
$databaseSellers = [];

/* =========================================================
   FETCH PUBLIC PRODUCTS WITH THEIR SELLER INFORMATION
========================================================= */

$sql = "
    SELECT
        p.product_id,
        p.user_id,
        p.product_name,
        p.description,
        p.category,
        p.original_price,
        p.selling_price,
        p.stock_quantity,
        p.unit,
        p.image_path,

        u.business_name AS seller_business_name,
        u.profile_image AS seller_profile_image

    FROM productservicesrentals p

    INNER JOIN users u
        ON u.user_id = p.user_id

    WHERE p.is_public = 1

    ORDER BY p.product_id DESC
";

$result = $conn->query($sql);

if ($result) {

    while ($row = $result->fetch_assoc()) {

        $productId = (int)$row['product_id'];

        $sellerName = trim($row['seller_business_name'] ?? '');

        if ($sellerName === '') {
            $sellerName = 'Marketplace Seller';
        }

        $databaseProducts[$productId] = [

            'id'            => $productId,

            'sellerId'      => (int)$row['user_id'],

            'sellerName'    => $sellerName,

            'sellerBusinessName' => $row['seller_business_name'] ?? '',

            'sellerProfileImage' => $row['seller_profile_image'] ?? '',

            'title'         => $row['product_name'],

            'description'   => $row['description'] ?? '',

            'category'      => $row['category'] ?? 'General',

            'price'         => (float)$row['selling_price'],

            'old'           => !empty($row['original_price'])
                                ? (float)$row['original_price']
                                : null,

            'stockQuantity' => (float)($row['stock_quantity'] ?? 0),

            'unit' => $row['unit'] ?? '',

            'image'         => $row['image_path'] ?? '',

            'gallery'       => []

        ];
    }
}


/* =========================================================
   FETCH GALLERY IMAGES FOR PUBLIC PRODUCTS
========================================================= */

if (!empty($databaseProducts)) {

    $productIds = array_keys($databaseProducts);

    $placeholders = implode(',', array_fill(0, count($productIds), '?'));

    $gallerySql = "
        SELECT product_id, image_path

        FROM product_images

        WHERE product_id IN ($placeholders)

        ORDER BY is_primary DESC, display_order ASC, image_id ASC
    ";

    $galleryStmt = $conn->prepare($gallerySql);

    if ($galleryStmt) {

        $types = str_repeat('i', count($productIds));

        $galleryStmt->bind_param($types, ...$productIds);

        $galleryStmt->execute();

        $galleryResult = $galleryStmt->get_result();

        while ($image = $galleryResult->fetch_assoc()) {

            $productId = (int)$image['product_id'];

            $imagePath = $image['image_path'];

            if (
                isset($databaseProducts[$productId]) &&
                !empty($imagePath)
            ) {

                $databaseProducts[$productId]['gallery'][] = $imagePath;

            }
        }

        $galleryStmt->close();
    }
}


/* =========================================================
   MAKE SURE MAIN PRODUCT IMAGE IS INCLUDED
========================================================= */

foreach ($databaseProducts as &$product) {

    if (!empty($product['image'])) {

        if (!in_array($product['image'], $product['gallery'], true)) {

            array_unshift($product['gallery'], $product['image']);

        }

    } elseif (!empty($product['gallery'])) {

        $product['image'] = $product['gallery'][0];

    }
}

unset($product);


/* =========================================================
   FETCH FEATURED SELLERS FROM DATABASE

   following_count:
   Accounts the seller follows.

   followers_count:
   Accounts following the seller.
========================================================= */

$sellersSql = "

    SELECT

        u.user_id,

        u.business_name,

        u.profile_image,

        u.address,

        u.business_type,

        u.business_model,

        (
            SELECT COUNT(*)

            FROM user_followers uf

            WHERE uf.follower_id = u.user_id

        ) AS following_count,

        (
            SELECT COUNT(*)

            FROM user_followers uf

            WHERE uf.followed_id = u.user_id

        ) AS followers_count

    FROM users u

    WHERE EXISTS (

        SELECT 1

        FROM productservicesrentals p

        WHERE p.user_id = u.user_id

        AND p.is_public = 1

    )

    ORDER BY u.user_id DESC

";

$sellersResult = $conn->query($sellersSql);

if ($sellersResult) {

    while ($row = $sellersResult->fetch_assoc()) {

        $shopName = trim($row['business_name'] ?? '');

        if ($shopName === '') {
            $shopName = 'Marketplace Seller';
        }

        $databaseSellers[] = [

            'id' => (int)$row['user_id'],

            'name' => $shopName,

            'profileImage' => $row['profile_image'] ?? '',

            'location' => $row['address'] ?? '',

            'businessType' => $row['business_type'] ?? '',

            'businessModel' => $row['business_model'] ?? '',

            'followingCount' => (int)$row['following_count'],

            'followersCount' => (int)$row['followers_count']

        ];
    }
}


/* =========================================================
   CONVERT DATABASE DATA TO JAVASCRIPT JSON
========================================================= */

$jsonFlags =
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_HEX_AMP |
    JSON_UNESCAPED_SLASHES;

$databaseProductsJson = json_encode(
    array_values($databaseProducts),
    $jsonFlags
);

$databaseSellersJson = json_encode(
    $databaseSellers,
    $jsonFlags
);

if ($databaseProductsJson === false) {
    $databaseProductsJson = '[]';
}

if ($databaseSellersJson === false) {
    $databaseSellersJson = '[]';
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

  <title>Marketplace | Makethub</title>
</head>

<body>
  <div class="container">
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

<!-- HEADER -->
<header class="header-M">

    <div class="header-top">

        <div class="logo">
            <img src="Images/Makethub Logo.png" alt="Makethub Logo" width="40" height="40">
            <p>Makethub <br><span>One Hub, every market!</span></p>
        </div>

        <div class="search-box">
            <span class="search-icon">⌕</span>
            <input id="searchInput" type="search"
                   placeholder="Search products, services, properties...">
            <button class="search-clear" id="clearSearch">✕</button>
        </div>

        <div class="header-actions">
            <a href="/login" class="header-action">
                <i class="fa-solid fa-user-lock"></i>
                Signup / Login
            </a>

            <button class="header-action" onclick="toggleCartBar()">
                <i class="fa-solid fa-cart-arrow-down"></i>
                Cart
                <span class="cart-count" id="cartCount">0</span>
            </button>
        </div>

    </div>

    <!-- MAJOR MARKETPLACE TABS -->
    <div class="main-tabs">

        <button class="main-tab active" data-tab="products">Products
        </button>

        <button class="main-tab" data-tab="services">Services
        </button>

        <button class="main-tab" data-tab="realestate">Real Estate
        </button>

    </div>

    <div class="search-backdrop" id="searchBackdrop">
    <div class="search-panel" role="dialog" aria-label="Search suggestions">
        <div class="search-panel-head"><strong>Explore Makethub</strong><button class="panel-close" id="closeSearchPanel" aria-label="Close">×</button></div>
        <div class="search-panel-section">
        <div class="search-panel-title"><span>RECENT SEARCHES</span><button class="clear-history" id="clearHistory">Clear history</button></div>
        <div class="search-history" id="searchHistory"></div>
        </div>
        <div class="search-panel-section">
        <div class="search-panel-title"><span>POPULAR KEYWORDS</span><span style="font-weight:normal;color:#999">Tap to search</span></div>
        <div class="keyword-list" id="keywordList"></div>
        </div>
        <div class="search-hint">Search products, services, properties and verified shops in one place.</div>
    </div>
    </div>

</header>

<!-- CATEGORY BAR -->
<div class="category-bar">
    <div class="categories" id="categories"></div>
</div>

<!-- MAIN CONTENT -->
<main class="container-M page">

    <!-- PROMO -->
    <section class="section">
        <div class="promo" id="promo">

            <img id="promoImage"
                 src="https://images.unsplash.com/photo-1607082348824-0a96f2a4b9da?auto=format&fit=crop&w=1400&q=85"
                 alt="Marketplace promotion">

            <div class="promo-content">
                <span class="promo-label" id="promoLabel">MAKETHUB DEALS</span>
                <h1 id="promoTitle">Everything you need.<br>All in one place.</h1>
                <p id="promoText">Discover great deals from businesses around you.</p>
                <button class="promo-btn" onclick="scrollToListings()">
                    Explore Now →
                </button>
            </div>

            <div class="promo-dots" id="promoDots">
                <div class="dot active"></div>
                <div class="dot"></div>
                <div class="dot"></div>
            </div>

        </div>
    </section>

    <!-- QUICK LINKS -->
    <section class="section">
        <div class="quick-links" id="quickLinks"></div>
    </section>

    <!-- LISTINGS -->
    <section class="section" id="listingSection">

        <div class="section-heading">
            <h2 id="listingTitle">Discover Products</h2>
            <button class="see-all" onclick="resetCategory()">See all →</button>
        </div>

        <div class="product-grid" id="listingGrid"></div>

    </section>

    <!-- PROMO BANNERS -->
    <section class="section" id="bannerSection">
        <div class="banner-grid" id="bannerGrid"></div>
    </section>

    <section class="section shop-section" id="shopsSection">
        <div class="section-heading"><h2 id="shopsHeading">Featured Shops</h2><button class="see-all" onclick="showAllShops()">See all →</button></div>
        <div class="shop-grid" id="shopGrid"></div>
    </section>

</main>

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
    <div class="card" id="orderProductsContainer"></div>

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

<!-- MOBILE BOTTOM NAVIGATION -->
<nav class="bottom-nav">
    <div class="bottom-nav-inner">

        <button class="nav-item active" onclick="bottomNav('home',this)">
            <i class="fa-solid fa-house"></i>Home
        </button>

        <button class="nav-item" onclick="bottomNav('categories',this)">
            <i class="fa-solid fa-list"></i>Categories
        </button>

        <button class="nav-item" onclick="bottomNav('messages',this)">
            <i class="fa-solid fa-comments"></i>Messages
        </button>

        <button class="nav-item" onclick="bottomNav('cart',this), toggleCartBar()">
            <i class="fa-solid fa-cart-arrow-down"></i>
            Cart
            <span class="cart-count" id="cartCount">0</span>
        </button>

        <a href="/login" class="nav-item" onclick="bottomNav('account',this)">
            <i class="fa-solid fa-user-lock"></i>Signup / Login
        </a>

    </div>
</nav>
    
        <footer class="mplc-footer">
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

  <!-- Notification container -->
  <div id="notification-container"></div>

</div>

  <script src="assets/js/general.js" type="text/javascript" defer></script>
  <script src="assets/js/product-view.js" defer></script>
  <script src="assets/js/cart.js" type="text/javascript" defer></script>
  <script src="assets/js/marketDisplay.js" type="text/javascript" defer></script>
<script>

/* =========================================================
   MAKETHUB FRONTEND DATA
   Replace these sample listings with database/API data later.
========================================================= */
const databaseProducts = <?= $databaseProductsJson ?>;
window.productViewProducts = databaseProducts;

const databaseSellers = <?= $databaseSellersJson ?>;
const marketplace = {

    products: {

        title: "Discover Products",

        searchPlaceholder: "Search products, shops, brands...",

        categories: [
            "All", "Electronics", "Phones", "Fashion",
            "Home & Kitchen", "Beauty", "Shoes",
            "Furniture", "Groceries", "Accessories"
        ],

        quickLinks: [
            ["📱", "Phones"],
            ["👗", "Fashion"],
            ["🏠", "Home"],
            ["🎧", "Electronics"],
            ["👟", "Shoes"]
        ],

        promo: {
            label: "MEGA SAVINGS",
            title: "Shop smarter.<br>Save more.",
            text: "Discover amazing offers from businesses across Kenya.",
            image: "https://images.unsplash.com/photo-1607082348824-0a96f2a4b9da?auto=format&fit=crop&w=1400&q=85"
        },

        banners: [
            {
                title: "Fashion Finds",
                text: "Fresh styles. Great prices.",
                image: "https://images.unsplash.com/photo-1483985988355-763728e1935b?auto=format&fit=crop&w=800&q=80"
            },
            {
                title: "Upgrade Your Home",
                text: "Beautiful essentials for every home.",
                image: "https://images.unsplash.com/photo-1616486338812-3dadae4b4ace?auto=format&fit=crop&w=800&q=80"
            }
        ],

        // PRODUCTS NOW COME FROM MYSQL
        listings: databaseProducts
    },

    // Keep your existing services and realestate sections here.
};

/* =========================================================
   STATE
========================================================= */

let currentTab = "products";
let currentCategory = "All";
let searchQuery = "";
let cart = 0;

let searchHistory=JSON.parse(localStorage.getItem("makethubSearchHistory")||"[]");

const data = () => marketplace[currentTab];
const $=id=>document.getElementById(id);
const money=value=>"KSh "+Number(value).toLocaleString();


/* =========================================================
   PRODUCT STOCK DISPLAY
   MIXED FRACTIONS + DATABASE UNIT FORMATTING
========================================================= */

/*
   Converts decimal quantities into mixed fractions.

   Examples:
   1.25  → 1¼
   1.50  → 1½
   1.75  → 1¾
   2.25  → 2¼
   0.50  → ½

   Fractions without a suitable Unicode character
   are displayed using conventional numerator/denominator.
*/

function formatMixedFraction(value) {

    const quantity = Number(value);

    if (!Number.isFinite(quantity)) return "0";

    // Database stock_quantity supports 2 decimal places.
    const totalHundredths = Math.round(quantity * 100);

    if (totalHundredths <= 0) return "0";

    const whole = Math.floor(totalHundredths / 100);
    const remainder = totalHundredths % 100;

    // Whole number: no fraction needed.
    if (remainder === 0) {
        return whole.toLocaleString();
    }

    // Common Unicode fraction characters.
    const fractionSymbols = {
        "1/2": "½",
        "1/3": "⅓",
        "2/3": "⅔",
        "1/4": "¼",
        "3/4": "¾",
        "1/5": "⅕",
        "2/5": "⅖",
        "3/5": "⅗",
        "4/5": "⅘",
        "1/6": "⅙",
        "5/6": "⅚",
        "1/8": "⅛",
        "3/8": "⅜",
        "5/8": "⅝",
        "7/8": "⅞"
    };

    /*
       Find the closest common fraction.
       Denominators up to 16 are considered.
    */

    let bestNumerator = remainder;
    let bestDenominator = 100;
    let smallestDifference = Infinity;

    for (let denominator = 2; denominator <= 16; denominator++) {

        const numerator = Math.round(
            (remainder / 100) * denominator
        );

        if (numerator <= 0 || numerator >= denominator) {
            continue;
        }

        const difference = Math.abs(
            remainder / 100 - numerator / denominator
        );

        if (difference < smallestDifference) {

            smallestDifference = difference;
            bestNumerator = numerator;
            bestDenominator = denominator;

        }
    }

    let fraction;

    // Use a Unicode fraction when the approximation is sufficiently close.
    if (smallestDifference <= 0.0051) {

        const key = `${bestNumerator}/${bestDenominator}`;

        fraction = fractionSymbols[key] ||
            `${bestNumerator}/${bestDenominator}`;

    } else {

        // Otherwise preserve the exact hundredths.
        let numerator = remainder;
        let denominator = 100;

        function gcd(a, b) {
            return b === 0 ? a : gcd(b, a % b);
        }

        const divisor = gcd(numerator, denominator);

        numerator /= divisor;
        denominator /= divisor;

        fraction = `${numerator}/${denominator}`;

    }

    return whole > 0
        ? `${whole.toLocaleString()}${fraction}`
        : fraction;
}


/*
   Formats units according to the actual database ENUM.
*/

function formatStockUnit(unit, quantity) {

    const normalizedUnit = String(unit || "").trim().toLowerCase();

    if (!normalizedUnit || normalizedUnit === "each") {
        return "";
    }

    // Square metres must remain exactly as stored.
    if (normalizedUnit === "m²") {
        return unit;
    }

    // Singular and plural forms for the database ENUM.
    const pluralUnits = {

        "kg": "Kgs",
        "liter": "Liters",
        "meter": "Meters",
        "inch": "Inches",
        "gram": "Grams",
        "dozen": "Dozens",
        "set": "Sets",
        "plate": "Plates",
        "cup": "Cups",
        "gallon": "Gallons",
        "roll": "Rolls",
        "tone": "Tones"

    };

    if (quantity === 1) {
        return unit;
    }

    return pluralUnits[normalizedUnit] || unit;
}


/*
   Complete stock display:
   - Mixed fractions
   - Correct database units
   - Availability colours
   - Out-of-stock handling
*/

function getStockDisplay(item) {

    const quantity = Number(item.stockQuantity ?? 0);

    if (!Number.isFinite(quantity) || quantity <= 0) {

        return {
            text: "Out of stock",
            color: "#ff3b3b"
        };

    }

    const formattedQuantity = formatMixedFraction(quantity);

    const displayUnit = formatStockUnit(
        item.unit,
        quantity
    );

    return {

        text: formattedQuantity +
            (displayUnit ? " " + displayUnit : "") +
            " available",

        color: quantity > 5 ? "#088000" : "#ffb803"

    };

}

/* =========================================================
   RENDER PAGE
========================================================= */

function renderPage() {

    const current = data();

    document.getElementById("searchInput").placeholder =
        current.searchPlaceholder;

    document.getElementById("listingTitle").textContent =
        current.title;

    renderCategories();
    renderPromo();
    renderQuickLinks();
    renderBanners();
    renderListings();
    renderShops();
    renderSearchPanel();
}

/* L=========================================================
   CATEGORY NAVIGATION
========================================================= */

function renderCategories() {

    const categories = data().categories;

    document.getElementById("categories").innerHTML =
        categories.map(category => `
            <button class="category-chip
                ${currentCategory === category ? 'active' : ''}"
                onclick="selectCategory('${category}')">
                ${category}
            </button>
        `).join("");
}

function selectCategory(category) {

    currentCategory = category;

    renderCategories();
    renderListings();
}

function resetCategory() {

    currentCategory = "All";

    renderCategories();
    renderListings();
}

/* =========================================================
   PROMOTIONAL HERO
========================================================= */

function renderPromo() {

    const promo = data().promo;

    document.getElementById("promoLabel").textContent = promo.label;
    document.getElementById("promoTitle").innerHTML = promo.title;
    document.getElementById("promoText").textContent = promo.text;
    document.getElementById("promoImage").src = promo.image;
}

/* =========================================================
   QUICK LINKS
========================================================= */

function renderQuickLinks() {

    document.getElementById("quickLinks").innerHTML =
        data().quickLinks.map(item => `
            <button class="quick-link"
                onclick="selectCategory('${item[1]}')">
                <span class="emoji">${item[0]}</span>
                <span>${item[1]}</span>
            </button>
        `).join("");
}

/* =========================================================
   PROMO BANNERS
========================================================= */

function renderBanners() {

    document.getElementById("bannerGrid").innerHTML =
        data().banners.map(banner => `
            <div class="small-banner">
                <img src="${banner.image}" alt="${banner.title}">
                <div class="small-banner-content">
                    <h3>${banner.title}</h3>
                    <p>${banner.text}</p>
                </div>
            </div>
        `).join("");
}

/* =========================================================
   LISTINGS
========================================================= */

function renderListings() {

    const listings = data().listings;

    const filtered = listings.filter(item => {

        const categoryMatch =
            currentCategory === "All" ||
            item.category === currentCategory ||
            item.title.toLowerCase().includes(currentCategory.toLowerCase());

        const searchMatch =
            String(item.title || "").toLowerCase().includes(searchQuery) ||
            String(item.category || "").toLowerCase().includes(searchQuery) ||
            String(item.location || "").toLowerCase().includes(searchQuery) ||
            String(item.description || "").toLowerCase().includes(searchQuery);

        return categoryMatch && searchMatch;
    });

    if (filtered.length === 0) {

        if (currentTab === "products") {
            renderProducts([]);
        } else {
            $("listingGrid").innerHTML = `
                <div class="empty-state">
                    <h3>No listings found</h3>
                    <p>Try another search or category.</p>
                </div>
            `;
        }

        return;
    }

    if (currentTab === "products") {
        renderProducts(filtered);
    }

    if (currentTab === "services") {
        renderServices(filtered);
    }

    if (currentTab === "realestate") {
        renderProperties(filtered);
    }
}

/* =========================================================
   PRODUCT CARDS
========================================================= */

function renderProducts(items) {

    // No public products available
    if (!items || items.length === 0) {

        $("listingGrid").innerHTML = `
            <div class="empty-product-card">

                <div class="empty-product-icon">
                    <i class="fa-solid fa-store"></i>
                </div>

                <h3>No Products Available Yet</h3>

                <p>
                    Our marketplace is getting ready.
                    Check back soon to discover products
                    from our sellers.
                </p>

                <span class="empty-product-label">
                    More products coming soon...
                </span>

            </div>
        `;

        return;
    }

    $("listingGrid").innerHTML = items.map(item => {

        const index = marketplace.products.listings.indexOf(item);

        const description = item.description && item.description.trim()
            ? item.description.trim()
            : "No product description available.";

        return `
            <div class="product-card"
                 onclick="openProductView(${index})">

                <div class="product-image">
                    <img src="${item.image || ''}"
                         alt="${item.title || 'Product'}">
                </div>

                <div class="product-info">

                    <div class="product-title">
                        ${description}
                    </div>

                    <div class="product-price">
                        ${money(item.price)}

                        ${item.old
                            ? `<span class="old-price">${money(item.old)}</span>`
                            : ""}
                    </div>

                    <div class="delivery">
                        ${item.stockQuantity > 0
                            ? "In Stock"
                            : "Availability subject to confirmation"}
                    </div>

                </div>

            </div>
        `;

    }).join("");

}

/* =========================================================
   SERVICE CARDS
========================================================= */

function renderServices(items) {

    document.getElementById("listingGrid").innerHTML =
        items.map(item => `
            <div class="service-card">

                <img src="${item.image}" alt="${item.title}">

                <div class="service-icon">🛠️</div>

                <h3>${item.title}</h3>

                <p>${item.description || "Professional service available for booking."}</p>

                <div class="service-price">
                    From KSh ${Number(item.price).toLocaleString()}
                </div>

                <div class="service-rating">
                    ★★★★★ (${item.reviews})
                </div>

                <button class="add-cart"
                    style="margin-top:12px">
                    View Service
                </button>

            </div>
        `).join("");
}

/* =========================================================
   PROPERTY CARDS
========================================================= */

function renderProperties(items) {

    document.getElementById("listingGrid").innerHTML =
        items.map(item => `
            <div class="property-card">

                <div class="property-image">
                    <img src="${item.image}" alt="${item.title}">

                    <span class="property-tag">
                        ${item.category}
                    </span>
                </div>

                <div class="property-info">

                    <h3>${item.title}</h3>

                    <div class="location">
                        📍 ${item.location}
                    </div>

                    <div class="property-price">
                        KSh ${Number(item.price).toLocaleString()}
                        ${item.category === "Short Stay" ? "/ night" :
                          item.category === "Land" ? "" : "/ month"}
                    </div>

                    <div class="property-features">
                        ${item.features}
                    </div>

                    <button class="add-cart"
                        style="margin-top:12px">
                        View Property
                    </button>

                </div>

            </div>
        `).join("");
}


/* =========================================================
   FEATURED SHOPS
   SELLERS ARE FETCHED FROM DATABASE
========================================================= */

const shops = databaseSellers.map(seller => ({

    id: Number(seller.id),

    name: seller.name,

    location: seller.location || "Location not provided",

    profileImage: seller.profileImage || "",

    followingCount: Number(seller.followingCount || 0),

    followersCount: Number(seller.followersCount || 0),

    keywords: [
        seller.businessType,
        seller.businessModel
    ].filter(Boolean).join(" "),

    // Keep the existing sample cover-image concept.
    cover: "",

    // Ratings and reviews remain demonstration values.
    rating: Number((4.5 + Math.random() * 0.5).toFixed(1)),

    reviews: Math.floor(Math.random() * 1100) + 100

}));


/* =========================================================
   FEATURED SHOPS RENDERING
========================================================= */

function escapeHtml(value) {

    return String(value ?? "").replace(/[&<>"']/g, char => ({

        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;"

    })[char]);

}


function renderShops() {

    const shopGrid = document.getElementById("shopGrid");

    const shopsHeading = document.getElementById("shopsHeading");

    if (!shopGrid || !shopsHeading) return;

    const q = searchQuery.toLowerCase().trim();

    const filtered = shops.filter(shop => {

        const haystack = [

            shop.name,
            shop.location,
            shop.keywords

        ].join(" ").toLowerCase();

        return !q || haystack.includes(q);

    });

    shopsHeading.textContent = q

        ? `Shops matching "${searchQuery}"`

        : "Featured Shops";


    if (!filtered.length) {

        shopGrid.innerHTML = `

            <div class="shop-empty">

                <div style="font-size:35px;">🔎</div>

                <h3>No shops found</h3>

                <p>Try another shop name or keyword.</p>

            </div>

        `;

        return;
    }


    shopGrid.innerHTML = filtered.map(shop => {

        const profileImage = shop.profileImage
            ? `
                <img
                    src="${escapeHtml(shop.profileImage)}"
                    alt="${escapeHtml(shop.name)} profile"
                >
            `
            : `
                <i class="fa-solid fa-user"></i>
            `;


        return `

            <article class="shop-card"
                onclick="openShop(${Number(shop.id)})">

                <div class="shop-cover-wrap">

                    <!-- Plain shop background; no external cover image -->
                    <div class="shop-cover"></div>

                    <!-- Seller profile avatar -->
                    <div class="shop-logo">

                        ${profileImage}

                    </div>

                </div>


                <div class="shop-details">

                    <div class="shop-name"
                        title="${escapeHtml(shop.name)}">

                        ${escapeHtml(shop.name)}

                    </div>


                    <div class="shop-location">

                        ${escapeHtml(shop.location)}

                    </div>


                    <div class="shop-folwn">

                        <span>
                            ${shop.followingCount.toLocaleString()}
                        </span>

                        following

                    </div>


                    <div class="shop-folwrs">

                        <span>
                            ${shop.followersCount.toLocaleString()}
                        </span>

                        followers

                    </div>


                    <div class="shop-rating">

                        <span class="shop-stars">★★★★★</span>

                        <strong>${shop.rating.toFixed(1)}</strong>

                        <span class="shop-rating-count">

                            (${Number(shop.reviews).toLocaleString()})

                        </span>

                    </div>


                    <div class="shop-view">

                        Visit Store →

                    </div>

                </div>

            </article>

        `;

    }).join("");

}


/* =========================================================
   VISIT SELLER STORE
========================================================= */

function openShop(sellerId) {

    if (!sellerId) return;

    window.location.href =
        "marketDisplay.php?seller=" + encodeURIComponent(sellerId);

}

function showAllShops(){searchQuery="";$("searchInput").value="";$("clearSearch").style.display="none";renderShops();$("shopsSection").scrollIntoView({behavior:"smooth"})}

/* =========================================================
   SEARCH
========================================================= */

document.getElementById("searchInput")
    .addEventListener("input", function() {

        searchQuery = this.value.toLowerCase().trim();

        document.getElementById("clearSearch").style.display =
            searchQuery ? "block" : "none";

        renderListings();
    });

document.getElementById("clearSearch")
    .addEventListener("click", function() {

        document.getElementById("searchInput").value = "";

        searchQuery = "";

        this.style.display = "none";

        renderListings();
    });



/* =========================================================
   TAB SWITCHING
========================================================= */

function setTab(tab, button) {

    document.querySelectorAll(".main-tab").forEach(t => {
        t.classList.remove("active");
    });

    if (button) {
        button.classList.add("active");
    }

    currentTab = tab;
    currentCategory = "All";
    searchQuery = "";

    $("searchInput").value = "";
    $("clearSearch").style.display = "none";

    closeSearchPanel();
    renderPage();
}

document.querySelectorAll(".main-tab").forEach(button => {
    button.addEventListener("click", () => {
        setTab(button.dataset.tab, button);
    });
});


/* =========================================================
   SEARCH BACKDROP
========================================================= */

function openSearchPanel() {
    $("searchBackdrop").classList.add("show");
    renderSearchPanel();
}

function closeSearchPanel() {
    $("searchBackdrop").classList.remove("show");
}

// Open search suggestions when input receives focus
$("searchInput").addEventListener("focus", openSearchPanel);


/* =========================================================
   SEARCH FILTERING
========================================================= */

$("searchInput").addEventListener("input", function () {

    searchQuery = this.value.toLowerCase().trim();

    $("clearSearch").style.display =
        searchQuery ? "block" : "none";

    // Filter products, services, properties and shops
    renderListings();
    renderShops();

    // Update suggestions
    renderSearchPanel();
});


/* =========================================================
   CLEAR SEARCH
========================================================= */

$("clearSearch").addEventListener("click", function () {

    $("searchInput").value = "";
    searchQuery = "";

    this.style.display = "none";

    renderListings();
    renderShops();

    $("searchInput").focus();
});


/* =========================================================
   SEARCH KEYBOARD CONTROLS
========================================================= */

$("searchInput").addEventListener("keydown", function (e) {

    if (e.key === "Enter") {

        saveSearch(this.value);
        closeSearchPanel();
        this.blur();

    }

    if (e.key === "Escape") {
        closeSearchPanel();
    }

});


/* =========================================================
   CLOSE SEARCH BACKDROP
========================================================= */

$("closeSearchPanel").addEventListener("click", closeSearchPanel);

$("searchBackdrop").addEventListener("click", function (e) {

    if (e.target === this) {
        closeSearchPanel();
    }

});


/* =========================================================
   SEARCH HISTORY
========================================================= */

function saveSearch(value) {

    const term = value.trim();

    if (!term) return;

    searchHistory = [
        term,
        ...searchHistory.filter(
            x => x.toLowerCase() !== term.toLowerCase()
        )
    ].slice(0, 8);

    localStorage.setItem(
        "makethubSearchHistory",
        JSON.stringify(searchHistory)
    );

    renderSearchPanel();
}


function removeHistory(term) {

    searchHistory = searchHistory.filter(x => x !== term);

    localStorage.setItem(
        "makethubSearchHistory",
        JSON.stringify(searchHistory)
    );

    renderSearchPanel();
}


$("clearHistory").addEventListener("click", function () {

    searchHistory = [];

    localStorage.removeItem("makethubSearchHistory");

    renderSearchPanel();

});


/* =========================================================
   SEARCH PANEL CONTENT
========================================================= */

function renderSearchPanel() {

    $("searchHistory").innerHTML = searchHistory.length

        ? searchHistory.map(term => `
            <button class="history-chip"
                onclick="applySearch('${term.replace(/'/g, "\\'")}')">

                ◷ ${term}

                <span class="history-x"
                    onclick="event.stopPropagation();removeHistory('${term.replace(/'/g, "\\'")}')">
                    ×
                </span>

            </button>
        `).join("")

        : '<span class="search-empty">Your recent searches will appear here.</span>';


    const dynamic = [
        ...data().categories.filter(x => x !== "All"),
        ...shops.map(s => s.name),
        ...data().listings.map(x => x.category)
    ];

    const keywords = [...new Set(dynamic)].filter(Boolean).slice(0, 12);

    $("keywordList").innerHTML = keywords.map(word => `
        <button class="keyword-chip"
            onclick="applySearch('${word.replace(/'/g, "\\'")}')">
            ${word}
        </button>
    `).join("");

}


/* =========================================================
   APPLY SEARCH KEYWORD
========================================================= */

function applySearch(term) {

    $("searchInput").value = term;

    searchQuery = term.toLowerCase().trim();

    $("clearSearch").style.display = "block";

    saveSearch(term);

    renderShops();
    renderListings();

    closeSearchPanel();

}

function removeHistory(term){searchHistory=searchHistory.filter(x=>x!==term);localStorage.setItem("makethubSearchHistory",JSON.stringify(searchHistory));renderSearchPanel()}
$("clearHistory").addEventListener("click",()=>{searchHistory=[];localStorage.removeItem("makethubSearchHistory");renderSearchPanel()});


/* =========================================================
   BOTTOM NAV
========================================================= */

function bottomNav(name, button) {

    document.querySelectorAll(".nav-item")
        .forEach(item => item.classList.remove("active"));

    button.classList.add("active");

    if (name === "home") {
        window.scrollTo({ top: 0, behavior: "smooth" });
    }

    if (name === "categories") {
        document.querySelector(".category-bar")
            .scrollIntoView({ behavior: "smooth" });
    }
}

/* =========================================================
   SCROLL TO LISTINGS
========================================================= */

function scrollToListings() {

    document.getElementById("listingSection")
        .scrollIntoView({ behavior: "smooth" });
}

/* =========================================================
   INITIALIZE
========================================================= */

renderPage();

window.addEventListener("resize", updateThumbnailRail);
$("productThumbnails").addEventListener("scroll", updateThumbnailRail, {passive:true});

</script>

</body>
</html>