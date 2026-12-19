<?php declare(strict_types=1);

function dm_default_menu_item_meta(string $name): array
{
    static $map = [
        'Solo Espresso' => ['Short · 5 kcal', 'A bold single shot of freshly pulled espresso.'],
        'Doppio Espresso' => ['Short · 10 kcal', 'Double shot of intense espresso with a thick golden crema.'],
        'Espresso' => ['Short · 5 kcal', 'A pure, intense shot of freshly ground espresso.'],
        'Cappuccino' => ['Regular · 120 kcal', 'Velvety steamed milk and airy foam over a rich espresso shot.'],
        'Latte' => ['Regular · 190 kcal', 'Smooth espresso topped with silky steamed milk.'],
        'Cafe Latte' => ['Regular · 190 kcal', 'Classic espresso blended with creamy steamed milk.'],
        'Caffe Latte' => ['Regular · 190 kcal', 'Smooth espresso topped with silky steamed milk.'],
        'Caffe Americano' => ['Regular · 10 kcal', 'Bold espresso lengthened with hot water for a clean, rich cup.'],
        'Iced Americano' => ['Tall · 15 kcal', 'Crisp espresso over ice with a clean, bold finish.'],
        'Caffe Mocha' => ['Regular · 250 kcal', 'Espresso and steamed milk with a rich chocolate finish.'],
        'Mocha' => ['Regular · 250 kcal', 'Espresso and steamed milk with rich dark chocolate.'],
        'Flat White' => ['Regular · 160 kcal', 'Velvety micro-foam poured over a double shot of espresso.'],
        'Cortado' => ['Short · 80 kcal', 'Balanced espresso cut with a touch of warm milk.'],
        'Caramel Macchiato' => ['Regular · 220 kcal', 'Steamed milk and espresso finished with sweet caramel drizzle.'],
        'White Chocolate Mocha' => ['Regular · 290 kcal', 'Espresso with steamed milk and creamy white chocolate.'],
        'Chocolate Cappuccino' => ['Regular · 180 kcal', 'Frothy cappuccino blended with rich chocolate notes.'],
        'Vanilla Latte' => ['Regular · 210 kcal', 'Silky latte infused with smooth vanilla flavour.'],
        'Velvet Vanilla Latte' => ['Regular · 230 kcal', 'Extra-creamy latte with a velvety vanilla finish.'],
        'Hazelnut Caffe Latte' => ['Regular · 220 kcal', 'Creamy latte with roasted hazelnut flavour.'],
        'Blonde Almond Latte' => ['Regular · 170 kcal', 'Smooth blonde espresso with almond milk and a mellow finish.'],
        'Honey Almond Flat White' => ['Regular · 180 kcal', 'Flat white with almond milk and a drizzle of honey.'],
        'Chocolate Cortado' => ['Short · 95 kcal', 'Espresso with warm milk and a touch of chocolate.'],
        'Hazelnut Cortado' => ['Short · 90 kcal', 'Espresso with warm milk and toasted hazelnut notes.'],
        'Vanilla Cortado' => ['Short · 90 kcal', 'Espresso with warm milk and sweet vanilla aroma.'],
        'Black Palm Jaggery Latte' => ['Regular · 220 kcal', 'Creamy latte sweetened with rich organic palm jaggery.'],
        'Malabar Caramel Flat White' => ['Regular · 190 kcal', 'Flat white with a caramel twist inspired by Malabar spices.'],
        'Short Hazelnut Flat White (Unsweetened)' => ['Short · 70 kcal', 'Unsweetened short flat white with roasted hazelnut flavour.'],
        'Short Double Blonde Vanilla Cortado' => ['Short · 75 kcal', 'Double blonde espresso with warm milk and vanilla.'],
        'Apricot Iced Shaken Espresso' => ['Tall · 140 kcal', 'Chilled shaken espresso with bright apricot sweetness.'],
        'Iced Caffe Americano' => ['Tall · 15 kcal', 'Refreshing iced espresso with a crisp, bold finish.'],
        'Iced Caffe Latte' => ['Tall · 180 kcal', 'Chilled espresso and milk over ice, smooth and refreshing.'],
        'Iced Latte' => ['Tall · 180 kcal', 'Silky cold milk poured over espresso and ice.'],
        'Iced Caffe Mocha' => ['Tall · 240 kcal', 'Iced espresso with milk and rich chocolate sauce.'],
        'Iced Cappuccino' => ['Tall · 140 kcal', 'Chilled cappuccino topped with airy cold foam.'],
        'Iced Chocolate Cappuccino' => ['Tall · 210 kcal', 'Iced cappuccino with creamy chocolate flavour.'],
        'Iced Caramel Macchiato' => ['Tall · 230 kcal', 'Iced milk and espresso with sweet caramel drizzle.'],
        'Iced Velvet Vanilla Latte' => ['Tall · 220 kcal', 'Chilled creamy latte with a velvety vanilla finish.'],
        'Iced White Mocha' => ['Tall · 280 kcal', 'Espresso and milk over ice with creamy white chocolate.'],
        'Iced Vanilla Latte' => ['Tall · 200 kcal', 'Refreshing iced latte with smooth vanilla sweetness.'],
        'Tall Iced Caramel Latte (Unsweetened)' => ['Tall · 110 kcal', 'Unsweetened tall iced latte with rich caramel notes.'],
        'Tall Iced Vanilla Latte' => ['Tall · 190 kcal', 'Tall iced latte with a gentle vanilla aroma.'],
        'Cold Brew' => ['Tall · 20 kcal', 'Slow-steeped for 12 hours for a smooth, low-acid coffee.'],
        'Mango Smoothie' => ['Regular · 220 kcal', 'Thick, creamy smoothie blended with ripe mangoes.'],
        'Butter Croissant' => ['1 Piece · 270 kcal', 'Flaky, golden croissant baked with rich butter.'],
        'Pain au Chocolat' => ['1 Piece · 330 kcal', 'Buttery pastry filled with melting dark chocolate.'],
        'Blueberry Muffin' => ['1 Piece · 310 kcal', 'Soft muffin packed with juicy blueberries.'],
        'Chicken Sausage Roll' => ['1 Piece · 370 kcal', 'Golden puff pastry wrapped around a savoury chicken sausage.'],
        'Avocado Toast' => ['2 Slices · 290 kcal', 'Toasted artisan bread topped with creamy smashed avocado.'],
        'Chicken Panini' => ['1 Panini · 420 kcal', 'Grilled panini filled with seasoned chicken and melted cheese.'],
        'Veggie Wrap' => ['1 Wrap · 310 kcal', 'Fresh tortilla wrap loaded with crisp garden vegetables.'],
        'Grilled Chicken Sandwich' => ['1 Sandwich · 390 kcal', 'Grilled chicken breast, lettuce and mayo on toasted bread.'],
        'Chicken Caesar Wrap' => ['1 Wrap · 420 kcal', 'Grilled chicken, romaine and Caesar dressing in a soft wrap.'],
        'BBQ Chicken Burger' => ['1 Burger · 540 kcal', 'Smoky BBQ chicken patty with cheese and crunchy slaw.'],
        'Tandoori Chicken Panini' => ['1 Panini · 450 kcal', 'Spiced tandoori chicken and cheese pressed in panini bread.'],
        'Samosa' => ['2 Pieces · 260 kcal', 'Crispy pastry parcels filled with spiced potatoes and peas.'],
        'Chicken Tikka' => ['6 Pieces · 320 kcal', 'Char-grilled chicken marinated in yogurt and aromatic spices.'],
        'Veg Manchurian' => ['1 Bowl · 280 kcal', 'Crisp vegetable dumplings tossed in tangy Manchurian sauce.'],
        'Tandoori Chicken' => ['Half · 380 kcal', 'Smoky clay-oven chicken marinated in tandoori spices.'],
        'French Fries' => ['1 Bowl · 320 kcal', 'Golden, crisp fries lightly salted and served hot.'],
        'Loaded Fries' => ['1 Bowl · 460 kcal', 'Crispy fries smothered with cheese, jalapeños and sauce.'],
        'Crispy Veg Fingers' => ['6 Pieces · 290 kcal', 'Crunchy crumb-fried vegetable sticks with dip.'],
        'Chicken Sausage & Eggs' => ['1 Plate · 430 kcal', 'Juicy chicken sausages served with eggs and toast.'],
        'Chicken Wings' => ['6 Pieces · 410 kcal', 'Crispy wings tossed in a smoky, spicy glaze.'],
        'Mutton Seekh Kebab' => ['4 Pieces · 350 kcal', 'Minced mutton kebabs grilled with fresh herbs.'],
        'Fish Fingers' => ['6 Pieces · 300 kcal', 'Golden crumbed fish fillets, crisp outside and flaky inside.'],
        'Chicken Nachos' => ['1 Bowl · 480 kcal', 'Crunchy nachos loaded with chicken, cheese and salsa.'],
        'Butter Chicken' => ['1 Bowl · 490 kcal', 'Tender chicken simmered in a rich, buttery tomato gravy.'],
        'Paneer Butter Masala' => ['1 Bowl · 450 kcal', 'Soft paneer cubes in a creamy, mildly spiced tomato gravy.'],
        'Dal Tadka' => ['1 Bowl · 280 kcal', 'Yellow lentils cooked with cumin and a sizzling garlic tempering.'],
        'Chicken Curry' => ['1 Bowl · 420 kcal', 'Home-style chicken curry simmered with onions and spices.'],
        'Fish Curry' => ['1 Bowl · 390 kcal', 'Fish simmered in a tangy coconut and tamarind gravy.'],
        'Mutton Rogan Josh' => ['1 Bowl · 520 kcal', 'Slow-cooked mutton in aromatic Kashmiri chilli gravy.'],
        'Mixed Grill Platter' => ['1 Platter · 680 kcal', 'A mixed platter of grilled meats with salad and chutney.'],
        'Grilled Steak' => ['1 Piece · 560 kcal', 'Juicy grilled steak finished with herb butter.'],
        'Creamy Pasta' => ['1 Bowl · 510 kcal', 'Al dente pasta tossed in a rich white cream sauce.'],
        'Kadai Chicken' => ['1 Bowl · 470 kcal', 'Chicken cooked with capsicum, onions and crushed kasuri methi.'],
        'Hakka Noodles' => ['1 Bowl · 430 kcal', 'Stir-fried noodles tossed with crunchy vegetables and soy.'],
        'Paneer Tikka Masala' => ['1 Bowl · 460 kcal', 'Grilled paneer in a smoky, spiced tomato masala.'],
        'Chicken Biryani' => ['1 Plate · 620 kcal', 'Fragrant basmati rice layered with spiced chicken and herbs.'],
        'Hyderabadi Biryani' => ['1 Plate · 680 kcal', 'Aromatic dum biryani with rich Hyderabadi spices.'],
        'Veg Biryani' => ['1 Plate · 520 kcal', 'Basmati rice cooked with fresh vegetables and saffron.'],
        'Prawn Biryani' => ['1 Plate · 590 kcal', 'Succulent prawns layered with fragrant spiced rice.'],
        'Fried Rice' => ['1 Plate · 460 kcal', 'Wok-tossed rice with colourful vegetables and spring onion.'],
        'Butter Naan' => ['1 Piece · 260 kcal', 'Soft tandoor-baked naan brushed with melted butter.'],
        'Garlic Naan' => ['1 Piece · 290 kcal', 'Tandoor naan topped with roasted garlic and coriander.'],
        'Bread Basket' => ['1 Basket · 520 kcal', 'An assortment of freshly baked naans and rotis.'],
        'Jalebi' => ['100 g · 330 kcal', 'Crisp golden spirals soaked in fragrant saffron syrup.'],
        'Chocolate Brownie' => ['1 Piece · 290 kcal', 'Dense, fudgy brownie made with dark chocolate.'],
        'Chocolate Cake' => ['1 Slice · 380 kcal', 'Moist chocolate sponge layered with silky ganache.'],
        'Cheesecake' => ['1 Slice · 360 kcal', 'Creamy baked cheesecake on a buttery biscuit base.'],
        'Tiramisu' => ['1 Slice · 340 kcal', 'Espresso-soaked sponge layered with mascarpone cream.'],
        'Butter Cookies' => ['4 Pieces · 210 kcal', 'Delicate, buttery cookies baked until crisp.'],
        'Masala Chai' => ['Regular · 100 kcal', 'Aromatic spiced tea brewed with milk and warming masala.'],
        'Filter Coffee' => ['Regular · 110 kcal', 'South Indian filter coffee with frothy steamed milk.'],
        'Fresh Fruit Juice' => ['Regular · 140 kcal', 'Freshly pressed seasonal fruits with no added sugar.'],
        'Masala Tea' => ['Regular · 95 kcal', 'Traditional milk tea infused with ginger and cardamom.'],
        'Fresh Orange Juice' => ['Regular · 120 kcal', 'Bright, freshly squeezed oranges served chilled.'],
        'Continental Breakfast' => ['1 Platter · 480 kcal', 'Eggs, toast, sausage, fruit and juice to start your day.'],
        'Pancakes with Honey' => ['3 Pieces · 360 kcal', 'Fluffy pancakes drizzled with golden honey.'],
        'Strawberry Pancakes' => ['3 Pieces · 390 kcal', 'Warm pancakes topped with strawberries and syrup.'],
        'Fresh Fruit Bowl' => ['1 Bowl · 150 kcal', 'Seasonal fruits cut fresh and served chilled.'],
        'Tomato Soup' => ['1 Bowl · 120 kcal', 'Smooth, slow-cooked tomato soup with a hint of basil.'],
        'Chicken Clear Soup' => ['1 Bowl · 110 kcal', 'Light, aromatic broth with shredded chicken and herbs.'],
        'Stuffed Mushrooms' => ['6 Pieces · 250 kcal', 'Baked mushroom caps filled with herbed cheese.'],
        'Tandoori Platter' => ['1 Platter · 560 kcal', 'An assortment of tandoori favourites grilled to perfection.'],
        'Mojito' => ['Regular · 180 kcal', 'Classic cocktail with mint, lime and soda.'],
        'Orange Sunset Cocktail' => ['Regular · 210 kcal', 'Refreshing cocktail with orange, grenadine and citrus.'],
        'Golden Fizz Cocktail' => ['Regular · 200 kcal', 'Sparkling golden cocktail with citrus and a sweet finish.'],
        'Virgin Mojito' => ['Regular · 90 kcal', 'Mint, lime and soda muddled into a cool, alcohol-free refresher.'],
        'Fresh Lime Soda' => ['Regular · 70 kcal', 'Sparkling soda with fresh lime and a pinch of salt or sugar.'],
        'Watermelon Cooler' => ['Regular · 110 kcal', 'Chilled watermelon juice with mint and lime.'],
        'Craft Beer' => ['330 ml · 150 kcal', 'Small-batch craft beer with a crisp, hoppy finish.'],
        'Draft Beer' => ['330 ml · 140 kcal', 'Chilled draft beer poured fresh with a light head.'],
        'Whiskey' => ['30 ml · 70 kcal', 'Smooth aged whiskey with warm oak and spice notes.'],
        'Red Wine' => ['150 ml · 125 kcal', 'Medium-bodied red wine with dark berry notes.'],
        'Veg Club Sandwich' => ['1 Sandwich · 330 kcal', 'Triple-decker sandwich with crisp veggies and cheese.'],
        'Chicken Wrap' => ['1 Wrap · 390 kcal', 'Juicy grilled chicken with fresh salad in a soft tortilla.'],
        'Classic Burger' => ['1 Burger · 480 kcal', 'Juicy grilled patty with lettuce, tomato and house sauce.'],
        'Cheeseburger' => ['1 Burger · 550 kcal', 'Char-grilled patty topped with melted cheddar cheese.'],
        'Grilled Chicken Burger' => ['1 Burger · 500 kcal', 'Flame-grilled chicken breast with smoky mayo and greens.'],
        'Hot Chocolate Sundae' => ['1 Sundae · 430 kcal', 'Warm chocolate sauce over creamy scoops and crunchy nuts.'],
        'Rainbow Sundae' => ['1 Sundae · 390 kcal', 'Colourful scoops with fruit sauce and sprinkles.'],
        'Fruit Sundae' => ['1 Sundae · 320 kcal', 'Creamy ice cream layered with fresh seasonal fruits.'],
        'Berry Cup' => ['1 Cup · 310 kcal', 'Mixed berry compote folded into creamy gelato.'],
        'Mango Sundae' => ['1 Sundae · 380 kcal', 'Alphonso mango scoops with mango sauce and cream.'],
        'Classic Sundae' => ['1 Sundae · 360 kcal', 'Vanilla and chocolate scoops with hot fudge and nuts.'],
        'Strawberry Milkshake' => ['1 Glass · 340 kcal', 'Creamy shake blended with ripe strawberries.'],
        'Chocolate Milkshake' => ['1 Glass · 390 kcal', 'Thick chocolate shake made with cocoa and ice cream.'],
        'Strawberry Shake' => ['1 Glass · 340 kcal', 'Thick shake blended with fresh strawberries and milk.'],
        'Chocolate Shake' => ['1 Glass · 390 kcal', 'Indulgent chocolate milkshake with creamy ice cream.'],
        'Ice Cream Sandwich' => ['1 Piece · 280 kcal', 'Creamy ice cream pressed between crisp chocolate wafers.'],
        'Chocolate Taco Cone' => ['1 Piece · 300 kcal', 'Crisp chocolate cone filled with chocolate ice cream and nuts.'],
        'Gelato Cup' => ['1 Cup · 240 kcal', 'Smooth artisan gelato served in a cup.'],
        'Assorted Gelato Scoops' => ['3 Scoops · 330 kcal', 'Three guest-favourite gelato flavours in one serving.'],
        'Premium Gelato' => ['1 Scoop · 130 kcal', 'Slow-churned gelato made with premium ingredients.'],
        'Chocolate Truffle' => ['1 Piece · 220 kcal', 'Smooth dark chocolate truffle with a rich creamy centre.'],
        'Fruit Smoothie Bowl' => ['1 Bowl · 280 kcal', 'Thick fruit smoothie topped with granola and fresh fruit.'],
        'Tropical Smoothie Bowl' => ['1 Bowl · 310 kcal', 'Mango, pineapple and banana blend with crunchy toppings.'],
        'Mixed Fruit Juice' => ['Regular · 150 kcal', 'A colourful blend of fresh seasonal fruits.'],
        'Orange Juice' => ['Regular · 120 kcal', 'Freshly squeezed orange juice rich in vitamin C.'],
        'Mosambi Juice' => ['Regular · 130 kcal', 'Sweet and tangy sweet lime juice, served chilled.'],
        'Mint Cooler' => ['Regular · 85 kcal', 'Cooling mint and lime over crushed ice.'],
        'Mango Delight' => ['Regular · 230 kcal', 'Creamy mango blend topped with vanilla ice cream.'],
        'Orange Cooler' => ['Regular · 110 kcal', 'Zesty orange cooler with a splash of soda and mint.'],
        'Watermelon Juice' => ['Regular · 100 kcal', 'Fresh watermelon juice served chilled with a mint hint.'],
        'Eggnog Latte' => ['Regular · 210 kcal', 'Creamy steamed eggnog with espresso and warm winter spices.'],
        'Eggnog Milkshake' => ['Tall · 340 kcal', 'Rich eggnog blended with vanilla ice cream and nutmeg.'],
        'Egg Custard Tart' => ['1 Piece · 280 kcal', 'Silky baked egg custard in a crisp golden pastry shell.'],
        'Chicken Keema Naan' => ['1 Piece · 390 kcal', 'Tandoor-baked naan stuffed with spiced minced chicken.'],
        'Egg White Whiskey Sour' => ['Regular · 190 kcal', 'Bourbon, lemon and a silky egg white foam shaken to order.'],
        'Eggnog Mocktail' => ['Regular · 220 kcal', 'Creamy eggnog mocktail with vanilla and a dusting of nutmeg.'],
        'Bacon Beer Cocktail' => ['330 ml · 210 kcal', 'Crisp lager blended with smoked bacon and a hint of maple.'],
        'Eggnog Sundae' => ['1 Sundae · 410 kcal', 'Vanilla eggnog ice cream topped with whipped cream and nutmeg.'],
        'Eggnog Shake' => ['Tall · 360 kcal', 'Chilled eggnog blended with ice cream and a dusting of cinnamon.'],
        'Eggnog Gelato Bar' => ['1 Piece · 260 kcal', 'Frozen eggnog gelato coated in white chocolate and crushed cookies.'],
        'Egg Custard Gelato' => ['1 Scoop · 160 kcal', 'Silky frozen custard gelato made with rich egg yolks and vanilla.'],
        'Eggnog Punch' => ['Regular · 190 kcal', 'Chilled eggnog punch with orange zest and warm spice.'],
        'Eggnog Smoothie Bowl' => ['1 Bowl · 320 kcal', 'Creamy eggnog smoothie topped with granola and fresh berries.'],
        'Eggnog Cooler' => ['Regular · 210 kcal', 'Refreshing eggnog cooler with vanilla and a hint of nutmeg.'],
        'Eggnog Chai' => ['Regular · 190 kcal', 'Spiced masala chai blended with creamy eggnog and honey.'],
    ];
    if (isset($map[$name])) {
        return ['portion' => $map[$name][0], 'description' => $map[$name][1]];
    }
    return ['portion' => 'Regular', 'description' => 'Freshly prepared in-house and served to order.'];
}

function dm_default_menu_item(string $name, float $price, int $isVeg, string $image): array
{
    $meta = dm_default_menu_item_meta($name);
    return [
        'name'        => $name,
        'price'       => $price,
        'is_veg'      => $isVeg,
        'image'       => $image,
        'portion'     => $meta['portion'],
        'description' => $meta['description'],
    ];
}

function dm_default_menu_sizes_json(float $price): ?string
{
    if ($price <= 0) {
        return null;
    }
    $sizes = [];
    foreach (['S', 'M', 'L'] as $key) {
        $sizes[$key] = ['price' => $price, 'available' => 1];
    }
    return json_encode($sizes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function dm_default_menu_categories(): array
{
    return [
        [
            'name' => 'Coffee',
            'items' => [
                ['name' => 'Solo Espresso', 'price' => 152, 'is_veg' => 1, 'image' => '/uploads/default-menu/solo-espresso.jpg'],
                ['name' => 'Doppio Espresso', 'price' => 167, 'is_veg' => 1, 'image' => '/uploads/default-menu/doppio-espresso.jpg'],
                ['name' => 'Cappuccino', 'price' => 226, 'is_veg' => 1, 'image' => '/uploads/default-menu/cappuccino.jpg'],
                ['name' => 'Latte', 'price' => 226, 'is_veg' => 1, 'image' => '/uploads/default-menu/latte.jpg'],
                ['name' => 'Caffe Americano', 'price' => 247, 'is_veg' => 1, 'image' => '/uploads/default-menu/caffe-americano.jpg'],
                ['name' => 'Caffe Latte', 'price' => 289, 'is_veg' => 1, 'image' => '/uploads/default-menu/caffe-latte.jpg'],
                ['name' => 'Caffe Mocha', 'price' => 337, 'is_veg' => 1, 'image' => '/uploads/default-menu/caffe-mocha.jpg'],
                ['name' => 'Flat White', 'price' => 289, 'is_veg' => 1, 'image' => '/uploads/default-menu/flat-white.jpg'],
                ['name' => 'Cortado', 'price' => 207, 'is_veg' => 1, 'image' => '/uploads/default-menu/cortado.jpg'],
                ['name' => 'Caramel Macchiato', 'price' => 362, 'is_veg' => 1, 'image' => '/uploads/default-menu/caramel-macchiato.jpg'],
                ['name' => 'White Chocolate Mocha', 'price' => 337, 'is_veg' => 1, 'image' => '/uploads/default-menu/white-chocolate-mocha.jpg'],
                ['name' => 'Chocolate Cappuccino', 'price' => 336, 'is_veg' => 1, 'image' => '/uploads/default-menu/chocolate-cappuccino.jpg'],
                ['name' => 'Vanilla Latte', 'price' => 320, 'is_veg' => 1, 'image' => '/uploads/default-menu/vanilla-latte.jpg'],
                ['name' => 'Velvet Vanilla Latte', 'price' => 157, 'is_veg' => 1, 'image' => '/uploads/default-menu/velvet-vanilla-latte.jpg'],
                ['name' => 'Hazelnut Caffe Latte', 'price' => 320, 'is_veg' => 1, 'image' => '/uploads/default-menu/hazelnut-caffe-latte.jpg'],
                ['name' => 'Blonde Almond Latte', 'price' => 347, 'is_veg' => 1, 'image' => '/uploads/default-menu/blonde-almond-latte.jpg'],
                ['name' => 'Honey Almond Flat White', 'price' => 409, 'is_veg' => 1, 'image' => '/uploads/default-menu/honey-almond-flat-white.jpg'],
                ['name' => 'Chocolate Cortado', 'price' => 310, 'is_veg' => 1, 'image' => '/uploads/default-menu/chocolate-cortado.jpg'],
                ['name' => 'Hazelnut Cortado', 'price' => 310, 'is_veg' => 1, 'image' => '/uploads/default-menu/hazelnut-cortado.jpg'],
                ['name' => 'Vanilla Cortado', 'price' => 310, 'is_veg' => 1, 'image' => '/uploads/default-menu/vanilla-cortado.jpg'],
                ['name' => 'Black Palm Jaggery Latte', 'price' => 357, 'is_veg' => 1, 'image' => '/uploads/default-menu/black-palm-jaggery-latte.jpg'],
                ['name' => 'Malabar Caramel Flat White', 'price' => 415, 'is_veg' => 1, 'image' => '/uploads/default-menu/malabar-caramel-flat-white.jpg'],
                ['name' => 'Short Hazelnut Flat White (Unsweetened)', 'price' => 352, 'is_veg' => 1, 'image' => '/uploads/default-menu/short-hazelnut-flat-white.jpg'],
                ['name' => 'Short Double Blonde Vanilla Cortado', 'price' => 389, 'is_veg' => 1, 'image' => '/uploads/default-menu/short-double-blonde-vanilla-cortado.jpg'],
                ['name' => 'Apricot Iced Shaken Espresso', 'price' => 415, 'is_veg' => 1, 'image' => '/uploads/default-menu/apricot-iced-shaken-espresso.jpg'],
                ['name' => 'Iced Caffe Americano', 'price' => 283, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-caffe-americano.jpg'],
                ['name' => 'Iced Caffe Latte', 'price' => 204, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-caffe-latte.jpg'],
                ['name' => 'Iced Caffe Mocha', 'price' => 273, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-caffe-mocha.jpg'],
                ['name' => 'Iced Cappuccino', 'price' => 204, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-cappuccino.jpg'],
                ['name' => 'Iced Chocolate Cappuccino', 'price' => 273, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-chocolate-cappuccino.jpg'],
                ['name' => 'Iced Caramel Macchiato', 'price' => 399, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-caramel-macchiato.jpg'],
                ['name' => 'Iced Velvet Vanilla Latte', 'price' => 393, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-velvet-vanilla-latte.jpg'],
                ['name' => 'Iced White Mocha', 'price' => 273, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-white-mocha.jpg'],
                ['name' => 'Iced Vanilla Latte', 'price' => 357, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-vanilla-latte.jpg'],
                ['name' => 'Tall Iced Caramel Latte (Unsweetened)', 'price' => 357, 'is_veg' => 1, 'image' => '/uploads/default-menu/tall-iced-caramel-latte.jpg'],
                ['name' => 'Tall Iced Vanilla Latte', 'price' => 157, 'is_veg' => 1, 'image' => '/uploads/default-menu/tall-iced-vanilla-latte.jpg'],
            ],
        ],
        [
            'name' => 'Pastries',
            'items' => [
                ['name' => 'Butter Croissant', 'price' => 160, 'is_veg' => 1, 'image' => '/uploads/default-menu/butter-croissant.jpg'],
                ['name' => 'Pain au Chocolat', 'price' => 190, 'is_veg' => 1, 'image' => '/uploads/default-menu/pain-au-chocolat.jpg'],
                ['name' => 'Blueberry Muffin', 'price' => 170, 'is_veg' => 1, 'image' => '/uploads/default-menu/blueberry-muffin.jpg'],
                ['name' => 'Chicken Sausage Roll', 'price' => 290, 'is_veg' => 0, 'image' => '/uploads/default-menu/chicken-panini.jpg'],
            ],
        ],
        [
            'name' => 'Light Bites',
            'items' => [
                ['name' => 'Avocado Toast', 'price' => 320, 'is_veg' => 1, 'image' => '/uploads/default-menu/avocado-toast.jpg'],
                ['name' => 'Chicken Panini', 'price' => 360, 'is_veg' => 0, 'image' => '/uploads/default-menu/chicken-panini.jpg'],
                ['name' => 'Veggie Wrap', 'price' => 280, 'is_veg' => 1, 'image' => '/uploads/default-menu/veggie-wrap.jpg'],
                ['name' => 'Grilled Chicken Sandwich', 'price' => 340, 'is_veg' => 0, 'image' => '/uploads/default-menu/chicken-tikka.jpg'],
                ['name' => 'Chicken Caesar Wrap', 'price' => 320, 'is_veg' => 0, 'image' => '/uploads/default-menu/chicken-wrap.jpg'],
                ['name' => 'BBQ Chicken Burger', 'price' => 380, 'is_veg' => 0, 'image' => '/uploads/default-menu/cheeseburger.jpg'],
                ['name' => 'Tandoori Chicken Panini', 'price' => 370, 'is_veg' => 0, 'image' => '/uploads/default-menu/chicken-panini.jpg'],
            ],
        ],
    ];
}

function dm_default_menu_catalog(): array
{
    $img = static fn(string $file): string => '/uploads/default-menu/' . $file;

    return [
        'cafe' => dm_default_menu_categories(),

        'restaurant' => [
            [
                'name' => 'Starters',
                'items' => [
                    dm_default_menu_item('Samosa', 120, 1, $img('samosa.jpg')),
                    dm_default_menu_item('Chicken Tikka', 320, 0, $img('chicken-tikka.jpg')),
                    dm_default_menu_item('Veg Manchurian', 220, 1, $img('veg-manchurian.jpg')),
                    dm_default_menu_item('Tandoori Chicken', 420, 0, $img('tandoori-chicken.jpg')),
                ],
            ],
            [
                'name' => 'Main Course',
                'items' => [
                dm_default_menu_item('Butter Chicken', 380, 0, $img('butter-chicken.jpg')),
                dm_default_menu_item('Paneer Butter Masala', 320, 1, $img('paneer-butter-masala.jpg')),
                dm_default_menu_item('Dal Tadka', 240, 1, $img('dal-tadka.jpg')),
                dm_default_menu_item('Chicken Curry', 360, 0, $img('chicken-curry.jpg')),
                dm_default_menu_item('Fish Curry', 420, 0, $img('chicken-curry.jpg')),
                dm_default_menu_item('Mutton Rogan Josh', 480, 0, $img('mixed-grill-platter.jpg')),
                dm_default_menu_item('Mixed Grill Platter', 520, 0, $img('mixed-grill-platter.jpg')),
                ],
            ],
            [
                'name' => 'Biryani & Rice',
                'items' => [
                    dm_default_menu_item('Chicken Biryani', 340, 0, $img('chicken-biryani.jpg')),
                    dm_default_menu_item('Hyderabadi Biryani', 380, 0, $img('hyderabadi-biryani.jpg')),
                    dm_default_menu_item('Veg Biryani', 280, 1, $img('veg-biryani.jpg')),
                    dm_default_menu_item('Prawn Biryani', 420, 0, $img('prawn-biryani.jpg')),
                    dm_default_menu_item('Fried Rice', 220, 1, $img('fried-rice.jpg')),
                ],
            ],
            [
                'name' => 'Breads',
                'items' => [
                    dm_default_menu_item('Butter Naan', 60, 1, $img('butter-naan.jpg')),
                    dm_default_menu_item('Garlic Naan', 70, 1, $img('garlic-naan.jpg')),
                    dm_default_menu_item('Bread Basket', 180, 1, $img('bread-basket.jpg')),
                ],
            ],
            [
                'name' => 'Desserts',
                'items' => [
                    dm_default_menu_item('Jalebi', 140, 1, $img('jalebi.jpg')),
                    dm_default_menu_item('Chocolate Brownie', 180, 1, $img('chocolate-brownie.jpg')),
                    dm_default_menu_item('Chocolate Cake', 200, 1, $img('chocolate-cake.jpg')),
                ],
            ],
            [
                'name' => 'Beverages',
                'items' => [
                    dm_default_menu_item('Masala Chai', 80, 1, $img('masala-chai.jpg')),
                    dm_default_menu_item('Filter Coffee', 100, 1, $img('filter-coffee.jpg')),
                    dm_default_menu_item('Fresh Fruit Juice', 140, 1, $img('fresh-fruit-juice.jpg')),
                ],
            ],
        ],

        'hotel' => [
            [
                'name' => 'Breakfast',
                'items' => [
                dm_default_menu_item('Continental Breakfast', 420, 0, $img('continental-breakfast.jpg')),
                dm_default_menu_item('Chicken Sausage & Eggs', 400, 0, $img('continental-breakfast.jpg')),
                dm_default_menu_item('Pancakes with Honey', 280, 1, $img('pancakes-with-honey.jpg')),
                dm_default_menu_item('Strawberry Pancakes', 300, 1, $img('strawberry-pancakes.jpg')),
                dm_default_menu_item('Fresh Fruit Bowl', 220, 1, $img('fresh-fruit-bowl.jpg')),
                ],
            ],
            [
                'name' => 'Soups & Starters',
                'items' => [
                dm_default_menu_item('Tomato Soup', 180, 1, $img('tomato-soup.jpg')),
                dm_default_menu_item('Chicken Clear Soup', 220, 0, $img('tomato-soup.jpg')),
                dm_default_menu_item('Crispy Veg Fingers', 240, 1, $img('crispy-veg-fingers.jpg')),
                dm_default_menu_item('Stuffed Mushrooms', 280, 1, $img('stuffed-mushrooms.jpg')),
                dm_default_menu_item('Tandoori Chicken', 420, 0, $img('tandoori-chicken.jpg')),
                dm_default_menu_item('Tandoori Platter', 520, 0, $img('tandoori-platter.jpg')),
                ],
            ],
            [
                'name' => 'Main Course',
                'items' => [
                dm_default_menu_item('Grilled Steak', 680, 0, $img('grilled-steak.jpg')),
                dm_default_menu_item('Creamy Pasta', 360, 1, $img('creamy-pasta.jpg')),
                dm_default_menu_item('Kadai Chicken', 380, 0, $img('kadai-chicken.jpg')),
                dm_default_menu_item('Chicken Biryani', 360, 0, $img('chicken-biryani.jpg')),
                dm_default_menu_item('Butter Chicken', 400, 0, $img('butter-chicken.jpg')),
                dm_default_menu_item('Hakka Noodles', 260, 1, $img('hakka-noodles.jpg')),
                dm_default_menu_item('Paneer Tikka Masala', 340, 1, $img('paneer-butter-masala.jpg')),
                ],
            ],
            [
                'name' => 'Desserts',
                'items' => [
                    dm_default_menu_item('Cheesecake', 260, 1, $img('cheesecake.jpg')),
                    dm_default_menu_item('Chocolate Cake', 220, 1, $img('chocolate-cake.jpg')),
                    dm_default_menu_item('Butter Cookies', 150, 1, $img('butter-cookies.jpg')),
                ],
            ],
            [
                'name' => 'Beverages',
                'items' => [
                    dm_default_menu_item('Cappuccino', 180, 1, $img('cappuccino.jpg')),
                    dm_default_menu_item('Masala Tea', 90, 1, $img('masala-chai.jpg')),
                    dm_default_menu_item('Fresh Orange Juice', 160, 1, $img('fresh-orange-juice.jpg')),
                ],
            ],
        ],

        'bar' => [
            [
                'name' => 'Cocktails',
                'items' => [
                    dm_default_menu_item('Mojito', 380, 1, $img('mojito.jpg')),
                    dm_default_menu_item('Orange Sunset Cocktail', 420, 1, $img('orange-sunset-cocktail.jpg')),
                    dm_default_menu_item('Golden Fizz Cocktail', 400, 1, $img('golden-fizz-cocktail.jpg')),
                ],
            ],
            [
                'name' => 'Mocktails',
                'items' => [
                    dm_default_menu_item('Virgin Mojito', 260, 1, $img('virgin-mojito.jpg')),
                    dm_default_menu_item('Fresh Lime Soda', 180, 1, $img('fresh-lime-soda.jpg')),
                    dm_default_menu_item('Watermelon Cooler', 220, 1, $img('watermelon-cooler.jpg')),
                    dm_default_menu_item('Fresh Fruit Juice', 200, 1, $img('fresh-fruit-juice.jpg')),
                ],
            ],
            [
                'name' => 'Beers & Wines',
                'items' => [
                    dm_default_menu_item('Craft Beer', 320, 1, $img('craft-beer.jpg')),
                    dm_default_menu_item('Draft Beer', 280, 1, $img('draft-beer.jpg')),
                    dm_default_menu_item('Whiskey', 450, 1, $img('whiskey.jpg')),
                    dm_default_menu_item('Red Wine', 480, 1, $img('red-wine.jpg')),
                ],
            ],
            [
                'name' => 'Starters',
                'items' => [
                dm_default_menu_item('French Fries', 180, 1, $img('french-fries.jpg')),
                dm_default_menu_item('Loaded Fries', 240, 1, $img('loaded-fries.jpg')),
                dm_default_menu_item('Crispy Veg Fingers', 240, 1, $img('crispy-veg-fingers.jpg')),
                dm_default_menu_item('Chicken Tikka', 320, 0, $img('chicken-tikka.jpg')),
                dm_default_menu_item('Chicken Wings', 340, 0, $img('chicken-tikka.jpg')),
                dm_default_menu_item('Mutton Seekh Kebab', 420, 0, $img('tandoori-chicken.jpg')),
                dm_default_menu_item('Fish Fingers', 360, 0, $img('crispy-veg-fingers.jpg')),
                ],
            ],
            [
                'name' => 'Snacks',
                'items' => [
                dm_default_menu_item('Veg Club Sandwich', 260, 1, $img('veg-club-sandwich.jpg')),
                dm_default_menu_item('Chicken Wrap', 300, 0, $img('chicken-wrap.jpg')),
                dm_default_menu_item('Classic Burger', 280, 0, $img('classic-burger.jpg')),
                dm_default_menu_item('Cheeseburger', 340, 0, $img('cheeseburger.jpg')),
                dm_default_menu_item('Chicken Nachos', 320, 0, $img('loaded-fries.jpg')),
                dm_default_menu_item('Grilled Chicken Burger', 360, 0, $img('classic-burger.jpg')),
                ],
            ],
        ],

        'ice_cream' => [
            [
                'name' => 'Sundaes',
                'items' => [
                    dm_default_menu_item('Hot Chocolate Sundae', 240, 1, $img('hot-chocolate-sundae.jpg')),
                    dm_default_menu_item('Rainbow Sundae', 260, 1, $img('rainbow-sundae.jpg')),
                    dm_default_menu_item('Fruit Sundae', 220, 1, $img('fruit-sundae.jpg')),
                    dm_default_menu_item('Berry Cup', 200, 1, $img('berry-cup.jpg')),
                ],
            ],
            [
                'name' => 'Shakes',
                'items' => [
                    dm_default_menu_item('Strawberry Milkshake', 190, 1, $img('strawberry-milkshake.jpg')),
                    dm_default_menu_item('Chocolate Milkshake', 210, 1, $img('chocolate-milkshake.jpg')),
                ],
            ],
            [
                'name' => 'Cones & Bars',
                'items' => [
                    dm_default_menu_item('Ice Cream Sandwich', 160, 1, $img('ice-cream-sandwich.jpg')),
                    dm_default_menu_item('Chocolate Taco Cone', 180, 1, $img('chocolate-taco-cone.jpg')),
                    dm_default_menu_item('Gelato Cup', 150, 1, $img('gelato-cup.jpg')),
                    dm_default_menu_item('Classic Sundae', 230, 1, $img('classic-sundae.jpg')),
                ],
            ],
            [
                'name' => 'Scoops & Desserts',
                'items' => [
                    dm_default_menu_item('Assorted Gelato Scoops', 220, 1, $img('assorted-gelato-scoops.jpg')),
                    dm_default_menu_item('Premium Gelato', 240, 1, $img('premium-gelato.jpg')),
                    dm_default_menu_item('Mango Sundae', 230, 1, $img('mango-sundae.jpg')),
                    dm_default_menu_item('Chocolate Truffle', 190, 1, $img('chocolate-truffle.jpg')),
                ],
            ],
        ],

        'juice_corner' => [
            [
                'name' => 'Fresh Juices',
                'items' => [
                    dm_default_menu_item('Orange Juice', 140, 1, $img('fresh-orange-juice.jpg')),
                    dm_default_menu_item('Mixed Fruit Juice', 160, 1, $img('fresh-fruit-juice.jpg')),
                    dm_default_menu_item('Watermelon Juice', 130, 1, $img('watermelon-cooler.jpg')),
                    dm_default_menu_item('Mosambi Juice', 140, 1, $img('mosambi-juice.jpg')),
                ],
            ],
            [
                'name' => 'Smoothies & Bowls',
                'items' => [
                    dm_default_menu_item('Tropical Smoothie Bowl', 240, 1, $img('tropical-smoothie-bowl.jpg')),
                    dm_default_menu_item('Fruit Smoothie Bowl', 220, 1, $img('fresh-fruit-bowl.jpg')),
                    dm_default_menu_item('Mango Delight', 200, 1, $img('mango-sundae.jpg')),
                ],
            ],
            [
                'name' => 'Shakes',
                'items' => [
                    dm_default_menu_item('Strawberry Shake', 170, 1, $img('strawberry-milkshake.jpg')),
                    dm_default_menu_item('Chocolate Shake', 190, 1, $img('chocolate-milkshake.jpg')),
                ],
            ],
            [
                'name' => 'Coolers',
                'items' => [
                    dm_default_menu_item('Virgin Mojito', 160, 1, $img('virgin-mojito.jpg')),
                    dm_default_menu_item('Fresh Lime Soda', 120, 1, $img('fresh-lime-soda.jpg')),
                    dm_default_menu_item('Orange Cooler', 150, 1, $img('orange-sunset-cocktail.jpg')),
                    dm_default_menu_item('Mint Cooler', 140, 1, $img('mojito.jpg')),
                ],
            ],
        ],
    ];
}

function dm_default_nonveg_item_for_category(string $categoryName): ?array
{
    static $map = [
        'Coffee'             => ['Eggnog Latte', 340, 'cappuccino.jpg'],
        'Cold Drinks'        => ['Eggnog Milkshake', 290, 'chocolate-milkshake.jpg'],
        'Pastries'           => ['Chicken Sausage Roll', 290, 'chicken-panini.jpg'],
        'Light Bites'        => ['Chicken Panini', 360, 'chicken-panini.jpg'],
        'Starters'           => ['Chicken Tikka', 320, 'chicken-tikka.jpg'],
        'Main Course'        => ['Butter Chicken', 380, 'butter-chicken.jpg'],
        'Biryani & Rice'     => ['Chicken Biryani', 340, 'chicken-biryani.jpg'],
        'Breads'             => ['Chicken Keema Naan', 120, 'butter-naan.jpg'],
        'Desserts'           => ['Egg Custard Tart', 220, 'cheesecake.jpg'],
        'Beverages'          => ['Eggnog Chai', 260, 'filter-coffee.jpg'],
        'Breakfast'          => ['Chicken Sausage & Eggs', 400, 'continental-breakfast.jpg'],
        'Soups & Starters'   => ['Chicken Clear Soup', 220, 'tomato-soup.jpg'],
        'Cocktails'          => ['Egg White Whiskey Sour', 460, 'orange-sunset-cocktail.jpg'],
        'Mocktails'          => ['Eggnog Mocktail', 240, 'chocolate-milkshake.jpg'],
        'Beers & Wines'      => ['Bacon Beer Cocktail', 420, 'craft-beer.jpg'],
        'Snacks'             => ['Chicken Wrap', 300, 'chicken-wrap.jpg'],
        'Sundaes'            => ['Eggnog Sundae', 280, 'hot-chocolate-sundae.jpg'],
        'Shakes'             => ['Eggnog Shake', 240, 'chocolate-milkshake.jpg'],
        'Cones & Bars'       => ['Eggnog Gelato Bar', 180, 'chocolate-taco-cone.jpg'],
        'Scoops & Desserts'  => ['Egg Custard Gelato', 230, 'premium-gelato.jpg'],
        'Fresh Juices'       => ['Eggnog Punch', 200, 'fresh-orange-juice.jpg'],
        'Smoothies & Bowls'  => ['Eggnog Smoothie Bowl', 260, 'fresh-fruit-bowl.jpg'],
        'Coolers'            => ['Eggnog Cooler', 180, 'mango-sundae.jpg'],
    ];
    if (!isset($map[$categoryName])) {
        return null;
    }
    [$name, $price, $image] = $map[$categoryName];
    return dm_default_menu_item($name, (float)$price, 0, '/uploads/default-menu/' . $image);
}

function dm_default_menu_for_restaurant(string $placeType, string $menuPreference, bool $combineMenus = false): array
{
    $catalog = dm_default_menu_catalog();
    $placeType = isset($catalog[$placeType]) ? $placeType : 'cafe';
    $types = $combineMenus ? ['cafe', 'restaurant', 'hotel', 'bar'] : [$placeType];

    $merged = [];
    foreach ($types as $type) {
        foreach ($catalog[$type] ?? [] as $category) {
            $catName = (string)$category['name'];
            if (!isset($merged[$catName])) {
                $merged[$catName] = ['name' => $catName, 'items' => []];
            }
            foreach ($category['items'] as $item) {
                $itemName = (string)$item['name'];
                if (!isset($merged[$catName]['items'][$itemName])) {
                    $meta = dm_default_menu_item_meta($itemName);
                    if (trim((string)($item['portion'] ?? '')) === '') {
                        $item['portion'] = $meta['portion'];
                    }
                    if (trim((string)($item['description'] ?? '')) === '') {
                        $item['description'] = $meta['description'];
                    }
                    $merged[$catName]['items'][$itemName] = $item;
                }
            }
        }
    }

    foreach ($merged as $catName => &$category) {
        $categoryHasNonVeg = false;
        foreach ($category['items'] as $item) {
            if ((int)($item['is_veg'] ?? 1) === 0) {
                $categoryHasNonVeg = true;
                break;
            }
        }
        if (!$categoryHasNonVeg) {
            $nonVegItem = dm_default_nonveg_item_for_category((string)$catName);
            if ($nonVegItem !== null && !isset($category['items'][$nonVegItem['name']])) {
                $category['items'][$nonVegItem['name']] = $nonVegItem;
            }
        }
    }
    unset($category);

    $hasNonVeg = false;
    foreach ($merged as $category) {
        foreach ($category['items'] as $item) {
            if ((int)($item['is_veg'] ?? 1) === 0) {
                $hasNonVeg = true;
            }
        }
    }

    $categories = [];
    foreach ($merged as $category) {
        $items = array_values($category['items']);
        if ($menuPreference === 'pure_veg') {
            $items = array_values(array_filter(
                $items,
                static fn(array $item): bool => (int)($item['is_veg'] ?? 1) === 1
            ));
        } elseif ($menuPreference === 'non_veg' && $hasNonVeg) {
            $items = array_values(array_filter(
                $items,
                static fn(array $item): bool => (int)($item['is_veg'] ?? 1) === 0
            ));
        }
        if (empty($items)) {
            continue;
        }
        $categories[] = ['name' => $category['name'], 'items' => $items];
    }

    return $categories;
}

function dm_backfill_default_menu_images(Database $db, int $restaurantId): int
{
    if ($restaurantId <= 0) {
        return 0;
    }

    $images = [];
    foreach (dm_default_menu_catalog() as $categories) {
        foreach ($categories as $category) {
            foreach ($category['items'] as $item) {
                if (!empty($item['image'])) {
                    $images[$item['name']] = $item['image'];
                }
            }
        }
    }
    if (empty($images)) {
        return 0;
    }

    $placeholders = [];
    $params = ['rid' => $restaurantId];
    $i = 0;
    foreach (array_keys($images) as $name) {
        $ph = ':n' . $i++;
        $placeholders[] = $ph;
        $params[$ph] = $name;
    }

    $missing = $db->fetchAll(
        'SELECT id, name FROM menu_items
         WHERE restaurant_id = :rid
           AND (image_url IS NULL OR image_url = \'\')
           AND name IN (' . implode(',', $placeholders) . ')',
        $params
    );

    $updated = 0;
    foreach ($missing as $row) {
        $name = (string)$row['name'];
        if (!isset($images[$name])) {
            continue;
        }
        $updated += $db->execute(
            'UPDATE menu_items SET image_url = :img
             WHERE id = :id AND restaurant_id = :rid AND (image_url IS NULL OR image_url = \'\')',
            ['img' => $images[$name], 'id' => (int)$row['id'], 'rid' => $restaurantId]
        );
    }
    return $updated;
}

function dm_backfill_default_menu_meta(Database $db, int $restaurantId): int
{
    if ($restaurantId <= 0) {
        return 0;
    }
    $rows = $db->fetchAll(
        'SELECT id, name, portion_info, description FROM menu_items
         WHERE restaurant_id = :rid
           AND (
                portion_info IS NULL OR TRIM(portion_info) = \'\'
                OR description IS NULL OR TRIM(description) = \'\'
           )',
        ['rid' => $restaurantId]
    );
    $updated = 0;
    foreach ($rows as $row) {
        $meta = dm_default_menu_item_meta((string)$row['name']);
        $sets = [];
        $params = ['id' => (int)$row['id'], 'rid' => $restaurantId];
        if (trim((string)($row['portion_info'] ?? '')) === '') {
            $sets[] = 'portion_info = :p';
            $params['p'] = $meta['portion'];
        }
        if (trim((string)($row['description'] ?? '')) === '') {
            $sets[] = 'description = :d';
            $params['d'] = $meta['description'];
        }
        if (!$sets) {
            continue;
        }
        $updated += $db->execute(
            'UPDATE menu_items SET ' . implode(', ', $sets)
            . ' WHERE id = :id AND restaurant_id = :rid',
            $params
        );
    }
    return $updated;
}

function dm_seed_default_menu_if_empty(
    Database $db,
    int $restaurantId,
    ?string $placeType = null,
    ?string $menuPreference = null,
    ?bool $combineMenus = null
): bool {
    if ($restaurantId <= 0) {
        return false;
    }

    $pdo = $db->getPdo();
    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $db->beginTransaction();
    }

    try {
        $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $lockSql = $driver === 'sqlite'
            ? 'SELECT id, place_type, menu_preference FROM restaurants WHERE id = :rid LIMIT 1'
            : 'SELECT id, place_type, menu_preference FROM restaurants WHERE id = :rid LIMIT 1 FOR UPDATE';
        $restaurant = $db->fetchOne($lockSql, ['rid' => $restaurantId]);
        if (!$restaurant) {
            if ($ownTransaction) { $db->commit(); }
            return false;
        }

        $placeType = $placeType ?? (string)($restaurant['place_type'] ?? 'cafe');
        $menuPreference = $menuPreference ?? (string)($restaurant['menu_preference'] ?? 'both');
        $combineMenus = $combineMenus ?? false;

        $categoryCount = (int)($db->fetchOne(
            'SELECT COUNT(*) AS cnt FROM categories WHERE restaurant_id = :rid',
            ['rid' => $restaurantId]
        )['cnt'] ?? 0);
        $itemCount = (int)($db->fetchOne(
            'SELECT COUNT(*) AS cnt FROM menu_items WHERE restaurant_id = :rid',
            ['rid' => $restaurantId]
        )['cnt'] ?? 0);

        if ($categoryCount > 0 || $itemCount > 0) {
            dm_backfill_default_menu_images($db, $restaurantId);
            dm_backfill_default_menu_meta($db, $restaurantId);
            if ($ownTransaction) { $db->commit(); }
            return false;
        }

        $menu = dm_default_menu_for_restaurant($placeType, $menuPreference, $combineMenus);
        if (empty($menu)) {
            if ($ownTransaction) { $db->commit(); }
            return false;
        }

        $categorySort = 0;
        foreach ($menu as $category) {
            $categorySort++;
            $categoryId = (int)$db->insert(
                'INSERT INTO categories (restaurant_id, name, sort_order) VALUES (:rid, :name, :sort)',
                ['rid' => $restaurantId, 'name' => $category['name'], 'sort' => $categorySort]
            );

            $itemSort = 0;
            foreach ($category['items'] as $item) {
                $itemSort++;
                $db->insert(
                    'INSERT INTO menu_items
                     (category_id, restaurant_id, name, portion_info, description, price, is_veg, is_available, image_url, sizes_json, sort_order)
                     VALUES (:cid, :rid, :name, :portion, :descr, :price, :veg, 1, :image, :sizes, :sort)',
                    [
                        'cid'     => $categoryId,
                        'rid'     => $restaurantId,
                        'name'    => $item['name'],
                        'portion' => (string)($item['portion'] ?? ''),
                        'descr'   => (string)($item['description'] ?? ''),
                        'price'   => number_format((float)$item['price'], 2, '.', ''),
                        'veg'     => (int)$item['is_veg'],
                        'image'   => (string)($item['image'] ?? ''),
                        'sizes'   => dm_default_menu_sizes_json((float)$item['price']),
                        'sort'    => $itemSort,
                    ]
                );
            }
        }

        dm_backfill_default_menu_images($db, $restaurantId);
        dm_backfill_default_menu_meta($db, $restaurantId);

        if ($ownTransaction) { $db->commit(); }
        return true;
    } catch (\Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
