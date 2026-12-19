<?php declare(strict_types=1);

/**
 * DearMenu – Destinations, currencies and customer-facing menu translations.
 * Admin UI strings are intentionally not translated here.
 */

function dm_destinations(): array
{
    static $destinations = null;
    if ($destinations === null) {
        $destinations = [
            'india' => [
                'label' => 'India', 'country' => 'India', 'region' => null,
                'currency' => 'INR', 'iso' => 'IN',
            ],
            'nepal' => [
                'label' => 'Nepal', 'country' => 'Nepal', 'region' => null,
                'currency' => 'NPR', 'iso' => 'NP',
            ],
            'bhutan' => [
                'label' => 'Bhutan', 'country' => 'Bhutan', 'region' => null,
                'currency' => 'BTN', 'iso' => 'BT',
            ],
            'bangladesh' => [
                'label' => 'Bangladesh', 'country' => 'Bangladesh', 'region' => null,
                'currency' => 'BDT', 'iso' => 'BD',
            ],
            'thailand' => [
                'label' => 'Thailand', 'country' => 'Thailand', 'region' => null,
                'currency' => 'THB', 'iso' => 'TH',
            ],
            'vietnam' => [
                'label' => 'Vietnam', 'country' => 'Vietnam', 'region' => null,
                'currency' => 'VND', 'iso' => 'VN',
            ],
            'bali' => [
                'label' => 'Bali, Indonesia', 'country' => 'Indonesia', 'region' => 'Bali',
                'currency' => 'IDR', 'iso' => 'ID',
            ],
        ];
    }
    return $destinations;
}

function dm_destination(string $key): ?array
{
    $destinations = dm_destinations();
    return $destinations[$key] ?? null;
}

function dm_destination_from_country_region(string $country, ?string $region = null): ?array
{
    $country = trim($country);
    $region = $region !== null ? trim($region) : '';
    foreach (dm_destinations() as $key => $dest) {
        if (strcasecmp($dest['country'], $country) === 0) {
            $destRegion = (string)($dest['region'] ?? '');
            if ($region === '' || strcasecmp($destRegion, $region) === 0 || $destRegion === '') {
                return ['key' => $key] + $dest;
            }
        }
    }
    if ($country !== '') {
        foreach (dm_destinations() as $key => $dest) {
            if (strcasecmp($dest['country'], $country) === 0) {
                return ['key' => $key] + $dest;
            }
        }
    }
    return null;
}

function dm_currencies(): array
{
    static $currencies = null;
    if ($currencies === null) {
        $currencies = [
            'INR' => ['code' => 'INR', 'symbol' => '₹', 'name' => 'Indian Rupee'],
            'NPR' => ['code' => 'NPR', 'symbol' => 'रू', 'name' => 'Nepalese Rupee'],
            'BTN' => ['code' => 'BTN', 'symbol' => 'Nu.', 'name' => 'Bhutanese Ngultrum'],
            'BDT' => ['code' => 'BDT', 'symbol' => '৳', 'name' => 'Bangladeshi Taka'],
            'THB' => ['code' => 'THB', 'symbol' => '฿', 'name' => 'Thai Baht'],
            'VND' => ['code' => 'VND', 'symbol' => '₫', 'name' => 'Vietnamese Dong'],
            'IDR' => ['code' => 'IDR', 'symbol' => 'Rp', 'name' => 'Indonesian Rupiah'],
            'USD' => ['code' => 'USD', 'symbol' => '$', 'name' => 'US Dollar'],
            'GBP' => ['code' => 'GBP', 'symbol' => '£', 'name' => 'British Pound'],
            'AED' => ['code' => 'AED', 'symbol' => 'د.إ', 'name' => 'UAE Dirham'],
            'CAD' => ['code' => 'CAD', 'symbol' => 'C$', 'name' => 'Canadian Dollar'],
            'AUD' => ['code' => 'AUD', 'symbol' => 'A$', 'name' => 'Australian Dollar'],
            'EUR' => ['code' => 'EUR', 'symbol' => '€', 'name' => 'Euro'],
            'SGD' => ['code' => 'SGD', 'symbol' => 'S$', 'name' => 'Singapore Dollar'],
            'JPY' => ['code' => 'JPY', 'symbol' => '¥', 'name' => 'Japanese Yen'],
        ];
    }
    return $currencies;
}

function dm_currency_label(string $code): string
{
    $currencies = dm_currencies();
    if (!isset($currencies[$code])) {
        return $code;
    }
    $c = $currencies[$code];
    return $c['name'] . ' (' . $c['symbol'] . ')';
}

function dm_currency_symbol(string $code): string
{
    $currencies = dm_currencies();
    if (isset($currencies[$code])) {
        return $currencies[$code]['symbol'];
    }
    return $currencies['INR']['symbol'];
}

function dm_currency_pair(string $code): array
{
    $currencies = dm_currencies();
    if (isset($currencies[$code])) {
        return [$currencies[$code]['code'], $currencies[$code]['symbol']];
    }
    return ['INR', $currencies['INR']['symbol']];
}

function dm_restaurant_currency_code(array $restaurant): string
{
    $code = strtoupper(trim((string)($restaurant['currency_code'] ?? '')));
    $currencies = dm_currencies();
    if (isset($currencies[$code])) {
        return $code;
    }
    if ($code === '') {
        // Legacy rows may only carry a stored symbol.
        $storedSymbol = trim((string)($restaurant['currency_symbol'] ?? ''));
        foreach ($currencies as $c) {
            if ($storedSymbol !== '' && $c['symbol'] === $storedSymbol) {
                return $c['code'];
            }
        }
    }
    return 'INR';
}

function dm_restaurant_currency_symbol(array $restaurant): string
{
    $code = dm_restaurant_currency_code($restaurant);
    $currencies = dm_currencies();
    if (isset($currencies[$code])) {
        return $currencies[$code]['symbol'];
    }
    $stored = trim((string)($restaurant['currency_symbol'] ?? ''));
    return $stored !== '' ? $stored : $currencies['INR']['symbol'];
}

function dm_currency_prefix(string $symbol): string
{
    $symbol = trim($symbol);
    if ($symbol === '') {
        return '';
    }
    $last = mb_substr($symbol, -1, 1, 'UTF-8');
    $needsSpace = (bool)preg_match('/[\p{L}\p{N}.]/u', $last);
    return $symbol . ($needsSpace ? ' ' : '');
}

function dm_money(float|int|string $amount, array $restaurant, int $decimals = 0): string
{
    return dm_currency_prefix(dm_restaurant_currency_symbol($restaurant))
        . number_format((float)$amount, $decimals);
}

function dm_country_iso(string $country): string
{
    $country = trim($country);
    foreach (dm_destinations() as $dest) {
        if (strcasecmp($dest['country'], $country) === 0) {
            return $dest['iso'];
        }
    }
    $map = [
        'United States' => 'US', 'United Kingdom' => 'GB', 'UAE' => 'AE',
        'United Arab Emirates' => 'AE', 'Canada' => 'CA', 'Australia' => 'AU',
        'Germany' => 'DE', 'France' => 'FR', 'Singapore' => 'SG', 'Japan' => 'JP',
    ];
    return $map[$country] ?? 'IN';
}

function dm_languages(): array
{
    static $languages = null;
    if ($languages === null) {
        $languages = [
            'en' => ['name' => 'English',    'label' => 'English',    'dir' => 'ltr', 'locale' => 'en_US'],
            'hi' => ['name' => 'Hindi',      'label' => 'हिन्दी',      'dir' => 'ltr', 'locale' => 'hi_IN'],
            'ar' => ['name' => 'Arabic',     'label' => 'العربية',    'dir' => 'rtl', 'locale' => 'ar_AR'],
            'fr' => ['name' => 'French',     'label' => 'Français',   'dir' => 'ltr', 'locale' => 'fr_FR'],
            'de' => ['name' => 'German',     'label' => 'Deutsch',    'dir' => 'ltr', 'locale' => 'de_DE'],
            'es' => ['name' => 'Spanish',    'label' => 'Español',    'dir' => 'ltr', 'locale' => 'es_ES'],
            'pt' => ['name' => 'Portuguese', 'label' => 'Português',  'dir' => 'ltr', 'locale' => 'pt_PT'],
            'ja' => ['name' => 'Japanese',   'label' => '日本語',      'dir' => 'ltr', 'locale' => 'ja_JP'],
            'bn' => ['name' => 'Bengali',    'label' => 'বাংলা',       'dir' => 'ltr', 'locale' => 'bn_BD'],
            'ne' => ['name' => 'Nepali',     'label' => 'नेपाली',      'dir' => 'ltr', 'locale' => 'ne_NP'],
            'th' => ['name' => 'Thai',       'label' => 'ไทย',        'dir' => 'ltr', 'locale' => 'th_TH'],
            'vi' => ['name' => 'Vietnamese', 'label' => 'Tiếng Việt', 'dir' => 'ltr', 'locale' => 'vi_VN'],
            'ko' => ['name' => 'Korean',     'label' => '한국어',      'dir' => 'ltr', 'locale' => 'ko_KR'],
            'zh' => ['name' => 'Chinese',    'label' => '中文',        'dir' => 'ltr', 'locale' => 'zh_CN'],
            'ta' => ['name' => 'Tamil',      'label' => 'தமிழ்',       'dir' => 'ltr', 'locale' => 'ta_IN'],
            'te' => ['name' => 'Telugu',     'label' => 'తెలుగు',      'dir' => 'ltr', 'locale' => 'te_IN'],
            'kn' => ['name' => 'Kannada',    'label' => 'ಕನ್ನಡ',      'dir' => 'ltr', 'locale' => 'kn_IN'],
            'ml' => ['name' => 'Malayalam',  'label' => 'മലയാളം',     'dir' => 'ltr', 'locale' => 'ml_IN'],
            'id' => ['name' => 'Indonesian', 'label' => 'Bahasa Indonesia', 'dir' => 'ltr', 'locale' => 'id_ID'],
        ];
    }
    return $languages;
}

function dm_normalize_language(?string $code): string
{
    $code = strtolower(trim((string)$code));
    $languages = dm_languages();
    return isset($languages[$code]) ? $code : 'en';
}

function dm_language_meta(?string $code): array
{
    $languages = dm_languages();
    return $languages[dm_normalize_language($code)];
}

function dm_menu_translations(): array
{
    static $translations = null;
    if ($translations !== null) {
        return $translations;
    }

    $en = [
        'place_cafe' => 'CAFE', 'place_restaurant' => 'RESTAURANT', 'place_hotel' => 'HOTEL',
        'place_bar' => 'BAR', 'place_ice_cream' => 'ICE CREAM', 'place_juice_corner' => 'JUICE CORNER',
        'all' => 'All', 'item' => 'item', 'items' => 'items', 'add' => 'Add', 'order' => 'Order',
        'total' => 'Total:', 'order_sent_title' => 'Order Sent!',
        'order_sent_desc' => 'Your order has been sent via {channel}. We\'ll confirm shortly.',
        'done' => 'Done', 'your_table' => 'Your Table', 'table' => 'Table',
        'special_offer' => 'Special Offer', 'menu_coming_soon' => 'Menu coming soon',
        'check_back_later' => 'Check back later', 'thank_you' => 'Thank you!',
        'digital_menu' => 'Digital Menu',
        'loading_menu' => 'Loading menu...', 'menu_load_error' => 'Could not load the menu.',
        'retry' => 'Retry',
        'search_placeholder' => 'Search for dishes…', 'order_type' => 'Order type',
        'dine_in' => 'Dine-in', 'takeaway' => 'Takeaway', 'delivery' => 'Delivery',
        'veg_only' => 'Veg only', 'non_veg' => 'Non-veg', 'bestseller' => 'Bestseller',
        'pure_veg' => 'Pure Veg', 'non_veg_pref' => 'Non-Veg', 'both_pref' => 'Veg & Non-Veg',
        'explore_menu' => 'Explore the menu', 'dishes' => 'dishes', 'dish' => 'dish',
        'recommended' => 'Recommended Items', 'recommended_sub' => 'Guest favourites, picked by our kitchen',
        'more' => 'More', 'customizable' => 'customizable', 'onwards' => 'onwards',
        'about_dish' => 'About this dish', 'choose_size' => 'Choose a size', 'add_item' => 'Add item',
        'no_results_title' => 'No dishes match', 'no_results_sub' => 'Try another search or clear the filters.',
        'sold_out' => 'Sold out', 'currently_sold_out' => 'Currently sold out',
        'menu' => 'Menu', 'cart' => 'Cart', 'info' => 'Info', 'your_order' => 'Your order',
        'your_cart' => 'Your cart', 'empty_cart_title' => 'Your cart is empty',
        'empty_cart_sub' => 'Add a few dishes from the menu.', 'browse_menu' => 'Browse menu',
        'your_name' => 'Your name', 'optional' => 'Optional', 'kitchen_note' => 'Note for the kitchen',
        'kitchen_note_ph' => 'e.g. less spicy, no onion', 'delivery_address' => 'Delivery address',
        'delivery_address_ph' => 'House / flat, street, landmark', 'delivery_phone' => 'Phone number',
        'delivery_phone_ph' => 'We may call to confirm delivery',
        'place_order' => 'Place order on {channel}', 'placing_order' => 'Placing order…',
        'order_placed' => 'Order placed', 'order_ready_send' => 'Order #{id} is ready to send',
        'order_send_desc' => 'Tap below to send it to {name} on {channel}. The kitchen starts once they receive it.',
        'send_on' => 'Send on {channel}', 'back_to_menu' => 'Back to menu',
        'rate_experience' => 'Rate your experience', 'rate_question' => 'How was your visit to {name}?',
        'tap_star' => 'Tap a star to rate', 'submit_review' => 'Submit review',
        'sending' => 'Sending…', 'review_name_ph' => 'Your name (optional)',
        'review_comment_ph' => 'What did you like? What can we do better?',
        'review_thanks' => 'Thank you for your review!', 'review_thanks_sub' => 'Your feedback helps {name} get better.',
        'see_all_reviews' => 'See all reviews', 'ratings_reviews' => 'Ratings & reviews', 'write_review' => 'Write a review',
        'no_reviews_title' => 'No reviews yet', 'no_reviews_sub' => 'Be the first to rate {name}.',
        'reviews' => 'reviews', 'review' => 'review', 'new_rate_us' => 'New · Rate us',
        'star_1' => 'Terrible', 'star_2' => 'Poor', 'star_3' => 'Okay', 'star_4' => 'Good', 'star_5' => 'Excellent!',
        'view_all' => 'View all', 'also_find_us' => 'Also find us on',
        'directions' => 'Directions', 'chat' => 'Chat', 'call' => 'Call',
        'restaurant_info' => 'Restaurant info', 'address' => 'Address', 'opening_hours' => 'Opening hours',
        'phone' => 'Phone', 'orders_on' => 'Orders on {channel}', 'you_are_at' => 'You are at',
        'todays_offer' => 'Today’s offer', 'limited_time' => 'Limited time · T&C apply',
        'order_easy_title' => 'Scan, tap, send — no app needed',
        'order_easy_sub' => 'Your order goes straight to the kitchen',
        'browse_categories' => 'Browse menu', 'close' => 'Close',
        'powered_by' => 'Powered by DearMenu', 'order_summary' => 'Order summary',
        'items_added' => 'ITEMS ADDED', 'item_added_up' => 'ITEM ADDED',
        'serving_size' => 'Serving size',     'recommended_by_chef' => 'Recommended by the chef',
    'chef_pick' => "Chef's pick",
        'menu_updated' => 'Menu updated', 'review_thanks_short' => 'Thanks for your review!',
        'full_menu' => 'Full menu', 'tap_to_explore' => 'Tap a category to explore',
        'spice_kitchen' => 'From our kitchen', 'order_now' => 'Order now',
        'added_toast' => 'Added {name}', 'order_on_channel' => 'Order on {channel}',
        'order_fine' => 'Your order is saved and sent to the restaurant through {channel}.',
        'delivery_required' => 'Please add your delivery address and phone number.',
        'order_error' => 'Could not send order. Please try again.',
        'categories' => 'categories', 'order_type_label' => 'Order type',
        'send_order' => 'Send order', 'review_wait' => 'Please wait a moment before sending another review.',
        'review_stars_required' => 'Please choose 1 to 5 stars.', 'your_review' => 'Your review',
        'clear_filters' => 'Clear filters', 'guest' => 'Guest',
        'rate_sub' => 'Tap a star to share your experience',
        'review_placeholder' => 'What did you like? What can we do better?',
        'rate_words_1' => 'Terrible', 'rate_words_2' => 'Poor', 'rate_words_3' => 'Okay',
        'rate_words_4' => 'Good', 'rate_words_5' => 'Excellent!',
        'reviews_kicker' => 'Reviews', 'what_guests_say' => 'What guests say',
        'guest_reviews' => 'Guest reviews', 'based_on_reviews' => 'Based on {count} reviews',
        'be_the_first' => 'Be the first to review',
        'no_reviews' => 'No reviews yet. Be the first to share your experience.',
        'order_via_chat' => 'Order via {channel}',
        'chat_banner_sub' => 'Chat with us to place your order',
        'in_cart' => 'in cart', 'back' => 'Back', 'send_via' => 'Send via {channel}',
        'cart_empty' => 'Your cart is empty', 'cart_empty_sub' => 'Add a few dishes from the menu.',
        'order_note' => 'Order note', 'name_optional' => 'Your name (optional)',
        'address_placeholder' => 'House / flat, street, landmark',
        'phone_placeholder' => 'Phone number',
        'note_placeholder' => 'e.g. less spicy, no onion',
        'pay_at_counter' => 'Pay at the counter after your meal.',
        'send_order_via' => 'Send order via {channel}', 'new_order' => 'New Order',
        'more_info' => 'More info', 'loading' => 'Loading…',
        'load_error' => 'Could not load the menu.', 'view_cart' => 'View cart',
    ];

    $translations = [
        'en' => $en,
        'hi' => [
            'place_cafe' => 'कैफ़े', 'place_restaurant' => 'रेस्तरां', 'place_hotel' => 'होटल',
            'place_bar' => 'बार', 'place_ice_cream' => 'आइस क्रीम', 'place_juice_corner' => 'जूस कॉर्नर',
            'all' => 'सभी', 'item' => 'आइटम', 'items' => 'आइटम', 'add' => 'जोड़ें', 'order' => 'ऑर्डर',
            'total' => 'कुल:', 'order_sent_title' => 'ऑर्डर भेजा गया!',
            'order_sent_desc' => 'आपका ऑर्डर {channel} के ज़रिए भेज दिया गया है। हम जल्द पुष्टि करेंगे।',
            'done' => 'हो गया', 'your_table' => 'आपकी टेबल', 'table' => 'टेबल',
            'special_offer' => 'खास ऑफ़र', 'menu_coming_soon' => 'मेन्यू जल्द आ रहा है',
            'check_back_later' => 'बाद में देखें', 'thank_you' => 'धन्यवाद!',
            'digital_menu' => 'डिजिटल मेन्यू',
        ],
        'ar' => [
            'place_cafe' => 'مقهى', 'place_restaurant' => 'مطعم', 'place_hotel' => 'فندق',
            'place_bar' => 'بار', 'place_ice_cream' => 'آيس كريم', 'place_juice_corner' => 'ركن العصائر',
            'all' => 'الكل', 'item' => 'عنصر', 'items' => 'عناصر', 'add' => 'إضافة', 'order' => 'اطلب',
            'total' => 'المجموع:', 'order_sent_title' => 'تم إرسال الطلب!',
            'order_sent_desc' => 'تم إرسال طلبك عبر {channel}. سنؤكد قريباً.',
            'done' => 'تم', 'your_table' => 'طاولتك', 'table' => 'طاولة',
            'special_offer' => 'عرض خاص', 'menu_coming_soon' => 'القائمة قادمة قريباً',
            'check_back_later' => 'تحقق لاحقاً', 'thank_you' => 'شكراً!',
            'digital_menu' => 'القائمة الرقمية',
        ],
        'fr' => [
            'place_cafe' => 'CAFÉ', 'place_restaurant' => 'RESTAURANT', 'place_hotel' => 'HÔTEL',
            'place_bar' => 'BAR', 'place_ice_cream' => 'GLACE', 'place_juice_corner' => 'COIN JUS',
            'all' => 'Tout', 'item' => 'article', 'items' => 'articles', 'add' => 'Ajouter', 'order' => 'Commander',
            'total' => 'Total :', 'order_sent_title' => 'Commande envoyée !',
            'order_sent_desc' => 'Votre commande a été envoyée via {channel}. Nous confirmerons sous peu.',
            'done' => 'Terminé', 'your_table' => 'Votre table', 'table' => 'Table',
            'special_offer' => 'Offre spéciale', 'menu_coming_soon' => 'Menu bientôt disponible',
            'check_back_later' => 'Revenez plus tard', 'thank_you' => 'Merci !',
            'digital_menu' => 'Menu numérique',
        ],
        'de' => [
            'place_cafe' => 'CAFÉ', 'place_restaurant' => 'RESTAURANT', 'place_hotel' => 'HOTEL',
            'place_bar' => 'BAR', 'place_ice_cream' => 'EISCREME', 'place_juice_corner' => 'SAFTBAR',
            'all' => 'Alle', 'item' => 'Artikel', 'items' => 'Artikel', 'add' => 'Hinzufügen', 'order' => 'Bestellen',
            'total' => 'Gesamt:', 'order_sent_title' => 'Bestellung gesendet!',
            'order_sent_desc' => 'Ihre Bestellung wurde über {channel} gesendet. Wir bestätigen in Kürze.',
            'done' => 'Fertig', 'your_table' => 'Ihr Tisch', 'table' => 'Tisch',
            'special_offer' => 'Sonderangebot', 'menu_coming_soon' => 'Menü kommt bald',
            'check_back_later' => 'Schauen Sie später wieder vorbei', 'thank_you' => 'Vielen Dank!',
            'digital_menu' => 'Digitales Menü',
        ],
        'es' => [
            'place_cafe' => 'CAFÉ', 'place_restaurant' => 'RESTAURANTE', 'place_hotel' => 'HOTEL',
            'place_bar' => 'BAR', 'place_ice_cream' => 'HELADO', 'place_juice_corner' => 'RINCÓN DE JUGOS',
            'all' => 'Todo', 'item' => 'artículo', 'items' => 'artículos', 'add' => 'Añadir', 'order' => 'Pedir',
            'total' => 'Total:', 'order_sent_title' => '¡Pedido enviado!',
            'order_sent_desc' => 'Tu pedido ha sido enviado por {channel}. Confirmaremos en breve.',
            'done' => 'Listo', 'your_table' => 'Tu mesa', 'table' => 'Mesa',
            'special_offer' => 'Oferta especial', 'menu_coming_soon' => 'Menú próximamente',
            'check_back_later' => 'Vuelve más tarde', 'thank_you' => '¡Gracias!',
            'digital_menu' => 'Menú digital',
        ],
        'pt' => [
            'place_cafe' => 'CAFÉ', 'place_restaurant' => 'RESTAURANTE', 'place_hotel' => 'HOTEL',
            'place_bar' => 'BAR', 'place_ice_cream' => 'GELADO', 'place_juice_corner' => 'ZONA DE SUMOS',
            'all' => 'Tudo', 'item' => 'item', 'items' => 'itens', 'add' => 'Adicionar', 'order' => 'Encomendar',
            'total' => 'Total:', 'order_sent_title' => 'Pedido enviado!',
            'order_sent_desc' => 'O seu pedido foi enviado via {channel}. Vamos confirmar em breve.',
            'done' => 'Concluído', 'your_table' => 'A sua mesa', 'table' => 'Mesa',
            'special_offer' => 'Oferta especial', 'menu_coming_soon' => 'Menu em breve',
            'check_back_later' => 'Volte mais tarde', 'thank_you' => 'Obrigado!',
            'digital_menu' => 'Menu digital',
        ],
        'ja' => [
            'place_cafe' => 'カフェ', 'place_restaurant' => 'レストラン', 'place_hotel' => 'ホテル',
            'place_bar' => 'バー', 'place_ice_cream' => 'アイスクリーム', 'place_juice_corner' => 'ジュースコーナー',
            'all' => 'すべて', 'item' => '品', 'items' => '品', 'add' => '追加', 'order' => '注文',
            'total' => '合計:', 'order_sent_title' => '注文を送信しました!',
            'order_sent_desc' => 'ご注文は{channel}で送信されました。まもなく確認いたします。',
            'done' => '完了', 'your_table' => 'あなたのテーブル', 'table' => 'テーブル',
            'special_offer' => '特別オファー', 'menu_coming_soon' => 'メニューは近日公開',
            'check_back_later' => '後でもう一度ご確認ください', 'thank_you' => 'ありがとうございます!',
            'digital_menu' => 'デジタルメニュー',
        ],
        'bn' => [
            'place_cafe' => 'ক্যাফে', 'place_restaurant' => 'রেস্তোরাঁ', 'place_hotel' => 'হোটেল',
            'place_bar' => 'বার', 'place_ice_cream' => 'আইসক্রিম', 'place_juice_corner' => 'জুস কর্নার',
            'all' => 'সব', 'item' => 'আইটেম', 'items' => 'আইটেম', 'add' => 'যোগ করুন', 'order' => 'অর্ডার করুন',
            'total' => 'মোট:', 'order_sent_title' => 'অর্ডার পাঠানো হয়েছে!',
            'order_sent_desc' => 'আপনার অর্ডার {channel}-এর মাধ্যমে পাঠানো হয়েছে। আমরা শীঘ্রই নিশ্চিত করব।',
            'done' => 'সম্পন্ন', 'your_table' => 'আপনার টেবিল', 'table' => 'টেবিল',
            'special_offer' => 'বিশেষ অফার', 'menu_coming_soon' => 'মেনু শীঘ্রই আসছে',
            'check_back_later' => 'পরে দেখুন', 'thank_you' => 'ধন্যবাদ!',
            'digital_menu' => 'ডিজিটাল মেনু',
        ],
        'ne' => [
            'place_cafe' => 'क्याफे', 'place_restaurant' => 'रेस्टुरेन्ट', 'place_hotel' => 'होटल',
            'place_bar' => 'बार', 'place_ice_cream' => 'आइसक्रिम', 'place_juice_corner' => 'जुस कर्नर',
            'all' => 'सबै', 'item' => 'वस्तु', 'items' => 'वस्तुहरू', 'add' => 'थप्नुहोस्', 'order' => 'अर्डर गर्नुहोस्',
            'total' => 'जम्मा:', 'order_sent_title' => 'अर्डर पठाइयो!',
            'order_sent_desc' => 'तपाईंको अर्डर {channel} मार्फत पठाइएको छ। हामी छिट्टै पुष्टि गर्नेछौं।',
            'done' => 'भयो', 'your_table' => 'तपाईंको टेबल', 'table' => 'टेबल',
            'special_offer' => 'विशेष अफर', 'menu_coming_soon' => 'मेनु छिट्टै आउँदैछ',
            'check_back_later' => 'पछि हेर्नुहोस्', 'thank_you' => 'धन्यवाद!',
            'digital_menu' => 'डिजिटल मेनु',
        ],
        'th' => [
            'place_cafe' => 'คาเฟ่', 'place_restaurant' => 'ร้านอาหาร', 'place_hotel' => 'โรงแรม',
            'place_bar' => 'บาร์', 'place_ice_cream' => 'ไอศกรีม', 'place_juice_corner' => 'มุมน้ำผลไม้',
            'all' => 'ทั้งหมด', 'item' => 'รายการ', 'items' => 'รายการ', 'add' => 'เพิ่ม', 'order' => 'สั่งซื้อ',
            'total' => 'รวม:', 'order_sent_title' => 'ส่งคำสั่งซื้อแล้ว!',
            'order_sent_desc' => 'คำสั่งซื้อของคุณถูกส่งผ่าน {channel} แล้ว เราจะยืนยันในไม่ช้า',
            'done' => 'เสร็จสิ้น', 'your_table' => 'โต๊ะของคุณ', 'table' => 'โต๊ะ',
            'special_offer' => 'ข้อเสนอพิเศษ', 'menu_coming_soon' => 'เมนูกำลังจะมา',
            'check_back_later' => 'กลับมาตรวจสอบภายหลัง', 'thank_you' => 'ขอบคุณ!',
            'digital_menu' => 'เมนูดิจิทัล',
        ],
        'vi' => [
            'place_cafe' => 'QUÁN CÀ PHÊ', 'place_restaurant' => 'NHÀ HÀNG', 'place_hotel' => 'KHÁCH SẠN',
            'place_bar' => 'QUÁN BAR', 'place_ice_cream' => 'KEM', 'place_juice_corner' => 'GÓC NƯỚC ÉP',
            'all' => 'Tất cả', 'item' => 'món', 'items' => 'món', 'add' => 'Thêm', 'order' => 'Đặt hàng',
            'total' => 'Tổng:', 'order_sent_title' => 'Đã gửi đơn hàng!',
            'order_sent_desc' => 'Đơn hàng của bạn đã được gửi qua {channel}. Chúng tôi sẽ xác nhận sớm.',
            'done' => 'Xong', 'your_table' => 'Bàn của bạn', 'table' => 'Bàn',
            'special_offer' => 'Ưu đãi đặc biệt', 'menu_coming_soon' => 'Thực đơn sắp ra mắt',
            'check_back_later' => 'Quay lại sau', 'thank_you' => 'Cảm ơn!',
            'digital_menu' => 'Thực đơn số',
        ],
        'ko' => [
            'place_cafe' => '카페', 'place_restaurant' => '레스토랑', 'place_hotel' => '호텔',
            'place_bar' => '바', 'place_ice_cream' => '아이스크림', 'place_juice_corner' => '주스 코너',
            'all' => '전체', 'item' => '품목', 'items' => '품목', 'add' => '추가', 'order' => '주문',
            'total' => '합계:', 'order_sent_title' => '주문이 전송되었습니다!',
            'order_sent_desc' => '주문이 {channel}(으)로 전송되었습니다. 곧 확인해 드리겠습니다.',
            'done' => '완료', 'your_table' => '내 테이블', 'table' => '테이블',
            'special_offer' => '특별 혜택', 'menu_coming_soon' => '메뉴 준비 중',
            'check_back_later' => '나중에 다시 확인해 주세요', 'thank_you' => '감사합니다!',
            'digital_menu' => '디지털 메뉴',
        ],
        'zh' => [
            'place_cafe' => '咖啡馆', 'place_restaurant' => '餐厅', 'place_hotel' => '酒店',
            'place_bar' => '酒吧', 'place_ice_cream' => '冰淇淋', 'place_juice_corner' => '果汁角',
            'all' => '全部', 'item' => '商品', 'items' => '商品', 'add' => '添加', 'order' => '下单',
            'total' => '合计：', 'order_sent_title' => '订单已发送！',
            'order_sent_desc' => '您的订单已通过 {channel} 发送。我们会尽快确认。',
            'done' => '完成', 'your_table' => '您的桌号', 'table' => '桌',
            'special_offer' => '特别优惠', 'menu_coming_soon' => '菜单即将推出',
            'check_back_later' => '请稍后再来查看', 'thank_you' => '谢谢！',
            'digital_menu' => '电子菜单',
        ],
        'ta' => [
            'place_cafe' => 'கஃபே', 'place_restaurant' => 'உணவகம்', 'place_hotel' => 'ஹோட்டல்',
            'place_bar' => 'பார்', 'place_ice_cream' => 'ஐஸ்கிரீம்', 'place_juice_corner' => 'ஜூஸ் கார்னர்',
            'all' => 'அனைத்தும்', 'item' => 'பொருள்', 'items' => 'பொருட்கள்', 'add' => 'சேர்', 'order' => 'ஆர்டர் செய்யுங்கள்',
            'total' => 'மொத்தம்:', 'order_sent_title' => 'ஆர்டர் அனுப்பப்பட்டது!',
            'order_sent_desc' => 'உங்கள் ஆர்டர் {channel} வழியாக அனுப்பப்பட்டது. விரைவில் உறுதிப்படுத்துவோம்.',
            'done' => 'முடிந்தது', 'your_table' => 'உங்கள் மேசை', 'table' => 'மேசை',
            'special_offer' => 'சிறப்பு சலுகை', 'menu_coming_soon' => 'மெனு விரைவில் வருகிறது',
            'check_back_later' => 'பின்னர் பாருங்கள்', 'thank_you' => 'நன்றி!',
            'digital_menu' => 'டிஜிட்டல் மெனு',
        ],
        'te' => [
            'place_cafe' => 'కేఫే', 'place_restaurant' => 'రెస్టారెంట్', 'place_hotel' => 'హోటల్',
            'place_bar' => 'బార్', 'place_ice_cream' => 'ఐస్ క్రీమ్', 'place_juice_corner' => 'జ్యూస్ కార్నర్',
            'all' => 'అన్నీ', 'item' => 'వస్తువు', 'items' => 'వస్తువులు', 'add' => 'జోడించండి', 'order' => 'ఆర్డర్ చేయండి',
            'total' => 'మొత్తం:', 'order_sent_title' => 'ఆర్డర్ పంపబడింది!',
            'order_sent_desc' => 'మీ ఆర్డర్ {channel} ద్వారా పంపబడింది. త్వరలో నిర్ధారిస్తాము.',
            'done' => 'పూర్తయింది', 'your_table' => 'మీ టేబుల్', 'table' => 'టేబుల్',
            'special_offer' => 'ప్రత్యేక ఆఫర్', 'menu_coming_soon' => 'మెనూ త్వరలో వస్తుంది',
            'check_back_later' => 'తర్వాత చూడండి', 'thank_you' => 'ధన్యవాదాలు!',
            'digital_menu' => 'డిజిటల్ మెనూ',
        ],
        'kn' => [
            'place_cafe' => 'ಕೆಫೆ', 'place_restaurant' => 'ರೆಸ್ಟೋರೆಂಟ್', 'place_hotel' => 'ಹೋಟೆಲ್',
            'place_bar' => 'ಬಾರ್', 'place_ice_cream' => 'ಐಸ್ ಕ್ರೀಮ್', 'place_juice_corner' => 'ಜ್ಯೂಸ್ ಕಾರ್ನರ್',
            'all' => 'ಎಲ್ಲಾ', 'item' => 'ಐಟಂ', 'items' => 'ಐಟಂಗಳು', 'add' => 'ಸೇರಿಸಿ', 'order' => 'ಆರ್ಡರ್ ಮಾಡಿ',
            'total' => 'ಒಟ್ಟು:', 'order_sent_title' => 'ಆರ್ಡರ್ ಕಳುಹಿಸಲಾಗಿದೆ!',
            'order_sent_desc' => 'ನಿಮ್ಮ ಆರ್ಡರ್ {channel} ಮೂಲಕ ಕಳುಹಿಸಲಾಗಿದೆ. ಶೀಘ್ರದಲ್ಲೇ ದೃಢೀಕರಿಸುತ್ತೇವೆ.',
            'done' => 'ಮುಗಿದಿದೆ', 'your_table' => 'ನಿಮ್ಮ ಟೇಬಲ್', 'table' => 'ಟೇಬಲ್',
            'special_offer' => 'ವಿಶೇಷ ಕೊಡುಗೆ', 'menu_coming_soon' => 'ಮೆನು ಶೀಘ್ರದಲ್ಲೇ ಬರಲಿದೆ',
            'check_back_later' => 'ನಂತರ ಪರಿಶೀಲಿಸಿ', 'thank_you' => 'ಧನ್ಯವಾದಗಳು!',
            'digital_menu' => 'ಡಿಜಿಟಲ್ ಮೆನು',
        ],
        'ml' => [
            'place_cafe' => 'കഫേ', 'place_restaurant' => 'റെസ്റ്റോറന്റ്', 'place_hotel' => 'ഹോട്ടൽ',
            'place_bar' => 'ബാർ', 'place_ice_cream' => 'ഐസ്ക്രീം', 'place_juice_corner' => 'ജ്യൂസ് കോർണർ',
            'all' => 'എല്ലാം', 'item' => 'ഇനം', 'items' => 'ഇനങ്ങൾ', 'add' => 'ചേർക്കുക', 'order' => 'ഓർഡർ ചെയ്യുക',
            'total' => 'ആകെ:', 'order_sent_title' => 'ഓർഡർ അയച്ചു!',
            'order_sent_desc' => 'നിങ്ങളുടെ ഓർഡർ {channel} വഴി അയച്ചു. ഉടൻ സ്ഥിരീകരിക്കും.',
            'done' => 'പൂർത്തിയായി', 'your_table' => 'നിങ്ങളുടെ മേശ', 'table' => 'മേശ',
            'special_offer' => 'പ്രത്യേക ഓഫർ', 'menu_coming_soon' => 'മെനു ഉടൻ വരുന്നു',
            'check_back_later' => 'പിന്നീട് പരിശോധിക്കുക', 'thank_you' => 'നന്ദി!',
            'digital_menu' => 'ഡിജിറ്റൽ മെനു',
        ],
        'id' => [
            'place_cafe' => 'KAFE', 'place_restaurant' => 'RESTORAN', 'place_hotel' => 'HOTEL',
            'place_bar' => 'BAR', 'place_ice_cream' => 'ES KRIM', 'place_juice_corner' => 'POJOK JUS',
            'all' => 'Semua', 'item' => 'item', 'items' => 'item', 'add' => 'Tambah', 'order' => 'Pesan',
            'total' => 'Total:', 'order_sent_title' => 'Pesanan Terkirim!',
            'order_sent_desc' => 'Pesanan Anda telah dikirim melalui {channel}. Kami akan segera mengonfirmasi.',
            'done' => 'Selesai', 'your_table' => 'Meja Anda', 'table' => 'Meja',
            'special_offer' => 'Penawaran Spesial', 'menu_coming_soon' => 'Menu segera hadir',
            'check_back_later' => 'Periksa kembali nanti', 'thank_you' => 'Terima kasih!',
            'digital_menu' => 'Menu Digital',
        ],
    ];

    return $translations;
}

function dm_t(?string $lang, string $key, array $replace = []): string
{
    $translations = dm_menu_translations();
    $lang = dm_normalize_language($lang);
    $value = $translations[$lang][$key] ?? $translations['en'][$key] ?? $key;
    foreach ($replace as $k => $v) {
        $value = str_replace('{' . $k . '}', (string)$v, $value);
    }
    return $value;
}
