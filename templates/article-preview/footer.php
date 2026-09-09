<?php
$basePath = isset($basePath) ? $basePath : '';
$siteLanguage = $GLOBALS['siteLanguage'] ?? 'en';
$languagePrefix = $siteLanguage === 'id' ? '/id' : '';
$articleLanguagePrefix = $siteLanguage === 'id' ? '/id' : '';
?>

<footer class="s-footer" id="contact">
    <div class="s-footer__bottom_mid row-footer footer-grid">
        <div class="footer-col footer-col--wide">
            <h4 class="footer-title"><?= $siteLanguage === 'id' ? 'Hubungi Kami' : 'Contact Us' ?></h4>
            <div class="footer__contact">
                <a href="https://api.whatsapp.com/send?phone=628979754254&text=Halo%20BRIX%2C%20saya%20tertarik%20dengan%20Street%20Series.%20Bisa%20bantu%3F" target="_blank" rel="noopener">
                    <p class="whatsapp">0897-9754-254</p>
                </a>
                <p class="phone">0897-9754-254</p>
                <a href="mailto:brixperformance@gmail.com">
                    <p class="mail">brixperformance@gmail.com</p>
                </a>
            </div>

            <h4 class="footer-title"><?= $siteLanguage === 'id' ? 'Tetap Terhubung!' : 'Stay Connected!' ?></h4>
            <p class="footer-contact"><?= $siteLanguage === 'id' ? 'Dapatkan informasi terbaru melalui newsletter kami.' : 'Get the latest updates through our newsletter.' ?></p>

            <div class="column footersletter">
                <div class="subscribe-form s-footer__subscribe">
                    <form id="newsletter-form">
                        <div id="form-fields">
                            <input type="email" name="email" id="newsletter-email" class="u-fullwidth" placeholder="<?= $siteLanguage === 'id' ? 'Email Anda' : 'Your Email' ?>" required>
                            <button type="submit" class="btn btn--primary u-fullwidth subscribe-button" aria-label="Subscribe">
                                <img loading="lazy" src="/assets/article-preview/images/icons/icon-arrow.svg" alt="Subscribe" class="subscribe-icon">
                            </button>
                        </div>
                        <p id="thank-you-msg" class="footer-subtitle"><?= $siteLanguage === 'id' ? 'Terima kasih telah berlangganan!' : 'Thanks for subscribing!' ?></p>
                    </form>
                </div>
            </div>

            <p class="footer-subtitle"><?= $siteLanguage === 'id' ? 'Informasi pribadi Anda terlindungi. Lihat' : 'Your personal information is protected. View our' ?> <a href="<?= $languagePrefix ?>/privacy-policy"><?= $siteLanguage === 'id' ? 'Kebijakan Privasi' : 'Privacy Policy' ?></a>.</p>
        </div>

        <div class="footer-col footer-links">
            <h4 class="footer-title"><?= $siteLanguage === 'id' ? 'PRODUK' : 'PRODUCTS' ?></h4>
            <ul>
                <li><a href="<?= $languagePrefix ?>/street-series">Street Series</a></li>
                <li><a href="<?= $languagePrefix ?>/competition-series">Competition Series</a></li>
                <li><a href="<?= $languagePrefix ?>/brake-pad"><?= $siteLanguage === 'id' ? 'Kampas Rem' : 'Brake Pad' ?></a></li>
            </ul>
        </div>

        <div class="footer-col footer-links">
            <h4 class="footer-title">LEGAL</h4>
            <ul>
                <li><a href="<?= $languagePrefix ?>/terms-of-service"><?= $siteLanguage === 'id' ? 'Ketentuan Layanan' : 'Terms of Service' ?></a></li>
                <li><a href="<?= $languagePrefix ?>/warranty-statement"><?= $siteLanguage === 'id' ? 'Pernyataan Garansi' : 'Warranty Statement' ?></a></li>
                <li><a href="<?= $languagePrefix ?>/privacy-policy"><?= $siteLanguage === 'id' ? 'Kebijakan Privasi' : 'Privacy Policy' ?></a></li>
            </ul>
        </div>

        <div class="footer-col footer-links footer-right">
            <h4 class="footer-title"><?= $siteLanguage === 'id' ? 'LAINNYA' : 'OTHER' ?></h4>
            <ul>
                <li><a href="<?= $languagePrefix ?>/distributors"><?= $siteLanguage === 'id' ? 'Distributor' : 'Distributors' ?></a></li>
                <li><a href="<?= $articleLanguagePrefix ?>/articles"><?= $siteLanguage === 'id' ? 'Artikel' : 'Articles' ?></a></li>
            </ul>
            <div class="footer-social">
                <ul class="footer__social_media__list">
                    <li>
                        <a href="https://api.whatsapp.com/send?phone=628979754254&text=Halo%20BRIX%2C%20saya%20tertarik%20dengan%20Street%20Series.%20Bisa%20bantu%3F" target="_blank" rel="noopener" aria-label="Chat on WhatsApp">
                            <span class="icon icon-whatsapp" aria-hidden="true"></span>
                            <span class="sr-only">WhatsApp</span>
                        </a>
                    </li>
                    <li>
                        <a href="https://www.instagram.com/brixperformanceid" target="_blank" rel="noopener" aria-label="Visit our Instagram">
                            <span class="icon icon-instagram" aria-hidden="true"></span>
                            <span class="sr-only">Instagram</span>
                        </a>
                    </li>
                    <li>
                        <a href="https://www.tiktok.com/@brixperformance" target="_blank" rel="noopener" aria-label="Visit our TikTok">
                            <span class="icon icon-tiktok" aria-hidden="true"></span>
                            <span class="sr-only">TikTok</span>
                        </a>
                    </li>
                    <li>
                        <a href="https://www.tokopedia.com/brix-performance" target="_blank" rel="noopener" aria-label="Visit our Tokopedia store">
                            <span class="icon icon-tokopedia" aria-hidden="true"></span>
                            <span class="sr-only">Tokopedia</span>
                        </a>
                    </li>
                    <li>
                        <a href="https://www.linkedin.com/company/brix-performance" target="_blank" rel="noopener" aria-label="Visit our LinkedIn">
                            <span class="icon icon-linkedin" aria-hidden="true"></span>
                            <span class="sr-only">LinkedIn</span>
                        </a>
                    </li>
                </ul>
            </div>
            <p class="footer-copyright">© 2026 BRIX Performance.</p>
        </div>
    </div>
</footer>
