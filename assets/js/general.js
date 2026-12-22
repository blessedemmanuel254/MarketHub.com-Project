console.log("General JS loaded");

function toggleWhatsAppChat() {
  var box = document.getElementById("whatsapp-chat-box");
  var overlay = document.getElementById("overlay");
  box.style.display = box.style.display === "block" ? "none" : "block";
  overlay.classList.toggle("active");
}

function togglePaymentOption() {
  hideBatteryAlertPopup();
  var box = document.getElementById("paymentContainer");
  var payOverlay = document.getElementById("payOverlay");

  if (!box || !payOverlay) return;

  box.style.display =
      box.style.display === "flex" ? "none" : "flex";

  payOverlay.classList.toggle("active");
}

/* =========================================================
   MAKETHUB MPESA BATTERY RECHARGE
========================================================= */

document.addEventListener("DOMContentLoaded", function () {

    const paymentForm = document.getElementById("paymentContainer");

    if (!paymentForm) return;

    /* =====================================================
       ELEMENTS
    ===================================================== */

    const autoPyDiv = paymentForm.querySelector(".autoPyDiv");

    const mnulPyDiv = paymentForm.querySelector(".mnulPyDiv");

    const mpesaContainer = paymentForm.querySelector(".radio-container.mpesa");

    const sendNumberBox = paymentForm.querySelector(".send-number-box");

    const alternativePhone = document.getElementById("alternativeMpesaNumber");

    const registeredPhone = document.getElementById("registeredMpesaNumber");

    const continueButton = document.getElementById("btrPayBtn");

    const switchNumberButton = document.getElementById("antrNoTxt");

    const manualButton = paymentForm.querySelector(".mnulPay-btn");

    const successPrompt = document.getElementById("stkSuccessPrompt");

    const manualAmount = document.getElementById("manualAmount");

    const transactionCode = document.getElementById("manualTransactionCode");

    const sendCodeButton = document.getElementById("trCSndBtn");

    const manualPaidButton = document.getElementById("manualPaidBtn");

    const goBackButton = document.getElementById("manualGoBack");

    const copyTillButton = document.getElementById("copyTillButton");

    /* =====================================================
       PAYMENT STATE
    ===================================================== */

    let usingAlternativeNumber = false;

    let rechargeAmount = 0;

    let registeredNumberLoaded = false;

    /* =====================================================
       LOAD REGISTERED PHONE AND ACCURATE AMOUNT
    ===================================================== */

    function loadPaymentDetails() {

        const body = new URLSearchParams();

        body.append("action", "details");

        fetch("/rechargeBattery", {

            method: "POST",

            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },

            body: body.toString()

        })

        .then(response => response.json())

        .then(data => {

            if (!data.success) {

                registeredPhone.textContent =
                    data.message || "Unable to load registered number.";

                manualAmount.textContent = "Unavailable";

                return;
            }

            // Display registered phone
            registeredPhone.textContent = data.phone;

            registeredNumberLoaded = true;

            // Store accurate server-calculated amount
            rechargeAmount = Number(data.amount);

            // Display amount in manual payment instructions
            manualAmount.textContent =
                "KES " + rechargeAmount.toLocaleString("en-KE", {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 2
                });

        })

        .catch(error => {

            console.error("Payment details error:", error);

            registeredPhone.textContent = "Unable to load number.";

            manualAmount.textContent = "Unable to load amount.";

        });

    }

    loadPaymentDetails();

    /* =====================================================
       SWITCH BETWEEN REGISTERED AND ALTERNATIVE NUMBER
    ===================================================== */

    function togglePhoneSelection() {

        usingAlternativeNumber = !usingAlternativeNumber;

        successPrompt.style.display = "none";

        if (usingAlternativeNumber) {

            // Hide registered number selection
            mpesaContainer.style.display = "none";

            // Show alternative phone input
            sendNumberBox.style.display = "flex";

            alternativePhone.required = true;

            alternativePhone.focus();

            // Change button ID
            switchNumberButton.id = "antrOwnNoTxt";

            // Change icon and text immediately
            switchNumberButton.innerHTML = `
                <i class="fa-solid fa-house-flood-water-circle-arrow-right"></i>
                Use your registered number
            `;

        } else {

            // Restore registered number selection
            mpesaContainer.style.display = "flex";

            // Hide alternative phone input
            sendNumberBox.style.display = "none";

            alternativePhone.required = false;

            alternativePhone.value = "";

            // Restore original button ID
            switchNumberButton.id = "antrNoTxt";

            // Restore original icon and text
            switchNumberButton.innerHTML = `
                <i class="fa-solid fa-mobile-screen-button"></i>
                Pay with another number
            `;

        }

    }

    switchNumberButton.addEventListener("click", togglePhoneSelection);

    /* =====================================================
       SWITCH BETWEEN AUTOMATIC AND MANUAL PAYMENT
    ===================================================== */
    function showManualPayment() {

        autoPyDiv.style.display = "none";

        mnulPyDiv.style.display = "flex";

        successPrompt.style.display = "none";

        // Reset manual confirmation controls
        const codeBox = paymentForm.querySelector(".send-code-box");

        codeBox.style.display = "none";

        manualPaidButton.disabled = false;

        manualPaidButton.textContent = "I have paid 🎉";

        loadPaymentDetails();
    }

    function showAutomaticPayment() {

        mnulPyDiv.style.display = "none";

        autoPyDiv.style.display = "flex";

        // Restore default registered-number selection
        if (usingAlternativeNumber) {

            togglePhoneSelection();

        }

    }

    manualButton.addEventListener("click", showManualPayment);

    goBackButton.addEventListener("click", showAutomaticPayment);

    /* =====================================================
       CONTINUE - AUTOMATIC MPESA PAYMENT
    ===================================================== */

    paymentForm.addEventListener("submit", function (e) {

        e.preventDefault();

        const selectedPayment =
            paymentForm.querySelector('input[name="payment"]:checked');

        if (!selectedPayment) {

            alert("Please select MPESA to continue.");

            return;
        }

        if (selectedPayment.value !== "mpesa") {

            alert("This payment method is not currently available.");

            return;
        }

        if (!registeredNumberLoaded && !usingAlternativeNumber) {

            alert("Unable to load your registered M-Pesa number. Please try again.");

            return;
        }

        let selectedPhone = "";

        if (usingAlternativeNumber) {

            selectedPhone = alternativePhone.value.trim();

            if (!selectedPhone) {

                alert("Please enter the alternative M-Pesa number.");

                alternativePhone.focus();

                return;
            }

        }

        /* ---------------------------------------------
           DISABLE CONTINUE BUTTON
        --------------------------------------------- */

        continueButton.disabled = true;

        continueButton.textContent = "Processing...";

        successPrompt.style.display = "none";

        /* ---------------------------------------------
           SEND REQUEST TO PHP
        --------------------------------------------- */

        const body = new URLSearchParams();

        body.append("action", "stk");

        body.append("payment", "mpesa");

        if (usingAlternativeNumber) {

            body.append("phone", selectedPhone);

        }

        fetch("/rechargeBattery", {

            method: "POST",

            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },

            body: body.toString()

        })

        .then(async response => {

            const rawText = await response.text();

            console.log("PHP RESPONSE:", rawText);

            if (!response.ok) {

                throw new Error("Server error: " + response.status);

            }

            try {

                return JSON.parse(rawText);

            } catch (error) {

                throw new Error("Invalid PHP JSON response.");

            }

        })

        .then(data => {

            if (data.success) {

                // Use the amount returned by PHP
                const amount = Number(data.amount);

                // Display exact success prompt
                successPrompt.textContent =
                    `Prompt sent for amount : KES ${amount.toLocaleString("en-KE", {
                        minimumFractionDigits: 0,
                        maximumFractionDigits: 2
                    })}. Please check your phone for STK Menu...`;

                successPrompt.style.display = "block";

                // Refresh accurate manual payment amount
                rechargeAmount = amount;

                manualAmount.textContent =
                    "KES " + amount.toLocaleString("en-KE");

            } else {

                alert(
                    data.message || "Unable to initiate M-Pesa payment."
                );

            }

        })

        .catch(error => {

            console.error("Recharge error:", error);

            alert(
                "Recharge request failed.\n\n" + error.message
            );

        })

        .finally(() => {

            continueButton.disabled = false;

            continueButton.textContent = "Continue";

        });

    });

    /* =====================================================
       COPY TILL NUMBER
    ===================================================== */

    function copyTill() {

        const tillNumber =
            document.getElementById("tillNumber").textContent.trim();

        navigator.clipboard.writeText(tillNumber)

        .then(() => {

            const original = copyTillButton.innerHTML;

            copyTillButton.innerHTML = `
                <i class="fa-solid fa-check"></i>
                <span>Copied Successfully</span>
            `;

            setTimeout(() => {

                copyTillButton.innerHTML = original;

            }, 1800);

        })

        .catch(error => {

            console.error("Copy error:", error);

            alert("Unable to copy till number.");

        });

    }

    copyTillButton.addEventListener("click", copyTill);

    copyTillButton.addEventListener("keydown", function(e) {

        if (e.key === "Enter" || e.key === " ") {

            e.preventDefault();

            copyTill();

        }

    });

    /* =====================================================
       I HAVE PAID - ENTER TRANSACTION CODE
    ===================================================== */

    manualPaidButton.addEventListener("click", function () {

        const codeBox =
            paymentForm.querySelector(".send-code-box");

        codeBox.style.display = "flex";

        transactionCode.focus();

        manualPaidButton.textContent = "Enter transaction code";

        manualPaidButton.disabled = true;

    });

    /* =====================================================
       SEND TRANSACTION CODE TO MAKETHUB WHATSAPP
    ===================================================== */

    sendCodeButton.addEventListener("click", function () {

        const code = transactionCode.value.trim();

        if (!code) {

            alert("Please enter your M-Pesa transaction code.");

            transactionCode.focus();

            return;
        }

        if (!/^[A-Za-z0-9]{8,20}$/.test(code)) {

            alert("Please enter a valid M-Pesa transaction code.");

            transactionCode.focus();

            return;
        }

        if (!rechargeAmount) {

            alert("Unable to verify the recharge amount. Please try again.");

            return;
        }

        const formattedAmount =
            rechargeAmount.toLocaleString("en-KE", {
                minimumFractionDigits: 0,
                maximumFractionDigits: 2
            });

        const message =
            `Hello Makethub Support,\n\n` +
            `I have completed my manual battery recharge payment.\n\n` +
            `Transaction Code: ${code}\n` +
            `Amount: KES ${formattedAmount}\n` +
            `Payment: M-PESA Buy Goods\n` +
            `Till Number: 1774156\n\n` +
            `Kindly verify my payment and activate my seller battery.\n\n` +
            `Thank you.`;

        const whatsappURL =
            "https://wa.me/254773029440?text=" +
            encodeURIComponent(message);

        window.open(whatsappURL, "_blank", "noopener,noreferrer");

    });

});

function toggleCartBar() {
  document.querySelector('.cart-container')?.classList.toggle('show');
  var cartOverlay = document.getElementById("cartOverlay");
  cartOverlay.classList.toggle("active");
}

function sendWhatsAppMessage() {
  var message = document.getElementById("userMessage").value.trim();
  if (message !== "") {
    var phoneNumber = "254773029440"; // Replace with your phone number in international format
    var url = "https://wa.me/" + phoneNumber + "?text=" + encodeURIComponent(message);
    window.open(url, "_blank");
  }
}

document.addEventListener('DOMContentLoaded', function () {
  const cards = document.querySelectorAll('.account-card');
  const radios = document.querySelectorAll('input[name="accountType"]');
  const form = document.querySelector('form');
  const errorMessage = document.querySelector('.errorMessage');

  radios.forEach((radio) => {
    radio.addEventListener('change', () => {
      cards.forEach(card => card.classList.remove('selected'));
      radio.closest('.account-card').classList.add('selected');
    });
  });

  if (errorMessage) {
    errorMessage.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
});

/* Global success redirect system */
document.addEventListener("DOMContentLoaded", () => {

  const successMessage = document.querySelector(".successMessage .redirect-msg")?.closest(".successMessage");

  if (!successMessage) return;

  const redirectSpan = successMessage.querySelector(".redirect-msg");

  if (!redirectSpan) return;

  const redirectUrl = successMessage.dataset.redirect || "/index";

  const baseText = "Redirecting";
  let dotCount = 0;
  let typingDone = false;
  let i = 0;

  const typing = setInterval(() => {

    if (i < baseText.length) {
      redirectSpan.textContent += baseText.charAt(i);
      i++;
    }

    else {

      clearInterval(typing);
      typingDone = true;
      animateDots();

      setTimeout(() => {
        window.location.href = redirectUrl;
      }, 3500);

    }

  }, 100);


  function animateDots() {

    setInterval(() => {

      if (!typingDone) return;

      dotCount = (dotCount + 1) % 4;
      redirectSpan.textContent = baseText + ".".repeat(dotCount);

    }, 500);

  }

});

/* Toggle password visibility */
document.addEventListener("DOMContentLoaded", function () {
  const toggles = document.querySelectorAll(".toggle-password");

  toggles.forEach(icon => {
    icon.addEventListener("click", function () {
      const input = this.closest(".inpBox").querySelector(".password-field");

      if (input.type === "password") {
        input.type = "text";
        this.classList.replace("fa-eye", "fa-eye-slash");
        this.setAttribute("title", "Hide Password");

        // Auto-hide after 3 seconds
        setTimeout(() => {
          input.type = "password";
          this.classList.replace("fa-eye-slash", "fa-eye");
          this.setAttribute("title", "Show Password");
        }, 3000);
      } else {
        input.type = "password";
        this.classList.replace("fa-eye-slash", "fa-eye");
        this.setAttribute("title", "Show Password");
      }
    });
  });
});

/* Profile Option Js */
function toggleProfileOption() {
  const profileOption = document.getElementById("profileOption");
  const overlay = document.getElementById("overlay1");
  profileOption.style.display = profileOption.style.display === "flex" ? "none" : "flex";
  overlay.classList.toggle("active");
}

/* Recent Orders - Desktop + Mobile Sync */

document.addEventListener("DOMContentLoaded", () => {

  const filter = document.getElementById("statusFilter");

  const tableRows = document.querySelectorAll("#ordersTable tbody tr");
  const cards     = document.querySelectorAll("#orderCards .order-card");

  const MAX_ITEMS = 10;

  function applyFilter() {

    const value = filter ? filter.value : "all";

    let visibleCountTable = 0;
    let visibleCountCards = 0;

    // ===== Desktop Table =====
    tableRows.forEach(row => {

      if (value === "all" || row.dataset.status === value) {

        if (visibleCountTable < MAX_ITEMS) {
          row.style.display = "";
          visibleCountTable++;
        } else {
          row.style.display = "none";
        }

      } else {
        row.style.display = "none";
      }

    });

    // ===== Mobile Cards =====
    cards.forEach(card => {

      if (value === "all" || card.dataset.status === value) {

        if (visibleCountCards < MAX_ITEMS) {
          card.style.display = "block";
          visibleCountCards++;
        } else {
          card.style.display = "none";
        }

      } else {
        card.style.display = "none";
      }

    });

  }

  // Run on page load
  applyFilter();

  // Run on filter change
  if (filter) {
    filter.addEventListener("change", applyFilter);
  }

});

/* Order Details Toggle Js */
document.querySelectorAll(".toggleOrd").forEach(btn => {
  btn.addEventListener("click", () => {
  const target = document.getElementById(btn.dataset.target);
  if (!target) return;
    target.classList.toggle("active");
    btn.textContent = target.classList.contains("active")
      ? "Hide details"
      : "View details";
  });
});

/* ================== HELPER FUNCTION ================== */
function resetScrollFor() {
  window.scrollTo({
    top: 0,
    left: 0,
    behavior: 'auto' // change to 'smooth' if you want smooth scrolling
  });
}

function toggleOrderMarket() {
  const orderMain = document.getElementById("orderMain");
  const marketMain = document.getElementById("marketMain");

  const isMarketVisible = marketMain.style.display !== "none";

  marketMain.style.display = isMarketVisible ? "none" : "flex";
  orderMain.style.display = isMarketVisible ? "flex" : "none";

  if (!isMarketVisible) resetScrollFor(marketMain);
  else resetScrollFor(orderMain);
}

function toggleSellerOrdersTrack() {
  const sellerMain = document.getElementById("sellerMain");
  const ordersTrackMain = document.getElementById("ordersTrackMain");
  const salesDashMain = document.getElementById("salesDashMain");

  const isOrdersVisible = getComputedStyle(ordersTrackMain).display !== "none";

  if (isOrdersVisible) {
      // Return to Seller Main
      ordersTrackMain.style.display = "none";
      salesDashMain.style.display = "none";
      sellerMain.style.display = "flex";

      resetScrollFor();
  } else {
      // Open Orders Tracking
      sellerMain.style.display = "none";
      salesDashMain.style.display = "none";
      ordersTrackMain.style.display = "flex";

      resetScrollFor();
  }
}

/* =========================================================
  TOGGLE SALES DASHBOARD
========================================================= */

function toggleSalesDash(fromGoBack = false) {

  /*
    * Only perform the checkout check when:
    *
    * 1. This function was called by Go Back
    * 2. The screen is small (625px or below)
    */
  if (
      fromGoBack &&
      window.matchMedia("(max-width: 625px)").matches
  ) {

      const checkoutForm =
          document.querySelector(
              "#sellerMain form.cardFSales"
          );


      /*
        * Check whether checkout is currently visible.
        */
      if (
          checkoutForm &&
          window.getComputedStyle(checkoutForm).display !== "none"
      ) {

          /*
            * Checkout is visible.
            *
            * Close it and STOP.
            *
            * The next Go Back click will then perform
            * the normal dashboard navigation.
            */
          closeCheckoutIfVisible();

          return;
      }
  }


  const sellerMain =
      document.getElementById("sellerMain");

  const ordersTrackMain =
      document.getElementById("ordersTrackMain");

  const salesDashMain =
      document.getElementById("salesDashMain");


  const isSalesVisible =
      getComputedStyle(salesDashMain).display !== "none";


  if (isSalesVisible) {

      /* Return to Seller Main */
      salesDashMain.style.display = "none";

      ordersTrackMain.style.display = "none";

      sellerMain.style.display = "flex";

      resetScrollFor();

  } else {

      /* Open Sales Dashboard */
      sellerMain.style.display = "none";

      ordersTrackMain.style.display = "none";

      salesDashMain.style.display = "flex";

      resetScrollFor();

  }

}

function toggleAgentOrdersTrack() {  
  const agentMain = document.getElementById("agentMain");
  const orderMain = document.getElementById("orderMain");
  const earningsTrackMain = document.getElementById("earningsTrackMain");
  const agentWithdrawalH = document.getElementById("agentWithdrawalH");
  const agentProductMain = document.getElementById("productsAgentMain");

  const isOrderVisible = getComputedStyle(orderMain).display !== "none";

  orderMain.style.display = isOrderVisible ? "none" : "flex";
  agentMain.style.display = isOrderVisible ? "flex" : "none";

  earningsTrackMain.style.display = "none";
  agentWithdrawalH.style.display = "none";
  agentProductMain.style.display = "none";

  if (!isOrderVisible) resetScrollFor(agentMain);
  else resetScrollFor(orderMain);
}

function toggleAgentEarningsTrack() {
  const agentMain = document.getElementById("agentMain");
  const orderMain = document.getElementById("orderMain");
  const earningsTrackMain = document.getElementById("earningsTrackMain");
  const agentWithdrawalH = document.getElementById("agentWithdrawalH");
  const agentProductMain = document.getElementById("productsAgentMain");

  const isEarningsVisible = getComputedStyle(earningsTrackMain).display !== "none";

  earningsTrackMain.style.display = isEarningsVisible ? "none" : "flex";
  agentMain.style.display = isEarningsVisible ? "flex" : "none";

  orderMain.style.display = "none";
  agentWithdrawalH.style.display = "none";
  agentProductMain.style.display = "none";

  // ✅ Reset scroll
  if (!isEarningsVisible) resetScrollFor(earningsTrackMain);
}

function toggleAgentWithdrawals() {
  const agentMain = document.getElementById("agentMain");
  const orderMain = document.getElementById("orderMain");
  const earningsTrackMain = document.getElementById("earningsTrackMain");
  const agentWithdrawalH = document.getElementById("agentWithdrawalH");
  const agentProductMain = document.getElementById("productsAgentMain");

  const isWithdrawalVisible = getComputedStyle(agentWithdrawalH).display !== "none";

  agentWithdrawalH.style.display = isWithdrawalVisible ? "none" : "flex";
  agentMain.style.display = isWithdrawalVisible ? "flex" : "none";

  orderMain.style.display = "none";
  earningsTrackMain.style.display = "none";
  agentProductMain.style.display = "none";

  if (!isWithdrawalVisible) resetScrollFor(agentWithdrawalH);
  else resetScrollFor(agentMain);
}

function toggleAgentProductsPage() {
  const agentMain = document.getElementById("agentMain");
  const orderMain = document.getElementById("orderMain");
  const earningsTrackMain = document.getElementById("earningsTrackMain");
  const agentWithdrawalH = document.getElementById("agentWithdrawalH");
  const agentProductMain = document.getElementById("productsAgentMain");

  const isProductsVisible = getComputedStyle(agentProductMain).display !== "none";

  agentProductMain.style.display = isProductsVisible ? "none" : "flex";
  agentMain.style.display = isProductsVisible ? "flex" : "none";

  orderMain.style.display = "none";
  earningsTrackMain.style.display = "none";
  agentWithdrawalH.style.display = "none";
}

/* ================= MARKET NAVIGATION (UPDATED FOR UNIVERSAL TABS) ================= */

/* ---------- SHOW MARKET TYPE OR SOURCE ---------- */

function showMarketContainer(target) {
  const typeTab = document.getElementById("toggleMarketTypeTab");
  const sourceTabs = document.querySelectorAll(".toggleMarketSourceTab");

  if (!typeTab || !sourceTabs.length) return;

  if (target === "type") {
    typeTab.style.display = "block";
    sourceTabs.forEach(el => el.style.display = "none");
    resetScrollFor(typeTab);
  }

  if (target === "source") {
    typeTab.style.display = "none";
    sourceTabs.forEach(el => el.style.display = "block");
    resetScrollFor(...sourceTabs);
  }
}

/* ---------- SHOW AGENT MARKET TYPE OR SOURCE ---------- */

function showAgentMarketContainer(target) {
  const typeTab = document.getElementById("toggleMarketTypeTabAgent");
  const sourceTabs = document.querySelectorAll(".toggleMarketSourceTab");

  if (!typeTab || !sourceTabs.length) return;

  if (target === "type") {
    typeTab.style.display = "block";
    sourceTabs.forEach(el => el.style.display = "none");
    resetScrollFor(typeTab);
  }

  if (target === "source") {
    typeTab.style.display = "none";
    sourceTabs.forEach(el => el.style.display = "block");
    resetScrollFor(...sourceTabs);
  }
}

/* ================= OPEN MARKET SOURCE ================= */

function openMarketSource(sourceTabId = "shops") {

  showMarketContainer("source");

  const btn = document.querySelector(`.tab-btn-msource[data-tab="${sourceTabId}"]`);
  const panel = document.getElementById(sourceTabId);

  if (!btn || !panel) return;

  const container = btn.closest(".tabs-container");

  /* hide other source containers */
  document.querySelectorAll(".toggleMarketSourceTab")
    .forEach(c => c.style.display = "none");

  container.style.display = "block";

  /* activate tab */
  container.querySelectorAll("[data-tab]").forEach(b => b.classList.remove("active"));
  container.querySelectorAll(".tab-panel-msource").forEach(p => p.classList.remove("active"));

  btn.classList.add("active");
  panel.classList.add("active");



  // ✅ Reset scroll when switching tabs
  resetScrollFor(panel);

  /* save tab */
  const storageKey = container.dataset.tabStorage || "market-source";
  localStorage.setItem(storageKey, sourceTabId);
}

/* ================= OPEN AGENT MARKET SOURCE ================= */

function openAgentMarketSource(sourceTabId = "shops") {

  showAgentMarketContainer("source");

  const btn = document.querySelector(`.tab-btn-msource[data-tab="${sourceTabId}"]`);
  const panel = document.getElementById(sourceTabId);

  if (!btn || !panel) return;

  const container = btn.closest(".tabs-container");

  /* ✅ FIX: hide all other containers first */
  document.querySelectorAll(".toggleMarketSourceTab")
    .forEach(c => c.style.display = "none");

  /* ✅ show only the current one */
  container.style.display = "block";

  /* activate tab */
  container.querySelectorAll("[data-tab]").forEach(b => b.classList.remove("active"));
  container.querySelectorAll(".tab-panel-msource").forEach(p => p.classList.remove("active"));

  btn.classList.add("active");
  panel.classList.add("active");

  resetScrollFor(panel);

  const storageKey = container.dataset.tabStorage;
  if (storageKey) localStorage.setItem(storageKey, sourceTabId);
}

/* ================= OPEN AGENT MARKET TYPE ================= */

function openMarketType(typeTabId = "products") {

  const toggleAgentTab = document.getElementById("toggleAgentTab");
  const marketContainer = document.getElementById("toggleMarketTypeTabAgent");

  if (toggleAgentTab) toggleAgentTab.style.display = "none";
  if (marketContainer) marketContainer.style.display = "block";

  const btn = document.querySelector(`.tab-btn-mtype[data-tab="${typeTabId}"]`);
  const panel = document.getElementById(typeTabId);

  if (!btn || !panel) return;

  const container = btn.closest(".tabs-container");

  container.querySelectorAll("[data-tab]").forEach(b => b.classList.remove("active"));
  container.querySelectorAll(".tab-panel-mtype").forEach(p => p.classList.remove("active"));

  btn.classList.add("active");
  panel.classList.add("active");

  resetScrollFor(panel);

  const storageKey = container.dataset.tabStorage;
  if (storageKey) localStorage.setItem(storageKey, typeTabId);
}


/* ================= GO BACK TO MARKET TYPES ================= */

function goBackToMarketTypes() {

  const marketMain = document.getElementById("marketMain");
  const orderMain = document.getElementById("orderMain");

  if (marketMain) marketMain.style.display = "flex";
  if (orderMain) orderMain.style.display = "none";

  showMarketContainer("type");

}

/* ================= GO BACK TO AGENT DASHBOARD ================= */

function goBackToAgent() {

  const toggleAgentTab = document.getElementById("toggleAgentTab");
  const productsTab = document.getElementById("toggleMarketTypeTabAgent");

  if (toggleAgentTab) toggleAgentTab.style.display = "block";
  if (productsTab) productsTab.style.display = "none";
}


/* ================= GO BACK TO AGENT MARKET TYPES ================= */

function goBackToAgentMarketTypes() {

  const marketTab = document.getElementById("toggleMarketTypeTabAgent");
  const sourceTabs = document.querySelectorAll(".toggleMarketSourceTab");

  if (marketTab) marketTab.style.display = "block";
  sourceTabs.forEach(el => el.style.display = "none");

  resetScrollFor(marketTab, ...sourceTabs);

}

// =====================================================
// SELLER PRODUCTS NAVIGATION
// Panels:
// 1. products     - Products destination
// 2. add-products - Add/Edit product form
// 3. rstckMain    - Restock page
// =====================================================

function showSellerProductsView(view) {

  const productsPanel = document.getElementById("products");
  const addPanel = document.getElementById("add-products");
  const restockPanel = document.getElementById("rstckMain");

  // Hide only the three related panels.
  if (productsPanel) productsPanel.classList.remove("active");
  if (addPanel) addPanel.classList.remove("active");
  if (restockPanel) restockPanel.classList.remove("active");

  switch (view) {

      case "add":

          if (!addPanel) {
              console.error("Panel #add-products was not found.");
              return;
          }

          addPanel.classList.add("active");
          localStorage.setItem("seller:productsView", "add");
          break;

      case "restock":

          if (!restockPanel) {
              console.error("Panel #rstckMain was not found.");
              return;
          }

          restockPanel.classList.add("active");
          localStorage.setItem("seller:productsView", "restock");
          break;

      case "list":

          if (!productsPanel) {
              console.error("Panel #products was not found.");
              return;
          }

          productsPanel.classList.add("active");
          localStorage.setItem("seller:productsView", "list");
          break;

      default:
          console.error("Unknown seller products view:", view);
  }
}

// =====================================================
// ADD PRODUCT - RESET EDIT MODE WITHOUT RELOADING
// =====================================================

function toggleProductsAdd(showAdd) {

  if (!showAdd) {
      showSellerProductsView("list");
      return;
  }

  const form = document.querySelector("#add-products form");

  if (!form) {
      console.error("Product form not found.");
      return;
  }

  // =====================================================
  // 1. REMOVE EDIT ID FROM BROWSER URL
  // =====================================================

  const currentUrl = new URL(window.location.href);

  currentUrl.searchParams.delete("edit_product_id");

  window.history.replaceState(
      {},
      "",
      currentUrl.pathname + currentUrl.search + currentUrl.hash
  );

  // =====================================================
  // 2. REMOVE EDIT ID FROM FORM
  // =====================================================

  const editIdInput = form.querySelector(
      'input[name="edit_product_id"]'
  );

  if (editIdInput) {
      editIdInput.remove();
  }

  // =====================================================
  // 3. CLEAR ALL PRODUCT VALUES
  // =====================================================

  [
      'input[name="name"]',
      'input[name="stock"]',
      'input[name="bPrice"]',
      'input[name="sPrice"]',
      'input[name="new_custom_category"]'
  ].forEach(selector => {

      const field = form.querySelector(selector);

      if (field) field.value = "";

  });

  // Clear category.
  const category = form.querySelector('select[name="category"]');

  if (category) category.selectedIndex = 0;

  // Clear custom category.
  const customCategory = document.getElementById(
      "customCategorySelect"
  );

  if (customCategory) {

      customCategory.selectedIndex = 0;

      customCategory.removeAttribute(
          "data-selected-category-id"
      );
  }

  // Clear sale type and units.
  form.querySelectorAll(
      'input[name="sale_type"], input[name="unit"]'
  ).forEach(input => input.checked = false);

  // =====================================================
  // 4. CLEAR IMAGE PREVIEWS
  // =====================================================

  const gallery = document.getElementById("galleryPhoto");

  if (gallery) gallery.value = "";

  const preview = document.getElementById("photoPreview");

  const previewImage = document.getElementById(
      "photoPreviewImage"
  );

  if (preview) preview.style.display = "none";

  if (previewImage) previewImage.src = "";

  const editPreview = document.querySelector(
      "#add-products .edit-preview"
  );

  if (editPreview) editPreview.style.display = "none";

  // =====================================================
  // 5. RESET CUSTOM CATEGORY INTERFACE
  // =====================================================

  const selectRow = document.getElementById(
      "customCategorySelectRow"
  );

  const newCategoryRow = document.getElementById(
      "newCustomCategoryRow"
  );

  if (selectRow) selectRow.style.display = "";

  if (newCategoryRow) newCategoryRow.style.display = "none";

  // =====================================================
  // 6. REMOVE OLD MESSAGES
  // =====================================================

  form.querySelectorAll(
      ".errorMessage, .successMessage"
  ).forEach(message => message.remove());

  // =====================================================
  // 7. SWITCH FORM TO ADD MODE
  // =====================================================

  const heading = form.querySelector("h1");

  if (heading) heading.textContent = "Add Product";

  const submitButton = form.querySelector(
      'button[type="submit"]'
  );

  if (submitButton) submitButton.textContent = "Add Product";

  // =====================================================
  // 8. OPEN FORM WITHOUT RELOADING
  // =====================================================

  showSellerProductsView("add");
}

// =====================================================
// RESTOCK BUTTON
// =====================================================

function toggleRestock(showRestock) {
  showSellerProductsView(showRestock ? "restock" : "list");
}


// =====================================================
// GO BACK
// =====================================================

function goBackToSellerPage() {

  localStorage.setItem("seller:productsView", "list");

  window.location.href = "/sellerpage";
}

// =====================================================
// INITIALIZE SELLER PRODUCTS NAVIGATION
// =====================================================

document.addEventListener("DOMContentLoaded", function () {

  const restockBtn = document.getElementById("restockBtn");

  if (restockBtn) {
      restockBtn.addEventListener("click", function () {
          toggleRestock(true);
      });
  }

  const urlParams = new URLSearchParams(window.location.search);
  const editProductId = urlParams.get("edit_product_id");

  const addPanel = document.getElementById("add-products");

  const hasFormFeedback = addPanel?.querySelector(
      ".successMessage, .errorMessage"
  );

  // Find the universal tab container controlling seller products.
  const productsPanel = document.getElementById("products");

  const tabContainer = productsPanel?.closest(".tabs-container");

  let savedUniversalTab = null;

  if (tabContainer) {

      // Use EXACTLY the same storage-key calculation
      // as your Universal Tab System.
      const allContainers = [
          ...document.querySelectorAll(".tabs-container")
      ];

      const containerIndex = allContainers.indexOf(tabContainer);

      const storageKey =
          tabContainer.dataset.tabStorage || "tabs-" + containerIndex;

      savedUniversalTab = localStorage.getItem(storageKey);
  }

  // A successful or failed form submission should keep
  // the product form visible.
  if (hasFormFeedback) {

      showSellerProductsView("add");

  }

  // Edit mode should only force the form open when:
  // 1. There is a valid edit ID.
  // 2. There is no previously saved universal tab,
  //    OR the previously saved tab is the edit form.
  else if (
      editProductId &&
      /^\d+$/.test(editProductId) &&
      (
          !savedUniversalTab ||
          savedUniversalTab === "products" ||
          savedUniversalTab === "add-products"
      )
  ) {

      showSellerProductsView("add");

  }

});

function toggleAgentAdd(showAdd) {
  const agencyPanel = document.getElementById("my-agency");
  const addAgentPanel = document.getElementById("add-agent");

  // ✅ STOP if elements don't exist
  if (!agencyPanel || !addAgentPanel) return;

  if (showAdd) {
    agencyPanel.classList.remove("active");
    addAgentPanel.classList.add("active");
    localStorage.setItem("agentAddView", "add");

  } else {
    agencyPanel.classList.add("active");
    addAgentPanel.classList.remove("active");
    localStorage.setItem("agentAddView", "my-agency");
  }
}

document.addEventListener("DOMContentLoaded", () => {
  setTimeout(() => {
    const agencyPanel = document.getElementById("my-agency");

    if (agencyPanel?.classList.contains("active")) {
      const savedView = localStorage.getItem("agentAddView");

      toggleAgentAdd(savedView === "add");
    }
  }, 50);

});

function copyAgencyLink() {
  const input = document.getElementById("agencyLinkInput");
  const icon = document.querySelector(".agency_link i");
  const text = input.value;

  navigator.clipboard.writeText(text).then(() => {
    icon.classList.remove("fa-copy");
    icon.classList.add("fa-check");

    setTimeout(() => {
      icon.classList.remove("fa-check");
      icon.classList.add("fa-copy");
    }, 1500);
  });
}

function copyAgencyCode() {
  const input = document.getElementById("agencyCodeInput");
  const icon = document.querySelector(".agency_code i");
  const text = input.value;

  navigator.clipboard.writeText(text).then(() => {
    icon.classList.remove("fa-copy");
    icon.classList.add("fa-check");

    setTimeout(() => {
      icon.classList.remove("fa-check");
      icon.classList.add("fa-copy");
    }, 1500);
  });
}

// ------------------------------
// SHARE MENU TOGGLE
// ------------------------------

function toggleShareMenu(){

  const menu = document.getElementById("shareMenu");

  menu.style.display =
    menu.style.display === "block"
    ? "none"
    : "block";

}



// ------------------------------
// GET REFERRAL LINK
// ------------------------------

function getAgencyLink(){

  return document.getElementById("agencyLinkInput").value;

}



// ------------------------------
// WHATSAPP SHARE
// ------------------------------

function shareWhatsApp(){

  const link = getAgencyLink();

  const message =
  "Join Makethub as an Agent and start earning commissions! 🚀\n\n" + link;

  const url =
  "https://wa.me/?text=" + encodeURIComponent(message);

  window.open(url, "_blank");

}



// ------------------------------
// FACEBOOK SHARE
// ------------------------------

function shareFacebook(){

  const link = getAgencyLink();

  const url =
  "https://www.facebook.com/sharer/sharer.php?u=" +
  encodeURIComponent(link);

  window.open(url, "_blank");

}



// ------------------------------
// TWITTER (X)
// ------------------------------

function shareTwitter(){

  const link = getAgencyLink();

  const text =
  "Join Makethub as an agent and earn commissions!";

  const url =
  "https://twitter.com/intent/tweet?text=" +
  encodeURIComponent(text) +
  "&url=" +
  encodeURIComponent(link);

  window.open(url, "_blank");

}



// ------------------------------
// EMAIL SHARE
// ------------------------------

function shareEmail(){

  const link = getAgencyLink();

  const subject =
  "Join Makethub Agent Program";

  const body =
  "I invite you to join Makethub and earn commissions.\n\nRegister here:\n" +
  link;

  window.location.href =
  "mailto:?subject=" +
  encodeURIComponent(subject) +
  "&body=" +
  encodeURIComponent(body);

}

// ------------------------------
// NATIVE MOBILE SHARE
// ------------------------------

function shareNative(){

  const link = getAgencyLink();

  const text =
  "Join Makethub and start earning commissions.";

  if(navigator.share){

    navigator.share({
      title: "Makethub Agent",
      text: text,
      url: link
    });

  }else{

    alert("Sharing not supported on this device.");

  }

}

document.getElementById("goBackBtn")?.addEventListener("click", function () {

  const previousTab = localStorage.getItem("previousAdminTab");

  if (!previousTab) return;

  // Restore tab
  localStorage.setItem("adminActiveTab", previousTab);

  // Clear edit state
  localStorage.removeItem("activeForm");
  localStorage.removeItem("editId");

  // Reload page
  window.location.href = "adminPage.php";
});

// WALLET TOGGLE + LOCALSTORAGE
function initWallets() {
  const walletSelect = document.querySelector("#funds .walletChange");
  const salesWallet = document.getElementById("salesWallet");
  const agencyWallet = document.getElementById("agencyWallet");

  if (!walletSelect || !salesWallet || !agencyWallet) return; // stop if missing

  // Get input fields inside wallets
  const salesInput = salesWallet.querySelector('input[name="withdraw_amount"]');
  const agencyInput = agencyWallet.querySelector('input[name="withdraw_amount"]');
  if (walletSelect && salesWallet && agencyWallet) {
    
    function showWallet(selected) {
      if (selected === "sales") {
          salesWallet.classList.add("active");
          agencyWallet.classList.remove("active");
          salesWallet.querySelector("input").disabled = false;
          agencyWallet.querySelector("input").disabled = true;
      } else {
          agencyWallet.classList.add("active");
          salesWallet.classList.remove("active");
          agencyWallet.querySelector("input").disabled = false;
          salesWallet.querySelector("input").disabled = true;
      }
      // Save selected wallet to localStorage
      localStorage.setItem("selectedWallet", selected);
    }

    // Restore selected wallet from localStorage
    const savedWallet = localStorage.getItem("selectedWallet") || (walletSelect ? walletSelect.value : "sales");
    if(walletSelect) {
      walletSelect.value = savedWallet;
      showWallet(savedWallet);
    }

    // Listen for changes
    if(walletSelect){
      walletSelect.addEventListener("change", () => {
        showWallet(walletSelect.value);
      });
    }

    // Restore input values from localStorage
    if(salesInput) salesInput.value = localStorage.getItem("salesAmount") || "";
    if(agencyInput) agencyInput.value = localStorage.getItem("agencyAmount") || "";

    // Save input values to localStorage on change
    if(salesInput) salesInput.addEventListener("input", () => {
      localStorage.setItem("salesAmount", salesInput.value);
    });
    if(agencyInput) agencyInput.addEventListener("input", () => {
      localStorage.setItem("agencyAmount", agencyInput.value);
    });

  }
};

document.addEventListener("DOMContentLoaded", initWallets);

// ==============================
// DOWNLOAD JS CODE
// ==============================

document.addEventListener("click", function(e){
  const btn = e.target.closest(".download-btn");
  if (!btn) return;
  const id = btn.dataset.id;
  if (!id) return;
  // Redirect to same dashboard file with download param
  window.location.href = "?download_product_id=" + id;
});

// ===============================
// AGENT ALERT VERIFICATION POPUP
// ===============================
function showAgentAlertPopup() {
  const overlay = document.getElementById("alertPopupOverlay");
  const alertPopup = document.getElementById("alert-popup");

  if (!overlay || !alertPopup) return; // exit if elements are missing

  // Show overlay & popup
  overlay.style.display = "flex";
  document.body.classList.add("no-scroll");

  // Shake animation on first appearance
  alertPopup.classList.add("shake");
  setTimeout(() => {
    alertPopup.classList.remove("shake");
  }, 500);

  // Clicking overlay hides popup
  overlay.addEventListener("click", (e) => {
    if (e.target === overlay) { // only if overlay itself clicked
      hideAgentAlertPopup();
    }
  });

  // Clicking Cancel hides popup
  const cancelBtn = overlay.querySelector(".cancel");
  if (cancelBtn) {
    cancelBtn.addEventListener("click", (e) => {
      e.preventDefault(); // prevent default link
      hideAgentAlertPopup();
    });
  }
}

// Function to hide the popup
function hideAgentAlertPopup() {
  const overlay = document.getElementById("alertPopupOverlay");
  if (!overlay) return;
  overlay.style.display = "none";
  document.body.classList.remove("no-scroll");
}

// ===============================
// AGENT ALERT VERIFICATION POPUP
// ===============================
function showSellerBatteryPopup() {
  const overlay = document.getElementById("alertPopupOverlay");
  const alertPopup = document.getElementById("alert-popup");

  if (!overlay || !alertPopup) return; // exit if elements are missing

  // Show overlay & popup
  overlay.style.display = "flex";
  document.body.classList.add("no-scroll");

  // Shake animation on first appearance
  alertPopup.classList.add("shake");
  setTimeout(() => {
    alertPopup.classList.remove("shake");
  }, 500);

  // Clicking overlay hides popup
  overlay.addEventListener("click", (e) => {
    if (e.target === overlay) { // only if overlay itself clicked
      hideBatteryAlertPopup();
    }
  });

  // Clicking Cancel hides popup
  const cancelBtn = overlay.querySelector(".cancel");
  if (cancelBtn) {
    cancelBtn.addEventListener("click", (e) => {
      e.preventDefault(); // prevent default link
      hideBatteryAlertPopup();
    });
  }
}

// Function to hide the popup
function hideBatteryAlertPopup() {
  const overlay = document.getElementById("alertPopupOverlay");
  if (!overlay) return;
  overlay.style.display = "none";
  document.body.classList.remove("no-scroll");
}

document.addEventListener("DOMContentLoaded", () => {

  // Textarea character count
  const bioTextarea = document.getElementById("bioTextarea");
  const bioCount = document.getElementById("bioCount");
  if (bioTextarea && bioCount) {
    bioTextarea.addEventListener("input", () => {
      const len = bioTextarea.value.length;
      bioCount.textContent = `${len}/<?= $bioMaxLength ?> characters`;
    });
  }

});

// ===============================
// NOTIFICATION JS
// ===============================

function showNotification(message, duration = 3000, type = "success") {
  const notification = document.createElement('div');
  notification.classList.add('notification', type); // 👈 add type

  notification.innerHTML = `
    <div class="message">${message}</div>
    <div class="progress-bar"></div>
  `;

  document.getElementById('notification-container').appendChild(notification);

  const progressBar = notification.querySelector('.progress-bar');
  let startTime = null;

  function animateProgress(timestamp) {
    if (!startTime) startTime = timestamp;
    const elapsed = timestamp - startTime;
    const progress = Math.max(0, 1 - elapsed / duration);
    progressBar.style.width = `${progress * 100}%`;

    if (elapsed < duration) {
      requestAnimationFrame(animateProgress);
    } else {
      notification.style.animation = 'slideOutWiggle 0.8s forwards';
      setTimeout(() => notification.remove(), 800);
    }
  }

  requestAnimationFrame(animateProgress);
}

// ===============================
// MARK AS SHIPPED JS (WITH CONFIRMATION)
// ===============================  
document.addEventListener("click", function (e) {
  if (e.target.classList.contains("btn-ship")) {

    const button = e.target;
    const orderId = button.dataset.id;

    // ✅ Confirmation alert
    const confirmAction = confirm("Are you sure you want to mark this order as SHIPPED?");

    if (!confirmAction) return; // ❌ Stop if user cancels

    fetch("/sellerpage", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: `action=mark_shipped&order_id=${orderId}`
    })
    .then(res => res.text())
    .then(data => {
        console.log(data);

        try {
            const json = JSON.parse(data);

            if (json.success) {
                const row = button.closest("tr");
                const statusCell = row.querySelector("td:nth-child(8) span");

                statusCell.className = "badge shipped";
                statusCell.textContent = "Shipped";

                button.outerHTML = `<button class="btn-view"><i class="fa-solid fa-eye"></i></button>`;
            } else {
                alert("Failed: " + (json.error || "Unknown error"));
            }

        } catch (e) {
            alert("Invalid JSON response");
        }
    })
    .catch(() => alert("Error processing request."));
  }
});

// ===============================
// LOCATION DROPDOWNS (UNIFIED API FIXED)
// ===============================

const countrySelect = document.getElementById("country");
const countySelect = document.getElementById("county");
const wardSelect = document.getElementById("ward");

const oldCountry = document.getElementById("old_country")?.value;
const oldCounty = document.getElementById("old_county")?.value;
const oldWard = wardSelect?.dataset.selected;

// store latest loaded structure
let locationTree = [];

// ===============================
// SORT HELPER (A → Z)
// ===============================
function sortByName(arr) {
  return arr.sort((a, b) =>
    (a.name || "").localeCompare(b.name || "", undefined, { sensitivity: "base" })
  );
}

// ===============================
// LOAD FULL LOCATION TREE
// ===============================
function loadLocations(countryId, selectedCounty = null, selectedWard = null) {

  countySelect.innerHTML = '<option value="">Loading...</option>';
  wardSelect.innerHTML = '<option value="">-- Select Ward --</option>';

  fetch("/fetch_locations", {
    method: "POST",
    headers: {
      "Content-Type": "application/x-www-form-urlencoded"
    },
    body: "country_id=" + countryId
  })
  .then(res => res.json())
  .then(data => {

    locationTree = data || [];

    countySelect.innerHTML = '<option value="">-- Select County --</option>';
    wardSelect.innerHTML = '<option value="">-- Select Ward --</option>';

    let counties = [];

    // ===============================
    // EXTRACT ALL COUNTIES
    // ===============================
    locationTree.forEach(region => {
      const regionCounties = region.counties || {};

      Object.values(regionCounties).forEach(county => {
        counties.push({
          location_id: county.location_id,
          name: county.name,
          wards: county.wards || []
        });
      });
    });

    // SORT COUNTIES A-Z
    counties = sortByName(counties);

    // ===============================
    // POPULATE COUNTIES
    // ===============================
    counties.forEach(county => {
      const selected = selectedCounty == county.location_id ? "selected" : "";
      countySelect.innerHTML += `
        <option value="${county.location_id}" ${selected}>
          ${county.name}
        </option>
      `;
    });

    // ===============================
    // AUTO LOAD WARDS
    // ===============================
    if (selectedCounty) {
      loadWardsFromTree(selectedCounty, selectedWard);
    }
  })
  .catch(err => {
    console.error("Location load error:", err);
  });
}

// ===============================
// COUNTY → WARDS (FROM MEMORY TREE)
// ===============================
function loadWardsFromTree(countyId, selectedWard = null) {

  wardSelect.innerHTML = '<option value="">Loading...</option>';

  let wards = [];

  locationTree.forEach(region => {
    const counties = region.counties || {};

    Object.values(counties).forEach(county => {
      if (county.location_id == countyId) {
        wards = county.wards || [];
      }
    });
  });

  // SORT WARDS A-Z
  wards = sortByName(wards);

  wardSelect.innerHTML = '<option value="">-- Select Ward --</option>';

  wards.forEach(ward => {
    const selected = selectedWard == ward.location_id ? "selected" : "";
    wardSelect.innerHTML += `
      <option value="${ward.location_id}" ${selected}>
        ${ward.name}
      </option>
    `;
  });
}

// ===============================
// EVENTS
// ===============================
if (countrySelect) {
countrySelect.addEventListener("change", function () {
  loadLocations(this.value);
});

countySelect.addEventListener("change", function () {
  loadWardsFromTree(this.value);
});
}
// ===============================
// RESTORE ON PAGE LOAD
// ===============================
window.addEventListener("DOMContentLoaded", () => {
  if (oldCountry) {
    countrySelect.value = oldCountry;
    loadLocations(oldCountry, oldCounty, oldWard);
  }
});

// SOLD BY
document.addEventListener("DOMContentLoaded", function () {

    const saleTypeRadios = document.querySelectorAll('input[name="sale_type"]');
    const unitRadios = document.querySelectorAll('input[name="unit"]');

    const unitOptions = document.getElementById("unitOptions");
    const priceLabel = document.getElementById("priceLabel");

    function updateSoldByUI() {

        const selectedSaleType = document.querySelector('input[name="sale_type"]:checked')?.value;

        if (selectedSaleType === "Measurement") {

            unitOptions.style.display = "flex";

            unitRadios.forEach(radio => {
                radio.required = true;
            });

            updatePriceLabel();

        } else {

            unitOptions.style.display = "none";

            unitRadios.forEach(radio => {
                radio.required = false;
                radio.checked = false;
            });

            priceLabel.textContent = "Price (KES)";
        }
    }

    function updatePriceLabel() {

        const selectedUnit = document.querySelector('input[name="unit"]:checked');

        if (selectedUnit) {
            priceLabel.textContent = `Price per ${selectedUnit.value} (KES)`;
        } else {
            priceLabel.textContent = "Price per Unit (KES)";
        }
    }

    saleTypeRadios.forEach(radio => {
        radio.addEventListener("change", updateSoldByUI);
    });

    unitRadios.forEach(radio => {
        radio.addEventListener("change", updatePriceLabel);
    });

    updateSoldByUI();

});
/* =========================================================
   SALES / CHECKOUT SYSTEM
   ========================================================= */

const saleItems = {};

/* =========================================================
  SALES COUNTER
  Counts UNIQUE PRODUCT TYPES
  ========================================================= */

function updateSalesCounter() {

  const counter =
      document.querySelector(".salesCounter p");

  if (!counter) {
      return;
  }


  /*
    * Each key in saleItems represents
    * one product type.
    *
    * Therefore:
    *
    * 1 Gas
    * 2.5 Meters Lexine
    *
    * = 2 products
    */

  const count =
      Object.keys(saleItems).length;


  counter.textContent =
      count;
}
/* =========================================================
   UI STOCK
   ========================================================= */

function getAvailableStock(card) {

  return Number(
    card.dataset.availableStock ??
    card.dataset.stock ??
    0
  );

}

/* =========================================================
   UPDATE VISIBLE STOCK UI
   ========================================================= */

function updateProductStockUI(card) {

    if (!card) {
        return;
    }

    const availableStock =
        getAvailableStock(card);


    /*
     * Find stock element.
     */

    const stockElement =
        card.querySelector(".stock");


    if (!stockElement) {
        return;
    }


    /*
     * Update visible stock quantity.
     */

    stockElement.textContent =
        formatStockForCard(
            availableStock
        );


    /*
     * Remove ALL previous stock classes.
     */

    stockElement.classList.remove(
        "in-stock",
        "low-stock",
        "out-stock"
    );


    /*
     * Apply the correct current
     * stock state.
     */

    if (availableStock <= 0) {

        stockElement.classList.add(
            "out-stock"
        );

    }

    else if (availableStock <= 5) {

        stockElement.classList.add(
            "low-stock"
        );

    }

    else {

        stockElement.classList.add(
            "in-stock"
        );

    }


    /*
     * Keep the card-level state too,
     * if your other CSS uses it.
     */

    card.classList.remove(
        "out-of-stock"
    );


    if (availableStock <= 0) {

        card.classList.add(
            "out-of-stock"
        );

    }

}

/* =========================================================
   STOCK DENIED SHAKE
   ========================================================= */

function shakeProductForStock(card) {

  if (!card) {
    return;
  }


  card.classList.remove(
    "stock-denied"
  );


  /*
   * Force reflow so the animation
   * can run again on repeated clicks.
   */

  void card.offsetWidth;


  card.classList.add(
    "stock-denied"
  );


  setTimeout(() => {

    card.classList.remove(
      "stock-denied"
    );

  }, 450);
}

/* =========================================================
   FORMAT QUANTITY
   ========================================================= */

function formatQuantity(quantity) {

  quantity = Number(quantity);

  if (!Number.isFinite(quantity)) {
    return "0";
  }

  quantity = Math.round(quantity * 4) / 4;

  const whole = Math.floor(quantity);

  const fraction =
    Math.round((quantity - whole) * 4);

  let fractionText = "";

  if (fraction === 1) {
    fractionText = "¼";
  } 
  else if (fraction === 2) {
    fractionText = "½";
  } 
  else if (fraction === 3) {
    fractionText = "¾";
  }

  if (whole === 0) {
    return fractionText || "0";
  }

  if (!fractionText) {
    return String(whole);
  }

  return whole + fractionText;
}

/* =========================================================
   FORMAT QUANTITY UNIT
   ========================================================= */

function formatQuantityUnit(quantity, unit) {

  quantity = Number(quantity);

  unit = unit || "Each";

  /*
    * Keep "Each" unchanged.
    */
  if (isEachUnit(unit)) {
      return unit;
  }

  /*
    * More than 1 = plural.
    * 1 or less = singular.
    */
  if (quantity > 1) {

      if (
          !unit
              .trim()
              .toLowerCase()
              .endsWith("s")
      ) {
          return unit + "s";
      }

  }

  return unit;
}

/* =========================================================
   UPDATE POPUP QUANTITY UNIT
   ========================================================= */

function updateAdjustmentUnit(card) {

  if (!card) {
      return;
  }

  const quantityValue =
      Number(
          card.dataset.adjustQuantity || 0
      );

  const unit =
      card.dataset.unit || "Each";

  const quantityUnit =
      card.querySelector(".quantity-unit");

  if (!quantityUnit) {
      return;
  }

  quantityUnit.textContent =
      formatQuantityUnit(
          quantityValue,
          unit
      );
}

/* =========================================================
FORMAT STOCK FOR PRODUCT CARD
========================================================= */
function formatStockForCard(stock) {

  stock = Number(stock);

  if (!Number.isFinite(stock)) {
      return "0";
  }

  if (stock > 99) {
      return "99+";
  }

  return formatQuantity(stock);
}


/* =========================================================
   CHECK IF PRODUCT IS SOLD AS EACH
   ========================================================= */

function isEachUnit(unit) {

  if (!unit) {
    return true;
  }

  return unit.trim().toLowerCase() === "each";
}

/* =========================================================
   CHECKOUT PRODUCT NAME
   ========================================================= */

function getCheckoutProductName(item) {

  /*
   * EACH PRODUCTS
   *
   * Example:
   *
   * Juice... x1
   * Juice... x2
   */

  if (isEachUnit(item.unit)) {

    return (
      item.name +
      "... x" +
      formatQuantity(item.quantity)
    );
  }


  /*
   * MEASURED PRODUCTS
   */

  const quantity =
    Number(item.quantity);


  /*
   * Add "s" when quantity is
   * greater than 1.
   *
   * 1 Kg  → Kg
   * 2 Kgs → Kgs
   */

  let displayUnit =
    item.unit;


  if (quantity > 1) {

    /*
     * Don't add another "s" if
     * the database unit already
     * ends with s.
     */

    if (
      !displayUnit
        .trim()
        .toLowerCase()
        .endsWith("s")
    ) {

      displayUnit += "s";

    }

  }


  return (
    formatQuantity(quantity) +
    " " +
    displayUnit +
    " " +
    item.name
  );
}

/* =========================================================
   FLY PRODUCT TO CHECKOUT

   IMAGE  → Flies as image
   COLOR  → Flies as color swatch
   SHAPE  → Flies as geometric shape

   DESKTOP → PRODUCT NAME
   MOBILE  → SALES COUNTER
   ========================================================= */

function flyProductToCheckout(productElement, productId) {

    if (!productElement) return;


    /* =====================================================
       DETERMINE DESTINATION
       ===================================================== */

    const isMobile =
        window.matchMedia("(max-width: 625px)").matches;

    let targetElement = null;


    if (isMobile) {

        targetElement =
            document.querySelector(".salesCounter");

    } else {

        const checkoutItems =
            document.getElementById("checkoutItems");

        if (!checkoutItems) return;

        const targetRow =
            checkoutItems.querySelector(
                `.checkout-item[data-product-id="${productId}"]`
            );

        if (!targetRow) return;

        targetElement =
            targetRow.querySelector(".checkout-item-name");

    }


    if (!targetElement) return;


    /* =====================================================
       GET PRODUCT VISUAL

       Supports all three representations.
       ===================================================== */

    let visualElement = null;

    if (
        productElement.classList.contains("cardContainer")
    ) {

        visualElement =
            productElement.querySelector(
                ".productSalesCard img, " +
                ".productSalesCard .sales-product-visual"
            );

    } else {

        visualElement = productElement;

    }


    if (!visualElement) return;


    /* =====================================================
       GET START POSITION
       ===================================================== */

    const startRect =
        visualElement.getBoundingClientRect();

    const targetRect =
        targetElement.getBoundingClientRect();


    if (
        startRect.width === 0 ||
        startRect.height === 0
    ) return;


    /* =====================================================
       CLONE PRODUCT VISUAL
       ===================================================== */

    const flyingProduct =
        visualElement.cloneNode(true);

    flyingProduct.classList.add(
        "fly-product-image"
    );


    /* Remove stock indicator if one exists */

    flyingProduct.querySelectorAll(
        ".stock"
    ).forEach(element => element.remove());


    /* =====================================================
       POSITION FLYING ELEMENT
       ===================================================== */

    Object.assign(flyingProduct.style, {

        position: "fixed",

        left: startRect.left + "px",

        top: startRect.top + "px",

        width: startRect.width + "px",

        height: startRect.height + "px",

        margin: "0",

        opacity: "1",

        transform: "scale(1)",

        zIndex: "99999",

        pointerEvents: "none",

        transition:
            "left 0.65s cubic-bezier(.2,.8,.3,1), " +
            "top 0.65s cubic-bezier(.2,.8,.3,1), " +
            "width 0.65s ease, " +
            "height 0.65s ease, " +
            "opacity 0.65s ease, " +
            "transform 0.65s ease"

    });


    /* Preserve visual proportions */

    if (flyingProduct.tagName === "IMG") {

        flyingProduct.style.objectFit = "cover";

    }


    document.body.appendChild(flyingProduct);


    /* Force browser to register initial position */

    flyingProduct.offsetWidth;


    /* =====================================================
       CALCULATE DESTINATION
       ===================================================== */

    const targetX =
        targetRect.left +
        targetRect.width / 2 -
        15;

    const targetY =
        targetRect.top +
        targetRect.height / 2 -
        15;


    /* =====================================================
       ANIMATE
       ===================================================== */

    requestAnimationFrame(() => {

        Object.assign(flyingProduct.style, {

            left: targetX + "px",

            top: targetY + "px",

            width: "30px",

            height: "30px",

            opacity: "0.15",

            transform: "scale(0.25)"

        });

    });


    /* =====================================================
       CLEAN UP
       ===================================================== */

    flyingProduct.addEventListener(
        "transitionend",
        function(event) {

            if (event.propertyName === "transform") {

                flyingProduct.remove();

            }

        },
        { once: true }
    );


    /* Fallback cleanup */

    setTimeout(() => {

        if (flyingProduct.isConnected) {

            flyingProduct.remove();

        }

    }, 900);

}

/* =========================================================
   ADD / REPLACE PRODUCT IN CHECKOUT
   ========================================================= */

function saveProductToCheckout(
  card,
  quantity,
  mode = "replace"
) {

  const productId =
    String(card.dataset.productId);

  const productName =
    card.dataset.productName || "";

  const price =
    Number(card.dataset.price);

  const stock =
    Number(card.dataset.stock);

  const unit =
    card.dataset.unit || "Each";


  quantity = Number(quantity);


  if (
    !Number.isFinite(quantity) ||
    quantity <= 0
  ) {
    return false;
  }


  /*
   * Keep everything on quarter
   * increments.
   */

  quantity =
    Math.round(quantity * 4) / 4;


  /*
   * Cannot sell more than stock.
   */

  if (quantity > stock) {
    return false;
  }


  /*
   * =======================================================
   * EACH PRODUCTS
   *
   * These ADD to the existing quantity.
   * =======================================================
   */

  if (isEachUnit(unit)) {

    if (saleItems[productId]) {

      let newQuantity =
        Number(
          saleItems[productId].quantity
        ) + quantity;


      newQuantity =
        Math.round(
          newQuantity * 4
        ) / 4;


      if (newQuantity > stock) {
        return false;
      }


      saleItems[productId].quantity =
        newQuantity;
      updateSalesCounter();

    } 
    else {

      saleItems[productId] = {

        id: productId,

        name: productName,

        price: price,

        stock: stock,

        unit: unit,

        quantity: quantity

      };
      updateSalesCounter();

    }

  }


  /*
   * =======================================================
   * MEASURED PRODUCTS
   *
   * These REPLACE the existing quantity.
   * =======================================================
   */

  else {

    saleItems[productId] = {

      id: productId,

      name: productName,

      price: price,

      stock: stock,

      unit: unit,

      /*
       * IMPORTANT:
       *
       * This is the newly selected
       * quantity.
       *
       * It REPLACES the previous one.
       */

      quantity: quantity
      

    };
    updateSalesCounter();

  }


  /*
   * Update checkout immediately.
   */

  renderCheckoutList();

  return true;
}


/* =========================================================
   RENDER CHECKOUT
   ========================================================= */

function renderCheckoutList() {

  const checkoutItems =
    document.getElementById(
      "checkoutItems"
    );

  if (!checkoutItems) {
    return;
  }


  checkoutItems.innerHTML = "";


  let itemsTotal = 0;


  Object.values(saleItems)
    .forEach(item => {

      const quantity =
        Number(item.quantity);

      const price =
        Number(item.price);


      const itemTotal =
        price * quantity;


      itemsTotal +=
        itemTotal;


      const row =
        document.createElement("div");


      row.className =
        "summary-row checkout-item";


      row.dataset.productId =
        item.id;


      /*
       * Product name.
       */

      const nameSpan =
        document.createElement("span");


      nameSpan.className =
        "checkout-item-name";


      nameSpan.textContent =
        getCheckoutProductName(item);


      /*
       * Price.
       */

      const priceSpan =
        document.createElement("span");


      priceSpan.className =
        "checkout-item-price";


      priceSpan.textContent =
        "KES " +
        itemTotal.toLocaleString(
          "en-KE",
          {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
          }
        );


      row.appendChild(nameSpan);

      row.appendChild(priceSpan);


      checkoutItems.appendChild(row);

    });


  updateSaleTotals(itemsTotal);
  updateEmptyListMessage();
}


/* =========================================================
  POS DATABASE CHECKOUT
  ========================================================= */

document.addEventListener("DOMContentLoaded", function () {

  const checkoutButton =
      document.getElementById("checkoutButton");

  const checkoutError =
      document.getElementById("checkoutError");

  if (!checkoutButton) {
      return;
  }


  checkoutButton.addEventListener(
      "click",
      function (event) {

          event.preventDefault();


          /* =============================================
              CLEAR PREVIOUS ERROR
              ============================================= */

          if (checkoutError) {

              checkoutError.style.display =
                  "none";

              checkoutError.innerHTML =
                  "";

          }


          /* =============================================
              CHECK CART
              ============================================= */

          const items =
              Object.values(saleItems);

          if (!items.length) {
                  

              showCheckoutError(
                  `<i class="fa-solid fa-circle-exclamation"></i> There are no products in the checkout list!`
              );

              return;

          }


          /* =============================================
              PAYMENT METHOD
              ============================================= */

          const paymentInput =
              document.querySelector(
                  'input[name="pmethod"]:checked'
              );

          if (!paymentInput) {

              showCheckoutError(
                `<i class="fa-solid fa-circle-exclamation"></i> Please select how the customer paid!`
              );

              return;

          }


          const paymentMethod =
              paymentInput.value;


          /* =============================================
              PREPARE CART
              ============================================= */

          const cart =
              items.map(item => {

                  return {

                      id:
                          String(item.id),

                      quantity:
                          Number(item.quantity)

                  };

              });


          /* =============================================
              DISABLE BUTTON
              ============================================= */

          checkoutButton.disabled =
              true;

          checkoutButton.classList.add(
              "processing"
          );


          /*
            * Keep the original button text.
            */
          const originalHTML =
              checkoutButton.innerHTML;

          checkoutButton.innerHTML =
              "Processing...";


          /* =============================================
              SEND TO /sellerpage
              ============================================= */

          const formData =
              new FormData();

          formData.append(
              "action",
              "checkout_sale"
          );

          formData.append(
              "payment_method",
              paymentMethod
          );

          formData.append(
              "cart",
              JSON.stringify(cart)
          );


          fetch(
              "/sellerpage",
              {
                  method: "POST",
                  body: formData
              }
          )

          .then(response => {

              return response.json();

          })

          .then(data => {

              /*
                * =========================================
                * CHECK PHP RESPONSE
                * =========================================
                */

              if (!data.success) {

                  showCheckoutError(
                      data.message ||
                      `<i class="fa-solid fa-circle-exclamation"></i> Checkout failed!`
                  );

                  return;

              }


              /*
                * =========================================
                * CHECKOUT SUCCESS
                * =========================================
                */

              /*
                * Clear the POS cart.
                */
              Object.keys(
                  saleItems
              ).forEach(productId => {

                  delete saleItems[
                      productId
                  ];

              });


              /*
                * Restore every card's visual stock
                * from the database value that was
                * originally loaded into data-stock.
                *
                * IMPORTANT:
                *
                * We don't want to restore the old
                * stock after a successful checkout.
                *
                * Instead reload the page so the
                * stock comes directly from the
                * database.
                */
              window.location.reload();

          })

          .catch(error => {

              console.error(
                  "Checkout error:",
                  error
              );

              showCheckoutError(
                  `<i class="fa-solid fa-circle-exclamation"></i> Unable to complete checkout. Please try again!`
              );

          })

          .finally(() => {

              checkoutButton.disabled =
                  false;

              checkoutButton.classList.remove(
                  "processing"
              );

              checkoutButton.innerHTML =
                  originalHTML;

          });

      }
  );


  /* =====================================================
      DISPLAY CHECKOUT ERROR
      ===================================================== */

  function showCheckoutError(message) {

      if (!checkoutError) {
          return;
      }

      checkoutError.innerHTML =
          message;

      checkoutError.style.display =
          "block";

  }

});

/* =========================================================
   UPDATE TOTALS
   ========================================================= */

function updateSaleTotals(itemsTotal) {

  itemsTotal =
    Number(itemsTotal) || 0;


  const deliveryFees = 0;

  const promotions = 0;


  const finalTotal =
    itemsTotal +
    deliveryFees -
    promotions;


  const itemsTotalElement =
    document.getElementById(
      "itemsTotal ksh"
    );


  const finalTotalElement =
    document.getElementById(
      "finalTotal"
    );


  const checkoutTotalElement =
    document.getElementById(
      "checkoutTotal"
    );


  const formattedItemsTotal =
    "KES " +
    itemsTotal.toLocaleString(
      "en-KE",
      {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
      }
    );


  const formattedFinalTotal =
    "KES " +
    finalTotal.toLocaleString(
      "en-KE",
      {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
      }
    );


  if (itemsTotalElement) {

    itemsTotalElement.textContent =
      formattedItemsTotal;

  }


  if (finalTotalElement) {

    finalTotalElement.textContent =
      formattedFinalTotal;

  }


  if (checkoutTotalElement) {

    checkoutTotalElement.textContent =
      formattedFinalTotal;

  }
}

/* =========================================================
   DELETE ORDER
========================================================= */

document.addEventListener(
    'click',
    async function (event) {

        const deleteButton =
            event.target.closest('.ordDlte');

        if (!deleteButton) {
            return;
        }


        event.preventDefault();


        /* -------------------------------------------------
           GET ORDER ID
        ------------------------------------------------- */

        const orderId =
            deleteButton.dataset.orderId;


        if (!orderId) {

            showNotification(
                'Unable to identify this order.',
                3000,
                'error'
            );

            return;
        }


        /* -------------------------------------------------
           CONFIRM DELETION
        ------------------------------------------------- */

        const confirmed =
            window.confirm(
                'Are you sure you want to delete this order?'
            );


        if (!confirmed) {
            return;
        }


        /* -------------------------------------------------
           PREVENT DOUBLE CLICK
        ------------------------------------------------- */

        if (deleteButton.disabled) {
            return;
        }


        deleteButton.disabled = true;

        deleteButton.classList.add(
            'processing'
        );


        const originalHTML =
            deleteButton.innerHTML;


        deleteButton.innerHTML =
            '<i class="fa-solid fa-spinner fa-spin"></i>';


        try {

            /* ---------------------------------------------
               SEND DELETE REQUEST
               --------------------------------------------- */

            const formData =
                new FormData();


            formData.append(
                'action',
                'delete_order'
            );


            formData.append(
                'order_id',
                orderId
            );


            const response =
                await fetch(
                    '/sellerpage',
                    {
                        method: 'POST',
                        body: formData,
                        credentials: 'same-origin'
                    }
                );


            const data =
                await response.json();


            /* ---------------------------------------------
               CHECK RESPONSE
               --------------------------------------------- */

            if (!data.success) {

                throw new Error(
                    data.message ||
                    'Unable to delete the order.'
                );
            }


            /* ---------------------------------------------
               REMOVE ROW FROM TABLE
               --------------------------------------------- */

            const row =
                deleteButton.closest('tr');


            if (row) {

                row.remove();

            }


            /* ---------------------------------------------
               RELOAD AFTER SHORT DELAY
               
               This makes sure:
               - statistics update
               - order count updates
               - totals update
               - stock is fetched again
               - deleted order disappears
               --------------------------------------------- */

            setTimeout(
                function () {

                    window.location.reload();

                },
                700
            );


        } catch (error) {

            console.error(
                'Delete order error:',
                error
            );


            showNotification(
                error.message ||
                'Unable to delete the order.',
                4000,
                'error'
            );


            /* ---------------------------------------------
               RESTORE BUTTON
               --------------------------------------------- */

            deleteButton.disabled =
                false;

            deleteButton.classList.remove(
                'processing'
            );

            deleteButton.innerHTML =
                originalHTML;
        }
    }
);

/* =========================================================
   CLOSE ALL POPUPS
   ========================================================= */

function closeAllAdjustPopups() {

  document
    .querySelectorAll(".adjust-popup")
    .forEach(popup => {

      popup.classList.remove("active");

    });
}


/* =========================================================
   RESET PRODUCT CALCULATOR
   ========================================================= */
function resetProductCalculator(card) {

  card.dataset.adjustQuantity =
      "0";

  card.dataset.editingCheckout =
      "false";

  const quantityValue =
      card.querySelector(
          ".quantity-value"
      );

  if (quantityValue) {

      quantityValue.textContent =
          "0";
      updateAdjustmentUnit(card);
          
  

  }

  /*
    * Hide current adjustment
    * and Add to list button.
    */
  updateSalesCounter();
  updateAdjustmentControls(card);
}

/* =========================================================
  MOBILE SALES COUNTER
  TOGGLE SALES GRID / CHECKOUT FORM
  ========================================================= */

document.addEventListener("DOMContentLoaded", function () {

  const salesCounter =
      document.querySelector("#sellerMain .salesCounter");

  const salesGrid =
      document.querySelector("#sellerMain .sales-grid");

  const checkoutForm =
      document.querySelector("#sellerMain form.cardFSales");


  if (!salesCounter || !salesGrid || !checkoutForm) {
      return;
  }


  salesCounter.addEventListener("click", function () {

      /*
        * Only activate on small screens
        */
      if (
          !window.matchMedia("(max-width: 625px)").matches
      ) {
          return;
      }


      /*
        * Currently showing SALES GRID
        * → show CHECKOUT
        */

      if (salesGrid.style.display !== "none") {

          /*
            * Fade/slide sales grid out
            */
          salesGrid.style.transition =
              "opacity 0.25s ease, transform 0.25s ease";

          salesGrid.style.opacity = "0";
          salesGrid.style.transform =
              "translateX(-15px)";


          setTimeout(function () {

              salesGrid.style.display = "none";

              /*
                * Prepare checkout just outside view
                */
              checkoutForm.style.display = "block";
              checkoutForm.style.opacity = "0";
              checkoutForm.style.transform =
                  "translateX(15px)";

              checkoutForm.style.transition =
                  "opacity 0.25s ease, transform 0.25s ease";


              /*
                * Start checkout animation
                */
              requestAnimationFrame(function () {

                  checkoutForm.style.opacity = "1";
                  checkoutForm.style.transform =
                      "translateX(0)";

              });

          }, 150);

      }


      /*
        * Currently showing CHECKOUT
        * → show SALES GRID
        */

      else {

          /*
            * Fade/slide checkout out
            */
          checkoutForm.style.transition =
              "opacity 0.25s ease, transform 0.25s ease";

          checkoutForm.style.opacity = "0";
          checkoutForm.style.transform =
              "translateX(15px)";


          setTimeout(function () {

              checkoutForm.style.display = "none";


              /*
                * Prepare sales grid
                */
              salesGrid.style.display = "grid";
              salesGrid.style.opacity = "0";
              salesGrid.style.transform =
                  "translateX(-15px)";

              salesGrid.style.transition =
                  "opacity 0.25s ease, transform 0.25s ease";


              /*
                * Start grid animation
                */
              requestAnimationFrame(function () {

                  salesGrid.style.opacity = "1";
                  salesGrid.style.transform =
                      "translateX(0)";

              });

          }, 150);

      }

  });

});

/* =========================================================
UPDATE ADJUSTMENT CONTROLS VISIBILITY
========================================================= */
function updateAdjustmentControls(card) {

  if (!card) {
      return;
  }

  const currentQuantity =
      Number(
          card.dataset.adjustQuantity || 0
      );

  const originalQuantity =
      Number(
          card.dataset.originalAdjustment || 0
      );

  const currentAdjustment =
      card.querySelector(
          ".current-adjustment"
      );

  const addListButton =
      card.querySelector(
          ".add-list-btn"
      );

  /*
    * Current adjustment is visible whenever
    * there is a quantity.
    */
  if (currentAdjustment) {

      currentAdjustment.style.display =
          currentQuantity > 0
              ? ""
              : "none";

  }

  /*
    * ADD TO LIST rules:
    *
    * NEW PRODUCT:
    * 0 → greater than 0 = show button
    *
    * EXISTING PRODUCT:
    * unchanged = hide button
    * changed    = show button
    */
  const quantityChanged =
      currentQuantity !== originalQuantity;

  const shouldShowAddButton =
      currentQuantity > 0 &&
      quantityChanged;

  if (addListButton) {

      addListButton.style.display =
          shouldShowAddButton
              ? ""
              : "none";

  }
}

/* =========================================================
OPEN MEASURED PRODUCT CALCULATOR
========================================================= */
function openMeasuredProductCalculator(card) {

    const productId =
        String(card.dataset.productId);

    /*
     * Remaining stock available for
     * adding to the checkout.
     */
    const availableStock =
        getAvailableStock(card);

    /*
     * Existing quantity already in checkout.
     */
    const existingQuantity =
        saleItems[productId]
            ? Number(saleItems[productId].quantity || 0)
            : 0;

    /*
     * If there is NO remaining stock
     * and this product is NOT already
     * in checkout, reject the tap.
     */
    if (
        availableStock <= 0 &&
        existingQuantity <= 0
    ) {

        shakeProductForStock(card);

        return;

    }

    /*
     * If product is already in checkout,
     * load its current quantity.
     */
    if (existingQuantity > 0) {

        card.dataset.adjustQuantity =
            String(existingQuantity);
        card.dataset.originalAdjustment = String(existingQuantity);

        card.dataset.editingCheckout =
            "true";

        const quantityValue =
            card.querySelector(
                ".quantity-value"
            );

        if (quantityValue) {

            quantityValue.textContent =
                formatQuantity(
                    existingQuantity
                );
            updateAdjustmentUnit(card);

        }
        /*
        * Existing checkout quantity is
        * greater than zero, therefore
        * show the current adjustment and
        * Add to list button.
        */
        updateAdjustmentControls(card);

    }

    else {

      card.dataset.adjustQuantity =
          "0";

      card.dataset.originalAdjustment =
          "0";

      card.dataset.editingCheckout =
          "false";

      const quantityValue =
          card.querySelector(
              ".quantity-value"
          );

      if (quantityValue) {

          quantityValue.textContent =
              "0";
          updateAdjustmentUnit(card);

      }

      updateAdjustmentControls(card);
    }

    positionAdjustPopup(card);

    closeAllAdjustPopups();

    /*
     * Open this popup.
     */
    const popup =
        card.querySelector(
            ".adjust-popup"
        );

    if (popup) {

        popup.classList.add("active");

    }
}

window.addEventListener("scroll", function() {

    const activePopup =
        document.querySelector(".adjust-popup.active");

    if (!activePopup) return;

    const card = activePopup.closest(".cardContainer");

    if (card) {
        positionAdjustPopup(card);
    }

}, true);

/* =========================================================
   INITIALIZE
   ========================================================= */

document.addEventListener(
  "DOMContentLoaded",
  () => {


    /*
     * Initialize all product cards.
     */

      document
      .querySelectorAll(
          ".cardContainer"
      )
      .forEach(card => {

          /*
            * Keep database/original stock
            * untouched.
            */
          const originalStock =
              Number(card.dataset.stock) || 0;

          /*
            * Create temporary POS stock.
            */
          card.dataset.availableStock =
              String(originalStock);

          card.dataset.adjustQuantity =
              "0";

          card.dataset.editingCheckout =
              "false";

          /*
            * Make sure the visible UI
            * starts with the original stock.
            */
          updateProductStockUI(card);
          updateAdjustmentControls(card);

      });


    /* =====================================================
       PRODUCT CARD CLICK
       ===================================================== */

    document
      .querySelectorAll(
        ".productSalesCard"
      )
      .forEach(productCard => {


        productCard.addEventListener(
          "click",
          function(event) {

            event.stopPropagation();


            const card =
              this.closest(
                ".cardContainer"
              );


            if (!card) {
              return;
            }

            const availableStock =
              getAvailableStock(card);


            /*
            * OUT OF STOCK / NO UI STOCK LEFT
            */

            if (
              !Number.isFinite(availableStock) ||
              availableStock <= 0
            ) {

              shakeProductForStock(card);

              return;

            }


            const unit =
              card.dataset.unit ||
              "Each";


            const image =
              this.querySelector("img");


            /* =================================================
               EACH PRODUCT
               =================================================
               
               Every click means:
               
               existing quantity + 1
               
               ================================================= */

              if (
                isEachUnit(unit)
              ) {

                const availableStock =
                  getAvailableStock(card);


                /*
                * No products left.
                */

                if (
                  availableStock < 1
                ) {

                  shakeProductForStock(card);

                  return;

                }


                const added =
                  saveProductToCheckout(
                    card,
                    1,
                    "add"
                  );


                if (!added) {
                  return;
                }

                /*
                * Subtract one from UI stock.
                *
                * Database is NOT changed.
                */

                card.dataset.availableStock =
                    String(
                        availableStock - 1
                    );

                /*
                * Update the visible stock immediately.
                *
                * This happens at the same time
                * the product is sent toward checkout.
                */
                updateProductStockUI(card);

                /*
                * Fly immediately.
                */

                if (card) {
                    requestAnimationFrame(() => {
                        flyProductToCheckout(
                            card,
                            card.dataset.productId
                        );
                    });
                }


                return;
              }


            /* =================================================
               MEASURED PRODUCT
               =================================================
               
               Open calculator.
               
               If already in checkout,
               load existing quantity.
               
               ================================================= */

            openMeasuredProductCalculator(
              card
            );

          }
        );

      });


    /* =====================================================
       CALCULATOR ADJUSTMENT BUTTONS
       ===================================================== */

    document
      .querySelectorAll(
        ".adjust-btn"
      )
      .forEach(button => {


        button.addEventListener(
          "click",
          function(event) {

            event.stopPropagation();


            const card =
              this.closest(
                ".cardContainer"
              );


            if (!card) {
              return;
            }


            const quantityValue =
              card.querySelector(
                ".quantity-value"
              );


            if (!quantityValue) {
              return;
            }


            const stock =
                getAvailableStock(card);

            const productId =
                String(card.dataset.productId);

            const existingQuantity =
                saleItems[productId]
                    ? Number(
                        saleItems[productId].quantity || 0
                    )
                    : 0;


            /*
             * READ THE REAL NUMERIC
             * VALUE.
             *
             * NEVER read:
             *
             * "2½"
             *
             * from quantityValue.
             */

            let currentQuantity =
              Number(
                card.dataset.adjustQuantity ||
                0
              );


            if (
              !Number.isFinite(
                currentQuantity
              )
            ) {

              currentQuantity = 0;

            }


            const adjustment =
              Number(
                this.dataset.value
              );


            /*
             * RESET.
             */

            if (
              adjustment === 0
            ) {

              currentQuantity = 0;

            }


            /*
             * ADD / SUBTRACT.
             */

            else {

              currentQuantity +=
                adjustment;

            }


            /*
             * Force quarter precision.
             */

            currentQuantity =
              Math.round(
                currentQuantity * 4
              ) / 4;


            /*
             * Never negative.
             */

            if (
              currentQuantity < 0
            ) {

              currentQuantity = 0;

            }


            const originalStockUp =
                Number(
                    card.dataset.stock || 0
                );

            /*
            * Maximum allowed quantity is the
            * actual stock from the database.
            */
            if (
                currentQuantity > originalStockUp
            ) {

                currentQuantity =
                    originalStockUp;

            }


            /*
             * Save numeric value.
             */

            card.dataset.adjustQuantity =
              String(
                currentQuantity
              );

            updateAdjustmentControls(card);
            /*
             * Display fraction.
             */

            quantityValue.textContent =
              formatQuantity(
                currentQuantity
              );
            /*
            * Update singular/plural unit.
            */

            updateAdjustmentUnit(card);
            /*
            * Calculate the stock currently represented
            * by the adjustment.
            *
            * For an existing checkout item, the old
            * quantity is temporarily returned to stock.
            */

            const originalStock =
                Number(
                    card.dataset.stock || 0
                );

            const currentCheckoutQuantity =
                saleItems[productId]
                    ? Number(
                        saleItems[productId].quantity || 0
                    )
                    : 0;


            /*
            * Available stock after the current
            * adjustment is applied.
            */

            const previewStock =
                originalStock -
                currentQuantity;


            /*
            * Update temporary UI stock.
            */

            card.dataset.availableStock =
                String(
                    Math.max(
                        0,
                        previewStock
                    )
                );


            /*
            * Update number AND colour.
            */

            updateProductStockUI(card);

          }
        );

      });


    /* =====================================================
       ADD TO LIST
       ===================================================== */

    document
      .querySelectorAll(
        ".add-list-btn"
      )
      .forEach(button => {


        button.addEventListener(
          "click",
          function(event) {

            event.stopPropagation();


            const card =
              this.closest(
                ".cardContainer"
              );


            if (!card) {
              return;
            }


            const quantity =
              Number(
                card.dataset.adjustQuantity ||
                0
              );


            /*
            * Must have a quantity.
            */

            if (
              !Number.isFinite(quantity) ||
              quantity <= 0
            ) {

              return;

            }
            
            const originalStock =
                Number(
                    card.dataset.stock || 0
                );

            /*
            * Product currently in checkout?
            */
            const productId =
                String(
                    card.dataset.productId
                );

            const existingItem =
                saleItems[productId];

            const oldQuantity =
                existingItem
                    ? Number(existingItem.quantity || 0)
                    : 0;

            /*
            * Measured products can never exceed
            * original stock.
            */
            const availableForReplacement =
                originalStock;


            /*
            * Requested quantity is greater
            * than what is actually available.
            */

            if (
              quantity >
              availableForReplacement
            ) {

              shakeProductForStock(card);

              return;

            }


            const image =
              card.querySelector(
                ".productSalesCard img"
              );


            /*
             * =================================================
             * MEASURED PRODUCTS
             *
             * SAVE = REPLACE
             *
             * =================================================
             */

              const added =
                saveProductToCheckout(
                  card,
                  quantity,
                  "replace"
                );

              if (!added) {
                return;
              }


              /*
              * Update remaining UI stock.
              *
              * The old checkout quantity has
              * already been returned to the
              * available amount above.
              */
              card.dataset.availableStock =
                  String(
                      Math.max(
                          0,
                          originalStock -
                          quantity
                      )
                  );

              updateProductStockUI(card);


            /*
            * Fly after checkout has been updated.
            */

            if (card) {
                requestAnimationFrame(() => {
                    flyProductToCheckout(
                        card,
                        card.dataset.productId
                    );
                });
            }


            /*
             * Reset calculator.
             */

            resetProductCalculator(
              card
            );


            /*
             * Hide popup.
             */

            const popup =
              card.querySelector(
                ".adjust-popup"
              );


            if (popup) {

              popup.classList.remove("active");

            }

          }
        );

      });


    /* =====================================================
       RESET CHECKOUT
       ===================================================== */

    const resetButton =
      document.querySelector(
        ".reset-btn"
      );


    if (resetButton) {

      resetButton.addEventListener(
        "click",
        function(event) {

          event.preventDefault();
          /*
          * CLEAR CHECKOUT ERROR
          */
          const checkoutError =
              document.getElementById("checkoutError");

          if (checkoutError) {
              checkoutError.innerHTML = "";
              checkoutError.style.display = "none";
          }

          /*
           * Clear checkout.
           */

          Object.keys(
            saleItems
          ).forEach(productId => {

            delete saleItems[
              productId
            ];

          });


          /*
           * Clear calculator states.
           */

          document
            .querySelectorAll(
              ".cardContainer"
            )
            .forEach(card => {

              resetProductCalculator(
                card
              );
              card.dataset.availableStock = card.dataset.stock;
              updateProductStockUI(card);

            });


          /*
           * Close calculators.
           */

          closeAllAdjustPopups();


          /*
           * Redraw empty checkout.
           */

          renderCheckoutList();

        }
      );

    }


    /*
     * Initial empty checkout.
     */

    renderCheckoutList();

  }
);

function positionAdjustPopup(card) {
    const popup = card.querySelector(".adjust-popup");
    if (!popup) return;

    const rect = card.getBoundingClientRect();

    const popupWidth = popup.offsetWidth || 315;
    const popupHeight = popup.offsetHeight;

    const spacing = 10;
    const edge = 10;

    // Center popup relative to product card
    let left = rect.left + (rect.width / 2) - (popupWidth / 2);

    // Keep popup within viewport
    left = Math.max(edge, Math.min(left, window.innerWidth - popupWidth - edge));

    // Determine whether popup should open above or below
    const spaceBelow = window.innerHeight - rect.bottom;
    const spaceAbove = rect.top;

    let top;

    if (spaceBelow >= popupHeight + spacing || spaceBelow >= spaceAbove) {
        top = rect.bottom + spacing;
        popup.classList.remove("opens-above");
    } else {
        top = rect.top - popupHeight - spacing - 6;
        popup.classList.add("opens-above");
    }

    // Keep popup within viewport
    top = Math.max(edge, Math.min(top, window.innerHeight - popupHeight - edge));

    popup.style.left = `${left}px`;
    popup.style.top = `${top}px`;

    // Position arrow toward the horizontal center of the product card
    const cardCenter = rect.left + (rect.width / 2);
    const arrowLeft = cardCenter - left - 11;

    popup.style.setProperty(
        "--arrow-left",
        `${Math.max(12, Math.min(arrowLeft, popupWidth - 28))}px`
    );
}

/* =========================================================
   CLOSE OLD POPUP WHEN CLICKING A DIFFERENT PRODUCT CARD
   ========================================================= */

document.addEventListener("click", function (event) {

    const clickedInsidePopup = event.target.closest(".adjust-popup");
    const clickedCard = event.target.closest(".cardContainer");

    // Clicking inside the currently open calculator:
    // Do not close it.
    if (clickedInsidePopup) {
        return;
    }

    // Get all currently active calculators.
    const activePopups = document.querySelectorAll(".adjust-popup.active");

    activePopups.forEach(function (popup) {

        const popupCard = popup.closest(".cardContainer");

        // Close the popup if the user clicked a different card
        // OR clicked anywhere outside the cards.
        if (!clickedCard || clickedCard !== popupCard) {
            popup.classList.remove("active");
            popup.classList.remove("opens-above");
        }

    });

}, true);

function updateEmptyListMessage() {

const checkoutItems =
  document.getElementById("checkoutItems");

const emptyMessage =
  document.querySelector(".emptyListP");

if (!checkoutItems || !emptyMessage) {
  return;
}


/*
  * Check whether there are
  * products currently in the list.
  */

const hasProducts =
  checkoutItems.children.length > 0;


/*
  * Hide message when products exist.
  * Show it when the list is empty.
  */

emptyMessage.style.display =
  hasProducts ? "none" : "flex";
}

/* =========================================================
   DAILY STATS
   TYPEWRITER + TRANSFORM
========================================================= */

document.addEventListener("DOMContentLoaded", function () {

    const stats = document.querySelectorAll(
        ".daily-stat-item"
    );

    if (!stats.length) {
        return;
    }


    let current = 0;


    /*
     * Save the original text of every message.
     */
    const messages = Array.from(stats).map(function (stat) {

        return stat.textContent
            .trim()
            .replace(/\s+/g, " ");

    });


    /*
     * Hide everything initially.
     */
    stats.forEach(function (stat) {

        stat.style.display = "none";

    });


    /* =====================================================
       TYPEWRITER
    ===================================================== */

    function typewriter(stat, text, callback) {

        stat.style.display = "block";

        stat.classList.remove(
            "transform",
            "show"
        );

        stat.classList.add(
            "typewriter"
        );

        stat.textContent = "";

        let position = 0;

        const speed = 45;


        function write() {

            if (position < text.length) {

                stat.textContent +=
                    text.charAt(position);

                position++;

                setTimeout(
                    write,
                    speed
                );

                return;
            }


            /*
             * Finished typing.
             *
             * Leave message visible for
             * five seconds.
             */

            setTimeout(function () {

                callback();

            }, 5000);

        }


        write();

    }


    /* =====================================================
       TRANSFORM
    ===================================================== */

    function transform(stat, text, callback) {

        stat.classList.remove(
            "typewriter"
        );

        stat.classList.add(
            "transform"
        );

        stat.textContent = text;

        /*
         * First make it visible in the DOM,
         * but keep it at the bottom.
         */
        stat.style.display = "block";


        /*
         * Force browser reflow.
         */
        void stat.offsetWidth;


        /*
         * Now trigger the transition.
         */
        requestAnimationFrame(function () {

            stat.classList.add(
                "show"
            );

        });


        /*
         * Leave it visible for 5 seconds.
         */
        setTimeout(function () {

            callback();

        }, 5600);

    }


    /* =====================================================
       NEXT MESSAGE
    ===================================================== */

    function nextMessage() {

        /*
         * Hide every message.
         */
        stats.forEach(function (stat) {

            stat.style.display = "none";

            stat.classList.remove(
                "typewriter",
                "transform",
                "show"
            );

        });


        const stat =
            stats[current];

        const text =
            messages[current];


        /*
         * 0, 2, 4... = TYPEWRITER
         *
         * 1, 3, 5... = TRANSFORM
         */

        if (current % 2 === 0) {

            typewriter(
                stat,
                text,
                goNext
            );

        } else {

            transform(
                stat,
                text,
                goNext
            );

        }

    }


    /* =====================================================
       GO TO NEXT
    ===================================================== */

    function goNext() {

        current++;

        if (current >= stats.length) {
            current = 0;
        }

        nextMessage();

    }


    /* =====================================================
       START
    ===================================================== */

    nextMessage();

});

/* =========================================================
  CUSTOM GROUP HANDLING
========================================================= */

document.addEventListener('DOMContentLoaded', function () {

    const companyCategorySelect =
        document.querySelector('select[name="category"]');

    const customCategorySelect =
        document.getElementById('customCategorySelect');

    /*
     * Product's currently saved custom category ID.
     *
     * This comes from:
     * data-selected-category-id="..."
     */
    const savedCustomCategoryId =
        customCategorySelect.dataset.selectedCategoryId || '';

    const customCategorySelectRow =
        document.getElementById('customCategorySelectRow');

    const newCustomCategoryRow =
        document.getElementById('newCustomCategoryRow');

    const newCustomCategory =
        document.getElementById('newCustomCategory');

    const newCustomCategoryBtn =
        document.getElementById('newCustomCategoryBtn');

    const cancelNewCustomCategoryBtn =
        document.getElementById('cancelNewCustomCategoryBtn');

    const customCategoryMessage =
        document.getElementById('customCategoryMessage');


    /*
    ============================================================
        HELPERS
    ============================================================
    */

    function hideMessage() {
        customCategoryMessage.style.display = 'none';
    }


    function showMessage() {
        customCategoryMessage.style.display = 'block';
    }


    function showInputMode() {

        customCategorySelectRow.style.display = 'none';

        newCustomCategoryRow.style.display = 'flex';

        /*
         * Default input mode.
         */
        cancelNewCustomCategoryBtn.style.display = 'none';
    }


    function showSelectMode() {

        newCustomCategoryRow.style.display = 'none';

        customCategorySelectRow.style.display = 'flex';

        cancelNewCustomCategoryBtn.style.display = 'none';
    }


    function showAddNewMode() {

        /*
         * IMPORTANT:
         *
         * Clear the selected custom category.
         *
         * This prevents the form from submitting both:
         *
         * custom_category_id = old group
         * new_custom_category = new group
         *
         * when the seller is creating a new group.
         */
        customCategorySelect.value = '';

        customCategorySelectRow.style.display = 'none';

        newCustomCategoryRow.style.display = 'flex';

        cancelNewCustomCategoryBtn.style.display = 'inline-flex';

        newCustomCategory.focus();
    }


    /*
    ============================================================
        LOAD GROUPS FOR SELECTED COMPANY CATEGORY
    ============================================================
    */

    function loadCustomCategories() {

        const companyCategory =
            companyCategorySelect.value.trim();


        /*
        --------------------------------------------------------
            NO COMPANY CATEGORY
        --------------------------------------------------------
        */

        if (!companyCategory) {

            customCategorySelect.innerHTML =
                '<option value="">-- Select Group Name --</option>';

            customCategorySelect.value = '';

            newCustomCategory.value = '';

            showInputMode();

            showMessage();

            return;
        }


        /*
        --------------------------------------------------------
            COMPANY CATEGORY SELECTED
        --------------------------------------------------------
        */

        hideMessage();


        /*
         * Find groups belonging to this company category.
         */
        const groups = customCategories.filter(function (group) {

            return (
                String(group.company_category)
                    .trim()
                    .toLowerCase()
                ===
                companyCategory
                    .toLowerCase()

                &&

                (
                    group.parent_id === null ||
                    group.parent_id === '' ||
                    typeof group.parent_id === 'undefined'
                )
            );

        });


        /*
        --------------------------------------------------------
            EXISTING CUSTOM GROUPS
        --------------------------------------------------------
        */

        if (groups.length > 0) {

            customCategorySelect.innerHTML =
                '<option value="">-- Select Group Name --</option>';


            groups.forEach(function (group) {

                const option =
                    document.createElement('option');

                option.value =
                    group.custom_category_id;

                option.textContent =
                    group.name;


                /*
                 * =================================================
                 * EDIT MODE:
                 * Automatically select the product's saved group.
                 * =================================================
                 */
                if (
                    savedCustomCategoryId !== '' &&
                    String(group.custom_category_id) ===
                    String(savedCustomCategoryId)
                ) {

                    option.selected = true;
                }


                customCategorySelect.appendChild(option);

            });


            /*
             * Existing groups:
             *
             * SELECT + ADD
             */
            showSelectMode();

        }


        /*
        --------------------------------------------------------
            NO EXISTING CUSTOM GROUPS
        --------------------------------------------------------
        */

        else {

            customCategorySelect.innerHTML =
                '<option value="">-- Select Group Name --</option>';

            customCategorySelect.value = '';

            showInputMode();

        }

    }


    /*
    ============================================================
        COMPANY CATEGORY CHANGED
    ============================================================
    */

    companyCategorySelect.addEventListener('change', function () {

        /*
         * The seller has changed the general category.
         *
         * Therefore the old custom group must no longer
         * remain selected.
         */
        customCategorySelect.value = '';

        newCustomCategory.value = '';

        loadCustomCategories();

    });


    /*
    ============================================================
        USER CLICKS / FOCUSES NEW GROUP INPUT
    ============================================================
    */

    newCustomCategory.addEventListener('focus', function () {

        if (!companyCategorySelect.value.trim()) {

            showMessage();

            companyCategorySelect.focus();

            return;
        }

        hideMessage();

    });


    /*
    ============================================================
        USER TYPES A NEW GROUP
    ============================================================
    */

    newCustomCategory.addEventListener('input', function () {

        /*
         * If the seller is typing a new group,
         * the existing SELECT value must be empty.
         */
        if (newCustomCategory.value.trim() !== '') {

            customCategorySelect.value = '';

            /*
             * IMPORTANT:
             *
             * Hide Cancel while typing.
             */
            cancelNewCustomCategoryBtn.style.display =
                'none';

        } else {

            /*
             * If the seller deletes everything,
             * restore Cancel because they are still
             * in "Add New Group" mode.
             */
            if (
                customCategorySelectRow.style.display === 'none'
            ) {

                cancelNewCustomCategoryBtn.style.display =
                    'inline-flex';

            }

        }

    });


    /*
    ============================================================
        ADD NEW GROUP BUTTON
    ============================================================
    */

    newCustomCategoryBtn.addEventListener('click', function () {

        /*
         * General category is required first.
         */
        if (!companyCategorySelect.value.trim()) {

            showMessage();

            companyCategorySelect.focus();

            return;
        }

        hideMessage();

        /*
         * Clear existing selected group.
         */
        customCategorySelect.value = '';

        /*
         * Open new group input.
         */
        showAddNewMode();

    });


    /*
    ============================================================
        CANCEL NEW GROUP
    ============================================================
    */

    cancelNewCustomCategoryBtn.addEventListener('click', function () {

        /*
         * Clear typed group.
         */
        newCustomCategory.value = '';

        /*
         * Reload existing groups.
         *
         * In EDIT MODE this will again select the
         * product's originally saved group.
         */
        loadCustomCategories();

    });


    /*
    ============================================================
        FORM SUBMISSION
    ============================================================
    */

    const form = customCategorySelect.closest('form');

    if (form) {

        form.addEventListener('submit', function () {

            const typedGroup =
                newCustomCategory.value.trim();

            /*
             * =================================================
             * NEW GROUP
             * =================================================
             *
             * Seller typed a new group.
             *
             * Make absolutely sure the old SELECT value
             * is not submitted.
             */
            if (typedGroup !== '') {

                customCategorySelect.value = '';

            }

            /*
             * =================================================
             * EXISTING GROUP
             * =================================================
             *
             * If seller selected an existing group,
             * make sure new_custom_category is empty.
             */
            else {

                newCustomCategory.value = '';
            }

        });

    }


    /*
    ============================================================
        INITIAL PAGE STATE
    ============================================================
    */

    if (companyCategorySelect.value.trim() !== '') {

        /*
         * This is particularly important in EDIT MODE.
         *
         * loadCustomCategories() will find the product's
         * saved custom_category_id and mark that option
         * selected.
         */
        loadCustomCategories();

    } else {

        showInputMode();

        hideMessage();

    }

});


/* ============================================================
   MAKETHUB SELLER POS
   SEARCH ACROSS THE ENTIRE STORE
============================================================ */

document.addEventListener('DOMContentLoaded', function () {

    const searchInputs = [
        ...document.querySelectorAll(
            'main#sellerMain [data-store-search]'
        )
    ];

    const clearButtons = [
        ...document.querySelectorAll(
            'main#sellerMain [data-clear-store-search]'
        )
    ];

    const productsGrid = document.getElementById(
        'salesProductsGrid'
    );

    const resultsContainer = document.getElementById(
        'storeSearchResults'
    );

    const resultsText = document.getElementById(
        'storeSearchResultsText'
    );

    const emptyMessage = document.getElementById(
        'storeSearchEmpty'
    );

    const navigationCard = document.getElementById(
        'salesProductsNavigationCard'
    );

    const resetButton = document.getElementById(
        'resetStoreSearch'
    );

    if (!productsGrid || !searchInputs.length) return;

    /*
    ============================================================
        GET ALL PRODUCT CARDS
    ============================================================
    */

    const productCards = [
        ...productsGrid.querySelectorAll('.cardContainer')
    ];

    /*
       Remember existing visibility.

       This allows the previous group/subgroup and pagination
       display to be restored when search is cleared.
    */

    const originalVisibility = new Map();

    productCards.forEach(card => {

        originalVisibility.set(card, {
            display: card.style.display,
            hidden: card.hidden
        });

    });

    const originalNavigationDisplay = navigationCard
        ? navigationCard.style.display
        : '';

    /*
    ============================================================
        NORMALIZE SEARCH TEXT
    ============================================================
    */

    function normalize(value) {

        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .trim();

    }

    /*
    ============================================================
        BUILD PRODUCT SEARCHABLE CONTENT
    ============================================================
    */

    function getProductSearchText(card) {

        const searchableFields = [

            card.dataset.productName,

            card.dataset.productId,

            card.dataset.searchName,

            card.dataset.searchCategory,

            card.dataset.searchBrand,

            card.dataset.searchSku,

            card.dataset.searchBarcode,

            card.dataset.unit,

            card.textContent

        ];

        return normalize(searchableFields.join(' '));

    }

    /*
    ============================================================
        RESTORE ORIGINAL STORE DISPLAY
    ============================================================
    */

    function restoreStore() {

        productCards.forEach(card => {

            const original = originalVisibility.get(card);

            card.style.display = original.display;

            card.hidden = original.hidden;

            card.classList.remove('store-search-hidden');

        });

        if (navigationCard) {

            navigationCard.style.display =
                originalNavigationDisplay;

            navigationCard.classList.remove(
                'store-search-hidden'
            );

        }

        if (resultsContainer) {
            resultsContainer.style.display = 'none';
        }

        if (emptyMessage) {
            emptyMessage.style.display = 'none';
        }

    }

    /*
    ============================================================
        UPDATE CLEAR BUTTONS
    ============================================================
    */

    function updateClearButtons(value) {

        clearButtons.forEach(button => {

            button.classList.toggle(
                'show',
                value.length > 0
            );

        });

    }

    /*
    ============================================================
        SEARCH ENGINE
    ============================================================
    */

    function performStoreSearch(value) {

        const query = normalize(value);

        updateClearButtons(query);

        /*
           No search term:
           Restore original group and pagination state.
        */

        if (!query) {

            restoreStore();

            return;

        }

        /*
           Split multiple words.

           Example:
           "blue cotton"

           Both words must exist in the product information.
        */

        const keywords = query.split(/\s+/).filter(Boolean);

        let matchedCount = 0;

        /*
           Temporarily reveal all products.

           This allows searching beyond the currently selected
           custom group, subgroup or pagination page.
        */

        productCards.forEach(card => {

            card.hidden = false;

            const searchableText = getProductSearchText(card);

            const matches = keywords.every(keyword =>
                searchableText.includes(keyword)
            );

            if (matches) {

                card.style.setProperty(
                    'display',
                    '',
                    'important'
                );

                card.classList.remove('store-search-hidden');

                matchedCount++;

            } else {

                card.style.setProperty(
                    'display',
                    'none',
                    'important'
                );

                card.classList.add('store-search-hidden');

            }

        });

        /*
           Hide pagination while displaying search results.
        */

        if (navigationCard) {

            navigationCard.style.setProperty(
                'display',
                'none',
                'important'
            );

        }

        /*
           Hide the PHP empty-store message while searching.
        */

        const phpEmptyMessage = productsGrid.querySelector(
            '.sales-empty-products'
        );

        if (phpEmptyMessage) {
            phpEmptyMessage.style.display = 'none';
        }

        /*
           Display number of matching products.
        */

        if (resultsContainer) {

            resultsContainer.style.display = 'block';

        }

        if (resultsText) {

            resultsText.textContent =
                matchedCount === 1
                    ? '1 matching product found!'
                    : matchedCount + ' matching products found!';

        }

        /*
           No matching products.
        */

        if (emptyMessage) {

            emptyMessage.style.display =
                matchedCount === 0 ? 'block' : 'none';

        }

    }

    /*
    ============================================================
        SYNCHRONIZE DESKTOP AND MOBILE SEARCH
    ============================================================
    */

    searchInputs.forEach(input => {

        input.addEventListener('input', function () {

            /*
               Synchronize both search boxes.
            */

            searchInputs.forEach(otherInput => {

                if (otherInput !== input) {

                    otherInput.value = input.value;

                }

            });

            performStoreSearch(input.value);

        });

        input.addEventListener('focus', function () {

            searchInputs.forEach(otherInput => {

                if (otherInput !== input) {

                    otherInput.value = input.value;

                }

            });

        });

    });

    /*
    ============================================================
        CLEAR SEARCH
    ============================================================
    */

    function clearStoreSearch() {

        searchInputs.forEach(input => {

            input.value = '';

        });

        performStoreSearch('');

    }

    clearButtons.forEach(button => {

        button.addEventListener('click', clearStoreSearch);

    });

    if (resetButton) {

        resetButton.addEventListener(
            'click',
            clearStoreSearch
        );

    }

    /*
    ============================================================
        ESCAPE KEY
    ============================================================
    */

    searchInputs.forEach(input => {

        input.addEventListener('keydown', function(e) {

            if (e.key === 'Escape') {

                clearStoreSearch();

                input.blur();

            }

        });

    });

});


/* =========================================================
  PRICE INPUT MESSAGES
  ========================================================= */

const buyingPrice = document.getElementById("buyingPrice");
const sellingPrice = document.getElementById("sellingPrice");
const originalPrice = document.getElementById("originalPrice");

const buyingPriceMessage =
  document.getElementById("buyingPriceMessage");

const sellingPriceMessage =
  document.getElementById("sellingPriceMessage");

const originalPriceMessage =
  document.getElementById("originalPriceMessage");


if (buyingPrice && buyingPriceMessage) {

  buyingPrice.addEventListener("focus", function () {
      buyingPriceMessage.style.display = "block";
  });

  buyingPrice.addEventListener("blur", function () {
      buyingPriceMessage.style.display = "none";
  });

}


if (sellingPrice && sellingPriceMessage) {

  sellingPrice.addEventListener("focus", function () {
      sellingPriceMessage.style.display = "block";
  });

  sellingPrice.addEventListener("blur", function () {
      sellingPriceMessage.style.display = "none";
  });

}

if (originalPrice && originalPriceMessage) {

  originalPrice.addEventListener("focus", function () {
      originalPriceMessage.style.display = "block";
  });

  originalPrice.addEventListener("blur", function () {
      originalPriceMessage.style.display = "none";
  });

}


(function () {
    'use strict';

    // =====================================================
    // 1. DOM ELEMENTS
    // =====================================================

    const form = document.querySelector('form[enctype="multipart/form-data"]');

    if (!form) return;

    const radios = form.querySelectorAll(
        'input[name="representation"]'
    );

    const imageOption = document.getElementById('repImageOption');
    const colorOption = document.getElementById('repColorOption');
    const shapeOption = document.getElementById('repShapeOption');

    const colorPanel = document.getElementById('colorPanel');
    const shapePanel = document.getElementById('shapePanel');

    const colorPicker = document.getElementById('colorPicker');
    const colorValue = document.getElementById('colorValue');

    const shapeButtons = form.querySelectorAll('.shape-btn');

    const photoInput = document.getElementById('representationPhoto');
    const photoPreview = document.getElementById('photoPreview');
    const photoPreviewImage = document.getElementById('photoPreviewImage');
    const removePhoto = document.getElementById('removePhoto');

    // =====================================================
    // 2. HIDDEN INPUTS FOR BACKEND SUBMISSION
    // =====================================================

    function createHiddenInput(name, id) {

        let input = form.querySelector('#' + id);

        if (!input) {
            input = document.createElement('input');

            input.type = 'hidden';
            input.name = name;
            input.id = id;

            form.appendChild(input);
        }

        return input;
    }

    const colorInput = createHiddenInput(
        'product_color',
        'representationColorValue'
    );

    const shapeInput = createHiddenInput(
        'product_shape',
        'representationShapeValue'
    );

    // =====================================================
    // 3. DEFAULT REPRESENTATION VALUES
    // =====================================================

    let selectedShape = '';
    let previewObjectURL = null;

    colorInput.value = colorPicker
        ? colorPicker.value.toUpperCase()
        : '#3D6CE0';

    shapeInput.value = '';

    // =====================================================
    // 4. REPRESENTATION SWITCHING
    // =====================================================

    function updateRepresentation(value) {

        // Remove active states
        [imageOption, colorOption, shapeOption].forEach(option => {
            if (option) option.classList.remove('active');
        });

        // Hide color and shape panels
        colorPanel?.classList.add('hidden');
        shapePanel?.classList.add('hidden');

        // Hide image-specific content
        if (imageOption) {

            imageOption.querySelectorAll(
                '.photo-buttons, #photoPreview, .note'
            ).forEach(element => {
                element.classList.add('hidden');
            });

        }

        // Activate selected representation
        switch (value) {

            case 'image':

                imageOption?.classList.add('active');

                if (imageOption) {
                    imageOption.querySelectorAll(
                        '.photo-buttons, #photoPreview, .note'
                    ).forEach(element => {
                        element.classList.remove('hidden');
                    });
                }

                break;

            case 'color':

                colorOption?.classList.add('active');

                colorPanel?.classList.remove('hidden');

                break;

            case 'shape':

                shapeOption?.classList.add('active');

                shapePanel?.classList.remove('hidden');

                break;
        }
    }

    // Listen to representation radio buttons
    radios.forEach(radio => {

        radio.addEventListener('change', function () {

            if (this.checked) {
                updateRepresentation(this.value);
            }

        });

    });

    // =====================================================
    // 5. IMAGE PREVIEW
    // =====================================================

    function showImagePreview(file) {

        if (!file) return;

        // Validate file type
        const allowedTypes = [
            'image/jpeg',
            'image/png',
            'image/webp'
        ];

        if (!allowedTypes.includes(file.type)) {

            notify('Only JPG, PNG and WEBP images are allowed.');

            photoInput.value = '';

            return;
        }

        // Maximum 10MB
        if (file.size > 10 * 1024 * 1024) {

            notify('Image must not exceed 10MB.');

            photoInput.value = '';

            return;
        }

        // Release previous preview URL
        if (previewObjectURL) {
            URL.revokeObjectURL(previewObjectURL);
        }

        previewObjectURL = URL.createObjectURL(file);

        photoPreviewImage.src = previewObjectURL;

        photoPreview.style.display = 'block';

        photoPreview.classList.remove('hidden');
    }

    if (photoInput) {

        photoInput.addEventListener('change', function () {

            const file = this.files[0];

            if (file) {

                showImagePreview(file);

                // Automatically select IMAGE representation
                const imageRadio = form.querySelector(
                    'input[name="representation"][value="image"]'
                );

                if (imageRadio) {

                    imageRadio.checked = true;

                    updateRepresentation('image');

                }

            }

        });

    }

    // =====================================================
    // 6. REMOVE SELECTED IMAGE
    // =====================================================

    if (removePhoto) {

        removePhoto.addEventListener('click', function () {

            if (photoInput) {
                photoInput.value = '';
            }

            photoPreviewImage.src = '';

            photoPreview.style.display = 'none';

            photoPreview.classList.add('hidden');

            if (previewObjectURL) {

                URL.revokeObjectURL(previewObjectURL);

                previewObjectURL = null;
            }

        });

    }

    // =====================================================
    // 7. COLOR PICKER
    // =====================================================

    function updateColor() {

        if (!colorPicker) return;

        const selectedColor = colorPicker.value.toUpperCase();

        if (colorValue) {
            colorValue.textContent = selectedColor;
        }

        colorInput.value = selectedColor;
    }

    if (colorPicker) {

        colorPicker.addEventListener('input', updateColor);

        // Initial color
        updateColor();
    }

    // =====================================================
    // 8. SHAPE SELECTOR
    // =====================================================

    shapeButtons.forEach(button => {

        button.addEventListener('click', function () {

            // Remove previous selection
            shapeButtons.forEach(btn => {
                btn.classList.remove('active');
            });

            // Activate selected shape
            this.classList.add('active');

            selectedShape = this.dataset.shape;

            // Store selected shape for PHP
            shapeInput.value = selectedShape;

        });

    });
    // =====================================================
    // SHAPE SELECTION
    // =====================================================
    const productShapeInput = document.getElementById('productShape');

    shapeButtons.forEach(button => {

        button.addEventListener('click', function () {

            shapeButtons.forEach(btn => {
                btn.classList.remove('active');
            });

            this.classList.add('active');

            productShapeInput.value = this.dataset.shape;

        });

    });
    // =====================================================
    // 9. NOTIFICATION HELPER
    // =====================================================

    function notify(message) {

        if (typeof window.showNotification === 'function') {

            window.showNotification(message, 3000, 'warning');

        } else if (typeof window.showToast === 'function') {

            window.showToast(message);

        } else {

            console.warn(message);

        }
    }

    // =====================================================
    // 10. FORM SUBMISSION DATA
    // =====================================================

    form.addEventListener('submit', function () {

        const selectedRadio = form.querySelector(
            'input[name="representation"]:checked'
        );

        if (!selectedRadio) return;

        // Synchronize values before PHP receives the form
        colorInput.value = colorPicker
            ? colorPicker.value.toUpperCase()
            : '';

        shapeInput.value = selectedShape;

    });

    // =====================================================
    // 11. INITIALIZE REPRESENTATION
    // =====================================================

    const initiallySelected = form.querySelector(
        'input[name="representation"]:checked'
    );

    updateRepresentation(
        initiallySelected ? initiallySelected.value : 'image'
    );

})();

/* =========================================================
   ORDER SHEET
========================================================= */

const orderSheet = document.getElementById('orderSheet');
const closeOrderSheet = document.getElementById('closeOrderSheet');

const sheetOrderNumber =
    document.getElementById('sheetOrderNumber');

const sheetOrderDate =
    document.getElementById('sheetOrderDate');

const sheetCustomerName =
    document.getElementById('sheetCustomerName');

const sheetCustomerPhone =
    document.getElementById('sheetCustomerPhone');

const sheetItems =
    document.getElementById('sheetItems');

const sheetSubtotal =
    document.getElementById('sheetSubtotal');

const sheetTotal =
    document.getElementById('sheetTotal');

const sheetPaymentMethod =
    document.getElementById('sheetPaymentMethod');

const sheetPaymentStatus =
    document.getElementById('sheetPaymentStatus');

const printReceiptButton =
    document.getElementById('printReceiptButton');


/* =========================================================
  FORMAT CURRENCY
========================================================= */

function formatKES(amount) {

  const value = Number(amount || 0).toLocaleString(
      'en-KE',
      {
          minimumFractionDigits: 2,
          maximumFractionDigits: 2
      }
  );

  return `KES&nbsp;${value}`;
}

/* =========================================================
  FORMAT QUANTITY AS WHOLE NUMBER / MIXED FRACTION
========================================================= */

function formatQuantityValue(value) {

  let quantity = Number(value || 0);

  if (!Number.isFinite(quantity)) {
      quantity = 0;
  }

  /*
    * Remove tiny floating-point errors.
    *
    * Example:
    * 0.499999999 → 0.5
    */
  quantity =
      Math.round(quantity * 1000) / 1000;


  /*
    * Whole number
    *
    * 1
    * 2
    * 10
    */
  if (Number.isInteger(quantity)) {

      return quantity.toLocaleString(
          'en-KE'
      );
  }


  /*
    * Separate whole number from fraction.
    *
    * Example:
    *
    * 2.5
    * whole = 2
    * fraction = 0.5
    */
  const whole =
      Math.floor(quantity);

  const fraction =
      Math.round(
          (quantity - whole) * 4
      ) / 4;


  /*
    * Common fractions
    */
  const fractionMap = {

      0.25: '¼',

      0.5: '½',

      0.75: '¾'
  };


  const fractionText =
      fractionMap[fraction] || '';


  /*
    * No fraction
    */
  if (!fractionText) {

      return quantity.toLocaleString(
          'en-KE',
          {
              maximumFractionDigits: 0
          }
      );
  }


  /*
    * Fraction less than one
    *
    * 0.25 → ¼
    * 0.5  → ½
    * 0.75 → ¾
    */
  if (whole === 0) {

      return fractionText;
  }


  /*
    * Mixed fraction
    *
    * 1.25 → 1 ¼
    * 2.5  → 2 ½
    * 4.75 → 4 ¾
    */
  return (
      whole.toLocaleString('en-KE') +
      ' ' +
      fractionText
  );
}


/* =========================================================
  FORMAT ORDER QUANTITY + UNIT
========================================================= */

function formatOrderQuantity(item) {

  const quantity =
      Number(item.quantity || 0);

  const saleType =
      String(
          item.sale_type || ''
      )
      .trim()
      .toLowerCase();

  let unit =
      String(
          item.unit || ''
      ).trim();


  /* -----------------------------------------------------
      EACH
  ----------------------------------------------------- */

  if (
      saleType === 'each' ||
      !unit ||
      unit.toLowerCase() === 'each'
  ) {

      return (
          'x' +
          formatQuantityValue(quantity)
      );
  }


  /* -----------------------------------------------------
      NORMALIZE UNIT
  ----------------------------------------------------- */

  const unitMap = {

      'kg': 'Kg',
      'kgs': 'Kg',
      'kilogram': 'Kg',
      'kilograms': 'Kg',

      'g': 'Gram',
      'gram': 'Gram',
      'grams': 'Gram',

      'l': 'Liter',
      'liter': 'Liter',
      'litre': 'Liter',
      'liters': 'Liter',
      'litres': 'Liter',

      'm': 'Meter',
      'meter': 'Meter',
      'metre': 'Meter',
      'meters': 'Meter',
      'metres': 'Meter',

      'cm': 'Centimeter',
      'centimeter': 'Centimeter',
      'centimetre': 'Centimeter',
      'centimeters': 'Centimeter',
      'centimetres': 'Centimeter',

      'inch': 'Inch',
      'inches': 'Inch',

      'tone': 'Tone',
      'tones': 'Tone',

      'dozen': 'Dozen',
      'dozens': 'Dozen',

      'set': 'Set',
      'sets': 'Set',

      'plate': 'Plate',
      'plates': 'Plate',

      'cup': 'Cup',
      'cups': 'Cup',

      'gallon': 'Gallon',
      'gallons': 'Gallon',

      'roll': 'Roll',
      'rolls': 'Roll',

      'm²': 'm²',
      'm2': 'm²'
  };


  const normalizedUnit =
      unitMap[
          unit.toLowerCase()
      ] || (
          unit.charAt(0).toUpperCase() +
          unit.slice(1).toLowerCase()
      );


  /* -----------------------------------------------------
      FORMAT QUANTITY
  ----------------------------------------------------- */

  const formattedQuantity =
      formatQuantityValue(quantity);


  /* -----------------------------------------------------
      KG
  ----------------------------------------------------- */

  if (
      normalizedUnit === 'Kg'
  ) {

      return (
          formattedQuantity +
          ' ' +
          (
              quantity > 1
                  ? 'Kgs'
                  : 'Kg'
          )
      );
  }


  /* -----------------------------------------------------
      ALL OTHER MEASUREMENTS
  ----------------------------------------------------- */

  let displayUnit =
      normalizedUnit;


  /*
    * Pluralize full unit names.
    *
    * Symbols such as m² are not pluralized.
    */

  if (quantity > 1) {

      if (
          displayUnit !== 'm²' &&
          !displayUnit.toLowerCase().endsWith('s')
      ) {

          displayUnit += 's';
      }
  }


  return (
      formattedQuantity +
      ' ' +
      displayUnit
  );
}

/* =========================================================
   ESCAPE HTML
========================================================= */

function escapeHTML(value) {

    const div = document.createElement('div');

    div.textContent = value ?? '';

    return div.innerHTML;
}


/* =========================================================
   PRODUCT IMAGE
========================================================= */

function getOrderImage(path) {

    if (!path) {
        return 'Images/Makethub Logo.png';
    }

    return path;
}


/* =========================================================
   OPEN ORDER SHEET
========================================================= */

async function openOrderSheet(orderId) {

    if (!orderId) {
        return;
    }


    /*
     * Show loading state immediately.
     */

    sheetOrderNumber.textContent = 'Loading order...';

    sheetOrderDate.textContent = '';

    sheetCustomerName.textContent = 'Loading...';

    sheetCustomerPhone.textContent = '';

    sheetItems.innerHTML = `
        <div class="empty-orders">
            <i class="fa-solid fa-spinner fa-spin"></i>
            <div>Loading order details...</div>
        </div>
    `;

    sheetSubtotal.textContent = 'KES 0.00';

    sheetTotal.textContent = 'KES 0.00';

    sheetPaymentMethod.textContent = 'Loading...';

    sheetPaymentStatus.textContent = 'Loading...';

    /*
     * Open sheet immediately.
     */

    showOrderSheet();

    try {

        const formData = new FormData();

        formData.append(
            'action',
            'get_order_details'
        );

        formData.append(
            'order_id',
            orderId
        );


        const response = await fetch(
            window.location.href,
            {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            }
        );


        const data = await response.json();


        if (!data.success) {

            throw new Error(
                data.message ||
                'Unable to load order.'
            );
        }


        renderOrderSheet(
            data.order,
            data.items
        );


    } catch (error) {

        console.error(
            'Order sheet error:',
            error
        );


        sheetItems.innerHTML = `
            <div class="empty-orders">
                <i class="fa-solid fa-circle-exclamation"></i>
                <div>
                    ${escapeHTML(
                        error.message ||
                        'Unable to load order details.'
                    )}
                </div>
            </div>
        `;
    }
}

/* =========================================================
  RENDER ORDER SHEET
========================================================= */

function renderOrderSheet(order, items) {

  /*
    * Header
    */

  sheetOrderNumber.textContent =
      '#' + order.order_code;

  sheetOrderDate.textContent =
      order.formatted_date;


  /*
    * Customer
    */

  sheetCustomerName.textContent =
      order.buyer_name ||
      'Walk-in customer';


  /*
    * Walk-in customer has no phone.
    */

  if (
      order.buyer_phone &&
      String(order.buyer_phone).trim() !== ''
  ) {

      sheetCustomerPhone.textContent =
          order.buyer_phone;

      sheetCustomerPhone.style.display =
          '';

  } else {

      sheetCustomerPhone.textContent =
          '';

      sheetCustomerPhone.style.display =
          'none';
  }


  /*
    * Items
    */

  if (!items || items.length === 0) {

      sheetItems.innerHTML = `
          <div class="empty-orders">
              <i class="fa-solid fa-box-open"></i>
              <div>No products found in this order.</div>
          </div>
      `;

  } else {

      sheetItems.innerHTML = items.map(
          function(item) {

              const image =
                  getOrderImage(
                      item.image_path
                  );

              const quantity =
                  formatOrderQuantity(item);

              return `
                  <div class="sheet-item">

                      <div class="sheet-item-image">

                          <img
                              src="${escapeHTML(image)}"
                              alt="${escapeHTML(item.product_name)}"
                              onerror="
                                  this.src='Images/Makethub Logo.png';
                              "
                          >

                      </div>


                      <div class="sheet-item-info">

                          <div class="sheet-item-name">
                              ${escapeHTML(
                                  item.product_name
                              )}
                          </div>

                          <div class="sheet-item-meta">
                              ${escapeHTML(quantity)}
                          </div>

                      </div>


                      <div class="sheet-item-price">
                          ${formatKES(item.subtotal)}
                      </div>

                  </div>
              `;
          }
      ).join('');
  }


  /*
    * Totals
    */

  sheetSubtotal.innerHTML =
      formatKES(order.subtotal);

  sheetTotal.innerHTML =
      formatKES(order.total);


  /*
    * Payment
    */

  sheetPaymentMethod.textContent =
      capitalizePaymentMethod(
          order.payment_method
      );

  sheetPaymentStatus.textContent =
      order.payment_status;


  /*
    * Prepare receipt
    */

  populatePrintableReceipt(
      order,
      items
  );
}

/* =========================================================
  PAYMENT METHOD
========================================================= */

function capitalizePaymentMethod(method) {

  if (!method) {
      return 'Unknown';
  }

  const value = String(method)
      .trim()
      .toLowerCase();

  if (value === 'cash') {
      return 'Cash';
  }

  if (
      value === 'mpesa' ||
      value === 'mpesa transfer' ||
      value === 'mpesa_transfer'
  ) {
      return 'M-Pesa';
  }

  return value
      .replace(/_/g, ' ')
      .replace(/\b\w/g, function(char) {
          return char.toUpperCase();
      });
}
/* =========================================================
  ORDER DETAILS CLICK
  ALL TABLES
========================================================= */

document.addEventListener(
  'click',
  function (event) {

      const trigger =
          event.target.closest(
              '.order-details-trigger'
          );

      if (!trigger) {
          return;
      }

      const orderId =
          trigger.getAttribute('data-order-id');

      console.log(
          'Order details clicked:',
          {
              table: trigger.closest('table')?.id,
              orderId: orderId,
              trigger: trigger
          }
      );

      if (!orderId) {
          console.warn(
              'Missing order ID.',
              trigger
          );
          return;
      }

      openOrderSheet(orderId);

  },
  true
);

/* =========================================================
  ORDER DETAILS KEYBOARD SUPPORT
========================================================= */

document.addEventListener(
  'keydown',
  function(event) {

      if (
          event.key !== 'Enter' &&
          event.key !== ' '
      ) {
          return;
      }


      const trigger =
          event.target.closest(
              '.order-details-trigger'
          );

      if (!trigger) {
          return;
      }


      event.preventDefault();


      const orderId =
          trigger.dataset.orderId;


      if (orderId) {
          openOrderSheet(orderId);
      }
  }
);

function showOrderSheet() {

    if (!orderSheet) {
        console.error(
            'Order sheet element #orderSheet was not found.'
        );
        return;
    }

    orderSheet.classList.add('active');

    slsDetlsOverlay?.classList.add('active');
}


/* =========================================================
   CLOSE ORDER SHEET
========================================================= */

function closeOrderSheetNow() {

    if (orderSheet) {
        orderSheet.classList.remove('active');
    }

    slsDetlsOverlay?.classList.remove('active');
}

closeOrderSheet?.addEventListener(
'click',
closeOrderSheetNow
);

const slsDetlsOverlay =
  document.getElementById(
      'slsDetlsOverlay'
  );

slsDetlsOverlay?.addEventListener(
  'click',
  closeOrderSheetNow
);

/* =========================================================
  RECEIPT CUSTOMER NAME
========================================================= */

function getReceiptCustomerName(order) {

  /*
    * Seller POS checkout
    */
  if (!order.buyer_id) {
      return 'Customer';
  }


  /*
    * Online buyer
    */
  return order.buyer_name || 'Customer';
}

/* =========================================================
  POPULATE PRINT RECEIPT
========================================================= */

function populatePrintableReceipt(
  order,
  items
) {

  const receiptNumber =
      document.getElementById(
          'printReceiptNumber'
      );

  const receiptDate =
      document.getElementById(
          'printReceiptDate'
      );

  const printCustomerName =
      document.getElementById(
          'printCustomerName'
      );

  const printShopName =
      document.getElementById(
          'printShopName'
      );

  const printItems =
      document.getElementById(
          'printItems'
      );


  /* -----------------------------------------------------
      SHOP NAME
  ----------------------------------------------------- */

  if (printShopName) {

      printShopName.textContent =
          String(
              order.shop_name ||
              'MAKETHUB'
          ).toUpperCase();
  }


  /* -----------------------------------------------------
      ORDER NUMBER
  ----------------------------------------------------- */

  if (receiptNumber) {

      receiptNumber.textContent =
          '#' + order.order_code;
  }


  /* -----------------------------------------------------
      DATE
  ----------------------------------------------------- */

  if (receiptDate) {

      receiptDate.textContent =
          order.receipt_date;
  }


  /* -----------------------------------------------------
      CUSTOMER
  ----------------------------------------------------- */

  if (printCustomerName) {

      printCustomerName.textContent =
          getReceiptCustomerName(order);
  }


  /* -----------------------------------------------------
      ITEMS
  ----------------------------------------------------- */

  if (printItems) {

      printItems.innerHTML =
          (items || []).map(
              function(item) {

                  const quantity =
                      formatOrderQuantity(item);

                  return `
                      <div>

                          <span>
                              ${escapeHTML(
                                  item.product_name
                              )}
                              ${escapeHTML(
                                  quantity
                              )}
                          </span>

                          <strong>
                              ${formatKES(
                                  item.subtotal
                              )}
                          </strong>

                      </div>
                  `;
              }
          ).join('');
  }


  /* -----------------------------------------------------
      SUBTOTAL
  ----------------------------------------------------- */

  const receiptSummary =
      document.querySelector(
          '#printReceipt .slSbSumry'
      );

  if (receiptSummary) {

      const subtotalRow =
          receiptSummary.querySelector(
              '.total-row'
          );

      if (subtotalRow) {

          const spans =
              subtotalRow.querySelectorAll(
                  'span'
              );

          if (spans.length >= 2) {

              spans[1].innerHTML =
                  formatKES(
                      order.subtotal
                  );
          }
      }
  }


  /* -----------------------------------------------------
      TOTAL
  ----------------------------------------------------- */

  const totalStrong =
      document.querySelector(
          '#printReceipt .totalFDiv strong'
      );

  if (totalStrong) {

      totalStrong.innerHTML =
          formatKES(
              order.total
          );
  }


  /* -----------------------------------------------------
      PAYMENT METHOD
  ----------------------------------------------------- */

  const totalFDiv =
      document.querySelector(
          '#printReceipt .totalFDiv'
      );

  if (totalFDiv) {

      const paymentRows =
          totalFDiv.querySelectorAll(
              'div'
          );

      if (paymentRows.length >= 2) {

          const paymentValue =
              paymentRows[1].querySelector(
                  'span:last-child'
              );

          if (paymentValue) {

              paymentValue.textContent =
                  capitalizePaymentMethod(
                      order.payment_method
                  );
          }
      }
  }
}

/* =========================================================
  PRINT RECEIPT
========================================================= */

let originalReceiptParent = null;
let originalReceiptNextSibling = null;
let originalReceiptDisplay = '';


/* =========================================================
  PREPARE RECEIPT
========================================================= */

function prepareReceiptForPrinting() {

  const receipt =
      document.getElementById('printReceipt');

  if (!receipt) {

      console.error(
          'Cannot print: #printReceipt was not found.'
      );

      return false;
  }


  /*
    * Save the original location.
    */
  originalReceiptParent =
      receipt.parentNode;

  originalReceiptNextSibling =
      receipt.nextSibling;


  /*
    * Save original display value.
    */
  originalReceiptDisplay =
      receipt.style.display;


  /*
    * Move receipt directly into BODY.
    *
    * This removes it from:
    *
    * .container
    * .buyerMain
    * .order-sheet
    * overlays
    * transforms
    * overflow:hidden
    * etc.
    */
  document.body.appendChild(receipt);


  /*
    * Show receipt.
    */
  receipt.style.display = 'block';


  /*
    * Remove anything that could cause clipping.
    */
  receipt.style.position = 'static';
  receipt.style.transform = 'none';
  receipt.style.overflow = 'visible';


  return true;
}


/* =========================================================
  RESTORE RECEIPT
========================================================= */

function restoreReceiptAfterPrinting() {

  const receipt =
      document.getElementById('printReceipt');

  if (
      !receipt ||
      !originalReceiptParent
  ) {
      return;
  }


  /*
    * Restore original position.
    */
  if (
      originalReceiptNextSibling &&
      originalReceiptNextSibling.parentNode ===
          originalReceiptParent
  ) {

      originalReceiptParent.insertBefore(
          receipt,
          originalReceiptNextSibling
      );

  } else {

      originalReceiptParent.appendChild(
          receipt
      );
  }


  /*
    * Restore original inline styles.
    */
  receipt.style.display =
      originalReceiptDisplay;

  receipt.style.position = '';
  receipt.style.transform = '';
  receipt.style.overflow = '';


  /*
    * Clear references.
    */
  originalReceiptParent = null;
  originalReceiptNextSibling = null;
  originalReceiptDisplay = '';
}


/* =========================================================
  PRINT BUTTON
========================================================= */

printReceiptButton?.addEventListener(
  'click',
  function () {

      const ready =
          prepareReceiptForPrinting();

      if (!ready) {
          return;
      }


      /*
        * Allow the browser to finish moving
        * and rendering the receipt first.
        */
      requestAnimationFrame(function () {

          requestAnimationFrame(function () {

              window.print();

          });

      });

  }
);


/* =========================================================
  RESTORE AFTER PRINT
========================================================= */

window.addEventListener(
  'afterprint',
  function () {

      restoreReceiptAfterPrinting();

  }
);


/* =========================================================
  BATTERY PERCENTAGE LOGIC
========================================================= */
function initializeStoreBattery() {

  if (
      typeof SUBSCRIPTION_DATA ===
      "undefined"
  ) {
      return;
  }

  const battery =
      document.getElementById(
          "daysBattery"
      );

  const fill =
      document.getElementById(
          "daysBatteryFill"
      );

  if (!battery || !fill) {
      return;
  }

  const percent =
      Number(
          SUBSCRIPTION_DATA
          .batteryPercent || 0
      );

  fill.style.width =
      percent + "%";

  battery.classList.remove(
      "low",
      "critical",
      "empty"
  );

  if (percent <= 0) {

      battery.classList.add(
          "empty"
      );

  } else if (percent <= 15) {

      battery.classList.add(
          "critical"
      );

  } else if (percent <= 40) {

      battery.classList.add(
          "low"
      );

  }
}

document.addEventListener(
  "DOMContentLoaded",
  function () {

      initializeStoreBattery();

  }
);