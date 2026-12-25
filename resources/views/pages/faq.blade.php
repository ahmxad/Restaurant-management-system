<x-layouts::public title="Questions" description="Answers about spice, allergens, serving times and ordering.">
    <x-site.page-header title="Good questions" />

    <div class="ground-parchment py-16 lg:py-24">
        <div class="shell">
            @if ($faqs->isEmpty())
                <p class="text-xl">No questions have been published yet. <a href="{{ route('contact') }}" class="font-semibold underline underline-offset-4">Contact the restaurant</a> instead.</p>
            @else
                <x-site.faqs :$faqs class="max-w-5xl" />
            @endif
        </div>
    </div>
</x-layouts::public>
