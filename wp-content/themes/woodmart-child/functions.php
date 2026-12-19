<?php
/**
 * Woodmart Child Theme — Persian (fa_IR) Localization & Global Typography
 */

function woodmart_child_enqueue_styles() {
	wp_enqueue_style(
		'woodmart-child-vazirmatn',
		'https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700;800;900&display=swap',
		array(),
		null
	);
	wp_register_style(
		'child-style',
		get_stylesheet_directory_uri() . '/style.css',
		array( 'woodmart-style', 'woodmart-child-vazirmatn' ),
		'1.3.0'
	);
	wp_style_add_data( 'child-style', 'path', get_stylesheet_directory() . '/style.css' );
	wp_enqueue_style( 'child-style' );
}
add_action( 'wp_enqueue_scripts', 'woodmart_child_enqueue_styles', 10010 );

/**
 * Comprehensive Persian (fa_IR) translations for WoodMart & WoodMart Core frontend UI.
 */
function woodmart_child_fa_dictionary() {
	static $dict = null;
	if ( null !== $dict ) {
		return $dict;
	}
	$dict = array(
		// Header, Navigation & Accessibility
		'Skip to navigation'          => 'پرش به منو',
		'Skip to main content'        => 'پرش به محتوای اصلی',
		'Login / Register'            => 'ورود / ثبت‌نام',
		'Hello, %s'                   => 'سلام، %s',
		'Login'                       => 'ورود',
		'Register'                    => 'ثبت‌نام',
		'My account'                  => 'حساب کاربری من',
		'My Account'                  => 'حساب کاربری من',
		'Menu'                        => 'منو',
		'Categories'                  => 'دسته‌بندی‌ها',
		'All Categories'              => 'همه دسته‌بندی‌ها',
		'Browse Categories'           => 'دسته‌بندی محصولات',
		'Select category'             => 'انتخاب دسته‌بندی',
		'Search'                      => 'جستجو',
		'Search for products'         => 'جستجوی محصولات...',
		'Search for posts'            => 'جستجو در مطالب...',
		'Start typing to see products you are looking for.' => 'برای جستجو نام محصول را تایپ کنید...',
		'Close'                       => 'بستن',
		'Close (Esc)'                 => 'بستن',
		'Home'                        => 'صفحه اصلی',
		'Back to top'                 => 'بازگشت به بالا',
		'Scroll to top'               => 'بازگشت به بالا',

		// Login / Register Sidebar & Account Forms
		'Sign in'                     => 'ورود به حساب',
		'Log in'                      => 'ورود',
		'Username or email'           => 'نام کاربری یا ایمیل',
		'Username or email address'   => 'نام کاربری یا آدرس ایمیل',
		'Username'                    => 'نام کاربری',
		'Email address'               => 'آدرس ایمیل',
		'Password'                    => 'رمز عبور',
		'Required'                    => 'الزامی',
		'Remember me'                 => 'مرا به خاطر بسپار',
		'Lost your password?'         => 'رمز عبور خود را فراموش کرده‌اید؟',
		'No account yet?'             => 'هنوز حساب کاربری ندارید؟',
		'Create an Account'           => 'ایجاد حساب کاربری',
		'Or login with'               => 'یا ورود با',
		'Dashboard'                   => 'پیشخوان',
		'Orders'                      => 'سفارش‌ها',
		'Downloads'                   => 'دانلودها',
		'Addresses'                   => 'آدرس‌ها',
		'Account details'             => 'جزئیات حساب',
		'Wishlist'                    => 'علاقه‌مندی‌ها',
		'Logout'                      => 'خروج',
		'Log out'                     => 'خروج',

		// Cart, Checkout & Shop
		'Shopping cart'               => 'سبد خرید',
		'Cart'                        => 'سبد خرید',
		'Checkout'                    => 'تسویه حساب',
		'Order complete'              => 'تکمیل سفارش',
		'View cart'                   => 'مشاهده سبد خرید',
		'Proceed to checkout'         => 'ادامه جهت تسویه حساب',
		'No products in the cart.'    => 'هیچ محصولی در سبد خرید شما نیست.',
		'Return to shop'              => 'بازگشت به فروشگاه',
		'Add to cart'                 => 'افزودن به سبد خرید',
		'Select options'              => 'انتخاب گزینه‌ها',
		'Quick view'                  => 'مشاهده سریع',
		'Compare'                     => 'مقایسه',
		'Add to wishlist'             => 'افزودن به علاقه‌مندی‌ها',
		'Browse wishlist'             => 'مشاهده علاقه‌مندی‌ها',
		'Subtotal'                    => 'جمع جزء',
		'Subtotal:'                   => 'جمع جزء:',
		'Total'                       => 'مجموع',
		'Coupon code'                 => 'کد تخفیف',
		'Apply coupon'                => 'اعمال کد تخفیف',
		'Update cart'                 => 'به‌روزرسانی سبد خرید',
		'Filters'                     => 'فیلترها',
		'Filter'                      => 'فیلتر',
		'Show'                        => 'نمایش',
		'Sort by'                     => 'مرتب‌سازی بر اساس',
		'Default sorting'             => 'مرتب‌سازی پیش‌فرض',
		'Clear filters'               => 'پاک کردن فیلترها',
		'In stock'                    => 'موجود در انبار',
		'Out of stock'                => 'ناموجود',
		'Sale!'                       => 'تخفیف!',
		'New'                         => 'جدید',
		'Hot'                         => 'ویژه',
		'SKU:'                        => 'شناسه محصول:',
		'Category:'                   => 'دسته‌بندی:',
		'Categories:'                 => 'دسته‌بندی‌ها:',
		'Tag:'                        => 'برچسب:',
		'Tags:'                       => 'برچسب‌ها:',
		'Share'                       => 'اشتراک‌گذاری',
		'Share:'                      => 'اشتراک‌گذاری:',
		'Description'                 => 'توضیحات',
		'Additional information'      => 'اطلاعات بیشتر',
		'Reviews'                     => 'نظرات',
		'Related products'            => 'محصولات مرتبط',

		// Blog, Comments & Misc
		'Read more'                   => 'ادامه مطلب',
		'Continue reading'            => 'ادامه مطلب',
		'Previous'                    => 'قبلی',
		'Next'                        => 'بعدی',
		'Comments are closed.'        => 'امکان ثبت دیدگاه بسته است.',
		'Leave a comment'             => 'ثبت دیدگاه',
		'Submit'                      => 'ارسال',
		'All'                         => 'همه',
		'Nothing found'               => 'موردی یافت نشد',
		'Page not found'              => 'صفحه مورد نظر یافت نشد',
		'Not Found'                   => 'یافت نشد',
		'Toggle fullscreen'           => 'تمام صفحه',
		'Zoom in/out'                 => 'بزرگ‌نمایی',
		'Previous (arrow left)'       => 'قبلی',
		'Next (arrow right)'          => 'بعدی',
	);
	return $dict;
}

add_filter( 'gettext', function( $translated, $text, $domain ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return $translated;
	}
	if ( in_array( $domain, array( 'woodmart', 'woodmart-core', 'woocommerce', 'default' ), true ) ) {
		$dict = woodmart_child_fa_dictionary();
		if ( isset( $dict[ $text ] ) ) {
			return $dict[ $text ];
		}
	}
	return $translated;
}, 20, 3 );

add_filter( 'gettext_with_context', function( $translated, $text, $context, $domain ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return $translated;
	}
	if ( in_array( $domain, array( 'woodmart', 'woodmart-core', 'woocommerce' ), true ) ) {
		$dict = woodmart_child_fa_dictionary();
		if ( isset( $dict[ $text ] ) ) {
			return $dict[ $text ];
		}
	}
	return $translated;
}, 20, 4 );

add_filter( 'ngettext', function( $translation, $single, $plural, $number, $domain ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return $translation;
	}
	if ( in_array( $domain, array( 'woodmart', 'woodmart-core' ), true ) ) {
		if ( $single === '%s product' || $plural === '%s products' ) {
			return '%s محصول';
		}
		if ( $single === 'product' || $plural === 'products' ) {
			return 'محصول';
		}
		if ( $single === '%s item' || $plural === '%s items' ) {
			return '%s مورد';
		}
	}
	return $translation;
}, 20, 5 );

/**
 * Safety net for live hosting: if any hardcoded localhost:8086 URL remains in
 * Elementor HTML widgets or theme options after a migration, rewrite it on the fly
 * to the current live site URL so images and links never break.
 */
add_action( 'template_redirect', function() {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$home = untrailingslashit( home_url() );
	if ( stripos( $home, 'localhost:8086' ) !== false ) {
		return;
	}
	ob_start( function( $html ) use ( $home ) {
		if ( stripos( $html, 'localhost:8086' ) === false ) {
			return $html;
		}
		$html = str_replace(
			array(
				'https://localhost:8086',
				'http://localhost:8086',
				'https:\/\/localhost:8086',
				'http:\/\/localhost:8086',
			),
			array(
				$home,
				$home,
				str_replace( '/', '\/', $home ),
				str_replace( '/', '\/', $home ),
			),
			$html
		);
		return $html;
	} );
}, 0 );

