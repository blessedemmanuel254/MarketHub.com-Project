/* =========================================================
  PRODUCT VIEW HELPERS
  Independent of index.php and marketDisplay.php
========================================================= */

/* =========================================
  PRODUCT VIEW ELEMENT SELECTOR
========================================= */

const getProductViewElement = (id) => {
  return document.getElementById(id);
};

function productViewMoney(value) {

  const amount = Number(value) || 0;

  return "KSh " + amount.toLocaleString("en-KE", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
  });

}


function productViewFormatMixedFraction(value) {

  const quantity = Number(value);

  if (!Number.isFinite(quantity)) return "0";

  const totalHundredths = Math.round(quantity * 100);

  if (totalHundredths <= 0) return "0";

  const whole = Math.floor(totalHundredths / 100);
  const remainder = totalHundredths % 100;

  if (remainder === 0) {
      return whole.toLocaleString();
  }

  const symbols = {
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

  let bestNumerator = remainder;
  let bestDenominator = 100;
  let smallestDifference = Infinity;

  for (let denominator = 2; denominator <= 16; denominator++) {

      const numerator = Math.round(
          (remainder / 100) * denominator
      );

      if (numerator <= 0 || numerator >= denominator) continue;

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

  if (smallestDifference <= 0.0051) {

      const key = `${bestNumerator}/${bestDenominator}`;

      fraction = symbols[key] ||
          `${bestNumerator}/${bestDenominator}`;

  } else {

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


function productViewFormatStockUnit(unit, quantity) {

  const normalizedUnit = String(unit || "").trim().toLowerCase();

  if (!normalizedUnit || normalizedUnit === "each") {
      return "";
  }

  if (normalizedUnit === "m²") {
      return unit;
  }

  const pluralUnits = {
      kg: "Kgs",
      liter: "Liters",
      meter: "Meters",
      inch: "Inches",
      gram: "Grams",
      dozen: "Dozens",
      set: "Sets",
      plate: "Plates",
      cup: "Cups",
      gallon: "Gallons",
      roll: "Rolls",
      tone: "Tones"
  };

  if (quantity === 1) {
      return unit;
  }

  return pluralUnits[normalizedUnit] || unit;
}


function productViewGetStockDisplay(item) {

  const quantity = Number(item.stockQuantity ?? 0);

  if (!Number.isFinite(quantity) || quantity <= 0) {

      return {
          text: "Out of stock",
          color: "#ff3b3b"
      };
  }

  const formattedQuantity =
      productViewFormatMixedFraction(quantity);

  const displayUnit = productViewFormatStockUnit(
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

            "Selling Price": productViewMoney(item.price),

            "Availability": productViewGetStockDisplay(item).text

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

  const item = window.productViewProducts[index];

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

  getProductViewElement("productView").classList.add("active");
  clearTimeout(headerTimer);
  document.querySelector(".topSection")?.classList.remove("show");

  document.body.style.overflow = "hidden";

  getProductViewElement("viewProductTitle").textContent =
  item.description || item.title;

  getProductViewElement("viewProductPrice").textContent = productViewMoney(item.price);

  const hasOriginalPrice =
      item.old !== null &&
      item.old !== undefined &&
      item.old !== "" &&
      Number(item.old) > Number(item.price);

  getProductViewElement("viewOldPrice").textContent =
      hasOriginalPrice ? productViewMoney(item.old) : "";

  getProductViewElement("viewDiscount").textContent =
      hasOriginalPrice
          ? Math.round((1 - Number(item.price) / Number(item.old)) * 100) + "% OFF"
          : "";

  /* Hide the original price and discount when unavailable */
  getProductViewElement("viewOldPrice").style.display =
      hasOriginalPrice ? "" : "none";

  getProductViewElement("viewDiscount").style.display =
      hasOriginalPrice ? "" : "none";

  /* =========================================
  ACTUAL SELLER INFORMATION
  ========================================= */

  const sellerName = details.seller || "Marketplace Seller";

  getProductViewElement("viewSellerName").textContent = sellerName;

  const sellerAvatar = getProductViewElement("viewSellerAvatar");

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

  const stockDisplay = productViewGetStockDisplay(item);

  const stockText = getProductViewElement("viewStockText");

  stockText.textContent = stockDisplay.text;

  stockText.style.color = stockDisplay.color;

  // Update the stock indicator colour
  const stockIndicator = document.querySelector(".stock-indicator");

  if (stockIndicator) {

      stockIndicator.style.backgroundColor = stockDisplay.color;

  }

  getProductViewElement("productBreadcrumb").textContent =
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

    window.location.href =
        "marketDisplay.php?seller=" +
        encodeURIComponent(activeProduct.sellerId);

}


/* CLOSE PRODUCT VIEW */

function closeProductView() {

    if (!getProductViewElement("productView").classList.contains("active")) return;

    getProductViewElement("productView").classList.remove("active");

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
    const thumbnails = getProductViewElement("productThumbnails");
    const media = [
        ...(details.images || []).filter(Boolean).map(src => ({type:"image",src})),
        ...(details.videos || []).filter(Boolean).map(src => ({type:"video",src}))
    ];

    window.productGalleryMedia = media;
    activeImageIndex = 0;

    if (!media.length) {
        thumbnails.innerHTML = "";
        getProductViewElement("productImageStage").innerHTML = '<div class="gallery-no-media">No product image available</div>';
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
        getProductViewElement("productImageStage").innerHTML = `
            <img id="mainProductImage" src="${selected.src}" alt="Product image" draggable="false">
            <div class="product-zoom-lens" id="productZoomLens"></div>
        `;
        initializeProductZoom();
    } else {
        getProductViewElement("productImageStage").innerHTML = `
            <video controls autoplay playsinline
                style="width:100%;height:100%;object-fit:contain;background:#111">
                <source src="${selected.src}" type="video/mp4">
                Your browser does not support video.
            </video>`;
        getProductViewElement("productZoomPreview").style.display = "none";
    }

    document.querySelectorAll(".product-thumbnail").forEach((thumb,i) => {
        thumb.classList.toggle("active",i===index);
    });

    updateGalleryNavigation();
    updateThumbnailRail();

    // Keep the selected thumbnail visible when the rail is scrollable.
    const activeThumb = thumbnailsElement()?.children[index];
    if (activeThumb && window.matchMedia("(min-width: 851px)").matches) {
        const rail = getProductViewElement("productThumbnails");
        const top = activeThumb.offsetTop;
        const bottom = top + activeThumb.offsetHeight;
        if (top < rail.scrollTop) rail.scrollTo({top,behavior:"smooth"});
        else if (bottom > rail.scrollTop + rail.clientHeight) {
            rail.scrollTo({top:bottom-rail.clientHeight,behavior:"smooth"});
        }
    }
}

function thumbnailsElement() {
    return getProductViewElement("productThumbnails");
}

function updateGalleryNavigation() {
    const count = (window.productGalleryMedia || []).length;
    const hasMultiple = count > 1;
    ["galleryPrev","galleryNext"].forEach(id => {
        const button = getProductViewElement(id);
        if (!button) return;
        button.classList.toggle("is-hidden",!hasMultiple);
        button.setAttribute("aria-hidden",String(!hasMultiple));
        button.tabIndex = hasMultiple ? 0 : -1;
    });
}

function updateThumbnailRail() {
    const rail = getProductViewElement("productThumbnails");
    const up = getProductViewElement("thumbnailRailUp");
    const down = getProductViewElement("thumbnailRailDown");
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
    const rail = getProductViewElement("productThumbnails");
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
    const stage = getProductViewElement("productImageStage");
    const image = getProductViewElement("mainProductImage");
    const lens = getProductViewElement("productZoomLens");
    const preview = getProductViewElement("productZoomPreview");

    if (!stage || !image || !lens || !preview) return;

    // Magnification is a desktop pointer interaction; mobile uses the arrows.
    const finePointer = window.matchMedia("(hover: hover) and (pointer: fine)").matches;
    if (!finePointer) return;

    const magnification = 3;
    const lensSize = 154;
    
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
    const stage = getProductViewElement("productImageStage");
    const preview = getProductViewElement("productZoomPreview");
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

    const container = getProductViewElement("productVariants");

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
        getProductViewElement("selectedColorName").textContent =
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

    getProductViewElement("selectedColorName").textContent = color.name;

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

    return productViewFormatMixedFraction(value);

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

  const quantityCalc = document.getElementById("quantityCalc");
  const quantityInput = document.getElementById("viewQuantity");

  if (!quantityCalc || !quantityInput) {
      console.error("Quantity calculator elements are missing.");
      return;
  }

  const measurement = isMeasurementProduct(product);

  quantityMode = measurement ? "measurement" : "each";

  quantityCalc.classList.toggle("measurement-mode", measurement);
  quantityCalc.classList.toggle("each-mode", !measurement);

  quantityInput.min = measurement ? "0.25" : "1";

  quantityInput.placeholder = measurement ? "1½" : "1";
}


/* ---------------------------------------------------------
  DISPLAY CURRENT QUANTITY
--------------------------------------------------------- */

function renderViewQuantity() {

  const quantityInput = document.getElementById("viewQuantity");

  if (!quantityInput) return;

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

document.addEventListener("change", function(e) {

    if (e.target.id !== "viewQuantity") return;

    let parsedQuantity = parseQuantity(e.target.value);

    if (!Number.isFinite(parsedQuantity)) {
        renderViewQuantity();
        return;
    }

    const minimum = quantityMode === "measurement" ? 0.25 : 1;

    const stock = Number(activeProduct?.stockQuantity ?? 0);

    const maximum = quantityMode === "each"
        ? Math.floor(stock)
        : Math.floor(stock * 100) / 100;

    if (maximum < minimum) {

        viewQuantity = 0;

        renderViewQuantity();
        updateViewTotal();

        return;
    }

    parsedQuantity = Math.max(minimum, parsedQuantity);
    parsedQuantity = Math.min(maximum, parsedQuantity);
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

    getProductViewElement("viewTotalPrice").textContent = productViewMoney(total);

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

    getProductViewElement("productTabContent").innerHTML = html;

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

    const productId = Number(activeProduct.id);
    const quantity = Number(viewQuantity);
    const stock = Number(activeProduct.stockQuantity ?? 0);

    if (
        !Number.isInteger(productId) ||
        productId <= 0 ||
        !Number.isFinite(quantity) ||
        quantity <= 0
    ) {
        showNotification(
            "Invalid product or quantity.",
            3000,
            "warning"
        );
        return;
    }

    if (quantity > stock) {
        showNotification(
            "Requested quantity exceeds available stock.",
            3000,
            "warning"
        );
        return;
    }

  const formData = new URLSearchParams();

  formData.append("action", "add_to_cart");
  formData.append("product_id", productId);
  formData.append("quantity", quantity);

  fetch("marketDisplay.php", {
      method: "POST",
      headers: {
          "Content-Type": "application/x-www-form-urlencoded"
      },
      body: formData.toString()
  })
  .then(res => res.json())
  .then(data => {

      if (!data.success) {
          showNotification(
              data.error || "Unable to add product to cart.",
              3000,
              "warning"
          );
          return;
      }

      if (typeof loadCart === "function") {
          loadCart();
      }

      showNotification(
          "Product added to your cart successfully!",
          3000,
          "success"
      );

  })
  .catch(error => {

      console.error("Add to cart error:", error);

      showNotification(
          "Network error. Please try again.",
          3000,
          "error"
      );

  });
}

/* BUY NOW */

function viewBuyNow() {

    if (!activeProduct) {
        showNotification("Please select a product.", 3000, "warning");
        return;
    }

    const productId = Number(activeProduct.id);
    const quantity = Number(viewQuantity);
    const price = Number(activeProduct.price);
    const stock = Number(activeProduct.stockQuantity ?? 0);

    if (!Number.isInteger(productId) || productId <= 0) {
        showNotification("Invalid product.", 3000, "warning");
        return;
    }

    if (!Number.isFinite(quantity) || quantity <= 0 || quantity > stock) {
        showNotification("Please select a valid quantity.", 3000, "warning");
        return;
    }

    if (!Number.isFinite(price) || price <= 0) {
        showNotification("Invalid product price.", 3000, "warning");
        return;
    }

    if (typeof buyNow !== "function") {
        console.error("Marketplace buyNow() function is unavailable.");
        showNotification("Checkout is temporarily unavailable.", 3000, "error");
        return;
    }

    // Adapt the selected product to the button-data interface
    // expected by the marketplace buyNow() function.
    const trigger = document.createElement("button");

    trigger.dataset.id = String(productId);
    trigger.dataset.name = activeProduct.description || activeProduct.title || "Product";
    trigger.dataset.price = String(price);
    trigger.dataset.image = activeProduct.image || "";
    trigger.dataset.quantity = String(quantity);

    buyNow(trigger);
}

/* RELATED PRODUCTS */

function renderRelatedProducts(current) {

  const related = (window.productViewProducts || [])
      .filter(item => item !== current)
      .slice(0, 5);

  getProductViewElement("relatedProductsGrid").innerHTML = related.map(item=>`

      <div class="product-card"
            onclick="openProductView(${window.productViewProducts.indexOf(item)})">

          <div class="product-image">

              <img src="${item.image}" alt="${item.title}">

          </div>

          <div class="product-info">

              <div class="product-title">${item.description}</div>

              <div class="product-price">${productViewMoney(item.price)}</div>

          </div>

      </div>

  `).join("");

}

/* PRODUCT VIEW FAVORITE */

function toggleProductViewFavorite() {

  getProductViewElement("viewFavorite").classList.toggle("active");

  getProductViewElement("viewFavorite").textContent =
      getProductViewElement("viewFavorite").classList.contains("active")
      ? "♥" : "♡";

}