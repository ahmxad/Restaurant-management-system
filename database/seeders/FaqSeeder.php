<?php

namespace Database\Seeders;

use App\Models\Faq;
use Illuminate\Database\Seeder;

class FaqSeeder extends Seeder
{
    /**
     * Seed fictional questions and answers, unless some already exist.
     */
    public function run(): void
    {
        if (Faq::query()->exists()) {
            return;
        }

        $faqs = [
            'How hot is the food?' => 'Each dish shows its spice level on the menu: mild, medium or hot. Many dishes let you choose the heat, so ask for less chilli if you prefer.',
            'What should I order for a table of four?' => 'Start with a full plate of seekh kebab and a full plate of chicken tikka, add a full karahi in the middle, and count two breads each.',
            'Do you have vegetarian dishes?' => 'Yes. Use the diet filter on the menu page to see every vegetarian and vegan dish.',
            'How do I check for allergens?' => 'Every dish page lists the allergens recorded for it. Our kitchen handles gluten, dairy and nuts, so tell the team about an allergy before you order.',
            'Why are some dishes marked "Not served right now"?' => 'A few dishes are cooked for part of the day only. The dish page shows the days and hours when they are served.',
            'Can I order online?' => 'Yes, for delivery, pickup or your table. You pay in cash. This is a demonstration, so no food is cooked or delivered.',
        ];

        foreach (array_keys($faqs) as $position => $question) {
            Faq::query()->create(['question' => $question, 'answer' => $faqs[$question], 'position' => $position]);
        }
    }
}
