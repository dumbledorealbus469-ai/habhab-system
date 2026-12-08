<?php
/**
 * config/paymongo_config.php  —  SECRET FILE.
 * DITO lang ilalagay ang PayMongo secret key. HUWAG ilalagay sa HTML/JS,
 * huwag i-commit sa Git, at huwag buksan sa browser.
 *
 * KUHAIN ANG TEST KEY (walang totoong pera):
 *   1. https://dashboard.paymongo.com → siguraduhing Test Mode (toggle sa itaas)
 *   2. Settings → Developers → API Keys
 *   3. Kopyahin ang SECRET KEY — nagsisimula sa  sk_test_
 *      (HUWAG ang Publishable Key na nagsisimula sa pk_test_)
 *   4. Idikit sa PAYMONGO_SECRET_KEY sa ibaba, i-save ang file.
 *
 * HABANG WALANG LAMAN ANG KEY na ito:
 *   - Gumagana pa rin ang Cash on Delivery (COD).
 *   - Awtomatikong nakatago ang GCash / Maya / Card options sa checkout.
 *   - Hindi na magka-fatal error (puting screen) ang checkout page.
 */

// ====== 1) PAYMONGO SECRET KEY ======
// I-dikit dito ang sk_test_... key. Iwanang BLANKO pa lang kung wala pa.
define('PAYMONGO_SECRET_KEY', 'sk_test_DAnY85PGi6mdKL4Z75WBFFhR');

// ====== 2) WEBHOOK SIGNING SECRET (live/HTTPS server lang) ======
// Kunin sa Dashboard → Settings → Webhooks → Signing Secret (whsec_...).
// Iwanang BLANKO habang naka-localhost/XAMPP (walang public URL para sa webhook).
define('PAYMONGO_WEBHOOK_SECRET', '');

// ====== 3) FALLBACK PAYMENT CHANNELS ======
// Ginagamit kapag walang piniling channel ang dropdown.
define('PAYMONGO_PAYMENT_METHODS', ['gcash', 'paymaya', 'card']);

// ====== 4) APP BASE URL (OPSYONAL) ======
// Awtomatikong nadedetect ang URL (hal. http://localhost/habhab) kaya HINDI
// kailangang baguhin ito sa lokal. I-uncomment lang kapag:
//   - nasa LIVE/HTTPS server ka, o
//   // kakaibang port/folder ang setup mo at mali ang na-detect na URL.
// define('APP_BASE_URL', 'http://localhost/habhab');
