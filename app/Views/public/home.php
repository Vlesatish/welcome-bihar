<?php require dirname(__DIR__) . '/layouts/header.php'; ?>

<style>
.ss24-home-hero {
    position: relative;
    overflow: hidden;
    padding: 4rem 0 3.25rem;
    background:
        linear-gradient(rgba(6, 182, 212, 0.055) 1px, transparent 1px),
        linear-gradient(90deg, rgba(6, 182, 212, 0.055) 1px, transparent 1px),
        radial-gradient(circle at 14% 18%, rgba(6, 182, 212, 0.16) 0%, transparent 42%),
        radial-gradient(circle at 86% 24%, rgba(236, 72, 153, 0.14) 0%, transparent 42%),
        radial-gradient(circle at 52% 88%, rgba(99, 102, 241, 0.10) 0%, transparent 50%),
        #f5f8ff;
    background-size: 38px 38px, 38px 38px, 100% 100%, 100% 100%, 100% 100%, 100% 100%;
    border-bottom: 1.5px solid rgba(6, 182, 212, 0.24);
}
.ss24-hero-title {
    font-size: clamp(2rem, 4.2vw, 3.25rem);
    font-weight: 800;
    line-height: 1.12;
    letter-spacing: -0.03em;
    color: #0f172a;
}
.ss24-hero-sub {
    font-size: 1.05rem;
    color: #475569;
    max-width: 680px;
}
.ss24-service-card {
    background: #ffffff;
    border: 1px solid rgba(6, 182, 212, 0.28);
    border-radius: 16px;
    padding: 1.4rem;
    height: 100%;
    position: relative;
    overflow: hidden;
    box-shadow: 0 6px 20px rgba(15, 23, 42, 0.05), 0 0 12px rgba(6, 182, 212, 0.07);
    transition: transform 0.22s ease, border-color 0.22s ease, box-shadow 0.22s ease;
}
.ss24-service-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    background: linear-gradient(90deg, #00d2ff, #6366f1, #ec4899);
    opacity: 0.85;
}
.ss24-service-card:hover {
    transform: translateY(-4px);
    border-color: rgba(6, 182, 212, 0.72);
    box-shadow: 0 14px 32px -8px rgba(6, 182, 212, 0.28), 0 0 18px rgba(147, 51, 234, 0.14);
}
.ss24-service-icon {
    width: 48px;
    height: 48px;
    border-radius: 13px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.35rem;
    margin-bottom: 0.9rem;
}
.ss24-stat-chip {
    background: rgba(255, 255, 255, 0.94);
    border: 1px solid rgba(6, 182, 212, 0.30);
    border-radius: 14px;
    padding: 1rem 1.15rem;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
}
.ss24-cta-banner {
    background: linear-gradient(135deg, #060b1c 0%, #101b3d 55%, #1d103c 100%);
    border: 1.5px solid rgba(0, 229, 255, 0.42);
    border-radius: 20px;
    box-shadow: 0 14px 36px rgba(15, 23, 42, 0.18), 0 0 24px rgba(6, 182, 212, 0.18);
    color: #ffffff;
}
</style>

<!-- 1. HERO SECTION -->
<section class="ss24-home-hero">
    <div class="container px-3 px-lg-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-8 mx-auto text-center">
                <div class="ss24-auth-brand-chip mb-3">
                    <i class="bi bi-lightning-charge-fill text-primary"></i>
                    <span>S24 &bull; SUPERSHOP24.IN &bull; DIGITAL SEVA PORTAL</span>
                </div>

                <h1 class="ss24-hero-title mb-3">
                    SuperShop<span class="ss24-accent-24">24</span> (<span class="ss24-accent-24">S24</span>) &mdash;<br class="d-none d-sm-inline">
                    Smart Digital Seva &amp; Citizen Services Portal
                </h1>

                <p class="ss24-hero-sub mx-auto mb-4">
                    India ke CSC operators, Cyber Cafe retailers, Distributors aur API partners ke liye ek tezi se kaam karne wala all-in-one platform &mdash; <strong>New PAN Card</strong>, <strong>PAN Correction</strong>, <strong>Bina OTP Ration Card</strong>, <strong>Aadhaar to PAN</strong> aur <strong>Instant UPI Wallet</strong> ek hi jagah.
                </p>

                <div class="d-flex flex-wrap justify-content-center gap-2.5 mb-4">
                    <a href="/login" class="btn ss24-neon-cta btn-lg px-4 py-2.5 fw-bold rounded-3">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Portal Login
                    </a>
                    <a href="/register" class="btn btn-white btn-lg px-4 py-2.5 fw-bold rounded-3 border" style="border-color: rgba(6, 182, 212, 0.55) !important; color: #0f172a;">
                        <i class="bi bi-person-plus-fill text-primary me-1"></i> Free Retailer Register
                    </a>
                    <?php if (!empty($ss24WaHelpUrl)): ?>
                        <a href="<?= e($ss24WaHelpUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn ss24-wa-nav-btn btn-lg px-4 py-2.5 fw-bold rounded-3">
                            <i class="bi bi-whatsapp me-1"></i> WhatsApp Support
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Trust Highlights -->
                <div class="row g-2.5 mt-2 text-start">
                    <div class="col-6 col-md-3">
                        <div class="ss24-stat-chip">
                            <div class="fw-extrabold fs-5 text-primary">24&times;7</div>
                            <div class="small text-muted fw-semibold">Automated Portal</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="ss24-stat-chip">
                            <div class="fw-extrabold fs-5 text-success">Instant UPI</div>
                            <div class="small text-muted fw-semibold">Auto QR Wallet Top-Up</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="ss24-stat-chip">
                            <div class="fw-extrabold fs-5" style="color:#7c3aed;">S24 API v1</div>
                            <div class="small text-muted fw-semibold">PAN &amp; Ration Partner API</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="ss24-stat-chip">
                            <div class="fw-extrabold fs-5 text-info">Live Track</div>
                            <div class="small text-muted fw-semibold">Instant Slip &amp; Status</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 2. SERVICES SHOWCASE -->
<section class="py-5">
    <div class="container px-3 px-lg-4">
        <div class="text-center mb-4">
            <span class="ss24-neon-pill-badge mb-2 d-inline-block">SUPERSHOP24 SERVICES</span>
            <h2 class="h3 fw-bold text-dark mb-1">All Citizen &amp; Digital Seva Services on S24</h2>
            <p class="text-muted mb-0">Ek hi SuperShop24 ID se sabhi essential online services fast aur transparently process karein.</p>
        </div>

        <div class="row g-3.5">
            <div class="col-md-6 col-lg-4">
                <div class="ss24-service-card">
                    <div class="ss24-service-icon" style="background: rgba(6,182,212,0.12); color: #0284c7;">
                        <i class="bi bi-person-vcard-fill"></i>
                    </div>
                    <h3 class="h5 fw-bold text-dark mb-2">New PAN Card Apply</h3>
                    <p class="text-muted small mb-0">Automated UTI workflow ke saath naya PAN card apply karein, instant application reference aur receiving slip download ke saath.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="ss24-service-card">
                    <div class="ss24-service-icon" style="background: rgba(245,158,11,0.14); color: #d97706;">
                        <i class="bi bi-pencil-square"></i>
                    </div>
                    <h3 class="h5 fw-bold text-dark mb-2">PAN Card Correction</h3>
                    <p class="text-muted small mb-0">Naam, pita ka naam, date of birth, photo aur signature correction requests SuperShop24 portal se aasani se submit karein.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="ss24-service-card">
                    <div class="ss24-service-icon" style="background: rgba(16,185,129,0.14); color: #059669;">
                        <i class="bi bi-card-heading"></i>
                    </div>
                    <h3 class="h5 fw-bold text-dark mb-2">Bina OTP New Ration Card</h3>
                    <p class="text-muted small mb-0">Smart PDS 2.0 family details, member management aur document merge ke saath Bina OTP New Ration Card application submission.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="ss24-service-card">
                    <div class="ss24-service-icon" style="background: rgba(99,102,241,0.14); color: #4f46e5;">
                        <i class="bi bi-search"></i>
                    </div>
                    <h3 class="h5 fw-bold text-dark mb-2">Aadhaar to PAN Find</h3>
                    <p class="text-muted small mb-0">Sirf Aadhaar number se lost ya forgotten PAN number turant check aur verify karein SuperShop24 (S24) portal par.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="ss24-service-card">
                    <div class="ss24-service-icon" style="background: rgba(236,72,153,0.14); color: #db2777;">
                        <i class="bi bi-qr-code-scan"></i>
                    </div>
                    <h3 class="h5 fw-bold text-dark mb-2">Instant UPI QR Wallet</h3>
                    <p class="text-muted small mb-0">PhonePe, Google Pay, Paytm ya kisi bhi UPI app se 24&times;7 instant wallet recharge, full passbook aur auto-refund protection.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="ss24-service-card">
                    <div class="ss24-service-icon" style="background: rgba(14,165,233,0.14); color: #0369a1;">
                        <i class="bi bi-plug-fill"></i>
                    </div>
                    <h3 class="h5 fw-bold text-dark mb-2">SuperShop24 Partner API</h3>
                    <p class="text-muted small mb-0">Apni website ya app ko S24 REST API se connect karein &mdash; live JSON/PHP docs, webhook status updates aur wallet sync included.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 3. FAQ SECTION (SEO-RICH) -->
<section class="py-4 pb-5">
    <div class="container px-3 px-lg-4">
        <div class="row justify-content-center">
            <div class="col-lg-9">
                <div class="text-center mb-4">
                    <span class="ss24-neon-pill-badge mb-2 d-inline-block">FAQ</span>
                    <h2 class="h3 fw-bold text-dark mb-1">Frequently Asked Questions &mdash; SuperShop24 (S24)</h2>
                </div>

                <div class="accordion" id="ss24FaqAccordion">
                    <div class="accordion-item border rounded-3 mb-2.5 overflow-hidden">
                        <h3 class="accordion-header">
                            <button class="accordion-button fw-bold text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">
                                SuperShop24 (S24) Portal kya hai?
                            </button>
                        </h3>
                        <div id="faq1" class="accordion-collapse collapse show" data-bs-parent="#ss24FaqAccordion">
                            <div class="accordion-body text-muted small">
                                <strong>SuperShop24 (S24)</strong> ek online Digital Seva aur Citizen Services portal (<code>supershop24.in</code>) hai jo Retailers, Cyber Cafe operators, Distributors aur API Partners ko New PAN Card, PAN Correction, Bina OTP Ration Card, Aadhaar-to-PAN aur District/Block citizen services fast aur reliable tarike se process karne ki suvidha deta hai.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item border rounded-3 mb-2.5 overflow-hidden">
                        <h3 class="accordion-header">
                            <button class="accordion-button collapsed fw-bold text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">
                                SuperShop24 (S24) par Retailer ID kaise banayein?
                            </button>
                        </h3>
                        <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#ss24FaqAccordion">
                            <div class="accordion-body text-muted small">
                                Aap <a href="/register" class="fw-semibold">Register Here</a> page par apna naam, mobile number, email, center name aur state select karke turant free <strong>SuperShop24</strong> account bana sakte hain aur <a href="/login" class="fw-semibold">Portal Login</a> se services start kar sakte hain.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item border rounded-3 mb-2.5 overflow-hidden">
                        <h3 class="accordion-header">
                            <button class="accordion-button collapsed fw-bold text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">
                                Kya SuperShop24 me Instant UPI Wallet Recharge aur Auto Refund milta hai?
                            </button>
                        </h3>
                        <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#ss24FaqAccordion">
                            <div class="accordion-body text-muted small">
                                Haan, SuperShop24 par 24&times;7 automatic UPI QR wallet recharge available hai. Kisi bhi application ke reject hone par fee automatically aapke wallet passbook me refund ho jaati hai.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item border rounded-3 overflow-hidden">
                        <h3 class="accordion-header">
                            <button class="accordion-button collapsed fw-bold text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#faq4">
                                Kya main apni website ko SuperShop24 Partner API se jod sakta hoon?
                            </button>
                        </h3>
                        <div id="faq4" class="accordion-collapse collapse" data-bs-parent="#ss24FaqAccordion">
                            <div class="accordion-body text-muted small">
                                Bilkul! SuperShop24 (S24) verified partners ko New PAN Card aur Ration Card ke liye dedicated REST API key, PHP/JSON sample code aur real-time webhook callbacks provide karta hai.
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bottom CTA -->
                <div class="ss24-cta-banner p-4 p-md-5 mt-5 text-center">
                    <h2 class="h4 fw-bold text-white mb-2">Start Using SuperShop<span class="ss24-accent-24">24</span> (S24) Today</h2>
                    <p class="small mb-4" style="color: #cbd5e1;">Apna Retailer ya Distributor account abhi login ya register karein aur 24&times;7 fast digital services shuru karein.</p>
                    <div class="d-flex flex-wrap justify-content-center gap-2.5">
                        <a href="/login" class="btn ss24-neon-cta px-4 py-2 fw-bold rounded-3">
                            <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
                        </a>
                        <a href="/register" class="btn ss24-neon-outline px-4 py-2 fw-bold rounded-3">
                            <i class="bi bi-person-plus-fill me-1"></i> Create Free Account
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- FAQPage Structured Data for Google Rich Snippets -->
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "FAQPage",
  "mainEntity": [
    {
      "@type": "Question",
      "name": "SuperShop24 (S24) Portal kya hai?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "SuperShop24 (S24) ek online Digital Seva aur Citizen Services portal (supershop24.in) hai jo Retailers, Distributors aur API Partners ko New PAN Card, PAN Correction, Bina OTP Ration Card, Aadhaar to PAN aur Instant UPI Wallet services provide karta hai."
      }
    },
    {
      "@type": "Question",
      "name": "SuperShop24 (S24) par Retailer ID kaise banayein?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "supershop24.in/register par apna naam, mobile number, email aur state fill karke free SuperShop24 Retailer account bana sakte hain."
      }
    },
    {
      "@type": "Question",
      "name": "Kya SuperShop24 me Instant UPI Wallet Recharge aur Auto Refund milta hai?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "Haan, SuperShop24 par 24x7 automatic UPI QR wallet recharge available hai aur rejected applications par fee automatically wallet me refund ho jaati hai."
      }
    }
  ]
}
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
