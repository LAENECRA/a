
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ABN88 Party Needs</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
:root {
    --pink: #ff347d;
    --orange: #ffa51e;
    --teal: #43c2c1;
    --purple: #9875ed;
    --ink: #303951;
    --muted: #68738e;
    --page: #fff8fb;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

body {
    font-family: 'Poppins', sans-serif;
    background: var(--page);
    color: var(--ink);
}

a {
    text-decoration: none;
}

/* NAVIGATION */

.site-header {
    width: min(1240px, calc(100% - 36px));
    min-height: 72px;
    margin: 14px auto;
    padding: 10px 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    background: white;
    border-radius: 20px;
    box-shadow: 0 10px 30px rgba(48,57,81,.08);
    position: sticky;
    top: 10px;
    z-index: 20;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    color: var(--pink);
    font-size: 19px;
    font-weight: 800;
}

.brand-mark {
    width: 46px;
    height: 46px;
    display: grid;
    place-items: center;
    border-radius: 15px;
    color: white;
    background: linear-gradient(135deg,var(--pink),var(--orange));
    font-size: 22px;
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 25px;
}

.nav-links a {
    color: var(--ink);
    font-size: 13px;
    font-weight: 600;
}

.nav-links a:hover {
    color: var(--pink);
}

.nav-links .login-link {
    color: white;
    background: linear-gradient(105deg,var(--pink),var(--orange));
    padding: 11px 23px;
    border-radius: 30px;
}

.menu-toggle {
    display: none;
    border: none;
    background: #fff0f5;
    color: var(--pink);
    width: 42px;
    height: 42px;
    border-radius: 12px;
    cursor: pointer;
}

/* HOMEPAGE BANNER */

.hero {
    width: min(1240px, calc(100% - 36px));
    min-height: 500px;
    margin: 18px auto 34px;
    padding: 70px clamp(25px,6vw,82px);
    display: grid;
    grid-template-columns: 1.05fr .95fr;
    align-items: center;
    gap: 30px;
    border-radius: 34px;
    background: linear-gradient(115deg,#fff0f6,#fff8ec,#eafafa);
    position: relative;
    overflow: hidden;
}

.hero-copy {
    position: relative;
    z-index: 2;
}

.eyebrow {
    display: inline-flex;
    padding: 8px 15px;
    margin-bottom: 19px;
    border-radius: 30px;
    color: #b42361;
    background: #ffe0ec;
    font-size: 11px;
    font-weight: 800;
}

.hero h1 {
    font-size: clamp(38px,5vw,62px);
    line-height: 1.12;
    letter-spacing: -2px;
    margin-bottom: 17px;
}

.hero h1 span {
    color: var(--pink);
}

.hero-description {
    max-width: 520px;
    color: var(--muted);
    font-size: 15px;
    line-height: 1.85;
    margin-bottom: 27px;
}

.hero-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.btn {
    min-height: 49px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 0 23px;
    border-radius: 30px;
    font-size: 13px;
    font-weight: 700;
    transition: .2s;
}

.btn:hover {
    transform: translateY(-3px);
}

.btn-primary {
    color: white;
    background: linear-gradient(105deg,var(--pink),var(--orange));
}

.btn-light {
    color: var(--teal);
    background: white;
    border: 1px solid #b9e9e7;
}

/* BANNER ILLUSTRATION */

.hero-art {
    min-height: 340px;
    display: grid;
    place-items: center;
    position: relative;
}

.party-card {
    width: min(100%,390px);
    min-height: 300px;
    padding: 30px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    text-align: center;
    color: white;
    border-radius: 34px;
    background: linear-gradient(145deg,#ff5595,#ff9b65,#ffc44e);
    box-shadow: 0 24px 50px rgba(255,52,125,.22);
    transform: rotate(3deg);
}

.party-card .big-icon {
    font-size: 88px;
    margin-bottom: 13px;
}

.party-card h2 {
    font-size: 27px;
}

.party-card p {
    font-size: 12px;
    margin-top: 9px;
}

.floating {
    position: absolute;
    display: grid;
    place-items: center;
    width: 66px;
    height: 66px;
    border-radius: 22px;
    background: white;
    box-shadow: 0 10px 30px rgba(48,57,81,.1);
    font-size: 30px;
}

.float-one {
    top: 6px;
    left: 2%;
}

.float-two {
    right: 0;
    top: 30px;
}

.float-three {
    bottom: 5px;
    left: 9%;
}

/* GENERAL SECTIONS */

.container {
    width: min(1180px, calc(100% - 40px));
    margin: auto;
}

.content-section {
    padding: 64px 0;
}

.section-head {
    text-align: center;
    max-width: 720px;
    margin: 0 auto 32px;
}

.section-kicker {
    color: var(--pink);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 1.4px;
    margin-bottom: 8px;
}

.section-head h2 {
    font-size: clamp(26px,3.5vw,36px);
    margin-bottom: 10px;
}

.section-head h2 span {
    color: var(--pink);
}

.section-head p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.8;
}

/* PRODUCT CATALOG */

.catalog {
    background: white;
}

.product-grid {
    display: grid;
    grid-template-columns: repeat(4,minmax(0,1fr));
    gap: 18px;
}

.product-card {
    overflow: hidden;
    background: white;
    border: 1px solid #f2e8ed;
    border-radius: 21px;
    box-shadow: 0 8px 25px rgba(48,57,81,.055);
    transition: .2s;
}

.product-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 14px 35px rgba(48,57,81,.1);
}

.product-art {
    min-height: 170px;
    display: grid;
    place-items: center;
    font-size: 68px;
}

.pink { background: #fff0f5; }
.teal { background: #eafafa; }
.orange { background: #fff5e7; }
.purple { background: #f3efff; }

.product-info {
    padding: 17px;
}

.product-info h3 {
    font-size: 14px;
    margin-bottom: 5px;
}

.product-info p {
    min-height: 38px;
    color: var(--muted);
    font-size: 10px;
    line-height: 1.7;
}

.product-bottom {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    margin-top: 14px;
}

.price {
    color: var(--pink);
    font-size: 16px;
    font-weight: 800;
}

.order-small {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 12px;
    border-radius: 20px;
    color: white;
    background: var(--pink);
    font-size: 10px;
    font-weight: 700;
}

.catalog-note {
    text-align: center;
    color: var(--muted);
    font-size: 11px;
    margin-top: 20px;
}

/* ABOUT AND FEATURES */

.steps-grid,
.feature-grid {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 18px;
}

.info-card {
    padding: 25px;
    background: white;
    border: 1px solid #f1e8ed;
    border-radius: 22px;
    box-shadow: 0 8px 25px rgba(48,57,81,.045);
}

.info-icon {
    width: 54px;
    height: 54px;
    display: grid;
    place-items: center;
    margin-bottom: 15px;
    border-radius: 17px;
    color: white;
    background: linear-gradient(135deg,var(--pink),var(--orange));
    font-size: 22px;
}

.info-card h3 {
    font-size: 15px;
    margin-bottom: 7px;
}

.info-card p {
    color: var(--muted);
    font-size: 11px;
    line-height: 1.8;
}

.features-section {
    background: white;
}

.feature-grid {
    grid-template-columns: repeat(4,minmax(0,1fr));
}

/* CONTACT */

.contact-section {
    padding: 62px 0;
    color: white;
    background: linear-gradient(115deg,#ff347d,#ff786b,#ffb51e);
}

.contact-inner {
    display: grid;
    grid-template-columns: 1fr 1fr;
    align-items: center;
    gap: 35px;
}

.contact-copy .section-kicker {
    color: #fff2b9;
}

.contact-copy h2 {
    font-size: clamp(27px,4vw,39px);
    margin-bottom: 12px;
}

.contact-copy p {
    font-size: 12px;
    line-height: 1.8;
}

.contact-panel {
    padding: 25px;
    color: var(--ink);
    background: white;
    border-radius: 24px;
    box-shadow: 0 15px 35px rgba(105,39,62,.15);
}

.contact-panel h3 {
    font-size: 16px;
    margin-bottom: 15px;
}

.contact-line {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 11px 0;
    border-bottom: 1px solid #f0edf0;
    font-size: 12px;
}

.contact-line i {
    width: 20px;
    color: var(--pink);
    text-align: center;
}

.contact-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 17px;
}

.contact-actions .btn {
    flex: 1;
    min-width: 140px;
}

.btn-facebook {
    color: white;
    background: #1877f2;
}

.btn-call {
    color: white;
    background: #20a879;
}

.owner {
    color: var(--muted);
    font-size: 10px;
    margin-top: 13px;
}

/* FOOTER */

footer {
    padding: 22px 15px;
    text-align: center;
    color: var(--muted);
    background: white;
    font-size: 10px;
    line-height: 1.8;
}

.footer-brand {
    color: var(--pink);
    font-weight: 800;
}

.floating-call {
    position: fixed;
    right: 20px;
    bottom: 20px;
    z-index: 15;
    width: 54px;
    height: 54px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    color: white;
    background: #20a879;
    font-size: 22px;
}

/* RESPONSIVENESS */

@media (max-width: 950px) {
    .hero {
        grid-template-columns: 1fr .85fr;
        padding: 55px 35px;
    }

    .product-grid,
    .feature-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
}

@media (max-width: 720px) {
    .menu-toggle {
        display: block;
    }

    .nav-links {
        display: none;
        position: absolute;
        top: calc(100% + 9px);
        left: 0;
        right: 0;
        padding: 17px;
        flex-direction: column;
        align-items: stretch;
        background: white;
        border-radius: 17px;
        box-shadow: 0 10px 30px rgba(48,57,81,.1);
    }

    .nav-links.open {
        display: flex;
    }

    .nav-links a {
        padding: 12px 10px;
    }

    .nav-links .login-link {
        text-align: center;
    }

    .hero {
        grid-template-columns: 1fr;
        text-align: center;
        padding: 48px 24px 35px;
    }

    .hero-description {
        margin-left: auto;
        margin-right: auto;
    }

    .hero-actions {
        justify-content: center;
    }

    .contact-inner {
        grid-template-columns: 1fr;
    }

    .steps-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 480px) {
    .hero h1 {
        font-size: 37px;
        letter-spacing: -1.3px;
    }

    .product-grid,
    .feature-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
        gap: 10px;
    }

    .product-art {
        min-height: 125px;
        font-size: 48px;
    }

    .product-info {
        padding: 12px;
    }

    .product-info p {
        font-size: 9px;
        min-height: 46px;
    }

    .product-bottom {
        align-items: flex-start;
        flex-direction: column;
    }

    .content-section {
        padding: 46px 0;
    }
}
</style>
</head>

<body>

<!-- NAVIGATION -->
<header class="site-header">

    <a class="brand" href="#home">
        <span class="brand-mark">
            <i class="fa-solid fa-gift"></i>
        </span>
        ABN88 Party Needs
    </a>

    <button class="menu-toggle" id="menuToggle" aria-label="Toggle navigation">
        <i class="fa-solid fa-bars"></i>
    </button>

    <nav class="nav-links" id="navLinks">
        <a href="#home">Home</a>
        <a href="#products">Products</a>
        <a href="#about">About</a>
        <a href="#features">Features</a>
        <a href="#contact">Contact</a>
        <a class="login-link" href="../Auth/loginpage.html">System Login</a>
    </nav>

</header>

<main>

<!-- HOMEPAGE BANNER -->
<section class="hero" id="home">

    <div class="hero-copy">

        <div class="eyebrow">
            <i class="fa-solid fa-star"></i>
            MAKE EVERY CELEBRATION SPECIAL
        </div>

        <h1>
            Let's Make Your Party
            <span>Unforgettable!</span>
        </h1>

        <p class="hero-description">
            Find party needs, decorations, and celebration essentials
            at ABN88 Party Needs. Make planning your next special
            occasion easier with us.
        </p>

        <div class="hero-actions">
            <a href="#products" class="btn btn-primary">
                Explore Products
                <i class="fa-solid fa-arrow-right"></i>
            </a>

            <a href="#contact" class="btn btn-light">
                <i class="fa-solid fa-phone"></i>
                Contact Us
            </a>
        </div>

    </div>

    <div class="hero-art">

        <span class="floating float-one">🎈</span>
        <span class="floating float-two">🎉</span>
        <span class="floating float-three">🎁</span>

        <div class="party-card">
            <div class="big-icon">🎊</div>
            <h2>Celebrate Big!</h2>
            <p>Little details. Wonderful memories.</p>
        </div>

    </div>

</section>

<!-- PRODUCT CATALOG -->
<section class="content-section catalog" id="products">

    <div class="container">

        <div class="section-head">
            <div class="section-kicker">OUR PRODUCTS</div>
            <h2>Make Your Celebration <span>Colorful</span></h2>
            <p>
                Explore some of our party-supply categories.
                Contact us to confirm product availability and prices.
            </p>
        </div>

        <div class="product-grid">

            <article class="product-card">
                <div class="product-art pink">🎈</div>
                <div class="product-info">
                    <h3>Party Balloons</h3>
                    <p>Colorful balloons for birthdays and special occasions.</p>
                    <div class="product-bottom">
                        <span class="price">₱50.00</span>
                        <a class="order-small order-link" data-product="Party Balloons" href="#">
                            Order <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </article>

            <article class="product-card">
                <div class="product-art teal">🎉</div>
                <div class="product-info">
                    <h3>Party Decorations</h3>
                    <p>Fun decorations to add color to your celebration.</p>
                    <div class="product-bottom">
                        <span class="price">₱150.00</span>
                        <a class="order-small order-link" data-product="Party Decorations" href="#">
                            Order <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </article>

            <article class="product-card">
                <div class="product-art orange">🥳</div>
                <div class="product-info">
                    <h3>Birthday Party Hats</h3>
                    <p>Festive party hats for guests of all ages.</p>
                    <div class="product-bottom">
                        <span class="price">₱80.00</span>
                        <a class="order-small order-link" data-product="Birthday Party Hats" href="#">
                            Order <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </article>

            <article class="product-card">
                <div class="product-art purple">🎁</div>
                <div class="product-info">
                    <h3>Gift Wrappers</h3>
                    <p>Bright wrapping supplies for gifts and giveaways.</p>
                    <div class="product-bottom">
                        <span class="price">₱30.00</span>
                        <a class="order-small order-link" data-product="Gift Wrappers" href="#">
                            Order <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </article>

        </div>

        <p class="catalog-note">
            Note: These are sample products and prices.
            Replace them with the store's actual product list and prices.
        </p>

    </div>

</section>

<!-- ABOUT -->
<section class="content-section" id="about">

    <div class="container">

        <div class="section-head">
            <div class="section-kicker">ABOUT ABN88</div>
            <h2>Everything You Need for <span>Happy Celebrations</span></h2>
            <p>
                ABN88 Party Needs helps customers find supplies for
                parties and memorable occasions. Browse products
                and contact the store conveniently.
            </p>
        </div>

        <div class="steps-grid">

            <article class="info-card">
                <div class="info-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </div>
                <h3>Browse Products</h3>
                <p>View product categories and sample prices on the homepage.</p>
            </article>

            <article class="info-card">
                <div class="info-icon">
                    <i class="fa-solid fa-comments"></i>
                </div>
                <h3>Send an Inquiry</h3>
                <p>Contact the store to ask about availability and product details.</p>
            </article>

            <article class="info-card">
                <div class="info-icon">
                    <i class="fa-solid fa-box-open"></i>
                </div>
                <h3>Confirm Your Order</h3>
                <p>Coordinate your order details and payment directly with the store.</p>
            </article>

        </div>

    </div>

</section>

<!-- FEATURES -->
<section class="content-section features-section" id="features">

    <div class="container">

        <div class="section-head">
            <div class="section-kicker">WEBSITE FEATURES</div>
            <h2>Simple, Helpful, and <span>Convenient</span></h2>
            <p>
                Quick access to the information customers need,
                while the existing inventory system remains available.
            </p>
        </div>

        <div class="feature-grid">

            <article class="info-card">
                <div class="info-icon">
                    <i class="fa-solid fa-image"></i>
                </div>
                <h3>Attractive Banner</h3>
                <p>A welcoming party-themed homepage design.</p>
            </article>

            <article class="info-card">
                <div class="info-icon">
                    <i class="fa-solid fa-tags"></i>
                </div>
                <h3>Product Catalog</h3>
                <p>Showcase products with descriptions and prices.</p>
            </article>

            <article class="info-card">
                <div class="info-icon">
                    <i class="fa-brands fa-facebook-messenger"></i>
                </div>
                <h3>Online Inquiries</h3>
                <p>Give customers a quick way to ask about ordering.</p>
            </article>

            <article class="info-card">
                <div class="info-icon">
                    <i class="fa-solid fa-chart-line"></i>
                </div>
                <h3>Inventory System</h3>
                <p>Keep the existing system login available to authorized users.</p>
            </article>

        </div>

    </div>

</section>

<!-- CONTACT -->
<section class="contact-section" id="contact">

    <div class="container contact-inner">

        <div class="contact-copy">
            <div class="section-kicker">GET IN TOUCH</div>
            <h2>Planning a Party? Let's Talk!</h2>
            <p>
                Have a question about a product or want to place an order?
                Contact ABN88 Party Needs by phone or visit the Facebook page.
            </p>
        </div>

        <div class="contact-panel">

            <h3>ABN88 Party Needs</h3>

            <div class="contact-line">
                <i class="fa-solid fa-phone"></i>
                <a href="tel:+639394875340">+63 939 487 5340</a>
            </div>

            <div class="contact-line">
                <i class="fa-solid fa-user"></i>
                <span>Owner: Daniel Bueno Arce</span>
            </div>

            <div class="contact-line">
                <i class="fa-brands fa-facebook"></i>
                <span>Facebook: ABN88 Party Needs</span>
            </div>

            <div class="contact-actions">

                <a href="tel:+639394875340" class="btn btn-call">
                    <i class="fa-solid fa-phone"></i>
                    Call Now
                </a>

                <!-- Replace with the official Facebook page URL -->
                <a href="https://www.facebook.com/search/pages/?q=ABN88%20Party%20Needs"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="btn btn-facebook">
                    <i class="fa-brands fa-facebook-messenger"></i>
                    Find Us on Facebook
                </a>

            </div>

            <p class="owner">
                Replace the Facebook search link with your official
                page's Messenger link for direct ordering.
            </p>

        </div>

    </div>

</section>

</main>

<!-- FOOTER -->
<footer>

    <span class="footer-brand">ABN88 Party Needs</span>
    · Owned by Daniel Bueno Arce

    <br>

    Contact:
    <a href="tel:+639394875340">+63 939 487 5340</a>

    <br>

    © <span id="year"></span> ABN88 Party Needs. All Rights Reserved.

</footer>

<!-- FLOATING CALL BUTTON -->
<a class="floating-call"
   href="tel:+639394875340"
   aria-label="Call ABN88 Party Needs">
    <i class="fa-solid fa-phone"></i>
</a>

<!-- JAVASCRIPT -->
<script>

const menuToggle = document.getElementById("menuToggle");
const navLinks = document.getElementById("navLinks");

// MOBILE NAVIGATION
menuToggle.addEventListener("click", () => {

    const isOpen = navLinks.classList.toggle("open");

    menuToggle.setAttribute("aria-expanded", String(isOpen));

    menuToggle.innerHTML = isOpen
        ? '<i class="fa-solid fa-xmark"></i>'
        : '<i class="fa-solid fa-bars"></i>';

});

// CLOSE MENU AFTER CLICKING A LINK
navLinks.querySelectorAll("a").forEach(link => {

    link.addEventListener("click", () => {

        navLinks.classList.remove("open");

        menuToggle.setAttribute("aria-expanded", "false");

        menuToggle.innerHTML = '<i class="fa-solid fa-bars"></i>';

    });

});

// PRODUCT ORDER INQUIRY THROUGH SMS
document.querySelectorAll(".order-link").forEach(link => {

    const product = link.dataset.product;

    link.href = "sms:+639394875340?body=" +
        encodeURIComponent(
            "Hello ABN88 Party Needs! I would like to inquire about " +
            product + ". Is it available?"
        );

});

// AUTOMATIC COPYRIGHT YEAR
document.getElementById("year").textContent =
    new Date().getFullYear();

</script>

</body>
</html>
