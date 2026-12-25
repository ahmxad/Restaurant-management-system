<?php

namespace Database\Seeders;

use App\Enums\Allergen;
use App\Enums\DietaryLabel;
use App\Enums\SpiceLevel;
use App\Models\AddOnGroup;
use App\Models\MenuCategory;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fictional dishes and prices. Prices below are in rupees and stored in paisa.
 */
class MenuSeeder extends Seeder
{
    /**
     * Seed the demo menu, unless a menu already exists.
     */
    public function run(): void
    {
        if (MenuCategory::query()->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $groups = $this->seedAddOnGroups();

            foreach ($this->categories() as $position => $category) {
                $items = $category['items'];
                unset($category['items']);

                $record = MenuCategory::query()->create([
                    ...$category,
                    'slug' => Str::slug($category['name']),
                    'image_path' => $this->publishImage($category['image_path']),
                    'position' => $position,
                ]);

                foreach ($items as $itemPosition => $item) {
                    $this->seedItem($record, $item, $itemPosition, $groups);
                }
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<string, AddOnGroup>  $groups
     */
    private function seedItem(MenuCategory $category, array $data, int $position, Collection $groups): void
    {
        $slug = Str::slug($data['name']);

        $item = $category->items()->create([
            ...collect($data)->except(['prices', 'unavailable', 'groups', 'weekdays'])->all(),
            'slug' => $slug,
            'image_path' => $this->publishImage($slug),
            'position' => $position,
        ]);

        foreach (array_keys($data['prices']) as $index => $name) {
            $item->variants()->create([
                'name' => $name,
                'price' => $data['prices'][$name] * 100,
                'is_available' => ! in_array($name, $data['unavailable'] ?? [], true),
                'position' => $index,
            ]);
        }

        foreach ($data['groups'] ?? [] as $index => $group) {
            $item->addOnGroups()->attach($groups[$group], ['position' => $index]);
        }

        foreach ($data['weekdays'] ?? [] as $weekday) {
            $item->schedules()->create(['weekday' => $weekday, 'starts_at' => '13:00', 'ends_at' => '17:00']);
        }
    }

    /**
     * @return Collection<string, AddOnGroup>
     */
    private function seedAddOnGroups(): Collection
    {
        $groups = [
            'Choose your heat' => ['rule' => [1, 1], 'options' => ['Mild' => 0, 'Medium' => 0, 'Extra hot' => 0]],
            'On the side' => ['rule' => [0, 3], 'options' => ['Mint raita' => 120, 'Imli chutney' => 80, 'Kachumber salad' => 150, 'Extra naan' => 90]],
            'Make it richer' => ['rule' => [0, null], 'options' => ['Extra butter' => 150, 'Extra cheese' => 200, 'Extra boneless chicken' => 450]],
            'Sweetness' => ['rule' => [1, 1], 'options' => ['Regular' => 0, 'Less sugar' => 0, 'No sugar' => 0]],
        ];

        return collect($groups)->map(function (array $group, string $name): AddOnGroup {
            $record = AddOnGroup::query()->create([
                'name' => $name,
                'min_selections' => $group['rule'][0],
                'max_selections' => $group['rule'][1],
            ]);

            foreach (array_keys($group['options']) as $position => $option) {
                $record->addOns()->create([
                    'name' => $option,
                    'price' => $group['options'][$option] * 100,
                    'is_available' => $option !== 'Extra cheese',
                    'position' => $position,
                ]);
            }

            return $record;
        });
    }

    /**
     * Copy a bundled photo to the public disk. Dishes without a photo keep the placeholder.
     */
    private function publishImage(string $name): ?string
    {
        $source = database_path("seeders/images/menu/{$name}.webp");

        if (! is_file($source)) {
            return null;
        }

        $path = "menu/{$name}.webp";
        Storage::disk('public')->put($path, (string) file_get_contents($source));

        return $path;
    }

    /**
     * @return list<array{name: string, description: string, image_path: string, is_featured?: bool, items: list<array<string, mixed>>}>
     */
    private function categories(): array
    {
        $grill = ['Choose your heat', 'On the side'];
        $curry = ['Choose your heat', 'Make it richer', 'On the side'];

        return [
            [
                'name' => 'BBQ',
                'description' => 'Skewers and tikka, cooked over live coals to order.',
                'image_path' => 'mutton-boti',
                'is_featured' => true,
                'items' => [
                    ['name' => 'Seekh kebab', 'description' => 'Minced beef with green chilli, coriander and roasted cumin, pressed by hand onto a flat skewer.', 'prices' => ['Half plate, 2 skewers' => 690, 'Full plate, 4 skewers' => 1290], 'groups' => $grill, 'spice_level' => SpiceLevel::Medium, 'preparation_minutes' => 20, 'is_featured' => true],
                    ['name' => 'Chicken tikka', 'description' => 'Chicken on the bone, marinated in yoghurt, Kashmiri chilli and lemon, then charred at the edges.', 'prices' => ['Quarter, leg' => 520, 'Quarter, breast' => 560, 'Half' => 1040], 'groups' => $grill, 'allergens' => [Allergen::Dairy, Allergen::Mustard], 'spice_level' => SpiceLevel::Hot, 'preparation_minutes' => 25, 'is_featured' => true],
                    ['name' => 'Mutton boti', 'description' => 'Cubes of mutton rested overnight in raw papaya and spice until tender, then grilled fast.', 'prices' => ['Quarter kg' => 1150, 'Half kg' => 2200, 'One kg' => 4200], 'groups' => $grill, 'spice_level' => SpiceLevel::Medium, 'preparation_minutes' => 25],
                    ['name' => 'Hariyali tikka', 'description' => 'Boneless chicken in a green marinade of mint, coriander and hung yoghurt.', 'prices' => ['Single serving, 6 pieces' => 780, 'Double serving, 12 pieces' => 1480], 'groups' => $grill, 'allergens' => [Allergen::Dairy], 'spice_level' => SpiceLevel::Mild, 'preparation_minutes' => 20, 'is_sold_out' => true],
                ],
            ],
            [
                'name' => 'Karahi',
                'description' => 'Tomato, ginger and green chilli, cooked down hard in an iron pan.',
                'image_path' => 'chicken-karahi',
                'is_featured' => true,
                'items' => [
                    ['name' => 'Chicken karahi', 'description' => 'Chicken on the bone with tomato, ginger and crushed black pepper, finished with fresh coriander.', 'prices' => ['Half kg' => 1350, 'One kg' => 2500], 'groups' => $curry, 'spice_level' => SpiceLevel::Hot, 'preparation_minutes' => 35, 'is_featured' => true],
                    ['name' => 'Mutton karahi', 'description' => 'Mutton simmered in its own fat with tomato and green chilli, topped with cut ginger.', 'prices' => ['Half kg' => 2300, 'One kg' => 4400], 'unavailable' => ['Half kg'], 'groups' => $curry, 'spice_level' => SpiceLevel::Hot, 'preparation_minutes' => 45],
                ],
            ],
            [
                'name' => 'Handi',
                'description' => 'Slow, covered cooking for thicker and gentler gravies.',
                'image_path' => 'mutton-handi',
                'items' => [
                    ['name' => 'Chicken handi', 'description' => 'Chicken in a smooth tomato and cream gravy with dried fenugreek.', 'prices' => ['Single serving' => 890, 'Double serving' => 1650], 'groups' => $curry, 'allergens' => [Allergen::Dairy, Allergen::Nuts], 'spice_level' => SpiceLevel::Mild, 'preparation_minutes' => 30],
                    ['name' => 'Mutton handi', 'description' => 'Mutton on the bone in a dark onion gravy with whole spices.', 'prices' => ['Single serving' => 1450, 'Double serving' => 2750], 'groups' => $curry, 'allergens' => [Allergen::Dairy], 'spice_level' => SpiceLevel::Medium, 'preparation_minutes' => 40],
                    ['name' => 'Keema', 'description' => 'Minced beef fried dry with onion and tomato, under slit green chillies.', 'prices' => ['Single serving' => 850, 'Double serving' => 1600], 'groups' => $curry, 'spice_level' => SpiceLevel::Hot, 'preparation_minutes' => 25],
                    ['name' => 'Daal makhani', 'description' => 'Black lentils and kidney beans, simmered for hours and finished with butter.', 'prices' => ['Single serving' => 590, 'Double serving' => 1080], 'groups' => ['Choose your heat', 'On the side'], 'dietary_labels' => [DietaryLabel::Vegetarian], 'allergens' => [Allergen::Dairy], 'spice_level' => SpiceLevel::Mild, 'preparation_minutes' => 20],
                ],
            ],
            [
                'name' => 'Rice and biryani',
                'description' => 'Long-grain basmati, layered or cooked in stock.',
                'image_path' => 'chicken-biryani',
                'is_featured' => true,
                'items' => [
                    ['name' => 'Chicken biryani', 'description' => 'Basmati layered with spiced chicken, fried onion and saffron, then sealed and steamed.', 'prices' => ['Single serving' => 650, 'Double serving' => 1200, 'Family, serves 4' => 2300], 'groups' => ['On the side'], 'allergens' => [Allergen::Dairy], 'spice_level' => SpiceLevel::Medium, 'preparation_minutes' => 15, 'is_featured' => true],
                    ['name' => 'Yakhni pulao', 'description' => 'Rice cooked in slow chicken stock with fried onion and almonds. Served at lunch on weekdays.', 'prices' => ['Single serving' => 620, 'Double serving' => 1150], 'groups' => ['On the side'], 'allergens' => [Allergen::Nuts], 'spice_level' => SpiceLevel::Mild, 'preparation_minutes' => 15, 'weekdays' => range(CarbonInterface::MONDAY, CarbonInterface::FRIDAY)],
                ],
            ],
            [
                'name' => 'Breads',
                'description' => 'Baked against the clay wall of the tandoor.',
                'image_path' => 'roghni-naan',
                'items' => [
                    ['name' => 'Roghni naan', 'description' => 'Soft leavened bread brushed with milk and scattered with sesame.', 'prices' => ['One piece' => 90], 'dietary_labels' => [DietaryLabel::Vegetarian], 'allergens' => [Allergen::Gluten, Allergen::Dairy, Allergen::Sesame], 'preparation_minutes' => 8],
                    ['name' => 'Garlic naan', 'description' => 'Leavened bread with chopped garlic, coriander and melted butter.', 'prices' => ['One piece' => 130], 'dietary_labels' => [DietaryLabel::Vegetarian], 'allergens' => [Allergen::Gluten, Allergen::Dairy], 'preparation_minutes' => 8],
                    ['name' => 'Tandoori roti', 'description' => 'Whole-wheat flatbread with nothing in it but flour, water and salt.', 'prices' => ['One piece' => 40], 'dietary_labels' => [DietaryLabel::Vegan], 'allergens' => [Allergen::Gluten], 'preparation_minutes' => 8],
                ],
            ],
            [
                'name' => 'Starters',
                'description' => 'Fried to order, with green and imli chutney.',
                'image_path' => 'samosa',
                'items' => [
                    ['name' => 'Samosa', 'description' => 'Crisp pastry filled with potato, peas and crushed coriander seed.', 'prices' => ['Two pieces' => 180, 'Six pieces' => 480], 'groups' => ['On the side'], 'dietary_labels' => [DietaryLabel::Vegan], 'allergens' => [Allergen::Gluten], 'spice_level' => SpiceLevel::Medium, 'preparation_minutes' => 10],
                    ['name' => 'Pakora platter', 'description' => 'Onion, potato and spinach fritters in gram-flour batter, made for sharing.', 'prices' => ['Platter, serves 2' => 520], 'groups' => ['On the side'], 'dietary_labels' => [DietaryLabel::Vegan], 'spice_level' => SpiceLevel::Medium, 'preparation_minutes' => 12],
                ],
            ],
            [
                'name' => 'Drinks',
                'description' => 'Churned lassi and strong milk tea.',
                'image_path' => 'mango-lassi',
                'items' => [
                    ['name' => 'Sweet lassi', 'description' => 'Fresh yoghurt churned with sugar and a little cardamom.', 'prices' => ['Regular' => 260, 'Large' => 380], 'groups' => ['Sweetness'], 'dietary_labels' => [DietaryLabel::Vegetarian], 'allergens' => [Allergen::Dairy], 'preparation_minutes' => 5],
                    ['name' => 'Mango lassi', 'description' => 'Yoghurt blended with ripe mango pulp.', 'prices' => ['Regular' => 340, 'Large' => 480], 'groups' => ['Sweetness'], 'dietary_labels' => [DietaryLabel::Vegetarian], 'allergens' => [Allergen::Dairy], 'preparation_minutes' => 5],
                    ['name' => 'Doodh patti', 'description' => 'Tea leaves boiled in milk, never water, until it turns deep brown.', 'prices' => ['One glass' => 160], 'groups' => ['Sweetness'], 'dietary_labels' => [DietaryLabel::Vegetarian], 'allergens' => [Allergen::Dairy], 'preparation_minutes' => 8],
                    ['name' => 'Mint lemonade', 'description' => 'Lemon, crushed mint and black salt over ice.', 'prices' => ['One glass' => 220], 'groups' => ['Sweetness'], 'dietary_labels' => [DietaryLabel::Vegan], 'preparation_minutes' => 5],
                ],
            ],
            [
                'name' => 'Desserts',
                'description' => 'Something warm or something cold to finish.',
                'image_path' => 'gulab-jamun',
                'items' => [
                    ['name' => 'Gulab jamun', 'description' => 'Milk dumplings fried slowly and soaked in warm cardamom syrup.', 'prices' => ['Two pieces' => 240, 'Four pieces' => 440], 'dietary_labels' => [DietaryLabel::Vegetarian], 'allergens' => [Allergen::Dairy, Allergen::Gluten], 'preparation_minutes' => 5],
                    ['name' => 'Kheer', 'description' => 'Rice pudding cooked down with milk and cardamom, served cold in a clay bowl.', 'prices' => ['One bowl' => 280], 'dietary_labels' => [DietaryLabel::Vegetarian], 'allergens' => [Allergen::Dairy, Allergen::Nuts], 'preparation_minutes' => 5],
                ],
            ],
        ];
    }
}
