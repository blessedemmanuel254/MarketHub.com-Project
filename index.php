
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

                    <div class="quantity-control">

                        <button onclick="changeViewQuantity(-1)">−</button>

                        <input type="number"
                               id="viewQuantity"
                               value="1"
                               min="1"
                               max="99">

                        <button onclick="changeViewQuantity(1)">+</button>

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

                    <div class="seller-avatar">M</div>

                    <div class="seller-description">

                        <strong id="viewSellerName">Marketplace Seller</strong>

                        <span>Makethub Marketplace</span>

                    </div>

                    <button onclick="showToast('Seller profile coming soon')">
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

        listings: [
            {
                title: "Premium Wireless Bluetooth Headphones",
                price: 2499,
                old: 3999,
                category: "Electronics",
                delivery: "Local",
                image: "https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Modern Women's Handbag",
                price: 1499,
                old: 2500,
                category: "Fashion",
                delivery: "Local",
                image: "https://images.unsplash.com/photo-1584917865442-de89df76afd3?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Smart Watch Series",
                price: 2199,
                old: 3500,
                category: "Electronics",
                delivery: "Local",
                image: "https://images.unsplash.com/photo-1523275335684-37898b6baf30?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Casual Men's Sneakers",
                price: 2800,
                old: 4200,
                category: "Shoes",
                delivery: "Local",
                image: "https://images.unsplash.com/photo-1542291026-7eec264c27ff?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Elegant Home Decor",
                price: 1800,
                old: 2400,
                category: "Home & Kitchen",
                delivery: "Local",
                image: "https://images.unsplash.com/photo-1616486338812-3dadae4b4ace?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Travel Backpack",
                price: 1250,
                old: 2000,
                category: "Accessories",
                delivery: "Local",
                image: "https://images.unsplash.com/photo-1553062407-98eeb64c6a62?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Skincare Essentials",
                price: 999,
                old: 1500,
                category: "Beauty",
                delivery: "Local",
                image: "https://images.unsplash.com/photo-1608248543803-ba4f8c70ae0b?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Wireless Earbuds",
                price: 1599,
                old: 2500,
                category: "Electronics",
                delivery: "Local",
                image: "https://images.unsplash.com/photo-1606220945770-b5b6c2c55bf1?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Kitchen Storage Set",
                price: 1400,
                old: 2100,
                category: "Home & Kitchen",
                delivery: "Local",
                image: "https://images.unsplash.com/photo-1556911220-e15b29be8c8f?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "3-Tier High Quality Carbon Steel Dish Rack – Durable, Rust-Resistant, Large Capacity Kitchen Organizer With Drain Board – Ideal For Plates, Cups & Utensils – Space-Saving Design",
                price: 2999,
                old: 4500,
                category: "Accessories",
                delivery: "Local",
                image: "https://images.unsplash.com/photo-1524805444758-089113d48a6d?auto=format&fit=crop&w=600&q=80"
            }
        ]
    },

    services: {

        title: "Discover Services",

        searchPlaceholder: "Find professionals, services...",

        categories: [
            "All", "Beauty", "Repairs", "Cleaning",
            "Photography", "Design", "Education",
            "Transport", "Events", "Technology"
        ],

        quickLinks: [
            ["💇", "Beauty"],
            ["🔧", "Repairs"],
            ["📸", "Photography"],
            ["🧹", "Cleaning"],
            ["💻", "Technology"]
        ],

        promo: {
            label: "FIND THE RIGHT PROFESSIONAL",
            title: "Services made<br>simple.",
            text: "Connect with skilled professionals near you.",
            image: "https://images.unsplash.com/photo-1521737711867-e3b97375f902?auto=format&fit=crop&w=1400&q=85"
        },

        banners: [
            {
                title: "Hire a Professional",
                text: "Reliable services near you.",
                image: "https://images.unsplash.com/photo-1521737711867-e3b97375f902?auto=format&fit=crop&w=800&q=80"
            },
            {
                title: "Grow Your Business",
                text: "Showcase your skills on Makethub.",
                image: "https://images.unsplash.com/photo-1556761175-b413da4baf72?auto=format&fit=crop&w=800&q=80"
            }
        ],

        listings: [
            {
                title: "Professional Photography",
                price: 3500,
                category: "Photography",
                description: "Events, portraits and product photography.",
                image: "https://images.unsplash.com/photo-1516035069371-29a1b244cc32?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Graphic Design Services",
                price: 500,
                category: "Design",
                description: "Posters, branding and social media designs.",
                image: "https://images.unsplash.com/photo-1626785774573-4b799315345d?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Home Cleaning",
                price: 1500,
                category: "Cleaning",
                description: "Professional home and office cleaning.",
                image: "https://images.unsplash.com/photo-1581578731548-c64695cc6952?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Salon & Beauty Services",
                price: 800,
                category: "Beauty",
                description: "Beauty, hair styling and grooming.",
                image: "https://images.unsplash.com/photo-1560066984-138dadb4c035?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Computer Repair",
                price: 1000,
                category: "Technology",
                description: "Computer maintenance and troubleshooting.",
                image: "https://images.unsplash.com/photo-1581092921461-eab62e97a780?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Plumbing Services",
                price: 1200,
                category: "Repairs",
                description: "Installation and plumbing repairs.",
                image: "https://images.unsplash.com/photo-1607472586893-edb57bdc0e39?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Private Tutoring",
                price: 500,
                category: "Education",
                description: "Professional tutoring for students.",
                image: "https://images.unsplash.com/photo-1509062522246-3755977927d7?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Event Decoration",
                price: 5000,
                category: "Events",
                description: "Decor for celebrations and events.",
                image: "https://images.unsplash.com/photo-1519225421980-715cb0215aed?auto=format&fit=crop&w=600&q=80"
            }
        ]
    },

    realestate: {

        title: "Discover Properties",

        searchPlaceholder: "Search houses, land, apartments...",

        categories: [
            "All", "Rentals", "Houses", "Apartments",
            "Land", "Commercial", "Bedsitters", "Short Stay"
        ],

        quickLinks: [
            ["🏠", "Houses"],
            ["🏢", "Apartments"],
            ["🌍", "Land"],
            ["🔑", "Rentals"],
            ["🏬", "Commercial"]
        ],

        promo: {
            label: "FIND YOUR PLACE",
            title: "Your next home<br>starts here.",
            text: "Explore property listings from across Kenya.",
            image: "https://images.unsplash.com/photo-1600585154340-be6161a56a0c?auto=format&fit=crop&w=1400&q=85"
        },

        banners: [
            {
                title: "Find Your Dream Home",
                text: "Explore properties for sale.",
                image: "https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=800&q=80"
            },
            {
                title: "Property for Rent",
                text: "Discover available spaces.",
                image: "https://images.unsplash.com/photo-1600566753086-00f18fb6b3ea?auto=format&fit=crop&w=800&q=80"
            }
        ],

        listings: [
            {
                title: "Modern 2 Bedroom Apartment",
                price: 35000,
                category: "Apartments",
                location: "Kilifi",
                features: "2 Bedrooms · 2 Baths · Parking",
                image: "https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Beautiful Family Home",
                price: 65000,
                category: "Houses",
                location: "Mombasa",
                features: "3 Bedrooms · 2 Baths · Garden",
                image: "https://images.unsplash.com/photo-1564013799919-ab600027ffc6?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Prime Residential Plot",
                price: 1200000,
                category: "Land",
                location: "Kilifi County",
                features: "50 × 100 · Ready Title · Road Access",
                image: "https://images.unsplash.com/photo-1500382017468-9049fed747ef?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Furnished Airbnb Apartment",
                price: 4500,
                category: "Short Stay",
                location: "Nyali, Mombasa",
                features: "1 Bedroom · WiFi · Pool",
                image: "https://images.unsplash.com/photo-1613490493576-7tmfmy1b212?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Affordable Bedsitter",
                price: 8000,
                category: "Bedsitters",
                location: "Mtwapa",
                features: "Single Room · Water · Security",
                image: "https://images.unsplash.com/photo-1522708323590-d24dbb6b0267?auto=format&fit=crop&w=600&q=80"
            },
            {
                title: "Commercial Shop Space",
                price: 20000,
                category: "Commercial",
                location: "Kilifi Town",
                features: "Roadside · High Foot Traffic",
                image: "https://images.unsplash.com/photo-1604719312566-8912e9c8a213?auto=format&fit=crop&w=600&q=80"
            }
        ]
    }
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
            item.title.toLowerCase().includes(searchQuery) ||
            item.category.toLowerCase().includes(searchQuery) ||
            (item.location &&
             item.location.toLowerCase().includes(searchQuery)) ||
            (item.description &&
             item.description.toLowerCase().includes(searchQuery));

        return categoryMatch && searchMatch;
    });

    if (!filtered.length) {

        document.getElementById("listingGrid").innerHTML = `
            <div class="empty">
                <div>🔎</div>
                <h3>No listings found</h3>
                <p>Try another search or category.</p>
            </div>
        `;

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


function renderProducts(items){

 $("listingGrid").innerHTML=items.map(item=>{

  const discount=item.old
      ?Math.round((1-item.price/item.old)*100):0;

  const index=marketplace.products.listings.indexOf(item);

  return `

   <div class="product-card"
        onclick="openProductView(${index})">

    <div class="product-image">

     <img src="${item.image}" alt="${item.title}">

    </div>

    <div class="product-info">

     <div class="product-title">${item.title}</div>

     <div class="product-price">

      ${money(item.price)}

      ${item.old?`<span class="old-price">${money(item.old)}</span>`:""}

     </div>

    <div class="delivery">
        ${item.delivery || "Available"} . <span>Sokoni ward</span>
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


/* Shop profile data. Add your actual seller/shop records here. */
const shops=[
 {name:"Super Fashions",location:"Sokoni Ward, Kilifi",rating:4.8,reviews:1135,cover:"https://images.unsplash.com/photo-1441986300917-64674bd600d8?auto=format&fit=crop&w=700&q=80",logo:"https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=150&q=80",keywords:"electronics phones laptops gadgets"},
 {name:"Kwa Cheif Electronics",location:"Malindi Town, Kilifi",rating:4.8,reviews:1135,cover:"https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=700&q=80",logo:"https://images.unsplash.com/photo-1490481651871-ab68de25d43d?auto=format&fit=crop&w=150&q=80",keywords:"fashion clothing boutique"},
 {name:"Muthoni Shop",location:"Kilifi North, Kilifi",rating:4.8,reviews:1135,cover:"https://images.unsplash.com/photo-1513519245088-0e12902e5a38?auto=format&fit=crop&w=700&q=80",logo:"https://images.unsplash.com/photo-1490312278390-ab64016e0aa9?auto=format&fit=crop&w=150&q=80",keywords:"crafts gifts handmade decor"},
 {name:"Opulence Outlet",location:"Pwani University area, Kilifi",rating:4.8,reviews:1135,cover:"https://images.unsplash.com/photo-1441986300917-64674bd600d8?auto=format&fit=crop&w=700&q=80",logo:"https://images.unsplash.com/photo-1602143407151-7111542de6e8?auto=format&fit=crop&w=150&q=80",keywords:"beauty groceries lifestyle outlet"},
 {name:"Coastal Home Store",location:"Kilifi, Kenya",rating:4.7,reviews:284,cover:"https://images.unsplash.com/photo-1616486338812-3dadae4b4ace?auto=format&fit=crop&w=700&q=80",logo:"https://images.unsplash.com/photo-1616486029423-aaa4789e8c9a?auto=format&fit=crop&w=150&q=80",keywords:"home furniture kitchen decor"},
 {name:"Urban Steps",location:"Mombasa, Kenya",rating:4.6,reviews:192,cover:"https://images.unsplash.com/photo-1542291026-7eec264c27ff?auto=format&fit=crop&w=700&q=80",logo:"https://images.unsplash.com/photo-1542291026-7eec264c27ff?auto=format&fit=crop&w=150&q=80",keywords:"shoes sneakers footwear"}
];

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

    shopGrid.innerHTML = filtered.map(shop => `

        <article class="shop-card"
            onclick="openShop('${shop.name.replace(/'/g, "\\'")}')">

            <div class="shop-cover-wrap">

                <img class="shop-cover"
                    src="${shop.cover}"
                    alt="${shop.name} cover">

                <img class="shop-logo"
                    src="${shop.logo}"
                    alt="${shop.name} logo">

            </div>

            <div class="shop-details">

                <div class="shop-name" title="${shop.name}">
                    ${shop.name}
                </div>

                <div class="shop-location">
                    ${shop.location}
                </div>

                <div class="shop-folwn">
                    <span>12</span> following
                </div>

                <div class="shop-folwrs">
                    <span>43</span> followers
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

    `).join("");
}
function showAllShops(){searchQuery="";$("searchInput").value="";$("clearSearch").style.display="none";renderShops();$("shopsSection").scrollIntoView({behavior:"smooth"})}
function openShop(name){showToast(name+" store selected");}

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

const productDetails = {

    "Premium Wireless Bluetooth Headphones": {

        seller: "Tech Haven Electronics",

        images: [
            "https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=1000&q=90",
            "https://images.unsplash.com/photo-1546435770-a3e426bf472b?auto=format&fit=crop&w=1000&q=90",
            "https://images.unsplash.com/photo-1484704849700-f032a568e944?auto=format&fit=crop&w=1000&q=90"
        ],

        videos: [],

        colors: [
            {name:"Black",value:"#171717"},
            {name:"White",value:"#f5f5f5"},
            {name:"Blue",value:"#315caa"}
        ],

        sizes: [],

        variations: [
            {
                name:"Connectivity",
                values:["Bluetooth","Wired"]
            }
        ],

        description:
            "Enjoy your music with these premium wireless headphones. Designed for comfortable everyday listening.",

        specifications: {
            "Product type":"Wireless Headphones",
            "Connectivity":"Bluetooth",
            "Usage":"Music and calls",
            "Category":"Electronics",
            "Availability":"Contact seller for confirmation"
        }
    }

};

function getProductDetails(item) {

    return productDetails[item.title] || {

        seller:"Makethub Seller",

        images:item.gallery || [item.image],

        videos:item.videos || [],

        colors:item.colors || [],

        sizes:item.sizes || [],

        variations:item.variations || [],

        description:item.description ||
            "Contact the seller for additional product information.",

        specifications:item.specifications || {
            "Product":item.title,
            "Category":item.category || "General",
            "Availability":"Contact seller for confirmation"
        }

    };
}

/* OPEN PRODUCT VIEW */

function openProductView(index) {

    const item = marketplace.products.listings[index];

    if (!item) return;

    activeProduct = item;

    const details = getProductDetails(item);

    activeProductImages = details.images || [item.image];

    activeImageIndex = 0;

    selectedProductVariants = {};

    viewQuantity = 1;

    $("viewQuantity").value = 1;

    $("productView").classList.add("active");

    document.body.style.overflow = "hidden";

    $("viewProductTitle").textContent = item.title;

    $("viewProductPrice").textContent = money(item.price);

    $("viewOldPrice").textContent =
        item.old ? money(item.old) : "";

    $("viewDiscount").textContent =
        item.old
        ? Math.round((1-item.price/item.old)*100)+"% OFF"
        : "";

    $("viewSellerName").textContent = details.seller;

    $("viewStockText").textContent =
        item.stockQuantity !== undefined
        ? item.stockQuantity > 0
            ? item.stockQuantity+" available"
            : "Currently out of stock"
        : "Confirm availability with seller";

    $("productBreadcrumb").textContent =
        "Home / Products / "+(item.category || "General");

    renderProductGallery(details);

    renderProductVariants(details);

    updateViewTotal();

    showProductTab("description");

    renderRelatedProducts(item);

}

/* CLOSE PRODUCT VIEW */

function closeProductView() {

    $("productView").classList.remove("active");

    document.body.style.overflow = "";

    resetProductZoom();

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

/* QUANTITY */

function changeViewQuantity(amount) {

    viewQuantity = Math.max(
        1,
        Math.min(99,viewQuantity+amount)
    );

    $("viewQuantity").value = viewQuantity;

    updateViewTotal();

}

$("viewQuantity").addEventListener("input",function(){

    viewQuantity = Math.max(
        1,
        Math.min(99,parseInt(this.value)||1)
    );

    this.value = viewQuantity;

    updateViewTotal();

});

function updateViewTotal() {

    if (!activeProduct) return;

    $("viewTotalPrice").textContent =
        money(activeProduct.price*viewQuantity);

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

                <div class="product-title">${item.title}</div>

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