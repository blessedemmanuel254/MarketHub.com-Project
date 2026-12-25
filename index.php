<?php

session_start();
require_once 'connection.php';
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ob_start();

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
            <a href="/login" class="header-action" onclick="showToast('Your account')">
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

<div class="toast" id="toast"></div>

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

      <div class="order-container">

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
          <div class="card">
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

  <script src="assets/js/general.js" type="text/javascript" defer></script>
  <script src="assets/js/cart.js" type="text/javascript" defer></script>
  <script src="assets/js/marketDisplay.js" type="text/javascript" defer></script>
<script>

/* =========================================================
   MAKETHUB FRONTEND DATA
   Replace these sample listings with database/API data later.
========================================================= */
const databaseProducts = <?= $databaseProductsJson ?>;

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
                    style="margin-top:12px"
                    onclick="showToast('Service selected: ${item.title}')">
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
                        style="margin-top:12px"
                        onclick="showToast('Property selected')">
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
   TOAST
========================================================= */

let toastTimeout;

function showToast(message) {

    const toast = document.getElementById("toast");

    toast.textContent = message;
    toast.classList.add("show");

    clearTimeout(toastTimeout);

    toastTimeout = setTimeout(() => {
        toast.classList.remove("show");
    }, 2200);
}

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

    if (name === "cart") {
        showToast("Cart: " + cart + " items");
    }

    if (name === "messages") {
        showToast("Messages");
    }

    if (name === "account") {
        showToast("Account");
    }
}

/* =========================================================
   SCROLL TO LISTINGS
========================================================= */

function scrollToListings() {

    document.getElementById("listingSection")
        .scrollIntoView({ behavior: "smooth" });
}

/* =========================================
   MAKETHUB PRODUCT VIEW ENGINE
========================================= */

let activeProduct = null;
let activeProductImages = [];
let activeImageIndex = 0;
let selectedProductVariants = {};
let selectedProductTab = "description";
let viewQuantity = 1;

/*
 Add detailed product information here.
 In production, these properties should come
 from your PHP/database product records.
*/

function getProductDetails(item) {

    return {

        seller: item.sellerName || "Marketplace Seller",

        sellerProfileImage: item.sellerProfileImage || "",

        images: item.gallery && item.gallery.length
            ? item.gallery
            : (item.image ? [item.image] : []),

        videos: [],

        colors: [],

        sizes: [],

        variations: [],

        description: item.description ||
            "Contact the seller for additional product information.",

        specifications: {

            "Product": item.title,

            "Category": item.category || "General",

            "Selling Price": money(item.price),

            "Availability": getStockDisplay(item).text

        }

    };

}

/* =========================================================
   PRODUCT VIEW BROWSER / PHONE BACK NAVIGATION
========================================================= */

let productViewHistoryActive = false;

/*
   Register a temporary history entry when the product
   view opens. This allows Back to close the product view.
*/

function registerProductViewHistory() {

    if (productViewHistoryActive) return;

    history.pushState(
        { makethubProductView: true },
        '',
        location.href
    );

    productViewHistoryActive = true;
}


/*
   Detect browser Back and Android phone Back navigation.
*/

window.addEventListener('popstate', function () {

    // Product view is open: close it instead of leaving.
    if ($("productView").classList.contains("active")) {

        productViewHistoryActive = false;

        closeProductView();

    }

});

/* OPEN PRODUCT VIEW */

function openProductView(index) {

    const item = databaseProducts[index];

    if (!item) return;
    // Register Back navigation for the product view
    registerProductViewHistory();

    activeProduct = item;

    const details = getProductDetails(item);

    activeProductImages = details.images || [item.image];

    activeImageIndex = 0;

    selectedProductVariants = {};

    viewQuantity = 1;

    // Detect whether this product is Each or Measurement.
    setQuantityMode(item);

    // Display the initial quantity.
    renderViewQuantity();

    $("productView").classList.add("active");

    document.body.style.overflow = "hidden";

    $("viewProductTitle").textContent =
    item.description || item.title;

    $("viewProductPrice").textContent = money(item.price);

    const hasOriginalPrice =
        item.old !== null &&
        item.old !== undefined &&
        item.old !== "" &&
        Number(item.old) > Number(item.price);

    $("viewOldPrice").textContent =
        hasOriginalPrice ? money(item.old) : "";

    $("viewDiscount").textContent =
        hasOriginalPrice
            ? Math.round((1 - Number(item.price) / Number(item.old)) * 100) + "% OFF"
            : "";

    /* Hide the original price and discount when unavailable */
    $("viewOldPrice").style.display =
        hasOriginalPrice ? "" : "none";

    $("viewDiscount").style.display =
        hasOriginalPrice ? "" : "none";

    /* =========================================
    ACTUAL SELLER INFORMATION
    ========================================= */

    const sellerName = details.seller || "Marketplace Seller";

    $("viewSellerName").textContent = sellerName;

    const sellerAvatar = $("viewSellerAvatar");

    const sellerImage = details.sellerProfileImage || "";

    if (sellerImage.trim() !== "") {

        sellerAvatar.innerHTML = `
            <img
                src="${escapeHtml(sellerImage)}"
                alt="${escapeHtml(sellerName)} profile picture"
                onerror="
                    this.parentElement.innerHTML =
                    '<i class=&quot;fa-solid fa-user&quot;></i>';
                "
            >
        `;

    } else {

        sellerAvatar.innerHTML = `
            <i class="fa-solid fa-user"></i>
        `;

    }

    /* =========================================
    PRODUCT STOCK AND AVAILABILITY
    ========================================= */

    const stockDisplay = getStockDisplay(item);

    const stockText = $("viewStockText");

    stockText.textContent = stockDisplay.text;

    stockText.style.color = stockDisplay.color;

    // Update the stock indicator colour
    const stockIndicator = document.querySelector(".stock-indicator");

    if (stockIndicator) {

        stockIndicator.style.backgroundColor = stockDisplay.color;

    }

    $("productBreadcrumb").textContent =
        "Home / Products / "+(item.category || "General");

    renderProductGallery(details);

    renderProductVariants(details);

    updateViewTotal();

    showProductTab("description");

    renderRelatedProducts(item);

}


/* =========================================================
   VISIT CURRENT PRODUCT SELLER
========================================================= */

function visitCurrentSeller() {

    if (!activeProduct || !activeProduct.sellerId) {

        showToast("Seller information unavailable");

        return;
    }

    window.location.href =
        "marketDisplay.php?seller=" +
        encodeURIComponent(activeProduct.sellerId);

}


/* CLOSE PRODUCT VIEW */

function closeProductView() {

    if (!$("productView").classList.contains("active")) return;

    $("productView").classList.remove("active");

    document.body.style.overflow = "";

    resetProductZoom();

    // If closed using the X button, remove the temporary
    // history entry without navigating away from the page.
    if (productViewHistoryActive) {

        productViewHistoryActive = false;

        history.back();

    }

}
/* GALLERY */

function renderProductGallery(details) {
    const thumbnails = $("productThumbnails");
    const media = [
        ...(details.images || []).filter(Boolean).map(src => ({type:"image",src})),
        ...(details.videos || []).filter(Boolean).map(src => ({type:"video",src}))
    ];

    window.productGalleryMedia = media;
    activeImageIndex = 0;

    if (!media.length) {
        thumbnails.innerHTML = "";
        $("productImageStage").innerHTML = '<div class="gallery-no-media">No product image available</div>';
        updateGalleryNavigation();
        updateThumbnailRail();
        return;
    }

    thumbnails.innerHTML = media.map((item,index)=>`
        <button type="button"
            class="product-thumbnail ${index===0?"active":""} ${item.type==="video"?"video-thumb":""}"
            onclick="selectGalleryMedia(${index})"
            onmouseenter="selectGalleryMedia(${index})"
            aria-label="Show product media ${index+1}">
            <img src="${item.type==="image" ? item.src : 'https://images.unsplash.com/photo-1492691527719-9d1e07e534b4?auto=format&fit=crop&w=150&q=80'}"
                 alt="Product thumbnail ${index+1}">
        </button>
    `).join("");

    selectGalleryMedia(0);
    updateThumbnailRail();
}

function selectGalleryMedia(index) {
    const media = window.productGalleryMedia || [];
    if (!media[index]) return;

    activeImageIndex = index;
    const selected = media[index];
    resetProductZoom();

    if (selected.type === "image") {
        $("productImageStage").innerHTML = `
            <img id="mainProductImage" src="${selected.src}" alt="Product image" draggable="false">
            <div class="product-zoom-lens" id="productZoomLens"></div>
        `;
        initializeProductZoom();
    } else {
        $("productImageStage").innerHTML = `
            <video controls autoplay playsinline
                style="width:100%;height:100%;object-fit:contain;background:#111">
                <source src="${selected.src}" type="video/mp4">
                Your browser does not support video.
            </video>`;
        $("productZoomPreview").style.display = "none";
    }

    document.querySelectorAll(".product-thumbnail").forEach((thumb,i) => {
        thumb.classList.toggle("active",i===index);
    });

    updateGalleryNavigation();
    updateThumbnailRail();

    // Keep the selected thumbnail visible when the rail is scrollable.
    const activeThumb = thumbnailsElement()?.children[index];
    if (activeThumb && window.matchMedia("(min-width: 851px)").matches) {
        const rail = $("productThumbnails");
        const top = activeThumb.offsetTop;
        const bottom = top + activeThumb.offsetHeight;
        if (top < rail.scrollTop) rail.scrollTo({top,behavior:"smooth"});
        else if (bottom > rail.scrollTop + rail.clientHeight) {
            rail.scrollTo({top:bottom-rail.clientHeight,behavior:"smooth"});
        }
    }
}

function thumbnailsElement() {
    return $("productThumbnails");
}

function updateGalleryNavigation() {
    const count = (window.productGalleryMedia || []).length;
    const hasMultiple = count > 1;
    ["galleryPrev","galleryNext"].forEach(id => {
        const button = $(id);
        if (!button) return;
        button.classList.toggle("is-hidden",!hasMultiple);
        button.setAttribute("aria-hidden",String(!hasMultiple));
        button.tabIndex = hasMultiple ? 0 : -1;
    });
}

function updateThumbnailRail() {
    const rail = $("productThumbnails");
    const up = $("thumbnailRailUp");
    const down = $("thumbnailRailDown");
    if (!rail || !up || !down) return;

    const canScroll = rail.scrollHeight > rail.clientHeight + 2;
    const atTop = rail.scrollTop <= 2;
    const atBottom = rail.scrollTop + rail.clientHeight >= rail.scrollHeight - 2;

    up.classList.toggle("is-visible",canScroll && !atTop);
    down.classList.toggle("is-visible",canScroll && !atBottom);
    up.disabled = !canScroll || atTop;
    down.disabled = !canScroll || atBottom;
}

function scrollProductThumbnails(direction) {
    const rail = $("productThumbnails");
    if (!rail) return;
    rail.scrollBy({top:direction * Math.max(120,rail.clientHeight * 0.72),behavior:"smooth"});
    window.setTimeout(updateThumbnailRail,220);
}

function changeProductImage(direction) {
    const media = window.productGalleryMedia || [];
    if (media.length <= 1) return;

    let next = activeImageIndex + direction;
    if (next < 0) next = media.length-1;
    if (next >= media.length) next = 0;
    selectGalleryMedia(next);
}

/* HOVER MAGNIFIER */
function initializeProductZoom() {
    const stage = $("productImageStage");
    const image = $("mainProductImage");
    const lens = $("productZoomLens");
    const preview = $("productZoomPreview");

    if (!stage || !image || !lens || !preview) return;

    // Magnification is a desktop pointer interaction; mobile uses the arrows.
    const finePointer = window.matchMedia("(hover: hover) and (pointer: fine)").matches;
    if (!finePointer) return;

    const magnification = 2.6;
    const lensSize = 112;

    function moveLens(event) {
        const rect = stage.getBoundingClientRect();
        const x = Math.max(0,Math.min(rect.width,event.clientX-rect.left));
        const y = Math.max(0,Math.min(rect.height,event.clientY-rect.top));
        const half = lensSize/2;
        const left = Math.max(0,Math.min(rect.width-lensSize,x-half));
        const top = Math.max(0,Math.min(rect.height-lensSize,y-half));

        lens.style.width = lensSize+"px";
        lens.style.height = lensSize+"px";
        lens.style.left = left+"px";
        lens.style.top = top+"px";
        lens.style.display = "block";

        const imageRect = image.getBoundingClientRect();
        const imageX = Math.max(0,Math.min(imageRect.width,x));
        const imageY = Math.max(0,Math.min(imageRect.height,y));
        const sourceX = imageX / imageRect.width * image.naturalWidth;
        const sourceY = imageY / imageRect.height * image.naturalHeight;

        preview.style.display = "block";
        preview.style.backgroundImage = `url("${image.src}")`;
        preview.style.backgroundSize =
            `${image.naturalWidth*magnification}px ${image.naturalHeight*magnification}px`;
        preview.style.backgroundPosition =
            `${-(sourceX*magnification - preview.clientWidth/2)}px ${-(sourceY*magnification - preview.clientHeight/2)}px`;
    }

    stage.onmouseenter = () => {
        stage.classList.add("magnifying");
        preview.style.display = "block";
    };
    stage.onmousemove = moveLens;
    stage.onmouseleave = () => {
        stage.classList.remove("magnifying");
        lens.style.display = "none";
        preview.style.display = "none";
    };
}

function resetProductZoom() {
    const stage = $("productImageStage");
    const preview = $("productZoomPreview");
    if (stage) {
        stage.classList.remove("zoomed","magnifying");
        stage.onmouseenter = null;
        stage.onmousemove = null;
        stage.onmouseleave = null;
    }
    if (preview) preview.style.display = "none";
}

/* PRODUCT VARIATIONS */

function renderProductVariants(details) {

    const container = $("productVariants");

    let html = "";

    if (details.colors && details.colors.length) {

        html += `
            <div class="view-option-section">

                <div class="view-option-title">
                    Colour: <span id="selectedColorName"></span>
                </div>

                <div class="variant-options">

                    ${details.colors.map((color,index)=>`

                        <button class="color-option ${index===0?"selected":""}"
                            title="${color.name}"
                            onclick="selectProductColor(${index})">

                            <span style="background:${color.value}"></span>

                        </button>

                    `).join("")}

                </div>

            </div>
        `;

        selectedProductVariants.color = details.colors[0].name;

    }

    if (details.sizes && details.sizes.length) {

        html += `
            <div class="view-option-section">

                <div class="view-option-title">Select size</div>

                <div class="variant-options">

                    ${details.sizes.map((size,index)=>`

                        <button class="variant-option ${index===0?"selected":""}"
                            onclick="selectProductOption(this,'size','${size}')">

                            ${size}

                        </button>

                    `).join("")}

                </div>

            </div>
        `;

        selectedProductVariants.size = details.sizes[0];

    }

    (details.variations || []).forEach(variation=>{

        html += `
            <div class="view-option-section">

                <div class="view-option-title">
                    ${variation.name}
                </div>

                <div class="variant-options">

                    ${variation.values.map((value,index)=>`

                        <button class="variant-option ${index===0?"selected":""}"
                            onclick="selectProductOption(this,'${variation.name}','${value}')">

                            ${value}

                        </button>

                    `).join("")}

                </div>

            </div>
        `;

        selectedProductVariants[variation.name] =
            variation.values[0];

    });

    container.innerHTML = html;

    if (details.colors.length) {
        $("selectedColorName").textContent =
            details.colors[0].name;
    }

}

function selectProductColor(index) {

    const details = getProductDetails(activeProduct);

    const color = details.colors[index];

    if (!color) return;

    selectedProductVariants.color = color.name;

    document.querySelectorAll(".color-option").forEach((button,i)=>{
        button.classList.toggle("selected",i===index);
    });

    $("selectedColorName").textContent = color.name;

}

function selectProductOption(button,name,value) {

    const parent = button.parentElement;

    parent.querySelectorAll(".variant-option").forEach(option=>{
        option.classList.remove("selected");
    });

    button.classList.add("selected");

    selectedProductVariants[name] = value;

}

/* =========================================================
   QUANTITY CALCULATOR
   EACH + MEASUREMENT PRODUCTS
========================================================= */

let quantityMode = "each";

const quantityCalc = $("quantityCalc");
const quantityInput = $("viewQuantity");


/* ---------------------------------------------------------
   DETECT PRODUCT UNIT
--------------------------------------------------------- */

function isMeasurementProduct(product) {

    const unit = String(product?.unit || "")
        .trim()
        .toLowerCase();

    return unit !== "" && unit !== "each";

}


/* ---------------------------------------------------------
   FORMAT QUANTITY AS MIXED FRACTIONS
--------------------------------------------------------- */

function formatQuantity(value) {

    return formatMixedFraction(value);

}


/* ---------------------------------------------------------
   CONVERT MIXED FRACTIONS TO NUMBERS
--------------------------------------------------------- */

function parseQuantity(value) {

    value = String(value).trim();

    if (!value) return NaN;

    const fractions = {
        "¼": 0.25,
        "½": 0.5,
        "¾": 0.75,
        "⅓": 1 / 3,
        "⅔": 2 / 3,
        "⅛": 0.125,
        "⅜": 0.375,
        "⅝": 0.625,
        "⅞": 0.875
    };

    // Handle standalone fractions.
    if (fractions[value] !== undefined) {
        return fractions[value];
    }

    // Handle mixed fractions e.g. 1½ or 2¼.
    const mixedMatch = value.match(/^(\d+)\s*([¼½¾⅓⅔⅛⅜⅝⅞])$/);

    if (mixedMatch) {

        return Number(mixedMatch[1]) +
            fractions[mixedMatch[2]];

    }

    // Allow ordinary numeric input.
    const number = Number(value);

    return Number.isFinite(number) ? number : NaN;

}


/* ---------------------------------------------------------
   INITIALIZE QUANTITY MODE
--------------------------------------------------------- */

function setQuantityMode(product) {

    const measurement = isMeasurementProduct(product);

    quantityMode = measurement ? "measurement" : "each";

    quantityCalc.classList.toggle(
        "measurement-mode",
        measurement
    );

    quantityCalc.classList.toggle(
        "each-mode",
        !measurement
    );

    quantityInput.min = measurement ? "0.25" : "1";

    quantityInput.placeholder = measurement
        ? "1½"
        : "1";

}


/* ---------------------------------------------------------
   DISPLAY CURRENT QUANTITY
--------------------------------------------------------- */

function renderViewQuantity() {

    quantityInput.value = quantityMode === "measurement"
        ? formatQuantity(viewQuantity)
        : String(Math.round(viewQuantity));

}

/* ---------------------------------------------------------
   CHANGE QUANTITY
--------------------------------------------------------- */

function changeViewQuantity(amount) {

    if (!activeProduct || !Number.isFinite(amount)) return;

    const stock = Number(activeProduct.stockQuantity ?? 0);

    const minimum = quantityMode === "measurement" ? 0.25 : 1;

    // Each products must use whole numbers.
    const maximum = quantityMode === "each"
        ? Math.floor(stock)
        : Math.floor(stock * 100) / 100;

    if (maximum < minimum) {
        showToast("This product is out of stock");
        return;
    }

    let nextQuantity = viewQuantity + amount;

    nextQuantity = Math.max(minimum, nextQuantity);
    nextQuantity = Math.min(maximum, nextQuantity);
    nextQuantity = Math.min(99, nextQuantity);

    viewQuantity = quantityMode === "each"
        ? Math.round(nextQuantity)
        : Math.round(nextQuantity * 100) / 100;

    renderViewQuantity();
    updateViewTotal();
}

/* ---------------------------------------------------------
   FRACTION AND WHOLE NUMBER BUTTONS
--------------------------------------------------------- */

// Use document-level delegation so clicks are still detected
// even if another script interferes with the calculator element.
document.addEventListener("click", function(e) {

    const button = e.target.closest(
        "#quantityCalc .adjust-btn"
    );

    if (!button) return;

    e.preventDefault();

    const amount = parseFloat(button.dataset.value);

    if (!Number.isFinite(amount)) return;

    // Each products cannot use fractional adjustments.
    if (
        quantityMode === "each" &&
        !Number.isInteger(amount)
    ) {
        return;
    }

    changeViewQuantity(amount);

}, true);


/* ---------------------------------------------------------
   MANUAL QUANTITY INPUT
--------------------------------------------------------- */

quantityInput.addEventListener("change", function() {

    let parsedQuantity = parseQuantity(this.value);

    if (!Number.isFinite(parsedQuantity)) {

        renderViewQuantity();

        return;

    }

    const minimum = quantityMode === "measurement"
        ? 0.25
        : 1;

    const stock = Number(activeProduct?.stockQuantity ?? 0);

    const maximum = quantityMode === "each"
        ? Math.floor(stock)
        : Math.floor(stock * 100) / 100;

    if (maximum < minimum) {
        showToast("This product is out of stock");
        viewQuantity = 0;
        renderViewQuantity();
        updateViewTotal();
        return;
    }

    if (parsedQuantity > maximum) {
        parsedQuantity = maximum;
        showToast("Only " + formatQuantity(maximum) + " available in stock");
    }

    parsedQuantity = Math.max(minimum, parsedQuantity);
    parsedQuantity = Math.min(99, parsedQuantity);

    if (quantityMode === "each") {

        parsedQuantity = Math.round(parsedQuantity);

    }

    viewQuantity = Math.round(parsedQuantity * 100) / 100;

    renderViewQuantity();

    updateViewTotal();

});


/* ---------------------------------------------------------
   UPDATE ESTIMATED TOTAL
--------------------------------------------------------- */

function updateViewTotal() {

    if (!activeProduct) return;

    const total = Number(activeProduct.price) * viewQuantity;

    $("viewTotalPrice").textContent = money(total);

}

/* PRODUCT TABS */

function showProductTab(tab,button) {

    selectedProductTab = tab;

    document.querySelectorAll(".product-info-tab").forEach(item=>{
        item.classList.remove("active");
    });

    if (button) {

        button.classList.add("active");

    } else {

        document.querySelectorAll(".product-info-tab")[0]
            .classList.add("active");

    }

    const details = getProductDetails(activeProduct);

    let html = "";

    if (tab==="description") {

        html = `
            <h3>Product description</h3>
            <p>${details.description}</p>
        `;

    }

    if (tab==="specifications") {

        html = `
            <h3>Product specifications</h3>

            <div class="specification-list">

                ${Object.entries(details.specifications).map(([key,value])=>`

                    <div class="specification-row">
                        <span>${key}</span>
                        <span>${value}</span>
                    </div>

                `).join("")}

            </div>
        `;

    }

    if (tab==="reviews") {

        html = `
            <h3>Customer reviews</h3>

            <p>Customer reviews and verified purchase feedback
            will appear here.</p>
        `;

    }

    $("productTabContent").innerHTML = html;

    if (button) {

        button.parentElement.querySelectorAll("button").forEach(btn=>{
            btn.classList.remove("active");
        });

        button.classList.add("active");

    }

}

/* ADD TO CART */

function viewAddToCart() {

    if (!activeProduct) return;

    const product = activeProduct;

    const stock = Number(product.stockQuantity ?? 0);

    if (stock <= 0) {
        showToast("This product is out of stock");
        return;
    }

    if (viewQuantity > stock) {
        showToast(
            "Only " + formatQuantity(stock) + " available in stock"
        );
        return;
    }

    const details = getProductDetails(product);

    const cartItem = {

        product:product.title,

        price:product.price,

        quantity:viewQuantity,

        image:product.image,

        variants:{...selectedProductVariants}

    };

    let savedCart = JSON.parse(
        localStorage.getItem("makethubCart") || "[]"
    );

    savedCart.push(cartItem);

    localStorage.setItem(
        "makethubCart",
        JSON.stringify(savedCart)
    );

    cart += viewQuantity;

    $("cartCount").textContent = cart;

    $("cartCount").style.display = "block";

    showToast("Product added to your cart");

}

/* BUY NOW */

function viewBuyNow() {

    if (!activeProduct) return;

    viewAddToCart();

    /*
      Connect this URL to your actual Makethub checkout page.
      Update it when your checkout route is ready.
    */

    const checkoutURL = "checkout.php";

    window.location.href = checkoutURL;

}

/* RELATED PRODUCTS */

function renderRelatedProducts(current) {

    const related = marketplace.products.listings
        .filter(item=>item!==current)
        .slice(0,5);

    $("relatedProductsGrid").innerHTML = related.map(item=>`

        <div class="product-card"
             onclick="openProductView(${marketplace.products.listings.indexOf(item)})">

            <div class="product-image">

                <img src="${item.image}" alt="${item.title}">

            </div>

            <div class="product-info">

                <div class="product-title">${item.description}</div>

                <div class="product-price">${money(item.price)}</div>

            </div>

        </div>

    `).join("");

}

/* PRODUCT VIEW FAVORITE */

function toggleProductViewFavorite() {

    $("viewFavorite").classList.toggle("active");

    $("viewFavorite").textContent =
        $("viewFavorite").classList.contains("active")
        ? "♥" : "♡";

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