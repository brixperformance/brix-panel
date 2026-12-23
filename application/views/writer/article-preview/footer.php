<?php
$siteLanguage = $GLOBALS['siteLanguage'] ?? 'en';
$languagePrefix = $siteLanguage === 'id' ? '/id' : '';
$articleLanguagePrefix = $siteLanguage === 'id' ? '/id' : '';
$isIndonesian = $siteLanguage === 'id';
?>

<footer class="s-footer" id="contact">
    <div class="footer-shell">
        <div class="footer-lead">
            <section class="footer-brand" aria-labelledby="footer-brand-title">
                <a class="footer-logo" href="<?= $isIndonesian ? '/id' : '/' ?>" aria-label="BRIX Performance home">
                    <img src="/assets/images/logos/logo-brix.svg" alt="" width="120" height="42">
                </a>
                <h2 class="footer-brand-title" id="footer-brand-title">
                    <?= $isIndonesian ? 'Performa pengereman untuk jalan dan lintasan.' : 'Braking performance for street and track.' ?>
                </h2>
                <p class="footer-brand-copy">
                    <?= $isIndonesian ? 'Dirancang dan diuji untuk memberikan kontrol, konsistensi, dan rasa percaya diri di setiap perjalanan.' : 'Engineered and tested to deliver control, consistency, and confidence on every drive.' ?>
                </p>

                <address class="footer-contact-list">
                    <a class="footer-contact-link footer-contact-link--whatsapp" href="https://api.whatsapp.com/send?phone=628979754254&amp;text=Halo%20BRIX%2C%20saya%20tertarik%20dengan%20produk%20BRIX.%20Bisa%20bantu%3F" target="_blank" rel="noopener noreferrer">
                        <span>WhatsApp</span>
                        <strong>0897-9754-254</strong>
                    </a>
                    <a class="footer-contact-link footer-contact-link--email" href="mailto:brixperformance@gmail.com">
                        <span>Email</span>
                        <strong>brixperformance@gmail.com</strong>
                    </a>
                </address>
            </section>

            <section class="footer-newsletter" aria-labelledby="footer-newsletter-title">
                <p class="footer-eyebrow"><?= $isIndonesian ? 'UPDATE DARI BRIX' : 'UPDATES FROM BRIX' ?></p>
                <h2 class="footer-newsletter-title" id="footer-newsletter-title">
                    <?= $isIndonesian ? 'Tetap terhubung.' : 'Stay in the loop.' ?>
                </h2>
                <p class="footer-newsletter-copy">
                    <?= $isIndonesian ? 'Dapatkan kabar produk, panduan teknis, dan cerita terbaru dari lintasan.' : 'Get product news, technical guides, and the latest stories from the track.' ?>
                </p>

                <form
                    id="newsletter-form"
                    class="footer-newsletter-form"
                    novalidate
                    data-required-message="<?= $isIndonesian ? 'Masukkan alamat email Anda.' : 'Enter your email address.' ?>"
                    data-invalid-message="<?= $isIndonesian ? 'Masukkan alamat email yang valid.' : 'Enter a valid email address.' ?>"
                    data-error-message="<?= $isIndonesian ? 'Belum berhasil berlangganan. Silakan coba lagi.' : 'We could not subscribe you. Please try again.' ?>"
                    data-loading-label="<?= $isIndonesian ? 'Mengirim…' : 'Subscribing…' ?>"
                >
                    <label class="footer-field-label" for="newsletter-email">
                        <?= $isIndonesian ? 'Alamat email' : 'Email address' ?>
                    </label>
                    <div id="form-fields" class="footer-newsletter-fields">
                        <input
                            type="email"
                            name="email"
                            id="newsletter-email"
                            autocomplete="email"
                            inputmode="email"
                            placeholder="name@example.com"
                            aria-describedby="newsletter-helper newsletter-status"
                            required
                        >
                        <button type="submit" class="footer-subscribe-button">
                            <span><?= $isIndonesian ? 'Berlangganan' : 'Subscribe' ?></span>
                            <span class="footer-subscribe-arrow" aria-hidden="true"></span>
                        </button>
                    </div>
                    <p class="footer-newsletter-helper" id="newsletter-helper">
                        <?= $isIndonesian ? 'Kami menjaga privasi Anda. Berhenti berlangganan kapan saja.' : 'We respect your privacy. Unsubscribe at any time.' ?>
                    </p>
                    <p class="footer-newsletter-status" id="newsletter-status" role="status" aria-live="polite"></p>
                    <p id="thank-you-msg" hidden>
                        <?= $isIndonesian ? 'Terima kasih! Anda sudah terdaftar.' : 'Thank you! You are now subscribed.' ?>
                    </p>
                </form>
            </section>
        </div>

        <nav class="footer-navigation" aria-label="<?= $isIndonesian ? 'Navigasi footer' : 'Footer navigation' ?>">
            <section class="footer-link-group" aria-labelledby="footer-products-title">
                <h2 class="footer-group-title" id="footer-products-title"><?= $isIndonesian ? 'Produk' : 'Products' ?></h2>
                <ul>
                    <li><a href="<?= $languagePrefix ?>/street-series">Street Series</a></li>
                    <li><a href="<?= $languagePrefix ?>/competition-series">Competition Series</a></li>
                    <li><a href="<?= $languagePrefix ?>/street-sport">Street-Sport</a></li>
                    <li><a href="<?= $languagePrefix ?>/competition-gt300">Competition GT300</a></li>
                    <li><a href="<?= $languagePrefix ?>/competition-gt200">Competition GT200</a></li>
                </ul>
            </section>

            <section class="footer-link-group" aria-labelledby="footer-company-title">
                <h2 class="footer-group-title" id="footer-company-title"><?= $isIndonesian ? 'Jelajahi' : 'Explore' ?></h2>
                <ul>
                    <li><a href="<?= $languagePrefix ?>/distributors"><?= $isIndonesian ? 'Distributor' : 'Distributors' ?></a></li>
                    <li><a href="<?= $articleLanguagePrefix ?>/articles"><?= $isIndonesian ? 'Artikel' : 'Articles' ?></a></li>
                    <li><a href="https://shop.brix-performance.com" target="_blank" rel="noopener noreferrer"><?= $isIndonesian ? 'Toko Resmi' : 'Official Shop' ?></a></li>
                </ul>
            </section>

            <section class="footer-link-group" aria-labelledby="footer-support-title">
                <h2 class="footer-group-title" id="footer-support-title"><?= $isIndonesian ? 'Dukungan' : 'Support' ?></h2>
                <ul>
                    <li><a href="<?= $languagePrefix ?>/warranty-statement"><?= $isIndonesian ? 'Pernyataan Garansi' : 'Warranty Statement' ?></a></li>
                    <li><a href="<?= $languagePrefix ?>/terms-of-service"><?= $isIndonesian ? 'Ketentuan Layanan' : 'Terms of Service' ?></a></li>
                    <li><a href="<?= $languagePrefix ?>/privacy-policy"><?= $isIndonesian ? 'Kebijakan Privasi' : 'Privacy Policy' ?></a></li>
                </ul>
            </section>
        </nav>

        <div class="footer-bottom">
            <p class="footer-copyright">© 2026 BRIX Performance. <?= $isIndonesian ? 'Hak cipta dilindungi.' : 'All rights reserved.' ?></p>
            <ul class="footer-social-list" aria-label="Social media">
                <li><a class="footer-social-link icon-whatsapp" href="https://api.whatsapp.com/send?phone=628979754254" target="_blank" rel="noopener noreferrer" aria-label="WhatsApp"></a></li>
                <li><a class="footer-social-link icon-instagram" href="https://www.instagram.com/brixperformanceid" target="_blank" rel="noopener noreferrer" aria-label="Instagram"></a></li>
                <li><a class="footer-social-link icon-tiktok" href="https://www.tiktok.com/@brixperformance" target="_blank" rel="noopener noreferrer" aria-label="TikTok"></a></li>
                <li><a class="footer-social-link icon-tokopedia" href="https://www.tokopedia.com/brix-performance" target="_blank" rel="noopener noreferrer" aria-label="Tokopedia"></a></li>
                <li><a class="footer-social-link icon-linkedin" href="https://www.linkedin.com/company/brix-performance" target="_blank" rel="noopener noreferrer" aria-label="LinkedIn"></a></li>
            </ul>
        </div>
    </div>
</footer>
