<?php

use App\Enums\DietaryLabel;
use App\Enums\ItemAvailability;
use App\Enums\SpiceLevel;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Services\OpeningSchedule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public ?string $categorySlug = null;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $diet = '';

    #[Url(except: '')]
    public string $spice = '';

    #[Url(as: 'available', except: false)]
    public bool $availableOnly = false;

    public function mount(?string $category = null): void
    {
        $this->categorySlug = $category;

        abort_if($category !== null && $this->category === null, 404);
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'diet', 'spice', 'availableOnly');
    }

    #[Computed]
    public function category(): ?MenuCategory
    {
        return $this->categories->firstWhere('slug', $this->categorySlug);
    }

    /**
     * @return Collection<int, MenuCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return MenuCategory::query()->visible()->get();
    }

    /**
     * The visible categories with their matching items, without empty ones.
     * shortcut: loads the whole menu at once, paginate if a menu ever passes a few hundred dishes.
     *
     * @return Collection<int, MenuCategory>
     */
    #[Computed]
    public function sections(): Collection
    {
        $diet = DietaryLabel::tryFrom($this->diet);
        $spice = SpiceLevel::tryFrom((int) $this->spice);
        $now = app(OpeningSchedule::class)->now();

        return MenuCategory::query()
            ->visible()
            ->when($this->categorySlug, fn ($query, string $slug) => $query->where('slug', $slug))
            ->with(['items' => fn ($items) => $items
                ->visible()
                ->search(Str::limit($this->search, 80, ''))
                ->when($diet, fn ($query) => $query->suitableFor($diet))
                ->when($spice, fn ($query) => $query->where('spice_level', $spice))
                ->with(['category', 'variants', 'schedules'])])
            ->get()
            ->each(fn (MenuCategory $category) => $category->setRelation('items', $category->items->filter(
                fn (MenuItem $item) => ! $this->availableOnly || $item->availabilityAt($now) === ItemAvailability::Available,
            )))
            ->filter(fn (MenuCategory $category) => $category->items->isNotEmpty());
    }

    public function render(): View
    {
        return $this->view()->layout('layouts::public', [
            'title' => $this->category->name ?? 'Menu',
            'description' => $this->category?->description,
            'image' => $this->category?->imageUrl(),
        ]);
    }
}; ?>

@php($count = $this->sections->sum(fn ($category) => $category->items->count()))

<div>
    <div class="relative isolate overflow-hidden">
        <x-site.page-header :title="$this->category->name ?? 'Menu'">
            <p>{{ $this->category->description ?? 'Everything from the coals, the karahi and the tandoor. Open a dish for its sizes, extras and allergens.' }}</p>
            <x-site.status class="mt-4 text-saffron-300" />
            @if (session('table.name'))
                <p class="mt-2 font-semibold">You are ordering to {{ session('table.name') }}.</p>
            @endif
        </x-site.page-header>
        @if ($this->category?->imageUrl())
            <div class="absolute inset-y-0 end-0 -z-10 hidden w-1/2 lg:block">
                <x-site.menu-photo :item="$this->category" eager class="size-full" />
                <div class="absolute -inset-px bg-linear-to-r from-coal-950 to-transparent to-70%"></div>
            </div>
        @endif
    </div>

    <div class="ground-parchment pb-20 lg:pb-32">
        <div class="shell grid grid-cols-[minmax(0,1fr)] gap-x-12 lg:grid-cols-[14rem_minmax(0,1fr)]">
            <nav aria-label="Menu categories" class="ground-parchment sticky top-20 z-20 -mx-5 border-b border-coal-950/15 lg:mx-0 lg:self-start lg:border-0 lg:pt-12">
                <ul x-data x-init="$el.scrollLeft = $el.querySelector('[aria-current]').getBoundingClientRect().left - 20" class="flex gap-7 overflow-x-auto px-5 lg:grid lg:gap-1 lg:overflow-visible lg:px-0">
                    <li class="shrink-0">
                        <a href="{{ route('menu') }}" @if (! $categorySlug) aria-current="page" @endif class="block border-b-4 border-transparent py-4 text-lg font-medium hover:border-coal-950/30 aria-[current]:border-chilli-500 aria-[current]:font-bold lg:border-s-4 lg:border-b-0 lg:py-2 lg:ps-4">All dishes</a>
                    </li>
                    @foreach ($this->categories as $link)
                        <li class="shrink-0" wire:key="link-{{ $link->id }}">
                            <a href="{{ route('menu.category', $link) }}" @if ($categorySlug === $link->slug) aria-current="page" @endif class="block border-b-4 border-transparent py-4 text-lg font-medium hover:border-coal-950/30 aria-[current]:border-chilli-500 aria-[current]:font-bold lg:border-s-4 lg:border-b-0 lg:py-2 lg:ps-4">{{ $link->name }}</a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <div class="min-w-0 pt-8 lg:pt-12">
                <form role="search" aria-label="Menu" wire:submit="$refresh" class="grid grid-cols-2 items-end gap-4 xl:grid-cols-[1fr_11rem_9rem_auto] xl:gap-6">
                    <flux:input wire:model.live.debounce.300ms="search" type="search" maxlength="80" icon="magnifying-glass" label="Search" placeholder="Kebab, karahi, naan" class="col-span-2 xl:col-span-1" :field:class="'col-span-2 xl:col-span-1'" />
                    <flux:select wire:model.live="diet" label="Diet">
                        <flux:select.option value="">Any diet</flux:select.option>
                        @foreach (App\Enums\DietaryLabel::cases() as $option)
                            <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model.live="spice" label="Heat">
                        <flux:select.option value="">Any heat</flux:select.option>
                        @foreach (App\Enums\SpiceLevel::cases() as $option)
                            <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <div class="col-span-2 flex min-h-10 items-center xl:col-span-1">
                        <flux:checkbox wire:model.live="availableOnly" label="Hide unavailable" />
                    </div>
                </form>

                <p role="status" class="mt-6 text-ash-on-parchment">{{ $count }} {{ Str::plural('dish', $count) }}</p>

                <div wire:loading.class="opacity-50" class="transition-opacity duration-200">
                    @forelse ($this->sections as $section)
                        @php([$featured, $regular] = $section->items->partition('is_featured'))
                        <section wire:key="section-{{ $section->id }}" aria-labelledby="section-{{ $section->slug }}" class="mt-10 mb-16 lg:mb-24">
                            <h2 id="section-{{ $section->slug }}" @class(['font-display text-display-md', 'sr-only' => $categorySlug])>{{ $section->name }}</h2>
                            @unless ($categorySlug)
                                <p class="mt-5 text-xl text-ash-on-parchment">{{ $section->description }}</p>
                            @endunless

                            @if ($featured->isNotEmpty())
                                <div class="mt-8 grid gap-x-8 gap-y-12 sm:grid-cols-2">
                                    @foreach ($featured as $item)
                                        <x-site.dish :$item layout="card" wire:key="item-{{ $item->id }}" @class(['sm:col-span-2' => $featured->count() === 1]) :frame="$featured->count() === 1 ? 'aspect-[4/3] sm:aspect-[21/9]' : 'aspect-[4/3]'" />
                                    @endforeach
                                </div>
                            @endif

                            @if ($regular->isNotEmpty())
                                <div class="mt-8 grid">
                                    @foreach ($regular as $item)
                                        <x-site.dish :$item wire:key="item-{{ $item->id }}" class="border-t border-coal-950/15 py-6" />
                                    @endforeach
                                </div>
                            @endif
                        </section>
                    @empty
                        <div class="mt-10 max-w-[48ch]">
                            <h2 class="font-display text-display-sm">Nothing matches</h2>
                            <p class="mt-3 text-lg text-ash-on-parchment">No dish fits this search and these filters. Try a shorter word or remove a filter.</p>
                            <div class="mt-6 flex flex-wrap items-center gap-6">
                                <flux:button variant="primary" wire:click="clearFilters">Clear search and filters</flux:button>
                                @if ($categorySlug)
                                    <a href="{{ route('menu', array_filter(['q' => $search])) }}" class="py-2 font-semibold underline underline-offset-4">Search the whole menu</a>
                                @endif
                            </div>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @if (config('app.static_site'))
        @vite('resources/js/static-menu.js')
    @endif
</div>
