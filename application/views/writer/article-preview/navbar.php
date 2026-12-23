<?php
    $basePath = isset($basePath) ? $basePath : '';
    $siteLanguage = $GLOBALS['siteLanguage'] ?? 'en';
    $languagePrefix = $siteLanguage === 'id' ? '/id' : '';
    $articleLanguagePrefix = $siteLanguage === 'id' ? '/id' : '';
    $homePath = $siteLanguage === 'id' ? '/id' : '/';
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $localizedSlugs = array('', 'home', 'street-series', 'competition-series', 'street-sport', 'competition-gt300', 'competition-gt200', 'distributors', 'articles', 'warranty-statement', 'privacy-policy', 'terms-of-service');
    $normalizedPath = preg_replace('#^/id(?=/|$)#', '', $requestPath);
    $firstSegment = explode('/', trim((string) $normalizedPath, '/'))[0] ?? '';
    if (in_array($firstSegment, $localizedSlugs, true)) {
        $languageToggleUrl = $siteLanguage === 'id'
            ? ($normalizedPath === '' ? '/' : $normalizedPath)
            : (($requestPath === '/' || $requestPath === '/home') ? '/id' : '/id' . $requestPath);
    } else {
        $languageToggleUrl = $siteLanguage === 'id' ? '/articles' : '/id/articles';
    }
?>

<header class="menu__wrapper">
    <div class="menu__bar">
        <div class="menu__block">
            <div class="menu__bar__logo">
                <a class="logo" href="<?= $homePath ?>">
                    <img loading="lazy" src="/assets/images/logos/logo-brix.svg" alt="BRIX Performance Logo">
                </a>
            </div>

            <a class="menu__bar__toggle" href="<?= $homePath ?>"><span>Menu</span></a>
        </div>

        <nav class="menu__navigation">
            <ul class="menu__navigation__page">
                <li class="list products">
                    <button class="btn-products">
                        <a href="/products" data-disabled="true" onclick="event.preventDefault()" style="text-decoration: none; color: white"><?= $siteLanguage === 'id' ? 'Produk' : 'Products' ?></a>
                        <img loading="lazy" src="/assets/images/icons/icon-arrow.svg" alt="Arrow">
                    </button>
                    <img loading="lazy" src="/assets/images/icons/icon-arrow.svg" class="mobile-arrow-products">
                    <div class="dropdown__wrapper">
                        <div class="dropdown">
                            <!-- NEW: two-column sections -->
                            <div class="dropdown__columns">
                                <div class="col">
                                    <div class="dropdown__heading"><?= $siteLanguage === 'id' ? 'Rotor Rem' : 'Brake Rotors' ?></div>
                                    <ul class="dd-list">
                                        <li>
                                            <a href="<?= $languagePrefix ?>/street-series">
                                                <img loading="lazy" src="/assets/images/icons/icon-disc-street.svg" alt="Street">
                                                <div class="item-title">
                                                    <div class="item-subtitle">Street Series</div>
                                                    <p><?= $siteLanguage === 'id' ? 'Pendinginan Lebih Baik. Percaya Diri Setiap Hari.' : 'Better Cooling. Daily Confidence.' ?></p>
                                                </div>
                                            </a>
                                        </li>
                                        <li>
                                            <a href="<?= $languagePrefix ?>/competition-series">
                                                <img loading="lazy" src="/assets/images/icons/icon-disc-competition.svg" alt="Competition">
                                                <div class="item-title">
                                                    <div class="item-subtitle">Competition Series</div>
                                                    <p><?= $siteLanguage === 'id' ? 'Teruji di Lintasan. Durabilitas Maksimal.' : 'Track-Proven. Maximum Durability.' ?></p>
                                                </div>
                                            </a>
                                        </li>
                                    </ul>
                                </div>

                                <div class="col">
                                    <div class="dropdown__heading"><?= $siteLanguage === 'id' ? 'Kampas Rem' : 'Brake Pad' ?></div>
                                    <ul class="dd-list">
                                        <li>
                                            <a href="<?= $languagePrefix ?>/street-sport">
                                                <!-- Use your pad icon if available; fallback keeps visual consistency -->
                                                <img loading="lazy" src="/assets/images/icons/icon-brake-pad.svg" alt="Brake Pad">
                                                <div class="item-title">
                                                    <div class="item-subtitle">Street-Sport Series</div>
                                                    <p><?= $siteLanguage === 'id' ? 'Responsif. Dari Kota hingga Sirkuit.' : 'Responsive. City to Circuit.' ?></p>
                                                </div>
                                            </a>
                                        </li>
                                        <li>
                                            <a href="<?= $languagePrefix ?>/competition-gt300">
                                                <img class="nav-icon-gt300" loading="lazy" src="/assets/images/icons/icon-gt300.svg" alt="Competition GT300 Brake Pad">
                                                <div class="item-title">
                                                    <div class="item-subtitle">Competition GT300</div>
                                                    <p>High Bite. Maximum Friction.</p>
                                                </div>
                                            </a>
                                        </li>
                                        <li>
                                            <a href="<?= $languagePrefix ?>/competition-gt200">
                                                <img class="nav-icon-gt300" loading="lazy" src="/assets/images/icons/icon-gt300.svg" alt="Competition GT200 Brake Pad">
                                                <div class="item-title">
                                                    <div class="item-subtitle">Competition GT200</div>
                                                    <p>Maximum Control. All Around.</p>
                                                </div>
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </li>

                <!-- Mobile Products (existing) -->
                <li class="list products list-mobile-products" onclick="location.href='<?= $languagePrefix ?>/street-series'">
                    <a href="<?= $languagePrefix ?>/street-series" style="text-decoration: none; color: white">
                        <button>
                            <img loading="lazy" src="/assets/images/icons/icon-disc-street.svg" alt="Street">
                            <a href="<?= $languagePrefix ?>/street-series" data-disabled="true" style="text-decoration: none; color: white">Street Series</a>
                        </button>
                    </a>
                </li>
                <li class="list products list-mobile-products" onclick="location.href='<?= $languagePrefix ?>/competition-series'">
                    <a href="<?= $languagePrefix ?>/competition-series" style="text-decoration: none; color: white">
                        <button>
                            <img loading="lazy" src="/assets/images/icons/icon-disc-competition.svg" alt="Competition">
                            <a href="<?= $languagePrefix ?>/competition-series" data-disabled="true" style="text-decoration: none; color: white">Competition Series</a>
                        </button>
                    </a>
                </li>

                <!-- NEW: Mobile menu item for Brake Pad -->
                <li class="list products list-mobile-products" onclick="location.href='<?= $languagePrefix ?>/street-sport'">
                    <a href="<?= $languagePrefix ?>/street-sport" style="text-decoration: none; color: white">
                        <button>
                            <img loading="lazy" src="/assets/images/icons/icon-brake-pad.svg" alt="Street-Sport">
                            <a href="<?= $languagePrefix ?>/street-sport" data-disabled="true" style="text-decoration: none; color: white">Street-Sport Series (Pad)</a>
                        </button>
                    </a>
                </li>
                <li class="list products list-mobile-products" onclick="location.href='<?= $languagePrefix ?>/competition-gt300'">
                    <a href="<?= $languagePrefix ?>/competition-gt300" style="text-decoration: none; color: white">
                        <button>
                            <img class="nav-icon-gt300" loading="lazy" src="/assets/images/icons/icon-gt300.svg" alt="Competition GT300">
                            <a href="<?= $languagePrefix ?>/competition-gt300" data-disabled="true" style="text-decoration: none; color: white">Competition GT300 (Pad)</a>
                        </button>
                    </a>
                </li>
                <li class="list products list-mobile-products" onclick="location.href='<?= $languagePrefix ?>/competition-gt200'">
                    <a href="<?= $languagePrefix ?>/competition-gt200" style="text-decoration: none; color: white">
                        <button>
                            <img class="nav-icon-gt300" loading="lazy" src="/assets/images/icons/icon-gt300.svg" alt="Competition GT200">
                            <a href="<?= $languagePrefix ?>/competition-gt200" data-disabled="true" style="text-decoration: none; color: white">Competition GT200 (Pad)</a>
                        </button>
                    </a>
                </li>

                <li class="list information">
                    <button class="btn-information">
                        <a href="/informations" data-disabled="true" onclick="event.preventDefault()" style="text-decoration: none; color: white"><?= $siteLanguage === 'id' ? 'Informasi' : 'Informations' ?></a>
                        <img loading="lazy" src="/assets/images/icons/icon-arrow.svg" alt="Arrow">
                    </button>
                    <img loading="lazy" src="/assets/images/icons/icon-arrow.svg" class="mobile-arrow-information">
                    <div class="dropdown__wrapper">
                        <div class="dropdown">
                            <ul class="list-items-with-description">
                                <li>
                                    <a href="<?= $languagePrefix ?>/warranty-statement">
                                        <img loading="lazy" src="/assets/images/icons/icon-warranty-statement.svg" alt="Warranty">
                                        <div class="item-title">
                                            <div class="item-subtitle"><?= $siteLanguage === 'id' ? 'Pernyataan Garansi' : 'Warranty Statement' ?></div>
                                            <p><?= $siteLanguage === 'id' ? 'Baca pernyataan garansi kami' : 'Read our warranty statement' ?></p>
                                        </div>
                                    </a>
                                </li>
                                <li>
                                    <a href="<?= $languagePrefix ?>/privacy-policy">
                                        <img loading="lazy" src="/assets/images/icons/icon-privacy-policy.svg" alt="Privacy">
                                        <div class="item-title">
                                            <div class="item-subtitle"><?= $siteLanguage === 'id' ? 'Kebijakan Privasi' : 'Privacy Policy' ?></div>
                                            <p><?= $siteLanguage === 'id' ? 'Baca kebijakan privasi kami' : 'Read our privacy policy' ?></p>
                                        </div>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>
                </li>

                <!-- Mobile Info -->
                <li class="list information list-mobile-information" onclick="location.href='<?= $languagePrefix ?>/warranty-statement'">
                    <a href="<?= $languagePrefix ?>/warranty-statement" style="text-decoration: none; color: white">
                        <button>
                            <img loading="lazy" src="/assets/images/icons/icon-warranty-statement.svg" alt="Warranty">
                            <a href="<?= $languagePrefix ?>/warranty-statement" data-disabled="true" style="text-decoration: none; color: white"><?= $siteLanguage === 'id' ? 'Pernyataan Garansi' : 'Warranty Statement' ?></a>
                        </button>
                    </a>
                </li>
                <li class="list information list-mobile-information" onclick="location.href='<?= $languagePrefix ?>/privacy-policy'">
                    <a href="<?= $languagePrefix ?>/privacy-policy" style="text-decoration: none; color: white">
                        <button>
                            <img loading="lazy" src="/assets/images/icons/icon-privacy-policy.svg" alt="Privacy">
                            <a href="<?= $languagePrefix ?>/privacy-policy" data-disabled="true" style="text-decoration: none; color: white"><?= $siteLanguage === 'id' ? 'Kebijakan Privasi' : 'Privacy Policy' ?></a>
                        </button>
                    </a>
                </li>

                <li class="list" onclick="location.href='<?= $languagePrefix ?>/distributors'">
                    <button>
                        <a href="<?= $languagePrefix ?>/distributors" style="text-decoration: none; color: white"><?= $siteLanguage === 'id' ? 'Distributor' : 'Distributors' ?></a>
                    </button>
                </li>
                <li class="list article" onclick="location.href='<?= $articleLanguagePrefix ?>/articles'" style="margin-top: 0;">
                    <button>
                        <a href="<?= $articleLanguagePrefix ?>/articles" style="text-decoration: none; color: white"><?= $siteLanguage === 'id' ? 'Artikel' : 'Article' ?></a>
                    </button>
                </li>
            </ul>

            <ul class="menu__navigation__social">
                <li>
                    <a class="menu__navigation__language-link" href="<?= htmlspecialchars($languageToggleUrl, ENT_QUOTES, 'UTF-8') ?>" hreflang="<?= $siteLanguage === 'id' ? 'en' : 'id' ?>" aria-label="<?= $siteLanguage === 'id' ? 'Switch to English' : 'Ganti ke Bahasa Indonesia' ?>">
                        <span class="<?= $siteLanguage === 'en' ? 'is-active' : '' ?>">EN</span>/<span class="<?= $siteLanguage === 'id' ? 'is-active' : '' ?>">ID</span>
                    </a>
                </li>
                <li>
                    <a class="menu__navigation__shop-link" href="https://shop.brix-performance.com" target="_blank" rel="noopener noreferrer">
                        Shop
                    </a>
                </li>
            </ul>
        </nav>
    </div>
</header>
