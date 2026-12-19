<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Shok_Raffle_Shortcodes {

    public static function init() {
        add_shortcode( 'shok_campaign_showcase', array( __CLASS__, 'render_showcase' ) );
        add_shortcode( 'shok_raffle_portal', array( __CLASS__, 'render_portal' ) );
        add_shortcode( 'shok_register_page', array( __CLASS__, 'render_register_page' ) );
        add_shortcode( 'shok_raffle_winners', array( __CLASS__, 'render_winners' ) );
    }

    private static function enqueue() {
        wp_enqueue_style( 'shok-raffle-css' );
        wp_enqueue_script( 'shok-raffle-js' );
    }

    private static function uploads_base() {
        $u = wp_upload_dir();
        return trailingslashit( $u['baseurl'] ) . '2026/09/';
    }

    /**
     * [shok_campaign_showcase]
     * Dedicated luxury promotional section for Shok Store Grand Shopping & Prize Campaign.
     */
    public static function render_showcase( $atts = array() ) {
        self::enqueue();
        $settings = shok_get_settings();
        $base     = self::uploads_base();

        $poster_fa = esc_url( $base . 'shok-poster-fa.webp' );
        $poster_en = esc_url( $base . 'shok-poster-en.webp' );

        $img_lsofa      = esc_url( $base . 'shok-prize-lsofa.webp' );
        $img_bridal     = esc_url( $base . 'shok-prize-bridal.webp' );
        $img_bridalbox  = esc_url( $base . 'shok-prize-bridalbox.webp' );
        $img_sofadining = esc_url( $base . 'shok-prize-sofadining.webp' );
        $img_dining     = esc_url( $base . 'shok-prize-dining.webp' );
        $img_cash       = esc_url( $base . 'shok-prize-cash.webp' );

        $lat = esc_attr( $settings['store_lat'] );
        $lng = esc_attr( $settings['store_lng'] );
        $map_embed = "https://maps.google.com/maps?q={$lat},{$lng}&z=16&output=embed&hl=fa";
        $gmap_url  = esc_url( $settings['store_map_url'] );
        $neshan_url = esc_url( "https://nshn.ir/?lat={$lat}&lng={$lng}" );
        $balad_url  = esc_url( "https://balad.ir/location?latitude={$lat}&longitude={$lng}&zoom=16" );
        $reg_url    = esc_url( home_url( '/register/' ) );

        $winners = Shok_Raffle_DB::get_published_winners();

        ob_start();
        ?>
        <section class="shok-campaign" id="shok-campaign" dir="rtl">
            <div class="shok-wrap">

                <!-- 1. LUXURY HERO + PROMOTIONAL POSTER (FA & EN) -->
                <div class="shok-hero">
                    <div class="shok-hero-content">
                        <span class="shok-pill">
                            <span class="shok-pill-dot"></span>
                            کمپین ویژه فروش حضوری و قرعه‌کشی
                        </span>
                        <h2 class="shok-title">کمپین بزرگ خرید و جوایز <span>فروشگاه شوک</span></h2>
                        <p class="shok-lead">
                            با هر خرید حضوری از فروشگاه شوک، کارت قرعه‌کشی اختصاصی (برنزی، نقره‌ای یا طلایی) دریافت کنید، شماره سریال کارت خود را آنلاین ثبت نمایید و شانس برنده شدن جوایز نفیس و تا <strong>۳۰۰ میلیون تومان پول نقد</strong> را داشته باشید!
                        </p>

                        <!-- In-Store Shopping Promotion Callout -->
                        <div class="shok-instore-banner">
                            <div class="shok-instore-icon" aria-hidden="true">🏪</div>
                            <div class="shok-instore-text">
                                <strong>ویژه خرید حضوری در فروشگاه شوک</strong>
                                <p>به فروشگاه شوک مراجعه کنید و با خرید حضوری، کارت قرعه‌کشی خود را دریافت کرده و در قرعه‌کشی جوایز شرکت نمایید.</p>
                            </div>
                        </div>

                        <!-- Quick Stats / Highlights -->
                        <div class="shok-quick-highlights">
                            <div class="shok-qh">
                                <strong>۳۰۰ کارت ویژه</strong>
                                <span>برنزی، نقره‌ای و طلایی</span>
                            </div>
                            <div class="shok-qh">
                                <strong>تا ۳۰۰ میلیون تومان</strong>
                                <span>جایزه نقدی و جهیزیه</span>
                            </div>
                            <div class="shok-qh">
                                <strong>پیامک آنی تأیید</strong>
                                <span>ثبت آنلاین و شفاف</span>
                            </div>
                        </div>

                        <div class="shok-hero-actions">
                            <a href="<?php echo $reg_url; ?>" class="shok-btn shok-btn-gold">
                                <span>ثبت آنلاین کارت قرعه‌کشی</span>
                                <span aria-hidden="true">←</span>
                            </a>
                            <a href="#shok-tiers" class="shok-btn shok-btn-outline">مشاهده کارت‌ها و جوایز</a>
                            <a href="#shok-location" class="shok-btn shok-btn-ghost">آدرس و مسیریابی فروشگاه</a>
                        </div>
                    </div>

                    <div class="shok-poster-box">
                        <div class="shok-poster-tabs" role="tablist" aria-label="نسخه پوستر کمپین">
                            <button type="button" class="shok-poster-tab is-active" data-poster-target="fa">پوستر فارسی</button>
                            <button type="button" class="shok-poster-tab" data-poster-target="en">نسخه انگلیسی پوستر</button>
                        </div>
                        <div class="shok-poster-frame" data-shok-lightbox="open" title="برای بزرگ‌نمایی کلیک کنید">
                            <img class="shok-poster-img is-active" data-poster-img="fa" src="<?php echo $poster_fa; ?>" alt="پوستر فارسی کمپین بزرگ خرید و جوایز فروشگاه شوک" loading="eager">
                            <img class="shok-poster-img" data-poster-img="en" src="<?php echo $poster_en; ?>" alt="Shok Store Grand Shopping & Prize Campaign English Poster" loading="lazy">
                            <span class="shok-poster-zoom-hint">🔍 بزرگ‌نمایی پوستر</span>
                        </div>
                    </div>
                </div>

                <!-- 2. THREE LUXURY CARD TIERS (BRONZE / SILVER / GOLD) -->
                <div class="shok-tiers-head" id="shok-tiers">
                    <span class="shok-kicker">دسته‌بندی کارت‌های قرعه‌کشی</span>
                    <h3>کارت‌های برنزی، نقره‌ای و طلایی فروشگاه شوک</h3>
                    <p>بر اساس مبلغ خرید حضوری خود، کارت قرعه‌کشی متناظر را در فروشگاه دریافت کرده و در قرعه‌کشی اختصاصی همان سطح شرکت کنید.</p>
                </div>

                <div class="shok-tiers-grid">

                    <!-- BRONZE TIER -->
                    <article class="shok-tier shok-tier-bronze">
                        <div class="shok-tier-header">
                            <div class="shok-tier-badge">★ سطح اول • برنزی</div>
                            <h4>کارت‌های برنزی</h4>
                            <div class="shok-tier-req">
                                <span class="shok-req-count">۱۰۰ عدد کارت خرید</span>
                                <strong class="shok-req-amount">۱۰٬۰۰۰٬۰۰۰ <small>تومان</small></strong>
                            </div>
                        </div>
                        <div class="shok-tier-prizes">
                            <div class="shok-tier-prize">
                                <img src="<?php echo $img_lsofa; ?>" alt="یک دست مبل ال" loading="lazy">
                                <div>
                                    <span class="shok-rank">جایزه اول</span>
                                    <strong>یک دست مبل ال</strong>
                                </div>
                            </div>
                            <div class="shok-tier-prize">
                                <img src="<?php echo $img_bridal; ?>" alt="پک جهیزیه" loading="lazy">
                                <div>
                                    <span class="shok-rank">جایزه دوم</span>
                                    <strong>پک جهیزیه</strong>
                                </div>
                            </div>
                            <div class="shok-tier-prize">
                                <img src="<?php echo $img_bridalbox; ?>" alt="پک جهیزیه ویژه" loading="lazy">
                                <div>
                                    <span class="shok-rank">جایزه سوم</span>
                                    <strong>پک جهیزیه</strong>
                                </div>
                            </div>
                        </div>
                        <a href="<?php echo esc_url( add_query_arg( 'tier', 'bronze', $reg_url ) ); ?>" class="shok-tier-cta">ثبت کارت برنزی ←</a>
                    </article>

                    <!-- SILVER TIER -->
                    <article class="shok-tier shok-tier-silver">
                        <div class="shok-tier-header">
                            <div class="shok-tier-badge">★★ سطح دوم • نقره‌ای</div>
                            <h4>کارت‌های نقره‌ای</h4>
                            <div class="shok-tier-req">
                                <span class="shok-req-count">۱۰۰ عدد کارت خرید</span>
                                <strong class="shok-req-amount">۳۰٬۰۰۰٬۰۰۰ <small>تومان</small></strong>
                            </div>
                        </div>
                        <div class="shok-tier-prizes">
                            <div class="shok-tier-prize">
                                <img src="<?php echo $img_sofadining; ?>" alt="یک دست مبل با ناهارخوری" loading="lazy">
                                <div>
                                    <span class="shok-rank">جایزه اول</span>
                                    <strong>یک دست مبل با ناهارخوری</strong>
                                </div>
                            </div>
                            <div class="shok-tier-prize">
                                <img src="<?php echo $img_dining; ?>" alt="سرویس ناهارخوری" loading="lazy">
                                <div>
                                    <span class="shok-rank">جایزه دوم</span>
                                    <strong>سرویس ناهارخوری</strong>
                                </div>
                            </div>
                            <div class="shok-tier-prize">
                                <img src="<?php echo $img_bridal; ?>" alt="پک جهیزیه" loading="lazy">
                                <div>
                                    <span class="shok-rank">جایزه سوم</span>
                                    <strong>پک جهیزیه</strong>
                                </div>
                            </div>
                        </div>
                        <a href="<?php echo esc_url( add_query_arg( 'tier', 'silver', $reg_url ) ); ?>" class="shok-tier-cta">ثبت کارت نقره‌ای ←</a>
                    </article>

                    <!-- GOLD TIER -->
                    <article class="shok-tier shok-tier-gold">
                        <div class="shok-tier-ribbon">جایزه نقدی ویژه</div>
                        <div class="shok-tier-header">
                            <div class="shok-tier-badge">👑 سطح ویژه • طلایی</div>
                            <h4>کارت‌های طلایی</h4>
                            <div class="shok-tier-req">
                                <span class="shok-req-count">۱۰۰ عدد کارت خرید</span>
                                <strong class="shok-req-amount">۵۰٬۰۰۰٬۰۰۰ <small>تومان</small></strong>
                            </div>
                        </div>
                        <div class="shok-tier-prizes">
                            <div class="shok-tier-prize">
                                <img src="<?php echo $img_cash; ?>" alt="پول نقد ۳۰۰ میلیون تومان" loading="lazy">
                                <div>
                                    <span class="shok-rank">جایزه اول</span>
                                    <strong>پول نقد ۳۰۰٬۰۰۰٬۰۰۰ تومان</strong>
                                </div>
                            </div>
                            <div class="shok-tier-prize">
                                <img src="<?php echo $img_cash; ?>" alt="پول نقد ۲۰۰ میلیون تومان" loading="lazy">
                                <div>
                                    <span class="shok-rank">جایزه دوم</span>
                                    <strong>پول نقد ۲۰۰٬۰۰۰٬۰۰۰ تومان</strong>
                                </div>
                            </div>
                            <div class="shok-tier-prize">
                                <img src="<?php echo $img_cash; ?>" alt="پول نقد ۱۰۰ میلیون تومان" loading="lazy">
                                <div>
                                    <span class="shok-rank">جایزه سوم</span>
                                    <strong>پول نقد ۱۰۰٬۰۰۰٬۰۰۰ تومان</strong>
                                </div>
                            </div>
                        </div>
                        <a href="<?php echo esc_url( add_query_arg( 'tier', 'gold', $reg_url ) ); ?>" class="shok-tier-cta">ثبت کارت طلایی ←</a>
                    </article>

                </div>

                <!-- 3. PUBLISHED WINNERS (SHOWN AUTOMATICALLY WHEN PUBLISHED IN ADMIN) -->
                <?php if ( ! empty( $winners ) ) : ?>
                    <?php echo self::render_winners_markup( $winners ); ?>
                <?php endif; ?>

                <!-- 4. STORE ADDRESS, INTERACTIVE MAP & NAVIGATION -->
                <div class="shok-location-card" id="shok-location">
                    <div class="shok-location-info">
                        <span class="shok-kicker">مراجعه حضوری و دریافت کارت</span>
                        <h3>آدرس و موقعیت مکانی فروشگاه شوک</h3>
                        <p class="shok-address-text">
                            <span aria-hidden="true">📍</span>
                            <?php echo esc_html( $settings['store_address'] ); ?>
                        </p>
                        <div class="shok-instore-note">
                            برای دریافت کارت قرعه‌کشی برنزی، نقره‌ای یا طلایی، به‌صورت حضوری به فروشگاه شوک مراجعه نمایید و پس از خرید، سریال کارت خود را در سایت ثبت کنید.
                        </div>
                        <div class="shok-nav-buttons">
                            <a href="<?php echo $gmap_url; ?>" target="_blank" rel="noopener noreferrer" class="shok-nav-btn shok-nav-gmap">
                                🗺️ مسیریابی با گوگل مپ
                            </a>
                            <a href="<?php echo $neshan_url; ?>" target="_blank" rel="noopener noreferrer" class="shok-nav-btn shok-nav-neshan">
                                🧭 مسیریابی با نشان
                            </a>
                            <a href="<?php echo $balad_url; ?>" target="_blank" rel="noopener noreferrer" class="shok-nav-btn shok-nav-balad">
                                📌 مسیریابی با بلد
                            </a>
                        </div>
                    </div>
                    <div class="shok-location-map">
                        <iframe
                            src="<?php echo esc_url( $map_embed ); ?>"
                            title="موقعیت مکانی فروشگاه شوک روی نقشه"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                            allowfullscreen>
                        </iframe>
                    </div>
                </div>

            </div>

            <!-- Lightbox Modal for Poster Zoom -->
            <div class="shok-lightbox" id="shokPosterLightbox" aria-hidden="true">
                <button type="button" class="shok-lightbox-close" aria-label="بستن">✕</button>
                <img src="<?php echo $poster_fa; ?>" alt="پوستر کمپین فروشگاه شوک" id="shokLightboxImg">
            </div>
        </section>
        <?php
        return ob_get_clean();
    }

    /**
     * [shok_raffle_portal]
     * Dedicated Online Raffle Card Registration + Status Check Portal.
     */
    public static function render_portal( $atts = array() ) {
        self::enqueue();
        $settings   = shok_get_settings();
        $pre_tier   = isset( $_GET['tier'] ) ? sanitize_key( wp_unslash( $_GET['tier'] ) ) : 'gold';
        if ( ! in_array( $pre_tier, array( 'bronze', 'silver', 'gold' ), true ) ) {
            $pre_tier = 'gold';
        }
        $terms_url   = esc_url( home_url( '/terms/' ) );
        $privacy_url = esc_url( home_url( '/privacy/' ) );

        ob_start();
        ?>
        <div class="shok-portal" id="shok-portal" dir="rtl">
            <div class="shok-portal-tabs" role="tablist">
                <button type="button" class="shok-ptab is-active" data-ptab="register">🎟️ ثبت کارت قرعه‌کشی</button>
                <button type="button" class="shok-ptab" data-ptab="status">🔎 استعلام وضعیت کارت</button>
            </div>

            <!-- TAB 1: REGISTER CARD -->
            <div class="shok-ppanel is-active" data-ppanel="register">
                <div class="shok-portal-head">
                    <h2>فرم ثبت آنلاین کارت قرعه‌کشی فروشگاه شوک</h2>
                    <p>شماره سریال درج‌شده روی کارت قرعه‌کشی خود را وارد کنید. هر شماره سریال فقط یک بار قابل ثبت است و بلافاصله پیامک تأیید برای شما ارسال می‌شود.</p>
                </div>

                <form id="shokRegForm" class="shok-form" novalidate>
                    <!-- Tier Selector -->
                    <div class="shok-field">
                        <label>نوع کارت قرعه‌کشی خود را انتخاب کنید <span class="shok-req">*</span></label>
                        <div class="shok-tier-selector">
                            <label class="shok-ts-opt shok-ts-bronze <?php echo $pre_tier === 'bronze' ? 'is-selected' : ''; ?>">
                                <input type="radio" name="card_category" value="bronze" <?php checked( $pre_tier, 'bronze' ); ?>>
                                <span class="shok-ts-medal">★</span>
                                <strong>کارت برنزی</strong>
                                <small>خرید ۱۰ میلیون تومان</small>
                            </label>
                            <label class="shok-ts-opt shok-ts-silver <?php echo $pre_tier === 'silver' ? 'is-selected' : ''; ?>">
                                <input type="radio" name="card_category" value="silver" <?php checked( $pre_tier, 'silver' ); ?>>
                                <span class="shok-ts-medal">★★</span>
                                <strong>کارت نقره‌ای</strong>
                                <small>خرید ۳۰ میلیون تومان</small>
                            </label>
                            <label class="shok-ts-opt shok-ts-gold <?php echo $pre_tier === 'gold' ? 'is-selected' : ''; ?>">
                                <input type="radio" name="card_category" value="gold" <?php checked( $pre_tier, 'gold' ); ?>>
                                <span class="shok-ts-medal">👑</span>
                                <strong>کارت طلایی</strong>
                                <small>خرید ۵۰ میلیون تومان</small>
                            </label>
                        </div>
                    </div>

                    <div class="shok-field">
                        <label for="shokSerial">شماره سریال اختصاصی کارت <span class="shok-req">*</span></label>
                        <input type="text" id="shokSerial" name="card_serial" class="shok-input shok-ltr-input" placeholder="SHOK-G-0001-ABCD" autocomplete="off" maxlength="40" required>
                        <small class="shok-hint">شماره سریال یکتای چاپ‌شده روی کارت قرعه‌کشی خود را دقیق وارد کنید.</small>
                    </div>

                    <div class="shok-field-row">
                        <div class="shok-field">
                            <label for="shokFullName">نام و نام خانوادگی <span class="shok-req">*</span></label>
                            <input type="text" id="shokFullName" name="full_name" class="shok-input" placeholder="نام و نام خانوادگی کامل" autocomplete="name" required>
                        </div>
                        <div class="shok-field">
                            <label for="shokMobile">شماره موبایل <span class="shok-req">*</span></label>
                            <input type="tel" id="shokMobile" name="mobile" class="shok-input shok-ltr-input" placeholder="09123456789" inputmode="tel" maxlength="11" autocomplete="tel" required>
                            <small class="shok-hint">پیامک تأیید و نتیجه قرعه‌کشی به این شماره ارسال می‌شود.</small>
                        </div>
                    </div>

                    <label class="shok-consent-box">
                        <input type="checkbox" id="shokConsent" name="consent" value="1">
                        <span><a href="<?php echo $terms_url; ?>">شرایط شرکت در قرعه‌کشی</a> و <a href="<?php echo $privacy_url; ?>">حریم خصوصی</a> را خوانده‌ام و می‌پذیرم.</span>
                    </label>

                    <div class="shok-alert shok-alert-error" id="shokRegError" role="alert" style="display:none"></div>

                    <button type="submit" class="shok-submit-btn" id="shokRegBtn">
                        <span class="shok-btn-text">ثبت کارت و دریافت پیامک تأیید</span>
                        <span class="shok-btn-spinner" style="display:none">در حال ثبت...</span>
                    </button>
                </form>

                <!-- Success Digital Receipt -->
                <div class="shok-receipt" id="shokRegReceipt" style="display:none">
                    <div class="shok-receipt-icon">✓</div>
                    <h3>کارت قرعه‌کشی شما با موفقیت ثبت شد!</h3>
                    <p id="shokReceiptMsg"></p>
                    <div class="shok-receipt-grid">
                        <div><span>شماره سریال</span><strong id="shokRecSerial" dir="ltr"></strong></div>
                        <div><span>نوع کارت</span><strong id="shokRecCat"></strong></div>
                        <div><span>نام شرکت‌کننده</span><strong id="shokRecName"></strong></div>
                        <div><span>شماره موبایل</span><strong id="shokRecMobile" dir="ltr"></strong></div>
                        <div><span>زمان قرعه‌کشی</span><strong id="shokRecDraw"><?php echo esc_html( $settings['draw_date_text'] ); ?></strong></div>
                        <div><span>وضعیت پیامک</span><strong id="shokRecSms">ارسال شد ✓</strong></div>
                    </div>
                    <button type="button" class="shok-btn shok-btn-outline" id="shokRegisterAnother">ثبت یک کارت دیگر</button>
                </div>
            </div>

            <!-- TAB 2: CHECK REGISTRATION STATUS -->
            <div class="shok-ppanel" data-ppanel="status">
                <div class="shok-portal-head">
                    <h2>استعلام وضعیت ثبت کارت قرعه‌کشی</h2>
                    <p>برای اطمینان از ثبت کارت و مشاهده وضعیت شرکت در قرعه‌کشی، شماره سریال کارت یا شماره موبایل ۱۱ رقمی خود را وارد کنید.</p>
                </div>

                <form id="shokStatusForm" class="shok-form" novalidate>
                    <div class="shok-status-search">
                        <input type="text" id="shokStatusQuery" class="shok-input shok-ltr-input" placeholder="شماره سریال کارت یا 09123456789" required>
                        <button type="submit" class="shok-submit-btn" id="shokStatusBtn">استعلام وضعیت</button>
                    </div>
                    <div class="shok-alert shok-alert-error" id="shokStatusError" style="display:none"></div>
                </form>

                <div class="shok-status-results" id="shokStatusResults" style="display:none"></div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * [shok_register_page]
     * Complete Persian RTL Registration Page (Hero + Live Portal + Store & Steps Sidebar).
     */
    public static function render_register_page( $atts = array() ) {
        self::enqueue();
        $settings = shok_get_settings();
        $gmap_url = esc_url( $settings['store_map_url'] );
        ob_start();
        ?>
        <section class="shok-campaign shok-register-page" dir="rtl">
            <div class="shok-seeds" aria-hidden="true">
                <b style="top:9%;right:7%"></b>
                <b style="top:26%;right:52%"></b>
                <b style="top:62%;right:5%"></b>
                <b style="top:78%;right:88%"></b>
            </div>
            <div class="shok-wrap">
                <div class="shok-tiers-head" style="margin-bottom:32px;">
                    <span class="shok-kicker">پورتال رسمی ثبت کارت قرعه‌کشی</span>
                    <h1 style="font-size:clamp(26px,3.4vw,38px);font-weight:900;color:#3B3027;margin:0 0 10px;">ثبت آنلاین کارت قرعه‌کشی فروشگاه شوک</h1>
                    <p>پس از خرید حضوری از فروشگاه شوک، شماره سریال کارت برنزی، نقره‌ای یا طلایی خود را وارد کنید تا در قرعه‌کشی ثبت شوید و پیامک تأیید دریافت کنید.</p>
                </div>
                <div class="shok-reg-layout">
                    <div class="shok-reg-main">
                        <?php echo self::render_portal(); ?>
                    </div>
                    <aside class="shok-reg-side">
                        <div class="shok-side-card">
                            <h3>📌 راهنمای سریع ثبت کارت</h3>
                            <ol class="shok-steps-list">
                                <li><strong>خرید حضوری:</strong> به فروشگاه شوک مراجعه کرده و متناسب با مبلغ خرید، کارت برنزی، نقره‌ای یا طلایی دریافت کنید.</li>
                                <li><strong>وارد کردن سریال:</strong> نوع کارت و شماره سریال یکتای درج‌شده روی کارت را همراه با نام و موبایل خود ثبت کنید.</li>
                                <li><strong>دریافت پیامک تأیید:</strong> بلافاصله پیامک تأیید شرکت در قرعه‌کشی برای شما ارسال می‌شود.</li>
                            </ol>
                        </div>
                        <div class="shok-side-card shok-side-tiers">
                            <h3>🏅 یادآوری سطوح کارت‌ها</h3>
                            <ul>
                                <li><span class="shok-dot-b"></span><strong>برنزی:</strong> خرید ۱۰ میلیون ← مبل ال و پک جهیزیه</li>
                                <li><span class="shok-dot-s"></span><strong>نقره‌ای:</strong> خرید ۳۰ میلیون ← مبل با ناهارخوری، ناهارخوری و پک جهیزیه</li>
                                <li><span class="shok-dot-g"></span><strong>طلایی:</strong> خرید ۵۰ میلیون ← ۳۰۰، ۲۰۰ و ۱۰۰ میلیون تومان پول نقد</li>
                            </ul>
                        </div>
                        <div class="shok-side-card">
                            <h3>🏪 آدرس فروشگاه شوک</h3>
                            <p style="font-size:13.5px;color:#55483D;margin:0 0 12px;"><?php echo esc_html( $settings['store_address'] ); ?></p>
                            <a href="<?php echo $gmap_url; ?>" target="_blank" rel="noopener noreferrer" class="shok-nav-btn shok-nav-gmap" style="width:100%;justify-content:center;">🗺️ مسیریابی در گوگل مپ</a>
                        </div>
                    </aside>
                </div>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }

    /**
     * [shok_raffle_winners]
     */
    public static function render_winners( $atts = array() ) {
        self::enqueue();
        $winners = Shok_Raffle_DB::get_published_winners();
        if ( empty( $winners ) ) {
            return '';
        }
        return '<div class="shok-winners-standalone" dir="rtl"><div class="shok-wrap">' . self::render_winners_markup( $winners ) . '</div></div>';
    }

    private static function render_winners_markup( $winners ) {
        ob_start();
        ?>
        <div class="shok-winners-box" id="shok-winners">
            <div class="shok-tiers-head">
                <span class="shok-kicker">اعلام نتایج رسمی</span>
                <h3>🏆 برندگان کمپین بزرگ فروشگاه شوک</h3>
                <p>تبریک به برندگان خوش‌شانس قرعه‌کشی فروشگاه شوک!</p>
            </div>
            <div class="shok-winners-grid">
                <?php foreach ( $winners as $w ) :
                    $masked_mobile = substr( $w->mobile, 0, 4 ) . '***' . substr( $w->mobile, -4 );
                    $tier_cls = 'shok-w-' . esc_attr( $w->card_category );
                ?>
                    <div class="shok-winner-card <?php echo $tier_cls; ?>">
                        <span class="shok-winner-tier">کارت <?php echo esc_html( shok_category_label( $w->card_category ) ); ?></span>
                        <strong class="shok-winner-name"><?php echo esc_html( $w->full_name ); ?></strong>
                        <div class="shok-winner-prize">🎁 <?php echo esc_html( $w->prize_awarded ? $w->prize_awarded : 'جایزه ویژه کمپین' ); ?></div>
                        <div class="shok-winner-meta">
                            <span dir="ltr"><?php echo esc_html( $w->card_serial ); ?></span>
                            <span dir="ltr"><?php echo esc_html( $masked_mobile ); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}
